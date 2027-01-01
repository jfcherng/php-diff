<?php

// @php-cs-fixer-ignore heredoc_indentation

declare(strict_types=1);

namespace Jfcherng\Diff\Test\Renderer\Html;

use Jfcherng\Diff\Differ;
use Jfcherng\Diff\DiffHelper;
use Jfcherng\Diff\Factory\RendererFactory;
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
}
