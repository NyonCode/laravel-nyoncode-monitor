<?php

declare(strict_types=1);

namespace NyonCode\Monitor\Support;

/**
 * Removes credentials and personal data from texts before they are stored.
 * The server does it again, but what never leaves the application is safer.
 */
final class Scrubber
{
    private const PATTERNS = [
        // user:password@ in an address, then the query string and the fragment
        '~(\w+://)[^\s/@]+@~' => '$1',
        '~(https?://[^\s?#"\']+)[?#][^\s"\']*~i' => '$1?[hidden]',
        '~\b(Bearer|Basic)\s+[\w.+/=-]+~i' => '$1 [hidden]',
        '~\b(password|passwd|secret|token|api[_-]?key|authorization)(["\']?\s*(?:=>|[=:])\s*["\']?)[^\s"\',;&]+~i' => '$1$2[hidden]',
        '~\b(gh[a-z]_|github_pat_|nyon_sk_|nyon_mon_|whsec_|sk_live_|sk_test_)\w+~' => '$1[hidden]',
        // values quoted by a unique-key violation: MySQL, then PostgreSQL
        '~(Duplicate entry )\'.*?\'( for key)~s' => '$1[hidden]$2',
        '~(Key \([^)]*\)=)\(.*?\)( (?:already exists|is not present|is still referenced))~s' => '$1([hidden])$2',
        '~[\w.+-]+@(?:[\w-]+\.)+[a-z]{2,}~i' => '[e-mail]',
    ];

    public static function clean(string $text, int $limit): string
    {
        $text = mb_scrub($text);

        foreach (self::PATTERNS as $pattern => $replacement) {
            $text = preg_replace($pattern, $replacement, $text) ?? '[hidden]';
        }

        foreach (Settings::strings('scrub') as $pattern) {
            // A mistake in a custom pattern must not let the original through.
            $text = @preg_replace($pattern, '[hidden]', $text) ?? '[hidden]';
        }

        return mb_substr(trim($text), 0, $limit);
    }
}
