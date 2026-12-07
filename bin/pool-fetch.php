<?php
// fix36 (2026-12-08) — background worker for the POOL fetch.
// Usage: php bin/pool-fetch.php <workspaceId>
// Spawned detached by FetchJobService::spawnPoolWorker() from the
// Admin feed page ("Fetch missing pool accounts"). Runs every QUEUED
// fetch job for the workspace SEQUENTIALLY in this one process — one
// yt-dlp stream at a time, so the concurrent-download burst fix28
// proved trips TikTok's challenge never happens. CLI only — never
// reachable from the web (bin/ is not under public/).
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(403); exit('CLI only'); }
$wsId = (int)($argv[1] ?? 0);
if ($wsId <= 0) { fwrite(STDERR, "usage: php bin/pool-fetch.php <workspaceId>\n"); exit(1); }
require __DIR__ . '/../config.php';
require __DIR__ . '/../src/Database.php';
require __DIR__ . '/../src/Helpers.php';
require __DIR__ . '/../src/Settings.php';
require __DIR__ . '/../src/ApifyClient.php';
require __DIR__ . '/../src/TikWmClient.php';
require __DIR__ . '/../src/YtDlpDownload.php';
require __DIR__ . '/../src/ThumbnailStore.php';
require __DIR__ . '/../src/ProfileService.php';
require __DIR__ . '/../src/FeedService.php';
require __DIR__ . '/../src/InboxService.php';
require __DIR__ . '/../src/PoolService.php';
require __DIR__ . '/../src/FetchJobService.php';
set_time_limit(0);
foreach (FetchJobService::queuedJobs($wsId) as $job) {
    FetchJobService::runJob((int)$job['id']);
}
