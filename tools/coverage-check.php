<?php

declare(strict_types=1);

// Fail unless a serialized php-code-coverage report meets the line and branch thresholds.
/** @var list<string> $arguments */
$arguments = $_SERVER['argv'] ?? [];
if (count($arguments) !== 4) {
    fwrite(STDERR, "Usage: php tools/coverage-check.php coverage.php min-lines min-branches\n");
    exit(2);
}
require dirname(__DIR__) . '/vendor/autoload.php';
/** @var \SebastianBergmann\CodeCoverage\CodeCoverage $coverage */
$coverage = require $arguments[1];
$report = $coverage->getReport();
$failed = false;
foreach (
    [
        'Lines' => [$report->numberOfExecutedLines(), $report->numberOfExecutableLines(), (float) $arguments[2]],
        'Branches' => [
            $report->numberOfExecutedBranches(),
            $report->numberOfExecutableBranches(),
            (float) $arguments[3],
        ],
    ] as $metric => [$covered, $total, $minimum]
) {
    $percent = $total === 0 ? 100.0 : 100 * $covered / $total;
    printf("%s: %.2f%% (%d/%d), minimum %.2f%%\n", $metric, $percent, $covered, $total, $minimum);
    $failed = $failed || $percent < $minimum;
}
exit($failed ? 1 : 0);
