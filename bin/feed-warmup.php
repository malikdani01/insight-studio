<?php
// fix54 (2026-12-08) — background worker for the VIDEO warm-up.
// Usage: php bin/feed-warmup.php [workspaceId]
//   No arg = every workspace. Spawned detached by
//   FeedWarmupService::requestWarmup() from the boot entrypoint, the
//   fetch completion, a Home/Friends visit, and the Admin button.
//   Downloads today's feed videos (Home 15 + Friends 10) + the own
//   profile's 25 into storage/profile-videos/ SEQUENTIALLY — one
//   yt-dlp stream at a time, so the concurrent-download burst fix28
//   proved trips TikTok's challenge never happens. CLI only — never
//   reachable from the web (bin/ is not under public/).
//   A second worker for the same directory exits at once on the
//   lock — duplicate spawns are harmless. The lock lives in the
//   video directory (ephemeral, wiped on redeploy), so a stale lock
//   can never wedge the worker; flock releases on process exit.
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(403); exit('CLI only'); }
require __DIR__ . '/../config.php';
require __DIR__ . '/../src/Database.php';
require __DIR__ . '/../src/Helpers.php';
require __DIR__ . '/../src/Settings.php';
require __DIR__ . '/../src/ScrapeAnalytics.php';
require __DIR__ . '/../src/ApifyClient.php';
require __DIR__ . '/../src/TikWmClient.php';
require __DIR__ . '/../src/YtDlpDownload.php';
require __DIR__ . '/../src/ThumbnailStore.php';
require __DIR__ . '/../src/ProfileService.php';
require __DIR__ . '/../src/FeedService.php';
require __DIR__ . '/../src/InboxService.php';
require __DIR__ . '/../src/PoolService.php';
require __DIR__ . '/../src/UserApiKeys.php'; // fix353
require __DIR__ . '/../src/FetchJobService.php';
require __DIR__ . '/../src/FeedWarmupService.php';
// (Backup.php is already loaded by config.php — never require it again
// here; a duplicate require is a fatal "class already in use".)
set_time_limit(0);
$wsArg = (int)($argv[1] ?? 0);
$wsIds = [];
if ($wsArg > 0) {
    $wsIds = [$wsArg];
} else {
    $wsIds = Database::pdo()->query('SELECT id FROM workspaces ORDER BY id ASC')->fetchAll(PDO::FETCH_COLUMN) ?: [];
}
$dir = FeedWarmupService::videoDir();
if (!is_dir($dir)) mkdir($dir, 0770, true);
// Single-worker guard for this directory (see header).
$lockFp = fopen($dir . '/.feed-warmup.lock', 'c');
if ($lockFp === false || !flock($lockFp, LOCK_EX | LOCK_NB)) {
    if ($lockFp !== false) fclose($lockFp);
    error_log('Insight Studio feed warm-up: another warm-up is already running — exiting.');
    exit(0);
}
foreach ($wsIds as $wsId) {
    $wsId = (int)$wsId;
    if ($wsId <= 0) continue;
    error_log('Insight Studio feed warm-up: workspace ' . $wsId . ' — starting');
    // fix239: deploy/boot par pehle Home/Friends/Inbox ready content
    // heal karo (canonical inherit / historical set / missing pool
    // auto-fetch queue), phir videos warm karo.
    FeedService::ensureAlwaysReady($wsId);
    $res = FeedWarmupService::runWarmup($wsId);
    error_log('Insight Studio feed warm-up: workspace ' . $wsId . ' — '
        . (int)($res['done'] ?? 0) . '/' . (int)($res['total'] ?? 0) . ' ready, '
        . (int)($res['failed'] ?? 0) . ' failed, ' . (int)($res['skipped'] ?? 0) . ' skipped'
        . (!empty($res['error']) ? ' (' . (string)$res['error'] . ')' : ''));
}
if ($lockFp !== false) { flock($lockFp, LOCK_UN); fclose($lockFp); }
error_log('Insight Studio feed warm-up: done');
