<?php
// Run SQLite migrations. Usage: php bin/migrate.php
declare(strict_types=1);
require __DIR__ . '/../config.php';
require __DIR__ . '/../src/Database.php';
Database::migrate();
echo "Migrations applied to " . DB_PATH . PHP_EOL;
