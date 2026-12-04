<?php
declare(strict_types=1);
// Playable-preview attempt order for the fetch route:
//   (a) yt-dlp from the original TikTok link — the free route the user
//       approved: it resolves the short link itself and downloads the
//       real MP4, no Apify URL needed;
//   (b) direct CDN download of each Apify preview URL (the old chain);
//   (c) the caller falls back to the CDN hotlink;
//   (d) thumbnail-only.
// Never throws and never crashes the fetch: a missing yt-dlp binary
// or any failure degrades cleanly to the next step. $ytDlp / $cdn are
// the test seams (defaults call the real downloaders). Log lines
// carry hosts only, never URLs.
final class PreviewDownload {
    /**
     * @return array{path: ?string, source: ?string} source is
     * 'ytdlp' | 'cdn' | null (null = nothing downloaded).
     */
    public static function fetch(string $url, array $candidates, int $boardId, ?string $dir = null, ?callable $ytDlp = null, ?callable $cdn = null): array {
        $ytDlp ??= static fn(string $u, int $id, ?string $d): ?string => YtDlpDownload::download($u, $id, $d);
        $cdn ??= static fn(string $u, int $id, ?string $d): ?string => MediaDownload::downloadVideo($u, $id, $d);
        try {
            $path = $ytDlp($url, $boardId, $dir);
        } catch (Throwable) {
            error_log('Insight Studio yt-dlp download failed for board ' . $boardId . ': unexpected error.');
            $path = null;
        }
        if ($path !== null) return ['path' => $path, 'source' => 'ytdlp'];
        $cands = array_values(array_unique(array_filter(
            array_map('strval', $candidates),
            fn($c) => $c !== ''
        )));
        foreach ($cands as $i => $cand) {
            try {
                $dl = $cdn($cand, $boardId, $dir);
            } catch (Throwable) {
                $dl = null;
            }
            if ($dl !== null) {
                error_log('Insight Studio fetch: preview video downloaded for review (candidate #' . ($i + 1)
                    . ' of ' . count($cands) . ', host ' . (parse_url($cand, PHP_URL_HOST) ?? '?') . ').');
                return ['path' => $dl, 'source' => 'cdn'];
            }
        }
        if ($cands !== []) {
            $hosts = array_unique(array_map(fn($c) => (string)(parse_url($c, PHP_URL_HOST) ?? '?'), $cands));
            error_log('Insight Studio fetch: ' . count($cands) . ' preview candidate(s), ALL downloads failed (hosts: ' . implode(',', $hosts) . ') — review falls back to the CDN hotlink.');
        }
        return ['path' => null, 'source' => null];
    }
}
