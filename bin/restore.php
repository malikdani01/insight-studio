<?php
// Step 3 — boot restore runner.
// Usage: php bin/restore.php [--force]
// Restores the backup snapshot into storage/ when the local database
// is missing/empty/unreadable. With --force it replaces local data
// with the backup (Admin Panel restore button). ALWAYS exits 0 —
// a failed restore must never block the container boot (the app then
// starts with whatever local database exists, or a fresh one).
// Never prints the backup token or the full repo URL with credentials.
declare(strict_types=1);
require __DIR__ . '/../config.php';
require __DIR__ . '/../src/Database.php';
$force = in_array('--force', $argv ?? [], true);
$result = Backup::runRestore($force);
echo ($result['ok'] ? 'OK' : 'FAIL') . ': ' . $result['message'] . PHP_EOL;
exit(0);
