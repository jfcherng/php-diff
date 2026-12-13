<?php

declare(strict_types=1);

namespace Jfcherng\Diff\Renderer\Html\LineRenderer;

use Jfcherng\Diff\Utility\Utf8;

final class Line extends AbstractLineRenderer
{
    #[\Override]
    public function render(string $old, string $new): array
    {
        // two strings are the same
        if ($old === $new) {
            return [$old, $new];
        }

        $minLength = min(\strlen($old), \strlen($new));
        $start = min(Utf8::commonPrefixLength($old, $new), $minLength);
        $suffix = min(Utf8::commonSuffixLength($old, $new), $minLength - $start);

        return [
            self::encloseRanges($old, [[$start, \strlen($old) - $start - $suffix]]),
            self::encloseRanges($new, [[$start, \strlen($new) - $start - $suffix]]),
        ];
    }
}
