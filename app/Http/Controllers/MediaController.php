<?php

namespace App\Http\Controllers;

use App\Models\MediaAsset;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class MediaController extends Controller
{
    public function index(Request $request): View
    {
        $assets = $this->search($request->string('q')->toString())
            ->paginate(36)
            ->withQueryString();

        return view('media.index', [
            'assets' => $assets,
            'q' => $request->string('q')->toString(),
            'maxKb' => (int) config('media.max_kb'),
            'mimes' => (array) config('media.mimes'),
        ]);
    }

    /**
     * JSON feed for the picker used by the composers.
     */
    public function list(Request $request): JsonResponse
    {
        $assets = $this->search($request->string('q')->toString())
            ->limit(60)
            ->get();

        return response()->json([
            'assets' => $assets->map->toPickerArray()->values(),
        ]);
    }

    public function store(Request $request): JsonResponse|RedirectResponse
    {
        try {
            $data = $request->validate([
                'files' => ['required', 'array', 'min:1', 'max:20'],
                'files.*' => [
                    'file',
                    'image',
                    'mimes:'.implode(',', (array) config('media.mimes')),
                    'max:'.(int) config('media.max_kb'),
                ],
            ]);
        } catch (ValidationException $e) {
            // The app only renders JSON errors for /api, so answer the picker's fetch directly.
            if ($request->expectsJson()) {
                return response()->json([
                    'message' => collect($e->errors())->flatten()->first(),
                    'errors' => $e->errors(),
                ], 422);
            }

            throw $e;
        }

        $disk = (string) config('media.disk');
        $created = [];

        foreach ($data['files'] as $file) {
            /** @var UploadedFile $file */
            $path = $file->store((string) config('media.directory'), $disk);
            if ($path === false) {
                continue;
            }

            [$width, $height] = $this->dimensions($file);

            $created[] = MediaAsset::create([
                'name' => Str::limit(pathinfo($file->getClientOriginalName(), PATHINFO_FILENAME), 200, ''),
                'disk' => $disk,
                'path' => $path,
                'mime' => (string) $file->getMimeType(),
                'size' => (int) $file->getSize(),
                'width' => $width,
                'height' => $height,
            ]);
        }

        if ($request->expectsJson()) {
            return response()->json([
                'assets' => collect($created)->map->toPickerArray()->values(),
            ], 201);
        }

        $count = count($created);

        return redirect()
            ->route('media.index')
            ->with('success', $count.' '.Str::plural('image', $count).' uploaded.');
    }

    public function update(Request $request, MediaAsset $asset): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:200'],
            'alt' => ['nullable', 'string', 'max:255'],
        ]);

        $asset->update($data);

        return back()->with('success', 'Image updated.');
    }

    public function destroy(MediaAsset $asset): RedirectResponse
    {
        $asset->delete();

        return back()->with('success', 'Image deleted.');
    }

    private function search(string $q)
    {
        return MediaAsset::query()
            ->when($q !== '', fn ($query) => $query->where('name', 'like', '%'.$q.'%'))
            ->latest('id');
    }

    /**
     * @return array{0: ?int, 1: ?int}
     */
    private function dimensions(UploadedFile $file): array
    {
        $info = @getimagesize($file->getRealPath());

        return $info ? [(int) $info[0], (int) $info[1]] : [null, null];
    }
}
