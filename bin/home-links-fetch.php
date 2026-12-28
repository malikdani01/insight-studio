<?php
// fix251 (2026-12-16) — background worker for the Admin
// "10 video links" Home setup.
// Usage: php bin/home-links-fetch.php <runId>
// Spawned detached by HomeLinksService::spawnWorker() from Admin ->
// Feed & Pool. Runs the run's links SEQUENTIALLY in this one
// process (fetch -> cover/avatar/music cover -> video download ->
// profile store), then replaces the Home/Friends weekly set with
// the fetched videos. CLI only — never reachable from the web
// (bin/ is not under public/).
//
// Require list note (fix64/fix250 lesson): config.php has NO
// autoloader and no src file requires another — EVERY class the run
// touches must be required here, warna class-not-found par run
// mar jata hai aur Home khaali rehta hai. HomeLinksService chhoota
// hai: TikWmClient, ApifyClient (+ScrapeAnalytics), ThumbnailStore,
// YtDlpDownload, VideoDims, ProfileService, FeedService,
// FeedWarmupService, PoolService, FetchJobService, InboxService
// (createFromReview), Backup (config.php se loaded).
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(403); exit('CLI only'); }
$runId = (int)($argv[1] ?? 0);
if ($runId <= 0) { fwrite(STDERR, "usage: php bin/home-links-fetch.php <runId>\n"); exit(1); }
require __DIR__ . '/../config.php';
require __DIR__ . '/../src/Database.php';
require __DIR__ . '/../src/Helpers.php';
require __DIR__ . '/../src/Settings.php';
require __DIR__ . '/../src/ScrapeAnalytics.php';
require __DIR__ . '/../src/ApifyClient.php';
require __DIR__ . '/../src/TikWmClient.php';
require __DIR__ . '/../src/YtDlpDownload.php';
require __DIR__ . '/../src/VideoDims.php';
require __DIR__ . '/../src/ThumbnailStore.php';
require __DIR__ . '/../src/ProfileService.php';
require __DIR__ . '/../src/FeedService.php';
require __DIR__ . '/../src/FeedWarmupService.php';
require __DIR__ . '/../src/InboxService.php';
require __DIR__ . '/../src/PoolService.php';
require __DIR__ . '/../src/UserApiKeys.php'; // fix353
require __DIR__ . '/../src/FetchJobService.php';
require __DIR__ . '/../src/HomeLinksService.php';
set_time_limit(0);
Database::migrate();
HomeLinksService::run($runId);
