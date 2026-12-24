<?php

declare(strict_types=1);

use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Http;
use NyonCode\Monitor\ScheduleWatcher;

/** Runs the real scheduler; our own task inside it must not deliver yet. */
function runSchedule(): void
{
    Http::fake(['*' => Http::response([], 503)]);
    Artisan::call('schedule:run');
}

function schedule(): Schedule
{
    return app(Schedule::class);
}

it('describes the tasks and reports how they ended', function () {
    schedule()->call(fn () => null)->name('works')->everyMinute();
    schedule()->call(fn () => throw new RuntimeException('disk full'))->name('breaks')->everyMinute()->monitor(graceMinutes: 90, name: 'Backup');
    schedule()->call(fn () => null)->name('secret')->everyMinute()->doNotMonitor();
    schedule()->command('inspire', ['--ansi'])->dailyAt('3:00')->timezone('Europe/Prague');
    runSchedule();

    $batch = last($this->deliver());
    $signals = collect($batch['signals'])->keyBy('check');
    $checks = collect($batch['checks'])->keyBy('key');

    expect($checks->keys()->all())->toEqualCanonicalizing(['scheduler', 'schedule:works', 'schedule:breaks', 'schedule:inspire --ansi'])
        ->and($checks['schedule:breaks'])->toMatchArray(['name' => 'Backup', 'cron' => '* * * * *', 'grace_seconds' => 5400])
        ->and($checks['schedule:inspire --ansi'])->toMatchArray(['cron' => '0 3 * * *', 'timezone' => 'Europe/Prague', 'grace_seconds' => 3600])
        ->and($checks['schedule:works']['grace_seconds'])->toBe(600)
        ->and($signals->keys()->all())->toEqualCanonicalizing(['scheduler', 'schedule:works', 'schedule:breaks'])
        ->and($signals['schedule:works']['kind'])->toBe('success')
        ->and($signals['schedule:breaks'])->toMatchArray(['kind' => 'fail', 'message' => 'disk full', 'exit_code' => 1])
        ->and($batch['exceptions'])->toHaveCount(1);
});

it('reports the exit code of a failed command without a second exception', function () {
    schedule()->exec('exit 3')->name('script')->everyMinute();
    runSchedule();

    $batch = last($this->deliver());

    expect(collect($batch['signals'])->firstWhere('check', 'schedule:script'))->toMatchArray(['kind' => 'fail', 'exit_code' => 3])->not->toHaveKey('message')
        ->and($batch)->not->toHaveKey('exceptions');
});

it('says a task was left out on purpose, but not when its lock is held', function () {
    schedule()->call(fn () => null)->name('conditional')->everyMinute()->when(false);
    $stuck = schedule()->call(fn () => null)->name('stuck')->everyMinute()->withoutOverlapping();
    $stuck->mutex->create($stuck);
    runSchedule();

    expect(array_column($this->signals(), 'kind', 'check'))->toBe(['schedule:conditional' => 'skip']);
});

it('covers tasks left out in maintenance mode', function () {
    schedule()->call(fn () => null)->name('normal')->everyMinute();
    schedule()->call(fn () => null)->name('always')->everyMinute()->evenInMaintenanceMode();
    $this->app->maintenanceMode()->activate([]);

    try {
        expect(array_column($this->signals(), 'kind', 'check'))->toBe(['schedule:normal' => 'skip']);
    } finally {
        $this->app->maintenanceMode()->deactivate();
    }
});

it('keeps tasks of the same name apart and retires removed ones', function () {
    schedule()->command('inspire')->hourly();
    schedule()->command('inspire')->daily();
    expect(array_column($this->deliver()[0]['checks'], 'key'))->toContain('schedule:inspire', 'schedule:inspire#2');

    $this->app->forgetInstance(Schedule::class);
    schedule()->command('inspire')->hourly();
    expect($this->delivered('retired'))->toBe(['schedule:inspire#2'])
        ->and($this->delivered('retired'))->toBe([]);
});

it('never stops the scheduler of the application', function () {
    $ran = false;
    schedule()->call(function () use (&$ran) {
        $ran = true;
    })->name('app')->everyMinute();
    $this->app->bind(ScheduleWatcher::class, fn () => throw new LogicException('bug in the package'));
    runSchedule();

    expect($ran)->toBeTrue();
});

it('reports the end of a background task from the process that ends it', function () {
    $task = schedule()->command('inspire')->name('background')->everyMinute()->runInBackground();
    Artisan::call('schedule:finish', ['id' => $task->mutexName(), 'code' => 2]);

    expect($this->signals()[0])->toMatchArray(['check' => 'schedule:background', 'kind' => 'fail', 'exit_code' => 2]);
});
