<?php

declare(strict_types=1);

namespace NyonCode\Monitor;

use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Factory;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Log;
use Laravel\Horizon\Contracts\MasterSupervisorRepository;
use NyonCode\Monitor\Support\Settings;
use Throwable;

/** Runs every minute: collects, builds batches and delivers them. */
class Sender
{
    /** A long backlog continues in the next minute, the scheduler must not wait. */
    private const BUDGET_SECONDS = 20;

    /** Why the last run stopped; null when everything was delivered. */
    public ?string $error = null;

    public function __construct(
        private readonly Monitor $monitor,
        private readonly Spool $spool,
        private readonly BatchBuilder $builder,
        private readonly ScheduleWatcher $tasks,
        private readonly QueueWatcher $queues,
        private readonly Factory $http,
    ) {}

    /** @return bool everything has been delivered */
    public function run(Schedule $schedule): bool
    {
        $this->error = null;

        if (! Settings::active()) {
            $this->error = 'Monitoring is switched off: no key, or an excluded environment.';

            return false;
        }

        try {
            $entered = $this->spool->exclusively(function () use ($schedule): void {
                $this->step(fn () => $this->queues->probe());
                $this->step(fn () => $this->horizon());

                if (app()->isDownForMaintenance() && Settings::bool('schedule.enabled')) {
                    $this->step(fn () => $this->tasks->reportMaintenance($schedule));
                }

                // New records wait while older batches do. During an outage
                // they stay together instead of becoming a batch a minute.
                if ($this->deliver()) {
                    $this->collect($schedule);
                    $this->deliver();
                }
            });

            if (! $entered) {
                $this->error = 'Another process is sending right now.';
            }
        } catch (Throwable $exception) {
            $this->error = $exception->getMessage();
        }

        return $this->error === null;
    }

    private function collect(Schedule $schedule): void
    {
        $this->monitor->ping('scheduler', everyMinutes: 1, graceMinutes: 5, name: 'Scheduler');

        $definitions = [
            ...(Settings::bool('schedule.enabled') ? $this->tasks->definitions($schedule) : []),
            ...$this->queues->definitions(),
        ];
        $keys = array_values(array_filter(array_column($definitions, 'key'), is_string(...)));
        $known = array_filter((array) ($this->spool->state()['checks'] ?? []), is_string(...));

        $this->spool->store($this->builder->build(
            $this->spool->take(),
            $definitions,
            // What was here last time and is not any more would look like an outage.
            array_values(array_diff($known, $keys)),
        ));
        $this->spool->remember(['checks' => $keys]);
    }

    private function deliver(): bool
    {
        $deadline = microtime(true) + self::BUDGET_SECONDS;

        foreach ($this->spool->pending() as $file) {
            if (microtime(true) > $deadline) {
                $this->error = 'More records are waiting, they continue in the next run.';

                return false;
            }

            if (! $this->send($this->spool->read($file))) {
                return false;
            }

            @unlink($file);
        }

        return true;
    }

    /**
     * @param  array<string, mixed>  $batch
     * @return bool the batch is done with, whether accepted or refused for good
     */
    private function send(array $batch): bool
    {
        try {
            $response = $this->http
                ->withToken(Settings::string('key'))
                ->acceptJson()
                ->connectTimeout(min(5, Settings::int('timeout', 10)))
                ->timeout(Settings::int('timeout', 10))
                ->withoutRedirecting()
                // The clock of this server is compared by the time of sending.
                ->post(rtrim(Settings::string('url'), '/').'/api/monitor/v1/batch', [...$batch, 'sent_at' => now()->toIso8601ZuluString('millisecond')]);
        } catch (ConnectionException $exception) {
            $this->error = 'The server cannot be reached: '.$exception->getMessage();

            return false;
        }

        if ($response->successful()) {
            return true;
        }

        $this->error = "The server answered {$response->status()}: ".$this->reason($response);

        // Repeating a refused content cannot help, and it would block the rest.
        if (in_array($response->status(), [413, 422], true)) {
            Log::warning('[nyon-monitor] A batch was refused and dropped. '.$this->error);

            return true;
        }

        return false;
    }

    private function reason(Response $response): string
    {
        $message = $response->json('message');

        return is_string($message) ? mb_substr($message, 0, 300) : 'no explanation';
    }

    private function horizon(): void
    {
        if (! interface_exists(MasterSupervisorRepository::class) || ! app()->bound(MasterSupervisorRepository::class)) {
            return;
        }

        $masters = array_column((array) app(MasterSupervisorRepository::class)->all(), 'status');

        if (in_array('running', $masters, true)) {
            $this->monitor->ping('horizon', everyMinutes: 1, graceMinutes: 5, name: 'Horizon');
        } else {
            $this->monitor->fail('horizon', $masters === [] ? 'Horizon is not running.' : 'Horizon is paused.');
        }
    }

    /** One source of data failing must not stop the others from being sent. */
    private function step(callable $callback): void
    {
        try {
            $callback();
        } catch (Throwable $exception) {
            Log::warning('[nyon-monitor] '.$exception->getMessage());
        }
    }
}
