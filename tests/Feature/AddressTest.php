<?php

declare(strict_types=1);

use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\Http;
use NyonCode\Monitor\Facades\Monitor;
use NyonCode\Monitor\Sender;
use NyonCode\Monitor\Support\Settings;

it('has no server of its own', function () {
    $config = require __DIR__.'/../../config/nyon-monitor.php';

    expect($config['url'])->toBeNull();
});

it('does nothing without a usable address, and the test command says why', function (?string $url) {
    Http::fake();
    config(['nyon-monitor.url' => $url]);

    Monitor::ping('job');
    expect(app(Sender::class)->run(app(Schedule::class)))->toBeFalse()
        ->and(is_dir($this->spool))->toBeFalse();
    $this->artisan('nyon-monitor:test')->expectsOutputToContain('NYON_MONITOR_URL')->assertFailed();
    Http::assertNothingSent();
})->with([null, '', 'monitoring.example.com', 'http://monitoring.example.com', 'https://user:pass@monitoring.example.com', 'https://monitoring.example.com/?a=1']);

it('takes a port and a path', function () {
    config(['nyon-monitor.url' => 'https://10.0.0.5:8443/watch/']);

    expect(Settings::address())->toBe('https://10.0.0.5:8443/watch')->and(Settings::active())->toBeTrue();
});
