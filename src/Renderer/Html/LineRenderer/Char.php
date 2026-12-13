<?php

declare(strict_types=1);

namespace Jfcherng\Diff\Renderer\Html\LineRenderer;

use Jfcherng\Diff\Renderer\RendererConstant;
use Jfcherng\Diff\SequenceMatcher;
use Jfcherng\Utility\MbString;

final class Char extends AbstractLineRenderer
{
    #[\Override]
    public function render(MbString $mbOld, MbString $mbNew): static
    {
        $hunk = $this->getChangedExtentSegments($mbOld->toArray(), $mbNew->toArray());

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

        $mbOld->str_enclose_many_i(RendererConstant::HTML_CLOSURES, $oldRanges);
        $mbNew->str_enclose_many_i(RendererConstant::HTML_CLOSURES, $newRanges);

        return $this;
    }
}
