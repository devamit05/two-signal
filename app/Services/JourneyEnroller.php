<?php

namespace App\Services;

use App\Models\AppUser;
use App\Models\Journey;
use App\Models\JourneyEnrollment;

class JourneyEnroller
{
    public function enroll(AppUser $user, string $event): void
    {
        try {
            $this->enrollMatching($user, $event);
        } catch (\Throwable $e) {
            report($e);
        }
    }

    public function enrollMatching(AppUser $user, string $event): void
    {
        $event = strtoupper($event);
        $journeys = Journey::query()->where('state', 'active')->get();

        foreach ($journeys as $journey) {
            $trigger = is_array($journey->trigger) ? $journey->trigger : [];
            if (($trigger['type'] ?? '') !== 'subscription_event') {
                continue;
            }
            if (strtoupper((string) ($trigger['event'] ?? '')) !== $event) {
                continue;
            }
            if ($this->alreadyCovered($journey, $user)) {
                continue;
            }

            JourneyEnrollment::query()->create([
                'journey_id' => $journey->id,
                'app_user_id' => $user->id,
                'state' => 'active',
                'current_step' => 0,
                'next_run_at' => now(),
                'entered_at' => now(),
            ]);
        }
    }

    private function alreadyCovered(Journey $journey, AppUser $user): bool
    {
        $query = JourneyEnrollment::query()
            ->where('journey_id', $journey->id)
            ->where('app_user_id', $user->id);

        $active = (clone $query)->where('state', 'active')->exists();
        if ($active) {
            return true;
        }

        if ($journey->reentry_seconds === null) {
            return $query->exists();
        }

        return $query
            ->where('entered_at', '>=', now()->subSeconds((int) $journey->reentry_seconds))
            ->exists();
    }
}
