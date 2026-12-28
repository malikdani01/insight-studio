<?php
declare(strict_types=1);
// fix279: ek account ka parallel child worker. Parent
// (DailyHomeService::fetchBatch) FETCH_PARALLEL bachay spawn
// karta hai, deadline par atka child kill kar deta hai. Flock
// parent ke paas hai (bin/daily-home-fetch.php) — child lock
// nahi leta, warna parallel hi na ho. Daily halka mode env se
// aata hai (INSIGHT_DAILY_FETCH / INSIGHT_DAILY_APIFY).
if (PHP_SAPI !== 'cli') { http_response_code(403); exit('CLI only'); }
$wsId = (int)($argv[1] ?? 0);
$userId = (int)($argv[2] ?? 0);
$username = strtolower(trim((string)($argv[3] ?? '')));
if ($wsId <= 0 || $username === '') {
    fwrite(STDERR, "usage: php bin/daily-fetch-one.php <workspaceId> [userId] <username>\n");
    exit(1);
}
putenv('INSIGHT_DAILY_FETCH=1');
require __DIR__ . '/../config.php';
require __DIR__ . '/../src/Database.php';
require __DIR__ . '/../src/Helpers.php';
require __DIR__ . '/../src/Settings.php';
require __DIR__ . '/../src/ScrapeAnalytics.php';
require __DIR__ . '/../src/ApifyClient.php';
require __DIR__ . '/../src/TikWmClient.php';
require __DIR__ . '/../src/YtDlpDownload.php';
require __DIR__ . '/../src/ThumbnailStore.php';
require __DIR__ . '/../src/VideoDims.php';
require __DIR__ . '/../src/ProfileService.php';
require __DIR__ . '/../src/FeedService.php';
require __DIR__ . '/../src/FeedWarmupService.php';
require __DIR__ . '/../src/InboxService.php';
require __DIR__ . '/../src/PoolService.php';
require __DIR__ . '/../src/UserApiKeys.php'; // fix353
require __DIR__ . '/../src/FetchJobService.php';
require __DIR__ . '/../src/Audit.php';
set_time_limit(0);
try {
    if (FetchJobService::hasLiveJob($wsId, $username)) {
        error_log('fix279 daily-fetch-one @' . $username . ': live job hai, skip');
        exit(0);
    }
    $jobId = FetchJobService::create($wsId, $userId, $username,
        'https://www.tiktok.com/@' . $username, 'system'); // fix353
    FetchJobService::runJob($jobId);
    $job = FetchJobService::findAny($jobId);
    if (($job['status'] ?? '') === 'complete') {
        PoolService::generateCompletedJob($wsId, $jobId);
        error_log('fix279 daily-fetch-one @' . $username . ': complete');
        exit(0);
    }
    error_log('fix279 daily-fetch-one @' . $username . ': '
        . (string)($job['status'] ?? 'unknown'));
    exit(2);
} catch (Throwable $e) {
    error_log('fix279 daily-fetch-one @' . $username . ' failed: ' . $e->getMessage());
    exit(3);
}
