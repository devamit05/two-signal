<?php

namespace App\Http\Controllers;

use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use Illuminate\View\View;

class ErrorLogController extends Controller
{
    public function index(): View
    {
        $path = $this->latestLogPath();
        $entries = $path === null ? [] : $this->entries($path);

        return view('error-logs.index', [
            'entries' => $entries,
            'logFile' => $path === null ? null : basename($path),
        ]);
    }

    private function latestLogPath(): ?string
    {
        $files = File::glob(storage_path('logs/*.log')) ?: [];
        if ($files === []) {
            return null;
        }

        usort($files, fn (string $a, string $b) => filemtime($b) <=> filemtime($a));

        return $files[0];
    }

    /**
     * @return list<array{time: string, level: string, message: string}>
     */
    private function entries(string $path): array
    {
        $size = filesize($path);
        if ($size === false || $size === 0) {
            return [];
        }

        $handle = fopen($path, 'rb');
        if ($handle === false) {
            return [];
        }

        $read = (int) min($size, 500_000);
        fseek($handle, -$read, SEEK_END);
        $chunk = fread($handle, $read) ?: '';
        fclose($handle);

        $parts = preg_split('/\n(?=\[\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}\])/', $chunk) ?: [];
        $entries = [];

        foreach ($parts as $part) {
            if (! preg_match('/^\[(\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2})\] \w+\.(ERROR|CRITICAL|ALERT|EMERGENCY): (.*)$/s', trim($part), $match)) {
                continue;
            }

            $entries[] = [
                'time' => $match[1],
                'level' => $match[2],
                'message' => Str::limit(trim($match[3]), 8000),
            ];
        }

        return array_slice(array_reverse($entries), 0, 40);
    }
}
