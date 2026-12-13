<?php

declare(strict_types=1);

namespace Jfcherng\Diff\Renderer\Html\LineRenderer;

use Jfcherng\Diff\Options\DifferOptions;
use Jfcherng\Diff\Options\RendererOptions;
use Jfcherng\Diff\Renderer\RendererConstant;
use Jfcherng\Diff\SequenceMatcher;

/**
 * Base renderer for rendering HTML-based line diffs.
 */
abstract class AbstractLineRenderer implements LineRendererInterface
{
    protected SequenceMatcher $sequenceMatcher;

    protected DifferOptions $differOptions;

    protected RendererOptions $rendererOptions;

    /**
     * The constructor.
     *
     * @param DifferOptions   $differOptions   the differ options
     * @param RendererOptions $rendererOptions the renderer options
     */
    public function __construct(DifferOptions $differOptions, RendererOptions $rendererOptions)
    {
        $this->sequenceMatcher = new SequenceMatcher([], []);

        $this
            ->setDifferOptions($differOptions)
            ->setRendererOptions($rendererOptions)
        ;
    }

    /**
     * Set the differ options.
     *
     * @param DifferOptions $differOptions the differ options
     *
     * @return static
     */
    public function setDifferOptions(DifferOptions $differOptions): self
    {
        $this->differOptions = $differOptions;
        $this->sequenceMatcher->setOptions($differOptions->toSequenceMatcherOptions());

        return $this;
    }

    /**
     * Set the renderer options.
     *
     * @param RendererOptions $rendererOptions the renderer options
     *
     * @return static
     */
    public function setRendererOptions(RendererOptions $rendererOptions): self
    {
        $this->rendererOptions = $rendererOptions;

        return $this;
    }

    /**
     * Gets the differ options.
     *
     * @return DifferOptions the differ options
     */
    public function getDifferOptions(): DifferOptions
    {
        return $this->differOptions;
    }

    /**
     * Gets the renderer options.
     *
     * @return RendererOptions the renderer options
     */
    public function getRendererOptions(): RendererOptions
    {
        return $this->rendererOptions;
    }

    /**
     * Whether this line renderer leaves both lines untouched.
     *
     * Callers can skip preparing the lines at all when this is true.
     */
    public function isNoOp(): bool
    {
        return false;
    }

    /**
     * Get the changed extent segments.
     *
     * @param string[] $old the old array
     * @param string[] $new the new array
     *
     * @return int[][] the changed extent segments
     */
    protected function getChangedExtentSegments(array $old, array $new): array
    {
        return $this->sequenceMatcher->setSequences($old, $new)->getOpcodes();
    }

    /**
     * Enclose the given byte ranges of a string with the HTML closures.
     *
     * @param string  $string the string
     * @param int[][] $ranges [byte offset, byte length] ranges, sorted and non-overlapping
     *
     * @return string the enclosed string
     */
    protected static function encloseRanges(string $string, array $ranges): string
    {
        if ($ranges === []) {
            return $string;
        }

        $closures = RendererConstant::HTML_CLOSURES;

        if (\count($ranges) === 1) {
            [$start, $length] = $ranges[0];

            return substr($string, 0, $start)
                . $closures[0]
                . substr($string, $start, $length)
                . $closures[1]
                . substr($string, $start + $length);
        }

        $chunks = [];
        $offset = 0;
        foreach ($ranges as [$start, $length]) {
            $chunks[] = substr($string, $offset, $start - $offset);
            $chunks[] = $closures[0];
            $chunks[] = substr($string, $start, $length);
            $chunks[] = $closures[1];
            $offset = $start + $length;
        }
        $chunks[] = substr($string, $offset);

        return implode('', $chunks);
    }
}
