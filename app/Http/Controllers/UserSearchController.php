<?php

namespace App\Http\Controllers;

use App\Models\AppUser;
use App\Models\AudienceMember;
use App\Services\AppUserOneSignalSync;
use App\Services\OneSignalService;
use App\Support\IndividualAudience;
use App\Support\OneSignalNamedUsers;
use App\Support\PreviewAudienceUsers;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Schema;

class UserSearchController extends Controller
{
    public function __invoke(
        Request $request,
        OneSignalService $oneSignal,
        OneSignalNamedUsers $namedUsers,
        AppUserOneSignalSync $importer,
    ): JsonResponse {
        $data = $request->validate(array_merge([
            'q' => ['nullable', 'string', 'max:255'],
            'limit' => ['nullable', 'integer', 'min:1', 'max:50'],
        ], PreviewAudienceUsers::validationRules()));

        $q = trim((string) ($data['q'] ?? ''));
        $limit = (int) ($data['limit'] ?? 20);

        if (PreviewAudienceUsers::hasScope($data)) {
            return response()->json([
                'users' => $this->scopedUsers($data, $q, $limit, $importer)->map(fn (AppUser $u) => $this->formatUser($u))->values(),
            ]);
        }

        if ($q === '') {
            $users = AppUser::query()
                ->select(['id', 'name', 'user_id', 'tags'])
                ->orderBy('name')
                ->limit($limit)
                ->get();
        } else {
            $exact = IndividualAudience::findByLookup($q);
            $users = AppUser::query()
                ->select(['id', 'name', 'user_id', 'tags'])
                ->search($q)
                ->orderBy('name')
                ->limit($limit)
                ->get();

            if ($exact && ! $users->contains('id', $exact->id)) {
                $users = $users->prepend($exact)->take($limit)->values();
            }

            if (filter_var($q, FILTER_VALIDATE_EMAIL)) {
                $email = strtolower($q);
                $hasExactEmail = $users->contains(
                    fn (AppUser $u) => strtolower((string) ($u->tags['bs_email'] ?? '')) === $email
                );
                if (! $hasExactEmail) {
                    $imported = $importer->importByLookup($q);
                    if ($imported && ! $users->contains('id', $imported->id)) {
                        $users = $users->prepend($imported)->take($limit)->values();
                    }
                }
            }

            if ($users->count() < $limit) {
                $users = $this->mergeImportedMembers($users, $q, $limit, $importer);
            }

            if ($users->count() < $limit && $oneSignal->isConfigured() && mb_strlen($q) >= 4) {
                $users = $this->mergeOneSignalHits($users, $q, $limit, $namedUsers, $importer);
            }

            if ($users->isEmpty()) {
                $imported = $importer->importByLookup($q);
                if ($imported) {
                    $users = collect([$imported]);
                }
            }
        }

        return response()->json([
            'users' => $users->map(fn (AppUser $u) => $this->formatUser($u))->values(),
        ]);
    }

    /**
     * @param  array<string, mixed>  $data
     * @return Collection<int, AppUser>
     */
    private function scopedUsers(array $data, string $q, int $limit, AppUserOneSignalSync $importer): Collection
    {
        if (($data['target_mode'] ?? 'segments') === 'individual') {
            $users = PreviewAudienceUsers::sample($data, 1, $q !== '' ? $q : null);
            if ($users->isEmpty() && $q !== '') {
                $imported = $importer->importByLookup($q);
                if ($imported) {
                    $users = collect([$imported]);
                }
            }

            return $users->take($limit)->values();
        }

        $users = PreviewAudienceUsers::sample($data, $limit, $q !== '' ? $q : null);
        if ($q !== '' && $users->isEmpty() && filter_var($q, FILTER_VALIDATE_EMAIL)) {
            $imported = $importer->importByLookup($q);
            if ($imported && PreviewAudienceUsers::allowsUser($data, $imported)) {
                $users = collect([$imported]);
            }
        }

        return $users;
    }

    /**
     * @param  Collection<int, AppUser>  $users
     * @return Collection<int, AppUser>
     */
    private function mergeImportedMembers(Collection $users, string $q, int $limit, AppUserOneSignalSync $importer): Collection
    {
        if (! Schema::hasTable('audience_members')) {
            return $users;
        }

        $existingIds = $users->pluck('id')->all();
        $members = AudienceMember::query()
            ->search($q)
            ->orderByDesc('updated_at')
            ->limit(max(5, $limit))
            ->get();

        foreach ($members as $member) {
            if ($users->count() >= $limit) {
                break;
            }

            $imported = $importer->upsertFromAudienceMember($member, false);
            if ($imported === null || in_array($imported->id, $existingIds, true)) {
                continue;
            }

            $users->push($imported);
            $existingIds[] = $imported->id;
        }

        return $users->sortBy('name')->values()->take($limit);
    }

    /**
     * @param  Collection<int, AppUser>  $users
     * @return Collection<int, AppUser>
     */
    private function mergeOneSignalHits(
        Collection $users,
        string $q,
        int $limit,
        OneSignalNamedUsers $namedUsers,
        AppUserOneSignalSync $importer,
    ): Collection {
        $existingIds = $users->pluck('id')->all();
        $hits = $namedUsers->searchByText($q, max(5, $limit - $users->count()));
        $built = $namedUsers->membersFromHits($hits);

        foreach ($built['members'] as $payload) {
            if ($users->count() >= $limit) {
                break;
            }

            $imported = $importer->upsertFromMemberPayload($payload, false);
            if ($imported === null || in_array($imported->id, $existingIds, true)) {
                continue;
            }

            $users->push($imported);
            $existingIds[] = $imported->id;
        }

        return $users->sortBy('name')->values()->take($limit);
    }

    /**
     * @return array{id: int, label: string, name: string, email: string, user_id: ?string}
     */
    private function formatUser(AppUser $u): array
    {
        $parts = array_filter([
            $u->displayName(),
            ! empty($u->tags['bs_email']) ? (string) $u->tags['bs_email'] : null,
            $u->user_id ? '('.$u->user_id.')' : null,
        ]);

        return [
            'id' => $u->id,
            'label' => implode(' — ', $parts),
            'name' => $u->displayName(),
            'email' => (string) ($u->tags['bs_email'] ?? ''),
            'user_id' => $u->user_id,
        ];
    }
}
