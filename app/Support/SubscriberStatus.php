<?php

namespace App\Support;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

class SubscriberStatus
{
    /**
     * Tag values that mean the user currently has a paid / active subscription.
     *
     * @var list<string>
     */
    public const ACTIVE_PLAN_VALUES = ['premium', 'paid', 'pro', 'plus', 'subscriber', 'active'];

    /**
     * Infer paid-subscription status from OneSignal / RevenueCat tags.
     *
     * Real BrickSearch tags include subscription_status=active|cancelled,
     * subscription=active, active_subscription, entitlement_ids, and legacy plan.
     */
    public static function isActiveFromTags(?array $tags): bool
    {
        if (! is_array($tags) || $tags === []) {
            return false;
        }

        // Prefer explicit RevenueCat sync status when present.
        if (array_key_exists('subscription_status', $tags)) {
            return strtolower(trim((string) $tags['subscription_status'])) === 'active';
        }

        $subscription = strtolower(trim((string) ($tags['subscription'] ?? '')));
        if ($subscription === 'active') {
            return true;
        }
        if ($subscription !== '' && in_array($subscription, ['cancelled', 'canceled', 'expired', 'inactive'], true)) {
            return false;
        }

        if (static::truthy($tags['active_subscription'] ?? null)) {
            return true;
        }

        $entitlements = $tags['entitlement_ids'] ?? null;
        if (is_string($entitlements) && trim($entitlements) !== '' && strtolower(trim($entitlements)) !== '[]') {
            return true;
        }
        if (is_array($entitlements) && $entitlements !== []) {
            return true;
        }

        $plan = strtolower(trim((string) ($tags['plan'] ?? '')));
        if ($plan !== '' && in_array($plan, self::ACTIVE_PLAN_VALUES, true)) {
            return true;
        }

        foreach (['is_subscriber', 'subscriber', 'subscribed'] as $key) {
            if (array_key_exists($key, $tags) && static::truthy($tags[$key])) {
                return true;
            }
        }

        return false;
    }

    public static function applyActiveConstraint(Builder $query, bool $active): Builder
    {
        $tagActiveSql = static::tagIndicatesActiveSql();

        if ($active) {
            return $query->where(function (Builder $q) use ($tagActiveSql) {
                $q->where('is_subscriber', true)
                    ->orWhereRaw($tagActiveSql);
            });
        }

        return $query
            ->where(function (Builder $q) {
                $q->where('is_subscriber', false)->orWhereNull('is_subscriber');
            })
            ->whereRaw('NOT ('.$tagActiveSql.')');
    }

    /**
     * SQL fragment that is true when tags indicate an active paid subscription.
     */
    public static function tagIndicatesActiveSql(): string
    {
        $driver = DB::connection()->getDriverName();
        $plans = implode(', ', array_map(
            fn (string $v) => "'".$v."'",
            self::ACTIVE_PLAN_VALUES
        ));

        if ($driver === 'pgsql') {
            return <<<SQL
(
    CASE
        WHEN tags ? 'subscription_status'
            THEN lower(coalesce(tags->>'subscription_status', '')) = 'active'
        ELSE (
            lower(coalesce(tags->>'subscription', '')) = 'active'
            OR lower(coalesce(tags->>'active_subscription', '')) IN ('1', 'true', 'yes')
            OR (
                tags->>'entitlement_ids' IS NOT NULL
                AND trim(tags->>'entitlement_ids') <> ''
                AND trim(tags->>'entitlement_ids') <> '[]'
            )
            OR lower(coalesce(tags->>'plan', '')) IN ({$plans})
            OR lower(coalesce(tags->>'is_subscriber', '')) IN ('1', 'true', 'yes')
            OR lower(coalesce(tags->>'subscriber', '')) IN ('1', 'true', 'yes')
            OR lower(coalesce(tags->>'subscribed', '')) IN ('1', 'true', 'yes')
        )
    END
)
SQL;
        }

        if ($driver === 'sqlite') {
            return <<<SQL
(
    CASE
        WHEN json_extract(tags, '$.subscription_status') IS NOT NULL
            THEN lower(coalesce(json_extract(tags, '$.subscription_status'), '')) = 'active'
        ELSE (
            lower(coalesce(json_extract(tags, '$.subscription'), '')) = 'active'
            OR lower(coalesce(json_extract(tags, '$.active_subscription'), '')) IN ('1', 'true', 'yes')
            OR (
                json_extract(tags, '$.entitlement_ids') IS NOT NULL
                AND trim(cast(json_extract(tags, '$.entitlement_ids') as text)) <> ''
                AND trim(cast(json_extract(tags, '$.entitlement_ids') as text)) <> '[]'
            )
            OR lower(coalesce(json_extract(tags, '$.plan'), '')) IN ({$plans})
            OR lower(coalesce(json_extract(tags, '$.is_subscriber'), '')) IN ('1', 'true', 'yes')
            OR lower(coalesce(json_extract(tags, '$.subscriber'), '')) IN ('1', 'true', 'yes')
            OR lower(coalesce(json_extract(tags, '$.subscribed'), '')) IN ('1', 'true', 'yes')
        )
    END
)
SQL;
        }

        // MySQL / MariaDB
        return <<<SQL
(
    CASE
        WHEN json_extract(tags, '$.subscription_status') IS NOT NULL
            THEN lower(coalesce(json_unquote(json_extract(tags, '$.subscription_status')), '')) = 'active'
        ELSE (
            lower(coalesce(json_unquote(json_extract(tags, '$.subscription')), '')) = 'active'
            OR lower(coalesce(json_unquote(json_extract(tags, '$.active_subscription')), '')) IN ('1', 'true', 'yes')
            OR (
                json_extract(tags, '$.entitlement_ids') IS NOT NULL
                AND trim(json_unquote(json_extract(tags, '$.entitlement_ids'))) <> ''
                AND trim(json_unquote(json_extract(tags, '$.entitlement_ids'))) <> '[]'
            )
            OR lower(coalesce(json_unquote(json_extract(tags, '$.plan')), '')) IN ({$plans})
            OR lower(coalesce(json_unquote(json_extract(tags, '$.is_subscriber')), '')) IN ('1', 'true', 'yes')
            OR lower(coalesce(json_unquote(json_extract(tags, '$.subscriber')), '')) IN ('1', 'true', 'yes')
            OR lower(coalesce(json_unquote(json_extract(tags, '$.subscribed')), '')) IN ('1', 'true', 'yes')
        )
    END
)
SQL;
    }

    private static function truthy(mixed $value): bool
    {
        if ($value === null || $value === false || $value === '') {
            return false;
        }
        if (is_bool($value)) {
            return $value;
        }
        if (is_numeric($value)) {
            return (int) $value !== 0;
        }

        $normalized = strtolower(trim((string) $value));

        return in_array($normalized, ['1', 'true', 'yes', 'active'], true);
    }
}
