<?php

namespace App\Support;

use App\Models\LocalAudience;
use App\Services\OneSignalSubscriptionMirror;

class LocalAudienceCompose
{
    /**
     * Keep saved name audiences on compose when the mirror can resolve them; show a live count.
     *
     * @return array{local_audience_id: ?int, match_count: ?int}
     */
    public static function binding(?LocalAudience $audience, bool $queueBackgroundRefresh = false): array
    {
        if ($audience === null) {
            return ['local_audience_id' => null, 'match_count' => null];
        }

        if ($queueBackgroundRefresh
            && $audience->refreshesFromOneSignal()
            && SupabaseAudiences::membersTableReady()
            && ! $audience->isFrozen()) {
            BackgroundCommand::start('segments:refresh-members '.$audience->id);
        }

        if ($audience->isFrozen()) {
            return [
                'local_audience_id' => (int) $audience->id,
                'match_count' => $audience->matchCount(),
            ];
        }

        if ($audience->refreshesFromOneSignal() && app(OneSignalSubscriptionMirror::class)->isReady()) {
            try {
                $resolved = app(OneSignalNamedUsers::class)->resolve($audience->keys(), $audience->tags());

                return [
                    'local_audience_id' => (int) $audience->id,
                    'match_count' => (int) ($resolved['member_count'] ?? 0),
                ];
            } catch (\Throwable) {
                return ['local_audience_id' => (int) $audience->id, 'match_count' => null];
            }
        }

        return ['local_audience_id' => null, 'match_count' => null];
    }

    /**
     * @return array{refreshed: int, skipped: int}
     */
    public static function refreshAllNameAudiences(): array
    {
        if (! SupabaseAudiences::membersTableReady()) {
            return ['refreshed' => 0, 'skipped' => 0];
        }

        $refreshed = 0;
        $skipped = 0;

        LocalAudience::query()->orderBy('id')->lazy(50)->each(function (LocalAudience $audience) use (&$refreshed, &$skipped) {
            if (! $audience->refreshesFromOneSignal()) {
                $skipped++;

                return;
            }

            try {
                $audience->refreshFromOneSignal();
                $refreshed++;
            } catch (\Throwable $e) {
                report($e);
                $skipped++;
            }
        });

        return compact('refreshed', 'skipped');
    }
}
