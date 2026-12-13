<?php

declare(strict_types=1);

namespace Jfcherng\Diff\Utility\Test;

use Jfcherng\Diff\Utility\Utf8;
use PHPUnit\Framework\TestCase;

/**
 * @internal
 *
 * @coversNothing
 */
final class Utf8Test extends TestCase
{
    /**
     * Test Utf8::isValid.
     *
     * @covers \Jfcherng\Diff\Utility\Utf8::isValid
     */
    public function testIsValid(): void
    {
        self::assertTrue(Utf8::isValid(''));
        self::assertTrue(Utf8::isValid('abc'));
        self::assertTrue(Utf8::isValid('中文😀'));
        self::assertFalse(Utf8::isValid("\xFF"));
        self::assertFalse(Utf8::isValid("\xE4\xB8"));
    }

    /**
     * Test Utf8::commonPrefixLength.
     *
     * @covers \Jfcherng\Diff\Utility\Utf8::commonPrefixLength
     */
    public function testCommonPrefixLength(): void
    {
        self::assertSame(0, Utf8::commonPrefixLength('', ''));
        self::assertSame(0, Utf8::commonPrefixLength('', 'a'));
        self::assertSame(2, Utf8::commonPrefixLength('abc', 'abd'));
        self::assertSame(3, Utf8::commonPrefixLength('abc', 'abc'));
        // 中 and 串 share their first two UTF-8 bytes.
        self::assertSame(0, Utf8::commonPrefixLength('中A', '串A'));
        self::assertSame(3, Utf8::commonPrefixLength('中A', '中B'));
    }

    /**
     * Test Utf8::commonSuffixLength.
     *
     * @covers \Jfcherng\Diff\Utility\Utf8::commonSuffixLength
     */
    public function testCommonSuffixLength(): void
    {
        self::assertSame(0, Utf8::commonSuffixLength('', ''));
        self::assertSame(0, Utf8::commonSuffixLength('a', ''));
        self::assertSame(2, Utf8::commonSuffixLength('abc', 'xbc'));
        self::assertSame(3, Utf8::commonSuffixLength('abc', 'abc'));
        // 中 and 串 share their first two UTF-8 bytes.
        self::assertSame(0, Utf8::commonSuffixLength('A中', 'A串'));
        self::assertSame(3, Utf8::commonSuffixLength('A中', 'B中'));
    }

    /**
     * Test Utf8::splitCharsWithOffsets.
     *
     * @covers \Jfcherng\Diff\Utility\Utf8::splitCharsWithOffsets
     */
    public function testSplitCharsWithOffsets(): void
    {
        self::assertSame([[], [0]], Utf8::splitCharsWithOffsets(''));
        self::assertSame(
            [['a', 'b', 'c'], [0, 1, 2, 3]],
            Utf8::splitCharsWithOffsets('abc'),
        );
        self::assertSame(
            [['中', 'A', '😀'], [0, 3, 4, 8]],
            Utf8::splitCharsWithOffsets('中A😀'),
        );

        self::assertNull(Utf8::splitCharsWithOffsets("\xE4\xB8"));
        self::assertNull(Utf8::splitCharsWithOffsets("\x80"));
    }
}
