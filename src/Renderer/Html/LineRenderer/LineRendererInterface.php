<?php

declare(strict_types=1);

namespace Jfcherng\Diff\Renderer\Html\LineRenderer;

interface LineRendererInterface
{
    /**
     * Render the in-line changed extent.
     *
     * @param string $old the old line
     * @param string $new the new line
     *
     * @return array{string,string} the rendered old and new lines
     */
    public function render(string $old, string $new): array;
}
