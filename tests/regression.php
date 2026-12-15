<?php
// Offline regression checks only: no Telegram API calls and no database required.
require_once __DIR__ . '/../Plugins/moderation.php';

$expectedWarningPath = dirname(__DIR__) . '/Logs/warnings.json';
if (botarWarningStorePath() !== $expectedWarningPath) {
    fwrite(STDERR, "FAIL: warning storage must use the project Logs directory.\n");
    exit(1);
}

$expectedWarningLimitPath = dirname(__DIR__) . '/Logs/warning_limits.json';
if (botarWarningLimitPath() !== $expectedWarningLimitPath) {
    fwrite(STDERR, "FAIL: warning-limit storage must use the project Logs directory.\\n");
    exit(1);
}

$durationCases = [
    ['30s', 30],
    ['2h', 7200],
    ['7d', 604800],
    ['10s', null],
    ['0m', null],
    ['invalid', null],
];

foreach ($durationCases as [$input, $expected]) {
    if (botarDurationSeconds($input) !== $expected) {
        fwrite(STDERR, "FAIL: unexpected duration result for {$input}.\n");
        exit(1);
    }
}

echo "Botar offline regression checks passed.\n";
