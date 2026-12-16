<?php
declare(strict_types=1);
// Round 19 — video dimensions for the Retention / Likes preview
// players (and the fetch-review player): the players render in the
// VIDEO'S OWN aspect ratio — 16:9 video → wide landscape player,
// 9:16 video → tall portrait player — never a fixed 9:16 box for
// both. The top hero thumbnail is EXPLICITLY out of scope (user
// correction 2026-12-04 ~15:00 PKT): it stays exactly as it is.
// Sources, in order: the stored video_width/video_height columns
// (captured at download time in the fetch route) → ffprobe on the
// stored video file (cheap local exec, only when the columns are
// empty) → the thumbnail's dimensions (TikTok covers are the video's
// own frame ratio) → null (caller falls back to the CSS 9:16
// default, which keeps the loop-test portrait video exactly as it
// is today). Never throws; a missing ffprobe binary degrades to the
// thumbnail fallback, never to an error.
final class VideoDims {
    private const MAX_DIM = 8192;

    /** @return array{int,int}|null [width, height] of the first video stream. */
    public static function probeFile(string $absPath, ?callable $runner = null): ?array {
        if (!is_file($absPath) || filesize($absPath) === 0) return null;
        $cmd = 'timeout 5 ffprobe -v error -select_streams v:0 -show_entries stream=width,height -of csv=p=0 ' . escapeshellarg($absPath);
        try {
            [$code, $out] = ($runner ?? self::defaultRunner(...))($cmd);
        } catch (Throwable) {
            return null;
        }
        if ($code !== 0) return null;
        $line = trim((string)($out ?? ''));
        if (!preg_match('/^(\d+),(\d+)$/', $line, $m)) return null;
        $w = (int)$m[1];
        $h = (int)$m[2];
        if ($w < 1 || $h < 1 || $w > self::MAX_DIM || $h > self::MAX_DIM) return null;
        return [$w, $h];
    }

    /** Probe a stored upload by its relative path (storage/uploads/...). */
    public static function probePath(?string $relPath, ?callable $runner = null): ?array {
        if ($relPath === null || $relPath === '') return null;
        if (!preg_match('#^storage/uploads/[A-Za-z0-9._-]+\.(mp4|webm|mov)$#i', $relPath)) return null;
        $full = APP_ROOT . '/' . $relPath;
        if (!is_file($full)) return null;
        return self::probeFile($full, $runner);
    }

    /**
     * [width, height] for a board, or [null, null] when nothing is
     * known. $board is a find() row (video_width / video_height /
     * video_path / thumbnail_path). A per-request static cache keeps
     * the render-time ffprobe to one call per video file.
     */
    public static function forBoard(array $board, ?callable $runner = null): array {
        $w = (int)($board['video_width'] ?? 0);
        $h = (int)($board['video_height'] ?? 0);
        if ($w > 0 && $h > 0) return [$w, $h];
        static $cache = [];
        $vp = (string)($board['video_path'] ?? '');
        if ($vp !== '' && !array_key_exists($vp, $cache)) $cache[$vp] = self::probePath($vp, $runner);
        if (!empty($cache[$vp])) return $cache[$vp];
        // Thumbnail fallback: real TikTok covers are hundreds of px
        // per side. A thumbnail smaller than 100px on either side is
        // a placeholder / test image, not a video frame — ignore it
        // and fall through to the CSS 9:16 default instead of
        // rendering a square (1:1) player box.
        $td = thumb_dims($board['thumbnail_path'] ?? '');
        if ($td[0] && $td[1] && $td[0] >= 100 && $td[1] >= 100) return $td;
        return [null, null];
    }

    /** Inline style fragment for a player box, or '' (CSS 9:16 default). */
    public static function aspectStyle(array $board, ?callable $runner = null): string {
        [$w, $h] = self::forBoard($board, $runner);
        if (!$w || !$h) return '';
        // fix224: portrait videos use the FIXED real-TikTok analytics
        // box (CSS .bp-video aspect-ratio 12/19, cover crop centre) —
        // not the video's own 9:16 ratio. Landscape keeps its ratio.
        if ($w < $h) return '';
        return ' style="aspect-ratio:' . $w . '/' . $h . '"';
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
