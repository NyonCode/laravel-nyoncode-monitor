<?php

declare(strict_types=1);

use Illuminate\Database\QueryException;
use NyonCode\Monitor\Support\ExceptionRecord;
use NyonCode\Monitor\Support\Scrubber;

it('hides values in their usual forms', function (string $text) {
    expect(Scrubber::clean($text, 4000))->not->toContain('tajne')->toContain('[hidden]');
})->with([
    '{"access_token":"tajne","a":1}',
    '{"client_secret": "tajne heslo s mezerou tajne"}',
    'DB_PASSWORD=tajne',
    "near `password` = 'tajne'",
    "'password' => 'tajne'",
    'mysqldump --password=tajne db',
    "import --api-token 'tajne'",
    'Authorization: Bearer tajne',
    'ERROR: null value DETAIL: Failing row contains (1, tajne (x), null).',
    'invalid input syntax for type uuid: "tajne"',
    "Incorrect integer value: 'tajne's' for column 'age' at row 1",
    '{"token":"tajne (truncated...)',
    "password='tajne",
    '{"password":"a\"tajne"}',
    "--password='a'\\''tajne'",
    '{\"api_key\":\"tajne tajne\"}',
    'password=a,tajne',
    "password = 'it''s tajne'",
    "--password='a'\"tajne\"",
    "--password=a'tajne tajne'",
    "--password='a'tajne",
    '{\"password\":\"it'."\\'".'s tajne\"}',
    '{\"password\":\"a\\\"tajne\",\"b\":1}',
    '{\"password\":\"it\'s tajne\"}',
    "password='abc\\' token='tajne'",
    '{"password":"C:\\\\","token":"tajne"}',
    'https://user:'.str_repeat('x', 700).'tajne@example.com password=x',
    'https://example.com/'.str_repeat('a', 2500).'?key=tajne',
    'invalid input syntax for type json: "a "tajne" b" (Connection: pgsql)',
    'invalid input syntax for type json DETAIL:  Token "tajne" is invalid.',
    "x CONTEXT:  JSON data, line 1: {\"a\":tajne...\nnext",
    "Duplicate entry 'tajne",
    "right syntax to use near 'tajne' where x = 'tajne'' at line 1",
]);

it('leaves ordinary text alone', function (string $text) {
    expect(Scrubber::clean($text, 1000))->toBe($text);
})->with([
    'See https://example.com/docs/page for help',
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

it('stays fast on long and hostile texts', function (string $unit) {
    $start = hrtime(true);
    $text = Scrubber::clean(str_repeat($unit, intdiv(2_000_000, strlen($unit))), 4000);

    expect(mb_strlen($text))->toBeLessThanOrEqual(4000)
        ->and((hrtime(true) - $start) / 1e6)->toBeLessThan(300);
})->with(['a', '-', 'password', 'password ', 'token\\', "token='\\''", '://a', 'http://', 'Key (', 'a@a.', "Duplicate entry '", 'DETAIL: Token "', 'invalid input syntax for ']);

it('does not leave half of a secret at the cut', function () {
    $text = str_repeat('password=x ', 3).str_repeat('x', 10).' https://user:tajne-heslo@example.com';

    for ($limit = 5; $limit < 30; $limit++) {
        expect(Scrubber::clean($text, $limit))->not->toContain('taj');
    }
});

it('keeps what follows a clearly ended secret', function () {
    expect(Scrubber::clean('{"token":"tajne","order":12}', 1000))->toBe('{"token":[hidden],"order":12}')
        ->and(Scrubber::clean('{\"token\":\"tajne\",\"order\":12}', 1000))->toBe('{\"token\":[hidden],\"order\":12}')
        ->and(Scrubber::clean("login password='tajne' failed for order 12", 1000))->toBe('login password=[hidden] failed for order 12');
});
