<?php

namespace App\Services;

use App\Models\AppUser;
use App\Support\LocationCurrency;
use App\Support\SubscriptionPlan;
use Carbon\Carbon;
use Illuminate\Support\Facades\Http;
use RuntimeException;

class RevenueCatService
{
    /** @var array<string, array<string, mixed>|null> */
    private array $customerCache = [];

    /** @var array<string, list<array<string, mixed>>> */
    private array $subscriptionCache = [];

    /** @var array<string, list<array<string, mixed>>|null> */
    private array $transactionCache = [];

    public function isConfigured(): bool
    {
        return (bool) config('revenuecat.enabled');
    }

    /**
     * Resolve BrickSearch firebase / app user id and RevenueCat customer id from OneSignal import data.
     *
     * @param  array<string, string>  $tags
     * @return array{firebase_uid: ?string, revenuecat_id: ?string, points: ?int, points_user_id: ?string, country: ?string, currency: ?string, product_id: ?string}
     */
    public function resolveImportIdentity(?string $onesignalPlayerId, ?string $externalUserId, array $tags): array
    {
        $firebase = $this->firebaseFromTags($tags);
        if ($firebase === null && $externalUserId !== null && $externalUserId !== '' && ! str_starts_with($externalUserId, 'os:')) {
            $firebase = $this->normalizeFirebaseUid($externalUserId);
        }

        $revenueCatId = $this->tagValue($tags, ['revenuecat_id', 'rc_id', 'revenuecat', 'revenuecat_user_id', 'rc_external_id']);
        $customer = null;

        foreach (array_unique(array_filter([$firebase, $revenueCatId, $externalUserId, $onesignalPlayerId])) as $candidate) {
            $customer = $this->customerById($candidate);
            if ($customer !== null) {
                break;
            }
        }

        if ($customer === null && $onesignalPlayerId !== null && $onesignalPlayerId !== '') {
            $customer = $this->customerByOnesignalAttribute($onesignalPlayerId)
                ?? $this->customerBySearch($onesignalPlayerId);
        }

        if ($customer !== null) {
            $revenueCatId = (string) ($customer['id'] ?? $revenueCatId);
            $firebase = $this->firebaseFromCustomer($customer) ?? $firebase;
        }

        $pointsUserId = $firebase ?? $this->normalizeFirebaseUid($revenueCatId);
        $points = null;
        if ($pointsUserId !== null && $pointsUserId !== '') {
            $feed = app(RewardsFeedService::class)->fetchForUser(null, $pointsUserId);
            if (($feed['source'] ?? '') === 'bricksearch') {
                $points = isset($feed['data']['points']) ? (int) $feed['data']['points'] : null;
            }
        }

        $country = $customer !== null ? $this->countryFromCustomer($customer) : null;
        $productId = $customer !== null ? $this->productIdFromCustomer($customer) : null;
        $productId ??= $this->tagValue($tags, ['product_id', 'rc_product_id', 'product']);

        return [
            'firebase_uid' => $firebase,
            'revenuecat_id' => $revenueCatId,
            'points' => $points,
            'points_user_id' => $pointsUserId,
            'country' => $country,
            'currency' => LocationCurrency::codeFromCountry($country),
            'product_id' => $productId,
        ];
    }

    /**
     * @return array<string, mixed>|null
     */
    public function customerById(string $customerId): ?array
    {
        $customerId = trim($customerId);
        if ($customerId === '') {
            return null;
        }

        if (array_key_exists('id:'.$customerId, $this->customerCache)) {
            return $this->customerCache['id:'.$customerId];
        }

        if (! $this->isConfigured()) {
            return $this->customerCache['id:'.$customerId] = null;
        }

        $projectId = (string) config('revenuecat.project_id');
        $encoded = rawurlencode($customerId);
        $response = Http::timeout(12)
            ->withToken((string) config('revenuecat.api_key'))
            ->acceptJson()
            ->get(rtrim((string) config('revenuecat.api_base'), '/')."/projects/{$projectId}/customers/{$encoded}", [
                'expand' => 'attributes',
            ]);

        if ($response->status() === 404) {
            return $this->customerCache['id:'.$customerId] = null;
        }

        if (! $response->successful()) {
            throw new RuntimeException('RevenueCat customer lookup failed (HTTP '.$response->status().').');
        }

        /** @var array<string, mixed> $json */
        $json = $response->json();

        return $this->customerCache['id:'.$customerId] = $json;
    }

    /**
     * @return array<string, mixed>|null
     */
    public function customerByEmail(string $email): ?array
    {
        $email = strtolower(trim($email));
        if ($email === '' || ! filter_var($email, FILTER_VALIDATE_EMAIL)) {
            return null;
        }

        if (! $this->isConfigured()) {
            return null;
        }

        $cacheKey = 'email:'.$email;
        if (array_key_exists($cacheKey, $this->customerCache)) {
            return $this->customerCache[$cacheKey];
        }

        $matches = [];
        foreach ($this->searchCustomerIds($email, 20) as $customerId) {
            $customer = $this->customerById($customerId);
            if ($customer === null) {
                continue;
            }
            $onCustomer = strtolower(trim((string) ($this->emailFromCustomer($customer) ?? '')));
            if ($onCustomer !== $email) {
                continue;
            }
            $matches[] = $customer;
        }

        if ($matches === []) {
            return $this->customerCache[$cacheKey] = null;
        }

        usort($matches, function (array $left, array $right): int {
            return $this->customerSubscriptionScore($right) <=> $this->customerSubscriptionScore($left);
        });

        return $this->customerCache[$cacheKey] = $matches[0];
    }

    /**
     * @param  array<string, mixed>  $customer
     */
    public function onesignalPlayerIdFromCustomer(array $customer): ?string
    {
        foreach ($this->attributeItems($customer) as $attribute) {
            $name = strtolower((string) ($attribute['name'] ?? ''));
            if (! str_contains($name, 'onesignal')) {
                continue;
            }
            $value = trim((string) ($attribute['value'] ?? ''));
            if ($value !== '') {
                return $value;
            }
        }

        return null;
    }

    /**
     * @param  array<string, mixed>  $customer
     */
    public function emailFromCustomer(array $customer): ?string
    {
        foreach (['email', 'last_seen_email'] as $key) {
            $value = trim((string) ($customer[$key] ?? ''));
            if ($value !== '' && filter_var($value, FILTER_VALIDATE_EMAIL)) {
                return $value;
            }
        }

        foreach ($this->attributeItems($customer) as $attribute) {
            $name = strtolower((string) ($attribute['name'] ?? ''));
            if (! in_array($name, ['$email', 'email', 'e-mail', 'bs_email'], true)) {
                continue;
            }
            $value = trim((string) ($attribute['value'] ?? ''));
            if ($value !== '' && filter_var($value, FILTER_VALIDATE_EMAIL)) {
                return $value;
            }
        }

        return null;
    }

    /**
     * @param  array<string, mixed>  $customer
     */
    public function displayNameFromCustomer(array $customer): ?string
    {
        foreach ($this->attributeItems($customer) as $attribute) {
            $name = strtolower((string) ($attribute['name'] ?? ''));
            if (! in_array($name, ['$displayname', 'display_name', 'name', 'bs_name', 'full_name'], true)) {
                continue;
            }
            $value = trim((string) ($attribute['value'] ?? ''));
            if ($value !== '') {
                return $value;
            }
        }

        return null;
    }

    /**
     * @param  array<string, mixed>  $customer
     */
    public function firebaseUidFromCustomer(array $customer): ?string
    {
        return $this->firebaseFromCustomer($customer);
    }

    public function customerBySearch(string $term): ?array
    {
        $term = trim($term);
        if ($term === '' || ! $this->isConfigured()) {
            return null;
        }

        $cacheKey = 'search:'.$term;
        if (array_key_exists($cacheKey, $this->customerCache)) {
            return $this->customerCache[$cacheKey];
        }

        $projectId = (string) config('revenuecat.project_id');
        $response = Http::timeout(12)
            ->withToken((string) config('revenuecat.api_key'))
            ->acceptJson()
            ->get(rtrim((string) config('revenuecat.api_base'), '/')."/projects/{$projectId}/customers", [
                'search' => $term,
                'limit' => 5,
            ]);

        if (! $response->successful()) {
            return $this->customerCache[$cacheKey] = null;
        }

        $items = $response->json('items');
        if (! is_array($items) || $items === []) {
            return $this->customerCache[$cacheKey] = null;
        }

        /** @var array<string, mixed> $first */
        $first = $items[0];
        $id = (string) ($first['id'] ?? '');
        if ($id === '') {
            return $this->customerCache[$cacheKey] = null;
        }

        return $this->customerCache[$cacheKey] = $this->customerById($id) ?? $first;
    }

    /**
     * @return list<string>
     */
    private function searchCustomerIds(string $term, int $limit = 20): array
    {
        $term = trim($term);
        if ($term === '' || ! $this->isConfigured()) {
            return [];
        }

        $projectId = (string) config('revenuecat.project_id');
        $response = Http::timeout(12)
            ->withToken((string) config('revenuecat.api_key'))
            ->acceptJson()
            ->get(rtrim((string) config('revenuecat.api_base'), '/')."/projects/{$projectId}/customers", [
                'search' => $term,
                'limit' => $limit,
            ]);

        if (! $response->successful()) {
            return [];
        }

        $items = $response->json('items');
        if (! is_array($items)) {
            return [];
        }

        $ids = [];
        foreach ($items as $item) {
            if (! is_array($item)) {
                continue;
            }
            $id = trim((string) ($item['id'] ?? ''));
            if ($id !== '') {
                $ids[] = $id;
            }
        }

        return $ids;
    }

    /**
     * @param  array<string, mixed>  $customer
     */
    private function customerSubscriptionScore(array $customer): int
    {
        $best = null;
        foreach ($this->subscriptionsForPlan($customer) as $subscription) {
            $score = $this->subscriptionPlanScore($subscription);
            if ($best === null || $score > $best) {
                $best = $score;
            }
        }

        return $best ?? 0;
    }

    /**
     * @param  array<string, mixed>  $subscription
     */
    private function subscriptionPlanScore(array $subscription): int
    {
        $score = 1;
        if (strtolower((string) ($subscription['environment'] ?? '')) === 'sandbox') {
            $score -= 10000;
        }
        if (($subscription['gives_access'] ?? false) === true) {
            $score += 100;
        }
        $status = strtolower((string) ($subscription['status'] ?? ''));
        if (in_array($status, ['active', 'trialing', 'in_grace_period', 'in_billing_retry'], true)) {
            $score += 10;
        }
        $renew = strtolower(trim((string) ($subscription['auto_renewal_status'] ?? $subscription['will_renew'] ?? '')));
        if (in_array($renew, ['will_renew', 'true', '1'], true)) {
            $score += 5;
        }

        return $score;
    }

    /**
     * Sandbox purchases must not override a production subscription.
     *
     * @param  array<string, mixed>  $customer
     * @return list<array<string, mixed>>
     */
    private function subscriptionsForPlan(array $customer): array
    {
        $items = $this->subscriptionItems($customer);
        $production = array_values(array_filter(
            $items,
            fn (array $subscription): bool => strtolower((string) ($subscription['environment'] ?? '')) !== 'sandbox'
        ));

        return $production !== [] ? $production : $items;
    }

    /**
     * Find a customer whose RevenueCat attribute stores this OneSignal subscription / player id.
     *
     * @return array<string, mixed>|null
     */
    public function customerByOnesignalAttribute(string $onesignalPlayerId): ?array
    {
        $onesignalPlayerId = trim($onesignalPlayerId);
        if ($onesignalPlayerId === '') {
            return null;
        }

        $customer = $this->customerBySearch($onesignalPlayerId);
        if ($customer === null) {
            return null;
        }

        if ($this->customerHasOnesignalAttribute($customer, $onesignalPlayerId)) {
            return $customer;
        }

        return null;
    }

    /**
     * @param  array<string, mixed>  $customer
     */
    private function customerHasOnesignalAttribute(array $customer, string $onesignalPlayerId): bool
    {
        foreach ($this->attributeItems($customer) as $attribute) {
            $name = strtolower((string) ($attribute['name'] ?? ''));
            if (! str_contains($name, 'onesignal')) {
                continue;
            }
            if (trim((string) ($attribute['value'] ?? '')) === $onesignalPlayerId) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param  array<string, mixed>  $customer
     */
    public function countryFromCustomer(array $customer): ?string
    {
        foreach (['country', 'last_seen_country', 'last_seen_app_user_country'] as $key) {
            $value = strtoupper(trim((string) ($customer[$key] ?? '')));
            if (strlen($value) === 2) {
                return $value;
            }
        }

        foreach ($this->attributeItems($customer) as $attribute) {
            $name = strtolower((string) ($attribute['name'] ?? ''));
            if (! in_array($name, ['$ipcountry', 'ipcountry', 'ip_country', 'country', '$country', 'last_seen_country'], true)) {
                continue;
            }
            $value = strtoupper(trim((string) ($attribute['value'] ?? '')));
            if (strlen($value) === 2) {
                return $value;
            }
        }

        return null;
    }

    /**
     * @param  array<string, mixed>  $customer
     */
    /**
     * Map RevenueCat subscription fields into tag keys used by SubscriptionPlan.
     *
     * @param  array<string, mixed>|null  $customer
     * @return array<string, string>
     */
    public function planTagsFromCustomer(?array $customer): array
    {
        if ($customer === null) {
            return [];
        }

        $best = null;
        $bestScore = null;

        foreach ($this->subscriptionsForPlan($customer) as $subscription) {
            $score = $this->subscriptionPlanScore($subscription);
            if ($bestScore === null || $score > $bestScore) {
                $bestScore = $score;
                $best = $subscription;
            }
        }

        if ($best === null) {
            return [];
        }

        $started = $this->latestSubscriptionStartFromCustomer($customer)
            ?? $this->firstSubscriptionValue($best, [
                'starts_at',
                'current_period_starts_at',
                'purchased_at',
                'start_date',
            ]);
        $expires = $this->firstSubscriptionValue($best, [
            'expires_at',
            'current_period_ends_at',
            'expiration_at',
            'expiration_date',
            'renewal_date',
        ]);
        $willRenew = $this->firstSubscriptionValue($best, [
            'auto_renewal_status',
            'will_renew',
            'auto_renew_status',
        ]);
        $productId = trim((string) ($best['product_id'] ?? ''));
        if ($productId === '' && is_array($best['product'] ?? null)) {
            $productId = trim((string) ($best['product']['id'] ?? ''));
        }
        $store = $this->storeForPlatform($customer, trim((string) ($best['store'] ?? '')));

        $tags = array_filter([
            'subscription_status' => (string) ($best['status'] ?? ''),
            'starts_at' => $started,
            'subscription_start_date' => $started,
            'original_purchase_date' => $started,
            'expiration_date' => $expires,
            'will_renew' => $willRenew,
            'product_id' => $productId !== '' ? $productId : null,
            'store' => $store,
            'period_type' => trim((string) ($best['period_type'] ?? $best['billing_period'] ?? '')),
        ], fn ($value) => $value !== null && $value !== '');

        if (($tags['subscription_status'] ?? '') !== ''
            && in_array(strtolower((string) $tags['subscription_status']), ['active', 'in_grace_period', 'in_billing_retry', 'paused'], true)) {
            $tags['is_subscriber'] = 'true';
        }

        return $tags;
    }

    /**
     * Promotional access has no store. Use another production subscription on the same customer.
     *
     * @param  array<string, mixed>  $customer
     */
    private function storeForPlatform(array $customer, string $primaryStore): ?string
    {
        if (SubscriptionPlan::normalizePlatform($primaryStore) !== null) {
            return $primaryStore;
        }

        $fallback = null;
        $fallbackTs = null;
        foreach ($this->subscriptionsForPlan($customer) as $subscription) {
            $store = trim((string) ($subscription['store'] ?? ''));
            if (SubscriptionPlan::normalizePlatform($store) === null) {
                continue;
            }
            if (($subscription['gives_access'] ?? false) === true) {
                return $store;
            }

            $ts = $this->subscriptionTimestamp((string) ($subscription['starts_at'] ?? '')) ?? 0;
            if ($fallback === null || $ts > $fallbackTs) {
                $fallback = $store;
                $fallbackTs = $ts;
            }
        }

        return $fallback;
    }

    public function productIdFromCustomer(array $customer): ?string
    {
        $best = null;
        $bestScore = -1;

        foreach ($this->subscriptionsForPlan($customer) as $subscription) {
            $id = trim((string) ($subscription['product_id'] ?? ''));
            if ($id === '' && is_array($subscription['product'] ?? null)) {
                $id = trim((string) ($subscription['product']['id'] ?? ''));
            }
            if ($id === '') {
                continue;
            }

            $status = strtolower((string) ($subscription['status'] ?? ''));
            $store = strtolower((string) ($subscription['store'] ?? ''));
            $score = 1;
            if (in_array($status, ['active', 'in_grace_period', 'in_billing_retry', 'paused'], true)) {
                $score += 10;
            }
            if (in_array($store, ['play_store', 'play store', 'google_play', 'google play'], true)) {
                $score += 5;
            }
            if ($score > $bestScore) {
                $bestScore = $score;
                $best = $id;
            }
        }

        return $best;
    }

    /**
     * @param  array<string, mixed>  $customer
     * @return list<array<string, mixed>>
     */
    private function subscriptionItems(array $customer): array
    {
        $subscriptions = $customer['subscriptions'] ?? [];
        $items = is_array($subscriptions) ? ($subscriptions['items'] ?? $subscriptions) : [];
        if (is_array($items) && $items !== [] && array_is_list($items)) {
            $parsed = array_values(array_filter($items, 'is_array'));
            $usable = array_filter(
                $parsed,
                fn (array $item) => isset($item['starts_at']) || isset($item['status']) || isset($item['product_id'])
            );
            if ($usable !== []) {
                return array_values($usable);
            }
        }

        $customerId = trim((string) ($customer['id'] ?? ''));
        if ($customerId === '' || ! $this->isConfigured()) {
            return [];
        }

        return $this->subscriptionsByCustomerId($customerId);
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function subscriptionsByCustomerId(string $customerId): array
    {
        if (array_key_exists($customerId, $this->subscriptionCache)) {
            return $this->subscriptionCache[$customerId];
        }

        $projectId = (string) config('revenuecat.project_id');
        $encoded = rawurlencode($customerId);
        $response = Http::timeout(12)
            ->withToken((string) config('revenuecat.api_key'))
            ->acceptJson()
            ->get(rtrim((string) config('revenuecat.api_base'), '/')."/projects/{$projectId}/customers/{$encoded}/subscriptions");

        if (! $response->successful()) {
            return $this->subscriptionCache[$customerId] = [];
        }

        $items = $response->json('items');
        if (! is_array($items)) {
            return $this->subscriptionCache[$customerId] = [];
        }

        return $this->subscriptionCache[$customerId] = array_values(array_filter($items, 'is_array'));
    }

    /**
     * @param  array<string, mixed>  $customer
     */
    private function firebaseFromCustomer(array $customer): ?string
    {
        foreach ($this->attributeItems($customer) as $attribute) {
            $name = strtolower((string) ($attribute['name'] ?? ''));
            if (in_array($name, ['firebase_uid', 'firebase_id', 'firebaseuseruid', '$firebaseappuserid'], true)
                || str_contains($name, 'firebase')) {
                $value = $this->normalizeFirebaseUid((string) ($attribute['value'] ?? ''));
                if ($value !== null) {
                    return $value;
                }
            }
        }

        $id = $this->normalizeFirebaseUid((string) ($customer['id'] ?? ''));

        return $id;
    }

    /**
     * @param  array<string, mixed>  $customer
     * @return list<array<string, mixed>>
     */
    private function attributeItems(array $customer): array
    {
        $attributes = $customer['attributes'] ?? [];
        if (! is_array($attributes)) {
            return [];
        }
        $items = $attributes['items'] ?? [];
        if (! is_array($items)) {
            return [];
        }

        return array_values(array_filter($items, 'is_array'));
    }

    /**
     * @param  array<string, string>  $tags
     */
    private function firebaseFromTags(array $tags): ?string
    {
        $value = $this->tagValue($tags, ['firebase_uid', 'firebase_id', 'firebaseuid', 'uid']);

        return $value !== null ? $this->normalizeFirebaseUid($value) : null;
    }

    /**
     * @param  array<string, string>  $tags
     * @param  list<string>  $keys
     */
    private function tagValue(array $tags, array $keys): ?string
    {
        foreach ($keys as $key) {
            $value = trim((string) ($tags[$key] ?? ''));
            if ($value !== '') {
                return $value;
            }
        }

        return null;
    }

    private function normalizeFirebaseUid(?string $value): ?string
    {
        $value = trim((string) $value);
        if ($value === '' || str_starts_with($value, 'os:')) {
            return null;
        }

        return $value;
    }

    /**
     * Latest subscription period start among RevenueCat subscriptions (prefers active).
     *
     * @param  array<string, mixed>|null  $customer
     */
    public function latestSubscriptionStartFromCustomer(?array $customer): ?string
    {
        if ($customer === null) {
            return null;
        }

        $activeLike = ['active', 'in_grace_period', 'in_billing_retry', 'paused', 'trialing'];
        $latest = $this->latestStartAmongSubscriptions($customer, $activeLike);
        if ($latest !== null) {
            return $latest;
        }

        return $this->latestStartAmongSubscriptions($customer, null);
    }

    /**
     * Earliest production subscription start (tenure), ignoring sandbox unless no production subs exist.
     *
     * @param  array<string, mixed>|null  $customer
     */
    public function earliestProductionSubscriptionStartFromCustomer(?array $customer): ?string
    {
        if ($customer === null) {
            return null;
        }

        return $this->earliestStartAmongSubscriptions($this->subscriptionsForPlan($customer));
    }

    public function subscriptionStartCarbon(?string $startRaw): ?Carbon
    {
        $ts = $this->subscriptionTimestamp(trim((string) $startRaw));
        if ($ts === null) {
            return null;
        }

        return Carbon::createFromTimestamp($ts)->timezone(config('app.timezone'));
    }

    public function subscriptionMonthsFromStartRaw(?string $startRaw, ?Carbon $asOf = null): ?int
    {
        $ts = $this->subscriptionTimestamp(trim((string) $startRaw));
        if ($ts === null) {
            return null;
        }

        $asOf = ($asOf ?? now())->copy()->timezone(config('app.timezone'))->startOfDay();
        $started = Carbon::createFromTimestamp($ts)->timezone(config('app.timezone'))->startOfDay();

        return (int) $started->diffInMonths($asOf);
    }

    /**
     * Resolve the RevenueCat customer for a local app user (email, then revenuecat_id, then firebase user_id).
     *
     * @return array<string, mixed>|null
     */
    public function customerForAppUser(AppUser $user): ?array
    {
        $tags = is_array($user->tags) ? $user->tags : [];

        $email = strtolower(trim((string) ($tags['bs_email'] ?? $tags['email'] ?? '')));
        if ($email !== '' && filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $customer = $this->customerByEmail($email);
            if ($customer !== null) {
                return $customer;
            }
        }

        if (filled($user->revenuecat_id)) {
            $customer = $this->customerById((string) $user->revenuecat_id);
            if ($customer !== null) {
                return $customer;
            }
        }

        if (filled($user->user_id)) {
            return $this->customerById((string) $user->user_id);
        }

        return null;
    }

    /**
     * @param  list<array<string, mixed>>  $subscriptions
     */
    /**
     * @param  list<array<string, mixed>>  $subscriptions
     */
    private function earliestStartAmongSubscriptions(array $subscriptions): ?string
    {
        $bestRaw = null;
        $bestTs = null;

        foreach ($subscriptions as $subscription) {
            $startRaw = $this->firstSubscriptionValue($subscription, [
                'starts_at',
                'purchased_at',
                'start_date',
                'original_purchase_date',
            ]);
            if ($startRaw === null) {
                continue;
            }

            $ts = $this->subscriptionTimestamp($startRaw);
            if ($ts === null) {
                continue;
            }

            if ($bestTs === null || $ts < $bestTs) {
                $bestTs = $ts;
                $bestRaw = $startRaw;
            }
        }

        return $bestRaw;
    }

    /**
     * @param  list<string>|null  $statuses  null = any status
     */
    private function latestStartAmongSubscriptions(array $customer, ?array $statuses): ?string
    {
        $bestRaw = null;
        $bestTs = null;

        foreach ($this->subscriptionsForPlan($customer) as $subscription) {
            if ($statuses !== null) {
                $status = strtolower((string) ($subscription['status'] ?? ''));
                if (! in_array($status, $statuses, true)) {
                    continue;
                }
            }

            $startRaw = $this->firstSubscriptionValue($subscription, [
                'starts_at',
                'current_period_starts_at',
                'purchased_at',
                'start_date',
                'original_purchase_date',
            ]);
            if ($startRaw === null) {
                continue;
            }

            $ts = $this->subscriptionTimestamp($startRaw);
            if ($ts === null) {
                continue;
            }

            if ($bestTs === null || $ts > $bestTs) {
                $bestTs = $ts;
                $bestRaw = $startRaw;
            }
        }

        return $bestRaw;
    }

    private function subscriptionTimestamp(string $raw): ?int
    {
        $raw = trim($raw);
        if ($raw === '') {
            return null;
        }

        if (ctype_digit($raw)) {
            $number = (int) $raw;

            return $number > 9999999999 ? (int) floor($number / 1000) : $number;
        }

        try {
            return Carbon::parse($raw)->getTimestamp();
        } catch (\Throwable) {
            return null;
        }
    }

    /**
     * @param  array<string, mixed>  $subscription
     * @param  list<string>  $keys
     */
    private function firstSubscriptionValue(array $subscription, array $keys): ?string
    {
        foreach ($keys as $key) {
            $value = trim((string) ($subscription[$key] ?? ''));
            if ($value !== '') {
                return $value;
            }
        }

        return null;
    }

    /**
     * Production subscriptions for a customer payload, falling back to sandbox
     * only when the customer has no production subscriptions.
     *
     * @param  array<string, mixed>  $customer
     * @return list<array<string, mixed>>
     */
    public function subscriptionsForCustomer(array $customer): array
    {
        return $this->subscriptionsForPlan($customer);
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function subscriptionsForCustomerId(string $customerId): array
    {
        return $this->subscriptionsByCustomerId($customerId);
    }

    /**
     * The subscription RevenueCat currently treats as the customer's plan.
     *
     * @param  array<string, mixed>  $customer
     * @return array<string, mixed>|null
     */
    public function bestSubscriptionForCustomer(array $customer): ?array
    {
        $best = null;
        $bestScore = null;
        foreach ($this->subscriptionsForPlan($customer) as $subscription) {
            $score = $this->subscriptionPlanScore($subscription);
            if ($bestScore === null || $score > $bestScore) {
                $bestScore = $score;
                $best = $subscription;
            }
        }

        return $best;
    }

    /**
     * v2 subscription transactions. Null when the endpoint is missing or errors,
     * so callers can fall back to the subscription object itself.
     *
     * @return list<array<string, mixed>>|null
     */
    public function subscriptionTransactions(string $subscriptionId): ?array
    {
        $subscriptionId = trim($subscriptionId);
        if ($subscriptionId === '' || ! $this->isConfigured()) {
            return null;
        }

        if (array_key_exists($subscriptionId, $this->transactionCache)) {
            return $this->transactionCache[$subscriptionId];
        }

        $projectId = (string) config('revenuecat.project_id');
        $url = rtrim((string) config('revenuecat.api_base'), '/').'/projects/'.$projectId.'/subscriptions/'.rawurlencode($subscriptionId).'/transactions';
        $items = [];

        for ($page = 0; $page < 20 && $url !== ''; $page++) {
            $response = Http::timeout(12)
                ->withToken((string) config('revenuecat.api_key'))
                ->acceptJson()
                ->get($url);

            if ($response->status() === 404 || ! $response->successful()) {
                return $this->transactionCache[$subscriptionId] = null;
            }

            $batch = $response->json('items');
            if (! is_array($batch)) {
                $batch = $response->json('transactions');
            }
            if (! is_array($batch)) {
                return $this->transactionCache[$subscriptionId] = null;
            }

            foreach ($batch as $item) {
                if (is_array($item)) {
                    $items[] = $item;
                }
            }

            $next = $response->json('next_page');
            $url = is_string($next) ? trim($next) : '';
        }

        return $this->transactionCache[$subscriptionId] = $items;
    }

    public function planTypeForProduct(?string $productId, ?string $periodHint = null): string
    {
        $productId = trim((string) $productId);
        $annualIds = array_values(array_filter(array_map(
            'trim',
            explode(',', (string) config('revenuecat.annual_product_ids', ''))
        )));
        if ($productId !== '' && in_array($productId, $annualIds, true)) {
            return 'annual';
        }

        $haystack = strtolower(trim((string) $periodHint.' '.$productId));
        if (preg_match('/annual|year|yearly|12[\s_-]*month/', $haystack)) {
            return 'annual';
        }

        return 'monthly';
    }

    public function carbonFromRevenueCatTime(mixed $value): ?Carbon
    {
        if ($value instanceof Carbon) {
            return $value->copy();
        }
        if ($value === null || $value === '') {
            return null;
        }

        if (is_int($value) || (is_string($value) && ctype_digit($value))) {
            $number = (int) $value;
            $seconds = $number > 9999999999 ? (int) floor($number / 1000) : $number;

            return Carbon::createFromTimestampUTC($seconds);
        }

        $timestamp = $this->subscriptionTimestamp(trim((string) $value));
        if ($timestamp === null) {
            return null;
        }

        return Carbon::createFromTimestampUTC($timestamp);
    }
}
