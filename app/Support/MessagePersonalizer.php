<?php

namespace App\Support;

use App\Models\AppUser;
use App\Services\AppUserOneSignalSync;
use App\Services\RewardsFeedService;
use Illuminate\Support\Collection;

class MessagePersonalizer
{
    /**
     * True when copy needs values we resolve ourselves (feed / shortcuts),
     * not left for OneSignal Data Feeds.
     */
    public static function needsLocalPersonalization(string ...$parts): bool
    {
        $haystack = implode("\n", $parts);

        if (StatementHtml::isStatement($haystack) || preg_match('/\{\{\s*(plan_section|credits|plan|plan_name|plan_period|statement_period|statement_period_from|statement_period_to|credit_activity)\b/', $haystack)) {
            return true;
        }

        if (preg_match('/\{\{\s*data_feed\./', $haystack)) {
            return true;
        }

        foreach (DynamicValueCatalog::active() as $def) {
            if (str_starts_with($def->source, 'data_feed.')) {
                if (preg_match('/\{\{\s*'.preg_quote($def->key, '/').'(\s*\|[^}]*)?\s*\}\}/', $haystack)) {
                    return true;
                }
            }
        }

        return (bool) preg_match('/\{\{\s*(points|credits)(\s*\|[^}]*)?\s*\}\}/', $haystack);
    }

    /**
     * True when copy contains any Liquid token. Resend does not evaluate
     * Liquid, so email sends must render these before delivery.
     */
    public static function containsLiquid(string ...$parts): bool
    {
        return (bool) preg_match('/\{\{.+?\}\}/s', implode("\n", $parts));
    }

    /**
     * @param  array{
     *   onesignal_ids: list<string>,
     *   segment_keys: list<string>,
     *   tag_filters: list<array{key: string, value: string}>,
     *   is_broadcast: bool,
     *   target_mode: string
     * }  $audience
     * @return Collection<int, AppUser>
     */
    public static function recipients(array $audience): Collection
    {
        if ($audience['target_mode'] === 'individual') {
            $appUserIds = array_values(array_filter(
                array_map('intval', (array) ($audience['app_user_ids'] ?? [])),
                fn (int $id) => $id > 0,
            ));
            if ($appUserIds !== []) {
                return AppUser::query()->whereIn('id', $appUserIds)->get();
            }

            $onesignalIds = array_values(array_filter((array) ($audience['onesignal_ids'] ?? [])));
            if ($onesignalIds !== []) {
                $byPlayer = AppUser::query()->whereIn('onesignal_id', $onesignalIds)->get();
                if ($byPlayer->isNotEmpty()) {
                    return $byPlayer;
                }
            }

            $externalIds = array_values(array_filter((array) ($audience['external_ids'] ?? [])));
            if ($externalIds !== []) {
                $byExternal = AppUser::query()
                    ->where(function ($q) use ($externalIds) {
                        $q->whereIn('user_id', $externalIds)
                            ->orWhereIn('revenuecat_id', $externalIds);
                    })
                    ->get();
                if ($byExternal->isNotEmpty()) {
                    return $byExternal;
                }
            }

            $emails = array_values(array_filter((array) ($audience['emails'] ?? [])));
            if ($emails === []) {
                return collect();
            }

            $importer = app(AppUserOneSignalSync::class);
            $users = collect();
            foreach ($emails as $email) {
                $user = IndividualAudience::findByEmail($email) ?? $importer->importByLookup($email);
                if ($user) {
                    $users->push($user);
                }
            }

            return $users->unique('id')->values();
        }

        if (! empty($audience['app_user_ids']) && is_array($audience['app_user_ids'])) {
            return AppUser::query()
                ->whereIn('id', $audience['app_user_ids'])
                ->orderBy('id')
                ->get();
        }

        if ($audience['is_broadcast']) {
            return AppUser::query()
                ->whereNotNull('onesignal_id')
                ->where('onesignal_id', '!=', '')
                ->orderBy('id')
                ->get();
        }

        return SegmentCatalog::queryIntersection(
            $audience['segment_keys'],
            $audience['tag_filters']
        )->get();
    }

    /**
     * @return array{heading?: string, subject?: string, body: string, url?: string, feed_status: string}
     */
    public static function renderForUser(AppUser $user, array $fields): array
    {
        $built = LiquidPreview::contextForUser($user);
        $context = $built['context'];
        $feedStatus = $built['feed_status']['rewards'] ?? 'unknown';

        $out = ['feed_status' => $feedStatus];

        foreach (['heading', 'subject', 'body', 'url'] as $key) {
            if (! array_key_exists($key, $fields) || $fields[$key] === null) {
                continue;
            }
            $template = (string) $fields[$key];
            // Keep shortcuts ({{ points }}) — context already has mapped keys.
            $out[$key] = LiquidPreview::render($template, $context);
        }

        return $out;
    }

    public static function feedService(): RewardsFeedService
    {
        return app(RewardsFeedService::class);
    }
}
