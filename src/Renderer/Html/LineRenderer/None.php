<?php

declare(strict_types=1);

namespace Jfcherng\Diff\Renderer\Html\LineRenderer;

final class None extends AbstractLineRenderer
{
    #[\Override]
    public function isNoOp(): bool
    {
        return true;
    }

    #[\Override]
    public function render(string $old, string $new): array
    {
        return [$old, $new];
    }
}
