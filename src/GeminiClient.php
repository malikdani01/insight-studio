<?php
declare(strict_types=1);
// Gemini — the AI side of Insight Studio. Division of labour (user,
// 2026-12-03):
//   * Apify ONLY fetches public data from a TikTok link (title, views,
//     likes, comments, shares, saves, duration, posted date).
//   * Gemini does the AI work: when the user fills the Create form
//     PARTIALLY and clicks Generate AI, Gemini fills the remaining
//     sections and builds graphs/curves from the entered information.
//     Generate Graphs builds only the graphs/curves from entered info.
//
// What Gemini is NEVER asked for (and never allowed to return):
// traffic sources, gender, age, locations, search queries, top words —
// those are private owner-only TikTok Studio data. If the user did not
// enter them, they stay empty and their sections stay hidden. Gemini
// only ever fills curve/series tables (views-over-time, retention,
// likes timing) and the derived total-play-time helper
// (views × avg watch). Everything it fills is starter data, labelled
// "AI starter data — verify in Editor Mode, never TikTok-verified",
// and stays fully editable afterwards.
//
// Endpoint verified against Google's Gemini API docs
// (ai.google.dev/gemini-api/docs/text-generation and /api/generate-content):
//   POST https://generativelanguage.googleapis.com/v1beta/models/gemini-2.5-flash:generateContent
//   Header: x-goog-api-key: <key>  (the key is NOT put in the URL)
//   Body: {"contents":[{"parts":[{"text": "..."}]}], "generationConfig":{"responseMimeType":"application/json", ...}}
//   Reply text: candidates[0].content.parts[0].text
// No key = Generate AI / Generate Graphs fall back to the local starter
// formulas (BoardService::starterRetention / starterLikes) and say so.
final class GeminiClient {
    public const MODEL = 'gemini-2.5-flash';
    public const ENDPOINT = 'https://generativelanguage.googleapis.com/v1beta/models/gemini-2.5-flash:generateContent';
    public const ALLOWED_KEYS = ['series', 'retention', 'likes_series', 'total_play_time_s'];

    /**
     * Resolution order: Admin Panel form (settings table) first, then env
     * var. The $envKey parameter exists so tests can exercise the fallback
     * without touching the real environment.
     */
    public static function apiKey(?string $envKey = null): string {
        // fix341: is user ki apni key pehle (context set ho to),
        // warna Admin Panel settings, warna env — purana order.
        if (class_exists('UserApiKeys')) {
            $own = UserApiKeys::contextKey('gemini');
            if ($own !== '') return $own;
            // fix353: non-owner context mein apni key na ho to owner
            // ki system key par fallback NAHI — khaali key, taake us
            // ke credits kabhi na katein. Owner/admin par ye nahi.
            if (UserApiKeys::contextStrictOwnOnly()) return '';
        }
        $db = Settings::get('gemini_api_key');
        if ($db !== '') return $db;
        return $envKey ?? GEMINI_API_KEY;
    }

    /** Where the effective key comes from: 'database' | 'env' | 'none'. */
    public static function apiKeySource(): string {
        if (class_exists('UserApiKeys') && UserApiKeys::contextKey('gemini') !== '') return 'user';
        if (class_exists('UserApiKeys') && UserApiKeys::contextStrictOwnOnly()) return 'none'; // fix353
        if (Settings::get('gemini_api_key') !== '') return 'database';
        if (GEMINI_API_KEY !== '') return 'env';
        return 'none';
    }

    /** The only form in which a saved key is ever displayed: last 4 chars. */
    public static function maskedKey(): string {
        // fix341: user ki apni key ka koi hissa kabhi show nahi.
        if (class_exists('UserApiKeys') && UserApiKeys::contextKey('gemini') !== '') return '••••';
        $k = self::apiKey();
        if ($k === '') return '';
        return '••••' . substr($k, -4);
    }

    public static function configured(): bool {
        return self::apiKey() !== '';
    }

    /**
     * The ONLY data Gemini ever sees: the user's entered summary metrics
     * and the curve points they already entered. Audience breakdowns,
     * search queries, top words and location children are NEVER
     * included — Gemini is never asked about them at all.
     */
    public static function buildEnteredPayload(array $input): array {
        $m = $input['metrics'] ?? [];
        $pick = [];
        foreach (['views', 'likes', 'comments', 'shares', 'saves', 'avg_watch_time_s',
            'video_duration_s', 'new_followers', 'total_play_time_s', 'watched_full_pct',
            'avg_watched_pct', 'most_stopped_at', 'most_liked_at', 'total_viewers'] as $f) {
            if (isset($m[$f]) && $m[$f] !== '' && $m[$f] !== null) $pick[$f] = $m[$f];
        }
        $timed = function (array $rows): array {
            $out = [];
            foreach ($rows as $p) {
                if (($p['t'] ?? '') === '' || ($p['pct'] ?? '') === '') continue;
                $out[] = ['t' => $p['t'], 'pct' => $p['pct']];
            }
            return $out;
        };
        $series = [];
        foreach ($input['series'] ?? [] as $p) {
            if (trim((string)($p['label'] ?? '')) === '' || ($p['value'] ?? '') === '') continue;
            $series[] = ['label' => trim((string)$p['label']), 'value' => $p['value']];
        }
        $out = ['metrics' => $pick];
        if ($series) $out['series'] = $series;
        if ($timed($input['retention'] ?? [])) $out['retention'] = $timed($input['retention']);
        if ($timed($input['likes_series'] ?? [])) $out['likes_series'] = $timed($input['likes_series']);
        return $out;
    }

    /**
     * Strict prompt. The model must return ONLY a JSON object whose keys
     * are a subset of ALLOWED_KEYS. It must never invent traffic sources,
     * gender, age, locations, search queries or top words — those fields
     * do not exist in its input and must not appear in its output.
     */
    public static function buildPrompt(array $input): string {
        $entered = json_encode(self::buildEnteredPayload($input), JSON_UNESCAPED_SLASHES);
        return 'You are helping complete a TikTok video analytics board from the video owner\'s own numbers. '
            . 'The owner filled in SOME fields of a form; your job is to build smooth starter graphs/curves for the tables they left empty, using ONLY the numbers below. '
            . 'Return ONLY a JSON object, no other text. Allowed keys (use only the ones the owner left empty; omit any key you cannot build): series, retention, likes_series, total_play_time_s. '
            . 'Rules: '
            . '(1) retention is a list of {"t": seconds, "pct": 0-100} points from t=0 (100%) falling to 0% at the video duration; shape it from avg_watched_pct and most_stopped_at when given. '
            . '(2) likes_series is a list of {"t": seconds, "pct": 0-100} rising to 100% at most_liked_at then falling to 0% at the end. '
            . '(3) series (views over time) may ONLY be filled by interpolating between at least 2 points the owner already entered — if fewer than 2 points were entered, OMIT series entirely, never invent a trend. Each point is {"label": "as entered", "value": views}. '
            . '(4) total_play_time_s may only be views multiplied by avg_watch_time_s when both were entered and it was left empty. '
            . '(5) NEVER invent traffic sources, gender, age, locations, search queries or top words. Do not include any key other than the allowed keys above. '
            . 'If you cannot build a curve from the numbers given, omit that key. '
            . 'ENTERED DATA (JSON): ' . $entered . ' END ENTERED DATA';
    }

    public static function buildRequestBody(array $input): array {
        return [
            'contents' => [['parts' => [['text' => self::buildPrompt($input)]]]],
            'generationConfig' => [
                'responseMimeType' => 'application/json',
                'temperature' => 0.2,
                'maxOutputTokens' => 2048,
            ],
        ];
    }

    /**
     * Validate a decoded Gemini JSON object. Returns a list of errors
     * (empty = valid). Only ALLOWED_KEYS may appear; every point must be
     * in range and every time within the video duration when known.
     */
    public static function validateCurves(array $data, ?float $duration): array {
        $errs = [];
        foreach (array_keys($data) as $k) {
            if (!in_array($k, self::ALLOWED_KEYS, true)) $errs[] = 'Forbidden key in AI response: ' . $k . '.';
        }
        if ($errs) return $errs;
        foreach ($data['series'] ?? [] as $p) {
            if (!is_array($p) || trim((string)($p['label'] ?? '')) === '' || !isset($p['value'])
                || !is_numeric($p['value']) || (float)$p['value'] < 0) {
                $errs[] = 'AI views-over-time points must have a label and a value ≥ 0.';
                break;
            }
        }
        foreach (['retention', 'likes_series'] as $kind) {
            foreach ($data[$kind] ?? [] as $p) {
                if (!is_array($p) || !isset($p['t']) || !isset($p['pct'])
                    || !is_numeric($p['t']) || !is_numeric($p['pct'])) {
                    $errs[] = 'AI ' . $kind . ' points must be numbers.';
                    break;
                }
                if ((float)$p['t'] < 0 || ($duration !== null && $duration > 0 && (float)$p['t'] > $duration)) {
                    $errs[] = 'AI ' . $kind . ' time is beyond the video duration.';
                    break;
                }
                if ((float)$p['pct'] < 0 || (float)$p['pct'] > 100) {
                    $errs[] = 'AI ' . $kind . ' % must be 0–100.';
                    break;
                }
            }
        }
        if (isset($data['total_play_time_s'])
            && (!is_numeric($data['total_play_time_s']) || (float)$data['total_play_time_s'] < 0)) {
            $errs[] = 'AI total play time must be a number ≥ 0.';
        }
        return $errs;
    }

    /**
     * Parse a raw Gemini generateContent response body. Returns
     * ['ok'=>bool, 'data'=>?array, 'error'=>?string]. Any structural
     * problem, non-JSON text, forbidden key or out-of-range value is a
     * failure — the caller falls back to the local starter formulas and
     * never saves the bad data.
     */
    public static function parseResponse(string $raw, ?float $duration): array {
        $env = json_decode($raw, true);
        if (!is_array($env)) return ['ok' => false, 'error' => 'gemini_bad_json'];
        $text = $env['candidates'][0]['content']['parts'][0]['text'] ?? null;
        if (!is_string($text) || trim($text) === '') {
            return ['ok' => false, 'error' => 'gemini_empty_response'];
        }
        $text = trim($text);
        $text = preg_replace('/^```(?:json)?\s*/i', '', $text);
        $text = preg_replace('/\s*```$/', '', $text);
        $data = json_decode(trim($text), true);
        if (!is_array($data)) return ['ok' => false, 'error' => 'gemini_bad_json'];
        $errs = self::validateCurves($data, $duration);
        if ($errs) return ['ok' => false, 'error' => 'gemini_invalid: ' . implode(' ', $errs)];
        return ['ok' => true, 'data' => $data];
    }

    /**
     * Build the AI fill for a normalized create-form input.
     * $mode: 'ai' (curves + derived total play) or 'graphs' (curves only).
     * $http: optional callable (string $url, string $body): array{0:int HTTP code, 1:string body}
     * for tests; the default transport is curl with a 20s timeout.
     * Returns ['source'=>'gemini'|'local-nokey'|'local-failed'|'none',
     * 'data'=>[retention, likes, series, total_play_time_s?],
     * 'notes'=>[plain curve names], 'error'=>?string].
     * Only tables the user left empty are ever filled.
     */
    public static function completeCurves(array $input, string $mode, ?callable $http = null): array {
        $m = $input['metrics'] ?? [];
        $dur = (isset($m['video_duration_s']) && $m['video_duration_s'] !== '' && $m['video_duration_s'] !== null)
            ? (float)$m['video_duration_s'] : null;
        $has = function (array $rows, string $k1, string $k2): bool {
            foreach ($rows as $r) {
                if (($r[$k1] ?? '') !== '' && ($r[$k2] ?? '') !== '') return true;
            }
            return false;
        };
        $want = [
            'retention' => !$has($input['retention'] ?? [], 't', 'pct'),
            'likes_series' => !$has($input['likes_series'] ?? [], 't', 'pct'),
            'series' => !$has($input['series'] ?? [], 'label', 'value'),
            'total_play_time_s' => $mode === 'ai'
                && (($m['total_play_time_s'] ?? '') === '' || ($m['total_play_time_s'] ?? null) === null)
                && isset($m['views'], $m['avg_watch_time_s'])
                && $m['views'] !== '' && $m['avg_watch_time_s'] !== '',
        ];
        if (!$want['retention'] && !$want['likes_series'] && !$want['series'] && !$want['total_play_time_s']) {
            return ['source' => 'none', 'data' => [], 'notes' => []];
        }
        $local = function () use ($input, $want, $m, $dur): array {
            $data = [];
            $notes = [];
            if ($dur && $dur > 0) {
                if ($want['retention'] && isset($m['avg_watched_pct']) && $m['avg_watched_pct'] !== '' && $m['avg_watched_pct'] !== null) {
                    $data['retention'] = BoardService::starterRetention($dur, (float)$m['avg_watched_pct'], $m['most_stopped_at'] ?? null);
                    $notes[] = 'starter retention curve';
                }
                if ($want['likes_series'] && trim((string)($m['most_liked_at'] ?? '')) !== '') {
                    $data['likes_series'] = BoardService::starterLikes($dur, (string)$m['most_liked_at']);
                    $notes[] = 'starter likes curve';
                }
                // Shares timing is never filled: real TikTok Studio
                // has no Shares graph, so no starter shares curve is
                // ever built (Round 33).
            }
            if ($want['total_play_time_s']) {
                $data['total_play_time_s'] = (float)$m['views'] * (float)$m['avg_watch_time_s'];
                $notes[] = 'total play time';
            }
            return ['data' => $data, 'notes' => $notes];
        };
        if (!self::configured()) {
            $l = $local();
            return ['source' => 'local-nokey', 'data' => $l['data'], 'notes' => $l['notes']];
        }
        $http = $http ?? function (string $url, string $body): array {
            $ch = curl_init($url);
            curl_setopt_array($ch, [
                CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 20,
                CURLOPT_POST => true, CURLOPT_POSTFIELDS => $body,
                CURLOPT_HTTPHEADER => ['Content-Type: application/json', 'x-goog-api-key: ' . self::apiKey()],
            ]);
            $raw = curl_exec($ch);
            $code = (int)curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
            curl_close($ch);
            return [$code, $raw === false ? '' : (string)$raw];
        };
        [$code, $raw] = $http(self::ENDPOINT, json_encode(self::buildRequestBody($input)));
        if ($code < 200 || $code >= 300) {
            $l = $local();
            return ['source' => 'local-failed', 'data' => $l['data'], 'notes' => $l['notes'], 'error' => 'gemini_http_' . $code];
        }
        $parsed = self::parseResponse($raw, $dur);
        if (!$parsed['ok']) {
            $l = $local();
            return ['source' => 'local-failed', 'data' => $l['data'], 'notes' => $l['notes'], 'error' => $parsed['error']];
        }
        // Keep only what the user left empty — Gemini must never
        // overwrite an entered curve, and never fill a forbidden field.
        $data = [];
        $notes = [];
        $names = ['retention' => 'starter retention curve', 'likes_series' => 'starter likes curve',
            'series' => 'views-over-time curve',
            'total_play_time_s' => 'total play time'];
        foreach (['retention', 'likes_series', 'series', 'total_play_time_s'] as $k) {
            if (!$want[$k] || !isset($parsed['data'][$k])) continue;
            if ($k === 'total_play_time_s') {
                $data[$k] = (float)$parsed['data'][$k];
            } elseif ($k === 'series') {
                $pts = [];
                foreach ($parsed['data'][$k] as $p) $pts[] = ['label' => (string)$p['label'], 'value' => (float)$p['value']];
                if ($pts) $data[$k] = $pts;
            } else {
                $pts = [];
                foreach ($parsed['data'][$k] as $p) $pts[] = ['t' => (float)$p['t'], 'pct' => (float)$p['pct']];
                if ($pts) $data[$k] = $pts;
            }
            if (isset($data[$k])) $notes[] = $names[$k];
        }
        if (!$notes) {
            // Gemini returned nothing usable — local fallback.
            $l = $local();
            return ['source' => 'local-failed', 'data' => $l['data'], 'notes' => $l['notes'], 'error' => 'gemini_empty_fill'];
        }
        return ['source' => 'gemini', 'data' => $data, 'notes' => $notes];
    }
    /* fix278 Auto Fill Graph: one graph at a time. Gemini builds an
       organic realistic curve from the entered dates/quantities; entered
       labelled anchors stay exact, inserted points carry EMPTY labels
       (first/last labelled dates keep showing, fix275/276). No key or
       any Gemini failure = local organic generation, button always
       works. Result only fills editor rows; user adjusts then Saves. */
    public static function parseQty278($v): ?float {
        if (is_numeric($v)) return (float)$v;
        $s = trim(str_replace([',','%'], '', (string)$v));
        if ($s === '' || !preg_match('/^-?\d+(?:\.\d+)?([kKmM])?$/', $s, $m)) return null;
        $n = (float)$s;
        if (!empty($m[1])) $n *= (strtolower($m[1]) === 'k' ? 1000 : 1000000);
        return $n;
    }
    public static function localAutoFill(string $kind, array $points, array $context = []): array {
        $pct = in_array($kind, ['retention','likes_series','trend_watched_full'], true);
        $timed = in_array($kind, ['retention','likes_series'], true);
        $anchors = [];
        foreach ($points as $p) {
            $v = self::parseQty278($p['value'] ?? '');
            if ($v === null) continue;
            $anchors[] = ['label' => trim((string)($p['label'] ?? '')), 'value' => $pct ? max(0,min(100,$v)) : $v];
        }
        if (count($anchors) < 2) {
            $total = self::parseQty278($context['total'] ?? '') ?? ($anchors[0]['value'] ?? 100);
            $n = 13; $out = [];
            $first = $anchors[0]['label'] ?? ''; $last = $anchors[count($anchors)-1]['label'] ?? '';
            $dur = self::parseQty278($context['duration'] ?? '') ?? 30;
            for ($i=0;$i<$n;$i++) {
                $x = $i/($n-1);
                if ($kind === 'retention') $v = 100*pow(1-$x, 1.6) + 4*sin($x*9)*(1-$x);
                elseif ($kind === 'likes_series') $v = 100*exp(-pow(($x-0.35)/0.30,2)) + 3*sin($x*11);
                else { $w = 0.35 + 1.5*pow($x,1.7) + 0.18*sin($x*12.6); $v = $total/$n*$w/0.95; }
                $lab = $timed ? (string)round($dur*$x,1) : ($i===0?$first:($i===$n-1?$last:''));
                $out[] = ['label'=>$lab,'value'=>round($pct?max(0,min(100,$v)):max(0,$v),2)];
            }
            return $out;
        }
        $target = min(31, max(13, count($anchors)*2-1));
        $pts = $anchors;
        $seed = 0; foreach ($anchors as $a) $seed += (int)round(abs($a['value'])*7);
        $guard = 0;
        while (count($pts) < $target && $guard++ < 80) {
            // split the segment with the biggest value jump first
            $bi = 0; $bd = -1;
            for ($i=0;$i<count($pts)-1;$i++) { $d=abs($pts[$i+1]['value']-$pts[$i]['value']); if($d>$bd){$bd=$d;$bi=$i;} }
            $a=$pts[$bi]; $b=$pts[$bi+1];
            $wig = sin(($seed+$bi*3+count($pts))*1.7) * (abs($b['value']-$a['value'])*0.08 + max(1,abs($b['value']))*0.012);
            $v = ($a['value']+$b['value'])/2 + $wig;
            if ($pct) $v=max(0,min(100,$v)); elseif ($kind!=='followers_net') $v=max(0,$v);
            $lab='';
            if ($timed) { $ta=self::parseQty278($a['label']); $tb=self::parseQty278($b['label']);
                if($ta!==null&&$tb!==null) $lab=(string)round(($ta+$tb)/2,1); }
            array_splice($pts,$bi+1,0,[['label'=>$lab,'value'=>round($v,2)]]);
        }
        return $pts;
    }
    public static function autoFillGraph(string $kind, array $points, array $context = [], ?callable $http = null): array {
        $local = self::localAutoFill($kind,$points,$context);
        if (!self::configured()) return ['source'=>'local','points'=>$local];
        $target = count($local);
        $prompt = 'You build ONE organic, realistic TikTok analytics graph, as perfect as possible, from the owner entered dates and quantities. '
          .'Return ONLY JSON {"points":[{"label":"...","value":123}]} with exactly '.$target.' points. '
          .'Rules: preserve every entered point that has a non-empty label EXACTLY (same label, same value) in the same order; inserted points between them must have label "" (empty) so only first/last entered dates show; never invent dates. '
          .'Shape must look organic like real views/likes/shares/saves growth: smooth overall trend matching entered quantities, small natural ups and downs, no straight lines, no wild spikes. '
          .($kind==='retention'?'Retention: start near 100%, steep early drop, then flatten; values 0-100, labels are seconds. ':'')
          .($kind==='likes_series'?'Likes timing: rise to a peak then fall; values 0-100, labels are seconds. ':'')
          .'Graph kind: '.$kind.'. Context: '.json_encode($context).'. Entered points: '.json_encode($points);
        $body = json_encode(['contents'=>[['parts'=>[['text'=>$prompt]]]],
            'generationConfig'=>['responseMimeType'=>'application/json','temperature'=>0.35,'maxOutputTokens'=>2048]]);
        $http = $http ?? function (string $url, string $body): array {
            $ch=curl_init($url); curl_setopt_array($ch,[CURLOPT_RETURNTRANSFER=>true,CURLOPT_TIMEOUT=>20,
              CURLOPT_POST=>true,CURLOPT_POSTFIELDS=>$body,
              CURLOPT_HTTPHEADER=>['Content-Type: application/json','x-goog-api-key: '.self::apiKey()]]);
            $raw=curl_exec($ch); $code=(int)curl_getinfo($ch,CURLINFO_RESPONSE_CODE); curl_close($ch);
            return [$code,$raw===false?'':(string)$raw];
        };
        try { [$code,$raw]=$http(self::ENDPOINT,$body); } catch (Throwable $e) { return ['source'=>'local','points'=>$local]; }
        if ($code<200||$code>=300) return ['source'=>'local','points'=>$local];
        $env=json_decode((string)$raw,true);
        $text=$env['candidates'][0]['content']['parts'][0]['text']??null;
        if(!is_string($text)) return ['source'=>'local','points'=>$local];
        $text=preg_replace('/^```(?:json)?\s*/i','',trim($text)); $text=preg_replace('/\s*```$/','',$text);
        $data=json_decode(trim($text),true);
        $pts=[];
        foreach (($data['points']??[]) as $p) { $v=self::parseQty278($p['value']??''); if($v===null) continue;
            $pts[]=['label'=>trim((string)($p['label']??'')),'value'=>round($v,2)]; }
        if (count($pts)<8) return ['source'=>'local','points'=>$local];
        // entered first/last labelled dates always win (fix276)
        $lab=array_values(array_filter($points,fn($p)=>trim((string)($p['label']??''))!==''));
        if($lab){$pts[0]['label']=trim((string)$lab[0]['label']);$pts[count($pts)-1]['label']=trim((string)$lab[count($lab)-1]['label']);}
        if(in_array($kind,['retention','likes_series'],true)) foreach($pts as &$p)$p['value']=max(0,min(100,$p['value']));
        return ['source'=>'gemini','points'=>$pts];
    }
}
