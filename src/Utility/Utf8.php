<?php

declare(strict_types=1);

namespace Jfcherng\Diff\Utility;

/**
 * Helpers for working with UTF-8 strings at the byte level.
 *
 * Text offsets are computed on the raw bytes so the hot paths can use
 * C-level string functions instead of decoding the whole string into
 * code points first. Lengths and offsets returned here are always
 * snapped to character boundaries.
 */
final class Utf8
{
    /**
     * Determine whether a string is valid UTF-8.
     *
     * @param string $string the string
     */
    public static function isValid(string $string): bool
    {
        return mb_check_encoding($string, 'UTF-8');
    }

    /**
     * Get the byte length of the common leading characters.
     *
     * @param string $a the first string
     * @param string $b the second string
     */
    public static function commonPrefixLength(string $a, string $b): int
    {
        $length = strspn($a ^ $b, "\0");

        // The first differing bytes may belong to the same character, in which
        // case the common part ends inside a character and must be shortened.
        while ($length > 0 && $length < \strlen($a) && self::isContinuationByte($a[$length])) {
            --$length;
        }

        return $length;
    }

    /**
     * Get the byte length of the common trailing characters.
     *
     * @param string $a the first string
     * @param string $b the second string
     */
    public static function commonSuffixLength(string $a, string $b): int
    {
        $length = min(\strlen($a), \strlen($b));
        if ($length === 0) {
            return 0;
        }

        // The trailing equal bytes are the trailing null bytes of the XOR.
        $commonLength = $length - \strlen(rtrim(
            substr($a, -$length) ^ substr($b, -$length),
            "\0",
        ));

        // The suffix may start inside a character; shorten it to a boundary.
        while ($commonLength > 0 && self::isContinuationByte($a[\strlen($a) - $commonLength])) {
            --$commonLength;
        }

        return $commonLength;
    }

    /**
     * Split a string into its characters and their byte offsets in one pass.
     *
     * The string must be valid UTF-8. Truncated sequences and unexpected
     * continuation bytes are reported as null.
     *
     * @param string $string the string
     *
     * @return null|array{string[],int[]} [characters, byte offsets], the latter
     *                                    having one more entry: the byte length
     */
    public static function splitCharsWithOffsets(string $string): ?array
    {
        $length = \strlen($string);
        if ($length === 0) {
            return [[], [0]];
        }

        $chars = [];
        $offsets = [0];
        $offset = 0;

        while ($offset < $length) {
            $byte = \ord($string[$offset]);
            if ($byte < 0x80) {
                $size = 1;
            } elseif ($byte < 0xC0) {
                return null;
            } elseif ($byte < 0xE0) {
                $size = 2;
            } elseif ($byte < 0xF0) {
                $size = 3;
            } else {
                $size = 4;
            }

            $chars[] = substr($string, $offset, $size);
            $offset += $size;
            if ($offset > $length) {
                return null;
            }

            $offsets[] = $offset;
        }

        return [$chars, $offsets];
    }

    /**
     * Determine whether a byte is a UTF-8 continuation byte (0b10xxxxxx).
     *
     * @param string $byte the byte
     */
    private static function isContinuationByte(string $byte): bool
    {
        return $byte !== '' && (\ord($byte) & 0xC0) === 0x80;
    }
}
