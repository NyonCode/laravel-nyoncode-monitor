<?php

declare(strict_types=1);

namespace NyonCode\Monitor\Jobs;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use NyonCode\Monitor\Monitor;

/** Proves that the queue is being worked off. Unique, so it cannot pile up behind a dead worker. */
final class QueueProbe implements ShouldBeUnique, ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;

    public int $tries = 1;

    public int $uniqueFor = 3600;

    public function __construct(public readonly string $check, public readonly int $queuedAt) {}

    public function uniqueId(): string
    {
        return $this->check;
    }

    public function handle(Monitor $monitor): void
    {
        // The duration of this check is the time spent waiting in the queue.
        $monitor->signal($this->check, 'success', durationMs: max(0, time() - $this->queuedAt) * 1000);
    }
}
