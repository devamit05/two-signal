<?php

namespace App\Http\Controllers;

use App\Models\LocalAudience;
use App\Services\ComposerAssistant;
use App\Support\LocalAudienceMapper;
use App\Support\OneSignalNamedUsers;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ComposerAssistantController extends Controller
{
    public function store(Request $request, ComposerAssistant $assistant): JsonResponse|StreamedResponse
    {
        if (! $assistant->isConfigured()) {
            return response()->json([
                'error' => 'Claude is not configured. Add ANTHROPIC_API_KEY to .env.',
            ], 503);
        }

        $data = $request->validate([
            'message' => ['required', 'string', 'max:4000'],
            'history' => ['nullable', 'array', 'max:20'],
            'history.*.role' => ['required', 'in:user,assistant'],
            'history.*.content' => ['required', 'string', 'max:8000'],
        ]);

        if ($request->headers->get('X-Composer-Stream') === '1') {
            return $this->stream($assistant, $data);
        }

        try {
            set_time_limit(90);
            $result = $assistant->chat($data['message'], $data['history'] ?? []);
        } catch (\Throwable $e) {
            report($e);

            return response()->json([
                'error' => $e->getMessage() !== '' ? $e->getMessage() : 'The composer failed. Try again in a moment.',
            ], 502);
        }

        return response()->json($result);
    }

    /**
     * @param  array{message: string, history?: list<array{role: string, content: string}>}  $data
     */
    private function stream(ComposerAssistant $assistant, array $data): StreamedResponse
    {
        return response()->stream(function () use ($assistant, $data) {
            @ini_set('zlib.output_compression', '0');
            @ini_set('implicit_flush', '1');
            set_time_limit(0);

            $emit = function (string $event, array $payload): void {
                echo ':'.str_repeat(' ', 8192)."\n";
                echo 'event: '.$event."\n";
                echo 'data: '.json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)."\n\n";
                if (PHP_SAPI === 'cli') {
                    return;
                }
                while (ob_get_level() > 0) {
                    @ob_end_flush();
                }
                flush();
            };

            $emit('ping', ['ok' => true]);

            try {
                $result = $assistant->streamChat(
                    $data['message'],
                    $data['history'] ?? [],
                    fn () => $emit('ping', ['ok' => true])
                );
                $emit('result', $result);
            } catch (\Throwable $e) {
                report($e);
                $emit('error', [
                    'error' => $e->getMessage() !== '' ? $e->getMessage() : 'The composer failed. Try again in a moment.',
                ]);
            }
        }, 200, [
            'Content-Type' => 'text/event-stream; charset=UTF-8',
            'Cache-Control' => 'no-cache, no-transform',
            'X-Accel-Buffering' => 'no',
        ]);
    }

    public function open(Request $request, ComposerAssistant $assistant): RedirectResponse
    {
        $data = $request->validate([
            'channel' => ['required', 'in:push,email'],
            'name' => ['nullable', 'string', 'max:255'],
            'heading' => ['nullable', 'string', 'max:2000'],
            'subject' => ['nullable', 'string', 'max:2000'],
            'body' => ['required', 'string'],
            'url' => ['nullable', 'string', 'max:2048'],
            'image_url' => ['nullable', 'string', 'max:2048'],
            'from_name' => ['nullable', 'string', 'max:255'],
            'segment_keys' => ['nullable', 'array'],
            'segment_keys.*' => ['string'],
            'tag_filters' => ['nullable', 'array'],
            'tag_filters.*.key' => ['nullable', 'string', 'max:255'],
            'tag_filters.*.value' => ['nullable', 'string', 'max:255'],
            'filters' => ['nullable', 'array'],
            'filters.*.parameter' => ['nullable', 'string'],
            'filters.*.relation' => ['nullable', 'string'],
            'filters.*.value' => ['nullable', 'string', 'max:255'],
            'filters.*.tag_key' => ['nullable', 'string', 'max:128'],
            'filters.*.operator' => ['nullable', 'string', 'in:AND,OR'],
            'target_mode' => ['nullable', 'in:segments,individual'],
            'individual_lookup' => ['nullable', 'string', 'max:255'],
            'individual_user_id' => ['nullable', 'integer'],
        ]);

        $channel = $data['channel'];
        $filters = $assistant->resolveFilterRows($data['filters'] ?? []);
        $tagFilters = array_values(array_filter(
            (array) ($data['tag_filters'] ?? []),
            fn ($row) => is_array($row) && filled($row['key'] ?? null) && filled($row['value'] ?? null)
        ));
        $incomingKeys = array_values(array_filter(array_map('strval', (array) ($data['segment_keys'] ?? []))));
        if ($channel === 'email') {
            $localised = LocalAudienceMapper::localise($incomingKeys, $tagFilters);
            $incomingKeys = $localised['segment_keys'];
            $tagFilters = $localised['tag_filters'];
        }
        $mapped = $assistant->applyLocalFilters(
            $assistant->resolveSegmentKeys($incomingKeys, $channel),
            $tagFilters,
            $filters
        );
        $segmentKeys = $mapped['segment_keys'];
        $tagFilters = $mapped['tag_filters'];

        $notice = 'Draft loaded from the AI composer. Review the audience and copy before sending.';
        if ($mapped['unmapped'] !== []) {
            $notice .= ' '.implode(' ', $mapped['unmapped']);
        }

        $input = [
            'name' => $data['name'] ?? null,
            'heading' => $data['heading'] ?? null,
            'subject' => $data['subject'] ?? null,
            'body' => $data['body'],
            'url' => filled($data['url'] ?? null) ? $data['url'] : null,
            'image_url' => filled($data['image_url'] ?? null) ? $data['image_url'] : null,
            'from_name' => $data['from_name'] ?? 'BrickSearch',
            'target_mode' => $data['target_mode'] ?? 'segments',
            'individual_lookup' => $data['individual_lookup'] ?? '',
            'individual_user_id' => $data['individual_user_id'] ?? '',
            'segment_keys' => $segmentKeys,
            'tag_filters' => $tagFilters !== [] ? $tagFilters : [['key' => '', 'value' => '']],
        ];

        $route = $channel === 'email' ? 'email.create' : 'push.create';

        return redirect()
            ->route($route)
            ->withInput($input)
            ->with('success', $notice);
    }

    public function openSegment(Request $request, ComposerAssistant $assistant): RedirectResponse
    {
        $data = $request->validate([
            'source' => ['nullable', 'in:local,onesignal'],
            'channel' => ['nullable', 'in:push,email'],
            'name' => ['required', 'string', 'max:128'],
            'description' => ['nullable', 'string', 'max:255'],
            'segment_keys' => ['nullable', 'array'],
            'segment_keys.*' => ['string'],
            'tag_filters' => ['nullable', 'array'],
            'tag_filters.*.key' => ['nullable', 'string', 'max:255'],
            'tag_filters.*.value' => ['nullable', 'string', 'max:255'],
            'filters' => ['nullable', 'array'],
            'filters.*.parameter' => ['nullable', 'string'],
            'filters.*.relation' => ['nullable', 'string'],
            'filters.*.value' => ['nullable', 'string', 'max:255'],
            'filters.*.tag_key' => ['nullable', 'string', 'max:128'],
            'filters.*.operator' => ['nullable', 'string', 'in:AND,OR'],
        ]);

        $segment = $assistant->normalizeSegmentDraft($data);
        if ($assistant->segmentDraftIsEmpty($segment)) {
            return redirect()
                ->route('segments.index')
                ->with('error', 'That audience had no usable local filters or OneSignal rules.');
        }

        if ($segment['source'] === 'onesignal') {
            return redirect()
                ->route('segments.index')
                ->withInput([
                    'name' => $segment['name'],
                    'description' => $segment['description'],
                    'filters' => $segment['filters'],
                ])
                ->with('success', 'OneSignal segment drafted. This is push-only — Resend cannot email it. Check the filters, then click Create segment.');
        }

        $saved = LocalAudience::query()->create([
            'name' => $segment['name'],
            'description' => $segment['description'] !== '' ? $segment['description'] : null,
            'segment_keys' => $segment['segment_keys'],
            'tag_filters' => $segment['tag_filters'],
        ]);

        $refreshes = OneSignalNamedUsers::hasNameTag($saved->tags());
        $notice = 'Saved Twosignal audience “'.$saved->name.'” locally. It was not created in OneSignal. ';
        $notice .= $refreshes
            ? 'Opening it refreshes who is included from OneSignal. Sends use that saved list.'
            : 'Open it whenever you want to email with Resend or send a push.';

        if ($request->boolean('save_only') || ! in_array($data['channel'] ?? '', ['push', 'email'], true)) {
            return redirect()
                ->route('segments.index')
                ->with('success', $notice);
        }

        $channel = $data['channel'] === 'push' ? 'push' : 'email';
        $route = $channel === 'push' ? 'push.create' : 'email.create';

        return redirect()
            ->route($route, ['audience' => $saved->id])
            ->withInput([
                'name' => $saved->name,
                'target_mode' => 'segments',
                'segment_keys' => $saved->keys(),
                'tag_filters' => $saved->tags() !== [] ? $saved->tags() : [['key' => '', 'value' => '']],
            ])
            ->with('success', $notice);
    }
}
