<?php

namespace App\Services;

use App\Models\AudienceMember;
use App\Models\StudPointTransaction;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Http;
use RuntimeException;

class StudPointTransactionSync
{
    /**
     * Pull BrickSearch stud-point transactions for audience members and
     * write this month's credit changes onto each member.
     *
     * @return array{members: int, fetched: int, stored: int}
     */
    public function syncAudienceMonth(?string $onlyFirebaseUid = null): array
    {
        $month = now()->timezone($this->timezone())->format('Y-m');
        $stats = ['members' => 0, 'fetched' => 0, 'stored' => 0];

        $query = AudienceMember::query()->orderBy('id');
        if ($onlyFirebaseUid !== null && $onlyFirebaseUid !== '') {
            $query->where('firebase_uid', $onlyFirebaseUid);
        }

        $seen = [];
        $query->chunkById(100, function ($members) use ($month, &$stats, &$seen) {
            foreach ($members as $member) {
                $uid = trim((string) $member->firebase_uid);
                if ($uid === '' || array_key_exists($uid, $seen)) {
                    if ($uid !== '' && array_key_exists($uid, $seen)) {
                        $member->forceFill(['month_credit_changes' => $seen[$uid]])->save();
                    }
                    continue;
                }

                try {
                    $rows = $this->fetchAll($uid);
                } catch (RuntimeException $e) {
                    report($e);
                    $seen[$uid] = null;
                    continue;
                }
                $stats['fetched'] += count($rows);
                $stored = $this->store($uid, $rows);
                $stats['stored'] += $stored;
                $summary = $this->summaryForMonth($uid, $month);
                $seen[$uid] = $summary;
                $member->forceFill(['month_credit_changes' => $summary])->save();
                $stats['members']++;
            }
        });

        return $stats;
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function fetchAll(string $firebaseUid): array
    {
        $base = rtrim((string) config('onesignal.bricksearch.api_base', 'https://api.bricksearch.app'), '/');
        $apiKey = (string) config('onesignal.bricksearch.api_key', '');
        if ($apiKey === '') {
            throw new RuntimeException('Set BRICKSEARCH_API_KEY before syncing stud-point transactions.');
        }

        $page = 1;
        $rows = [];
        do {
            $response = Http::timeout(20)
                ->withHeaders([
                    'Accept' => 'application/json',
                    'User-Agent' => 'Twosignal/1.0',
                ])
                ->get($base.'/get-stud-point-transactions', [
                    'apiKey' => $apiKey,
                    'firebase_id' => $firebaseUid,
                    'per_page' => 100,
                    'page' => $page,
                ]);

            if (! $response->successful() || ! is_array($response->json())) {
                throw new RuntimeException('Stud-point transactions failed for '.$firebaseUid.' (HTTP '.$response->status().').');
            }

            $batch = $response->json('data');
            if (! is_array($batch) || $batch === []) {
                break;
            }

            foreach ($batch as $row) {
                if (is_array($row)) {
                    $rows[] = $row;
                }
            }

            $lastPage = (int) ($response->json('last_page') ?? $page);
            $page++;
        } while ($page <= $lastPage && $page <= 50);

        return $rows;
    }

    /**
     * @param  list<array<string, mixed>>  $rows
     */
    public function store(string $firebaseUid, array $rows): int
    {
        $stored = 0;
        foreach ($rows as $row) {
            $remoteId = $row['id'] ?? null;
            if (! is_numeric($remoteId)) {
                continue;
            }

            $when = $this->parseDate($row['transaction_date'] ?? $row['created_date'] ?? null);
            StudPointTransaction::query()->updateOrCreate(
                ['remote_id' => (int) $remoteId],
                [
                    'etransaction_id' => $this->stringOrNull($row['etransaction_id'] ?? null),
                    'firebase_uid' => $this->stringOrNull($row['firebase_id'] ?? null) ?: $firebaseUid,
                    'statement_month' => ($when ?? now())->timezone($this->timezone())->format('Y-m'),
                    'transaction_date' => $when,
                    'points' => (int) ($row['points'] ?? 0),
                    'transaction_type' => $this->stringOrNull($row['transaction_type'] ?? null),
                    'product_name' => $this->stringOrNull($row['product_name'] ?? null),
                    'currency' => $this->stringOrNull($row['currency'] ?? null),
                ]
            );
            $stored++;
        }

        return $stored;
    }

    public function summaryForMonth(string $firebaseUid, string $month): ?string
    {
        $lines = StudPointTransaction::query()
            ->where('firebase_uid', $firebaseUid)
            ->where('statement_month', $month)
            ->orderBy('transaction_date')
            ->get()
            ->map(function (StudPointTransaction $transaction) {
                $when = $transaction->transaction_date?->timezone($this->timezone())->format('j M Y') ?? $transaction->statement_month;
                $points = $transaction->points;
                $signed = ($points > 0 ? '+' : '').$points;
                $label = $transaction->product_name ?: ($transaction->transaction_type ?: 'Credit change');

                return $when.'  '.$signed.'  '.$label;
            })
            ->all();

        if ($lines === []) {
            return null;
        }

        return implode("\n", $lines);
    }

    public function timezone(): string
    {
        return (string) config('subscriber_points.sync_timezone', 'Europe/London');
    }

    private function parseDate(mixed $value): ?CarbonImmutable
    {
        $value = trim((string) $value);
        if ($value === '') {
            return null;
        }

        return CarbonImmutable::parse($value);
    }

    private function stringOrNull(mixed $value): ?string
    {
        $value = trim((string) $value);

        return $value === '' ? null : $value;
    }
}
