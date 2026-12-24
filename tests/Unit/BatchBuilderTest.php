<?php

declare(strict_types=1);

use NyonCode\Monitor\BatchBuilder;

function record(string $check, string $kind, array $extra = []): array
{
    return ['signal', ['check' => $check, 'kind' => $kind, ...$extra]];
}

it('keeps only signals that say something new', function () {
    $batches = (new BatchBuilder)->build([
        record('a', 'start'), record('a', 'success', ['n' => 1]),
        record('b', 'fail'),
        record('a', 'start'), record('a', 'success', ['n' => 2]),
        record('a', 'fail'), record('a', 'success', ['n' => 3]),
        record('a', 'log'), record('a', 'log'),
        record('a', 'start', ['n' => 4]),
    ], [], []);

    expect(array_map(fn ($signal) => $signal['check'].':'.$signal['kind'].($signal['n'] ?? ''), $batches[0]['signals']))
        ->toBe(['b:fail', 'a:success2', 'a:fail', 'a:success3', 'a:log', 'a:log', 'a:start4']);
});

it('stays within the limits of the server', function () {
    $records = [];

    for ($i = 0; $i < 250; $i++) {
        $records[] = ['exception', ['type' => 'E', 'location' => "a.php:{$i}", 'message' => str_repeat('ž', 4000)]];
    }

    $batches = (new BatchBuilder)->build($records, [], []);

    expect(array_sum(array_map(fn ($batch) => count($batch['exceptions']), $batches)))->toBe(250);

    foreach ($batches as $batch) {
        expect(count($batch['exceptions']))->toBeLessThanOrEqual(100)
            ->and(strlen(json_encode($batch, JSON_UNESCAPED_UNICODE)))->toBeLessThan(1024 * 1024);
    }
});
