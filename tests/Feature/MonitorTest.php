<?php

declare(strict_types=1);

use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Http;
use NyonCode\Monitor\Facades\Monitor;

it('measures a run and passes its result and exception on', function () {
    expect(Monitor::run('import', fn () => 'done', everyMinutes: 60, graceMinutes: 5, name: 'Import'))->toBe('done');
    expect(fn () => Monitor::run('export', fn () => throw new RuntimeException('no space')))->toThrow('no space');

    $batch = $this->deliver()[0];
    $signals = collect($batch['signals'])->keyBy('check');

    expect(collect($batch['checks'])->firstWhere('key', 'import'))->toMatchArray(['name' => 'Import', 'period_seconds' => 3600, 'grace_seconds' => 300])
        ->and($signals['import'])->toMatchArray(['kind' => 'success'])->toHaveKeys(['duration_ms', 'run_id'])
        ->and($signals['export'])->toMatchArray(['kind' => 'fail', 'message' => 'no space']);
});

it('checks the connection from the command line', function () {
    Http::fake(['*' => Http::response([])]);
    $this->artisan('nyon-monitor:test --exception')->expectsOutputToContain('accepted')->assertSuccessful();
    Http::assertSent(fn ($request) => str_contains($request['exceptions'][0]['message'], 'Test exception'));
});

it('keeps SQL bindings out of failed runs and tasks', function () {
    $break = fn () => throw new QueryException('mysql', 'select ?', ['tajne'], new PDOException('gone away'));
    $schedule = app(Schedule::class);
    $schedule->call($break)->name('task --token=tajne')->everyMinute();
    Http::fake(['*' => Http::response([], 503)]);
    Artisan::call('schedule:run');
    expect(fn () => Monitor::run('run', $break))->toThrow('gone away');

    $sent = json_encode($this->deliver());
    expect($sent)->toContain('gone away', 'task --token=[hidden]')->not->toContain('tajne');
});
