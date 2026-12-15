<?php

namespace App\Services;

use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Http;
use RuntimeException;

class OneSignalService
{
    protected string $appId;

    protected string $apiKey;

    protected string $baseUrl;

    public function __construct()
    {
        $this->appId = (string) config('onesignal.app_id');
        $this->apiKey = (string) config('onesignal.rest_api_key');
        $this->baseUrl = rtrim((string) config('onesignal.api_url'), '/');
    }

    public function isConfigured(): bool
    {
        return $this->appId !== '' && $this->apiKey !== '';
    }

    protected function ensureConfigured(): void
    {
        if (! $this->isConfigured()) {
            throw new RuntimeException('OneSignal credentials are missing. Set ONESIGNAL_APP_ID and ONESIGNAL_REST_API_KEY in .env.');
        }
    }

    protected function client(?string $baseUrl = null): PendingRequest
    {
        $this->ensureConfigured();

        $auth = str_starts_with($this->apiKey, 'os_v2_')
            ? 'Key '.$this->apiKey
            : 'Basic '.$this->apiKey;

        return Http::baseUrl($baseUrl ?? $this->baseUrl)
            ->withHeaders([
                'Authorization' => $auth,
                'Content-Type' => 'application/json',
                'Accept' => 'application/json',
            ])
            ->timeout(30)
            ->acceptJson();
    }

    protected function usersClient(): PendingRequest
    {
        $usersBase = rtrim((string) config('onesignal.users_api_url', 'https://api.onesignal.com'), '/');

        return $this->client($usersBase);
    }

    /**
     * View a user via the User Model API.
     * GET /apps/{app_id}/users/by/{alias_label}/{alias_id}
     *
     * @return array<string, mixed>
     */
    public function viewUser(string $aliasLabel, string $aliasId): array
    {
        $aliasLabel = rawurlencode($aliasLabel);
        $aliasId = rawurlencode($aliasId);

        $response = $this->usersClient()->get("/apps/{$this->appId}/users/by/{$aliasLabel}/{$aliasId}");

        return $this->jsonOrFail($response, 'Failed to fetch OneSignal user');
    }

    /**
     * Merge tags onto a OneSignal user (User Model API).
     *
     * @param  array<string, scalar|null>  $tags
     * @return array<string, mixed>
     */
    public function updateUserTags(string $aliasLabel, string $aliasId, array $tags): array
    {
        $aliasLabel = rawurlencode($aliasLabel);
        $aliasId = rawurlencode($aliasId);

        $normalized = [];
        foreach ($tags as $key => $value) {
            if (! is_string($key) || $key === '') {
                continue;
            }
            $normalized[$key] = $value === null ? null : (string) $value;
        }

        $response = $this->usersClient()->patch("/apps/{$this->appId}/users/by/{$aliasLabel}/{$aliasId}", [
            'properties' => [
                'tags' => $normalized,
            ],
        ]);

        return $this->jsonOrFail($response, 'Failed to update OneSignal user tags');
    }

    /**
     * @return array<string, mixed>|null
     */
    public function viewUserOrNull(string $aliasLabel, string $aliasId): ?array
    {
        $aliasLabelEnc = rawurlencode($aliasLabel);
        $aliasIdEnc = rawurlencode($aliasId);

        $response = $this->usersClient()->get("/apps/{$this->appId}/users/by/{$aliasLabelEnc}/{$aliasIdEnc}");

        if ($response->status() === 404 || $response->failed()) {
            return null;
        }

        return $response->json();
    }

    /**
     * @return array<string, mixed>
     */
    public function getApp(): array
    {
        $response = $this->client()->get("/apps/{$this->appId}");

        return $this->jsonOrFail($response, 'Failed to fetch OneSignal app');
    }

    /**
     * @return array<string, mixed>
     */
    public function viewNotifications(int $limit = 25, int $offset = 0, ?int $kind = null): array
    {
        $query = [
            'app_id' => $this->appId,
            'limit' => $limit,
            'offset' => $offset,
        ];

        if ($kind !== null) {
            $query['kind'] = $kind;
        }

        $response = $this->client()->get('/notifications', $query);

        return $this->jsonOrFail($response, 'Failed to list notifications');
    }

    /**
     * @return array<string, mixed>
     */
    public function viewNotification(string $notificationId): array
    {
        $response = $this->client()->get("/notifications/{$notificationId}", [
            'app_id' => $this->appId,
        ]);

        return $this->jsonOrFail($response, 'Failed to fetch notification');
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     */
    public function createNotification(array $payload): array
    {
        $payload['app_id'] = $this->appId;

        $response = $this->client()->post('/notifications', $payload);

        return $this->jsonOrFail($response, 'Failed to create notification');
    }

    /**
     * @return array<string, mixed>
     */
    public function cancelNotification(string $notificationId): array
    {
        $response = $this->client()->delete("/notifications/{$notificationId}", [
            'app_id' => $this->appId,
        ]);

        return $this->jsonOrFail($response, 'Failed to cancel notification');
    }

    /**
     * @return array<string, mixed>
     */
    public function viewSegments(): array
    {
        $response = $this->client()->get("/apps/{$this->appId}/segments");

        return $this->jsonOrFail($response, 'Failed to list segments');
    }

    /**
     * List journeys for this app (User Model API, cursor-paginated).
     *
     * @return array{journeys?: list<array<string, mixed>>, has_more?: bool, next_cursor?: string}
     */
    public function viewJourneys(?string $cursor = null, int $limit = 50): array
    {
        $query = [
            'limit' => max(1, min(50, $limit)),
        ];
        if (is_string($cursor) && $cursor !== '') {
            $query['cursor'] = $cursor;
        }

        $response = $this->usersClient()->get("/apps/{$this->appId}/journeys", $query);

        if ($response->failed()) {
            throw new RuntimeException($this->codedApiError($response, 'Failed to list journeys'));
        }

        /** @var array<string, mixed> */
        return $response->json() ?? [];
    }

    /**
     * Fetch every journey page, newest first.
     *
     * @return list<array<string, mixed>>
     */
    public function viewAllJourneys(int $maxPages = 10): array
    {
        $all = [];
        $cursor = null;

        for ($page = 0; $page < $maxPages; $page++) {
            $payload = $this->viewJourneys($cursor);
            $rows = is_array($payload['journeys'] ?? null) ? $payload['journeys'] : [];
            foreach ($rows as $row) {
                if (is_array($row)) {
                    $all[] = $row;
                }
            }

            $hasMore = (bool) ($payload['has_more'] ?? false);
            $next = isset($payload['next_cursor']) ? trim((string) $payload['next_cursor']) : '';
            if (! $hasMore || $next === '') {
                break;
            }
            $cursor = $next;
        }

        return $all;
    }

    public function journeyDashboardUrl(string $journeyId): string
    {
        return 'https://dashboard.onesignal.com/apps/'.$this->appId.'/journeys/'.$journeyId;
    }

    /**
     * Create a OneSignal segment (paid plans). Filters use the Create Segment API shape.
     *
     * @param  list<array<string, mixed>>  $filters
     * @return array<string, mixed>
     */
    public function createSegment(string $name, array $filters, ?string $description = null): array
    {
        $payload = [
            'name' => $name,
            'filters' => array_values($filters),
        ];

        if ($description !== null && trim($description) !== '') {
            $payload['description'] = trim($description);
        }

        $response = $this->client()->post("/apps/{$this->appId}/segments", $payload);

        return $this->jsonOrFail($response, 'Failed to create segment');
    }

    /**
     * Delete a OneSignal segment by UUID (does not delete users).
     *
     * @return array<string, mixed>
     */
    public function deleteSegment(string $segmentId): array
    {
        $segmentId = trim($segmentId);
        if ($segmentId === '') {
            throw new RuntimeException('Segment id is required.');
        }

        $response = $this->client()->delete("/apps/{$this->appId}/segments/{$segmentId}");

        return $this->jsonOrFail($response, 'Failed to delete segment');
    }

    /**
     * Build push for a resolved Twosignal audience (OneSignal-style filters).
     * Local segment chips are already resolved to player IDs; "All" uses included_segments.
     *
     * @param  list<array{key: string, label: string, group: string}>  $segments
     * @param  list<string>  $onesignalIds
     * @param  array<string, mixed>  $options
     * @param  list<string>  $externalIds
     * @param  list<string>  $includedSegments
     * @return array<string, mixed>
     */
    public function buildAudiencePush(
        string $heading,
        string $content,
        array $segments,
        array $onesignalIds = [],
        ?string $url = null,
        ?string $sendAfter = null,
        array $options = [],
        ?string $templateId = null,
        array $dataFeedAliases = [],
        array $externalIds = [],
        array $includedSegments = [],
        ?string $imageUrl = null,
    ): array {
        $keys = array_column($segments, 'key');
        $labels = array_map(fn ($s) => $s['group'].': '.$s['label'], $segments);
        $onlyAll = ($keys === ['all'] || $keys === []) && $onesignalIds === [] && $externalIds === [] && $includedSegments === [];
        $isIndividual = in_array('individual', $keys, true) || $segments === [] && ($onesignalIds !== [] || $externalIds !== []);

        $payload = [
            'target_channel' => 'push',
            'data' => [
                'bs_segment_keys' => $keys,
                'bs_segments' => $labels,
                'bs_audience' => implode(' ∩ ', $labels) ?: 'All',
            ],
        ];

        if ($dataFeedAliases !== []) {
            $payload['data']['bs_data_feeds'] = array_values($dataFeedAliases);
        }

        if ($templateId) {
            $payload['template_id'] = $templateId;
        } else {
            $payload['headings'] = ['en' => $heading];
            $payload['contents'] = ['en' => $content];
        }

        if ($includedSegments !== []) {
            $payload['included_segments'] = array_values(array_unique($includedSegments));
        } elseif ($onesignalIds !== []) {
            $payload['include_player_ids'] = array_values(array_unique($onesignalIds));
        } elseif ($externalIds !== []) {
            $payload['include_aliases'] = [
                'external_id' => array_values(array_unique($externalIds)),
            ];
        } elseif ($onlyAll && ! $isIndividual) {
            $payload['included_segments'] = ['Subscribed Users'];
        } else {
            $payload['include_player_ids'] = array_values(array_unique($onesignalIds));
        }

        if ($url) {
            $payload['url'] = $url;
        }

        if ($sendAfter) {
            $payload['send_after'] = $sendAfter;
        }

        $payload = array_merge($payload, static::richImageFields($imageUrl));

        return array_merge($payload, $options);
    }

    /**
     * OneSignal expanded-image fields for iOS, Android, Huawei, Amazon, and Chrome.
     *
     * @return array<string, mixed>
     */
    public static function richImageFields(?string $imageUrl): array
    {
        $imageUrl = trim((string) $imageUrl);
        if ($imageUrl === '') {
            return [];
        }

        return [
            'big_picture' => $imageUrl,
            'huawei_big_picture' => $imageUrl,
            'adm_big_picture' => $imageUrl,
            'chrome_web_image' => $imageUrl,
            'ios_attachments' => ['id' => $imageUrl],
        ];
    }

    /**
     * @param  list<array{key: string, label: string, group: string}>  $segments
     * @param  list<string>  $onesignalIds
     * @param  array<string, mixed>  $options
     * @return array<string, mixed>
     */
    public function buildAudienceEmail(
        string $subject,
        string $body,
        array $segments,
        array $onesignalIds = [],
        ?string $fromName = null,
        ?string $sendAfter = null,
        array $options = [],
        ?string $templateId = null,
        array $dataFeedAliases = [],
        array $emails = [],
        array $externalIds = [],
        array $includedSegments = [],
    ): array {
        $keys = array_column($segments, 'key');
        $labels = array_map(fn ($s) => $s['group'].': '.$s['label'], $segments);
        $onlyAll = ($keys === ['all'] || $keys === []) && $onesignalIds === [] && $emails === [] && $externalIds === [] && $includedSegments === [];

        $payload = [
            'target_channel' => 'email',
            'data' => [
                'bs_segment_keys' => $keys,
                'bs_segments' => $labels,
                'bs_audience' => implode(' ∩ ', $labels) ?: 'All',
            ],
        ];

        if ($dataFeedAliases !== []) {
            $payload['data']['bs_data_feeds'] = array_values($dataFeedAliases);
        }

        if ($templateId) {
            $payload['template_id'] = $templateId;
        } else {
            $payload['email_subject'] = $subject;
            $payload['email_body'] = $body;
        }

        if ($fromName) {
            $payload['email_from_name'] = $fromName;
        }

        if ($includedSegments !== []) {
            $payload['included_segments'] = array_values(array_unique($includedSegments));
        } elseif ($emails !== []) {
            $payload['include_email_tokens'] = array_values(array_unique($emails));
        } elseif ($onesignalIds !== []) {
            $payload['include_player_ids'] = array_values(array_unique($onesignalIds));
        } elseif ($externalIds !== []) {
            $payload['include_aliases'] = [
                'external_id' => array_values(array_unique($externalIds)),
            ];
        } elseif ($onlyAll) {
            $payload['included_segments'] = ['Subscribed Users'];
        } else {
            $payload['include_player_ids'] = array_values(array_unique($onesignalIds));
        }

        if ($sendAfter) {
            $payload['send_after'] = $sendAfter;
        }

        return array_merge($payload, $options);
    }

    /**
     * Build push payload for a catalog segment.
     * Always stamps our segment on the notification data.
     * "All" uses OneSignal included_segments; other segments target player IDs from app_users.
     *
     * @param  list<string>  $onesignalIds
     * @param  array<string, mixed>  $options
     * @return array<string, mixed>
     */
    public function buildSegmentedPush(
        string $heading,
        string $content,
        array $segment,
        array $onesignalIds = [],
        ?string $url = null,
        ?string $sendAfter = null,
        array $options = [],
    ): array {
        return $this->buildAudiencePush($heading, $content, [$segment], $onesignalIds, $url, $sendAfter, $options);
    }

    /**
     * @param  list<string>  $onesignalIds
     * @param  array<string, mixed>  $options
     * @return array<string, mixed>
     */
    public function buildSegmentedEmail(
        string $subject,
        string $body,
        array $segment,
        array $onesignalIds = [],
        ?string $fromName = null,
        ?string $sendAfter = null,
        array $options = [],
    ): array {
        return $this->buildAudienceEmail($subject, $body, [$segment], $onesignalIds, $fromName, $sendAfter, $options);
    }

    /**
     * Build a push notification payload.
     *
     * @param  array<string, mixed>  $options
     * @return array<string, mixed>
     */
    public function buildPushPayload(
        string $heading,
        string $content,
        string $audience = 'all',
        ?string $segment = null,
        ?string $externalUserId = null,
        ?string $url = null,
        ?string $sendAfter = null,
        array $options = [],
        array $onesignalIds = [],
    ): array {
        $payload = [
            'headings' => ['en' => $heading],
            'contents' => ['en' => $content],
            'target_channel' => 'push',
        ];

        $this->applyAudience($payload, $audience, $segment, $externalUserId, $onesignalIds);

        if ($url) {
            $payload['url'] = $url;
        }

        if ($sendAfter) {
            $payload['send_after'] = $sendAfter;
        }

        return array_merge($payload, $options);
    }

    /**
     * Build an email notification payload.
     *
     * @param  array<string, mixed>  $options
     * @return array<string, mixed>
     */
    public function buildEmailPayload(
        string $subject,
        string $body,
        string $audience = 'all',
        ?string $segment = null,
        ?string $emailTo = null,
        ?string $fromName = null,
        ?string $sendAfter = null,
        array $options = [],
    ): array {
        $payload = [
            'email_subject' => $subject,
            'email_body' => $body,
            'target_channel' => 'email',
        ];

        if ($fromName) {
            $payload['email_from_name'] = $fromName;
        }

        if ($emailTo) {
            $payload['include_email_tokens'] = array_values(array_filter(array_map('trim', explode(',', $emailTo))));
        } else {
            $this->applyAudience($payload, $audience, $segment, null);
        }

        if ($sendAfter) {
            $payload['send_after'] = $sendAfter;
        }

        return array_merge($payload, $options);
    }

    /**
     * @param  array<string, mixed>  $payload
     * @param  list<string>  $onesignalIds
     */
    protected function applyAudience(
        array &$payload,
        string $audience,
        ?string $segment,
        ?string $externalUserId,
        array $onesignalIds = [],
    ): void {
        if ($onesignalIds !== []) {
            $payload['include_player_ids'] = array_values(array_unique($onesignalIds));

            return;
        }

        if ($externalUserId) {
            $payload['include_aliases'] = [
                'external_id' => array_values(array_filter(array_map('trim', explode(',', $externalUserId)))),
            ];
            $payload['target_channel'] = $payload['target_channel'] ?? 'push';

            return;
        }

        if ($audience === 'segment' && $segment) {
            $payload['included_segments'] = [$segment];

            return;
        }

        $payload['included_segments'] = ['Subscribed Users'];
    }

    /**
     * Start a subscriptions CSV export. OneSignal allows one export at a time.
     *
     * @param  list<string>  $extraFields
     * @return array<string, mixed>
     */
    public function exportSubscriptionsCsv(array $extraFields = ['external_user_id']): array
    {
        $response = $this->client()->post('/players/csv_export?app_id='.urlencode($this->appId), [
            'extra_fields' => array_values($extraFields),
        ]);

        return $this->jsonOrFail($response, 'Failed to export OneSignal subscriptions');
    }

    /**
     * Download an export URL, waiting while OneSignal finishes writing the file.
     */
    public function downloadExport(string $url, int $attempts = 20): string
    {
        $path = $this->downloadExportToTempFile($url, $attempts);

        try {
            $body = file_get_contents($path);
            if ($body === false || $body === '') {
                throw new RuntimeException('Could not read the OneSignal export.');
            }

            if (str_starts_with($body, "\x1f\x8b")) {
                $decoded = gzdecode($body);
                if ($decoded === false) {
                    throw new RuntimeException('Could not read the OneSignal export.');
                }

                return $decoded;
            }

            return $body;
        } finally {
            if (is_file($path)) {
                @unlink($path);
            }
        }
    }

    /**
     * Stream the export to disk so large subscription exports do not exhaust memory.
     */
    public function downloadExportToTempFile(string $url, int $attempts = 40): string
    {
        $url = trim($url);
        if ($url === '') {
            throw new RuntimeException('OneSignal did not return an export URL.');
        }

        $path = tempnam(sys_get_temp_dir(), 'os_csv_');
        if ($path === false) {
            throw new RuntimeException('Could not create a temp file for the OneSignal export.');
        }

        for ($attempt = 1; $attempt <= $attempts; $attempt++) {
            if (is_file($path)) {
                @unlink($path);
            }

            $response = Http::timeout(600)->withOptions(['sink' => $path])->get($url);
            if ($response->successful() && is_file($path) && filesize($path) > 0) {
                $preview = file_get_contents($path, false, null, 0, 200);
                if ($preview !== false && ! str_contains($preview, '<Error>')) {
                    return $path;
                }
            }

            if ($attempt < $attempts) {
                usleep(2_000_000);
            }
        }

        if (is_file($path)) {
            @unlink($path);
        }

        throw new RuntimeException('OneSignal export was not ready in time. Try again in a moment.');
    }

    /**
     * @return array<string, mixed>
     */
    protected function jsonOrFail($response, string $message): array
    {
        if ($response->failed()) {
            throw new RuntimeException($this->codedApiError($response, $message));
        }

        /** @var array<string, mixed> */
        return $response->json() ?? [];
    }

    protected function codedApiError($response, string $fallback): string
    {
        $body = $response->json();
        $errors = is_array($body['errors'] ?? null) ? $body['errors'] : [];
        $first = $errors[0] ?? null;

        if (is_array($first) && filled($first['title'] ?? null)) {
            return (string) $first['title'];
        }

        $detail = is_array($body) ? json_encode($body) : (string) ($response->body() ?: 'unknown error');

        return "{$fallback}: {$detail}";
    }
}
