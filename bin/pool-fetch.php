<?php
// fix36 (2026-12-08) — background worker for the POOL fetch.
// Usage: php bin/pool-fetch.php <workspaceId>
// Spawned detached by FetchJobService::spawnPoolWorker() from the
// Admin feed page ("Fetch missing pool accounts"). Runs every QUEUED
// fetch job for the workspace SEQUENTIALLY in this one process — one
// yt-dlp stream at a time, so the concurrent-download burst fix28
// proved trips TikTok's challenge never happens. CLI only — never
// reachable from the web (bin/ is not under public/).
//
// fix38 (2026-12-08) — the queue's two death modes, fixed here:
//   (1) NO AUTO-GENERATE: fix36 left each completed job's review
//       sitting on the job row until a human clicked Generate — 28
//       times. The live 28-job pool fetch (started 04:34 PKT) ran
//       and produced ZERO pool profiles for exactly this reason, so
//       Home/Friends kept serving the stale backfill. Every completed
//       job now auto-generates its profile at once (PoolService::
//       generateCompletedJob — same post-steps as the Generate route:
//       createFromReview + invalidateToday + Audit log + delete the
//       consumed job). A failed auto-generate leaves the job complete
//       with its review intact, so a human can still Generate it.
//   (2) ONE-SHOT, NO RESUME: the worker took one snapshot of the
//       queue and died with it — a container restart/sleep left the
//       remaining jobs 'queued' forever and the in-flight job
//       'running' with a stale heartbeat, and nothing ever re-ran
//       them. The worker now sweeps stale 'running' jobs to failed
//       at start (so the next "Fetch missing" click re-queues those
//       accounts — enqueueMissingFetches skips live jobs, so the
//       re-click never duplicates), and every step is logged to
//       storage/fetch-jobs.log so a dead worker leaves a trail.
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(403); exit('CLI only'); }
$wsId = (int)($argv[1] ?? 0);
if ($wsId <= 0) { fwrite(STDERR, "usage: php bin/pool-fetch.php <workspaceId>\n"); exit(1); }
require __DIR__ . '/../config.php';
require __DIR__ . '/../src/Database.php';
require __DIR__ . '/../src/Helpers.php';
require __DIR__ . '/../src/Settings.php';
require __DIR__ . '/../src/UserApiKeys.php'; // fix341
require __DIR__ . '/../src/ScrapeAnalytics.php';
require __DIR__ . '/../src/ApifyClient.php';
require __DIR__ . '/../src/TikWmClient.php';
require __DIR__ . '/../src/YtDlpDownload.php';
require __DIR__ . '/../src/ThumbnailStore.php';
// fix250 ROOT: runJob download success par VideoDims::probeFile()
// bulata hai - ye require missing thi, is liye har pool job jiska
// top video download ho jata tha class-not-found par FAILED ho
// jata tha, auto-generate kabhi nahi hota tha, pool profiles zero
// aur Home/Friends hamesha khaali. fetch-worker.php mein ye line
// pehle se thi (own profile fetch is liye theek chalta tha).
require __DIR__ . '/../src/VideoDims.php';
require __DIR__ . '/../src/ProfileService.php';
require __DIR__ . '/../src/FeedService.php';
// fix64 — same missing require as bin/fetch-worker.php: pool jobs run
// through runJob() too, which calls FeedWarmupService::requestWarmup()
// after complete() — without this line every pool job would flip to
// generic worker_error after downloading the top 10 videos (see
// fetch-worker.php).
require __DIR__ . '/../src/FeedWarmupService.php';
require __DIR__ . '/../src/InboxService.php';
require __DIR__ . '/../src/PoolService.php';
require __DIR__ . '/../src/FetchJobService.php';
require __DIR__ . '/../src/Audit.php';
set_time_limit(0);
// fix38: a dead previous worker's 'running' job (stale heartbeat)
// must not block the re-queue — sweep it to failed first.
FetchJobService::sweepStale($wsId);
// fix249: queue drain loop — worker chalte hue rotation se naye
// jobs queue hon to woh bhi isi run mein hon, agle spawn ka wait
// nahi. Bounded rounds taake worker hamesha ke liye na phanse.
for ($round = 0; $round < 6; $round++) {
$jobs = FetchJobService::queuedJobs($wsId);
error_log('Insight Studio pool fetch: workspace ' . $wsId . ' — ' . count($jobs) . ' queued job(s)');
if ($jobs === []) break;
foreach ($jobs as $job) {
    $id = (int)$job['id'];
    $username = (string)($job['username'] ?? '');
    FetchJobService::runJob($id);
    $done = FetchJobService::findAny($id);
    $status = (string)($done['status'] ?? '?');
    error_log('Insight Studio pool fetch: job ' . $id . ' @' . $username . ' — ' . $status);
    if ($status !== 'complete') continue;
    // fix38: auto-generate the completed pool job (see header).
    $pid = PoolService::generateCompletedJob($wsId, $id);
    if ($pid !== null) {
        error_log('Insight Studio pool fetch: @' . $username . ' auto-generated as profile ' . $pid);
        // fix250: har generated pool profile ke foran baad Home set
        // top-up/heal - videos 1,2,3... karke Home/Friends par
        // aati jayen, saari 10 complete honay tak khaali na rahe.
        // Spawn disabled: yahi worker queue drain kar raha hai.
        FeedService::$readySpawnDisabled = true;
        FeedService::ensureAlwaysReady($wsId);
    } else {
        error_log('Insight Studio pool fetch: @' . $username . ' auto-generate SKIPPED (job left complete — Generate it by hand)');
    }
}
// fix249: har round ke baad Home/Friends ready heal (set top-up +
// missing rotation queue) taake 10 videos jald se jald load hon.
// Spawn disabled: yahi worker queue drain kar raha hai, doosra
// worker concurrent downloads se OOM karega.
FeedService::$readySpawnDisabled = true;
FeedService::ensureAlwaysReady($wsId);
}
error_log('Insight Studio pool fetch: workspace ' . $wsId . ' — done');
