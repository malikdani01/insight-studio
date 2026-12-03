<?php
declare(strict_types=1);
// CSV import for the user's own TikTok Studio export.
// Columns (see docs/csv-template.csv): title, description, video_url,
// views, likes, comments, shares, saves, avg_watch_time_s,
// video_duration_s, new_followers, total_play_time_s, watched_full_pct,
// most_stopped_at, most_liked_at, period_start, period_end,
// time_series (label:value;label:value), gender, age, location, traffic,
// viewer_type (label:pct;label:pct), top_words (word:count;...),
// Phase 2: retention, likes_series, shares_series (seconds:pct;...),
// search_queries (query:pct;...), location_children
// (Country>City:pct;...), total_viewers, total_viewers_delta.
// (No eligibility_notice column: the notice is not analytics and is
// never stored or shown — user reversal, 2026-12-03.)
// Audience/time-series columns are optional and are only stored when the
// user's own export actually contains them — never auto-generated.
final class CsvImport {
    public const HEADERS = [
        'title','description','video_url','views','likes','comments','shares','saves',
        'avg_watch_time_s','video_duration_s','new_followers','total_play_time_s',
        'watched_full_pct','most_stopped_at','most_liked_at','period_start','period_end',
        'time_series','gender','age','location','traffic','viewer_type','top_words',
        'retention','likes_series','shares_series','search_queries','location_children',
        'total_viewers','total_viewers_delta',
    ];
    private const NUMERIC = ['views','likes','comments','shares','saves','new_followers','total_play_time_s','total_viewers'];

    /** @return array{rows:array,errors:array} */
    public static function parse(string $content): array {
        $rows = []; $errors = [];
        $lines = preg_split('/\r\n|\r|\n/', trim($content));
        if (!$lines || $lines[0] === '') return ['rows' => [], 'errors' => ['The file is empty.']];
        $header = array_map(fn($h) => strtolower(trim($h)), str_getcsv(array_shift($lines)));
        foreach (['title'] as $req) {
            if (!in_array($req, $header, true)) $errors[] = "Missing required column: {$req}.";
        }
        if ($errors) return ['rows' => [], 'errors' => $errors];
        foreach ($lines as $i => $line) {
            if (trim($line) === '') continue;
            $vals = str_getcsv($line);
            if (count($vals) !== count($header)) {
                $errors[] = 'Row ' . ($i + 2) . ': column count does not match the header.';
                continue;
            }
            $row = array_combine($header, $vals);
            $row = array_map(fn($v) => is_string($v) ? trim($v) : $v, $row);
            // Missing optional columns default to empty (never undefined).
            $row += array_fill_keys(self::HEADERS, '');
            $rowErrs = [];
            if ($row['title'] === '') $rowErrs[] = 'title is required';
            foreach (self::NUMERIC as $f) {
                if ($row[$f] !== '' && $row[$f] !== null && !is_numeric($row[$f])) $rowErrs[] = "{$f} must be a number";
                if (is_numeric($row[$f] ?? null) && (float)$row[$f] < 0) $rowErrs[] = "{$f} cannot be negative";
            }
            foreach (['avg_watch_time_s','video_duration_s','watched_full_pct'] as $f) {
                if (($row[$f] ?? '') !== '' && !is_numeric($row[$f])) $rowErrs[] = "{$f} must be a number";
            }
            foreach (['period_start','period_end'] as $f) {
                if (($row[$f] ?? '') !== '' && !preg_match('/^\d{4}-\d{2}-\d{2}$/', $row[$f])) {
                    $rowErrs[] = "{$f} must be YYYY-MM-DD";
                }
            }
            foreach (['most_stopped_at','most_liked_at'] as $f) {
                if (($row[$f] ?? '') !== '' && !preg_match('/^\d+:\d{2}$/', $row[$f])) {
                    $rowErrs[] = "{$f} must be M:SS";
                }
            }
            foreach (['gender','age','location','traffic','viewer_type'] as $f) {
                if (($row[$f] ?? '') !== '' && self::parsePairs($row[$f]) === null) {
                    $rowErrs[] = "{$f} must be label:pct pairs separated by ;";
                }
            }
            if (($row['time_series'] ?? '') !== '' && self::parseSeries($row['time_series']) === null) {
                $rowErrs[] = 'time_series must be label:value pairs separated by ;';
            }
            foreach (['retention','likes_series','shares_series'] as $f) {
                if (($row[$f] ?? '') !== '' && self::parseTimed($row[$f]) === null) {
                    $rowErrs[] = "{$f} must be seconds:pct pairs separated by ; (e.g. 0:100;7:18)";
                }
            }
            if (($row['search_queries'] ?? '') !== '' && self::parsePairs($row['search_queries']) === null) {
                $rowErrs[] = 'search_queries must be query:pct pairs separated by ;';
            }
            if (($row['location_children'] ?? '') !== '' && self::parseLocationChildren($row['location_children']) === null) {
                $rowErrs[] = 'location_children must be Country>City:pct pairs separated by ;';
            }
            if (($row['total_viewers_delta'] ?? '') !== '' && !is_numeric($row['total_viewers_delta'])) {
                $rowErrs[] = 'total_viewers_delta must be a number';
            }
            if ($rowErrs) { $errors[] = 'Row ' . ($i + 2) . ': ' . implode('; ', $rowErrs); continue; }
            $rows[] = $row;
        }
        return ['rows' => $rows, 'errors' => $errors];
    }

    /** "Label:12.5;Other:3" -> [['label'=>..,'pct'=>..], ...] or null on bad input. */
    public static function parsePairs(string $s): ?array {
        $out = [];
        foreach (explode(';', $s) as $part) {
            $part = trim($part);
            if ($part === '') continue;
            $kv = explode(':', $part, 2);
            if (count($kv) !== 2 || trim($kv[0]) === '' || !is_numeric(trim($kv[1]))) return null;
            $out[] = ['label' => trim($kv[0]), 'pct' => (float)trim($kv[1])];
        }
        return $out;
    }
    public static function parseSeries(string $s): ?array {
        $out = [];
        foreach (explode(';', $s) as $part) {
            $part = trim($part);
            if ($part === '') continue;
            $kv = explode(':', $part, 2);
            if (count($kv) !== 2 || trim($kv[0]) === '' || !is_numeric(trim($kv[1]))) return null;
            $out[] = ['label' => trim($kv[0]), 'value' => (float)trim($kv[1])];
        }
        return $out;
    }
    /** "0:100;7:18;27:2" -> [['t'=>0,'pct'=>100], ...] or null on bad input. */
    public static function parseTimed(string $s): ?array {
        $out = [];
        foreach (explode(';', $s) as $part) {
            $part = trim($part);
            if ($part === '') continue;
            $kv = explode(':', $part, 2);
            if (count($kv) !== 2 || !is_numeric(trim($kv[0])) || !is_numeric(trim($kv[1]))) return null;
            $t = (float)trim($kv[0]); $pct = (float)trim($kv[1]);
            if ($t < 0 || $pct < 0 || $pct > 100) return null;
            $out[] = ['t' => $t, 'pct' => $pct];
        }
        return $out;
    }
    /** "United States>Austin:8.0;United States>Atlanta:2.3" -> rows or null. */
    public static function parseLocationChildren(string $s): ?array {
        $out = [];
        foreach (explode(';', $s) as $part) {
            $part = trim($part);
            if ($part === '') continue;
            $gt = strpos($part, '>');
            $colon = strrpos($part, ':');
            if ($gt === false || $colon === false || $colon <= $gt) return null;
            $parent = trim(substr($part, 0, $gt));
            $label = trim(substr($part, $gt + 1, $colon - $gt - 1));
            $pct = trim(substr($part, $colon + 1));
            if ($parent === '' || $label === '' || !is_numeric($pct)) return null;
            $out[] = ['parent' => $parent, 'label' => $label, 'pct' => (float)$pct];
        }
        return $out;
    }
    public static function parseWords(string $s): array {
        $out = [];
        foreach (explode(';', $s) as $part) {
            $part = trim($part);
            if ($part === '') continue;
            $kv = explode(':', $part, 2);
            $out[] = ['word' => trim($kv[0]), 'cnt' => isset($kv[1]) && is_numeric($kv[1]) ? (int)$kv[1] : 1];
        }
        return $out;
    }
    public static function template(): string {
        return implode(',', self::HEADERS) . "\n"
            . "My video,Notes about this video,https://www.tiktok.com/@me/video/123,5000,300,45,120,89,21,26,12,450000,35,0:07,0:26,2026-11-29,2026-11-29,\"5h:800;10h:1200;22h:1300\",\"Male:54.3;Female:45.7\",\"18-24:56.7;25-34:23.2\",\"Pakistan:100\",\"For You:85.5;Search:0.5\",\"New viewers:52.8;Returning viewers:47.2\",\"great:12;love:8\",\"0:100;7:18;11:10;27:2\",\"0:82;9:0\",\"\",\"romantic videos best romance:6.6;love:1.1\",\"United States>Austin:8.0\",4800,928\n";
    }
}
