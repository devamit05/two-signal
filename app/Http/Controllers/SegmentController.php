<?php

namespace App\Http\Controllers;

use App\Models\AppUser;
use App\Models\AudienceMember;
use App\Models\LocalAudience;
use App\Services\ComposerAssistant;
use App\Services\OneSignalService;
use App\Services\OneSignalSubscriptionMirror;
use App\Support\BackgroundCommand;
use App\Support\ChannelReadiness;
use App\Support\OneSignalNamedUsers;
use App\Support\OneSignalSegmentCatalog;
use App\Support\OneSignalSegmentParameters;
use App\Support\SegmentCatalog;
use App\Support\SupabaseAudiences;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\View\View;
use RuntimeException;
use Throwable;

class SegmentController extends Controller
{
    public function members(Request $request): View
    {
        $audience = null;
        if ($request->filled('audience')) {
            try {
                $audience = LocalAudience::query()->findOrFail($request->integer('audience'));
            } catch (Throwable $e) {
                report($e);
                abort($e instanceof ModelNotFoundException ? 404 : 500, 'Could not load that audience.');
            }
            $keys = $audience->keys();
            $tags = $audience->tags();
        } else {
            $keys = array_values(array_unique(array_filter(array_map(
                'strval',
                (array) $request->input('segment_keys', [])
            ))));
            $tags = SegmentCatalog::normalizeTagFilters($request->input('tag_filters', []));
            if ($keys === [] && $tags === []) {
                $keys = ['all'];
            }
        }

        $search = trim($request->string('q')->toString());
        $onesignalOnly = OneSignalSegmentCatalog::hasOneSignalKeys($keys);
        $localKeys = array_values(array_filter(
            $keys,
            fn (string $key) => ! OneSignalSegmentCatalog::isOneSignalKey($key)
        ));
        $names = $onesignalOnly ? OneSignalSegmentCatalog::namesFromKeys($keys) : [];
        $rules = $onesignalOnly && $tags === []
            ? 'OneSignal: '.implode(', ', $names !== [] ? $names : $keys)
            : SegmentCatalog::audienceLabel($localKeys !== [] ? $localKeys : ['all'], $tags);

        $users = null;
        $audienceMembers = null;
        $needsRefresh = false;
        $saveFirst = false;
        $matchError = null;
        $matchedFromOneSignal = $audience?->refreshesFromOneSignal() ?? false;
        $loadingMembers = $audience && Cache::get('segment_refresh.'.$audience->id.'.status') === 'running';
        if (! $onesignalOnly) {
            try {
                $query = null;
                if ($audience && $audience->refreshesFromOneSignal() && SupabaseAudiences::membersTableReady()) {
                    $audienceMembers = $audience->members()
                        ->search($search !== '' ? $search : null)
                        ->orderByDesc('id')
                        ->paginate(30)
                        ->withQueryString();
                    $needsRefresh = $audienceMembers->total() === 0;
                } elseif ($audience) {
                    $query = SegmentCatalog::queryIntersection($audience->keys(), $audience->tags());
                } elseif (OneSignalNamedUsers::hasNameTag($tags) && app(OneSignalService::class)->isConfigured()) {
                    $saveFirst = true;
                    $query = AppUser::query()->whereRaw('1 = 0');
                } else {
                    $query = SegmentCatalog::queryIntersection($keys, $tags);
                }

                if ($query !== null) {
                    $users = $query
                        ->search($search !== '' ? $search : null)
                        ->orderByDesc('last_seen')
                        ->paginate(30)
                        ->withQueryString();
                }
            } catch (Throwable $e) {
                report($e);
                $matchError = $e->getMessage() !== '' ? $e->getMessage() : 'Could not load this audience.';
                $audienceMembers = null;
                $users = AppUser::query()->whereRaw('1 = 0')->paginate(30);
            }
        }

        try {
            $tagColumns = $audienceMembers ? static::safeTagColumns() : [];
        } catch (Throwable $e) {
            report($e);
            $tagColumns = [];
            $matchError ??= 'Could not read audience member columns.';
        }

        return view('segments.members', [
            'audience' => $audience,
            'keys' => $keys,
            'tags' => $tags,
            'search' => $search,
            'onesignalOnly' => $onesignalOnly,
            'title' => $audience?->name ?: 'Matching users',
            'rules' => $audience ? $audience->audienceLabel() : $rules,
            'users' => $users,
            'audienceMembers' => $audienceMembers,
            'tagColumns' => $tagColumns,
            'matchedFromOneSignal' => $matchedFromOneSignal,
            'needsRefresh' => $needsRefresh,
            'saveFirst' => $saveFirst,
            'matchError' => $matchError,
            'loadingMembers' => $loadingMembers,
            'channelReadiness' => ChannelReadiness::forPeople($audienceMembers ?? $users ?? []),
        ]);
    }

    public function refreshMembers(LocalAudience $audience, OneSignalService $oneSignal): RedirectResponse
    {
        $back = redirect()->route('segments.members', ['audience' => $audience->id]);

        if (! $audience->refreshesFromOneSignal()) {
            return $back->with('error', 'This audience already uses the local database. Refresh is for name lists matched from OneSignal.');
        }

        if (! $oneSignal->isConfigured()) {
            return $back->with('error', 'Set ONESIGNAL_APP_ID and ONESIGNAL_REST_API_KEY before refreshing a name audience.');
        }

        if (! SupabaseAudiences::membersTableReady()) {
            return redirect()
                ->route('segments.index')
                ->with('error', 'Audience member storage is not ready. Run php artisan migrate.');
        }

        Cache::forget('segment_refresh.'.$audience->id.'.status');
        Cache::forget('segment_refresh.'.$audience->id.'.message');

        if (! app(OneSignalSubscriptionMirror::class)->isReady()) {
            return $back->with('error', 'The local subscription mirror is empty, so there is nothing to query yet.');
        }

        try {
            $resolved = $audience->refreshFromOneSignal($oneSignal);
        } catch (Throwable $e) {
            report($e);

            return $back->with('error', $e->getMessage() !== '' ? $e->getMessage() : 'Could not load this segment.');
        }

        $count = (int) ($resolved['member_count'] ?? 0);

        return $back->with('success', $count.' '.str('person')->plural($count).' loaded from the local mirror.');
    }

    public function refreshStatus(LocalAudience $audience): JsonResponse
    {
        $key = 'segment_refresh.'.$audience->id;

        return response()->json([
            'status' => (string) Cache::get($key.'.status', 'ready'),
            'message' => (string) Cache::get($key.'.message', ''),
        ]);
    }

    public function index(OneSignalService $oneSignal): View
    {
        try {
            $localAudiences = SupabaseAudiences::audiencesTableReady()
                ? LocalAudience::query()->latest()->get()
                : collect();
        } catch (Throwable $e) {
            report($e);
            $localAudiences = collect();
        }
        $cachedCounts = Cache::get('segment_catalog.with_counts');
        $segmentsWarming = ! is_array($cachedCounts);
        if ($segmentsWarming && Cache::add('segment_page.warming', 1, 900)) {
            BackgroundCommand::start('segments:warm-page');
        }
        $localSegments = collect(is_array($cachedCounts) ? $cachedCounts : SegmentCatalog::all())
            ->map(fn (array $segment) => $segment + [
                'users' => $segment['users'] ?? null,
                'with_onesignal' => $segment['with_onesignal'] ?? null,
            ])
            ->groupBy('group');
        $tagKeys = SegmentCatalog::cachedTagKeys();
        $tagSamples = Cache::get('segment_catalog.tag_key_samples');
        $tagSamples = is_array($tagSamples) ? $tagSamples : [];

        $fetched = [
            'segments' => OneSignalSegmentCatalog::cached(),
            'error' => Cache::get('segment_page.error'),
        ];
        $groupOrder = ['Region', 'Platform', 'Engagement', 'Subscription', 'Custom'];
        $oneSignalSegments = collect($fetched['segments'])
            ->groupBy('group')
            ->sortBy(function ($items, $group) use ($groupOrder) {
                $idx = array_search($group, $groupOrder, true);

                return $idx === false ? 100 : $idx;
            });
        $oneSignalError = $fetched['error'];
        $oneSignalConfigured = $oneSignal->isConfigured();
        $parameterOptions = $segmentsWarming
            ? OneSignalSegmentParameters::builtinOptions()
            : OneSignalSegmentParameters::options();
        $parameterGroups = [];
        foreach ($parameterOptions as $option) {
            $parameterGroups[$option['group']][] = $option;
        }
        $parameterMeta = collect($parameterOptions)
            ->keyBy('id')
            ->map(fn (array $o) => [
                'relations' => $o['relations'],
                'value_mode' => $o['value_mode'],
                'hint' => $o['hint'],
                'sample_values' => $o['sample_values'],
                'needs_tag_key' => $o['id'] === 'db:tag:custom',
            ]);

        return view('segments.index', compact(
            'localAudiences',
            'localSegments',
            'oneSignalSegments',
            'oneSignalError',
            'oneSignalConfigured',
            'tagKeys',
            'tagSamples',
            'parameterGroups',
            'parameterMeta',
            'segmentsWarming',
        ));
    }

    public function backgroundStatus(): JsonResponse
    {
        $error = (string) Cache::get('segment_page.error', '');
        $ready = is_array(Cache::get('segment_catalog.with_counts'));

        return response()->json([
            'status' => $ready ? 'ready' : ($error !== '' ? 'failed' : 'running'),
            'message' => $error,
        ]);
    }

    public function store(Request $request, ComposerAssistant $assistant): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:128'],
            'description' => ['nullable', 'string', 'max:255'],
            'filters' => ['required', 'array', 'min:1'],
            'filters.*.parameter' => ['nullable', 'string'],
            'filters.*.relation' => ['nullable', 'string'],
            'filters.*.value' => ['nullable', 'string', 'max:255'],
            'filters.*.tag_key' => ['nullable', 'string', 'max:128'],
            'filters.*.operator' => ['nullable', 'string', 'in:AND,OR'],
        ]);

        $segment = $assistant->applyLocalFilters([], [], $data['filters'] ?? []);

        try {
            $saved = LocalAudience::query()->create([
                'name' => trim($data['name']),
                'description' => filled($data['description'] ?? null) ? $data['description'] : null,
                'segment_keys' => $segment['segment_keys'],
                'tag_filters' => $segment['tag_filters'],
            ]);
        } catch (Throwable $e) {
            return redirect()
                ->route('segments.index')
                ->withInput()
                ->with('error', 'Could not save the segment locally: '.$e->getMessage());
        }

        $database = (string) config('database.connections.'.config('database.default').'.database');
        $msg = 'Saved “'.$saved->name.'” in '.$database.' (segments id '.$saved->id.'). '
            .'It is stored locally and does not count toward OneSignal’s 20-segment limit.';
        if ($saved->refreshesFromOneSignal() && app(OneSignalSubscriptionMirror::class)->isReady()) {
            try {
                $loaded = $saved->refreshFromOneSignal();
                $count = (int) ($loaded['member_count'] ?? 0);
                $msg .= ' Loaded '.$count.' '.str('person')->plural($count).' from the local mirror.';
            } catch (Throwable $e) {
                report($e);
                $msg .= ' The local mirror could not be queried: '.$e->getMessage();
            }
        }
        if ($segment['unmapped'] !== []) {
            $msg .= ' '.implode(' ', $segment['unmapped']);
        }

        return redirect()
            ->route('segments.index')
            ->with('success', $msg);
    }

    public function destroyLocal(LocalAudience $audience): RedirectResponse
    {
        $name = $audience->name;
        $audience->delete();

        return redirect()
            ->route('segments.index')
            ->with('success', 'Deleted Twosignal audience “'.$name.'”.');
    }

    public function destroy(Request $request, OneSignalService $oneSignal, string $segmentId): RedirectResponse
    {
        if (! $oneSignal->isConfigured()) {
            return redirect()
                ->route('segments.index')
                ->with('error', 'OneSignal is not configured.');
        }

        $segmentId = trim($segmentId);
        $segment = OneSignalSegmentCatalog::find(OneSignalSegmentCatalog::keyForId($segmentId), $oneSignal);
        if ($segment && ! empty($segment['read_only'])) {
            return redirect()
                ->route('segments.index')
                ->with('error', '“'.$segment['name'].'” is read-only and cannot be deleted via API.');
        }

        $name = $segment['name'] ?? $segmentId;

        try {
            $oneSignal->deleteSegment($segmentId);
            OneSignalSegmentCatalog::flushCache();

            return redirect()
                ->route('segments.index')
                ->with('success', 'Deleted OneSignal segment “'.$name.'”.');
        } catch (RuntimeException $e) {
            return redirect()
                ->route('segments.index')
                ->with('error', $e->getMessage());
        } catch (Throwable $e) {
            return redirect()
                ->route('segments.index')
                ->with('error', 'Could not delete segment: '.$e->getMessage());
        }
    }

    /**
     * @return list<string>
     */
    private static function safeTagColumns(): array
    {
        try {
            return AudienceMember::tagColumns();
        } catch (Throwable) {
            return [];
        }
    }

    public function refresh(OneSignalService $oneSignal): RedirectResponse
    {
        OneSignalSegmentCatalog::flushCache();

        $fetched = OneSignalSegmentCatalog::tryAll($oneSignal);
        if ($fetched['error']) {
            return redirect()
                ->route('segments.index')
                ->with('error', 'Could not refresh OneSignal segments: '.$fetched['error']);
        }

        $count = count($fetched['segments']);

        return redirect()
            ->route('segments.index')
            ->with('success', "Loaded {$count} OneSignal segment".($count === 1 ? '' : 's').'.');
    }
}
