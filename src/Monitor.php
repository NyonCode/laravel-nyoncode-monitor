<?php

declare(strict_types=1);

namespace NyonCode\Monitor;

use Closure;
use Illuminate\Support\Str;
use NyonCode\Monitor\Support\ExceptionRecord;
use NyonCode\Monitor\Support\Scrubber;
use NyonCode\Monitor\Support\Settings;
use Throwable;
use WeakMap;

/**
 * What the application calls to report something. Writes to the local
 * {@see Spool} only, never to the network, and never throws: monitoring must
 * not break what it watches.
 */
class Monitor
{
    /** Job being processed by this worker, for the context of an exception. */
    public ?string $currentJob = null;

    /** @var WeakMap<Throwable, true> */
    private WeakMap $reported;

    public function __construct(private readonly Spool $spool)
    {
        /** @var WeakMap<Throwable, true> $reported */
        $reported = new WeakMap;
        $this->reported = $reported;
    }

    /** The check is fine. Give an interval the first time, a day is assumed otherwise. */
    public function ping(string $check, ?int $everyMinutes = null, ?int $graceMinutes = null, ?string $cron = null, ?string $name = null): void
    {
        $this->define($check, $everyMinutes, $graceMinutes, $cron, $name);
        $this->signal($check, 'success');
    }

    public function fail(string $check, string $message = ''): void
    {
        $this->signal($check, 'fail', message: $message);
    }

    /**
     * Runs the callback and reports how it ended and how long it took.
     *
     * @template T
     *
     * @param  Closure(): T  $callback
     * @return T
     */
    public function run(string $check, Closure $callback, ?int $everyMinutes = null, ?int $graceMinutes = null, ?string $cron = null, ?string $name = null): mixed
    {
        $run = (string) Str::uuid();
        $start = hrtime(true);
        $this->define($check, $everyMinutes, $graceMinutes, $cron, $name);
        $this->signal($check, 'start', $run);

        try {
            $result = $callback();
        } catch (Throwable $exception) {
            $this->signal($check, 'fail', $run, self::since($start), ExceptionRecord::message($exception));

            throw $exception;
        }

        $this->signal($check, 'success', $run, self::since($start));

        return $result;
    }

    public function exception(Throwable $exception): void
    {
        $this->quietly(function () use ($exception): void {
            // In the console the handler is wrapped in another one and calls twice.
            if (isset($this->reported[$exception]) || ! Settings::bool('exceptions.enabled') || $this->isIgnored($exception)) {
                return;
            }

            $this->reported[$exception] = true;

            $this->spool->append('exception', ExceptionRecord::make($exception, $this->currentJob));
        });
    }

    /** @internal */
    public function signal(string $check, string $kind, ?string $run = null, ?int $durationMs = null, string $message = '', ?int $exitCode = null): void
    {
        $this->quietly(fn () => $this->spool->append('signal', array_filter([
            'check' => mb_substr($check, 0, 100),
            'kind' => $kind,
            'at' => now()->toIso8601ZuluString('millisecond'),
            'run_id' => $run,
            'duration_ms' => $durationMs,
            'exit_code' => $exitCode !== null && $exitCode >= 0 && $exitCode <= 255 ? $exitCode : null,
            'message' => Scrubber::clean($message, 2000),
        ], fn (mixed $value): bool => $value !== null && $value !== '')));
    }

    private function define(string $check, ?int $everyMinutes, ?int $graceMinutes, ?string $cron, ?string $name): void
    {
        $definition = array_filter([
            'name' => $name,
            'cron' => $cron,
            'timezone' => $cron !== null ? config('app.timezone') : null,
            'period_seconds' => $cron === null && $everyMinutes !== null ? max(1, $everyMinutes) * 60 : null,
            'grace_seconds' => $graceMinutes !== null ? max(1, $graceMinutes) * 60 : null,
        ], fn (mixed $value): bool => $value !== null);

        if ($definition !== []) {
            $this->quietly(fn () => $this->spool->append('check', ['key' => mb_substr($check, 0, 100), ...$definition]));
        }
    }

    private function isIgnored(Throwable $exception): bool
    {
        foreach (Settings::strings('exceptions.ignore') as $class) {
            if ($exception instanceof $class) {
                return true;
            }
        }

        return self::isFailedTask($exception);
    }

    /**
     * The scheduler wraps the exit code of a failed command in this. The task
     * reports the code itself and the command has reported the real cause.
     *
     * @internal
     */
    public static function isFailedTask(Throwable $exception): bool
    {
        return $exception::class === \Exception::class
            && preg_match('/^Scheduled command \[.*\] failed with exit code \[/s', $exception->getMessage()) === 1;
    }

    /**
     * @internal
     *
     * @param  Closure(): mixed  $callback
     */
    public function quietly(Closure $callback): void
    {
        if (! Settings::active()) {
            return;
        }

        try {
            $callback();
        } catch (Throwable) {
            // `nyon-monitor:test` tells why records cannot be written.
        }
    }

    private static function since(int|float $start): int
    {
        return (int) ((hrtime(true) - $start) / 1_000_000);
    }
}
