<?php

declare(strict_types=1);

namespace NyonCode\Monitor;

use Illuminate\Support\Str;

/** Turns records into batches within the limits of the server. */
class BatchBuilder
{
    private const MAX = ['checks' => 200, 'retired' => 200, 'signals' => 500, 'exceptions' => 100];

    /** The server accepts 1 MB; the rest is a reserve for the envelope. */
    private const MAX_BYTES = 700_000;

    /**
     * @param  list<array{0: string, 1: array<string, mixed>}>  $records
     * @param  list<array<string, mixed>>  $definitions
     * @param  list<string>  $retired
     * @return list<array<string, mixed>>
     */
    public function build(array $records, array $definitions, array $retired): array
    {
        $checks = array_column($definitions, null, 'key');
        $signals = $exceptions = [];

        foreach ($records as [$type, $data]) {
            match ($type) {
                'check' => is_string($data['key'] ?? null) ? $checks[$data['key']] = $data : null,
                'signal' => $signals[] = $data,
                'exception' => $exceptions[] = $data,
                default => null,
            };
        }

        return $this->split([
            'retired' => $retired,
            'checks' => array_values($checks),
            'signals' => $this->condense($signals),
            'exceptions' => $this->group($exceptions),
        ]);
    }

    /**
     * Of equal results in a row only the last one matters, and a start only
     * while its run has not ended. Otherwise a task running every second, or
     * an hour without connection, would flood the server.
     *
     * @param  list<array<string, mixed>>  $signals
     * @return list<array<string, mixed>>
     */
    private function condense(array $signals): array
    {
        $kept = $last = $starts = [];

        foreach ($signals as $index => $signal) {
            $check = self::text($signal, 'check');
            $kind = self::text($signal, 'kind');

            if (isset($starts[$check]) && $kind !== 'log' && $kind !== 'skip') {
                unset($kept[$starts[$check]], $starts[$check]);
            }

            if ($kind === 'start') {
                $starts[$check] = $index;
            } elseif ($kind !== 'log') {
                if (isset($last[$check]) && self::text($signals[$last[$check]], 'kind') === $kind) {
                    unset($kept[$last[$check]]);
                }

                $last[$check] = $index;
            }

            $kept[$index] = $signal;
        }

        return array_values($kept);
    }

    /**
     * The same error is sent once with a count; the newest one has the details.
     *
     * @param  list<array<string, mixed>>  $exceptions
     * @return list<array<string, mixed>>
     */
    private function group(array $exceptions): array
    {
        $groups = [];

        foreach ($exceptions as $exception) {
            $key = self::text($exception, 'type').'|'.self::text($exception, 'location');
            $count = $groups[$key]['count'] ?? 0;
            $groups[$key] = [...$exception, 'count' => (is_int($count) ? $count : 0) + 1];
        }

        return array_values($groups);
    }

    /**
     * @param  array<string, list<mixed>>  $parts
     * @return list<array<string, mixed>>
     */
    private function split(array $parts): array
    {
        $batches = [];
        $batch = [];
        $bytes = 0;

        foreach ($parts as $part => $items) {
            foreach ($items as $item) {
                $size = strlen((string) json_encode($item, JSON_UNESCAPED_UNICODE));

                if ($batch !== [] && ($bytes + $size > self::MAX_BYTES || count($batch[$part] ?? []) >= self::MAX[$part])) {
                    $batches[] = ['batch_id' => (string) Str::uuid(), ...$batch];
                    $batch = [];
                    $bytes = 0;
                }

                $batch[$part][] = $item;
                $bytes += $size;
            }
        }

        if ($batch !== []) {
            $batches[] = ['batch_id' => (string) Str::uuid(), ...$batch];
        }

        return $batches;
    }

    /** @param  array<string, mixed>  $data */
    private static function text(array $data, string $key): string
    {
        return is_string($data[$key] ?? null) ? $data[$key] : '';
    }
}
