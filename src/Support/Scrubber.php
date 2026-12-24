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
        '~(://)[^\s/@]++@~' => '$1',
        '~https?://[^\s?#"\']++(?![?#])(*SKIP)(*FAIL)|(https?://[^\s?#"\']++)[^\s"\']++~i' => '$1?[hidden]',
        '~\b(Bearer|Basic)\s{1,20}[\w.+/=-]+~i' => '$1 [hidden]',
        // a name, a separator and a value: in escaped quotes, in quotes, or a
        // plain word; what cannot be read for certain is hidden to the end
        '~((?:password|passwd|secret|token|api[_-]?key|authorization)[\w-]{0,64}(?:\\\\*["\']?\s{0,20}(?:=>|[=:])\s{0,20}|\s{1,20}(?=["\'])))'
            .'(?:(?<slashes>\\\\++)["\'][^"\'\\\\]*+\k<slashes>["\']|\\\\+["\'].*|"[^"\\\\]*+"(?!\\\\)|\'[^\'\\\\]*+\'(?!\\\\)|["\'].*|[^\s"\'&]+)~is' => '$1[hidden]',
        '~(gh[a-z]_|github_pat_|nyon_sk_|nyon_mon_|whsec_|sk_live_|sk_test_)\w+~' => '$1[hidden]',
        // values databases quote in errors, including a part of the statement
        '~(Duplicate entry )\'.*?(?:\'(?= for key)|$)~s' => '$1[hidden]',
        '~(Key \([^)]{0,500}\)=)\(.*?(?:\)(?= already exists| is not present| is still referenced)|$)~s' => '$1([hidden])',
        '~(Failing row contains )\(.*~s' => '$1([hidden])',
        '~((?:invalid input (?:syntax|value) for [^:]{1,100}|Incorrect [\w ]{1,50} value|Truncated incorrect [\w ]{1,50} value): )'
            .'(?:".*?(?:"(?=\s*(?:$|\R|LINE \d|CONTEXT:|DETAIL:|\())|$)|\'.*?(?:\'(?= for column|\s*(?:$|\())|$))~s' => '$1[hidden]',
        '~(DETAIL:\s{1,20}Token )".*?(?:"(?= is invalid)|$)~s' => '$1[hidden]',
        '~(CONTEXT:\s{1,20}JSON data, line \d+: ).*?(?=\R|\(SQL:|\(Connection:|$)~s' => '$1[hidden]',
        '~(to use near )\'.*?(?:\'(?= at line)|$)~s' => '$1[hidden]',
        '~[\w.+-]{1,64}+@(?:[\w-]{1,63}\.){1,8}[a-z]{2,}~i' => '[e-mail]',
    ];

    public static function clean(string $text, int $limit): string
    {
        $text = self::shorten(mb_scrub($text), $limit * 4);

        foreach (self::PATTERNS as $pattern => $replacement) {
            $text = preg_replace($pattern, $replacement, $text) ?? '[hidden]';
        }

        foreach (Settings::strings('scrub') as $pattern) {
            // A mistake in a custom pattern must not let the original through.
            $text = @preg_replace($pattern, '[hidden]', $text) ?? '[hidden]';
        }

        return mb_substr(trim($text), 0, $limit);
    }

    /**
     * An exception can carry megabytes, and patterns must not slow the request
     * down. The word at the cut goes too: half of a secret is not recognised.
     */
    private static function shorten(string $text, int $limit): string
    {
        if (mb_strlen($text) <= $limit) {
            return $text;
        }

        return rtrim(mb_substr($text, 0, $limit), "\x21..\x7E\x80..\xFF") ?: '[hidden]';
    }
}
