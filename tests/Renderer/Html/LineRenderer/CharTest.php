<?php

declare(strict_types=1);

namespace Jfcherng\Diff\Test\Renderer\Html\LineRenderer;

use Jfcherng\Diff\Options\DifferOptions;
use Jfcherng\Diff\Options\RendererOptions;
use Jfcherng\Diff\Renderer\Html\LineRenderer\Char;
use Jfcherng\Diff\Renderer\RendererConstant;
use Jfcherng\Diff\SequenceMatcher;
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
        $renderer = new Char(new DifferOptions(), new RendererOptions());

        [$oldDiff, $newDiff] = $renderer->render('0123456789😀中文字', '01x45z789😀中a字');

        self::assertSame(
            '01' . RendererConstant::HTML_CLOSURES[0] . '23' . RendererConstant::HTML_CLOSURES[1]
                . '45' . RendererConstant::HTML_CLOSURES[0] . '6' . RendererConstant::HTML_CLOSURES[1]
                . '789😀中' . RendererConstant::HTML_CLOSURES[0] . '文' . RendererConstant::HTML_CLOSURES[1] . '字',
            $oldDiff,
        );
        self::assertSame(
            '01' . RendererConstant::HTML_CLOSURES[0] . 'x' . RendererConstant::HTML_CLOSURES[1]
                . '45' . RendererConstant::HTML_CLOSURES[0] . 'z' . RendererConstant::HTML_CLOSURES[1]
                . '789😀中' . RendererConstant::HTML_CLOSURES[0] . 'a' . RendererConstant::HTML_CLOSURES[1] . '字',
            $newDiff,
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

                [$actualOld, $actualNew] = $lineRenderer->render($oldText, $newText);

                [$expectedOld, $expectedNew] = $this->renderWithReference($oldText, $newText, $differOptions);

                self::assertSame(
                    $expectedOld,
                    $actualOld,
                    "old mismatch at option {$optionIdx} case {$case}",
                );
                self::assertSame(
                    $expectedNew,
                    $actualNew,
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

        [$actualOld, $actualNew] = $renderer->render($oldText, $newText);

        [$expectedOld, $expectedNew] = $this->renderWithReference($oldText, $newText, $differOptions);

        self::assertSame($expectedOld, $actualOld);
        self::assertSame($expectedNew, $actualNew);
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

                [$actualOld, $actualNew] = $renderer->render($oldText, $newText);

                [$expectedOld, $expectedNew] = $this->renderWithReference($oldText, $newText, new DifferOptions());

                self::assertSame($expectedOld, $actualOld, "old mismatch at case {$case}");
                self::assertSame($expectedNew, $actualNew, "new mismatch at case {$case}");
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
     * Render the changed extent with the general matcher on character arrays.
     *
     * @return string[]
     */
    private function renderWithReference(string $oldText, string $newText, DifferOptions $differOptions): array
    {
        $oldChars = $this->splitChars($oldText);
        $newChars = $this->splitChars($newText);

        $hunk = (new SequenceMatcher([], []))
            ->setOptions($differOptions->toSequenceMatcherOptions())
            ->setSequences($oldChars, $newChars)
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

        return [
            $this->encloseChars($oldChars, $oldRanges),
            $this->encloseChars($newChars, $newRanges),
        ];
    }

    /**
     * @return string[]
     */
    private function splitChars(string $string): array
    {
        if ($string === '') {
            return [];
        }

        $chars = preg_split('//u', $string, -1, \PREG_SPLIT_NO_EMPTY);

        return $chars === false ? str_split($string) : $chars;
    }

    /**
     * @param string[] $chars
     * @param int[][]  $ranges
     */
    private function encloseChars(array $chars, array $ranges): string
    {
        if ($ranges === []) {
            return implode('', $chars);
        }

        $chunks = [];
        $offset = 0;
        foreach ($ranges as [$start, $length]) {
            $chunks[] = implode('', \array_slice($chars, $offset, $start - $offset));
            $chunks[] = RendererConstant::HTML_CLOSURES[0]
                . implode('', \array_slice($chars, $start, $length))
                . RendererConstant::HTML_CLOSURES[1];
            $offset = $start + $length;
        }
        $chunks[] = implode('', \array_slice($chars, $offset));

        return implode('', $chunks);
    }
}
