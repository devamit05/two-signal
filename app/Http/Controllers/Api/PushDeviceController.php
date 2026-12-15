<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\PushDeviceRegistry;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class PushDeviceController extends Controller
{
    public function store(Request $request, PushDeviceRegistry $registry): JsonResponse
    {
        $data = $request->validate([
            'token' => ['required', 'string', 'max:512'],
            'platform' => ['required', 'in:ios,android'],
            'app_version' => ['nullable', 'string', 'max:32'],
            'locale' => ['nullable', 'string', 'max:35'],
            'permission_status' => ['required', 'in:authorized,denied,provisional,not_determined'],
            'revenuecat_id' => ['required', 'string', 'max:255'],
        ]);

        try {
            $device = $registry->register((string) $request->attributes->get('firebase_uid'), [
                'token' => $data['token'],
                'platform' => $data['platform'],
                'app_version' => $data['app_version'] ?? null,
                'locale' => $data['locale'] ?? null,
                'permission_status' => $data['permission_status'],
                'revenuecat_id' => $data['revenuecat_id'],
            ]);
        } catch (ModelNotFoundException) {
            return response()->json(['error' => 'Not found'], 404);
        }

        return response()->json([
            'id' => $device->id,
            'app_user_id' => $device->app_user_id,
            'firebase_uid' => $device->firebase_uid,
        ]);
    }

    public function destroy(Request $request, PushDeviceRegistry $registry): JsonResponse
    {
        $data = $request->validate([
            'token' => ['required', 'string', 'max:512'],
            'revenuecat_id' => ['required', 'string', 'max:255'],
        ]);

        try {
            $device = $registry->unregister(
                (string) $request->attributes->get('firebase_uid'),
                $data['revenuecat_id'],
                $data['token'],
            );
        } catch (ModelNotFoundException) {
            return response()->json(['error' => 'Not found'], 404);
        }

        return response()->json([
            'id' => $device->id,
            'disabled_at' => $device->disabled_at?->toISOString(),
        ]);
    }
}
