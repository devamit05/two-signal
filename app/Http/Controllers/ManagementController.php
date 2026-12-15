<?php

namespace App\Http\Controllers;

use App\Services\OneSignalService;
use App\Support\OneSignalPlanLimits;
use Illuminate\View\View;

class ManagementController extends Controller
{
    public function index(OneSignalService $oneSignal): View
    {
        $app = null;
        $apiError = null;

        try {
            $app = $oneSignal->getApp();
        } catch (\Throwable $e) {
            $apiError = $e->getMessage();
        }

        $messageable = (int) data_get($app, 'messageable_players', 0);
        $limits = OneSignalPlanLimits::summary($messageable);

        $channels = collect((array) data_get($app, 'channels', []))
            ->map(fn ($meta, $name) => [
                'name' => (string) $name,
                'enabled' => (bool) data_get($meta, 'enabled', false),
                'platforms' => array_values((array) data_get($meta, 'platforms', [])),
            ])
            ->values()
            ->all();

        $platforms = [
            ['label' => 'iOS (APNs)', 'configured' => filled(data_get($app, 'apns_p8')) || filled(data_get($app, 'apns_certificates'))],
            ['label' => 'Android (FCM)', 'configured' => filled(data_get($app, 'fcm_v1_service_account_json')) || filled(data_get($app, 'gcm_key'))],
            ['label' => 'Chrome web', 'configured' => filled(data_get($app, 'chrome_web_origin'))],
            ['label' => 'Safari web', 'configured' => filled(data_get($app, 'safari_site_origin'))],
        ];

        $integrations = [
            [
                'label' => 'OneSignal REST API',
                'status' => $app ? 'connected' : 'error',
                'detail' => $app
                    ? (string) data_get($app, 'name', 'Connected')
                    : ($apiError ?: 'Not connected'),
            ],
            [
                'label' => 'BrickSearch points feed',
                'status' => filled(config('onesignal.bricksearch.api_key')) ? 'configured' : 'missing',
                'detail' => filled(config('onesignal.bricksearch.api_key'))
                    ? rtrim((string) config('onesignal.bricksearch.api_base'), '/')
                    : 'Set BRICKSEARCH_API_KEY in .env',
            ],
        ];

        return view('management.index', compact(
            'app',
            'apiError',
            'limits',
            'channels',
            'platforms',
            'integrations',
        ));
    }
}
