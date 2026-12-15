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


// Management/settings persistence checks: offline only, with existing files restored.
require_once __DIR__ . '/../Plugins/management.php';
require_once __DIR__ . '/../Plugins/group_settings.php';

$tmpStore = 'regression_tmp';
if (botarManageStore($tmpStore, function (&$data) { $data['ok'] = true; return true; }) !== true ||
    empty(botarManageRead($tmpStore)['ok'])) {
    fwrite(STDERR, "FAIL: management JSON store read/write failed.\n");
    exit(1);
}
@unlink(botarManageStorePath($tmpStore));

$subscriptionPath = botarManageStorePath('subscriptions');
$subscriptionBackup = is_file($subscriptionPath) ? file_get_contents($subscriptionPath) : null;
$GLOBALS['from_id'] = 123456;
if (!botarSetSubscription('-1001234567890', 3, true) || !botarGroupIsVip('-1001234567890')) {
    fwrite(STDERR, "FAIL: VIP subscription persistence/check failed.\n");
    exit(1);
}
if ($subscriptionBackup === null) @unlink($subscriptionPath);
else file_put_contents($subscriptionPath, $subscriptionBackup);

$settingsPath = botarGroupSettingsPath();
$settingsBackup = is_file($settingsPath) ? file_get_contents($settingsPath) : null;
if (!botarSetGroupSetting('-1001234567890', 'welcome', false) ||
    (botarGroupSettings('-1001234567890')['welcome'] ?? null) !== false) {
    fwrite(STDERR, "FAIL: group settings persistence failed.\n");
    exit(1);
}
if ($settingsBackup === null) @unlink($settingsPath);
else file_put_contents($settingsPath, $settingsBackup);

echo "Botar management/settings regression checks passed.\n";
