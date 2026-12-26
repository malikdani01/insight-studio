<?php
declare(strict_types=1);
// Free TikTok video download via yt-dlp (user-approved 2026-12-04):
// Apify returns the metadata + an expiring CDN playUrl, but TikTok's
// CDN refuses every server-side download of that URL (HTTP 403) and
// the browser hotlink fails too — so no playable video anywhere.
// yt-dlp resolves the TikTok link itself and downloads the real MP4
// (proven locally on the loop link ZN8xMtU87: H.264 576x1024, 2.9 MB,
// ~6s — the format selector prefers H.264 first, see the command
// below, because TikTok's "best" HEVC stream does not decode in
// Chromium/Linux browsers and the player would show a frozen still).
// binary lives in the Docker image (/usr/local/bin/yt-dlp, pinned
// 2026.11.23 with a SHA-256 check) so it survives container restarts.
// If the binary is missing or the run fails, this returns null and
// the caller falls through to the CDN attempts, then the hotlink,
// then thumbnail-only — the fetch NEVER crashes because of yt-dlp.
// Only TikTok share/page hosts are ever passed to the binary (the URL
// is escapeshellarg'd), and nothing but the host is ever logged.
final class YtDlpDownload {
    public const MAX_BYTES = 25 * 1024 * 1024; // same cap as MediaDownload
    // fix34 (2026-12-08): TIMEOUT_S 60 -> 90. Evidence, not a blind
    // raise: live probe profile 4 idx 3 (video 7716592116574522646,
    // @fanny.ooz8, 925,985 bytes, 14.67 s, H.264 576x1024) timed out
    // at 60 s (exit 124) on Render, yet the SAME video downloads
    // from the VM in 43.7 s on a stalled first run (only 2.2 s CPU —
    // ~41 s network wait on the page-fetch phase, TikTok-side
    // tarpit) and 5.1 s on retry. It is an intermittent stall, not a
    // large/slow video and not a hard challenge — the retries are
    // what make the stalled run succeed, so the flags stay
    // (--socket-timeout 15, --retries 2). Render is ~1.5-2x slower
    // than the VM, so the stalled run needs 65-87 s there; 90 matches
    // the JS feed-activation abort (90 s) and the server
    // set_time_limit(180) already allows it. Prewarm/background
    // aborts stay 60 s (background; activation covers the user-visible
    // path) and the server-side retry stays fast-failure-only (<15 s).
    public const TIMEOUT_S = 90;
    private const DEFAULT_BINARY = '/usr/local/bin/yt-dlp';
    private const ALLOWED_HOSTS = ['vm.tiktok.com', 'www.tiktok.com', 'm.tiktok.com', 'tiktok.com'];

    public static function binaryPath(?string $override = null): string {
        if ($override !== null && $override !== '') return $override;
        $env = getenv('YT_DLP_PATH');
        if (is_string($env) && $env !== '') return $env;
        if (defined('YT_DLP_PATH') && YT_DLP_PATH !== '') return (string)YT_DLP_PATH;
        return self::DEFAULT_BINARY;
    }

    // Exact-host allow-list (never a suffix match — vm.tiktok.com.evil.com
    // or a userinfo trick like vm.tiktok.com@evil.com must not pass).
    public static function isTikTokUrl(string $url): bool {
        if (!filter_var($url, FILTER_VALIDATE_URL)) return false;
        $scheme = strtolower((string)parse_url($url, PHP_URL_SCHEME));
        if ($scheme !== 'http' && $scheme !== 'https') return false;
        $host = strtolower((string)(parse_url($url, PHP_URL_HOST) ?? ''));
        return in_array($host, self::ALLOWED_HOSTS, true);
    }

    /**
     * Download the TikTok video at $url into storage/uploads/ (or $dir
     * for tests) as video_<boardId>_<hex>.<ext>. $runner is the test
     * seam: fn(string $cmd): [exitCode, combinedOutput] — the real
     * binary / network is never touched when a runner is injected.
     * Returns the stored path or null on ANY failure. Never throws.
     */
    public static function download(string $url, int $boardId, ?string $dir = null, int $maxBytes = self::MAX_BYTES, ?callable $runner = null, ?string $binary = null, ?int $timeoutS = null): ?string {
        try {
            return self::doDownload($url, $boardId, $dir, $maxBytes, $runner, $binary, $timeoutS);
        } catch (Throwable) {
            error_log('Insight Studio yt-dlp download failed for board ' . $boardId . ': unexpected error.');
            return null;
        }
    }

    private static function doDownload(string $url, int $boardId, ?string $dir, int $maxBytes, ?callable $runner, ?string $binary, ?int $timeoutS = null): ?string {
        // fix279: daily materialize par chhota timeout — ek atka
        // download poori subah na khaye. Default purana 90s hi hai.
        $timeoutS = $timeoutS !== null && $timeoutS > 0 ? $timeoutS : self::TIMEOUT_S;
        if (!self::isTikTokUrl($url)) {
            $host = (string)(parse_url($url, PHP_URL_HOST) ?? '?');
            error_log('Insight Studio yt-dlp skipped for board ' . $boardId . ': not a TikTok link (host ' . $host . ').');
            return null;
        }
        $bin = self::binaryPath($binary);
        if (!is_executable($bin)) {
            error_log('Insight Studio yt-dlp skipped for board ' . $boardId . ': binary not found at ' . $bin . '.');
            return null;
        }
        $dir = $dir ?? (APP_ROOT . '/storage/uploads');
        // fix32 (2026-12-08): cache the --version pre-flight (24h).
        // On Render Free the pre-flight alone costs ~19.5s (probe,
        // deploy #29: preflight 19.5s + download 31.5s = 51s total
        // for one video), so every download paid it before the real
        // download even started — Home #1's no-tap autoplay looked
        // broken at a 30s wait simply because the download had not
        // finished yet. The marker lives next to the downloads
        // (ephemeral storage, wiped on redeploy, so a fresh deploy
        // re-verifies). If Python breaks after the marker is written
        // the download itself still fails and returns null — the only
        // loss is the specific pre-flight log line. The marker is
        // only consulted when no runner is injected (tests inject a
        // runner and use a fresh temp dir per run, so the pre-flight
        // still executes there).
        $marker = rtrim($dir, '/') . '/.yt-dlp-preflight-ok';
        $preflightOk = $runner === null && is_dir($dir) && is_file($marker) && (time() - (int)@filemtime($marker)) < 86400;
        if (!$preflightOk) {
            // The standalone binary is a zipapp with a `#!/usr/bin/env
            // python3` shebang: with no Python interpreter in the image
            // it dies instantly with exit 127 ("env: 'python3': No such
            // file or directory") and no video is ever attempted (round
            // 11, live Render log 2026-12-04). `command -v python3`
            // only proves the binary EXISTS — python3-minimal HAS the
            // binary but strips stdlib modules yt-dlp imports at
            // startup, so yt-dlp still crashed with exit 1
            // (`ModuleNotFoundError: No module named 'getpass'`, round
            // 12, live Render log 2026-12-04). The pre-flight therefore
            // runs `yt-dlp --version`, which imports yt-dlp and fails
            // fast when the interpreter is incomplete. Runs through the
            // same runner seam so tests stay hermetic.
            [$pyCode, $pyOut] = ($runner ?? self::defaultRunner(...))(escapeshellarg($bin) . ' --version');
            if ($pyCode !== 0) {
                error_log('Insight Studio yt-dlp skipped for board ' . $boardId . ': yt-dlp --version pre-flight failed (exit ' . $pyCode . ' — ' . self::lastLine($pyOut) . '); the Python interpreter is incomplete (python3-minimal lacks stdlib modules yt-dlp imports, e.g. getpass).');
                return null;
            }
            if ($runner === null && is_dir($dir)) @file_put_contents($marker, (string)time());
        }
        if (!is_dir($dir)) return null;
        $work = sys_get_temp_dir() . '/isyt_' . bin2hex(random_bytes(6));
        if (!mkdir($work, 0770, true)) return null;
        try {
            // Single combined file only, H.264 FIRST (universally
            // decodable), else best mp4, else best: no video+audio
            // merge, so no ffmpeg is needed in the image. --no-cache-dir:
            // the container's HOME may not be writable for www-data.
            // --max-filesize refuses huge files before downloading;
            // the size is re-checked after the download anyway.
            // WHY H.264 first (round 15, live loop test 14): yt-dlp's
            // plain `best` picks TikTok's HEVC (bytevc1) stream, and
            // HEVC does NOT decode in Chromium / Linux browsers —
            // the player fires MediaError 4
            // (DEMUXER_ERROR_NO_SUPPORTED_STREAMS), our error
            // fallback hides the player and shows the thumbnail
            // still, so the user sees a FROZEN picture while the
            // slider moves. H.264 (avc1) plays in every browser and
            // every phone. The old `height<=720` cap NEVER worked
            // for portrait TikTok videos anyway: yt-dlp reports
            // height as the LONG side (576x1024 -> height 1024),
            // so `height<=720` matched nothing and plain `best`
            // picked the HEVC 720p file. `height<=1280` is the
            // portrait 720p cap (1280 is the long side). When a
            // video has no H.264 format at all the chain falls
            // through to the best mp4 (HEVC) — same as before, no
            // worse. Proven on the loop link ZN8xMtU87: the new
            // selector downloads h264_540p_487377 (H.264, 576x1024,
            // 2.9 MB) where the old one downloaded bytevc1_720p
            // (HEVC, 720x1280, 2.05 MB).
            // fix27 (2026-12-07): a video with NO format at or below
            // 1280 (high-res only) fell all the way to plain `best`,
            // which picked HEVC 1080x2460 (5.5 MB, proven on
            // vaultclips9 video 7707757218820640003) — HEVC does not
            // decode in Chromium/Linux browsers, so the player fires
            // MediaError 4 and the video never plays. The chain now
            // prefers any H.264 (any height) before plain `best`, so
            // a high-res-only video downloads H.264 instead of HEVC.
            $sizeArg = $maxBytes >= 1048576 ? (string)intdiv($maxBytes, 1048576) . 'M' : (string)$maxBytes;
            $cmd = 'timeout ' . $timeoutS . ' ' . escapeshellarg($bin)
                . ' --no-playlist --no-warnings --quiet --no-cache-dir --retries 2 --socket-timeout 15'
                . ' --format ' . escapeshellarg('best[height<=1280][vcodec=h264][ext=mp4]/best[height<=1280][ext=mp4]/best[height<=1280]/best[vcodec=h264][ext=mp4]/best[vcodec=h264]/best')
                . ' --max-filesize ' . escapeshellarg($sizeArg)
                . ' --output ' . escapeshellarg($work . '/video.%(ext)s')
                . ' ' . escapeshellarg($url);
            [$code, $output] = ($runner ?? self::defaultRunner(...))($cmd);
            if ($code === 124) {
                error_log('Insight Studio yt-dlp download failed for board ' . $boardId . ': timed out after ' . $timeoutS . 's.');
                return null;
            }
            if ($code !== 0) {
                error_log('Insight Studio yt-dlp download failed for board ' . $boardId . ': exit ' . $code . ' — ' . self::lastLine($output));
                return null;
            }
            $file = self::producedFile($work);
            if ($file === null) {
                error_log('Insight Studio yt-dlp download failed for board ' . $boardId . ': no video file produced (exit 0).');
                return null;
            }
            $size = filesize($file);
            if ($size === false || $size < 1024 || $size > $maxBytes) {
                error_log('Insight Studio yt-dlp download failed for board ' . $boardId . ': produced file size ' . ($size === false ? '?' : (string)$size) . ' outside 1KB..' . $maxBytes . '.');
                return null;
            }
            // Same magic-byte validation as MediaDownload: MP4/MOV
            // carries 'ftyp' at offset 4, WebM starts with EBML.
            $head = (string)file_get_contents($file, false, null, 0, 12);
            $ext = null;
            if (strlen($head) >= 8 && substr($head, 4, 4) === 'ftyp') $ext = 'mp4';
            elseif (strlen($head) >= 4 && substr($head, 0, 4) === "\x1A\x45\xDF\xA3") $ext = 'webm';
            if ($ext === null) {
                error_log('Insight Studio yt-dlp download failed for board ' . $boardId . ': produced file is not a video.');
                return null;
            }
            $name = 'video_' . $boardId . '_' . bin2hex(random_bytes(6)) . '.' . $ext;
            $dest = rtrim($dir, '/') . '/' . $name;
            if (!rename($file, $dest)) return null;
            error_log('Insight Studio yt-dlp downloaded video for board ' . $boardId . ' (' . $size . ' bytes, host tiktok.com).');
            // The DB holds the relative workspace path for the default
            // dir; a custom dir (tests) gets the path as given.
            if ($dir === (APP_ROOT . '/storage/uploads')) return 'storage/uploads/' . $name;
            return $dest;
        } finally {
            self::rmDir($work);
        }
    }

    // fix48 (2026-12-08) — download a DIRECT TikTok CDN image URL
    // (an avatar) with yt-dlp. WHY: fix44's backfill downloads avatar
    // URLs with plain curl, and on live every one of those downloads
    // failed — the run finished in minutes with 0 stored (proven in
    // the fix48 tree: an all-403 fixture reproduces the exact live
    // symptom, and the admin page showed no trace of the run). This
    // codebase already establishes for VIDEO playUrls that TikTok's
    // CDN refuses server-side downloads of a direct CDN URL (HTTP
    // 403) while yt-dlp — which resolves the link itself and pulls
    // the bytes with its own client — succeeds from the same Render
    // host (725 pool videos downloaded that way). Avatar URLs are
    // the same CDN family, so curl gets the yt-dlp second chance:
    // ThumbnailStore::fetchAvatarToStorage tries curl first (cheap),
    // then this. Host allow-list is CDN-only and suffix-checked
    // SAFELY: the host must be exactly tiktokcdn.com or end with
    // '.tiktokcdn.com' (with the dot), so tiktokcdn.com.evil.com and
    // evil-tiktokcdn.com both fail. The produced file is validated
    // as an image by ThumbnailStore::storeBytes (magic bytes + mime),
    // so an HTML error page can never be stored as an avatar.
    // Returns the stored relative path, or null on ANY failure.
    // Never throws. $runner is the test seam (same shape as
    // download(): fn(string $cmd): [exitCode, combinedOutput]).
    public const IMAGE_TIMEOUT_S = 60;
    public const IMAGE_MAX_BYTES = 2 * 1024 * 1024;

    public static function isTikTokCdnUrl(string $url): bool {
        if (!filter_var($url, FILTER_VALIDATE_URL)) return false;
        $scheme = strtolower((string)parse_url($url, PHP_URL_SCHEME));
        if ($scheme !== 'http' && $scheme !== 'https') return false;
        $host = strtolower((string)(parse_url($url, PHP_URL_HOST) ?? ''));
        return $host === 'tiktokcdn.com' || str_ends_with($host, '.tiktokcdn.com');
    }

    public static function downloadImage(string $url, int $boardId, ?string $dir = null, ?callable $runner = null, ?string $binary = null): ?string {
        try {
            return self::doDownloadImage($url, $boardId, $dir, $runner, $binary);
        } catch (Throwable) {
            error_log('Insight Studio yt-dlp image download failed for board ' . $boardId . ': unexpected error.');
            return null;
        }
    }

    private static function doDownloadImage(string $url, int $boardId, ?string $dir, ?callable $runner, ?string $binary): ?string {
        if (!self::isTikTokCdnUrl($url)) {
            $host = (string)(parse_url($url, PHP_URL_HOST) ?? '?');
            error_log('Insight Studio yt-dlp image skipped for board ' . $boardId . ': not a TikTok CDN URL (host ' . $host . ').');
            return null;
        }
        $bin = self::binaryPath($binary);
        if (!is_executable($bin)) {
            error_log('Insight Studio yt-dlp image skipped for board ' . $boardId . ': binary not found at ' . $bin . '.');
            return null;
        }
        $dir = $dir ?? (APP_ROOT . '/storage/uploads');
        if (!self::ensurePreflight($dir, $runner, $binary, $boardId)) return null;
        if (!is_dir($dir)) return null;
        $work = sys_get_temp_dir() . '/isytimg_' . bin2hex(random_bytes(6));
        if (!mkdir($work, 0770, true)) return null;
        try {
            $sizeArg = '2M';
            $cmd = 'timeout ' . self::IMAGE_TIMEOUT_S . ' ' . escapeshellarg($bin)
                . ' --no-playlist --no-warnings --quiet --no-cache-dir --retries 1 --socket-timeout 10'
                . ' --max-filesize ' . escapeshellarg($sizeArg)
                . ' --output ' . escapeshellarg($work . '/avatar.%(ext)s')
                . ' ' . escapeshellarg($url);
            [$code, $output] = ($runner ?? self::defaultRunner(...))($cmd);
            if ($code === 124) {
                error_log('Insight Studio yt-dlp image download failed for board ' . $boardId . ': timed out after ' . self::IMAGE_TIMEOUT_S . 's.');
                return null;
            }
            if ($code !== 0) {
                error_log('Insight Studio yt-dlp image download failed for board ' . $boardId . ': exit ' . $code . ' — ' . self::lastLine($output));
                return null;
            }
            $file = self::producedImageFile($work);
            if ($file === null) {
                error_log('Insight Studio yt-dlp image download failed for board ' . $boardId . ': no image file produced (exit 0).');
                return null;
            }
            $raw = file_get_contents($file);
            if ($raw === false) return null;
            // storeBytes validates the bytes (image magic + mime +
            // size) and writes the thumb_<id>_<hex>.<ext> file — an
            // HTML error page is rejected here, never stored.
            return ThumbnailStore::storeBytes($raw, $boardId);
        } finally {
            self::rmDir($work);
        }
    }

    // The --version pre-flight, shared with download(): the binary
    // is a zipapp needing a full python3, and on Render Free the
    // check alone costs ~19.5s, so a passing result is cached 24h
    // in a marker file next to the downloads. Only consulted when
    // no runner is injected (tests inject a runner and always run
    // the pre-flight through it).
    private static function ensurePreflight(string $dir, ?callable $runner, ?string $binary, int $boardId): bool {
        $bin = self::binaryPath($binary);
        $marker = rtrim($dir, '/') . '/.yt-dlp-preflight-ok';
        $preflightOk = $runner === null && is_dir($dir) && is_file($marker) && (time() - (int)@filemtime($marker)) < 86400;
        if ($preflightOk) return true;
        [$pyCode, $pyOut] = ($runner ?? self::defaultRunner(...))(escapeshellarg($bin) . ' --version');
        if ($pyCode !== 0) {
            error_log('Insight Studio yt-dlp image skipped for board ' . $boardId . ': yt-dlp --version pre-flight failed (exit ' . $pyCode . ' — ' . self::lastLine($pyOut) . ').');
            return false;
        }
        if ($runner === null && is_dir($dir)) @file_put_contents($marker, (string)time());
        return true;
    }

    // The file yt-dlp produced in the work dir (largest avatar.*
    // file; .part files from a failed run are ignored). The name's
    // extension is yt-dlp's guess from the URL/content-type and is
    // irrelevant — storeBytes re-sniffs the content.
    private static function producedImageFile(string $work): ?string {
        $best = null;
        $bestSize = 0;
        foreach (scandir($work) ?: [] as $f) {
            if ($f === '.' || $f === '..') continue;
            if (!str_starts_with($f, 'avatar.')) continue;
            if (str_ends_with($f, '.part')) continue;
            $p = $work . '/' . $f;
            if (!is_file($p)) continue;
            $s = filesize($p);
            if ($s !== false && $s > $bestSize) { $best = $p; $bestSize = $s; }
        }
        return $best;
    }

    // The file yt-dlp produced in the work dir (largest video.* file;
    // .part files from a failed run are ignored).
    private static function producedFile(string $work): ?string {
        $best = null;
        $bestSize = 0;
        foreach (scandir($work) ?: [] as $f) {
            if ($f === '.' || $f === '..') continue;
            if (!str_starts_with($f, 'video.')) continue;
            if (str_ends_with($f, '.part')) continue;
            $p = $work . '/' . $f;
            if (!is_file($p)) continue;
            $s = filesize($p);
            if ($s !== false && $s > $bestSize) { $best = $p; $bestSize = $s; }
        }
        return $best;
    }

    private static function rmDir(string $work): void {
        foreach (scandir($work) ?: [] as $f) {
            if ($f === '.' || $f === '..') continue;
            @unlink($work . '/' . $f);
        }
        @rmdir($work);
    }

    // Last non-empty output line, with any URL scrubbed out (a
    // yt-dlp error line can echo the requested URL) and capped.
    private static function lastLine(string $output): string {
        $lines = array_values(array_filter(array_map('trim', explode("\n", $output)), fn($l) => $l !== ''));
        $last = $lines === [] ? '(no output)' : (string)end($lines);
        $last = (string)preg_replace('#https?://\S+#', '[url]', $last);
        return mb_substr($last, 0, 200);
    }

    private static function defaultRunner(string $cmd): array {
        try {
            $out = [];
            $code = 0;
            exec($cmd . ' 2>&1', $out, $code);
            return [$code, implode("\n", $out)];
        } catch (Throwable) {
            // exec() disabled in this PHP build — degrade cleanly.
            return [127, 'exec unavailable'];
        }
    }
}
