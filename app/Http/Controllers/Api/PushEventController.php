<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\PushDeviceRegistry;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class PushEventController extends Controller
{
    public function store(Request $request, PushDeviceRegistry $registry): JsonResponse
    {
        $data = $request->validate([
            'delivery_id' => ['required', 'integer'],
            'event' => ['required', 'in:opened,received'],
            'revenuecat_id' => ['required', 'string', 'max:255'],
        ]);

        try {
            $delivery = $registry->recordEvent(
                (string) $request->attributes->get('firebase_uid'),
                $data['revenuecat_id'],
                (int) $data['delivery_id'],
                $data['event'],
            );
        } catch (ModelNotFoundException) {
            return response()->json(['error' => 'Not found'], 404);
        }

        return response()->json([
            'id' => $delivery->id,
            'received_at' => $delivery->received_at?->toISOString(),
            'clicked_at' => $delivery->clicked_at?->toISOString(),
        ]);
    }
}
