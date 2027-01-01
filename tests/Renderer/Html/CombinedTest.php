<?php

// @php-cs-fixer-ignore heredoc_indentation

declare(strict_types=1);

namespace Jfcherng\Diff\Test\Renderer\Html;

use Jfcherng\Diff\Differ;
use Jfcherng\Diff\DiffHelper;
use Jfcherng\Diff\Factory\RendererFactory;
use Jfcherng\Diff\Renderer\RendererConstant;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Test Combined.
 *
 * @covers \Jfcherng\Diff\Renderer\Html\Combined
 *
 * @internal
 */
final class CombinedTest extends TestCase
{
    /**
     * Test the internal HTML output formatting.
     *
     * @see https://github.com/jfcherng/php-diff/issues/30
     */
    public function testHtmlFormatting(): void
    {
        $result = DiffHelper::calculate('<', " \nA<B", 'Combined', ['detailLevel' => 'word']);
        $result = htmlspecialchars_decode($result);

        self::assertStringNotContainsString(';', $result);
    }

    /**
     * Test HTML escape for diff output.
     *
     * @see https://github.com/jfcherng/php-diff/issues/33
     */
    public function testHtmlEscapeForOpEq(): void
    {
        $result = DiffHelper::calculate(
            "<tag>three</tag>\n<tag>four</tag>\n",
            "one\n<tag>two</tag>\n<tag>three</tag>\n",
            'Combined',
        );

        self::assertStringNotContainsString('<tag>', $result);
        self::assertStringNotContainsString('</tag>', $result);
    }

    /**
     * Test unmerge-able block.
     *
     * @see https://github.com/jfcherng/php-diff/issues/69
     */
    public function testSimpleUnmergeableBlock(): void
    {
        $result = DiffHelper::calculate("111\n222\n333\n", "444\n555\n666\n", 'Combined');

        self::assertSame(
            [1, 1, 1, 1, 1, 1],
            [
                substr_count($result, '111'),
                substr_count($result, '222'),
                substr_count($result, '333'),
                substr_count($result, '444'),
                substr_count($result, '555'),
                substr_count($result, '666'),
            ],
            "Unmerge-able block shouldn't be repeated.",
        );
    }

    /**
     * Test the renderer options of a previous rendering are not reused.
     */
    public function testOptionsAreNotSharedBetweenRenderings(): void
    {
        $render = static fn (string $detailLevel): string => DiffHelper::calculate(
            'hello world abc',
            "hello worlds abd\nx",
            'Combined',
            [],
            ['detailLevel' => $detailLevel],
        );

        self::assertStringContainsString('<del>world', $render('word'));
        self::assertStringContainsString('world<ins>s</ins>', $render('char'));
    }

    /**
     * Test "lengthLimit" is respected when the line counts of a replace block differ.
     */
    public function testLengthLimitIsRespectedForDifferentLineCounts(): void
    {
        $renderer = RendererFactory::make('Combined', ['detailLevel' => 'char', 'mergeThreshold' => 1.0]);
        $old = ['abababab'];
        $new = ['acacacac', 'x'];

        $detailed = $renderer->render(new Differ($old, $new, ['lengthLimit' => 2000]));
        $limited = $renderer->render(new Differ($old, $new, ['lengthLimit' => 1]));

        self::assertStringContainsString('a<del>b</del><ins>c</ins>a', $detailed);
        self::assertStringNotContainsString('a<del>b</del><ins>c</ins>a', $limited);
    }

    /**
     * Test merged rows are not repeated if a later line of the same block is unmerge-able.
     */
    public function testPartiallyUnmergeableBlock(): void
    {
        $result = DiffHelper::calculate(
            "hello good world\nqqqq",
            "hello nice world\nzzzz",
            'Combined',
            [],
            ['detailLevel' => 'word'],
        );

        self::assertSame(2, substr_count($result, 'hello'), 'Once for the old and once for the new.');
        self::assertSame(1, substr_count($result, 'good'));
        self::assertSame(1, substr_count($result, 'nice'));
    }

    /**
     * Test source texts never end up inside of a HTML tag.
     */
    #[DataProvider('provideMisalignedLinesCannotInjectMarkupCases')]
    public function testMisalignedLinesCannotInjectMarkup(
        string $old,
        string $new,
        array $differOptions,
        string $detailLevel,
    ): void {
        $result = DiffHelper::calculate($old, $new, 'Combined', $differOptions, [
            'detailLevel' => $detailLevel,
            'spaceToHtmlTag' => true,
        ]);

        // after removing all intact tags, there must be no tag fragment left
        $text = preg_replace(
            '~</?(?:table|thead|tbody|tr|th|td|del|ins|span|br)(?: (?:class|data-type)="[\w +!-]*")*>~',
            '',
            $result,
        );

        self::assertStringNotContainsString('<', $text, $result);
        self::assertStringNotContainsString('>', $text, $result);
    }

    /**
     * Provide inputs whose unchanged parts have different lengths in the old and the new.
     */
    public static function provideMisalignedLinesCannotInjectMarkupCases(): iterable
    {
        $payload = '"/onmouseover=alert(1)//';
        [$ld, $rd] = RendererConstant::HTML_CLOSURES;

        // a tab is rendered as a longer HTML tag than a space
        $ignoreWhitespace = [str_repeat(' ', 12) . "{$payload}c", str_repeat("\t", 12) . 'c', ['ignoreWhitespace' => true]];
        $closureInSource = ["ab {$payload}c", "{$rd}{$rd}ab c", []];
        $openClosureInSource = ["<&{$rd}", "{$ld}<&{$payload} {$rd}{$rd} ", []];

        foreach (['line', 'word', 'char'] as $detailLevel) {
            yield "ignoreWhitespace, {$detailLevel}" => [...$ignoreWhitespace, $detailLevel];

            yield "closure in source, {$detailLevel}" => [...$closureInSource, $detailLevel];

            yield "open closure in source, {$detailLevel}" => [...$openClosureInSource, $detailLevel];
        }
    }
}
