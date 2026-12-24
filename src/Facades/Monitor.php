<?php

declare(strict_types=1);

namespace NyonCode\Monitor\Facades;

use Illuminate\Support\Facades\Facade;

/**
 * @method static void ping(string $check, ?int $everyMinutes = null, ?int $graceMinutes = null, ?string $cron = null, ?string $name = null)
 * @method static void fail(string $check, string $message = '')
 * @method static mixed run(string $check, \Closure $callback, ?int $everyMinutes = null, ?int $graceMinutes = null, ?string $cron = null, ?string $name = null)
 * @method static void exception(\Throwable $exception)
 *
 * @see \NyonCode\Monitor\Monitor
 */
final class Monitor extends Facade
{
    protected static function getFacadeAccessor(): string
    {
        return \NyonCode\Monitor\Monitor::class;
    }
}
