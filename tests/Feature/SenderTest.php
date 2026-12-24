<?php

declare(strict_types=1);

use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use NyonCode\Monitor\Facades\Monitor;
use NyonCode\Monitor\Sender;
use NyonCode\Monitor\Spool;

function send(): ?string
{
    app()->forgetInstance(Sender::class);
    $sender = app(Sender::class);
    $sender->run(app(Schedule::class));

    return $sender->error;
}

it('identifies itself with the key and proves the scheduler lives', function () {
    Http::fake(['*' => Http::response([])]);
    send();

    Http::assertSent(fn ($request) => $request->url() === 'https://nyoncode.test/api/monitor/v1/batch'
        && $request->hasHeader('Authorization', 'Bearer nyon_mon_test')
        && $request['signals'][0]['check'] === 'scheduler');
});

it('repeats the same batch until the server takes it and keeps newer records meanwhile', function () {
    $answers = [fn () => throw new ConnectionException('down'), fn () => Http::response([], 503), fn () => Http::response([]), fn () => Http::response([])];
    Http::fake(function () use (&$answers) {
        return array_shift($answers)();
    });

    Monitor::ping('first');
    expect(send())->toContain('cannot be reached');
    Monitor::ping('second');
    expect(send())->toContain('503')
        ->and(glob($this->spool.'/batch-*'))->toHaveCount(1)
        ->and(send())->toBeNull()
        ->and(glob($this->spool.'/batch-*'))->toBe([]);

    $batches = Http::recorded()->map(fn ($pair) => $pair[0]['batch_id']);
    expect($batches->unique()->count())->toBe(2)
        ->and($batches->first())->not->toBe($batches->last())
        ->and(array_column(Http::recorded()->last()[0]['signals'], 'check'))->toContain('second');
});

it('stops at a wrong key but drops a batch the server refuses for good', function () {
    Http::fake(['*' => Http::sequence()->push(['message' => 'Bad key'], 401)->push([], 422)->whenEmpty(Http::response([]))]);

    expect(send())->toContain('401: Bad key')
        ->and(glob($this->spool.'/batch-*'))->toHaveCount(1)
        ->and(send())->toContain('422')
        ->and(glob($this->spool.'/batch-*'))->toBe([]);
});

it('does not fill the disk', function () {
    config(['nyon-monitor.spool.max_kilobytes' => 2]);

    for ($i = 0; $i < 100; $i++) {
        Monitor::fail('a', str_repeat('x', 200));
    }

    expect(filesize($this->spool.'/records.ndjson'))->toBeLessThanOrEqual(2048);
});

it('loses nothing when several processes write at once', function () {
    $code = 'require $argv[1]; $app = new Illuminate\Foundation\Application(sys_get_temp_dir()); Illuminate\Container\Container::setInstance($app);'
        .'$app->instance("config", new Illuminate\Config\Repository(["nyon-monitor" => ["spool" => ["path" => $argv[2]]]]));'
        .'$spool = new NyonCode\Monitor\Spool; for ($i = 0; $i < 300; $i++) { $spool->append("signal", ["n" => $argv[3]."-".$i]); }';
    $processes = array_map(fn (int $n) => proc_open([PHP_BINARY, '-r', $code, '--', dirname(__DIR__, 2).'/vendor/autoload.php', $this->spool, (string) $n], [], $pipes), range(1, 4));

    $spool = new Spool;
    $seen = [];

    do {
        $running = array_filter($processes, fn ($process) => proc_get_status($process)['running']) !== [];
        $seen = [...$seen, ...array_map(fn ($record) => $record[1]['n'], $spool->take())];
        $spool->store([]);
    } while ($running);

    expect(count($seen))->toBe(1200)->and(count(array_unique($seen)))->toBe(1200);
});
