<?php

namespace App\Support;

use App\Models\AppUser;
use App\Models\AudienceMember;
use Carbon\Carbon;
use Carbon\CarbonInterface;

class SubscriptionPlan
{
    public const MONTHLY_CREDITS = 50; // kept in sync with config('subscriber_points.monthly_credits')

    public const AUTO_RENEW_IOS_URL = 'https://apps.apple.com/account/subscriptions';

    public const AUTO_RENEW_ANDROID_URL = 'https://play.google.com/store/account/subscriptions';

    public const ANDROID_PACKAGE = 'com.bricksearch.bricksearch';

    public function __construct(
        public readonly bool $active,
        public readonly string $name,
        public readonly string $period,
        public readonly int $creditsPerMonth,
        public readonly ?CarbonInterface $startedAt,
        public readonly ?CarbonInterface $expiresAt,
        public readonly ?bool $autoRenew,
        public readonly ?string $platform = null,
        public readonly ?string $productId = null,
    ) {}

    public static function fromUser(?AppUser $user): self
    {
        $tags = is_array($user?->tags) ? $user->tags : [];
        $externalId = (string) ($user?->revenuecat_id ?: $user?->user_id ?: '');
        $member = $user ? AudienceMember::latestForUser($user, $externalId) : null;
        $memberTags = is_array($member?->tags) ? $member->tags : [];
        foreach (['product_id', 'currency', 'country'] as $key) {
            if (! filled($tags[$key] ?? null) && filled($member?->{$key} ?? $memberTags[$key] ?? null)) {
                $tags[$key] = $member->{$key} ?? $memberTags[$key];
            }
        }

        return static::fromTags($tags, (bool) $user?->isActiveSubscriber(), $user?->platform);
    }

    public static function demo(): self
    {
        return new self(
            active: true,
            name: 'Premium',
            period: 'Monthly',
            creditsPerMonth: self::MONTHLY_CREDITS,
            startedAt: now()->startOfMonth(),
            expiresAt: now()->startOfMonth()->addMonth(),
            autoRenew: true,
        );
    }

    public static function forPreview(?AppUser $user): self
    {
        $plan = static::fromUser($user);

        return $plan->active ? $plan : static::demo();
    }

    /**
     * Statement email preview: keep the blue Plan block with this user's dates when we have them.
     */
    public static function forStatementPreview(?AppUser $user): self
    {
        if ($user === null) {
            return static::demo();
        }

        $plan = static::fromUser($user);
        if ($plan->active) {
            return $plan;
        }

        return new self(
            active: true,
            name: $plan->name === 'None' ? 'Premium' : $plan->name,
            period: $plan->period,
            creditsPerMonth: $plan->creditsPerMonth,
            startedAt: $plan->startedAt,
            expiresAt: $plan->expiresAt,
            autoRenew: $plan->autoRenew,
            platform: $plan->platform,
            productId: $plan->productId,
        );
    }

    /**
     * @param  array<string, mixed>  $tags
     */
    public static function fromTags(array $tags, bool $activeFallback = false, ?string $platform = null): self
    {
        $active = SubscriberStatus::isActiveFromTags($tags) || $activeFallback;
        $name = static::planName($tags, $active);
        $period = static::period($tags);

        return new self(
            active: $active,
            name: $name,
            period: $period,
            creditsPerMonth: self::MONTHLY_CREDITS,
            startedAt: static::dateFromTags($tags, [
                'starts_at',
                'current_period_starts_at',
                'subscription_start_date',
                'rc_subscription_start',
                'purchased_at',
                'purchase_date',
                'start_date',
                'subscribed_at',
                'plan_start',
                'original_purchase_date',
                'rc_original_purchase_date',
            ]),
            expiresAt: static::dateFromTags($tags, [
                'expiration_date',
                'expires_date',
                'expiry_date',
                'rc_expiration_date',
                'expiration',
                'plan_expires',
            ]),
            autoRenew: static::autoRenewFromTags($tags),
            platform: static::platformFromTags($tags, $platform),
            productId: static::productIdFromTags($tags),
        );
    }

    public function headline(): string
    {
        return 'Plan: '.$this->name.', '.$this->period;
    }

    public function creditsLine(): string
    {
        return $this->creditsPerMonth.' gifted per month';
    }

    public function startedLabel(): string
    {
        return $this->startedAt?->timezone(config('app.timezone'))->format('j M Y') ?? '—';
    }

    public function expiresLabel(): string
    {
        return $this->expiresAt?->timezone(config('app.timezone'))->format('j M Y') ?? '—';
    }

    public function autoRenewLabel(): string
    {
        return match ($this->autoRenew) {
            true => 'On',
            false => 'Off',
            null => '—',
        };
    }

    /**
     * @return list<array{url: string, label: string}>
     */
    public function autoRenewManageLinks(): array
    {
        if ($this->autoRenew === true) {
            return [];
        }

        $android = $this->androidAutoRenewUrl();

        return match ($this->platform) {
            'ios' => [['url' => self::AUTO_RENEW_IOS_URL, 'label' => 'Turn on auto-renew']],
            'android' => [['url' => $android, 'label' => 'Turn on auto-renew']],
            default => [
                ['url' => self::AUTO_RENEW_IOS_URL, 'label' => 'Turn on auto-renew (iOS)'],
                ['url' => $android, 'label' => 'Turn on auto-renew (Android)'],
            ],
        };
    }

    public function androidAutoRenewUrl(): string
    {
        $query = ['package' => self::ANDROID_PACKAGE];
        if (filled($this->productId)) {
            $query = ['sku' => $this->productId, 'package' => self::ANDROID_PACKAGE];
        }

        return self::AUTO_RENEW_ANDROID_URL.'?'.http_build_query($query);
    }

    public function autoRenewCellHtml(string $linkColor = '#0f6e56'): string
    {
        $html = e($this->autoRenewLabel());
        foreach ($this->autoRenewManageLinks() as $link) {
            $html .= ' <a href="'.e($link['url']).'" target="_blank" rel="noopener" style="color:'.e($linkColor).';text-decoration:underline">'.e($link['label']).'</a>';
        }

        return $html;
    }

    /**
     * @return array<string, mixed>
     */
    public function context(): array
    {
        return [
            'name' => $this->name,
            'period' => $this->period,
            'credits_per_month' => $this->creditsPerMonth,
            'started' => $this->startedLabel(),
            'expires' => $this->expiresLabel(),
            'autorenew' => $this->autoRenewLabel(),
            'auto_renew' => $this->autoRenewLabel(),
            'headline' => $this->headline(),
        ];
    }

    /**
     * @param  array<string, mixed>  $tags
     */
    private static function planName(array $tags, bool $active): string
    {
        $raw = strtolower(trim((string) static::firstTag($tags, ['plan', 'plan_name', 'entitlement', 'product_name'])));
        if ($raw === '' || in_array($raw, ['active', 'true', '1', 'yes'], true)) {
            return $active ? 'Premium' : 'None';
        }
        if (in_array($raw, SubscriberStatus::ACTIVE_PLAN_VALUES, true)) {
            return 'Premium';
        }

        return ucwords(str_replace(['_', '-'], ' ', $raw));
    }

    /**
     * @param  array<string, mixed>  $tags
     */
    private static function period(array $tags): string
    {
        $raw = strtolower(trim((string) static::firstTag($tags, [
            'period_type',
            'billing_period',
            'subscription_period',
            'rc_period_type',
            'product_duration',
            'duration',
        ])));

        $haystack = $raw.' '.strtolower((string) static::firstTag($tags, [
            'product_id',
            'rc_product_id',
            'product',
            'sku',
            'plan',
        ]));

        if (preg_match('/annual|year|yearly|12[\s_-]*month/', $haystack)) {
            return 'Annual';
        }
        if (preg_match('/month/', $haystack)) {
            return 'Monthly';
        }

        return 'Monthly';
    }

    /**
     * @param  array<string, mixed>  $tags
     */
    private static function productIdFromTags(array $tags): ?string
    {
        $value = trim((string) static::firstTag($tags, ['product_id', 'rc_product_id', 'product', 'sku']));
        if ($value === '' || in_array(strtolower($value), ['premium', 'active', 'true', '1'], true)) {
            return null;
        }

        return $value;
    }

    /**
     * @param  array<string, mixed>  $tags
     * @param  list<string>  $keys
     */
    private static function dateFromTags(array $tags, array $keys): ?CarbonInterface
    {
        $value = static::firstTag($tags, $keys);
        if ($value === null || $value === '') {
            return null;
        }

        if (is_numeric($value)) {
            $number = (int) $value;

            return Carbon::createFromTimestamp($number > 9999999999 ? (int) floor($number / 1000) : $number);
        }

        try {
            return Carbon::parse((string) $value);
        } catch (\Throwable) {
            return null;
        }
    }

    /**
     * The subscription store decides the auto-renew link. The profile device is the fallback.
     *
     * @param  array<string, mixed>  $tags
     */
    private static function platformFromTags(array $tags, ?string $profilePlatform): ?string
    {
        return static::normalizePlatform(static::firstTag($tags, ['store', 'rc_store']))
            ?? static::normalizePlatform($profilePlatform)
            ?? static::normalizePlatform(static::firstTag($tags, [
                'platform',
                'device_type',
                'os',
                'device_os',
            ]));
    }

    public static function normalizePlatform(mixed $value): ?string
    {
        $normalized = strtolower(trim((string) $value));
        if ($normalized === '') {
            return null;
        }
        if (in_array($normalized, ['ios', 'iphone', 'ipad', 'safari', 'app_store', 'appstore', 'mac_app_store'], true) || str_contains($normalized, 'ios')) {
            return 'ios';
        }
        if (str_contains($normalized, 'android')
            || in_array($normalized, ['huawei', 'fireos', 'play_store', 'playstore', 'google_play'], true)) {
            return 'android';
        }

        return null;
    }

    /**
     * @param  array<string, mixed>  $tags
     */
    private static function autoRenewFromTags(array $tags): ?bool
    {
        $value = static::firstTag($tags, [
            'will_renew',
            'auto_renew',
            'autorenew',
            'auto_renew_status',
            'rc_will_renew',
        ]);

        if ($value === null || $value === '') {
            return null;
        }

        if (is_bool($value)) {
            return $value;
        }

        $normalized = strtolower(trim((string) $value));

        if (in_array($normalized, ['1', 'true', 'yes', 'on', 'active', 'will_renew'], true)) {
            return true;
        }
        if (in_array($normalized, ['0', 'false', 'no', 'off', 'cancelled', 'canceled', 'will_not_renew'], true)) {
            return false;
        }

        return null;
    }

    /**
     * @param  array<string, mixed>  $tags
     * @param  list<string>  $keys
     */
    private static function firstTag(array $tags, array $keys): mixed
    {
        foreach ($keys as $key) {
            if (array_key_exists($key, $tags) && $tags[$key] !== null && $tags[$key] !== '') {
                return $tags[$key];
            }
        }

        return null;
    }
}
