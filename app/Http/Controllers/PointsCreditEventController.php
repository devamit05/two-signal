<?php

namespace App\Http\Controllers;

use App\Models\PointsCreditEvent;
use App\Services\SubscriberPointsDispatcher;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class PointsCreditEventController extends Controller
{
    public function index(Request $request): View
    {
        $status = $request->string('status')->toString();

        $events = PointsCreditEvent::query()
            ->when($status === 'pending', fn ($q) => $q->pending())
            ->when($status === 'sent', fn ($q) => $q->where('notify_pending', false))
            ->latest()
            ->paginate(40)
            ->withQueryString();

        $stats = [
            'pending' => PointsCreditEvent::query()->pending()->count(),
            'sent' => PointsCreditEvent::query()->where('notify_pending', false)->count(),
            'failed' => PointsCreditEvent::query()->pending()->where('attempts', '>', 0)->count(),
        ];

        return view('points-events.index', compact('events', 'stats', 'status'));
    }

    public function dispatch(SubscriberPointsDispatcher $dispatcher): RedirectResponse
    {
        $stats = $dispatcher->dispatchPending();

        $msg = 'Processed '.$stats['processed']
            .' · sent '.$stats['sent']
            .' · failed '.$stats['failed'];

        return back()->with($stats['failed'] > 0 ? 'error' : 'success', $msg);
    }
}
