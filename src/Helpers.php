<?php
declare(strict_types=1);
// Shared helpers: escaping, formatting, flashes, redirects, source labels.
function e(?string $s): string { return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8'); }
function h(?string $s): string { return e($s); }

function redirect(string $path): never {
    header('Location: ' . $path);
    exit;
}
function flash(string $type, string $msg): void {
    // fix248: GET par session lock jaldi release ho jata hai; flash
    // us ke baad aaye to session mukhtasir reopen karke persist karo.
    $reopen = session_status() !== PHP_SESSION_ACTIVE && session_id() !== '';
    if ($reopen) { try { Auth::startSession(); } catch (Throwable) {} }
    $_SESSION['flash'][] = ['type' => $type, 'msg' => $msg];
    if ($reopen && session_status() === PHP_SESSION_ACTIVE) session_write_close();
}
/**
 * Drain the queued flash messages. Idempotent within one request:
 * View::render() drains them BEFORE releasing the session lock (the
 * lock is what queued the thumbnail behind the page — see REMAINING
 * 2), and the layout calls flashes() again afterwards; the second
 * call must return the same drained list, not an empty one (after
 * session_write_close the unset would no longer persist, so the
 * drained list is cached in a static instead).
 */
function flashes(): array {
    static $drained = null;
    if ($drained !== null) return $drained;
    $f = $_SESSION['flash'] ?? [];
    unset($_SESSION['flash']);
    $drained = $f;
    return $f;
}
/**
 * Rows sorted by share, descending — the way real TikTok Studio lists
 * Traffic sources and Search queries (Search 95.2% first, not For You
 * 4.4%). Stable: ties keep their stored order (PHP 8.0+ usort is
 * stable). With $otherLast, a row labelled "Other" always renders
 * last however big its share (locations / cities: Other 81.0% sits
 * after New York 1.4%); without it "Other" sorts by its value like
 * any row (traffic: Other 0.3% sits third). Age and gender are NEVER
 * passed through here — their order is fixed, not by share.
 */
function sort_rows_desc(array $rows, bool $otherLast = false): array {
    $rows = array_values($rows);
    usort($rows, function ($a, $b) use ($otherLast) {
        $aO = $otherLast && strtolower(trim((string)($a['label'] ?? ''))) === 'other';
        $bO = $otherLast && strtolower(trim((string)($b['label'] ?? ''))) === 'other';
        if ($aO !== $bO) return $aO ? 1 : -1;
        return (float)($b['pct'] ?? 0) <=> (float)($a['pct'] ?? 0);
    });
    return $rows;
}
/**
 * Locations for the board: the top $limit countries by share, then
 * "Other" last. Anything past the top $limit is folded INTO Other
 * (its share is summed in) so no audience is lost. A stored "Other"
 * row is never sorted by its share — it always renders last, however
 * big it is (real TikTok: Other 51.9% is the 11th row).
 */
function sort_location_rows(array $rows, int $limit = 10): array {
    $other = null;
    $top = [];
    foreach ($rows as $r) {
        if (strtolower(trim((string)($r['label'] ?? ''))) === 'other') $other = $r;
        else $top[] = $r;
    }
    $top = sort_rows_desc($top);
    if (count($top) > $limit) {
        $rest = array_slice($top, $limit);
        $top = array_slice($top, 0, $limit);
        $sum = array_sum(array_map(fn($r) => (float)($r['pct'] ?? 0), $rest));
        if ($other) $other['pct'] = (float)($other['pct'] ?? 0) + $sum;
        else $other = ['label' => 'Other', 'pct' => $sum];
    }
    if ($other) $top[] = $other;
    return $top;
}
function fmt_num($v): string {
    if ($v === null || $v === '') return '—';
    $v = (float)$v;
    if ($v >= 1000000) return trim_num($v / 1000000) . 'M';
    if ($v >= 1000) return trim_num($v / 1000) . 'k';
    return (string)(int)$v;
}
/** Trim a 1-decimal number ("1.4", "11.0" -> "11"). */
function trim_num(float $v): string {
    return rtrim(rtrim(number_format($v, 1), '0'), '.');
}
/**
 * TikTok Studio headline format, as the reference shows it:
 * 1.4M / 11K / 66 / 1,234 / 738 — millions compact, ten-thousands in K
 * (TRUNCATED, like TikTok: 11,600 -> 11K, never rounded to 12K),
 * anything smaller as a full comma-separated number.
 */
function fmt_headline($v): string {
    if ($v === null || $v === '') return '—';
    $v = (float)$v;
    if ($v >= 1000000) return trim_num($v / 1000000) . 'M';
    if ($v >= 10000) return (string)(int)($v / 1000) . 'K';
    return number_format((int)$v);
}
/** Video analysis views real format: 3,456 -> 3K (truncate, TikTok jaisa). */
function fmt_views_headline($v): string {
    if ($v === null || $v === '') return '—';
    $v = (float)$v;
    if ($v >= 1000000) return trim_num($v / 1000000) . 'M';
    if ($v >= 10000) return (string)(int)($v / 1000) . 'K';
    return number_format((int)$v); // fix219 header: 2,568 full
}
/** Key metrics Video views tile: 2,568 -> 2.6K, 2,216 -> 2.2K. */
function fmt_views_tile($v): string {
    if ($v === null || $v === '') return '—';
    $v=(float)$v;
    if ($v >= 1000000) return trim_num($v/1000000).'M';
    if ($v >= 1000) return trim_num(round($v/100)/10).'K';
    return number_format((int)$v);
}
/**
 * Public URL for a stored thumbnail, or '' when there is nothing safe
 * to show. A thumbnail_path is only rendered as an <img> when the file
 * actually exists under storage/uploads/ and is a valid image — a stale
 * path (cover download that never landed, or a file lost when Render
 * Free wiped the disk) renders the clean grey placeholder instead of
 * a broken-image icon. Callers must check the '' case and render the
 * placeholder, never an <img> with a dead src.
 */
function thumb_src(?string $path): string {
    if ($path === null || $path === '') return '';
    if (!preg_match('#^storage/uploads/[A-Za-z0-9._-]+\.(jpg|jpeg|png|webp|gif)$#i', $path)) return '';
    // fix140: per-request memo (sirf web request token ke andar) —
    // Inbox/Profile ek hi avatar path ko 3+ dafa check karte thay,
    // har dafa is_file+filesize+getimagesize disk par. CLI/tests
    // hamesha fresh check karte hain.
    $token = $GLOBALS['__is_req_token'] ?? null;
    $ck = is_string($token) && $token !== '' ? $token . '|' . $path : null;
    if ($ck !== null && isset($GLOBALS['__is_thumb_cache'][$ck])) {
        return $GLOBALS['__is_thumb_cache'][$ck];
    }
    $full = APP_ROOT . '/' . $path;
    $out = (!is_file($full) || filesize($full) === 0 || @getimagesize($full) === false)
        ? '' : '/' . $path;
    if ($ck !== null) $GLOBALS['__is_thumb_cache'][$ck] = $out;
    return $out;
}
/**
 * Width/height of a stored thumbnail ([w, h], or [null, null] when
 * there is no safe image). Emitted as <img> width/height attributes
 * so the hero never paints a blank strip while the image decodes.
 */
function thumb_dims(?string $path): array {
    if ($path === null || $path === '') return [null, null];
    if (!preg_match('#^storage/uploads/[A-Za-z0-9._-]+\.(jpg|jpeg|png|webp|gif)$#i', $path)) return [null, null];
    $info = @getimagesize(APP_ROOT . '/' . $path);
    if ($info === false) return [null, null];
    return [(int)$info[0], (int)$info[1]];
}
/**
 * Inline aspect-ratio style for the Retention / Likes preview players
 * (and the fetch-review player): the box takes the VIDEO'S OWN ratio
 * (VideoDims: stored columns → ffprobe on the stored file →
 * thumbnail dims → '' for the CSS 9:16 default). The top hero
 * thumbnail is out of scope — it never gets this style.
 */
function video_aspect_style(array $board): string {
    return VideoDims::aspectStyle($board);
}
/**
 * Editor-number format: round to 2 decimals max. Kills float artefacts
 * (92.6999969482422 → "92.7") without losing real precision (0.63%
 * stays "0.63", 1400000 stays "1400000"). Use for every numeric value
 * shown inside an editor input.
 */
function fmt_ed_num($v): string {
    if ($v === null || $v === '') return '';
    if (!is_numeric($v)) return (string)$v;
    $r = round((float)$v, 2);
    if ($r == (int)$r) return (string)(int)$r;
    return rtrim(rtrim(number_format($r, 2), '0'), '.');
}
/**
 * fix246: board hero + Retention/Likes poster ke liye instant src -
 * 480px medium JPEG variant pehle, phir 240px small, phir full cover.
 * Full cover (800px, PNG 1 MB tak) slow phone link par load hi nahi
 * hota tha; variant 25-50 KB mein instant paint hota hai. '' jab
 * kuch bhi safe na ho (caller placeholder dikhata hai, broken img
 * kabhi nahi).
 */
function thumb_board_src(?string $path): string {
    if ($path === null || $path === '') return '';
    if (class_exists('ThumbnailStore')) {
        $medium = ThumbnailStore::mediumVariantSrc($path);
        if ($medium !== '') return $medium;
        $small = ThumbnailStore::smallVariantSrc($path);
        if ($small !== '') return $small;
    }
    return thumb_src($path);
}
/** Public URL for a stored upload (video) — exists + allowed extension only. */
function upload_src(?string $path, array $exts): string {
    if ($path === null || $path === '') return '';
    $ext = strtolower(pathinfo($path, PATHINFO_EXTENSION));
    if (!in_array($ext, $exts, true)) return '';
    if (!preg_match('#^storage/uploads/[A-Za-z0-9._-]+$#i', $path)) return '';
    if (!is_file(APP_ROOT . '/' . $path)) return '';
    return '/' . $path;
}
function fmt_full($v): string {
    if ($v === null || $v === '') return '—';
    return number_format((float)$v);
}
function fmt_duration($s): string {
    if ($s === null || $s === '') return '—';
    $s = (float)$s;
    return rtrim(rtrim(number_format($s, 2), '0'), '.') . 's';
}
/** fix266: Video analysis header thumbnail duration real TikTok
 *  format hamesha two decimals — 27 -> "27.00s", 21.02 -> "21.02s".
 *  Sirf header thumbnail; avg watch/sliders fmt_duration par locked. */
function fmt_duration_thumb($s): string {
    if ($s === null || $s === '') return '—';
    return number_format((float)$s, 2) . 's';
}
/** Total play time the way TikTok Studio shows it: total hours and
 * minutes, no day breakdown — 7587720s -> "2107h:42m". */
/** Total play time, matching real TikTok Studio: small totals carry
 *  seconds ("1h:35m:29s"), large totals drop them ("2107h:42m").
 *  The two real examples bound the rule — under 100h shows seconds,
 *  100h and over does not. Sub-hour totals always show seconds. */
function fmt_play_time($s): string {
    if ($s === null || $s === '') return '—';
    $s = (int)$s;
    $h = intdiv($s, 3600);
    $m = intdiv($s % 3600, 60);
    if ($h > 0) {
        if ($h < 100) return "{$h}h:" . str_pad((string)$m, 2, '0', STR_PAD_LEFT) . 'm:' . str_pad((string)($s % 60), 2, '0', STR_PAD_LEFT) . 's';
        return "{$h}h:" . str_pad((string)$m, 2, '0', STR_PAD_LEFT) . 'm';
    }
    return "0h:" . str_pad((string)$m, 2, '0', STR_PAD_LEFT) . 'm:' . str_pad((string)($s % 60), 2, '0', STR_PAD_LEFT) . 's'; // fix219 real 0h:22m:36s
}
/** Human-readable source label. Never claim manual/demo data is TikTok-verified. */
function source_label(string $type, string $storedLabel = ''): string {
    return match ($type) {
        'integration' => 'Apify fetch — TikTok link',
        'csv' => 'CSV import — your own TikTok Studio export',
        'manual' => 'Manual entry — your own record, not verified by TikTok',
        'demo' => 'DEMO DATA — sample data, not real analytics',
        default => $storedLabel !== '' ? $storedLabel : 'Unknown source',
    };
}
function source_badge_class(string $type): string {
    return match ($type) {
        'demo' => 'badge-demo',
        'integration' => 'badge-int',
        'csv' => 'badge-csv',
        default => 'badge-manual',
    };
}
/** "Not available from this data source" — the only correct rendering for missing data. */
function na(): string { return 'Not available from this data source'; }
/** Short form, used ONLY inside the compact Key metrics tiles: the full
 * sentence wraps to 3 lines and makes the tiles ~3x taller than the
 * reference (the user's phone complaint). Everywhere else na() is used. */
function na_short(): string { return 'Not available'; }
/**
 * "Posted on Aug 4, 2026, 2:55 PM" — the reference shows date + time.
 * A stored value with a non-midnight time shows the time; a date-only
 * value (or midnight) shows the date alone, never a wrong "12:00 AM".
 * The stored time is already in the app timezone (APP_TZ). */
function posted_label($posted): string {
    if ($posted === null || $posted === '') return '';
    $ts = strtotime((string)$posted);
    if ($ts === false) return '';
    $label = date('M j, Y', $ts);
    if (date('H:i:s', $ts) !== '00:00:00') $label .= ', ' . date('g:i A', $ts);
    return $label;
}
/**
 * Parse a human number the way TikTok Studio displays one: "5k", "1.4M",
 * "21s", "1d:5h:13m", "16h:35m:8s", "0%", "5,010", "4820". Returns the
 * number, or null when the text is not a number at all (validation then
 * rejects it — never silently guessed).
 */
function parse_human($v): ?float {
    if ($v === null) return null;
    $s = trim((string)$v);
    if ($s === '') return null;
    if (is_numeric($s)) return (float)$s;
    $s = str_replace(',', '', $s);
    if (is_numeric($s)) return (float)$s;
    // "1d:5h:13m" / "16h:35m:8s" / "14h:29m:55s" style durations.
    if (str_contains($s, ':') && preg_match('/^(\d+(\.\d+)?[dhms]:)+(\d+(\.\d+)?[dhms])$/', $s)) {
        $total = 0.0;
        foreach (explode(':', $s) as $part) {
            if (!preg_match('/^(\d+(\.\d+)?)([dhms])$/', $part, $mm)) return null;
            $total += (float)$mm[1] * ['d' => 86400, 'h' => 3600, 'm' => 60, 's' => 1][$mm[3]];
        }
        return $total;
    }
    // Trailing % or s ("0%", "21s").
    if (preg_match('/^([+-]?\d+(\.\d+)?)(%|s)$/', $s, $mm)) return (float)$mm[1];
    // k / M / B suffix ("5k", "1.4M").
    if (preg_match('/^([+-]?\d+(\.\d+)?)([kKmMbB])$/', $s, $mm)) {
        return (float)$mm[1] * ['k' => 1000, 'K' => 1000, 'm' => 1000000, 'M' => 1000000, 'b' => 1000000000, 'B' => 1000000000][$mm[3]];
    }
    return null;
}
/** Parse "M:SS" (e.g. "0:07") or a plain number of seconds. Null if neither. */
function parse_mmss($v): ?float {
    if ($v === null) return null;
    $s = trim((string)$v);
    if ($s === '') return null;
    if (is_numeric($s)) return (float)$s;
    if (preg_match('/^(\d+):(\d{1,2})(\.(\d+))?$/', $s, $mm)) {
        return (float)$mm[1] * 60 + (float)$mm[2] + (isset($mm[4]) ? (float)('0.' . $mm[4]) : 0.0);
    }
    return null;
}
/**
 * fix71: parse a duration the way a user types it into the editor —
 * "5h:30m", "5:30" (mm:ss), "1:05:30" (h:mm:ss), "5h 30m", "1d 5h",
 * "90m", "4s", or a plain number of seconds. Returns null when the
 * text is not a duration at all (validation then rejects it with a
 * format hint — never silently guessed). parse_human() only accepts
 * the colon+units form, so a natural "5:30" or "5h 30m" used to fail
 * validation and reject the WHOLE save — every value the user had
 * entered was lost, which is exactly the reported data loss.
 */
function parse_duration($v): ?float {
    if ($v === null) return null;
    $s = trim((string)$v);
    if ($s === '') return null;
    if (is_numeric($s)) return (float)$s;
    $unitVal = ['d' => 86400, 'h' => 3600, 'm' => 60, 's' => 1];
    // Colon forms: "5:30" (mm:ss), "1:05:30" (h:mm:ss), or every part
    // unit-suffixed ("5h:30m", "1d:5h:13m").
    if (str_contains($s, ':')) {
        $parts = explode(':', $s);
        if (count($parts) < 2 || count($parts) > 3) return null;
        $vals = []; $units = [];
        foreach ($parts as $p) {
            if (!preg_match('/^(\d+(\.\d+)?)([dhms])?$/', $p, $pm)) return null;
            $vals[] = (float)$pm[1];
            $units[] = $pm[3] ?? '';
        }
        $nUnits = count(array_filter($units));
        if ($nUnits > 0) {
            if ($nUnits !== count($units)) return null; // mixed units + bare
            $total = 0.0;
            foreach ($vals as $i => $n) $total += $n * $unitVal[$units[$i]];
            return $total;
        }
        // Bare numbers are positional: 2 parts = mm:ss, 3 = h:mm:ss.
        // The seconds/minutes parts must be < 60 (else it is not a
        // clock reading); the leading part may be any size ("90:00").
        if (count($vals) === 2) {
            if ($vals[1] >= 60) return null;
            return $vals[0] * 60 + $vals[1];
        }
        if ($vals[1] >= 60 || $vals[2] >= 60) return null;
        return $vals[0] * 3600 + $vals[1] * 60 + $vals[2];
    }
    // Space-separated units: "5h 30m", "1d 5h", "90m", "4s".
    $toks = preg_split('/\s+/', $s);
    if (count($toks) > 1) {
        $total = 0.0;
        foreach ($toks as $t) {
            if (!preg_match('/^(\d+(\.\d+)?)([dhms])$/', $t, $pm)) return null;
            $total += (float)$pm[1] * $unitVal[$pm[3]];
        }
        return $total;
    }
    if (preg_match('/^(\d+(\.\d+)?)([dhms])$/', $s, $pm)) return (float)$pm[1] * $unitVal[$pm[3]];
    return null;
}
/** Parse a human-typed date to ISO "YYYY-MM-DD". Null when it cannot be
 * recognised — never silently reject a typed date: the editor accepts
 * what the user types (loop test 12: "12/2/2026" was flagged invalid
 * because only ISO was accepted, with no format hint).
 * Slash dates read MONTH-first, matching the app's own display
 * ("Updated 12/2/2026" = Dec 2) and TikTok Studio: "12/2/2026" is
 * Dec 2, 2026. A day-first reading is used only when month-first is
 * impossible ("25/12/2026" -> Dec 25). Dashes read day-first
 * ("2-12-2026" -> Dec 2), like strtotime. Also ISO and month names
 * ("2 Dec 2026", "Dec 2, 2026"). */
function parse_human_date($v): ?string {
    if ($v === null) return null;
    $s = trim((string)$v);
    if ($s === '') return null;
    // ISO first, validated as a real calendar date.
    if (preg_match('/^(\d{4})-(\d{1,2})-(\d{1,2})$/', $s, $m)
        && checkdate((int)$m[2], (int)$m[3], (int)$m[1])) {
        return sprintf('%04d-%02d-%02d', (int)$m[1], (int)$m[2], (int)$m[3]);
    }
    // Slashes or dashes with a 4-digit year: month-first for slashes,
    // day-first for dashes; fall back to the other order when the
    // first reading cannot be a real date.
    if (preg_match('/^(\d{1,2})([\/-])(\d{1,2})\2(\d{4})$/', $s, $m)) {
        $a = (int)$m[1]; $b = (int)$m[3]; $y = (int)$m[4];
        $orders = $m[2] === '/' ? [[$a, $b], [$b, $a]] : [[$b, $a], [$a, $b]];
        foreach ($orders as [$mo, $da]) {
            if (checkdate($mo, $da, $y)) return sprintf('%04d-%02d-%02d', $y, $mo, $da);
        }
        return null;
    }
    // Month names ("2 Dec 2026", "Dec 2, 2026") via strtotime — only
    // when the string actually names a month, so a bare year ("2026")
    // is not silently read as a date.
    if (preg_match('/[a-zA-Z]/', $s)) {
        $ts = strtotime($s);
        if ($ts !== false) return date('Y-m-d', $ts);
    }
    return null;
}
/** Seconds -> "M:SS", e.g. 7 -> "0:07". */
function fmt_mmss($s): string {
    if ($s === null || $s === '') return '—';
    $s = (float)$s;
    return (int)floor($s / 60) . ':' . str_pad((string)((int)$s % 60), 2, '0', STR_PAD_LEFT);
}
/** Seconds -> "MM:SS" with zero-padded minutes, e.g. 48 -> "00:48".
 * Used for the scrubber / duration labels under the curves, as the
 * reference shows "00:00 (100%)" / "00:48". */
function fmt_mmss2($s): string {
    if ($s === null || $s === '') return '—';
    $total = (int)round((float)$s);
    return str_pad((string)(int)floor($total / 60), 2, '0', STR_PAD_LEFT) . ':' . str_pad((string)($total % 60), 2, '0', STR_PAD_LEFT);
}
/** Compact axis label for chart gridlines: 27800 -> "27.8K", 1400000 -> "1.4M". */
function fmt_axis($v): string {
    $v = (float)$v;
    if ($v >= 1000000) return trim_num($v / 1000000) . 'M';
    if ($v >= 1000) return trim_num($v / 1000) . 'K';
    return (string)(int)round($v);
}
/**
 * Round 19 — per-metric axis label for the tappable Key metrics chart.
 * Each tile's trend uses its own unit (from the tile-tap recording):
 * views -> fmt_axis (27.8K); total_play -> hours, 2 decimals (28.68);
 * avg_watch -> whole seconds (9); watched_full -> 1 decimal + % (0.7%);
 * new_followers -> whole count (3). fmt_axis cannot produce these.
 */
function fmt_axis_for(string $kind, $v): string {
    $v = (float)$v;
    return match ($kind) {
        'total_play' => number_format($v, 2),
        'avg_watch' => (string)(int)round($v),
        'watched_full' => rtrim(rtrim(number_format($v, 1), '0'), '.') . '%',
        'new_followers' => (string)(int)round($v),
        default => fmt_axis($v),
    };
}
/**
 * Round 19 — age labels render with spaces around the hyphen in VIEW
 * mode only ("18 - 24"), as real TikTok shows in every Viewers
 * screenshot. Stored labels are untouched (they stay as entered);
 * editor inputs keep the stored form.
 */
function fmt_age_label(string $label): string {
    return preg_match('/^\d+-\d+$/', trim($label)) ? str_replace('-', ' - ', trim($label)) : $label;
}
/** Round 19 trend kinds (metric_series) + their input-name suffixes. */
function trend_kinds(): array {
    return ['total_play', 'avg_watch', 'watched_full', 'new_followers'];
}
/** A date/datetime -> short "Aug 4" (no year, no time) — the same style
 * as the views-chart axis labels. Non-dates pass through unchanged. */
function fmt_short_date($d): string {
    if ($d === null || trim((string)$d) === '') return '';
    $ts = is_numeric($d) ? (int)$d : strtotime((string)$d);
    if ($ts === false) return (string)$d;
    return date('M j', $ts);
}
/** A period span -> human, like the views-chart axis: "Aug 4 → Aug 10".
 * Same-day (or single-date) periods show the day once; a span across
 * years keeps both years ("Dec 30, 2025 → Jan 2, 2026"). Never a raw
 * timestamp — the live board showed "2026-08-04 14:55:00 → …". */
function fmt_period($start, $end): string {
    $s = fmt_short_date($start);
    $e = fmt_short_date($end);
    if ($s === '' && $e === '') return '—';
    if ($e === '' || $s === $e) return $s !== '' ? $s : $e;
    $tsS = is_numeric($start) ? (int)$start : strtotime((string)$start);
    $tsE = is_numeric($end) ? (int)$end : strtotime((string)$end);
    if ($tsS !== false && $tsE !== false && date('Y', $tsS) !== date('Y', $tsE)) {
        return date('M j, Y', $tsS) . ' → ' . date('M j, Y', $tsE);
    }
    return $s . ' → ' . $e;
}
/** Per-field provenance label. Manual values are never called verified/fetched. */
function provenance_label(string $source): string {
    return match ($source) {
        'fetched' => 'Fetched from TikTok',
        'manual' => "Manual entry — from user's own TikTok Studio record",
        'corrected' => "Manual entry — corrected from user's own TikTok Studio record",
        'temporary' => 'Temporary placeholder — replace with your real TikTok Studio numbers',
        'csv' => 'CSV import — your own TikTok Studio export',
        'demo' => 'DEMO DATA — sample data, not real analytics',
        default => 'Unknown source',
    };
}
/** Map a board source_type to a field-source key. */
function source_to_provenance(string $type): string {
    return match ($type) {
        'integration' => 'fetched',
        'csv' => 'csv',
        'manual' => 'manual',
        'demo' => 'demo',
        default => 'manual',
    };
}
/** Key metrics tile value, or the SHORT "Not available" (one line, so a
 * tile without data is the same height as a tile with a real value —
 * the reference grid). Used only in the Key metrics tiles. */
function metric_or_na($v, callable $fmt): string {
    return ($v === null || $v === '') ? '<span class="na">' . e(na_short()) . '</span>' : e($fmt($v));
}
/**
 * Site theme: 'light' (default) or 'dark'. Stored per workspace in the
 * settings table — it survives refresh/reload/reopen and applies on
 * every device the user signs in on — and mirrored in the is_theme
 * cookie so the login/setup pages (no workspace loaded) render in the
 * chosen theme too. The analytics board pages follow the same value:
 * light = white cards, black text, blue bars/curves; dark = black page,
 * #1c1c1e cards, #5aa9ff bars. There is ONE board template; the CSS
 * switches on the data-theme attribute (see app.css).
 */
function app_theme(): string {
    if (Auth::user() !== null) {
        $t = Settings::get('theme', '');
        if ($t === 'light' || $t === 'dark') return $t;
    }
    $c = $_COOKIE['is_theme'] ?? '';
    return ($c === 'dark' || $c === 'light') ? $c : 'light';
}
function today_utc(): string { return gmdate('Y-m-d'); }
function now_utc(): string { return gmdate('Y-m-d H:i:s'); }
