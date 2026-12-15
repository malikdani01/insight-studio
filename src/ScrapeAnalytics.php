<?php
declare(strict_types=1);
// fix217: maximum PUBLIC TikTok scraping helpers + free-cap budget guard.
// Public actors can return profile/video counts, captions, hashtags,
// music, covers, subtitles and comments. They cannot return owner-only
// TikTok Studio analytics (retention, traffic, demographics, unique
// viewers, most-active times); those remain Temporary/editor-corrected.
final class ScrapeAnalytics {
    public const PROFILE_ACTOR = 'clockworks/tiktok-profile-scraper';
    public const COMMENTS_ACTOR = 'clockworks/tiktok-comments-scraper';
    public const NOVI_ACTOR = 'novi/tiktok-user-info-api';

    public static function monthlyCapUsd(): float {
        $v = function_exists('envv') ? (float)envv('APIFY_MONTHLY_CAP_USD', '4.50') : 4.50;
        return max(0.0, min(4.90, $v > 0 ? $v : 4.50));
    }
    public static function ledger(): array {
        $month = gmdate('Y-m');
        $raw = Settings::get('apify_budget_ledger');
        $d = $raw !== '' ? json_decode($raw, true) : null;
        if (!is_array($d) || ($d['month'] ?? '') !== $month) {
            return ['month' => $month, 'spent_usd' => 0.0, 'runs' => 0];
        }
        return ['month' => $month, 'spent_usd' => (float)($d['spent_usd'] ?? 0), 'runs' => (int)($d['runs'] ?? 0)];
    }
    public static function reserve(float $estimateUsd): bool {
        if ($estimateUsd <= 0) return true;
        $l = self::ledger();
        if ($l['spent_usd'] + $estimateUsd > self::monthlyCapUsd() + 0.000001) return false;
        $l['spent_usd'] = round($l['spent_usd'] + $estimateUsd, 6);
        $l['runs']++;
        Settings::set('apify_budget_ledger', json_encode($l));
        return true;
    }
    public static function reconcile(float $estimateUsd, ?float $actualUsd): void {
        if ($actualUsd === null || $actualUsd < 0) return;
        $l = self::ledger();
        $l['spent_usd'] = round(max(0.0, $l['spent_usd'] - $estimateUsd + min($actualUsd, $estimateUsd)), 6);
        Settings::set('apify_budget_ledger', json_encode($l));
    }
    public static function estimate(string $actorId, array $input): float {
        $a = strtolower($actorId);
        if (str_contains($a, 'comments')) {
            $posts = max(1, count((array)($input['postURLs'] ?? [])));
            $per = max(1, (int)($input['commentsPerPost'] ?? 10));
            return 0.001 + $posts * $per * 0.00125;
        }
        if (str_contains($a, 'novi')) return 0.006;
        if (str_contains($a, 'profile-scraper')) return 0.001 + 25 * 0.003;
        if (isset($input['profiles'])) return 0.001 + 25 * 0.0037;
        return 0.006;
    }
    public static function runCap(string $actorId, array $input): float {
        // Slight headroom over estimate; Apify stops the run at this cap.
        return round(self::estimate($actorId, $input) * 1.25 + 0.002, 4);
    }

    private static function empty($v): bool { return $v === null || $v === '' || $v === []; }

    public static function mergeProfile(array $primary, array $extra): array {
        foreach (['username','display_name','bio','avatar_url','following','followers','likes','video_count','verified','region','category','bio_link'] as $k) {
            if (self::empty($primary[$k] ?? null) && !self::empty($extra[$k] ?? null)) $primary[$k] = $extra[$k];
        }
        $videos = is_array($primary['videos'] ?? null) ? $primary['videos'] : [];
        $byId = [];
        foreach ($videos as $i => $v) if (is_array($v) && !empty($v['video_id'])) $byId[(string)$v['video_id']] = $i;
        foreach ((array)($extra['videos'] ?? []) as $ev) {
            if (!is_array($ev)) continue;
            $id = (string)($ev['video_id'] ?? '');
            if ($id !== '' && isset($byId[$id])) {
                $i = $byId[$id];
                foreach ($ev as $k => $v) {
                    if (self::empty($videos[$i][$k] ?? null) && !self::empty($v)) $videos[$i][$k] = $v;
                    elseif (in_array($k, ['hashtags','mentions','top_words','comments_sample'], true) && is_array($v)) {
                        $videos[$i][$k] = array_values(array_unique(array_merge((array)($videos[$i][$k] ?? []), $v)));
                    }
                }
            } elseif ($id === '' && array_filter($videos, fn($v)=>is_array($v) && ($v['title']??'')===($ev['title']??'') && ($v['posted_at']??null)===($ev['posted_at']??null))) {
                continue;
            } elseif (count($videos) < 25) {
                $videos[] = $ev;
                if ($id !== '') $byId[$id] = count($videos) - 1;
            }
        }
        $primary['videos'] = array_slice($videos, 0, 25);
        return $primary;
    }

    public static function hashtags(string $text, array $raw = []): array {
        $out = [];
        foreach ($raw as $h) {
            $name = is_array($h) ? (string)($h['name'] ?? $h['title'] ?? '') : (string)$h;
            $name = trim(ltrim($name, '#'));
            if ($name !== '') $out[] = $name;
        }
        if (preg_match_all('/#([\p{L}\p{N}_]+)/u', $text, $m)) $out = array_merge($out, $m[1]);
        return array_slice(array_values(array_unique(array_map('mb_strtolower', $out))), 0, 30);
    }
    public static function topWords(array $texts, int $limit = 10): array {
        $stop = array_flip(['the','and','for','you','your','with','this','that','from','are','was','were','have','has','not','but','all','can','will','just','like','love','video','tiktok','fyp','foryou','viral','hai','hain','aur','kya','nahi','mera','meri','karo','kar','bhi','tha','thi']);
        $counts = [];
        foreach ($texts as $text) {
            $parts = preg_split('/[^\p{L}\p{N}]+/u', mb_strtolower((string)$text)) ?: [];
            foreach ($parts as $w) {
                if (mb_strlen($w) < 3 || isset($stop[$w]) || is_numeric($w)) continue;
                $counts[$w] = ($counts[$w] ?? 0) + 1;
            }
        }
        arsort($counts);
        $out = [];
        foreach (array_slice($counts, 0, $limit, true) as $w => $c) $out[] = ['word' => $w, 'cnt' => (int)$c];
        return $out;
    }
    public static function mapComments(array $items): array {
        $byVideo = [];
        foreach ($items as $it) {
            if (!is_array($it)) continue;
            $vid = (string)($it['videoId'] ?? $it['awemeId'] ?? $it['aweme_id'] ?? '');
            $url = (string)($it['videoWebUrl'] ?? $it['postUrl'] ?? $it['videoUrl'] ?? '');
            if ($vid === '' && preg_match('#/video/(\d+)#', $url, $m)) $vid = $m[1];
            $text = trim((string)($it['text'] ?? $it['comment'] ?? $it['content'] ?? ''));
            if ($vid === '' || $text === '') continue;
            $byVideo[$vid][] = [
                'text' => mb_substr($text, 0, 300),
                'likes' => is_numeric($it['diggCount'] ?? $it['likes'] ?? null) ? (int)($it['diggCount'] ?? $it['likes']) : 0,
                'author' => (string)($it['uniqueId'] ?? $it['author'] ?? $it['user']['uniqueId'] ?? ''),
                'region' => strtoupper((string)($it['region'] ?? $it['user']['region'] ?? '')),
                'avatar' => (string)($it['avatar'] ?? $it['user']['avatar'] ?? $it['user']['avatarThumb'] ?? ''),
                'date' => (string)($it['createTimeISO'] ?? $it['date'] ?? ''),
            ];
        }
        foreach ($byVideo as &$rows) usort($rows, fn($a,$b) => $b['likes'] <=> $a['likes']);
        return $byVideo;
    }
    public static function attachComments(array $profile, array $byVideo): array {
        foreach (($profile['videos'] ?? []) as $i => $v) {
            $rows = $byVideo[(string)($v['video_id'] ?? '')] ?? [];
            if (!$rows) continue;
            $profile['videos'][$i]['comments_sample'] = array_slice($rows, 0, 10);
            $profile['videos'][$i]['top_words'] = self::topWords(array_column($rows, 'text'));
        }
        return $profile;
    }

    private static function fmt(float $v): string {
        if (abs($v) >= 1000000) return rtrim(rtrim(number_format($v/1000000,1,'.',''),'0'),'.') . 'M';
        if (abs($v) >= 1000) return rtrim(rtrim(number_format($v/1000,1,'.',''),'0'),'.') . 'K';
        return number_format($v, 0);
    }
    private static function tile(string $label, float $raw, float $prev, bool $full = false): array {
        $delta = $raw - $prev;
        $pct = $prev > 0 ? $delta / $prev * 100 : ($raw > 0 ? 100.0 : 0.0);
        return ['label'=>$label,'display'=>$full?number_format($raw):self::fmt($raw),'raw'=>(int)round($raw),
            'delta_abs'=>($delta>=0?'+':'-') . ($full?number_format(abs($delta)):self::fmt(abs($delta))),
            'delta_pct'=>($pct>=0?'+':'') . rtrim(rtrim(number_format($pct,1,'.',''),'0'),'.') . '%',
            'dir'=>$delta>=0?'up':'down'];
    }
    private static function axis(float $max): array {
        if ($max <= 0) return ['3','2','1'];
        $third = ceil($max * 8 / 7 / 3);
        return [self::fmt($third*3), self::fmt($third*2), self::fmt($third)];
    }

    /** Derived analytics from public video rows; templates keep private sections Temporary. */
    public static function deriveProfile(array $profile, array $templates, ?int $now = null): array {
        $now = $now ?? time();
        $videos = array_values(array_filter((array)($profile['videos'] ?? []), fn($v)=>is_array($v) && empty($v['temp'])));
        $out = ['studio'=>null,'blobs'=>[]];
        if (!$videos) return $out;
        $ranges = ['7d'=>7,'28d'=>28,'60d'=>60,'365d'=>365];
        foreach ($ranges as $range=>$days) {
            $start = strtotime(date('Y-m-d', $now) . ' -' . ($days-1) . ' days');
            $prevStart = $start - $days*86400;
            $sum = ['views'=>0,'likes'=>0,'comments'=>0,'shares'=>0,'saves'=>0];
            $prev = $sum; $series = [];
            foreach (array_keys($sum) as $k) $series[$k] = array_fill(0,$days,0);
            foreach ($videos as $v) {
                $ts = !empty($v['posted_at']) ? strtotime((string)$v['posted_at']) : false;
                if ($ts === false) continue;
                $bucket = $ts >= $start && $ts < $start+$days*86400 ? 'cur' : ($ts >= $prevStart && $ts < $start ? 'prev' : '');
                if ($bucket === '') continue;
                foreach (array_keys($sum) as $k) {
                    $val = is_numeric($v[$k] ?? null) ? (int)$v[$k] : 0;
                    if ($bucket === 'cur') { $sum[$k] += $val; $series[$k][(int)floor(($ts-$start)/86400)] += $val; }
                    else $prev[$k] += $val;
                }
            }
            $dates = ['date_label'=>date('M j',$start).' - '.date('M j',$start+($days-1)*86400),
                'chart_start'=>date('Y-m-d',$start),'chart_end'=>date('Y-m-d',$start+($days-1)*86400),
                'x_start'=>date('M j',$start),'x_end'=>date('M j',$start+($days-1)*86400),'days'=>$days,'_derived'=>true,'_edited'=>false];
            if (isset($templates['overview'][$range])) {
                $d = array_merge($templates['overview'][$range], $dates);
                $d['tiles'] = [self::tile('Post views',$sum['views'],$prev['views']),
                    self::tile('Profile views',0,0), self::tile('Likes',$sum['likes'],$prev['likes']),
                    self::tile('Comments',$sum['comments'],$prev['comments']), self::tile('Shares',$sum['shares'],$prev['shares']),
                    ['label'=>'Est. rewards','display'=>'$0.00','raw'=>0,'delta_abs'=>'+$0.00','delta_pct'=>null,'dir'=>'up']];
                $d['series'] = ['post_views'=>$series['views'],'profile_views'=>array_fill(0,$days,0),'likes'=>$series['likes'],
                    'comments'=>$series['comments'],'shares'=>$series['shares'],'rewards'=>array_fill(0,$days,0)];
                $d['y_axis'] = self::axis(max($series['views'] ?: [0]));
                unset($d['_fix209']);
                $out['blobs']['overview_'.$range] = $d;
                if ($range === '7d') $out['studio'] = [
                    'studio_post_views'=>(int)$sum['views'],'studio_post_views_delta'=>$d['tiles'][0]['delta_pct'],
                    'studio_likes'=>(int)$sum['likes'],'studio_likes_delta'=>$d['tiles'][2]['delta_pct']];
            }
            if (isset($templates['viewers'][$range])) {
                $d = array_merge($templates['viewers'][$range], $dates);
                // Public views are an upper-bound proxy, not unique viewers; blob stays Temporary.
                $d['tiles'] = [self::tile('Total viewers',$sum['views'],$prev['views']),
                    self::tile('New viewers',(int)round($sum['views']*0.87),(int)round($prev['views']*0.87))];
                $d['series'] = ['total'=>$series['views'],
                    'new'=>array_map(fn($v)=>(int)round($v*0.87),$series['views']),
                    'returning'=>array_map(fn($v)=>$v-(int)round($v*0.87),$series['views'])];
                $d['y_axis_total'] = self::axis(max($series['views'] ?: [0]));
                $d['y_axis_new'] = self::axis(max($d['series']['new'] ?: [0]));
                unset($d['_fix209'],$d['_graph_fix203']);
                $out['blobs']['viewers_'.$range] = $d;
            }
            if (isset($templates['followers'][$range]) && is_numeric($profile['followers'] ?? null)) {
                $d = array_merge($templates['followers'][$range], $dates);
                $total = (int)$profile['followers'];
                $d['tiles'][0] = ['label'=>'Total followers','display'=>number_format($total),'raw'=>$total,'sub'=>'All time','delta_abs'=>null,'delta_pct'=>null,'dir'=>null];
                $d['series']['total'] = array_fill(0,$days,$total);
                $d['y_axis_total'] = self::axis($total);
                $out['blobs']['followers_'.$range] = $d;
            }
            $rank = function(string $key) use ($videos,$start,$days) {
                $rows = array_filter($videos, function($v) use ($start,$days){
                    $ts=!empty($v['posted_at'])?strtotime((string)$v['posted_at']):false;
                    return $ts!==false && $ts>=$start && $ts<$start+$days*86400;
                });
                usort($rows, fn($a,$b)=>(int)($b[$key]??0)<=>(int)($a[$key]??0));
                $out=[]; foreach(array_slice($rows,0,10) as $i=>$v) $out[]=['r'=>$i+1,'t'=>mb_substr((string)($v['title']??''),0,90),'d'=>date('Y-m-d',strtotime((string)$v['posted_at'])),'v'=>(int)($v[$key]??0)];
                return $out;
            };
            $out['blobs']['content_'.$range] = ['_derived'=>true,'views'=>$rank('views'),
                'new_viewers'=>array_map(fn($r)=>array_merge($r,['v'=>(int)round($r['v']*0.87)]),$rank('views')),
                'likes'=>$rank('likes'),'followers'=>$rank('saves')];
        }
        return $out;
    }
}
