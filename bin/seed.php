<?php
// Load the labelled demo dataset (DEMO DATA) into the first workspace.
// Usage: php bin/seed.php   (requires an owner account to exist)
declare(strict_types=1);
require __DIR__ . '/../config.php';
require __DIR__ . '/../src/Database.php';
require __DIR__ . '/../src/Helpers.php';
require __DIR__ . '/../src/Auth.php';
require __DIR__ . '/../src/Audit.php';
require __DIR__ . '/../src/Inspiration.php';
require __DIR__ . '/../src/BoardService.php';
Database::migrate();
$pdo = Database::pdo();
$ws = $pdo->query('SELECT * FROM workspaces ORDER BY id LIMIT 1')->fetch();
$user = $pdo->query('SELECT * FROM users ORDER BY id LIMIT 1')->fetch();
if (!$ws || !$user) { fwrite(STDERR, "No workspace/owner yet — run the web setup first.\n"); exit(1); }
$n = BoardService::seedDemo((int)$ws['id'], (int)$user['id']);
echo "Seeded {$n} demo boards (DEMO DATA) into workspace '{$ws['name']}'.\n";
