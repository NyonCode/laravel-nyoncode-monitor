<?php

declare(strict_types=1);

namespace NyonCode\Monitor\Providers;

use Illuminate\Console\Events\ScheduledBackgroundTaskFinished;
use Illuminate\Console\Events\ScheduledTaskFailed;
use Illuminate\Console\Events\ScheduledTaskFinished;
use Illuminate\Console\Events\ScheduledTaskSkipped;
use Illuminate\Console\Events\ScheduledTaskStarting;
use Illuminate\Console\Scheduling\Event as ScheduledTask;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Contracts\Debug\ExceptionHandler;
use Illuminate\Queue\Events\JobProcessing;
use Illuminate\Queue\Events\Looping;
use Illuminate\Support\Facades\Event;
use NyonCode\LaravelPackageToolkit\Contracts\Packable;
use NyonCode\LaravelPackageToolkit\Packager;
use NyonCode\LaravelPackageToolkit\PackageServiceProvider;
use NyonCode\Monitor\Commands\SendCommand;
use NyonCode\Monitor\Commands\TestCommand;
use NyonCode\Monitor\Monitor;
use NyonCode\Monitor\QueueWatcher;
use NyonCode\Monitor\ScheduleWatcher;
use NyonCode\Monitor\Sender;
use NyonCode\Monitor\Spool;
use NyonCode\Monitor\Support\Settings;
use Throwable;

final class MonitorServiceProvider extends PackageServiceProvider implements Packable
{
    public function configure(Packager $packager): void
    {
        $packager
            ->name('nyon-monitor')
            ->hasConfig()
            ->hasCommands([SendCommand::class, TestCommand::class])
            ->hasAbout()
            ->registeredPackage(function (): void {
                foreach ([Spool::class, Monitor::class, ScheduleWatcher::class, QueueWatcher::class] as $class) {
                    $this->app->singleton($class);
                }
            })
            ->bootedPackage(function (): void {
                $this->registerMacros();

                if (! Settings::active()) {
                    return;
                }

                $this->watchExceptions();
                $this->watchSchedule();
                $this->rememberCurrentJob();
            });
    }

    /** Always, so that a schedule using them works without a key as well. */
    private function registerMacros(): void
    {
        ScheduledTask::macro('doNotMonitor', function (): ScheduledTask {
            /** @var ScheduledTask $this */
            app(ScheduleWatcher::class)->configure($this, ['watch' => false]);

            return $this;
        });

        ScheduledTask::macro('monitor', function (?int $graceMinutes = null, ?string $name = null): ScheduledTask {
            /** @var ScheduledTask $this */
            app(ScheduleWatcher::class)->configure($this, array_filter([
                'grace' => $graceMinutes !== null ? max(1, $graceMinutes) : null,
                'name' => $name,
            ], fn (int|string|null $value): bool => $value !== null));

            return $this;
        });
    }

    private function watchExceptions(): void
    {
        $this->callAfterResolving(ExceptionHandler::class, function (object $handler): void {
            if (method_exists($handler, 'reportable')) {
                $handler->reportable(function (Throwable $exception): void {
                    app(Monitor::class)->exception($exception);
                });
            }
        });
    }

    private function watchSchedule(): void
    {
        $this->callAfterResolving(Schedule::class, function (Schedule $schedule): void {
            // A closure, not a command: some hostings cannot start a process.
            $schedule->call(function () use ($schedule): void {
                app(Monitor::class)->quietly(fn () => app(Sender::class)->run($schedule));
            })->name(ScheduleWatcher::SENDER)->everyMinute()->evenInMaintenanceMode();
        });

        // An error in here would end the scheduler of the application.
        Event::listen([
            ScheduledTaskStarting::class,
            ScheduledTaskFinished::class,
            ScheduledTaskFailed::class,
            ScheduledTaskSkipped::class,
            ScheduledBackgroundTaskFinished::class,
        ], function (object $event): void {
            app(Monitor::class)->quietly(fn () => app(ScheduleWatcher::class)->handle($event));
        });
    }

    private function rememberCurrentJob(): void
    {
        Event::listen(function (JobProcessing $event): void {
            if ($event->connectionName !== 'sync') {
                app(Monitor::class)->currentJob = $event->job->resolveName();
            }
        });

        // Not when the job ends: the worker reports its exception after that.
        Event::listen(function (Looping $event): void {
            app(Monitor::class)->currentJob = null;
        });
    }

    /** @return array<string, string> */
    public function aboutData(): array
    {
        return [
            'Server' => Settings::string('url'),
            'Reporting' => Settings::active() ? 'on' : 'off',
        ];
    }
}
