<?php
// fix36 (2026-12-08) — background worker for ONE profile fetch job.
// Usage: php bin/fetch-worker.php <jobId>
// Spawned detached by FetchJobService::spawnWorker() when the user
// submits the profile fetch form; the UI polls the job status while
// this runs (4–10 min for a full 25-video fetch). CLI only — never
// reachable from the web (bin/ is not under public/).
// The job id is the only input; the worker claims the job atomically
// (queued -> running), so a duplicate spawn is a harmless no-op.
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(403); exit('CLI only'); }
$jobId = (int)($argv[1] ?? 0);
if ($jobId <= 0) { fwrite(STDERR, "usage: php bin/fetch-worker.php <jobId>\n"); exit(1); }
require __DIR__ . '/../config.php';
require __DIR__ . '/../src/Database.php';
require __DIR__ . '/../src/Helpers.php';
require __DIR__ . '/../src/Settings.php';
require __DIR__ . '/../src/UserApiKeys.php'; // fix341
require __DIR__ . '/../src/ScrapeAnalytics.php';
require __DIR__ . '/../src/ApifyClient.php';
require __DIR__ . '/../src/TikWmClient.php';
require __DIR__ . '/../src/YtDlpDownload.php';
require __DIR__ . '/../src/VideoDims.php';
require __DIR__ . '/../src/ThumbnailStore.php';
require __DIR__ . '/../src/ProfileService.php';
require __DIR__ . '/../src/FeedService.php';
// fix64 — FeedWarmupService MUST be loaded here: runJob() calls
// FeedWarmupService::requestWarmup() after complete(), and this file
// is the ONLY bootstrap the detached worker has (config.php has no
// autoloader and no src file requires another). Without this line the
// call throws Error: Class "FeedWarmupService" not found AFTER the
// top 10 videos downloaded, the catch records generic worker_error, fail()
// flips the completed job to failed, and the UI shows the generic
// banner — exactly live job 39 (2026-12-09, 23/25 observed, done=25
// in the row). fix54 added the call; this require was never added.
require __DIR__ . '/../src/FeedWarmupService.php';
require __DIR__ . '/../src/InboxService.php';
require __DIR__ . '/../src/PoolService.php';
require __DIR__ . '/../src/FetchJobService.php';
FetchJobService::runJob($jobId);
