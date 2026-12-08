<?php
declare(strict_types=1);
// fix53 (2026-12-08) — one-time backfill of video_width/video_height
// for video rows fetched before fix53 (they carry no dimensions, so
// the feed sizes them from the cover — the bug). Sources, in order:
//   (1) ffprobe on the stored local file (when it is on disk — fast,
//       authoritative; after fix54's warm-up most feed videos are);
//   (2) yt-dlp probe of the video_url (single URL, 35s timeout, best
//       effort — TikTok throttles datacentre IPs, so a failure just
//       skips the video; never fatal, never blocking);
//   (3) cover-file dims for PHOTO posts only (the cover IS the photo).
// Resumable/idempotent: rows that already carry dims are skipped, so
// re-running is safe. Writes are batched per profile (one UPDATE per
// profile) and a backup is requested once at the end by the CLI.
// The CLI (bin/video-dims-backfill.php) scopes the run with
// --profile-id / --username / --limit so the feed's 25 can go first.
final class VideoDimsBackfill {
    /** Test seam: when set, yt-dlp probes run through this runner instead of exec. */
    public static $probeRunner = null;

    /** @return array{int,int}|null [width, height] of the first video stream. */
    public static function probeFileDims(string $absPath): ?array {
        return VideoDims::probeFile($absPath);
    }

    /**
     * Probe one TikTok URL for its video dimensions via yt-dlp.
     * Returns [w, h], or null when the probe fails / the post has no
     * video stream (photo posts report NA/NA). Never throws.
     */
    public static function probeUrlDims(string $url, ?callable $runner = null): ?array {
        if (!YtDlpDownload::isTikTokUrl($url)) return null;
        $bin = YtDlpDownload::binaryPath();
        if ($runner === null && !is_executable($bin)) return null;
        $cmd = 'timeout 35 ' . escapeshellarg($bin) . ' --no-warnings --print "%(width)s|%(height)s" ' . escapeshellarg($url);
        try {
            [$code, $out] = ($runner ?? self::$probeRunner ?? self::defaultRunner(...))($cmd);
        } catch (Throwable) {
            return null;
        }
        if ($code !== 0) return null;
        $line = trim((string)($out ?? ''));
        if (!preg_match('/^(\d+)\|(\d+)$/', $line, $m)) return null;
        $w = (int)$m[1];
        $h = (int)$m[2];
        if ($w < 1 || $h < 1 || $w > 8192 || $h > 8192) return null;
        return [$w, $h];
    }

    private static function defaultRunner(string $cmd): array {
        try {
            $out = [];
            $code = 0;
            exec($cmd . ' 2>&1', $out, $code);
            return [$code, implode("\n", $out)];
        } catch (Throwable) {
            return [127, 'exec unavailable'];
        }
    }

    /**
     * Fill missing dims for one workspace. $filter: ['profile_id' => int]
     * or ['username' => string] to scope the run; ['limit' => int] caps
     * the videos attempted. $onProgress is called per attempted video
     * with ['profile_id','username','index','video_id','status','detail']
     * where status is one of: ffprobe | ytdlp | photo-cover | skipped |
     * failed. Returns ['attempted','filled','skipped','failed'].
     */
    public static function run(int $wsId, array $filter = [], ?callable $onProgress = null): array {
        $counts = ['attempted' => 0, 'filled' => 0, 'skipped' => 0, 'failed' => 0];
        $limit = (int)($filter['limit'] ?? 0);
        $profiles = FeedService::allProfiles($wsId);
        foreach ($profiles as $p) {
            if ($limit > 0 && $counts['attempted'] >= $limit) break;
            $pid = (int)$p['id'];
            if (!empty($filter['profile_id']) && $pid !== (int)$filter['profile_id']) continue;
            if (!empty($filter['username']) && strcasecmp((string)($p['username'] ?? ''), (string)$filter['username']) !== 0) continue;
            $videos = is_array($p['videos'] ?? null) ? $p['videos'] : [];
            $changed = false;
            foreach ($videos as $i => &$v) {
                if ($limit > 0 && $counts['attempted'] >= $limit) break;
                if (!is_array($v)) continue;
                if ((int)($v['video_width'] ?? 0) > 0 && (int)($v['video_height'] ?? 0) > 0) {
                    $counts['skipped']++;
                    continue;
                }
                $counts['attempted']++;
                $dims = null;
                $status = 'failed';
                $detail = '';
                // (1) ffprobe on the stored file, when it is on disk.
                $local = (string)($v['local_path'] ?? '');
                if ($local !== '' && str_starts_with($local, '/storage/profile-videos/')) {
                    $fname = substr($local, strlen('/storage/profile-videos/'));
                    $full = APP_ROOT . '/storage/profile-videos/' . $fname;
                    if (preg_match('#^[A-Za-z0-9._-]+$#', $fname) && is_file($full)) {
                        $dims = self::probeFileDims($full);
                        if ($dims !== null) { $status = 'ffprobe'; $detail = $dims[0] . 'x' . $dims[1]; }
                    }
                }
                // (2) yt-dlp probe of the TikTok URL (best effort).
                if ($dims === null) {
                    $url = (string)($v['video_url'] ?? '');
                    if ($url === '' && ($v['video_id'] ?? '') !== '') {
                        $url = 'https://www.tiktok.com/@' . (string)($p['username'] ?? '') . '/video/' . (string)$v['video_id'];
                    }
                    if ($url !== '') {
                        $dims = self::probeUrlDims($url);
                        if ($dims !== null) { $status = 'ytdlp'; $detail = $dims[0] . 'x' . $dims[1]; }
                    }
                }
                // (3) photo posts: the cover IS the photo.
                if ($dims === null && !empty($v['is_photo']) && ($v['cover_path'] ?? '') !== '') {
                    [$cw, $ch] = thumb_dims((string)$v['cover_path']);
                    if ($cw && $ch) { $dims = [$cw, $ch]; $status = 'photo-cover'; $detail = $cw . 'x' . $ch; }
                }
                if ($dims !== null) {
                    $v['video_width'] = $dims[0];
                    $v['video_height'] = $dims[1];
                    $changed = true;
                    $counts['filled']++;
                } else {
                    $counts['failed']++;
                    $detail = $detail !== '' ? $detail : 'no dimensions from file, yt-dlp, or cover';
                }
                if ($onProgress !== null) {
                    $onProgress([
                        'profile_id' => $pid,
                        'username' => (string)($p['username'] ?? ''),
                        'index' => (int)$i,
                        'video_id' => (string)($v['video_id'] ?? ''),
                        'status' => $status,
                        'detail' => $detail,
                    ]);
                }
            }
            unset($v);
            if ($changed) {
                Database::pdo()->prepare('UPDATE profiles SET videos=? WHERE id=? AND workspace_id=?')
                    ->execute([json_encode($videos), $pid, $wsId]);
            }
        }
        if ($counts['filled'] > 0) Backup::requestBackup();
        return $counts;
    }
}
