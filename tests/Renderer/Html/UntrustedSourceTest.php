<?php

declare(strict_types=1);

namespace Jfcherng\Diff\Test\Renderer\Html;

use Jfcherng\Diff\DiffHelper;
use Jfcherng\Diff\Renderer\RendererConstant;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Test HTML renderers show untrusted source texts completely and safely.
 *
 * @covers \Jfcherng\Diff\Renderer\Html\AbstractHtml
 *
 * @internal
 */
final class UntrustedSourceTest extends TestCase
{
    /**
     * Test source texts can't hide changes with the characters used internally.
     */
    #[DataProvider('provideHtmlRendererCases')]
    public function testReservedCharsCannotHideChanges(string $renderer, string $detailLevel): void
    {
        $delimiter = RendererConstant::IMPLODE_DELIMITER;

        $result = DiffHelper::calculate("hello{$delimiter}x", "hello{$delimiter}12345", $renderer, [], [
            'detailLevel' => $detailLevel,
        ]);

        self::assertStringContainsString('12345', $result);
    }

    /**
     * Test source texts can't pretend to be marked as changed.
     */
    #[DataProvider('provideHtmlRendererCases')]
    public function testReservedCharsCannotForgeMarks(string $renderer, string $detailLevel): void
    {
        [$ld, $rd] = RendererConstant::HTML_CLOSURES;

        $result = DiffHelper::calculate('foo', "foo\n{$ld}forged{$rd}", $renderer, [], [
            'detailLevel' => $detailLevel,
        ]);

        self::assertStringContainsString('forged', $result);
        self::assertStringNotContainsString('<ins>forged</ins>', $result);
    }

    /**
     * Test a malformed byte doesn't blank the lines around it.
     */
    #[DataProvider('provideHtmlRendererCases')]
    public function testInvalidUtf8DoesNotHideChanges(string $renderer, string $detailLevel): void
    {
        $options = ['detailLevel' => $detailLevel];

        $inserted = DiffHelper::calculate("a\nb", "a\n12345\nx\xffy\nb", $renderer, [], $options);
        self::assertStringContainsString('12345', $inserted);
        self::assertStringContainsString("x\u{fffd}y", $inserted);

        $replaced = DiffHelper::calculate("a\nfoo\nbar", "a\n12345\n\xe4\xb8<b>", $renderer, [], $options);
        self::assertStringContainsString('12345', $replaced);
        self::assertStringNotContainsString('<b>', $replaced);
    }

    public static function provideHtmlRendererCases(): iterable
    {
        foreach (['Combined', 'Inline', 'SideBySide', 'JsonHtml'] as $renderer) {
            foreach (['none', 'line', 'word', 'char'] as $detailLevel) {
                yield "{$renderer}, {$detailLevel}" => [$renderer, $detailLevel];
            }
        }
    }
}
