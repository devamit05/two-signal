<?php

namespace App\Http\Controllers;

use App\Support\DataFeedCatalog;
use App\Support\SegmentCatalog;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class TagCatalogController extends Controller
{
    public function keys(): JsonResponse
    {
        return response()->json([
            'keys' => SegmentCatalog::tagKeys(),
        ]);
    }

    public function samples(Request $request): JsonResponse
    {
        $data = $request->validate([
            'key' => ['required', 'string', 'max:191'],
        ]);

        $key = $data['key'];

        return response()->json([
            'key' => $key,
            'samples' => SegmentCatalog::sampleValuesForTag($key),
        ]);
    }

    public function propertyTokens(): JsonResponse
    {
        return response()->json([
            'tokens' => DataFeedCatalog::propertyTokens(includeTagKeys: true),
        ]);
    }
}
