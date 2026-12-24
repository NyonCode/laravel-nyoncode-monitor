<?php

declare(strict_types=1);

namespace NyonCode\Monitor\Support;

use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Routing\Route;
use Throwable;

/**
 * An exception as it is sent. No function arguments, request data, headers or
 * SQL bindings: those are where personal data and passwords live.
 */
final class ExceptionRecord
{
    private const FRAMES = 50;

    /** @return array<string, mixed> */
    public static function make(Throwable $exception, ?string $job): array
    {
        return array_filter([
            'type' => self::type($exception),
            'message' => Scrubber::clean(self::message($exception), 4000),
            'location' => self::location($exception),
            'level' => 'error',
            'at' => now()->toIso8601ZuluString('millisecond'),
            'release' => Release::current(),
            'trace' => self::trace($exception),
            'context' => self::context($job),
        ], fn (mixed $value): bool => $value !== null);
    }

    private static function type(Throwable $exception): string
    {
        // The name of an anonymous class contains a path after a null byte.
        return mb_substr(explode("\0", $exception::class)[0], 0, 255);
    }

    /**
     * The message without SQL bindings, also when another exception (a view,
     * an application's own wrapper) has copied the text of a query exception.
     */
    public static function message(Throwable $exception): string
    {
        $message = $exception->getMessage();

        for ($cause = $exception; $cause !== null; $cause = $cause->getPrevious()) {
            if ($cause instanceof QueryException) {
                $message = str_replace(
                    $cause->getMessage(),
                    $cause->getPrevious()?->getMessage().' (SQL: '.$cause->getSql().')',
                    $message,
                );
            }
        }

        return $message;
    }

    /**
     * The nearest place in the application itself. The server groups by it, so
     * errors raised deep in the framework do not all end up as one.
     */
    private static function location(Throwable $exception): string
    {
        $places = [['file' => $exception->getFile(), 'line' => $exception->getLine()], ...$exception->getTrace()];

        foreach ($places as $place) {
            $file = $place['file'] ?? null;

            if (is_string($file) && self::isApplication($file)) {
                return self::path($file).':'.($place['line'] ?? 0);
            }
        }

        return self::path($exception->getFile()).':'.$exception->getLine();
    }

    private static function isApplication(string $file): bool
    {
        $path = self::path($file);

        return $path !== $file
            && ! str_starts_with($path, 'vendor/')
            && ! in_array($path, ['artisan', 'public/index.php'], true);
    }

    private static function path(string $file): string
    {
        return str_replace('\\', '/', str_starts_with($file, base_path().DIRECTORY_SEPARATOR)
            ? substr($file, strlen(base_path()) + 1)
            : $file);
    }

    /** @return list<string> */
    private static function trace(Throwable $exception): array
    {
        $lines = [];

        foreach (array_slice($exception->getTrace(), 0, self::FRAMES) as $index => $frame) {
            $lines[] = sprintf(
                '#%d %s %s%s%s()',
                $index,
                isset($frame['file']) ? self::path($frame['file']).':'.($frame['line'] ?? 0) : '[internal]',
                explode("\0", $frame['class'] ?? '')[0],
                $frame['type'] ?? '',
                self::path($frame['function']),
            );
        }

        for ($previous = $exception->getPrevious(), $depth = 0; $previous !== null && $depth < 5; $previous = $previous->getPrevious(), $depth++) {
            $lines[] = 'Caused by '.self::type($previous).': '.Scrubber::clean(self::message($previous), 300).' at '.self::location($previous);
        }

        return $lines;
    }

    /** @return array<string, string> */
    private static function context(?string $job): array
    {
        $context = [
            'environment' => (string) app()->environment(),
            'php' => PHP_VERSION,
            'laravel' => app()->version(),
            'host' => (string) gethostname(),
            'job' => $job,
        ];

        $request = app()->bound('request') ? app('request') : null;

        if ($request instanceof Request && ($route = $request->route()) instanceof Route) {
            // The pattern, not the real address: that can carry a token or a name.
            $context['url'] = $request->getSchemeAndHttpHost().'/'.ltrim($route->uri(), '/');
            $context['method'] = $request->method();
            $context['route'] = $route->getName();
        } elseif (app()->runningInConsole()) {
            $arguments = $_SERVER['argv'] ?? null;
            $context['command'] = is_array($arguments) && is_string($arguments[1] ?? null) ? $arguments[1] : null;
        }

        return array_filter($context, fn (?string $value): bool => $value !== null && $value !== '');
    }
}
