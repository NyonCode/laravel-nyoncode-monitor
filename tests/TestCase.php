<?php

declare(strict_types=1);

namespace NyonCode\Monitor\Tests;

use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Http\Client\Factory;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use NyonCode\Monitor\Providers\MonitorServiceProvider;
use NyonCode\Monitor\Sender;
use Orchestra\Testbench\TestCase as Orchestra;

abstract class TestCase extends Orchestra
{
    protected string $spool;

    protected function getPackageProviders($app): array
    {
        return [MonitorServiceProvider::class];
    }

    protected function defineEnvironment($app): void
    {
        $this->spool = sys_get_temp_dir().'/nyon-monitor-'.bin2hex(random_bytes(6));

        $app['config']->set('nyon-monitor.key', 'nyon_mon_test');
        $app['config']->set('nyon-monitor.url', 'https://nyoncode.test');
        $app['config']->set('nyon-monitor.release', 'v1');
        $app['config']->set('nyon-monitor.except_environments', []);
        $app['config']->set('nyon-monitor.spool.path', $this->spool);
        $app['config']->set('queue.default', 'sync');
        $app['config']->set('cache.default', 'array');
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->spool);
        parent::tearDown();
    }

    /** Sends to a server that accepts everything and returns what it got. */
    public function deliver(): array
    {
        Http::swap(new Factory);
        $this->app->forgetInstance(Sender::class);
        Http::fake(['*' => Http::response(['duplicate' => false])]);
        $sent = app(Sender::class)->run(app(Schedule::class));
        expect($sent)->toBeTrue(app(Sender::class)->error ?? '');

        return Http::recorded()->map(fn (array $pair): array => $pair[0]->data())->all();
    }

    /** All items of one kind from the delivered batches. */
    public function delivered(string $part): array
    {
        return collect($this->deliver())->flatMap(fn (array $batch): array => $batch[$part] ?? [])->values()->all();
    }

    /** Signals by check, without the ones the package adds itself. */
    public function signals(): array
    {
        return collect($this->delivered('signals'))->where('check', '!=', 'scheduler')->values()->all();
    }
}
