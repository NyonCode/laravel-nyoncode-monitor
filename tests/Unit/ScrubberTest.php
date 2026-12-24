<?php

declare(strict_types=1);

use Illuminate\Database\QueryException;
use NyonCode\Monitor\Support\ExceptionRecord;
use NyonCode\Monitor\Support\Scrubber;

it('hides values in their usual forms', function (string $text) {
    expect(Scrubber::clean($text, 1000))->not->toContain('tajne')->toContain('[hidden]');
})->with([
    '{"access_token":"tajne","a":1}',
    '{"client_secret": "tajne heslo s mezerou tajne"}',
    'DB_PASSWORD=tajne',
    "'password' => 'tajne'",
    'mysqldump --password=tajne db',
    "import --api-token 'tajne'",
    'Authorization: Bearer tajne',
    'ERROR: null value DETAIL: Failing row contains (1, tajne (x), null).',
    'invalid input syntax for type uuid: "tajne"',
    "Incorrect integer value: 'tajne's' for column 'age' at row 1",
    "right syntax to use near 'tajne' where x = 'tajne'' at line 1",
]);

it('leaves ordinary text alone', function (string $text) {
    expect(Scrubber::clean($text, 1000))->toBe($text);
})->with([
    'Undefined variable $order',
    'queue:work --queue=mails --tries=3',
    'The password is too short.',
    "Unknown column 'name' in 'field list'",
]);

it('removes SQL bindings even from an exception that copied the message', function () {
    $query = new QueryException('mysql', 'select * from users where name = ?', ['tajne'], new PDOException('gone away'));
    $wrapper = new RuntimeException('Import failed: '.$query->getMessage(), 0, $query);

    expect(ExceptionRecord::message($wrapper))->not->toContain('tajne')->toContain('Import failed: gone away', 'name = ?');
});
