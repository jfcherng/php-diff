<?php

declare(strict_types=1);

namespace Jfcherng\Diff\Renderer\Html\LineRenderer;

use Jfcherng\Diff\Renderer\RendererConstant;
use Jfcherng\Diff\SequenceMatcher;
use Jfcherng\Diff\Utility\Utf32;
use Jfcherng\Utility\MbString;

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
    public function render(MbString $mbOld, MbString $mbNew): static
    {
        [$oldRanges, $newRanges] = $this->getCertifiedRanges($mbOld, $mbNew) ?? $this->getRanges($mbOld, $mbNew);

        $mbOld->str_enclose_many_i(RendererConstant::HTML_CLOSURES, $oldRanges);
        $mbNew->str_enclose_many_i(RendererConstant::HTML_CLOSURES, $newRanges);

        return $this;
    }

    /**
     * Get the changed character ranges with the general sequence matcher.
     *
     * @return array{int[][],int[][]} [oldRanges, newRanges]
     */
    private function getRanges(MbString $mbOld, MbString $mbNew): array
    {
        $oldChars = $this->canUseRawTokens() ? $mbOld->toArrayRaw() : $mbOld->toArray();
        $newChars = $this->canUseRawTokens() ? $mbNew->toArrayRaw() : $mbNew->toArray();

        $hunk = $this->getChangedExtentSegments($oldChars, $newChars);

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

        return [$oldRanges, $newRanges];
    }

    /**
     * Get the changed character ranges for two mostly identical lines.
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
     * The remaining changed middle is small, so the general matcher handles it
     * cheaply. The resulting ranges are identical to what the matcher produces
     * for the whole line.
     *
     * @return null|array{int[][],int[][]} [oldRanges, newRanges]
     */
    private function getCertifiedRanges(MbString $mbOld, MbString $mbNew): ?array
    {
        if (!$this->canUseRawTokens()) {
            return null;
        }

        $length = $mbOld->strlen();
        if ($length !== $mbNew->strlen() || $length < self::CERTIFIED_MIN_ALIGNED_SIZE) {
            return null;
        }

        // A too long line would be subject to popular-character filtering,
        // which invalidates the invariants used here.
        if ($length >= $this->differOptions->lengthLimit) {
            return null;
        }

        $rawOld = $mbOld->getRaw();
        $rawNew = $mbNew->getRaw();

        $prefix = min(Utf32::commonPrefixLength($rawOld, $rawNew), $length);
        $suffix = min(Utf32::commonSuffixLength($rawOld, $rawNew), $length - $prefix);
        $longest = max($prefix, $suffix);
        if (
            $longest < self::CERTIFIED_MIN_ALIGNED_SIZE
            || $length - $prefix - $suffix > self::CERTIFIED_MAX_CHANGED_SIZE
        ) {
            return null;
        }

        $mismatchOffsets = [];
        $mismatchNewChars = [];
        for ($offset = $prefix; $offset < $length - $suffix; ++$offset) {
            $charOld = substr($rawOld, $offset << 2, 4);
            $charNew = substr($rawNew, $offset << 2, 4);
            if ($charOld !== $charNew) {
                if (\count($mismatchOffsets) >= self::CERTIFIED_MAX_MISMATCHES) {
                    return null;
                }

                $mismatchOffsets[] = $offset;
                $mismatchNewChars[] = $charNew;
            }
        }

        // Differing new characters must not be matchable anywhere in the old
        // line, otherwise a common substring could cover (and cross) them.
        foreach ($mismatchNewChars as $charNew) {
            if (str_contains($rawOld, $charNew)) {
                return null;
            }
        }

        // Every aligned-equal run must be no longer than the wanted match.
        $previous = $prefix - 1;
        foreach ($mismatchOffsets as $offset) {
            if ($offset - $previous - 1 > $longest) {
                return null;
            }
            $previous = $offset;
        }
        if ($length - $suffix - $previous - 1 > $longest) {
            return null;
        }

        // The suffix is the wanted match only if no same-size block starts
        // earlier in the old line, nor earlier in the new line for that start.
        if ($suffix > $prefix) {
            $suffixStart = $length - $suffix;
            if (
                $this->charOccursBefore($rawOld, substr($rawOld, $suffixStart << 2, 4), $suffixStart)
                || $this->charOccursBefore($rawNew, substr($rawNew, $suffixStart << 2, 4), $suffixStart)
            ) {
                return null;
            }
        }

        $changedLength = $length - $prefix - $suffix;
        $blocks = [];
        if ($prefix > 0) {
            $blocks[] = [0, 0, $prefix];
        }

        if ($changedLength > 0) {
            $oldMiddle = str_split(substr($rawOld, $prefix << 2, $changedLength << 2), 4);
            $newMiddle = str_split(substr($rawNew, $prefix << 2, $changedLength << 2), 4);

            // Without any common character, the whole middle is one changed range.
            if ($this->hasCommonCharacter($oldMiddle, $newMiddle)) {
                $middleBlocks = $this->sequenceMatcher
                    ->setSequences($oldMiddle, $newMiddle)
                    ->getMatchingBlocks()
                ;

                foreach ($middleBlocks as [$i, $j, $size]) {
                    if ($size > 0) {
                        $blocks[] = [$prefix + $i, $prefix + $j, $size];
                    }
                }
            }
        }

        if ($suffix > 0) {
            $blocks[] = [$length - $suffix, $length - $suffix, $suffix];
        }

        $oldRanges = [];
        $newRanges = [];
        $oldOffset = 0;
        $newOffset = 0;
        foreach ($blocks as [$blockOld, $blockNew, $size]) {
            if ($oldOffset < $blockOld) {
                $oldRanges[] = [$oldOffset, $blockOld - $oldOffset];
            }

            if ($newOffset < $blockNew) {
                $newRanges[] = [$newOffset, $blockNew - $newOffset];
            }

            $oldOffset = $blockOld + $size;
            $newOffset = $blockNew + $size;
        }

        // the trailing changed region after the last matching block
        if ($oldOffset < $length) {
            $oldRanges[] = [$oldOffset, $length - $oldOffset];
        }

        if ($newOffset < $length) {
            $newRanges[] = [$newOffset, $length - $newOffset];
        }

        return [$oldRanges, $newRanges];
    }

    /**
     * Determine whether a character occurs in the first $limit characters.
     */
    private function charOccursBefore(string $raw, string $char, int $limit): bool
    {
        $position = strpos($raw, $char);

        return $position !== false && $position < ($limit << 2);
    }

    /**
     * Determine whether two character sequences share at least one character.
     *
     * @param string[] $old the old characters
     * @param string[] $new the new characters
     */
    private function hasCommonCharacter(array $old, array $new): bool
    {
        $lookup = array_flip($old);

        foreach ($new as $char) {
            if (isset($lookup[$char])) {
                return true;
            }
        }

        return false;
    }

    private function canUseRawTokens(): bool
    {
        return !$this->differOptions->ignoreCase
            && !$this->differOptions->ignoreWhitespace
            && !$this->differOptions->ignoreLineEnding;
    }
}
