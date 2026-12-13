<?php

declare(strict_types=1);

namespace Jfcherng\Diff\Test\Renderer\Html\LineRenderer;

use Jfcherng\Diff\Options\DifferOptions;
use Jfcherng\Diff\Options\RendererOptions;
use Jfcherng\Diff\Renderer\Html\LineRenderer\Char;
use Jfcherng\Diff\Renderer\RendererConstant;
use Jfcherng\Utility\MbString;
use PHPUnit\Framework\TestCase;

/**
 * @coversNothing
 *
 * @internal
 */
final class CharTest extends TestCase
{
    /**
     * @covers \Jfcherng\Diff\Renderer\Html\LineRenderer\Char::render
     */
    public function testRenderBatchChangesByteForByte(): void
    {
        $old = new MbString('0123456789😀中文字');
        $new = new MbString('01x45z789😀中a字');

        (new Char(new DifferOptions(), new RendererOptions()))->render($old, $new);

        self::assertSame(
            '01' . RendererConstant::HTML_CLOSURES[0] . '23' . RendererConstant::HTML_CLOSURES[1]
                . '45' . RendererConstant::HTML_CLOSURES[0] . '6' . RendererConstant::HTML_CLOSURES[1]
                . '789😀中' . RendererConstant::HTML_CLOSURES[0] . '文' . RendererConstant::HTML_CLOSURES[1] . '字',
            $old->get(),
        );
        self::assertSame(
            '01' . RendererConstant::HTML_CLOSURES[0] . 'x' . RendererConstant::HTML_CLOSURES[1]
                . '45' . RendererConstant::HTML_CLOSURES[0] . 'z' . RendererConstant::HTML_CLOSURES[1]
                . '789😀中' . RendererConstant::HTML_CLOSURES[0] . 'a' . RendererConstant::HTML_CLOSURES[1] . '字',
            $new->get(),
        );
    }
}
