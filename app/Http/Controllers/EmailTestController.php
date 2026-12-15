<?php

namespace App\Http\Controllers;

use App\Models\AppUser;
use App\Services\ResendEmailService;
use App\Support\DynamicValueCatalog;
use App\Support\EmailHtml;
use App\Support\MessagePersonalizer;
use App\Support\PreviewUserSelection;
use App\Support\YouTubeVideo;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;

/**
 * Sends the email currently being composed to a single address, personalised
 * as the selected preview user, without creating a campaign or touching
 * statement delivery state.
 */
class EmailTestController extends Controller
{
    public function __invoke(Request $request, ResendEmailService $resend): JsonResponse
    {
        // The app only renders JSON errors for /api, so answer the composer's fetch directly.
        $validator = Validator::make($request->all(), [
            'to' => ['required', 'email:rfc', 'max:255'],
            'subject' => ['required', 'string', 'max:255'],
            'body' => ['required', 'string'],
            'from_name' => ['nullable', 'string', 'max:255'],
            'youtube_url' => ['nullable', 'string', 'max:2048'],
            'preview_user_id' => ['nullable', 'integer'],
        ]);

        if ($validator->fails()) {
            return response()->json([
                'message' => $validator->errors()->first(),
                'errors' => $validator->errors(),
            ], 422);
        }

        $data = $validator->validated();

        $youtubeUrl = filled($data['youtube_url'] ?? null) ? trim((string) $data['youtube_url']) : null;
        if ($youtubeUrl !== null && YouTubeVideo::parse($youtubeUrl) === null) {
            return response()->json(['message' => 'That YouTube link is not valid.'], 422);
        }

        $user = ! empty($data['preview_user_id'])
            ? AppUser::query()->find((int) $data['preview_user_id'])
            : null;
        if ($user) {
            $user = PreviewUserSelection::hydrate($user);
        }

        $subject = $data['subject'];
        $body = $data['body'];

        if ($user && MessagePersonalizer::containsLiquid($subject, $body)) {
            $rendered = MessagePersonalizer::renderForUser($user, [
                'subject' => $subject,
                'body' => $body,
            ]);
            $renderedSubject = $rendered['subject'] ?? $subject;
            $renderedBody = $rendered['body'] ?? $body;
        } else {
            $renderedSubject = DynamicValueCatalog::expandAliases($subject);
            $renderedBody = DynamicValueCatalog::expandAliases($body);
        }

        try {
            $html = EmailHtml::document(
                $renderedBody,
                $youtubeUrl,
                $renderedSubject,
                ...EmailController::statementRenderArgs($user, $subject, $body),
            );

            $resend->send(
                to: $data['to'],
                subject: '[Test] '.$renderedSubject,
                html: $html,
                fromName: $data['from_name'] ?? null,
            );
        } catch (\Throwable $e) {
            report($e);

            return response()->json(['message' => 'Could not send test email: '.$e->getMessage()], 500);
        }

        return response()->json([
            'message' => 'Test email sent to '.$data['to']
                .($user ? ' as '.$user->displayName() : '').'.',
        ]);
    }
}
