<?php

namespace App\Support;

use App\Models\AppUser;
use App\Services\AppUserOneSignalSync;
use Illuminate\Support\Facades\DB;

class IndividualAudience
{
    /**
     * Resolve a single recipient from an ID or email lookup string.
     *
     * @return array{
     *   user: ?AppUser,
     *   label: string,
     *   onesignal_ids: list<string>,
     *   external_ids: list<string>,
     *   emails: list<string>,
     *   error: ?string
     * }
     */
    public static function resolve(?string $lookup, ?int $appUserId = null): array
    {
        $lookup = trim((string) $lookup);
        $user = null;

        if ($lookup !== '') {
            $user = static::findByLookup($lookup);
        }

        if (! $user && $appUserId) {
            $user = AppUser::query()->find($appUserId);
        }

        if (! $user && $lookup === '' && ! $appUserId) {
            return [
                'user' => null,
                'label' => 'Individual',
                'onesignal_ids' => [],
                'external_ids' => [],
                'emails' => [],
                'error' => 'Enter a user ID or email.',
            ];
        }

        if (! $user) {
            if (filter_var($lookup, FILTER_VALIDATE_EMAIL)) {
                $user = app(AppUserOneSignalSync::class)->importByLookup($lookup);
                if ($user) {
                    return static::resolve(null, $user->id);
                }

                return [
                    'user' => null,
                    'label' => 'Email: '.$lookup,
                    'onesignal_ids' => [],
                    'external_ids' => [],
                    'emails' => [$lookup],
                    'error' => null,
                ];
            }

            $sync = app(AppUserOneSignalSync::class);
            if ($lookup !== '' && $sync->lookupWarrantsRemoteImport($lookup)) {
                $user = $sync->importByLookup($lookup);
                if ($user) {
                    return static::resolve(null, $user->id);
                }
            }

            return [
                'user' => null,
                'label' => 'Individual',
                'onesignal_ids' => [],
                'external_ids' => [],
                'emails' => [],
                'error' => 'No user found for “'.$lookup.'”.',
            ];
        }

        $email = (string) ($user->tags['bs_email'] ?? '');
        $onesignalId = trim((string) ($user->onesignal_id ?? ''));
        $externalId = trim((string) ($user->revenuecat_id ?: $user->user_id ?: ''));

        $labelParts = array_filter([
            $user->displayName(),
            $email !== '' ? $email : null,
            $user->user_id ? 'id:'.$user->user_id : null,
        ]);

        return [
            'user' => $user,
            'label' => 'Individual: '.implode(' · ', $labelParts),
            'onesignal_ids' => $onesignalId !== '' ? [$onesignalId] : [],
            'external_ids' => $externalId !== '' ? [$externalId] : [],
            'emails' => $email !== '' ? [$email] : [],
            'error' => null,
        ];
    }

    public static function findByLookup(string $lookup): ?AppUser
    {
        $lookup = trim($lookup);

        if ($lookup === '') {
            return null;
        }

        if (ctype_digit($lookup)) {
            $byId = AppUser::query()->find((int) $lookup);
            if ($byId) {
                return $byId;
            }
        }

        $exact = AppUser::query()
            ->where('user_id', $lookup)
            ->orWhere('onesignal_id', $lookup)
            ->orWhere('revenuecat_id', $lookup)
            ->first();

        if ($exact) {
            return $exact;
        }

        if (filter_var($lookup, FILTER_VALIDATE_EMAIL)) {
            $byEmail = static::findByEmail($lookup);
            if ($byEmail) {
                return $byEmail;
            }
        } else {
            // Partial name / id search — prefer unique match.
            $matches = AppUser::query()
                ->where(function ($q) use ($lookup) {
                    $q->where('name', 'like', '%'.$lookup.'%')
                        ->orWhere('user_id', 'like', '%'.$lookup.'%');
                })
                ->limit(5)
                ->get();

            if ($matches->count() === 1) {
                return $matches->first();
            }

            $byEmail = static::findByEmail($lookup);
            if ($byEmail) {
                return $byEmail;
            }
        }

        return null;
    }

    public static function findByEmail(string $email): ?AppUser
    {
        $email = strtolower(trim($email));
        $driver = DB::connection()->getDriverName();

        $query = AppUser::query()->whereNotNull('tags');

        if ($driver === 'sqlite') {
            $query->whereRaw('lower(json_extract(tags, ?)) = ?', ['$.bs_email', $email]);
        } elseif ($driver === 'pgsql') {
            $query->whereRaw('lower(tags->>?) = ?', ['bs_email', $email]);
        } else {
            $query->whereRaw('lower(JSON_UNQUOTE(JSON_EXTRACT(tags, ?))) = ?', ['$.bs_email', $email]);
        }

        return $query->first();
    }

    /**
     * @param  array{user: ?AppUser, label: string, onesignal_ids: list<string>, external_ids: list<string>, emails: list<string>, error: ?string}  $resolved
     * @return list<array{key: string, label: string, group: string}>
     */
    public static function audienceParts(array $resolved): array
    {
        return [[
            'key' => 'individual',
            'label' => $resolved['label'],
            'group' => 'Individual',
        ]];
    }
}
