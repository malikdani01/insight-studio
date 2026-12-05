<?php
// Step 3 — synchronous backup runner.
// Usage: php bin/backup.php
// Exit 0 on success (including "already up to date" and "already
// running"); exit 1 on failure. Safe to run from cron, from the web
// request's background spawn (Backup::requestBackup), or by hand.
// Never prints the backup token or the full repo URL with credentials.
declare(strict_types=1);
require __DIR__ . '/../config.php';
require __DIR__ . '/../src/Database.php';
$result = Backup::runBackup();
echo ($result['ok'] ? 'OK' : 'FAIL') . ': ' . $result['message'] . PHP_EOL;
if (!empty($result['commit'])) echo 'commit: ' . $result['commit'] . PHP_EOL;
exit($result['ok'] ? 0 : 1);
