<?php

declare(strict_types=1);

use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Route;
use Illuminate\Validation\ValidationException;
use NyonCode\Monitor\Facades\Monitor;

it('reports what the application reports, once per error with a count', function () {
    foreach ([1, 2, 3] as $id) {
        report(new RuntimeException("Order {$id}"));
    }

    $exceptions = $this->delivered('exceptions');

    expect($exceptions)->toHaveCount(1)
        ->and($exceptions[0])->toMatchArray(['type' => RuntimeException::class, 'message' => 'Order 3', 'count' => 3, 'release' => 'v1'])
        ->and($exceptions[0]['trace'])->not->toBeEmpty();
});

it('counts one exception once even when it is reported twice', function () {
    $exception = new RuntimeException('x');
    Monitor::exception($exception);
    Monitor::exception($exception);

    expect($this->delivered('exceptions')[0]['count'])->toBe(1);
});

it('leaves a path that only looks like an address alone', function () {
    report(new RuntimeException('/usr/local/Cellar/php@8.4/8.4.24/bin/php'));

    expect($this->delivered('exceptions')[0]['message'])->toBe('/usr/local/Cellar/php@8.4/8.4.24/bin/php');
});

it('leaves out what the application does not report and what is ignored', function () {
    config(['nyon-monitor.exceptions.ignore' => [LogicException::class]]);
    report(ValidationException::withMessages(['a' => 'b']));
    report(new InvalidArgumentException('ignored through its parent'));

    expect($this->delivered('exceptions'))->toBe([]);
});

it('never sends SQL bindings, addresses with values or credentials', function () {
    Route::get('/reset/{token}', function () {
        report(new QueryException('mysql', 'insert into users (email) values (?)', ['jan@example.com'],
            new PDOException("Duplicate entry 'jan@example.com' for key 'users_email'")));
        report(new RuntimeException('GET https://u:heslo1@api.test/x?key=tajne2 with Bearer tajne3, password=tajne4 for eva@example.com'));

        return 'ok';
    })->name('reset');
    $this->get('/reset/tajne5?q=tajne6')->assertOk();

    $exceptions = $this->delivered('exceptions');
    $json = json_encode($exceptions);

    expect($exceptions)->toHaveCount(2)
        ->and($exceptions[0]['context'])->toMatchArray(['url' => 'http://localhost/reset/{token}', 'method' => 'GET', 'route' => 'reset'])
        ->and($exceptions[0]['message'])->toContain('insert into users');

    foreach (['jan@', 'eva@', 'heslo1', 'tajne2', 'tajne3', 'tajne4', 'tajne5', 'tajne6'] as $secret) {
        expect($json)->not->toContain($secret);
    }
});

it('stays quiet without a key and in an excluded environment', function (array $config) {
    config($config);
    Monitor::ping('a');
    report(new RuntimeException('x'));

    expect(is_dir($this->spool))->toBeFalse();
})->with([
    'no key' => [['nyon-monitor.key' => null]],
    'off' => [['nyon-monitor.enabled' => 'false']],
    'environment' => [['nyon-monitor.except_environments' => ['testing']]],
]);

it('does not break the application when nothing can be written', function () {
    config(['nyon-monitor.spool.path' => '/dev/null/nowhere']);
    report(new RuntimeException('x'));
    Monitor::ping('a');

    expect(Monitor::run('b', fn () => 42))->toBe(42);
});
