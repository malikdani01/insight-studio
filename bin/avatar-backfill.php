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
// fix50 (2026-12-08) — a deploy restores the DB from the latest
// backup snapshot; a 0-stored run writes no profiles, so no backup
// was requested and the run row was LOST on the next deploy (deploy
// #38's run card was gone before the deploy #39 click). Request a
// backup when a run finishes so the run row survives deploys.
// Best effort: requestBackup() is a no-op when backups are not
// configured, and it never throws.
Backup::requestBackup();
echo 'Insight Studio avatar backfill: workspace ' . $wsId . ' — done: '
    . $counts['stored'] . ' stored, ' . $counts['no_avatar'] . ' with no avatar available, '
    . $counts['failed'] . ' failed' . PHP_EOL;
