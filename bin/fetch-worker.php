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
require __DIR__ . '/../src/ApifyClient.php';
require __DIR__ . '/../src/TikWmClient.php';
require __DIR__ . '/../src/YtDlpDownload.php';
require __DIR__ . '/../src/VideoDims.php';
require __DIR__ . '/../src/ThumbnailStore.php';
require __DIR__ . '/../src/ProfileService.php';
require __DIR__ . '/../src/FeedService.php';
require __DIR__ . '/../src/InboxService.php';
require __DIR__ . '/../src/PoolService.php';
require __DIR__ . '/../src/FetchJobService.php';
FetchJobService::runJob($jobId);
