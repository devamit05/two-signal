<?php

namespace App\Support;

use App\Models\AppUser;
use App\Models\CreditTransaction;
use Carbon\CarbonInterface;

class CreditActivity
{
    public static function html(?AppUser $user, ?CarbonInterface $from = null, ?CarbonInterface $to = null): string
    {
        if ($user === null) {
            return self::table([
                ['22 Oct 2026', '+50', 'Credits added'],
            ]);
        }

        $tags = is_array($user->tags) ? $user->tags : [];
        $firebaseUid = (string) ($tags['firebase_uid'] ?? $user->user_id ?? '');
        if ($firebaseUid === '') {
            return self::emptyRow();
        }

        $query = CreditTransaction::query()
            ->where('firebase_uid', $firebaseUid)
            ->where('points_delta', '!=', 0)
            ->orderBy('occurred_on');

        if ($from !== null && $to !== null) {
            $query->whereBetween('occurred_on', [
                $from->toDateString(),
                $to->toDateString(),
            ]);
        } else {
            $query->where('statement_month', now()->timezone(config('subscriber_points.sync_timezone', 'Europe/London'))->format('Y-m'));
        }

        $rows = [];
        foreach ($query->get() as $transaction) {
            $delta = (int) $transaction->points_delta;
            $sign = $delta > 0 ? '+' : '';
            $rows[] = [
                $transaction->occurred_on?->timezone(config('app.timezone'))->format('j M Y') ?? '',
                $sign.$delta,
                (string) ($transaction->description ?: 'Balance change'),
            ];
        }

        return $rows === [] ? self::emptyRow() : self::table($rows);
    }

    /**
     * @return array{earned: int, redeemed: int, net: int, loyalty: int}
     */
    public static function totals(?AppUser $user, ?CarbonInterface $from = null, ?CarbonInterface $to = null, int $monthlyGift = 0): array
    {
        $empty = ['earned' => 0, 'redeemed' => 0, 'net' => 0, 'loyalty' => 0];
        if ($user === null) {
            return ['earned' => 50, 'redeemed' => 2000, 'net' => -1900, 'loyalty' => 50];
        }

        $tags = is_array($user->tags) ? $user->tags : [];
        $firebaseUid = (string) ($tags['firebase_uid'] ?? $user->user_id ?? '');
        if ($firebaseUid === '') {
            return $empty;
        }

        $query = CreditTransaction::query()
            ->where('firebase_uid', $firebaseUid)
            ->where('points_delta', '!=', 0);

        if ($from !== null && $to !== null) {
            $query->whereBetween('occurred_on', [
                $from->toDateString(),
                $to->toDateString(),
            ]);
        } else {
            $query->where('statement_month', now()->timezone(config('subscriber_points.sync_timezone', 'Europe/London'))->format('Y-m'));
        }

        $earned = 0;
        $redeemed = 0;
        $loyalty = 0;
        foreach ($query->get() as $transaction) {
            $delta = (int) $transaction->points_delta;
            if ($delta > 0) {
                $earned += $delta;
                if ($monthlyGift > 0 && $delta === $monthlyGift) {
                    $loyalty += $delta;
                }
            } elseif ($delta < 0) {
                $redeemed += abs($delta);
            }
        }

        return [
            'earned' => $earned,
            'redeemed' => $redeemed,
            'net' => $earned - $redeemed,
            'loyalty' => $loyalty,
        ];
    }

    /**
     * @param  list<array{0: string, 1: string, 2: string}>  $rows
     */
    private static function table(array $rows): string
    {
        $body = '';
        foreach ($rows as [$date, $delta, $label]) {
            $body .= '<tr>'
                .'<td style="padding:8px 0;border-bottom:1px solid #d5dbe3;font-family:Arial,Helvetica,sans-serif;font-size:14px;color:#142033">'.e($date).'</td>'
                .'<td style="padding:8px 8px;border-bottom:1px solid #d5dbe3;font-family:Arial,Helvetica,sans-serif;font-size:14px;color:#142033">'.e($label).'</td>'
                .'<td align="right" style="padding:8px 0;border-bottom:1px solid #d5dbe3;font-family:Arial,Helvetica,sans-serif;font-size:14px;font-weight:700;color:#142033">'.e($delta).'</td>'
                .'</tr>';
        }

        return '<p style="font-family:Arial,Helvetica,sans-serif;font-size:12px;letter-spacing:0.16em;text-transform:uppercase;color:#5c6b7a;margin:18px 0 8px">This month</p>'
            .'<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0">'
            .'<tr>'
            .'<td style="padding:0 0 6px;font-family:Arial,Helvetica,sans-serif;font-size:12px;color:#5c6b7a">Date</td>'
            .'<td style="padding:0 8px 6px;font-family:Arial,Helvetica,sans-serif;font-size:12px;color:#5c6b7a">Change</td>'
            .'<td align="right" style="padding:0 0 6px;font-family:Arial,Helvetica,sans-serif;font-size:12px;color:#5c6b7a">Credits</td>'
            .'</tr>'
            .$body
            .'</table>';
    }

    private static function emptyRow(): string
    {
        return '<p style="font-family:Arial,Helvetica,sans-serif;font-size:12px;letter-spacing:0.16em;text-transform:uppercase;color:#5c6b7a;margin:18px 0 8px">This month</p>'
            .'<p style="font-family:Arial,Helvetica,sans-serif;font-size:14px;line-height:1.5;color:#142033;margin:0">No credit changes this month.</p>';
    }
}
