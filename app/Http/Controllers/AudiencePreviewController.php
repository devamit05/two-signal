<?php

namespace App\Http\Controllers;

use App\Models\LocalAudience;
use App\Services\OneSignalService;
use App\Support\IndividualAudience;
use App\Support\MessageAudience;
use App\Support\OneSignalNamedUsers;
use App\Services\OneSignalSubscriptionMirror;
use App\Support\OneSignalSegmentCatalog;
use App\Support\SegmentCatalog;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

class AudiencePreviewController extends Controller
{
    public function __invoke(Request $request): JsonResponse
    {
        $data = $request->validate([
            'target_mode' => ['nullable', 'in:segments,individual'],
            'segment_keys' => ['nullable', 'array'],
            'segment_keys.*' => ['string'],
            'tag_filters' => ['nullable', 'array'],
            'tag_filters.*.key' => ['nullable', 'string'],
            'tag_filters.*.value' => ['nullable', 'string'],
            'individual_lookup' => ['nullable', 'string', 'max:255'],
            'individual_user_id' => ['nullable', 'integer', 'exists:app_users,id'],
            'local_audience_id' => ['nullable', 'integer', MessageAudience::localAudienceIdRule()],
        ]);

        if (($data['target_mode'] ?? 'segments') === 'individual') {
            $resolved = IndividualAudience::resolve(
                $data['individual_lookup'] ?? null,
                isset($data['individual_user_id']) ? (int) $data['individual_user_id'] : null,
            );

            $canDeliver = $resolved['onesignal_ids'] !== []
                || $resolved['external_ids'] !== []
                || $resolved['emails'] !== [];

            return response()->json([
                'count' => ($resolved['error'] || ! $canDeliver) ? 0 : 1,
                'label' => $resolved['error'] ?: $resolved['label'],
                'target_mode' => 'individual',
                'error' => $resolved['error'],
                'count_mode' => 'exact',
            ]);
        }

        $keys = array_values(array_unique($data['segment_keys'] ?? ['all']));
        if ($keys === []) {
            $keys = ['all'];
        }

        foreach ($keys as $key) {
            $ok = SegmentCatalog::find($key) !== null
                || (OneSignalSegmentCatalog::isOneSignalKey($key) && OneSignalSegmentCatalog::find($key));
            if (! $ok) {
                throw ValidationException::withMessages([
                    'segment_keys' => 'Invalid segment: '.$key,
                ]);
            }
        }

        if (OneSignalSegmentCatalog::hasOneSignalKeys($keys)) {
            $names = OneSignalSegmentCatalog::namesFromKeys($keys);

            return response()->json([
                'count' => null,
                'label' => 'OneSignal: '.implode(' or ', $names),
                'segments' => $keys,
                'tag_filters' => [],
                'target_mode' => 'segments',
                'count_mode' => 'onesignal',
                'explain' => 'Membership is resolved by OneSignal at send time (included_segments). Multiple OneSignal segments are OR’d.',
            ]);
        }

        $tagFilters = SegmentCatalog::normalizeTagFilters($data['tag_filters'] ?? []);
        $frozen = isset($data['local_audience_id'])
            ? LocalAudience::query()->find($data['local_audience_id'])
            : null;
        if (OneSignalNamedUsers::hasNameTag($tagFilters)
            && app(OneSignalService::class)->isConfigured()
            && ! $frozen?->isFrozen()
            && app(OneSignalSubscriptionMirror::class)->isReady()) {
            try {
                $resolved = app(OneSignalNamedUsers::class)->resolve($keys, $tagFilters);

                return response()->json([
                    'count' => (int) ($resolved['member_count'] ?? 0),
                    'label' => SegmentCatalog::audienceLabel($keys, $tagFilters),
                    'segments' => $keys,
                    'tag_filters' => $tagFilters,
                    'target_mode' => 'segments',
                    'count_mode' => 'exact',
                    'explain' => 'Count from the local OneSignal mirror. Refresh the saved audience to materialize members for send.',
                ]);
            } catch (\Throwable $e) {
                report($e);
            }
        }

        if (OneSignalNamedUsers::hasNameTag($tagFilters) && app(OneSignalService::class)->isConfigured() && ! $frozen?->isFrozen()) {
            return response()->json([
                'count' => null,
                'label' => SegmentCatalog::audienceLabel($keys, $tagFilters),
                'segments' => $keys,
                'tag_filters' => $tagFilters,
                'target_mode' => 'segments',
                'count_mode' => 'onesignal',
                'explain' => 'Run php artisan onesignal:mirror-subscriptions --full, then refresh this audience from Segments.',
            ]);
        }

        if ($frozen?->isFrozen() && MessageAudience::sameRules($frozen->keys(), $keys, $frozen->tags(), $tagFilters)) {
            return response()->json([
                'count' => $frozen->matchCount(),
                'label' => $frozen->name,
                'segments' => $keys,
                'tag_filters' => $tagFilters,
                'target_mode' => 'segments',
                'count_mode' => 'exact',
                'explain' => 'Last refresh from OneSignal, matched to app_users. Opening the audience updates it.',
            ]);
        }

        $count = SegmentCatalog::intersectionCount($keys, $tagFilters);

        return response()->json([
            'count' => $count,
            'label' => SegmentCatalog::audienceLabel($keys, $tagFilters),
            'segments' => $keys,
            'tag_filters' => $tagFilters,
            'target_mode' => 'segments',
            'count_mode' => 'exact',
        ]);
    }
}
