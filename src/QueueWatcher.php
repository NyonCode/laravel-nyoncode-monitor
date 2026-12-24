<?php

declare(strict_types=1);

namespace NyonCode\Monitor;

use NyonCode\Monitor\Jobs\QueueProbe;
use NyonCode\Monitor\Support\ExceptionRecord;
use NyonCode\Monitor\Support\Settings;
use Throwable;

/**
 * Sends a small job through every queue. Whether a worker process exists says
 * little (many are restarted all the time); whether work gets done does.
 */
class QueueWatcher
{
    private const PERIOD = 300;

    public function __construct(private readonly Monitor $monitor, private readonly Spool $spool) {}

    /** @return list<array<string, mixed>> */
    public function definitions(): array
    {
        $definitions = [];

        foreach ($this->queues() as $key => [$connection, $queue]) {
            $definitions[] = [
                'key' => $key,
                'name' => "Queue {$queue} ({$connection})",
                'period_seconds' => self::PERIOD,
                'grace_seconds' => max(1, Settings::int('queues.grace_minutes', 10)) * 60,
            ];
        }

        return $definitions;
    }

    public function probe(): void
    {
        $queues = $this->queues();
        $last = $this->spool->state()['probed_at'] ?? 0;

        // A few seconds of slack: the scheduler does not start on the dot.
        if ($queues === [] || (is_int($last) && $last > time() - self::PERIOD + 10)) {
            return;
        }

        $this->spool->remember(['probed_at' => time()]);

        foreach ($queues as $key => [$connection, $queue]) {
            try {
                dispatch(new QueueProbe($key, time()))->onConnection($connection)->onQueue($queue);
            } catch (Throwable $exception) {
                $this->monitor->fail($key, 'The job could not be queued: '.ExceptionRecord::message($exception));
            }
        }
    }

    /** @return array<string, array{0: string, 1: string}> connection and queue by the key of the check */
    private function queues(): array
    {
        if (! Settings::bool('queues.enabled')) {
            return [];
        }

        $names = config('nyon-monitor.queues.names') !== null
            ? Settings::strings('queues.names')
            : ($this->horizonQueues() ?: [$this->defaultQueue()]);
        $queues = [];

        foreach ($names as $name) {
            [$connection, $queue] = [...explode(':', $name, 2), 'default'];
            $driver = config("queue.connections.{$connection}.driver");

            if (is_string($driver) && ! in_array($driver, ['sync', 'null', 'deferred', 'background'], true)) {
                $queues[mb_substr("queue:{$connection}:{$queue}", 0, 100)] = [$connection, $queue];
            }
        }

        return $queues;
    }

    private function defaultQueue(): string
    {
        $connection = config('queue.default');
        $connection = is_string($connection) ? $connection : 'sync';
        $queue = config("queue.connections.{$connection}.queue");

        return $connection.':'.(is_string($queue) ? $queue : 'default');
    }

    /** @return list<string> */
    private function horizonQueues(): array
    {
        $defaults = (array) config('horizon.defaults');
        $supervisors = (array) config('horizon.environments.'.app()->environment());
        $names = [];

        foreach ($supervisors as $supervisor => $options) {
            $options = [...(array) ($defaults[$supervisor] ?? []), ...(array) $options];
            $connection = is_string($options['connection'] ?? null) ? $options['connection'] : 'redis';
            $queues = $options['queue'] ?? ['default'];

            foreach (is_string($queues) ? explode(',', $queues) : (array) $queues as $queue) {
                if (is_string($queue)) {
                    $names[] = $connection.':'.trim($queue);
                }
            }
        }

        return array_values(array_unique($names));
    }
}
