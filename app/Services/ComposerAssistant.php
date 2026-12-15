<?php

namespace App\Services;

use App\Models\AudienceMember;
use App\Models\LocalAudience;
use App\Models\MessageTemplate;
use App\Support\IndividualAudience;
use App\Support\DynamicValueCatalog;
use App\Support\LocalAudienceMapper;
use App\Support\StatementHtml;
use App\Support\OneSignalNamedUsers;
use App\Support\OneSignalSegmentCatalog;
use App\Support\OneSignalSegmentParameters;
use App\Support\SegmentCatalog;
use App\Support\SupabaseAudiences;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use RuntimeException;

class ComposerAssistant
{
    /**
     * @param  list<array{role: string, content: string}>  $history
     * @return array{
     *     mode: string,
     *     channel: ?string,
     *     reply: string,
     *     steps: list<string>,
     *     draft: ?array<string, mixed>,
     *     segment: ?array<string, mixed>,
     *     audience_label: ?string
     * }
     */
    public function chat(string $message, array $history = []): array
    {
        if (! $this->isConfigured()) {
            throw new RuntimeException('Claude is not configured. Set ANTHROPIC_API_KEY in .env.');
        }

        $payload = $this->messagePayload($message, $history);

        try {
            $response = Http::baseUrl(rtrim((string) config('services.anthropic.base_url'), '/'))
                ->withHeaders([
                    'x-api-key' => (string) config('services.anthropic.key'),
                    'anthropic-version' => (string) config('services.anthropic.version', '2023-06-01'),
                    'content-type' => 'application/json',
                ])
                ->timeout(60)
                ->acceptJson()
                ->post('/messages', $payload)
                ->throw();
        } catch (ConnectionException $e) {
            throw new RuntimeException('Could not reach Claude. Check that this server can access api.anthropic.com.', previous: $e);
        } catch (RequestException $e) {
            throw new RuntimeException($this->httpErrorMessage($e), previous: $e);
        }

        return $this->normalize($this->extractToolInput($response->json() ?? []), trim($message));
    }

    /**
     * Stream Claude's reply, calling $whileWaiting every few seconds so a reverse
     * proxy does not treat the silent wait as a dead connection.
     *
     * @param  list<array{role: string, content: string}>  $history
     * @return array{
     *     mode: string,
     *     channel: ?string,
     *     reply: string,
     *     steps: list<string>,
     *     draft: ?array<string, mixed>,
     *     segment: ?array<string, mixed>,
     *     audience_label: ?string
     * }
     */
    public function streamChat(string $message, array $history = [], ?callable $whileWaiting = null): array
    {
        if (! $this->isConfigured()) {
            throw new RuntimeException('Claude is not configured. Set ANTHROPIC_API_KEY in .env.');
        }

        if (! function_exists('curl_init')) {
            return $this->chat($message, $history);
        }

        $payload = $this->messagePayload($message, $history, stream: true);
        $body = json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        if ($body === false) {
            throw new RuntimeException('Could not build the composer request.');
        }

        $state = $this->newStreamState();
        $errorBody = '';
        $url = rtrim((string) config('services.anthropic.base_url'), '/').'/messages';
        $ch = curl_init($url);
        if ($ch === false) {
            throw new RuntimeException('Could not reach Claude. Check that this server can access api.anthropic.com.');
        }

        curl_setopt_array($ch, [
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => $body,
            CURLOPT_HTTPHEADER => [
                'x-api-key: '.(string) config('services.anthropic.key'),
                'anthropic-version: '.(string) config('services.anthropic.version', '2023-06-01'),
                'content-type: application/json',
                'accept: text/event-stream',
            ],
            CURLOPT_TIMEOUT => 180,
            CURLOPT_CONNECTTIMEOUT => 15,
            CURLOPT_WRITEFUNCTION => function ($ch, string $data) use (&$state, &$errorBody): int {
                $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
                if ($code >= 400) {
                    $errorBody .= $data;

                    return strlen($data);
                }
                $this->ingestStreamChunk($data, $state);

                return strlen($data);
            },
        ]);

        $mh = curl_multi_init();
        curl_multi_add_handle($mh, $ch);
        $lastBeat = microtime(true);
        $running = 0;

        try {
            do {
                $exec = curl_multi_exec($mh, $running);
                if ($running) {
                    if (curl_multi_select($mh, 1.0) === -1) {
                        usleep(10000);
                    }
                }
                if ($whileWaiting && (microtime(true) - $lastBeat) >= 3) {
                    $whileWaiting();
                    $lastBeat = microtime(true);
                }
                if (connection_aborted()) {
                    break;
                }
            } while ($running && $exec === CURLM_OK);

            if ($state['buffer'] !== '') {
                $this->ingestStreamChunk("\n", $state);
            }

            $errno = curl_errno($ch);
            $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        } finally {
            curl_multi_remove_handle($mh, $ch);
            curl_multi_close($mh);
            curl_close($ch);
        }

        if ($errno === CURLE_OPERATION_TIMEDOUT) {
            throw new RuntimeException('Claude took too long to reply. Try again.');
        }
        if ($errno !== 0) {
            throw new RuntimeException('Could not reach Claude. Check that this server can access api.anthropic.com.');
        }
        if ($code >= 400) {
            $decoded = json_decode($errorBody, true);

            throw new RuntimeException($this->anthropicFailure($code, is_array($decoded) ? $decoded : null));
        }

        return $this->finishStream($state, trim($message));
    }

    /**
     * @return array{buffer: string, json: string, error: ?string}
     */
    public function newStreamState(): array
    {
        return ['buffer' => '', 'json' => '', 'error' => null];
    }

    /**
     * @param  array{buffer: string, json: string, error: ?string}  $state
     */
    public function ingestStreamChunk(string $chunk, array &$state): void
    {
        $state['buffer'] .= $chunk;

        while (($pos = strpos($state['buffer'], "\n")) !== false) {
            $line = rtrim(substr($state['buffer'], 0, $pos), "\r");
            $state['buffer'] = substr($state['buffer'], $pos + 1);
            if ($line === '' || str_starts_with($line, ':') || str_starts_with($line, 'event:')) {
                continue;
            }
            if (! str_starts_with($line, 'data:')) {
                continue;
            }

            $data = ltrim(substr($line, 5));
            if ($data === '' || $data === '[DONE]') {
                continue;
            }

            $event = json_decode($data, true);
            if (! is_array($event)) {
                continue;
            }

            $this->applyStreamEvent($event, $state);
        }
    }

    /**
     * @param  array{buffer: string, json: string, error: ?string}  $state
     * @return array{
     *     mode: string,
     *     channel: ?string,
     *     reply: string,
     *     steps: list<string>,
     *     draft: ?array<string, mixed>,
     *     segment: ?array<string, mixed>,
     *     audience_label: ?string
     * }
     */
    public function finishStream(array $state, string $message): array
    {
        if (filled($state['error'] ?? null)) {
            throw new RuntimeException((string) $state['error']);
        }

        $decoded = json_decode((string) ($state['json'] ?? ''), true);
        if (! is_array($decoded)) {
            throw new RuntimeException('Claude did not return a usable composer reply. Try again with a bit more detail.');
        }

        return $this->normalize($decoded, $message);
    }

    /**
     * @param  list<array{role: string, content: string}>  $history
     * @return array<string, mixed>
     */
    private function messagePayload(string $message, array $history, bool $stream = false): array
    {
        $payload = [
            'model' => (string) config('services.anthropic.model', 'claude-sonnet-5'),
            'max_tokens' => 4096,
            'thinking' => ['type' => 'disabled'],
            'system' => $this->systemPrompt(),
            'tools' => [$this->toolDefinition()],
            'tool_choice' => ['type' => 'tool', 'name' => 'composer_reply'],
            'messages' => $this->messages($message, $history),
        ];

        if ($stream) {
            $payload['stream'] = true;
        }

        return $payload;
    }

    /**
     * @param  array<string, mixed>  $event
     * @param  array{buffer: string, json: string, error: ?string}  $state
     */
    private function applyStreamEvent(array $event, array &$state): void
    {
        $type = (string) ($event['type'] ?? '');
        if ($type === 'error') {
            $message = data_get($event, 'error.message');
            $state['error'] = is_string($message) && $message !== ''
                ? $message
                : 'Claude returned an error. Try again in a moment.';

            return;
        }

        if ($type === 'content_block_start') {
            $block = is_array($event['content_block'] ?? null) ? $event['content_block'] : [];
            if (($block['type'] ?? '') === 'tool_use'
                && ($block['name'] ?? '') === 'composer_reply'
                && is_array($block['input'] ?? null)
                && $block['input'] !== []) {
                $state['json'] = json_encode($block['input'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            }

            return;
        }

        if ($type === 'content_block_delta' && ($event['delta']['type'] ?? '') === 'input_json_delta') {
            $state['json'] .= (string) ($event['delta']['partial_json'] ?? '');
        }
    }

    public function isConfigured(): bool
    {
        return filled(config('services.anthropic.key'));
    }

    /**
     * @param  array<string, mixed>  $raw
     * @return array{
     *     mode: string,
     *     channel: ?string,
     *     reply: string,
     *     steps: list<string>,
     *     draft: ?array<string, mixed>,
     *     segment: ?array<string, mixed>,
     *     audience_label: ?string
     * }
     */
    public function normalize(array $raw, string $message = ''): array
    {
        $mode = match ($raw['mode'] ?? '') {
            'draft' => 'draft',
            'segment' => 'segment',
            default => 'guide',
        };
        $channel = in_array($raw['channel'] ?? null, ['push', 'email'], true)
            ? $raw['channel']
            : ($mode === 'draft' ? 'push' : null);

        $steps = [];
        foreach ((array) ($raw['steps'] ?? []) as $step) {
            $step = trim((string) $step);
            if ($step !== '') {
                $steps[] = $step;
            }
        }

        $draft = null;
        if ($mode === 'draft') {
            $draft = $this->normalizeDraft(
                is_array($raw['draft'] ?? null) ? $raw['draft'] : [],
                $channel ?? 'push',
                $message
            );
        }

        $segment = null;
        if ($mode === 'segment') {
            $segment = $this->normalizeSegmentDraft(
                is_array($raw['segment'] ?? null) ? $raw['segment'] : (is_array($raw['draft'] ?? null) ? $raw['draft'] : [])
            );
            if ($this->segmentDraftIsEmpty($segment)) {
                $mode = 'guide';
                $segment = null;
                if ($steps === []) {
                    $steps = [
                        'Decide whether this is a Twosignal (database / Resend) audience or an OneSignal push segment.',
                        'For email or timed push rules, use local filters from app_users — including first_seen / last_seen.',
                        'Only use an OneSignal segment when the rule cannot exist on app_users (session count, app version).',
                    ];
                }
            }
        }

        $reply = trim((string) ($raw['reply'] ?? ''));
        if ($reply === '') {
            $reply = match ($mode) {
                'draft' => 'Draft ready. Open it in compose to review the audience and send.',
                'segment' => 'Audience ready. Review it, then open email (Resend) or push — or create it in OneSignal if it cannot live in the local database.',
                default => 'Here is how to do that in Twosignal.',
            };
        }

        return [
            'mode' => $mode,
            'channel' => $channel,
            'reply' => $reply,
            'steps' => $steps,
            'draft' => $draft,
            'segment' => $segment,
            'audience_label' => $draft
                ? ($draft['audience_label'] ?? $this->audienceLabel($draft['segment_keys'], $draft['tag_filters'] ?? []))
                : ($segment['audience_label'] ?? $segment['name'] ?? null),
        ];
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     */
    public function extractToolInput(array $payload): array
    {
        foreach ((array) ($payload['content'] ?? []) as $block) {
            if (! is_array($block)) {
                continue;
            }
            if (($block['type'] ?? '') === 'tool_use' && ($block['name'] ?? '') === 'composer_reply') {
                return is_array($block['input'] ?? null) ? $block['input'] : [];
            }
        }

        foreach ((array) ($payload['content'] ?? []) as $block) {
            if (! is_array($block) || ($block['type'] ?? '') !== 'text') {
                continue;
            }
            $text = trim((string) ($block['text'] ?? ''));
            if ($text === '') {
                continue;
            }
            $decoded = json_decode($text, true);
            if (is_array($decoded)) {
                return $decoded;
            }
        }

        throw new RuntimeException('Claude did not return a usable composer reply. Try again with a bit more detail.');
    }

    /**
     * @param  list<array{role: string, content: string}>  $history
     * @return list<array{role: string, content: string}>
     */
    private function messages(string $message, array $history): array
    {
        $out = [];

        foreach ($history as $turn) {
            $role = ($turn['role'] ?? '') === 'assistant' ? 'assistant' : 'user';
            $content = trim((string) ($turn['content'] ?? ''));
            if ($content === '') {
                continue;
            }
            $out[] = ['role' => $role, 'content' => $content];
        }

        $out[] = ['role' => 'user', 'content' => trim($message)];

        if ($out === []) {
            throw new RuntimeException('Write a request first.');
        }

        if (($out[0]['role'] ?? '') !== 'user') {
            array_unshift($out, ['role' => 'user', 'content' => 'Continue helping me compose a Brick Search message.']);
        }

        return $out;
    }

    /**
     * @param  array<string, mixed>  $draft
     * @return array<string, mixed>
     */
    public function normalizeDraft(array $draft, string $channel, string $message = ''): array
    {
        $heading = trim((string) ($draft['heading'] ?? ''));
        $subject = trim((string) ($draft['subject'] ?? ''));
        $body = trim((string) ($draft['body'] ?? ''));
        $name = trim((string) ($draft['name'] ?? ''));
        $url = trim((string) ($draft['url'] ?? ''));
        $imageUrl = trim((string) ($draft['image_url'] ?? ''));
        $fromName = trim((string) ($draft['from_name'] ?? ''));

        if ($channel === 'email' && $subject === '') {
            $subject = StatementHtml::isStatement($heading, $body, $message)
                ? StatementHtml::DEFAULT_SUBJECT
                : $heading;
        }
        if ($channel === 'push' && $heading === '') {
            $heading = $subject !== '' ? $subject : 'Brick Search';
        }
        if ($body === '') {
            $body = $channel === 'email'
                ? 'A short Brick Search update is ready — review this copy in compose before sending.'
                : 'Open Brick Search to see what’s new.';
        }

        $filters = $this->resolveFilterRows((array) ($draft['filters'] ?? []));
        $filters = $this->mergeFilterRows($filters, $this->inferAudienceFiltersFromMessage($message));

        $incomingKeys = (array) ($draft['segment_keys'] ?? []);
        $tagFilters = $this->mergeTagFilters([], is_array($draft['tag_filters'] ?? null) ? $draft['tag_filters'] : []);
        if ($channel === 'email') {
            $localised = LocalAudienceMapper::localise($incomingKeys, $tagFilters);
            $incomingKeys = $localised['segment_keys'];
            $tagFilters = $localised['tag_filters'];
        }
        $segmentKeys = $this->resolveSegmentKeys($incomingKeys, $channel);

        $mapped = $this->applyLocalFilters($segmentKeys, $tagFilters, $filters);
        $segmentKeys = $mapped['segment_keys'];
        $tagFilters = $mapped['tag_filters'];
        $label = $this->audienceLabel($segmentKeys, $tagFilters);
        $summary = [];
        foreach (explode(' and ', $label) as $part) {
            $part = trim($part);
            if ($part !== '') {
                $summary[] = $part;
            }
        }
        foreach ($mapped['unmapped'] as $note) {
            $summary[] = $note;
        }

        $this->applySavedTemplate($subject, $body, $imageUrl, $name, $channel, $message);
        $individual = $this->inferIndividualTarget($message, $draft);

        return [
            'name' => $name !== '' ? $name : ($channel === 'email' ? $subject : $heading),
            'heading' => $heading,
            'subject' => $subject,
            'body' => $body,
            'url' => $url,
            'image_url' => $imageUrl,
            'from_name' => $fromName !== '' ? $fromName : 'BrickSearch',
            'target_mode' => $individual['target_mode'],
            'individual_lookup' => $individual['individual_lookup'],
            'individual_user_id' => $individual['individual_user_id'],
            'segment_keys' => $segmentKeys,
            'tag_filters' => $tagFilters,
            'filters' => $filters,
            'filter_summary' => $summary,
            'planned_segments' => [],
            'needs_onesignal_segments' => false,
            'audience_label' => $individual['target_mode'] === 'individual'
                ? $individual['label']
                : $label,
        ];
    }

    private function applySavedTemplate(
        string &$subject,
        string &$body,
        string &$imageUrl,
        string &$name,
        string $channel,
        string $message,
    ): void {
        if ($channel !== 'email') {
            return;
        }

        $template = $this->resolveSavedTemplate($message);
        if ($template === null) {
            return;
        }

        if ($body === '' || ! StatementHtml::isStatement($body, $message)) {
            $body = (string) $template->body;
        }
        if ($subject === '') {
            $subject = StatementHtml::subject($template->subject, $template->body ?? '', $template->name);
        }
        if ($imageUrl === '' && filled($template->image_url)) {
            $imageUrl = (string) $template->image_url;
        }
        if ($name === '') {
            $name = (string) $template->name;
        }

        if ($imageUrl !== '' && str_contains($body, 'src="{}"')) {
            $body = str_replace('src="{}"', 'src="'.htmlspecialchars($imageUrl, ENT_QUOTES).'"', $body);
        }
    }

    private function resolveSavedTemplate(string $message): ?MessageTemplate
    {
        if (! Schema::hasTable('message_templates')) {
            return null;
        }

        $hint = strtolower($message);
        $wantsTemplate = str_contains($hint, 'template')
            || str_contains($hint, 'points statement')
            || str_contains($hint, 'credits statement')
            || (str_contains($hint, 'points') && str_contains($hint, 'statement'));

        if (! $wantsTemplate) {
            return null;
        }

        return MessageTemplate::query()
            ->where('channel', 'email')
            ->where(function ($query) {
                $query->where('name', 'like', '%Points statement%')
                    ->orWhere('name', 'like', '%credits statement%');
            })
            ->orderBy('id')
            ->first();
    }

    /**
     * @param  array<string, mixed>  $draft
     * @return array{target_mode: string, individual_lookup: string, individual_user_id: string, label: string}
     */
    private function inferIndividualTarget(string $message, array $draft): array
    {
        $empty = [
            'target_mode' => 'segments',
            'individual_lookup' => '',
            'individual_user_id' => '',
            'label' => '',
        ];

        if (! preg_match('/\b(?:email|send|write|message)\b/i', $message)) {
            return $empty;
        }

        if (preg_match('/[\w.+-]+@[\w.-]+\.\w+/', $message, $emailMatch)) {
            $email = strtolower($emailMatch[0]);
            $resolved = IndividualAudience::resolve($email);

            return [
                'target_mode' => 'individual',
                'individual_lookup' => $email,
                'individual_user_id' => $resolved['user']?->id ? (string) $resolved['user']->id : '',
                'label' => $resolved['label'],
            ];
        }

        if (! preg_match('/\b(?:to|for)\s+([A-Za-z][A-Za-z\'’\-]+(?:\s+[A-Za-z][A-Za-z\'’\-]+){0,3})/u', $message, $nameMatch)) {
            return $empty;
        }

        $name = trim(preg_replace('/\s+(using|with|via|from|and)\b.*/iu', '', trim($nameMatch[1])) ?? trim($nameMatch[1]));
        $user = IndividualAudience::findByLookup($name);
        if ($user) {
            $resolved = IndividualAudience::resolve(null, $user->id);

            return [
                'target_mode' => 'individual',
                'individual_lookup' => $name,
                'individual_user_id' => (string) $user->id,
                'label' => $resolved['label'],
            ];
        }

        $email = $this->emailForPersonName($name);
        if ($email !== '') {
            return [
                'target_mode' => 'individual',
                'individual_lookup' => $email,
                'individual_user_id' => '',
                'label' => $name.' · '.$email,
            ];
        }

        return [
            'target_mode' => 'individual',
            'individual_lookup' => $name,
            'individual_user_id' => '',
            'label' => 'Individual: '.$name,
        ];
    }

    private function emailForPersonName(string $name): string
    {
        if (! Schema::hasTable('audience_members')) {
            return '';
        }

        $member = AudienceMember::query()
            ->where('display_name', 'like', '%'.$name.'%')
            ->orderByDesc('id')
            ->first();

        if ($member === null) {
            return '';
        }

        $tags = is_array($member->tags) ? $member->tags : [];
        foreach (['bs_email', 'email'] as $key) {
            $value = trim((string) ($tags[$key] ?? ''));
            if ($value !== '' && filter_var($value, FILTER_VALIDATE_EMAIL)) {
                return $value;
            }
        }

        return '';
    }

    /**
     * @param  array<string, mixed>  $draft
     * @return array<string, mixed>
     */
    public function normalizeSegmentDraft(array $draft): array
    {
        $source = ($draft['source'] ?? '') === 'onesignal' ? 'onesignal' : 'local';
        $name = trim((string) ($draft['name'] ?? ''));
        $description = trim((string) ($draft['description'] ?? ''));
        $rows = is_array($draft['filters'] ?? null) ? $draft['filters'] : [];

        $filters = [];
        foreach ($rows as $index => $row) {
            if (! is_array($row)) {
                continue;
            }
            $resolved = $this->resolveFilterRow($row, (int) $index);
            if ($resolved !== null) {
                $filters[] = $resolved;
            }
        }

        $incomingKeys = (array) ($draft['segment_keys'] ?? []);
        $tagFilters = $this->mergeTagFilters([], is_array($draft['tag_filters'] ?? null) ? $draft['tag_filters'] : []);
        if ($source === 'local') {
            $localised = LocalAudienceMapper::localise($incomingKeys, $tagFilters);
            $incomingKeys = $localised['segment_keys'];
            $tagFilters = $localised['tag_filters'];
        }
        $segmentKeys = $this->resolveSegmentKeys($incomingKeys, $source === 'onesignal' ? 'push' : 'email');

        if ($source === 'local') {
            $fromFilters = $this->localAudienceFromOneSignalFilters($filters);
            $segmentKeys = array_values(array_unique(array_merge(
                array_filter($segmentKeys, fn (string $key) => $key !== 'all'),
                $fromFilters['segment_keys']
            )));
            $tagFilters = $this->mergeTagFilters($tagFilters, $fromFilters['tag_filters']);
            $unmapped = $fromFilters['unmapped'];
            if ($segmentKeys === []) {
                $segmentKeys = ['all'];
            }
            // Local compose treats "all" + other chips as other chips only.
            if (in_array('all', $segmentKeys, true) && count($segmentKeys) > 1) {
                $segmentKeys = array_values(array_filter($segmentKeys, fn (string $key) => $key !== 'all'));
            }
            if ($segmentKeys === []) {
                $segmentKeys = ['all'];
            }

            $summary = [];
            $label = SegmentCatalog::audienceLabel($segmentKeys, $tagFilters);
            foreach (explode(' and ', $label) as $part) {
                $part = trim($part);
                if ($part !== '') {
                    $summary[] = $part;
                }
            }
            foreach ($unmapped as $note) {
                $summary[] = $note;
            }

            if ($name === '') {
                $name = $label !== '' && $label !== 'All' ? $label : 'New Twosignal audience';
            }

            $matchCount = null;
            if (OneSignalNamedUsers::hasNameTag($tagFilters)) {
                $summary[] = 'Opening this audience refreshes matching people from OneSignal into Supabase.';
            } else {
                try {
                    $matchCount = SegmentCatalog::intersectionCount($segmentKeys, $tagFilters);
                } catch (\Throwable) {
                    $matchCount = null;
                }
            }

            return [
                'name' => $name,
                'description' => $description,
                'source' => 'local',
                'email_ok' => true,
                'segment_keys' => $segmentKeys,
                'tag_filters' => $tagFilters,
                'filters' => [],
                'filter_summary' => $summary,
                'audience_label' => $label,
                'match_count' => $matchCount,
                'notes' => $unmapped,
            ];
        }

        if ($name === '') {
            $name = $this->defaultSegmentName($filters);
        }

        $summary = [];
        foreach ($filters as $index => $filter) {
            $line = OneSignalSegmentParameters::summarizeRow($filter);
            if ($index > 0) {
                $line = ($filter['operator'] ?: 'AND').' '.$line;
            }
            $summary[] = $line;
        }

        return [
            'name' => $name,
            'description' => $description,
            'source' => 'onesignal',
            'email_ok' => false,
            'segment_keys' => [],
            'tag_filters' => [],
            'filters' => $filters,
            'filter_summary' => $summary,
            'audience_label' => $name,
            'match_count' => null,
            'notes' => ['OneSignal segments cannot be emailed via Resend. Use a Twosignal (database) audience for email.'],
        ];
    }

    /**
     * @param  array<string, mixed>  $segment
     */
    public function segmentDraftIsEmpty(array $segment): bool
    {
        if (($segment['source'] ?? 'local') === 'onesignal') {
            return ($segment['filters'] ?? []) === [];
        }

        $keys = array_values(array_filter((array) ($segment['segment_keys'] ?? [])));
        $tags = (array) ($segment['tag_filters'] ?? []);

        return ($keys === [] || $keys === ['all']) && $tags === [];
    }

    /**
     * @param  array<string, mixed>  $row
     * @return array{parameter: string, relation: string, value: string, operator: string, tag_key: string}|null
     */
    public function resolveFilterRow(array $row, int $index = 0): ?array
    {
        $parameter = trim((string) ($row['parameter'] ?? $row['field'] ?? ''));
        $originalParameter = $parameter;
        $tagKey = trim((string) ($row['tag_key'] ?? $row['key'] ?? ''));
        $value = trim((string) ($row['value'] ?? ''));
        $relation = trim((string) ($row['relation'] ?? '='));
        $operator = strtoupper(trim((string) ($row['operator'] ?? 'AND')));
        if (! in_array($operator, ['AND', 'OR'], true)) {
            $operator = 'AND';
        }

        $parameter = $this->matchFilterParameter($parameter, $value, $tagKey);
        if ($parameter === null) {
            return null;
        }

        if (in_array($parameter, ['os:first_session', 'os:last_session'], true)) {
            $hours = $this->normalizeHoursValue($value !== '' ? $value : $originalParameter);
            if ($hours !== null) {
                $value = $hours;
            }
            if (! in_array($relation, ['>', '<'], true)) {
                $relation = $parameter === 'os:last_session' ? '>' : '<';
            }
        }

        if ($value === '' && ! str_contains($originalParameter, ':')) {
            if ($parameter === 'os:country') {
                $value = $this->normalizeCountryValue($originalParameter);
            } elseif ($parameter === 'db:field:platform') {
                $value = $this->normalizePlatformValue($originalParameter);
            } elseif ($parameter === 'db:field:subscription_status') {
                $value = $this->normalizeSubscriptionValue($originalParameter) ?: 'active';
            }
        }

        $option = OneSignalSegmentParameters::find($parameter);
        if (! $option) {
            return null;
        }

        if ($parameter === 'os:country') {
            $value = $this->normalizeCountryValue($value);
        }
        if ($parameter === 'db:field:platform') {
            $value = $this->normalizePlatformValue($value);
        }
        if ($parameter === 'db:field:subscription_status' && $value !== '') {
            $value = $this->normalizeSubscriptionValue($value);
        }

        if ($parameter === 'db:tag:custom' && $tagKey === '') {
            $tagKey = $originalParameter !== 'db:tag:custom' ? $originalParameter : '';
        }
        if ($parameter === 'db:tag:custom' && $tagKey === '') {
            return null;
        }

        if (! in_array($relation, $option['relations'], true)) {
            $relation = $option['relations'][0] ?? '=';
        }

        $needsValue = ! in_array($relation, ['exists', 'not_exists'], true);
        if ($needsValue && $value === '') {
            return null;
        }

        return [
            'parameter' => $parameter,
            'relation' => $relation,
            'value' => $needsValue ? $value : '',
            'operator' => $index === 0 ? 'AND' : $operator,
            'tag_key' => $parameter === 'db:tag:custom' ? $tagKey : '',
        ];
    }

    /**
     * Map OneSignal-style filter rows onto local app_users chips + tags (Resend-safe).
     *
     * @param  list<array<string, string>>  $filters
     * @return array{segment_keys: list<string>, tag_filters: list<array{key: string, value: string}>, unmapped: list<string>}
     */
    public function localAudienceFromOneSignalFilters(array $filters): array
    {
        $keys = [];
        $tags = [];
        $unmapped = [];
        $tagKeyIndex = array_flip(SegmentCatalog::cachedTagKeys());

        foreach ($filters as $filter) {
            $parameter = (string) ($filter['parameter'] ?? '');
            $value = (string) ($filter['value'] ?? '');
            $relation = (string) ($filter['relation'] ?? '=');
            $customKey = (string) ($filter['tag_key'] ?? '');

            if ($parameter === 'db:field:subscription_status') {
                $status = $this->normalizeSubscriptionValue($value);
                $keys[] = $status === 'cancelled' || $status === 'canceled' ? 'non_subscribers' : 'subscribers';

                continue;
            }

            if ($parameter === 'db:field:platform') {
                $platform = $this->normalizePlatformValue($value);
                if ($platform === 'ios') {
                    $keys[] = 'platform_ios';

                    continue;
                }
                if ($platform === 'android') {
                    $keys[] = 'platform_android';

                    continue;
                }
            }

            if ($parameter === 'db:field:favourite_theme' && $value !== '') {
                $themeKey = 'theme:'.$value;
                if (SegmentCatalog::find($themeKey)) {
                    $keys[] = $themeKey;

                    continue;
                }
                $tags[] = ['key' => 'favourite_theme', 'value' => $value];

                continue;
            }

            if (str_starts_with($parameter, 'db:tag:')) {
                $tagKey = $parameter === 'db:tag:custom'
                    ? $customKey
                    : substr($parameter, strlen('db:tag:'));
                if ($tagKey !== '' && $relation === '=' && $value !== '') {
                    $tags[] = ['key' => $tagKey, 'value' => $value];

                    continue;
                }
            }

            if (in_array($parameter, ['os:first_session', 'os:last_session'], true) && $value !== '') {
                $hours = max(1, (int) $value);
                if (! in_array($relation, ['<', '>'], true)) {
                    $relation = $parameter === 'os:last_session' ? '>' : '<';
                }
                $field = $parameter === 'os:first_session' ? 'first_seen' : 'last_seen';
                $keys[] = SegmentCatalog::timeWindowKey($field, $relation, $hours);

                continue;
            }

            if ($parameter === 'os:country' && $value !== '') {
                $countryKey = $this->localCountryTagKey($tagKeyIndex);
                $tags[] = ['key' => $countryKey, 'value' => $value];

                continue;
            }

            if ($parameter === 'os:language' && $value !== '') {
                $langKey = isset($tagKeyIndex['language']) ? 'language' : (isset($tagKeyIndex['locale']) ? 'locale' : 'language');
                $tags[] = ['key' => $langKey, 'value' => $value];

                continue;
            }

            $label = OneSignalSegmentParameters::summarizeRow($filter);
            $unmapped[] = $label.' is not stored on app_users, so it was left out of this local audience.';
        }

        return [
            'segment_keys' => array_values(array_unique($keys)),
            'tag_filters' => $this->mergeTagFilters([], $tags),
            'unmapped' => $unmapped,
        ];
    }

    /**
     * @param  array<string, int>  $tagKeyIndex
     */
    private function localCountryTagKey(array $tagKeyIndex): string
    {
        foreach (['country', 'country_code', 'region', 'locale'] as $key) {
            if (isset($tagKeyIndex[$key])) {
                return $key;
            }
        }

        return 'country';
    }

    /**
     * @param  list<array{key: string, value: string}>  $left
     * @param  list<array{key: string, value: string}>  $right
     * @return list<array{key: string, value: string}>
     */
    private function mergeTagFilters(array $left, array $right): array
    {
        $out = [];
        $seen = [];
        foreach (array_merge($left, $right) as $row) {
            if (! is_array($row)) {
                continue;
            }
            $key = trim((string) ($row['key'] ?? ''));
            $value = trim((string) ($row['value'] ?? ''));
            if ($key === '' || $value === '' || ! preg_match('/^[A-Za-z0-9_.:-]+$/', $key)) {
                continue;
            }
            $id = $key.'='.$value;
            if (isset($seen[$id])) {
                continue;
            }
            $seen[$id] = true;
            $out[] = ['key' => $key, 'value' => $value];
        }

        return $out;
    }

    /**
     * @param  list<mixed>  $keys
     * @return list<string>
     */
    public function resolveSegmentKeys(array $keys, string $channel): array
    {
        $resolved = [];

        foreach ($keys as $raw) {
            $key = trim((string) $raw);
            if ($key === '') {
                continue;
            }

            $matched = $this->matchSegmentKey($key, $channel);
            if ($matched !== null) {
                $resolved[] = $matched;
            }
        }

        $resolved = array_values(array_unique($resolved));

        if ($channel === 'email') {
            $resolved = array_values(array_filter(
                $resolved,
                fn (string $key) => ! OneSignalSegmentCatalog::isOneSignalKey($key)
            ));
        }

        return $resolved !== [] ? $resolved : ['all'];
    }

    private function matchSegmentKey(string $key, string $channel): ?string
    {
        $aliases = [
            'everyone' => 'all',
            'all users' => 'all',
            'everybody' => 'all',
            'paid' => 'subscribers',
            'paid users' => 'subscribers',
            'paying' => 'subscribers',
            'subscriber' => 'subscribers',
            'premium' => 'subscribers',
            'free' => 'non_subscribers',
            'non subscribers' => 'non_subscribers',
            'non-subscribers' => 'non_subscribers',
            'ios' => 'platform_ios',
            'iphone' => 'platform_ios',
            'android' => 'platform_android',
        ];

        $normalized = strtolower(str_replace(['_', '-'], ' ', $key));
        if (isset($aliases[$normalized])) {
            return $aliases[$normalized];
        }

        if (SegmentCatalog::find($key)) {
            return $key;
        }

        foreach (SegmentCatalog::all() as $segment) {
            if (strcasecmp($segment['label'], $key) === 0 || strcasecmp($segment['key'], $key) === 0) {
                return $segment['key'];
            }
        }

        if ($channel === 'email') {
            return null;
        }

        $onesignal = OneSignalSegmentCatalog::find($key)
            ?? OneSignalSegmentCatalog::find(OneSignalSegmentCatalog::KEY_PREFIX.$key);

        return $onesignal['key'] ?? null;
    }

    private function matchFilterParameter(string $parameter, string $value, string $tagKey): ?string
    {
        if ($parameter !== '' && OneSignalSegmentParameters::find($parameter)) {
            return $parameter;
        }

        $haystack = strtolower(trim($parameter.' '.$tagKey));
        $haystack = str_replace(['_', '-'], ' ', $haystack);

        $aliases = [
            'country' => 'os:country',
            'os country' => 'os:country',
            'region' => 'os:country',
            'uk' => 'os:country',
            'gb' => 'os:country',
            'usa' => 'os:country',
            'us' => 'os:country',
            'language' => 'os:language',
            'lang' => 'os:language',
            'app version' => 'os:app_version',
            'session count' => 'os:session_count',
            'session time' => 'os:session_time',
            'last session' => 'os:last_session',
            'inactive' => 'os:last_session',
            'first session' => 'os:first_session',
            'first seen' => 'os:first_session',
            'joined' => 'os:first_session',
            'signed up' => 'os:first_session',
            'registered' => 'os:first_session',
            'new users' => 'os:first_session',
            'new user' => 'os:first_session',
            'platform' => 'db:field:platform',
            'ios' => 'db:field:platform',
            'iphone' => 'db:field:platform',
            'android' => 'db:field:platform',
            'theme' => 'db:field:favourite_theme',
            'favourite theme' => 'db:field:favourite_theme',
            'favorite theme' => 'db:field:favourite_theme',
            'subscription' => 'db:field:subscription_status',
            'subscription status' => 'db:field:subscription_status',
            'subscribers' => 'db:field:subscription_status',
            'subscriber' => 'db:field:subscription_status',
            'paid' => 'db:field:subscription_status',
        ];

        if (isset($aliases[$haystack])) {
            return $aliases[$haystack];
        }

        $tag = $tagKey !== '' ? $tagKey : $parameter;
        if ($tag === '') {
            return null;
        }

        if (OneSignalSegmentParameters::find('db:tag:'.$tag)) {
            return 'db:tag:'.$tag;
        }

        if (preg_match('/^[A-Za-z0-9_.:-]+$/', $tag)) {
            return 'db:tag:custom';
        }

        return null;
    }

    private function normalizeCountryValue(string $value): string
    {
        $map = [
            'uk' => 'GB',
            'united kingdom' => 'GB',
            'great britain' => 'GB',
            'britain' => 'GB',
            'england' => 'GB',
            'usa' => 'US',
            'united states' => 'US',
            'united states of america' => 'US',
            'america' => 'US',
        ];

        $key = strtolower(trim($value));

        return $map[$key] ?? strtoupper($value);
    }

    private function normalizePlatformValue(string $value): string
    {
        $key = strtolower(trim($value));
        if (in_array($key, ['ios', 'iphone', 'ipad'], true)) {
            return 'ios';
        }
        if (str_contains($key, 'android')) {
            return 'android';
        }

        return $key !== '' ? $key : $value;
    }

    private function normalizeSubscriptionValue(string $value): string
    {
        $key = strtolower(trim($value));
        if (in_array($key, ['subscriber', 'subscribers', 'paid', 'premium', 'yes', 'true', '1'], true)) {
            return 'active';
        }
        if (in_array($key, ['cancelled', 'canceled', 'churned', 'lapsed'], true)) {
            return 'cancelled';
        }

        return $key !== '' ? $key : $value;
    }

    /**
     * @param  list<mixed>  $rows
     * @return list<array{parameter: string, relation: string, value: string, operator: string, tag_key: string}>
     */
    public function resolveFilterRows(array $rows): array
    {
        $filters = [];
        foreach ($rows as $index => $row) {
            if (! is_array($row)) {
                continue;
            }
            $resolved = $this->resolveFilterRow($row, (int) $index);
            if ($resolved !== null) {
                $filters[] = $resolved;
            }
        }

        return $filters;
    }

    /**
     * @param  list<array{parameter: string, relation: string, value: string, operator: string, tag_key: string}>  $existing
     * @param  list<array{parameter: string, relation: string, value: string, operator: string, tag_key: string}>  $inferred
     * @return list<array{parameter: string, relation: string, value: string, operator: string, tag_key: string}>
     */
    public function mergeFilterRows(array $existing, array $inferred): array
    {
        $seen = [];
        foreach ($existing as $row) {
            $seen[(string) $row['parameter']] = true;
        }

        foreach ($inferred as $row) {
            $parameter = (string) ($row['parameter'] ?? '');
            if ($parameter === '' || isset($seen[$parameter])) {
                continue;
            }
            $resolved = $this->resolveFilterRow($row, count($existing));
            if ($resolved === null) {
                continue;
            }
            $existing[] = $resolved;
            $seen[$resolved['parameter']] = true;
        }

        return $existing;
    }

    /**
     * Pull platform / join-window / inactivity rules out of the operator's wording
     * so Claude dropping a filter cannot silently target only iOS.
     *
     * @return list<array{parameter: string, relation: string, value: string, operator: string, tag_key: string}>
     */
    public function inferAudienceFiltersFromMessage(string $message): array
    {
        $message = trim($message);
        if ($message === '') {
            return [];
        }

        $rows = [];

        if (preg_match('/\b(ios|iphone|ipad)\b/i', $message)) {
            $rows[] = ['parameter' => 'db:field:platform', 'relation' => '=', 'value' => 'ios', 'operator' => 'AND', 'tag_key' => ''];
        } elseif (preg_match('/\bandroid\b/i', $message)) {
            $rows[] = ['parameter' => 'db:field:platform', 'relation' => '=', 'value' => 'android', 'operator' => 'AND', 'tag_key' => ''];
        }

        $hours = $this->inferHoursWindow(
            $message,
            '/(?:joined|signed up|registered|new users?|first (?:seen|session|open)).{0,48}?(?:in the |over the |the )?(?:last|past|previous)\s+(\d+)\s*(hours?|hrs?|h|days?|d)\b/i'
        ) ?? $this->inferHoursWindow(
            $message,
            '/(?:in the |over the |the )?(?:last|past|previous)\s+(\d+)\s*(hours?|hrs?|h|days?|d)\b.{0,48}?(?:joined|signed up|registered|new users?)/i'
        );

        if ($hours !== null) {
            $rows[] = ['parameter' => 'os:first_session', 'relation' => '<', 'value' => $hours, 'operator' => 'AND', 'tag_key' => ''];
        }

        $inactiveHours = $this->inferHoursWindow(
            $message,
            '/(?:inactive|haven(?:\'|’)t opened|not opened|last (?:session|open|seen)).{0,48}?(?:last|past|previous|more than|over)\s+(\d+)\s*(hours?|hrs?|h|days?|d)\b/i'
        );
        if ($inactiveHours !== null) {
            $rows[] = ['parameter' => 'os:last_session', 'relation' => '>', 'value' => $inactiveHours, 'operator' => 'AND', 'tag_key' => ''];
        }

        return $this->resolveFilterRows($rows);
    }

    private function inferHoursWindow(string $message, string $pattern): ?string
    {
        if (! preg_match($pattern, $message, $match)) {
            return null;
        }

        $amount = (int) $match[1];
        if ($amount < 1) {
            return null;
        }

        $unit = strtolower($match[2]);
        if (str_starts_with($unit, 'd')) {
            $amount *= 24;
        }

        return (string) $amount;
    }

    public function normalizeHoursValue(string $value): ?string
    {
        if (! preg_match('/(\d+)/', $value, $match)) {
            return null;
        }

        $amount = (int) $match[1];
        if ($amount < 1) {
            return null;
        }

        if (preg_match('/day/i', $value)) {
            $amount *= 24;
        }

        return (string) $amount;
    }

    /**
     * Merge OneSignal-style filter rows onto local segment keys + tags.
     *
     * @param  list<string>  $segmentKeys
     * @param  list<array{key: string, value: string}>  $tagFilters
     * @param  list<array<string, string>>  $filters
     * @return array{segment_keys: list<string>, tag_filters: list<array{key: string, value: string}>, unmapped: list<string>}
     */
    public function applyLocalFilters(array $segmentKeys, array $tagFilters, array $filters): array
    {
        if ($filters === []) {
            return [
                'segment_keys' => $segmentKeys !== [] ? $segmentKeys : ['all'],
                'tag_filters' => $tagFilters,
                'unmapped' => [],
            ];
        }

        $fromFilters = $this->localAudienceFromOneSignalFilters($filters);
        $segmentKeys = array_values(array_unique(array_merge(
            array_filter($segmentKeys, fn (string $key) => $key !== 'all'),
            $fromFilters['segment_keys']
        )));
        $tagFilters = $this->mergeTagFilters($tagFilters, $fromFilters['tag_filters']);
        if ($segmentKeys === [] || (in_array('all', $segmentKeys, true) && count($segmentKeys) > 1)) {
            $segmentKeys = array_values(array_filter($segmentKeys, fn (string $key) => $key !== 'all'));
        }
        if ($segmentKeys === []) {
            $segmentKeys = ['all'];
        }

        return [
            'segment_keys' => $segmentKeys,
            'tag_filters' => $tagFilters,
            'unmapped' => $fromFilters['unmapped'],
        ];
    }

    /**
     * True when a filter cannot be resolved from app_users (session count, app version, …).
     *
     * @param  list<array{parameter: string, relation?: string, value?: string}>  $filters
     */
    public function filtersNeedOneSignal(array $filters): bool
    {
        foreach ($filters as $filter) {
            $parameter = (string) ($filter['parameter'] ?? '');
            if (in_array($parameter, [
                'os:session_count',
                'os:session_time',
                'os:app_version',
            ], true)) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param  list<array<string, string>>  $filters
     */
    private function defaultSegmentName(array $filters): string
    {
        if ($filters === []) {
            return 'New segment';
        }

        $parts = array_map(
            fn (array $filter) => OneSignalSegmentParameters::summarizeRow($filter),
            $filters
        );

        $name = implode(' · ', $parts);

        return Str::limit($name, 80, '');
    }

    /**
     * @param  list<string>  $keys
     * @param  list<array{key: string, value: string}>  $tagFilters
     */
    public function audienceLabel(array $keys, array $tagFilters = []): string
    {
        if (OneSignalSegmentCatalog::hasOneSignalKeys($keys)) {
            $names = OneSignalSegmentCatalog::namesFromKeys($keys);

            return $names !== [] ? 'OneSignal: '.implode(', ', $names) : 'OneSignal segments';
        }

        return SegmentCatalog::audienceLabel($keys, $tagFilters);
    }

    private function systemPrompt(): string
    {
        $segments = collect(SegmentCatalog::all())
            ->map(fn (array $segment) => '- '.$segment['key'].' — '.$segment['label'].' ('.$segment['group'].'): '.$segment['description'])
            ->implode("\n");

        try {
            $onesignal = collect(OneSignalSegmentCatalog::cached())
                ->take(80)
                ->map(fn (array $segment) => '- '.$segment['key'].' — '.$segment['label'].' ('.$segment['group'].')')
                ->implode("\n");
        } catch (\Throwable) {
            $onesignal = '';
        }

        if ($onesignal === '') {
            $onesignal = '(none loaded — use Twosignal keys such as subscribers, platform_ios)';
        }

        try {
            $tokens = DynamicValueCatalog::active()
                ->map(fn ($value) => '{{ '.$value->key.' }} ('.$value->label.')')
                ->implode(', ');
        } catch (\Throwable) {
            $tokens = '';
        }

        if ($tokens === '') {
            $tokens = '{{ first_name }}, {{ points }}';
        }

        try {
            $parameterCatalog = collect(OneSignalSegmentParameters::builtinOptions())
                ->filter(fn (array $option) => $option['group'] !== 'Database tags' || in_array($option['id'], ['db:tag:custom'], true))
                ->map(function (array $option) {
                    $samples = $option['sample_values'] !== [] ? ' e.g. '.implode(', ', array_slice($option['sample_values'], 0, 4)) : '';

                    return '- '.$option['id'].' — '.$option['label'].' ('.$option['hint'].$samples.')';
                })
                ->implode("\n");
        } catch (\Throwable) {
            $parameterCatalog = '- os:first_session — First session (hours ago)
- db:field:platform — Platform (ios / android)';
        }

        try {
            $tagKeys = collect(SegmentCatalog::cachedTagKeys())->take(40)->implode(', ');
        } catch (\Throwable) {
            $tagKeys = '';
        }
        if ($tagKeys === '') {
            $tagKeys = '(none indexed yet — use db:tag:custom with tag_key)';
        }

        try {
            $savedAudiences = SupabaseAudiences::audiencesTableReady()
                ? LocalAudience::query()->orderBy('name')->get()
                    ->map(fn (LocalAudience $audience) => '- '.$audience->name.' — '.$audience->audienceLabel())
                    ->implode("\n")
                : '';
        } catch (\Throwable) {
            $savedAudiences = '';
        }
        if ($savedAudiences === '') {
            $savedAudiences = '(none saved yet)';
        }

        $emailTemplates = '(none saved yet)';
        if (Schema::hasTable('message_templates')) {
            $listed = MessageTemplate::query()
                ->where('channel', 'email')
                ->orderBy('name')
                ->get()
                ->map(fn (MessageTemplate $template) => '- '.$template->name.' (id '.$template->id.')')
                ->implode("\n");
            if ($listed !== '') {
                $emailTemplates = $listed;
            }
        }

        return <<<PROMPT
You are the Twosignal composer for Brick Search, a LEGO discovery app. Staff send OneSignal pushes, Resend emails, and build audiences.

Decide whether the operator wants a CAMPAIGN DRAFT, a NEW AUDIENCE, or a WALKTHROUGH.

Use mode=draft when they ask you to write, create, send, or compose a push or email. Fill in a complete draft. Never send — Twosignal opens compose for review.
When they name a saved email template (for example "Points statement" or "points template"), return mode=draft channel=email with a short reply only — Twosignal loads the saved template HTML and subject. Do not paste the full statement HTML yourself.
When they email one person by name (for example "email Andrew Tuft"), return mode=draft channel=email and mention that person in reply — Twosignal sets individual delivery from the name or email.

CRITICAL for campaign drafts with more than one audience condition (e.g. "push iOS users who joined in the last 36 hours"):
- Put a filter row in draft.filters for EVERY condition. Never keep only platform_ios and drop the join window.
- joined / signed up / new / first seen in the last N hours → parameter os:first_session, relation <, value N (hours only, so 36 hours → "36"). Twosignal maps this to app_users.first_seen — it does NOT create an OneSignal segment.
- iOS → db:field:platform = ios. Android → android.
- inactive / last session older than N hours → os:last_session, relation >, value N. Twosignal maps this to app_users.last_seen.
- Still write the push copy. Opening compose uses the local database (player IDs), not OneSignal segments.
- If they mention a photo, image, or artwork, put a public https image URL in draft.image_url. Do not invent URLs.

Use mode=segment when they ask to create, make, or save an audience / segment, and also when they ask who is in an audience, to list entrants, or to search people in a segment.
There are TWO audience kinds — pick with segment.source:
- source=local (DEFAULT): Twosignal audience from the local app_users database (subscription, platform, theme, tags, first_seen, last_seen). This is the only kind Resend can email, because Resend needs email addresses from the database. Also works for push via local user IDs. Saved in the segments table — never counts toward OneSignal's 20-segment cap.
- source=onesignal: a real OneSignal segment. Use only when they explicitly ask, or the rule cannot exist on app_users (session count, session time, app version). Push only. Cannot be emailed via Resend.
Prefer local. Do not create OneSignal segments for join windows, inactivity, or a list of people by name — those stay in Twosignal.
People named X (for example "people named Tim") are source=local with tag_filters key "name" (or first_name / last_name) and value X. Saving stores that rule in Supabase (segments). Refresh from OneSignal reads bs_first_name / bs_name / display_name on subscriptions and stores matching people in Supabase audience_members — not in central app_users. Never use source=onesignal for a name list. They can save the audience without opening a push or email.
For local audiences set segment_keys (Twosignal keys) and tag_filters ({key, value} from app_users.tags). You may also send OneSignal-style filters; Twosignal will map them onto local chips/tags.
Never call OneSignal or Resend yourself.
When they want to see or search the people in a local audience, still return mode=segment with the real segment_keys and tag_filters (reuse a saved audience below when they name it). Say they can open View matching users under the answer — that screen lists the entrants and searches by name, user id, OneSignal id, or tag. Never send them to an external database admin panel. OneSignal device segments cannot be listed person-by-person; for those use mode=guide and say membership is resolved by OneSignal at send time.

Use mode=guide when they ask how to do something or the request is too vague. For most audiences: local filters on app_users, then Compose email or push. Listing entrants is mode=segment, not a walkthrough.

Voice: British English, warm, specific. Brick Search, Brick Points, Brick Deals. Pushes stay short (title under ~50 characters, body under ~140). Emails can be a few short paragraphs. Optional personalisation tokens: {$tokens}

Audience rules for campaigns:
- Email / Resend MUST use Twosignal local keys + tags (never onesignal:… keys).
- Push may use local keys or onesignal:… keys.
- Local keys: all, subscribers, non_subscribers, platform_ios, platform_android, theme:<name>, plus first_seen:<N / first_seen:>N / last_seen:<N / last_seen:>N (hours on app_users).
- Multiple keys in the same group are OR; across groups they AND.

Twosignal local filters:
{$segments}

Saved Twosignal audiences (reuse these rules when they name one):
{$savedAudiences}

Saved email templates (Templates in the desk — reuse instead of rewriting):
{$emailTemplates}

Existing OneSignal segments (campaign drafts only — do not recreate these unless asked):
{$onesignal}

Local tag keys on app_users.tags: {$tagKeys}

Filter parameters (mapped onto app_users when possible; session count / app version stay OneSignal-only):
{$parameterCatalog}
- Country: UK → GB; USA → US. On local audiences this becomes a tag (country / locale) on app_users, not the OneSignal device country field.
- Subscribers → segment_keys: ["subscribers"] (local) or db:field:subscription_status = active.
- iOS/Android → platform_ios / platform_android for local-only audiences; always also send draft.filters when any time-based or OneSignal-only rule is present.

If they name a segment you recognise, use that key. If they do not, default to subscribers for subscriber-benefit copy, otherwise all. Reply in 1–3 sentences explaining what you drafted or the next step.
PROMPT;
    }

    /**
     * @return array<string, mixed>
     */
    private function toolDefinition(): array
    {
        return [
            'name' => 'composer_reply',
            'description' => 'Reply with a campaign draft, a Twosignal/database audience, an OneSignal segment, or a walkthrough.',
            'input_schema' => [
                'type' => 'object',
                'properties' => [
                    'mode' => [
                        'type' => 'string',
                        'enum' => ['draft', 'segment', 'guide'],
                    ],
                    'channel' => [
                        'type' => 'string',
                        'enum' => ['push', 'email'],
                    ],
                    'reply' => [
                        'type' => 'string',
                        'description' => 'Short explanation shown to the operator.',
                    ],
                    'steps' => [
                        'type' => 'array',
                        'items' => ['type' => 'string'],
                        'description' => 'Walkthrough steps when mode is guide.',
                    ],
                    'draft' => [
                        'type' => 'object',
                        'properties' => [
                            'name' => ['type' => 'string'],
                            'heading' => ['type' => 'string'],
                            'subject' => ['type' => 'string'],
                            'body' => ['type' => 'string'],
                            'url' => ['type' => 'string'],
                            'image_url' => ['type' => 'string', 'description' => 'Public https image URL for the expanded push (iOS/Android). Only when they provide a real URL.'],
                            'from_name' => ['type' => 'string'],
                            'segment_keys' => [
                                'type' => 'array',
                                'items' => ['type' => 'string'],
                            ],
                            'tag_filters' => [
                                'type' => 'array',
                                'items' => [
                                    'type' => 'object',
                                    'properties' => [
                                        'key' => ['type' => 'string'],
                                        'value' => ['type' => 'string'],
                                    ],
                                ],
                            ],
                            'filters' => [
                                'type' => 'array',
                                'description' => 'Every audience condition. Required when the push is not just an existing local chip (especially first_session / last_session).',
                                'items' => [
                                    'type' => 'object',
                                    'properties' => [
                                        'parameter' => ['type' => 'string'],
                                        'relation' => ['type' => 'string'],
                                        'value' => ['type' => 'string'],
                                        'operator' => ['type' => 'string', 'enum' => ['AND', 'OR']],
                                        'tag_key' => ['type' => 'string'],
                                    ],
                                ],
                            ],
                        ],
                    ],
                    'segment' => [
                        'type' => 'object',
                        'description' => 'New audience. Default source=local (database / Resend). Use onesignal only for device-level OneSignal segments.',
                        'properties' => [
                            'name' => ['type' => 'string'],
                            'description' => ['type' => 'string'],
                            'source' => [
                                'type' => 'string',
                                'enum' => ['local', 'onesignal'],
                            ],
                            'segment_keys' => [
                                'type' => 'array',
                                'items' => ['type' => 'string'],
                            ],
                            'tag_filters' => [
                                'type' => 'array',
                                'items' => [
                                    'type' => 'object',
                                    'properties' => [
                                        'key' => ['type' => 'string'],
                                        'value' => ['type' => 'string'],
                                    ],
                                ],
                            ],
                            'filters' => [
                                'type' => 'array',
                                'items' => [
                                    'type' => 'object',
                                    'properties' => [
                                        'parameter' => ['type' => 'string'],
                                        'relation' => ['type' => 'string'],
                                        'value' => ['type' => 'string'],
                                        'operator' => ['type' => 'string', 'enum' => ['AND', 'OR']],
                                        'tag_key' => ['type' => 'string'],
                                    ],
                                ],
                            ],
                        ],
                    ],
                ],
                'required' => ['mode', 'reply'],
            ],
        ];
    }

    private function httpErrorMessage(RequestException $e): string
    {
        $json = $e->response?->json();

        return $this->anthropicFailure($e->response?->status() ?? 0, is_array($json) ? $json : null);
    }

    /**
     * @param  array<string, mixed>|null  $json
     */
    private function anthropicFailure(int $status, ?array $json): string
    {
        $detail = '';
        if (is_array($json)) {
            $message = data_get($json, 'error.message');
            if (is_string($message) && $message !== '') {
                $detail = $message;
            } else {
                $error = data_get($json, 'error');
                $detail = is_string($error) ? $error : '';
            }
        }

        if ($status === 401 || $status === 403) {
            return 'Claude rejected the API key. Check ANTHROPIC_API_KEY.';
        }

        return $detail !== ''
            ? 'Claude error: '.$detail
            : 'Could not reach Claude. Try again in a moment.';
    }
}
