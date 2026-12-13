<?php

declare(strict_types=1);

namespace Jfcherng\Diff\Test\Renderer\Html\LineRenderer;

use Jfcherng\Diff\Options\DifferOptions;
use Jfcherng\Diff\Options\RendererOptions;
use Jfcherng\Diff\Renderer\Html\LineRenderer\Char;
use Jfcherng\Diff\Renderer\RendererConstant;
use Jfcherng\Diff\SequenceMatcher;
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

    /**
     * @covers \Jfcherng\Diff\Renderer\Html\LineRenderer\Char::render
     */
    public function testRenderMatchesReferenceForRandomInputs(): void
    {
        mt_srand(123456);

        $rendererOptions = new RendererOptions();
        $optionsCases = [
            new DifferOptions(),
            new DifferOptions(ignoreCase: true),
            new DifferOptions(ignoreWhitespace: true),
            new DifferOptions(ignoreLineEnding: true),
            new DifferOptions(lengthLimit: 32),
        ];

        $alphabet = ['a', 'b', 'c', 'A', ' ', "\t", "\r", "\n", '😀', '中'];

        foreach ($optionsCases as $optionIdx => $differOptions) {
            $lineRenderer = new Char($differOptions, $rendererOptions);

            for ($case = 0; $case < 200; ++$case) {
                $oldText = $this->randomString($alphabet, mt_rand(0, 40));
                $newText = $this->randomString($alphabet, mt_rand(0, 40));

                $actualOld = new MbString($oldText);
                $actualNew = new MbString($newText);
                $lineRenderer->render($actualOld, $actualNew);

                [$expectedOld, $expectedNew] = $this->renderWithReference($oldText, $newText, $differOptions);

                self::assertSame(
                    $expectedOld,
                    $actualOld->get(),
                    "old mismatch at option {$optionIdx} case {$case}",
                );
                self::assertSame(
                    $expectedNew,
                    $actualNew->get(),
                    "new mismatch at option {$optionIdx} case {$case}",
                );
            }
        }
    }

    /**
     * @covers \Jfcherng\Diff\Renderer\Html\LineRenderer\Char::render
     */
    public function testRenderMatchesReferenceWhenLengthLimitIsExceeded(): void
    {
        $differOptions = new DifferOptions(lengthLimit: 16);
        $renderer = new Char($differOptions, new RendererOptions());

        $oldText = str_repeat('abcdefg', 20) . 'XYZ' . str_repeat('abcdefg', 20);
        $newText = str_repeat('abcdefg', 20) . 'xYz' . str_repeat('abcdefg', 20);

        $actualOld = new MbString($oldText);
        $actualNew = new MbString($newText);
        $renderer->render($actualOld, $actualNew);

        [$expectedOld, $expectedNew] = $this->renderWithReference($oldText, $newText, $differOptions);

        self::assertSame($expectedOld, $actualOld->get());
        self::assertSame($expectedNew, $actualNew->get());
    }

    /**
     * @covers \Jfcherng\Diff\Renderer\Html\LineRenderer\Char::render
     */
    public function testRenderMatchesReferenceForMostlyIdenticalLines(): void
    {
        mt_srand(24680);

        $renderer = new Char(new DifferOptions(), new RendererOptions());
        $alphabets = [
            ['a', 'b', 'c', 'd'],
            array_merge(range('a', 'z'), range('0', '9'), ['中', '文', '😀', ' ']),
        ];

        foreach ($alphabets as $alphabet) {
            for ($case = 0; $case < 300; ++$case) {
                $oldText = $this->randomString($alphabet, mt_rand(12, 90));
                $chars = preg_split('//u', $oldText, -1, \PREG_SPLIT_NO_EMPTY);
                $newChars = $chars;

                for ($k = mt_rand(1, 4); $k > 0; --$k) {
                    $newChars[mt_rand(0, \count($newChars) - 1)] = $alphabet[mt_rand(0, \count($alphabet) - 1)];
                }
                $newText = implode('', $newChars);

                $actualOld = new MbString($oldText);
                $actualNew = new MbString($newText);
                $renderer->render($actualOld, $actualNew);

                [$expectedOld, $expectedNew] = $this->renderWithReference($oldText, $newText, new DifferOptions());

                self::assertSame($expectedOld, $actualOld->get(), "old mismatch at case {$case}");
                self::assertSame($expectedNew, $actualNew->get(), "new mismatch at case {$case}");
            }
        }
    }

    private function randomString(array $alphabet, int $length): string
    {
        $ret = '';

        for ($i = 0; $i < $length; ++$i) {
            $ret .= $alphabet[mt_rand(0, \count($alphabet) - 1)];
        }

        return $ret;
    }

    /**
     * @return string[]
     */
    private function renderWithReference(string $oldText, string $newText, DifferOptions $differOptions): array
    {
        $old = new MbString($oldText);
        $new = new MbString($newText);

        $hunk = (new SequenceMatcher([], []))
            ->setOptions($differOptions->toSequenceMatcherOptions())
            ->setSequences($old->toArray(), $new->toArray())
            ->getOpcodes()
        ;

        $oldRanges = [];
        $newRanges = [];
        foreach ($hunk as [$op, $i1, $i2, $j1, $j2]) {
            if ($op & (SequenceMatcher::OP_REP | SequenceMatcher::OP_DEL)) {
                $oldRanges[] = [$i1, $i2 - $i1];
            }

            if ($op & (SequenceMatcher::OP_REP | SequenceMatcher::OP_INS)) {
                $newRanges[] = [$j1, $j2 - $j1];
            }
        }

        $old->str_enclose_many_i(RendererConstant::HTML_CLOSURES, $oldRanges);
        $new->str_enclose_many_i(RendererConstant::HTML_CLOSURES, $newRanges);

        return [$old->get(), $new->get()];
    }
}
