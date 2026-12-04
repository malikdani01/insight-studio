<?php
declare(strict_types=1);
// Hero-thumbnail storage (fetch route + tests).
//
// Round 22 (2026-12-04) — the hero thumbnail must be the video's TRUE
// first frame (t=0), NOT the actor's cover. Loop test 21 proved the
// stored thumbnail was the WRONG frame by direct visual comparison:
// the fetch-preview first frame and both paused players at 00:00 all
// show the same tight close-up of the couple (no caption, "FOX"
// watermark top-right), while the stored thumb_0_*.png showed a
// DIFFERENT, later frame — wider framing with the large caption "YOU
// ARE WATER, I CAN'T HOLD YOU," (the ~1-second captioned frame).
// Root cause: the thumbnail was downloaded from the Apify actor's
// cover URL (ApifyClient::coverUrl picks TikTok's chosen cover first),
// and for this video TikTok's chosen cover IS that ~1s captioned
// frame — it is not t=0. The fix: when the fetch downloads the video
// itself (the yt-dlp route), extract the first frame from the video
// with ffmpeg (-ss 0) and store THAT as the thumbnail; the actor
// cover is only the fallback when no video was downloaded or the
// extraction fails. Never throws; every failure degrades to the
// fallback, never to an error. Only hosts are ever logged, never URLs.
final class ThumbnailStore {
    /** Stored-video path shape, same as VideoDims::probePath. */
    private const VIDEO_RE = '#^storage/uploads/[A-Za-z0-9._-]+\.(mp4|webm|mov)$#i';

    /**
     * Download a remote image into storage/uploads/ as thumb_<id>_<hex>.<ext>.
     * Returns the relative path, or null on any failure.
     */
    public static function fetchToStorage(string $url, int $boardId): ?string {
        if (!filter_var($url, FILTER_VALIDATE_URL)
            || !preg_match('#^https?://#i', $url)) {
            error_log('InsightStudio thumbnail download skipped: invalid URL for board ' . $boardId);
            return null;
        }
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 15, CURLOPT_FOLLOWLOCATION => true,
            CURLOPT_MAXREDIRS => 3,
            CURLOPT_HTTPHEADER => ['User-Agent: Mozilla/5.0 (compatible; InsightStudio/1.0)'],
        ]);
        $raw = curl_exec($ch);
        $code = (int)curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        $cerr = curl_error($ch);
        curl_close($ch);
        if ($raw === false || $code !== 200) {
            error_log('InsightStudio thumbnail download failed for board ' . $boardId . ': HTTP ' . $code . ($cerr !== '' ? ' (' . $cerr . ')' : '') . ' — the CDN may block this host; keeping the grey placeholder.');
            return null;
        }
        return self::storeBytes((string)$raw, $boardId);
    }

    /**
     * Extract the TRUE first frame (t=0) of a stored video and store it
     * as the thumbnail. Returns the relative path, or null when ffmpeg
     * is missing, the video is unreadable, or the frame is not a valid
     * image — the caller keeps the actor-cover fallback in that case.
     * $runner is the test seam (same [code, out] shape as
     * VideoDims::defaultRunner); it receives the full shell command and
     * must write the frame PNG to the --output path embedded in it.
     */
    public static function extractFirstFrame(string $videoRelPath, int $boardId, ?callable $runner = null): ?string {
        if (!preg_match(self::VIDEO_RE, $videoRelPath)) return null;
        $full = APP_ROOT . '/' . $videoRelPath;
        if (!is_file($full) || filesize($full) === 0) return null;
        $tmp = sys_get_temp_dir() . '/insight-frame-' . bin2hex(random_bytes(6)) . '.png';
        // -ss 0 BEFORE -i seeks to the first frame (never the ~1s
        // captioned frame); scale caps the width at 800px, same policy
        // as storeBytes. The frame is written to a temp file first so
        // a failed extraction can never leave a partial thumbnail.
        $cmd = 'timeout 30 ffmpeg -v error -y -ss 0 -i ' . escapeshellarg($full)
            . ' -frames:v 1 -vf ' . escapeshellarg("scale='min(800,iw)':-2")
            . ' ' . escapeshellarg($tmp);
        try {
            [$code, $out] = ($runner ?? self::defaultRunner(...))($cmd);
        } catch (Throwable) {
            return null;
        }
        if ($code !== 0 || !is_file($tmp) || filesize($tmp) === 0) {
            if (is_file($tmp)) @unlink($tmp);
            if ($code !== 0) error_log('InsightStudio first-frame extraction failed for board ' . $boardId . ' (ffmpeg exit ' . $code . ') — keeping the actor cover.');
            return null;
        }
        $raw = file_get_contents($tmp);
        @unlink($tmp);
        if ($raw === false) return null;
        return self::storeBytes($raw, $boardId);
    }

    /**
     * Validate image bytes and store them as thumb_<id>_<hex>.<ext>.
     * Downscales huge images so the hero paints fast on first paint:
     * max 800px wide, JPEG quality 80 (photos); PNG/WebP scaled
     * in-format; GIF kept as-is (animation). Returns the relative path,
     * or null when the bytes are not a supported image.
     */
    public static function storeBytes(string $raw, int $boardId): ?string {
        if (strlen($raw) < 1024 || strlen($raw) > 5 * 1024 * 1024) {
            error_log('InsightStudio thumbnail store failed for board ' . $boardId . ': unexpected size ' . strlen($raw) . ' bytes.');
            return null;
        }
        $info = @getimagesizefromstring($raw);
        if ($info === false) {
            error_log('InsightStudio thumbnail store failed for board ' . $boardId . ': response is not a valid image.');
            return null;
        }
        $ext = match ($info['mime'] ?? '') {
            'image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp', 'image/gif' => 'gif',
            default => null,
        };
        if ($ext === null) {
            error_log('InsightStudio thumbnail store failed for board ' . $boardId . ': unsupported image type ' . ($info['mime'] ?? '?') . '.');
            return null;
        }
        if ($ext !== 'gif' && function_exists('imagecreatefromstring')) {
            $img = @imagecreatefromstring($raw);
            if ($img !== false) {
                $w = imagesx($img); $h = imagesy($img);
                if ($w > 800) {
                    $nw = 800; $nh = max(1, (int)round($h * 800 / $w));
                    $dst = imagecreatetruecolor($nw, $nh);
                    if ($ext === 'png' || $ext === 'webp') {
                        imagealphablending($dst, false); imagesavealpha($dst, true);
                        imagefill($dst, 0, 0, imagecolorallocatealpha($dst, 0, 0, 0, 127));
                    }
                    imagecopyresampled($dst, $img, 0, 0, 0, 0, $nw, $nh, $w, $h);
                    ob_start();
                    $okEnc = $ext === 'jpg' ? imagejpeg($dst, null, 80)
                        : ($ext === 'png' ? imagepng($dst, null, 6) : imagewebp($dst, null, 80));
                    $enc = ob_get_clean();
                    if ($okEnc && is_string($enc) && $enc !== '') $raw = $enc;
                    imagedestroy($dst);
                }
                imagedestroy($img);
            }
        }
        $name = 'thumb_' . $boardId . '_' . bin2hex(random_bytes(6)) . '.' . $ext;
        $dest = APP_ROOT . '/storage/uploads/' . $name;
        if (file_put_contents($dest, $raw) === false) return null;
        return 'storage/uploads/' . $name;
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
}
