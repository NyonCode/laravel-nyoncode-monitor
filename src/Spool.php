<?php

declare(strict_types=1);

namespace NyonCode\Monitor;

use NyonCode\Monitor\Support\Settings;
use RuntimeException;

/**
 * Records waiting to be sent, on the local disk.
 *
 * Any process appends lines to one file; the sender turns them into batches,
 * each in its own file that disappears once the server confirms it. A batch
 * never changes, so repeating it after a lost reply counts nothing twice.
 */
class Spool
{
    private const CURRENT = 'records.ndjson';

    private const MAX_AGE_DAYS = 7;

    /** @param  array<string, mixed>  $data */
    public function append(string $type, array $data): void
    {
        $line = json_encode([$type, $data], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE)."\n";

        $this->locked('write.lock', function () use ($line): void {
            $file = $this->path(self::CURRENT);
            clearstatcache(true, $file);

            // Full means the sender has been failing for long; new records are
            // dropped rather than filling the disk of the application.
            if (is_file($file) && filesize($file) + strlen($line) > Settings::int('spool.max_kilobytes', 5120) * 1024) {
                return;
            }

            $this->write($file, $line, FILE_APPEND);
        });
    }

    /**
     * Runs the callback unless another process is already sending.
     *
     * @param  callable(): void  $callback
     */
    public function exclusively(callable $callback): bool
    {
        return $this->locked('send.lock', $callback, LOCK_EX | LOCK_NB);
    }

    /**
     * Takes everything written so far out of the shared file.
     *
     * @return list<array{0: string, 1: array<string, mixed>}>
     */
    public function take(): array
    {
        $taken = $this->path('taken.ndjson');

        // A leftover means the last run died before it stored the batches.
        if (! is_file($taken)) {
            $this->locked('write.lock', function () use ($taken): void {
                if (is_file($current = $this->path(self::CURRENT))) {
                    rename($current, $taken);
                }
            });
        }

        $records = [];

        foreach (is_file($taken) ? (file($taken, FILE_IGNORE_NEW_LINES) ?: []) : [] as $line) {
            $record = json_decode($line, true);

            if (is_array($record) && is_string($record[0] ?? null) && is_array($record[1] ?? null)) {
                /** @var array{0: string, 1: array<string, mixed>} $record */
                $records[] = $record;
            }
        }

        return $records;
    }

    /**
     * Stores the batches and forgets the records they were made from.
     *
     * @param  list<array<string, mixed>>  $batches
     */
    public function store(array $batches): void
    {
        foreach ($batches as $index => $batch) {
            $file = $this->path(sprintf('batch-%d-%04d.json', (int) (microtime(true) * 1000), $index));
            $this->write($file.'.tmp', json_encode($batch, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE));
            rename($file.'.tmp', $file);
        }

        @unlink($this->path('taken.ndjson'));
    }

    /**
     * Batches waiting for the server, oldest first; too old ones are dropped.
     *
     * @return list<string>
     */
    public function pending(): array
    {
        $files = glob($this->path('batch-*.json')) ?: [];
        sort($files, SORT_NATURAL);

        return array_values(array_filter($files, function (string $file): bool {
            if (filemtime($file) >= time() - self::MAX_AGE_DAYS * 86400) {
                return true;
            }

            @unlink($file);

            return false;
        }));
    }

    /** @return array<string, mixed> */
    public function read(string $file): array
    {
        $content = is_file($file) ? json_decode((string) file_get_contents($file), true) : null;

        /** @var array<string, mixed> */
        return is_array($content) ? $content : [];
    }

    /** @return array<string, mixed> */
    public function state(): array
    {
        return $this->read($this->path('state.json'));
    }

    /** @param  array<string, mixed>  $state */
    public function remember(array $state): void
    {
        $file = $this->path('state.json');
        $this->write($file.'.tmp', json_encode([...$this->state(), ...$state], JSON_THROW_ON_ERROR));
        rename($file.'.tmp', $file);
    }

    private function path(string $name): string
    {
        $directory = Settings::string('spool.path', storage_path('nyon-monitor'));

        if (! is_dir($directory)) {
            @mkdir($directory, 0775, true);
            @file_put_contents($directory.'/.gitignore', "*\n");
        }

        return $directory.'/'.$name;
    }

    private function write(string $file, string $content, int $flags = 0): void
    {
        $isNew = ! is_file($file);

        if (@file_put_contents($file, $content, $flags) === false) {
            throw new RuntimeException("Cannot write to {$file}.");
        }

        // The web server and the scheduler often run as different users.
        if ($isNew) {
            @chmod($file, 0664);
        }
    }

    /**
     * @param  callable(): void  $callback
     * @param  int<0, 7>  $operation
     */
    private function locked(string $name, callable $callback, int $operation = LOCK_EX): bool
    {
        $file = $this->path($name);
        $isNew = ! is_file($file);
        $handle = @fopen($file, 'c');

        if ($handle === false) {
            throw new RuntimeException("Cannot write to {$file}.");
        }

        if ($isNew) {
            @chmod($file, 0664);
        }

        try {
            if (! flock($handle, $operation)) {
                return false;
            }

            $callback();

            return true;
        } finally {
            flock($handle, LOCK_UN);
            fclose($handle);
        }
    }
}
