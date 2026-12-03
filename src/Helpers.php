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
    $_SESSION['flash'][] = ['type' => $type, 'msg' => $msg];
}
function flashes(): array {
    $f = $_SESSION['flash'] ?? [];
    unset($_SESSION['flash']);
    return $f;
}
function fmt_num($v): string {
    if ($v === null || $v === '') return '—';
    if ($v >= 1000) return number_format($v / 1000, 1) . 'k';
    return (string)(int)$v;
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
function fmt_play_time($s): string {
    if ($s === null || $s === '') return '—';
    $s = (int)$s;
    $d = intdiv($s, 86400); $s %= 86400;
    $h = intdiv($s, 3600); $s %= 3600;
    $m = intdiv($s, 60);
    return $d > 0 ? "{$d}d:{$h}h:{$m}m" : "{$h}h:{$m}m:" . str_pad((string)($s % 60), 2, '0', STR_PAD_LEFT);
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
    if (preg_match('/^(-?\d+(\.\d+)?)(%|s)$/', $s, $mm)) return (float)$mm[1];
    // k / M / B suffix ("5k", "1.4M").
    if (preg_match('/^(-?\d+(\.\d+)?)([kKmMbB])$/', $s, $mm)) {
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
/** Seconds -> "M:SS", e.g. 7 -> "0:07". */
function fmt_mmss($s): string {
    if ($s === null || $s === '') return '—';
    $s = (float)$s;
    return (int)floor($s / 60) . ':' . str_pad((string)((int)$s % 60), 2, '0', STR_PAD_LEFT);
}
/** Per-field provenance label. Manual values are never called verified/fetched. */
function provenance_label(string $source): string {
    return match ($source) {
        'fetched' => 'Fetched from TikTok',
        'manual' => "Manual entry — from user's own TikTok Studio record",
        'corrected' => "Manual entry — corrected from user's own TikTok Studio record",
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
function metric_or_na($v, callable $fmt): string {
    return ($v === null || $v === '') ? '<span class="na">' . e(na()) . '</span>' : e($fmt($v));
}
function today_utc(): string { return gmdate('Y-m-d'); }
function now_utc(): string { return gmdate('Y-m-d H:i:s'); }
