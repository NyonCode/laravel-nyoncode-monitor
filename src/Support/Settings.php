<?php

declare(strict_types=1);

namespace NyonCode\Monitor\Support;

/** Typed access to the `nyon-monitor` configuration. */
final class Settings
{
    public static function string(string $key, string $default = ''): string
    {
        $value = config('nyon-monitor.'.$key);

        return is_scalar($value) && (string) $value !== '' ? (string) $value : $default;
    }

    public static function int(string $key, int $default): int
    {
        $value = config('nyon-monitor.'.$key);

        return is_numeric($value) ? (int) $value : $default;
    }

    public static function bool(string $key, bool $default = true): bool
    {
        return filter_var(config('nyon-monitor.'.$key, $default), FILTER_VALIDATE_BOOL);
    }

    /** @return list<string> */
    public static function strings(string $key): array
    {
        return array_values(array_filter((array) config('nyon-monitor.'.$key), is_string(...)));
    }

    public static function active(): bool
    {
        return self::inactiveReason() === null;
    }

    /** What keeps the package from reporting; null when nothing does. */
    public static function inactiveReason(): ?string
    {
        return match (true) {
            ! self::bool('enabled') => 'NYON_MONITOR_ENABLED is false.',
            in_array(app()->environment(), self::strings('except_environments'), true) => 'the environment "'.app()->environment().'" is excluded.',
            self::string('url') === '' => 'no address of the server (NYON_MONITOR_URL).',
            self::address() === null => 'NYON_MONITOR_URL has to be a plain https:// address.',
            self::string('key') === '' => 'no key (NYON_MONITOR_KEY).',
            default => null,
        };
    }

    /**
     * The address of the server without a trailing slash. HTTPS only, because
     * the key travels with every request.
     */
    public static function address(): ?string
    {
        $url = rtrim(self::string('url'), '/');
        $parts = filter_var($url, FILTER_VALIDATE_URL) !== false ? parse_url($url) : false;

        return is_array($parts) && strtolower($parts['scheme'] ?? '') === 'https' && ($parts['host'] ?? '') !== ''
            && array_diff_key($parts, ['scheme' => 1, 'host' => 1, 'port' => 1, 'path' => 1]) === [] ? $url : null;
    }
}
