<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Queue;
use NyonCode\Monitor\Jobs\QueueProbe;
use NyonCode\Monitor\Monitor;

it('sends a probe through every queue and reports it when processed', function () {
    config([
        'queue.connections.redis' => ['driver' => 'redis', 'queue' => 'default'],
        'nyon-monitor.queues.names' => ['redis:mails', 'redis', 'sync:default', 'missing:x'],
    ]);
    Queue::fake();
    $checks = array_column($this->deliver()[0]['checks'], null, 'key');

    expect(array_keys($checks))->toEqualCanonicalizing(['scheduler', 'queue:redis:mails', 'queue:redis:default'])
        ->and($checks['queue:redis:mails'])->toMatchArray(['period_seconds' => 300, 'grace_seconds' => 600]);
    Queue::assertPushedOn('mails', QueueProbe::class);

    // Not again before the interval is over, nor while the last one waits.
    $this->deliver();
    $this->travel(6)->minutes();
    $this->deliver();
    Queue::assertPushed(QueueProbe::class, 2);

    (new QueueProbe('queue:redis:mails', time() - 7))->handle(app(Monitor::class));
    expect($this->signals()[0])->toMatchArray(['check' => 'queue:redis:mails', 'kind' => 'success'])
        ->and($this->signals())->toBe([]);
});

it('takes the queues from Horizon', function () {
    config([
        'queue.connections.redis' => ['driver' => 'redis', 'queue' => 'default'],
        'horizon.defaults' => ['one' => ['connection' => 'redis', 'queue' => ['default', 'mails']]],
        'horizon.environments.testing' => ['one' => ['maxProcesses' => 3]],
    ]);
    Queue::fake();

    expect(array_column($this->deliver()[0]['checks'], 'key'))->toContain('queue:redis:default', 'queue:redis:mails');
});

it('reports a queue that cannot be reached', function () {
    config(['queue.connections.broken' => ['driver' => 'nonsense'], 'nyon-monitor.queues.names' => ['broken:default']]);

    expect($this->signals()[0])->toMatchArray(['check' => 'queue:broken:default', 'kind' => 'fail']);
});
