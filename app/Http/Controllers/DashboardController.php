<?php

namespace App\Http\Controllers;

use App\Models\AppUser;
use App\Models\NotificationCampaign;
use App\Models\PointsCreditEvent;
use App\Services\ComposerAssistant;
use App\Services\OneSignalService;
use Illuminate\View\View;

class DashboardController extends Controller
{
    public function __invoke(OneSignalService $oneSignal, ComposerAssistant $composer): View
    {
        $app = null;
        $recentRemote = [];
        $apiError = null;

        try {
            $app = $oneSignal->getApp();
            $recentRemote = $oneSignal->viewNotifications(10)['notifications'] ?? [];
        } catch (\Throwable $e) {
            $apiError = $e->getMessage();
        }

        $localRecent = NotificationCampaign::query()
            ->latest()
            ->limit(10)
            ->get();

        $stats = [
            'push_sent' => NotificationCampaign::query()->where('channel', 'push')->whereIn('status', ['sent', 'scheduled'])->count(),
            'email_sent' => NotificationCampaign::query()->where('channel', 'email')->whereIn('status', ['sent', 'scheduled'])->count(),
            'users' => AppUser::query()->count(),
            'subscribers' => AppUser::query()->subscribers()->count(),
            'points_pending' => PointsCreditEvent::query()->pending()->count(),
        ];

        $composerConfigured = $composer->isConfigured();

        return view('dashboard', compact('app', 'recentRemote', 'localRecent', 'stats', 'apiError', 'composerConfigured'));
    }
}
