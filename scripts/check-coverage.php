<?php

declare(strict_types=1);

// Fails the build if line coverage (from a Clover report) is below the given threshold.
// Usage: php scripts/check-coverage.php build/clover.xml 90

[, $cloverPath, $minPercent] = $argv + [null, null, null];
if ($cloverPath === null || $minPercent === null) {
    fwrite(STDERR, "Usage: php check-coverage.php <clover.xml> <minPercent>\n");
    exit(1);
}

$xml = simplexml_load_file($cloverPath);
if ($xml === false) {
    fwrite(STDERR, "Could not read $cloverPath\n");
    exit(1);
}

$metrics = $xml->project->metrics;
$statements = (int) $metrics['statements'];
$covered = (int) $metrics['coveredstatements'];
$percent = $statements > 0 ? $covered / $statements * 100 : 100.0;

printf("Line coverage: %.2f%% (%d/%d statements)\n", $percent, $covered, $statements);

if ($percent < (float) $minPercent) {
    fwrite(STDERR, sprintf("Coverage %.2f%% is below the required %s%%\n", $percent, $minPercent));
    exit(1);
}
