<?php
// fix53 (2026-12-08) — one-time backfill of video_width/video_height
// for video rows fetched before fix53 (see src/VideoDimsBackfill.php).
// Usage:
//   php bin/video-dims-backfill.php <workspaceId> [--profile-id=N] [--username=name] [--limit=N] [--dry-run]
// CLI only — never reachable from the web (bin/ is not under public/).
// Every result is echoed so a run leaves a trail. Idempotent: rows
// that already carry dims are skipped. The run finishes with a
// SYNCHRONOUS backup (fix52 pattern) so the filled dims survive the
// next deploy — a fire-and-forget backup could be lost to a restart
// before it runs, exactly as fix50's avatar rows were.
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(403); exit('CLI only'); }
$wsId = (int)($argv[1] ?? 0);
if ($wsId <= 0) {
    fwrite(STDERR, "usage: php bin/video-dims-backfill.php <workspaceId> [--profile-id=N] [--username=name] [--limit=N] [--dry-run]\n");
    exit(1);
}
$filter = [];
$dryRun = false;
foreach (array_slice($argv, 2) as $a) {
    if (preg_match('/^--profile-id=(\d+)$/', $a, $m)) $filter['profile_id'] = (int)$m[1];
    elseif (preg_match('/^--username=(.+)$/', $a, $m)) $filter['username'] = $m[1];
    elseif (preg_match('/^--limit=(\d+)$/', $a, $m)) $filter['limit'] = (int)$m[1];
    elseif ($a === '--dry-run') $dryRun = true;
}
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
require __DIR__ . '/../src/VideoDimsBackfill.php';
// NOTE: src/Backup.php is NOT required here — config.php already
// requires it (line 43), and a second plain require fatals with
// "Cannot declare class Backup" (fix50 web E2E).
set_time_limit(0);
if ($dryRun) {
    // Report what is missing without probing or writing: count the
    // videos without dims (scoped by the same filter).
    $missing = 0;
    $total = 0;
    foreach (FeedService::allProfiles($wsId) as $p) {
        if (!empty($filter['profile_id']) && (int)$p['id'] !== (int)$filter['profile_id']) continue;
        if (!empty($filter['username']) && strcasecmp((string)($p['username'] ?? ''), (string)$filter['username']) !== 0) continue;
        foreach ((is_array($p['videos'] ?? null) ? $p['videos'] : []) as $v) {
            if (!is_array($v)) continue;
            $total++;
            if ((int)($v['video_width'] ?? 0) <= 0 || (int)($v['video_height'] ?? 0) <= 0) $missing++;
        }
    }
    echo 'Insight Studio video-dims backfill (dry run): workspace ' . $wsId . ' — ' . $missing . ' of ' . $total . ' videos lack dimensions' . PHP_EOL;
    exit(0);
}
echo 'Insight Studio video-dims backfill: workspace ' . $wsId
    . (!empty($filter['profile_id']) ? ' profile ' . (int)$filter['profile_id'] : '')
    . (!empty($filter['username']) ? ' @' . (string)$filter['username'] : '')
    . (!empty($filter['limit']) ? ' limit ' . (int)$filter['limit'] : '') . PHP_EOL;
$counts = VideoDimsBackfill::run($wsId, $filter, function (array $r): void {
    echo 'Insight Studio video-dims backfill: @' . (string)($r['username'] ?? '') . ' (profile ' . (int)($r['profile_id'] ?? 0) . ', video ' . (int)($r['index'] ?? 0) . ') — ' . (string)($r['status'] ?? '') . ': ' . (string)($r['detail'] ?? '') . PHP_EOL;
});
echo 'Insight Studio video-dims backfill: workspace ' . $wsId . ' — done: '
    . $counts['attempted'] . ' attempted, ' . $counts['filled'] . ' filled, '
    . $counts['skipped'] . ' already had dims, ' . $counts['failed'] . ' failed' . PHP_EOL;
if ($counts['filled'] > 0) {
    $bk = Backup::runBackup();
    echo 'Insight Studio video-dims backfill: backup after run: ' . ($bk['ok'] ? 'OK' : 'FAIL')
        . ' — ' . (string)($bk['message'] ?? '') . PHP_EOL;
}
