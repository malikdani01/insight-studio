<?php
/**
 * TikWM client (p9corr) — the FREE second source for profile fetches.
 *
 * TikWM (api.tikwm.com) needs no signup and no key. Two endpoints are
 * used, both fetch-time only (1-2 calls per profile fetch — negligible
 * against TikWM's 10,000/day limit, which the Magician panel already
 * shares with a user-set 9,000/day ceiling):
 *   GET /user/info?unique_id=<username>  — bio, avatar, followers,
 *     following, total likes, video count, verified.
 *   GET /user/posts?unique_id=<username>&count=25 — per-video duration,
 *     cover, play URL, views, posted date (fills what the Apify video
 *     rows lack).
 *   GET /video/info?url=<video url> — one video's duration/play URL/
 *     cover/title/music/author (fetch-layer helper for the board fetch;
 *     NOT wired into any board route in this round).
 *
 * Source priority (p9corr): Apify is primary and wins on conflict —
 * TikWM fills ONLY fields Apify left empty. If TikWM fails (timeout,
 * non-200, empty fields), the caller falls back to the Novi Apify actor
 * (ApifyClient::fetchProfileViaNovi). A field TikWM fills is REAL
 * fetched data, never a Temporary placeholder.
 *
 * Reachability note (2026-12-06): TikWM is NOT reachable from this
 * sandbox (the proxy terminates api.tikwm.com with an empty reply, and
 * www.tikwm.com/api answers 403 Cloudflare) — so the live call could
 * not be verified here. The mapping is proven by fixture + docs; the
 * live call is pending the parent's verification on Render (which does
 * not go through the sandbox proxy). Every call has a 10s timeout and
 * fails soft (returns ok:false) — a TikWM outage never breaks a fetch.
 */
class TikWmClient {
    private const TIMEOUT_S = 10;
    private const PRIMARY = 'https://api.tikwm.com';
    private const ALT = 'https://www.tikwm.com/api';

    /** Test seam: fn(string $url): array{ok:bool,code:int,body:string}. */
    private static $transport = null;

    public static function setTransport(?callable $transport): void {
        self::$transport = $transport;
    }

    /**
     * Profile header fields for $username. Returns
     * ['ok'=>bool,'error'?(string),'data'?=>array] with data keys only
     * for fields the response actually carried: bio, avatar_url,
     * following, followers, likes, video_count, verified (bool).
     */
    public static function userInfo(string $username): array {
        $username = trim($username);
        if ($username === '') return ['ok' => false, 'error' => 'invalid_username'];
        $json = self::get('/user/info?unique_id=' . rawurlencode($username));
        if ($json === null) return ['ok' => false, 'error' => 'tikwm_unreachable'];
        if (($json['code'] ?? -1) !== 0) return ['ok' => false, 'error' => 'tikwm_error'];
        $d = is_array($json['data'] ?? null) ? $json['data'] : [];
        $u = is_array($d['user'] ?? null) ? $d['user'] : [];
        $s = is_array($d['stats'] ?? null) ? $d['stats'] : [];
        // Candidate keys, most specific first — TikWM's shape varies
        // slightly between the user object and the stats object.
        $firstStr = function (array $cands): string {
            foreach ($cands as $c) {
                if (is_string($c) && trim($c) !== '') return trim($c);
            }
            return '';
        };
        $firstInt = function (array $cands): ?int {
            foreach ($cands as $c) {
                if (is_numeric($c)) return (int)$c;
            }
            return null;
        };
        $avatar = $firstStr([$u['avatarLarger'] ?? null, $u['avatarMedium'] ?? null,
            $u['avatarThumb'] ?? null, $u['avatar'] ?? null, $d['avatar'] ?? null]);
        $verified = $u['verified'] ?? $d['verified'] ?? null;
        $data = [];
        $bio = $firstStr([$u['signature'] ?? null, $d['signature'] ?? null, $u['bio'] ?? null]);
        if ($bio !== '') $data['bio'] = $bio;
        if ($avatar !== '') $data['avatar_url'] = $avatar;
        // fix56 — display_name was never mapped from TikWM: the
        // user object carries nickname, and it is the only source
        // that can fill the name when Apify missed it.
        $nick = $firstStr([$u['nickname'] ?? null, $u['nickName'] ?? null, $d['nickname'] ?? null]);
        if ($nick !== '') $data['display_name'] = $nick;
        // fix56 — camelCase spellings + the user object's own `stats`
        // sub-object: TikWM's shape varies between runs, and a
        // follower count under stats.followerCount was dropped.
        $us = is_array($u['stats'] ?? null) ? $u['stats'] : [];
        $v = $firstInt([$u['follower_count'] ?? null, $s['follower_count'] ?? null,
            $d['follower_count'] ?? null, $u['followerCount'] ?? null, $s['followerCount'] ?? null,
            $d['followerCount'] ?? null, $us['follower_count'] ?? null, $us['followerCount'] ?? null,
            $u['followersCount'] ?? null, $s['followersCount'] ?? null]);
        if ($v !== null) $data['followers'] = $v;
        $v = $firstInt([$u['following_count'] ?? null, $s['following_count'] ?? null,
            $d['following_count'] ?? null, $u['followingCount'] ?? null, $s['followingCount'] ?? null,
            $d['followingCount'] ?? null, $us['following_count'] ?? null, $us['followingCount'] ?? null]);
        if ($v !== null) $data['following'] = $v;
        $v = $firstInt([$u['total_favorited'] ?? null, $s['total_favorited'] ?? null,
            $d['total_favorited'] ?? null, $u['heart'] ?? null, $u['heartCount'] ?? null,
            $u['totalFavorited'] ?? null, $s['totalFavorited'] ?? null, $d['totalFavorited'] ?? null,
            $us['total_favorited'] ?? null, $us['totalFavorited'] ?? null,
            $us['heartCount'] ?? null, $us['heart_count'] ?? null]);
        if ($v !== null) $data['likes'] = $v;
        $v = $firstInt([$u['aweme_count'] ?? null, $s['aweme_count'] ?? null,
            $d['aweme_count'] ?? null, $u['videoCount'] ?? null,
            $u['awemeCount'] ?? null, $s['awemeCount'] ?? null, $d['awemeCount'] ?? null,
            $us['aweme_count'] ?? null, $us['awemeCount'] ?? null,
            $us['videoCount'] ?? null, $us['video_count'] ?? null]);
        if ($v !== null) $data['video_count'] = $v;
        if (is_bool($verified)) $data['verified'] = $verified;
        elseif ($verified === 1 || $verified === 0) $data['verified'] = (bool)$verified;
        if ($data === []) return ['ok' => false, 'error' => 'tikwm_empty'];
        return ['ok' => true, 'data' => $data];
    }

    /**
     * The profile's recent videos (newest first). Returns
     * ['ok'=>bool,'videos'=>[ ['video_id','title','cover_url','play_url',
     * 'duration_s','views','posted_at','likes','comments','shares',
     * 'saves','music'] ... ]]. Only fields the response carried are set.
     */
    public static function userPosts(string $username, int $count = 25): array {
        $username = trim($username);
        if ($username === '') return ['ok' => false, 'error' => 'invalid_username'];
        $json = self::get('/user/posts?unique_id=' . rawurlencode($username) . '&count=' . max(1, min(50, $count)));
        if ($json === null) return ['ok' => false, 'error' => 'tikwm_unreachable'];
        if (($json['code'] ?? -1) !== 0) return ['ok' => false, 'error' => 'tikwm_error'];
        $d = is_array($json['data'] ?? null) ? $json['data'] : [];
        $list = is_array($d['videos'] ?? null) ? $d['videos'] : (is_array($d) && isset($d[0]) ? $d : []);
        $videos = [];
        foreach ($list as $v) {
            if (!is_array($v)) continue;
            $videos[] = self::mapPost($v);
        }
        if ($videos === []) return ['ok' => false, 'error' => 'tikwm_empty'];
        return ['ok' => true, 'videos' => $videos];
    }

    /**
     * One video's fields by its TikTok URL (fetch-layer helper for the
     * board fetch — same field set as userPosts rows). Not wired into
     * any board route in this round.
     */
    public static function videoInfo(string $videoUrl): array {
        if (trim($videoUrl) === '') return ['ok' => false, 'error' => 'invalid_url'];
        $json = self::get('/video/info?url=' . rawurlencode($videoUrl));
        if ($json === null) return ['ok' => false, 'error' => 'tikwm_unreachable'];
        if (($json['code'] ?? -1) !== 0) return ['ok' => false, 'error' => 'tikwm_error'];
        $d = is_array($json['data'] ?? null) ? $json['data'] : [];
        if ($d === []) return ['ok' => false, 'error' => 'tikwm_empty'];
        return ['ok' => true, 'data' => self::mapPost($d)];
    }

    /** One TikWM video row (userPosts item or videoInfo data) → our shape. */
    public static function mapPost(array $v): array {
        $music = is_array($v['music_info'] ?? null) ? $v['music_info'] : (is_array($v['music'] ?? null) ? $v['music'] : []);
        $author = is_array($v['author'] ?? null) ? $v['author'] : [];
        $out = [];
        $id = $v['id'] ?? $v['aweme_id'] ?? null;
        if ($id !== null && $id !== '') $out['video_id'] = (string)$id;
        $title = is_string($v['title'] ?? null) ? trim((string)$v['title']) : '';
        if ($title === '' && is_string($v['desc'] ?? null)) $title = trim((string)$v['desc']);
        if ($title !== '') $out['title'] = $title;
        $cover = is_string($v['cover'] ?? null) ? trim((string)$v['cover']) : '';
        if ($cover === '' && is_string($v['origin_cover'] ?? null)) $cover = trim((string)$v['origin_cover']);
        if ($cover !== '') $out['cover_url'] = $cover;
        $play = is_string($v['play'] ?? null) ? trim((string)$v['play']) : '';
        if ($play === '' && is_string($v['play_url'] ?? null)) $play = trim((string)$v['play_url']);
        if ($play !== '') $out['play_url'] = $play;
        if (isset($v['duration']) && is_numeric($v['duration'])) $out['duration_s'] = (float)$v['duration'];
        elseif (isset($v['duration_s']) && is_numeric($v['duration_s'])) $out['duration_s'] = (float)$v['duration_s'];
        if (isset($v['play_count']) && is_numeric($v['play_count'])) $out['views'] = (int)$v['play_count'];
        if (isset($v['create_time']) && is_numeric($v['create_time'])) $out['posted_at'] = date('Y-m-d H:i:s', (int)$v['create_time']);
        elseif (isset($v['createTime']) && is_numeric($v['createTime'])) $out['posted_at'] = date('Y-m-d H:i:s', (int)$v['createTime']);
        if (isset($v['digg_count']) && is_numeric($v['digg_count'])) $out['likes'] = (int)$v['digg_count'];
        if (isset($v['comment_count']) && is_numeric($v['comment_count'])) $out['comments'] = (int)$v['comment_count'];
        if (isset($v['share_count']) && is_numeric($v['share_count'])) $out['shares'] = (int)$v['share_count'];
        if (isset($v['collect_count']) && is_numeric($v['collect_count'])) $out['saves'] = (int)$v['collect_count'];
        $mt = is_string($music['title'] ?? null) ? trim((string)$music['title']) : '';
        $ma = is_string($music['author'] ?? null) ? trim((string)$music['author']) : '';
        if ($mt !== '') $out['music'] = $ma !== '' ? $mt . ' — ' . $ma : $mt;
        $mCover = $music['cover'] ?? $music['cover_large'] ?? $music['cover_hd'] ?? '';
        if (is_string($mCover) && trim($mCover) !== '') $out['music_cover'] = trim($mCover);
        $mId = $music['id'] ?? $music['music_id'] ?? '';
        if ((is_string($mId) || is_numeric($mId)) && trim((string)$mId) !== '') $out['music_id'] = trim((string)$mId);
        $region = $v['region'] ?? '';
        if (is_string($region)) { $region = strtoupper(trim($region)); if (preg_match('/^[A-Z]{2}$/', $region)) $out['region'] = $region; }
        $an = is_string($author['unique_id'] ?? null) ? trim((string)$author['unique_id']) : '';
        if ($an !== '') $out['author'] = $an;
        // fix336: posts payload mein author avatar/nickname bhi hota
        // hai — daily fetch ko alag userInfo call ki zaroorat nahi
        // (wo call rate-limit par fail ho to avatar khaali aur poora
        // account daily completeness par reject ho jata tha).
        foreach (['avatarLarger','avatarMedium','avatarThumb','avatar','avatar_thumb'] as $ak) {
            $av = $author[$ak] ?? null;
            if (is_string($av) && trim($av) !== '') { $out['author_avatar'] = trim($av); break; }
        }
        $nick = $author['nickname'] ?? $author['nickName'] ?? null;
        if (is_string($nick) && trim($nick) !== '') $out['author_name'] = trim($nick);
        if (is_bool($author['verified'] ?? null)) $out['author_verified'] = $author['verified'];
        // h10: the canonical watch URL — the ONLY way to (re)download
        // this video later. TikWM's `play` URL is a signed CDN URL
        // that Akamai denies from any IP but the fetching client's
        // (proven: 403 Reference #18 on every header variant + on the
        // user's phone), so it cannot be the download source. yt-dlp
        // needs the watch URL; stored videos that predate this field
        // get it from the download route's fallback instead.
        if (!empty($out['video_id']) && $an !== '') $out['video_url'] = 'https://www.tiktok.com/@' . $an . '/video/' . $out['video_id'];
        return $out;
    }

    /**
     * GET $path on the primary host, then the alternate host on failure.
     * Returns the decoded JSON array, or null on any transport/HTTP/
     * decode failure. Never throws.
     */
    private static function get(string $path): ?array {
        // fix336: TikWM free tier ~1 request/second hai. Daily
        // parallel-2 batches + har account par posts+info calls
        // burst bana kar rate-limit errors le rahe thay (Dec27:
        // 68 tried, sirf 11 complete, 69 fail remembered). Ab har
        // asal network call se pehle cross-process spacing, aur
        // error-code par ek spaced retry — dead handle phir bhi
        // seconds mein skip, lekin zinda account rate-limit par
        // zaya nahi hoga. Test transport par spacing nahi.
        $last = null;
        foreach ([self::PRIMARY, self::ALT] as $base) {
            self::throttle();
            $raw = self::fetchUrl($base . $path);
            if ($raw === null) continue;
            $dec = json_decode($raw, true);
            if (!is_array($dec)) continue;
            if (($dec['code'] ?? -1) === 0) return $dec;
            $last = $dec;
        }
        if ($last !== null && self::$transport === null) {
            usleep(2000000);
            self::throttle();
            $raw = self::fetchUrl(self::PRIMARY . $path);
            $dec = $raw === null ? null : json_decode($raw, true);
            if (is_array($dec) && ($dec['code'] ?? -1) === 0) return $dec;
            if (is_array($dec)) $last = $dec;
        }
        return $last;
    }

    /** fix336 cross-process 1.05s spacing (flock file). */
    private static function throttle(): void {
        if (self::$transport !== null) return;
        try {
            $f = @fopen(sys_get_temp_dir() . '/insight_tikwm_rate.lock', 'c+');
            if ($f === false) return;
            flock($f, LOCK_EX);
            rewind($f);
            $prev = (float)trim((string)stream_get_contents($f));
            $now = microtime(true);
            $wait = $prev + 1.05 - $now;
            if ($wait > 0) usleep((int)($wait * 1000000));
            rewind($f); ftruncate($f, 0);
            fwrite($f, (string)microtime(true));
            flock($f, LOCK_UN); fclose($f);
        } catch (Throwable) {}
    }

    /**
     * fix49 (2026-12-08) — the headers TikWM requests carry. TikWM
     * sits behind Cloudflare, whose Browser Integrity Check rejects
     * generic/non-browser User-Agents with an immediate 403 — and
     * the live deploy #38 backfill got NOTHING from TikWM in 8s for
     * 57 profiles (every call failing fast, ~0.14s each). The old
     * 'InsightStudio/1.0' UA is exactly the kind Cloudflare blocks.
     * Send the same real-browser UA + TikTok Referer the thumbnail
     * downloader (ThumbnailStore::fetchToStorage) already uses to get
     * through TikTok's infra. Public so tests can assert the policy;
     * fetchUrl is the only caller. Whether this unblocks TikWM from
     * Render is a LIVE question (TikWM is unreachable from this VM
     * under any UA, so the tree cannot prove it) — the backfill's
     * Novi fallback covers the case where it does not.
     */
    public static function requestHeaders(): array {
        return [
            'User-Agent: Mozilla/5.0 (Linux; Android 13; Pixel 7) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/120.0.0.0 Mobile Safari/537.36',
            'Referer: https://www.tiktok.com/',
            'Accept: application/json, */*;q=0.8',
        ];
    }

    private static function fetchUrl(string $url): ?string {
        try {
            if (self::$transport !== null) {
                $res = call_user_func(self::$transport, $url);
                if (!is_array($res) || ($res['ok'] ?? false) !== true) return null;
                $code = (int)($res['code'] ?? 0);
                if (($code < 200 || $code >= 300) && $code !== 0) return null;
                return is_string($res['body'] ?? null) ? (string)$res['body'] : null;
            }
            $ch = curl_init($url);
            curl_setopt_array($ch, [
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_TIMEOUT => self::TIMEOUT_S,
                CURLOPT_CONNECTTIMEOUT => 5,
                CURLOPT_FOLLOWLOCATION => true,
                CURLOPT_MAXREDIRS => 2,
                CURLOPT_HTTPHEADER => self::requestHeaders(),
            ]);
            $raw = curl_exec($ch);
            $code = (int)curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
            curl_close($ch);
            if ($raw === false || $code < 200 || $code >= 300) return null;
            return (string)$raw;
        } catch (Throwable) {
            return null;
        }
    }
}
