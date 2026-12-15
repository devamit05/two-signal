<?php

namespace App\Support;

use App\Models\AppUser;
use App\Services\AppUserOneSignalSync;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;

class PreviewUserSelection
{
    /**
     * @return array{users: Collection<int, AppUser>, selected_id: ?int}
     */
    /**
     * @param  array<string, mixed>  $audienceDefaults
     * @return array{users: Collection<int, AppUser>, selected_id: ?int}
     */
    public static function forCompose(Request $request, array $audienceDefaults = []): array
    {
        $audience = PreviewAudienceUsers::audienceFromRequest($request, $audienceDefaults);
        $users = PreviewAudienceUsers::sample($audience, 25);
        $selectedId = null;

        $previewId = old('preview_user_id');
        if ($previewId) {
            $user = AppUser::query()->find((int) $previewId);
            if ($user && PreviewAudienceUsers::allowsUser($audience, $user)) {
                if (! $users->contains('id', $user->id)) {
                    $users->prepend($user);
                }
                $selectedId = (int) $user->id;
            }
        }

        if ($selectedId === null) {
            $resolved = PreviewAudienceUsers::resolvePreviewUser($audience);
            if ($resolved) {
                if (! $users->contains('id', $resolved->id)) {
                    $users->prepend($resolved);
                }
                $selectedId = (int) $resolved->id;
            }
        }

        $users = $users->unique('id')->values();

        if ($selectedId === null && $users->isNotEmpty()) {
            $selectedId = (int) $users->first()->id;
        }

        return [
            'users' => $users,
            'selected_id' => $selectedId,
        ];
    }

    public static function hydrate(AppUser $user): AppUser
    {
        return app(AppUserOneSignalSync::class)->hydrateForPreview($user);
    }
}
