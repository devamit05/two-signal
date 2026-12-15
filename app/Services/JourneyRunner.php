<?php

namespace App\Services;

use App\Models\AppUser;
use App\Models\JourneyEnrollment;
use App\Models\JourneyStepRun;
use App\Support\EmailHtml;
use App\Support\MessagePersonalizer;

class JourneyRunner
{
    public function __construct(private ResendEmailService $mail) {}

    public function runDue(int $limit = 100): int
    {
        $ids = JourneyEnrollment::query()
            ->where('state', 'active')
            ->where(function ($query) {
                $query->whereNull('next_run_at')->orWhere('next_run_at', '<=', now());
            })
            ->orderBy('id')
            ->limit($limit)
            ->pluck('id');

        $processed = 0;
        foreach ($ids as $id) {
            $enrollment = JourneyEnrollment::query()->with(['journey', 'appUser'])->find($id);
            if ($enrollment === null) {
                continue;
            }
            $this->advance($enrollment);
            $processed++;
        }

        return $processed;
    }

    public function advance(JourneyEnrollment $enrollment): void
    {
        $guard = 0;
        while ($enrollment->state === 'active' && $guard < 20) {
            $guard++;
            $steps = is_array($enrollment->journey?->steps) ? $enrollment->journey->steps : [];
            $step = $steps[$enrollment->current_step] ?? null;
            $type = is_array($step) ? (string) ($step['type'] ?? '') : '';

            if ($step === null || $type === 'end') {
                $this->finish($enrollment, 'completed', 'end');

                return;
            }

            if ($type === 'wait') {
                $enrollment->forceFill([
                    'current_step' => $enrollment->current_step + 1,
                    'next_run_at' => now()->addSeconds(max(0, (int) ($step['seconds'] ?? 0))),
                ])->save();

                return;
            }

            if ($type === 'send_email') {
                if (! $this->sendEmail($enrollment, $step)) {
                    $this->finish($enrollment, 'exited', 'no_email');

                    return;
                }
                $enrollment->forceFill([
                    'current_step' => $enrollment->current_step + 1,
                    'next_run_at' => now(),
                ])->save();

                continue;
            }

            $this->finish($enrollment, 'exited', 'unknown_step');

            return;
        }
    }

    /**
     * @param  array<string, mixed>  $step
     */
    private function sendEmail(JourneyEnrollment $enrollment, array $step): bool
    {
        $user = $enrollment->appUser;
        if (! $user instanceof AppUser) {
            return false;
        }

        $email = $this->emailAddress($user);
        if ($email === null) {
            return false;
        }

        $run = JourneyStepRun::query()->firstOrCreate(
            [
                'journey_enrollment_id' => $enrollment->id,
                'step_index' => $enrollment->current_step,
            ],
            ['status' => 'sending'],
        );

        if ($run->status === 'sent') {
            return true;
        }

        $subject = (string) ($step['subject'] ?? '');
        $body = (string) ($step['body'] ?? '');
        $rendered = MessagePersonalizer::renderForUser($user, [
            'subject' => $subject,
            'body' => $body,
        ]);
        $renderedSubject = (string) ($rendered['subject'] ?? $subject);
        $renderedBody = (string) ($rendered['body'] ?? $body);

        try {
            $this->mail->send(
                to: $email,
                subject: $renderedSubject,
                html: EmailHtml::document($renderedBody, null, $renderedSubject),
            );
        } catch (\Throwable $e) {
            $run->delete();

            throw $e;
        }

        $run->forceFill(['status' => 'sent'])->save();

        return true;
    }

    private function finish(JourneyEnrollment $enrollment, string $state, string $reason): void
    {
        $enrollment->forceFill([
            'state' => $state,
            'exit_reason' => $reason,
            'completed_at' => now(),
        ])->save();
    }

    private function emailAddress(AppUser $user): ?string
    {
        $tags = is_array($user->tags) ? $user->tags : [];
        foreach (['bs_email', 'email', 'email_address'] as $key) {
            $email = trim((string) ($tags[$key] ?? ''));
            if ($email !== '' && filter_var($email, FILTER_VALIDATE_EMAIL)) {
                return $email;
            }
        }

        return null;
    }
}
