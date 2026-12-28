<?php
// fix352 — boot-time fetch resume.
// Usage: php bin/fetch-resume.php
// Run detached from docker-entrypoint.sh after migrations. A fresh
// container means every 'running' fetch job's worker died with the
// old container (deploy/restart), even if its heartbeat is still
// fresh — force-resume requeues those jobs (bounded attempts) and
// spawns a worker for the oldest queued job per workspace, so a
// fetch interrupted by a restart continues on its own instead of
// showing "fetch worker stopped — please try again". Queued jobs
// whose spawn was lost in the restart are respawned the same way.
// CLI only — never reachable from the web (bin/ is not under public/).
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(403); exit('CLI only'); }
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
require __DIR__ . '/../src/FeedWarmupService.php';
require __DIR__ . '/../src/InboxService.php';
require __DIR__ . '/../src/PoolService.php';
require __DIR__ . '/../src/FetchJobService.php';
FetchJobService::resumeAll(true);
