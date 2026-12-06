<?php
// Run SQLite migrations. Usage: php bin/migrate.php
declare(strict_types=1);
require __DIR__ . '/../config.php';
require __DIR__ . '/../src/Database.php';
// Step 8-thumb: Database::migrate() backfills small grid thumbnails
// for pre-existing covers (ThumbnailStore::makeSmallVariant) — the
// class must be loaded here; the boot entrypoint runs this file.
require __DIR__ . '/../src/ThumbnailStore.php';
Database::migrate();
echo "Migrations applied to " . DB_PATH . PHP_EOL;
