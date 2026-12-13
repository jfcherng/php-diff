<?php

declare(strict_types=1);

/**
 * A general-text benchmark whose diff must remain byte-identical to the reference.
 *
 * Usage: php benchmark/general.php <project-root> <line|char> [rounds]
 */
if ($argc < 3 || !is_dir($argv[1])) {
    fwrite(\STDERR, "Usage: php benchmark/general.php <project-root> <line|char> [rounds]\n");
    exit(1);
}

[$_, $root, $scenario] = $argv;
$rounds = (int) ($argv[3] ?? 8);
if ($rounds < 1) {
    $rounds = 1;
}

require $root . '/vendor/autoload.php';

mt_srand(20240614);

$lineBase = [];
for ($i = 0; $i < 3000; ++$i) {
    $lineBase[] = \sprintf(
        'Paragraph %04d: The quick brown fox jumps over the lazy dog. Variant %03d. Unicode 測試 😀 %02d',
        $i,
        ($i * 13) % 97,
        ($i * 7) % 31,
    );
}

$charBase = implode("\n", \array_slice($lineBase, 0, 800));

$cases = [];
for ($r = 0; $r < $rounds; ++$r) {
    if ($scenario === 'line') {
        $old = $lineBase;
        $new = $lineBase;

        for ($k = 0; $k < 30; ++$k) {
            $idx = ($r * 131 + $k * 17) % \count($new);
            $new[$idx] .= ' + edited-' . (($r + $k) % 100);
        }

        if (($r % 3) === 0) {
            array_splice($new, 100 + ($r % 500), 0, ['Inserted line ' . $r]);
        }

        if (($r % 5) === 0) {
            array_splice($new, 1400 + ($r % 300), 1);
        }

        $cases[] = [$old, $new, 'Unified', ['lengthLimit' => 10000], []];
    } elseif ($scenario === 'char') {
        $old = $charBase;
        $new = $charBase;

        for ($k = 0; $k < 120; ++$k) {
            $new = str_replace(
                \sprintf('Variant %03d', ($k * 13) % 97),
                \sprintf('Variant %03d', ($k * 29 + $r) % 97),
                $new,
            );
        }

        $new = str_replace('Unicode 測試 😀', 'Unicode 測試 😁', $new);
        if (($r % 2) === 0) {
            $new .= "\nTail appended {$r}";
        }

        $cases[] = [$old, $new, 'Inline', ['lengthLimit' => 10000], ['detailLevel' => 'char']];
    } else {
        throw new InvalidArgumentException("Unknown scenario: {$scenario}");
    }
}

$start = hrtime(true);
$bytes = 0;
$hashCtx = hash_init('sha256');

foreach ($cases as [$old, $new, $renderer, $differOptions, $rendererOptions]) {
    $output = Jfcherng\Diff\DiffHelper::calculate($old, $new, $renderer, $differOptions, $rendererOptions);
    $bytes += \strlen($output);
    hash_update($hashCtx, $output);
}

$seconds = (hrtime(true) - $start) / 1e9;

fwrite(\STDOUT, json_encode([
    'scenario' => $scenario,
    'rounds' => $rounds,
    'seconds' => $seconds,
    'avg_seconds' => $seconds / $rounds,
    'output_bytes' => $bytes,
    'output_sha256' => hash_final($hashCtx),
], \JSON_THROW_ON_ERROR) . \PHP_EOL);
