<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class ImportAppUsers extends Command
{
    protected $signature = 'users:import-csv
                            {file : Path to CSV (email, onesignal_user_id, name, firebase_uid)}
                            {--chunk=1000 : Rows per upsert batch}
                            {--truncate : Empty app_users before import}';

    protected $description = 'Import app_users from CSV (email, onesignal_user_id, name, firebase_uid)';

    public function handle(): int
    {
        set_time_limit(0);
        ini_set('memory_limit', '512M');

        if (! Schema::hasTable('app_users')) {
            $this->error('Table app_users does not exist. Run migrations first.');

            return self::FAILURE;
        }

        $filePath = $this->resolvePath($this->argument('file'));
        if (! is_file($filePath) || ! is_readable($filePath)) {
            $this->error("CSV not found or not readable: {$filePath}");

            return self::FAILURE;
        }

        $chunkSize = max(100, min(5000, (int) $this->option('chunk')));

        if ($this->option('truncate')) {
            if (! $this->confirm('This will TRUNCATE app_users. Continue?', false)) {
                $this->warn('Import cancelled.');

                return self::SUCCESS;
            }

            DB::table('app_users')->truncate();
            $this->info('Table truncated.');
        }

        $handle = fopen($filePath, 'r');
        if ($handle === false) {
            $this->error('Could not open CSV file.');

            return self::FAILURE;
        }

        $header = fgetcsv($handle);
        if ($header === false) {
            fclose($handle);
            $this->error('CSV appears empty.');

            return self::FAILURE;
        }

        $header = array_map(fn ($h) => $this->normalizeHeader((string) $h), $header);
        $index = $this->mapHeaderIndexes($header);

        if (! isset($index['firebase_uid'])) {
            fclose($handle);
            $this->error('CSV must include a firebase_uid column. Found: '.implode(', ', $header));

            return self::FAILURE;
        }

        $this->info("Importing from {$filePath}");
        $this->info("Chunk size: {$chunkSize}");

        $batch = [];
        $now = now()->toDateTimeString();
        $rowNumber = 1;
        $imported = 0;
        $skipped = 0;
        $errors = 0;
        $hasTags = Schema::hasColumn('app_users', 'tags');

        while (($row = fgetcsv($handle)) !== false) {
            $rowNumber++;

            if ($this->rowIsEmpty($row)) {
                $skipped++;
                continue;
            }

            try {
                $mapped = $this->mapRow($row, $index, $now, $hasTags);
            } catch (\Throwable $e) {
                $errors++;
                if ($errors <= 20) {
                    $this->warn("Row {$rowNumber}: {$e->getMessage()}");
                }
                continue;
            }

            if ($mapped['user_id'] === '') {
                $skipped++;
                continue;
            }

            $batch[] = $mapped;

            if (count($batch) >= $chunkSize) {
                $imported += $this->upsertBatch($batch, $hasTags);
                $batch = [];
                $this->line("Processed through CSV row {$rowNumber} (upserted {$imported})...");
            }
        }

        if ($batch !== []) {
            $imported += $this->upsertBatch($batch, $hasTags);
        }

        fclose($handle);

        $this->newLine();
        $this->table(
            ['Metric', 'Count'],
            [
                ['Upserted rows', $imported],
                ['Skipped', $skipped],
                ['Row errors', $errors],
                ['CSV data rows read', max(0, $rowNumber - 1)],
            ]
        );

        $this->info('app_users import complete.');

        return self::SUCCESS;
    }

    private function resolvePath(string $file): string
    {
        if (str_starts_with($file, '/') || preg_match('/^[A-Za-z]:\\\\/', $file)) {
            return $file;
        }

        $fromBase = base_path($file);
        if (is_file($fromBase)) {
            return $fromBase;
        }

        $fromCwd = getcwd().DIRECTORY_SEPARATOR.$file;
        if (is_file($fromCwd)) {
            return $fromCwd;
        }

        return $fromBase;
    }

    private function normalizeHeader(string $header): string
    {
        $header = preg_replace('/^\xEF\xBB\xBF/', '', $header) ?? $header;
        $header = strtolower(trim($header));

        return str_replace([' ', '-'], '_', $header);
    }

    /**
     * @param  list<string|null>  $header
     * @return array<string, int>
     */
    private function mapHeaderIndexes(array $header): array
    {
        $aliases = [
            'email' => ['email'],
            'onesignal_user_id' => [
                'onesignal_user_id',
                'onesignal_id',
                'onesignalid',
                'user_onesignal_id',
            ],
            'name' => ['name', 'display_name'],
            'firebase_uid' => [
                'firebase_uid',
                'firebaseuid',
                'firebase_id',
                'uid',
                'user_id',
            ],
        ];

        $index = [];
        foreach ($aliases as $canonical => $names) {
            foreach ($names as $name) {
                $pos = array_search($name, $header, true);
                if ($pos !== false) {
                    $index[$canonical] = (int) $pos;
                    break;
                }
            }
        }

        return $index;
    }

    /**
     * @param  list<string|null>  $row
     * @param  array<string, int>  $index
     * @return array<string, mixed>
     */
    private function mapRow(array $row, array $index, string $now, bool $hasTags): array
    {
        $get = function (string $key) use ($row, $index): string {
            if (! isset($index[$key])) {
                return '';
            }

            return trim((string) ($row[$index[$key]] ?? ''));
        };

        $firebaseUid = $get('firebase_uid');
        $name = $get('name');
        $email = $get('email');
        $onesignalId = $get('onesignal_user_id');

        $mapped = [
            'user_id' => $firebaseUid,
            'name' => $name !== '' ? $name : null,
            'onesignal_id' => $onesignalId !== '' ? $onesignalId : null,
            'updated_at' => $now,
            'created_at' => $now,
        ];

        if ($hasTags) {
            $tags = [];
            if ($email !== '') {
                $tags['bs_email'] = $email;
            }
            if ($name !== '') {
                $tags['name'] = $name;
            }
            $mapped['tags'] = $tags === [] ? null : json_encode($tags);
        }

        return $mapped;
    }

    /**
     * @param  list<array<string, mixed>>  $batch
     */
    private function upsertBatch(array $batch, bool $hasTags): int
    {
        if ($batch === []) {
            return 0;
        }

        $updateColumns = ['name', 'onesignal_id', 'updated_at'];
        if ($hasTags) {
            $updateColumns[] = 'tags';
        }

        DB::table('app_users')->upsert(
            $batch,
            ['user_id'],
            $updateColumns
        );

        return count($batch);
    }

    /**
     * @param  list<string|null>  $row
     */
    private function rowIsEmpty(array $row): bool
    {
        foreach ($row as $cell) {
            if (trim((string) $cell) !== '') {
                return false;
            }
        }

        return true;
    }
}
