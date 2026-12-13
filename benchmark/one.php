<?php

declare(strict_types=1);

if ($argc !== 3 || !is_dir($argv[1])) {
    fwrite(\STDERR, "Usage: php benchmark/one.php <project-root> <line|char>\n");
    exit(1);
}

require $argv[1] . '/vendor/autoload.php';

$old = array_fill(0, 5000, 'a');
$new = $old;
$new[1000] = 'b';
$differOptions = ['lengthLimit' => 10000];

$start = hrtime(true);
if ($argv[2] === 'line') {
    $output = Jfcherng\Diff\DiffHelper::calculate($old, $new, 'Unified', $differOptions);
} elseif ($argv[2] === 'char') {
    $output = Jfcherng\Diff\DiffHelper::calculate(
        implode('', $old),
        implode('', $new),
        'Inline',
        $differOptions,
        ['detailLevel' => 'char'],
    );
} else {
    throw new InvalidArgumentException("Unknown scenario: {$argv[2]}");
}
$seconds = (hrtime(true) - $start) / 1e9;

fwrite(\STDOUT, json_encode([
    'scenario' => $argv[2],
    'seconds' => $seconds,
    'output_bytes' => \strlen($output),
    'output_sha256' => hash('sha256', $output),
], \JSON_THROW_ON_ERROR) . \PHP_EOL);
