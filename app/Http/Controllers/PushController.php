<?php

namespace App\Http\Controllers;

use App\Models\LocalAudience;
use App\Models\MessageTemplate;
use App\Models\NotificationCampaign;
use App\Services\Fcm\FcmCampaignSender;
use App\Services\OneSignalService;
use App\Support\DataFeedCatalog;
use App\Support\DynamicValueCatalog;
use App\Support\LocalAudienceCompose;
use App\Support\MessageAudience;
use App\Support\MessagePersonalizer;
use App\Support\OneSignalSegmentCatalog;
use App\Support\PreviewUserSelection;
use App\Support\SegmentCatalog;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use Illuminate\View\View;

class PushController extends Controller
{
    public function create(Request $request): View
    {
        $oneSignalSegments = OneSignalSegmentCatalog::grouped();
        $dataFeeds = DataFeedCatalog::all();
        $propertyTokens = DataFeedCatalog::basePropertyTokens();
        $dynamicValues = DynamicValueCatalog::active();
        $targetMode = old('target_mode', 'segments');
        $individualLookup = old('individual_lookup', '');
        $individualUserId = old('individual_user_id', '');
        $channel = 'push';
        $preselect = old('segment_keys', array_values(array_filter([
            $request->string('segment')->toString() ?: null,
        ])) ?: ['all']);
        if (! is_array($preselect) || $preselect === []) {
            $preselect = ['all'];
        }
        $preselectTags = old('tag_filters', [['key' => '', 'value' => '']]);
        [$preselect, $preselectTags] = LocalAudience::prefillFromRequest($request, $preselect, $preselectTags);
        $segments = SegmentCatalog::groupedForSelection(is_array($preselect) ? $preselect : []);
        $tagKeys = collect(is_array($preselectTags) ? $preselectTags : [])
            ->pluck('key')
            ->filter()
            ->unique()
            ->values()
            ->all();
        $tagSamples = [];
        $matchCount = null;
        $localAudienceId = old('local_audience_id');
        if (! $localAudienceId && $request->filled('audience') && ! $request->old()) {
            $localAudienceId = $request->integer('audience');
        }
        $frozenAudience = $localAudienceId ? LocalAudience::query()->find($localAudienceId) : null;
        $audienceBinding = LocalAudienceCompose::binding(
            $frozenAudience,
            $frozenAudience && ! $request->old(),
        );
        $localAudienceId = $audienceBinding['local_audience_id'];
        $matchCount = $audienceBinding['match_count'];
        $previewPick = PreviewUserSelection::forCompose($request, [
            'target_mode' => $targetMode,
            'segment_keys' => $preselect,
            'tag_filters' => $preselectTags,
            'individual_lookup' => $individualLookup,
            'individual_user_id' => $individualUserId,
            'local_audience_id' => $localAudienceId,
        ]);
        $previewUsers = $previewPick['users'];
        $previewUserId = old('preview_user_id', $previewPick['selected_id']);
        $individualUsers = $previewUsers;
        $pushTemplates = MessageTemplate::query()
            ->where('channel', 'push')
            ->latest()
            ->limit(50)
            ->get();
        $fromTemplate = null;
        if ($request->filled('template') && ! $request->old()) {
            $fromTemplate = MessageTemplate::query()
                ->where('channel', 'push')
                ->find($request->integer('template'));
        }
        $customizeMessage = $fromTemplate === null
            || $request->boolean('customize')
            || old('customize_message')
            || ($fromTemplate !== null && (
                trim((string) $fromTemplate->heading) === ''
                || trim((string) $fromTemplate->body) === ''
            ));

        return view('push.create', compact(
            'segments',
            'oneSignalSegments',
            'tagKeys',
            'tagSamples',
            'dataFeeds',
            'propertyTokens',
            'dynamicValues',
            'previewUsers',
            'previewUserId',
            'individualUsers',
            'targetMode',
            'individualLookup',
            'individualUserId',
            'channel',
            'preselect',
            'preselectTags',
            'matchCount',
            'localAudienceId',
            'pushTemplates',
            'fromTemplate',
            'customizeMessage',
        ));
    }

    public function confirm(Request $request): View|RedirectResponse
    {
        $data = $request->validate(MessageAudience::pushRules());
        $audience = MessageAudience::resolve($data, 'push');

        $dataFeeds = DataFeedCatalog::aliasesReferencedIn(
            DynamicValueCatalog::expandAliases($data['heading']),
            DynamicValueCatalog::expandAliases($data['body']),
            DynamicValueCatalog::expandAliases($data['url'] ?? '')
        );

        return view('messages.confirm', [
            'channel' => 'push',
            'data' => $data,
            'audience' => $audience,
            'dataFeeds' => $dataFeeds,
            'fields' => MessageAudience::formPayload($request),
            'publishRoute' => route('push.store'),
            'editRoute' => route('push.revise'),
        ]);
    }

    public function revise(Request $request): RedirectResponse
    {
        return redirect()
            ->route('push.create')
            ->withInput($request->except(['_token', 'confirmed']));
    }

    public function store(Request $request, OneSignalService $oneSignal): RedirectResponse
    {
        $data = $request->validate(MessageAudience::pushRules());

        if (! $request->boolean('confirmed')) {
            return $this->confirm($request);
        }

        $audience = MessageAudience::resolve($data, 'push');

        $sendAfter = ! empty($data['send_after'] ?? null)
            ? date('c', strtotime($data['send_after']))
            : null;

        $templateId = filled($data['onesignal_template_id'] ?? null)
            ? trim((string) $data['onesignal_template_id'])
            : null;

        $needsFeed = MessagePersonalizer::needsLocalPersonalization(
            $data['heading'],
            $data['body'],
            $data['url'] ?? ''
        );

        if ($needsFeed && ! empty($audience['is_onesignal_segments'])) {
            return redirect()
                ->route('push.create')
                ->withInput($request->except(['_token', 'confirmed']))
                ->with('error', 'BrickSearch feed personalization needs local user IDs. Use Twosignal filters for feed personalization, or OneSignal Liquid/templates with OneSignal segments.');
        }

        $audienceSummary = ! empty($audience['is_onesignal_segments'])
            ? $audience['audience_label'].' · OneSignal resolves recipients'
            : $audience['audience_label'].' · '.$audience['recipient_count'].' recipients';

        $campaign = NotificationCampaign::create([
            'channel' => 'push',
            'name' => ($data['name'] ?? null) ?: $data['heading'],
            'heading' => $data['heading'],
            'body' => $data['body'],
            'audience' => $audienceSummary,
            'segment' => implode(',', $audience['segment_keys']),
            'status' => 'queued',
            'scheduled_at' => $sendAfter ? Carbon::parse($data['send_after']) : null,
            'payload' => [],
        ]);

        if ($request->boolean('save_as_template')) {
            MessageTemplate::create([
                'name' => ($data['template_name'] ?? null) ?: $data['heading'],
                'channel' => 'push',
                'heading' => $data['heading'],
                'body' => $data['body'],
                'url' => $data['url'] ?? null,
                'image_url' => filled($data['image_url'] ?? null) ? trim((string) $data['image_url']) : null,
            ]);
        }

        try {
            if (config('push.driver') === 'fcm') {
                $result = app(FcmCampaignSender::class)->send($campaign, $audience, [
                    'heading' => $data['heading'],
                    'body' => $data['body'],
                    'url' => $data['url'] ?? null,
                    'image_url' => filled($data['image_url'] ?? null) ? trim((string) $data['image_url']) : null,
                    'template_id' => $templateId,
                ], $sendAfter);

                $msg = ($sendAfter ? 'Push scheduled' : 'Push queued')
                    .' · '.$result['fcm_devices'].' FCM '.Str::plural('device', $result['fcm_devices']);
                if ($result['onesignal'] > 0) {
                    $msg .= ' · '.$result['onesignal'].' still via OneSignal';
                }

                return redirect()
                    ->route('history.show', $campaign)
                    ->with('success', $msg);
            }

            if ($needsFeed) {
                $users = MessagePersonalizer::recipients($audience);
                if ($users->isEmpty()) {
                    throw new \RuntimeException('No local users to personalize feed values for.');
                }

                $sent = 0;
                $lastResponse = [];
                $feedStatuses = [];

                foreach ($users as $user) {
                    if (! $user->onesignal_id) {
                        continue;
                    }

                    $rendered = MessagePersonalizer::renderForUser($user, [
                        'heading' => $data['heading'],
                        'body' => $data['body'],
                        'url' => $data['url'] ?? null,
                    ]);
                    $feedStatuses[] = $rendered['feed_status'];

                    $payload = $oneSignal->buildAudiencePush(
                        heading: $rendered['heading'] ?? $data['heading'],
                        content: $rendered['body'] ?? $data['body'],
                        segments: $audience['segments'],
                        onesignalIds: [$user->onesignal_id],
                        url: $rendered['url'] ?? null,
                        sendAfter: $sendAfter,
                        templateId: $templateId,
                        dataFeedAliases: ['rewards'],
                        imageUrl: filled($data['image_url'] ?? null) ? trim((string) $data['image_url']) : null,
                    );

                    $lastResponse = $oneSignal->createNotification($payload);
                    $sent++;
                }

                $campaign->update([
                    'onesignal_id' => $lastResponse['id'] ?? null,
                    'status' => $sendAfter ? 'scheduled' : 'sent',
                    'sent_at' => $sendAfter ? null : now(),
                    'recipients' => $sent,
                    'payload' => ['mode' => 'personalized_feed', 'feed_statuses' => array_unique($feedStatuses)],
                    'response' => $lastResponse,
                ]);

                $msg = ($sendAfter ? 'Push scheduled' : 'Push sent')
                    .' to '.$sent.' '
                    .Str::plural('person', $sent)
                    .' · personalized from BrickSearch feed · '.$audience['audience_label'];
            } else {
                $payload = $oneSignal->buildAudiencePush(
                    heading: DynamicValueCatalog::expandAliases($data['heading']),
                    content: DynamicValueCatalog::expandAliases($data['body']),
                    segments: $audience['segments'],
                    onesignalIds: $audience['onesignal_ids'],
                    url: ($data['url'] ?? null) ? DynamicValueCatalog::expandAliases($data['url']) : null,
                    sendAfter: $sendAfter,
                    templateId: $templateId,
                    externalIds: $audience['external_ids'],
                    includedSegments: $audience['included_segments'] ?? [],
                    imageUrl: filled($data['image_url'] ?? null) ? trim((string) $data['image_url']) : null,
                );

                $response = $oneSignal->createNotification($payload);
                $campaign->update([
                    'onesignal_id' => $response['id'] ?? null,
                    'status' => $sendAfter ? 'scheduled' : 'sent',
                    'sent_at' => $sendAfter ? null : now(),
                    'recipients' => $response['recipients'] ?? $audience['recipient_count'],
                    'payload' => $payload,
                    'response' => $response,
                ]);

                $msg = ($sendAfter ? 'Push scheduled' : 'Push sent')
                    .' · '.$audience['audience_label']
                    .(! empty($audience['is_onesignal_segments'])
                        ? ' · recipients resolved by OneSignal'
                        : ' to '.$audience['recipient_count'].' '.Str::plural('person', $audience['recipient_count']));
            }

            return redirect()
                ->route('history.show', $campaign)
                ->with('success', $msg);
        } catch (\Throwable $e) {
            $campaign->update([
                'status' => 'failed',
                'error_message' => $e->getMessage(),
            ]);

            return redirect()
                ->route('push.create')
                ->withInput($request->except(['confirmed']))
                ->with('error', 'Send error: '.$e->getMessage());
        }
    }
}
