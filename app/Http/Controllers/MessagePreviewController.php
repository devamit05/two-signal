<?php

namespace App\Http\Controllers;

use App\Models\AppUser;
use App\Support\EmailHtml;
use App\Support\LiquidPreview;
use App\Support\PreviewAudienceUsers;
use App\Support\PreviewUserSelection;
use App\Support\StatementHtml;
use App\Support\StatementProgress;
use App\Support\SubscriptionPlan;
use App\Support\YouTubeVideo;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class MessagePreviewController extends Controller
{
    public function __invoke(Request $request): JsonResponse
    {
        $data = $request->validate(array_merge([
            'user_id' => ['nullable', 'integer'],
            'lookup' => ['nullable', 'string', 'max:255'],
            'channel' => ['nullable', 'in:push,email'],
            'heading' => ['nullable', 'string'],
            'subject' => ['nullable', 'string'],
            'body' => ['nullable', 'string'],
            'url' => ['nullable', 'string'],
            'youtube_url' => ['nullable', 'string'],
        ], PreviewAudienceUsers::validationRules()));

        $audience = array_intersect_key($data, array_flip(array_keys(PreviewAudienceUsers::validationRules())));
        $lookup = trim((string) ($data['lookup'] ?? ''));
        $userId = ! empty($data['user_id']) ? (int) $data['user_id'] : null;

        if (PreviewAudienceUsers::hasScope($audience)) {
            $user = PreviewAudienceUsers::resolvePreviewUser($audience, $userId, $lookup !== '' ? $lookup : null);
        } else {
            $user = null;
            if ($userId) {
                $user = AppUser::query()->find($userId);
            }
            if ($user === null && $lookup !== '') {
                $user = PreviewAudienceUsers::resolvePreviewUser([
                    'target_mode' => 'individual',
                    'individual_lookup' => $lookup,
                ]);
            }
            if ($user === null) {
                $user = AppUser::query()->orderByDesc('id')->first();
            }
        }

        if ($user) {
            $user = PreviewUserSelection::hydrate($user);
        }

        $built = LiquidPreview::contextForUser($user);
        $context = $built['context'];

        $fields = [
            'heading' => (string) ($data['heading'] ?? ''),
            'subject' => (string) ($data['subject'] ?? ''),
            'body' => (string) ($data['body'] ?? ''),
            'url' => (string) ($data['url'] ?? ''),
        ];

        $rendered = [];
        $unresolved = [];

        foreach ($fields as $key => $value) {
            $result = LiquidPreview::renderDetailed($value, $context);
            $rendered[$key] = $result['rendered'];
            $unresolved = array_merge($unresolved, $result['unresolved']);
        }

        $progress = StatementProgress::fromContext($context);
        if ($progress['balance'] === null && $user) {
            $tags = is_array($user->tags) ? $user->tags : [];
            foreach (['brick_points', 'points', 'credits'] as $key) {
                if (isset($tags[$key]) && is_numeric($tags[$key])) {
                    $progress['balance'] = (int) $tags[$key];
                    break;
                }
            }
        }
        if ($progress['balance'] === null && isset($context['data_feed']['rewards']['points']) && is_numeric($context['data_feed']['rewards']['points'])) {
            $progress['balance'] = (int) $context['data_feed']['rewards']['points'];
        }

        $youtube = YouTubeVideo::parse($data['youtube_url'] ?? null);
        if (($data['channel'] ?? null) === 'email') {
            $isStatement = StatementHtml::isStatement(
                (string) ($data['subject'] ?? ''),
                (string) ($data['body'] ?? ''),
                (string) ($rendered['subject'] ?? ''),
            );
            $plan = $isStatement
                ? SubscriptionPlan::forStatementPreview($user)
                : SubscriptionPlan::fromUser($user);
            $rendered['body'] = EmailHtml::fragment(
                (string) ($rendered['body'] ?? ''),
                $youtube?->watchUrl(),
                $plan,
                $isStatement,
                $progress['balance'],
                $progress['currency'],
                filled($context['user_id'] ?? null) ? (string) $context['user_id'] : null,
                filled($context['email'] ?? null) ? (string) $context['email'] : null,
            );
            $rendered['youtube'] = $youtube ? [
                'id' => $youtube->id,
                'watch_url' => $youtube->watchUrl(),
                'thumbnail_url' => $youtube->thumbnailUrl(),
            ] : null;
        }

        return response()->json([
            'user' => $user ? [
                'id' => $user->id,
                'name' => $user->displayName(),
                'email' => $user->tags['bs_email'] ?? null,
                'platform' => $user->platform,
            ] : null,
            'rendered' => $rendered,
            'unresolved' => array_values(array_unique($unresolved)),
            'feed_status' => $built['feed_status'],
            'context_sample' => [
                'name' => $context['name'] ?? null,
                'credits' => $progress['balance'] ?? $context['credits'] ?? $context['points'] ?? null,
                'plan' => $context['plan'] ?? null,
                'plan_started' => $context['plan_started'] ?? null,
                'plan_expires' => $context['plan_expires'] ?? null,
                'statement_period' => $context['statement_period'] ?? null,
                'statement_period_from' => $context['statement_period_from'] ?? null,
                'statement_period_to' => $context['statement_period_to'] ?? null,
                'subscription.external_id' => $context['subscription']['external_id'] ?? null,
                'data_feed.rewards' => $context['data_feed']['rewards'] ?? null,
            ],
        ]);
    }
}
