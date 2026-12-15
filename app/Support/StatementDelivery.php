<?php

namespace App\Support;

use App\Models\AppUser;
use App\Models\AudienceMember;
use Carbon\Carbon;
use Carbon\CarbonInterface;

class StatementDelivery
{
    public static function lastSentAt(?AppUser $user, string $externalId = ''): ?CarbonInterface
    {
        $member = AudienceMember::latestForUser($user, $externalId);
        $value = $member?->last_statement_sent_at;

        if ($value instanceof CarbonInterface) {
            return $value;
        }

        if (is_string($value) && $value !== '') {
            return Carbon::parse($value);
        }

        return null;
    }

    public static function markSent(AppUser $user, ?CarbonInterface $sentAt = null): void
    {
        $externalId = (string) ($user->revenuecat_id ?: $user->user_id ?: '');
        $member = AudienceMember::latestForUser($user, $externalId);
        if ($member === null) {
            return;
        }

        $member->forceFill([
            'last_statement_sent_at' => ($sentAt ?? now())->copy(),
        ])->save();
    }
}
