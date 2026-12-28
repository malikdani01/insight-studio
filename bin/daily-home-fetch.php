<?php
declare(strict_types=1);
// fix270 daily Home/Friends bundle worker (06:00-08:00 PKT).
// Spawned by DailyHomeService::maybeSpawn on keepalive/Home requests.
if (PHP_SAPI !== 'cli') { http_response_code(403); exit('CLI only'); }
$wsId = (int)($argv[1] ?? 0);
$userId = (int)($argv[2] ?? 0);
$force = in_array('--force', $argv ?? [], true);
$warm = in_array('--warm', $argv ?? [], true); // fix277
if ($wsId <= 0) { fwrite(STDERR, "usage: php bin/daily-home-fetch.php <workspaceId> [userId] [--force]\n"); exit(1); }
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
require __DIR__ . '/../src/DailyHomeService.php';
require __DIR__ . '/../src/Audit.php';
set_time_limit(0);
// One worker only: flock held for whole run.
// fix351: Dec28 daily spawn lock par exit hota raha (pre-06:00 warm
// worker lock liye hue tha) — status queued, tried 0, set replace
// nahi hua. Daily worker ab lock ke liye wait karta hai (warm khatam
// hotay hi chalega); warm worker pehle ki tarah foran exit kare taake
// daily ke peeche queue na lage.
$lock = fopen(APP_ROOT . '/storage/daily-home.lock', 'c');
if ($lock === false) { error_log('fix351 daily: lock file open failed'); exit(1); }
if (!flock($lock, LOCK_EX | LOCK_NB)) {
    if ($warm) {
        error_log('fix270 daily: another worker running, warm exit');
        exit(0);
    }
    $waitUntil = time() + DailyHomeService::LOCK_WAIT_SECONDS;
    $got = false;
    while (time() < $waitUntil) {
        sleep(5);
        DailyHomeService::markWorkerStarted($wsId, false); // heartbeat: zinda, lock wait
        if (flock($lock, LOCK_EX | LOCK_NB)) { $got = true; break; }
    }
    if (!$got) {
        error_log('fix351 daily: lock wait timeout, exit (respawn hoga)');
        exit(0);
    }
    error_log('fix351 daily: lock mila wait ke baad');
}
DailyHomeService::markWorkerStarted($wsId, $warm); // fix351 queued -> running foran
FetchJobService::sweepStale($wsId);
if ($warm) {
    $result = DailyHomeService::warmRun($wsId, $userId);
} else {
    // fix277: worker khud retry kare — keepalive spawn par hi
    // nirbhar nahi. fix279: 15s baad dobara, 6 rounds (tried
    // accounts dobara fetch nahi hotay, round sasta hai).
    $result = ['ok' => false];
    for ($round = 1; $round <= 6; $round++) {
        $result = DailyHomeService::run($wsId, $userId, $force);
        error_log('fix277 daily round ' . $round . ': ' . json_encode($result));
        if (!empty($result['ok'])) break;
        if (($result['reason'] ?? '') === 'outside_window') break;
        if ($round < 6) sleep(15);
    }
    // fix279: install hotay hi kal ke liye pool warm shuru — isi
    // lock ke andar, keepalive ka wait nahi. Warm fail ho to
    // install par koi asar nahi.
    if (!empty($result['ok'])) {
        try {
            $warmResult = DailyHomeService::warmRun($wsId, $userId);
            error_log('fix279 warm after install: ' . json_encode($warmResult));
        } catch (Throwable $e) {
            error_log('fix279 warm after install failed (ignored): ' . $e->getMessage());
        }
    }
}
error_log('fix270 daily result: ' . json_encode($result));
flock($lock, LOCK_UN);
fclose($lock);
