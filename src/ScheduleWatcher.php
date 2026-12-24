<?php

declare(strict_types=1);

namespace NyonCode\Monitor;

use Cron\CronExpression;
use DateTimeZone;
use Illuminate\Console\Events\ScheduledBackgroundTaskFinished;
use Illuminate\Console\Events\ScheduledTaskFailed;
use Illuminate\Console\Events\ScheduledTaskFinished;
use Illuminate\Console\Events\ScheduledTaskSkipped;
use Illuminate\Console\Events\ScheduledTaskStarting;
use Illuminate\Console\Scheduling\Event;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Str;
use NyonCode\Monitor\Support\ExceptionRecord;
use NyonCode\Monitor\Support\Scrubber;
use NyonCode\Monitor\Support\Settings;
use WeakMap;

/** Every scheduled task as a check: its definition and how each run ended. */
class ScheduleWatcher
{
    /** Our own task; it reports as the check "scheduler" instead. */
    public const SENDER = 'nyon-monitor:send';

    /** @var WeakMap<Event, array{watch?: bool, grace?: int, name?: string}> */
    private WeakMap $options;

    /** @var WeakMap<Event, array{id: string, start: int|float}> */
    private WeakMap $runs;

    public function __construct(private readonly Monitor $monitor)
    {
        /** @var WeakMap<Event, array{watch?: bool, grace?: int, name?: string}> $options */
        $options = new WeakMap;
        /** @var WeakMap<Event, array{id: string, start: int|float}> $runs */
        $runs = new WeakMap;
        $this->options = $options;
        $this->runs = $runs;
    }

    /** @param  array{watch?: bool, grace?: int, name?: string}  $options */
    public function configure(Event $task, array $options): void
    {
        $this->options[$task] = [...($this->options[$task] ?? []), ...$options];
    }

    public function handle(object $event): void
    {
        match (true) {
            $event instanceof ScheduledTaskStarting => $this->starting($event),
            $event instanceof ScheduledTaskFinished => $this->finished($event),
            $event instanceof ScheduledTaskFailed => $this->failed($event),
            $event instanceof ScheduledTaskSkipped => $this->skipped($event),
            $event instanceof ScheduledBackgroundTaskFinished => $this->backgroundFinished($event),
            default => null,
        };
    }

    private function starting(ScheduledTaskStarting $event): void
    {
        $this->runs[$event->task] = ['id' => (string) Str::uuid(), 'start' => hrtime(true)];

        $this->report($event->task, 'start');
    }

    private function finished(ScheduledTaskFinished $event): void
    {
        $task = $event->task;

        // Only newer versions of Laravel say that a held lock prevented the run.
        $overlapped = (get_object_vars($task)['skippedBecauseOverlapping'] ?? false) === true;

        // In the background it has only just started; a non-zero code is
        // followed by ScheduledTaskFailed.
        if ($task->runInBackground || ($task->exitCode ?? 0) !== 0 || $overlapped) {
            return;
        }

        $this->report($task, 'success');
    }

    private function failed(ScheduledTaskFailed $event): void
    {
        $this->report($event->task, 'fail', Monitor::isFailedTask($event->exception) ? '' : ExceptionRecord::message($event->exception), $event->task->exitCode);
    }

    private function backgroundFinished(ScheduledBackgroundTaskFinished $event): void
    {
        $code = $event->task->exitCode;

        $this->report($event->task, ($code ?? 0) === 0 ? 'success' : 'fail', exitCode: $code);
    }

    private function skipped(ScheduledTaskSkipped $event): void
    {
        $task = $event->task;
        $reason = $event->reason ?? null;

        // Another server reports it. A held lock is not a reason to be calm:
        // the previous run may be stuck, and its own deadline has to pass.
        if (($reason instanceof \UnitEnum && $reason->name === 'RanOnAnotherServer')
            || ($task->withoutOverlapping && $task->mutex->exists($task))) {
            return;
        }

        $this->report($task, 'skip');
    }

    /** In maintenance mode Laravel leaves tasks out without any event. */
    public function reportMaintenance(Schedule $schedule): void
    {
        foreach ($this->tasks($schedule) as $key => $task) {
            if (! $task->runsInMaintenanceMode()) {
                $this->monitor->signal($key, 'skip');
            }
        }
    }

    /** @return list<array<string, mixed>> */
    public function definitions(Schedule $schedule): array
    {
        $definitions = [];

        foreach ($this->tasks($schedule) as $key => $task) {
            $timezone = $task->timezone instanceof DateTimeZone ? $task->timezone->getName() : (string) $task->timezone;
            $definitions[] = [
                'key' => $key,
                'name' => mb_substr($this->options[$task]['name'] ?? self::summary($task), 0, 255),
                'cron' => $task->expression,
                'timezone' => $timezone !== '' ? $timezone : config('app.timezone'),
                'grace_seconds' => ($this->options[$task]['grace'] ?? self::defaultGrace($task->expression)) * 60,
            ];
        }

        return $definitions;
    }

    private function report(Event $task, string $kind, string $message = '', ?int $exitCode = null): void
    {
        if (! Settings::bool('schedule.enabled')) {
            return;
        }

        $key = array_search($task, $this->tasks(app(Schedule::class)), true);

        if (! is_string($key)) {
            return;
        }

        // A background task ends in another process, which knows neither.
        $run = $task->runInBackground ? null : ($this->runs[$task] ?? null);
        $duration = $run !== null && in_array($kind, ['success', 'fail'], true)
            ? (int) ((hrtime(true) - $run['start']) / 1_000_000)
            : null;

        $this->monitor->signal($key, $kind, $run['id'] ?? null, $duration, $message, $exitCode);
    }

    /**
     * Watched tasks by the key of their check. The key comes from the name of
     * the task, not from its time, so that rescheduling keeps the history.
     *
     * @return array<string, Event>
     */
    private function tasks(Schedule $schedule): array
    {
        $tasks = [];

        foreach ($schedule->events() as $task) {
            $summary = self::summary($task);

            if ($summary === self::SENDER
                || ! ($this->options[$task]['watch'] ?? true)
                || ! $task->runsInEnvironment(app()->environment())) {
                continue;
            }

            $key = 'schedule:'.$summary;
            $key = mb_strlen($key) > 90 ? mb_substr($key, 0, 80).'-'.substr(sha1($key), 0, 8) : $key;

            for ($unique = $key, $number = 2; isset($tasks[$unique]); $number++) {
                $unique = $key.'#'.$number;
            }

            $tasks[$unique] = $task;
        }

        return $tasks;
    }

    private static function summary(Event $task): string
    {
        // The summary of a plain command also has the output redirection.
        $summary = $task->description ?? $task->command ?? $task->getSummaryForDisplay();
        $summary = Event::normalizeCommand($summary);

        // The arguments of a command can carry a password or an address.
        return Scrubber::clean((string) preg_replace('~^php artisan ~', '', $summary), 1000);
    }

    /** Half of the interval, but between ten minutes and an hour. */
    private static function defaultGrace(string $expression): int
    {
        $cron = new CronExpression($expression);
        $next = $cron->getNextRunDate();
        $minutes = intdiv($cron->getNextRunDate($next)->getTimestamp() - $next->getTimestamp(), 60);

        return min(60, max(10, intdiv($minutes, 2)));
    }
}
