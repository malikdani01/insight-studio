<?php
// fix44 (2026-12-08) — background worker for the AVATAR backfill.
// Usage: php bin/avatar-backfill.php <workspaceId>
// Spawned detached by FetchJobService::spawnAvatarBackfillWorker()
// from the Admin feed page ("Backfill missing avatars"). Downloads
// each fetched profile's avatar photo that has no usable LOCAL file
// (ProfileService::backfillMissingAvatars) — one at a time, so
// TikTok never sees a burst — and stores it under storage/uploads/
// (the backed-up area), so the feed rail serves a durable local
// file instead of the expiring remote URL. Idempotent: profiles
// with a valid local avatar are skipped, so re-running is safe.
// CLI only — never reachable from the web (bin/ is not under
// public/). Every result is echoed (the spawn redirects stdout +
// stderr to storage/avatar-backfill.log) so a run leaves a trail.
// fix48 (2026-12-08): the run is ALSO recorded in the DB
// (avatar_backfill_runs + avatar_backfill_results) — Admin → Feed
// renders the latest run from there, because the log file is not
// web-readable and fix44's invisible run cost 20 minutes to notice.
// The worker claims the run FIRST: a second worker (double click)
// sees the fresh running row and exits instead of processing the
// same profiles twice.
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(403); exit('CLI only'); }
$wsId = (int)($argv[1] ?? 0);
if ($wsId <= 0) { fwrite(STDERR, "usage: php bin/avatar-backfill.php <workspaceId>\n"); exit(1); }
require __DIR__ . '/../config.php';
require __DIR__ . '/../src/Database.php';
require __DIR__ . '/../src/Helpers.php';
require __DIR__ . '/../src/Settings.php';
require __DIR__ . '/../src/ScrapeAnalytics.php';
require __DIR__ . '/../src/ApifyClient.php';
require __DIR__ . '/../src/TikWmClient.php';
require __DIR__ . '/../src/ThumbnailStore.php';
require __DIR__ . '/../src/YtDlpDownload.php';
require __DIR__ . '/../src/ProfileService.php';
require __DIR__ . '/../src/FeedService.php';
// NOTE: src/Backup.php is NOT required here — config.php already
// requires it (line 43), and a second plain require fatals with
// "Cannot declare class Backup" (caught by the fix50 web E2E: the
// worker died before processing a single profile).
set_time_limit(0);
$missing = ProfileService::missingAvatarProfiles($wsId);
echo 'Insight Studio avatar backfill: workspace ' . $wsId . ' — ' . count($missing) . ' profile(s) missing a local avatar' . PHP_EOL;
$runId = ProfileService::startAvatarBackfillRun($wsId, count($missing));
if ($runId === null) {
    $running = ProfileService::runningAvatarBackfillRun($wsId);
    echo 'Insight Studio avatar backfill: a run is already in progress'
        . ($running !== null ? ' since ' . (string)($running['started_at'] ?? '') : '')
        . ' — exiting without doing anything.' . PHP_EOL;
    exit(0);
}
$counts = ['stored' => 0, 'no_avatar' => 0, 'failed' => 0];
$error = '';
try {
    ProfileService::backfillMissingAvatars($wsId, null, null, function (array $r) use ($runId, &$counts): void {
        $status = (string)($r['status'] ?? 'failed');
        if (isset($counts[$status])) $counts[$status]++;
        ProfileService::recordAvatarBackfillResult($runId, $r);
        echo 'Insight Studio avatar backfill: @' . (string)($r['username'] ?? '') . ' (profile ' . (int)($r['profile_id'] ?? 0) . ') — ' . $status . ': ' . (string)($r['detail'] ?? '') . PHP_EOL;
    });
} catch (Throwable $e) {
    $error = 'worker error: ' . $e->getMessage();
    echo 'Insight Studio avatar backfill: ' . $error . PHP_EOL;
}
ProfileService::finishAvatarBackfillRun($runId, $error);
// fix52 (2026-12-08) — run the backup SYNCHRONOUSLY here, instead
// of fix50's fire-and-forget Backup::requestBackup(). The spawn
// returns immediately and the spawned backup runs (or silently
// dies) after this worker exits — and TWO consecutive run rows
// were lost on deploys (#38's run before the #39 click, #39's run
// before #40): each deploy restored a snapshot that predated the
// run, so the spawned backup never got the run row pushed in time
// (or never ran at all — the spawn is unverifiable, and the
// failure leaves no trace). The run is already marked finished in
// the DB above, so a synchronous backup costs nothing
// user-visible — this worker is detached; it simply stays alive
// for the backup's duration — and it guarantees the snapshot is
// taken with the finished run row in it before the worker exits.
// runBackup() never throws and returns ['ok','message']; the
// result is echoed to the worker log, so the next failure is
// VISIBLE instead of silent. Best-effort: a backup failure never
// changes the run's recorded outcome (finishAvatarBackfillRun
// already ran) — the echo is only a trail.
$bk = Backup::runBackup();
echo 'Insight Studio avatar backfill: backup after run: ' . ($bk['ok'] ? 'OK' : 'FAIL')
    . ' — ' . (string)($bk['message'] ?? '') . PHP_EOL;
echo 'Insight Studio avatar backfill: workspace ' . $wsId . ' — done: '
    . $counts['stored'] . ' stored, ' . $counts['no_avatar'] . ' with no avatar available, '
    . $counts['failed'] . ' failed' . PHP_EOL;
