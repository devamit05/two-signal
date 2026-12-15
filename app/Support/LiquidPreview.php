<?php

namespace App\Support;

use App\Models\AppUser;
use App\Models\AudienceMember;
use Illuminate\Support\Facades\Http;

class LiquidPreview
{
    /**
     * Build a flat + nested context for a preview user.
     *
     * @return array{context: array<string, mixed>, feed_status: array<string, string>, missing: list<string>}
     */
    public static function contextForUser(?AppUser $user): array
    {
        if ($user !== null) {
            $user = app(\App\Services\AppUserOneSignalSync::class)->hydrateForPreview($user);
        }

        $tags = is_array($user?->tags) ? $user->tags : [];
        $email = (string) ($tags['bs_email'] ?? $tags['email'] ?? '');
        $externalId = (string) ($user?->revenuecat_id ?: $user?->user_id ?: ($tags['points_user_id'] ?? ''));
        $name = static::personName($user?->name, $user?->user_id)
            ?? static::personName($tags['bs_name'] ?? null, $user?->user_id)
            ?? static::personName($tags['name'] ?? null, $user?->user_id)
            ?? static::personName($tags['bs_first_name'] ?? null, $user?->user_id)
            ?? 'Collector';
        $firstName = explode(' ', trim($name))[0] ?: $name;

        // Local profile name available as tag.name when the OneSignal tag is missing (preview only).
        if (static::personName($tags['name'] ?? null, $user?->user_id) === null) {
            $tags['name'] = $name;
        }

        $dataFeeds = [];
        $feedStatus = [];

        foreach (DataFeedCatalog::all() as $feed) {
            $alias = $feed['alias'];
            $payload = static::fetchFeedSample($feed, $externalId, $user);
            $dataFeeds[$alias] = $payload['data'];
            $feedStatus[$alias] = $payload['status'];
        }

        $tags = static::withStoredCurrency($user, $tags, $externalId);
        $plan = $user !== null
            ? SubscriptionPlan::fromUser($user)
            : SubscriptionPlan::fromTags($tags, false, $user?->platform);
        $planStartedAt = $plan->startedAt;
        $subscriptionStartLabel = $planStartedAt?->timezone(config('app.timezone'))->format('j M Y');

        $context = [
            'subscription' => [
                'external_id' => $externalId,
                'email' => $email !== '' ? $email : null,
            ],
            'subscription_plan' => $plan->context(),
            'tag' => $tags,
            'tags' => $tags,
            'data_feed' => $dataFeeds,
            'user' => [
                'name' => $name,
                'first_name' => $firstName,
                'external_id' => $externalId,
                'user_id' => $user?->user_id,
                'platform' => $user?->platform,
                'favourite_theme' => $user?->favourite_theme,
                'first_seen' => $subscriptionStartLabel,
            ],
        ];

        // Apply configured shortcuts: name → tag.name, points → data_feed.rewards.points, etc.
        foreach (DynamicValueCatalog::active() as $def) {
            $value = static::getPath($context, $def->source);
            $context[$def->key] = $value;
        }

        // Helpful fallbacks if no definitions yet.
        $context['name'] ??= $name;
        $context['first_name'] ??= $firstName;
        $context['user_id'] ??= filled($user?->user_id)
            ? $user->user_id
            : ($externalId !== '' ? $externalId : ($user ? null : 'demo-user'));
        $context['email'] ??= ($email !== '' ? $email : null);
        $context['points'] ??= ($dataFeeds['rewards']['points'] ?? ($tags['brick_points'] ?? $tags['points'] ?? $tags['credits'] ?? null));
        $context['credits'] ??= $context['points'];
        $currency = StatementProgress::currencySymbol($tags);
        $balance = is_numeric($context['credits'] ?? null) ? (int) $context['credits'] : null;
        $context['currency'] = $currency;
        $context['voucher_progress'] = StatementProgress::message($balance, $currency);
        $context['plan'] = $plan->headline();
        $context['plan_name'] = $plan->name;
        $context['plan_period'] = $plan->period;
        $context['credits_per_month'] = $plan->creditsPerMonth;
        $context['plan_started'] = $plan->startedLabel();
        $context['plan_expires'] = $plan->expiresLabel();
        $context['plan_autorenew'] = $plan->autoRenewLabel();

        $lastSent = StatementDelivery::lastSentAt($user, $externalId);
        $period = StatementPeriod::forPlan($planStartedAt, $lastSent);
        $context['statement_period_from'] = $period['from_label'] ?? null;
        $context['statement_period_to'] = $period['to_label'] ?? null;
        $context['statement_period'] = $period['range_label'] ?? null;
        $context['credit_activity'] = CreditActivity::html(
            $user,
            $period['from'] ?? null,
            $period['to'] ?? null,
        );
        $totals = CreditActivity::totals(
            $user,
            $period['from'] ?? null,
            $period['to'] ?? null,
            (int) ($plan->creditsPerMonth ?? 0),
        );
        $context['credits_earned'] = (string) $totals['earned'];
        $context['credits_redeemed'] = (string) $totals['redeemed'];
        $context['credits_net'] = (string) $totals['net'];
        $context['loyalty_bonus'] = (string) $totals['loyalty'];
        $context['voucher_qualify'] = StatementProgress::qualifyLine($balance, $currency);
        $context['voucher_bar'] = StatementProgress::bar($balance);

        return [
            'context' => $context,
            'feed_status' => $feedStatus,
            'missing' => [],
        ];
    }

    /**
     * @param  array{alias: string, method: string, url: ?string, body: ?array, fields: list<array{key: string}>}  $feed
     * @return array{data: array<string, mixed>, status: string}
     */
    protected static function fetchFeedSample(array $feed, string $externalId, ?AppUser $user): array
    {
        // Rewards / points: pull straight from BrickSearch (or custom URL), not OneSignal.
        if (($feed['alias'] ?? '') === 'rewards') {
            $result = app(\App\Services\RewardsFeedService::class)->fetchForUser($user, $externalId !== '' ? $externalId : null);

            return [
                'data' => $result['data'],
                'status' => $result['status'],
            ];
        }

        $demo = static::demoFeedData($feed, $externalId, $user);
        $url = $feed['url'] ?? null;

        if (! $url) {
            return [
                'data' => $demo,
                'status' => 'demo (no feed URL)',
            ];
        }

        try {
            $method = strtoupper($feed['method'] ?? 'POST');
            $body = $feed['body'] ?? [
                'external_id' => $externalId,
                'firebase_uid' => $externalId,
            ];

            $resolvedBody = [];
            foreach ($body as $key => $value) {
                $resolvedBody[$key] = is_string($value)
                    ? static::render($value, [
                        'subscription' => ['external_id' => $externalId],
                    ])
                    : $value;
            }

            $request = \Illuminate\Support\Facades\Http::timeout(8)->acceptJson()->asJson();
            $response = $method === 'GET'
                ? $request->get($url, $resolvedBody)
                : $request->send($method, $url, ['json' => $resolvedBody]);

            if ($response->successful() && is_array($response->json())) {
                return [
                    'data' => $response->json(),
                    'status' => 'live',
                ];
            }

            return [
                'data' => $demo,
                'status' => 'demo (feed HTTP '.$response->status().')',
            ];
        } catch (\Throwable $e) {
            return [
                'data' => $demo,
                'status' => 'demo (feed error: '.$e->getMessage().')',
            ];
        }
    }

    /**
     * @param  array{alias: string, fields: list<array{key: string}>}  $feed
     * @return array<string, mixed>
     */
    protected static function demoFeedData(array $feed, string $externalId, ?AppUser $user): array
    {
        $defaults = [
            'points' => 1280,
            'userid' => $externalId !== '' ? $externalId : ($user?->user_id ?? 'demo-user'),
            'max_redeemable' => 1000,
            'min_redeemable' => 100,
            'last_updated' => now()->toIso8601String(),
        ];

        $out = [];
        foreach ($feed['fields'] as $field) {
            $key = $field['key'];
            $out[$key] = $defaults[$key] ?? ('sample_'.$key);
        }

        return $out === [] ? $defaults : $out;
    }

    /**
     * Render a Liquid-ish template. Supports {{ path }}, {{ path | default: 'x' }},
     * and dotted paths into nested arrays.
     *
     * @param  array<string, mixed>  $context
     * @return array{rendered: string, unresolved: list<string>}
     */
    public static function renderDetailed(string $template, array $context): array
    {
        $unresolved = [];

        $rendered = preg_replace_callback(
            '/\{\{\s*(.+?)\s*\}\}/s',
            function (array $match) use ($context, &$unresolved) {
                $expr = trim($match[1]);
                [$path, $default] = static::parseExpression($expr);
                $value = static::getPath($context, $path);

                if ($value === null || $value === '') {
                    if ($default !== null) {
                        return $default;
                    }
                    $unresolved[] = $path;

                    return $match[0];
                }

                if (is_bool($value)) {
                    return $value ? 'true' : 'false';
                }

                if (is_array($value) || is_object($value)) {
                    return json_encode($value, JSON_UNESCAPED_SLASHES) ?: '';
                }

                return (string) $value;
            },
            $template
        ) ?? $template;

        return [
            'rendered' => $rendered,
            'unresolved' => array_values(array_unique($unresolved)),
        ];
    }

    /**
     * @param  array<string, mixed>  $context
     */
    public static function render(string $template, array $context): string
    {
        return static::renderDetailed($template, $context)['rendered'];
    }

    /**
     * @return array{0: string, 1: ?string} [path, default]
     */
    protected static function parseExpression(string $expr): array
    {
        $default = null;
        $path = $expr;

        if (preg_match('/^(.+?)\s*\|\s*default\s*:\s*(.+)$/i', $expr, $m)) {
            $path = trim($m[1]);
            $raw = trim($m[2]);
            if (
                (str_starts_with($raw, "'") && str_ends_with($raw, "'"))
                || (str_starts_with($raw, '"') && str_ends_with($raw, '"'))
            ) {
                $default = substr($raw, 1, -1);
            } else {
                $default = $raw;
            }
        }

        return [$path, $default];
    }

    /**
     * @param  array<string, mixed>  $context
     */
    public static function getPath(array $context, string $path): mixed
    {
        $path = trim($path);
        if ($path === '') {
            return null;
        }

        if (array_key_exists($path, $context)) {
            return $context[$path];
        }

        $parts = explode('.', $path);
        $cursor = $context;

        foreach ($parts as $part) {
            if (is_array($cursor) && array_key_exists($part, $cursor)) {
                $cursor = $cursor[$part];

                continue;
            }

            return null;
        }

        return $cursor;
    }

    protected static function personName(mixed $name, ?string $userId): ?string
    {
        $name = trim((string) $name);
        if ($name === '' || strcasecmp($name, 'Collector') === 0 || strcasecmp($name, 'Unknown') === 0) {
            return null;
        }

        $userId = trim((string) $userId);
        if ($userId !== '' && strcasecmp($name, $userId) === 0) {
            return null;
        }

        return $name;
    }

    /**
     * @param  array<string, mixed>  $tags
     * @return array<string, mixed>
     */
    protected static function withStoredCurrency(?AppUser $user, array $tags, string $externalId): array
    {
        $existing = LocationCurrency::normalizeCode((string) ($tags['currency'] ?? ''));
        if ($existing !== null) {
            $tags['currency'] = $existing;

            return $tags;
        }

        $member = AudienceMember::latestForUser($user, $externalId);
        $memberTags = is_array($member?->tags) ? $member->tags : [];
        if (! filled($tags['product_id'] ?? null)) {
            $productId = trim((string) ($member?->product_id ?? $memberTags['product_id'] ?? ''));
            if ($productId !== '') {
                $tags['product_id'] = $productId;
            }
        }
        $code = LocationCurrency::normalizeCode((string) ($member?->currency ?? $memberTags['currency'] ?? ''));
        $code ??= LocationCurrency::codeFromCountry((string) (
            $member?->country
            ?? $memberTags['country']
            ?? $tags['country']
            ?? $tags['country_code']
            ?? ''
        ));

        if ($code !== null) {
            $tags['currency'] = $code;
        }

        return $tags;
    }
}
