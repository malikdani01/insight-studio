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
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(403); exit('CLI only'); }
$wsId = (int)($argv[1] ?? 0);
if ($wsId <= 0) { fwrite(STDERR, "usage: php bin/avatar-backfill.php <workspaceId>\n"); exit(1); }
require __DIR__ . '/../config.php';
require __DIR__ . '/../src/Database.php';
require __DIR__ . '/../src/Helpers.php';
require __DIR__ . '/../src/Settings.php';
require __DIR__ . '/../src/TikWmClient.php';
require __DIR__ . '/../src/ThumbnailStore.php';
require __DIR__ . '/../src/ProfileService.php';
require __DIR__ . '/../src/FeedService.php';
set_time_limit(0);
$missing = ProfileService::missingAvatarProfiles($wsId);
echo 'Insight Studio avatar backfill: workspace ' . $wsId . ' — ' . count($missing) . ' profile(s) missing a local avatar' . PHP_EOL;
$counts = ['stored' => 0, 'no_avatar' => 0, 'failed' => 0];
foreach (ProfileService::backfillMissingAvatars($wsId) as $r) {
    $status = (string)($r['status'] ?? 'failed');
    if (isset($counts[$status])) $counts[$status]++;
    echo 'Insight Studio avatar backfill: @' . (string)($r['username'] ?? '') . ' (profile ' . (int)($r['profile_id'] ?? 0) . ') — ' . $status . ': ' . (string)($r['detail'] ?? '') . PHP_EOL;
}
echo 'Insight Studio avatar backfill: workspace ' . $wsId . ' — done: '
    . $counts['stored'] . ' stored, ' . $counts['no_avatar'] . ' with no avatar available, '
    . $counts['failed'] . ' failed' . PHP_EOL;
