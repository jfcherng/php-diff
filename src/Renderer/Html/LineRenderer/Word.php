<?php

declare(strict_types=1);

namespace Jfcherng\Diff\Renderer\Html\LineRenderer;

use Jfcherng\Diff\Renderer\RendererConstant;
use Jfcherng\Diff\SequenceMatcher;
use Jfcherng\Diff\Utility\ReverseIterator;

final class Word extends AbstractLineRenderer
{
    #[\Override]
    public function render(string $old, string $new): array
    {
        static $splitRegex = '/([' . RendererConstant::PUNCTUATIONS_RANGE . '])/uS';
        static $dummyHtmlClosure = RendererConstant::HTML_CLOSURES[0] . RendererConstant::HTML_CLOSURES[1];

        $pregFlag = \PREG_SPLIT_DELIM_CAPTURE | \PREG_SPLIT_NO_EMPTY;
        $oldWords = $old === '' ? [] : (preg_split($splitRegex, $old, -1, $pregFlag) ?: [$old]);
        $newWords = $new === '' ? [] : (preg_split($splitRegex, $new, -1, $pregFlag) ?: [$new]);

        $hunk = $this->getChangedExtentSegments($oldWords, $newWords);

        // reversely iterate hunk
        foreach (ReverseIterator::fromArray($hunk) as [$op, $i1, $i2, $j1, $j2]) {
            if ($op & (SequenceMatcher::OP_REP | SequenceMatcher::OP_DEL)) {
                $oldWords[$i1] = RendererConstant::HTML_CLOSURES[0] . $oldWords[$i1];
                $oldWords[$i2 - 1] .= RendererConstant::HTML_CLOSURES[1];

                // insert dummy HTML closure to ensure there are always
                // the same amounts of HTML closures in $oldWords and $newWords
                // thus, this should make that "wordGlues" work correctly
                // @see https://github.com/jfcherng/php-diff/pull/25
                if ($op === SequenceMatcher::OP_DEL) {
                    array_splice($newWords, $j1, 0, [$dummyHtmlClosure]);
                }
            }

            if ($op & (SequenceMatcher::OP_REP | SequenceMatcher::OP_INS)) {
                $newWords[$j1] = RendererConstant::HTML_CLOSURES[0] . $newWords[$j1];
                $newWords[$j2 - 1] .= RendererConstant::HTML_CLOSURES[1];

                if ($op === SequenceMatcher::OP_INS) {
                    array_splice($oldWords, $i1, 0, [$dummyHtmlClosure]);
                }
            }
        }

        if (!empty($hunk) && !empty($this->rendererOptions->wordGlues)) {
            // A word is glue when it consists solely of glue characters. When
            // every glue is a single byte, a character mask answers that much
            // faster than matching the regular expression.
            $glueCharMask = '';
            foreach ($this->rendererOptions->wordGlues as $glue) {
                if (\strlen($glue) !== 1) {
                    $glueCharMask = null;
                    break;
                }
                $glueCharMask .= $glue;
            }

            // The pattern is always needed: even with a character mask, words
            // with a trailing newline are matched by the regular expression.
            $regexGlues = array_map(
                static fn (string $glue): string => preg_quote($glue, '/'),
                $this->rendererOptions->wordGlues,
            );
            $gluePattern = '/^(?:' . implode('|', $regexGlues) . ')+$/uS';

            $this->glueWordsResult($oldWords, $gluePattern, $glueCharMask);
            $this->glueWordsResult($newWords, $gluePattern, $glueCharMask);
        }

        return [implode('', $oldWords), implode('', $newWords)];
    }

    /**
     * Beautify diff result by glueing words.
     *
     * What this function does is basically making
     *     ["<diff_begin>good<diff_end>", "-", "<diff_begin>looking<diff_end>"]
     * into
     *     ["<diff_begin>good", "-", "looking<diff_end>"].
     *
     * @param array       $words        the words
     * @param string      $gluePattern  the regex to determine a string is purely glue or not
     * @param null|string $glueCharMask the characters of all single-byte glues, or null
     *                                  when the pattern has to be used instead
     */
    protected function glueWordsResult(array &$words, string $gluePattern, ?string $glueCharMask): void
    {
        /** @var int index of the word which has the trailing closure */
        $endClosureIdx = -1;

        foreach ($words as $idx => &$word) {
            if ($word === '') {
                continue;
            }

            if ($endClosureIdx < 0) {
                if (str_ends_with($word, RendererConstant::HTML_CLOSURES[1])) {
                    $endClosureIdx = $idx;
                }
            } elseif (str_starts_with($word, RendererConstant::HTML_CLOSURES[0])) {
                $words[$endClosureIdx] = substr($words[$endClosureIdx], 0, -\strlen(RendererConstant::HTML_CLOSURES[1]));
                $word = substr($word, \strlen(RendererConstant::HTML_CLOSURES[0]));
                $endClosureIdx = $idx;
            } else {
                // A trailing newline needs the regular expression: PCRE's "$"
                // also matches before a final newline.
                if ($glueCharMask === null || str_ends_with($word, "\n")) {
                    $isGlue = (bool) preg_match($gluePattern, $word);
                } else {
                    $isGlue = strspn($word, $glueCharMask) === \strlen($word);
                }

                if (!$isGlue) {
                    $endClosureIdx = -1;
                }
            }
        }
    }
}
