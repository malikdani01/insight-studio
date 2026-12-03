<?php
// Create the workspace owner from the CLI (deployment helper) and print
// their access key ONCE to stdout — save it, it is never shown again.
// Usage: php bin/create-owner.php "Display Name" [email@example.com] [random|manual-key]
// Sign-in is by access key only; there is no password.
declare(strict_types=1);
require __DIR__ . '/../config.php';
require __DIR__ . '/../src/Database.php';
require __DIR__ . '/../src/Auth.php';
require __DIR__ . '/../src/AccessKeys.php';
if ($argc < 2) { fwrite(STDERR, "Usage: php bin/create-owner.php \"Name\" [email] [random|manual-key]\n"); exit(1); }
Database::migrate();
$pdo = Database::pdo();
$wsRow = $pdo->query('SELECT id FROM workspaces ORDER BY id LIMIT 1')->fetch();
if ($wsRow) {
    $wid = (int)$wsRow['id'];
} else {
    $pdo->prepare("INSERT INTO workspaces (name, slug, timezone) VALUES ('Studio','studio',?)")->execute([APP_TZ]);
    $wid = (int)$pdo->lastInsertId();
}
$email = $argv[2] ?? '';
$modeArg = $argv[3] ?? 'random';
$mode = $modeArg === 'random' ? 'random' : 'manual';
try {
    $created = AccessKeys::createKey($wid, null, $argv[1], $email, 'owner', $mode, $mode === 'manual' ? $modeArg : null);
} catch (Throwable $e) {
    fwrite(STDERR, 'Error: ' . $e->getMessage() . "\n");
    exit(1);
}
echo "Owner created (user id {$created['user_id']}) in workspace {$wid}.\n";
echo "ACCESS KEY (shown once — save it now): {$created['key']}\n";
