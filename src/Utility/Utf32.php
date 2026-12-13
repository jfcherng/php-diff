<?php

declare(strict_types=1);

namespace Jfcherng\Diff\Utility;

/**
 * Helpers for the raw UTF-32 payload exposed by MbString::getRaw().
 *
 * Those helpers compare the payloads with C-level string operations instead of
 * walking characters one by one, which matters for the per-line work of the
 * HTML renderers.
 */
final class Utf32
{
    /**
     * Get the length (in characters) of the common leading characters.
     *
     * @param string $rawA the first raw UTF-32 string
     * @param string $rawB the second raw UTF-32 string
     */
    public static function commonPrefixLength(string $rawA, string $rawB): int
    {
        return strspn($rawA ^ $rawB, "\0") >> 2;
    }

    /**
     * Get the length (in characters) of the common trailing characters.
     *
     * @param string $rawA the first raw UTF-32 string
     * @param string $rawB the second raw UTF-32 string
     */
    public static function commonSuffixLength(string $rawA, string $rawB): int
    {
        $byteLength = min(\strlen($rawA), \strlen($rawB));
        $xor = substr($rawA, \strlen($rawA) - $byteLength)
            ^ substr($rawB, \strlen($rawB) - $byteLength);

        return strspn(strrev($xor), "\0") >> 2;
    }
}
