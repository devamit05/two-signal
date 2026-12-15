<?php

namespace App\Console\Commands;

use App\Models\AppUser;
use App\Services\OneSignalService;
use App\Support\AppUserAudience;
use App\Support\SegmentCatalog;
use App\Support\SubscriberStatus;
use Carbon\Carbon;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Builder;
use Throwable;

class SyncAppUsersFromOneSignal extends Command
{
    protected $signature = 'users:sync-onesignal
                            {--limit=0 : Max users to sync (0 = all)}
                            {--delay=1.1 : Seconds between OneSignal view calls (rate limit ~1/sec)}
                            {--only-missing : Only users missing last_seen / platform / tags beyond bs_email}
                            {--user= : Sync a single app_users.user_id (firebase uid)}
                            {--dry-run : Show what would be updated without writing}';

    protected $description = 'Update app_users fields from the OneSignal View User API (tags, platform, first/last seen, email)';

    public function handle(OneSignalService $oneSignal): int
    {
        set_time_limit(0);

        if (! $oneSignal->isConfigured()) {
            $this->error('OneSignal credentials are missing. Set ONESIGNAL_APP_ID and ONESIGNAL_REST_API_KEY in .env.');

            return self::FAILURE;
        }

        $limit = max(0, (int) $this->option('limit'));
        $delayMs = (int) round(max(0, (float) $this->option('delay')) * 1000);
        $dryRun = (bool) $this->option('dry-run');
        $onlyMissing = (bool) $this->option('only-missing');
        $singleUserId = trim((string) $this->option('user'));

        $query = AppUser::query()->orderBy('id');

        if ($singleUserId !== '') {
            $query->where('user_id', $singleUserId);
        }

        if ($onlyMissing) {
            $query->where(function (Builder $q) {
                $q->whereNull('last_seen')
                    ->orWhereNull('first_seen')
                    ->orWhereNull('platform')
                    ->orWhereNull('tags')
                    ->orWhere('tags', '=', '[]')
                    ->orWhere('tags', '=', '{}');
            });
        }

        // Need either onesignal_id or user_id (external_id) to look up.
        $query->where(function (Builder $q) {
            $q->where(function (Builder $inner) {
                $inner->whereNotNull('onesignal_id')->where('onesignal_id', '!=', '');
            })->orWhere(function (Builder $inner) {
                $inner->whereNotNull('user_id')->where('user_id', '!=', '');
            });
        });

        $total = (clone $query)->count();
        if ($limit > 0) {
            $query->limit($limit);
            $total = min($total, $limit);
        }

        if ($total === 0) {
            $this->warn('No matching app_users to sync.');

            return self::SUCCESS;
        }

        $this->info("Syncing {$total} user(s) from OneSignal".($dryRun ? ' (dry-run)' : '').'...');
        $this->info('Delay between API calls: '.($delayMs / 1000).'s');

        $updated = 0;
        $notFound = 0;
        $skipped = 0;
        $errors = 0;
        $processed = 0;

        $bar = $this->output->createProgressBar($total);
        $bar->start();

        foreach ($query->cursor() as $appUser) {
            /** @var AppUser $appUser */
            $processed++;

            try {
                $remote = $this->fetchUser($oneSignal, $appUser);

                if ($remote === null) {
                    $notFound++;
                    $bar->advance();
                    $this->throttle($delayMs, $processed < $total);

                    continue;
                }

                $changes = $this->mapUpdates($appUser, $remote);

                if ($changes === []) {
                    $skipped++;
                    $bar->advance();
                    $this->throttle($delayMs, $processed < $total);

                    continue;
                }

                if ($dryRun) {
                    $this->newLine();
                    $this->line("  [dry-run] {$appUser->user_id}: ".json_encode($changes));
                } else {
                    $appUser->fill($changes);
                    $appUser->save();
                }

                $updated++;
            } catch (Throwable $e) {
                $errors++;
                if ($errors <= 25) {
                    $this->newLine();
                    $this->warn("  {$appUser->user_id}: {$e->getMessage()}");
                }
            }

            $bar->advance();
            $this->throttle($delayMs, $processed < $total);
        }

        $bar->finish();
        $this->newLine(2);

        $this->table(
            ['Metric', 'Count'],
            [
                ['Processed', $processed],
                ['Updated', $updated],
                ['Unchanged', $skipped],
                ['Not found in OneSignal', $notFound],
                ['Errors', $errors],
            ]
        );

        $this->info('OneSignal sync complete.');

        SegmentCatalog::flushTagCache();
        AppUserAudience::flushThemeCache();

        return $errors > 0 && $updated === 0 ? self::FAILURE : self::SUCCESS;
    }

    /**
     * Prefer onesignal_id; fall back to external_id = firebase user_id.
     *
     * @return array<string, mixed>|null
     */
    private function fetchUser(OneSignalService $oneSignal, AppUser $appUser): ?array
    {
        $onesignalId = trim((string) ($appUser->onesignal_id ?? ''));
        if ($onesignalId !== '') {
            $byOnesignal = $oneSignal->viewUserOrNull('onesignal_id', $onesignalId);
            if ($byOnesignal !== null) {
                return $byOnesignal;
            }

            // Rate-limit before fallback lookup
            usleep(1100 * 1000);
        }

        $externalId = trim((string) ($appUser->user_id ?? ''));
        if ($externalId !== '') {
            return $oneSignal->viewUserOrNull('external_id', $externalId);
        }

        return null;
    }

    /**
     * Map OneSignal View User payload → app_users columns.
     * Does not overwrite collection / wishlist unless those appear in tags.
     * Sets is_subscriber from RevenueCat / subscription tags when present.
     *
     * @param  array<string, mixed>  $remote
     * @return array<string, mixed>
     */
    private function mapUpdates(AppUser $appUser, array $remote): array
    {
        $properties = is_array($remote['properties'] ?? null) ? $remote['properties'] : [];
        $identity = is_array($remote['identity'] ?? null) ? $remote['identity'] : [];
        $subscriptions = is_array($remote['subscriptions'] ?? null) ? $remote['subscriptions'] : [];

        $remoteTags = is_array($properties['tags'] ?? null) ? $properties['tags'] : [];
        $existingTags = is_array($appUser->tags) ? $appUser->tags : [];

        $emailFromSub = $this->emailFromSubscriptions($subscriptions);
        $mergedTags = array_merge($existingTags, $this->normalizeTags($remoteTags));

        if ($emailFromSub !== null && (! isset($mergedTags['bs_email']) || $mergedTags['bs_email'] === '')) {
            $mergedTags['bs_email'] = $emailFromSub;
        }

        if (! isset($mergedTags['name']) && filled($appUser->name)) {
            $mergedTags['name'] = $appUser->name;
        }

        $changes = [];

        $remoteOnesignalId = trim((string) ($identity['onesignal_id'] ?? ''));
        if ($remoteOnesignalId !== '' && $remoteOnesignalId !== (string) $appUser->onesignal_id) {
            $changes['onesignal_id'] = $remoteOnesignalId;
        }

        $firstActive = $this->timestampFromUnix($properties['first_active'] ?? null);
        if ($firstActive !== null && $appUser->first_seen === null) {
            $changes['first_seen'] = $firstActive;
        } elseif ($firstActive !== null && $appUser->first_seen !== null) {
            // Keep earliest first_seen
            if ($firstActive->lt($appUser->first_seen)) {
                $changes['first_seen'] = $firstActive;
            }
        }

        $lastActive = $this->timestampFromUnix($properties['last_active'] ?? null);
        if ($lastActive !== null) {
            if ($appUser->last_seen === null || $lastActive->gt($appUser->last_seen)) {
                $changes['last_seen'] = $lastActive;
            }
        }

        $platform = $this->platformFromSubscriptions($subscriptions);
        if ($platform !== null && $platform !== $appUser->platform) {
            $changes['platform'] = $platform;
        }

        $nameFromTags = isset($mergedTags['name']) ? trim((string) $mergedTags['name']) : '';
        if ($nameFromTags !== '' && (! filled($appUser->name) || $appUser->name === $appUser->user_id)) {
            $changes['name'] = $nameFromTags;
        }

        // Optional tag → local field bridges when present in OneSignal tags
        $theme = $this->tagString($mergedTags, ['favourite_theme', 'favorite_theme', 'theme']);
        if ($theme !== null && $theme !== (string) $appUser->favourite_theme) {
            $changes['favourite_theme'] = $theme;
        }

        $revenueCat = $this->tagString($mergedTags, ['revenuecat_id', 'rc_id', 'revenuecat', 'revenuecat_user_id', 'rc_external_id']);
        if ($revenueCat !== null && $revenueCat !== (string) $appUser->revenuecat_id) {
            $changes['revenuecat_id'] = $revenueCat;
        }

        $isSubscriber = SubscriberStatus::isActiveFromTags($mergedTags);
        if ((bool) $appUser->is_subscriber !== $isSubscriber) {
            $changes['is_subscriber'] = $isSubscriber;
        }

        if ($this->tagsDiffer($existingTags, $mergedTags)) {
            $changes['tags'] = $mergedTags;
        }

        return $changes;
    }

    /**
     * @param  list<array<string, mixed>>  $subscriptions
     */
    private function emailFromSubscriptions(array $subscriptions): ?string
    {
        foreach ($subscriptions as $sub) {
            $type = strtolower((string) ($sub['type'] ?? ''));
            if ($type !== 'email') {
                continue;
            }
            $token = trim((string) ($sub['token'] ?? ''));
            if ($token !== '' && filter_var($token, FILTER_VALIDATE_EMAIL)) {
                return $token;
            }
        }

        return null;
    }

    /**
     * @param  list<array<string, mixed>>  $subscriptions
     */
    private function platformFromSubscriptions(array $subscriptions): ?string
    {
        foreach ($subscriptions as $sub) {
            $type = strtolower((string) ($sub['type'] ?? ''));
            if (str_contains($type, 'ios') || $type === 'safari') {
                return 'ios';
            }
            if (str_contains($type, 'android') || str_contains($type, 'huawei') || str_contains($type, 'fireos')) {
                return 'android';
            }
        }

        return null;
    }

    /**
     * @param  array<string, mixed>  $tags
     * @return array<string, mixed>
     */
    private function normalizeTags(array $tags): array
    {
        $out = [];
        foreach ($tags as $key => $value) {
            if (! is_string($key) || $key === '') {
                continue;
            }
            if (is_bool($value)) {
                $out[$key] = $value ? 'true' : 'false';
            } elseif (is_scalar($value) || $value === null) {
                $out[$key] = $value === null ? null : (string) $value;
            }
        }

        return $out;
    }

    /**
     * @param  array<string, mixed>  $tags
     * @param  list<string>  $keys
     */
    private function tagString(array $tags, array $keys): ?string
    {
        foreach ($keys as $key) {
            if (! array_key_exists($key, $tags)) {
                continue;
            }
            $value = trim((string) $tags[$key]);
            if ($value !== '') {
                return $value;
            }
        }

        return null;
    }

    private function timestampFromUnix(mixed $value): ?Carbon
    {
        if ($value === null || $value === '' || $value === 0 || $value === '0') {
            return null;
        }

        if (! is_numeric($value)) {
            return null;
        }

        $unix = (int) $value;
        if ($unix <= 0) {
            return null;
        }

        return Carbon::createFromTimestamp($unix);
    }

    /**
     * @param  array<string, mixed>  $a
     * @param  array<string, mixed>  $b
     */
    private function tagsDiffer(array $a, array $b): bool
    {
        ksort($a);
        ksort($b);

        return json_encode($a) !== json_encode($b);
    }

    private function throttle(int $delayMs, bool $shouldWait): void
    {
        if ($shouldWait && $delayMs > 0) {
            usleep($delayMs * 1000);
        }
    }
}
