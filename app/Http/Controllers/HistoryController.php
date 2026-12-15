<?php

namespace App\Http\Controllers;

use App\Models\NotificationCampaign;
use App\Services\OneSignalService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class HistoryController extends Controller
{
    public function index(Request $request): View
    {
        $channel = $request->string('channel')->toString();

        $campaigns = NotificationCampaign::query()
            ->when($channel !== '', fn ($q) => $q->where('channel', $channel))
            ->latest()
            ->paginate(25)
            ->withQueryString();

        return view('history.index', compact('campaigns', 'channel'));
    }

    public function show(NotificationCampaign $campaign, OneSignalService $oneSignal): View
    {
        $remote = null;
        $apiError = null;

        if ($campaign->onesignal_id) {
            try {
                $remote = $oneSignal->viewNotification($campaign->onesignal_id);
            } catch (\Throwable $e) {
                $apiError = $e->getMessage();
            }
        }

        return view('history.show', compact('campaign', 'remote', 'apiError'));
    }

    public function cancel(NotificationCampaign $campaign, OneSignalService $oneSignal): RedirectResponse
    {
        if (! $campaign->onesignal_id) {
            return back()->with('error', 'No OneSignal ID on this campaign.');
        }

        try {
            $oneSignal->cancelNotification($campaign->onesignal_id);
            $campaign->update(['status' => 'cancelled']);

            return back()->with('success', 'Notification cancelled in OneSignal.');
        } catch (\Throwable $e) {
            return back()->with('error', 'Cancel failed: '.$e->getMessage());
        }
    }
}
