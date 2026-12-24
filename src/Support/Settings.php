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

    /** Key present, not switched off, and not an excluded environment. */
    public static function active(): bool
    {
        return self::string('key') !== ''
            && self::bool('enabled')
            && ! in_array(app()->environment(), self::strings('except_environments'), true);
    }
}
