<?php

namespace App\Support;

use Illuminate\Support\Facades\Artisan;
use Throwable;

class BackgroundCommand
{
    public static function start(string $artisanArguments): bool
    {
        $command = escapeshellarg(PHP_BINARY).' '
            .escapeshellarg(base_path('artisan')).' '
            .$artisanArguments;

        if (PHP_OS_FAMILY === 'Windows') {
            if (function_exists('popen')) {
                \pclose(\popen('start /B '.$command, 'r'));

                return true;
            }

            return self::runAfterResponse($artisanArguments);
        }

        if (self::launchUnix($command)) {
            return true;
        }

        return self::runAfterResponse($artisanArguments);
    }

    private static function launchUnix(string $command): bool
    {
        $nohup = 'nohup '.$command.' > /dev/null 2>&1 &';

        if (function_exists('exec')) {
            \exec($nohup);

            return true;
        }

        if (function_exists('proc_open')) {
            $descriptors = [
                0 => ['file', '/dev/null', 'r'],
                1 => ['file', '/dev/null', 'w'],
                2 => ['file', '/dev/null', 'w'],
            ];
            $process = @\proc_open($nohup, $descriptors, $pipes);
            if (\is_resource($process)) {
                \proc_close($process);

                return true;
            }
        }

        if (function_exists('shell_exec')) {
            \shell_exec($nohup);

            return true;
        }

        return false;
    }

    private static function runAfterResponse(string $artisanArguments): bool
    {
        register_shutdown_function(static function () use ($artisanArguments): void {
            if (function_exists('set_time_limit')) {
                @\set_time_limit(0);
            }
            if (function_exists('ini_set')) {
                @\ini_set('memory_limit', '512M');
            }

            try {
                self::callArtisan($artisanArguments);
            } catch (Throwable $e) {
                report($e);
            }
        });

        return true;
    }

    private static function callArtisan(string $artisanArguments): void
    {
        $parts = preg_split('/\s+/', trim($artisanArguments), 2) ?: [];
        $signature = $parts[0] ?? '';
        $arg = $parts[1] ?? null;

        if ($signature === 'segments:refresh-members' && $arg !== null && $arg !== '') {
            Artisan::call($signature, ['audience' => $arg]);

            return;
        }

        if ($signature !== '' && $arg === null) {
            Artisan::call($signature);

            return;
        }

        if ($signature !== '') {
            Artisan::call($signature, ['audience' => $arg]);
        }
    }
}
