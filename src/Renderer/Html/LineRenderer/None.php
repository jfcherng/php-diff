<?php

declare(strict_types=1);

namespace Jfcherng\Diff\Renderer\Html\LineRenderer;

use Jfcherng\Utility\MbString;

final class None extends AbstractLineRenderer
{
    #[\Override]
    public function isNoOp(): bool
    {
        return true;
    }

    #[\Override]
    public function render(MbString $mbOld, MbString $mbNew): static
    {
        return $this;
    }
}
