<?php

declare(strict_types=1);

namespace Jfcherng\Diff\Renderer\Html\LineRenderer;

use Jfcherng\Diff\SequenceMatcher;
use Jfcherng\Diff\Utility\Utf8;

final class Char extends AbstractLineRenderer
{
    /**
     * Minimal length of the aligned prefix/suffix for the certified shortcut.
     */
    private const int CERTIFIED_MIN_ALIGNED_SIZE = 12;

    /**
     * Maximal size of the changed middle for the certified shortcut.
     */
    private const int CERTIFIED_MAX_CHANGED_SIZE = 64;

    /**
     * Maximal number of differing characters in the changed middle.
     */
    private const int CERTIFIED_MAX_MISMATCHES = 8;

    #[\Override]
    public function render(string $old, string $new): array
    {
        [$oldRanges, $newRanges] = $this->getCertifiedRanges($old, $new) ?? $this->getRanges($old, $new);

        return [
            self::encloseRanges($old, $oldRanges),
            self::encloseRanges($new, $newRanges),
        ];
    }

    /**
     * Get the changed byte ranges with the general sequence matcher.
     *
     * @return array{int[][],int[][]} [oldRanges, newRanges] as [byte offset, byte length]
     */
    private function getRanges(string $old, string $new): array
    {
        // The characters and their byte offsets are generated together so
        // that each line is split only once.
        [$oldChars, $oldOffsets] = self::splitWithOffsets($old);
        [$newChars, $newOffsets] = self::splitWithOffsets($new);

        $hunk = $this->getChangedExtentSegments($oldChars, $newChars);

        $oldRanges = [];
        $newRanges = [];
        foreach ($hunk as [$op, $i1, $i2, $j1, $j2]) {
            if ($op & (SequenceMatcher::OP_REP | SequenceMatcher::OP_DEL)) {
                $oldRanges[] = [$oldOffsets[$i1], $oldOffsets[$i2] - $oldOffsets[$i1]];
            }

            if ($op & (SequenceMatcher::OP_REP | SequenceMatcher::OP_INS)) {
                $newRanges[] = [$newOffsets[$j1], $newOffsets[$j2] - $newOffsets[$j1]];
            }
        }

        return [$oldRanges, $newRanges];
    }

    /**
     * Get the changed byte ranges for two mostly identical lines.
     *
     * This is the common real-world case: two lines which differ by only a few
     * characters. The general matcher has to scan every occurrence pair there,
     * which is needlessly expensive.
     *
     * The shortcut is only taken when it can be proven that no common substring
     * longer than the aligned prefix/suffix exists (the same invariant proven in
     * SequenceMatcherFastPath::certifiedAlignedRange()):
     *
     * 1. Every character of the new line outside the aligned prefix/suffix must
     *    not occur anywhere in the old line. Hence no common substring can cover
     *    such a character, so every common substring lies inside a run of
     *    aligned-equal characters.
     * 2. Every such run is no longer than the aligned prefix/suffix.
     *
     * The remaining changed middle is small, so it is matched with a dedicated
     * matcher for short character sequences. The resulting ranges are identical
     * to what the matcher produces for the whole line.
     *
     * @return null|array{int[][],int[][]} [oldRanges, newRanges] as [byte offset, byte length]
     */
    private function getCertifiedRanges(string $old, string $new): ?array
    {
        if (!$this->canCompareExactly()) {
            return null;
        }

        $oldLength = \strlen($old);
        $newLength = \strlen($new);

        // A too long line would be subject to popular-character filtering,
        // which invalidates the invariants used here. Byte length is a safe
        // upper bound for the character length.
        if (
            $oldLength >= $this->differOptions->lengthLimit
            || $newLength >= $this->differOptions->lengthLimit
            || $oldLength === 0
            || $newLength === 0
            || !Utf8::isValid($old)
            || !Utf8::isValid($new)
        ) {
            return null;
        }

        $prefixBytes = min(Utf8::commonPrefixLength($old, $new), min($oldLength, $newLength));
        $suffixBytes = min(
            Utf8::commonSuffixLength($old, $new),
            min($oldLength, $newLength) - $prefixBytes,
        );

        // Only the changed middle needs to be split into characters.
        [$oldMiddleChars, $oldMiddleOffsets] = Utf8::splitCharsWithOffsets(
            substr($old, $prefixBytes, $oldLength - $prefixBytes - $suffixBytes),
        ) ?? [null, null];
        [$newMiddleChars, $newMiddleOffsets] = Utf8::splitCharsWithOffsets(
            substr($new, $prefixBytes, $newLength - $prefixBytes - $suffixBytes),
        ) ?? [null, null];
        if ($oldMiddleChars === null || $newMiddleChars === null) {
            return null;
        }

        $oldMiddleCharCount = \count($oldMiddleChars);
        $newMiddleCharCount = \count($newMiddleChars);
        $alignedCharCount = min($oldMiddleCharCount, $newMiddleCharCount);

        $prefixChars = mb_strlen(substr($old, 0, $prefixBytes), 'UTF-8');
        $suffixChars = mb_strlen(substr($old, $oldLength - $suffixBytes), 'UTF-8');
        $longest = max($prefixChars, $suffixChars);
        if (
            $longest < self::CERTIFIED_MIN_ALIGNED_SIZE
            || max($oldMiddleCharCount, $newMiddleCharCount) > self::CERTIFIED_MAX_CHANGED_SIZE
        ) {
            return null;
        }

        $mismatchOffsets = [];
        $mismatchNewChars = [];
        for ($i = 0; $i < $alignedCharCount; ++$i) {
            if ($oldMiddleChars[$i] !== $newMiddleChars[$i]) {
                if (\count($mismatchOffsets) >= self::CERTIFIED_MAX_MISMATCHES) {
                    return null;
                }

                $mismatchOffsets[] = $i;
                $mismatchNewChars[] = $newMiddleChars[$i];
            }
        }

        // Differing new characters must not be matchable anywhere in the old
        // line, otherwise a common substring could cover (and cross) them.
        foreach ($mismatchNewChars as $charNew) {
            if (str_contains($old, $charNew)) {
                return null;
            }
        }

        // Unaligned characters (when the middles differ in length) must not be
        // matchable in the other line either, for the same reason.
        for ($i = $alignedCharCount; $i < $oldMiddleCharCount; ++$i) {
            if (str_contains($new, $oldMiddleChars[$i])) {
                return null;
            }
        }
        for ($i = $alignedCharCount; $i < $newMiddleCharCount; ++$i) {
            if (str_contains($old, $newMiddleChars[$i])) {
                return null;
            }
        }

        // Every aligned-equal run must be no longer than the wanted match.
        $previous = -1;
        foreach ($mismatchOffsets as $offset) {
            if ($offset - $previous - 1 > $longest) {
                return null;
            }
            $previous = $offset;
        }
        if ($alignedCharCount - $previous - 1 > $longest) {
            return null;
        }

        // The suffix is only usable as the anchor when its content does not
        // repeat earlier in either line, otherwise a shifted match would come
        // first in difflib order.
        $suffix = $suffixChars > 0 ? substr($old, -$suffixBytes) : '';
        $suffixIsUnique = $suffixChars === 0
            || (
                strpos($old, $suffix) === $oldLength - $suffixBytes
                && strpos($new, $suffix) === $newLength - $suffixBytes
            );

        // Every aligned-equal run before the suffix must be shorter than the
        // suffix, otherwise an equally long run would be preferred.
        $gapsAreShorter = $suffixChars > 0
            && self::gapsShorterThan($mismatchOffsets, $alignedCharCount, $suffixChars);

        if ($suffixChars > $prefixChars && !($suffixIsUnique && $gapsAreShorter)) {
            return null;
        }

        // The certified block (the prefix or the suffix) is the first matching
        // block of the algorithm. The rest of the line is then either assumed
        // to be [middle blocks] + [aligned suffix] or matched exactly.
        $canAssumeSuffix = $suffixChars === 0 || ($gapsAreShorter && $suffixIsUnique);

        if ($canAssumeSuffix) {
            $middleBlocks = [];
            if (
                $oldMiddleCharCount > 0
                && $newMiddleCharCount > 0
                && self::hasCommonCharacter($oldMiddleChars, $newMiddleChars)
            ) {
                $middleBlocks = self::matchingBlocks($oldMiddleChars, $newMiddleChars);
            }

            return [
                self::blocksToByteRanges($oldMiddleOffsets, $prefixBytes, $oldMiddleCharCount, $middleBlocks, true),
                self::blocksToByteRanges($newMiddleOffsets, $prefixBytes, $newMiddleCharCount, $middleBlocks, false),
            ];
        }

        $prefixWins = $prefixChars >= $suffixChars;
        $oldRestStart = $prefixWins ? $prefixBytes : 0;
        $oldRestEnd = $prefixWins ? $oldLength : $oldLength - $suffixBytes;
        $newRestStart = $prefixWins ? $prefixBytes : 0;
        $newRestEnd = $prefixWins ? $newLength : $newLength - $suffixBytes;

        [$oldRestChars, $oldRestOffsets] = Utf8::splitCharsWithOffsets(
            substr($old, $oldRestStart, $oldRestEnd - $oldRestStart),
        ) ?? [null, null];
        [$newRestChars, $newRestOffsets] = Utf8::splitCharsWithOffsets(
            substr($new, $newRestStart, $newRestEnd - $newRestStart),
        ) ?? [null, null];
        if ($oldRestChars === null || $newRestChars === null) {
            return null;
        }

        $restBlocks = [];
        if (
            $oldRestChars !== []
            && $newRestChars !== []
            && self::hasCommonCharacter($oldRestChars, $newRestChars)
        ) {
            $restBlocks = $this->sequenceMatcher
                ->setSequences($oldRestChars, $newRestChars)
                ->getMatchingBlocks()
            ;
        }

        return [
            self::blocksToByteRanges($oldRestOffsets, $oldRestStart, \count($oldRestChars), $restBlocks, true),
            self::blocksToByteRanges($newRestOffsets, $newRestStart, \count($newRestChars), $restBlocks, false),
        ];
    }

    /**
     * Find the matching blocks of two short character sequences.
     *
     * This is an exact reimplementation of the difflib algorithm for the
     * restricted case used here: no ignored characters, no junk callback and
     * sequences below the popularity length limit. The generic matcher spends
     * most of its time on bookkeeping which is pointless for the tiny changed
     * middles this renderer feeds it.
     *
     * @param string[] $a the first sequence
     * @param string[] $b the second sequence
     *
     * @return int[][] the matching blocks as [a index, b index, size], sorted by a index
     */
    private static function matchingBlocks(array $a, array $b): array
    {
        $aCount = \count($a);
        $bCount = \count($b);

        $b2j = [];
        for ($j = 0; $j < $bCount; ++$j) {
            $b2j[$b[$j]][] = $j;
        }

        $queue = [[0, $aCount, 0, $bCount]];
        $blocks = [];

        while ($queue !== []) {
            [$alo, $ahi, $blo, $bhi] = array_pop($queue);
            $bestI = $alo;
            $bestJ = $blo;
            $bestSize = 0;
            $j2len = [];

            for ($i = $alo; $i < $ahi; ++$i) {
                $element = $a[$i];
                $newJ2len = [];
                foreach ($b2j[$element] ?? [] as $j) {
                    if ($j < $blo) {
                        continue;
                    }
                    if ($j >= $bhi) {
                        break;
                    }

                    $k = ($j2len[$j - 1] ?? 0) + 1;
                    $newJ2len[$j] = $k;
                    if ($k > $bestSize) {
                        $bestI = $i - $k + 1;
                        $bestJ = $j - $k + 1;
                        $bestSize = $k;
                    }
                }
                $j2len = $newJ2len;
            }

            if ($bestSize === 0) {
                continue;
            }

            $blocks[] = [$bestI, $bestJ, $bestSize];

            if ($alo < $bestI && $blo < $bestJ) {
                $queue[] = [$alo, $bestI, $blo, $bestJ];
            }
            if ($bestI + $bestSize < $ahi && $bestJ + $bestSize < $bhi) {
                $queue[] = [$bestI + $bestSize, $ahi, $bestJ + $bestSize, $bhi];
            }
        }

        // The queue visits the blocks out of order. Adjacent blocks would
        // produce empty gaps anyway, so sorting by the a index suffices.
        usort($blocks, static fn (array $x, array $y): int => $x[0] <=> $y[0]);

        return $blocks;
    }

    /**
     * Translate matching blocks into changed byte ranges of one line.
     *
     * The given blocks cover the "rest" of the line (everything after the
     * certified prefix, or everything before the certified suffix).
     *
     * @param int[]   $restOffsets the byte offsets of the rest character boundaries
     * @param int     $restStart   the byte offset where the rest starts
     * @param int     $restChars   the character length of the rest
     * @param int[][] $blocks      the matching blocks in rest character indices
     * @param bool    $isOld       whether the ranges are for the old line
     *
     * @return int[][] the byte ranges
     */
    private static function blocksToByteRanges(
        array $restOffsets,
        int $restStart,
        int $restChars,
        array $blocks,
        bool $isOld
    ): array {
        $ranges = [];
        $currentChar = 0;

        foreach ($blocks as [$i, $j, $size]) {
            if ($size <= 0) {
                continue;
            }

            $start = $isOld ? $i : $j;
            if ($start > $currentChar) {
                $ranges[] = [
                    $restStart + $restOffsets[$currentChar],
                    $restOffsets[$start] - $restOffsets[$currentChar],
                ];
            }

            $currentChar = $start + $size;
        }

        if ($currentChar < $restChars) {
            $ranges[] = [
                $restStart + $restOffsets[$currentChar],
                $restOffsets[$restChars] - $restOffsets[$currentChar],
            ];
        }

        return $ranges;
    }

    /**
     * Determine whether every aligned-equal run inside the changed middle is
     * shorter than the given length.
     *
     * @param int[] $mismatchOffsets  the mismatch offsets within the aligned overlap
     * @param int   $alignedCharCount the character length of the aligned overlap
     * @param int   $limit            the length limit
     */
    private static function gapsShorterThan(array $mismatchOffsets, int $alignedCharCount, int $limit): bool
    {
        $previous = -1;
        foreach ($mismatchOffsets as $offset) {
            if ($offset - $previous - 1 >= $limit) {
                return false;
            }
            $previous = $offset;
        }

        return $alignedCharCount - $previous - 1 < $limit;
    }

    /**
     * Determine whether two character sequences share at least one character.
     *
     * @param string[] $old the old characters
     * @param string[] $new the new characters
     */
    private static function hasCommonCharacter(array $old, array $new): bool
    {
        $lookup = array_flip($old);

        foreach ($new as $char) {
            if (isset($lookup[$char])) {
                return true;
            }
        }

        return false;
    }

    /**
     * Split a string into characters and their byte offsets.
     *
     * @return array{string[],int[]} [characters, byte offsets]
     */
    private static function splitWithOffsets(string $string): array
    {
        if (Utf8::isValid($string)) {
            return Utf8::splitCharsWithOffsets($string) ?? self::splitBytesWithOffsets($string);
        }

        return self::splitBytesWithOffsets($string);
    }

    /**
     * Split a string into one-character-per-byte parts and their byte offsets.
     *
     * This is the fallback for strings which are not valid UTF-8.
     *
     * @return array{string[],int[]} [characters, byte offsets]
     */
    private static function splitBytesWithOffsets(string $string): array
    {
        $length = \strlen($string);
        if ($length === 0) {
            return [[], [0]];
        }

        return [str_split($string), range(0, $length)];
    }

    private function canCompareExactly(): bool
    {
        return !$this->differOptions->ignoreCase
            && !$this->differOptions->ignoreWhitespace
            && !$this->differOptions->ignoreLineEnding;
    }
}
