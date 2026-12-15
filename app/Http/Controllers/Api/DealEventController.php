<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\DealEvent;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class DealEventController extends Controller
{
    /**
     * List pricing-change events from retailer feeds.
     *
     * Query:
     * - since=ISO8601|Y-m-d|Y-m-d H:i:s  (default: last 24h)
     * - retailer=john-lewis|zavvi|lego|lego-us
     * - event=discount_started|discount_increased|...
     * - min_discount=30
     * - set_number=75313
     * - limit=100 (max 500)
     */
    public function index(Request $request): JsonResponse
    {
        $since = $this->parseSince($request->query('since'))
            ?? now()->subDay();

        $limit = min(500, max(1, (int) $request->query('limit', 100)));

        $query = DealEvent::query()
            ->since($since)
            ->orderByDesc('detected_at')
            ->orderByDesc('id');

        if ($request->filled('retailer')) {
            $query->retailer((string) $request->query('retailer'));
        }

        if ($request->filled('event')) {
            $query->where('event', (string) $request->query('event'));
        }

        if ($request->filled('min_discount')) {
            $query->minDiscount((int) $request->query('min_discount'));
        }

        if ($request->filled('set_number')) {
            $query->where('set_number', (string) $request->query('set_number'));
        }

        $events = $query->limit($limit)->get();

        return response()->json([
            'since' => $since->toIso8601String(),
            'count' => $events->count(),
            'events' => $events->map(fn (DealEvent $e) => $e->toApiArray())->values(),
        ]);
    }

    /**
     * Summarise discount activity since a point in time.
     */
    public function summary(Request $request): JsonResponse
    {
        $since = $this->parseSince($request->query('since'))
            ?? now()->subDay();

        $minDiscount = (int) $request->query('min_discount', 1);

        $base = DealEvent::query()
            ->since($since)
            ->where('discount', '>=', $minDiscount);

        if ($request->filled('retailer')) {
            $base->retailer((string) $request->query('retailer'));
        }

        $byEvent = (clone $base)
            ->selectRaw('event, count(*) as total')
            ->groupBy('event')
            ->pluck('total', 'event');

        $byRetailer = (clone $base)
            ->selectRaw('retailer, count(*) as total')
            ->groupBy('retailer')
            ->pluck('total', 'retailer');

        $topDiscounts = (clone $base)
            ->whereIn('event', ['discount_started', 'discount_increased'])
            ->orderByDesc('discount')
            ->orderByDesc('detected_at')
            ->limit(20)
            ->get()
            ->map(fn (DealEvent $e) => $e->toApiArray())
            ->values();

        return response()->json([
            'since' => $since->toIso8601String(),
            'min_discount' => $minDiscount,
            'totals' => [
                'events' => (clone $base)->count(),
                'by_event' => $byEvent,
                'by_retailer' => $byRetailer,
            ],
            'top_discounts' => $topDiscounts,
        ]);
    }

    public function show(DealEvent $dealEvent): JsonResponse
    {
        return response()->json([
            'event' => $dealEvent->toApiArray(),
        ]);
    }

    private function parseSince(mixed $value): ?Carbon
    {
        if ($value === null || $value === '') {
            return null;
        }

        try {
            return Carbon::parse((string) $value);
        } catch (\Throwable) {
            return null;
        }
    }
}
