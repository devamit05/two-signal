<?php

namespace App\Services;

use App\Mail\CampaignMail;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Mail;

class ResendEmailService
{
    public function send(
        string $to,
        string $subject,
        string $html,
        ?string $fromName = null,
        ?Carbon $sendAfter = null,
    ): void {
        $mailable = new CampaignMail($subject, $html, $fromName);

        if ($sendAfter && $sendAfter->isFuture()) {
            Mail::to($to)->later($sendAfter, $mailable);

            return;
        }

        Mail::to($to)->send($mailable);
    }

    /**
     * @param  list<string>  $emails
     */
    public function sendMany(
        array $emails,
        string $subject,
        string $html,
        ?string $fromName = null,
        ?Carbon $sendAfter = null,
    ): int {
        $sent = 0;

        foreach (array_values(array_unique($emails)) as $email) {
            if (! filter_var($email, FILTER_VALIDATE_EMAIL)) {
                continue;
            }

            $this->send($email, $subject, $html, $fromName, $sendAfter);
            $sent++;
        }

        return $sent;
    }
}
