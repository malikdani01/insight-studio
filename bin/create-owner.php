<?php
// Create the workspace owner from the CLI (deployment helper).
// Usage: php bin/create-owner.php "Display Name" email@example.com
// The password is read from STDIN (never from argv) and hashed.
declare(strict_types=1);
require __DIR__ . '/../config.php';
require __DIR__ . '/../src/Database.php';
require __DIR__ . '/../src/Auth.php';
if ($argc < 3) { fwrite(STDERR, "Usage: php bin/create-owner.php \"Name\" email@example.com\n"); exit(1); }
Database::migrate();
echo 'Passkey (min 8 chars): ';
$pass = trim((string)fgets(STDIN));
$pdo = Database::pdo();
$pdo->beginTransaction();
$uid = Auth::createUser($argv[2], $pass, $argv[1]);
$pdo->prepare("INSERT INTO workspaces (name, slug, timezone) VALUES ('Studio','studio',?)")->execute([APP_TZ]);
$wid = (int)$pdo->lastInsertId();
$pdo->prepare('INSERT INTO workspace_members (workspace_id, user_id, role) VALUES (?,?,?)')->execute([$wid, $uid, 'owner']);
$pdo->commit();
echo "Owner created (id {$uid}) in workspace {$wid}.\n";
