<?php

namespace App\Http\Controllers;

use App\Models\AppUser;
use App\Models\Deal;
use App\Models\DealEvent;
use App\Models\DealRetailer;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class DealController extends Controller
{
    public function index(Request $request): View
    {
        $filters = [
            'q' => $request->string('q')->toString(),
            'retailer' => $request->string('retailer')->toString(),
            'on_sale' => $request->string('on_sale')->toString(),
            'min_discount' => $request->integer('min_discount', 0),
            'in_stock' => $request->string('in_stock')->toString(),
            'set_number' => $request->string('set_number')->toString(),
        ];

        $deals = Deal::query()
            ->when($filters['q'] !== '', function ($q) use ($filters) {
                $like = '%'.$filters['q'].'%';
                $q->where(function ($inner) use ($like) {
                    $inner->where('product_name', 'like', $like)
                        ->orWhere('set_number', 'like', $like)
                        ->orWhere('aw_product_id', 'like', $like);
                });
            })
            ->when($filters['retailer'] !== '', fn ($q) => $q->where('retailer', $filters['retailer']))
            ->when($filters['set_number'] !== '', fn ($q) => $q->where('set_number', $filters['set_number']))
            ->when($filters['on_sale'] === 'yes', fn ($q) => $q->where('discount', '>', 0))
            ->when($filters['on_sale'] === 'no', fn ($q) => $q->where('discount', '<=', 0))
            ->when($filters['min_discount'] > 0, fn ($q) => $q->where('discount', '>=', $filters['min_discount']))
            ->when($filters['in_stock'] === 'yes', fn ($q) => $q->where('in_stock', true))
            ->when($filters['in_stock'] === 'no', fn ($q) => $q->where('in_stock', false))
            ->orderByDesc('discount')
            ->orderBy('search_price')
            ->paginate(40)
            ->withQueryString();

        $retailers = DealRetailer::query()->orderBy('api_id')->get();
        $countsByApi = Deal::query()
            ->selectRaw('api_id, count(*) as total')
            ->groupBy('api_id')
            ->pluck('total', 'api_id');

        $stats = [
            'total' => Deal::query()->count(),
            'on_sale' => Deal::query()->where('discount', '>', 0)->count(),
            'events' => DealEvent::query()->count(),
            'events_24h' => DealEvent::query()->where('detected_at', '>=', now()->subDay())->count(),
        ];

        return view('deals.index', compact('deals', 'filters', 'retailers', 'countsByApi', 'stats'));
    }

    public function events(Request $request): View
    {
        $filters = [
            'retailer' => $request->string('retailer')->toString(),
            'event' => $request->string('event')->toString(),
            'min_discount' => $request->integer('min_discount', 0),
            'set_number' => $request->string('set_number')->toString(),
        ];

        $events = DealEvent::query()
            ->when($filters['retailer'] !== '', fn ($q) => $q->where('retailer', $filters['retailer']))
            ->when($filters['event'] !== '', fn ($q) => $q->where('event', $filters['event']))
            ->when($filters['min_discount'] > 0, fn ($q) => $q->where('discount', '>=', $filters['min_discount']))
            ->when($filters['set_number'] !== '', fn ($q) => $q->where('set_number', $filters['set_number']))
            ->orderByDesc('detected_at')
            ->orderByDesc('id')
            ->paginate(40)
            ->withQueryString();

        $retailers = DealRetailer::query()->orderBy('api_id')->get();

        $eventTypes = [
            'discount_started',
            'discount_increased',
            'discount_decreased',
            'discount_ended',
            'price_changed',
        ];

        return view('deals.events', compact('events', 'filters', 'retailers', 'eventTypes'));
    }

    /**
     * Open Compose email with this deal event prefilled (manual send).
     */
    public function composeEmail(DealEvent $dealEvent): RedirectResponse
    {
        $draft = $dealEvent->emailDraft();

        $wishlistHint = null;
        if (filled($dealEvent->set_number)) {
            $wishlistCount = AppUser::query()
                ->where(function ($q) use ($dealEvent) {
                    $set = $dealEvent->set_number;
                    $q->whereJsonContains('wishlist', $set)
                        ->orWhereJsonContains('wishlist', (string) (int) $set)
                        ->orWhereJsonContains('collection', $set)
                        ->orWhereJsonContains('collection', (string) (int) $set);
                })
                ->count();

            if ($wishlistCount > 0) {
                $wishlistHint = "{$wishlistCount} app user(s) have set {$dealEvent->set_number} on wishlist/collection — narrow the audience if you want.";
            }
        }

        return redirect()
            ->route('email.create')
            ->withInput([
                'name' => $draft['name'],
                'subject' => $draft['subject'],
                'body' => $draft['body'],
                'from_name' => $draft['from_name'],
                'target_mode' => 'segments',
                'segment_keys' => ['subscribers'],
                'deal_event_id' => $dealEvent->id,
            ])
            ->with('deal_email_context', [
                'event_id' => $dealEvent->id,
                'retailer' => $dealEvent->retailer,
                'set_number' => $dealEvent->set_number,
                'discount' => $dealEvent->discount,
                'url' => $dealEvent->url,
                'wishlist_hint' => $wishlistHint,
            ]);
    }
}
