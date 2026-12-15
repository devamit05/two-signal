<?php

namespace App\Http\Controllers;

use App\Models\AppUser;
use App\Models\LocalAudience;
use App\Models\MessageTemplate;
use App\Models\NotificationCampaign;
use App\Services\ResendEmailService;
use App\Support\DataFeedCatalog;
use App\Support\DynamicValueCatalog;
use App\Support\EmailHtml;
use App\Support\EmailRecipients;
use App\Support\StatementDelivery;
use App\Support\StatementHtml;
use App\Support\StatementProgress;
use App\Support\SubscriptionPlan;
use App\Support\IndividualAudience;
use App\Support\LiquidPreview;
use App\Support\PreviewUserSelection;
use App\Support\SupabaseAudiences;
use App\Support\LocalAudienceCompose;
use App\Support\LocalAudienceMapper;
use App\Support\MessageAudience;
use App\Support\MessagePersonalizer;
use App\Support\SegmentCatalog;
use App\Support\YouTubeVideo;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use Illuminate\View\View;

class EmailController extends Controller
{
    public function create(Request $request): View
    {
        $oneSignalSegments = collect();
        $dataFeeds = DataFeedCatalog::all();
        $propertyTokens = DataFeedCatalog::basePropertyTokens();
        $dynamicValues = DynamicValueCatalog::active();
        $targetMode = old('target_mode', 'segments');
        $individualLookup = old('individual_lookup', '');
        $individualUserId = old('individual_user_id', '');
        $channel = 'email';
        $preselect = old('segment_keys', array_values(array_filter([
            $request->string('segment')->toString() ?: null,
        ])) ?: ['all']);
        if (! is_array($preselect) || $preselect === []) {
            $preselect = ['all'];
        }
        $preselectTags = old('tag_filters', [['key' => '', 'value' => '']]);
        [$preselect, $preselectTags] = LocalAudience::prefillFromRequest($request, $preselect, $preselectTags);
        $localised = LocalAudienceMapper::localise(
            is_array($preselect) ? $preselect : [],
            is_array($preselectTags) ? $preselectTags : []
        );
        $preselect = $localised['segment_keys'];
        $preselectTags = $localised['tag_filters'] !== []
            ? $localised['tag_filters']
            : [['key' => '', 'value' => '']];
        $segments = SegmentCatalog::groupedForSelection($preselect);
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
        $emailTemplates = MessageTemplate::query()
            ->where('channel', 'email')
            ->latest()
            ->limit(50)
            ->get();
        $fromTemplate = null;
        if ($request->filled('template') && ! $request->old()) {
            $fromTemplate = MessageTemplate::query()
                ->where('channel', 'email')
                ->find($request->integer('template'));
        }

        return view('email.create', compact(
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
            'emailTemplates',
            'fromTemplate'
        ));
    }

    public function confirm(Request $request): View|RedirectResponse
    {
        $data = $request->validate(MessageAudience::emailRules());
        $audience = MessageAudience::resolve($data, 'email');

        if (! empty($audience['is_onesignal_segments'])) {
            return redirect()
                ->route('email.create')
                ->withInput($request->except(['_token', 'confirmed']))
                ->with('error', 'Resend needs email addresses. Use Twosignal filters or send to an individual.');
        }

        $dataFeeds = DataFeedCatalog::aliasesReferencedIn(
            DynamicValueCatalog::expandAliases($data['subject']),
            DynamicValueCatalog::expandAliases($data['body'])
        );

        $sample = MessagePersonalizer::recipients($audience)->first();
        $previewSubject = $data['subject'];
        $previewBody = $data['body'];
        if ($sample && MessagePersonalizer::containsLiquid($data['subject'] ?? '', $data['body'] ?? '')) {
            $rendered = MessagePersonalizer::renderForUser($sample, [
                'subject' => $data['subject'],
                'body' => $data['body'],
            ]);
            $previewSubject = $rendered['subject'] ?? $previewSubject;
            $previewBody = $rendered['body'] ?? $previewBody;
        }

        return view('messages.confirm', [
            'channel' => 'email',
            'data' => $data,
            'audience' => $audience,
            'dataFeeds' => $dataFeeds,
            'fields' => MessageAudience::formPayload($request),
            'publishRoute' => route('email.store'),
            'editRoute' => route('email.revise'),
            'youtube' => YouTubeVideo::parse($data['youtube_url'] ?? null),
            'previewSubject' => $previewSubject,
            'emailPreviewHtml' => EmailHtml::fragment(
                $previewBody,
                $data['youtube_url'] ?? null,
                ...self::statementRenderArgs($sample, $data['subject'] ?? '', $data['body'] ?? ''),
            ),
        ]);
    }

    public function revise(Request $request): RedirectResponse
    {
        return redirect()
            ->route('email.create')
            ->withInput($request->except(['_token', 'confirmed']));
    }

    public function store(Request $request, ResendEmailService $resend): RedirectResponse
    {
        $data = $request->validate(MessageAudience::emailRules());

        if (! $request->boolean('confirmed')) {
            return $this->confirm($request);
        }

        $audience = MessageAudience::resolve($data, 'email');

        if (! empty($audience['is_onesignal_segments'])) {
            return redirect()
                ->route('email.create')
                ->withInput($request->except(['_token', 'confirmed']))
                ->with('error', 'Resend needs email addresses. Use Twosignal filters or send to an individual.');
        }

        $sendAfter = ! empty($data['send_after'] ?? null)
            ? Carbon::parse($data['send_after'])
            : null;

        $youtubeUrl = filled($data['youtube_url'] ?? null)
            ? trim((string) $data['youtube_url'])
            : null;

        $needsFeed = MessagePersonalizer::needsLocalPersonalization(
            $data['subject'],
            $data['body']
        );
        $needsLiquid = MessagePersonalizer::containsLiquid(
            $data['subject'],
            $data['body']
        );

        $audienceSummary = $audience['audience_label'].' · Resend';

        $campaign = NotificationCampaign::create([
            'channel' => 'email',
            'name' => ($data['name'] ?? null) ?: $data['subject'],
            'subject' => $data['subject'],
            'body' => $data['body'],
            'audience' => $audienceSummary,
            'segment' => implode(',', $audience['segment_keys']),
            'status' => 'queued',
            'scheduled_at' => $sendAfter,
            'payload' => [
                'mailer' => 'resend',
                'youtube_url' => $youtubeUrl,
                'youtube_id' => YouTubeVideo::parse($youtubeUrl)?->id,
            ],
        ]);

        if ($request->boolean('save_as_template')) {
            MessageTemplate::create([
                'name' => ($data['template_name'] ?? null) ?: $data['subject'],
                'channel' => 'email',
                'subject' => $data['subject'],
                'body' => $data['body'],
                'youtube_url' => $youtubeUrl,
            ]);
        }

        $fromName = $data['from_name'] ?? null;

        try {
            if ($needsFeed || $needsLiquid) {
                $users = MessagePersonalizer::recipients($audience);
                if ($users->isEmpty() && $audience['emails'] !== []) {
                    throw new \RuntimeException(
                        'Could not load an app user for this email (need a firebase_uid in app_users, or import via OneSignal/RevenueCat).'
                    );
                }
                if ($users->isEmpty()) {
                    throw new \RuntimeException($needsFeed
                        ? 'No local users to personalize feed values for.'
                        : 'No local users to personalize this email for.');
                }

                $sent = 0;
                $feedStatuses = [];

                foreach ($users as $user) {
                    $email = trim((string) ($user->tags['bs_email'] ?? ''));
                    if ($email === '' || ! filter_var($email, FILTER_VALIDATE_EMAIL)) {
                        continue;
                    }

                    $rendered = MessagePersonalizer::renderForUser($user, [
                        'subject' => $data['subject'],
                        'body' => $data['body'],
                    ]);
                    $feedStatuses[] = $rendered['feed_status'];

                    $html = EmailHtml::document(
                        $rendered['body'] ?? $data['body'],
                        $youtubeUrl,
                        $rendered['subject'] ?? $data['subject'],
                        ...self::statementRenderArgs($user, $data['subject'], $data['body']),
                    );

                    $resend->send(
                        to: $email,
                        subject: $rendered['subject'] ?? $data['subject'],
                        html: $html,
                        fromName: $fromName,
                        sendAfter: $sendAfter,
                    );

                    if (
                        StatementHtml::isStatement($data['subject'] ?? '', $data['body'] ?? '')
                        && ! ($sendAfter?->isFuture() ?? false)
                    ) {
                        StatementDelivery::markSent($user);
                    }

                    $sent++;
                }

                if ($sent === 0) {
                    throw new \RuntimeException('No email addresses in this audience.');
                }

                $campaign->update([
                    'status' => $sendAfter?->isFuture() ? 'scheduled' : 'sent',
                    'sent_at' => $sendAfter?->isFuture() ? null : now(),
                    'recipients' => $sent,
                    'payload' => array_merge($campaign->payload ?? [], [
                        'mode' => $needsFeed ? 'personalized_feed' : 'personalized',
                        'feed_statuses' => array_values(array_unique($feedStatuses)),
                    ]),
                    'response' => ['mailer' => 'resend', 'sent' => $sent],
                ]);

                $personalization = $needsFeed
                    ? 'personalized from BrickSearch feed'
                    : 'personalized';
                $msg = ($sendAfter?->isFuture() ? 'Email scheduled' : 'Email sent')
                    .' to '.$sent.' '
                    .Str::plural('person', $sent)
                    .' via Resend · '.$personalization.' · '.$audience['audience_label'];
            } else {
                $emails = EmailRecipients::addresses($audience);
                if ($emails === []) {
                    throw new \RuntimeException('No email addresses in this audience.');
                }

                $subject = DynamicValueCatalog::expandAliases($data['subject']);
                $html = EmailHtml::document(
                    DynamicValueCatalog::expandAliases($data['body']),
                    $youtubeUrl,
                    $subject
                );

                $sent = $resend->sendMany(
                    emails: $emails,
                    subject: $subject,
                    html: $html,
                    fromName: $fromName,
                    sendAfter: $sendAfter,
                );

                if ($sent === 0) {
                    throw new \RuntimeException('No email addresses in this audience.');
                }

                $campaign->update([
                    'status' => $sendAfter?->isFuture() ? 'scheduled' : 'sent',
                    'sent_at' => $sendAfter?->isFuture() ? null : now(),
                    'recipients' => $sent,
                    'payload' => array_merge($campaign->payload ?? [], [
                        'mode' => 'resend',
                    ]),
                    'response' => ['mailer' => 'resend', 'sent' => $sent],
                ]);

                $msg = ($sendAfter?->isFuture() ? 'Email scheduled' : 'Email sent')
                    .' via Resend · '.$audience['audience_label']
                    .' to '.$sent.' '.Str::plural('person', $sent);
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
                ->route('email.create')
                ->withInput($request->except(['confirmed']))
                ->with('error', 'Send error: '.$e->getMessage());
        }
    }

    /**
     * @return array{0: ?SubscriptionPlan, 1: bool, 2: ?int, 3: string}
     */
    public static function statementRenderArgs(?AppUser $user, string $subject, string $body): array
    {
        $context = $user ? LiquidPreview::contextForUser($user)['context'] : [];
        $progress = StatementProgress::fromContext($context);

        return [
            SubscriptionPlan::forStatementPreview($user),
            StatementHtml::isStatement($subject, $body),
            $progress['balance'],
            $progress['currency'],
            filled($context['user_id'] ?? null) ? (string) $context['user_id'] : ($user?->user_id ?: null),
            filled($context['email'] ?? null) ? (string) $context['email'] : null,
        ];
    }
}
