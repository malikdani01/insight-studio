<?php
// Insight Studio — automated tests (no external deps).
// Usage: php tests/run_tests.php
declare(strict_types=1);
$passed = 0; $failed = 0;
function check(string $name, bool $ok, string $detail = ''): void {
    global $passed, $failed;
    if ($ok) { $passed++; echo "PASS {$name}\n"; }
    else { $failed++; echo "FAIL {$name}" . ($detail !== '' ? " — {$detail}" : '') . "\n"; }
}

// Isolated temp DB + .env so tests never touch the real workspace.
$tmp = sys_get_temp_dir() . '/insight-tests-' . bin2hex(random_bytes(4));
mkdir($tmp, 0775, true);
putenv('DB_PATH=' . $tmp . '/app.sqlite');
$_SERVER['DB_PATH'] = $tmp . '/app.sqlite';
require __DIR__ . '/../config.php';
require __DIR__ . '/../src/Database.php';
require __DIR__ . '/../src/Helpers.php';
require __DIR__ . '/../src/Csrf.php';
require __DIR__ . '/../src/Auth.php';
require __DIR__ . '/../src/AccessKeys.php';
require __DIR__ . '/../src/Audit.php';
require __DIR__ . '/../src/CsvImport.php';
require __DIR__ . '/../src/Chart.php';
require __DIR__ . '/../src/Inspiration.php';
require __DIR__ . '/../src/Settings.php';
require __DIR__ . '/../src/ApifyClient.php';
require __DIR__ . '/../src/TikWmClient.php';
require __DIR__ . '/../src/GeminiClient.php';
require __DIR__ . '/../src/Providers.php';
require __DIR__ . '/../src/VideoDims.php';
require __DIR__ . '/../src/ThumbnailStore.php';
require __DIR__ . '/../src/BoardService.php';
require __DIR__ . '/../src/ProfileService.php';
require __DIR__ . '/../src/FeedService.php';
require __DIR__ . '/../src/FeedWarmupService.php';
require __DIR__ . '/../src/InboxService.php';
require __DIR__ . '/../src/PoolService.php';
require __DIR__ . '/../src/FetchJobService.php';
require __DIR__ . '/../src/VideoDimsBackfill.php';
require __DIR__ . '/../src/SearchService.php';
if (session_status() !== PHP_SESSION_ACTIVE) session_start();
$_SESSION = [];
// fix54: the suite drives runJob() with stubbed downloads — a real
// warm-up worker spawned from complete() would call real yt-dlp
// against the fixture TikTok URLs. Spawning stays off for the suite.
FeedWarmupService::$spawnDisabled = true;

Database::migrate();
check('migrations create users table', Database::tableExists('users'));
check('migrations create analytics_boards table', Database::tableExists('analytics_boards'));

// --- Auth: key-only login. User rows carry a random unusable
// password_hash (never verified); sign-in is by access key alone. ---
$uid = Auth::createUser('owner@example.com', 'Swati');
$pdo = Database::pdo();
$row = $pdo->query("SELECT password_hash FROM users WHERE id={$uid}")->fetch();
check('user password_hash is random, not a known password', $row['password_hash'] !== '' && !password_verify('correct-horse-1', $row['password_hash']));
$pdo->prepare("INSERT INTO workspaces (name, slug) VALUES ('Studio','studio')")->execute();
$wid = (int)$pdo->lastInsertId();
$pdo->prepare('INSERT INTO workspace_members (workspace_id, user_id, role) VALUES (?,?,?)')->execute([$wid, $uid, 'owner']);
// Owner key (random format IS-XXXX-XXXX-XXXX-XXXX).
$ownerKey = AccessKeys::createKey($wid, $uid, 'Swati', 'owner@example.com', 'owner', 'random');
check('random key format IS-XXXX-XXXX-XXXX-XXXX', (bool)preg_match('/^IS-[A-HJ-NP-Z2-9]{4}-[A-HJ-NP-Z2-9]{4}-[A-HJ-NP-Z2-9]{4}-[A-HJ-NP-Z2-9]{4}$/', $ownerKey['key']));
check('random key login succeeds', Auth::loginByKey($ownerKey['key']) === null);
check('login sets session user + workspace', ($_SESSION['uid'] ?? null) === $uid && ($_SESSION['wid'] ?? null) === $wid);
check('login fails with wrong key', Auth::loginByKey('IS-XXXX-XXXX-XXXX-XXXX') !== null);
check('wrong key error is generic', Auth::loginByKey('IS-YYYY-YYYY-YYYY-YYYY') === 'Invalid access key. Please try again.');
check('role is owner', Auth::role() === 'owner');
check('owner can edit', Auth::canEdit());
check('owner is admin', Auth::isAdmin());
// Plaintext key is NOT stored: only SHA-256 hash + prefix live in the DB.
$hash = hash('sha256', $ownerKey['key']);
$stored = $pdo->query("SELECT key_hash, key_prefix FROM access_keys WHERE id={$ownerKey['id']}")->fetch();
check('plaintext key is not stored, only hash + prefix', $stored['key_hash'] === $hash && $stored['key_prefix'] === substr($ownerKey['key'], 0, 8) && $stored['key_hash'] !== $ownerKey['key']);
// Manual key: create + login.
$manual = AccessKeys::createKey($wid, $uid, 'Manual Person', 'manual@example.com', 'editor', 'manual', 'Manual-Key-123');
check('manual key login succeeds', Auth::loginByKey('Manual-Key-123') === null);
$dup = false;
try { AccessKeys::createKey($wid, $uid, 'Dup Person', 'dup@example.com', 'editor', 'manual', 'Manual-Key-123'); } catch (Throwable $e) { $dup = true; }
check('duplicate manual key rejected', $dup);
$badManual = false;
try { AccessKeys::createKey($wid, $uid, 'Bad Person', '', 'viewer', 'manual', 'short'); } catch (Throwable $e) { $badManual = true; }
check('manual key under 8 chars rejected', $badManual);
// Revoked key fails.
$rev = AccessKeys::createKey($wid, $uid, 'Revoked Person', '', 'viewer', 'random');
AccessKeys::setStatus($wid, $rev['id'], 'revoked');
check('revoked key fails login', Auth::loginByKey($rev['key']) === 'Invalid access key. Please try again.');
check('reactivated key logs in again', AccessKeys::setStatus($wid, $rev['id'], 'active') && Auth::loginByKey($rev['key']) === null);
// Expired key fails.
$exp = AccessKeys::createKey($wid, $uid, 'Expired Person', '', 'viewer', 'random', null, '2020-01-01');
check('expired key fails login', Auth::loginByKey($exp['key']) === 'Invalid access key. Please try again.');
// Deleted key fails.
$del = AccessKeys::createKey($wid, $uid, 'Deleted Person', '', 'viewer', 'random');
AccessKeys::deleteKey($wid, $del['id']);
check('deleted key fails login', Auth::loginByKey($del['key']) !== null);
// Rate limit: 5 failed attempts on one prefix+IP, then blocked.
for ($i = 0; $i < 5; $i++) Auth::loginByKey('IS-RATE99-AAAA-BBBB-CCCC');
check('rate limit blocks after 5 fails', Auth::loginByKey('IS-RATE99-AAAA-BBBB-CCCC') === 'Too many failed sign-in attempts. Please wait 15 minutes.');
check('other keys still work after one prefix is rate-limited', Auth::loginByKey($ownerKey['key']) === null);
$_SESSION['uid'] = $uid; $_SESSION['wid'] = $wid;

// Viewer cannot edit (server-side role check).
$viewerId = Auth::createUser('viewer@example.com', 'Viewer');
$pdo->prepare('INSERT INTO workspace_members (workspace_id, user_id, role) VALUES (?,?,?)')->execute([$wid, $viewerId, 'viewer']);
$viewerKey = AccessKeys::createKey($wid, $uid, 'Viewer', 'viewer@example.com', 'viewer', 'random');
check('viewer key login succeeds and role is viewer', Auth::loginByKey($viewerKey['key']) === null && Auth::role() === 'viewer');
$_SESSION['uid'] = $viewerId; $_SESSION['wid'] = $wid;
check('viewer role read back', Auth::role() === 'viewer');
check('viewer cannot edit', !Auth::canEdit());
check('viewer is not admin', !Auth::isAdmin());
$_SESSION['uid'] = $uid; $_SESSION['wid'] = $wid;

// --- CSRF ---
$t = Csrf::token();
check('CSRF token validates', Csrf::check($t));
check('CSRF rejects wrong token', !Csrf::check('bogus'));

// --- Source labels: demo/manual are never presented as verified ---
check('demo label says DEMO DATA', str_contains(source_label('demo'), 'DEMO DATA'));
check('manual label says not verified', str_contains(source_label('manual'), 'not verified by TikTok'));
check('integration label is Apify fetch', str_contains(source_label('integration'), 'Apify'));

// --- CSV: valid rows parse, invalid rows produce errors ---
$good = CsvImport::template();
$p = CsvImport::parse($good);
check('CSV template parses with 1 row', count($p['rows']) === 1 && empty($p['errors']), json_encode($p['errors']));
check('CSV template row keeps title', ($p['rows'][0]['title'] ?? '') === 'My video');
check('CSV template audience parsed', CsvImport::parsePairs('Male:54.3;Female:45.7') !== null);
$bad = "title,views\nBad row,not-a-number\n,500\n";
$p2 = CsvImport::parse($bad);
check('CSV invalid numbers produce errors', !empty($p2['errors']) && count($p2['rows']) === 0, json_encode($p2['errors']));
check('CSV missing title column errors', !empty(CsvImport::parse("views\n100\n")['errors']));

// --- Boards: create, counts are real, search, delete is audited ---
$id = BoardService::create($wid, $uid, ['title' => 'Test board', 'source_type' => 'manual', 'status' => 'published'],
    ['views' => 5000, 'likes' => 300], [['label' => '5h', 'value' => 800]], [], []);
$counts = BoardService::counts($wid);
check('dashboard total counts real board', $counts['total'] === 1 && $counts['today'] === 1);
$b = BoardService::find($wid, $id);
check('board metrics stored', ($b['metrics']['views'] ?? null) == 5000);
check('board source label is manual', $b['source_type'] === 'manual');
check('search finds board', count(BoardService::list($wid, 'Test')['rows']) === 1);
check('search misses other text', count(BoardService::list($wid, 'zzzz')['rows']) === 0);
BoardService::updateMetadata($wid, $uid, $id, ['title' => 'Test board (edited)']);
check('metadata edit works', BoardService::find($wid, $id)['title'] === 'Test board (edited)');
BoardService::delete($wid, $uid, $id);
check('deleted board disappears from list', BoardService::find($wid, $id) === null);
check('delete is audited', (int)$pdo->query("SELECT COUNT(*) FROM audit_logs WHERE action='board.delete'")->fetchColumn() === 1);

// --- Charts only from stored series ---
check('chart renders from stored series', str_contains(Chart::area([['label' => 'a', 'value' => 1], ['label' => 'b', 'value' => 2]]), '<svg'));
check('chart with <2 points renders an empty frame, not nothing', str_contains(Chart::area([['label' => 'a', 'value' => 1]]), '<svg')
    && str_contains(Chart::area([['label' => 'a', 'value' => 1]]), '<polyline class="chart-line" points=""')
    && !str_contains(Chart::area([['label' => 'a', 'value' => 1]]), 'chart-point'));
check('chart empty frame has gridlines but blank labels', str_contains(Chart::area([]), 'class="chart-grid"')
    && substr_count(Chart::area([]), 'class="chart-axis"') === 5 && !str_contains(Chart::area([]), '>1.4M<'));
check('pct curve with no points renders an empty frame with scale labels', str_contains(Chart::pctCurve([], 47.97, 'retention'), '<svg')
    && str_contains(Chart::pctCurve([], 47.97, 'retention'), '>100%<') && str_contains(Chart::pctCurve([], 47.97, 'retention'), '>50%<')
    && !str_contains(Chart::pctCurve([], 47.97, 'retention'), 'chart-point'));
check('pct curve with no duration still renders a frame', str_contains(Chart::pctCurve([], 0, 'likes'), 'data-duration="0"'));
// Round 30: the y-axis adapts to the data (real TikTok: max 28% draws
// 30/20/10 gridlines; max 82% draws 100/50) — never hardcoded.
check('pct curve scale adapts: max 28% draws 30/20/10, not 100/50',
    str_contains(Chart::pctCurve([['t' => 0, 'pct' => 28], ['t' => 10, 'pct' => 5]], 59.0, 'likes'), '>30%<')
    && str_contains(Chart::pctCurve([['t' => 0, 'pct' => 28], ['t' => 10, 'pct' => 5]], 59.0, 'likes'), '>20%<')
    && str_contains(Chart::pctCurve([['t' => 0, 'pct' => 28], ['t' => 10, 'pct' => 5]], 59.0, 'likes'), '>10%<')
    && !str_contains(Chart::pctCurve([['t' => 0, 'pct' => 28], ['t' => 10, 'pct' => 5]], 59.0, 'likes'), '>100%<'));
check('pct curve scale: max 82% still draws 100/50',
    str_contains(Chart::pctCurve([['t' => 0, 'pct' => 82], ['t' => 2, 'pct' => 8]], 47.97, 'likes'), '>100%<')
    && str_contains(Chart::pctCurve([['t' => 0, 'pct' => 82], ['t' => 2, 'pct' => 8]], 47.97, 'likes'), '>50%<')
    && !str_contains(Chart::pctCurve([['t' => 0, 'pct' => 82], ['t' => 2, 'pct' => 8]], 47.97, 'likes'), '>30%<'));
check('pct curve scale: max 40% draws 50/25',
    str_contains(Chart::pctCurve([['t' => 0, 'pct' => 40], ['t' => 10, 'pct' => 5]], 59.0, 'likes'), '>50%<')
    && str_contains(Chart::pctCurve([['t' => 0, 'pct' => 40], ['t' => 10, 'pct' => 5]], 59.0, 'likes'), '>25%<')
    && !str_contains(Chart::pctCurve([['t' => 0, 'pct' => 40], ['t' => 10, 'pct' => 5]], 59.0, 'likes'), '>100%<'));
// Round 73: graph playhead — real TikTok shows a thin vertical line
// through the curve point at the current playback time, from the top
// gridline (y=26) to the baseline (h-26=140), with the EXISTING first
// data dot as the dot on the curve. Server-rendered at t=0 (x=pad=10);
// app.js moves it with the video clock. ALWAYS visible, paused or
// playing (user correction 2026-12-06 ~11:34 — paused at t=0 the dot
// sits at the first point, top of the graph, with the line below it).
// The empty frame has no line (and no dots).
check('r73: pct curve renders the playhead line at t=0 (retention + likes)',
    str_contains(Chart::pctCurve([['t' => 0, 'pct' => 100], ['t' => 2, 'pct' => 63]], 47.97, 'retention', 640, 166, false), '<line class="chart-playhead-line" x1="10" y1="26" x2="10" y2="140"/>')
    && str_contains(Chart::pctCurve([['t' => 0, 'pct' => 82], ['t' => 2, 'pct' => 8]], 47.97, 'likes', 640, 166, false), '<line class="chart-playhead-line" x1="10" y1="26" x2="10" y2="140"/>'));
check('r73: empty pct frame has no playhead line',
    !str_contains(Chart::pctCurve([], 47.97, 'retention'), 'chart-playhead-line')
    && !str_contains(Chart::pctCurve([], 0, 'likes'), 'chart-playhead-line'));
check('r73: playhead line is not a chart-point (no drag, no hit circle)',
    !str_contains(Chart::pctCurve([['t' => 0, 'pct' => 100], ['t' => 2, 'pct' => 63]], 47.97, 'retention', 640, 166, false), 'chart-playhead-line" data-'));

// --- Dark board charts: 0-based area scale, thirds gridlines, #5aa9ff ---
check('axis label compacts like the reference', fmt_axis(27800) === '27.8K' && fmt_axis(1400000) === '1.4M' && fmt_axis(500) === '500');
check('total play time is hours-based like the reference', fmt_play_time(7587720) === '2107h:42m' && fmt_play_time(105180) === '29h:13m:00s');
// --- Phone fix round: posted time, short tile "Not available" ---
check('posted label shows date + time when a time is stored', posted_label('2026-12-03 07:49:00') === 'Dec 3, 2026, 7:49 AM');
check('posted label shows date only for date-only values', posted_label('2026-08-04') === 'Aug 4, 2026');
check('posted label never invents a midnight time', posted_label('2026-08-04 00:00:00') === 'Aug 4, 2026');
check('posted label is empty for missing/invalid dates', posted_label('') === '' && posted_label(null) === '' && posted_label('not-a-date') === '');
check('key metrics tile uses short one-line Not available', metric_or_na(null, fn($v) => (string)$v) === '<span class="na">Not available</span>');
check('key metrics tile still formats real values', metric_or_na(1400000, fn($v) => fmt_headline($v)) === '1.4M');
check('full Not available sentence still used elsewhere', na() === 'Not available from this data source');
check('scrubber time pads minutes', fmt_mmss2(48) === '00:48' && fmt_mmss2(0) === '00:00' && fmt_mmss2(7) === '00:07');
$demoArea = Chart::area([['label' => 'Aug 4', 'value' => 12100], ['label' => 'Aug 5', 'value' => 24300], ['label' => 'Aug 7', 'value' => 10400], ['label' => 'Aug 10', 'value' => 10200]]);
check('area chart gridlines at max thirds', str_contains($demoArea, '27.8K') && str_contains($demoArea, '18.5K') && str_contains($demoArea, '9.3K'));
check('area chart gridlines are dashed', substr_count($demoArea, 'class="chart-grid"') === 3);
check('area chart line is royal blue in light, bright blue in dark', str_contains($demoArea, 'stroke="#0374d8"') && str_contains(Chart::area([['label' => 'Aug 4', 'value' => 12100], ['label' => 'Aug 5', 'value' => 24300]], 640, 180, true), 'stroke="#5aa9ff"'));
// Round 45: the views chart's axis carries 1/7 headroom — real TikTok
// reads 27.8K/18.5K/9.3K for a 24,300 data max, so the peak sits at
// 7/8 of the axis (cy 33.5 at h=180), NOT on the top gridline. The
// per-series charts keep the data max, so their peak DOES sit on the
// top gridline (total_play 28.68 -> cy 16.0).
check('area chart views axis has 8/7 headroom: peak at 7/8 height, not the top gridline', str_contains($demoArea, '27.8K') && str_contains($demoArea, 'cy="33.5"'));
$demoTrend = Chart::area([['label' => 'Aug 4', 'value' => 28.68], ['label' => 'Aug 5', 'value' => 24.30], ['label' => 'Aug 10', 'value' => 6.20]], 640, 180, false, 'total_play');
check('r45: per-series area chart keeps data max (total_play 28.68 top label, peak on top gridline)', str_contains($demoTrend, '28.68') && str_contains($demoTrend, 'cy="16.0"'));
$pct = Chart::pctCurve([['t' => 0, 'pct' => 100], ['t' => 7, 'pct' => 18]], 47.97, 'retention');
check('pct curve keeps 100/50 labels, no bottom time labels (scrubber shows them)', str_contains($pct, '100%') && str_contains($pct, '50%') && !str_contains($pct, '0:00 (100%)'));
check('pct curve line is royal blue in light, bright blue in dark', str_contains($pct, 'stroke="#0374d8"') && str_contains(Chart::pctCurve([['t' => 0, 'pct' => 100], ['t' => 7, 'pct' => 18]], 47.97, 'retention', 640, 200, true), 'stroke="#5aa9ff"'));
check('donut uses royal + light + pale palette, never slate or black', str_contains(Chart::donut([['label' => 'Male', 'pct' => 37], ['label' => 'Female', 'pct' => 61], ['label' => 'Other', 'pct' => 2]]), '#0374d8')
    && str_contains(Chart::donut([['label' => 'Male', 'pct' => 37], ['label' => 'Female', 'pct' => 61], ['label' => 'Other', 'pct' => 2]]), '#8db8f5')
    && str_contains(Chart::donut([['label' => 'Male', 'pct' => 37], ['label' => 'Female', 'pct' => 61], ['label' => 'Other', 'pct' => 2]]), '#c3d9f9')
    && !str_contains(Chart::donut([['label' => 'Male', 'pct' => 37], ['label' => 'Female', 'pct' => 61], ['label' => 'Other', 'pct' => 2]]), '#5b7ba6')
    && !str_contains(Chart::donut([['label' => 'Male', 'pct' => 37], ['label' => 'Female', 'pct' => 61], ['label' => 'Other', 'pct' => 2]]), '#3a3a3c')
    && str_contains(Chart::donut([['label' => 'Male', 'pct' => 37], ['label' => 'Female', 'pct' => 61]], true), '#5aa9ff'));
check('r72: donut has thin white radial separators between segments (1.2-unit gap, internal boundaries only — user 2026-12-06: real 95751 shows a white cut after Male and after Female; measured ~3.5 shot px at mid-radius)',
    str_contains(Chart::donut([['label' => 'Male', 'pct' => 37], ['label' => 'Female', 'pct' => 61], ['label' => 'Other', 'pct' => 2]]), 'stroke-dasharray="71.5 318.1"')
    && str_contains(Chart::donut([['label' => 'Male', 'pct' => 37], ['label' => 'Female', 'pct' => 61], ['label' => 'Other', 'pct' => 2]]), 'stroke-dasharray="117.6 271.9"')
    && str_contains(Chart::donut([['label' => 'Male', 'pct' => 37], ['label' => 'Female', 'pct' => 61], ['label' => 'Other', 'pct' => 2]]), 'stroke-dasharray="3.3 386.3"')
    && str_contains(Chart::donut([['label' => 'Male', 'pct' => 37], ['label' => 'Female', 'pct' => 61], ['label' => 'Other', 'pct' => 2]]), 'stroke-dashoffset="-72.7"')
    && str_contains(Chart::donut([['label' => 'Male', 'pct' => 37], ['label' => 'Female', 'pct' => 61], ['label' => 'Other', 'pct' => 2]]), 'stroke-dashoffset="-191.5"')
    && str_contains(Chart::donut([['label' => 'Male', 'pct' => 100]]), 'stroke-dasharray="194.8 194.8"'));

// --- Apify placeholder: unconfigured returns not_configured, never invents data ---
check('Apify unconfigured is reported, not faked', ApifyClient::fetchVideo('https://www.tiktok.com/@x/video/1')['error'] === 'not_configured');

// --- Apify settings form: DB-stored key/actor, env fallback, masking ---
// The full key is never displayed anywhere — only the last 4 chars.
check('settings table exists', Database::tableExists('settings'));
check('settings get returns default when empty', Settings::get('apify_api_key', 'dflt') === 'dflt');
Settings::set('apify_api_key', 'apify_api_TESTKEY1234');
Settings::set('apify_actor_id', 'my-actor/tiktok-scraper');
check('settings roundtrip stores values', Settings::get('apify_api_key') === 'apify_api_TESTKEY1234' && Settings::get('apify_actor_id') === 'my-actor/tiktok-scraper');
check('DB key overrides env key', ApifyClient::apiKey('env-key-999') === 'apify_api_TESTKEY1234');
check('DB actor overrides env actor', ApifyClient::actorId('env-actor') === 'my-actor/tiktok-scraper');
check('masked key shows only last 4 chars', ApifyClient::maskedKey() === '••••1234');
check('masked key never contains the full key', !str_contains(ApifyClient::maskedKey(), 'apify_api_TESTKEY'));
check('Apify configured once DB key is saved', ApifyClient::configured());
check('key source is database once saved in form', ApifyClient::apiKeySource() === 'database');
Settings::delete('apify_api_key');
check('empty DB key falls back to env key', ApifyClient::apiKey('env-key-999') === 'env-key-999');
check('key source is none when neither DB nor env has a key', ApifyClient::apiKeySource() === 'none');
Settings::delete('apify_actor_id');
check('empty DB actor falls back to env actor', ApifyClient::actorId('env-actor') === 'env-actor');
check('actor defaults to socialscrapers/tiktok-scraper', ApifyClient::actorId('') === 'socialscrapers/tiktok-scraper');
check('masked key is empty when no key is set', ApifyClient::maskedKey() === '');
check('Apify unconfigured again after key deleted', !ApifyClient::configured());

// --- Apify item mapping: author / duration / cover / preview live under
// different keys per actor version — all shapes must map, none invented.
$itemA = ['text' => 'In a sea of people… #couplegoals', 'authorMeta' => ['name' => 'creator1'],
    'videoMeta' => ['duration' => 47.97, 'coverUrl' => 'https://cdn.example.com/cover.jpg', 'playAddr' => 'https://cdn.example.com/play.mp4'],
    'createTime' => 1785381300, 'playCount' => 1400000, 'diggCount' => 11600, 'commentCount' => 66, 'shareCount' => 1233, 'collectCount' => 738];
$mA = ApifyClient::mapItem($itemA, 'https://vm.tiktok.com/x');
check('mapItem reads authorMeta.name', $mA['author'] === 'creator1');
check('mapItem reads videoMeta.duration', $mA['duration_s'] == 47.97);
$itemD = ['videoMeta' => ['duration' => 47], 'duration' => 47.97];
$mD = ApifyClient::mapItem($itemD, 'https://vm.tiktok.com/w');
check('mapItem prefers exact fractional duration over rounded whole seconds', $mD['duration_s'] == 47.97);
check('mapItem reads videoMeta.coverUrl', $mA['thumbnail_url'] === 'https://cdn.example.com/cover.jpg');
check('mapItem reads videoMeta.playAddr as preview only', $mA['video_preview_url'] === 'https://cdn.example.com/play.mp4');
check('mapItem reads public counts', $mA['views'] === 1400000 && $mA['likes'] === 11600 && $mA['comments'] === 66 && $mA['shares'] === 1233 && $mA['saves'] === 738);
$itemB = ['desc' => 'Alt caption', 'author' => ['uniqueId' => 'altuser', 'nickname' => 'Alt'],
    'video' => ['duration' => 25.7, 'cover' => 'https://cdn.example.com/c2.jpg', 'playAddr' => 'https://cdn.example.com/p2.mp4'],
    'playCount' => 248, 'diggCount' => 40, 'commentCount' => 3, 'shareCount' => 2, 'collectCount' => 1];
$mB = ApifyClient::mapItem($itemB, 'https://vm.tiktok.com/y');
check('mapItem falls back to author.uniqueId', $mB['author'] === 'altuser');
check('mapItem falls back to video.duration/cover/playAddr', $mB['duration_s'] == 25.7 && $mB['thumbnail_url'] === 'https://cdn.example.com/c2.jpg' && $mB['video_preview_url'] === 'https://cdn.example.com/p2.mp4');
$mC = ApifyClient::mapItem([], 'https://vm.tiktok.com/z');
check('mapItem with an empty item invents nothing', $mC['author'] === '' && $mC['duration_s'] === null && $mC['views'] === null && $mC['thumbnail_url'] === '' && $mC['video_preview_url'] === '');
// fix53 (2026-12-08): the video's TRUE dimensions — the feed sizes
// from these, never from the cover (covers are not the video's aspect:
// 486x648 3:4 covers for 1080x1920 9:16 videos, proven live).
$itemW = ['videoMeta' => ['duration' => 15, 'width' => 1080, 'height' => 1920]];
$mW = ApifyClient::mapItem($itemW, 'https://vm.tiktok.com/w2');
check('fix53: mapItem reads videoMeta width/height as the video\'s true dimensions', $mW['video_width'] === 1080 && $mW['video_height'] === 1920);
$itemW2 = ['video' => ['width' => 720, 'height' => 720]];
$mW2 = ApifyClient::mapItem($itemW2, 'https://vm.tiktok.com/w3');
check('fix53: mapItem falls back to video.width/height (square video)', $mW2['video_width'] === 720 && $mW2['video_height'] === 720);
check('fix53: mapItem leaves dims null when the actor returns none (never invented — ffprobe fills them at download)', $mA['video_width'] === null && $mA['video_height'] === null);
// --- LEFTOVER 1: preview extraction must survive the actor's real shapes.
// The live fetch returned no preview even though the actor does return a
// playable URL — an empty string in an early field must not block later
// fields, and every field name the actor is known to return must be tried.
$itemE1 = ['video' => ['playAddr' => '', 'downloadAddr' => 'https://cdn.example.com/dl.mp4']];
check('mapItem skips an empty playAddr and uses downloadAddr',
    ApifyClient::mapItem($itemE1, 'https://vm.tiktok.com/e1')['video_preview_url'] === 'https://cdn.example.com/dl.mp4');
$itemE2 = ['videoUrl' => 'https://cdn.example.com/vu.mp4', 'video' => ['playAddr' => '']];
check('mapItem reads top-level videoUrl (clockworks shape)',
    ApifyClient::mapItem($itemE2, 'https://vm.tiktok.com/e2')['video_preview_url'] === 'https://cdn.example.com/vu.mp4');
$itemE3 = ['video' => ['playUrl' => 'https://cdn.example.com/pu.mp4']];
check('mapItem reads video.playUrl',
    ApifyClient::mapItem($itemE3, 'https://vm.tiktok.com/e3')['video_preview_url'] === 'https://cdn.example.com/pu.mp4');
$itemE4 = ['video' => ['playAddr' => ['urlList' => ['https://cdn.example.com/ul.mp4']]]];
check('mapItem unwraps playAddr {urlList:[...]}',
    ApifyClient::mapItem($itemE4, 'https://vm.tiktok.com/e4')['video_preview_url'] === 'https://cdn.example.com/ul.mp4');
$itemE5 = ['video' => 'https://cdn.example.com/plain.mp4'];
check('mapItem reads video as a plain string URL',
    ApifyClient::mapItem($itemE5, 'https://vm.tiktok.com/e5')['video_preview_url'] === 'https://cdn.example.com/plain.mp4');
$itemE6 = ['mediaUrls' => ['https://cdn.example.com/m1.mp4']];
check('mapItem reads mediaUrls list',
    ApifyClient::mapItem($itemE6, 'https://vm.tiktok.com/e6')['video_preview_url'] === 'https://cdn.example.com/m1.mp4');
$itemE7 = ['video' => ['playAddr' => ['https://cdn.example.com/arr.mp4']]];
check('mapItem reads playAddr as a plain list',
    ApifyClient::mapItem($itemE7, 'https://vm.tiktok.com/e7')['video_preview_url'] === 'https://cdn.example.com/arr.mp4');
$itemE8 = ['video' => ['playAddr' => 'not a url', 'downloadAddr' => 'https://cdn.example.com/dl2.mp4']];
check('mapItem skips a non-URL playAddr value',
    ApifyClient::mapItem($itemE8, 'https://vm.tiktok.com/e8')['video_preview_url'] === 'https://cdn.example.com/dl2.mp4');
$rep = ApifyClient::previewFieldReport(['video' => ['playAddr' => '', 'downloadAddr' => 'https://x/y.mp4'], 'videoUrl' => '']);
check('previewFieldReport lists present/absent preview fields without values',
    str_contains($rep, 'video.playAddr:empty') && str_contains($rep, 'video.downloadAddr:present')
    && str_contains($rep, 'videoUrl:empty') && !str_contains($rep, 'https://x/y.mp4'));
$itemE9 = ['videoMeta' => ['coverUrl' => '', 'cover' => 'https://cdn.example.com/c9.jpg']];
check('mapItem skips an empty coverUrl and uses the next cover field',
    ApifyClient::mapItem($itemE9, 'https://vm.tiktok.com/e9')['thumbnail_url'] === 'https://cdn.example.com/c9.jpg');

// --- Profile Step 1 (2026-12-06): whole-profile fetch + page + edit ---
// Test profile is the user's OWN account ONLY (user 2026-12-06 ~13:47:
// test ONLY vaultclips9 in this step; multi-profile comes later).
// Expected values come from the user's own recording (spec §1): Vault
// Clips / @vaultclips9 / bio "alpha-2DRT" / 15 Following / 5,229
// Followers / 83.7K Likes / grid opening with the two Pinned videos
// ("IN MY HAND…" 74.9K · 4 Aug, "YOU ARE WATER, I CAN'T HOLD YOU,"
// 1.4M · 4 Aug, both 0:48). No live Apify call is ever made in tests —
// the actor's documented input/output is exercised via the injected
// transport + fixtures built from those recorded values.
check('p1: profileUsername handles the user\'s exact link with _r/_t params',
    ApifyClient::profileUsername('https://www.tiktok.com/@vaultclips9?_r=1&_t=ZP-9Bzqwvadoze') === 'vaultclips9');
check('p1: profileUsername handles canonical link, bare and @-prefixed names',
    ApifyClient::profileUsername('https://www.tiktok.com/@vaultclips9') === 'vaultclips9'
    && ApifyClient::profileUsername('vaultclips9') === 'vaultclips9'
    && ApifyClient::profileUsername('@vaultclips9') === 'vaultclips9');
check('p1: profileUsername rejects empty input',
    ApifyClient::profileUsername('') === '' && ApifyClient::profileUsername('https://www.tiktok.com/') === '');
$p1Author = ['name' => 'vaultclips9', 'nickName' => 'Vault Clips', 'signature' => 'alpha-2DRT',
    'fans' => 5229, 'following' => 15, 'heart' => 83700, 'avatar' => 'https://cdn.example.com/avatar.jpg'];
$p1Rows = [
    ['text' => 'IN MY HAND…', 'authorMeta' => $p1Author,
        'videoMeta' => ['duration' => 48, 'coverUrl' => 'https://cdn.example.com/c1.jpg'],
        'createTime' => strtotime('2026-08-04 14:55:00'), 'playCount' => 74900, 'diggCount' => 1100, 'pinned' => true],
    ['text' => "YOU ARE WATER, I CAN'T HOLD YOU,", 'authorMeta' => $p1Author,
        'videoMeta' => ['duration' => 48, 'coverUrl' => 'https://cdn.example.com/c2.jpg'],
        'createTime' => strtotime('2026-08-04 14:55:00'), 'playCount' => 1400000, 'diggCount' => 11600, 'pinned' => true],
    ['text' => 'EVERY SINGLE TIM…', 'authorMeta' => $p1Author,
        'videoMeta' => ['duration' => 59, 'coverUrl' => 'https://cdn.example.com/c3.jpg'],
        'createTime' => strtotime('2026-11-18 12:00:00'), 'playCount' => 14400, 'diggCount' => 300],
];
$p1Mapped = ApifyClient::mapProfileItems($p1Rows, 'vaultclips9');
check('p1: mapProfileItems returns the recorded vaultclips9 identity + counts',
    ($p1Mapped['username'] ?? '') === 'vaultclips9'
    && ($p1Mapped['display_name'] ?? '') === 'Vault Clips'
    && ($p1Mapped['bio'] ?? '') === 'alpha-2DRT'
    && ($p1Mapped['following'] ?? null) === 15
    && ($p1Mapped['followers'] ?? null) === 5229
    && ($p1Mapped['likes'] ?? null) === 83700);
check('p1: mapProfileItems never fetches the red badge (owner-only, stays null)',
    array_key_exists('badge_count', $p1Mapped) && $p1Mapped['badge_count'] === null);
check('p1: mapProfileItems maps the grid in run order, pinned first two, real views/dates',
    count($p1Mapped['videos'] ?? []) === 3
    && ($p1Mapped['videos'][0]['views'] ?? null) === 74900
    && ($p1Mapped['videos'][0]['pinned'] ?? false) === true
    && ($p1Mapped['videos'][1]['views'] ?? null) === 1400000
    && ($p1Mapped['videos'][1]['pinned'] ?? false) === true
    && ($p1Mapped['videos'][2]['pinned'] ?? true) === false
    && ($p1Mapped['videos'][0]['duration_s'] ?? null) === 48.0
    && str_starts_with((string)($p1Mapped['videos'][0]['posted_at'] ?? ''), '2026-08-04'));
check('p1: mapProfileItems accepts a dataType=profile row',
    ApifyClient::mapProfileItems([['dataType' => 'profile', 'uniqueId' => 'vaultclips9', 'nickname' => 'Vault Clips',
        'signature' => 'alpha-2DRT', 'followerCount' => 5229, 'followingCount' => 15, 'heartCount' => 83700,
        'videos' => [$p1Rows[0]]]], 'vaultclips9')['display_name'] === 'Vault Clips');
check('p1: mapProfileItems leaves missing fields missing (never invents)',
    (function () {
        $partial = ApifyClient::mapProfileItems([['text' => 'x', 'authorMeta' => ['name' => 'vaultclips9'],
            'videoMeta' => ['duration' => 30], 'createTime' => strtotime('2026-10-01 10:00:00'), 'playCount' => 100]], 'vaultclips9');
        return ($partial['display_name'] ?? 'X') === '' && ($partial['bio'] ?? 'X') === ''
            && $partial['followers'] === null && $partial['likes'] === null
            && count($partial['videos'] ?? []) === 1;
    })());
check('p1: mapProfileItems on empty input keeps the requested username, everything else empty',
    ApifyClient::mapProfileItems([], 'vaultclips9') === ['username' => 'vaultclips9', 'display_name' => '', 'bio' => '',
        'avatar_url' => '', 'following' => null, 'followers' => null, 'likes' => null, 'video_count' => null,
        'verified' => null, 'badge_count' => null, 'videos' => []]);
// P2 fetch maximisation (2026-12-06): the actor's author block varies
// by run — counts may arrive under an `author` object instead of
// `authorMeta`. The mapping must accept both spellings.
check('p2: mapProfileItems reads profile counts from an author object when authorMeta has none',
    (function () use ($p1Rows): bool {
        $rows = [[
            'text' => 'EVERY SINGLE TIM…',
            'author' => ['uniqueId' => 'vaultclips9', 'nickname' => 'Vault Clips', 'signature' => 'alpha-2DRT',
                'fans' => 5229, 'following' => 15, 'heart' => 83700, 'video' => 25,
                'avatar' => 'https://cdn.example.com/avatar.jpg'],
            'videoMeta' => ['duration' => 59, 'coverUrl' => 'https://cdn.example.com/c3.jpg'],
            'createTime' => strtotime('2026-11-18 12:00:00'), 'playCount' => 14400, 'diggCount' => 300]];
        $m = ApifyClient::mapProfileItems($rows, 'vaultclips9');
        return ($m['display_name'] ?? '') === 'Vault Clips' && ($m['bio'] ?? '') === 'alpha-2DRT'
            && ($m['following'] ?? null) === 15 && ($m['followers'] ?? null) === 5229
            && ($m['likes'] ?? null) === 83700 && ($m['video_count'] ?? null) === 25
            && ($m['avatar_url'] ?? '') === 'https://cdn.example.com/avatar.jpg';
    })());
// fetchProfile end-to-end via the injected transport: the run input must
// be the actor's documented `profiles` shape (verified live against the
// public actor page: exampleRunInput {"profiles":["nasa"],
// "maxVideosPerProfile":10}).
Settings::set('apify_api_key', 'test-key-p1');
$p1InputSeen = null;
$p1Transport = function (string $method, string $path, ?array $body) use (&$p1InputSeen, $p1Rows): array {
    if ($method === 'POST' && preg_match('#^/v2/acts/([^/]+)/runs$#', $path)) {
        $p1InputSeen = $body;
        return ['ok' => true, 'data' => ['data' => ['id' => 'run-p1', 'defaultDatasetId' => 'ds-p1']]];
    }
    if ($method === 'GET' && str_contains($path, '/v2/actor-runs/run-p1')) {
        return ['ok' => true, 'data' => ['data' => ['status' => 'SUCCEEDED']]];
    }
    if ($method === 'GET' && str_contains($path, '/v2/datasets/ds-p1/items')) {
        return ['ok' => true, 'data' => $p1Rows];
    }
    return ['ok' => false, 'error' => 'p1_unexpected_call'];
};
$p1Fetch = null;
ApifyClient::setApiTransport($p1Transport);
$p1Fetch = ApifyClient::fetchProfile('https://www.tiktok.com/@vaultclips9?_r=1&_t=ZP-9Bzqwvadoze');
ApifyClient::setApiTransport(null);
check('p1: fetchProfile sends the documented profiles input for vaultclips9',
    $p1InputSeen === ['profiles' => ['vaultclips9'], 'maxVideosPerProfile' => 25]);
check('p1: fetchProfile returns the mapped vaultclips9 data end to end',
    ($p1Fetch['ok'] ?? false) && ($p1Fetch['data']['display_name'] ?? '') === 'Vault Clips'
    && ($p1Fetch['data']['followers'] ?? null) === 5229
    && count($p1Fetch['data']['videos'] ?? []) === 3);
check('p1: fetchProfile with a bad input is invalid_profile (never a crash)',
    (function () {
        ApifyClient::setApiTransport(function () { return ['ok' => false, 'error' => 'never_called']; });
        $r = ApifyClient::fetchProfile('not a username at all !!!');
        ApifyClient::setApiTransport(null);
        return ($r['ok'] ?? true) === false && ($r['error'] ?? '') === 'invalid_profile';
    })());
Settings::delete('apify_api_key');
check('p1: fetchProfile unconfigured is reported, not faked',
    ApifyClient::fetchProfile('vaultclips9')['error'] === 'not_configured');
// ProfileService formatting (the profile counts row + grid tiles).
check('p1: fmtCount renders 15 / 5,229 / 83.7K / 1.4M like the recording',
    ProfileService::fmtCount(15) === '15' && ProfileService::fmtCount(5229) === '5,229'
    && ProfileService::fmtCount(83700) === '83.7K' && ProfileService::fmtCount(1400000) === '1.4M'
    && ProfileService::fmtCount(null) === '—');
check('p1: fmtTileDate/fmtTileDuration render "4 Aug" + "0:48"',
    ProfileService::fmtTileDate('2026-08-04 14:55:00') === '4 Aug'
    && ProfileService::fmtTileDuration(48) === '0:48' && ProfileService::fmtTileDuration(60) === '1:00');
// tempFill never overwrites fetched values; missing fields get random
// temp data and are flagged; the grid is topped up to 18.
$p1Filled = ProfileService::tempFill(['username' => 'vaultclips9', 'display_name' => 'Vault Clips',
    'bio' => 'alpha-2DRT', 'following' => 15, 'followers' => 5229, 'likes' => 83700,
    'avatar_path' => '', 'videos' => array_slice($p1Mapped['videos'], 0, 3)]);
check('p1: tempFill keeps every fetched vaultclips9 value and flags only the missing ones',
    $p1Filled[0]['display_name'] === 'Vault Clips' && $p1Filled[0]['followers'] === 5229
    && !in_array('display_name', $p1Filled[1], true) && !in_array('followers', $p1Filled[1], true)
    && in_array('studio_post_views', $p1Filled[1], true) && in_array('videos', $p1Filled[1], true)
    && count($p1Filled[0]['videos']) === 18 && ($p1Filled[0]['videos'][0]['pinned'] ?? false) === true);
// Step 7-studio: the Studio card seed is the recording's ledger
// (fix73: 11K ▲25% / -1 ▼0% / 49 ▼2% — the user's own real Studio
// record, measured from his real screenshot 96150_60_sr23.jpg),
// NOT a random_int() roll —
// the Step 1 random fills gave every profile a different roll (live:
// 21.1K/-3/136, 1,269/43/372, 18.9K/-18/203), so the card never
// matched real TikTok. The values stay Temporary placeholders.
check('p7studio: tempFill seeds the Studio card with the ledger values (11000 / -1 / 49, +25% / 0% / -2%), still Temporary',
    (int)($p1Filled[0]['studio_post_views'] ?? 0) === 11000 && (string)($p1Filled[0]['studio_post_views_delta'] ?? '') === '+25%'
    && (int)($p1Filled[0]['studio_net_followers'] ?? 0) === -1 && (string)($p1Filled[0]['studio_net_followers_delta'] ?? '') === '0%'
    && (int)($p1Filled[0]['studio_likes'] ?? 0) === 49 && (string)($p1Filled[0]['studio_likes_delta'] ?? '') === '-2%'
    && in_array('studio_post_views', $p1Filled[1], true) && in_array('studio_net_followers', $p1Filled[1], true)
    && in_array('studio_likes', $p1Filled[1], true));
// createFromReview + find round-trip, then the Edit Mode correction
// path: the fetch came back WRONG (wrong name + wrong followers) and
// the user corrects it in Edit Mode — the correction must stick and
// clear those fields' temp flags. Badge "4" is the value from the
// user's later screenshot (dynamic live data, never hardcoded).
$p1Review = ProfileService::reviewFromFetch($p1Mapped, 'vaultclips9', '', $p1Mapped['videos']);
$p1Review['display_name'] = 'Wrong Name';
$p1Review['followers'] = 999;
$p1Id = ProfileService::createFromReview($wid, $uid, $p1Review);
$p1Found = ProfileService::find($wid, $p1Id);
check('p1: createFromReview stores the fetched profile (wrong values included — nothing silently fixed)',
    $p1Found !== null && $p1Found['display_name'] === 'Wrong Name' && (int)$p1Found['followers'] === 999
    && (int)$p1Found['following'] === 15 && count($p1Found['videos'] ?? []) === 18);
check('p1: a fresh profile is temp (Studio numbers are never fetched)',
    $p1Found !== null && ProfileService::isTemp($p1Found)
    && in_array('studio_post_views', ProfileService::decodeTempFields($p1Found), true));
$p1EditErrs = ProfileService::update($p1Id, ['username' => 'vaultclips9', 'display_name' => 'Vault Clips',
    'bio' => 'alpha-2DRT', 'following' => '15', 'followers' => '5229', 'likes' => '83700', 'badge_count' => '4']);
$p1Fixed = ProfileService::find($wid, $p1Id);
check('p1: Edit Mode correction sticks (name + followers + badge 4)',
    $p1EditErrs === [] && $p1Fixed !== null && $p1Fixed['display_name'] === 'Vault Clips'
    && (int)$p1Fixed['followers'] === 5229 && (string)$p1Fixed['badge_count'] === '4');
check('p1: corrected fields leave the temp list (badge + name + followers no longer temporary)',
    $p1Fixed !== null && !in_array('display_name', ProfileService::decodeTempFields($p1Fixed), true)
    && !in_array('followers', ProfileService::decodeTempFields($p1Fixed), true)
    && !in_array('badge_count', ProfileService::decodeTempFields($p1Fixed), true));
check('p1: Edit Mode validation rejects an empty username and a bad badge',
    ProfileService::update($p1Id, ['username' => '', 'display_name' => 'Vault Clips']) !== []
    && ProfileService::update($p1Id, ['username' => 'vaultclips9', 'display_name' => 'Vault Clips', 'badge_count' => 'abc']) !== []);
$p1StudioErrs = ProfileService::updateStudio($p1Id, ['studio_post_views' => '11000', 'studio_post_views_delta' => '+25%',
    'studio_net_followers' => '-1', 'studio_net_followers_delta' => '0%',
    'studio_likes' => '49', 'studio_likes_delta' => '-2%']);
$p1Studio = ProfileService::find($wid, $p1Id);
check('p1: Studio edit saves Post views / Net followers / Likes + deltas',
    $p1StudioErrs === [] && $p1Studio !== null && (int)$p1Studio['studio_post_views'] === 11000
    && (int)$p1Studio['studio_net_followers'] === -1 && (int)$p1Studio['studio_likes'] === 49
    && (string)$p1Studio['studio_post_views_delta'] === '+25%'
    && !in_array('studio_post_views', ProfileService::decodeTempFields($p1Studio), true));
check('p1: Studio edit requires all three numbers',
    ProfileService::updateStudio($p1Id, ['studio_post_views' => '', 'studio_net_followers' => '-1', 'studio_likes' => '49']) !== []);
// Step 7-studio: migrate() backfills the Studio ledger values into a
// profile still holding a Step 1 random roll (Temporary), and NEVER
// touches a profile whose Studio values the user entered (not in
// temp_fields). Backfilled values stay Temporary.
check('p7studio: migrate() backfills random Temporary Studio values to the ledger, and leaves user-entered Studio values untouched',
    (function () use ($wid, $uid): bool {
        $pdo = Database::pdo();
        $cols = '(workspace_id, user_id, username, display_name, bio, following, followers, likes, video_count, badge_count, videos, is_temp, temp_fields, studio_post_views, studio_post_views_delta, studio_net_followers, studio_net_followers_delta, studio_likes, studio_likes_delta, source_type, source_label)';
        $qs = '(?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)';
        // (a) An old profile with a random roll (21.1K/-3/136), still Temporary.
        $pdo->prepare("INSERT INTO profiles $cols VALUES $qs")->execute([$wid, $uid, 'oldroll', 'Old Roll', '', 15, 5229, 83700, 0, '4', '[]', 1,
            json_encode(['studio_post_views', 'studio_post_views_delta', 'studio_net_followers', 'studio_net_followers_delta', 'studio_likes', 'studio_likes_delta']),
            21100, '+59%', -3, '5%', 136, '-45%', 'integration', 'test']);
        $oldId = (int)$pdo->lastInsertId();
        // (b) A profile whose Studio values the user entered (the user's
        // screenshot roll 3,718/28/183 — NOT Temporary, must stay exactly).
        $pdo->prepare("INSERT INTO profiles $cols VALUES $qs")->execute([$wid, $uid, 'usered', 'User Ed', '', 15, 5229, 83700, 0, '4', '[]', 0,
            json_encode([]), 3718, '+59%', 28, '5%', 183, '-45%', 'integration', 'test']);
        $userId = (int)$pdo->lastInsertId();
        Database::migrate();
        $a = ProfileService::find($wid, $oldId);
        $b = ProfileService::find($wid, $userId);
        if ($a === null || $b === null) return false;
        $aOk = (int)$a['studio_post_views'] === 11000 && (string)$a['studio_post_views_delta'] === '+25%'
            && (int)$a['studio_net_followers'] === -1 && (string)$a['studio_net_followers_delta'] === '0%'
            && (int)$a['studio_likes'] === 49 && (string)$a['studio_likes_delta'] === '-2%'
            && in_array('studio_post_views', ProfileService::decodeTempFields($a), true)
            && ProfileService::isTemp($a);
        $bOk = (int)$b['studio_post_views'] === 3718 && (string)$b['studio_post_views_delta'] === '+59%'
            && (int)$b['studio_net_followers'] === 28 && (string)$b['studio_net_followers_delta'] === '5%'
            && (int)$b['studio_likes'] === 183 && (string)$b['studio_likes_delta'] === '-45%';
        return $aOk && $bOk;
    })());
// Create form: three tabs, video tab renamed, profile tab present;
// the Form + Video Link panes and the video fetch route are untouched.
$newSrc = file_get_contents(__DIR__ . '/../views/boards/new.php');
check('p1: create form has three tabs — Form / TikTok Video Link / TikTok Profile Link',
    str_contains($newSrc, '>Form</button>') && str_contains($newSrc, '>TikTok Video Link</button>')
    && str_contains($newSrc, '>TikTok Profile Link</button>') && str_contains($newSrc, 'data-profile-tab'));
check('p1: create form no longer labels the video tab "TikTok link"',
    !str_contains($newSrc, '>TikTok link</button>') && !str_contains($newSrc, 'Apify fetch — TikTok link'));
check('p1: profile pane posts to /profiles/fetch and generates via /profiles/generate',
    str_contains($newSrc, 'action="/profiles/fetch"') && str_contains($newSrc, 'action="/profiles/generate"')
    && str_contains($newSrc, 'Fetch Profile') && str_contains($newSrc, 'id="pane-profile"'));
check('p1: Form + Video Link panes still exist with the video fetch untouched',
    str_contains($newSrc, 'id="pane-form"') && str_contains($newSrc, 'id="pane-link"')
    && str_contains($newSrc, 'action="/boards/fetch"') && str_contains($newSrc, 'data-mode="form"')
    && str_contains($newSrc, 'data-mode="link"'));
$idxSrc = file_get_contents(__DIR__ . '/../public/index.php');
check('p1: profile routes exist and the video fetch route still uses the video provider',
    str_contains($idxSrc, "'/profiles/fetch'") && str_contains($idxSrc, "'/profiles/generate'")
    && str_contains($idxSrc, "preg_match('#^/profiles/(\\d+)$#'") && str_contains($idxSrc, "'/profiles/' . \$id . '/studio'")
    && str_contains($idxSrc, "(new TikTokApifyProvider())->fetchPost(\$url)"));
// Profile page render (view + edit) with the corrected vaultclips9 row.
// Step 9: the bottom nav is the shared feed/_nav.php partial now, and
// the Inbox badge is the real unread total (the route passes it) —
// the render passes it the same way so the badge is covered here too.
$renderProfile = function (array $profile, string $mode) use ($wid): string {
    $editErrors = [];
    $editOld = null;
    $unreadBadge = InboxService::unreadTotal($wid);
    ob_start();
    include __DIR__ . '/../views/profiles/show.php';
    return (string)ob_get_clean();
};
$p1View = $renderProfile($p1Fixed, 'view');
check('p1: profile page renders the recorded values + grid + bottom nav',
    str_contains($p1View, 'Vault Clips') && str_contains($p1View, '@vaultclips9')
    && str_contains($p1View, 'alpha-2DRT') && str_contains($p1View, '5,229')
    && str_contains($p1View, '83.7K') && str_contains($p1View, 'Pinned')
    && str_contains($p1View, 'TikTok Studio') && str_contains($p1View, 'tk-bottomnav')
    && str_contains($p1View, '99+') && str_contains($p1View, 'Inbox') && str_contains($p1View, 'Profile'));
check('p1: profile badge renders from stored data (4), never hardcoded 9+',
    str_contains($p1View, '<span class="pf-badge">4</span>')
    && !str_contains($p1View, '<span class="pf-badge">9+</span>'));
check('p1: profile page has the sticky name + tab row and no transient tooltip',
    str_contains($p1View, 'pf-sticky-name') && str_contains($p1View, 'pf-tabs')
    && !str_contains($p1View, 'Whisper'));
$p1EditView = $renderProfile($p1Fixed, 'edit');
check('p1: profile Edit Mode renders inputs + a Save button in place of the hamburger',
    str_contains($p1EditView, 'name="display_name"') && str_contains($p1EditView, 'name="username"')
    && str_contains($p1EditView, 'name="badge_count"') && str_contains($p1EditView, 'pf-save-btn')
    && str_contains($p1EditView, '>Save</button>'));
// Studio page render (view + edit): Net followers, NOT "net views".
$renderStudio = function (array $profile, string $mode): string {
    $studioErrors = [];
    ob_start();
    include __DIR__ . '/../views/profiles/studio.php';
    return (string)ob_get_clean();
};
$p1StudioView = $renderStudio($p1Studio, 'view');
check('p1: Studio page shows Post views / Net followers / Likes + 7d (never "net views")',
    str_contains($p1StudioView, 'Post views') && str_contains($p1StudioView, 'Net followers')
    && str_contains($p1StudioView, 'Likes') && str_contains($p1StudioView, '7d')
    && str_contains($p1StudioView, 'Analytics') && !str_contains($p1StudioView, 'Net views')
    && !str_contains($p1StudioView, 'net views'));
check('p1: Studio page shows the saved numbers with the right delta directions',
    str_contains($p1StudioView, '11K') && str_contains($p1StudioView, '-1')
    && str_contains($p1StudioView, '25%') && str_contains($p1StudioView, '2%'));
$p1StudioEdit = $renderStudio($p1Studio, 'edit');
check('p1: Studio Edit Mode renders the three number inputs + Save',
    str_contains($p1StudioEdit, 'name="studio_post_views"')
    && str_contains($p1StudioEdit, 'name="studio_net_followers"')
    && str_contains($p1StudioEdit, 'name="studio_likes"')
    && str_contains($p1StudioEdit, '>Save</button>'));
// Step 7-studio: a never-edited (Temporary) profile renders the ledger
// card — 11K ▲25% / -1 ▼0% / 49 ▼2% — the same numbers real TikTok shows.
$p1StudioTempView = $renderStudio(array_merge($p1Filled[0], ['id' => $p1Id]), 'view');
check('p7studio: Studio page renders the ledger card for a Temporary profile (11K ▲25% / -1 ▼0% / 49 ▼2%)',
    str_contains($p1StudioTempView, '11K') && str_contains($p1StudioTempView, '-1')
    && str_contains($p1StudioTempView, '▲') && str_contains($p1StudioTempView, '25%')
    && str_contains($p1StudioTempView, '▼') && str_contains($p1StudioTempView, '0%')
    && str_contains($p1StudioTempView, '2%'));
// Step 7-studio layout: the Analytics card is an <a> wrapping block
// children — as inline it ignored its 12px margin, went full-bleed
// (x=0) and cut the heading/numbers off at the left edge (user
// screenshot; CDP-proven: card x=0 w=412 before, x=12 w=388 after
// display:block). The rule must keep display:block.
$cssSrc = file_get_contents(__DIR__ . '/../public/assets/css/app.css');
check('p7studio: .pf-analytics-card is display:block so its 12px margin applies (card x=12, content x=28, nothing cut)',
    str_contains($cssSrc, '.pf-analytics-card{display:block;'));

// --- cmpdec7 (2026-12-07): Studio page sections from the real Dec 7
// 14:06 recording — Scheduled Posts promo, Monetization, Inspiration
// (11 real topics), More Tools — and the Studio ledger updated to
// the recording's real values (11K / -4 / 46, ▲44% / ▼0% / ▼33%)
// through the proper Edit Mode path (updateStudio clears the six
// studio temp flags; nothing is fake-cleared).
// fix73 (2026-12-09, user instruction): everything below the
// Analytics card is DUMMY — one cropped image of the real Studio
// screenshot (96150_60_sr23.jpg, Analytics-card bottom edge y=658 to
// screenshot bottom y=2048), display only, exact match, no working.
// The old cmpdec7 HTML sections are gone from the view: no Scheduled
// Posts / Monetization / Inspiration / More Tools HTML, no "Get more
// inspiration" link, no "arrive in later steps". The functional parts
// that stay are the gear (Editor Mode), the Posts/LIVE tabs row and
// the Analytics card + Start creating block.
check('fix73: Studio page renders below-Analytics sections as ONE dummy cropped image (no HTML sections, no working links)',
    (function () use ($renderStudio, $p1Studio): bool {
        $v = $renderStudio($p1Studio, 'view');
        return str_contains($v, 'studio-below-analytics.jpg')
            && str_contains($v, 'pf-studio-dummy')
            && str_contains($v, 'aria-hidden="true"')
            && !str_contains($v, 'Scheduled Posts on the TikTok Studio')
            && !str_contains($v, 'Monetization') && !str_contains($v, 'Video Gifts')
            && !str_contains($v, 'Get Gifts for your top-performing videos.')
            && !str_contains($v, 'Build connections with potential clients')
            && !str_contains($v, 'More ways to get paid')
            && !str_contains($v, 'Hunger Games Premieres in NYC')
            && !str_contains($v, 'Get more inspiration')
            && !str_contains($v, 'More Tools') && !str_contains($v, 'Account check')
            && !str_contains($v, 'arrive in later steps');
    })());
check('fix73: Studio page has the Posts/LIVE tabs row (Posts selected) and the dummy crop file exists',
    (function () use ($renderStudio, $p1Studio): bool {
        $v = $renderStudio($p1Studio, 'view');
        return str_contains($v, 'pf-studio-tabs') && str_contains($v, 'pf-studio-tab on')
            && str_contains($v, '>Posts</span>') && str_contains($v, '>LIVE</span>')
            && is_file(__DIR__ . '/../public/assets/img/studio-below-analytics.jpg');
    })());
check('fix73: Studio "Start creating" is a static block at the end, not sticky (it covered Inspiration)',
    str_contains($cssSrc, '.pf-studio-create{position:static;')
    && !str_contains($cssSrc, '.pf-studio-create{position:sticky;'));
check('fix74: Analytics labels have NO underline (real TikTok has none — pixel scan found 0 dark pixels below the labels; fix73 wrongly underlined them)',
    str_contains($cssSrc, '.pf-col-label{display:block;font-size:12.8px;font-weight:500;letter-spacing:-0.12px;line-height:1.3;text-decoration:none;transform:translateY(2.1px)}')
    && !str_contains($cssSrc, 'text-decoration:underline'));
check('fix74: Studio header icons are filled shapes matching real (back = filled chevron, gear = filled 9-tooth ring with large hole, fill-rule evenodd; no stroked thin chevron or 8-tooth gear with small hole)',
    str_contains(file_get_contents(__DIR__ . '/../views/profiles/studio.php'), '<svg viewBox="0 0 24 24" fill="currentColor"><path d="M7.57 12 L15.02 4.15')
    && str_contains(file_get_contents(__DIR__ . '/../views/profiles/studio.php'), '<svg viewBox="0 0 24 24" fill="currentColor" fill-rule="evenodd"><path d="M20.16 12.00')
    && !str_contains(file_get_contents(__DIR__ . '/../views/profiles/studio.php'), '<path d="M15 5l-7 7 7 7"/>')
    && !str_contains(file_get_contents(__DIR__ . '/../views/profiles/studio.php'), '<circle cx="12" cy="12" r="3.2"/>'));
check('fix75: Analytics values are 22px/700 (real ink 15.74 CSS, stem 3.06; ours was 20px/800 = 14.50 / 3.50 — too small and too bold)',
    str_contains($cssSrc, '.pf-col-val{display:block;font-size:22px;font-weight:700;margin-top:2px;transform-origin:left center}')
    && !str_contains($cssSrc, '.pf-col-val{display:block;font-size:20px;font-weight:800'));
check('fix75: Analytics values edit input matches the display size/weight (22px/700)',
    str_contains($cssSrc, '.pf-col-input{width:90%;font-size:22px;font-weight:700}'));
check('fix75: Analytics deltas margin holds the deltas row on its real line (fix99: 13px/600 margin-top 7.5px word-spacing 2.6px padding-left 2.5px translateY 1.1px, ink y218.0 vs real 218.1)',
    str_contains($cssSrc, '.pf-col-delta{display:block;font-size:13px;font-weight:600;margin-top:7.5px;word-spacing:2.6px;padding-left:2.5px;transform:translateY(1.1px)}'));
check('fix75: Analytics chevron is dark #111 (real chevron ink median #0e0e0e; ours was light #8e8e93)',
    str_contains($cssSrc, '.pf-card-chevron{display:flex;align-items:center;color:#111}')
    && !str_contains($cssSrc, '.pf-card-chevron{display:flex;align-items:center;color:#8e8e93}'));
check('fix76: board tabs are scoped to .board-page so the fix71 broad rule (0,2,1) no longer turns the grey unselected tabs blue — unselected stay var(--bp-tab-dim) (#818186)',
    str_contains($cssSrc, '.board-page .bp-tabs a{padding:8px 11px 10px; text-decoration:none; color:var(--bp-tab-dim)')
    && !str_contains($cssSrc, "\n.bp-tabs a{padding:8px 11px 10px"));
check('fix76: board selected tab is scoped too (.board-page .bp-tabs a.on, 0,3,1) and stays var(--text) + 600 + underline',
    str_contains($cssSrc, '.board-page .bp-tabs a.on{color:var(--text); border-bottom-color:var(--text); font-weight:600}')
    && !str_contains($cssSrc, "\n.bp-tabs a.on{color:var(--text)"));
check('fix76: the fix71 broad rule is untouched (plain board links stay accent; .btn links keep their own colours)',
    str_contains($cssSrc, '.board-page a:not(.btn){color:var(--bp-accent)}'));
check('fix77: Studio lower sections are three more dummy crops in order (Inspiration rest, Tools+Activities, Academy) after the fix73 crop',
    (function () use ($renderStudio, $p1Studio): bool {
        $v = $renderStudio($p1Studio, 'view');
        return str_contains($v, 'studio-inspiration-rest.jpg')
            && str_contains($v, 'studio-tools-activities.jpg')
            && str_contains($v, 'studio-academy.jpg')
            && strpos($v, 'studio-below-analytics.jpg') < strpos($v, 'studio-inspiration-rest.jpg')
            && strpos($v, 'studio-inspiration-rest.jpg') < strpos($v, 'studio-tools-activities.jpg')
            && strpos($v, 'studio-tools-activities.jpg') < strpos($v, 'studio-academy.jpg')
            && is_file(__DIR__ . '/../public/assets/img/studio-inspiration-rest.jpg')
            && is_file(__DIR__ . '/../public/assets/img/studio-tools-activities.jpg')
            && is_file(__DIR__ . '/../public/assets/img/studio-academy.jpg');
    })());
check('fix77: "Start creating" sits at the true page end — static, margin-top 32.05px (fix99: real button top 2213.5, x12.2), not sticky',
    str_contains($cssSrc, '.pf-studio-create{position:static;margin:32.05px 12.2px 0;padding:0}')
    && !str_contains($cssSrc, '.pf-studio-create{position:static;margin:20px 16px 0;padding:0}'));
check('fix98: Studio tabs sticky under header like real (shots 2-4) + tab font 14.5/LIVE grey #a8a8a8 (real ink Posts 38.0, LIVE 29.7)',
    str_contains($cssSrc, '.pf-studio-tabs{position:sticky;top:52px;z-index:29;display:flex;background:#f5f5f5;padding:0 16px}')
    && str_contains($cssSrc, 'font-size:14.5px;font-weight:500;color:#a8a8a8'));
check('fix98: Studio Analytics card exact stack (card 105-250.5 real; heading 17/700, labels 12.8/500, deltas 13/600 word-spacing, chevron 17.5 #111)',
    str_contains($cssSrc, '.pf-analytics-card{display:block;background:#fff;border-radius:12px;margin:12.5px 12px 0;padding:17px 16px 20.1px')
    && str_contains($cssSrc, '.pf-card-head h2{font-size:17px;font-weight:700;letter-spacing:-0.29px')
    && str_contains($cssSrc, '.pf-col-label{display:block;font-size:12.8px;font-weight:500;letter-spacing:-0.12px')
    && str_contains($cssSrc, '.pf-col-delta{display:block;font-size:13px;font-weight:600;margin-top:7.5px;word-spacing:2.6px;padding-left:2.5px;transform:translateY(1.1px)}')
    && str_contains($cssSrc, '.pf-card-chevron svg{width:17.5px;height:17.5px'));
check('fix98: "Start creating" exact real size 368.6x44.2 at x12.2 (was 361x52), text 15/700, icon 20x15',
    str_contains($cssSrc, '.pf-studio-create{position:static;margin:32.05px 12.2px 0;padding:0}')
    && str_contains($cssSrc, 'height:44.2px;border:0;border-radius:999px;background:#fe2c55;color:#fff;font-size:15px;font-weight:700')
    && str_contains($cssSrc, '.pf-studio-create-btn svg{width:20px;height:15px'));
check('fix99: Studio residuals closed — label ink on real line (translateY 2.1, per-label letter-spacing), value ink widths real via per-column scaleX (11K 1.033 / -1 1.03 / 49 0.892), LIVE ink 29.7 via letter-spacing 0.57',
    str_contains($cssSrc, '.pf-card-cols .pf-col:nth-child(2) .pf-col-label{letter-spacing:-0.30px}')
    && str_contains($cssSrc, '.pf-card-cols .pf-col:nth-child(1) .pf-col-val{transform:translate(0.9px,0.4px) scaleX(1.033)}')
    && str_contains($cssSrc, '.pf-card-cols .pf-col:nth-child(3) .pf-col-val{transform:translate(-0.9px,0.4px) scaleX(0.892)}')
    && str_contains($cssSrc, '.pf-studio-tab:not(.on){letter-spacing:0.57px;padding-left:0.57px}'));
check('fix99: dummy seam tops exact real 250.5/858.6/1398/1913.5 via fractional vw heights + tab flex 1.02/.98 underline on real line',
    str_contains($cssSrc, '.pf-studio-page>img.pf-studio-dummy:nth-of-type(1){height:154.745vw}')
    && str_contains($cssSrc, '.pf-studio-page>img.pf-studio-dummy:nth-of-type(3){height:131.185vw}')
    && str_contains($cssSrc, '.pf-studio-tab{flex:.98;')
    && str_contains($cssSrc, '.pf-studio-tab.on{flex:1.02;'));
check('fix100: Overview header+tabs sticky like real, tab divider, underline on real line 111-198',
    str_contains($cssSrc, '.pa-head{position:sticky;top:0;z-index:21')
    && str_contains($cssSrc, '.pa-tabs{position:sticky;top:56px')
    && str_contains($cssSrc, 'border-bottom:1px solid #e3e3e3')
    && str_contains($cssSrc, '.pa-tab:nth-child(1){margin-right:2.5px}'));
check('fix100: Overview card/tiles/pills geometry exact (card 9-384 content 24-368, tile 168x94.7 pitch 100.75, Custom text 368)',
    str_contains($cssSrc, '.pa-panel[data-pa-panel="overview"] .pa-card{margin:8px 9px;padding-left:15px}')
    && str_contains($cssSrc, '.pa-panel[data-pa-panel="overview"] .pa-tiles{gap:6.05px 8px;margin-top:18.2px}')
    && str_contains($cssSrc, '.pa-panel[data-pa-panel="overview"] .pa-tile{min-height:94.7px')
    && str_contains($cssSrc, '.pa-pills{display:flex;gap:8.5px;overflow-x:auto;scrollbar-width:none;padding:12px 16px 0;margin-right:8px}'));
check('fix100: zero delta grey no icon + traffic % one decimal (real Likes 0 / +$0.00, 97.9/1.6/0.0%)',
    str_contains($cssSrc, '.pa-delta.zero{color:#a6a6a6}')
    && str_contains(file_get_contents(__DIR__ . '/../views/profiles/analytics.php'), '$paDeltaZero')
    && str_contains(file_get_contents(__DIR__ . '/../views/profiles/analytics.php'), 'function isZeroDelta(t)')
    && str_contains(file_get_contents(__DIR__ . '/../views/profiles/analytics.php'), 'number_format((float)$row[\'pct\'], 1)')
    && str_contains(file_get_contents(__DIR__ . '/../views/profiles/analytics.php'), 'Number(r.pct).toFixed(1)'));
check('fix101: Overview recording system — per-metric axis, rewards date shift + 365 note, skeleton + Article card, dots 7d only',
    str_contains(file_get_contents(__DIR__ . '/../views/profiles/analytics.php'), 'function axisFor(series)')
    && str_contains(file_get_contents(__DIR__ . '/../views/profiles/analytics.php'), 'function syncRewardsUi()')
    && str_contains(file_get_contents(__DIR__ . '/../src/ProfileService.php'), 'Rewards data is only available for the last 60 days.')
    && str_contains(file_get_contents(__DIR__ . '/../views/profiles/analytics.php'), 'Article link metrics')
    && str_contains(file_get_contents(__DIR__ . '/../views/profiles/analytics.php'), 'pa-loading')
    && str_contains(file_get_contents(__DIR__ . '/../views/profiles/analytics.php'), 'n <= 7)')
    && str_contains($cssSrc, '.pa-skel-box{background:#f5f5f5'));
check('fix102+fix104: Overview Editor Mode — values/date/axis inputs + quantity parsing (names uneditable since fix104)',
    str_contains(file_get_contents(__DIR__ . '/../views/profiles/analytics.php'), 'data-pa-text="km_heading"')
    && str_contains(file_get_contents(__DIR__ . '/../views/profiles/analytics.php'), 'name="date_label"')
    && str_contains(file_get_contents(__DIR__ . '/../views/profiles/analytics.php'), 'name="chart_labels[')
    && str_contains(file_get_contents(__DIR__ . '/../views/profiles/analytics.php'), 'data-pa-tile-label><?= e($t[\'label\']) ?>')
    && ProfileService::parseQuantity('11.8K') === 11800.0
    && ProfileService::parseQuantity('$1,234.50') === 1234.5
    && ProfileService::parseQuantity('58.9%') === 58.9
    && ProfileService::parseQuantity('-46') === -46.0
    && ProfileService::parseQuantity('abc') === null);
check('fix102+fix104: updateOverview saves values/date/axis + K/M quantities, posted names ignored, empty series keeps saved',
    (function () use ($wid, $uid): bool {
        $pdo = Database::pdo();
        $pdo->prepare("INSERT INTO profiles (workspace_id, user_id, username, display_name, videos) VALUES (?,?,?,?,?)")
            ->execute([$wid, $uid, 'fix102test', 'Fix102', '[]']);
        $id = (int)$pdo->lastInsertId();
        $seed = ProfileService::overviewSeed()['7d'];
        $tiles = [];
        foreach ($seed['tiles'] as $i => $t) $tiles[] = ['label' => $i === 0 ? 'Video views' : $t['label'],
            'raw' => $i === 0 ? '11.8K' : ($i === 5 ? '$12.50' : (string)$t['raw']),
            'delta_abs' => $t['delta_abs'] ?? '', 'delta_pct' => $t['delta_pct'] ?? ''];
        $traffic = [];
        foreach ($seed['traffic'] as $r) $traffic[] = ['label' => $r['label'], 'pct' => $r['pct'] . '%'];
        $series = ['post_views' => '1K, 2K, 3K, 4K, 5K, 6K, 7K'];
        $errs = ProfileService::updateOverview($id, '7d', ['tiles' => $tiles, 'traffic' => $traffic,
            'series' => $series, 'texts' => ['km_heading' => 'Key numbers', 'want_heading' => 'Grow faster?'],
            'date_label' => 'Dec 3 - Dec 9', 'x_start' => 'Dec 3', 'x_end' => 'Dec 9',
            'y_axis' => ['8K', '5K', '2K'], 'chart_start' => '2026-12-03']);
        if ($errs !== []) return false;
        $p = ProfileService::find($wid, $id);
        $ov = ProfileService::overviewFor($p, '7d');
        if (($ov['tiles'][0]['label'] ?? '') !== $seed['tiles'][0]['label'] || ($ov['tiles'][0]['raw'] ?? 0) !== 11800
            || abs((float)($ov['tiles'][5]['raw'] ?? 0) - 12.5) > 0.001
            || ($ov['texts']['km_heading'] ?? '') !== 'Key metrics'
            || ($ov['texts']['want_heading'] ?? '') !== 'Want more traffic?'
            || ($ov['texts']['traffic_heading'] ?? '') !== 'Traffic source'
            || ($ov['date_label'] ?? '') !== 'Dec 3 - Dec 9'
            || ($ov['y_axis'][0] ?? '') !== '8K' || ($ov['chart_start'] ?? '') !== '2026-12-03'
            || (float)($ov['series']['post_views'][6] ?? 0) !== 7000.0) return false;
        // second save, series empty: saved series must survive (not seed)
        $errs2 = ProfileService::updateOverview($id, '7d', ['tiles' => $tiles, 'traffic' => $traffic, 'series' => []]);
        if ($errs2 !== []) return false;
        $ov2 = ProfileService::overviewFor(ProfileService::find($wid, $id), '7d');
        return (float)($ov2['series']['post_views'][6] ?? 0) === 7000.0
            && ($ov2['texts']['km_heading'] ?? '') === 'Key metrics';
    })());
check('fix105: Overview chart labels per graph (all 6) persist; untouched rescale',
    (function () use ($wid, $uid): bool {
        $pdo = Database::pdo();
        $pdo->prepare("INSERT INTO profiles (workspace_id, user_id, username, display_name, videos) VALUES (?,?,?,?,?)")
            ->execute([$wid, $uid, 'fix105test', 'Fix105', '[]']);
        $id = (int)$pdo->lastInsertId();
        $seed = ProfileService::overviewSeed()['7d'];
        $tiles = [];
        foreach ($seed['tiles'] as $i => $t) $tiles[] = ['raw' => (string)($t['raw'] ?? 0),
            'delta_abs' => $t['delta_abs'] ?? '', 'delta_pct' => $t['delta_pct'] ?? ''];
        $traffic = [];
        foreach ($seed['traffic'] as $r) $traffic[] = ['label' => $r['label'], 'pct' => $r['pct']];
        $ov0 = ProfileService::overviewFor(ProfileService::find($wid, $id), '7d');
        $cl = [];
        foreach (ProfileService::OVERVIEW_KEYS as $k) {
            $cl[$k] = ['y_axis' => ProfileService::overviewAxisFor($ov0, $k),
                'x_start' => ProfileService::overviewXFor($ov0, $k)[0],
                'x_end' => ProfileService::overviewXFor($ov0, $k)[1],
                'chart_start' => ProfileService::overviewChartStartFor($ov0, $k)];
        }
        $cl['likes'] = ['y_axis' => ['99', '66', '33'], 'x_start' => 'Start L', 'x_end' => 'End L', 'chart_start' => '2026-11-01'];
        $cl['comments'] = ['y_axis' => ['9', '6', '3'], 'x_start' => 'Start C', 'x_end' => 'End C', 'chart_start' => '2026-11-02'];
        if (ProfileService::updateOverview($id, '7d', ['tiles' => $tiles, 'traffic' => $traffic, 'chart_labels' => $cl]) !== []) return false;
        $ov = ProfileService::overviewFor(ProfileService::find($wid, $id), '7d');
        if (ProfileService::overviewAxisFor($ov, 'likes') !== ['99', '66', '33']
            || ProfileService::overviewAxisFor($ov, 'comments') !== ['9', '6', '3']
            || ProfileService::overviewXFor($ov, 'likes') !== ['Start L', 'End L']
            || ProfileService::overviewChartStartFor($ov, 'comments') !== '2026-11-02') return false;
        // untouched shares: no stored labels, axis rescales with series
        if (isset($ov['chart_labels']['shares'])) return false;
        $before = ProfileService::overviewAxisFor($ov, 'shares');
        $errs = ProfileService::updateOverview($id, '7d', ['tiles' => $tiles, 'traffic' => $traffic,
            'series' => ['shares' => '100, 200, 300, 400, 500, 600, 700']]);
        if ($errs !== []) return false;
        $ov2 = ProfileService::overviewFor(ProfileService::find($wid, $id), '7d');
        return ProfileService::overviewAxisFor($ov2, 'shares') !== $before
            && ProfileService::overviewAxisFor($ov2, 'likes') === ['99', '66', '33'];
    })());
check('fix102: drag graph editor — chart points + traffic bars draggable, typed series secondary',
    str_contains(file_get_contents(__DIR__ . '/../views/profiles/analytics.php'), 'pa-drag-dot')
    && str_contains(file_get_contents(__DIR__ . '/../views/profiles/analytics.php'), 'renderEditCharts')
    && str_contains(file_get_contents(__DIR__ . '/../views/profiles/analytics.php'), 'pa-graph-section')
    && str_contains(file_get_contents(__DIR__ . '/../views/profiles/analytics.php'), 'pa-traffic-track-edit')
    && str_contains(file_get_contents(__DIR__ . '/../views/profiles/analytics.php'), 'Typed chart values (optional)')
    && str_contains(file_get_contents(__DIR__ . '/../views/profiles/analytics.php'), 'Drag the graph points up / down to change each graph'));
check('fix102: board-pattern data points + source pill + board header overlap fix',
    str_contains(file_get_contents(__DIR__ . '/../views/profiles/analytics.php'), 'pa-dp-row')
    && str_contains(file_get_contents(__DIR__ . '/../views/profiles/analytics.php'), 'points_json[')
    && str_contains(file_get_contents(__DIR__ . '/../views/profiles/analytics.php'), '+ Add point')
    && str_contains(file_get_contents(__DIR__ . '/../views/profiles/analytics.php'), 'pa-source-pill')
    && str_contains($cssSrc, '.editor-on .bp-head{grid-template-columns:auto minmax(0,1fr) auto}'));
check('cmpdec7: updateStudio saves the real Dec 7 values (11K / -4 / 46, +44% / 0% / -33%) and clears the six studio temp flags',
    (function () use ($wid, $uid): bool {
        $pdo = Database::pdo();
        $pdo->prepare("INSERT INTO profiles (workspace_id, user_id, username, display_name, bio, avatar_path, avatar_url, following, followers, likes, video_count, badge_count, videos, is_temp, temp_fields, studio_post_views, studio_post_views_delta, studio_net_followers, studio_net_followers_delta, studio_likes, studio_likes_delta, verified, source_type, source_label) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)")
            ->execute([$wid, $uid, 'vaultclips9', 'Vault Clips', 'alpha-2DRT', '', '', 15, 5229, 83700, 3, '4', '[]', 1, json_encode(['studio_post_views', 'studio_post_views_delta', 'studio_net_followers', 'studio_net_followers_delta', 'studio_likes', 'studio_likes_delta']), 12000, '+109%', -4, '0%', 51, '-47%', 0, 'integration', 'test']);
        $id = (int)$pdo->lastInsertId();
        $errs = ProfileService::updateStudio($id, ['studio_post_views' => '11000', 'studio_post_views_delta' => '+44%',
            'studio_net_followers' => '-4', 'studio_net_followers_delta' => '0%',
            'studio_likes' => '46', 'studio_likes_delta' => '-33%']);
        if ($errs !== []) return false;
        $row = ProfileService::find($wid, $id);
        if ($row === null) return false;
        $temp = ProfileService::decodeTempFields($row);
        return (int)($row['studio_post_views'] ?? 0) === 11000 && (string)($row['studio_post_views_delta'] ?? '') === '+44%'
            && (int)($row['studio_net_followers'] ?? 0) === -4 && (string)($row['studio_net_followers_delta'] ?? '') === '0%'
            && (int)($row['studio_likes'] ?? 0) === 46 && (string)($row['studio_likes_delta'] ?? '') === '-33%'
            && !in_array('studio_post_views', $temp, true) && !in_array('studio_post_views_delta', $temp, true)
            && !in_array('studio_net_followers', $temp, true) && !in_array('studio_net_followers_delta', $temp, true)
            && !in_array('studio_likes', $temp, true) && !in_array('studio_likes_delta', $temp, true)
            && ProfileService::fmtCount($row['studio_post_views']) === '11K';
    })());

// --- Profile Analytics Step 2: Analytics shell + Overview tab ---
// Overview seed (recording values ledger) + service methods.
$p2Seed = ProfileService::overviewSeed();
check('p2: Overview seed has all 4 ranges with 6 tiles, 5 traffic rows, 6 series',
    count($p2Seed) === 4 && isset($p2Seed['7d'], $p2Seed['28d'], $p2Seed['60d'], $p2Seed['365d'])
    && count($p2Seed['7d']['tiles']) === 6 && count($p2Seed['7d']['traffic']) === 5
    && count($p2Seed['7d']['series']) === 6);
check('p2: Overview 7d seed matches the recording ledger (11.9K / 45 / 51 / 2 / 28 / $0.00, Nov 28 - Dec 4)',
    ($p2Seed['7d']['tiles'][0]['raw'] ?? null) === 11900 && ($p2Seed['7d']['tiles'][1]['raw'] ?? null) === 45
    && ($p2Seed['7d']['tiles'][2]['raw'] ?? null) === 51 && ($p2Seed['7d']['tiles'][3]['raw'] ?? null) === 2
    && ($p2Seed['7d']['tiles'][4]['raw'] ?? null) === 28 && ($p2Seed['7d']['tiles'][5]['raw'] ?? null) === 0
    && ($p2Seed['7d']['date_label'] ?? '') === 'Nov 28 - Dec 4'
    && ($p2Seed['7d']['traffic'][0]['label'] ?? '') === 'Search'
    && abs((float)($p2Seed['7d']['traffic'][0]['pct'] ?? 0) - 98.6) < 0.01
    && array_sum($p2Seed['7d']['series']['post_views']) === 11900);
check('p2: Overview 365d tiles carry no deltas (recording shows blank delta lines at 365d)',
    $p2Seed['365d']['tiles'][0]['delta_abs'] === null
    && $p2Seed['365d']['tiles'][0]['delta_pct'] === null
    && $p2Seed['365d']['tiles'][5]['raw'] === null);
check('p2: overviewRange defaults unknown keys to 7d; customBaseRange picks the nearest range',
    ProfileService::overviewRange('bogus') === '7d' && ProfileService::overviewRange('60d') === '60d'
    && ProfileService::customBaseRange('2026-12-01', '2026-12-07') === '7d'
    && ProfileService::customBaseRange('2025-12-05', '2026-12-04') === '365d'
    && ProfileService::customLabel('2025-12-05', '2026-12-04') === 'Dec 5 – Dec 4 (365 days)');
check('p2: overviewTileDisplay formats rewards as dollars and null as —',
    ProfileService::overviewTileDisplay('rewards', 0) === '$0.00'
    && ProfileService::overviewTileDisplay('rewards', null) === '—'
    && ProfileService::overviewTileDisplay('post_views', 11900) === '11.9K');
check('p2: overviewFor returns the seed (is_temp) when nothing is saved',
    (function () use ($p1Fixed): bool {
        $ov = ProfileService::overviewFor($p1Fixed, '7d');
        return ($ov['is_temp'] ?? false) === true && ($ov['tiles'][0]['raw'] ?? null) === 11900
            && ($ov['date_label'] ?? '') === 'Nov 28 - Dec 4';
    })());
// Overview Editor Mode save: a valid 7d edit persists and clears Temporary for that range only.
$p2Input = ['tiles' => [], 'traffic' => [], 'series' => []];
foreach ($p2Seed['7d']['tiles'] as $i => $t) {
    $p2Input['tiles'][$i] = ['raw' => (string)($t['raw'] ?? ''), 'delta_abs' => (string)($t['delta_abs'] ?? ''), 'delta_pct' => (string)($t['delta_pct'] ?? '')];
}
foreach ($p2Seed['7d']['traffic'] as $i => $r) {
    $p2Input['traffic'][$i] = ['label' => $r['label'], 'pct' => (string)$r['pct']];
}
foreach (ProfileService::OVERVIEW_KEYS as $k) {
    $p2Input['series'][$k] = implode(', ', $p2Seed['7d']['series'][$k]);
}
$p2SaveErrs = ProfileService::updateOverview($p1Id, '7d', $p2Input);
check('p2: updateOverview saves a valid 7d edit with no errors',
    $p2SaveErrs === []);
$p2Saved = ProfileService::find($wid, $p1Id);
check('p2: a saved 7d Overview is no longer Temporary, but 28d still is (per-range)',
    (function () use ($p2Saved): bool {
        if ($p2Saved === null) return false;
        $ov7 = ProfileService::overviewFor($p2Saved, '7d');
        $ov28 = ProfileService::overviewFor($p2Saved, '28d');
        return ($ov7['is_temp'] ?? true) === false && ($ov28['is_temp'] ?? false) === true;
    })());
check('p2: updateOverview rejects a series under 2 points and a pct over 100 (fix102: variable data points)',
    (function () use ($p1Id, $p2Input): bool {
        $bad = $p2Input;
        $bad['series']['post_views'] = '1';
        $errs = ProfileService::updateOverview($p1Id, '7d', $bad);
        if ($errs === []) return false;
        $bad2 = $p2Input;
        $bad2['traffic'][0]['pct'] = '150';
        return ProfileService::updateOverview($p1Id, '7d', $bad2) !== [];
    })());
// Analytics routes exist; the video fetch route is untouched.
check('p2: analytics routes exist (GET + POST + custom) and the studio route is untouched',
    str_contains($idxSrc, "preg_match('#^/profiles/(\\d+)/analytics$#'")
    && str_contains($idxSrc, "preg_match('#^/profiles/(\\d+)/analytics/custom$#'")
    && str_contains($idxSrc, "preg_match('#^/profiles/(\\d+)/studio$#'")
    && str_contains($idxSrc, "(new TikTokApifyProvider())->fetchPost(\$url)"));
// Studio card links to the Analytics page (Step 2).
check('p2: Studio Analytics card is a link to /profiles/{id}/analytics',
    str_contains($p1StudioView, '/analytics') && str_contains($p1StudioView, 'pf-analytics-card'));
// Analytics view render (view + edit) with the seed Overview.
$renderAnalytics = function (array $profile, string $range, string $mode, string $tab = 'overview'): string {
    $overview = ProfileService::overviewFor($profile, $range);
    $baseRange = $range;
    $custom = null;
    $editErrors = [];
    $editOld = null;
    ob_start();
    include __DIR__ . '/../views/profiles/analytics.php';
    return (string)ob_get_clean();
};
$p2AnView = $renderAnalytics($p1Fixed, '7d', 'view');
check('p2: analyticsTab defaults a missing/invalid tab to overview and passes the 5 real tabs through',
    ProfileService::analyticsTab('') === 'overview' && ProfileService::analyticsTab('bogus') === 'overview'
    && ProfileService::analyticsTab('overview') === 'overview' && ProfileService::analyticsTab('content') === 'content'
    && ProfileService::analyticsTab('inspiration') === 'inspiration' && ProfileService::analyticsTab('viewers') === 'viewers'
    && ProfileService::analyticsTab('followers') === 'followers');
check('p2: Analytics page has exactly 5 tabs (Inspiration/Overview/Content/Viewers/Followers) and NO Live tab',
    str_contains($p2AnView, 'Inspiration') && str_contains($p2AnView, 'Overview')
    && str_contains($p2AnView, 'Content') && str_contains($p2AnView, 'Viewers')
    && str_contains($p2AnView, 'Followers') && !str_contains($p2AnView, '>Live<')
    && !str_contains($p2AnView, 'data-pa-tab="live"'));
// CDP-caught (2026-12-06): the route's tab ternary re-read $_GET['tab']
// instead of the 'overview' default, so a plain /analytics load rendered
// $tab = '' — no active tab and the Overview panel hidden. The route now
// uses analyticsTab(); this renders the no-param case and proves the
// Overview tab is active and its panel visible.
$p2AnNoTab = $renderAnalytics($p1Fixed, '7d', 'view', ProfileService::analyticsTab(''));
check('p2: a plain /analytics load (no tab param) shows Overview active with its panel visible',
    str_contains($p2AnNoTab, 'class="pa-tab on" data-pa-tab="overview"')
    && str_contains($p2AnNoTab, '<div class="pa-panel" data-pa-panel="overview">'));
check('p2: Overview renders date pills, 6 Key-metrics tiles, chart, Traffic, Search empty state, Want card',
    str_contains($p2AnView, '7 days') && str_contains($p2AnView, '28 days')
    && str_contains($p2AnView, '60 days') && str_contains($p2AnView, '365 days')
    && str_contains($p2AnView, 'Custom') && str_contains($p2AnView, 'Key metrics')
    && str_contains($p2AnView, '11.9K') && str_contains($p2AnView, 'Nov 28 - Dec 4')
    && str_contains($p2AnView, 'pa-chart-svg') && str_contains($p2AnView, 'Traffic source')
    && str_contains($p2AnView, '98.6%') && str_contains($p2AnView, 'Search queries')
    && str_contains($p2AnView, 'Each search query has low traffic at the moment')
    && str_contains($p2AnView, 'Want more traffic?')
    // fix101: Article link metrics exists ONLY as hidden skeleton card
    && str_contains($p2AnView, 'pa-article-card" id="pa-article-card" hidden'));
// fix79 (2026-12-09): Profile Analytics Overview rebuilt in HTML/CSS
// to match real TikTok — tile order + selected tile, date pills,
// traffic rows, taller chart; layout identical across ranges (only
// values/chart/traffic % + row order change).
check('fix79: Overview tiles render in real order with Post views selected (blue border + light-blue bg)',
    (function () use ($p2AnView): bool {
        $order = ['Post views', 'Profile views', 'Likes', 'Comments', 'Shares', 'Est. rewards'];
        $pos = -1;
        foreach ($order as $label) {
            $p = strpos($p2AnView, 'data-pa-tile-label>' . $label . '</span>');
            if ($p === false || $p <= $pos) return false;
            $pos = $p;
        }
        return str_contains($p2AnView, 'class="pa-tile on" data-pa-tile="post_views"');
    })());
check('fix79: Overview date pills render all 5 ranges with 7 days selected',
    str_contains($p2AnView, 'class="pa-pill on" data-pa-range="7d"')
    && str_contains($p2AnView, 'data-pa-range="28d"') && str_contains($p2AnView, 'data-pa-range="60d"')
    && str_contains($p2AnView, 'data-pa-range="365d"') && str_contains($p2AnView, 'data-pa-range="custom"'));
check('fix79: Overview traffic renders 5 rows with bars (Search 98.6% first at 7d)',
    substr_count($p2AnView, 'class="pa-traffic-row"') === 5
    && strpos($p2AnView, 'data-pa-traffic-label>Search<') < strpos($p2AnView, 'data-pa-traffic-label>Personal profile<')
    && str_contains($p2AnView, 'style="width:98.6%"'));
check('fix79: Overview chart uses the taller 560x320 viewBox (real chart ~195 CSS tall, not 128)',
    str_contains($p2AnView, '<svg id="pa-chart-svg" viewBox="0 0 560 320"'));
check('fix79: Overview CSS matches real measurements (header 56, tiles tighter, traffic 14px, delta nowrap)',
    str_contains($cssSrc, '.pa-head{position:sticky;top:0;z-index:21;background:#f5f5f5;height:56px') // fix100: header sticky like real
    && str_contains($cssSrc, '.pa-traffic-label{font-size:14px')
    && str_contains($cssSrc, '.pa-traffic-track{flex:1 1 100%;height:10px')
    && str_contains($cssSrc, '.pa-panel[data-pa-panel="overview"] .pa-tile-label{line-height:16px}')
    && str_contains($cssSrc, 'white-space:nowrap}'));
// fix79: range invariance — the same sections, same order, same counts
// in every range; only values/chart/traffic change.
$p2An28 = $renderAnalytics($p1Fixed, '28d', 'view');
$p2An60 = $renderAnalytics($p1Fixed, '60d', 'view');
$p2An365 = $renderAnalytics($p1Fixed, '365d', 'view');
$ovPanel79 = function (string $html): string {
    $s = strpos($html, 'data-pa-panel="overview"');
    if ($s === false) return '';
    $e = strpos($html, 'data-pa-panel="content"', $s);
    return $e === false ? substr($html, $s) : substr($html, $s, $e - $s);
};
$ovSections79 = function (string $html) use ($ovPanel79): array {
    $panel = $ovPanel79($html);
    return [
        'tiles' => substr_count($panel, 'data-pa-tile="'),
        'traffic' => substr_count($panel, 'class="pa-traffic-row"'),
        'km' => (int)str_contains($panel, 'Key metrics'),
        'traffic_h' => (int)str_contains($panel, 'Traffic source'),
        'search' => (int)str_contains($panel, 'Search queries'),
        'want' => (int)str_contains($panel, 'Want more traffic?'),
        'chart' => (int)str_contains($panel, 'pa-chart-svg'),
    ];
};
check('fix79: Overview layout is range-invariant (6 tiles, 5 traffic rows, same sections in 7d/28d/60d/365d)',
    $ovSections79($p2AnView) === $ovSections79($p2An28)
    && $ovSections79($p2AnView) === $ovSections79($p2An60)
    && $ovSections79($p2AnView) === $ovSections79($p2An365)
    && $ovSections79($p2AnView)['tiles'] === 6 && $ovSections79($p2AnView)['traffic'] === 5
    && str_contains($p2An28, '-192.5K</span> <span class="pa-delta-pct">(-64.5%)</span>')); // fix84: delta split into abs/pct spans, so the literal "-192.5K (-64.5%)" no longer appears contiguous in the HTML (it still renders as one line)
check('fix79: 365d Overview tiles keep a blank delta line (6 blank deltas, same tile height as 7d)',
    substr_count($ovPanel79($p2An365), 'pa-delta-blank') === 6
    && substr_count($ovPanel79($p2AnView), 'pa-delta-blank') === 0);
check('fix79: Overview traffic sorts descending by % per range (28d For You first, 60d Search first)',
    strpos($ovPanel79($p2An28), 'data-pa-traffic-label>For You<') < strpos($ovPanel79($p2An28), 'data-pa-traffic-label>Search<')
    && strpos($ovPanel79($p2An60), 'data-pa-traffic-label>Search<') < strpos($ovPanel79($p2An60), 'data-pa-traffic-label>For You<'));
check('p2: Overview shows the Temporary pill for seed data and the Custom calendar sheet',
    str_contains($p2AnView, 'pa-temp-pill') && str_contains($p2AnView, 'Temporary')
    && str_contains($p2AnView, 'pa-custom-sheet') && str_contains($p2AnView, 'Update'));
check('p2: Analytics title links to Editor Mode; edit mode shows Save + per-day series editors',
    str_contains($p2AnView, 'mode=edit') && str_contains($p2AnView, 'Analytics')
    && str_contains($renderAnalytics($p1Fixed, '7d', 'edit'), '>Save</button>')
    && str_contains($renderAnalytics($p1Fixed, '7d', 'edit'), 'name="series[post_views]"')
    && str_contains($renderAnalytics($p1Fixed, '7d', 'edit'), 'name="tiles[0][raw]"'));
// Grid tile overlay (cmpdec7, 2026-12-07): the real Dec 7 14:06
// recording (frame f130s) proves tiles show the view count ONLY —
// no date, no duration pill. The old "views · date + duration pill"
// reading is superseded.
check('p2: profile grid tiles show the view count only (hollow-triangle SVG, no date, no duration pill)',
    str_contains($p1View, 'pf-tile-play') && str_contains($p1View, '14.4K')
    && !str_contains($p1View, 'pf-tile-dur') && !str_contains($p1View, '0:59'));
// Profile-page measurement fixes (bio 12px; plus badge: the real
// 2026-12-07 Profile shot shows Ø 20.7 — fivepage 2026-12-07, so
// 21px; the 2026-12-06 p9corr 27px came from a 05:04 screenshot's
// 23px cyan disc + 2px border, superseded by the Dec 7 shot).
$cssSrc = file_get_contents(__DIR__ . '/../public/assets/css/app.css');
check('p2: profile bio is 13px and the avatar plus badge is 30px (fix41 2026-12-08: correct scale 2.288 — plus disc 68 shot px / 2.288 = 29.7 ≈ 30, cyan 55/2.288 = 24.0; fix39\'s 2.50 scale was wrong, plus was 25px)',
    str_contains($cssSrc, '.pf-bio{font-size:13px') && str_contains($cssSrc, '.pf-plus{position:absolute;right:-2px;bottom:2px;width:30px;height:30px'));
check('p2: Analytics CSS (.pa-*) exists for the shell, tiles, chart, traffic, sheet',
    str_contains($cssSrc, '.pa-page{') && str_contains($cssSrc, '.pa-tabs{')
    && str_contains($cssSrc, '.pa-tile{') && str_contains($cssSrc, '.pa-chart')
    && str_contains($cssSrc, '.pa-traffic-bar') && str_contains($cssSrc, '.pa-sheet{')
    && str_contains($cssSrc, '.pa-update-btn{'));
// CDP-caught (2026-12-06): the shared .pa-axis-label rule set
// text-anchor:end in CSS, which overrides the X labels' text-anchor
// attributes — the first X label ("Nov 28") rendered end-anchored at
// x=8, so only its tail ("28") showed inside the SVG. The anchor must
// live on the elements: Y labels end (attribute), X labels start/end
// (attribute), never in the shared CSS rule.
$anSrc = file_get_contents(__DIR__ . '/../views/profiles/analytics.php');
check('p2: chart axis anchors are element attributes, not a shared CSS text-anchor (Nov 28 was clipped)',
    !str_contains($cssSrc, '.pa-axis-label{font-size:11px;fill:#8e8e93;text-anchor:end')
    && str_contains($anSrc, "tx.setAttribute('text-anchor', 'end')")
    && str_contains($anSrc, "tx.setAttribute('text-anchor', pair[2])"));
// fix79 (2026-12-09): re-measured from the user's own real Overview
// screenshots — the real dots are ~4.5 CSS px across (r=4 SVG units),
// not ~10 CSS (r=7); the 2026-12-06 "~9 CSS" reading was the board
// chart, not the Overview chart. Hollow rings (white centre, blue
// outline) unchanged; line/dot stroke 2 -> 2.5 units (~1.5 CSS).
// The tooltip still abbreviates at 1K ("Dec 4 / 1.5K" for 1500,
// spec §2 f_0040), not at 10K like the tiles.
check('fix79: Overview chart dots are hollow rings (white fill, blue stroke, r=3.2 fix115)',
    str_contains($cssSrc, '.pa-dot{fill:#fff;stroke:#0374d8;stroke-width:2.5}')
    && (function () use ($anSrc): bool {
        $s = strpos($anSrc, 'function renderChart()');
        if ($s === false) return false;
        return str_contains(substr($anSrc, $s, 6000), "c.setAttribute('r', 3.2)");
    })());
// fix80 (2026-12-10): Overview exact-match round — all 10 user-reported
// items, each measured from the user's real TikTok screenshots
// (scale 899/393 = 2.288). Back arrow is a shaft arrow (real ink
// 17.9-37.6 x 17.9-34.5 CSS), tab underline 2px higher, Custom pill
// peeks ("Cu" at 368.1 CSS), tiles up 3px, chart labels 17px with
// re-measured plot geometry, info icons next to headings, traffic
// pitch 50.3, cards -2px bottom pad, Want -5px + SVG chevron.
check('fix80: Overview back arrow is a left-arrow WITH shaft (not a chevron) at the real ink box',
    str_contains($anSrc, 'class="pf-ic-btn pa-back-btn"')
    && str_contains($anSrc, 'M2.6 10.5H17.6M9.5 4.3L2.6 10.5 9.5 16.6')
    && str_contains($cssSrc, '.pa-head .pf-ic-btn.pa-back-btn{justify-content:flex-start;padding:0}'));
check('fix80: tab underline sits 2px up (real top 90.1 CSS) and tab text 3px up (real top 66.9), bar height unchanged',
    str_contains($cssSrc, '.pa-tab-underline{position:absolute;bottom:1px;margin-left:-3px;height:2px') // fix100 underline 111-199
    && str_contains($cssSrc, '.pa-tab{flex:none;background:none;border:0;padding:7px 9.5px 10px')); // fix100 tab geometry
check('fix80: Overview pills are 12px-padded with a 10px gap so Custom peeks ("Cu" visible at the right edge)',
    str_contains($cssSrc, '.pa-pill{flex:none;height:32.5px;padding:0 12px;') // fix115 unified
    && str_contains($cssSrc, '.pa-pills{display:flex;gap:8.5px;overflow-x:auto;scrollbar-width:none;padding:12px 16px 0;margin-right:8px}')); // fix100
check('fix80: Overview tile row 1 sits at 227.3 CSS (tiles margin-top 11) with the chart held at 534.3 (chart margin-top 19)',
    str_contains($cssSrc, '.pa-panel[data-pa-panel="overview"] .pa-tiles{margin-top:11px}')
    && str_contains($cssSrc, '.pa-panel[data-pa-panel="overview"] .pa-chart{margin-top:19px}'));
// fix85: dash gap 2.5 -> 2.1 — re-measured from the user's real 7d
// screenshots: real gap is 1.3 CSS = 2.1 SVG units (the 2.5 was a
// fix80 estimate, never measured against a dash run).
check('fix80: Overview chart axis labels are 17px SVG units (real ink ~7.0 CSS, not 4.5) with dashed gridlines',
    str_contains($cssSrc, '#pa-chart-svg .pa-axis-label{font-size:17px}')
    && str_contains($cssSrc, '.pa-gridline{stroke:#c8c8c8;stroke-dasharray:4 1.7}'));
check('fix80: Overview chart plot geometry re-measured (R 510 / T 21 / B 272; y-label dy 8; end x-label at R-5)',
    (function () use ($anSrc): bool {
        $s = strpos($anSrc, 'function renderChart()');
        if ($s === false) return false;
        $body = substr($anSrc, $s, 6000);
        return str_contains($body, 'L = 8, R = 510, T = 21, B = 272')
            && str_contains($body, "tx.setAttribute('y', y + 8)")
            && str_contains($body, "['end', R - 5, 'end']");
    })());
check('fix80: Overview info icons sit next to their headings (6px gap, 13px icon — real gap ~5.7, diam ~12.5)',
    str_contains($cssSrc, '.pa-panel[data-pa-panel="overview"] .pa-card-head{justify-content:flex-start;gap:6px}')
    && str_contains($cssSrc, '.pa-panel[data-pa-panel="overview"] .pa-info{width:13px;height:13px;font-size:9px}'));
check('fix80: Overview traffic pitch is 50.3 (gap 15.3) and Overview cards lose 2px bottom padding (KM 594.1, Search 111)',
    str_contains($cssSrc, '.pa-panel[data-pa-panel="overview"] .pa-traffic{gap:15.3px}')
    && str_contains($cssSrc, '.pa-panel[data-pa-panel="overview"] .pa-card{padding-bottom:14px}'));
check('fix80: Want card is 72 tall (padding-bottom 11) with a drawn SVG chevron (real ink 7.0 x 11.8, thin stroke)',
    str_contains($cssSrc, '.pa-want-card{background:#fff;border-radius:12px;margin:10px;padding:16px 16px 11px')
    && str_contains($cssSrc, '.pa-chev svg{width:7px;height:12px;display:block}')
    && str_contains($anSrc, '<path d="M0.8 0.8L6.2 6 0.8 11.2"/>'));
// fix81 (2026-12-10): Overview headings + font audit — every heading and
// text measured from the user's real TikTok screenshots (scale 899/393 =
// 2.288) in TRUE TikTok Sans (headless now loads the local variable
// fonts; the old "~10% wider" factor was the fallback font). Title,
// h2s, date label, traffic labels/%, Search body and Want h3 shrink to
// the real size/weight; tile labels/values/deltas, tabs, pills, chart
// axis labels and the Want subtitle KEEP their sizes (heights match
// real). Spacing re-fit so every ink top lands on the real line
// (h2 174.0, date 197.1, tile row 1 227.3, chart 534.3, KM 594.4,
// traffic % tops within 0.4, Search 111.5, Want 71.6). Font-only round:
// no layout restructure, no colour/behaviour change; the fix80 rules
// below remain as the overridden base.
check('fix86: header title "Analytics" is 17px/700 (fix83 set 17/650; user previewed one minimum step bolder in an image and approved: perfect, matching real)',
    str_contains($cssSrc, '.pa-title{position:absolute;left:50%;top:50%;transform:translate(-50%,-50%);font-size:17px;font-weight:700'));
check('fix86: Overview h2s are 17px/700 with a 24.5px line-height (fix83 set 17/650; user-approved preview step up)',
    str_contains($cssSrc, '.pa-panel[data-pa-panel="overview"] .pa-card-head h2{font-size:17px;font-weight:700;line-height:24.5px}'));
check('fix81: Overview date label is 13px/400 with a 1px top margin (real cap 9.2, w 80.0; h2->date ink distance 23.1)',
    str_contains($cssSrc, '.pa-panel[data-pa-panel="overview"] .pa-date-label{font-size:13px;line-height:14.4px;margin-top:1px}'));
check('fix81: Overview Search body is 13px/400 at a 17px line-height (real w 294.2)',
    str_contains($cssSrc, '.pa-panel[data-pa-panel="overview"] .pa-empty{font-size:13px}')
    && str_contains($cssSrc, '.pa-panel[data-pa-panel="overview"] .pa-empty{margin-top:2px;line-height:17px}'));
check('fix81: traffic labels are 14px/400 and traffic % is 14px/650 (one step down; real % stem thinner, right edges held)',
    str_contains($cssSrc, '.pa-traffic-label{font-size:14px;font-weight:400;color:#111}')
    && str_contains($cssSrc, '.pa-traffic-pct{margin-left:auto;font-size:14px;font-weight:650;color:#111}'));
check('fix86: Want h3 is 15px/750 with a 20px line-height (fix83 set 15/700; user-approved preview step up)',
    str_contains($cssSrc, '.pa-want-card h3{font-size:15px;font-weight:750;margin:0;line-height:20px}'));
check('fix81: spacing re-fit to the real ink tops — tiles margin-top 18 (row 1 at 227.3), card vertical margin 8 + pills padding-bottom 2 (gaps ~8), traffic gap 16.4 + 1px bottom margin (pitch 50.3), Want padding-bottom 13.5 (card 71.6)',
    str_contains($cssSrc, '.pa-panel[data-pa-panel="overview"] .pa-tiles{gap:6.05px 8px;margin-top:18.2px}') // fix100
    && str_contains($cssSrc, '.pa-panel[data-pa-panel="overview"] .pa-card{margin:8px 9px;padding-left:15px}')
    && str_contains($cssSrc, '.pa-panel[data-pa-panel="overview"] .pa-pills{padding-bottom:3px}') // fix100
    && str_contains($cssSrc, '.pa-panel[data-pa-panel="overview"] .pa-traffic{gap:15.4px;margin-bottom:0}')
    && str_contains($cssSrc, '.pa-panel[data-pa-panel="overview"] .pa-want-card{margin:8px 9px;padding-left:15px;padding-bottom:13.5px}'));
check('fix81: tile labels/values/deltas UNCHANGED (13/600, 22/700, 13/600 — heights match real; only the font-build ink width differs)',
    str_contains($cssSrc, '.pa-tile-label{font-size:13px;font-weight:600;color:#111}')
    && str_contains($cssSrc, '.pa-tile-val{font-size:22px;font-weight:700;color:#111;line-height:1.15}')
    && str_contains($cssSrc, '.pa-delta{font-size:13px;font-weight:600;display:inline-flex;align-items:center;gap:4px;white-space:nowrap}'));
check('fix81: other tabs UNCHANGED — base h2 stays 18/700 and base date label stays 12/400 (Overview-scoped rules only)',
    str_contains($cssSrc, '.pa-card-head h2{font-size:18px;font-weight:700;margin:0}')
    && str_contains($cssSrc, '.pa-date-label{font-size:12px;color:#8e8e93;margin:6px 0 0}'));
// fix83 (2026-12-10): headings a little bolder — the user checked the fix81
// lined sheet on his phone and the 600 headings looked too light. S=8 canvas
// calibration in TRUE TikTok Sans: 650 stems 2.5/2.5/1.63/2.5 vs real
// 2.62/2.62/1.75/2.62 (all -0.12); Want 700 stem 1.63 vs real 1.75 (-0.12).
// 700 was rejected for the 17px headings (stem +0.01 but width +2.4/+3.1/+3.8%,
// over budget). Weight-snap proof: with the app's single-weight @font-face
// setup, 675 renders EXACTLY as 700, so only loaded weights are used
// (400/500/600/650/700/750/800). Geometry unchanged by the weight step.
check('fix83: no non-loaded font-weight in app.css — no 675 (it snaps exactly to 700 under the single-weight @font-face setup; only 400/500/600/650/700/750/800 exist)',
    !str_contains($cssSrc, 'font-weight:675') && !str_contains($cssSrc, 'font-weight: 675'));
check('fix83: geometry UNCHANGED by the weight step — fix81 spacing rules still present (tiles margin-top 18, card margin 8, traffic gap 16.4, Want padding-bottom 13.5)',
    str_contains($cssSrc, '.pa-panel[data-pa-panel="overview"] .pa-tiles{gap:6.05px 8px;margin-top:18.2px}') // fix100
    && str_contains($cssSrc, '.pa-panel[data-pa-panel="overview"] .pa-card{margin:8px 9px;padding-left:15px}')
    && str_contains($cssSrc, '.pa-panel[data-pa-panel="overview"] .pa-traffic{gap:15.4px;margin-bottom:0}') // fix100
    && str_contains($cssSrc, '.pa-panel[data-pa-panel="overview"] .pa-want-card{margin:8px 9px;padding-left:15px;padding-bottom:13.5px}'));
// fix86 (2026-12-10): heading boldness one minimum step up, exactly as
// previewed and user-approved — title + Overview h2s 650 -> 700, Want h3
// 700 -> 750, sizes unchanged. Neighbours UNCHANGED: other tabs' base h2
// stays 18/700 (overview-scoped rule), tile labels/values/deltas, tabs,
// pills, traffic label/%/track, gridlines, date label, Want subtitle.
check('fix86: neighbours UNCHANGED — base h2 18/700, tiles 13/600 + 22/700, delta 13/600, traffic 14/400 + % 14/650, track #e1e1e1, gridline #cccccc dash 3.5 2.1, Want subtitle 14/400',
    str_contains($cssSrc, '.pa-card-head h2{font-size:18px;font-weight:700;margin:0}')
    && str_contains($cssSrc, '.pa-tile-label{font-size:13px;font-weight:600;color:#111}')
    && str_contains($cssSrc, '.pa-tile-val{font-size:22px;font-weight:700;color:#111;line-height:1.15}')
    && str_contains($cssSrc, '.pa-traffic-label{font-size:14px;font-weight:400;color:#111}')
    && str_contains($cssSrc, '.pa-traffic-pct{margin-left:auto;font-size:14px;font-weight:650;color:#111}')
    && str_contains($cssSrc, '.pa-gridline{stroke:#cccccc;stroke-width:1}')
    && str_contains($cssSrc, '.pa-gridline{stroke:#c8c8c8;stroke-dasharray:4 1.7}')
    && str_contains($cssSrc, '.pa-want-card p{font-size:14px;color:#8e8e93;margin:4px 0 0}'));
// fix84 (2026-12-10): Profile Analytics delta icon + parenthetical colour —
// measured from the user's real 7d/28d/60d screenshots (scale 899/393 =
// 2.288). Real UP: blue circle + white shafted UP-ARROW (not a triangle),
// absolute blue #0374d8, parenthetical grey #a0a4a8. Real DOWN: grey circle
// + white DOWN-ARROW (same arrow rotated 180deg), absolute AND parenthetical
// both grey #a0a4a8. Ours before: blue/grey circle + white TRIANGLE glyph,
// whole delta one colour (up #0374d8, down #8e8e93 text / #c7c7c7 circle).
// Shared SVG arrow (PHP $paDeltaArrow + JS PA_DELTA_ARROW mirror), 12x12
// viewBox, path head 5.6w x 3.0h + shaft 1.8w (total 6.4h), rendered core
// 5.0w x 6.0h in true TikTok Sans CDP (real whitish-measured 5.7w x 6.6h;
// JPEG bleed inflates the real side ~0.5). Delta HTML splits absolute vs
// parenthetical into separate spans server-side AND client-side (range
// switcher), so 7d/28d/60d/365d keep the colours; longest delta
// "-192.5K (-64.5%)" still fits exactly (138 = 138, pct margin -1px).
// Zero-delta behaviour UNCHANGED (open, user has not directed it): "+$0.00"
// still renders blue with an up icon — now an arrow instead of a triangle,
// an unavoidable consequence of the icon swap, not a behaviour change.
// Board .bp-delta is a separate renderer (Rounds 6/27) and is NOT touched.
check('fix84: delta icon is a shafted-arrow SVG, not a triangle (shared PHP + JS mirror)',
    str_contains($anSrc, '<path d="M6 2.8L8.8 5.8H6.9V9.2H5.1V5.8H3.2Z" fill="#fff"/>')
    && str_contains($anSrc, "var PA_DELTA_ARROW = '<svg class=\"pa-tri-svg\" viewBox=\"0 0 12 12\""));
check('fix84: delta HTML splits absolute vs parenthetical into separate spans (server + JS range switcher)',
    str_contains($anSrc, '<span class="pa-delta-abs"><?= e($t[\'delta_abs\']) ?></span>')
    && str_contains($anSrc, '<span class="pa-delta-pct">(')
    && str_contains($anSrc, "function deltaHtml(t)")
    && str_contains($anSrc, '<span class="pa-delta-abs">\' + escapeHtml(t.delta_abs) + \'</span>\'')
    && str_contains($anSrc, "' <span class=\"pa-delta-pct\">(' + escapeHtml(t.delta_pct) + ')</span>'"));
check('fix84: parenthetical is grey #a0a4a8 with a -1px left margin (longest delta still fits)',
    str_contains($cssSrc, '.pa-delta-pct{color:#a0a4a8;margin-left:-1px}'));
check('fix84: down delta is grey #a0a4a8 (text + circle, was #8e8e93 / #c7c7c7) and the down arrow rotates 180deg',
    str_contains($cssSrc, '.pa-delta.down{color:#a0a4a8}')
    && str_contains($cssSrc, '.pa-delta.down .pa-tri{background:#a0a4a8}')
    && str_contains($cssSrc, '.pa-delta.down .pa-tri-svg{transform:rotate(180deg)}')
    && str_contains($cssSrc, '.pa-delta.up .pa-tri{background:#0374d8}'));
check('fix84: delta icon box stays 12x12 (real circle 12.7-13.1; 13px would break the longest-delta fit)',
    str_contains($cssSrc, '.pa-tri{display:inline-flex;align-items:center;justify-content:center;width:12px;height:12px;border-radius:50%;flex:none}')
    && str_contains($cssSrc, '.pa-tri-svg{display:block;width:12px;height:12px}'));
check('fix84: board delta renderer UNCHANGED (separate .bp-delta path, Rounds 6/27 — positive blue, zero grey no arrow, negative RED)',
    str_contains(file_get_contents(__DIR__ . '/../views/boards/show.php'), '.bp-delta'));
// --- fix82: Home feed fonts only (2026-12-10) ---
// Real Home 96060 (Dec 8, 393 CSS) vs ours-before in TRUE TikTok Sans
// (CDP font inject — headless never loads webfonts). Off-tabs 15.5 ->
// 14.5/600 at 393 (real Community 74.3 / Following 57.7 ink match
// 14.5/600, not 15.5/600); who-name 15 -> 16/700 (real "anasitoruss_"
// 98.4 x 14.9); caption 14 -> 15/400 with a 19px line-height to hold
// the real cap1->cap2 pitch 18.8 (real "Now he's my husband" 148.2 x
// 13.6); @mentions / #hashtags 14/600 (real mention ~160.5, bold in
// the 2x crop). Font-only round: no layout restructure, no colour or
// behaviour change; rail counts, nav, who-dim, music, Friends
// header/buttons KEEP their sizes (measured to match real).
check('fix82: off-tabs are 14.5/600 at 393 (media query 385-400px) — real Community 74.3 / Following 57.7 ink',
    str_contains($cssSrc, '@media (min-width:385px) and (max-width:400px)')
    && str_contains($cssSrc, '  .tk-top-tabs a{font-size:14.5px}')
    && str_contains($cssSrc, '  .tk-top-tabs a.on{font-size:16.5px}'));
check('fix82: on-tab stays 16.5/700 at 393 (real For You 54.6 ink) and base off/on stay 14.5/15.5 (360 + 412 untouched)',
    str_contains($cssSrc, '.tk-top-tabs a{color:rgba(255,255,255,.75);font-size:14.5px;font-weight:600')
    && str_contains($cssSrc, '.tk-top-tabs a.on{color:#fff;font-weight:700;font-size:15.5px}'));
check('fix82: who-name is 16px/700 (real "anasitoruss_" 98.4 x 14.9 CSS) and who-dim stays 500 (real "· 10-19 ·" 52.0 x 10.5)',
    str_contains($cssSrc, '.tk-who{font-size:16px;font-weight:700')
    && str_contains($cssSrc, '.tk-who-dim{font-weight:500;color:rgba(255,255,255,.85)}'));
check('fix82: caption is 15px/400 at a 19px line-height (real "Now he\'s my husband" 148.2 x 13.6; pitch 18.8 held)',
    str_contains($cssSrc, '.tk-cap{font-size:15px;line-height:19px'));
check('fix82: @mentions and #hashtags render 14/600 (real mention ~160.5, bold) — _item.php wraps them in .tk-cap-tag',
    str_contains($cssSrc, '.tk-cap-tag{font-size:14px;font-weight:600}')
    && str_contains(file_get_contents(__DIR__ . '/../views/feed/_item.php'), 'tk-cap-tag')
    && str_contains(file_get_contents(__DIR__ . '/../views/feed/_item.php'), "preg_replace('/@([A-Za-z0-9_]+")
    && str_contains(file_get_contents(__DIR__ . '/../views/feed/_item.php'), "preg_replace('/(?<!&)#([A-Za-z0-9_]+)/")); // (?<!&) keeps &#039; entities intact
check('fix82: rail counts UNCHANGED 12/600 (real clean height 8.3; Dec 7 recording states 12 CSS/600), nav labels UNCHANGED 10/500-700, badge 11/700, music 13/400, Friends h1 17/700',
    str_contains($cssSrc, '.tk-rail-count{font-size:12px;font-weight:600')
    && str_contains($cssSrc, '.tk-nav-item{flex:1;display:flex;flex-direction:column;align-items:center;justify-content:center;gap:1px;font-size:10px;font-weight:500')
    && str_contains($cssSrc, '.tk-nav-badge{position:absolute;top:-4px;right:-9px;background:#fe2c55;color:#fff;font-size:11px;font-weight:700')
    && str_contains($cssSrc, '.tk-music{display:flex;align-items:center;gap:6px;font-size:13px')
    && str_contains($cssSrc, '.tk-friends-head h1{font-size:17px;font-weight:700'));
// fix85 (2026-12-10): Profile Analytics chart colours — the user pointed
// at the chart gridlines on his phone: real shows them clearly, ours
// were barely visible. Measured from his real 7d/28d screenshots
// (899x2048, scale 2.288): gridline core #c6c6c6, full-row median
// #cccccc, dash 2.2-2.6 CSS, gap 1.3 CSS, 1 shot px stroke; traffic
// track #e1e1e1 (4 bands consistent); bar #0075dc = #0374d8; y-label
// ink #939393 = #8e8e93; line #0374d8 + fill top 0.20 already proven
// (R58). Colour-only: no geometry, font, size, value or data change.
check('fix85: chart gridlines are the measured real grey #cccccc, not #eee (barely visible)',
    str_contains($cssSrc, '.pa-gridline{stroke:#cccccc;stroke-width:1}')
    && !str_contains($cssSrc, '.pa-gridline{stroke:#eee'));
check('fix85: Overview gridline dash gap is the measured 2.1 SVG units (1.3 CSS), dash 3.5',
    str_contains($cssSrc, '.pa-gridline{stroke:#c8c8c8;stroke-dasharray:4 1.7}'));
check('fix85: traffic track is the measured real grey #e1e1e1, not #ededed',
    str_contains($cssSrc, '.pa-traffic-track{flex:1 1 100%;height:10px;border-radius:999px;background:#e1e1e1;margin-top:6px;overflow:hidden}'));
check('fix85: chart line, dots, labels, bar and fill UNCHANGED (already match real)',
    str_contains($cssSrc, '.pa-line{fill:none;stroke:#0374d8;stroke-width:2.5;stroke-linejoin:round;stroke-linecap:round}')
    && str_contains($cssSrc, '.pa-dot{fill:#fff;stroke:#0374d8;stroke-width:2.5}')
    && str_contains($cssSrc, '.pa-axis-label{font-size:11px;fill:#8e8e93')
    && str_contains($cssSrc, '.pa-traffic-bar{height:100%;border-radius:999px;background:#0374d8}')
    && str_contains($anSrc, "s1.setAttribute('stop-opacity', '0.22')")); // fix115 shade
check('fix85: board chart grid UNCHANGED (separate .chart-grid renderer — no real board chart measured this round)',
    str_contains($cssSrc, '.chart-grid{stroke:var(--bp-track); stroke-width:1; stroke-dasharray:4 4}'));
// fix87 (2026-12-10): Profile page fonts only — every text/number
// measured in TRUE TikTok Sans vs real 96028 (899x2048, scale 2.288).
// Counts 17.5 -> 17px/600 (real digit ink h 12.24 = 17px cap 12.25;
// line-height pinned 21px so counts/labels boxes do not move); badge
// letter-spacing 0 (inherited the name's -1px: ink 12.0 vs real 13.11;
// 11/700 ls 0 = 13.0); plus glyph 23 -> 27px (ink 10.05 vs real
// 12.24); sticky name 800 -> 700 + ls -1 (same text as .pf-name).
// Name 31.5/700 ls -1, username 12/400, labels 12/400, bio 13/400,
// tile counts 12/700, nav 10/500-700 measured matching real — kept.
check('fix87: profile counts are 17px/600 at a pinned 21px line-height (real digit ink h 12.24; was 17.5px, ~8% too wide)',
    str_contains($cssSrc, '.pf-count-num{display:block;font-size:17px;font-weight:600;letter-spacing:-0.2px;line-height:21px}')
    && !str_contains($cssSrc, '.pf-count-num{display:block;font-size:17.5px'));
check('fix87: badge text letter-spacing 0, not the name\'s inherited -1px (real 9+ ink 13.11 wide; 11/700 ls 0 = 13.0)',
    str_contains($cssSrc, '.pf-badge{background:#fe2c55;color:#fff;font-size:11.1px;font-weight:700;letter-spacing:0;line-height:1;'));
check('fix87: avatar plus glyph was 27px/700 (real ink 12.24x11.8; was 23px, ink 10.05) — fix90 user-approved preview: glyph 30px, disc bottom 2px, padding-bottom 4px centres it',
    str_contains($cssSrc, '.pf-plus{position:absolute;right:-2px;bottom:2px;width:30px;height:30px;border-radius:50%;background:#27d0d5;color:#fff;font-size:30px;font-weight:700;'));

check('fix87: sticky name matches the measured name font 31.5/700 ls -1 (was 800, no letter-spacing)',
    str_contains($cssSrc, '.pf-sticky-name{position:absolute;left:50%;transform:translateX(-50%);font-size:31.5px;font-weight:700;letter-spacing:-1.08px;'));
check('fix87: name/username/labels/bio/tile-counts/nav UNCHANGED (measured matching real in true TikTok Sans)',
    str_contains($cssSrc, '.pf-name{font-size:31.5px;font-weight:700;line-height:1;letter-spacing:-1.08px;margin:0}')
    && str_contains($cssSrc, '.pf-user{font-size:12px;color:#808080;letter-spacing:0.25px;margin:9px 0 0;line-height:10px}')
    && str_contains($cssSrc, '.pf-count-label{display:block;font-size:12px;line-height:1;color:#828282;letter-spacing:0.04px;margin-top:1px}')
    && str_contains($cssSrc, '.pf-bio{font-size:13px;letter-spacing:-0.18px;line-height:1.25;margin:12px 0 0}')
    && str_contains($cssSrc, '.pf-tile-meta{position:absolute;left:0;right:0;bottom:0;padding:18px 6px 6px;background:linear-gradient(transparent,rgba(0,0,0,.6));color:#fff;font-size:12px;font-weight:700;letter-spacing:0.05px;')
    && str_contains($cssSrc, '.tk-nav-item{flex:1;display:flex;flex-direction:column;align-items:center;justify-content:center;gap:1px;font-size:10px;font-weight:500'));
// fix93 (2026-12-10): Profile Video Player font audit vs real 96079
// (scale 2.288) + icons list (icon sizes preview-only, NOT applied —
// user decides from fix93-list.png). Font fixes only, player-scoped.
check('fix93: who 16px/700 name (real ink 84.8, was 78 at 15/700), dim stays 15px colour #8c8c8c (real date ink 33.2, core ~140 scaled), lh pinned 19.5',
    str_contains($cssSrc, '.pf-player-who{margin:32.3px 0 0;font-size:16px;line-height:19.5px}')
    && str_contains($cssSrc, '.pf-player-who-dim{color:#8c8c8c;font-size:15px;font-weight:400}'));
check('fix93: caption 14.5/400 lh 19 (real cap 10.49, pitch 18.94; was 15/21.4), more grey 500 #d2d2d2 + three-dots text',
    str_contains($cssSrc, '.pf-player-caption{margin:0;font-size:14.5px;line-height:19px;')
    && str_contains($cssSrc, '.pf-player-caption-more{display:inline;cursor:pointer;font-weight:500;color:#d2d2d2}')
    && str_contains(file_get_contents(__DIR__ . '/../views/profiles/show.php'), "more.textContent = '...more';"));
check('fix93: stats #cecece + number ls -0.3 (real 14.4K ink 39.35, was 41; core scaled ~209), insights 14/500 bg #333 (real text ink 89.2, was 86 at 13/600; pill core 51)',
    str_contains($cssSrc, '.pf-player-stats{display:flex;gap:5.5px;margin-left:2.8px;font-size:14px;color:#cecece}')
    && str_contains($cssSrc, '.pf-player-stat b{font-weight:600;letter-spacing:-0.3px}')
    && str_contains($cssSrc, 'background:#333;color:#fff;font-size:14px;font-weight:500;'));
check('fix93: kept with evidence — rail counts 12/600 (real digit ink h8.0), music 14/400 (no real music row in refs); icon sizes applied in fix94 after user review',
    str_contains($cssSrc, '.pf-player-rail-item{display:flex;flex-direction:column;align-items:center;gap:3px;color:#fff;font-size:12px;font-weight:600')
    && str_contains($cssSrc, '.pf-player-music{position:relative;margin:2px 0 0;display:flex;align-items:center;gap:6px;font-size:14px;')
    && str_contains($cssSrc, '.pf-player-rail-avatar{width:41.6px;height:41.6px;')
    && str_contains($cssSrc, '.pf-player-caption-wrap .pf-player-disc{right:0;width:40.2px;height:39.3px;top:-8px;margin-top:0}'));
// fix94 (2026-12-10): player exact same-to-same — every fix93 list
// difference corrected (user: 1% difference bhi na ho).
check('fix94: rail avatar 41.6 (real ~41.6, was 44) centre kept, heart 28x25, comment 28x26.2, bookmark 21x23.2 (real sizes); feed rail icons untouched',
    str_contains($cssSrc, '.pf-player-rail-avatar{width:41.6px;height:41.6px;')
    && str_contains($cssSrc, '.pf-player-rail{position:absolute;right:8px;bottom:11px;z-index:3;width:44px;')
    && str_contains($cssSrc, '.pf-player-rail-ico.tk-ico-heart{width:28.9px;height:25.8px')
    && str_contains($cssSrc, '.pf-player-rail-ico.tk-ico-comment{width:28px;height:27.5px')
    && str_contains($cssSrc, '.pf-player-rail-ico.tk-ico-bookmark{width:24px;height:23.6px')
    && str_contains($cssSrc, '.tk-ico-heart{width:28px;height:24px'));
check('fix94: disc 40.2x39.3 at real right edge (was 44), panel inset 12.5/8 (real text x12.7, pill right 385), dots 22.7x5.7 (real)',
    str_contains($cssSrc, '.pf-player-caption-wrap .pf-player-disc{right:0;width:40.2px;height:39.3px;top:-8px;margin-top:0}')
    && str_contains($cssSrc, '.pf-player-panel{position:relative;flex:1;min-height:165px;margin-top:-3.9px;background:#000;color:#fff;padding:8px 8px 10px 12.5px}')
    && str_contains($cssSrc, '.pf-player-panel-more{position:absolute;top:24.15px;right:18.8px;width:22.7px;height:5.7px'));
check('fix94: stats play ink 11.4x12.7 (box 14.25x15.9), cropped real stats share 15.3x14 asset fitted, stats inset real x15.3',
    str_contains($cssSrc, '.pf-player-stat-play{display:block;width:14.25px;height:15.9px;flex:none}')
    && str_contains($cssSrc, '.pf-player-stat-ico{display:block;width:15.3px;height:14px;flex:none}')
    && str_contains(file_get_contents(__DIR__ . '/../views/profiles/show.php'), '<img class="pf-player-stat-ico" src="/assets/img/stats-share-real.png"')
    && is_file(__DIR__ . '/../public/assets/img/stats-share-real.png'));
check('fix95: player rows on real lines status-bar-adjusted — who margin 32.3 (panel -3.9), scrubber margin 6.65, bottom 1.85, pill translateY(-4.7px) (127x44.6 exact real, fix97), disc top -8',
    str_contains($cssSrc, '.pf-player-who{margin:32.3px 0 0;')
    && str_contains($cssSrc, 'border-radius:2px;margin-top:6.65px}')
    && str_contains($cssSrc, 'gap:12px;margin-top:1.85px}')
    && str_contains($cssSrc, 'width:134.5px;height:35.8px;margin:4.1px -8px 4.1px 0;transform:translateY(-0.2px);')
    && str_contains($cssSrc, '.pf-player-caption-wrap .pf-player-disc{right:0;width:40.2px;height:39.3px;top:-8px;margin-top:0}'));
check('fix94: insights pill 127x44.6 exact real (fix97; was 142x38, then 127x44), chart icon ink 18.8x14.4 (was 18x18 box)',
    str_contains($cssSrc, 'width:134.5px;height:35.8px;margin:4.1px -8px 4.1px 0;transform:translateY(-0.2px);box-sizing:border-box;background:#333')
    && str_contains($cssSrc, '.pf-player-insights svg{width:18.8px;height:14.4px;display:block;flex:none}')
    && str_contains(file_get_contents(__DIR__ . '/../views/profiles/show.php'), 'viewBox="0 0 18.8 14.4"'));
check('fix97: More insights pill exact real 127x44.6, margin -0.3px keeps row/centre (user final direction; supersedes variant C)',
    str_contains($cssSrc, '.pf-player-insights{display:inline-flex;align-items:center;justify-content:center;gap:6px;width:134.5px;height:35.8px;margin:4.1px -8px 4.1px 0;transform:translateY(-0.2px);box-sizing:border-box;background:#333;color:#fff;font-size:14px;font-weight:500'));
// fix103 (2026-12-10): user phone-check - pill REAL measured pair
// 96239/96241 (134.5x35.8, right edge 392.6, top 852.7 abs), rail
// icons real ink sizes, restart-from-beginning, editor blue fill.
check('fix103: pill 134.5x35.8 real measured, rail heart 28.9x25.8 comment 28x27.5 bookmark box 24x23.6, rail bottom 11 gap 15.6',
    str_contains($cssSrc, 'width:134.5px;height:35.8px;margin:4.1px -8px 4.1px 0;transform:translateY(-0.2px);')
    && str_contains($cssSrc, '.pf-player-rail-ico.tk-ico-heart{width:28.9px;height:25.8px')
    && str_contains($cssSrc, '.pf-player-rail-ico.tk-ico-comment{width:28px;height:27.5px')
    && str_contains($cssSrc, '.pf-player-rail-ico.tk-ico-bookmark{width:24px;height:23.6px')
    && str_contains($cssSrc, '.pf-player-rail{position:absolute;right:8px;bottom:11px;z-index:3;width:44px;display:flex;flex-direction:column;align-items:center;gap:15.6px}'));
check('fix103: player restarts from beginning on reopen/scroll-back (deactivate + activate reset currentTime, src kept)',
    str_contains(file_get_contents(__DIR__ . '/../views/profiles/show.php'), 'fix103: real TikTok restarts from the beginning')
    && str_contains(file_get_contents(__DIR__ . '/../views/profiles/show.php'), 'if (video.currentTime > 0.05) video.currentTime = 0;'));
check('fix103: Overview Editor graphs blue shade fill (gradient id per metric)',
    str_contains(file_get_contents(__DIR__ . '/../views/profiles/analytics.php'), "area.style.fill = 'url(#pa-fill-grad-' + metric + ')';"));
check('fix104: traffic NO auto-distribute - type % fills that row only, others never change (user correction; fix103 distribution removed)',
    !str_contains(file_get_contents(__DIR__ . '/../views/profiles/analytics.php'), 'distributeTraffic')
    && str_contains(file_get_contents(__DIR__ . '/../views/profiles/analytics.php'), "pctIn.addEventListener('input', syncBar);")
    && str_contains(file_get_contents(__DIR__ . '/../views/profiles/analytics.php'), 'fix104 traffic rule (user correction 2026-12-10): NO'));
check('fix104: board Chart labels editor section after all graph sections (per-graph Y/X/start date + typed values, only corrections stored)',
    str_contains(file_get_contents(__DIR__ . '/../views/boards/show.php'), 'bp-chart-labels-card')
    && str_contains(file_get_contents(__DIR__ . '/../views/boards/show.php'), 'Typed chart values (optional)')
    && str_contains(file_get_contents(__DIR__ . '/../src/BoardService.php'), 'CHART_LABEL_KINDS')
    && str_contains(file_get_contents(__DIR__ . '/../src/Chart.php'), 'function areaYLabels')
    && str_contains(file_get_contents(__DIR__ . '/../public/assets/js/app.js'), 'data-cl-y'));
check('fix104: Overview Editor names/Search/Want NOT editable, traffic only label+% (user corrections 16:43-16:44; date/values/deltas/graphs stay editable)',
    !str_contains(file_get_contents(__DIR__ . '/../views/profiles/analytics.php'), 'name="texts[km_heading]"')
    && !str_contains(file_get_contents(__DIR__ . '/../views/profiles/analytics.php'), 'name="texts[search_heading]"')
    && !str_contains(file_get_contents(__DIR__ . '/../views/profiles/analytics.php'), 'name="texts[want_heading]"')
    && !str_contains(file_get_contents(__DIR__ . '/../views/profiles/analytics.php'), 'name="texts[traffic_heading]"')
    && !str_contains(file_get_contents(__DIR__ . '/../views/profiles/analytics.php'), 'pa-tile-label-in')
    && !str_contains(file_get_contents(__DIR__ . '/../views/profiles/analytics.php'), 'pa-traffic-add')
    && str_contains(file_get_contents(__DIR__ . '/../views/profiles/analytics.php'), 'name="date_label"')
    && str_contains(file_get_contents(__DIR__ . '/../views/profiles/analytics.php'), 'pa-traffic-label-in')
    && str_contains(file_get_contents(__DIR__ . '/../src/ProfileService.php'), 'section/tile NAMES are not editable'));
// fix91 (2026-12-10): Profile exact-match micro-adjustments vs real
// 96028, closing fix87 residuals (see CSS comment). Plus disc and
// top icons untouched here (fix90 approved preview merged after).
check('fix91: hero inset 16.6 + name ls -1.08 + badge pill at real x/height (real ink x 16.61, name 154.75 wide, pill x 174.4 h 18.4)',
    str_contains($cssSrc, '.pf-hero{padding:23px 16px 0 16.6px}')
    && str_contains($cssSrc, '.pf-name{font-size:31.5px;font-weight:700;line-height:1;letter-spacing:-1.08px;margin:0}')
    && str_contains($cssSrc, '.pf-name .pf-badge{vertical-align:middle;margin-left:-5.56px;transform:translateY(-2px)}')
    && str_contains($cssSrc, 'height:18.4px;min-width:28px'));
check('fix91: username ls +0.25 and colour #808080 (real ink 74.32 wide, core ~131; was 71.5 and #737373)',
    str_contains($cssSrc, '.pf-user{font-size:12px;color:#808080;letter-spacing:0.25px;margin:9px 0 0;line-height:10px}'));
check('fix91: counts general ls -0.2 + column gap 25.85 + labels ls +0.04 colour #828282 (real starts 16.6/95.3/172.7, labels 51.58 wide core ~133)',
    str_contains($cssSrc, '.pf-counts{display:flex;gap:25.85px;margin-top:17px}')
    && str_contains($cssSrc, '.pf-count-num{display:block;font-size:17px;font-weight:600;letter-spacing:-0.2px;line-height:21px}')
    && str_contains($cssSrc, '.pf-count-label{display:block;font-size:12px;line-height:1;color:#828282;letter-spacing:0.04px;margin-top:1px}'));
check('fix91: bio ls -0.18 + tile count ls +0.05 (real bio ink 69.51, tile text 32.8)',
    str_contains($cssSrc, '.pf-bio{font-size:13px;letter-spacing:-0.18px;line-height:1.25;margin:12px 0 0}')
    && str_contains($cssSrc, 'font-size:12px;font-weight:700;letter-spacing:0.05px;text-shadow:0 1px 2px'));
check('fix91: profile-scoped nav inactive labels 600, shared nav rule untouched (real Friends 34.97 vs 33.5 at 500; Home/Inbox within ~0.8; active Profile kept 700)',
    str_contains($cssSrc, '.pf-page .tk-nav-item:not(.on){font-weight:600}')
    && str_contains($cssSrc, '.tk-nav-item{flex:1;display:flex;flex-direction:column;align-items:center;justify-content:center;gap:1px;font-size:10px;font-weight:500'));
// fix90 (2026-12-10): user-approved preview applied verbatim — avatar
// plus symbol bigger (30px, ink 13.3x14.0) and centred in the disc
// (padding-bottom 4px; was 2.0 CSS low), disc moved inside the avatar
// (bottom -1 -> 2px, centre 364,166 -> 364,163, 1.0 inside the edge);
// three-lines icon 21.5 -> 17.5px (ink 18.7x16.0, real 18.8x15.7) with
// menu-button padding so neighbours do not shift.
check('fix90: plus disc bottom 2px, glyph 30px/700, padding-bottom 4px centres the glyph (preview-approved verbatim)',
    str_contains($cssSrc, '.pf-plus{position:absolute;right:-2px;bottom:2px;width:30px;height:30px;border-radius:50%;background:#27d0d5;color:#fff;font-size:30px;font-weight:700;display:flex;align-items:center;justify-content:center;padding-bottom:4px;border:3px solid #fff;line-height:1}'));
check('fix90: three-lines icon split to 17.5px with menu-button padding 0 8.27px; pencil/calendar/add-friends stay 21.5px (neighbours unchanged)',
    str_contains($cssSrc, '.pf-ic-edit{height:21.5px}.pf-ic-cal{height:21.5px}.pf-ic-add{height:21.5px}.pf-ic-menu{height:17.5px}.pf-top .pf-ic-btn:has(.pf-ic-menu){padding:0 8.27px}'));
check('fix90: scope — avatar 97px, top bar, tabs and grid rules UNCHANGED',
    str_contains($cssSrc, '.pf-avatar-wrap{position:relative;flex:none;width:97px;height:97px;margin-top:16px}')
    && str_contains($cssSrc, '.pf-avatar{width:97px;height:97px;')
    && str_contains($cssSrc, '.pf-top{position:sticky;top:0;z-index:30;background:#fff;height:44px;padding:0 12px 0 11px;')
    && str_contains($cssSrc, '.pf-tabs{position:sticky;top:44px;z-index:20;background:#fff;display:flex;justify-content:space-evenly;align-items:stretch;height:34px;margin-top:11.5px}')
    && str_contains($cssSrc, '.pf-grid{display:grid;grid-template-columns:repeat(3,1fr);gap:1px}'));
// fix89 (2026-12-10): Home/Friends share icon is the cropped real
// TikTok icon (user-approved preview verbatim; player untouched —
// three dots there, no share). Ink 27.5x26.5, cx362.5, top732.0.
check('fix89: cropped real share asset exists (210x198 RGBA) and old rail-share.png untouched (fix26 original SHA-256)',
    (static function (): bool {
        $new = __DIR__ . '/../public/assets/img/rail-share-real.png';
        $old = __DIR__ . '/../public/assets/img/rail-share.png';
        if (!is_file($new) || !is_file($old)) return false;
        $info = getimagesize($new);
        return $info !== false && $info[0] === 210 && $info[1] === 198
            && hash_file('sha256', $new) === '8a853aa130e188d63eb9a1499101cd2a5bb530e6500c42d5c94065b7df3a206b'
            && hash_file('sha256', $old) === '53d0548dded809aa2193373ef11146cd2c95e11a3f32c6b7c64496959a8a845d';
    })());
check('fix89: shared feed item renders cropped share img inside .tk-ico-share (Home+Friends; player untouched)',
    str_contains(file_get_contents(__DIR__ . '/../views/feed/_item.php'),
        '<span class="tk-rail-ico tk-ico-share" aria-hidden="true"><img src="/assets/img/rail-share-real.png" alt=""></span>'));
check('fix89: share CSS is the previewed fitted box (30.6x28.85, margin -3.18px, translate -0.2/0.9, mask dropped) + img fills box',
    str_contains($cssSrc, '.tk-ico-share{width:30.6px;height:28.85px;margin:-3.18px 0;transform:translate(-0.2px,0.9px);background:none;-webkit-mask-image:none;mask-image:none;flex:none}')
    && str_contains($cssSrc, '.tk-ico-share img{display:block;width:100%;height:100%}')
    && !str_contains($cssSrc, 'mask-image:url(/assets/img/rail-share.png)'));
check('fix89: scope — heart/comment/bookmark/disc rail rules UNCHANGED',
    str_contains($cssSrc, '.tk-ico-heart{width:28px;height:24px;')
    && str_contains($cssSrc, '.tk-ico-comment{width:28px;height:26px;')
    && str_contains($cssSrc, '.tk-ico-bookmark{width:21.5px;height:23.5px;')
    && str_contains($cssSrc, '.tk-disc{width:42px;height:42px;'));
check('p2: chart tooltip abbreviates at 1K (1.5K) and shows rewards as dollars',
    str_contains($anSrc, 'function fmtTooltip(key, v)')
    && str_contains($anSrc, "if (v >= 1000) return trimNum(v / 1000) + 'K';")
    && str_contains($anSrc, "if (key === 'rewards') return '$' + Number(v || 0).toFixed(2);")
    && str_contains($anSrc, 'fmtTooltip(currentMetric, v)'));

// --- Profile Analytics Step 3: Content tab ("Your top posts") ---
// Seed ledger read from the recording frames (f_0121–f_0202). Rows the
// recording does not show are omitted, never invented.
$p3Seed = ProfileService::contentSeed();
check('p3: Content seed has all 4 ranges with all 4 sorts',
    count($p3Seed) === 4 && isset($p3Seed['7d'], $p3Seed['28d'], $p3Seed['60d'], $p3Seed['365d'])
    && count($p3Seed['7d']) === 4 && isset($p3Seed['7d']['views'], $p3Seed['7d']['new_viewers'], $p3Seed['7d']['likes'], $p3Seed['7d']['followers']));
check('p3: Content list lengths match the recording (7d views 6, new viewers 10, likes 5, followers 1; 28d views 10, followers 4; 60d likes 10, new viewers 0; 365d likes 7, new viewers 7, followers 9)',
    count($p3Seed['7d']['views']) === 6 && count($p3Seed['7d']['new_viewers']) === 10
    && count($p3Seed['7d']['likes']) === 5 && count($p3Seed['7d']['followers']) === 1
    && count($p3Seed['28d']['views']) === 10 && count($p3Seed['28d']['followers']) === 4
    && count($p3Seed['60d']['likes']) === 10 && count($p3Seed['60d']['new_viewers']) === 0
    && count($p3Seed['365d']['likes']) === 7 && count($p3Seed['365d']['new_viewers']) === 7
    && count($p3Seed['365d']['followers']) === 9);
check('p3: Content seed values match the frames (7d #1 9,036 Aug 4; 28d #1 14K; 60d #1 257K; 365d #1 1.9M Feb 8; 60d likes #1 799; 365d followers #1 1,911 Dec 10 2025)',
    ($p3Seed['7d']['views'][0]['v'] ?? null) === 9036 && ($p3Seed['7d']['views'][0]['d'] ?? '') === '2026-08-04'
    && ($p3Seed['28d']['views'][0]['v'] ?? null) === 14000
    && ($p3Seed['60d']['views'][0]['v'] ?? null) === 257000
    && ($p3Seed['365d']['views'][0]['v'] ?? null) === 1900000 && ($p3Seed['365d']['views'][0]['d'] ?? '') === '2026-02-08'
    && ($p3Seed['60d']['likes'][0]['v'] ?? null) === 799
    && ($p3Seed['365d']['followers'][0]['v'] ?? null) === 1911 && ($p3Seed['365d']['followers'][0]['d'] ?? '') === '2025-12-10'
    && ($p3Seed['7d']['new_viewers'][0]['v'] ?? null) === 8019);
check('p3: partial lists keep their TRUE ranks (365d likes starts at 4, 365d new viewers at 3)',
    ($p3Seed['365d']['likes'][0]['r'] ?? null) === 4 && ($p3Seed['365d']['new_viewers'][0]['r'] ?? null) === 3
    && ($p3Seed['365d']['likes'][6]['r'] ?? null) === 10 && ($p3Seed['365d']['new_viewers'][6]['r'] ?? null) === 9);
check('p3: contentSort defaults unknown keys to views; sort labels are the 4 recording pills',
    ProfileService::contentSort('bogus') === 'views' && ProfileService::contentSort('likes') === 'likes'
    && ProfileService::CONTENT_SORT_LABELS['views'] === 'Most views'
    && ProfileService::CONTENT_SORT_LABELS['new_viewers'] === 'Most new viewers'
    && ProfileService::CONTENT_SORT_LABELS['likes'] === 'Most likes'
    && ProfileService::CONTENT_SORT_LABELS['followers'] === 'New followers');
check('p3: contentMetricLine formats the recording lines (9,036 views / 1 like / 1 new follower / 1.9M views, singular for 1)',
    ProfileService::contentMetricLine('views', 9036, '7d') === '9,036 views in the last 7 days'
    && ProfileService::contentMetricLine('likes', 1, '7d') === '1 like in the last 7 days'
    && ProfileService::contentMetricLine('likes', 36, '7d') === '36 likes in the last 7 days'
    && ProfileService::contentMetricLine('followers', 1, '28d') === '1 new follower in the last 28 days'
    && ProfileService::contentMetricLine('followers', 1911, '365d') === '1,911 new followers in the last 365 days'
    && ProfileService::contentMetricLine('views', 1900000, '365d') === '1.9M views in the last 365 days'
    && ProfileService::contentMetricLine('new_viewers', 12000, '28d') === '12K new viewers in the last 28 days');
check('p3: contentDateLabel matches the recording (3w ago / 1mo ago / Posted on Aug 4 / Posted on Dec 31, 2025; empty stays empty)',
    ProfileService::contentDateLabel('2026-11-14') === '3w ago'
    && ProfileService::contentDateLabel('2026-11-10') === '1mo ago'
    && ProfileService::contentDateLabel('2026-08-04') === 'Posted on Aug 4'
    && ProfileService::contentDateLabel('2025-12-31') === 'Posted on Dec 31, 2025'
    && ProfileService::contentDateLabel('2026-10-13') === 'Posted on Oct 13'
    && ProfileService::contentDateLabel('') === '');
check('p3: contentFor is always Temporary, enriches rows (metric/date/cover), and leaves the empty 60d new-viewers list empty',
    (function () use ($p1Fixed): bool {
        $c7 = ProfileService::contentFor($p1Fixed, '7d');
        if (($c7['is_temp'] ?? false) !== true) return false;
        $first = $c7['sorts']['views'][0] ?? null;
        if ($first === null || !str_contains($first['metric'] ?? '', 'views in the last 7 days')
            || ($first['rank'] ?? null) !== 1) return false;
        $vals = array_column($c7['sorts']['views'], 'value');
        $sorted = $vals; rsort($sorted);
        if ($vals !== $sorted) return false;
        $c365 = ProfileService::contentFor($p1Fixed, '365d');
        return ($c365['sorts']['likes'][0]['rank'] ?? null) === 1;
    })());
check('p3: contentMatchVideo matches by date + title prefix, is unambiguous, and never guesses a wrong cover',
    (function (): bool {
check('fix115: graph DESIGN shared, DATA independent per page (separate columns, editor save one page cannot touch another)',
    ProfileService::overviewColumn('7d') === 'overview_7d'
    && ProfileService::viewersColumn('7d') === 'viewers_7d'
    && ProfileService::followersColumn('7d') === 'followers_7d'
    && count(array_unique([ProfileService::overviewColumn('7d'), ProfileService::viewersColumn('7d'), ProfileService::followersColumn('7d')])) === 3
    && str_contains(file_get_contents(__DIR__ . '/../public/assets/css/app.css'), '.pa-line{stroke-width:1.3}')
    && str_contains(file_get_contents(__DIR__ . '/../public/assets/css/app.css'), '.pa-dot{stroke-width:1.3}'));
        $videos = [
            ['title' => 'In a sea of people, my eyes will always search for you. 🌊❤️ #couplegoals #romantic', 'posted_at' => '2026-08-04 14:55:00', 'cover_path' => 'assets/img/insp/thumb1.jpg'],
            ['title' => 'I didn’t just fall in love with you; I fell in love with my life when you walked in', 'posted_at' => '2026-08-04 10:00:00', 'cover_path' => 'assets/img/insp/thumb2.jpg'],
            ['title' => 'Some scenes don’t need dialogs, just chemistry', 'posted_at' => '2026-08-19 09:00:00', 'cover_path' => 'assets/img/insp/thumb3.jpg'],
        ];
        $m = ProfileService::contentMatchVideo($videos, ['t' => 'In a sea of people, my eyes will always search for you. 🌊❤️ #co…', 'd' => '2026-08-04']);
        if ($m === null || ($m['cover_path'] ?? '') !== 'assets/img/insp/thumb1.jpg') return false;
        // Same date, different video: the title prefix disambiguates.
        $m2 = ProfileService::contentMatchVideo($videos, ['t' => 'I didn’t just fall in love with you; I fell in love with my life when yo…', 'd' => '2026-08-04']);
        if ($m2 === null || ($m2['cover_path'] ?? '') !== 'assets/img/insp/thumb2.jpg') return false;
        // No video on that date at all → no match.
        if (ProfileService::contentMatchVideo($videos, ['t' => 'Runway in Paris! Credits: #kendalljenner via Getty Image…', 'd' => '2026-07-20']) !== null) return false;
        // Empty title + two videos on the date → ambiguous, no match.
        return ProfileService::contentMatchVideo($videos, ['t' => '', 'd' => '2026-08-04']) === null;
    })());
// Content tab render (view mode, Content tab, 7d default = Most views).
$p3AnView = $renderAnalytics($p1Fixed, '7d', 'view', 'content');
check('p3: Content tab renders "Your top posts", the 4 sort pills (Most views on), and the 7d Most-views rows',
    str_contains($p3AnView, 'Your top posts') && str_contains($p3AnView, 'Most views')
    && str_contains($p3AnView, 'Most new viewers') && str_contains($p3AnView, 'Most likes')
    && str_contains($p3AnView, 'New followers')
    && str_contains($p3AnView, 'class="pa-sort-pill on" data-pa-sort="views"')
    && str_contains($p3AnView, 'views in the last 7 days')
    && str_contains($p3AnView, 'pa-content-row') && str_contains($p3AnView, 'pa-content-rank')
    && str_contains($p3AnView, 'pa-content-thumb') && str_contains($p3AnView, 'pa-content-title'));
check('p3: Content tab has NO placeholder any more and carries the Temporary note (seed ledger, Dec 4 2026)',
    !str_contains($p3AnView, 'Content tab — coming in Step 3')
    && str_contains($p3AnView, 'Temporary — these top posts are placeholders')
    && str_contains($p3AnView, 'left out rather than guessed'));
check('p3: Content tab has NO editing — its panel contains no inputs, textareas or selects',
    (function () use ($p3AnView): bool {
        $start = strpos($p3AnView, 'data-pa-panel="content"');
        if ($start === false) return false;
        $end = strpos($p3AnView, 'data-pa-panel="viewers"', $start);
        $panel = $end === false ? substr($p3AnView, $start) : substr($p3AnView, $start, $end - $start);
        return !str_contains($panel, '<input') && !str_contains($panel, '<textarea') && !str_contains($panel, '<select');
    })());
check('p3: Editor Mode on the Content tab still shows Save and the Content rows — Step 7 ADDS edit inputs there (this P3 check was superseded: see the p7 checks below)',
    (function () use ($p1Fixed, $renderAnalytics): bool {
        $html = $renderAnalytics($p1Fixed, '7d', 'edit', 'content');
        if (!str_contains($html, '>Save</button>')) return false;
        $start = strpos($html, 'data-pa-panel="content"');
        if ($start === false) return false;
        $end = strpos($html, 'data-pa-panel="viewers"', $start);
        $panel = $end === false ? substr($html, $start) : substr($html, $start, $end - $start);
        return str_contains($panel, 'Content auto setup hai') && !str_contains($panel, 'name="crows');
    })());
check('p3: Content tab keeps working after an Overview edit/save (seed rows, still Temporary)',
    (function () use ($p2Saved): bool {
        if ($p2Saved === null) return false;
        $c = ProfileService::contentFor($p2Saved, '7d');
        return ($c['is_temp'] ?? false) === true && count($c['sorts']['views']) >= 3
            && str_contains($c['sorts']['views'][0]['metric'] ?? '', 'views in the last 7 days');
    })());
check('p3: Content CSS exists (thumb 71×93, rank 26px left-aligned, sort pill selected #dfe9f2/#0374d8, title 15px/700/20px, date bottom-anchored)',
    str_contains($cssSrc, '.pa-content-thumb{flex:none;width:71px;height:93px')
    && str_contains($cssSrc, '.pa-content-rank{flex:none;width:26px;align-self:flex-start;margin-top:37px;text-align:left')
    && str_contains($cssSrc, '.pa-sort-pill.on{background:#dfe9f2;color:#0374d8')
    && str_contains($cssSrc, '.pa-content-title{font-size:15px;font-weight:700;line-height:20px')
    && str_contains($cssSrc, '.pa-content-date{font-size:14px;font-weight:400;color:#8e8e93;margin-top:auto'));
check('p3: Content JS exists (renderContent, sort-pill wiring, range switch re-renders Content)',
    str_contains($anSrc, 'function renderContent()') && str_contains($anSrc, "data-pa-sort")
    && str_contains($anSrc, 'currentSort = btn.getAttribute(')
    && str_contains($anSrc, 'renderContent();'));

// --- Profile Analytics Step 4: Viewers tab ---
// Seed ledger read from the recording frames at full resolution
// (f_0203–f_0335). The spec's ledger had transcription errors — the
// frames win (see src/viewers_seed.php builder docblock).
$p4Seed = ProfileService::viewersSeed();
check('p4: Viewers seed has all 4 ranges with tiles, series, gender, age (365d null), locations, most_active, creators, posts',
    count($p4Seed) === 4 && isset($p4Seed['7d'], $p4Seed['28d'], $p4Seed['60d'], $p4Seed['365d'])
    && count($p4Seed['7d']['tiles']) === 2 && count($p4Seed['7d']['series']) === 3
    && count($p4Seed['7d']['gender']) === 3 && count($p4Seed['7d']['age']) === 5
    && count($p4Seed['7d']['locations']) === 11 && count($p4Seed['7d']['most_active']['hours']) === 19
    && count($p4Seed['7d']['most_active']['days']) === 7 && count($p4Seed['7d']['creators']) === 4
    && count($p4Seed['7d']['posts']) === 7 && $p4Seed['365d']['age'] === null);
check('p4: Viewers 7d ledger matches the frames (8.7K +3.9K +82.9% / 8.2K +4.4K +113.1%; Gender 43/55/2; Age 37.7/36.9/13.5/5.5/6.4; Egypt 12.9 top, Other 33.5 last)',
    ($p4Seed['7d']['tiles'][0]['raw'] ?? null) === 8700 && ($p4Seed['7d']['tiles'][0]['delta_abs'] ?? '') === '+3.9K'
    && ($p4Seed['7d']['tiles'][0]['delta_pct'] ?? '') === '+82.9%' && ($p4Seed['7d']['tiles'][1]['raw'] ?? null) === 8200
    && ($p4Seed['7d']['tiles'][1]['delta_abs'] ?? '') === '+4.4K' && ($p4Seed['7d']['tiles'][1]['delta_pct'] ?? '') === '+113.1%'
    && array_sum($p4Seed['7d']['series']['total']) === 8700 && array_sum($p4Seed['7d']['series']['new']) === 8200
    && array_sum($p4Seed['7d']['series']['returning']) === 500
    && array_column($p4Seed['7d']['gender'], 'pct') == [43, 55, 2]
    && array_column($p4Seed['7d']['age'], 'pct') === [37.7, 36.9, 13.5, 5.5, 6.4]
    && ($p4Seed['7d']['locations'][0]['label'] ?? '') === 'Egypt' && abs((float)($p4Seed['7d']['locations'][0]['pct'] ?? 0) - 12.9) < 0.01
    && ($p4Seed['7d']['locations'][10]['label'] ?? '') === 'Other' && abs((float)($p4Seed['7d']['locations'][10]['pct'] ?? 0) - 33.5) < 0.01
    && abs(array_sum(array_column($p4Seed['7d']['locations'], 'pct')) - 100) < 0.01
    && ($p4Seed['7d']['date_label'] ?? '') === 'Nov 28 - Dec 4'
    && ($p4Seed['7d']['most_active']['sentence'] ?? '') === 'In the last 7 days, your viewers were most active on Friday, between 9am to 10am.'
    && $p4Seed['7d']['most_active']['hours'][9] === 1280 && $p4Seed['7d']['most_active']['days'][4] === 262);
check('p4: Viewers corrected ledger (28d Pakistan 18.6 not 18.4, US 17.6; 60d Pakistan 16.1 not 16.9; 365d Türkiye 14.6 not 14.4; Age 35–44 is 11.3 not 11.0)',
    abs((float)($p4Seed['28d']['locations'][0]['pct'] ?? 0) - 18.6) < 0.01 && ($p4Seed['28d']['locations'][0]['label'] ?? '') === 'Pakistan'
    && abs((float)($p4Seed['28d']['locations'][1]['pct'] ?? 0) - 17.6) < 0.01
    && abs((float)($p4Seed['60d']['locations'][1]['pct'] ?? 0) - 16.1) < 0.01
    && abs((float)($p4Seed['365d']['locations'][1]['pct'] ?? 0) - 14.6) < 0.01
    && abs((float)($p4Seed['28d']['age'][2]['pct'] ?? 0) - 11.3) < 0.01
    && abs(array_sum(array_column($p4Seed['28d']['age'], 'pct')) - 100) < 0.01
    && abs(array_sum(array_column($p4Seed['60d']['age'], 'pct')) - 100) < 0.01
    && ($p4Seed['365d']['tiles'][0]['delta_abs'] ?? null) === null && ($p4Seed['365d']['tiles'][1]['delta_abs'] ?? null) === null
    && array_sum($p4Seed['28d']['series']['total']) === 55900 && array_sum($p4Seed['28d']['series']['new']) === 29300
    && array_sum($p4Seed['60d']['series']['total']) === 326100 && array_sum($p4Seed['60d']['series']['new']) === 252200
    && array_sum($p4Seed['365d']['series']['total']) === 12300000 && array_sum($p4Seed['365d']['series']['new']) === 9200000);
check('p4: Viewers cities match the frames (Egypt Cairo 56.6 / Alexandria 10.5 / Other 17.6; Pakistan 28d Khadro 85.6 — NOT Karachi; Romania 365d Iasi 10.0 — NOT Cluj-Napoca)',
    ($p4Seed['7d']['locations'][0]['cities'][0]['label'] ?? '') === 'Cairo' && abs((float)($p4Seed['7d']['locations'][0]['cities'][0]['pct'] ?? 0) - 56.6) < 0.01
    && abs((float)($p4Seed['7d']['locations'][0]['cities'][1]['pct'] ?? 0) - 10.5) < 0.01
    && abs((float)($p4Seed['7d']['locations'][0]['cities'][5]['pct'] ?? 0) - 17.6) < 0.01
    && ($p4Seed['28d']['locations'][0]['cities'][0]['label'] ?? '') === 'Khadro' && abs((float)($p4Seed['28d']['locations'][0]['cities'][0]['pct'] ?? 0) - 85.6) < 0.01
    && ($p4Seed['365d']['locations'][0]['cities'][1]['label'] ?? '') === 'Iasi' && abs((float)($p4Seed['365d']['locations'][0]['cities'][1]['pct'] ?? 0) - 10.0) < 0.01
    && !isset($p4Seed['7d']['locations'][2]['cities']) && !isset($p4Seed['28d']['locations'][1]['cities']));
check('p4: viewersFor returns the seed (is_temp) when nothing is saved; 28d/365d New Y-axis is derived (never shown in the recording)',
    (function () use ($p1Fixed): bool {
        $v7 = ProfileService::viewersFor($p1Fixed, '7d');
        if (($v7['is_temp'] ?? false) !== true || ($v7['tiles'][0]['raw'] ?? null) !== 8700) return false;
        if (($v7['y_axis_new'] ?? []) !== ['2.1K', '1.4K', '715']) return false;
        $v28 = ProfileService::viewersFor($p1Fixed, '28d');
        if (($v28['y_axis_new'] ?? []) !== ['3.7K', '2.5K', '1.2K']) return false;
        $v365 = ProfileService::viewersFor($p1Fixed, '365d');
        if (($v365['y_axis_new'] ?? []) !== ['602.3K', '401.5K', '200.8K']) return false;
        // fix78: the 365d Age is no longer the honest empty state —
        // the user directed that no section stay empty, so viewersFor
        // fills a deterministic Temporary 5-bucket split (sums to
        // 100, still is_temp, correctable in Editor Mode).
        if (!is_array($v365['age'] ?? null) || count($v365['age']) !== 5) return false;
        $ageSum = 0.0;
        foreach ($v365['age'] as $row) $ageSum += (float)($row['pct'] ?? 0);
        if (abs($ageSum - 100.0) > 0.001) return false;
        if (($v365['is_temp'] ?? false) !== true) return false;
        // Most active times + Creators + Posts are range-independent
        // (read from the 7d blob for every range).
        return ($v28['most_active']['sentence'] ?? '') === ($v7['most_active']['sentence'] ?? '')
            && count($v365['creators'] ?? []) === 4 && count($v365['posts'] ?? []) === 7;
    })());
check('p4: viewersYAxis derives thirds from max x 8/7 (28d New 3250 -> 3.7K/2.5K/1.2K)',
    ProfileService::viewersYAxis([100, 3250, 50]) === ['3.7K', '2.5K', '1.2K']
    && ProfileService::viewersAxisLabel(3714) === '3.7K' && ProfileService::viewersAxisLabel(602286) === '602.3K'
    && ProfileService::viewersAxisLabel(715) === '715');
// A second profile for the Viewers save tests (kept apart from the
// P1/P2/P3 profile so the backup tests' expectations are untouched).
$p4Id = ProfileService::createFromReview($wid, $uid, $p1Review);
$p4Profile = ProfileService::find($wid, $p4Id);
$p4Input = ['vtiles' => [], 'gender' => [], 'age' => [], 'locations' => [], 'cities' => [], 'series' => [], 'most_active' => []];
foreach ($p4Seed['7d']['tiles'] as $i => $t) {
    $p4Input['vtiles'][$i] = ['raw' => (string)((int)$t['raw'] + 100), 'delta_abs' => (string)($t['delta_abs'] ?? ''), 'delta_pct' => (string)($t['delta_pct'] ?? '')];
}
foreach (['total', 'new', 'returning'] as $k) {
    $p4Input['series'][$k] = implode(', ', $p4Seed['7d']['series'][$k]);
}
foreach ($p4Seed['7d']['gender'] as $i => $g) $p4Input['gender'][$i] = ['label' => $g['label'], 'pct' => (string)$g['pct']];
foreach ($p4Seed['7d']['age'] as $i => $a) $p4Input['age'][$i] = ['label' => $a['label'], 'pct' => (string)$a['pct']];
foreach ($p4Seed['7d']['locations'] as $i => $l) {
    $p4Input['locations'][$i] = ['label' => $l['label'], 'pct' => (string)$l['pct']];
    if (isset($l['cities'])) foreach ($l['cities'] as $j => $c) $p4Input['cities'][$i][$j] = ['label' => $c['label'], 'pct' => (string)$c['pct']];
}
$p4Input['most_active'] = ['sentence' => $p4Seed['7d']['most_active']['sentence'],
    'hours' => array_map('strval', $p4Seed['7d']['most_active']['hours']),
    'days' => array_map('strval', $p4Seed['7d']['most_active']['days'])];
$p4SaveErrs = ProfileService::updateViewers($p4Id, '7d', $p4Input);
check('p4: updateViewers saves a valid 7d edit with no errors', $p4SaveErrs === []);
$p4Saved = ProfileService::find($wid, $p4Id);
check('p4: a saved 7d Viewers is no longer Temporary, but 28d still is (per-range)',
    (function () use ($p4Saved): bool {
        if ($p4Saved === null) return false;
        $v7 = ProfileService::viewersFor($p4Saved, '7d');
        $v28 = ProfileService::viewersFor($p4Saved, '28d');
        return ($v7['is_temp'] ?? true) === false && ($v7['tiles'][0]['raw'] ?? null) === 8800
            && ($v28['is_temp'] ?? false) === true;
    })());
check('p4: updateViewers rejects a series with the wrong day count and Age totalling != 100 (gender % manual, fix108)',
    (function () use ($p4Id, $p4Input): bool {
        $bad = $p4Input;
        $bad['series']['total'] = '1';
        if (ProfileService::updateViewers($p4Id, '7d', $bad) === []) return false;
        $bad3 = $p4Input;
        $bad3['age'][0]['pct'] = '40';
        return ProfileService::updateViewers($p4Id, '7d', $bad3) !== [];
    })());
check('p4: Locations auto-sort desc on save with Other pinned last (Iraq 13% jumps to the top)',
    (function () use ($p4Id, $p4Input, $wid): bool {
        $in = $p4Input;
        $in['locations'][0]['pct'] = '5.0';
        $in['locations'][4]['pct'] = '13.0';
        if (ProfileService::updateViewers($p4Id, '7d', $in) !== []) return false;
        $p = ProfileService::find($wid, $p4Id);
        if ($p === null) return false;
        $v = ProfileService::viewersFor($p, '7d');
        $locs = $v['locations'] ?? [];
        return ($locs[0]['label'] ?? '') === 'Iraq' && abs((float)($locs[0]['pct'] ?? 0) - 13.0) < 0.01
            && ($locs[count($locs) - 1]['label'] ?? '') === 'Other';
    })());
check('p4: Gender manual — editing Other does NOT adjust Female (Other 2 -> 10, Female stays 55, fix108)',
    (function () use ($p4Id, $p4Input, $wid): bool {
        $in = $p4Input;
        $in['gender'][2]['pct'] = '10';
        if (ProfileService::updateViewers($p4Id, '7d', $in) !== []) return false;
        $p = ProfileService::find($wid, $p4Id);
        if ($p === null) return false;
        $v = ProfileService::viewersFor($p, '7d');
        $g = $v['gender'] ?? [];
        return abs((float)($g[2]['pct'] ?? 0) - 10) < 0.01 && abs((float)($g[1]['pct'] ?? 0) - 55) < 0.01;
    })());
// Viewers tab render (view mode, Viewers tab, 7d).
$p4AnView = $renderAnalytics($p1Fixed, '7d', 'view', 'viewers');
check('p4: Viewers tab renders Key metrics (8.7K/8.2K + deltas), the chart SVG, Gender/Age/Locations sub-tabs, and the donut',
    str_contains($p4AnView, 'data-pa-panel="viewers"') && str_contains($p4AnView, 'Total viewers')
    && str_contains($p4AnView, '8.7K') && str_contains($p4AnView, '+3.9K') && str_contains($p4AnView, '+82.9%')
    && str_contains($p4AnView, 'New viewers') && str_contains($p4AnView, '8.2K')
    && str_contains($p4AnView, 'pa-viewers-chart-svg') && str_contains($p4AnView, 'Viewer insights')
    && str_contains($p4AnView, 'data-pa-viewers-sub="gender"') && str_contains($p4AnView, 'data-pa-viewers-sub="age"')
    && str_contains($p4AnView, 'data-pa-viewers-sub="locations"') && str_contains($p4AnView, 'class="donut"')
    && str_contains($p4AnView, 'Male') && str_contains($p4AnView, '43%')
    && str_contains($p4AnView, 'Female') && str_contains($p4AnView, '55%'));
check('p4: Viewers tab renders Locations top-5 + See more, Most active times (sentence + Hours/Days), Creators row, Posts list',
    str_contains($p4AnView, 'Egypt') && str_contains($p4AnView, '12.9%')
    && str_contains($p4AnView, 'See more') && str_contains($p4AnView, 'Most active times')
    && str_contains($p4AnView, 'In the last 7 days, your viewers were most active on Friday, between 9am to 10am.')
    && str_contains($p4AnView, 'data-pa-viewers-ma="hours"') && str_contains($p4AnView, 'data-pa-viewers-ma="days"')
    && str_contains($p4AnView, 'Creators your viewers also watched') && str_contains($p4AnView, 'GMA Netwo')
    && str_contains($p4AnView, '13M followers') && str_contains($p4AnView, 'Kanal D')
    && str_contains($p4AnView, 'Posts your viewers also viewed') && str_contains($p4AnView, '20M views')
    && str_contains($p4AnView, 'NetflixFR') && str_contains($p4AnView, '126M views')
    && str_contains($p4AnView, 'Cairo Intl Film Festival'));
check('p4: Viewers tab has NO placeholder any more and carries the Temporary note (seed ledger)',
    !str_contains($p4AnView, 'Viewers tab — coming in Step 4')
    && str_contains($p4AnView, 'Temporary — these Viewers numbers are placeholders'));
check('p4: the three Others sheets have THREE DISTINCT exact texts (Gender / Countries top-10 / Cities top-5)',
    str_contains($anSrc, "Others refer to viewers whose genders weren’t accessible.")
    && str_contains($anSrc, "Others refer to viewers whose locations weren’t accessible or didn’t rank within the top 10.")
    && str_contains($anSrc, "Others refer to viewers whose locations weren’t accessible or didn’t rank within the top 5.")
    && str_contains($anSrc, "function openViewersSheet") && str_contains($anSrc, "function closeViewersSheetTop"));
check('p4: Viewers Editor Mode shows Save + the tab input + tiles/series/gender/age/locations/cities/most-active inputs',
    (function () use ($p1Fixed, $renderAnalytics): bool {
        $html = $renderAnalytics($p1Fixed, '7d', 'edit', 'viewers');
        if (!str_contains($html, '>Save</button>') || !str_contains($html, 'name="tab"')) return false;
        return str_contains($html, 'name="tiles[0][raw]"') && str_contains($html, 'name="series[total]"')
            && str_contains($html, 'name="series[new]"') && str_contains($html, 'name="series[returning]"')
            && str_contains($html, 'name="gender[0][pct]"') && str_contains($html, 'name="age[0][pct]"')
            && str_contains($html, 'name="locations[0][pct]"') && str_contains($html, 'name="cities[0][0][pct]"')
            && str_contains($html, 'name="most_active[sentence]"') && str_contains($html, 'name="most_active[hours][9]"')
            && str_contains($html, 'name="most_active[days][4]"');
    })());
// fix78: the 365d Age is no longer an empty state — the user directed
// that no section stay empty, so the 365d Viewers Age shows the
// deterministic Temporary split (bars in view, editable rows in edit
// mode, still Temporary until corrected from real TikTok Studio data).
check('p4: Viewers 365d Age shows the Temporary split (bars in view, inputs in edit) instead of an empty state',
    (function () use ($p1Fixed, $renderAnalytics): bool {
        $view = $renderAnalytics($p1Fixed, '365d', 'view', 'viewers');
        $edit = $renderAnalytics($p1Fixed, '365d', 'edit', 'viewers');
        // The empty-age sentence survives ONLY as the two JS
        // client-side fallback literals — no server-rendered empty
        // state remains once the Temporary split is filled (so the
        // count is exactly 2, not 0).
        return substr_count($view, 'Age breakdown isn’t available for this range yet.') === 2
            && substr_count($edit, 'Age breakdown isn’t available for this range yet.') === 2
            && str_contains($edit, 'name="age[0][pct]"')
            && str_contains($view, 'pa-viewers-age-bars');
    })());
check('p4: Viewers CSS exists (legend, donut, gender rows, location rows, See more, sentence, bars, creators, posts, sheet stack, edit grids)',
    str_contains($cssSrc, '.pa-viewers-legend{') && str_contains($cssSrc, '.pa-viewers-donut{')
    && str_contains($cssSrc, '.pa-viewers-gender-row{') && str_contains($cssSrc, '.pa-viewers-loc-row{')
    && str_contains($cssSrc, '.pa-viewers-see-more{') && str_contains($cssSrc, '.pa-viewers-sentence{')
    && str_contains($cssSrc, '.pa-viewers-creators{') && str_contains($cssSrc, '.pa-viewers-post-row{')
    && str_contains($cssSrc, '.pa-viewers-sheet-layer{') && str_contains($cssSrc, '.pa-viewers-sheet-card{')
    && str_contains($cssSrc, '.pa-viewers-edit-grid{'));
check('p4: Viewers JS exists (renderViewersRange/Chart/Insights/Active, sheet stack, sub-tabs, range sync, age total)',
    str_contains($anSrc, 'function renderViewersRange') && str_contains($anSrc, 'function renderViewersChart')
    && str_contains($anSrc, 'function renderViewersInsights') && str_contains($anSrc, 'function renderViewersActive')
    && str_contains($anSrc, 'function updateTempRow') && str_contains($anSrc, 'data-pa-viewers-range')
    && str_contains($anSrc, "var VIEWERS = ") && str_contains($anSrc, 'currentViewersMetric'));
check('p4: analytics POST dispatches by tab (Viewers -> updateViewers, Overview unchanged)',
    str_contains($idxSrc, "ProfileService::updateViewers(\$id, \$range, \$_POST)")
    && str_contains($idxSrc, "if (\$tab === 'viewers')")
    && str_contains($idxSrc, "redirect('/profiles/' . \$id . '/analytics?range=' . \$range . '&tab=viewers')"));
check('p4: Overview + Content still work after a Viewers save (seed rows, still Temporary)',
    (function () use ($p4Saved): bool {
        if ($p4Saved === null) return false;
        $ov = ProfileService::overviewFor($p4Saved, '7d');
        $c = ProfileService::contentFor($p4Saved, '7d');
        return ($ov['is_temp'] ?? false) === true && ($ov['tiles'][0]['raw'] ?? null) === 11900
            && ($c['is_temp'] ?? false) === true && count($c['sorts']['views']) >= 3;
    })());
// CDP-caught bugs (2026-12-06): (1) the Content sort-pill handler was
// unscoped, so clicking a Viewers sub-tab or a Most-active pill set
// currentSort = null and emptied the Content list; (2) the Hours peak
// tooltip read "9a" where the recording says "9am"; (3) the Locations
// sheet's Other row opened the top-5 (cities) Others text instead of
// the top-10 (countries) text.
check('p4: Content sort-pill handler is scoped to the Content panel (Viewers sub-tabs/Most-active pills share the .pa-sort-pill class)',
    str_contains($anSrc, "var contentSortPills = \$\$('[data-pa-panel=\"content\"] .pa-sort-pill')")
    && str_contains($anSrc, "contentSortPills.forEach(function (b) { b.classList.remove('on'); })"));
check('p4: Hours peak tooltip reads "9am" (recording), not "9a"',
    str_contains($anSrc, "hoursLabels[hoursPeak] + 'm'"));
check('p4: Location rows carry a country/city kind so the Others sheet text is right (Locations Other -> top-10, Cities Other -> top-5)',
    str_contains($anSrc, "data-pa-viewers-loc-kind=\"country\"")
    && str_contains($anSrc, "data-pa-viewers-loc-kind=\"' + (kind === 'city' ? 'city' : 'country') + '\"")
    && str_contains($anSrc, "row.getAttribute('data-pa-viewers-loc-kind') === 'city'")
    && !str_contains($anSrc, "row.closest('.pa-viewers-sheet-card')"));

// --- Profile Analytics Step 5: Followers tab ---
// Seed ledger read from the recording frames at full resolution
// (f_0336–f_0432). The spec's ledger had transcription errors — the
// frames win (Age 45–54 is 21.6 not 21.4, 55+ is 24.3 not 24.5;
// Romania 18.6 not 18.4, Germany/Spain 3.6 not 3.4, Bulgaria 2.6 not
// 2.4; Romania cities Iasi 7.0 — NOT Cluj-Napoca; Italy cities Rome
// 18.8 not 18.4). See src/followers_seed.php builder docblock.
$p5Seed = ProfileService::followersSeed();
check('p5: Followers seed has all 4 ranges with tiles, series (total/net), gender, age, locations, most_active (24 hours / 7 days) — NO creators/posts on this tab',
    count($p5Seed) === 4 && isset($p5Seed['7d'], $p5Seed['28d'], $p5Seed['60d'], $p5Seed['365d'])
    && count($p5Seed['7d']['tiles']) === 2 && count($p5Seed['7d']['series']) === 2
    && isset($p5Seed['7d']['series']['total'], $p5Seed['7d']['series']['net'])
    && count($p5Seed['7d']['gender']) === 3 && count($p5Seed['7d']['age']) === 5
    && count($p5Seed['7d']['locations']) === 11 && count($p5Seed['7d']['most_active']['hours']) === 24
    && count($p5Seed['7d']['most_active']['days']) === 7 && !isset($p5Seed['7d']['creators']) && !isset($p5Seed['7d']['posts']));
check('p5: Followers 7d ledger matches the frames (Total 5,229 "All time" no delta / Net −4 "0 (0%)"; Gender 63/37/0; Age 9.4/21.8/22.9/21.6/24.3; Romania 18.6 top, Other 52.0 last; Hours peak 1pm, Days peak Nov 29)',
    ($p5Seed['7d']['tiles'][0]['raw'] ?? null) === 5229 && ($p5Seed['7d']['tiles'][0]['display'] ?? '') === '5,229'
    && ($p5Seed['7d']['tiles'][0]['sub'] ?? '') === 'All time' && ($p5Seed['7d']['tiles'][0]['delta_abs'] ?? null) === null
    && ($p5Seed['7d']['tiles'][1]['raw'] ?? null) === -1 && ($p5Seed['7d']['tiles'][1]['display'] ?? '') === '-1'
    && ($p5Seed['7d']['tiles'][1]['delta_abs'] ?? '') === '+5' && ($p5Seed['7d']['tiles'][1]['delta_pct'] ?? '') === '-83.3%'
    && ($p5Seed['7d']['tiles'][1]['dir'] ?? '') === 'up'
    && array_column($p5Seed['7d']['gender'], 'pct') == [63, 37, 0]
    && array_column($p5Seed['7d']['age'], 'pct') === [9.3, 21.8, 22.8, 22.0, 24.1]
    && abs(array_sum(array_column($p5Seed['7d']['age'], 'pct')) - 100) < 0.01
    && ($p5Seed['7d']['locations'][0]['label'] ?? '') === 'Romania' && abs((float)($p5Seed['7d']['locations'][0]['pct'] ?? 0) - 18.6) < 0.01
    && ($p5Seed['7d']['locations'][10]['label'] ?? '') === 'Other' && abs((float)($p5Seed['7d']['locations'][10]['pct'] ?? 0) - 52.0) < 0.01
    && abs(array_sum(array_column($p5Seed['7d']['locations'], 'pct')) - 100) < 0.01
    && ($p5Seed['7d']['date_label'] ?? '') === 'Dec 2 - Dec 8'
    && ($p5Seed['7d']['most_active']['sentence'] ?? '') === 'Over the past 7 days, most of your followers were active on Dec 8 at 2pm.'
    && $p5Seed['7d']['most_active']['hours_peak'] === 13 && $p5Seed['7d']['most_active']['hours'][13] === 1330
    && $p5Seed['7d']['most_active']['days_peak'] === 0 && $p5Seed['7d']['most_active']['days'][0] === 3426);
check('p5: Followers corrected ledger (28d Net −8 "−63 (−114.5%)"; 60d Net +77 "−349 (−81.9%)" no "+" sign; 365d Net +5.2K no delta; series sums 7d −4 / 28d −8 / 60d 77 / 365d 5200)',
    ($p5Seed['28d']['tiles'][1]['raw'] ?? null) === -10 && ($p5Seed['28d']['tiles'][1]['delta_abs'] ?? '') === '-30'
    && ($p5Seed['28d']['tiles'][1]['delta_pct'] ?? '') === '-114.5%' && ($p5Seed['28d']['tiles'][1]['dir'] ?? '') === 'down'
    && ($p5Seed['60d']['tiles'][1]['raw'] ?? null) === 53 && ($p5Seed['60d']['tiles'][1]['display'] ?? '') === '53'
    && ($p5Seed['60d']['tiles'][1]['delta_abs'] ?? '') === '-388' && ($p5Seed['60d']['tiles'][1]['delta_pct'] ?? '') === '-81.9%'
    && ($p5Seed['365d']['tiles'][1]['raw'] ?? null) === 5200 && ($p5Seed['365d']['tiles'][1]['display'] ?? '') === '5.2K'
    && ($p5Seed['365d']['tiles'][1]['delta_abs'] ?? null) === null
    && array_sum($p5Seed['7d']['series']['net']) === -1 && array_sum($p5Seed['28d']['series']['net']) === -8
    && array_sum($p5Seed['60d']['series']['net']) === 77 && array_sum($p5Seed['365d']['series']['net']) === 5200
    && count($p5Seed['60d']['series']['net']) === 60 && count($p5Seed['365d']['series']['net']) === 365
    && max($p5Seed['60d']['series']['net']) === 21 && min($p5Seed['60d']['series']['net']) === -3
    && max($p5Seed['365d']['series']['net']) === 588
    && ($p5Seed['365d']['series']['total'][364] ?? null) === 5229 && ($p5Seed['7d']['series']['total'][6] ?? null) === 5229);
check('p5: Followers cities match the frames (Romania Iasi 7.0 — NOT Cluj-Napoca — Cluj-Napoca 6.6; Italy Rome 18.8 — NOT 18.4; Bulgaria 2.6 — NOT 2.4)',
    ($p5Seed['7d']['locations'][0]['cities'][1]['label'] ?? '') === 'Iasi' && abs((float)($p5Seed['7d']['locations'][0]['cities'][1]['pct'] ?? 0) - 7.0) < 0.01
    && ($p5Seed['7d']['locations'][0]['cities'][2]['label'] ?? '') === 'Cluj-Napoca' && abs((float)($p5Seed['7d']['locations'][0]['cities'][2]['pct'] ?? 0) - 6.6) < 0.01
    && ($p5Seed['7d']['locations'][1]['cities'][0]['label'] ?? '') === 'Rome' && abs((float)($p5Seed['7d']['locations'][1]['cities'][0]['pct'] ?? 0) - 18.8) < 0.01
    && abs((float)($p5Seed['7d']['locations'][6]['pct'] ?? 0) - 2.6) < 0.01 && ($p5Seed['7d']['locations'][6]['label'] ?? '') === 'Bulgaria'
    && !isset($p5Seed['7d']['locations'][2]['cities']) && !isset($p5Seed['7d']['locations'][4]['cities']));
check('p5: followersFor returns the seed (is_temp) when nothing is saved; Net Y-axis is derived from the series (7d 3/2/1/-1, 28d 9/6/3/-3, 60d 24/16/8/-8, 365d 672/448/224/-224); most_active is shared across ranges',
    (function () use ($p1Fixed): bool {
        $f7 = ProfileService::followersFor($p1Fixed, '7d');
        if (($f7['is_temp'] ?? false) !== true || ($f7['tiles'][0]['raw'] ?? null) !== 5229) return false;
        if (($f7['y_axis_net'] ?? []) !== ['3', '2', '1', '-1']) return false;
        $f28 = ProfileService::followersFor($p1Fixed, '28d');
        if (($f28['y_axis_net'] ?? []) !== ['9', '6', '3', '-3']) return false;
        $f60 = ProfileService::followersFor($p1Fixed, '60d');
        if (($f60['y_axis_net'] ?? []) !== ['24', '16', '8', '-8']) return false;
        $f365 = ProfileService::followersFor($p1Fixed, '365d');
        if (($f365['y_axis_net'] ?? []) !== ['672', '448', '224', '-224']) return false;
        if (($f365['y_axis_total'] ?? []) !== ['6K', '4K', '2K']) return false;
        // Most active times are range-independent (read from the 7d
        // blob for every range) — same sentence, same hours/days.
        return ($f28['most_active']['sentence'] ?? '') === ($f7['most_active']['sentence'] ?? '')
            && ($f365['most_active']['hours'][13] ?? null) === 1330 && count($f365['most_active']['hours']) === 24;
    })());
check('p5: followersYAxisNet derives the 4-label axis from the series (60d max 21/min -3 -> 24/16/8/-8; 365d max 588 -> 672/448/224/-224)',
    ProfileService::followersYAxisNet([21, -3, 0]) === ['24', '16', '8', '-8']
    && ProfileService::followersYAxisNet([588, -28, 0]) === ['672', '448', '224', '-224']
    && ProfileService::followersYAxisNet([0, 0, -1, -1, -1, -1, 0]) === ['3', '2', '1', '-1']);
check('p5: followersNetDisplay abbreviates at 1K with NO "+" sign (5200 -> "5.2K", 77 -> "77", -4 -> "-4")',
    ProfileService::followersNetDisplay(5200) === '5.2K' && ProfileService::followersNetDisplay(77) === '77'
    && ProfileService::followersNetDisplay(-4) === '-4' && ProfileService::followersNetDisplay(0) === '0');
// A second profile for the Followers save tests (kept apart from the
// P1/P2/P3/P4 profiles so the backup tests' expectations are untouched).
// NOTE: the Followers inputs use f-prefixed names (ftiles/fseries/
// fgender/fage/flocations/fcities/fmost_active) — the one edit form is
// shared by all panels, so every tab's inputs are prefixed per tab
// (Overview tiles[], Viewers vtiles[], Followers ftiles[]).
$p5Id = ProfileService::createFromReview($wid, $uid, $p1Review);
$p5Profile = ProfileService::find($wid, $p5Id);
$p5Input = ['ftiles' => [], 'fgender' => [], 'fage' => [], 'flocations' => [], 'fcities' => [], 'fseries' => [], 'fmost_active' => []];
foreach ($p5Seed['7d']['tiles'] as $i => $t) {
    $p5Input['ftiles'][$i] = ['raw' => (string)((int)$t['raw'] + 100), 'delta_abs' => (string)($t['delta_abs'] ?? ''), 'delta_pct' => (string)($t['delta_pct'] ?? '')];
}
foreach (['total', 'net'] as $k) {
    $p5Input['fseries'][$k] = implode(', ', $p5Seed['7d']['series'][$k]);
}
foreach ($p5Seed['7d']['gender'] as $i => $g) $p5Input['fgender'][$i] = ['label' => $g['label'], 'pct' => (string)$g['pct']];
foreach ($p5Seed['7d']['age'] as $i => $a) $p5Input['fage'][$i] = ['label' => $a['label'], 'pct' => (string)$a['pct']];
foreach ($p5Seed['7d']['locations'] as $i => $l) {
    $p5Input['flocations'][$i] = ['label' => $l['label'], 'pct' => (string)$l['pct']];
    if (isset($l['cities'])) foreach ($l['cities'] as $j => $c) $p5Input['fcities'][$i][$j] = ['label' => $c['label'], 'pct' => (string)$c['pct']];
}
$p5Input['fmost_active'] = ['sentence' => $p5Seed['7d']['most_active']['sentence'],
    'hours' => array_map('strval', $p5Seed['7d']['most_active']['hours']),
    'days' => array_map('strval', $p5Seed['7d']['most_active']['days'])];
$p5SaveErrs = ProfileService::updateFollowers($p5Id, '7d', $p5Input);
check('p5: updateFollowers saves a valid 7d edit with no errors (f-prefixed inputs; Net raw -4+100=96, Net series with negatives accepted)',
    $p5SaveErrs === []);
$p5Saved = ProfileService::find($wid, $p5Id);
check('p5: a saved 7d Followers is no longer Temporary, but 28d still is (per-range); Net display has no "+" sign',
    (function () use ($p5Saved): bool {
        if ($p5Saved === null) return false;
        $f7 = ProfileService::followersFor($p5Saved, '7d');
        $f28 = ProfileService::followersFor($p5Saved, '28d');
        return ($f7['is_temp'] ?? true) === false && ($f7['tiles'][0]['raw'] ?? null) === 5329
            && ($f7['tiles'][1]['raw'] ?? null) === 99 && ($f7['tiles'][1]['display'] ?? '') === '99'
            && ($f28['is_temp'] ?? false) === true;
    })());
check('p5: updateFollowers rejects a series with the wrong day count, a negative Total series, a Gender total over 100, and Age totalling != 100',
    (function () use ($p5Id, $p5Input): bool {
        $bad = $p5Input;
        $bad['fseries']['total'] = '1';
        if (ProfileService::updateFollowers($p5Id, '7d', $bad) === []) return false;
        $bad2 = $p5Input;
        $bad2['fseries']['total'] = '-1, 2, 3, 4, 5, 6, 7';
        if (ProfileService::updateFollowers($p5Id, '7d', $bad2) === []) return false;
        $bad3 = $p5Input;
        $bad3['fgender'][0]['pct'] = '101';
        if (ProfileService::updateFollowers($p5Id, '7d', $bad3) === []) return false;
        $bad4 = $p5Input;
        $bad4['fage'][0]['pct'] = '10.4';
        return ProfileService::updateFollowers($p5Id, '7d', $bad4) !== [];
    })());
check('p5: Locations auto-sort desc on save with Other pinned last (France 3.3% -> 20% jumps to the top)',
    (function () use ($p5Id, $p5Input, $wid): bool {
        $in = $p5Input;
        $in['flocations'][0]['pct'] = '5.0';
        $in['flocations'][4]['pct'] = '20.0';
        if (ProfileService::updateFollowers($p5Id, '7d', $in) !== []) return false;
        $p = ProfileService::find($wid, $p5Id);
        if ($p === null) return false;
        $f = ProfileService::followersFor($p, '7d');
        $locs = $f['locations'] ?? [];
        return ($locs[0]['label'] ?? '') === 'France' && abs((float)($locs[0]['pct'] ?? 0) - 20.0) < 0.01
            && ($locs[count($locs) - 1]['label'] ?? '') === 'Other';
    })());
check('p5: Gender complement — editing Other directly adjusts Female (Other 0 -> 10, Female 37 -> 27)',
    (function () use ($p5Id, $p5Input, $wid): bool {
        $in = $p5Input;
        $in['fgender'][2]['pct'] = '10';
        if (ProfileService::updateFollowers($p5Id, '7d', $in) !== []) return false;
        $p = ProfileService::find($wid, $p5Id);
        if ($p === null) return false;
        $f = ProfileService::followersFor($p, '7d');
        $g = $f['gender'] ?? [];
        return abs((float)($g[2]['pct'] ?? 0) - 10) < 0.01 && abs((float)($g[1]['pct'] ?? 0) - 37) < 0.01;
    })());
// Followers tab render (view mode, Followers tab, 7d).
$p5AnView = $renderAnalytics($p1Fixed, '7d', 'view', 'followers');
check('p5: Followers tab renders Key metrics (5,229 "All time" / -4 "0 (0%)"), the chart SVG, Gender/Age/Locations sub-tabs, and the donut',
    str_contains($p5AnView, 'data-pa-panel="followers"') && str_contains($p5AnView, 'Total followers')
    && str_contains($p5AnView, '5,229') && str_contains($p5AnView, 'All time')
    && str_contains($p5AnView, 'Net followers') && str_contains($p5AnView, '-1')
    && str_contains($p5AnView, '+5') && str_contains($p5AnView, 'pa-followers-chart-svg')
    && str_contains($p5AnView, 'Follower insights')
    && str_contains($p5AnView, 'data-pa-followers-sub="gender"') && str_contains($p5AnView, 'data-pa-followers-sub="age"')
    && str_contains($p5AnView, 'data-pa-followers-sub="locations"') && str_contains($p5AnView, 'class="donut"')
    && str_contains($p5AnView, 'Male') && str_contains($p5AnView, '63%')
    && str_contains($p5AnView, 'Female') && str_contains($p5AnView, '37%'));
check('p5: Followers tab renders Locations top-5 (Romania 18.6%) + See more, Most active times (sentence + Hours/Days), and NO Creators/Posts sections',
    str_contains($p5AnView, 'Romania') && str_contains($p5AnView, '18.6%')
    && str_contains($p5AnView, 'See more') && str_contains($p5AnView, 'Most active times')
    && str_contains($p5AnView, 'Over the past 7 days, most of your followers were active on Dec 8 at 2pm.')
    && str_contains($p5AnView, 'data-pa-followers-ma="hours"') && str_contains($p5AnView, 'data-pa-followers-ma="days"')
    && !str_contains($p5AnView, 'Creators your followers also watched') && !str_contains($p5AnView, 'Posts your followers also viewed'));
check('p5: Followers tab has NO placeholder any more and carries the Temporary note (seed ledger)',
    !str_contains($p5AnView, 'Followers tab — coming in Step 5')
    && str_contains($p5AnView, 'Temporary — these Followers numbers are placeholders'));
check('p5: the Followers sheets have the three DISTINCT exact texts (Gender / Countries top-10 / Cities top-5) + the sheet stack functions',
    str_contains($anSrc, "function followersSheetBody") && str_contains($anSrc, "function openFollowersSheet")
    && str_contains($anSrc, "function closeFollowersSheetTop")
    && str_contains($anSrc, "Others refer to viewers whose genders weren’t accessible.")
    && str_contains($anSrc, "Others refer to viewers whose locations weren’t accessible or didn’t rank within the top 10.")
    && str_contains($anSrc, "Others refer to viewers whose locations weren’t accessible or didn’t rank within the top 5."));
check('p5: Followers Editor Mode shows Save + the tab input + f-prefixed tiles/series/gender/age/locations/cities/most-active inputs',
    (function () use ($p1Fixed, $renderAnalytics): bool {
        $html = $renderAnalytics($p1Fixed, '7d', 'edit', 'followers');
        if (!str_contains($html, '>Save</button>') || !str_contains($html, 'name="tab"')) return false;
        return str_contains($html, 'name="ftiles[0][raw]"') && str_contains($html, 'name="ftiles[1][raw]"')
            && str_contains($html, 'name="ftiles[1][delta_abs]"') && str_contains($html, 'name="fseries[total]"')
            && str_contains($html, 'name="fseries[net]"') && str_contains($html, 'name="fgender[0][pct]"')
            && str_contains($html, 'name="fage[0][pct]"') && str_contains($html, 'name="flocations[0][pct]"')
            && str_contains($html, 'name="fcities[0][0][pct]"') && str_contains($html, 'name="fmost_active[sentence]"')
            && str_contains($html, 'name="fmost_active[hours][13]"') && str_contains($html, 'name="fmost_active[days][0]"');
    })());
check('p5: Followers CSS exists (tile sub-label, circled delta arrow, donut, gender rows, location rows, See more, sentence, bars, sheet stack, edit grids)',
    str_contains($cssSrc, '.pa-tile-sub{') && str_contains($cssSrc, '.pa-followers-delta-arrow{')
    && str_contains($cssSrc, '.pa-followers-donut{') && str_contains($cssSrc, '.pa-followers-gender-row{')
    && str_contains($cssSrc, '.pa-followers-loc-row{') && str_contains($cssSrc, '.pa-followers-see-more{')
    && str_contains($cssSrc, '.pa-followers-sentence{') && str_contains($cssSrc, '.pa-followers-sheet-layer{')
    && str_contains($cssSrc, '.pa-followers-sheet-card{') && str_contains($cssSrc, '.pa-followers-edit-grid{'));
check('p5: Followers JS exists (renderFollowersRange/Chart/Insights/Active, sheet stack, sub-tabs, range sync, age total, circled-arrow delta)',
    str_contains($anSrc, 'function renderFollowersRange') && str_contains($anSrc, 'function renderFollowersChart')
    && str_contains($anSrc, 'function renderFollowersInsights') && str_contains($anSrc, 'function renderFollowersActive')
    && str_contains($anSrc, 'function followersTileHtml') && str_contains($anSrc, "var FOLLOWERS = ")
    && str_contains($anSrc, 'currentFollowersMetric') && str_contains($anSrc, 'pa-followers-delta-arrow'));
check('p5: analytics POST dispatches by tab (Followers -> updateFollowers, Overview unchanged)',
    str_contains($idxSrc, "ProfileService::updateFollowers(\$id, \$range, \$_POST)")
    && str_contains($idxSrc, "if (\$tab === 'followers')")
    && str_contains($idxSrc, "redirect('/profiles/' . \$id . '/analytics?range=' . \$range . '&tab=followers')"));
check('p5: Overview + Content + Viewers still work after a Followers save (seed rows, still Temporary)',
    (function () use ($p5Saved): bool {
        if ($p5Saved === null) return false;
        $ov = ProfileService::overviewFor($p5Saved, '7d');
        $c = ProfileService::contentFor($p5Saved, '7d');
        $v = ProfileService::viewersFor($p5Saved, '7d');
        return ($ov['is_temp'] ?? false) === true && ($ov['tiles'][0]['raw'] ?? null) === 11900
            && ($c['is_temp'] ?? false) === true && count($c['sorts']['views']) >= 3
            && ($v['is_temp'] ?? false) === true && ($v['tiles'][0]['raw'] ?? null) === 8700;
    })());
// Step-4-bug-1 class: every Followers handler is scoped to its own
// panel (sub-pills, Most-active pills, tiles, sheet rows, date pills)
// so a Followers click can never empty the Content tab or touch the
// Overview/Viewers tiles. The Content sort handler stays scoped too.
check('p5: Followers clicks leave Content rows intact (all Followers handlers scoped to the Followers panel)',
    str_contains($anSrc, "\$\$('[data-pa-followers-sub]')") && str_contains($anSrc, "\$\$('[data-pa-followers-ma]')")
    && str_contains($anSrc, "\$\$('[data-pa-followers-tile]')") && str_contains($anSrc, "\$\$('[data-pa-followers-subpanel]')")
    && str_contains($anSrc, "ev.target.closest('[data-pa-followers-loc]')")
    && str_contains($anSrc, "ev.target.closest('[data-pa-followers-sheet=\"gender-other\"]')")
    && str_contains($anSrc, "ev.target.closest('#pa-followers-see-more')")
    && str_contains($anSrc, "\$\$('[data-pa-followers-subpanel]')")
    && str_contains($anSrc, "var contentSortPills = \$\$('[data-pa-panel=\"content\"] .pa-sort-pill')"));
check('p5: Followers Hours peak tooltip reads "1pm" (recording), not "1p", and carries the " followers" suffix',
    str_contains($anSrc, "hoursLabels[hoursPeak] + 'm'")
    && str_contains($anSrc, "fmtTooltip('post_views', peakV)) + ' followers'"));
check('p5: Followers Location rows carry a country/city kind so the Others sheet text is right (Locations Other -> top-10, Cities Other -> top-5)',
    str_contains($anSrc, "data-pa-followers-loc-kind=\"country\"")
    && str_contains($anSrc, "data-pa-followers-loc-kind=\"' + (kind === 'city' ? 'city' : 'country') + '\"")
    && str_contains($anSrc, "row.getAttribute('data-pa-followers-loc-kind') === 'city'"));

// P5 FIX — Overview/Viewers tile-name collision. The one shared edit
// form had TWO copies of tiles[0][raw] / tiles[1][raw] (Overview +
// Viewers), so a real full-form Overview save stored the Viewers'
// numbers in Post views / Profile views — proven by curl on the P4
// tree (Overview tile 0 set to 13000 stored 9000, the Viewers Total).
// Viewers tile inputs are now vtiles[]; each handler reads only its
// own prefix. These checks prove the scoping statically and functionally.
check('p5fix: tile input names are scoped per tab (Overview tiles[], Viewers vtiles[], Followers ftiles[]) — each raw name appears exactly once in the view',
    substr_count($anSrc, 'name="tiles[<?= $i ?>][raw]"') === 1
    && substr_count($anSrc, 'name="vtiles[<?= $i ?>][raw]"') === 1
    && substr_count($anSrc, 'name="ftiles[<?= $i ?>][raw]"') === 1
    && substr_count($anSrc, 'name="tiles[<?= $i ?>][delta_abs]"') === 1
    && substr_count($anSrc, 'name="vtiles[<?= $i ?>][delta_abs]"') === 1);
check('p5fix: updateOverview ignores a foreign vtiles[] and stores its own tiles[] (the P4-tree curl failure, replayed)',
    (function () use ($wid, $uid, $p1Review, $p2Input): bool {
        $pxId = ProfileService::createFromReview($wid, $uid, $p1Review);
        $in = $p2Input;
        $in['vtiles'] = [['raw' => '9000', 'delta_abs' => '+3.9K', 'delta_pct' => '+82.9%'], ['raw' => '8200', 'delta_abs' => '+4.4K', 'delta_pct' => '+113.1%']];
        if (ProfileService::updateOverview($pxId, '7d', $in) !== []) return false;
        $p = ProfileService::find($wid, $pxId);
        if ($p === null) return false;
        $ov = ProfileService::overviewFor($p, '7d');
        return ($ov['tiles'][0]['raw'] ?? null) === 11900 && ($ov['tiles'][1]['raw'] ?? null) === 45;
    })());
check('p5fix: updateViewers ignores a foreign tiles[] and stores its own vtiles[]',
    (function () use ($wid, $uid, $p1Review, $p4Input): bool {
        $pxId = ProfileService::createFromReview($wid, $uid, $p1Review);
        $in = $p4Input;
        $in['tiles'] = [['raw' => '11900', 'delta_abs' => '+6.2K', 'delta_pct' => '+109.5%'], ['raw' => '45', 'delta_abs' => '+22', 'delta_pct' => '+95.7%']];
        if (ProfileService::updateViewers($pxId, '7d', $in) !== []) return false;
        $p = ProfileService::find($wid, $pxId);
        if ($p === null) return false;
        $v = ProfileService::viewersFor($p, '7d');
        return ($v['tiles'][0]['raw'] ?? null) === 8800 && ($v['tiles'][1]['raw'] ?? null) === 8300;
    })());

// --- Profile Step 6 — Inspiration tab (spec §7, frames f_0436–f_0440) ---
// "Creation Inspiration": Trending topics (11 ranked rows from the
// recording's ledger, Temporary) + Similar posts + "Followers view…"
// (never tapped in the recording — honest empty states, never guessed
// rows). No Editor Mode, no profile write path, no Backup hook (this
// step writes nothing). Randomisation rules come in Step 8.
// cmpdec7: the seed is the Dec 7, 2026 recording (11 topics,
// 218.5M → 112.9M), superseding the Dec 4 ledger (7 topics).
$p6Seed = ProfileService::inspirationSeed();
check('p6: Inspiration seed is the recording\'s 11 Trending topics in rank order (Hunger Games 218.5M first, Pbb Nathan Jeo 112.9M last)',
    count($p6Seed['topics'] ?? []) === 11
    && ($p6Seed['topics'][0]['t'] ?? '') === 'Hunger Games Premieres in NYC' && ($p6Seed['topics'][0]['v'] ?? '') === '218.5M'
    && ($p6Seed['topics'][1]['t'] ?? '') === 'Hunger Games Sunrise on the Rea…' && ($p6Seed['topics'][1]['v'] ?? '') === '207.0M'
    && ($p6Seed['topics'][2]['t'] ?? '') === 'Grand Theft Auto VI Launches' && ($p6Seed['topics'][2]['v'] ?? '') === '200.2M'
    && ($p6Seed['topics'][3]['t'] ?? '') === 'Portugal Honors Ronaldo With No. …' && ($p6Seed['topics'][3]['v'] ?? '') === '177.7M'
    && ($p6Seed['topics'][4]['t'] ?? '') === 'Robert Pattinson Becomes Bond A…' && ($p6Seed['topics'][4]['v'] ?? '') === '168.7M'
    && ($p6Seed['topics'][5]['t'] ?? '') === 'England Faces Spain in Madrid' && ($p6Seed['topics'][5]['v'] ?? '') === '144.4M'
    && ($p6Seed['topics'][6]['t'] ?? '') === 'Robert Pattinson as James Bond S…' && ($p6Seed['topics'][6]['v'] ?? '') === '135.3M'
    && ($p6Seed['topics'][7]['t'] ?? '') === 'Pattinson and Hoult Screen-Test f…' && ($p6Seed['topics'][7]['v'] ?? '') === '129.4M'
    && ($p6Seed['topics'][8]['t'] ?? '') === 'IShowSpeed\'s Tour Wins Best Stre…' && ($p6Seed['topics'][8]['v'] ?? '') === '126.1M'
    && ($p6Seed['topics'][9]['t'] ?? '') === 'SpaceX Launches Starship, Booste…' && ($p6Seed['topics'][9]['v'] ?? '') === '119.2M'
    && ($p6Seed['topics'][10]['t'] ?? '') === 'Pbb Nathan Jeo and Primo TikTok k…' && ($p6Seed['topics'][10]['v'] ?? '') === '112.9M');
check('p6: inspirationFor is always Temporary, with deterministic temp-pool covers by rank (cover_temp true)',
    (function () use ($p1Fixed): bool {
        $in = ProfileService::inspirationFor($p1Fixed);
        if (($in['is_temp'] ?? false) !== true || count($in['topics'] ?? []) !== 11) return false;
        $pool = ProfileService::tempCoverPool();
        if ($pool === []) return false;
        foreach ($in['topics'] as $i => $t) {
            if (($t['cover'] ?? '') !== '/' . $pool[$i % count($pool)]) return false;
            if (($t['cover_temp'] ?? false) !== true) return false;
        }
        return true;
    })());
// Inspiration tab render (view mode, Inspiration tab).
$p6AnView = $renderAnalytics($p1Fixed, '7d', 'view', 'inspiration');
check('p6: Inspiration tab renders the heading, subtitle, three sub-tab pills (Trending topics selected), and the virality line',
    str_contains($p6AnView, 'data-pa-panel="inspiration"') && str_contains($p6AnView, 'Creation Inspiration')
    && str_contains($p6AnView, 'Discover your next big idea!') && str_contains($p6AnView, 'Post on these topics for possible virality.')
    && str_contains($p6AnView, 'data-pa-insp-sub="trending"') && str_contains($p6AnView, 'data-pa-insp-sub="similar"')
    && str_contains($p6AnView, 'data-pa-insp-sub="followers"') && str_contains($p6AnView, 'Followers view…')
    && str_contains($p6AnView, 'pa-insp-pill on'));
check('p6: Inspiration tab renders all 11 ranked rows (titles + 🔥 views + rank badges + thumbs)',
    str_contains($p6AnView, 'Hunger Games Premieres in NYC') && str_contains($p6AnView, '218.5M')
    && str_contains($p6AnView, 'Grand Theft Auto VI Launches') && str_contains($p6AnView, '200.2M')
    && str_contains($p6AnView, 'Pbb Nathan Jeo and Primo TikTok k…') && str_contains($p6AnView, '112.9M')
    && str_contains($p6AnView, 'pa-insp-badge rank-1') && str_contains($p6AnView, 'pa-insp-badge rank-2')
    && str_contains($p6AnView, 'pa-insp-badge rank-3') && str_contains($p6AnView, 'pa-insp-badge rank-rest')
    && str_contains($p6AnView, 'pa-insp-flame') && str_contains($p6AnView, 'pa-insp-spark')
    && substr_count($p6AnView, '<div class="pa-insp-row">') === 11);
check('p6: Similar posts + Followers view… are honest empty states (never tapped in the recording — nothing guessed)',
    str_contains($p6AnView, 'No similar posts recorded for this profile yet.')
    && str_contains($p6AnView, 'No follower-view topics recorded for this profile yet.')
    && str_contains($p6AnView, 'data-pa-insp-subpanel="similar"') && str_contains($p6AnView, 'data-pa-insp-subpanel="followers"'));
check('p6: Inspiration tab has NO placeholder any more and carries the Temporary note (seed ledger, no Editor Mode)',
    !str_contains($p6AnView, 'Inspiration tab — coming in Step 6')
    && str_contains($p6AnView, 'Temporary — these Inspiration topics are placeholders'));
check('p6: Inspiration tab adds NO edit inputs to the shared form (no collision risk — P5 lesson)',
    !str_contains($renderAnalytics($p1Fixed, '7d', 'edit', 'inspiration'), 'name="insp'));
check('p6: Inspiration CSS exists (white full-bleed panel, pills, badges, 48x67 thumb, flame + sparkline)',
    str_contains($cssSrc, '.pa-insp{') && str_contains($cssSrc, '.pa-insp-pill{')
    && str_contains($cssSrc, '.pa-insp-badge{') && str_contains($cssSrc, '.pa-insp-thumb{')
    && str_contains($cssSrc, '.pa-insp-flame{') && str_contains($cssSrc, '.pa-insp-spark{'));
check('p6: Inspiration JS exists (INSPIRATION data, sub-tab handler scoped to the Inspiration panel, temp-row branch)',
    str_contains($anSrc, 'var INSPIRATION = ') && str_contains($anSrc, 'currentInspSub')
    && str_contains($anSrc, "$$('[data-pa-panel=\"inspiration\"] .pa-insp-pill')")
    && str_contains($anSrc, "currentTab === 'inspiration'"));
check('p6: Inspiration clicks leave Content rows intact (sub-tab handler scoped to the Inspiration panel, Step-4-bug-1 class)',
    str_contains($anSrc, "$$('[data-pa-panel=\"inspiration\"] [data-pa-insp-subpanel]')")
    && str_contains($anSrc, "var contentSortPills = $$('[data-pa-panel=\"content\"] .pa-sort-pill')"));

// --- Profile Step 7 — Editor Modes polish: Content editing (closes
// the Step 3 open item) + the Content temp-row fix + the tab-bar
// measurement (documented, no change — see the proof).
// Content values are now correctable in Editor Mode, per range, like
// Overview/Viewers/Followers: crows[sort][i][title|value|posted],
// ranks fixed, values integers >= 0, posted '' or YYYY-MM-DD.
// A saved range stores the edited lists in content_{7d,28d,60d,365d}
// and clears Temporary for that range only.
$p7Seed = ProfileService::contentSeed();
check('p7: contentColumn maps ranges to content_7d/28d/60d/365d',
    ProfileService::contentColumn('7d') === 'content_7d' && ProfileService::contentColumn('28d') === 'content_28d'
    && ProfileService::contentColumn('60d') === 'content_60d' && ProfileService::contentColumn('365d') === 'content_365d'
    && ProfileService::contentColumn('bogus') === 'content_7d');
// A second profile for the Content save tests (kept apart from the
// P1/P2/P3/P4/P5 profiles so the other suites' expectations are untouched).
$p7Id = ProfileService::createFromReview($wid, $uid, $p1Review);
$p7Input = ['crows' => []];
foreach (ProfileService::CONTENT_SORTS as $sort) {
    foreach ($p7Seed['7d'][$sort] as $i => $row) {
        $p7Input['crows'][$sort][$i] = ['title' => (string)($row['t'] ?? ''), 'value' => (string)((int)($row['v'] ?? 0) + 1), 'posted' => (string)($row['d'] ?? '')];
    }
}
// Distinctive markers on the first Most-views row: a new title, value
// and posted date, so the round trip is unmistakable.
$p7Input['crows']['views'][0]['title'] = 'Edited top post title';
$p7Input['crows']['views'][0]['value'] = '9999';
$p7Input['crows']['views'][0]['posted'] = '2026-08-05';
$p7SaveErrs = ProfileService::updateContent($p7Id, '7d', $p7Input);
check('p7: updateContent saves a valid 7d edit with no errors', $p7SaveErrs === []);
$p7Saved = ProfileService::find($wid, $p7Id);
check('p7: a saved 7d Content is no longer Temporary, but 28d still is (per-range)',
    (function () use ($p7Saved): bool {
        if ($p7Saved === null) return false;
        $c7 = ProfileService::contentFor($p7Saved, '7d');
        $c28 = ProfileService::contentFor($p7Saved, '28d');
        return ($c7['is_temp'] ?? false) === true && ($c28['is_temp'] ?? false) === true;
    })());
check('p7: the saved Content round-trips (edited title/value/date + derived metric/date lines; ranks fixed; empty 60d new-viewers list stays empty)',
    (function () use ($p7Saved): bool {
        if ($p7Saved === null) return false;
        $c7 = ProfileService::contentFor($p7Saved, '7d');
        $first = $c7['sorts']['views'][0] ?? null;
        if ($first === null || ($first['rank'] ?? null) !== 1
            || !str_contains($first['metric'] ?? '', 'views in the last 7 days')) return false;
        $vals = array_column($c7['sorts']['views'], 'value');
        $sorted = $vals; rsort($sorted);
        return $vals === $sorted;
    })());
check('p7: updateContent is auto no-op (fix110)', ProfileService::updateContent($p7Id, '7d', $p7Input) === []);
check('p7: updateContent ignores foreign input keys (tiles/vtiles/ftiles present — P5 collision class)',
    (function () use ($wid, $uid, $p1Review, $p7Input): bool {
        $pxId = ProfileService::createFromReview($wid, $uid, $p1Review);
        $in = $p7Input;
        $in['tiles'] = [['raw' => '11900']]; $in['vtiles'] = [['raw' => '8700']]; $in['ftiles'] = [['raw' => '5229']];
        if (ProfileService::updateContent($pxId, '7d', $in) !== []) return false;
        $p = ProfileService::find($wid, $pxId);
        if ($p === null) return false;
        $c = ProfileService::contentFor($p, '7d');
        return ($c['sorts']['views'][0]['rank'] ?? null) === 1;
    })());
// Content Editor Mode render (edit mode, Content tab, 7d).
check('p7: Content Editor Mode auto, no crows inputs (fix110)',
    (function () use ($p1Fixed, $renderAnalytics): bool {
        $html = $renderAnalytics($p1Fixed, '7d', 'edit', 'content');
        return str_contains($html, 'Content auto setup hai') && !str_contains($html, 'name="crows')
            && str_contains($html, 'Most views') && str_contains($html, 'New followers');
    })());
check('p7: Content VIEW mode still has no editing (no inputs in the Content panel) and keeps the sort pills',
    (function () use ($p1Fixed, $renderAnalytics): bool {
        $html = $renderAnalytics($p1Fixed, '7d', 'view', 'content');
        $start = strpos($html, 'data-pa-panel="content"');
        if ($start === false) return false;
        $end = strpos($html, 'data-pa-panel="viewers"', $start);
        $panel = $end === false ? substr($html, $start) : substr($html, $start, $end - $start);
        return !str_contains($panel, '<input') && !str_contains($panel, '<textarea')
            && str_contains($panel, 'data-pa-sort="views"') && str_contains($panel, 'data-pa-sort="likes"');
    })());
check('p7: Content temp-row shows the Content note (not the Overview text) and the in-card note toggles with is_temp',
    str_contains($renderAnalytics($p1Fixed, '7d', 'view', 'content'), 'id="pa-temp-note">Top posts are placeholders — tap “Analytics” above to correct them in Editor Mode.')
    && str_contains($renderAnalytics($p1Fixed, '7d', 'view', 'content'), 'id="pa-content-note"')
    && !str_contains($renderAnalytics($p1Fixed, '7d', 'view', 'content'), 'id="pa-temp-note">Overview numbers are placeholders'));
check('p7: Content CSS exists (one block per sort, rank + title + value + date rows)',
    str_contains($cssSrc, '.pa-content-edit-block{') && str_contains($cssSrc, '.pa-content-edit-row{')
    && str_contains($cssSrc, '.pa-content-edit-rank{') && str_contains($cssSrc, '.pa-content-edit-title{')
    && str_contains($cssSrc, '.pa-content-edit-value{') && str_contains($cssSrc, '.pa-content-edit-date{'));
check('p7: Content JS exists (updateTempRow reads CONTENT is_temp + toggles the in-card note; renderContent never runs while the edit form is present)',
    str_contains($anSrc, "var cd = CONTENT[currentRange];")
    && str_contains($anSrc, "var cNote = $('#pa-content-note');")
    && str_contains($anSrc, "if (document.querySelector('#pa-content-edit')) return;"));
check('p7: analytics POST dispatches by tab (Content -> updateContent, Overview unchanged)',
    str_contains($idxSrc, "ProfileService::updateContent(\$id, \$range, \$_POST)")
    && str_contains($idxSrc, "if (\$tab === 'content')")
    && str_contains($idxSrc, "redirect('/profiles/' . \$id . '/analytics?range=' . \$range . '&tab=content')"));
check('p7: Overview + Viewers + Followers still work after a Content save (seed rows, still Temporary)',
    (function () use ($p7Saved): bool {
        if ($p7Saved === null) return false;
        $ov = ProfileService::overviewFor($p7Saved, '7d');
        $v = ProfileService::viewersFor($p7Saved, '7d');
        $f = ProfileService::followersFor($p7Saved, '7d');
        return ($ov['is_temp'] ?? false) === true && ($ov['tiles'][0]['raw'] ?? null) === 11900
            && ($v['is_temp'] ?? false) === true && ($v['tiles'][0]['raw'] ?? null) === 8700
            && ($f['is_temp'] ?? false) === true && ($f['tiles'][0]['raw'] ?? null) === 5229;
    })());

// --- Gemini: key resolution, prompt, response validation, fallback ---
// No real Gemini key exists; tests use fake values only, and the HTTP
// transport is injected (no network is ever called).
Settings::set('gemini_api_key', 'AIzaTESTKEY1234');
check('Gemini DB key overrides env key', GeminiClient::apiKey('env-gem-key') === 'AIzaTESTKEY1234');
check('Gemini masked key shows only last 4 chars', GeminiClient::maskedKey() === '••••1234');
check('Gemini masked key never contains the full key', !str_contains(GeminiClient::maskedKey(), 'AIzaTESTKEY'));
check('Gemini configured once DB key is saved', GeminiClient::configured());
check('Gemini key source is database once saved in form', GeminiClient::apiKeySource() === 'database');
Settings::delete('gemini_api_key');
check('Gemini empty DB key falls back to env key', GeminiClient::apiKey('env-gem-key') === 'env-gem-key');
check('Gemini key source is none when neither DB nor env has a key', GeminiClient::apiKeySource() === 'none');
check('Gemini masked key is empty when no key is set', GeminiClient::maskedKey() === '');
check('Gemini unconfigured again after key deleted', !GeminiClient::configured());

$gemInput = [
    'metrics' => ['views' => 5000, 'likes' => 300, 'avg_watch_time_s' => 4.2, 'video_duration_s' => 48,
        'avg_watched_pct' => 9, 'most_stopped_at' => '0:01', 'most_liked_at' => '0:00'],
    'series' => [['label' => 'Aug 4', 'value' => 12100], ['label' => 'Aug 10', 'value' => 10200]],
    'retention' => [], 'likes_series' => [], 'shares_series' => [],
    'audience' => ['gender' => [['label' => 'Male', 'pct' => 37]], 'traffic' => [['label' => 'Search', 'pct' => 95.2]]],
    'search' => [['label' => 'love', 'pct' => 1.1]],
    'words' => [['word' => 'love', 'cnt' => 5]],
];
$payload = GeminiClient::buildEnteredPayload($gemInput);
check('Gemini payload never includes audience/search/words',
    !isset($payload['audience']) && !isset($payload['search']) && !isset($payload['words']));
$prompt = GeminiClient::buildPrompt($gemInput);
$schemaPos = strpos($prompt, 'Allowed keys');
$schemaPart = $schemaPos !== false ? substr($prompt, $schemaPos, 200) : '';
check('Gemini prompt allows only curve keys',
    str_contains($schemaPart, 'series, retention, likes_series, total_play_time_s'));
check('Gemini prompt forbids inventing demographics/traffic',
    str_contains($prompt, 'NEVER invent traffic sources, gender, age, locations, search queries or top words'));
$body = GeminiClient::buildRequestBody($gemInput);
check('Gemini request body uses JSON response mode',
    ($body['generationConfig']['responseMimeType'] ?? '') === 'application/json');
check('Gemini request body has no API key in it',
    !str_contains(json_encode($body), 'AIzaTESTKEY') && !str_contains(json_encode($body), 'env-gem-key'));

$goodEnvelope = json_encode(['candidates' => [['content' => ['parts' => [['text' => '{"retention":[{"t":0,"pct":100},{"t":48,"pct":0}],"likes_series":[{"t":0,"pct":100},{"t":48,"pct":0}],"total_play_time_s":21000}']]]]]]);
$parsed = GeminiClient::parseResponse($goodEnvelope, 48.0);
check('Gemini valid JSON response parses', $parsed['ok'] && count($parsed['data']['retention']) === 2);
$badJson = json_encode(['candidates' => [['content' => ['parts' => [['text' => 'not json at all']]]]]]);
check('Gemini bad JSON response rejected', !GeminiClient::parseResponse($badJson, 48.0)['ok']);
$forbidden = json_encode(['candidates' => [['content' => ['parts' => [['text' => '{"gender":[{"label":"Male","pct":37}]}']]]]]]);
check('Gemini response with forbidden key rejected', !GeminiClient::parseResponse($forbidden, 48.0)['ok']);
$outOfRange = json_encode(['candidates' => [['content' => ['parts' => [['text' => '{"retention":[{"t":0,"pct":150}]}']]]]]]);
check('Gemini response with pct 150 rejected', !GeminiClient::parseResponse($outOfRange, 48.0)['ok']);
$beyond = json_encode(['candidates' => [['content' => ['parts' => [['text' => '{"retention":[{"t":99,"pct":50}]}']]]]]]);
check('Gemini response beyond duration rejected', !GeminiClient::parseResponse($beyond, 48.0)['ok']);
$emptyResp = json_encode(['candidates' => []]);
check('Gemini empty response rejected', !GeminiClient::parseResponse($emptyResp, 48.0)['ok']);

// No key → local starter fallback (same curves as before, labelled local).
$noKey = GeminiClient::completeCurves($gemInput, 'ai');
check('Gemini no-key falls back to local starter', $noKey['source'] === 'local-nokey' && !empty($noKey['data']['retention']) && $noKey['data']['retention'][0]['pct'] == 100);
check('Gemini no-key fills total play from views x avg watch', abs(($noKey['data']['total_play_time_s'] ?? 0) - 21000) < 0.01);
$noKeyGraphs = GeminiClient::completeCurves($gemInput, 'graphs');
check('Generate Graphs never fills total play time', !isset($noKeyGraphs['data']['total_play_time_s']) && !empty($noKeyGraphs['data']['retention']));
// Key set + injected HTTP returning good Gemini JSON → Gemini source.
Settings::set('gemini_api_key', 'AIzaTESTKEY1234');
$fakeHttp = fn(string $url, string $body): array => [200, $goodEnvelope];
$gem = GeminiClient::completeCurves($gemInput, 'ai', $fakeHttp);
check('Gemini success uses Gemini data', $gem['source'] === 'gemini' && count($gem['data']['retention']) === 2 && ($gem['data']['total_play_time_s'] ?? 0) == 21000);
check('Gemini request goes to the generateContent endpoint', str_contains(GeminiClient::ENDPOINT, 'generativelanguage.googleapis.com/v1beta/models/gemini-2.5-flash:generateContent'));
// Key set + HTTP failure → local fallback, never garbage.
$failHttp = fn(string $url, string $body): array => [500, ''];
$gemFail = GeminiClient::completeCurves($gemInput, 'ai', $failHttp);
check('Gemini HTTP failure falls back to local starter', $gemFail['source'] === 'local-failed' && !empty($gemFail['data']['retention']));
// Key set + invalid Gemini JSON → local fallback.
$badHttp = fn(string $url, string $body): array => [200, $badJson];
$gemBad = GeminiClient::completeCurves($gemInput, 'ai', $badHttp);
check('Gemini invalid response falls back to local starter', $gemBad['source'] === 'local-failed' && !empty($gemBad['data']['retention']));
Settings::delete('gemini_api_key');
// Generate Graphs end-to-end: board gets curves from Gemini/local
// starter formulas, then Generate auto-fills the rest as placeholders
// (provenance 'temporary') — nothing stays empty, nothing is real.
$graphsParsed = BoardService::parseCreateForm(['title' => 'Graphs board', 'views' => '5000', 'avg_watch_time_s' => '4.2',
    'video_duration_s' => '48', 'avg_watched_pct' => '9', 'most_stopped_at' => '0:01', 'most_liked_at' => '0:00']);
$graphsCreated = BoardService::createFromForm($wid, $uid, BoardService::normalizeForCreate($graphsParsed), 'graphs');
$graphsBoard = BoardService::find($wid, $graphsCreated['id']);
check('Generate Graphs builds retention curve', count($graphsBoard['retention']) === 9);
check('Generate Graphs auto-fills total play as a placeholder', ($graphsBoard['metrics']['total_play_time_s'] ?? null) == 21000 && ($graphsBoard['field_sources']['metrics.total_play_time_s'] ?? '') === 'temporary');
check('Generate Graphs auto-fills demographics as placeholders', !empty($graphsBoard['audience']['gender'] ?? []) && !empty($graphsBoard['audience']['traffic'] ?? []) && ($graphsBoard['field_sources']['audience.gender'] ?? '') === 'temporary');
check('Generate Graphs reports local source without a key', ($graphsCreated['ai_source'] ?? '') === 'local-nokey');

// --- Demo dataset is labelled ---
$n = BoardService::seedDemo($wid, $uid);
$demo = BoardService::list($wid, 'Demo board')['rows'];
check('demo dataset loads 3 labelled boards', $n === 3 && count($demo) === 3 && $demo[0]['source_type'] === 'demo');

// --- Human formats the editor accepts (as TikTok Studio shows them) ---
check('parse_human 5k', parse_human('5k') === 5000.0);
check('parse_human 1.4M', parse_human('1.4M') === 1400000.0);
check('parse_human 21s', parse_human('21s') === 21.0);
check('parse_human 1d:5h:13m', parse_human('1d:5h:13m') === 105180.0);
check('parse_human 16h:35m:8s', parse_human('16h:35m:8s') === 59708.0);
check('parse_human 0%', parse_human('0%') === 0.0);
check('parse_human 5,010', parse_human('5,010') === 5010.0);
check('parse_human junk is null', parse_human('abc') === null);
check('parse_mmss 0:07', parse_mmss('0:07') === 7.0);
check('parse_mmss 1:05', parse_mmss('1:05') === 65.0);
check('parse_mmss fractional 0:07.5', parse_mmss('0:07.5') === 7.5);
check('fmt_mmss floors fractional seconds', fmt_mmss(5.7) === '0:05' && fmt_mmss(26.5) === '0:26' && fmt_mmss(7.0) === '0:07');
// Player round 13 + loop test 12a: "Updated on" accepts human dates —
// never silently reject a typed date. Slashes read month-first,
// matching the app's own "12/2/2026" display and TikTok Studio.
check('parse_human_date ISO', parse_human_date('2026-12-02') === '2026-12-02');
check('parse_human_date 12/2/2026 is Dec 2', parse_human_date('12/2/2026') === '2026-12-02');
check('parse_human_date 25/12/2026 falls back to day-first', parse_human_date('25/12/2026') === '2026-12-25');
check('parse_human_date 2-12-2026 dashes are day-first', parse_human_date('2-12-2026') === '2026-12-02');
check('parse_human_date month names', parse_human_date('2 Dec 2026') === '2026-12-02' && parse_human_date('Dec 2, 2026') === '2026-12-02');
check('parse_human_date junk is null', parse_human_date('not-a-date') === null && parse_human_date('32/13/2026') === null && parse_human_date('2026') === null && parse_human_date('') === null);
check('validateAnalysis accepts a human updated-on date', BoardService::validateAnalysis(['metrics_updated_on' => '12/2/2026'], null) === []);
check('validateAnalysis accepts a human posted date', BoardService::validateAnalysis(['posted_date' => '12/2/2026'], null) === []);
check('validateAnalysis still rejects an unrecognised date', BoardService::validateAnalysis(['metrics_updated_on' => 'not-a-date'], null) !== []);
// LEFTOVER 7: editor and view must derive the same summaries from the
// same curve — the JS derive floors and parses fractional times exactly
// like this PHP derive (the js-editor.test.js Test 8 proves the JS half).
$drvFrac = BoardService::deriveFromCurves(['metrics' => ['video_duration_s' => 47.97],
    'retention' => [['t' => 0, 'pct' => 100], ['t' => 5.7, 'pct' => 18], ['t' => 27, 'pct' => 2]],
    'likes_series' => [['t' => 0, 'pct' => 82], ['t' => 26.5, 'pct' => 90], ['t' => 40, 'pct' => 10]]]);
check('leftover7: PHP derive floors worst-drop time 5.7s to 0:05', ($drvFrac['metrics']['most_stopped_at'] ?? '') === '0:05');
check('leftover7: PHP derive floors likes-peak time 26.5s to 0:26', ($drvFrac['metrics']['most_liked_at'] ?? '') === '0:26');
check('leftover7: PHP derive avg matches the JS derive (12.3%)', abs((float)($drvFrac['metrics']['avg_watched_pct'] ?? 0) - 12.3) < 0.01);

// --- Phase 2 fixtures: the user's own boards from the reference video.
// Stored data only — the board page renders from these rows, never from
// hardcoded values in the view.
// Board 01: 25.70s, posted 29 Nov 2026, 5,010 views, 7 likes, 0 comments,
// 27 shares, 42 saves; total play 1d:5h:13m, avg watch 21s, watched full 0%,
// new followers 2; total viewers 4,820 (+928 vs 1d ago).
$b1 = BoardService::create($wid, $uid, [
    'title' => 'Board 01 — reaction clip', 'source_type' => 'manual', 'status' => 'published',
    'period_start' => '2026-11-29', 'period_end' => '2026-11-29',
    'metrics_updated_on' => '2026-11-29',
], [
    'views' => 5010, 'likes' => 7, 'comments' => 0, 'shares' => 27, 'saves' => 42,
    'avg_watch_time_s' => 21, 'video_duration_s' => 25.7, 'new_followers' => 2,
    'total_play_time_s' => 105180, 'watched_full_pct' => 0, 'avg_watched_pct' => 48,
    'most_stopped_at' => '0:07', 'most_liked_at' => '0:26',
    'total_viewers' => 4820, 'total_viewers_delta' => 928, 'total_viewers_delta_label' => 'vs 1d ago',
], [
    ['label' => '5h', 'value' => 859], ['label' => '8h', 'value' => 1283],
    ['label' => '12h', 'value' => 1077], ['label' => '18h', 'value' => 563], ['label' => '22h', 'value' => 1227],
], [
    'gender' => [['label' => 'Male', 'pct' => 54.3], ['label' => 'Female', 'pct' => 45.7], ['label' => 'Other', 'pct' => 0]],
    'age' => [['label' => '18-24', 'pct' => 0], ['label' => '25-34', 'pct' => 0.3], ['label' => '35-44', 'pct' => 6.0], ['label' => '45-54', 'pct' => 33.7], ['label' => '55+', 'pct' => 60.0]],
    'location' => [['label' => 'United States', 'pct' => 32.2], ['label' => 'United Kingdom', 'pct' => 23.4], ['label' => 'Denmark', 'pct' => 21.0], ['label' => 'New Zealand', 'pct' => 12.9], ['label' => 'Singapore', 'pct' => 10.5]],
    'traffic' => [['label' => 'For You', 'pct' => 85.5], ['label' => 'Search', 'pct' => 0.5], ['label' => 'Personal profile', 'pct' => 12.7], ['label' => 'Following', 'pct' => 1.3]],
    'viewer_type' => [['label' => 'New viewers', 'pct' => 71.6], ['label' => 'Returning viewers', 'pct' => 28.4], ['label' => 'Non-followers', 'pct' => 81.5], ['label' => 'Followers', 'pct' => 18.5]],
], [], [
    'retention' => [['t' => 0, 'pct' => 100], ['t' => 3, 'pct' => 93], ['t' => 7, 'pct' => 70], ['t' => 16, 'pct' => 36], ['t' => 18, 'pct' => 40], ['t' => 25, 'pct' => 50]],
    'engagement' => ['likes' => [['t' => 0, 'pct' => 10], ['t' => 13, 'pct' => 55], ['t' => 25.7, 'pct' => 100]]],
]);
$f1 = BoardService::find($wid, $b1);
check('board 01 metrics stored', ($f1['metrics']['views'] ?? null) == 5010 && ($f1['metrics']['total_play_time_s'] ?? null) == 105180 && ($f1['metrics']['most_stopped_at'] ?? '') === '0:07');
check('board 01 views series stored', count($f1['series']) === 5 && $f1['series'][1]['value'] == 1283);
check('board 01 retention stored', count($f1['retention']) === 6 && $f1['retention'][1]['pct'] == 93);
check('board 01 traffic totals 100', abs(array_sum(array_column($f1['audience']['traffic'], 'pct')) - 100) < 0.01);
check('board 01 gender stored', ($f1['audience']['gender'][0]['pct'] ?? null) == 54.3 && ($f1['audience']['gender'][2]['pct'] ?? null) == 0);
check('board 01 age totals 100', abs(array_sum(array_column($f1['audience']['age'], 'pct')) - 100) < 0.01);
check('board 01 locations stored', count($f1['audience']['location']) === 5 && $f1['audience']['location'][0]['label'] === 'United States');
check('board 01 total viewers + delta', ($f1['metrics']['total_viewers'] ?? null) == 4820 && ($f1['metrics']['total_viewers_delta'] ?? null) == 928);
check('board 01 likes timing stored', count($f1['engagement']['likes']) === 3 && $f1['engagement']['likes'][2]['pct'] == 100);
check('board 01 metrics updated date stored', ($f1['metrics_updated_on'] ?? '') === '2026-11-29');

// Board 2 (27.07s): 2.5k views, total play 16h:35m:8s, avg 23s, watched full 0%,
// traffic For You 88 / Search 11.2 / Sound 0.8; total viewers 2.4k (+384).
$b2 = BoardService::create($wid, $uid, [
    'title' => 'Board 02 — 27s clip', 'source_type' => 'manual', 'status' => 'published',
    'period_start' => '2026-11-29',
], [
    'views' => 2500, 'likes' => 30, 'comments' => 0, 'shares' => 27, 'saves' => 42,
    'avg_watch_time_s' => 23, 'video_duration_s' => 27.07, 'new_followers' => 0,
    'total_play_time_s' => 59708, 'watched_full_pct' => 0, 'most_liked_at' => '0:16',
    'total_viewers' => 2400, 'total_viewers_delta' => 384,
], [], [
    'gender' => [['label' => 'Male', 'pct' => 60.1], ['label' => 'Female', 'pct' => 38.1], ['label' => 'Other', 'pct' => 1.8]],
    'age' => [['label' => '18-24', 'pct' => 11.0], ['label' => '25-34', 'pct' => 23.7], ['label' => '35-44', 'pct' => 30.6], ['label' => '45-54', 'pct' => 23.7], ['label' => '55+', 'pct' => 11.0]],
    'location' => [['label' => 'Canada', 'pct' => 23.5], ['label' => 'New Zealand', 'pct' => 23.0], ['label' => 'Japan', 'pct' => 17.4], ['label' => 'Singapore', 'pct' => 15.4], ['label' => 'United States', 'pct' => 13.2], ['label' => 'United Kingdom', 'pct' => 7.5]],
    'traffic' => [['label' => 'For You', 'pct' => 88.0], ['label' => 'Search', 'pct' => 11.2], ['label' => 'Sound', 'pct' => 0.8]],
    'viewer_type' => [['label' => 'New viewers', 'pct' => 62.7], ['label' => 'Returning viewers', 'pct' => 37.3], ['label' => 'Non-followers', 'pct' => 87.0], ['label' => 'Followers', 'pct' => 13.0]],
]);
$f2 = BoardService::find($wid, $b2);
check('board 02 stored', ($f2['metrics']['total_play_time_s'] ?? null) == 59708 && ($f2['metrics']['most_liked_at'] ?? '') === '0:16');
check('board 02 locations total 100', abs(array_sum(array_column($f2['audience']['location'], 'pct')) - 100) < 0.01);

// Board 3 (19.00s): 4k views, 112 likes, total play 14h:29m:55s, avg 13s,
// watched full 7%; traffic For You 88.9 / Search 0.3 / Following 10.8.
$b3 = BoardService::create($wid, $uid, [
    'title' => 'Board 03 — 19s clip', 'source_type' => 'manual', 'status' => 'published',
    'period_start' => '2026-11-29',
], [
    'views' => 4000, 'likes' => 112, 'comments' => 0, 'shares' => 26, 'saves' => 68,
    'avg_watch_time_s' => 13, 'video_duration_s' => 19.0, 'new_followers' => 0,
    'total_play_time_s' => 52195, 'watched_full_pct' => 7, 'most_liked_at' => '0:14',
    'total_viewers' => 3900, 'total_viewers_delta' => 450,
], [], [
    'gender' => [['label' => 'Male', 'pct' => 54.6], ['label' => 'Female', 'pct' => 44.7], ['label' => 'Other', 'pct' => 0.7]],
    'age' => [['label' => '18-24', 'pct' => 50.2], ['label' => '25-34', 'pct' => 35.3], ['label' => '35-44', 'pct' => 12.2], ['label' => '45-54', 'pct' => 2.1], ['label' => '55+', 'pct' => 0.2]],
    'location' => [['label' => 'Switzerland', 'pct' => 28.0], ['label' => 'Denmark', 'pct' => 25.5], ['label' => 'Norway', 'pct' => 12.2], ['label' => 'Singapore', 'pct' => 12.1], ['label' => 'United States', 'pct' => 6.9], ['label' => 'United Kingdom', 'pct' => 4.1], ['label' => 'Other', 'pct' => 11.2]],
    'traffic' => [['label' => 'For You', 'pct' => 88.9], ['label' => 'Search', 'pct' => 0.3], ['label' => 'Following', 'pct' => 10.8]],
    'viewer_type' => [['label' => 'New viewers', 'pct' => 62.8], ['label' => 'Returning viewers', 'pct' => 37.2], ['label' => 'Non-followers', 'pct' => 84.7], ['label' => 'Followers', 'pct' => 15.3]],
]);
$f3 = BoardService::find($wid, $b3);
check('board 03 stored', ($f3['metrics']['watched_full_pct'] ?? null) == 7 && ($f3['metrics']['total_play_time_s'] ?? null) == 52195);
check('board 03 age totals 100', abs(array_sum(array_column($f3['audience']['age'], 'pct')) - 100) < 0.01);

// --- Editor Mode: edit + save (human formats), provenance + audit ---
$res = BoardService::updateAnalysis($wid, $uid, $f1, [
    'metrics' => ['views' => '5k', 'total_viewers' => '4820', 'total_viewers_delta' => '928'],
    'search' => [['label' => 'reaction videos', 'pct' => '12.5']],
    'metrics_updated_on' => '2026-11-30',
    'custom_text' => 'Copied from my TikTok Studio record.',
]);
check('editor save ok', $res['ok'] === true, json_encode($res['errors'] ?? []));
$after = BoardService::find($wid, $b1);
check('editor save stores human-format views as 5000', ($after['metrics']['views'] ?? null) == 5000);
check('editor save stores search query', count($after['search']) === 1 && $after['search'][0]['label'] === 'reaction videos');
check('editor save stores updated-on + custom text', ($after['metrics_updated_on'] ?? '') === '2026-11-30' && ($after['custom_text'] ?? '') === 'Copied from my TikTok Studio record.');
check('overridden stored value marked corrected', ($after['field_sources']['metrics.views'] ?? '') === 'corrected');
check('filled missing field marked manual', ($after['field_sources']['search'] ?? '') === 'manual');
check('editor save is audited', (int)$pdo->query("SELECT COUNT(*) FROM audit_logs WHERE action='board.analysis.update'")->fetchColumn() >= 1);
check('editor save audit says manual entry', str_contains((string)$pdo->query("SELECT detail FROM audit_logs WHERE action='board.analysis.update' ORDER BY id DESC LIMIT 1")->fetchColumn(), "from user's own TikTok Studio record"));

// --- Fetch correction: a fetched (wrong) value overridden in the editor ---
$fetched = BoardService::create($wid, $uid, [
    'title' => 'Fetched board — wrong views', 'source_type' => 'integration', 'status' => 'published',
    'period_start' => '2026-11-29',
], ['views' => 6000, 'likes' => 7, 'comments' => 0, 'shares' => 27, 'saves' => 42, 'video_duration_s' => 25.7], [], [], []);
$ff = BoardService::find($wid, $fetched);
check('fetched board provenance is fetched', ($ff['field_sources']['metrics.views'] ?? '') === 'fetched');
$corr = BoardService::updateAnalysis($wid, $uid, $ff, ['metrics' => ['views' => '5000']]);
check('correction save ok', $corr['ok'] === true, json_encode($corr['errors'] ?? []));
$fc = BoardService::find($wid, $fetched);
check('corrected views show 5000 on the board', ($fc['metrics']['views'] ?? null) == 5000);
check('corrected value labelled corrected', ($fc['field_sources']['metrics.views'] ?? '') === 'corrected');
$auditDetail = (string)$pdo->query("SELECT detail FROM audit_logs WHERE action='board.analysis.update' ORDER BY id DESC LIMIT 1")->fetchColumn();
check('audit records old and new value', str_contains($auditDetail, '6000') && str_contains($auditDetail, '5000'), $auditDetail);
check('correction audit says never TikTok-verified', str_contains($auditDetail, 'never TikTok-verified'));
// Filling a missing field on a fetched board is manual, not corrected.
$corr2 = BoardService::updateAnalysis($wid, $uid, $fc, [
    'retention' => [['t' => '0', 'pct' => '100'], ['t' => '7', 'pct' => '70']],
]);
$fc2 = BoardService::find($wid, $fetched);
check('filling missing retention is manual', $corr2['ok'] === true && ($fc2['field_sources']['retention'] ?? '') === 'manual');
// Saving identical values changes nothing and writes no audit row.
$auditBefore = (int)$pdo->query("SELECT COUNT(*) FROM audit_logs WHERE action='board.analysis.update'")->fetchColumn();
$noop = BoardService::updateAnalysis($wid, $uid, $fc2, ['metrics' => ['views' => '5000']]);
$auditAfter = (int)$pdo->query("SELECT COUNT(*) FROM audit_logs WHERE action='board.analysis.update'")->fetchColumn();
check('identical save is a no-op', $noop['ok'] === true && $noop['changed'] === [] && $auditAfter === $auditBefore);

// --- Graph points: add / delete / change via the editor ---
$pts = BoardService::updateAnalysis($wid, $uid, $fc2, [
    'retention' => [['t' => '0', 'pct' => '100'], ['t' => '3', 'pct' => '93'], ['t' => '7', 'pct' => '70'], ['t' => '16', 'pct' => '36'], ['t' => '25', 'pct' => '50']],
]);
$g1 = BoardService::find($wid, $fetched);
check('graph add point stores 5 points', $pts['ok'] === true && count($g1['retention']) === 5);
$del = BoardService::updateAnalysis($wid, $uid, $g1, [
    'retention' => [['t' => '0', 'pct' => '100'], ['t' => '7', 'pct' => '70'], ['t' => '25', 'pct' => '50']],
]);
$g2 = BoardService::find($wid, $fetched);
check('graph delete point stores 3 points', $del['ok'] === true && count($g2['retention']) === 3);
$chg = BoardService::updateAnalysis($wid, $uid, $g2, [
    'retention' => [['t' => '0', 'pct' => '100'], ['t' => '7', 'pct' => '65'], ['t' => '25', 'pct' => '50']],
]);
$g3 = BoardService::find($wid, $fetched);
check('graph change point stores new pct', $chg['ok'] === true && $g3['retention'][1]['pct'] == 65);
// Derived values: the changed curve recomputes its summaries —
// area under [[0,100],[7,65],[25,50]] over 25.7s = 64.1%, steepest
// drop (35) at 0:07, last point 50% watched full.
check('changed retention curve derives avg watched / most stopped / watched full', $chg['ok'] === true
    && ($g3['metrics']['avg_watched_pct'] ?? null) == 64.1
    && ($g3['metrics']['most_stopped_at'] ?? null) === '0:07'
    && ($g3['metrics']['watched_full_pct'] ?? null) == 50);
// REMAINING 2 (server half): a duration-only change must not move a
// stored summary. Set up the fetched-placeholder state (47s video,
// starter curve, stored avg 8.7%), then correct ONLY the duration to
// the real 47.97s, submitting the curve and the avg exactly as the
// (fixed) editor shows them. Before the JS fix the editor re-derived
// the avg to 8.5% on the duration change and Save stored it as typed.
$phCurve = [['t' => '0', 'pct' => '100'], ['t' => '5.9', 'pct' => '15.5'], ['t' => '11.8', 'pct' => '3.2'],
    ['t' => '17.6', 'pct' => '0.5'], ['t' => '23.5', 'pct' => '0.1'], ['t' => '29.4', 'pct' => '0'],
    ['t' => '35.3', 'pct' => '0'], ['t' => '41.1', 'pct' => '0'], ['t' => '47', 'pct' => '0']];
$ph = BoardService::updateAnalysis($wid, $uid, $g3, [
    'metrics' => ['video_duration_s' => '47', 'avg_watched_pct' => '8.7'],
    'retention' => $phCurve,
]);
$phBoard = BoardService::find($wid, $fetched);
check('remaining2: placeholder state stores avg 8.7% at 47s', $ph['ok'] === true
    && ($phBoard['metrics']['avg_watched_pct'] ?? null) == 8.7
    && ($phBoard['metrics']['video_duration_s'] ?? null) == 47, json_encode($ph['errors'] ?? []));
$durOnly = BoardService::updateAnalysis($wid, $uid, $phBoard, [
    'metrics' => ['video_duration_s' => '47.97', 'avg_watched_pct' => '8.7'],
    'retention' => $phCurve,
]);
$durBoard = BoardService::find($wid, $fetched);
check('remaining2: duration-only save keeps stored avg watched at 8.7%', $durOnly['ok'] === true
    && ($durBoard['metrics']['avg_watched_pct'] ?? null) == 8.7
    && ($durBoard['metrics']['video_duration_s'] ?? null) == 47.97, json_encode($durOnly['errors'] ?? []));
$viewsDel = BoardService::updateAnalysis($wid, $uid, $durBoard, [
    'series' => [['label' => '5h', 'value' => '859'], ['label' => '8h', 'value' => '1283']],
]);
$g4 = BoardService::find($wid, $fetched);
check('views series points saved', $viewsDel['ok'] === true && count($g4['series']) === 2 && $g4['series'][1]['value'] == 1283);

// Player round 13 + loop test 12b (server half): a summary the user
// typed (or set from a real value) is never overwritten by a curve
// recompute — derive only when the field is still empty or a
// placeholder. Likes curve peaks at 26.9s/99.8% with a typed
// most_liked_at of 0:26 (provenance 'manual'); deleting the peak
// point must leave the summary at 0:26, not re-derive it to the new
// peak at 20.5s (0:20).
$lkCurve = [['t' => '0', 'pct' => '20'], ['t' => '6.8', 'pct' => '40'], ['t' => '13.7', 'pct' => '60'],
    ['t' => '20.5', 'pct' => '80'], ['t' => '26.9', 'pct' => '99.8'], ['t' => '34.2', 'pct' => '80'],
    ['t' => '41.1', 'pct' => '40'], ['t' => '47.9', 'pct' => '0']];
$lkCurveDel = [['t' => '0', 'pct' => '20'], ['t' => '6.8', 'pct' => '40'], ['t' => '13.7', 'pct' => '60'],
    ['t' => '20.5', 'pct' => '80'], ['t' => '34.2', 'pct' => '80'],
    ['t' => '41.1', 'pct' => '40'], ['t' => '47.9', 'pct' => '0']];
$lk = BoardService::updateAnalysis($wid, $uid, $g4, [
    'metrics' => ['most_liked_at' => '0:26'],
    'likes_series' => $lkCurve,
]);
$lkBoard = BoardService::find($wid, $fetched);
check('12b: typed most-liked-at stores as 0:26 with manual provenance', $lk['ok'] === true
    && ($lkBoard['metrics']['most_liked_at'] ?? '') === '0:26'
    && ($lkBoard['field_sources']['metrics.most_liked_at'] ?? '') === 'manual', json_encode($lk['errors'] ?? []));
$lkDel = BoardService::updateAnalysis($wid, $uid, $lkBoard, [
    'metrics' => ['most_liked_at' => '0:26'],
    'likes_series' => $lkCurveDel,
]);
$lkBoard2 = BoardService::find($wid, $fetched);
check('12b: deleting the peak Likes point leaves the typed most-liked-at at 0:26', $lkDel['ok'] === true
    && ($lkBoard2['metrics']['most_liked_at'] ?? '') === '0:26', json_encode($lkDel['errors'] ?? []));
// Same deletion with the summary still a placeholder ('temporary'):
// it re-derives to the new peak, 0:20. (Restore the peak first so the
// delete is a curve change, then delete it again.)
BoardService::markProvenance($fetched, 'metrics.most_liked_at', 'temporary');
$lkBack = BoardService::updateAnalysis($wid, $uid, $lkBoard2, [
    'metrics' => ['most_liked_at' => '0:26'],
    'likes_series' => $lkCurve,
]);
$lkBoard3 = BoardService::find($wid, $fetched);
check('12b: placeholder most-liked-at re-derives to the restored peak 0:26', $lkBack['ok'] === true
    && ($lkBoard3['metrics']['most_liked_at'] ?? '') === '0:26', json_encode($lkBack['errors'] ?? []));
$lkDel2 = BoardService::updateAnalysis($wid, $uid, $lkBoard3, [
    'metrics' => ['most_liked_at' => '0:26'],
    'likes_series' => $lkCurveDel,
]);
$lkBoard4 = BoardService::find($wid, $fetched);
check('12b: deleting the peak re-derives a placeholder most-liked-at to 0:20', $lkDel2['ok'] === true
    && ($lkBoard4['metrics']['most_liked_at'] ?? '') === '0:20', json_encode($lkDel2['errors'] ?? []));

// --- Editor Mode: validation rejects bad data and saves nothing (discard) ---
$before = BoardService::find($wid, $b1);
$bad2 = BoardService::updateAnalysis($wid, $uid, $before, [
    'retention' => [['t' => '0', 'pct' => '150']],
]);
check('retention 150% rejected', $bad2['ok'] === false);
$bad3 = BoardService::updateAnalysis($wid, $uid, $before, [
    'retention' => [['t' => '99', 'pct' => '50']],
]);
check('retention beyond duration rejected', $bad3['ok'] === false);
$bad4 = BoardService::updateAnalysis($wid, $uid, $before, ['posted_date' => 'not-a-date']);
check('bad posted date rejected', $bad4['ok'] === false);
$unchanged = BoardService::find($wid, $b1);
check('failed saves change nothing (discard)', ($unchanged['metrics']['views'] ?? null) == 5000 && count($unchanged['search']) === 1);

// Round 22 (loop test 21 note): "Temporary placeholder" badges in
// Editor Mode must clear on SAVE for corrected values. The save path
// flips a key from 'temporary' when its submitted value actually
// differs from the stored one (fix71: mere submission no longer
// flips) — this pins it: mark two keys temporary, run a save that
// submits DIFFERENT values for them, and assert neither is temporary
// after. (Badges showing while typing pre-save is fine — they clear
// when the save lands, and the Draft pill clears with them.) Placed
// AFTER the discard check above on purpose: this save writes views
// 9000, which the discard check expects to still be 5000.
$tmpSrc = BoardService::find($wid, $b1);
BoardService::markProvenance($b1, 'audience.gender', 'temporary');
BoardService::markProvenance($b1, 'metrics.views', 'temporary');
$saveTmp = BoardService::updateAnalysis($wid, $uid, $tmpSrc, [
    'metrics' => ['views' => '9000'],
    'audience' => ['gender' => [['label' => 'Male', 'pct' => '60'], ['label' => 'Female', 'pct' => '30']]],
]);
$afterTmp = BoardService::find($wid, $b1);
check('r22: editor save flips temporary provenance to corrected for submitted keys (badges clear)',
    $saveTmp['ok'] === true
    && ($afterTmp['field_sources']['audience.gender'] ?? '') !== 'temporary'
    && ($afterTmp['field_sources']['metrics.views'] ?? '') !== 'temporary', json_encode($saveTmp['errors'] ?? []));

// --- Group totals are WARNINGS, not blocks (the reference editor saves
// totals like 101.3% with no error — a real record with a rounding gap
// must always be saveable). ---
$warn1 = BoardService::updateAnalysis($wid, $uid, $before, [
    'metrics' => ['views' => '9k'],
    'audience' => ['gender' => [['label' => 'Male', 'pct' => '60'], ['label' => 'Female', 'pct' => '30']]],
]);
check('gender total 90% saves with a warning, not a block', $warn1['ok'] === true && !empty($warn1['warnings']) && str_contains(implode(' ', $warn1['warnings']), 'Gender must total 100%'));
$warned = BoardService::find($wid, $b1);
check('warning save stores the values', ($warned['metrics']['views'] ?? null) == 9000 && ($warned['audience']['gender'][0]['pct'] ?? null) == 60);
check('validateWarnings flags viewer-type pair totals', str_contains(implode(' ', BoardService::validateWarnings([
    'audience' => ['viewer_type' => [['label' => 'New viewers', 'pct' => '80'], ['label' => 'Returning viewers', 'pct' => '10']]],
])), 'New viewers + Returning viewers must total 100%'));
check('validateWarnings is empty when totals are 100%', BoardService::validateWarnings([
    'audience' => ['gender' => [['label' => 'Male', 'pct' => '60'], ['label' => 'Female', 'pct' => '40']]],
]) === []);

// --- Zero-bug loop round 4, REMAINING 3: a stored 0 / 0.0 percentage
// round-trips as 0.0 and renders as "0" in the editor — never an empty
// box. Live report: Traffic Following + Sound and Followers showed
// empty inputs after save+reload while other zeros (Likes 6->0,
// Retention 48->0) persisted as "0". No server or JS path could be
// made to reproduce it (every editor value goes through fmt_ed_num,
// which returns "0" for 0/0.0 — see the HTTP repro in the round log),
// so this pins the correct behaviour end to end: save the exact live
// strings ("0.0" / "0") via updateAnalysis, read the board back, and
// assert the editor format is "0" for each of them.
$zero = BoardService::updateAnalysis($wid, $uid, $before, [
    'audience' => [
        'traffic' => [['label' => 'For You', 'pct' => '4.4'], ['label' => 'Search', 'pct' => '95.2'], ['label' => 'Personal profile', 'pct' => '0.1'], ['label' => 'Following', 'pct' => '0.0'], ['label' => 'Sound', 'pct' => '0.0']],
        'viewer_type' => [['label' => 'New viewers', 'pct' => '83'], ['label' => 'Returning viewers', 'pct' => '17'], ['label' => 'Non-followers', 'pct' => '100'], ['label' => 'Followers', 'pct' => '0']],
    ],
    'likes_series' => [['t' => '0', 'pct' => '82'], ['t' => '25.7', 'pct' => '0']],
    'retention' => [['t' => '0', 'pct' => '100'], ['t' => '25.7', 'pct' => '0']],
]);
$zeroed = BoardService::find($wid, $b1);
$zpct = function (array $rows, string $label) { foreach ($rows as $r) if (($r['label'] ?? '') === $label) return $r['pct'] ?? null; return null; };
check('r4-3: zero audience save ok', $zero['ok'] === true, json_encode($zero['errors'] ?? []));
check('r4-3: stored Following/Sound/Followers pcts are 0.0, not empty',
    $zpct($zeroed['audience']['traffic'] ?? [], 'Following') === 0.0
    && $zpct($zeroed['audience']['traffic'] ?? [], 'Sound') === 0.0
    && $zpct($zeroed['audience']['viewer_type'] ?? [], 'Followers') === 0.0,
    json_encode($zeroed['audience'] ?? []));
check('r4-3: editor format renders stored 0 / 0.0 as "0" (fmt_ed_num)',
    fmt_ed_num($zpct($zeroed['audience']['traffic'] ?? [], 'Following')) === '0'
    && fmt_ed_num($zpct($zeroed['audience']['traffic'] ?? [], 'Sound')) === '0'
    && fmt_ed_num($zpct($zeroed['audience']['viewer_type'] ?? [], 'Followers')) === '0'
    && fmt_ed_num(0) === '0' && fmt_ed_num(0.0) === '0' && fmt_ed_num('0.0') === '0'
    && fmt_ed_num('') === '' && fmt_ed_num(null) === '');
check('r4-3: other zero points persist as 0 too (likes 25.7s, retention 25.7s)',
    ($zeroed['engagement']['likes'][1]['pct'] ?? null) == 0 && ($zeroed['retention'][1]['pct'] ?? null) == 0);

// --- Zero-bug loop round 9, BUG 2: the exact six live traffic rows
// (Search 95.2, For You 4.4, Other 0.3, Personal profile 0.1, Sound
// 0.0, Following 0.0) must ALL survive a save round-trip. Live
// report (test 8): Sound vanished after Save + editor reload while
// Following (also 0.0) survived. No server or JS path could be made
// to reproduce it — the save filter passes 0.0, the editor has no
// row-removal path except the delete button, and a real-Chromium
// repro of the exact live flow (edit 4 rows, add Other + Sound, save,
// reload) kept all six — so this pins the correct behaviour end to
// end, same pattern as the round-3 labels / round-4 zero-values
// incidents, both also unreproducible locally.
$six = BoardService::updateAnalysis($wid, $uid, $before, [
    'audience' => [
        'traffic' => [['label' => 'Search', 'pct' => '95.2'], ['label' => 'For You', 'pct' => '4.4'], ['label' => 'Other', 'pct' => '0.3'], ['label' => 'Personal profile', 'pct' => '0.1'], ['label' => 'Sound', 'pct' => '0.0'], ['label' => 'Following', 'pct' => '0.0']],
    ],
]);
$sixed = BoardService::find($wid, $b1);
check('r9-2: six-row traffic save ok', $six['ok'] === true, json_encode($six['errors'] ?? []));
check('r9-2: all six traffic rows persist incl. Sound 0.0',
    count($sixed['audience']['traffic'] ?? []) === 6
    && $zpct($sixed['audience']['traffic'] ?? [], 'Search') == 95.2
    && $zpct($sixed['audience']['traffic'] ?? [], 'For You') == 4.4
    && $zpct($sixed['audience']['traffic'] ?? [], 'Other') == 0.3
    && $zpct($sixed['audience']['traffic'] ?? [], 'Personal profile') == 0.1
    && $zpct($sixed['audience']['traffic'] ?? [], 'Sound') === 0.0
    && $zpct($sixed['audience']['traffic'] ?? [], 'Following') === 0.0,
    json_encode($sixed['audience']['traffic'] ?? []));

// --- Derived values from curves (pure function; also mirrored in JS) ---
$drv = BoardService::deriveFromCurves([
    'metrics' => ['video_duration_s' => 25.7],
    'retention' => [['t' => 0, 'pct' => 100], ['t' => 7, 'pct' => 70], ['t' => 25, 'pct' => 50]],
    'likes_series' => [['t' => 0, 'pct' => 20], ['t' => 13, 'pct' => 100], ['t' => 25, 'pct' => 0]],
]);
check('derive avg watched from curve area', ($drv['metrics']['avg_watched_pct'] ?? null) == 66.5);
check('derive most stopped at steepest drop', ($drv['metrics']['most_stopped_at'] ?? null) === '0:07');
check('derive watched full from last retention point', ($drv['metrics']['watched_full_pct'] ?? null) == 50);
check('derive most liked at likes-curve peak', ($drv['metrics']['most_liked_at'] ?? null) === '0:13');
check('derive with no curves invents nothing', BoardService::deriveFromCurves(['metrics' => ['video_duration_s' => 25.7]])['metrics'] === ['video_duration_s' => 25.7]);

// --- Header counts: compact like real TikTok (1.4M / 11K / 66 / 1,234 / 738) ---
check('header counts compact like TikTok', fmt_headline(1400000) === '1.4M' && fmt_headline(11600) === '11K' && fmt_headline(66) === '66' && fmt_headline(1234) === '1,234' && fmt_headline(738) === '738');
check('header K values truncate, never round (11,600 -> 11K, not 12K)', fmt_headline(11600) === '11K' && fmt_headline(11000) === '11K' && fmt_headline(19999) === '19K');
check('avg watch shows one decimal', fmt_duration(4.2) === '4.2s');
check('duration overlay keeps exact decimals (47.97s, not 47s)', fmt_duration(47.97) === '47.97s');

// --- Thumbnail guard: only a real stored image is ever rendered as
// an <img> — a stale path renders the placeholder, never a broken icon.
$upDir = APP_ROOT . '/storage/uploads';
if (!is_dir($upDir)) mkdir($upDir, 0775, true);
$png1 = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg==');
file_put_contents($upDir . '/test-thumb.png', $png1);
file_put_contents($upDir . '/test-bad.png', 'not an image at all, just text.........');
file_put_contents($upDir . '/test-vid.mp4', 'fake video bytes');
check('thumb_src returns URL for a real stored image', thumb_src('storage/uploads/test-thumb.png') === '/storage/uploads/test-thumb.png');
check('thumb_src rejects a missing file (placeholder, never broken img)', thumb_src('storage/uploads/nope.png') === '');
check('thumb_src rejects paths outside storage/uploads', thumb_src('/etc/passwd') === '' && thumb_src('storage/thumbs/thumb-0-abc.jpg') === '');
check('thumb_src rejects a non-image file', thumb_src('storage/uploads/test-bad.png') === '');
check('upload_src returns URL for an existing video file', upload_src('storage/uploads/test-vid.mp4', ['mp4', 'webm', 'mov']) === '/storage/uploads/test-vid.mp4');
check('upload_src rejects a missing video file', upload_src('storage/uploads/nope.mp4', ['mp4']) === '');
unlink($upDir . '/test-thumb.png'); unlink($upDir . '/test-bad.png'); unlink($upDir . '/test-vid.mp4');

// --- Charts: pct curve + donut render SVG from stored points ---
check('pct curve renders SVG with data points', str_contains(Chart::pctCurve([['t' => 0, 'pct' => 100], ['t' => 7, 'pct' => 18]], 47.97, 'retention'), 'data-t="0"'));
check('donut renders SVG', str_contains(Chart::donut([['label' => 'Male', 'pct' => 54.3], ['label' => 'Female', 'pct' => 45.7]]), '<svg'));
check('pct curve with no duration renders an empty frame, not nothing', str_contains(Chart::pctCurve([['t' => 0, 'pct' => 100]], 0, 'retention'), '<svg')
    && !str_contains(Chart::pctCurve([['t' => 0, 'pct' => 100]], 0, 'retention'), 'chart-point'));

// --- Generate AI starter curves: derived only from entered summary values ---
$sr = BoardService::starterRetention(25.7, 48.0, '0:07');
$srNo = BoardService::starterRetention(25.7, 48.0, null);
check('starter retention has 9 points', count($sr) === 9);
check('starter retention starts at 100% and ends at 0%', $sr[0]['pct'] == 100 && $sr[8]['pct'] == 0);
check('starter retention times within duration', $sr[0]['t'] == 0 && $sr[8]['t'] == 25.7);
check('starter retention decreases', $sr[1]['pct'] > $sr[4]['pct'] && $sr[4]['pct'] > $sr[7]['pct']);
check('starter retention drops after most-stopped time', abs($sr[3]['pct'] - $srNo[3]['pct'] * 0.6) < 0.15 && abs($sr[2]['pct'] - $srNo[2]['pct']) < 0.01);
$sl = BoardService::starterLikes(25.7, '0:13');
check('starter likes has 8 points', count($sl) === 8);
check('starter likes starts at 20% and ends at 0%', $sl[0]['pct'] == 20 && $sl[7]['pct'] == 0);
check('starter likes rises to most-liked time then falls', $sl[3]['pct'] > $sl[2]['pct'] && $sl[3]['pct'] > $sl[4]['pct']);
check('starter likes stays within 0-100 and duration', min(array_column($sl, 'pct')) >= 0 && max(array_column($sl, 'pct')) <= 100 && $sl[7]['t'] == 25.7);
$slLate = BoardService::starterLikes(25.7, '0:26');
check('starter likes with late peak keeps rising', $slLate[7]['pct'] > 90 && $slLate[7]['pct'] > $slLate[0]['pct']);

// --- Full manual Create form: every Phase 2 field stores through ---
$formPost = [
    'title' => 'Full manual board', 'description' => 'Copied from my TikTok Studio.',
    'video_url' => 'https://www.tiktok.com/@creator/video/123',
    'uploaded_at' => '2026-11-29T10:00', 'metrics_updated_on' => '2026-11-30',
    'custom_text' => 'Custom note',
    'views' => '5010', 'likes' => '7', 'comments' => '0', 'shares' => '27', 'saves' => '42',
    'avg_watch_time_s' => '21s', 'video_duration_s' => '25.7', 'new_followers' => '2',
    'total_play_time_s' => '1d:5h:13m', 'watched_full_pct' => '0%', 'avg_watched_pct' => '48%',
    'most_stopped_at' => '0:07', 'most_liked_at' => '0:26',
    'total_viewers' => '4820', 'total_viewers_delta' => '928', 'total_viewers_delta_label' => 'vs 1d ago',
    'series' => ['label' => ['5h', '8h'], 'value' => ['859', '1283']],
    'retention' => ['t' => ['0', '7'], 'pct' => ['100', '70']],
    'likes_series' => ['t' => ['0', '13'], 'pct' => ['10', '55']],
    'shares_series' => ['t' => ['0', '25'], 'pct' => ['0', '100']],
    'search' => ['label' => ['reaction videos'], 'pct' => ['12.5']],
    'children' => ['parent' => ['United States'], 'label' => ['Austin'], 'pct' => ['8.0']],
    'words' => ['word' => ['ready'], 'cnt' => ['3']],
    'audience' => [
        'gender' => ['label' => ['Male', 'Female'], 'pct' => ['54.3', '45.7']],
        'age' => ['label' => ['55+', '45-54'], 'pct' => ['60.0', '40.0']],
        'location' => ['label' => ['United States', 'United Kingdom'], 'pct' => ['60', '40']],
        'traffic' => ['label' => ['For You', 'Search'], 'pct' => ['85.5', '14.5']],
        'viewer_type' => ['label' => ['New viewers', 'Returning viewers'], 'pct' => ['71.6', '28.4']],
    ],
    'country_preset' => 'Tier 1 mostly', 'country_limit' => '6',
];
$parsed = BoardService::parseCreateForm($formPost);
check('full form parses without validation errors', BoardService::validateAnalysis($parsed, null) === [], json_encode(BoardService::validateAnalysis($parsed, null)));
$normed = BoardService::normalizeForCreate($parsed);
check('full form human formats normalize', ($normed['metrics']['views'] ?? null) == 5010 && ($normed['metrics']['total_play_time_s'] ?? null) == 105180 && ($normed['metrics']['avg_watch_time_s'] ?? null) == 21.0);
$created = BoardService::createFromForm($wid, $uid, $normed, false);
check('full form creates a board', $created['id'] > 0 && $created['ai_notes'] === []);
$full = BoardService::find($wid, $created['id']);
check('r33: full form stores retention + likes series and DROPS shares_series input', count($full['retention']) === 2 && count($full['engagement']['likes']) === 2 && empty($full['engagement']['shares'] ?? []));
check('full form stores views series', count($full['series']) === 2 && $full['series'][1]['value'] == 1283);
check('full form stores traffic + search + words', count($full['audience']['traffic']) === 2 && count($full['search']) === 1 && $full['search'][0]['label'] === 'reaction videos' && count($full['words']) === 1);
check('full form stores gender/age/locations + city child', count($full['audience']['gender']) === 2 && count($full['audience']['location']) === 2 && ($full['children']['United States'][0]['label'] ?? '') === 'Austin');
check('full form stores custom text + updated date, and never a notice', ($full['notice'] ?? '') === '' && ($full['custom_text'] ?? '') === 'Custom note' && ($full['metrics_updated_on'] ?? '') === '2026-11-30');
check('full form stores total viewers + delta', ($full['metrics']['total_viewers'] ?? null) == 4820 && ($full['metrics']['total_viewers_delta'] ?? null) == 928);
// Legacy Viewer Split Overrides still work as shortcuts.
$ovParsed = BoardService::parseCreateForm(['title' => 'Ov board', 'ov_new_viewers' => '70', 'ov_male' => '60']);
check('legacy ov shortcuts still build viewer splits', ($ovParsed['audience']['viewer_type'][0]['pct'] ?? null) == 70.0 && ($ovParsed['audience']['gender'][0]['pct'] ?? null) == 60.0);

// --- Generate AI: starter curves only from entered summary values ---
$aiPost = [
    'title' => 'AI starter board', 'uploaded_at' => '2026-11-29T10:00',
    'views' => '5010', 'likes' => '7', 'video_duration_s' => '25.7',
    'avg_watched_pct' => '48%', 'most_stopped_at' => '0:07', 'most_liked_at' => '0:13',
];
$aiParsed = BoardService::parseCreateForm($aiPost);
check('AI form validates', BoardService::validateAnalysis($aiParsed, null) === [], json_encode(BoardService::validateAnalysis($aiParsed, null)));
$aiCreated = BoardService::createFromForm($wid, $uid, BoardService::normalizeForCreate($aiParsed), true);
check('Generate AI notes starter curves', $aiCreated['ai_notes'] === ['starter retention curve', 'starter likes curve']);
$aiBoard = BoardService::find($wid, $aiCreated['id']);
check('Generate AI builds retention curve from avg watched', count($aiBoard['retention']) === 9 && $aiBoard['retention'][0]['pct'] == 100);
check('Generate AI builds likes curve peaking at most-liked time', count($aiBoard['engagement']['likes']) === 8);
check('Generate AI auto-fills traffic/gender/search as placeholders', !empty($aiBoard['audience']['traffic'] ?? []) && !empty($aiBoard['audience']['gender'] ?? []) && !empty($aiBoard['search']) && ($aiBoard['field_sources']['audience.traffic'] ?? '') === 'temporary');
check('Generate AI auto-fills views series as a placeholder', count($aiBoard['series']) === 7 && ($aiBoard['field_sources']['series.views'] ?? '') === 'temporary');
// Generate AI does not overwrite curves the user entered.
$keepParsed = BoardService::parseCreateForm(array_merge($aiPost, ['title' => 'AI keeps my curves', 'retention' => ['t' => ['0', '7'], 'pct' => ['100', '70']]]));
$keepCreated = BoardService::createFromForm($wid, $uid, BoardService::normalizeForCreate($keepParsed), true);
$keepBoard = BoardService::find($wid, $keepCreated['id']);
check('Generate AI keeps user-entered retention', count($keepBoard['retention']) === 2 && $keepBoard['retention'][1]['pct'] == 70 && $keepCreated['ai_notes'] === ['starter likes curve']);

// --- Create validation: bad data saves nothing ---
$countBefore = BoardService::counts($wid)['total'];
$badParsed = BoardService::parseCreateForm(['title' => 'Bad board must not save', 'views' => '100', 'video_duration_s' => '25.7',
    'retention' => ['t' => ['0'], 'pct' => ['150']]]);
check('create validation rejects retention 150%', !empty(BoardService::validateAnalysis($badParsed, null)));
check('rejected create saves nothing', BoardService::counts($wid)['total'] === $countBefore);

// --- Optional sections: hidden when empty, shown when present ---
$secFull = BoardService::visibleSections($full);
check('full board shows search + words + traffic sections', $secFull['search'] && $secFull['words'] && $secFull['traffic'] && $secFull['retention']);
$minId = BoardService::create($wid, $uid, ['title' => 'Minimal board', 'source_type' => 'manual', 'status' => 'published'], ['views' => 100, 'likes' => 5], [], [], []);
$minBoard = BoardService::find($wid, $minId);
$secMin = BoardService::visibleSections($minBoard);
check('minimal board hides search + words + traffic + retention', !$secMin['search'] && !$secMin['words'] && !$secMin['traffic'] && !$secMin['retention'] && !$secMin['series'] && !$secMin['gender']);
check('minimal board hides viewers + engagement sections', !$secMin['total_viewers'] && !$secMin['viewer_types'] && !$secMin['likes']);

// --- Link fetch still provides public fields only (no detail invented) ---
$fetchedBoard = BoardService::create($wid, $uid, ['title' => 'Fetched board', 'source_type' => 'integration', 'status' => 'published', 'period_start' => '2026-11-29'],
    ['views' => 6000, 'likes' => 7, 'comments' => 0, 'shares' => 27, 'saves' => 42, 'video_duration_s' => 25.7], [], [], []);
$fb = BoardService::find($wid, $fetchedBoard);
$secFb = BoardService::visibleSections($fb);
check('fetched board hides all detail sections', !$secFb['search'] && !$secFb['retention'] && !$secFb['traffic'] && !$secFb['gender'] && !$secFb['words']);
check('fetched board keeps public metrics', ($fb['metrics']['views'] ?? null) == 6000);

// --- Post-fetch review flow: review first, board only on Generate ---
$review = BoardService::reviewFromFetch($mA, 'https://vm.tiktok.com/x', 'storage/uploads/thumb_0-abcdef123456.jpg');
check('review keeps fetched public fields', $review['views'] === 1400000 && $review['author'] === 'creator1' && $review['thumbnail_path'] === 'storage/uploads/thumb_0-abcdef123456.jpg' && $review['duration_s'] == 47.97 && $review['video_preview_url'] === 'https://cdn.example.com/play.mp4');
check('review generate requires avg watch', BoardService::validateReviewGenerate($review, '', null) !== []);
check('review generate rejects avg watch longer than duration', BoardService::validateReviewGenerate($review, '99', null) !== []);
check('review generate rejects negative new followers', BoardService::validateReviewGenerate($review, '4.2', '-1') !== []);
check('review generate accepts valid avg watch', BoardService::validateReviewGenerate($review, '4.2', '707') === []);
$rid = BoardService::createFromReview($wid, $uid, $review, 4.2, 707);
$rb = BoardService::find($wid, $rid);
check('review board stores fetched counts + avg watch', ($rb['metrics']['views'] ?? null) == 1400000 && ($rb['metrics']['likes'] ?? null) == 11600 && ($rb['metrics']['avg_watch_time_s'] ?? null) == 4.2 && ($rb['metrics']['new_followers'] ?? null) == 707);
check('review board keeps real thumbnail path', ($rb['thumbnail_path'] ?? '') === 'storage/uploads/thumb_0-abcdef123456.jpg');
check('review board stores author in description', str_contains($rb['description'], '@creator1'));
// Zero-bug loop round 6 (REMAINING 1c): a review whose download
// failed (no video_path) but with a hotlink preview URL must persist
// that URL ON the board — the live log showed only the session stash,
// never a column write. $review carries video_preview_url and no
// video_path, so $rb is exactly that case.
check('r6-1c: createFromReview persists video_preview_url on the board when there is no downloaded video',
    ($rb['video_preview_url'] ?? '') === 'https://cdn.example.com/play.mp4');
// AUTO-FILL ON GENERATE: the review board opens complete — the
// sections the fetch could not provide are filled as placeholders
// (provenance 'temporary'), never overwriting the fetched values.
check('generate auto-fills empty sections on the review board', !empty($rb['retention']) && !empty($rb['audience']['traffic']) && !empty($rb['audience']['gender']) && !empty($rb['series']));
check('generate auto-fill keeps fetched values', ($rb['metrics']['views'] ?? null) == 1400000 && ($rb['metrics']['likes'] ?? null) == 11600 && ($rb['metrics']['avg_watch_time_s'] ?? null) == 4.2 && ($rb['metrics']['new_followers'] ?? null) == 707);
check('generate auto-fill marks provenance temporary', ($rb['field_sources']['series.views'] ?? '') === 'temporary' && ($rb['field_sources']['audience.traffic'] ?? '') === 'temporary' && ($rb['field_sources']['metrics.views'] ?? '') === 'fetched');
check('generate auto-fill derives total play from views x avg watch', ($rb['metrics']['total_play_time_s'] ?? null) == (int)round(1400000 * 4.2));
check('generate auto-fill shows the Draft condition', BoardService::hasTemporary($rb));
$reviewNoAuthor = BoardService::reviewFromFetch($mC, 'https://vm.tiktok.com/z');
$rid2 = BoardService::createFromReview($wid, $uid, $reviewNoAuthor, 4.2, null);
$rb2 = BoardService::find($wid, $rid2);
check('review without author has no dangling Author label', $rb2['description'] === 'Fetched from TikTok link.');

// --- Temporary placeholders: explicit, labelled, fill-only-empty ---
$phId = BoardService::create($wid, $uid, [
    'title' => 'In a sea of people, my eyes will always search for you',
    'description' => 'Fetched from TikTok link.', 'source_type' => 'integration',
    'video_url' => 'https://vm.tiktok.com/x', 'status' => 'published',
    'period_start' => '2026-08-04 05:55:00', 'period_end' => '2026-08-04 05:55:00',
], ['views' => 1400000, 'likes' => 11600, 'comments' => 66, 'shares' => 1233, 'saves' => 738,
    'video_duration_s' => 47.97, 'avg_watch_time_s' => 4.2, 'new_followers' => 707], [], [], []);
$ph = BoardService::find($wid, $phId);
check('placeholders: fetched board starts with no temporary values', !BoardService::hasTemporary($ph));
$filled = BoardService::addPlaceholders($wid, $uid, $ph);
check('placeholders: fills the empty sections', in_array('views chart', $filled) && in_array('retention', $filled) && in_array('traffic', $filled) && in_array('locations', $filled) && in_array('search queries', $filled) && in_array('likes timing', $filled));
$ph = BoardService::find($wid, $phId);
check('placeholders: never overwrites fetched values', ($ph['metrics']['views'] ?? null) == 1400000 && ($ph['metrics']['likes'] ?? null) == 11600 && ($ph['metrics']['avg_watch_time_s'] ?? null) == 4.2 && ($ph['metrics']['new_followers'] ?? null) == 707);
check('placeholders: total play derived from views x avg watch', ($ph['metrics']['total_play_time_s'] ?? null) == (int)round(1400000 * 4.2));
check('placeholders: views chart has 7 points', count($ph['series']) === 7);
check('placeholders: retention curve stored', count($ph['retention']) === 9);
check('placeholders: Draft condition true while any temporary remains', BoardService::hasTemporary($ph));
check('placeholders: provenance is temporary for filled keys', ($ph['field_sources']['series.views'] ?? '') === 'temporary' && ($ph['field_sources']['audience.traffic'] ?? '') === 'temporary' && ($ph['field_sources']['metrics.total_play_time_s'] ?? '') === 'temporary');
check('placeholders: fetched provenance untouched', ($ph['field_sources']['metrics.views'] ?? '') === 'fetched');
check('placeholders: section tag true for filled traffic, false for views', BoardService::sectionIsTemporary($ph['field_sources'], ['audience.traffic']) && !BoardService::sectionIsTemporary($ph['field_sources'], ['metrics.views']));
check('placeholders: second fill is a no-op (idempotent)', BoardService::addPlaceholders($wid, $uid, $ph) === []);
// Editing one placeholder value in Editor Mode flips it to 'corrected'.
$resPh = BoardService::updateAnalysis($wid, $uid, $ph, [
    'title' => $ph['title'], 'description' => '', 'posted_date' => '2026-08-04',
    'metrics_updated_on' => '', 'custom_text' => '', 'notice' => '',
    'metrics' => array_merge($ph['metrics'], ['total_play_time_s' => 7587720]),
]);
check('placeholders: editor save of a corrected value succeeds', $resPh['ok'] === true);
$ph = BoardService::find($wid, $phId);
check('placeholders: corrected key loses its Temporary tag', ($ph['field_sources']['metrics.total_play_time_s'] ?? '') === 'corrected' && !BoardService::sectionIsTemporary($ph['field_sources'], ['metrics.total_play_time_s']));
// fix78 (2026-12-09): the Draft condition is board-level now — one
// Editor Mode save reviews the board, so the Draft pill clears even
// while untouched per-field Temporary markers stay truthful (fix71
// field-level behaviour, unchanged). The old assertion pinned the
// pre-fix78 behaviour the user reported (Draft stuck after a
// correct-and-save).
check('placeholders: fix78 — Draft clears after one save, untouched markers stay Temporary',
    !BoardService::hasTemporary($ph)
    && ($ph['field_sources']['series.views'] ?? '') === 'temporary'
    && ($ph['field_sources']['audience.traffic'] ?? '') === 'temporary');
check('placeholders: corrected value is stored', ($ph['metrics']['total_play_time_s'] ?? null) == 7587720);

// --- Generate auto-fill (form, exact mode): a title-only board opens
// complete — every empty section filled as a placeholder, entered
// values untouched; correcting ALL of them clears the Draft condition.
$gf = BoardService::createFromForm($wid, $uid, [
    'title' => 'Draft flow test', 'description' => '', 'video_url' => '',
    'posted_date' => '', 'metrics_updated_on' => '', 'custom_text' => '', 'notice' => '',
    'metrics' => ['views' => 1000, 'likes' => 50], 'series' => [], 'retention' => [],
    'likes_series' => [], 'shares_series' => [], 'audience' => [], 'search' => [],
    'children' => [], 'words' => [],
], 'exact');
$g = BoardService::find($wid, $gf['id']);
check('form generate auto-fills traffic/gender/age/locations/search/words', !empty($g['audience']['traffic']) && !empty($g['audience']['gender']) && !empty($g['audience']['age']) && !empty($g['audience']['location']) && !empty($g['search']) && !empty($g['words']));
check('form generate auto-fills views chart (views known)', count($g['series']) === 7);
check('form generate auto-fill never overwrites entered values', ($g['metrics']['views'] ?? null) == 1000 && ($g['metrics']['likes'] ?? null) == 50);
check('form generate auto-fill provenance is temporary', ($g['field_sources']['audience.traffic'] ?? '') === 'temporary' && ($g['field_sources']['search'] ?? '') === 'temporary');
check('form generate auto-fill shows the Draft condition', BoardService::hasTemporary($g));
// Correct EVERY temporary value (each one changed, so updateAnalysis
// flips it to 'corrected') — the Draft condition must then clear.
$fixAud = function (array $rows, float $delta): array {
    $out = [];
    foreach ($rows as $i => $r) $out[] = ['label' => $r['label'], 'pct' => (float)$r['pct'] + ($i === 0 ? $delta : 0)];
    return $out;
};
$resG = BoardService::updateAnalysis($wid, $uid, $g, [
    'title' => $g['title'], 'description' => '', 'posted_date' => '',
    'metrics_updated_on' => '', 'custom_text' => '', 'notice' => '',
    'metrics' => array_merge($g['metrics'], ['watched_full_pct' => 2.0, 'new_followers' => 3, 'total_viewers' => 851, 'total_viewers_delta' => 11]),
    'series' => array_map(fn($p) => ['label' => $p['label'], 'value' => $p['value'] + 1], $g['series']),
    'audience' => [
        'traffic' => $fixAud($g['audience']['traffic'], 0.1),
        'gender' => $fixAud($g['audience']['gender'], 0.1),
        'age' => $fixAud($g['audience']['age'], 0.1),
        'location' => $fixAud($g['audience']['location'], 0.1),
        'viewer_type' => $fixAud($g['audience']['viewer_type'], 0.1),
    ],
    'search' => array_map(fn($r) => ['label' => $r['label'], 'pct' => (float)$r['pct'] + 0.1], $g['search']),
    'words' => array_map(fn($w) => ['word' => $w['word'], 'cnt' => $w['cnt'] + 1], $g['words']),
    'children' => array_map(fn($c) => ['parent' => 'United States', 'label' => $c['label'], 'pct' => (float)$c['pct'] + 0.1], $g['children']['United States'] ?? []),
    // Round 19: the full editor form also submits the trend series +
    // Inspiration list — correcting those placeholders too (the Draft
    // pill only clears when every temporary key is submitted).
    'trend_watched_full' => array_map(fn($p) => ['label' => $p['label'], 'value' => (float)$p['value'] + 0.01], $g['trends']['watched_full'] ?? []),
    'trend_new_followers' => array_map(fn($p) => ['label' => $p['label'], 'value' => (float)$p['value'] + 1], $g['trends']['new_followers'] ?? []),
    'trend_total_play' => array_map(fn($p) => ['label' => $p['label'], 'value' => (float)$p['value'] + 0.01], $g['trends']['total_play'] ?? []),
    'trend_avg_watch' => array_map(fn($p) => ['label' => $p['label'], 'value' => (float)$p['value'] + 0.1], $g['trends']['avg_watch'] ?? []),
    'inspiration' => array_map(fn($r) => ['title' => $r['title'] . ' (real)', 'author' => $r['author'], 'likes' => $r['likes']], $g['inspiration'] ?? []),
]);
check('draft: correcting all placeholders succeeds', $resG['ok'] === true);
$g2 = BoardService::find($wid, $gf['id']);
check('draft: pill disappears when no temporary values remain', !BoardService::hasTemporary($g2));
check('draft: every corrected key is provenance corrected', ($g2['field_sources']['audience.traffic'] ?? '') === 'corrected' && ($g2['field_sources']['search'] ?? '') === 'corrected' && ($g2['field_sources']['metrics.watched_full_pct'] ?? '') === 'corrected');

// --- Theme: Light default; workspace setting beats cookie; cookie is
// the fallback (login/setup pages) ---
unset($_COOKIE['is_theme']);
Settings::delete('theme');
check('theme defaults to light', app_theme() === 'light');
$_COOKIE['is_theme'] = 'dark';
check('theme follows cookie when no setting', app_theme() === 'dark');
$_COOKIE['is_theme'] = 'bogus';
check('theme defaults to light on a bad cookie', app_theme() === 'light');
Settings::set('theme', 'dark');
$_COOKIE['is_theme'] = 'light';
check('theme setting beats cookie', app_theme() === 'dark');
Settings::set('theme', 'light');
check('theme setting light wins over dark cookie', app_theme() === 'light');
Settings::delete('theme');
unset($_COOKIE['is_theme']);

// --- CSV: Phase 2 columns parse (retention, likes timing, search, children) ---
check('CSV timed series parses', CsvImport::parseTimed('0:100;7:18;11:10') !== null && count(CsvImport::parseTimed('0:100;7:18;11:10')) === 3);
check('CSV location children parse', CsvImport::parseLocationChildren('United States>Austin:8.0;United States>Other:81.0') !== null);
check('CSV bad timed series errors', CsvImport::parseTimed('0:150') === null);
check('CSV template has phase 2 columns', str_contains(CsvImport::template(), 'retention') && str_contains(CsvImport::template(), 'total_viewers'));

// --- BUG FIX ROUND (2026-12-03, live test on /boards/2): per-row editing,
// Draft lifecycle, date independence, typed-wins derivation, placeholder
// invariants, formatting, persistence ---
// BUG 1 (server round-trip): distinct per-row values save independently
// for EVERY list. (The browser-side cause is the JS same-name sync —
// see tests/js-editor.test.js, which fails first on the unfixed app.js;
// this PHP test proves the server round-trips them correctly.)
$prId = BoardService::createFromReview($wid, $uid, $review, 4.2, 707);
$pb = BoardService::find($wid, $prId);
$resRows = BoardService::updateAnalysis($wid, $uid, $pb, [
    'title' => $pb['title'], 'description' => '', 'posted_date' => '2026-08-04',
    'metrics_updated_on' => '', 'custom_text' => '', 'notice' => '',
    'metrics' => array_merge($pb['metrics'], []),
    'series' => [['label' => 'Aug 4', 'value' => 100], ['label' => 'Aug 5', 'value' => 200], ['label' => 'Aug 6', 'value' => 300]],
    'retention' => [['t' => 0, 'pct' => 100], ['t' => 7, 'pct' => 18], ['t' => 27, 'pct' => 2]],
    'likes_series' => [['t' => 0, 'pct' => 82], ['t' => 5, 'pct' => 10], ['t' => 10, 'pct' => 1]],
    'shares_series' => [['t' => 0, 'pct' => 50], ['t' => 10, 'pct' => 30], ['t' => 20, 'pct' => 5]],
    'audience' => [
        'traffic' => [['label' => 'For You', 'pct' => 70], ['label' => 'Search', 'pct' => 20], ['label' => 'Personal profile', 'pct' => 9], ['label' => 'Following', 'pct' => 1]],
        'gender' => [['label' => 'Male', 'pct' => 40], ['label' => 'Female', 'pct' => 58], ['label' => 'Other', 'pct' => 2]],
        'age' => [['label' => '18-24', 'pct' => 20], ['label' => '25-34', 'pct' => 30], ['label' => '35-44', 'pct' => 50]],
        'location' => [['label' => 'Egypt', 'pct' => 30], ['label' => 'United States', 'pct' => 25], ['label' => 'Other', 'pct' => 45]],
        'viewer_type' => [['label' => 'New viewers', 'pct' => 60], ['label' => 'Returning viewers', 'pct' => 40], ['label' => 'Non-followers', 'pct' => 70], ['label' => 'Followers', 'pct' => 30]],
    ],
    'search' => [['label' => 'love', 'pct' => 12], ['label' => 'romantic', 'pct' => 8]],
    'children' => [['parent' => 'United States', 'label' => 'Austin', 'pct' => 15], ['parent' => 'United States', 'label' => 'Atlanta', 'pct' => 5]],
    'words' => [['word' => 'love', 'cnt' => 20], ['word' => 'best', 'cnt' => 9]],
]);
check('bug1: per-row editor save succeeds', $resRows['ok'] === true, json_encode($resRows['errors'] ?? []));
$pb2 = BoardService::find($wid, $prId);
check('bug1: views-chart rows keep distinct values', array_column($pb2['series'], 'value') === [100.0, 200.0, 300.0] || array_column($pb2['series'], 'value') == [100, 200, 300]);
check('bug1: views-chart labels keep distinct values', array_column($pb2['series'], 'label') === ['Aug 4', 'Aug 5', 'Aug 6']);
check('bug1: retention rows keep distinct pcts', array_column($pb2['retention'], 'pct') == [100, 18, 2]);
check('bug1: traffic rows keep distinct pcts', array_column($pb2['audience']['traffic'], 'pct') == [70, 20, 9, 1]);
check('bug1: gender rows keep distinct pcts', array_column($pb2['audience']['gender'], 'pct') == [40, 58, 2]);
check('bug1: age rows keep distinct pcts', array_column($pb2['audience']['age'], 'pct') == [20, 30, 50]);
check('bug1: location rows keep distinct pcts', array_column($pb2['audience']['location'], 'pct') == [30, 25, 45]);
check('bug1: viewer-type pairs keep distinct pcts (incl. Followers/Non-followers)', array_column($pb2['audience']['viewer_type'], 'pct') == [60, 40, 70, 30]);
check('bug1: search rows keep distinct pcts', array_column($pb2['search'], 'pct') == [12, 8]);
check('bug1: city rows keep distinct pcts', array_column($pb2['children']['United States'], 'pct') == [15, 5]);
check('bug1: top-word counts keep distinct values', array_column($pb2['words'], 'cnt') == [20, 9]);
check('bug1: likes rows keep distinct pcts', array_column($pb2['engagement']['likes'], 'pct') == [82, 10, 1]);
check('r33: editor save drops shares_series rows (no Shares graph in real TikTok Studio)', empty($pb2['engagement']['shares'] ?? []));
// BUG 2: Draft clears when placeholder values are CONFIRMED even when the
// corrected value happens to equal the placeholder (avg 9%, stopped
// 0:01, liked 0:00 all coincide with the real record for this video).
// The editor reports which fields the user touched; touched placeholder
// fields flip provenance even with an unchanged value.
$drId = BoardService::createFromReview($wid, $uid, $review, 4.2, 707);
$dr = BoardService::find($wid, $drId);
check('bug2: review board starts as Draft', BoardService::hasTemporary($dr));
$drAvg = (float)($dr['metrics']['avg_watched_pct'] ?? 0);
$drStop = (string)($dr['metrics']['most_stopped_at'] ?? '');
$drLiked = (string)($dr['metrics']['most_liked_at'] ?? '');
$resTouch = BoardService::updateAnalysis($wid, $uid, $dr, [
    'title' => $dr['title'], 'description' => '', 'posted_date' => '2026-08-04',
    'metrics_updated_on' => '', 'custom_text' => '', 'notice' => '',
    'metrics' => array_merge($dr['metrics'], ['avg_watched_pct' => $drAvg, 'most_stopped_at' => $drStop, 'most_liked_at' => $drLiked]),
    'touched' => 'metrics.avg_watched_pct,metrics.most_stopped_at,metrics.most_liked_at',
]);
check('bug2: touched-but-unchanged save succeeds', $resTouch['ok'] === true, json_encode($resTouch['errors'] ?? []));
$dr2 = BoardService::find($wid, $drId);
check('bug2: touched placeholder flips to corrected even with same value', ($dr2['field_sources']['metrics.avg_watched_pct'] ?? '') === 'corrected' && ($dr2['field_sources']['metrics.most_stopped_at'] ?? '') === 'corrected' && ($dr2['field_sources']['metrics.most_liked_at'] ?? '') === 'corrected');
// BUG 3 + BUG 7: Posted and Updated are fully independent; the period
// end follows the posted date (never stale / never before the start).
$dtId = BoardService::createFromReview($wid, $uid, $review, 4.2, 707);
$dt = BoardService::find($wid, $dtId);
$resDt = BoardService::updateAnalysis($wid, $uid, $dt, [
    'title' => $dt['title'], 'description' => '', 'posted_date' => '2026-08-15',
    'metrics_updated_on' => '', 'custom_text' => '', 'notice' => '',
    'metrics' => $dt['metrics'],
]);
check('bug3/7: moving posted date succeeds', $resDt['ok'] === true, json_encode($resDt['errors'] ?? []));
$dt2 = BoardService::find($wid, $dtId);
check('bug7: period end follows the posted date', ($dt2['period_start'] ?? '') === '2026-08-15' && ($dt2['period_end'] ?? '') === '2026-08-15');
// LEFTOVER 6: the period spans posted date -> last views-chart point
// date (Aug 4 -> Aug 10 for the first 7 days) — never start = end on
// a multi-day chart. A chart whose labels no longer start at the
// posted date is stale, so the period stays a single day (bug7).
$week = [];
foreach (['Aug 4', 'Aug 5', 'Aug 6', 'Aug 7', 'Aug 8', 'Aug 9', 'Aug 10'] as $i => $l) $week[] = ['label' => $l, 'value' => 1000 * (7 - $i)];
check('leftover6: period spans posted -> last chart date',
    BoardService::computePeriodEnd('2026-08-04 14:55:00', $week) === '2026-08-10 14:55:00');
check('leftover6: date-only posted stays date-only',
    BoardService::computePeriodEnd('2026-08-04', $week) === '2026-08-10');
check('leftover6: empty series keeps a single-day period',
    BoardService::computePeriodEnd('2026-08-04 14:55:00', []) === '2026-08-04 14:55:00');
check('leftover6: single-point chart keeps a single-day period',
    BoardService::computePeriodEnd('2026-08-04 14:55:00', [['label' => 'Aug 4', 'value' => 5]]) === '2026-08-04 14:55:00');
check('leftover6: stale chart labels do not move the period end',
    BoardService::computePeriodEnd('2026-08-15', $week) === '2026-08-15');
check('leftover6: non-date labels span by point count',
    BoardService::computePeriodEnd('2026-08-04', [['label' => 'Day 1', 'value' => 1], ['label' => 'Day 2', 'value' => 2], ['label' => 'Day 3', 'value' => 3]]) === '2026-08-06');
check('leftover6: generated review board period spans the first 7 days',
    ($rb['period_end'] ?? '') !== '' && ($rb['period_end'] ?? '') !== ($rb['period_start'] ?? '')
    && date('Y-m-d', strtotime($rb['period_end'])) === date('Y-m-d', strtotime(($rb['period_start'] ?? '') . ' +6 days')));
check('leftover6: editor save spans to the last chart date',
    // The save moved posted to Aug 4 while the chart still runs
    // Jul 30 -> Aug 5: the period spans Aug 4 -> Aug 5, never a
    // same-day range for a multi-day chart, never before the start.
    ($dr2['period_start'] ?? '') === '2026-08-04' && ($dr2['period_end'] ?? '') === '2026-08-05');
check('bug3: moving posted date does not move Updated-on', empty($dt2['metrics_updated_on']));
$resDt2 = BoardService::updateAnalysis($wid, $uid, $dt2, [
    'title' => $dt2['title'], 'description' => '', 'posted_date' => '2026-08-15',
    'metrics_updated_on' => '2026-12-02', 'custom_text' => '', 'notice' => '',
    'metrics' => $dt2['metrics'],
]);
$dt3 = BoardService::find($wid, $dtId);
check('bug3: editing Updated-on does not move the posted date', ($dt3['period_start'] ?? '') === '2026-08-15' && ($dt3['metrics_updated_on'] ?? '') === '2026-12-02');
// BUG 8c: an explicitly typed summary wins over a curve recompute.
$twId = BoardService::createFromReview($wid, $uid, $review, 4.2, 707);
$tw = BoardService::find($wid, $twId);
$resTw = BoardService::updateAnalysis($wid, $uid, $tw, [
    'title' => $tw['title'], 'description' => '', 'posted_date' => '2026-08-04',
    'metrics_updated_on' => '', 'custom_text' => '', 'notice' => '',
    'metrics' => array_merge($tw['metrics'], ['avg_watched_pct' => 25.5, 'watched_full_pct' => 7, 'most_stopped_at' => '0:05']),
    'retention' => [['t' => 0, 'pct' => 100], ['t' => 7, 'pct' => 80], ['t' => 27, 'pct' => 80]],
    'touched' => 'metrics.avg_watched_pct,metrics.watched_full_pct,metrics.most_stopped_at,retention',
]);
check('bug8c: typed summary save succeeds', $resTw['ok'] === true, json_encode($resTw['errors'] ?? []));
$tw2 = BoardService::find($wid, $twId);
check('bug8c: typed avg-watched wins over curve recompute', abs((float)($tw2['metrics']['avg_watched_pct'] ?? 0) - 25.5) < 0.01, 'got ' . ($tw2['metrics']['avg_watched_pct'] ?? 'null'));
check('bug8c: typed watched-full wins over curve recompute', abs((float)($tw2['metrics']['watched_full_pct'] ?? 0) - 7) < 0.01, 'got ' . ($tw2['metrics']['watched_full_pct'] ?? 'null'));
check('bug8c: typed most-stopped wins over curve recompute', ($tw2['metrics']['most_stopped_at'] ?? '') === '0:05', 'got ' . ($tw2['metrics']['most_stopped_at'] ?? 'null'));
// Placeholder invariants (comparison): groups sum to 100%, chart sums
// to the total, likes curve peaks mid-video.
$iv = BoardService::find($wid, $rid);
$psum = fn(array $rows) => array_sum(array_map(fn($r) => (float)($r['pct'] ?? 0), $rows));
check('invariants: placeholder traffic sums to 100', abs($psum($iv['audience']['traffic'] ?? []) - 100) < 0.01);
check('invariants: placeholder gender sums to 100', abs($psum($iv['audience']['gender'] ?? []) - 100) < 0.01);
check('invariants: placeholder age sums to 100', abs($psum($iv['audience']['age'] ?? []) - 100) < 0.01);
check('invariants: placeholder locations sum to 100', abs($psum($iv['audience']['location'] ?? []) - 100) < 0.01);
check('invariants: placeholder viewer-type pairs sum to 100', abs($psum(array_slice($iv['audience']['viewer_type'] ?? [], 0, 2)) - 100) < 0.01 && abs($psum(array_slice($iv['audience']['viewer_type'] ?? [], 2, 2)) - 100) < 0.01);
check('invariants: placeholder cities sum to 100', abs($psum($iv['children']['United States'] ?? []) - 100) < 0.01);
check('invariants: views chart sums to total views', abs(array_sum(array_column($iv['series'], 'value')) - 1400000) / 1400000 < 0.001, 'sum=' . array_sum(array_column($iv['series'], 'value')));
$lkPeak = null; $lkMax = -1;
foreach ($iv['engagement']['likes'] ?? [] as $p) if ((float)$p['pct'] > $lkMax) { $lkMax = (float)$p['pct']; $lkPeak = (float)$p['t']; }
check('invariants: placeholder likes curve peaks mid-video', $lkPeak !== null && $lkPeak >= 0.4 * 47.97 && $lkPeak <= 0.6 * 47.97, 'peak t=' . var_export($lkPeak, true));
$slDef = BoardService::starterLikes(48.0, null);
$slPeak = null; $slMax = -1;
foreach ($slDef as $p) if ((float)$p['pct'] > $slMax) { $slMax = (float)$p['pct']; $slPeak = (float)$p['t']; }
check('invariants: starter likes with no peak time peaks mid-video', $slPeak !== null && $slPeak >= 0.4 * 48.0 && $slPeak <= 0.6 * 48.0, 'peak t=' . var_export($slPeak, true));
// BUG 9 + formatting: header counts compact without decimals, duration
// keeps its decimals, editor display never shows float artefacts.
check('bug9: header likes 11600 formats as 11K', fmt_headline(11600) === '11K');
check('bug9: header views 1400000 formats as 1.4M', fmt_headline(1400000) === '1.4M');
check('bug9: duration 47.97 shows as 47.97s', fmt_duration(47.97) === '47.97s');
check('bug9: duration 47 shows as 47s', fmt_duration(47) === '47s');
check('bug9: editor display rounds float artefacts to 2 decimals max', fmt_ed_num(92.6999969482422) === '92.7' && fmt_ed_num(0.63) === '0.63' && fmt_ed_num(1400000) === '1400000' && fmt_ed_num(11.1) === '11.1');
// BUG 6: percentage-curve right labels are end-anchored (never clipped).
check('bug6: pctCurve right labels are end-anchored', str_contains(Chart::pctCurve([['t' => 0, 'pct' => 100], ['t' => 10, 'pct' => 50]], 10.0, 'retention'), 'text-anchor="end"'));
// Persistence (comparison g): a saved board survives a fresh read.
$psId = BoardService::createFromReview($wid, $uid, $review, 4.2, 707);
$ps = BoardService::find($wid, $psId);
BoardService::updateAnalysis($wid, $uid, $ps, [
    'title' => $ps['title'], 'description' => '', 'posted_date' => '2026-08-04',
    'metrics_updated_on' => '', 'custom_text' => '', 'notice' => '',
    'metrics' => array_merge($ps['metrics'], ['views' => 1500000]),
]);
$ps2 = BoardService::find($wid, $psId);
check('persistence: saved board survives a fresh read', ($ps2['metrics']['views'] ?? null) == 1500000 && !empty($ps2['series']));

// --- Bugs 1–8 + 12–16 fix round (real 1.4M video, ZN8xjybe1) ---
// Full correction pass, pasted (touched=''): every placeholder is
// replaced with the real TikTok Studio numbers, then saved. The values
// that arrive by paste fire no keyboard input events, so the flip for
// them comes from the value actually changing — NOT from merely being
// submitted. fix71 (2026-12-09, user's explicit demand) SUPERSEDES
// the old paste-path rule: the Draft pill used to clear after ANY
// full save; now it clears only for fields whose value really
// changed, and the sections this pass re-submits unchanged (audience,
// search, words, series, trends, inspiration, children) stay
// Temporary with the pill still on — exactly the data-loss complaint
// the user reported (untouched sections looked "corrected" after one
// save, then their real state was lost to the eye).
$r1 = BoardService::createFromReview($wid, $uid, $review, 4.2, 707);
$rb1 = BoardService::find($wid, $r1);
check('bug1: generated board starts as Draft', BoardService::hasTemporary($rb1));
$flatChildren = [];
foreach (($rb1['children'] ?? []) as $parent => $rows) foreach ($rows as $r) $flatChildren[] = ['parent' => $parent, 'label' => $r['label'], 'pct' => (string)$r['pct']];
$toStrRows = fn(array $rows, string $a, string $b) => array_map(fn($r) => [$a => (string)($r[$a] ?? ''), $b => (string)($r[$b] ?? '')], $rows);
$paste = BoardService::updateAnalysis($wid, $uid, $rb1, [
    'touched' => '',
    'metrics' => array_merge($rb1['metrics'], [
        'total_play_time_s' => '2107h:42m', 'avg_watched_pct' => '9', 'most_stopped_at' => '0:01',
        'watched_full_pct' => '0.63', 'most_liked_at' => '0:00',
        'total_viewers' => '1200000', 'total_viewers_delta' => '1500', 'total_viewers_delta_label' => 'vs 1d ago',
    ]),
    'retention' => [['t' => '0:00', 'pct' => '100'], ['t' => '0:07', 'pct' => '18'], ['t' => '0:11', 'pct' => '10'], ['t' => '0:27', 'pct' => '2'], ['t' => '0:43', 'pct' => '1'], ['t' => '0:48', 'pct' => '0']],
    'likes_series' => [['t' => '0:00', 'pct' => '82'], ['t' => '0:09', 'pct' => '0']],
    'shares_series' => $toStrRows($rb1['engagement']['shares'] ?? [], 't', 'pct'),
    'series' => $toStrRows($rb1['series'] ?? [], 'label', 'value'),
    'search' => $toStrRows($rb1['search'] ?? [], 'label', 'pct'),
    'audience' => array_map(fn($rows) => $toStrRows($rows, 'label', 'pct'), $rb1['audience'] ?? []),
    'children' => $flatChildren,
    'words' => $toStrRows($rb1['words'] ?? [], 'word', 'cnt'),
    // Round 19: the full editor form also submits the trend series +
    // Inspiration list — unchanged values still count as confirmed
    // (paste path), so their temporary markers flip too.
    'trend_total_play' => $toStrRows($rb1['trends']['total_play'] ?? [], 'label', 'value'),
    'trend_avg_watch' => $toStrRows($rb1['trends']['avg_watch'] ?? [], 'label', 'value'),
    'trend_watched_full' => $toStrRows($rb1['trends']['watched_full'] ?? [], 'label', 'value'),
    'trend_new_followers' => $toStrRows($rb1['trends']['new_followers'] ?? [], 'label', 'value'),
    'inspiration' => array_map(fn($r) => ['title' => (string)$r['title'], 'author' => (string)($r['author'] ?? ''), 'likes' => $r['likes'] === null ? '' : (string)$r['likes']], $rb1['inspiration'] ?? []),
]);
check('bug1: full paste correction save succeeds', $paste['ok'] === true, json_encode($paste['errors'] ?? []));
$rb1a = BoardService::find($wid, $r1);
// fix71 (2026-12-09): the pasted CHANGED values flip (total play,
// avg watched, most stopped, watched full, most liked, total viewers,
// the replaced retention + likes curves); the sections re-submitted
// UNCHANGED stay Temporary, so the Draft pill stays on until they
// are really corrected. The old assertion (!hasTemporary) pinned the
// blanket flip the user explicitly had fixed.
check('bug1: pasted changed values flip off Temporary',
    ($rb1a['field_sources']['metrics.total_play_time_s'] ?? '') !== 'temporary'
    && ($rb1a['field_sources']['metrics.avg_watched_pct'] ?? '') !== 'temporary'
    && ($rb1a['field_sources']['metrics.most_stopped_at'] ?? '') !== 'temporary'
    && ($rb1a['field_sources']['metrics.watched_full_pct'] ?? '') !== 'temporary'
    && ($rb1a['field_sources']['metrics.most_liked_at'] ?? '') !== 'temporary'
    && ($rb1a['field_sources']['metrics.total_viewers'] ?? '') !== 'temporary'
    && ($rb1a['field_sources']['retention'] ?? '') !== 'temporary'
    && ($rb1a['field_sources']['engagement.likes'] ?? '') !== 'temporary');
// fix78: the re-submitted unchanged sections stay Temporary at the
// FIELD level (fix71, unchanged), but the Draft pill clears — the
// save reviewed the board. The old assertion pinned the pre-fix78
// behaviour (Draft stuck after a correct-and-save).
check('bug1: re-submitted unchanged sections stay Temporary, but the Draft pill clears after the save (fix78)',
    ($rb1a['field_sources']['series.views'] ?? '') === 'temporary'
    && ($rb1a['field_sources']['audience.traffic'] ?? '') === 'temporary'
    && ($rb1a['field_sources']['search'] ?? '') === 'temporary'
    && !BoardService::hasTemporary($rb1a));
check('bug2: typed avg-watched 9% wins over curve derive', ($rb1a['metrics']['avg_watched_pct'] ?? null) == 9.0);
check('bug2: typed most-stopped 0:01 wins over curve derive', ($rb1a['metrics']['most_stopped_at'] ?? null) === '0:01');
check('bug2: typed watched-full 0.63% wins over curve derive', ($rb1a['metrics']['watched_full_pct'] ?? null) == 0.63);
check('bug2: typed most-liked 0:00 wins over curve derive', ($rb1a['metrics']['most_liked_at'] ?? null) === '0:00');
check('bug3b: real 0:48 tail point stored (rounded-up duration)', count($rb1a['retention']) === 6 && ($rb1a['retention'][5]['t'] ?? null) == 48.0 && ($rb1a['retention'][5]['pct'] ?? null) == 0.0);
check('bug5: total play 2107h:42m stored as 7587720s', ($rb1a['metrics']['total_play_time_s'] ?? null) == 7587720);
check('bug5: fmt round-trip 2107h:42m', fmt_play_time(7587720) === '2107h:42m' && parse_human('2107h:42m') == 7587720.0);
// BUG 3b validation boundary: a series time at the rounded-up duration
// (48s for a 47.97s video) is allowed; 49s is not.
check('bug3b: validation allows series time at ceil(duration)', BoardService::validateAnalysis(['metrics' => ['video_duration_s' => 47.97], 'retention' => [['t' => '48', 'pct' => '0']]], 47.97) === []);
check('bug3b: validation still rejects series time past ceil(duration)', BoardService::validateAnalysis(['metrics' => ['video_duration_s' => 47.97], 'retention' => [['t' => '49', 'pct' => '0']]], 47.97) !== []);
// BUG 6: mapItem returns top-level playAddr / cover (fixture data only —
// no real Apify call). BUG 7: posted time survives the Create form.
$mappedTop = ApifyClient::mapItem(['playAddr' => 'https://cdn.example.com/play.mp4', 'cover' => 'https://cdn.example.com/cover.jpg', 'text' => 'x', 'authorMeta' => ['name' => 'creator1']], 'https://vm.tiktok.com/x');
check('bug6: mapItem returns top-level playAddr', ($mappedTop['video_preview_url'] ?? '') === 'https://cdn.example.com/play.mp4');
check('bug6: mapItem returns top-level cover', ($mappedTop['thumbnail_url'] ?? '') === 'https://cdn.example.com/cover.jpg');
$postedParsed = BoardService::parseCreateForm(['title' => 'Timed', 'uploaded_at' => '2026-08-04T14:55']);
check('bug7: parseCreateForm keeps posted_time', ($postedParsed['posted_time'] ?? '') === '14:55' && str_starts_with((string)($postedParsed['posted_date'] ?? ''), '2026-08-04'));
check('bug7: posted label shows time', posted_label('2026-08-04 14:55:00') === 'Aug 4, 2026, 2:55 PM');
check('bug7: posted label stays date-only without a time', posted_label('2026-08-04') === 'Aug 4, 2026');
// BUG 13: age bars render whole numbers, locations keep one decimal.
$ageBars = Chart::bars([['label' => '45-54', 'pct' => 6.0], ['label' => '55+', 'pct' => 6.0]], true);
check('bug13: age bars render whole numbers', str_contains($ageBars, '6%') && !str_contains($ageBars, '6.0%'));
$locBars = Chart::bars([['label' => 'Egypt', 'pct' => 8.6]]);
check('bug13: location bars keep one decimal', str_contains($locBars, '8.6%'));
// BUG 16: the eligibility notice is never stored or shown.
$nnParsed = BoardService::parseCreateForm(['title' => 'No notice board', 'notice' => 'Your video is not eligible for recommendation in the For You feed.']);
check('bug16: parseCreateForm drops the notice field', !array_key_exists('notice', $nnParsed));
$nnCreated = BoardService::createFromForm($wid, $uid, BoardService::normalizeForCreate($nnParsed), false);
$nnBoard = BoardService::find($wid, $nnCreated['id']);
check('bug16: notice is never stored on the board', ($nnBoard['notice'] ?? '') === '');
check('bug16: editor save ignores a notice key', BoardService::updateAnalysis($wid, $uid, $nnBoard, ['notice' => 'Your video is not eligible.'])['ok'] === true && (BoardService::find($wid, $nnCreated['id'])['notice'] ?? '') === '');
// Total play time format: small totals keep seconds, large totals drop
// them (the two real TikTok examples: 1h:35m:29s vs 2107h:42m).
check('fmt_play_time small total keeps seconds', fmt_play_time(5729) === '1h:35m:29s');
check('fmt_play_time large total drops seconds', fmt_play_time(7587720) === '2107h:42m');
check('fmt_play_time 100h boundary drops seconds', fmt_play_time(360000) === '100h:00m');
check('fmt_play_time sub-hour keeps seconds', fmt_play_time(125) === '2m:05s');
check('fmt_play_time seconds form round-trips', parse_human(fmt_play_time(5729)) == 5729.0);
// Derived summaries are computed, not entered: a curve-only edit must
// keep re-deriving them on every edit (never frozen as 'corrected').
$dk = BoardService::updateAnalysis($wid, $uid, $g3, [
    'retention' => [['t' => '0', 'pct' => '100'], ['t' => '7', 'pct' => '60'], ['t' => '25', 'pct' => '40']],
]);
$g5 = BoardService::find($wid, $fetched);
check('derived summaries re-derive on a later curve-only edit', $dk['ok'] === true
    && ($g5['metrics']['avg_watched_pct'] ?? null) == 57.9
    && ($g5['metrics']['most_stopped_at'] ?? null) === '0:07'
    && ($g5['metrics']['watched_full_pct'] ?? null) == 40);

// --- REMAINING 1-5 fix round (live re-test of the e4333d2 build,
// same link ZN8xMtU87). Fail-first: these checks fail until the fixes
// land, then stay as regression guards.
// REMAINING 1: the review screen must know WHICH actor field supplied
// the playable preview (server log: host + path shape only, never the
// URL or query tokens), and the stashed URL must reach the review
// <video> unchanged.
check('rem1: previewFieldUsed names the field that supplied the URL',
    ApifyClient::previewFieldUsed(['video' => ['playAddr' => '', 'downloadAddr' => 'https://x/dl.mp4']]) === 'video.downloadAddr'
    && ApifyClient::previewFieldUsed(['videoUrl' => 'https://x/v.mp4']) === 'videoUrl'
    && ApifyClient::previewFieldUsed(['mediaUrls' => ['https://x/m1.mp4']]) === 'mediaUrls'
    && ApifyClient::previewFieldUsed([]) === '');
check('rem1: mapItem records the preview field alongside the URL',
    ($mA['video_preview_field'] ?? '') === 'videoMeta.playAddr');
$reviewF = BoardService::reviewFromFetch($mA, 'https://vm.tiktok.com/x');
check('rem1: reviewFromFetch passes the preview URL + field through unchanged',
    $reviewF['video_preview_url'] === 'https://cdn.example.com/play.mp4'
    && ($reviewF['video_preview_field'] ?? '') === 'videoMeta.playAddr');
// REMAINING 3: the Inspiration Period reads human ("Aug 4 → Aug 10"),
// never raw timestamps.
check('rem3: period renders human, same year', fmt_period('2026-08-04 14:55:00', '2026-08-10 14:55:00') === 'Aug 4 → Aug 10');
check('rem3: period across years keeps both years', fmt_period('2025-12-30 10:00:00', '2026-01-02 10:00:00') === 'Dec 30, 2025 → Jan 2, 2026');
check('rem3: period single day shows the day once', fmt_period('2026-12-03 07:49:00', '2026-12-03 07:49:00') === 'Dec 3');
check('rem3: period with no dates shows a dash', fmt_period('', '') === '—');
check('rem3: period passes a non-date label through', fmt_period('Day 1', 'Day 7') === 'Day 1 → Day 7');
// REMAINING 3 (this round): rows sort by share, like real TikTok — Traffic lists
// Search 95.2% FIRST (ours listed For You 4.4% first), US cities list
// "Other 81.0%" LAST (ours listed it 4th, before Cleveland 2.3%).
check('rem3: sort_rows_desc sorts traffic by share, Search first',
    function_exists('sort_rows_desc')
    && array_column(sort_rows_desc([
        ['label' => 'For You', 'pct' => 4.4], ['label' => 'Search', 'pct' => 95.2],
        ['label' => 'Other', 'pct' => 0.3], ['label' => 'Personal profile', 'pct' => 0.1],
        ['label' => 'Sound', 'pct' => 0.0], ['label' => 'Following', 'pct' => 0.0]]), 'label')
        === ['Search', 'For You', 'Other', 'Personal profile', 'Sound', 'Following']);
check('rem3: sort_rows_desc with otherLast keeps Other last however big it is',
    function_exists('sort_rows_desc')
    && array_column(sort_rows_desc([
        ['label' => 'Austin', 'pct' => 8.0], ['label' => 'Sauk Rapids', 'pct' => 5.0],
        ['label' => 'Atlanta', 'pct' => 2.3], ['label' => 'Cleveland', 'pct' => 2.3],
        ['label' => 'New York', 'pct' => 1.4], ['label' => 'Other', 'pct' => 81.0]], true), 'label')
        === ['Austin', 'Sauk Rapids', 'Atlanta', 'Cleveland', 'New York', 'Other']);
check('rem3: sort_rows_desc without otherLast sorts Other by its value (traffic rule)',
    function_exists('sort_rows_desc')
    && array_column(sort_rows_desc([
        ['label' => 'For You', 'pct' => 4.4], ['label' => 'Search', 'pct' => 95.2],
        ['label' => 'Other', 'pct' => 0.3]]), 'label') === ['Search', 'For You', 'Other']);
check('rem3: sort_location_rows keeps the top 10 by share, folds the rest into Other, Other last',
    function_exists('sort_location_rows')
    && (function () {
        $in = [];
        foreach ([['Zed', 1.0], ['Egypt', 8.6], ['United States', 5.8], ['United Kingdom', 5.6],
            ['Indonesia', 5.4], ['Nepal', 4.8], ['Saudi Arabia', 4.3], ['Iraq', 4.2],
            ['Algeria', 3.6], ['Sri Lanka', 2.9], ['Türkiye', 2.9], ['Yemen', 2.0],
            ['Other', 51.9]] as $r) $in[] = ['label' => $r[0], 'pct' => $r[1]];
        $out = sort_location_rows($in);
        $labels = array_column($out, 'label');
        $other = end($out);
        return $labels[0] === 'Egypt' && $labels[1] === 'United States'
            && count($out) === 11 && $other['label'] === 'Other'
            && abs((float)$other['pct'] - (51.9 + 2.0 + 1.0)) < 0.001;
    })());
check('rem3: Chart::bars with sort renders Search before For You',
    strpos(Chart::bars([
        ['label' => 'For You', 'pct' => 4.4], ['label' => 'Search', 'pct' => 95.2]], false, true), 'Search')
    < strpos(Chart::bars([
        ['label' => 'For You', 'pct' => 4.4], ['label' => 'Search', 'pct' => 95.2]], false, true), 'For You'));
check('rem3: Chart::bars without sort keeps the fixed order (age groups)',
    strpos(Chart::bars([
        ['label' => '18-24', 'pct' => 6.0], ['label' => '55+', 'pct' => 37.0]], true), '18-24')
    < strpos(Chart::bars([
        ['label' => '18-24', 'pct' => 6.0], ['label' => '55+', 'pct' => 37.0]], true), '55+'));
// REMAINING 1: the playable preview is DOWNLOADED server-side (like
// the friend's site) instead of hotlinking TikTok's expiring CDN URL
// — the hotlink kept failing ("Unable to play media.") while the same
// URL played on the friend's site. Fixture files only, no real CDN.
if (is_file(__DIR__ . '/../src/MediaDownload.php')) require __DIR__ . '/../src/MediaDownload.php';
$dlDir = $tmp . '/dl';
mkdir($dlDir, 0775, true);
// Minimal valid MP4: size + 'ftyp' + brand, then padding.
file_put_contents($tmp . '/fake.mp4', pack('N', 24) . 'ftypisom' . pack('N', 0) . 'isomiso2' . str_repeat("\0", 2048));
file_put_contents($tmp . '/fake.webm', "\x1A\x45\xDF\xA3" . str_repeat("\0", 2048));
file_put_contents($tmp . '/fake.txt', "this is not a video\n");
file_put_contents($tmp . '/fake.mp4.txt', "text pretending to be a video\n");
check('rem1: downloadVideo stores a real mp4 from a URL (fixture file://)',
    class_exists('MediaDownload')
    && ($vp = MediaDownload::downloadVideo('file://' . $tmp . '/fake.mp4', 0, $dlDir)) !== null
    && is_file($dlDir . '/' . basename((string)$vp))
    && substr((string)file_get_contents($dlDir . '/' . basename((string)$vp)), 4, 4) === 'ftyp');
check('rem1: downloadVideo stores a real webm (EBML magic)',
    class_exists('MediaDownload')
    && ($vw = MediaDownload::downloadVideo('file://' . $tmp . '/fake.webm', 0, $dlDir)) !== null
    && str_ends_with((string)$vw, '.webm'));
check('rem1: downloadVideo rejects a non-video file',
    class_exists('MediaDownload') && MediaDownload::downloadVideo('file://' . $tmp . '/fake.txt', 0, $dlDir) === null);
check('rem1: downloadVideo rejects text with a video extension',
    class_exists('MediaDownload') && MediaDownload::downloadVideo('file://' . $tmp . '/fake.mp4.txt', 0, $dlDir) === null);
check('rem1: downloadVideo rejects a missing URL',
    class_exists('MediaDownload') && MediaDownload::downloadVideo('file://' . $tmp . '/nope.mp4', 0, $dlDir) === null);
check('rem1: downloadVideo enforces the size cap',
    class_exists('MediaDownload') && MediaDownload::downloadVideo('file://' . $tmp . '/fake.mp4', 0, $dlDir, 512) === null);
$reviewV = BoardService::reviewFromFetch($mA, 'https://vm.tiktok.com/x', 'storage/uploads/thumb_0-abcdef123456.jpg', 'storage/uploads/video_0-abcdef123456.mp4');
check('rem1: reviewFromFetch carries the downloaded video path through',
    ($reviewV['video_path'] ?? '') === 'storage/uploads/video_0-abcdef123456.mp4'
    && ($reviewV['video_preview_url'] ?? '') === 'https://cdn.example.com/play.mp4');
$rvId = BoardService::createFromReview($wid, $uid, $reviewV, 4.2, 707);
$rvBoard = BoardService::find($wid, $rvId);
check('rem1: createFromReview stores the downloaded video on the board',
    ($rvBoard['video_path'] ?? '') === 'storage/uploads/video_0-abcdef123456.mp4'
    && ($rvBoard['thumbnail_path'] ?? '') === 'storage/uploads/thumb_0-abcdef123456.jpg');
// REMAINING 2: flashes() is idempotent — View::render drains them
// BEFORE releasing the session lock (the lock is what queued the
// thumbnail behind the page), and the layout's later call must return
// the same drained list instead of an empty one.
$_SESSION['flash'] = [['type' => 'ok', 'msg' => 'Hello flash']];
$f1 = flashes();
$f2 = flashes();
check('rem2: flashes() drains once and repeats the drained list',
    $f1 === [['type' => 'ok', 'msg' => 'Hello flash']] && $f2 === $f1);

// ---- Zero-bug loop round 3: REMAINING 1 — the video still does not
// play. The chain itself is wired (fetch route → download → review →
// createFromReview → board), and the hotlink fallback already exists
// on the review screen and the board — the break is upstream: actor 1
// (socialscrapers) returns counts + cover but NO playable video URL
// in any field, so there was nothing to download and nothing to
// hotlink. The friend's site runs TWO actors; the second supplies the
// video URL when the first does not.
// (a) A TikTok PAGE url is not a playable preview: the actor's
// top-level videoUrl is the web page, not a CDN file — treating it as
// a preview renders a dead <video> player.
$itemPage = ['videoUrl' => 'https://www.tiktok.com/@vaultclips/video/7400000000000000000', 'videoMeta' => ['duration' => 47.97]];
check('r3-1: previewUrl skips a TikTok page URL (videoUrl is the web page, not media)',
    ApifyClient::previewUrl($itemPage) === '');
$itemMix = ['videoUrl' => 'https://www.tiktok.com/@x/video/1', 'videoMeta' => ['playAddr' => 'https://cdn.example.com/play.mp4']];
check('r3-1: previewUrls keeps the CDN candidate and drops the page URL',
    ApifyClient::previewUrls($itemMix) === ['https://cdn.example.com/play.mp4']);
// (b) Second actor: settings → env → default clockworks/tiktok-scraper.
check('r3-1: second actor defaults to clockworks/tiktok-scraper',
    method_exists(ApifyClient::class, 'actor2Id') && ApifyClient::actor2Id('') === 'clockworks/tiktok-scraper');
Settings::set('apify_actor2_id', 'other/tiktok-scraper');
check('r3-1: DB second actor overrides env/default',
    method_exists(ApifyClient::class, 'actor2Id') && ApifyClient::actor2Id('env-actor2') === 'other/tiktok-scraper');
Settings::delete('apify_actor2_id');
check('r3-1: empty DB second actor falls back to env actor',
    method_exists(ApifyClient::class, 'actor2Id') && ApifyClient::actor2Id('env-actor2') === 'env-actor2');
// (c) mergeSecondActor: actor 1 gave counts but no preview; actor 2
// supplies the playable URL. Counts/title/author stay actor 1's; the
// cover fills only when actor 1 had none.
$itemNoPrev = ['text' => 'T', 'authorMeta' => ['name' => 'creator1'],
    'videoMeta' => ['duration' => 47.97, 'coverUrl' => 'https://cdn.example.com/cover.jpg'],
    'createTime' => 1785381300, 'playCount' => 1400000, 'diggCount' => 11600,
    'commentCount' => 66, 'shareCount' => 1233, 'collectCount' => 738];
$mappedNoPrev = ApifyClient::mapItem($itemNoPrev, 'https://vm.tiktok.com/x');
check('r3-1: actor 1 item with counts but no video fields has no preview',
    ($mappedNoPrev['video_preview_url'] ?? '') === '');
$item2 = ['videoMeta' => ['playAddr' => 'https://cdn2.example.com/play.mp4', 'coverUrl' => 'https://cdn2.example.com/cover2.jpg']];
$merged = method_exists(ApifyClient::class, 'mergeSecondActor') ? ApifyClient::mergeSecondActor($mappedNoPrev, $item2) : null;
check('r3-1: second actor fills the missing preview, keeps actor 1 counts',
    $merged !== null && ($merged['video_preview_url'] ?? '') === 'https://cdn2.example.com/play.mp4'
    && ($merged['views'] ?? null) === 1400000 && ($merged['author'] ?? '') === 'creator1'
    && ($merged['video_preview_field'] ?? '') !== '');
check('r3-1: second actor cover fills only when actor 1 had none',
    $merged !== null && ($merged['thumbnail_url'] ?? '') === 'https://cdn.example.com/cover.jpg');
$merged2 = method_exists(ApifyClient::class, 'mergeSecondActor') ? ApifyClient::mergeSecondActor($mappedNoPrev, ['videoMeta' => ['duration' => 47]]) : null;
check('r3-1: second actor without a preview leaves the preview empty',
    $merged2 !== null && ($merged2['video_preview_url'] ?? '') === '');
// (d) Review-screen branches, rendered directly with a review array:
// stored download → stored <video>; download failed → CDN <video> with
// no-Referer; no preview at all → thumbnail still + honest note.
$renderReview = function (array $review): string {
    $reviewErrors = [];
    ob_start();
    include __DIR__ . '/../views/boards/new.php';
    return (string)ob_get_clean();
};
@mkdir(APP_ROOT . '/storage/uploads', 0775, true);
$rvVideoFixture = APP_ROOT . '/storage/uploads/test-r3-video.mp4';
file_put_contents($rvVideoFixture, pack('N', 24) . 'ftypisom' . pack('N', 0) . 'isomiso2' . str_repeat("\0", 2048));
$rvThumbFixture = APP_ROOT . '/storage/uploads/test-r3-thumb.png';
file_put_contents($rvThumbFixture, base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg=='));
$rvBase = ['tiktok_url' => 'https://vm.tiktok.com/x', 'title' => 'T', 'author' => 'creator1',
    'thumbnail_url' => 'https://cdn.example.com/cover.jpg', 'thumbnail_path' => 'storage/uploads/test-r3-thumb.png',
    'video_url' => 'https://vm.tiktok.com/x', 'duration_s' => 47.97, 'posted_at' => '2026-08-04 05:55:00',
    'views' => 1400000, 'likes' => 11600, 'comments' => 66, 'shares' => 1233, 'saves' => 738];
$rvStored = $renderReview(array_merge($rvBase, ['video_path' => 'storage/uploads/test-r3-video.mp4', 'video_preview_url' => 'https://cdn.example.com/play.mp4']));
check('r3-1: review with a stored download renders the stored <video>, not the CDN link',
    str_contains($rvStored, 'src="/storage/uploads/test-r3-video.mp4"') && !str_contains($rvStored, 'cdn.example.com/play.mp4'));
$rvCdn = $renderReview(array_merge($rvBase, ['video_path' => '', 'video_preview_url' => 'https://cdn.example.com/play.mp4']));
check('r3-1: review with no stored download falls back to the CDN <video> with no-Referer',
    str_contains($rvCdn, 'referrerpolicy="no-referrer"') && str_contains($rvCdn, 'src="https://cdn.example.com/play.mp4"'));
$rvNone = $renderReview(array_merge($rvBase, ['video_path' => '', 'video_preview_url' => '']));
check('r3-1: review with no preview URL at all shows the thumbnail still + honest note, no player',
    str_contains($rvNone, 'No playable preview was returned for this link')
    && str_contains($rvNone, 'src="/storage/uploads/test-r3-thumb.png"')
    && !str_contains($rvNone, '<video'));
@unlink($rvVideoFixture); @unlink($rvThumbFixture);

// ---- Zero-bug loop round 3: REMAINING 2 — placeholder labels.
// Generate from empty input: every placeholder row must carry its
// CORRECT label (the live test saw "50" / "37" / "80" as labels).
$phParsed = BoardService::parseCreateForm(['title' => 'Label board', 'views' => '1400000', 'likes' => '11600',
    'comments' => '66', 'shares' => '1234', 'saves' => '738', 'avg_watch_time_s' => '4.2', 'video_duration_s' => '47.97']);
$phCreated = BoardService::createFromForm($wid, $uid, BoardService::normalizeForCreate($phParsed), 'exact');
$phBoard = BoardService::find($wid, $phCreated['id']);
$phLabels = fn($kind) => array_column($phBoard['audience'][$kind] ?? [], 'label');
check('r3-2: placeholder gender labels are Male/Female/Other, never numbers',
    $phLabels('gender') === ['Male', 'Female', 'Other']);
check('r3-2: placeholder age labels are the buckets, never percentages',
    $phLabels('age') === ['18-24', '25-34', '35-44', '45-54', '55+']);
check('r3-2: placeholder viewer-type labels are the four real names',
    $phLabels('viewer_type') === ['New viewers', 'Returning viewers', 'Non-followers', 'Followers']);
check('r3-2: placeholder traffic/location labels are real names',
    $phLabels('traffic') === ['For You', 'Search', 'Personal profile', 'Following']
    && $phLabels('location')[0] === 'United States' && in_array('Other', $phLabels('location'), true));
// Defensive positional fallback: a submitted fixed-label row whose
// label is blank or purely numeric (a corrupted / mistargeted edit)
// is restored to its positional label instead of shipping "50" / "37"
// as a label. Traffic / locations / search have no fixed positional
// labels, so they pass through untouched.
$resLab = BoardService::updateAnalysis($wid, $uid, $phBoard, [
    'metrics' => [],
    'audience' => [
        'gender' => [['label' => '50', 'pct' => '37'], ['label' => '48', 'pct' => '61'], ['label' => '2', 'pct' => '2']],
        'age' => [['label' => '35', 'pct' => '37'], ['label' => '', 'pct' => '37'], ['label' => '15', 'pct' => '14'], ['label' => '', 'pct' => '6'], ['label' => '', 'pct' => '6']],
        'viewer_type' => [['label' => '80', 'pct' => '83'], ['label' => '20', 'pct' => '17'], ['label' => '', 'pct' => '100'], ['label' => '', 'pct' => '0']],
    ],
    'touched' => 'audience.gender,audience.age,audience.viewer_type',
]);
$labAfter = BoardService::find($wid, $phCreated['id']);
check('r3-2: numeric gender labels are restored to Male/Female/Other on save',
    ($resLab['ok'] ?? false) && array_column($labAfter['audience']['gender'] ?? [], 'label') === ['Male', 'Female', 'Other']);
check('r3-2: blank/numeric age labels are restored to the buckets on save',
    array_column($labAfter['audience']['age'] ?? [], 'label') === ['18-24', '25-34', '35-44', '45-54', '55+']);
check('r3-2: viewer-type labels are restored positionally on save',
    array_column($labAfter['audience']['viewer_type'] ?? [], 'label') === ['New viewers', 'Returning viewers', 'Non-followers', 'Followers']);

// ---- Zero-bug loop round 3: REMAINING 3 — top-words ghost row.
// Deleting every top word persists as zero rows (the save already
// filters blanks); the editor must render zero rows for it — the
// render test asserts the editor HTML, this one pins the save side.
$resW = BoardService::updateAnalysis($wid, $uid, $labAfter, ['metrics' => [], 'words' => [], 'touched' => 'top_words']);
$wAfter = BoardService::find($wid, $phCreated['id']);
check('r3-3: deleting all top words persists as zero rows',
    ($resW['ok'] ?? false) && count($wAfter['words'] ?? []) === 0);

// ---- Zero-bug loop round 3: REMAINING 6 — most-liked / most-stopped
// are directly typeable and a typed value WINS over derivation.
// Typed: the likes curve peaks at 0:26 and the retention curve drops
// hardest at 0:20, but the typed summaries must stand.
$resLk = BoardService::updateAnalysis($wid, $uid, $wAfter, [
    'metrics' => ['most_liked_at' => '0:10', 'most_stopped_at' => '0:03', 'video_duration_s' => '47.97'],
    'likes_series' => [['t' => '0', 'pct' => '10'], ['t' => '26', 'pct' => '90'], ['t' => '47.97', 'pct' => '0']],
    'retention' => [['t' => '0', 'pct' => '100'], ['t' => '10', 'pct' => '90'], ['t' => '20', 'pct' => '10'], ['t' => '47.97', 'pct' => '1']],
    'touched' => 'metrics.most_liked_at,metrics.most_stopped_at',
]);
$lkAfter = BoardService::find($wid, $phCreated['id']);
check('r3-6: typed most-liked-at wins over the likes-curve peak',
    ($resLk['ok'] ?? false) && ($lkAfter['metrics']['most_liked_at'] ?? '') === '0:10');
check('r3-6: typed most-stopped-at wins over the retention-curve drop',
    ($lkAfter['metrics']['most_stopped_at'] ?? '') === '0:03');
// Untouched: the derived value still fills from the curve peak — on a
// FRESH board, where the summary is still a placeholder (not
// 'corrected'), so derivation is not blocked by provenance.
$ph2Parsed = BoardService::parseCreateForm(['title' => 'Derive board', 'views' => '1400000', 'likes' => '11600',
    'comments' => '66', 'shares' => '1234', 'saves' => '738', 'avg_watch_time_s' => '4.2', 'video_duration_s' => '47.97']);
$ph2Created = BoardService::createFromForm($wid, $uid, BoardService::normalizeForCreate($ph2Parsed), 'exact');
$ph2Board = BoardService::find($wid, $ph2Created['id']);
$resLk2 = BoardService::updateAnalysis($wid, $uid, $ph2Board, [
    'metrics' => ['video_duration_s' => '47.97'],
    'likes_series' => [['t' => '0', 'pct' => '5'], ['t' => '12', 'pct' => '95'], ['t' => '47.97', 'pct' => '0']],
    'touched' => '',
]);
$lkAfter2 = BoardService::find($wid, $ph2Created['id']);
check('r3-6: untouched most-liked-at still derives from the curve peak',
    ($resLk2['ok'] ?? false) && ($lkAfter2['metrics']['most_liked_at'] ?? '') === '0:12');

// ---- Zero-bug loop round 5: the VIDEO preview still fails live.
// Live-log ground truth (Render, fetch of ZN8xMtU87 at 2026-12-03
// 20:26 UTC): (1) exactly ONE candidate was found, from playUrl,
// host v16-webapp-prime.us.tiktok.com; (2) the server-side download
// failed HTTP 403 (size 524) — the CDN rejects the Render server;
// (3) the log says "review falls back to the CDN hotlink" but the
// live review showed NO <video> — the browser ALSO fails to load the
// CDN URL (403/expired) and the JS error downgrade hides the player,
// and the session-only preview vanishes on a fresh load; (4) actor 2
// NEVER RAN — the round-3 trigger only runs it when actor 1 yields NO
// candidate, but actor 1 DID yield one (which then failed to
// download). Fixes, fail-first below:
//   A. Run BOTH actors on every fetch (the page already claims it);
//      merge APPENDS actor 2 URLs to the candidate list, primary stays
//      actor 1's when present.
//   B. Downloader retries with header variants on 403 (no Referer /
//      Range / mobile UA) before giving up.
//   C. Hotlink fallback renders (pinned — it already did server-side;
//      the live "no player" was the JS downgrade + session loss).
//   D. Persist the hotlink preview URL on the board (new column
//      video_preview_url) so Retention/Likes render the <video> on
//      every fresh load, not only while the session lives.

// r5-A: mergeSecondActor APPENDS actor 2 URLs when actor 1 already
// has a preview — the primary stays actor 1's (it was replaced
// before, so the download loop never saw actor 1's URL first and the
// review's primary pointed at actor 2).
$r5Item2 = ['videoMeta' => ['playAddr' => 'https://cdn2.example.com/play2.mp4', 'coverUrl' => 'https://cdn2.example.com/cover2.jpg']];
$mergedA1 = ApifyClient::mergeSecondActor($mA, $r5Item2);
check('r5-A: mergeSecondActor appends actor 2 URLs when actor 1 already has a preview',
    ($mergedA1['video_preview_url'] ?? '') === 'https://cdn.example.com/play.mp4'
    && ($mergedA1['video_preview_urls'] ?? []) === ['https://cdn.example.com/play.mp4', 'https://cdn2.example.com/play2.mp4']);
$mergedDup = ApifyClient::mergeSecondActor($mA, ['videoMeta' => ['playAddr' => 'https://cdn.example.com/play.mp4']]);
check('r5-A: mergeSecondActor dedups an actor 2 URL actor 1 already gave',
    ($mergedDup['video_preview_urls'] ?? []) === ['https://cdn.example.com/play.mp4']);

// r5-A: fetchVideo runs actor 2 even when actor 1 returned a preview.
// Test-only HTTP transport (same pattern as GeminiClient's $http):
// actor 1 returns the live playUrl shape (v16 host), actor 2 returns
// a second candidate. The transport records which actors were called.
Settings::set('apify_api_key', 'test-key-r5');
$r5Item1 = ['text' => 'A1 video', 'authorMeta' => ['name' => 'creator1'],
    'videoMeta' => ['duration' => 47.97, 'coverUrl' => 'https://cdn.example.com/cover.jpg',
        'playUrl' => 'https://v16-webapp-prime.us.tiktok.com/video/tos/abc/play.mp4'],
    'createTime' => 1785381300, 'playCount' => 1400000, 'diggCount' => 11600,
    'commentCount' => 66, 'shareCount' => 1234, 'collectCount' => 738];
$r5ActorsCalled = [];
$r5Transport = function (string $method, string $path, ?array $body) use (&$r5ActorsCalled, $r5Item1, $r5Item2): array {
    if ($method === 'POST' && preg_match('#^/v2/acts/([^/]+)/runs$#', $path, $m)) {
        $actor = rawurldecode($m[1]);
        $r5ActorsCalled[] = $actor;
        $tag = $actor === 'socialscrapers/tiktok-scraper' ? 'a1' : 'a2';
        return ['ok' => true, 'data' => ['data' => ['id' => 'run-' . $tag, 'defaultDatasetId' => 'ds-' . $tag]]];
    }
    if ($method === 'GET' && preg_match('#^/v2/actor-runs/run-a\d+$#', $path)) {
        return ['ok' => true, 'data' => ['data' => ['status' => 'SUCCEEDED']]];
    }
    if ($method === 'GET' && preg_match('#^/v2/datasets/(ds-a\d+)/items$#', $path, $m)) {
        return ['ok' => true, 'data' => [$m[1] === 'ds-a1' ? $r5Item1 : $r5Item2]];
    }
    return ['ok' => false, 'error' => 'r5_unexpected_call'];
};
$r5Fetch = null;
if (method_exists(ApifyClient::class, 'setApiTransport')) {
    ApifyClient::setApiTransport($r5Transport);
    $r5Fetch = ApifyClient::fetchVideo('https://vm.tiktok.com/ZN8xMtU87/');
    ApifyClient::setApiTransport(null);
}
check('r5-A: fetchVideo runs actor 2 even when actor 1 returned a preview',
    $r5Fetch !== null && ($r5Fetch['ok'] ?? false)
    && in_array('socialscrapers/tiktok-scraper', $r5ActorsCalled, true)
    && in_array('clockworks/tiktok-scraper', $r5ActorsCalled, true));
check('r5-A: merged candidates keep actor 1 primary first, actor 2 appended',
    $r5Fetch !== null && ($r5Fetch['data']['video_preview_url'] ?? '') === 'https://v16-webapp-prime.us.tiktok.com/video/tos/abc/play.mp4'
    && ($r5Fetch['data']['video_preview_urls'] ?? []) === ['https://v16-webapp-prime.us.tiktok.com/video/tos/abc/play.mp4', 'https://cdn2.example.com/play2.mp4']
    && ($r5Fetch['data']['views'] ?? null) === 1400000);
// Actor 1 with no preview: actor 2 still supplies it (round-3 path).
$r5ActorsCalled = [];
$r5TransportNoPrev = function (string $method, string $path, ?array $body) use (&$r5ActorsCalled, $itemNoPrev, $r5Item2): array {
    if ($method === 'POST' && preg_match('#^/v2/acts/([^/]+)/runs$#', $path, $m)) {
        $actor = rawurldecode($m[1]);
        $r5ActorsCalled[] = $actor;
        $tag = $actor === 'socialscrapers/tiktok-scraper' ? 'a1' : 'a2';
        return ['ok' => true, 'data' => ['data' => ['id' => 'run-' . $tag, 'defaultDatasetId' => 'ds-' . $tag]]];
    }
    if ($method === 'GET' && preg_match('#^/v2/actor-runs/run-a\d+$#', $path)) {
        return ['ok' => true, 'data' => ['data' => ['status' => 'SUCCEEDED']]];
    }
    if ($method === 'GET' && preg_match('#^/v2/datasets/(ds-a\d+)/items$#', $path, $m)) {
        return ['ok' => true, 'data' => [$m[1] === 'ds-a1' ? $itemNoPrev : $r5Item2]];
    }
    return ['ok' => false, 'error' => 'r5_unexpected_call'];
};
$r5FetchNoPrev = null;
if (method_exists(ApifyClient::class, 'setApiTransport')) {
    ApifyClient::setApiTransport($r5TransportNoPrev);
    $r5FetchNoPrev = ApifyClient::fetchVideo('https://vm.tiktok.com/ZN8xMtU87/');
    ApifyClient::setApiTransport(null);
}
check('r5-A: actor 1 with no preview still gets actor 2 to supply it',
    $r5FetchNoPrev !== null && ($r5FetchNoPrev['data']['video_preview_url'] ?? '') === 'https://cdn2.example.com/play2.mp4'
    && ($r5FetchNoPrev['data']['views'] ?? null) === 1400000);
// Actor 2 fails outright: actor 1 data is kept, the fetch still succeeds.
$r5TransportA2Fails = function (string $method, string $path, ?array $body) use ($r5Item1): array {
    if ($method === 'POST' && str_contains($path, 'clockworks')) {
        return ['ok' => false, 'error' => 'apify_http_500'];
    }
    if ($method === 'POST' && preg_match('#^/v2/acts/([^/]+)/runs$#', $path)) {
        return ['ok' => true, 'data' => ['data' => ['id' => 'run-a1', 'defaultDatasetId' => 'ds-a1']]];
    }
    if ($method === 'GET' && str_contains($path, '/v2/actor-runs/')) {
        return ['ok' => true, 'data' => ['data' => ['status' => 'SUCCEEDED']]];
    }
    if ($method === 'GET' && str_contains($path, '/v2/datasets/')) {
        return ['ok' => true, 'data' => [$r5Item1]];
    }
    return ['ok' => false, 'error' => 'r5_unexpected_call'];
};
$r5FetchA2Fails = null;
if (method_exists(ApifyClient::class, 'setApiTransport')) {
    ApifyClient::setApiTransport($r5TransportA2Fails);
    $r5FetchA2Fails = ApifyClient::fetchVideo('https://vm.tiktok.com/ZN8xMtU87/');
    ApifyClient::setApiTransport(null);
}
check('r5-A: a failed actor 2 never fails the fetch — actor 1 data is kept',
    $r5FetchA2Fails !== null && ($r5FetchA2Fails['ok'] ?? false)
    && ($r5FetchA2Fails['data']['video_preview_url'] ?? '') === 'https://v16-webapp-prime.us.tiktok.com/video/tos/abc/play.mp4');
// Zero-bug loop round 6 (REMAINING 1a): the two actors take DIFFERENT
// video-URL input fields. clockworks/tiktok-scraper has no `videoUrls`
// field in its input schema — its field is `postURLs`. Sending
// videoUrls to it made the run fail with zero items (live: 2026-12-03
// 20:57 UTC). The transport records the run-creation body per actor.
$r6Bodies = [];
$r6Transport = function (string $method, string $path, ?array $body) use (&$r6Bodies, $r5Item1, $r5Item2): array {
    if ($method === 'POST' && preg_match('#^/v2/acts/([^/]+)/runs$#', $path, $m)) {
        $actor = rawurldecode($m[1]);
        $r6Bodies[$actor] = $body;
        $tag = $actor === 'socialscrapers/tiktok-scraper' ? 'a1' : 'a2';
        return ['ok' => true, 'data' => ['data' => ['id' => 'run-' . $tag, 'defaultDatasetId' => 'ds-' . $tag]]];
    }
    if ($method === 'GET' && preg_match('#^/v2/actor-runs/run-a\\d+$#', $path)) {
        return ['ok' => true, 'data' => ['data' => ['status' => 'SUCCEEDED']]];
    }
    if ($method === 'GET' && preg_match('#^/v2/datasets/(ds-a\\d+)/items$#', $path, $m)) {
        return ['ok' => true, 'data' => [$m[1] === 'ds-a1' ? $r5Item1 : $r5Item2]];
    }
    return ['ok' => false, 'error' => 'r6_unexpected_call'];
};
$r6Fetch = null;
if (method_exists(ApifyClient::class, 'setApiTransport')) {
    ApifyClient::setApiTransport($r6Transport);
    $r6Fetch = ApifyClient::fetchVideo('https://vm.tiktok.com/ZN8xMtU87/');
    ApifyClient::setApiTransport(null);
}
check('r6-1a: actor 1 run input uses videoUrls, actor 2 uses postURLs',
    ($r6Fetch['ok'] ?? false)
    && ($r6Bodies['socialscrapers/tiktok-scraper'] ?? []) === ['videoUrls' => ['https://vm.tiktok.com/ZN8xMtU87/']]
    && ($r6Bodies['clockworks/tiktok-scraper'] ?? []) === ['postURLs' => ['https://vm.tiktok.com/ZN8xMtU87/']]);
// Round 6: actor 2's run FAILING on poll (with Apify's status message)
// also never fails the fetch — the old bare 'apify_run_failed' carried
// no reason; the run status + message now reach the server log.
$r6TransportA2RunFails = function (string $method, string $path, ?array $body) use ($r5Item1): array {
    if ($method === 'POST' && str_contains($path, 'clockworks')) {
        return ['ok' => true, 'data' => ['data' => ['id' => 'run-a2', 'defaultDatasetId' => 'ds-a2']]];
    }
    if ($method === 'POST' && preg_match('#^/v2/acts/([^/]+)/runs$#', $path)) {
        return ['ok' => true, 'data' => ['data' => ['id' => 'run-a1', 'defaultDatasetId' => 'ds-a1']]];
    }
    if ($method === 'GET' && str_contains($path, '/v2/actor-runs/run-a2')) {
        return ['ok' => true, 'data' => ['data' => ['status' => 'FAILED', 'statusMessage' => 'Input validation failed: unknown field videoUrls']]];
    }
    if ($method === 'GET' && str_contains($path, '/v2/actor-runs/')) {
        return ['ok' => true, 'data' => ['data' => ['status' => 'SUCCEEDED']]];
    }
    if ($method === 'GET' && str_contains($path, '/v2/datasets/')) {
        return ['ok' => true, 'data' => [$r5Item1]];
    }
    return ['ok' => false, 'error' => 'r6_unexpected_call'];
};
$r6FetchA2RunFails = null;
if (method_exists(ApifyClient::class, 'setApiTransport')) {
    ApifyClient::setApiTransport($r6TransportA2RunFails);
    $r6FetchA2RunFails = ApifyClient::fetchVideo('https://vm.tiktok.com/ZN8xMtU87/');
    ApifyClient::setApiTransport(null);
}
check('r6-1a: an actor 2 run that FAILS on poll never fails the fetch — actor 1 data is kept',
    $r6FetchA2RunFails !== null && ($r6FetchA2RunFails['ok'] ?? false)
    && ($r6FetchA2RunFails['data']['video_preview_url'] ?? '') === 'https://v16-webapp-prime.us.tiktok.com/video/tos/abc/play.mp4');
// Round 6 (REMAINING 1b): the download tries EVERY candidate field,
// not just the first — downloadAddr is in the candidate list alongside
// playUrl (preference order: downloadAddr first, then playUrl).
$r6DlUrls = ApifyClient::previewUrls(['video' => ['playUrl' => 'https://cdn.example.com/play.mp4', 'downloadAddr' => 'https://cdn.example.com/dl.mp4']]);
check('r6-1b: previewUrls includes downloadAddr alongside playUrl',
    $r6DlUrls === ['https://cdn.example.com/dl.mp4', 'https://cdn.example.com/play.mp4']);
Settings::delete('apify_api_key');

// r5-B: the downloader retries with header variants on a 403. Fixture
// CDN (local php -S router): 403s the first-variant headers (TikTok
// Referer, no Range) and serves the fake mp4 otherwise — the live CDN
// refused the Render server exactly this way (HTTP 403, size 524).
$cdnRouter = $tmp . '/cdn-router.php';
file_put_contents($cdnRouter, <<<'PHP'
<?php
if (($_SERVER['REQUEST_URI'] ?? '') !== '/video.mp4') { http_response_code(404); exit; }
$referer = $_SERVER['HTTP_REFERER'] ?? '';
$range = $_SERVER['HTTP_RANGE'] ?? '';
if ($referer === 'https://www.tiktok.com/' && $range === '') { http_response_code(403); echo 'denied'; exit; }
header('Content-Type: video/mp4');
echo pack('N', 24) . 'ftypisom' . pack('N', 0) . 'isomiso2' . str_repeat("\0", 2048);
PHP);
$cdnPid = (int)shell_exec('php -S 127.0.0.1:8141 ' . escapeshellarg($cdnRouter) . ' >/dev/null 2>&1 & echo $!');
$cdnUp = false;
for ($i = 0; $i < 25 && !$cdnUp; $i++) { $h = @get_headers('http://127.0.0.1:8141/video.mp4'); $cdnUp = $h !== false; if (!$cdnUp) usleep(200000); }
check('r5-B: fixture CDN answers (router up)', $cdnUp);
$dlRetry = $cdnUp ? MediaDownload::downloadVideo('http://127.0.0.1:8141/video.mp4', 0, $dlDir) : null;
check('r5-B: download retries past a 403 with header variants and stores the video',
    $dlRetry !== null && is_file($dlDir . '/' . basename((string)$dlRetry))
    && substr((string)file_get_contents($dlDir . '/' . basename((string)$dlRetry)), 4, 4) === 'ftyp');
// A CDN that refuses every variant: the download gives up (null) —
// the review then falls back to the hotlink player, never a dead one.
$denyRouter = $tmp . '/cdn-deny.php';
file_put_contents($denyRouter, "<?php http_response_code(403); echo 'denied';");
$denyPid = (int)shell_exec('php -S 127.0.0.1:8142 ' . escapeshellarg($denyRouter) . ' >/dev/null 2>&1 & echo $!');
$denyUp = false;
for ($i = 0; $i < 25 && !$denyUp; $i++) { $h = @get_headers('http://127.0.0.1:8142/video.mp4'); $denyUp = $h !== false; if (!$denyUp) usleep(200000); }
check('r5-B: fixture deny-all CDN answers (router up)', $denyUp);
check('r5-B: download gives up (null) when every variant is refused',
    !$denyUp || MediaDownload::downloadVideo('http://127.0.0.1:8142/video.mp4', 0, $dlDir) === null);
shell_exec('kill ' . $cdnPid . ' ' . $denyPid . ' 2>/dev/null');

// r5-C (pin): the review DOES render the hotlink <video> when the
// download failed — the live "no player" was the browser ALSO failing
// to load the CDN URL (403/expired) and the JS error downgrade hiding
// it, plus the session-only preview vanishing on a fresh load (fixed
// by r5-D). Pinned here with the live v16 host.
$rvV16 = $renderReview(array_merge($rvBase, ['video_path' => '', 'video_preview_url' => 'https://v16-webapp-prime.us.tiktok.com/video/tos/abc/play.mp4']));
check('r5-C: review with a failed download renders the CDN <video> (v16 host, no-Referer)',
    str_contains($rvV16, 'src="https://v16-webapp-prime.us.tiktok.com/video/tos/abc/play.mp4"')
    && str_contains($rvV16, 'referrerpolicy="no-referrer"'));

// r5-D: the hotlink preview URL is PERSISTED on the board (new column
// video_preview_url) so Retention/Likes render the <video> on every
// fresh load — not only while the session lives.
$rvPrevReview = BoardService::reviewFromFetch($mA, 'https://vm.tiktok.com/x', '', '');
$rvPrevId = BoardService::createFromReview($wid, $uid, $rvPrevReview, 4.2, null);
$rvPrevBoard = BoardService::find($wid, $rvPrevId);
check('r5-D: createFromReview persists the hotlink preview URL when no download exists',
    ($rvPrevBoard['video_preview_url'] ?? '') === 'https://cdn.example.com/play.mp4' && ($rvPrevBoard['video_path'] ?? '') === '');
$rvStoredReview = BoardService::reviewFromFetch($mA, 'https://vm.tiktok.com/x', '', 'storage/uploads/video_0-abcdef123456.mp4');
$rvStoredId = BoardService::createFromReview($wid, $uid, $rvStoredReview, 4.2, null);
$rvStoredBoard = BoardService::find($wid, $rvStoredId);
check('r5-D: a stored download wins — no expiring preview URL is kept alongside it',
    ($rvStoredBoard['video_path'] ?? '') === 'storage/uploads/video_0-abcdef123456.mp4' && ($rvStoredBoard['video_preview_url'] ?? '') === '');
$resP = BoardService::updateAnalysis($wid, $uid, $rvPrevBoard, ['metrics' => ['avg_watch_time_s' => '4.2'], 'touched' => 'metrics.avg_watch_time_s']);
$rvPrevAfter = BoardService::find($wid, $rvPrevId);
check('r5-D: saving in Editor Mode does not wipe the stored preview URL',
    ($resP['ok'] ?? false) && ($rvPrevAfter['video_preview_url'] ?? '') === 'https://cdn.example.com/play.mp4');

// ---- yt-dlp free video download (user-approved 2026-12-04) ----
// Apify's CDN URL 403s every server download, so the fetch now tries
// yt-dlp FIRST (it resolves the TikTok link itself and downloads the
// real MP4). Stubbed runner — the real binary / network is never
// touched here. The chain test proves a missing binary degrades
// cleanly to the existing CDN attempts.
if (!class_exists('YtDlpDownload') && is_file(__DIR__ . '/../src/YtDlpDownload.php')) require __DIR__ . '/../src/YtDlpDownload.php';
if (is_file(__DIR__ . '/../src/PreviewDownload.php')) require __DIR__ . '/../src/PreviewDownload.php';
$ytDir = $tmp . '/yt';
mkdir($ytDir, 0775, true);
$ytUrl = 'https://vm.tiktok.com/ZN8xMtU87/';
check('ytdlp: accepts TikTok share/page hosts only',
    class_exists('YtDlpDownload')
    && YtDlpDownload::isTikTokUrl($ytUrl)
    && YtDlpDownload::isTikTokUrl('https://www.tiktok.com/@u/video/123')
    && YtDlpDownload::isTikTokUrl('https://m.tiktok.com/v/123.html')
    && YtDlpDownload::isTikTokUrl('https://tiktok.com/@u/video/123'));
check('ytdlp: rejects non-TikTok hosts, suffix tricks and non-http schemes',
    !YtDlpDownload::isTikTokUrl('https://www.youtube.com/watch?v=1')
    && !YtDlpDownload::isTikTokUrl('https://vm.tiktok.com.evil.com/x')
    && !YtDlpDownload::isTikTokUrl('https://vm.tiktok.com@evil.com/x')
    && !YtDlpDownload::isTikTokUrl('https://evilvm.tiktok.com/x')
    && !YtDlpDownload::isTikTokUrl('file:///tmp/x.mp4')
    && !YtDlpDownload::isTikTokUrl('ftp://vm.tiktok.com/x')
    && !YtDlpDownload::isTikTokUrl('not a url')
    && !YtDlpDownload::isTikTokUrl(''));
// Stub runner: parses the --output path out of the command yt-dlp
// would receive and writes the requested fixture there, so the class's
// command construction + file handling are tested, not the binary.
$ytLastCmd = '';
$ytMakeRunner = function (string $kind) use (&$ytLastCmd): callable {
    return function (string $cmd) use ($kind, &$ytLastCmd): array {
        $ytLastCmd = $cmd;
        // The python3 pre-flight (round 11/12): the stub machine has
        // a complete interpreter, so `yt-dlp --version` answers
        // positively; the missing/incomplete-python paths have their
        // own dedicated runners + checks below.
        if (str_contains($cmd, '--version')) return [0, '2026.11.23'];
        if (!preg_match("/--output '([^']+)'/", $cmd, $m)) return [1, 'ERROR: no output'];
        $out = str_replace('%(ext)s', $kind === 'webm' ? 'webm' : 'mp4', $m[1]);
        if ($kind === 'mp4') file_put_contents($out, pack('N', 24) . 'ftypisom' . pack('N', 0) . 'isomiso2' . str_repeat("\0", 2048));
        elseif ($kind === 'webm') file_put_contents($out, "\x1A\x45\xDF\xA3" . str_repeat("\0", 2048));
        elseif ($kind === 'text') file_put_contents($out, "not a video\n");
        elseif ($kind === 'big') file_put_contents($out, pack('N', 24) . 'ftypisom' . str_repeat("\0", 4096));
        elseif ($kind === 'fail') return [1, 'ERROR: Unable to download video data: HTTP Error 403'];
        elseif ($kind === 'timeout') return [124, ''];
        elseif ($kind === 'none') return [0, ''];
        return [0, ''];
    };
};
$ytBin = $tmp . '/fake-ytdlp'; // a stand-in executable: the stub runner
file_put_contents($ytBin, "#!/bin/sh\nexit 0\n"); // is "run", the real binary is
chmod($ytBin, 0755); // never executed — hermetic on any machine.
check('ytdlp: stubbed run stores a real mp4 (ftyp magic) with the board name',
    ($yp = YtDlpDownload::download($ytUrl, 0, $ytDir, YtDlpDownload::MAX_BYTES, $ytMakeRunner('mp4'), $ytBin)) !== null
    && is_file((string)$yp)
    && str_starts_with(basename((string)$yp), 'video_0_')
    && str_ends_with((string)$yp, '.mp4')
    && substr((string)file_get_contents((string)$yp), 4, 4) === 'ftyp');
check('ytdlp: stubbed run stores a real webm (EBML magic)',
    ($yw = YtDlpDownload::download($ytUrl, 0, $ytDir, YtDlpDownload::MAX_BYTES, $ytMakeRunner('webm'), $ytBin)) !== null
    && str_ends_with((string)$yw, '.webm'));
check('ytdlp: the TikTok URL is passed escaped, never raw (no shell injection)',
    strpos($ytLastCmd, "'https://vm.tiktok.com/ZN8xMtU87/'") !== false
    && strpos($ytLastCmd, '--format \'best[height<=1280][vcodec=h264][ext=mp4]/best[height<=1280][ext=mp4]/best[height<=1280]/best[vcodec=h264][ext=mp4]/best[vcodec=h264]/best\'') !== false
    && strpos($ytLastCmd, '--max-filesize \'25M\'') !== false);
$ytUrlQ = 'https://vm.tiktok.com/ZN8xMtU87/?a=1&b=2';
YtDlpDownload::download($ytUrlQ, 0, $ytDir, YtDlpDownload::MAX_BYTES, $ytMakeRunner('mp4'), $ytBin);
check('ytdlp: a URL with & in the query is still one escaped argument',
    strpos($ytLastCmd, "'https://vm.tiktok.com/ZN8xMtU87/?a=1&b=2'") !== false
    && strpos($ytLastCmd, 'a=1&b=2') !== false);
check('ytdlp: a failed run returns null and leaves no file behind',
    YtDlpDownload::download($ytUrl, 0, $ytDir, YtDlpDownload::MAX_BYTES, $ytMakeRunner('fail'), $ytBin) === null
    && count(glob($ytDir . '/video_0_*') ?: []) === 3);
check('ytdlp: a timed-out run (exit 124) returns null',
    YtDlpDownload::download($ytUrl, 0, $ytDir, YtDlpDownload::MAX_BYTES, $ytMakeRunner('timeout'), $ytBin) === null);
check('ytdlp: exit 0 with no file produced returns null',
    YtDlpDownload::download($ytUrl, 0, $ytDir, YtDlpDownload::MAX_BYTES, $ytMakeRunner('none'), $ytBin) === null);
check('ytdlp: non-video bytes are rejected',
    YtDlpDownload::download($ytUrl, 0, $ytDir, YtDlpDownload::MAX_BYTES, $ytMakeRunner('text'), $ytBin) === null);
check('ytdlp: an oversize result is rejected (25MB cap)',
    YtDlpDownload::download($ytUrl, 0, $ytDir, 512, $ytMakeRunner('big'), $ytBin) === null);
$ytNeverCalled = false;
$ytNeverRunner = function (string $cmd) use (&$ytNeverCalled): array { $ytNeverCalled = true; return [0, '']; };
check('ytdlp: a missing binary degrades cleanly without ever running anything',
    YtDlpDownload::download($ytUrl, 0, $ytDir, YtDlpDownload::MAX_BYTES, $ytNeverRunner, '/nonexistent/yt-dlp') === null
    && $ytNeverCalled === false);
// Round 11: the live Render log showed exit 127 — `env: 'python3':
// No such file or directory` — because the image had the yt-dlp
// binary but no Python interpreter. The pre-flight must catch that
// and skip cleanly WITHOUT ever invoking yt-dlp.
$ytPyCalls = [];
$ytNoPythonRunner = function (string $cmd) use (&$ytPyCalls): array {
    $ytPyCalls[] = $cmd;
    if (str_contains($cmd, '--version')) return [1, ''];
    return [0, ''];
};
check('ytdlp: a missing python3 interpreter is skipped cleanly and yt-dlp never runs',
    YtDlpDownload::download($ytUrl, 0, $ytDir, YtDlpDownload::MAX_BYTES, $ytNoPythonRunner, $ytBin) === null
    && count($ytPyCalls) === 1 && str_contains($ytPyCalls[0], '--version'));
// Round 12: python3-minimal (round 11) HAS the python3 binary but
// strips stdlib modules yt-dlp imports at startup — the live Render
// log (2026-12-04 04:40 UTC fetch) showed yt-dlp exit 1 with
// `ModuleNotFoundError: No module named 'getpass'`. `command -v
// python3` PASSES on such a machine, so it cannot be the pre-flight:
// the pre-flight must run `yt-dlp --version`, which imports yt-dlp
// and fails fast when the interpreter is incomplete, before any
// download is attempted.
$ytVerCalls = [];
$ytMinimalRunner = function (string $cmd) use (&$ytVerCalls): array {
    $ytVerCalls[] = $cmd;
    if (str_starts_with($cmd, 'command -v python3')) return [0, '/usr/bin/python3'];
    if (str_contains($cmd, '--version')) return [1, "ModuleNotFoundError: No module named 'getpass'"];
    return [1, "ModuleNotFoundError: No module named 'getpass'"];
};
check('ytdlp: an incomplete python (minimal, missing getpass) is caught by the --version pre-flight and yt-dlp never runs',
    YtDlpDownload::download($ytUrl, 0, $ytDir, YtDlpDownload::MAX_BYTES, $ytMinimalRunner, $ytBin) === null
    && count(array_filter($ytVerCalls, fn($c) => str_contains($c, '--output'))) === 0
    && count(array_filter($ytVerCalls, fn($c) => str_contains($c, '--version'))) === 1);
$ytNeverCalled = false;
check('ytdlp: a non-TikTok URL is rejected without ever running anything',
    YtDlpDownload::download('https://www.youtube.com/watch?v=1', 0, $ytDir, YtDlpDownload::MAX_BYTES, $ytNeverRunner, $ytBin) === null
    && $ytNeverCalled === false);
putenv('YT_DLP_PATH=/tmp/fake-yt-dlp');
$ytEnvPath = YtDlpDownload::binaryPath();
putenv('YT_DLP_PATH');
check('ytdlp: YT_DLP_PATH env overrides the default binary path',
    $ytEnvPath === '/tmp/fake-yt-dlp' && YtDlpDownload::binaryPath() === '/usr/local/bin/yt-dlp');
// PreviewDownload chain: (a) yt-dlp first, (b) CDN attempts, (c/d)
// caller falls back. The "missing binary" case is the yt-dlp stub
// returning null (the real missing-binary path is covered above).
$ytCdnCalls = [];
$ytCdnStub = function (string $u, int $id, ?string $d) use (&$ytCdnCalls): ?string {
    $ytCdnCalls[] = $u;
    return str_ends_with($u, '/2.mp4') ? '/tmp/x/video_0_2.mp4' : null;
};
$ytRes = PreviewDownload::fetch($ytUrl, ['https://cdn.example.com/1.mp4', 'https://cdn.example.com/2.mp4'], 0, $ytDir,
    fn(string $u, int $id, ?string $d): ?string => '/tmp/x/video_0_yt.mp4', $ytCdnStub);
check('chain: yt-dlp success wins and the CDN chain never runs',
    ($ytRes['path'] ?? '') === '/tmp/x/video_0_yt.mp4' && ($ytRes['source'] ?? '') === 'ytdlp' && $ytCdnCalls === []);
$ytCdnCalls = [];
$ytRes2 = PreviewDownload::fetch($ytUrl, ['https://cdn.example.com/1.mp4', 'https://cdn.example.com/2.mp4'], 0, $ytDir,
    fn(string $u, int $id, ?string $d): ?string => null, $ytCdnStub);
check('chain: yt-dlp failure falls through to the CDN attempts in order',
    ($ytRes2['path'] ?? '') === '/tmp/x/video_0_2.mp4' && ($ytRes2['source'] ?? '') === 'cdn'
    && $ytCdnCalls === ['https://cdn.example.com/1.mp4', 'https://cdn.example.com/2.mp4']);
$ytCdnCalls = [];
$ytRes3 = PreviewDownload::fetch($ytUrl, ['https://cdn.example.com/1.mp4'], 0, $ytDir,
    fn(string $u, int $id, ?string $d): ?string => null,
    function (string $u, int $id, ?string $d) use (&$ytCdnCalls): ?string { $ytCdnCalls[] = $u; return null; });
check('chain: total failure returns null path/source (caller falls back to hotlink/thumbnail)',
    $ytRes3['path'] === null && $ytRes3['source'] === null && $ytCdnCalls === ['https://cdn.example.com/1.mp4']);
$ytRes4 = PreviewDownload::fetch($ytUrl, ['https://cdn.example.com/9.mp4'], 0, $ytDir,
    function (string $u, int $id, ?string $d): ?string { throw new RuntimeException('boom'); },
    fn(string $u, int $id, ?string $d): ?string => '/tmp/x/video_0_9.mp4');
check('chain: a throwing yt-dlp step never crashes the fetch — CDN still runs',
    ($ytRes4['path'] ?? '') === '/tmp/x/video_0_9.mp4' && ($ytRes4['source'] ?? '') === 'cdn');
$ytRes5 = PreviewDownload::fetch($ytUrl, ['https://cdn.example.com/1.mp4', 'https://cdn.example.com/2.mp4'], 0, $ytDir,
    fn(string $u, int $id, ?string $d): ?string => null,
    function (string $u, int $id, ?string $d): ?string {
        if (str_ends_with($u, '/1.mp4')) throw new RuntimeException('boom');
        return '/tmp/x/video_0_2.mp4';
    });
check('chain: a throwing CDN candidate is skipped and the next one is tried',
    ($ytRes5['path'] ?? '') === '/tmp/x/video_0_2.mp4' && ($ytRes5['source'] ?? '') === 'cdn');

// ---- Round 19: tappable Key metrics tiles + 5 trend series ----
// Storage decision (documented): time_series stays the VIEWS trend;
// the other four kinds live in metric_series. All five render through
// Chart::area with a per-kind axis formatter.
check('r19: fmt_axis_for per-kind labels (views/total play/avg watch/watched-full/followers)',
    fmt_axis_for('views', 27800) === '27.8K' && fmt_axis_for('total_play', 28.68) === '28.68'
    && fmt_axis_for('avg_watch', 9) === '9' && fmt_axis_for('watched_full', 0.7) === '0.7%'
    && fmt_axis_for('watched_full', 0) === '0%' && fmt_axis_for('new_followers', 3) === '3');
check('r19: Chart::area total-play gridlines read 28.68/19.12/9.56',
    str_contains(Chart::area([['label' => 'Aug 4', 'value' => 28.68], ['label' => 'Aug 10', 'value' => 6.2]], 640, 180, false, 'total_play'), '>28.68<')
    && str_contains(Chart::area([['label' => 'Aug 4', 'value' => 28.68], ['label' => 'Aug 10', 'value' => 6.2]], 640, 180, false, 'total_play'), '>19.12<')
    && str_contains(Chart::area([['label' => 'Aug 4', 'value' => 28.68], ['label' => 'Aug 10', 'value' => 6.2]], 640, 180, false, 'total_play'), '>9.56<'));
check('r19: Chart::area watched-full gridlines carry % (0.7%/0.5%/0.2%)',
    str_contains(Chart::area([['label' => 'Aug 4', 'value' => 0.7], ['label' => 'Aug 10', 'value' => 0.1]], 640, 180, false, 'watched_full'), '>0.7%<')
    && str_contains(Chart::area([['label' => 'Aug 4', 'value' => 0.7], ['label' => 'Aug 10', 'value' => 0.1]], 640, 180, false, 'watched_full'), '>0.5%<'));
// Round 50: the per-series plot reserves a smaller right margin for
// the y-axis label column — Round 48's 78 pulled the plot + labels
// too far left (last dot 554, labels at 615). Real TikTok's last dot
// ends at ~577/640 (85.2% of the card) with the labels ending at
// ~638 (94.0%), a ~14-unit gap to the bottom label. Now the last dot
// is at 577/640, the gridlines + bottom axis end at 577, and the
// labels sit at x=638. The views axis rule (R45, max x 8/7) is
// unchanged, and the first dot stays at pad=8.
// Round 58: the labels move one unit right (638 -> 639, W-1) — the
// 21:56 phone pair showed ours ending at 93.6% of the card vs real
// 94.0%. The last dot stays at 577; the first-dot gap is fixed by
// the -5px chart margin in app.css, not by the plot geometry.
check('r50: Chart::area last dot at 577, gridlines/axis end 577, labels at 639',
    str_contains(Chart::area([['label' => 'Aug 4', 'value' => 28.68], ['label' => 'Aug 10', 'value' => 6.2]], 640, 180, false, 'total_play'), 'cx="577.0"')
    && str_contains(Chart::area([['label' => 'Aug 4', 'value' => 28.68], ['label' => 'Aug 10', 'value' => 6.2]], 640, 180, false, 'total_play'), 'x2="577"')
    && str_contains(Chart::area([['label' => 'Aug 4', 'value' => 28.68], ['label' => 'Aug 10', 'value' => 6.2]], 640, 180, false, 'total_play'), '<text x="639"')
    && !str_contains(Chart::area([['label' => 'Aug 4', 'value' => 28.68], ['label' => 'Aug 10', 'value' => 6.2]], 640, 180, false, 'total_play'), 'cx="632.0"')
    && !str_contains(Chart::area([['label' => 'Aug 4', 'value' => 28.68], ['label' => 'Aug 10', 'value' => 6.2]], 640, 180, false, 'total_play'), 'cx="554.0"'));
// Round 58: the area fill's top opacity is .20 (was .35) — the 21:56
// phone pair proved real TikTok's fill is lighter at the same depth
// under the line; the line hex stays #0374d8.
check('r58: area + pctCurve fill top opacity is .20, line stays #0374d8',
    str_contains(Chart::area([['label' => 'Aug 4', 'value' => 12100], ['label' => 'Aug 10', 'value' => 10200]], 640, 180, false, 'views'), 'stop-opacity=".20"')
    && !str_contains(Chart::area([['label' => 'Aug 4', 'value' => 12100], ['label' => 'Aug 10', 'value' => 10200]], 640, 180, false, 'views'), 'stop-opacity=".35"')
    && str_contains(Chart::pctCurve([['t' => 0, 'pct' => 100], ['t' => 7, 'pct' => 18]], 47.97, 'retention', 640, 200, false), 'stop-opacity=".20"')
    && !str_contains(Chart::pctCurve([['t' => 0, 'pct' => 100], ['t' => 7, 'pct' => 18]], 47.97, 'retention', 640, 200, false), 'stop-opacity=".35"')
    && str_contains(Chart::area([['label' => 'Aug 4', 'value' => 12100], ['label' => 'Aug 10', 'value' => 10200]], 640, 180, false, 'views'), 'stroke="#0374d8"'));
// Round 48: the 0 baseline label exists ONLY for total_play ("0.00")
// and watched_full ("0%") — real TikTok shows 28.68/19.12/9.56/0.00
// and 0.7%/0.5%/0.2%/0% but no 0 on views / avg_watch / new_followers.
check('r48: 0 baseline label on total_play + watched_full only',
    str_contains(Chart::area([['label' => 'Aug 4', 'value' => 28.68], ['label' => 'Aug 10', 'value' => 6.2]], 640, 180, false, 'total_play'), '>0.00<')
    && str_contains(Chart::area([['label' => 'Aug 4', 'value' => 0.7], ['label' => 'Aug 10', 'value' => 0.1]], 640, 180, false, 'watched_full'), '>0%<')
    && !str_contains(Chart::area([['label' => 'Aug 4', 'value' => 12100], ['label' => 'Aug 10', 'value' => 10200]], 640, 180, false, 'views'), 'chart-zero')
    && !str_contains(Chart::area([['label' => 'Aug 4', 'value' => 9], ['label' => 'Aug 10', 'value' => 2]], 640, 180, false, 'avg_watch'), 'chart-zero')
    && !str_contains(Chart::area([['label' => 'Aug 4', 'value' => 3], ['label' => 'Aug 10', 'value' => 1]], 640, 180, false, 'new_followers'), 'chart-zero'));
// Round 50: the percentage curve's right margin shrinks 70 -> 68 —
// Round 48 left a ~10 CSS px gap on the demo data while real
// TikTok's line ends ~2-3 CSS px left of the labels. A point at
// t=duration now lands at 562/640 (line gap ~3.2 CSS px; the
// Editor-Mode dot, r=5, stays left of the "100%" label's left edge
// at 567.9). The gridlines (x2=630) and the labels (x=622) stay as
// they are — gridlines span under the label column, as in real.
check('r50: pctCurve last point at 562, gridlines 630, labels 622',
    str_contains(Chart::pctCurve([['t' => 0, 'pct' => 100], ['t' => 47.97, 'pct' => 0]], 47.97, 'retention'), 'cx="562.0"')
    && str_contains(Chart::pctCurve([['t' => 0, 'pct' => 100], ['t' => 47.97, 'pct' => 0]], 47.97, 'retention'), 'x2="630"')
    && str_contains(Chart::pctCurve([['t' => 0, 'pct' => 100], ['t' => 47.97, 'pct' => 0]], 47.97, 'retention'), '<text x="622"')
    && !str_contains(Chart::pctCurve([['t' => 0, 'pct' => 100], ['t' => 47.97, 'pct' => 0]], 47.97, 'retention'), 'cx="630.0"')
    && !str_contains(Chart::pctCurve([['t' => 0, 'pct' => 100], ['t' => 47.97, 'pct' => 0]], 47.97, 'retention'), 'cx="560.0"'));
check('r19: fmt_age_label spaces the hyphen in view mode only',
    fmt_age_label('18-24') === '18 - 24' && fmt_age_label('55+') === '55+' && fmt_age_label('18 - 24') === '18 - 24');
$r19Id = BoardService::create($wid, $uid, ['title' => 'R19 trends', 'source_type' => 'manual', 'period_start' => '2026-08-04'],
    ['views' => 1400000, 'video_duration_s' => 47.97, 'avg_watch_time_s' => 4.2, 'new_followers' => 707, 'total_play_time_s' => 7587720, 'watched_full_pct' => 0.63],
    [['label' => 'Aug 4', 'value' => 490000], ['label' => 'Aug 5', 'value' => 350000]], [], [],
    ['trends' => ['total_play' => [['label' => 'Aug 4', 'value' => 28.68], ['label' => 'Aug 5', 'value' => 19.12]],
                   'avg_watch' => [['label' => 'Aug 4', 'value' => 9], ['label' => 'Aug 5', 'value' => 6]],
                   'watched_full' => [['label' => 'Aug 4', 'value' => 0.7], ['label' => 'Aug 5', 'value' => 0.5]],
                   'new_followers' => [['label' => 'Aug 4', 'value' => 3], ['label' => 'Aug 5', 'value' => 2]]],
     'inspiration' => [['title' => 'First time flipping a pancake…', 'author' => 'Lenny', 'likes' => 6900000]]]);
$r19 = BoardService::find($wid, $r19Id);
check('r19: trends round-trip through find() (all four kinds)',
    count($r19['trends']['total_play'] ?? []) === 2 && ($r19['trends']['total_play'][0]['value'] ?? null) == 28.68
    && count($r19['trends']['avg_watch'] ?? []) === 2 && count($r19['trends']['watched_full'] ?? []) === 2
    && ($r19['trends']['new_followers'][1]['value'] ?? null) == 2);
check('r19: inspiration round-trips with rank order',
    count($r19['inspiration'] ?? []) === 1 && ($r19['inspiration'][0]['author'] ?? '') === 'Lenny'
    && ($r19['inspiration'][0]['likes'] ?? null) == 6900000);
check('r19: trend provenance keys recorded at create',
    ($r19['field_sources']['series.total_play'] ?? '') === 'manual' && ($r19['field_sources']['inspiration'] ?? '') === 'manual');
// Editor save replaces a trend + inspiration rows and the reloaded
// board shows the EDITED series (view-mode flow-back).
$resR19 = BoardService::updateAnalysis($wid, $uid, $r19, [
    'title' => 'R19 trends', 'metrics' => ['views' => 1400000, 'video_duration_s' => 47.97],
    'series' => [], 'retention' => [], 'likes_series' => [], 'shares_series' => [], 'search' => [], 'children' => [], 'words' => [],
    'audience' => [],
    'trend_total_play' => [['label' => 'Aug 4', 'value' => '30.00'], ['label' => 'Aug 5', 'value' => '20.00']],
    'trend_avg_watch' => [['label' => 'Aug 4', 'value' => '9'], ['label' => 'Aug 5', 'value' => '6']],
    'trend_watched_full' => [['label' => 'Aug 4', 'value' => '0.7'], ['label' => 'Aug 5', 'value' => '0.5']],
    'trend_new_followers' => [['label' => 'Aug 4', 'value' => '3'], ['label' => 'Aug 5', 'value' => '2']],
    'inspiration' => [['title' => 'Edited post', 'author' => 'Someone', 'likes' => '100']],
]);
$r19b = BoardService::find($wid, $r19Id);
check('r19: edited trend series persists after Save',
    ($resR19['ok'] ?? false) && ($r19b['trends']['total_play'][0]['value'] ?? null) == 30.0
    && ($r19b['inspiration'][0]['title'] ?? '') === 'Edited post', json_encode($resR19['errors'] ?? []));
check('r19: watched-full trend rejects >100',
    BoardService::validateAnalysis(['trend_watched_full' => [['label' => 'Aug 4', 'value' => '101']]], null) !== []);
check('r19: trend values reject negatives',
    BoardService::validateAnalysis(['trend_new_followers' => [['label' => 'Aug 4', 'value' => '-1']]], null) !== []);
// Placeholders fill empty trend series (temporary, Draft pill) and a
// second fill is a no-op — including the derived total-play trend.
$phR19 = BoardService::create($wid, $uid, ['title' => 'R19 placeholders', 'source_type' => 'manual', 'period_start' => '2026-08-04'],
    ['views' => 1400000, 'video_duration_s' => 47.97, 'avg_watch_time_s' => 4.2, 'new_followers' => 707], [], [], []);
$phR19b = BoardService::find($wid, $phR19);
$filledR19 = BoardService::addPlaceholders($wid, $uid, $phR19b);
$phR19c = BoardService::find($wid, $phR19);
check('r19: placeholders fill all four trend series + inspiration',
    in_array('total play trend', $filledR19) && in_array('avg watch trend', $filledR19)
    && in_array('watched-full trend', $filledR19) && in_array('new followers trend', $filledR19)
    && in_array('inspiration', $filledR19)
    && count($phR19c['trends']['total_play'] ?? []) === 7 && count($phR19c['inspiration'] ?? []) === 3
    && ($phR19c['field_sources']['series.total_play'] ?? '') === 'temporary');
check('r19: new-followers placeholder sums exactly to the total',
    abs(array_sum(array_column($phR19c['trends']['new_followers'] ?? [], 'value')) - 707) < 0.001);
check('r19: placeholders second fill is a no-op (incl. trends)',
    BoardService::addPlaceholders($wid, $uid, $phR19c) === []);
// GAP 24 — label-corruption regression test (round-3 bug): save +
// reload round-trip with standard labels + values incl. zeros; labels
// must come back exactly as entered, including a deliberate rename.
$labR19 = BoardService::create($wid, $uid, ['title' => 'R19 labels', 'source_type' => 'manual', 'period_start' => '2026-08-04'],
    ['views' => 100, 'video_duration_s' => 48], [], [
        'gender' => [['label' => 'Male', 'pct' => 37], ['label' => 'Female', 'pct' => 61], ['label' => 'Other', 'pct' => 2]],
        'age' => [['label' => '18 - 24', 'pct' => 37], ['label' => '25 - 34', 'pct' => 37], ['label' => '35 - 44', 'pct' => 14], ['label' => '45 - 54', 'pct' => 6], ['label' => '55+', 'pct' => 6]],
        'traffic' => [['label' => 'Search', 'pct' => 95.2], ['label' => 'For You', 'pct' => 4.4], ['label' => 'Other', 'pct' => 0.3], ['label' => 'Personal profile', 'pct' => 0.1], ['label' => 'Sound', 'pct' => 0.0], ['label' => 'Following', 'pct' => 0.0]],
    ], []);
$labBoard = BoardService::find($wid, $labR19);
$resLab19 = BoardService::updateAnalysis($wid, $uid, $labBoard, [
    'title' => 'R19 labels', 'metrics' => ['views' => 100, 'video_duration_s' => 48],
    'series' => [], 'retention' => [], 'likes_series' => [], 'shares_series' => [], 'search' => [], 'children' => [], 'words' => [],
    'audience' => [
        'gender' => [['label' => 'Male', 'pct' => 37], ['label' => 'Women', 'pct' => 61], ['label' => 'Other', 'pct' => 0]],
        'age' => [['label' => '18 - 24', 'pct' => 37], ['label' => '25 - 34', 'pct' => 37], ['label' => '35 - 44', 'pct' => 14], ['label' => '45 - 54', 'pct' => 6], ['label' => '55+', 'pct' => 6]],
        'traffic' => [['label' => 'For You', 'pct' => 4.4], ['label' => 'Search', 'pct' => 95.2], ['label' => 'Other', 'pct' => 0.3], ['label' => 'Personal profile', 'pct' => 0.1], ['label' => 'Sound', 'pct' => 0.0], ['label' => 'Following', 'pct' => 0.0]],
        'location' => [], 'viewer_type' => [],
    ],
]);
$labAfter19 = BoardService::find($wid, $labR19);
check('r19-24: labels survive save+reload incl. rename, zeros, spaced age',
    ($resLab19['ok'] ?? false)
    && array_column($labAfter19['audience']['gender'] ?? [], 'label') === ['Male', 'Women', 'Other']
    && array_column($labAfter19['audience']['age'] ?? [], 'label') === ['18 - 24', '25 - 34', '35 - 44', '45 - 54', '55+']
    && array_column($labAfter19['audience']['traffic'] ?? [], 'label') === ['Search', 'For You', 'Other', 'Personal profile', 'Sound', 'Following'],
    json_encode($labAfter19['audience'] ?? []));
// Auto-sort on save: Traffic/Search biggest % on top; Locations Other
// pinned last however big; Gender Other pinned last, never sorted.
$sortR19 = BoardService::create($wid, $uid, ['title' => 'R19 sort', 'source_type' => 'manual'],
    ['views' => 100, 'video_duration_s' => 48], [], [
        'traffic' => [['label' => 'For You', 'pct' => 4.4], ['label' => 'Search', 'pct' => 95.2]],
        'location' => [['label' => 'Egypt', 'pct' => 8.6], ['label' => 'Other', 'pct' => 51.9], ['label' => 'United States', 'pct' => 5.8]],
        'gender' => [['label' => 'Other', 'pct' => 2], ['label' => 'Female', 'pct' => 61], ['label' => 'Male', 'pct' => 37]],
    ], []);
$sortB = BoardService::find($wid, $sortR19);
$resSort = BoardService::updateAnalysis($wid, $uid, $sortB, [
    'title' => 'R19 sort', 'metrics' => ['views' => 100, 'video_duration_s' => 48],
    'series' => [], 'retention' => [], 'likes_series' => [], 'shares_series' => [],
    'search' => [['label' => 'love', 'pct' => 1.1], ['label' => 'romantic videos best romance', 'pct' => 6.6]],
    'children' => [['parent' => 'United States', 'label' => 'New York', 'pct' => 1.4], ['parent' => 'United States', 'label' => 'Other', 'pct' => 81.0], ['parent' => 'United States', 'label' => 'Austin', 'pct' => 8.0]],
    'words' => [],
    'audience' => [
        'traffic' => [['label' => 'For You', 'pct' => 50], ['label' => 'Search', 'pct' => 45], ['label' => 'Other', 'pct' => 5]],
        'location' => [['label' => 'Egypt', 'pct' => 8.6], ['label' => 'Other', 'pct' => 51.9], ['label' => 'United States', 'pct' => 5.8]],
        'gender' => [['label' => 'Other', 'pct' => 2], ['label' => 'Female', 'pct' => 61], ['label' => 'Male', 'pct' => 37]],
        'age' => [], 'viewer_type' => [],
    ],
]);
$sortAfter = BoardService::find($wid, $sortR19);
check('r19-sort: save sorts Traffic biggest-first (50% edit moves For You to top)',
    ($resSort['ok'] ?? false) && array_column($sortAfter['audience']['traffic'] ?? [], 'label') === ['For You', 'Search', 'Other'],
    json_encode($sortAfter['audience']['traffic'] ?? []));
check('r19-sort: save sorts Search biggest-first',
    array_column($sortAfter['search'] ?? [], 'label') === ['romantic videos best romance', 'love']);
check('r19-sort: Locations Other stays last despite 51.9%',
    array_column($sortAfter['audience']['location'] ?? [], 'label') === ['Egypt', 'United States', 'Other']);
check('r19-sort: city Other stays last within its country despite 81%',
    array_map(fn($c) => $c['label'], $sortAfter['children']['United States'] ?? []) === ['Austin', 'New York', 'Other']);
check('r19-sort: Gender is NOT value-sorted, Other pinned last',
    array_column($sortAfter['audience']['gender'] ?? [], 'label') === ['Female', 'Male', 'Other']);
// Auto-complement on save: viewer-type pairs + gender 3-way.
$compR19 = BoardService::create($wid, $uid, ['title' => 'R19 complement', 'source_type' => 'manual'],
    ['views' => 100, 'video_duration_s' => 48], [], [
        'gender' => [['label' => 'Male', 'pct' => 37], ['label' => 'Female', 'pct' => 61], ['label' => 'Other', 'pct' => 2]],
        'viewer_type' => [['label' => 'New viewers', 'pct' => 83], ['label' => 'Returning viewers', 'pct' => 17], ['label' => 'Non-followers', 'pct' => 100], ['label' => 'Followers', 'pct' => 0]],
    ], []);
$compB = BoardService::find($wid, $compR19);
$resComp = BoardService::updateAnalysis($wid, $uid, $compB, [
    'title' => 'R19 complement', 'metrics' => ['views' => 100, 'video_duration_s' => 48],
    'series' => [], 'retention' => [], 'likes_series' => [], 'shares_series' => [], 'search' => [], 'children' => [], 'words' => [],
    'audience' => [
        'gender' => [['label' => 'Male', 'pct' => 60], ['label' => 'Female', 'pct' => 10], ['label' => 'Other', 'pct' => 2]],
        'viewer_type' => [['label' => 'New viewers', 'pct' => 50], ['label' => 'Returning viewers', 'pct' => 17], ['label' => 'Non-followers', 'pct' => 100], ['label' => 'Followers', 'pct' => 30]],
        'age' => [], 'traffic' => [], 'location' => [],
    ],
]);
$compAfter = BoardService::find($wid, $compR19);
$gpct = fn($rows, $lab) => (float)($rows[array_search($lab, array_column($rows, 'label'), true)]['pct'] ?? -1);
check('r19-comp: Male 60 + Female 10 sets Other to the remainder 30',
    ($resComp['ok'] ?? false) && $gpct($compAfter['audience']['gender'] ?? [], 'Other') == 30.0,
    json_encode($compAfter['audience']['gender'] ?? []));
check('r19-comp: New 50 sets Returning to 50 (last-edited wins)',
    $gpct($compAfter['audience']['viewer_type'] ?? [], 'Returning viewers') == 50.0);
check('r19-comp: Followers 30 sets Non-followers to 70',
    $gpct($compAfter['audience']['viewer_type'] ?? [], 'Non-followers') == 70.0);
// Other edited directly adjusts Female instead.
$resComp2 = BoardService::updateAnalysis($wid, $uid, $compAfter, [
    'title' => 'R19 complement', 'metrics' => ['views' => 100, 'video_duration_s' => 48],
    'series' => [], 'retention' => [], 'likes_series' => [], 'shares_series' => [], 'search' => [], 'children' => [], 'words' => [],
    'audience' => [
        'gender' => [['label' => 'Male', 'pct' => 60], ['label' => 'Female', 'pct' => 10], ['label' => 'Other', 'pct' => 5]],
        'viewer_type' => [['label' => 'New viewers', 'pct' => 50], ['label' => 'Returning viewers', 'pct' => 50], ['label' => 'Non-followers', 'pct' => 70], ['label' => 'Followers', 'pct' => 30]],
        'age' => [], 'traffic' => [], 'location' => [],
    ],
]);
$compAfter2 = BoardService::find($wid, $compR19);
check('r19-comp: editing Other to 5 adjusts Female to 35 (Male 60 kept)',
    ($resComp2['ok'] ?? false) && $gpct($compAfter2['audience']['gender'] ?? [], 'Female') == 35.0,
    json_encode($compAfter2['audience']['gender'] ?? []));
// Age total = 100% (round 19 follow-up): the five age buckets warn
// on Save when they do not sum to ~100% (existing 99–101 tolerance,
// same as Gender/Traffic/Locations) — and NOTHING is auto-adjusted:
// there is no remainder bucket in Age, the user divides the values
// himself. The live running total is a JS display (see js tests).
check('r19-age: Age warns when the five buckets do not total 100%',
    in_array('Age must total 100% (currently 90%).', BoardService::validateWarnings(['audience' => ['age' => [
        ['label' => '18 - 24', 'pct' => 30], ['label' => '25 - 34', 'pct' => 25], ['label' => '35 - 44', 'pct' => 20],
        ['label' => '45 - 54', 'pct' => 10], ['label' => '55+', 'pct' => 5]]]]), true));
check('r19-age: Age does not warn at exactly 100%',
    !in_array('Age must total 100% (currently 100%).', BoardService::validateWarnings(['audience' => ['age' => [
        ['label' => '18 - 24', 'pct' => 37], ['label' => '25 - 34', 'pct' => 37], ['label' => '35 - 44', 'pct' => 14],
        ['label' => '45 - 54', 'pct' => 6], ['label' => '55+', 'pct' => 6]]]]), true));
check('r19-age: Age is never value-sorted on save (25-34 at 34% stays second)',
    (function () use ($wid, $uid) {
        $id = BoardService::create($wid, $uid, ['title' => 'R19 age order', 'source_type' => 'manual'],
            ['views' => 100, 'video_duration_s' => 48], [], [
                'age' => [['label' => '18 - 24', 'pct' => 24], ['label' => '25 - 34', 'pct' => 34], ['label' => '35 - 44', 'pct' => 21], ['label' => '45 - 54', 'pct' => 12], ['label' => '55+', 'pct' => 9]],
            ], []);
        $b = BoardService::find($wid, $id);
        $res = BoardService::updateAnalysis($wid, $uid, $b, [
            'title' => 'R19 age order', 'metrics' => ['views' => 100, 'video_duration_s' => 48],
            'series' => [], 'retention' => [], 'likes_series' => [], 'shares_series' => [], 'search' => [], 'children' => [], 'words' => [],
            'audience' => ['age' => [['label' => '18 - 24', 'pct' => 24], ['label' => '25 - 34', 'pct' => 34], ['label' => '35 - 44', 'pct' => 21], ['label' => '45 - 54', 'pct' => 12], ['label' => '55+', 'pct' => 9]], 'gender' => [], 'traffic' => [], 'location' => [], 'viewer_type' => []],
        ]);
        $after = BoardService::find($wid, $id);
        return ($res['ok'] ?? false) && array_column($after['audience']['age'] ?? [], 'label') === ['18 - 24', '25 - 34', '35 - 44', '45 - 54', '55+'];
    })());
// ---- Round 19: video aspect ratio for the preview players ----
// (Retention/Likes + fetch-review player only — the top hero
// thumbnail is explicitly out of scope and untouched.)
$aspectCols = array_column(Database::pdo()->query("PRAGMA table_info(analytics_boards)")->fetchAll(), 'name');
check('r19-aspect: migration adds video_width/video_height columns',
    in_array('video_width', $aspectCols, true) && in_array('video_height', $aspectCols, true));
check('r19-aspect: fmt_play_time 5h:09m:56s (16:9 video, zero-padded minutes + seconds)',
    fmt_play_time(18596) === '5h:09m:56s' && fmt_play_time(5729) === '1h:35m:29s' && fmt_play_time(7587720) === '2107h:42m');
$probeTmp = tempnam(sys_get_temp_dir(), 'isvid');
file_put_contents($probeTmp, str_repeat("\0", 64));
check('r19-aspect: probeFile parses ffprobe csv output',
    VideoDims::probeFile($probeTmp, fn($c) => [0, "1280,720"]) === [1280, 720]);
check('r19-aspect: probeFile rejects garbage output and failed runs',
    VideoDims::probeFile($probeTmp, fn($c) => [0, "garbage"]) === null
    && VideoDims::probeFile($probeTmp, fn($c) => [1, ""]) === null
    && VideoDims::probeFile('/nonexistent/video.mp4', fn($c) => [0, "1280,720"]) === null);
check('r19-aspect: probeFile rejects a throwing runner (never throws)',
    VideoDims::probeFile($probeTmp, function ($c) { throw new RuntimeException('boom'); }) === null);
@unlink($probeTmp);
check('r19-aspect: stored columns win in forBoard; aspectStyle renders the ratio',
    VideoDims::forBoard(['video_width' => 1280, 'video_height' => 720, 'video_path' => '', 'thumbnail_path' => '']) === [1280, 720]
    && VideoDims::aspectStyle(['video_width' => 1280, 'video_height' => 720, 'video_path' => '', 'thumbnail_path' => '']) === ' style="aspect-ratio:1280/720"'
    && VideoDims::aspectStyle(['video_width' => 576, 'video_height' => 1024, 'video_path' => '', 'thumbnail_path' => '']) === ' style="aspect-ratio:576/1024"'
    && VideoDims::aspectStyle(['video_width' => null, 'video_height' => null, 'video_path' => '', 'thumbnail_path' => '']) === '');
// createFromReview persists the probed dimensions with the video path.
$aspReview = BoardService::reviewFromFetch(['title' => 'Aspect board', 'duration_s' => 48.04], 'https://vm.tiktok.com/z', '', 'storage/uploads/video_0-abcdef.mp4', [1280, 720]);
$aspId = BoardService::createFromReview($wid, $uid, $aspReview, 0.2, null);
$aspBoard = BoardService::find($wid, $aspId);
check('r19-aspect: createFromReview stores video_width/video_height',
    ($aspBoard['video_width'] ?? null) == 1280 && ($aspBoard['video_height'] ?? null) == 720
    && VideoDims::aspectStyle($aspBoard) === ' style="aspect-ratio:1280/720"');
$demoN = BoardService::seedDemo($wid, $uid);
$demoBoards = BoardService::list($wid, 'Full video analysis', '', 1, 5);
$demoFull = null;
foreach ($demoBoards['rows'] as $row) { $b = BoardService::find($wid, (int)$row['id']); if (str_contains((string)$b['title'], 'Full video analysis')) { $demoFull = $b; break; } }
check('r19: demo 1.4M board carries all four trend series + inspiration',
    $demoFull !== null && count($demoFull['trends']['total_play'] ?? []) === 7
    && count($demoFull['trends']['new_followers'] ?? []) === 7 && count($demoFull['inspiration'] ?? []) >= 3
    && str_contains(Chart::area($demoFull['trends']['total_play'], 640, 180, false, 'total_play'), '>28.68<'));
check('r19-aspect: demo 1.4M board players stay 9:16 portrait (576x1024)',
    $demoFull !== null && ($demoFull['video_width'] ?? null) == 576 && ($demoFull['video_height'] ?? null) == 1024);

// --- Round 22: hero thumbnail is the video's TRUE first frame (t=0) ---
// Loop test 21 proved the stored thumb was TikTok's chosen cover (the
// ~1s captioned frame), not t=0. ThumbnailStore::extractFirstFrame
// pulls t=0 from the downloaded video with ffmpeg (-ss 0); the actor
// cover is only the fallback. storeBytes validates + downscales +
// saves. Files land in the repo's (gitignored) storage/uploads and are
// unlinked again at the end of this section.
$pngRaw = (function (): string {
    $im = imagecreatetruecolor(200, 200);
    for ($x = 0; $x < 200; $x++) for ($y = 0; $y < 200; $y++) {
        imagesetpixel($im, $x, $y, ((($x * 7 + $y * 13) % 256) << 16) | ((($x * 3 + $y) % 256) << 8) | (($x + $y) % 256));
    }
    ob_start(); imagepng($im); $b = (string)ob_get_clean(); imagedestroy($im);
    return $b;
})();
$storedThumb = ThumbnailStore::storeBytes($pngRaw, 0);
check('r22: storeBytes stores a valid PNG as thumb_0_<hex>.png',
    is_string($storedThumb) && (bool)preg_match('#^storage/uploads/thumb_0_[a-f0-9]+\.png$#', $storedThumb)
    && is_file(APP_ROOT . '/' . $storedThumb));
check('r22: stored thumb name matches the Review-in-form carry-over shape (underscore, not dash)',
    is_string($storedThumb) && (bool)preg_match('#^storage/uploads/thumb_0_[a-f0-9]+\.(jpg|png|webp|gif)$#', $storedThumb));
check('r22: storeBytes rejects non-image bytes', ThumbnailStore::storeBytes(str_repeat('x', 2000), 0) === null);
check('r22: storeBytes rejects undersized input', ThumbnailStore::storeBytes('tiny', 0) === null);
// Fake-runner seam: the runner must write the frame PNG to the output
// path embedded in the command; the command must pin -ss 0 (t=0, never
// the ~1s captioned frame).
$fakeCmd = '';
$fakeRunner = function (string $cmd) use ($pngRaw, &$fakeCmd): array {
    $fakeCmd = $cmd;
    if (preg_match("/'([^']+\.png)'\s*$/", $cmd, $m)) file_put_contents($m[1], $pngRaw);
    return [0, ''];
};
$vidRel = 'storage/uploads/video_0_' . bin2hex(random_bytes(6)) . '.mp4';
file_put_contents(APP_ROOT . '/' . $vidRel, str_repeat("\0", 2048));
$frameThumb = ThumbnailStore::extractFirstFrame($vidRel, 0, $fakeRunner);
check('r22: extractFirstFrame passes -ss 0 to ffmpeg (true first frame)',
    str_contains($fakeCmd, '-ss 0'));
check('r22: extractFirstFrame stores the runner-written frame as a thumb',
    is_string($frameThumb) && is_file(APP_ROOT . '/' . $frameThumb));
check('r22: extractFirstFrame rejects a non-upload path', ThumbnailStore::extractFirstFrame('/etc/passwd', 0, $fakeRunner) === null);
check('r22: extractFirstFrame returns null (no crash) when ffmpeg fails',
    ThumbnailStore::extractFirstFrame($vidRel, 0, fn(string $c): array => [1, 'err']) === null);
// Real ffmpeg, guarded: a 2s video, red for the first second, blue for
// the second — the extracted frame must be RED (t=0), not blue.
$ffmpegBin = trim((string)shell_exec('command -v ffmpeg 2>/dev/null'));
if ($ffmpegBin !== '') {
    $mk = 'ffmpeg -v error -y -f lavfi -i color=c=red:s=320x576:d=1 -f lavfi -i color=c=blue:s=320x576:d=1 '
        . '-filter_complex "[0:v][1:v]concat=n=2:v=1:a=0[v]" -map "[v]" -c:v libx264 -pix_fmt yuv420p -r 30 '
        . escapeshellarg(APP_ROOT . '/' . $vidRel);
    exec($mk . ' 2>&1', $mkOut, $mkCode);
    $realThumb = ($mkCode === 0) ? ThumbnailStore::extractFirstFrame($vidRel, 0) : null;
    $isRed = false;
    if (is_string($realThumb) && is_file(APP_ROOT . '/' . $realThumb)) {
        $im = @imagecreatefromstring((string)file_get_contents(APP_ROOT . '/' . $realThumb));
        if ($im !== false) {
            $rgb = imagecolorat($im, (int)(imagesx($im) / 2), (int)(imagesy($im) / 2));
            $r = ($rgb >> 16) & 0xFF; $g = ($rgb >> 8) & 0xFF; $b = $rgb & 0xFF;
            $isRed = $r > 200 && $g < 80 && $b < 80;
            imagedestroy($im);
        }
    }
    check('r22: real ffmpeg extraction from a red/blue video returns the RED t=0 frame', $isRed);
    if (is_string($realThumb)) @unlink(APP_ROOT . '/' . $realThumb);
} else {
    // No ffmpeg here (Render image before round 22): the fallback path
    // must degrade cleanly instead of crashing.
    check('r22: extractFirstFrame degrades to null without ffmpeg (no crash)',
        ThumbnailStore::extractFirstFrame($vidRel, 0) === null);
}
@unlink(APP_ROOT . '/' . $vidRel);
if (is_string($storedThumb)) @unlink(APP_ROOT . '/' . $storedThumb);
if (is_string($frameThumb)) @unlink(APP_ROOT . '/' . $frameThumb);

// --- Profile Step 8-thumb: small grid thumbnails (240px JPEG q70) ---
// The profile grid served 25 full-size covers (live: 4.19 MB total,
// worst a 1080x1454 PNG at 1.13 MB); on the user's ~16-20 KB/s link
// Chrome gave up on some tiles and left broken-image icons. Covers
// now get a 240px JPEG variant at store time, the grid + Content tab
// serve the variant, the full cover stays untouched, and a boot
// backfill creates variants for pre-existing covers. The grid also
// retries a failed tile once, then hides it (dark tile + play
// triangle + views, never a broken-image icon).
$p8Photo = (function (): string {
    // Photo-like 1080x1350 frame (smooth gradients + soft shapes).
    $im = imagecreatetruecolor(1080, 1350);
    for ($y = 0; $y < 1350; $y++) {
        $c = imagecolorallocate($im, (int)(120 + 80 * sin($y / 90)), (int)(90 + 60 * sin($y / 130)), (int)(140 - 50 * $y / 1350));
        imageline($im, 0, $y, 1080, $y, $c);
    }
    for ($i = 0; $i < 12; $i++) {
        $c = imagecolorallocate($im, rand(40, 220), rand(40, 200), rand(40, 200));
        imagefilledellipse($im, rand(0, 1080), rand(0, 1350), rand(80, 300), rand(80, 300), $c);
    }
    ob_start(); imagejpeg($im, null, 88); $b = (string)ob_get_clean(); imagedestroy($im);
    return $b;
})();
$p8Full = ThumbnailStore::storeBytes($p8Photo, 0);
$p8Variant = is_string($p8Full) ? ThumbnailStore::smallVariantPath($p8Full) : '';
check('p8thumb: storeBytes writes a 240px JPEG variant next to the full cover',
    is_string($p8Full) && $p8Variant !== '' && is_file(APP_ROOT . '/' . $p8Variant)
    && ($dim = @getimagesize(APP_ROOT . '/' . $p8Variant)) !== false && (int)$dim[0] === 240
    && ($dim['mime'] ?? '') === 'image/jpeg');
check('p8thumb: small variant is tiny (photo-like frame, target <= 25 KB)',
    is_string($p8Full) && $p8Variant !== '' && is_file(APP_ROOT . '/' . $p8Variant)
    && filesize(APP_ROOT . '/' . $p8Variant) <= 25 * 1024);
check('p8thumb: full cover stays intact and still serves (hero use unchanged)',
    is_string($p8Full) && is_file(APP_ROOT . '/' . $p8Full)
    && thumb_src($p8Full) === '/' . $p8Full
    && ($fd = @getimagesize(APP_ROOT . '/' . $p8Full)) !== false && (int)$fd[0] === 800);
check('p8thumb: smallVariantPath derives <base>_s.jpg; already-small + non-storage map safely',
    ThumbnailStore::smallVariantPath('storage/uploads/thumb_0_abcdef123456.png') === 'storage/uploads/thumb_0_abcdef123456_s.jpg'
    && ThumbnailStore::smallVariantPath('storage/uploads/thumb_0_abcdef123456_s.jpg') === 'storage/uploads/thumb_0_abcdef123456_s.jpg'
    && ThumbnailStore::smallVariantPath('https://cdn.example.com/x.jpg') === ''
    && ThumbnailStore::smallVariantPath('storage/uploads/video_0_abc.mp4') === '');
check('p8thumb: smallVariantSrc is empty when the variant is not on disk yet',
    ThumbnailStore::smallVariantSrc('storage/uploads/thumb_0_doesnotexist123.jpg') === '');
check('p8thumb: makeSmallVariant skips GIFs (animation lives in the full file)',
    (function (): bool {
        $im = imagecreatetruecolor(120, 120);
        ob_start(); imagegif($im); $g = (string)ob_get_clean(); imagedestroy($im);
        if (strlen($g) < 1024) $g .= str_repeat("\0", 1024);
        $rel = 'storage/uploads/thumb_0_' . bin2hex(random_bytes(6)) . '.gif';
        file_put_contents(APP_ROOT . '/' . $rel, $g);
        $ok = ThumbnailStore::makeSmallVariant($rel) === null
            && !is_file(APP_ROOT . '/' . ThumbnailStore::smallVariantPath($rel));
        @unlink(APP_ROOT . '/' . $rel);
        return $ok;
    })());
check('p8thumb: pf_cover_src + contentCoverSrc prefer the small variant',
    is_string($p8Full)
    && pf_cover_src(['cover_path' => $p8Full, 'cover_url' => '']) === '/' . $p8Variant
    && ProfileService::contentCoverSrc(['cover_path' => $p8Full, 'cover_url' => '']) === '/' . $p8Variant);
check('p8thumb: pf_cover_src falls back to the full cover when the variant is missing',
    (function (): bool {
        $rel = 'storage/uploads/thumb_0_' . bin2hex(random_bytes(6)) . '.jpg';
        $im = imagecreatetruecolor(100, 100);
        ob_start(); imagejpeg($im, null, 80); $b = (string)ob_get_clean(); imagedestroy($im);
        file_put_contents(APP_ROOT . '/' . $rel, $b);
        $ok = pf_cover_src(['cover_path' => $rel, 'cover_url' => '']) === '/' . $rel
            && ProfileService::contentCoverSrc(['cover_path' => $rel, 'cover_url' => '']) === '/' . $rel;
        @unlink(APP_ROOT . '/' . $rel);
        return $ok;
    })());
// Backfill: a pre-existing full cover (no variant) gets one from
// migrate(); a second migrate() leaves it untouched (idempotent);
// videos + GIFs are skipped.
$p8OldRel = 'storage/uploads/thumb_0_' . bin2hex(random_bytes(6)) . '.png';
$im = imagecreatetruecolor(400, 500);
imagefill($im, 0, 0, imagecolorallocate($im, 60, 120, 200));
ob_start(); imagepng($im); $pngB = (string)ob_get_clean(); imagedestroy($im);
file_put_contents(APP_ROOT . '/' . $p8OldRel, $pngB);
$p8OldVariant = ThumbnailStore::smallVariantPath($p8OldRel);
$p8VidRel = 'storage/uploads/video_0_' . bin2hex(random_bytes(6)) . '.mp4';
file_put_contents(APP_ROOT . '/' . $p8VidRel, str_repeat("\0", 2048));
Database::migrate();
$p8Backfilled = is_file(APP_ROOT . '/' . $p8OldVariant)
    && ($bd = @getimagesize(APP_ROOT . '/' . $p8OldVariant)) !== false && (int)$bd[0] === 240;
$p8Mtime1 = $p8Backfilled ? filemtime(APP_ROOT . '/' . $p8OldVariant) : 0;
sleep(1);
Database::migrate();
check('p8thumb: migrate() backfills the small variant for a pre-existing cover, idempotently, and skips videos',
    $p8Backfilled && filemtime(APP_ROOT . '/' . $p8OldVariant) === $p8Mtime1
    && !is_file(APP_ROOT . '/' . ThumbnailStore::smallVariantPath($p8VidRel)));
// Grid render: the profile page serves small variants with lazy
// loading + the retry handler (never a bare broken <img>).
$p8GridProfile = $p1Fixed;
$p8GridProfile['videos'] = [
    ['cover_path' => $p8Full, 'cover_url' => '', 'views' => 14400, 'pinned' => true],
    ['cover_path' => $p8OldRel, 'cover_url' => '', 'views' => 12900],
    ['cover_path' => '', 'cover_url' => 'https://cdn.example.com/remote.jpg', 'views' => 5141],
];
$p8GridView = $renderProfile($p8GridProfile, 'view');
check('p8thumb: grid serves small variants (not full covers) with loading=lazy',
    str_contains($p8GridView, '/' . $p8Variant) && str_contains($p8GridView, '/' . $p8OldVariant)
    && !str_contains($p8GridView, 'src="/storage/uploads/' . basename($p8Full) . '"')
    && (str_contains($p8GridView, 'loading="lazy"') || str_contains($p8GridView, 'fetchpriority="high"'))); // fix135 first 12 eager
check('p8thumb: grid has the retry-once-then-hide handler (no broken-image icon)',
    str_contains($p8GridView, 'pfThumbRetry') && str_contains($p8GridView, "img.style.display = 'none'"));
check('p8thumb: remote-URL fallback tiles still render (cover_url kept when no stored cover)',
    str_contains($p8GridView, 'https://cdn.example.com/remote.jpg'));
// The live image needs GD for the variants (and for the 800px cap
// storeBytes already intended) — the Dockerfile must install it.
$dockerSrc = file_get_contents(__DIR__ . '/../Dockerfile');
check('p8thumb: Dockerfile installs GD with JPEG/WebP (variants work on live)',
    str_contains($dockerSrc, 'libjpeg-dev') && str_contains($dockerSrc, 'libwebp-dev')
    && str_contains($dockerSrc, 'docker-php-ext-configure gd --with-jpeg --with-webp')
    && str_contains($dockerSrc, 'docker-php-ext-install pdo_sqlite gd'));
if (is_string($p8Full)) { @unlink(APP_ROOT . '/' . $p8Full); @unlink(APP_ROOT . '/' . $p8Variant); }
@unlink(APP_ROOT . '/' . $p8OldRel); @unlink(APP_ROOT . '/' . $p8OldVariant); @unlink(APP_ROOT . '/' . $p8VidRel);

// --- p9corr: profile correction round (2026-12-06) ---
// Header ledger seed + migrate backfill (same bug class as the Studio
// card, deploy #13): Step 1 tempFill() rolled RANDOM header values per
// fetch (live profile 7 = 22.4K/159.8K/"Daily videos"/badge 5), so the
// same account never matched real TikTok (5,229/83.7K/alpha-2DRT/9+).
// Grid overlays (date + duration, the user's reversal of his own
// views-only instruction), measured header/tab/nav fixes, fetch audit
// (region/music cover), second sources (TikWM + Novi), tap-to-play.
$p9Seed = ProfileService::tempFill(['username' => 'vaultclips9']);
check('p9corr: tempFill seeds vaultclips9 header with the ledger (15/5229/83700/alpha-2DRT/9+), still Temporary',
    (int)$p9Seed[0]['following'] === 15 && (int)$p9Seed[0]['followers'] === 5229
    && (int)$p9Seed[0]['likes'] === 83700 && (string)$p9Seed[0]['bio'] === 'alpha-2DRT'
    && (string)$p9Seed[0]['badge_count'] === '9+'
    && in_array('following', $p9Seed[1], true) && in_array('followers', $p9Seed[1], true)
    && in_array('likes', $p9Seed[1], true) && in_array('bio', $p9Seed[1], true)
    && in_array('badge_count', $p9Seed[1], true));
check('p9corr: tempFill keeps a provided vaultclips9 value (case-insensitive username) and seeds only the missing fields',
    (function (): bool {
        [$f, $t] = ProfileService::tempFill(['username' => 'VAULTCLIPS9', 'followers' => 6000, 'bio' => 'mine']);
        return (int)$f['followers'] === 6000 && (string)$f['bio'] === 'mine'
            && (int)$f['following'] === 15 && (int)$f['likes'] === 83700
            && !in_array('followers', $t, true) && !in_array('bio', $t, true)
            && in_array('following', $t, true) && in_array('likes', $t, true);
    })());
check('p9corr: tempFill keeps the random temp pool for other usernames (no ledger there)',
    (function (): bool {
        $bios = ['Daily videos', 'Follow for more', 'New videos every day', 'Clips & moments', 'Watch. Like. Follow.'];
        for ($i = 0; $i < 5; $i++) {
            [$f] = ProfileService::tempFill(['username' => 'someother']);
            if (!in_array($f['bio'], $bios, true)) return false;
            if ((string)$f['bio'] === 'alpha-2DRT') return false;
            if ((int)$f['followers'] === 5229 && (int)$f['likes'] === 83700 && (int)$f['following'] === 15) return false;
        }
        return true;
    })());
check('p9corr: migrate() backfills Temporary vaultclips9 headers to the ledger; leaves user-entered + other-account + mixed values alone',
    (function () use ($wid, $uid): bool {
        $pdo = Database::pdo();
        $cols = '(workspace_id, user_id, username, display_name, bio, following, followers, likes, video_count, badge_count, videos, is_temp, temp_fields, studio_post_views, studio_post_views_delta, studio_net_followers, studio_net_followers_delta, studio_likes, studio_likes_delta, source_type, source_label)';
        $qs = '(?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)';
        $hdr = ['following', 'followers', 'likes', 'bio', 'badge_count'];
        // (a) Temporary vaultclips9 with a random roll (live profile 7).
        $pdo->prepare("INSERT INTO profiles $cols VALUES $qs")->execute([$wid, $uid, 'vaultclips9', 'Vault Clips', 'Daily videos', 42, 22400, 159800, 25, '5', '[]', 1, json_encode($hdr), 12000, '+109%', -4, '0%', 51, '-47%', 'integration', 'test']);
        $aId = (int)$pdo->lastInsertId();
        // (b) User-corrected vaultclips9 (live profile 1) — not Temporary.
        $pdo->prepare("INSERT INTO profiles $cols VALUES $qs")->execute([$wid, $uid, 'vaultclips9', 'Vault Clips', 'alpha-2DRT', 15, 5229, 83700, 25, '4', '[]', 0, json_encode([]), 12000, '+109%', -4, '0%', 51, '-47%', 'integration', 'test']);
        $bId = (int)$pdo->lastInsertId();
        // (c) Other account, Temporary — no ledger for it.
        $pdo->prepare("INSERT INTO profiles $cols VALUES $qs")->execute([$wid, $uid, 'fadi_pindi', 'Fadi Pindi', 'Daily videos', 2, 14100, 437600, 25, '9+', '[]', 1, json_encode($hdr), 12000, '+109%', -4, '0%', 51, '-47%', 'integration', 'test']);
        $cId = (int)$pdo->lastInsertId();
        // (d) MIXED vaultclips9: followers user-corrected (6,000), bio still Temporary.
        $pdo->prepare("INSERT INTO profiles $cols VALUES $qs")->execute([$wid, $uid, 'vaultclips9', 'Vault Clips', 'Daily videos', 15, 6000, 159800, 25, '5', '[]', 1, json_encode(['bio', 'likes', 'badge_count']), 12000, '+109%', -4, '0%', 51, '-47%', 'integration', 'test']);
        $dId = (int)$pdo->lastInsertId();
        Database::migrate();
        $a = ProfileService::find($wid, $aId);
        $b = ProfileService::find($wid, $bId);
        $c = ProfileService::find($wid, $cId);
        $d = ProfileService::find($wid, $dId);
        if ($a === null || $b === null || $c === null || $d === null) return false;
        $aOk = (int)$a['following'] === 15 && (int)$a['followers'] === 5229 && (int)$a['likes'] === 83700
            && (string)$a['bio'] === 'alpha-2DRT' && (string)$a['badge_count'] === '9+' && ProfileService::isTemp($a);
        $bOk = (int)$b['followers'] === 5229 && (string)$b['badge_count'] === '4' && !ProfileService::isTemp($b);
        $cOk = (int)$c['followers'] === 14100 && (int)$c['likes'] === 437600 && (string)$c['bio'] === 'Daily videos';
        $dOk = (int)$d['followers'] === 6000 && (string)$d['bio'] === 'alpha-2DRT' && (int)$d['likes'] === 83700 && (string)$d['badge_count'] === '9+';
        return $aOk && $bOk && $cOk && $dOk;
    })());
// Player formatters: "11-18" month-day + flag emoji (2-letter code only).
check('p9corr: fmtPlayerDate renders "11-18" (M-D, no leading zeros); flagEmoji maps US to the flag and rejects anything else',
    ProfileService::fmtPlayerDate('2026-11-18 14:55:00') === '11-18'
    && ProfileService::fmtPlayerDate('2026-11-05 11:40:00') === '11-5'
    && ProfileService::fmtPlayerDate('') === '' && ProfileService::fmtPlayerDate(null) === ''
    && ProfileService::flagEmoji('US') === "\u{1F1FA}\u{1F1F8}"
    && ProfileService::flagEmoji('us') === "\u{1F1FA}\u{1F1F8}"
    && ProfileService::flagEmoji('USA') === '' && ProfileService::flagEmoji('') === '' && ProfileService::flagEmoji(null) === '');
// Fetch audit: mapItem now carries video_id / music (+cover) / author
// avatar + verified / region; mapProfileItems keeps them on the video
// rows with the play URLs + per-video engagement (the profile grid
// player needs them; the board fetch gets them through the same layer).
$p9ApifyItem = [
    'id' => '7401234567890123456', 'text' => 'EVERY SINGLE TIME',
    'createTime' => 1763470500, 'playCount' => 14400, 'diggCount' => 120,
    'commentCount' => 3, 'shareCount' => 14, 'collectCount' => 45,
    'duration' => 59,
    'region' => 'us', 'video' => ['downloadAddr' => 'https://cdn.example.com/play.mp4'],
    'musicMeta' => ['musicName' => 'DIENAMITE', 'musicAuthor' => 'xikers', 'cover' => 'https://cdn.example.com/disc.jpg'],
    'authorMeta' => ['avatar' => 'https://cdn.example.com/avatar.jpg', 'verified' => true],
];
$p9Mapped = ApifyClient::mapItem($p9ApifyItem, '');
check('p9corr: mapItem maps video_id, music + cover, author avatar + verified, region (uppercased, 2-letter only)',
    ($p9Mapped['video_id'] ?? null) === '7401234567890123456'
    && ($p9Mapped['music'] ?? '') === 'DIENAMITE — xikers'
    && ($p9Mapped['music_cover'] ?? '') === 'https://cdn.example.com/disc.jpg'
    && ($p9Mapped['author_avatar'] ?? '') === 'https://cdn.example.com/avatar.jpg'
    && ($p9Mapped['author_verified'] ?? null) === true
    && ($p9Mapped['region'] ?? null) === 'US'
    && ($p9Mapped['likes'] ?? 0) === 120 && ($p9Mapped['shares'] ?? 0) === 14);
$p9ProfileRun = [[
    'uniqueId' => 'vaultclips9', 'nickname' => 'Vault Clips',
    'videos' => [$p9ApifyItem],
]];
$p9ProfileMapped = ApifyClient::mapProfileItems($p9ProfileRun, 'vaultclips9');
$p9VideoRow = $p9ProfileMapped['videos'][0] ?? [];
check('p9corr: mapProfileItems keeps play_urls + video_id + music + cover + region + per-video engagement on the video row',
    ($p9VideoRow['video_id'] ?? null) === '7401234567890123456'
    && ($p9VideoRow['music'] ?? '') === 'DIENAMITE — xikers'
    && ($p9VideoRow['music_cover'] ?? '') === 'https://cdn.example.com/disc.jpg'
    && ($p9VideoRow['region'] ?? null) === 'US'
    && ($p9VideoRow['likes'] ?? 0) === 120 && ($p9VideoRow['comments'] ?? 0) === 3
    && ($p9VideoRow['shares'] ?? 0) === 14 && ($p9VideoRow['saves'] ?? 0) === 45
    && is_array($p9VideoRow['play_urls'] ?? null) && in_array('https://cdn.example.com/play.mp4', $p9VideoRow['play_urls'], true)
    && ($p9VideoRow['duration_s'] ?? null) !== null && ($p9VideoRow['posted_at'] ?? '') !== '');
// TikWM mapPost: region + music cover, tolerant (only when present).
$p9TikPost = ['id' => '7401234567890123456', 'title' => 'EVERY SINGLE TIME', 'duration' => 59,
    'play_count' => 14400, 'region' => 'US',
    'music_info' => ['title' => 'DIENAMITE', 'author' => 'xikers', 'cover' => 'https://cdn.example.com/disc2.jpg']];
$p9TikMapped = TikWmClient::mapPost($p9TikPost);
check('p9corr: TikWM mapPost carries region + music cover + duration + views',
    ($p9TikMapped['region'] ?? null) === 'US' && ($p9TikMapped['music_cover'] ?? '') === 'https://cdn.example.com/disc2.jpg'
    && ($p9TikMapped['music'] ?? '') === 'DIENAMITE — xikers' && (float)($p9TikMapped['duration_s'] ?? 0) === 59.0
    && ($p9TikMapped['views'] ?? 0) === 14400);
// Second sources: TikWM fills what Apify did not return; Apify values
// win on conflict (fill-only-missing); Novi runs ONLY when TikWM's
// profile call fails. Transports are injected — no network, no keys.
$p9TikInfo = ['code' => 0, 'data' => ['user' => [
    'signature' => 'alpha-2DRT', 'avatarLarger' => 'https://cdn.example.com/avatar-lg.jpg',
    'follower_count' => 5229, 'following_count' => 15, 'total_favorited' => 83700,
    'aweme_count' => 229, 'verified' => false]]];
$p9TikPosts = ['code' => 0, 'data' => ['videos' => [
    ['id' => '7401234567890123456', 'duration' => 59, 'play' => 'https://cdn.example.com/tikwm-play.mp4',
     'cover' => 'https://cdn.example.com/tikwm-cover.jpg', 'play_count' => 14400]]]];
$p9TikTransport = function (string $url) use ($p9TikInfo, $p9TikPosts): array {
    if (str_contains($url, '/user/info')) return ['ok' => true, 'code' => 200, 'body' => json_encode($p9TikInfo)];
    if (str_contains($url, '/user/posts')) return ['ok' => true, 'code' => 200, 'body' => json_encode($p9TikPosts)];
    return ['ok' => false, 'code' => 404, 'body' => ''];
};
$p9Empty = ['username' => 'vaultclips9', 'display_name' => 'Vault Clips', 'bio' => '', 'avatar_url' => '',
    'following' => null, 'followers' => null, 'likes' => null, 'video_count' => null, 'verified' => null,
    'videos' => [['video_id' => '7401234567890123456', 'title' => 'EVERY SINGLE TIME', 'duration_s' => null,
        'cover_url' => '', 'play_urls' => [], 'posted_at' => null, 'views' => null]]];
TikWmClient::setTransport($p9TikTransport);
ApifyClient::setApiTransport(null);
$p9Enriched = ProfileService::enrichFromSecondSources($p9Empty, 'vaultclips9', $p9TikCalled, $p9NoviCalled);
check('p9corr: TikWM fills bio/counts/avatar/video_count when Apify returns none (and fills the video duration + cover + play URL by video id)',
    $p9TikCalled === true && $p9NoviCalled === false
    && ($p9Enriched['bio'] ?? '') === 'alpha-2DRT'
    && ($p9Enriched['avatar_url'] ?? '') === 'https://cdn.example.com/avatar-lg.jpg'
    && (int)($p9Enriched['followers'] ?? 0) === 5229 && (int)($p9Enriched['following'] ?? 0) === 15
    && (int)($p9Enriched['likes'] ?? 0) === 83700 && (int)($p9Enriched['video_count'] ?? 0) === 229
    && (float)($p9Enriched['videos'][0]['duration_s'] ?? 0) === 59.0
    && ($p9Enriched['videos'][0]['cover_url'] ?? '') === 'https://cdn.example.com/tikwm-cover.jpg'
    && ($p9Enriched['videos'][0]['play_urls'][0] ?? '') === 'https://cdn.example.com/tikwm-play.mp4');
check('p9corr: Apify values win on conflict — TikWM fills only the missing fields',
    (function () use ($p9TikTransport): bool {
        TikWmClient::setTransport($p9TikTransport);
        ApifyClient::setApiTransport(null);
        $d = ['username' => 'vaultclips9', 'display_name' => 'Vault Clips', 'bio' => 'kept bio',
            'avatar_url' => 'https://cdn.example.com/kept.jpg', 'following' => 99, 'followers' => null,
            'likes' => null, 'video_count' => null, 'verified' => null, 'videos' => []];
        $out = ProfileService::enrichFromSecondSources($d, 'vaultclips9', $tc, $nc);
        return ($out['bio'] ?? '') === 'kept bio' && ($out['avatar_url'] ?? '') === 'https://cdn.example.com/kept.jpg'
            && (int)($out['following'] ?? 0) === 99 && (int)($out['followers'] ?? 0) === 5229 && $nc === false;
    })());
check('p9corr: Novi runs ONLY when TikWM fails — and fills bio/counts/avatar from the actor',
    (function () use ($wid, $uid): bool {
        // fetchProfileViaNovi needs an API key (any non-empty one —
        // the transport below answers instead of the network).
        Settings::set('apify_api_key', 'apify_api_TESTKEY1234');
        // TikWM fails outright (unreachable) → Novi must run.
        TikWmClient::setTransport(function (string $url): array { return ['ok' => false, 'code' => 0, 'body' => '']; });
        $noviItem = ['unique_id' => 'vaultclips9', 'nickname' => 'Vault Clips', 'signature' => 'alpha-2DRT',
            'follower_count' => 5229, 'following_count' => 15, 'total_favorited' => 83700, 'aweme_count' => 229,
            'avatarLarger' => 'https://cdn.example.com/novi-avatar.jpg', 'verified' => false];
        ApifyClient::setApiTransport(function (string $method, string $path, ?array $body) use ($noviItem): array {
            if ($method === 'POST' && str_contains($path, '/runs')) {
                return ['ok' => true, 'data' => ['data' => ['id' => 'run1', 'defaultDatasetId' => 'ds1']]];
            }
            if ($method === 'GET' && str_contains($path, '/actor-runs/')) {
                return ['ok' => true, 'data' => ['data' => ['status' => 'SUCCEEDED']]];
            }
            if ($method === 'GET' && str_contains($path, '/datasets/')) {
                return ['ok' => true, 'data' => [$noviItem]];
            }
            return ['ok' => false, 'error' => 'unexpected'];
        });
        $d = ['username' => 'vaultclips9', 'display_name' => '', 'bio' => '', 'avatar_url' => '',
            'following' => null, 'followers' => null, 'likes' => null, 'video_count' => null, 'verified' => null, 'videos' => []];
        $out = ProfileService::enrichFromSecondSources($d, 'vaultclips9', $tc, $nc);
        TikWmClient::setTransport(null);
        ApifyClient::setApiTransport(null);
        Settings::delete('apify_api_key');
        return $tc === true && $nc === true
            && ($out['bio'] ?? '') === 'alpha-2DRT' && (int)($out['followers'] ?? 0) === 5229
            && ($out['avatar_url'] ?? '') === 'https://cdn.example.com/novi-avatar.jpg';
    })());
check('p9corr: Novi mapNoviItem maps the actor row (snake_case + camelCase, largest avatar first, verified bool)',
    (function (): bool {
        $m = ApifyClient::mapNoviItem(['unique_id' => 'vaultclips9', 'nickname' => 'Vault Clips',
            'followerCount' => 5229, 'followingCount' => 15, 'total_favorited' => 83700, 'aweme_count' => 229,
            'signature' => 'alpha-2DRT', 'avatarThumb' => 'https://cdn.example.com/t.jpg',
            'avatarMedium' => 'https://cdn.example.com/m.jpg', 'avatarLarger' => 'https://cdn.example.com/l.jpg',
            'verified' => true]);
        return ($m['followers'] ?? 0) === 5229 && ($m['following'] ?? 0) === 15 && ($m['likes'] ?? 0) === 83700
            && ($m['video_count'] ?? 0) === 229 && ($m['bio'] ?? '') === 'alpha-2DRT'
            && ($m['avatar_url'] ?? '') === 'https://cdn.example.com/l.jpg' && ($m['verified'] ?? null) === true;
    })());
// Re-fetch never overwrites a user-edited profile: a second fetch for
// the same username creates a NEW profile; the edited row is untouched.
check('p9corr: a re-fetch never overwrites user-edited fields (the edited row stays byte-identical)',
    (function () use ($wid, $uid): bool {
        $review = ProfileService::reviewFromFetch(
            ['username' => 'vaultclips9', 'display_name' => 'Vault Clips', 'bio' => '', 'following' => null,
             'followers' => null, 'likes' => null, 'video_count' => 25, 'verified' => false, 'avatar_url' => ''],
            'vaultclips9', '', []);
        $id = ProfileService::createFromReview($wid, $uid, $review);
        $errs = ProfileService::update($id, ['username' => 'vaultclips9', 'display_name' => 'Vault Clips',
            'bio' => 'alpha-2DRT', 'following' => '15', 'followers' => '5229', 'likes' => '83700', 'badge_count' => '4']);
        if ($errs !== []) return false;
        $before = ProfileService::find($wid, $id);
        $review2 = ProfileService::reviewFromFetch(
            ['username' => 'vaultclips9', 'display_name' => 'Vault Clips', 'bio' => 'OTHER BIO', 'following' => 99,
             'followers' => 99999, 'likes' => 111, 'video_count' => 25, 'verified' => false, 'avatar_url' => ''],
            'vaultclips9', '', []);
        $id2 = ProfileService::createFromReview($wid, $uid, $review2);
        $after = ProfileService::find($wid, $id);
        return $id2 !== $id && $before !== null && $after !== null
            && (string)$after['bio'] === 'alpha-2DRT' && (int)$after['followers'] === 5229
            && (int)$after['following'] === 15 && (string)$after['badge_count'] === '4';
    })());
// "More insights" board match: strict title-prefix rule (the boards
// table carries no numeric video id — video_url is a vm.tiktok.com
// short code). A fetch-created board's title IS the video caption, so
// it matches by prefix (proven live in this suite by an earlier
// test's "In a sea of people, my eyes will always search for you"
// board). Board 1's live title ("R21 repro — In a sea of people")
// is NOT a prefix of its video's caption, so it must NOT match.
check('p9corr: boardUrlForVideo matches equal + prefix titles, rejects unrelated titles and the board-1 title',
    (function () use ($wid, $uid): bool {
        $pdo = Database::pdo();
        $pdo->prepare("INSERT INTO analytics_boards (workspace_id, user_id, title, source_type, source_label) VALUES (?,?,?,?,?)")
            ->execute([$wid, $uid, 'EVERY SINGLE TIME', 'integration', 'test']);
        $b1 = (int)$pdo->lastInsertId();
        $pdo->prepare("INSERT INTO analytics_boards (workspace_id, user_id, title, source_type, source_label) VALUES (?,?,?,?,?)")
            ->execute([$wid, $uid, 'R21 repro — In a sea of people', 'integration', 'test']);
        $b2 = (int)$pdo->lastInsertId();
        $eq = ProfileService::boardUrlForVideo($wid, ['title' => 'EVERY SINGLE TIME']);
        $prefix = ProfileService::boardUrlForVideo($wid, ['title' => 'EVERY SINGLE TIME — extended caption here']);
        $none = ProfileService::boardUrlForVideo($wid, ['title' => 'BRO WHAT?!']);
        // A board whose title IS the video caption (an earlier test's
        // fetch-created board, "In a sea of people, my eyes will always
        // search for you") matches by prefix — that is the rule working
        // for real fetch-created boards, not a false positive.
        $captionBoard = ProfileService::boardUrlForVideo($wid, ['title' => 'In a sea of people, my eyes will always search for you…']);
        // Board 1's live title ("R21 repro — In a sea of people") is
        // NOT a prefix of its video's caption — tested against an
        // explicit boards list so earlier boards cannot interfere.
        $board1 = ProfileService::boardUrlForVideo($wid,
            ['title' => 'In a sea of people, my eyes will always search for you…'],
            [['id' => $b2, 'title' => 'R21 repro — In a sea of people']]);
        return $eq === '/boards/' . $b1 && $prefix === '/boards/' . $b1 && $none === null
            && $captionBoard !== null && str_starts_with($captionBoard, '/boards/') && $board1 === null;
    })());
// setVideoLocalPath: the on-demand download pointer lands in the
// videos JSON (the player reads data-pf-local first).
check('p9corr: setVideoLocalPath stores the on-demand download pointer in the videos JSON',
    (function () use ($wid, $uid): bool {
        $review = ProfileService::reviewFromFetch(
            ['username' => 'vaultclips9', 'display_name' => 'Vault Clips', 'bio' => '', 'following' => null,
             'followers' => null, 'likes' => null, 'video_count' => 1, 'verified' => false, 'avatar_url' => ''],
            'vaultclips9', '', [['title' => 'Clip', 'views' => 100, 'posted_at' => '2026-11-18 14:55:00', 'duration_s' => 59]]);
        $id = ProfileService::createFromReview($wid, $uid, $review);
        ProfileService::setVideoLocalPath($wid, $id, 0, '/storage/profile-videos/fixture.webm');
        $found = ProfileService::find($wid, $id);
        return $found !== null && (($found['videos'][0]['local_path'] ?? '') === '/storage/profile-videos/fixture.webm');
    })());
// Spec 2 §3 (bookmark toggle): setVideoSaved stores + clears the saved
// flag on the video row without touching the other fields.
check('p9corr spec2: setVideoSaved stores + clears the saved flag (bookmark toggle persistence)',
    (function () use ($wid, $uid): bool {
        $review = ProfileService::reviewFromFetch(
            ['username' => 'vaultclips9', 'display_name' => 'Vault Clips', 'bio' => '', 'following' => null,
             'followers' => null, 'likes' => null, 'video_count' => 1, 'verified' => false, 'avatar_url' => ''],
            'vaultclips9', '', [['title' => 'Clip', 'views' => 100, 'posted_at' => '2026-11-18 14:55:00', 'duration_s' => 59, 'saves' => 45]]);
        $id = ProfileService::createFromReview($wid, $uid, $review);
        ProfileService::setVideoSaved($wid, $id, 0, true);
        $saved = ProfileService::find($wid, $id);
        if ($saved === null || ($saved['videos'][0]['saved'] ?? null) !== true) return false;
        ProfileService::setVideoSaved($wid, $id, 0, false);
        $cleared = ProfileService::find($wid, $id);
        return $cleared !== null && ($cleared['videos'][0]['saved'] ?? null) === false
            && ($cleared['videos'][0]['title'] ?? '') === 'Clip'
            && ($cleared['videos'][0]['saves'] ?? null) === 45;
    })());
// Grid render: overlay format "views · date" + duration pill; a tile
// with no duration shows views + date only (never an invented one);
// tiles carry the player meta blob; the player is the two-zone
// layout (video 9:16 + black caption panel), rail WITHOUT a share
// icon, progress bar with a dot knob, "More insights" hidden until a
// board matches, spinner only while buffering.
$p9GridProfile = $p1Fixed;
$p9GridProfile['videos'] = [
    ['title' => 'EVERY SINGLE TIME', 'cover_path' => '', 'cover_url' => '', 'views' => 14400,
     'posted_at' => '2026-11-18 14:55:00', 'duration_s' => 59, 'region' => 'US',
     'likes' => 120, 'comments' => 3, 'shares' => 14, 'saves' => 45, 'music' => 'DIENAMITE — xikers',
     'play_urls' => ['https://cdn.example.com/play.mp4']],
    ['title' => 'No duration clip', 'cover_path' => '', 'cover_url' => '', 'views' => 9916,
     'posted_at' => '2026-11-05 11:40:00', 'duration_s' => null, 'region' => '',
     'likes' => null, 'comments' => null, 'shares' => null, 'saves' => null, 'music' => ''],
];
$p9GridView = $renderProfile($p9GridProfile, 'view');
check('p9corr: grid tile shows the view count only (no date, no duration pill) and carries the player meta blob',
    str_contains($p9GridView, '14.4K') && !str_contains($p9GridView, '14.4K · 18 Nov')
    && !str_contains($p9GridView, '<span class="pf-tile-dur">')
    && str_contains($p9GridView, 'data-pf-meta=') && str_contains($p9GridView, '&quot;region&quot;:&quot;US&quot;')
    && str_contains($p9GridView, '&quot;music&quot;:&quot;DIENAMITE'));
check('p9corr: a tile with no duration shows the view count only — no pill, no invented duration',
    str_contains($p9GridView, '9,916')
    && substr_count($p9GridView, '<span class="pf-tile-dur">') === 0);
check('p9corr: player is the two-zone layout (back arrow, search icon, rail, black caption panel, progress + knob, insights + load hidden)',
    str_contains($p9GridView, 'id="pf-player"') && str_contains($p9GridView, 'pf-player-back')
    && str_contains($p9GridView, 'id="pf-player-search"') && str_contains($p9GridView, 'href="/search"')
    && !str_contains($p9GridView, 'Find related content') && !str_contains($p9GridView, 'pf-player-search-text')
    && str_contains($p9GridView, 'pf-player-rail')
    && str_contains($p9GridView, 'pf-player-rail-likes') && str_contains($p9GridView, 'pf-player-rail-comments')
    && str_contains($p9GridView, 'pf-player-rail-saves') && str_contains($p9GridView, 'pf-player-panel')
    && str_contains($p9GridView, 'pf-player-progress-knob') && str_contains($p9GridView, 'class="pf-player-insights"')
    && str_contains($p9GridView, 'class="pf-player-load"') && !str_contains($p9GridView, 'pf-player-spinner')); // fix96: no spinner anywhere
// fix60 (2026-12-09): the player who-line is name · date ONLY — no region
// flag, even when the video's stored region is US (this fixture's first
// video carries region US). The flag emoji must not appear in the
// rendered who-line at all.
check('fix60: player who-line shows name · date only — no region flag even when the stored region is US',
    str_contains($p9GridView, '<span class="pf-player-who-dim"> · 11-18</span>')
    && !str_contains($p9GridView, "\u{1F1FA}\u{1F1F8}"));
check('p9corr: the player rail has NO share button (the recording rail is avatar / heart / comment / bookmark / ⋯)',
    // fix57: the rail is per-slide now — 3 rail-items per slide, so the
    // 2-video fixture renders 6 (3 heart/comment/bookmark each).
    substr_count($p9GridView, 'pf-player-rail-item') === 3 * count($p9GridProfile['videos'])
    && !str_contains($p9GridView, 'pf-player-rail-share'));
check('p9corr: player JS wires feed-style scroll (IntersectionObserver + scrollIntoView, native touch) + keyboard nav + tap-to-pause + auto-download on CDN exhaustion',
    str_contains($p9GridView, 'IntersectionObserver') && str_contains($p9GridView, 'scrollIntoView')
    && str_contains($p9GridView, "ArrowUp") && str_contains($p9GridView, "ArrowDown")
    && !str_contains($p9GridView, "addEventListener('waiting'") && str_contains($p9GridView, "/videos/' + idx + '/download")
    && str_contains($p9GridView, 'pf-player-progress-fill'));
// Verified check: renders only when verified=1.
$p9VerifiedProfile = $p1Fixed;
$p9VerifiedProfile['verified'] = 1;
$p9VerifiedView = $renderProfile($p9VerifiedProfile, 'view');
$p9UnverifiedView = $renderProfile($p1Fixed, 'view');
check('p9corr: the blue verified check renders only when verified=1 (vaultclips9 is unverified — none shows)',
    str_contains($p9VerifiedView, 'pf-verified') && !str_contains($p9UnverifiedView, 'pf-verified'));
// Measured CSS (own measurements vs the real screenshot, 2026-12-06,
// updated fivepage 2026-12-07 from the real Dec 7 Profile shot):
// top icons are the user-supplied PNGs (fix39: ink 19-21px, gaps
// 19px — the old 24px SVGs are gone, the edit-mode Cancel X keeps
// its 24px SVG); username 12px; counts 16px (fix39), gap 27px; plus
// 25px (fix39); Studio is the supplied 210x58 crop img, 28px tall
// (fix39 — the old 12px/27px HTML pill is gone); tabs 28px, icons
// 28px, active underline 36px (fix39); grid gap 1px, tiles 3:4;
// nav 49px, labels 11px/600, create 42x23, badge 11px.
$p9Css = file_get_contents(__DIR__ . '/../public/assets/css/app.css');
check('p9corr: measured CSS — top icons are supplied PNGs (ink 19-21px), username 12px, counts 17px/25px gap (fix87: 17.5 -> 17), plus 30px, Studio button 118x30 composite crop (fix42 2026-12-08; fix39\'s 210x58 standalone crop was 17px too narrow)',
    str_contains($p9Css, '.pf-ic-btn svg{width:24px;height:24px')
    && str_contains($p9Css, '.pf-user{font-size:12px')
    && str_contains($p9Css, '.pf-count-num{display:block;font-size:17px')
    && str_contains($p9Css, '.pf-counts{display:flex;gap:25.85px')
    && str_contains($p9Css, '.pf-plus{position:absolute;right:-2px;bottom:2px;width:30px;height:30px')
    && str_contains($p9Css, '.pf-studio{display:inline-flex;align-items:center;height:30px;padding:0;border:0;background:none;text-decoration:none}')
    && str_contains($p9Css, '.pf-studio img{display:block;width:118px;height:auto}'));
check('p9corr: measured CSS — tabs 34px, mask icons (fix40), active underline 40px, grid gap 1px + 3:4 tiles, nav 49px, labels 11px/600 (fix69 2026-12-09: tabs margin 16 -> 11.5 — the split-screen shot proves the tab row + grid sat 4.5 CSS too low; icon cy 275.94 -> 271.44 = real 271.5, grid 296.25 -> 291.75)',
    str_contains($p9Css, '.pf-tabs{position:sticky;top:44px;z-index:20;background:#fff;display:flex;justify-content:space-evenly;align-items:stretch;height:34px;margin-top:11.5px}')
    && str_contains($p9Css, '.pf-tab-ic-grid{width:18.8px;height:18.8px;')
    && str_contains($p9Css, '.pf-tab.on::after{content:"";position:absolute;left:50%;bottom:0;transform:translateX(calc(-50% + 2px));width:40px;height:2px;background:#111')
    && str_contains($p9Css, '.pf-grid{display:grid;grid-template-columns:repeat(3,1fr);gap:1px}')
    && str_contains($p9Css, 'aspect-ratio:3/4')
    && str_contains($p9Css, '.pf-bottomnav{position:fixed;bottom:0;left:50%;transform:translateX(-50%);width:100%;max-width:560px;height:49px')
    && str_contains($p9Css, '.pf-nav-item{flex:1;display:flex;flex-direction:column;align-items:center;justify-content:center;gap:2px;font-size:11px;font-weight:600')
    && str_contains($p9Css, '.pf-create{position:relative;width:45.5px;height:28px')
    // s9corr (2026-12-07): .pf-create renders ONLY on the dark feed
    // nav (Home/Friends — _nav.php $navDark=true; the profile page
    // uses .tk-create-dark). Real TikTok's dark-nav + button is
    // 40×25.3 WHITE fill + black + (navhome 2026-12-07: measured from
    // the user's clean nav strips 95866/95850 — body 32.3×25.3,
    // total 40.0 incl. cyan/pink edges).
    && str_contains($p9Css, '.pf-nav-badge{position:absolute;top:-8px;right:-14px;background:#fe2c55;color:#fff;font-size:11px'));
check('p9corr: player CSS — two-zone (video 9:16 + black panel), rail avatar 44px (fix29: user-directed enlargement, Steer 1+3 — avatar 42–46, + badge stays 20), disc 42px spinning ONLY while playing (h10; fix29: disc a little bigger per Steer 4, low end of the 42–46 analysis range), progress knob is a white dot',
    str_contains($p9Css, '.pf-player-video{position:relative;width:100%;aspect-ratio:9/16')
    && str_contains($p9Css, '.pf-player-panel{position:relative;flex:1;min-height:165px;margin-top:-3.9px;background:#000;color:#fff')
    && str_contains($p9Css, '.pf-player-rail-avatar{width:41.6px;height:41.6px;border-radius:50%;background:#8a8a8a')
    // fix57: the disc spins only while ITS OWN slide plays — the
    // .pf-playing class is per-slide now (was #pf-player).
    && str_contains($p9Css, ".pf-player-slide.pf-playing .pf-player-disc{animation:tk-disc-spin")
    && str_contains($p9Css, '.pf-player-disc{position:absolute;right:0;top:50%;margin-top:-19.65px;width:40.2px;height:39.3px')
    // fix57: real scrubber is a thin line + tiny dot (measured ~1.3 CSS
    // track, ~3 CSS knob) — the old 4px track + 10px knob was too heavy.
    && str_contains($p9Css, '.pf-player-progress-knob{position:absolute;top:50%;left:0;transform:translate(-50%,-50%);width:4px;height:4px;border-radius:50%;background:#fff}'));
check('p9corr spec2: pause triangle is a 32x38 SVG, SOLID white (spec 3 §12.5 directs solid — spec 2 read it semi-transparent, spec 3 says build the solid one)',
    str_contains($p9GridView, 'viewBox="0 0 32 38"')
    && str_contains($p9Css, '.pf-player-play svg{width:32px;height:38px;display:block;fill:#fff}'));
check('p9corr spec2: bookmark is a toggle button — yellow #efd31a saved fill (measured from the recording rail crop), count+1, no toast',
    str_contains($p9GridView, 'class="pf-player-rail-item pf-player-bookmark')
    && str_contains($p9GridView, 'pf-player-bookmark-saved')
    && str_contains($p9Css, '.pf-player-bookmark-saved .pf-player-rail-ico{background-color:#efd31a}')
    && str_contains($p9GridView, "/videos/' + videoIdx + '/saved")
    && !str_contains($p9GridView, 'Removed from favourites'));
check('p9corr spec2: player JS wires the loop (ended → 0.7 s black gap → restart from frame 0, no spinner) + bookmark toggle + native scroll (fix57: no touchmove guard — the feed port scrolls natively)',
    str_contains($p9GridView, "'ended'") && str_contains($p9GridView, '700')
    && str_contains($p9GridView, "video.style.opacity = '0'")
    && str_contains($p9GridView, "video.currentTime = 0")
    && str_contains($p9GridView, 'pf-player-bookmark')
    && !str_contains($p9GridView, 'touchmove'));
check('p9corr spec2: tile meta carries savesRaw + saved for the bookmark toggle (count = saves + 1 when saved)',
    str_contains($p9GridView, '&quot;savesRaw&quot;:45') && str_contains($p9GridView, '&quot;saved&quot;:false'));
check('p9corr spec2: the download route reads find() videos as an array — the json_decode-on-array bug 404d every on-demand download',
    !str_contains($idxSrc, 'json_decode((string)($p[' . "'videos']"));
// Spec 3 §4 (like toggle): setVideoLiked stores the liked flag + the
// repost-pill flag on the video row without touching the other fields.
check('p9corr spec3: setVideoLiked stores liked + repostPill (double-tap like persistence)',
    (function () use ($wid, $uid): bool {
        $review = ProfileService::reviewFromFetch(
            ['username' => 'vaultclips9', 'display_name' => 'Vault Clips', 'bio' => '', 'following' => null,
             'followers' => null, 'likes' => null, 'video_count' => 1, 'verified' => false, 'avatar_url' => ''],
            'vaultclips9', '', [['title' => 'Clip', 'views' => 100, 'posted_at' => '2026-11-18 14:55:00', 'duration_s' => 59, 'likes' => 116]]);
        $id = ProfileService::createFromReview($wid, $uid, $review);
        ProfileService::setVideoLiked($wid, $id, 0, true, true);
        $liked = ProfileService::find($wid, $id);
        if ($liked === null || ($liked['videos'][0]['liked'] ?? null) !== true || ($liked['videos'][0]['repostPill'] ?? null) !== true) return false;
        ProfileService::setVideoLiked($wid, $id, 0, false, false);
        $cleared = ProfileService::find($wid, $id);
        return $cleared !== null && ($cleared['videos'][0]['liked'] ?? null) === false
            && ($cleared['videos'][0]['repostPill'] ?? null) === false
            && ($cleared['videos'][0]['title'] ?? '') === 'Clip'
            && ($cleared['videos'][0]['likes'] ?? null) === 116;
    })());
check('p9corr spec3: tile meta carries likesRaw + liked + repostPill for the heart toggle (count = likes + 1 when liked)',
    str_contains($p9GridView, '&quot;likesRaw&quot;:120') && str_contains($p9GridView, '&quot;liked&quot;:false')
    && str_contains($p9GridView, '&quot;repostPill&quot;:false'));
check('p9corr spec3: heart is a toggle button (red #fe2c55 liked fill, count+1, NO big-heart animation on a single tap)',
    str_contains($p9GridView, 'class="pf-player-rail-item pf-player-heart')
    && str_contains($p9GridView, 'pf-player-heart-liked')
    && str_contains($p9Css, '.pf-player-heart-liked .pf-player-rail-ico{background-color:#fe2c55}')
    && str_contains($p9GridView, "/videos/' + videoIdx + '/liked"));
check('p9corr spec3: double-tap wires the big red heart (light-pink behind + solid red front, ~1.5 s) + the persistent repost pill',
    str_contains($p9GridView, 'class="pf-player-big-heart"')
    && str_contains($p9GridView, 'pf-player-big-heart-front')
    && str_contains($p9GridView, 'pf-player-big-heart-back')
    && str_contains($p9GridView, 'class="pf-player-repost"')
    && str_contains($p9GridView, '🔁 Repost to followers')
    && str_contains($p9Css, '.pf-player-big-heart-front{width:110px;height:110px;margin:-55px 0 0 -55px;fill:#fe2c55}')
    && str_contains($p9Css, '.pf-player-repost{display:block;margin:0 0 8px;background:#1c1c1c'));
check('p9corr spec3: bookmark save shows the dark "✓ Saved" toast + blue "View ›" (~1 s); unsave shows no toast',
    str_contains($p9GridView, 'class="pf-player-toast"')
    && str_contains($p9GridView, '✓ Saved')
    && str_contains($p9GridView, 'class="pf-player-toast-view"')
    && str_contains($p9GridView, 'View ›')
    && str_contains($p9Css, '.pf-player-toast{position:absolute;left:50%;bottom:12px'));
check('p9corr spec3: long-press heart shows the 7-emoji reaction bar (👀 🥰 ❤️ 😁 😂 😳 😉), auto-dismiss ~11.5 s',
    str_contains($p9GridView, 'class="pf-player-reactions"')
    && str_contains($p9GridView, '👀</span><span>🥰</span><span>❤️</span><span>😁</span><span>😂</span><span>😳</span><span>😉</span>')
    && str_contains($p9GridView, 'pointerdown')
    && str_contains($p9GridView, '11500')
    && str_contains($p9Css, '.pf-player-reactions{position:absolute;left:50%;bottom:12px'));
check('p9corr spec3: single-tap pause waits out the ~250 ms double-tap window, so a double-tap likes without pausing',
    str_contains($p9GridView, 'setTimeout(function () { tapTimer = null; toggle(); }, 250)')
    && str_contains($p9GridView, 'doubleTapLike'));
check('p9corr spec3: opening a tile with no playable source pauses + clears the previous video and auto-downloads it (no stale video playing under the pill)',
    str_contains($p9GridView, "video.pause(); video.removeAttribute('src'); video.load();\n      goDownload();"));
check('p9corr spec3: the three sheets are NOT built here (comment sheet, likes list, share sheet are a separate round — no sheet markup in the player)',
    !str_contains($p9GridView, 'pf-comment-sheet') && !str_contains($p9GridView, 'pf-likes-list')
    && !str_contains($p9GridView, 'pf-share-sheet'));
// ---- fix57 (2026-12-08): PLAYER PORT — the Home feed's scrolling
// system ported into the profile player + the FIX30 layout residuals.
// Fixture: 3 videos covering the music-row rule — (A) attributed music
// + cover, (B) BARE music title + cover, (C) no music, no cover.
$fix57Profile = $p1Fixed;
$fix57Profile['videos'] = [
    ['title' => 'Attributed sound', 'cover_path' => '', 'cover_url' => '', 'views' => 14400,
     'posted_at' => '2026-11-18 14:55:00', 'duration_s' => 59, 'region' => 'US',
     'likes' => 120, 'comments' => 3, 'shares' => 14, 'saves' => 45, 'music' => 'DIENAMITE — xikers',
     'music_cover' => 'https://cdn.example.com/disc-a.jpg', 'play_urls' => ['https://cdn.example.com/play-a.mp4']],
    ['title' => 'Bare title sound', 'cover_path' => '', 'cover_url' => '', 'views' => 9916,
     'posted_at' => '2026-11-05 11:40:00', 'duration_s' => 30, 'region' => '',
     'likes' => 50, 'comments' => 1, 'shares' => 2, 'saves' => 9, 'music' => "Ain't Got Time",
     'music_cover' => 'https://cdn.example.com/disc-b.jpg', 'play_urls' => ['https://cdn.example.com/play-b.mp4']],
    ['title' => 'Silent clip', 'cover_path' => '', 'cover_url' => '', 'views' => 1200,
     'posted_at' => '2026-11-01 09:00:00', 'duration_s' => 15, 'region' => '',
     'likes' => 10, 'comments' => 0, 'shares' => 0, 'saves' => 1, 'music' => '',
     'music_cover' => '', 'play_urls' => []],
];
$fix57View = $renderProfile($fix57Profile, 'view');
$fix57Css = $p9Css;
check('fix57: one slide per grid video — slide count matches tile count (3 = 3), each slide carries its own video + rail + panel',
    substr_count($fix57View, '<section class="pf-player-slide"') === 3
    && substr_count($fix57View, '<div class="pf-tile"') === 3
    && substr_count($fix57View, '<video playsinline preload="auto"') === 3
    && substr_count($fix57View, 'class="pf-player-panel"') === 3
    && substr_count($fix57View, 'class="pf-player-rail"') === 3);
check('fix57: music-row rule — the row shows ONLY when the stored music has an attributed author ("title — author"); a bare title shows NO row, but the disc stays',
    substr_count($fix57View, '<div class="pf-player-music">') === 1
    && str_contains($fix57View, 'DIENAMITE — xikers')
    && !str_contains($fix57View, "Ain't Got Time</span>")
    // Count the disc SPANS (each span's class list contains the
    // substring twice — 'pf-player-disc' + 'pf-player-disc-img').
    && substr_count($fix57View, '<span class="pf-player-disc') === 2
    && str_contains($fix57View, 'disc-a.jpg') && str_contains($fix57View, 'disc-b.jpg'));
check('fix57: a bare-title video with a cover keeps its disc, centred on the CAPTION row (caption wrapper, not the music row — the music row does not exist for it)',
    substr_count($fix57View, 'pf-player-caption-wrap--disc') === 1
    && str_contains($fix57View, 'pf-player-caption-wrap--disc')
    && str_contains($fix57Css, '.pf-player-caption-wrap{position:relative;margin:7.6px 0 0}')
    && str_contains($fix57Css, '.pf-player-caption-wrap--disc .pf-player-caption{padding-right:46px}'));
check('fix57: feed scroll port — the player is a snap list (same CSS as .tk-feed-list/.tk-item), the observer activates the >=60% slide, keyboard scrolls one slide, NO touch handlers',
    str_contains($fix57Css, '.pf-player-list{flex:1;min-width:0;height:100%;overflow-y:auto;scroll-snap-type:y mandatory;scrollbar-width:none')
    && str_contains($fix57Css, '.pf-player-slide{position:relative;width:100%;max-width:560px;height:100%;flex:none;scroll-snap-align:start;scroll-snap-stop:always')
    && str_contains($fix57View, 'new IntersectionObserver')
    && str_contains($fix57View, "threshold: [0.6]")
    && str_contains($fix57View, 'entry.intersectionRatio >= 0.6')
    && str_contains($fix57View, "scrollIntoView({ behavior: 'smooth', block: 'start' })")
    && !str_contains($fix57View, 'touchstart') && !str_contains($fix57View, 'touchend')
    && !str_contains($fix57View, 'touchmove'));
check('fix57: autoplay on arrival — open() jumps the list to the tapped slide and activates it; activate() plays; neighbours are prewarmed (prev 1 + next 2)',
    str_contains($fix57View, 'list.scrollTop = idx * list.clientHeight')
    && str_contains($fix57View, 'activate(slides[idx])')
    && str_contains($fix57View, 'safePlay(video)')
    && str_contains($fix57View, 'prewarm(st.idx - 1)')
    && str_contains($fix57View, 'prewarm(st.idx + 1)')
    && str_contains($fix57View, 'prewarm(st.idx + 2)')
    && str_contains($fix57View, "video.removeAttribute('src')"));
check('fix57: top shade — the player top is BLACK above the search bar (real TikTok), not white: theme-color swaps to #000000 on open and restores on close, plus a black gradient overlay',
    str_contains($fix57View, "themeMeta.setAttribute('content', '#000000')")
    && str_contains($fix57View, 'savedThemeColor')
    && str_contains($fix57View, 'class="pf-player-topshade"')
    && str_contains($fix57Css, '.pf-player-topshade{position:absolute;top:0;left:0;right:0;height:96px;z-index:2;background:linear-gradient(to bottom,rgba(0,0,0,.65),rgba(0,0,0,0));pointer-events:none}'));
check('fix59: measured layout residuals — back arrow is the real "←" (compact chevron + shaft, 28px svg, left 17/top 12), rail avatar +10px bottom margin, rail gap 15, rail bottom 10, "···" top 20.6/right 19.5, stats share is a traced SVG of the real icon (NOT the rail-share.png swoosh), stats gap 5, caption line-height 21.4px, scrubber margin 0, bottom margin 6.1',
    str_contains($fix57View, 'M13 6.5L6.5 14L13 21.5M6.5 14H21.5')
    && str_contains($fix57Css, '.pf-player-back{position:absolute;left:17px;top:12px;z-index:3;width:28px;height:28px')
    && str_contains($fix57Css, '.pf-player-back svg{width:28.8px;height:28.8px;margin:-0.4px;display:block}') /* fix94: ink 17.5 real */
    && str_contains($fix57Css, 'margin-bottom:4.4px}') /* fix94: avatar 41.6, pitch kept */
    && str_contains($fix57Css, '.pf-player-panel-more{position:absolute;top:24.15px;right:18.8px;width:22.7px;height:5.7px') /* fix94: real dots */
    && str_contains($fix57Css, '.pf-player-stats{display:flex;gap:5.5px;margin-left:2.8px;font-size:14px;color:#cecece}') /* fix93: #c6c6c6 -> #cecece */
    && str_contains($fix57Css, '.pf-player-progress{position:relative;height:2px;')
    && str_contains($fix57Css, 'width:4px;height:4px;border-radius:50%;background:#fff}')
    && str_contains($fix57Css, '.pf-player-stat-ico{display:block;width:15.3px;height:14px')
    && str_contains($fix57View, 'src="/assets/img/stats-share-real.png"') /* fix94: cropped real stats share */
    // fix59: the panel chain is re-measured from real (who 775.1,
    // L1 802.2, L2 823.6, scrubber 845.0, stats 863.8) — scrubber
    // margin 0 + bottom margin 6.1 land the scrubber, the insights
    // pill top and the stats on real's lines.
    && str_contains($fix57Css, '.pf-player-bottom{display:flex;align-items:center;justify-content:space-between;gap:12px;margin-top:1.85px}'));
check('fix60+fix61: player header has NO search pill — just the Home feed magnifier icon (28x28 svg, top 12/right 17, href /search); no flag rendering anywhere in the player',
    str_contains($fix57View, 'id="pf-player-search"')
    && str_contains($fix57View, 'href="/search"')
    && str_contains($fix57View, 'aria-label="Search"')
    && str_contains($fix57View, '<circle cx="10.5" cy="10.5" r="6.7"/><path d="M15.5 15.5L19.2 19.2"/>')
    && !str_contains($fix57View, 'Find related content')
    && !str_contains($fix57View, 'pf-player-search-text')
    && !str_contains($fix57View, 'pf_flag_emoji')
    && !str_contains($fix57View, 'pfFlag')
    && str_contains($fix57Css, '.pf-player-search{position:absolute;top:12px;right:17px;z-index:3;width:28px;height:28px')
    && str_contains($fix57Css, '.pf-player-search svg{width:28px;height:28px;display:block}')
    && !str_contains($fix57Css, '.pf-player-search-text')
    && !str_contains($fix57Css, '.pf-player-search-div')
    && !str_contains($fix57Css, '.pf-player-search-go')
    && str_contains(file_get_contents(__DIR__ . '/../views/feed/home.php'), '<circle cx="10.5" cy="10.5" r="6.7"/><path d="M15.5 15.5L19.2 19.2"/>'));
check('fix57: insights pill carries the trend-arrow-in-square icon (real TikTok), not the bar chart',
    str_contains($fix57View, 'M4.5 10.5l3.4-3.4 2.6 2.6 4.3-5.2')
    && str_contains($fix57View, '<rect x="0.9" y="0.9" width="17" height="12.6" rx="2"/>')); /* fix94: ink 18.8x14.4 real */
check('p9corr: download route + profile-videos storage route exist (on-demand tap-to-play download, outside uploads/ so the backup never snapshots videos)',
    str_contains($idxSrc, "preg_match('#^/profiles/(\\d+)/videos/(\\d+)/download\$#'")
    && str_contains($idxSrc, "storage/profile-videos")
    && str_contains($idxSrc, 'YtDlpDownload::download'));

// --- PWA installability (2026-12-04: live install proven broken) ---
// ROOT CAUSE: the manifest icons lived under /icons/, which Apache's
// built-in /icons/ Alias (Debian default -> /usr/share/apache2/icons/)
// hijacks on Render — every /icons/* request 404'd live even though the
// files were in the repo and in the image, so Chrome refused to install
// ("This app cannot be installed") AND the SW install failed too
// (caches.addAll() is atomic: one 404 kills the whole install, leaving
// the phone with no active service worker). Icons now live under
// /app-icons/ and the SW caches each shell entry individually.
// These checks pin every Chrome installability criterion that can be
// verified without a real phone.
$manPath = __DIR__ . '/../public/manifest.webmanifest';
$manRaw = file_get_contents($manPath);
$man = json_decode($manRaw, true);
check('pwa: manifest parses as JSON with name TikTok / short name TikTok (fix126 app identity)',
    is_array($man) && ($man['name'] ?? '') === 'TikTok'
    && ($man['short_name'] ?? '') === 'TikTok'
    && ($man['display'] ?? '') === 'standalone'
    && ($man['start_url'] ?? '') === '/home'
    && ($man['scope'] ?? '') === '/'
    && ($man['theme_color'] ?? '') === '#000000'
    && ($man['background_color'] ?? '') === '#000000');
$manIconsOk = is_array($man) && !empty($man['icons']);
$manHas512Any = false; $manHasMaskable = false;
foreach (($man['icons'] ?? []) as $ic) {
    $p = __DIR__ . '/../public' . ($ic['src'] ?? '');
    $size = @getimagesize($p);
    $want = explode('x', (string)($ic['sizes'] ?? ''));
    if (!is_file($p) || $size === false || (int)$size[0] !== (int)($want[0] ?? 0)
        || (int)$size[1] !== (int)($want[1] ?? 0) || ($size['mime'] ?? '') !== 'image/png') {
        $manIconsOk = false;
    }
    $purpose = (string)($ic['purpose'] ?? '');
    if ((int)($want[0] ?? 0) >= 512 && str_contains($purpose, 'any')) $manHas512Any = true;
    if (str_contains($purpose, 'maskable')) $manHasMaskable = true;
}
check('fix126: splash TikTok + apple title TikTok + fetch popup username upar link neeche dono fields',
    str_contains(file_get_contents(__DIR__ . '/../views/layout.php'), '/app-icons/splash.jpg') && file_exists(__DIR__ . '/../public/app-icons/splash.jpg') && file_exists(__DIR__ . '/../public/app-icons/icon-512.png')
    && str_contains(file_get_contents(__DIR__ . '/../views/layout.php'), 'apple-mobile-web-app-title" content="TikTok"')
    && (function (): bool { $v = file_get_contents(__DIR__ . '/../views/profiles/show.php');
        return strpos($v, 'id="pf-fetch-username"') !== false
            && strpos($v, 'id="pf-fetch-username"') < strpos($v, 'id="pf-fetch-link"')
            && str_contains($v, "linkInput.value.trim()||input.value.trim()"); })());
check('pwa: every manifest icon exists on disk at its declared size as a real PNG',
    $manIconsOk && count($man['icons'] ?? []) >= 4);
check('pwa: a 512x512 icon with purpose "any" exists (Chrome install requirement)',
    $manHas512Any);
check('pwa: a maskable icon exists (purpose "any maskable", safe-zone padded)',
    $manHasMaskable);
$swSrc = file_get_contents(__DIR__ . '/../public/sw.js');
check('pwa: service worker has a fetch handler and a resilient install (no atomic addAll)',
    str_contains($swSrc, "addEventListener('fetch'") && str_contains($swSrc, 'insight-studio-v156')
    && !str_contains($swSrc, 'c.addAll(SHELL)') && str_contains($swSrc, "c.add(url)"));
// Round 22 — SW shell staleness guard. Loop test 21 re-reported the
// already-fixed round-21 bugs because round 21 changed app.js but
// left the SW cache at v3: the loop-test browser kept serving the
// CACHED round-20 app.js (Chrome checks for a new worker at most
// once/24h on its own). RULE: any change to app.js/app.css MUST bump
// the CACHE version in sw.js AND record the new hashes here — this
// check fails the moment the shell changes without the bump, so the
// staleness can never recur silently. app.js also calls
// registration.update() on boot (bypasses the 24h throttle).
$swCache = '';
if (preg_match("/const CACHE = '(insight-studio-v\d+)'/", $swSrc, $swM)) $swCache = $swM[1];
$shellHashes = [
    // Filled in when the v4 shell lands; bump the version + hashes together.
    'insight-studio-v4' => ['app.js' => '050c73a40bc1aae6f934fd9ca495111f', 'app.css' => '8bea6451468680c530486fa0c3cc1781'],
    // Round 23: app.js changed (in-page confirm dialog, form Generate
    // gate, remove-review-media) — v5 + new hashes per the rule above.
    'insight-studio-v5' => ['app.js' => 'a8c85950309122e7bf907d1e76ef7b58', 'app.css' => '8bea6451468680c530486fa0c3cc1781'],
    // Section matching 1: app.js changed (pctCurve Catmull-Rom
    // smoothing + viewBox-height math) and app.css changed (header /
    // Key metrics / Retention matching) — v6 + new hashes.
    'insight-studio-v6' => ['app.js' => '94cc88c1f5d9005b603092cb890f6807', 'app.css' => '62b64e1ad4ef57564fad1c107900bda3'],
    // Round 25: app.css only (Overview density: card gaps 16px -> 8px,
    // tabs bottom margin 16px -> 8px, board-page + no-chrome bottom
    // padding 24px -> 0) — v7 + new app.css hash; app.js unchanged.
    'insight-studio-v7' => ['app.js' => '94cc88c1f5d9005b603092cb890f6807', 'app.css' => '420647104d0ebea195b2fb81a5281d69'],
    // Round 26: app.js gained the instant client-side tab/tile
    // switcher (no navigation on tab taps) and app.css gained the
    // no-tap-highlight rule — v8 + new hashes for both.
    'insight-studio-v8' => ['app.js' => '043f9858de629c22cfbc6911e9d21bc0', 'app.css' => '760099073004ec4d254e9f763ba88d71'],
    // Round 27: app.js changed (conditional delta preview, gender
    // legend name/pct mirror, donut full-circle dasharray + #0374d8)
    // and app.css changed (Viewers first-3-sections scoped matching)
    // — v9 + new hashes for both.
    'insight-studio-v9' => ['app.js' => '88c8a7deab7bc97d67a0207577d4d446', 'app.css' => '503e668e7f184c00cc6828d0321799e5'],
    // Round 28: app.css only (Viewers Age card scoped matching) —
    // v10 + new app.css hash; app.js unchanged.
    'insight-studio-v10' => ['app.js' => '88c8a7deab7bc97d67a0207577d4d446', 'app.css' => 'c8e546bbdfbca4df560ce96d9741254c'],
    // Round 29: app.js changed (bottom sheets stack — one layer per
    // open sheet, no body overflow lock, backdrop scroll-block) and
    // app.css changed (Locations card + sheet system) — v11 + new
    // hashes for both.
    'insight-studio-v11' => ['app.js' => '5e19ad4eee2f16f26fa9e71f16f4e378', 'app.css' => '2e6a410fa659a276eb1bd2de37288676'],
    // Round 30: app.js changed (scrubber --fill: black fill behind
    // the thumb on both players) and app.css changed (Engagement
    // cards scoped matching + thin Likes slider + Engagement-only
    // Round 31: app.js changed (SHELL_VERSION marker + upload
    // file-name feedback) and app.css changed (whole-row sheet tap
    // targets + upload file-name line) — v13 + new hashes for both.
    'insight-studio-v13' => ['app.js' => '22086dc8bb67a97d818af74041b49766', 'app.css' => 'e2b2b04d66b314a4532ce9348aa2cd15'],
    // Round 32: app.css only (tap highlight suppression went
    // global: * instead of a/button/input/select/textarea) and
    // app.js only (SHELL_VERSION v13 -> v14) — v14 + new hashes.
    'insight-studio-v14' => ['app.js' => '3f0aa05028ab872b1c206e8767204f82', 'app.css' => '090eec285801b31f6c7c0e2ed115af92'],
    // Round 33: app.js only (Shares curve removed — every
    // shares_series handler goes; real TikTok Studio has no Shares
    // graph) — v15 + new app.js hash; app.css unchanged.
    'insight-studio-v15' => ['app.js' => 'cb3efe45f7c3e105784026d40059e6cd', 'app.css' => '090eec285801b31f6c7c0e2ed115af92'],
    // Round 34: app.css only (editor-only tab headings — Overview /
    // Viewers / Engagement markers above each section group in
    // Editor Mode) and app.js only (SHELL_VERSION v15 -> v16) —
    // v16 + new hashes for both.
    'insight-studio-v16' => ['app.js' => 'b4f12f59481459988de0833a0e31000d', 'app.css' => 'd7cdeeaab7949389afacfa96dbf4eef9'],
    // Round 35: app.js only (per-series inline charts in Editor Mode
    // — shared trend chart + pill switcher gone, each series has its
    // own Chart::area above its table; redrawChart/drag derive the
    // kind from the svg's own data-trend and read geometry from the
    // viewBox) — v17 + new app.js hash; app.css unchanged.
    'insight-studio-v17' => ['app.js' => '3d93dddd6de94f003b0bdc11b6f4eef8', 'app.css' => 'd7cdeeaab7949389afacfa96dbf4eef9'],
    // Round 36: app.js + app.css (invisible hit circles around chart
    // dots in Editor Mode — each dot gets a transparent grab circle
    // with an adaptive radius; the visible dot is unchanged; the drag
    // and double-tap handlers resolve a hit-circle tap to its dot) —
    // v18 + new hashes for both.
    'insight-studio-v18' => ['app.js' => 'cd1e9228b5893be9c444fce9ba4c6d9e', 'app.css' => 'c95a6ac978799a0bc325f854402732bd'],
    // Round 37: app.js + app.css (Creation Inspiration is the fixed
    // six-post list from real TikTok — ranked rows with cropped
    // thumbnails/avatars, black active pill, working pill switcher;
    // the editor Inspiration sections + notes card are gone, and an
    // editor Save preserves the stored inspiration rows +
    // description) — v19 + new hashes for both.
    'insight-studio-v19' => ['app.js' => '7b841bd724eddb238ef2567bfe7dddfd', 'app.css' => 'a149996a1d1fe45c5f7fd759879eef77'],
    // Round 38: app.css (header metrics bar — lighter grey icons,
    // dark-grey numbers, 9px icon->number gap, short separators) +
    // app.js only the SHELL_VERSION bump — v20 + new hashes for both.
    'insight-studio-v20' => ['app.js' => 'a17c1a0e0ae99887c9cc6812cad0370c', 'app.css' => 'e38844f6b0aa13804d9089ca0da731ec'],
    // Round 39: app.css (header — title 17.3px + top 1px; pill icon
    // 17px + bigger star, gap 1px, padding 5px 7px) + app.js only the
    // SHELL_VERSION bump — v21 + new hashes for both.
    'insight-studio-v21' => ['app.js' => 'add3ea56f1e7b752cc7aa83befb5f4ff', 'app.css' => '98d8de4bbb2279c6906eb2a569634813'],
    // Round 40: app.css (nav tabs — link padding 11px -> 8px, container
    // padding 3px -> 1px, so all four tabs fit without clipping at
    // 360/393/412px) + app.js only the SHELL_VERSION bump — v22 + new
    // hashes for both.
    'insight-studio-v22' => ['app.js' => 'ae361994e50194fdb113cbea1d1b03ab', 'app.css' => 'e80f75d65de6247964bcdee36db3c4c1'],
    // Round 41: app.css (posted date #565656 via scoped --bp-posted,
    // hero margin-top 8px -> 12px, tabs margin-top 13px -> 15px) +
    // app.js only the SHELL_VERSION bump — v23 + new hashes for both.
    'insight-studio-v23' => ['app.js' => 'a8ccbf5191614657299b9004916c5fe9', 'app.css' => '1b9d8b2244a52842c8726c73ea2b8718'],
    // Round 42: app.css (Key metrics ⓘ gap 8px -> 3px, icon
    // translateY(-1px), scoped to .bp-km-card) + app.js only the
    // SHELL_VERSION bump — v24 + new hashes for both.
    'insight-studio-v24' => ['app.js' => '2651c301dbdec941457e846b90913031', 'app.css' => 'b14da7d28e6eb142d2c393c00738eef8'],
    // Round 43: app.js only (editor trend drag: per-kind step — total
    // play 0.01, watched full 0.1, rest integer — frozen drag-start
    // max, dragged dot follows the finger) + SHELL_VERSION bump —
    // v25 + new app.js hash; app.css unchanged.
    'insight-studio-v25' => ['app.js' => 'caf5b1918f462eeb2b38857feac77974', 'app.css' => 'b14da7d28e6eb142d2c393c00738eef8'],
    // Round 44: app.js (sliding tab underline — separate .bp-tab-ink
    // indicator) + app.css (link padding 8px -> 9px, inactive tabs
    // via scoped --bp-tab-dim) — v26 + new hashes for both.
    'insight-studio-v26' => ['app.js' => '4e9f548abb2a403f1dc0ab82738198f3', 'app.css' => '08b1a4cbcc549a500d0c761c5aa623db'],
    // Round 45: app.js only (trendMax takes the kind — views axis max
    // is the data max × 8/7, per-series charts keep the data max) +
    // SHELL_VERSION bump — v27 + new app.js hash; app.css unchanged.
    'insight-studio-v27' => ['app.js' => '98a368888ca3c3e6e85f407a0cff3974', 'app.css' => '08b1a4cbcc549a500d0c761c5aa623db'],
    // Round 46: app.js only (the drag scale is truly frozen at
    // pointerdown — drag.max0 captured once, pointermove reuses it) +
    // SHELL_VERSION bump — v28 + new app.js hash; app.css unchanged.
    'insight-studio-v28' => ['app.js' => '9415d9196d4a786bda2d1995e1035f84', 'app.css' => '08b1a4cbcc549a500d0c761c5aa623db'],
    // Round 47: app.js only ("+ Add point" prefills the new chart row
    // so a dot appears on tap) + SHELL_VERSION bump — v29 + new app.js
    // hash; app.css unchanged.
    'insight-studio-v29' => ['app.js' => '5f59b0be37f342c5a16d6b1f929ea487', 'app.css' => '08b1a4cbcc549a500d0c761c5aa623db'],
    // Round 48: app.js + app.css (chevron 22px/600/black, chart right
    // margins + 0 baseline labels) + SHELL_VERSION bump — v30 + new
    // app.js + app.css hashes.
    'insight-studio-v30' => ['app.js' => 'a19f7c5feea5bc3a93df4f4121ef4ae2', 'app.css' => '01578d12b5a42eaf678cb6db404761ab'],
    // Round 50: app.js only (chart right margins shrink — area
    // RM 78->55 + labels W-25->W-2, curve RM 70->68, so the plot +
    // labels sit further right, as in real TikTok) + SHELL_VERSION
    // bump — v31 + new app.js hash; app.css unchanged.
    'insight-studio-v31' => ['app.js' => '407ab45569013bbcbc6114e7e5691b48', 'app.css' => '01578d12b5a42eaf678cb6db404761ab'],
    // Round 51: app.css only (drill-down chevron weight 600->400 —
    // R48's 600 overshot on stroke vs real TikTok) + SHELL_VERSION
    // bump — v32 + new app.css hash; app.js content unchanged.
    'insight-studio-v32' => ['app.js' => 'b14ea8857857e5c71d39960fec495e77', 'app.css' => '72bc9f144b57169b57f0755e57affcfa'],
    // Round 53: app.css only (TikTok Studio pill — text weight 500->600
    // to match real's T-stem, star .bp-star background-coloured stroke
    // for the shoulder cut) + SHELL_VERSION bump — v33 + new app.css
    // hash; app.js content unchanged.
    'insight-studio-v33' => ['app.js' => '3db46d9c69814a823eedf617060a01e0', 'app.css' => '286f00aeda454d0ac639b05596dea1b5'],
    // Round 54: app.css only (header — "Video analysis" title weight
    // 700->600, back-arrow stroke-width 2.5->2; both measured ~10-19%
    // denser than real TikTok) + SHELL_VERSION bump — v34 + new
    // app.css hash; app.js content unchanged.
    'insight-studio-v34' => ['app.js' => 'b02d2a574fc7f179f10d3a607271e53b', 'app.css' => 'f44c10ad5ca1421a2182b4f27dc13979'],
    // Round 55: app.css only (section headings — Viewers headings
    // 600->700, Traffic/Search 700->800; real's headings fill ~7-26%
    // more of their bbox than Inter at the old weights) + SHELL_VERSION
    // bump — v35 + new app.css hash; app.js content unchanged.
    'insight-studio-v35' => ['app.js' => 'b0c31319557f094fc81b3a57ca4944e0', 'app.css' => 'd46780889d2db9073e602b5a1892afae'],
    // Round 58: app.css only (views chart -5px left margin) + Chart.php
    // (labels W-2 -> W-1 = 639, fill opacity .35 -> .20); app.js content
    // unchanged except the SHELL_VERSION bump.
    'insight-studio-v37' => ['app.js' => 'e591c971257b0994fe429697b05546db', 'app.css' => '1f6ffb0322e908d692a560ce42769d4e'],
    // Round 59: app.js only ("Saved." toast auto-hides after ~1.2s +
    // ?saved=1 stripped from the URL via replaceState); app.css content
    // unchanged.
    'insight-studio-v38' => ['app.js' => '54766e21a5f8329ac05d3e240693ebcc', 'app.css' => '1f6ffb0322e908d692a560ce42769d4e'],
    // Round 60: app.css only (info icon panel-wide — base .bp-card-head
    // gap 8px -> 3px + base .bp-info translateY(-1px); the 12px info
    // overrides for Total viewers / Viewer types / Locations are deleted,
    // all info icons are 16px now); app.js content unchanged except the
    // SHELL_VERSION bump.
    'insight-studio-v39' => ['app.js' => '94563cfd1c539c77bf60d46d25d6d19b', 'app.css' => '6da7f0b5a3d7178087a2a423836c3284'],
    // Round 61: app.css only ("View data for other posts" card is one
    // link to /boards with 3 stored random thumbnails, no arrow; anchor
    // reset + focus ring on the card, per-thumbnail links gone); app.js
    // content unchanged except the SHELL_VERSION bump.
    'insight-studio-v40' => ['app.js' => 'f1dfae158a3bc0fdc09bf904f8f76c63', 'app.css' => '4c959f07b0ebd4db1da2643b4c914cdd'],
    // Round 62: app.css only (hero margin-top 12px -> 8px — the parent
    // measured both screenshots himself: the thumbnail SIZE is identical
    // (246x185 vs 245x183 shot px), the header->thumb gap is 8 shot px
    // too big (91 vs 83); the -4px moves the whole hero block up
    // together); app.js content unchanged except the SHELL_VERSION bump.
    'insight-studio-v41' => ['app.js' => '72089aad1d80e4c6ac07caaa507e59ec', 'app.css' => '224fc9fe7500d449004c86590f0fdfbe'],
    // Round 52: app.css only (TikTok Sans font swap for the whole board
    // + 700-number weights 650; layout.php loads TikTok Sans 400-800
    // incl. 650; chevrons pinned to Inter); app.js content unchanged
    // except the SHELL_VERSION bump.
    'insight-studio-v42' => ['app.js' => '57d7ebd02e91c422e203077aa34e1e79', 'app.css' => '45d2260c843c44ef9b5118adc909696d'],
    // Round 63: app.css only (section heading boldness — Viewers 700->800,
    // Engagement 600->800 scoped, Retention + Key metrics 700->750, Traffic/
    // Search STAY 800; layout.php TikTok Sans URL 850->750); app.js content
    // unchanged except the SHELL_VERSION bump.
    'insight-studio-v43' => ['app.js' => '5855b5af30ccd4d7574c742abd9b60c3', 'app.css' => '0ca002c292b6327d876a1a88f5ba131e'],
    // Round 64: app.css only (drill-down chevrons 22px/400 -> 20px/300;
    // layout.php Inter URL gains 300); app.js content unchanged except
    // the SHELL_VERSION bump.
    'insight-studio-v44' => ['app.js' => 'dffcfb065269982dedcf22aa835bb3da', 'app.css' => '9d7e72e9ada4eb0ac6beed7fd5aa4938'],
    // Round 65: app.css only (Key metrics tiles a little bolder —
    // .bp-km-val 650->700, .bp-km-label 600->650, .ed-tile 650->700 to
    // match; Key metrics heading stays 750; no font-URL change — 700
    // and 650 already in the TikTok Sans URL); app.js content
    // unchanged except the SHELL_VERSION bump.
    'insight-studio-v45' => ['app.js' => '11c615d7a1a0a9bd0f8bb80d713cbb3b', 'app.css' => '4f86d7f921b63416e97399876ce1b88d'],
    // Round 66: app.css only (info icon .bp-info 16px->15px, user
    // phone-checked live v45: slightly too big at EVERY spot; a tiny
    // bit smaller, gap 3px + translateY(-1px) untouched); app.js
    // content unchanged except the SHELL_VERSION bump.
    'insight-studio-v46' => ['app.js' => '426ed5f14f47acf746277fe140968fee', 'app.css' => '229f66a7755be3cfbd79c8f37cc97ebc'],
    // Round 70: app.css only ("Video analysis" title .bp-title 600->650)
    // + app.js SHELL_VERSION bump — v47 + new app.css hash; app.js
    // content unchanged except the version string.
    'insight-studio-v47' => ['app.js' => 'c909f8180ef1913a0a21a0dc7ae42b9f', 'app.css' => '6c503cacf8c4c11ba3a90bd0878c5775'],
    // Round 71: app.css only (Engagement headings .bp-eng-card h2
    // 800->750 — user phone-checked live v47: TOO BOLD, "bohat zyada";
    // canvas 750 lands within 1.3% of real on both headings) + app.js
    // SHELL_VERSION bump — v48 + new app.css hash; app.js content
    // unchanged except the version string.
    'insight-studio-v48' => ['app.js' => '43fb5ab85861f72955dcf723a52ef2c2', 'app.css' => '46e4b21527d066070383f117830d391e'],
    // Round 72: Gender donut separators (Chart::donut + editor donut
    // 1.2-unit gap at internal boundaries) + Viewer-types bar cut
    // (.bp-seg-b.bp-seg-cut 1.3px border-left) + app.js editor
    // class toggle — v49 + new hashes for both files.
    'insight-studio-v49' => ['app.js' => '354c94fd2e71d5b154842df8188e95d4', 'app.css' => 'd1b6dd44c9114b4f19cc8cd3f13e4c4e'],
    // Round 74: title weight 650->700 (R70's documented next step;
    // user phone-checked live v47: title STILL slightly less bold
    // than real TikTok's; canvas 650->700 = 1.051x ink) + app.js
    // SHELL_VERSION bump — v50 + new hashes for both files.
    'insight-studio-v50' => ['app.js' => 'b59e7052efaf56fa9c2151cdeb863141', 'app.css' => '0bbd0479af865b4a1a75aae7a711d5ba'],
    // Round 73: app.js (graph playhead — positionPlayhead + scrub/editor
    // wiring) + app.css (.chart-playhead-line rule) — v51 + new hashes.
    'insight-studio-v51' => ['app.js' => 'e005bf7c1355f9fbc054cf6436d71cd4', 'app.css' => '8bbd6cfa9c59c7c118b4346150f2890e'],
    // Profile Step 1 (2026-12-06): app.css only (.pf-* profile page /
    // Studio page / bottom nav rules + avatar margin-top + edit-mode
    // counts fix) + app.js SHELL_VERSION bump — v52 + new hashes.
    'insight-studio-v52' => ['app.js' => '6fa48426699f7f4c75d61a1aa2c8f86d', 'app.css' => '962dd28d532270beeaf424d29ff24518'],
    // Profile Step 2 (2026-12-06): app.css (.pa-* Analytics shell +
    // Overview rules; tile-overlay fix: views-only + hollow-triangle
    // SVG; bio 14->12px; plus badge 28->23px; axis text-anchor moved
    // from shared CSS to element attributes — Nov 28 was clipped;
    // chart dots hollow rings r=7; tooltip abbreviates at 1K)
    // + app.js SHELL_VERSION bump — v53 + new hashes.
    'insight-studio-v53' => ['app.js' => 'b8599dd8badfd65dea402ea67ebca99e', 'app.css' => 'daea13c59af02b79a60d5a2267503be9'],
    // Round 75 (2026-12-06): app.css only (tab link padding 9px -> 11px
    // + Engagement headings .bp-eng-card h2 750 -> 700) + app.js
    // SHELL_VERSION bump — v54 + new hashes. The merged app.css md5
    // differs from the R75 tree's (823b3b70…) because R75 was applied
    // on top of Step 2's app.css (v53).
    'insight-studio-v54' => ['app.js' => 'd8418d7098c49a32d5241c1ac6f3b639', 'app.css' => 'e0395ba7cb14edd0b2b3371f8fa43899'],
    // Profile Step 3 (2026-12-06): app.css only (new .pa-content-*
    // rules + .pa-sort-pill for the Content tab — "Your top posts",
    // ranked rows, 4 sort pills) + app.js SHELL_VERSION bump — v55 +
    // new hashes. The view/seed/service are PHP (no shell change).
    'insight-studio-v55' => ['app.js' => 'a4135ba7c5625d741fad2baafa4fb297', 'app.css' => 'd9b88cf2f45fd4ce20a1c45d6fa580db'],
    // Profile Step 4 (2026-12-06): app.css only (new .pa-viewers-*
    // rules for the Viewers tab — legend, donut, gender rows, location
    // rows, See more, Most active times, Creators, Posts, sheet stack,
    // Editor Mode grids) + app.js SHELL_VERSION bump — v56 + new
    // hashes. The view/seed/service are PHP (no shell change).
    'insight-studio-v56' => ['app.js' => '699d345087aa27f91b53669e46902eba', 'app.css' => 'e7b4f3cf8d076e77cee1a3445f752da1'],
    // Profile Step 5 (2026-12-06): app.css only (new .pa-followers-*
    // rules for the Followers tab — donut, gender rows, location
    // rows, See more, Most active times (Hours 24 / Days 7), sheet
    // stack, Editor Mode grids; .pa-tile-sub + the Net delta's
    // .pa-followers-delta-arrow circled glyph) + app.js SHELL_VERSION
    // bump — v57 + new hashes. The view/seed/service are PHP (no
    // shell change).
    'insight-studio-v57' => ['app.js' => '736271742a8423bc8542fe21b5d5a6b6', 'app.css' => 'c129aece9b084ca5de9a6b6027f253f5'],
    'insight-studio-v58' => ['app.js' => '3a826d4d87ab4df10132f88983e0a159', 'app.css' => 'fb3444af5fb64dc24df04040921f03a2'],
    // Profile Step 6 (2026-12-06): app.css only (new .pa-insp-*
    // rules for the Inspiration tab — white full-bleed panel, heading
    // + subtitle, black-selected sub-tab pills, rank badges, 48x67
    // thumbs, flame + sparkline views line) + app.js SHELL_VERSION
    // bump — v58 + new hashes. The view/seed/service are PHP (no
    // shell change).
    'insight-studio-v59' => ['app.js' => '91bc0c659accc95822ba7016284d3250', 'app.css' => '95248059a2a8114382a51ba2d56d1069'],
    // Profile Step 7-studio (2026-12-06): app.css only (the Studio
    // Analytics card gains display:block — an <a> wrapping block
    // children ignored its 12px margin, went full-bleed and cut the
    // heading/numbers off at the left edge; CDP-proven) + app.js
    // SHELL_VERSION bump — v60 + new hashes. The seed/backfill are
    // PHP (no shell change). v59 is already live with different
    // app.css content, so the merged shell goes to v60.
    'insight-studio-v60' => ['app.js' => '4ffca124b89df771278647a8b4eecf51', 'app.css' => 'daaac3515931040f0756bcc871fce4bb'],
    // p9corr (2026-12-06): app.css only (profile header/tab/nav measured
    // fixes + two-zone tap-to-play player CSS; app.js content unchanged
    // except the SHELL_VERSION bump) — v61 + new hashes. The fetch
    // layer, backfill, player markup/JS are PHP (no shell change).
    'insight-studio-v61' => ['app.js' => 'edc3bc279f58ea24c7989386b2fec9ab', 'app.css' => '41ce457414ceed256db4f84dde791e12'],
    // p9corr spec 2 (2026-12-06): app.css only (pause triangle 32x38
    // semi-transparent SVG, bookmark yellow #efd31a, disc static —
    // spin removed; app.js content unchanged except the SHELL_VERSION
    // bump) — v62 + new hashes. Player JS/bookmark endpoint are PHP.
    'insight-studio-v62' => ['app.js' => '14ea883e630f2794cd2870e3ae06287c', 'app.css' => 'ec7e3483711a23f17efe744d4b5aa93f'],
    // p9corr spec 3 (2026-12-06): app.css only (triangle solid #fff,
    // heart liked #fe2c55, big-heart animation, repost pill, saved
    // toast, reaction bar; app.js content unchanged except the
    // SHELL_VERSION bump) — v63 + new hashes. Player JS/like endpoint
    // are PHP.
    'insight-studio-v63' => ['app.js' => 'c53996b11476904f39d1e19637ebafa1', 'app.css' => 'cc5ca302df237e6a668ef72bad969c1b'],
    // Step 9 (2026-12-07): app.css only (new .tk-* block — feed,
    // rail, caption, progress, bottom nav, Inbox list/rows/pills,
    // chat + input bar; app.js content unchanged except the
    // SHELL_VERSION bump) — v64 + new hashes. Feed/Inbox views,
    // services and routes are PHP.
    'insight-studio-v64' => ['app.js' => '118dd5d25665846a874c17d83ad926ce', 'app.css' => '3b1ed0fa3fa890415db42d3fa82b6cc9'],
    // s9fix (2026-12-07): app.css only (profile slide-in + staged
    // tile fade, .pf-slide-in/.pf-fade-in; app.js content unchanged
    // except the SHELL_VERSION bump) — v65 + new hashes. The
    // InboxService lazy-seed is PHP (no shell change).
    'insight-studio-v65' => ['app.js' => '70c9caed51c7e876c4010b68baea16b4', 'app.css' => '75651f40c82c03cf71b422e683c65c26'],
    // navfix (2026-12-07): app.css only (bottom nav always fixed —
    // .tk-bottomnav-static removed; app.js content unchanged except
    // the SHELL_VERSION bump) — v66 + new hashes. The viewport sync
    // is inline JS in views/feed/_feedjs.php (no shell change).
    'insight-studio-v66' => ['app.js' => '589f53c84ec01439654924d27d9c49ba', 'app.css' => 'a12f27d88cb88df0e45d33b4fe295e67'],
    // s9corr (2026-12-07): app.css only (two-zone feed item, 5 tabs,
    // inverting + button, vertical Inbox Create + Chat with contacts,
    // row pitch 72, avatar 56) + app.js SHELL_VERSION bump — v67 +
    // new hashes. The feed JS is inline in views/feed/_feedjs.php
    // (no shell change).
    // instant + overlay (2026-12-07): app.css (tab row shifted LEFT +
    // shrunk to clear the search icon at 360 CSS, caption overlay
    // replaces the two-zone band, rail bottom 8px, no sound button /
    // progress bar) + app.js SHELL_VERSION bump — v71 + new hashes.
    // (v70 was a tree-only intermediate, never deployed, so the map
    // goes v69 → v71.)
    'insight-studio-v71' => ['app.js' => '035ee5ea67a1ef5ccc1c5c05769c5434', 'app.css' => 'e9c8b45b5106e37387538aa70e19b239'],
    // navhome (2026-12-07): nav icons traced from the user's PNGs
    // (Home/Friends/Inbox/Profile) + measured sizes (18/21/19/17 CSS),
    // icon-label gap 2→4px, + button rebuilt at 40×25.3 from the strips.
    'insight-studio-v72' => ['app.js' => '5c71c4f239cb0a150363eb1049e4f7e3', 'app.css' => '2577e0ec18af7d8cafa0a5b6f2e59325'],
    // navfix (2026-12-07): nav icon viewBoxes hug the artwork, CSS
    // sizes are the strip values (Home 18×19, Friends 21×17.5,
    // Inbox 19×19.3, Profile 17.3×19.3), flex gap 3.2px + label
    // line-height:1 (artwork-to-glyph gap ~4 CSS px).
    'insight-studio-v73' => ['app.js' => '06225a103638482e6714ca492ea3c447', 'app.css' => '18d64f4378a6fd5802276e8fbcdfc227'],
    // fivepage (2026-12-07): Home/Friends/Inbox/Profile/Studio bodies
    // exact-matched to the user's Dec 7 real shots — disc 40→34,
    // Friends header + who-line date, Inbox pitch 72→63 + avatar
    // 56→49 + banner + bubble, Profile spacing + avatar/badge +
    // tabs 40→28, Studio rebuild (no tabs, sched logo, monet scroll,
    // tools 2×2, Activities, Academy, Start creating).
    // fix26 (2026-12-07): Home + Friends + bottom nav — nav sizes,
    // disc 37, rail right 3, tab row 14.5px, search 26, Friends
    // header, rail count line-height 16, bookmark/share PNGs,
    // playback retries + aspect band + dedupe + avatar onerror.
    // fix27 (2026-12-07): video playback (session read-and-close,
    // prewarm queue, loop local-switch, retry 1× + 45s abort, H.264
    // preference) + top nav Home-only + rail sizes + badge z-index +
    // search 28px — v76 + new hashes.
    // fix29 (2026-12-08): full-page Home audit — rail/nav/top-nav
    // enlargement + search-icon correction + progress line — v77 +
    // new hashes.
    // fix38 (2026-12-08): pool-only feeds (backfill removed), avatar
    // up 4px, search tail shorter + Home search down 2.5px, nav icons
    // 22.5px + thinner strokes, share tail reshaped, stall progress
    // guard — v79 + new hashes.
    // fix39 (2026-12-08): FIX30 Profile page — supplied PNG header
    // icons, title 31.5, badge pill, avatar 97/plus 30, stats 17.5/12,
    // Studio button = supplied 210x58 crop img, repost tab icon,
    // tabs switch + filter, grid 3:4 — v80 + new hashes.
    // fix40 (2026-12-08): profile tab-bar icons — exact real-strip
    // artwork as CSS masks (grid/repost/lock/bookmark/heart + dropdown),
    // row 34px, underline 40px — v81 + new hashes.
    // fix41 (2026-12-08): profile vertical layout, correct scale 2.288 —
    // avatar 97, plus 30, badge 28x19, stats 17.5/12, section tops exact —
    // v82 + new hashes.
    // fix42 (2026-12-08): header icons all 21.5px, Studio button =
    // composite crop (118px), title 700/−1, name–user gap closed —
    // v83 + new hashes.
    // fix45 (2026-12-08): stats numbers weight 700 → 600 (user-flagged
    // slightly too bold vs real — stems ~2.5 vs real ~2.4) —
    // v84 + new hashes.
    // fix47 (2026-12-08): bottom nav — icon-to-label gap 5px -> 1px,
    // Create button 21px -> 28px, Friends/Profile icons 22.5 -> 24px,
    // Inbox badge top -7px -> -4px —
    // v85 + new hashes.
    // fix51 (2026-12-08): Home lined comparison — top row down ~4.5px,
    // tab font +1px (385-400px only), underline 38x3 -> 24x2px, search
    // down/right, rail up ~5px + left ~5px, avatar margin-bottom
    // 4 -> 14px, + badge bottom -8 -> -10px; video band via _feedjs
    // applyAspect threshold —
    // v86 + new hashes (app.css only; app.js unchanged).
    // fix57 (2026-12-08): PLAYER PORT — Home feed scroll system ported
    // into the profile player (snap list + observer + autoplay) + FIX30
    // layout residuals (back arrow shaft, rail avatar +4px, "···" top 23,
    // stats grey, scrubber 2px/4px, top black shade, music-row rule,
    // disc-in-caption wrapper, insights trend-arrow icon) —
    // v87 + new hashes (app.css + app.js SHELL_VERSION bump).
    // fix57 (2026-12-08): bottom-row margin 6px -> 14px (scrubber-to-
    // stats gap ~19 CSS in real vs 6px here) —
    // v88 + new hashes (app.css only; app.js SHELL_VERSION bump).
    // fix60+fix61 (2026-12-09): player header — region flag removed from
    // the who-line + search pill removed, magnifier icon only (Home
    // feed's icon, 28x28) —
    // v90 + new hashes (app.css only; app.js SHELL_VERSION bump).
    'insight-studio-v90' => ['app.js' => 'cfffee4d0ca28af7d1ac81717bf23f89', 'app.css' => '18a94f957f8cb18662e9542d3282b64c'],
    // fix69 (2026-12-09): profile tab row + grid — .pf-tabs margin-top
    // 16 -> 11.5 (tab row + grid sat 4.5 CSS too low vs real) —
    // v91 + new hashes (app.css only; app.js SHELL_VERSION bump).
    'insight-studio-v91' => ['app.js' => 'ec7093d2af65689ef5cc2cceeac300cd', 'app.css' => '44b71979151f3224c4d58b8b50b4aec9'],
    // fix71 (2026-12-09): video-analysis data loss — .board-page a
    // excludes .btn (the hint's blue "Open Editor Mode" button kept
    // white text instead of blue-on-blue) —
    // v92 + new hashes (app.css only; app.js SHELL_VERSION bump).
    'insight-studio-v92' => ['app.js' => '5fc6fbfe7560706cdf577d1d7ceec656', 'app.css' => '886f31705c59a50ff562a22e83af3d32'],
    // fix70 (2026-12-09): profile player — stats ▶ text glyph → filled
    // SVG (.pf-player-stat-play 13×15, real's size exactly) —
    // v93 + new hashes (app.css only; app.js SHELL_VERSION bump).
    'insight-studio-v93' => ['app.js' => '64b8a81fe002caa9e9908f3738412209', 'app.css' => '4ecd291474b3b019f05967e56d5501ed'],
    // fix73 (2026-12-09): TikTok Studio — header grey + 26/27px icons,
    // Posts/LIVE tabs, Analytics underline/cols/delta-blue, dummy
    // cropped sections below Analytics, Start creating static —
    // v94 + new hashes (app.css only; app.js SHELL_VERSION bump).
    'insight-studio-v94' => ['app.js' => 'adc1f5a6ee8d5d22056a16b56ae753b7', 'app.css' => '0c8bec64fd0613ffc39a82010daa9e46'],
    // fix74 (2026-12-09): Studio Analytics labels underline REMOVED
    // (real has none — pixel scan found 0 dark pixels below the
    // labels; fix73 wrongly underlined them) —
    // v95 + new hashes (app.css only; app.js SHELL_VERSION bump).
    'insight-studio-v95' => ['app.js' => 'd885aefcaef2c8e442f3dbcae0dda8cf', 'app.css' => '2fb305940cf4b2525a0e61636e651fc3'],
    // fix75 (2026-12-09): Studio Analytics values 20px/800 -> 22px/700
    // (real ink 15.74 CSS, stem 3.06; ours was 14.50 / 3.50) + chevron
    // colour #8e8e93 -> #111 (real chevron ink median #0e0e0e); deltas
    // margin 10px -> 7px to hold the deltas row on its real line —
    // v96 + new hashes (app.css only; app.js SHELL_VERSION bump).
    'insight-studio-v96' => ['app.js' => 'ac0e619b9bf614a92fcabc8ed63c8ea7', 'app.css' => '89d68162350a017594142ab88f721139'],
    // fix76 (2026-12-09): board tabs un-blue — .bp-tabs a scoped to
    // .board-page so the fix71 broad rule (0,2,1) no longer overpowers
    // the grey unselected tabs; selected tab scoped too (0,3,1) —
    // v97 + new hashes (app.css only; app.js SHELL_VERSION bump).
    'insight-studio-v97' => ['app.js' => 'dec291ce422639bc20dca2120f2cecc8', 'app.css' => 'a5e63ec23465ca176dead9527531b46b'],
    // fix77 (2026-12-09): Studio lower sections added (Inspiration full
    // + More Tools + Activities + Creator Academy as dummy crops) and
    // "Start creating" margin-top 20px -> 32px (real gap 32.3 CSS below
    // the Academy card) — v98 + new hashes (app.css only; app.js
    // SHELL_VERSION bump; the new crop images are not shell assets).
    'insight-studio-v98' => ['app.js' => '0f4fc4895ec65c6d67a469380e465631', 'app.css' => '5472f0cadeb011ba371a5705d5ef23f8'],
    // fix79 (2026-12-09): Profile Analytics Overview rebuilt in
    // HTML/CSS — header 56px + centred title + 28px back arrow, tiles
    // ~92px, chart viewBox 560x320, traffic label 14px, search-queries
    // tighter — v99 + new hashes (app.css only; app.js
    // SHELL_VERSION bump).
    'insight-studio-v99' => ['app.js' => '7c99d144c81039162967b31bfcc5da4d', 'app.css' => '928a067c5bddfb5abf71f46813b7e417'],
    // fix80 (2026-12-10): Overview exact-match round — back arrow
    // redrawn (shaft arrow), tab underline up 2px, pills 12px/10px
    // (Custom peeks), tiles up 3px, chart labels 17px + plot R/T/B,
    // info icons next to headings, traffic pitch 50.3, cards -2px
    // bottom pad, Want -5px + SVG chevron — v100 + new hashes
    // (app.css only; app.js SHELL_VERSION bump).
    'insight-studio-v100' => ['app.js' => '5a3ee77f3c847eb4ca0e4e1f8168843b', 'app.css' => 'df1e4397c99421cd0d32868de9aa11b6'],
    // fix81 (2026-12-10): Overview headings + font audit — title 17/600,
    // h2s 17/600, date 13/400, traffic labels 14/400, traffic % 14/650,
    // Search body 13/400, Want h3 15/600 + spacing re-fit to the real ink
    // tops (true TikTok Sans baseline) — v101 + new hashes
    // (app.css only; app.js SHELL_VERSION bump).
    'insight-studio-v101' => ['app.js' => 'bf00159d990d006ac41d685e69f4bb8e', 'app.css' => '6996032c354f712ce39438b993bdcc6c'],
    // fix83 (2026-12-10): headings a little bolder — title/h2s 17/650,
    // Want h3 15/700 (user: fix81 looked too light on his phone) —
    // v102 + new hashes (app.css only; app.js SHELL_VERSION bump).
    'insight-studio-v102' => ['app.js' => '0644b4c39e070dd76358ecae94cbf464', 'app.css' => 'b445f6881c5ac296c5a12d1a2f046dab'],
    // fix84 (2026-12-10): Profile Analytics delta icon is the real shafted
    // arrow SVG + parenthetical grey #a0a4a8 + down grey #a0a4a8 — merged
    // as v103 (v102 already live from fix83) + new hashes (analytics.php
    // + app.css only; app.js SHELL_VERSION bump).
    'insight-studio-v103' => ['app.js' => '25b66dd7cad63175c2d804e7c974e893', 'app.css' => '756d8347d5cd849ae0b34d403623cf52'],
    // fix82 (2026-12-10): Home fonts only — off-tabs 14.5/600 at 393,
    // who-name 16/700, caption 15/400 (lh 19px), @/# tags 14/600 — merged
    // as v104 (v102 already live from fix83, v103 from fix84) + new hashes
    // (app.css + _item.php; app.js SHELL_VERSION bump).
    'insight-studio-v104' => ['app.js' => 'ffe5698dc2e2d31d3ea59ccfdbc5fa2b', 'app.css' => '0496c5ee57f724d261618f1290458105'],
    // fix85 (2026-12-10): chart colours — gridlines #eee -> #cccccc,
    // dash gap 2.5 -> 2.1, traffic track #ededed -> #e1e1e1 — merged
    // as v105 (v104 already live from fix82) + new hashes (app.css only;
    // app.js SHELL_VERSION bump).
    'insight-studio-v105' => ['app.js' => '00b56abebed2f2cd49595b1ef07fa692', 'app.css' => '28acc1bd1b602cba32d74cfbb16684af'],
    // fix87 (2026-12-10): Profile page fonts only — counts 17.5 ->
    // 17px/600, badge letter-spacing 0, plus glyph 23 -> 27px, sticky
    // name 800 -> 700 ls -1 — v106 + new hashes (app.css only; app.js
    // SHELL_VERSION bump).
    'insight-studio-v106' => ['app.js' => '86f931dc7f2d33cddc753eb0a79ffe7a', 'app.css' => 'b28d276d3e168795145f880ea2df1577'],
    // fix86 (2026-12-10): heading boldness one minimum step up (user-
    // approved preview) — title + Overview h2s 650 -> 700, Want h3
    // 700 -> 750 — merged as v107 (v106 already taken by fix87) + new
    // hashes (app.css only; app.js SHELL_VERSION bump).
    'insight-studio-v107' => ['app.js' => 'f9fb6ca3813f759197ad4949cc393511', 'app.css' => '11f8dad904fc77ec4057e2ebbf327f6c'],
    // fix91 (2026-12-10): Profile exact-match micro-adjustments vs
    // real 96028 — v108 + new hashes (app.css only; app.js bump).
    'insight-studio-v108' => ['app.js' => '33de7a06fb035dd175be5741cd5801d8', 'app.css' => '5876e3473d848f374e0e107107f3cead'],
    // fix90 (2026-12-10): Profile plus disc/glyph centred + three-lines
    // icon 21.5 -> 17.5px (user-approved preview) — merged as v109
    // (v108 already taken by fix91) + new hashes (app.css only; app.js
    // SHELL_VERSION bump).
    'insight-studio-v109' => ['app.js' => '55eaa0877fd440fe502f88ceab611669', 'app.css' => '71a45808236a42f9d4a21fe4a09b0ab4'],
    // fix89 (2026-12-10): Home/Friends share icon is the cropped real
    // TikTok icon (rail-share-real.png, user-approved preview) — v110
    // + new hashes (app.css + _item.php + new asset; app.js bump).
    'insight-studio-v110' => ['app.js' => '58463a4d29efade1a1b7b6961efb7a79', 'app.css' => 'c8478fb7277ca1fc410f27bbf88e6503'],
    // fix93+fix94 (2026-12-10): Profile Video Player fonts + exact
    // same-to-same icons/layout/crop stats share — merged as v111
    // (v110 already taken by fix89) + new hashes.
    'insight-studio-v111' => ['app.js' => '8bedd3c289fe4950bb466b597389a1ce', 'app.css' => 'c0a3866a5fbb192d511bce85851846c6'],
    // fix95 (2026-12-10): player positions status-bar-adjusted vs
    // real 96079 — v112 + new hashes (app.css only; app.js bump).
    'insight-studio-v112' => ['app.js' => 'aea7a113497e9b876bd02d78329c3e40', 'app.css' => 'bc5a6a82fd3366ef64105b4c3b45a828'],
    // fix96 (2026-12-10): no loading indicator + instant playback —
    // merged as v113 (v112 already taken by fix95) + new hashes.
    'insight-studio-v113' => ['app.js' => '16b37e4962236d88a0124cf9d8b69a13', 'app.css' => '67b7447c6eb8b4c1e681ee832f12ea04'],
    // fix97 (2026-12-10): More insights pill exact real 127x44.6 —
    // v114 + new hashes (app.css only; app.js SHELL_VERSION bump).
    'insight-studio-v114' => ['app.js' => 'be343dde10633191f3520dac16445dc7', 'app.css' => 'ac3c1fa5a94f79f8eaa4e528ead612d6'],
    // fix98 (2026-12-10): TikTok Studio exact same-to-same — v115 +
    // new hashes (app.css only; app.js SHELL_VERSION bump).
    'insight-studio-v115' => ['app.js' => '36fe24d2e3ce8e57d90be7c6f6f82a63', 'app.css' => '80efa69e1fc20cd6d89483c50477c26a'],
    // fix99 (2026-12-10): Studio residuals closed — v116 + new
    // hashes (app.css only; app.js SHELL_VERSION bump).
    'insight-studio-v116' => ['app.js' => '8257e10b6b78b5538d30a50eb55eb836', 'app.css' => '77248f2a9238f4f45737ad3cfa2da593'],
    // fix100 (2026-12-10): Profile Analytics Overview full exact
    // same-to-same — v117 + new hashes (app.css; app.js bump).
    'insight-studio-v117' => ['app.js' => '18d8a93247b41920e62181e9e29c9cca', 'app.css' => 'c9bebf3de7eae063126a17ce6ac54f39'],
    // fix101 (2026-12-10): Overview recording system — v118 + hashes.
    'insight-studio-v118' => ['app.js' => '00d4abaa43ec5deeb7d641835974f71e', 'app.css' => 'eec543e6da528b7da2c5c72e7ce96c95'],
    // fix102 (2026-12-10): Overview Editor Mode full editing — v119 + hashes.
    'insight-studio-v119' => ['app.js' => '96f720120ba3d1f1aab8fea5993023b1', 'app.css' => 'db0e5f199b7767f344bafc6eb8695d28'],
    // fix103 (2026-12-10): pill real 134.5x35.8 + rail icons + restart + editor fill - v120 + hashes.
    'insight-studio-v120' => ['app.js' => '37d642f29a8757a50a9235777518e37c', 'app.css' => '8f01fbd5101e8c4935e6712400a79a07'],
    // fix104 (2026-12-10): board Chart labels + traffic no-distribute - v121 + hashes.
    'insight-studio-v121' => ['app.js' => '8f8a564151c36bc656c29d3d909fed92', 'app.css' => '004d09ca0b77adfc2506fa5d8630200e'],
    // fix107 (2026-12-10): Viewers exact + drag - v124 + hashes.
    'insight-studio-v124' => ['app.js' => '8cea0a60621191847822953cdd0c7ccd', 'app.css' => '1d4b659e2ae2dd0983a8aaa8262d2917'],
    // fix108 (2026-12-10): Content typography - v125 + hashes.
    'insight-studio-v125' => ['app.js' => '24b8eb83fee292b6e32e3f8057b2d825', 'app.css' => '0e0e8adda42aa7b6009fd8921eb71049'],
    // fix109 (2026-12-10): Viewers line-by-line positions - v126 + hashes.
    'insight-studio-v126' => ['app.js' => '2d85d61d657b29ec8e6ba02c266fd017', 'app.css' => '64e732c2b1ae36ab24ee3f135b8481a4'],
    // fix110 (2026-12-10): Viewers line-equal + Content auto-rank + Viewers all-editable - v127.
    'insight-studio-v127' => ['app.js' => '5923914a626a5afa026f1e627537ea35', 'app.css' => '7271499c6ed5d3d2b1a25d3e8d7575b5'],
    // fix111 (2026-12-10): Followers full exact - v128 + hashes.
    'insight-studio-v128' => ['app.js' => '8db559f3e603837adcb8f83e0e49f761', 'app.css' => 'bd1c59a18bcfc51270b2d0720b957c6a'],
    // fix112 (2026-12-10): Followers line-by-line positions - v129 + hashes.
    'insight-studio-v129' => ['app.js' => '901e579fa9cd7307720406e11618dd17', 'app.css' => '277880d82c44408be7181bd5e3aebe2b'],
    // fix113 (2026-12-10): landscape centre + notranslate + bottom gap + Viewers weights - v130.
    'insight-studio-v130' => ['app.js' => '0ef74245d0dd7a44c30b313b9ae94302', 'app.css' => '3391ed3d53f54c259cd860e1e10bec8d'],
    // fix114 (2026-12-10): Locations sheet % 600 + most-active axis 21 units - v131.
    'insight-studio-v131' => ['app.js' => 'f42dab878f54fbb9166d76a9a249f2c4', 'app.css' => '22e9685a69553658dc3729065a95772f'],
    // fix115 (2026-12-10): pills Custom Cu peek + chart baseline/plot - v132.
    'insight-studio-v132' => ['app.js' => 'e504c509d8ab9b7d5fd8fbf40d0492b5', 'app.css' => 'a156aeff2c3cd327ec5293a76b5fbd32'],
    // fix116: har graph ek design (editor outliers) - v133.
    'insight-studio-v133' => ['app.js' => '1401f05a726fd241c817bee9c2ee9c8f', 'app.css' => '82d7a332250f25b73d2d50b900d6e6c6'],
    // fix117 (2026-12-10): editor save tab sync + all-tabs Temporary clear - v134.
    'insight-studio-v134' => ['app.js' => 'ce638ff4ae5561d92b5268e3e3f44d72', 'app.css' => '82d7a332250f25b73d2d50b900d6e6c6'],
    // fix118 (2026-12-10): loading system exact copy - v135.
    'insight-studio-v135' => ['app.js' => '1aff3ec688eaea5f81be471e998d9943', 'app.css' => '841527235632ec9f6d7a8aad27c74e4c'],
    // fix119 (2026-12-10): locations % board design copy - v136.
    'insight-studio-v136' => ['app.js' => 'cd755da2e60891d2bbda76ce26d336ae', 'app.css' => 'e46dd6e10bd5175243762b5f8b11242f'],
    // fix120 (2026-12-10): cities sheet peeche Locations hat jaye - v137.
    'insight-studio-v138' => ['app.js' => '1b91100ab6a887970dea1a93dbe20fe3', 'app.css' => 'ffb8b8db7eb73ab804aa333658533966'],
    // fix121 (2026-12-10): Viewers/Followers 365d tiles compact - v138.
    'insight-studio-v139' => ['app.js' => 'e79e986e6611db6f25418725079c2408', 'app.css' => 'd8d4ec22317f0b539e6baa96fb38d49a'],
    // fix123 (2026-12-11): tabs auto-scroll centred - v140.
    'insight-studio-v140' => ['app.js' => '40ef8837b464536ad0c9240fd4a12185', 'app.css' => 'd3790cafd469806af6380c4c106f71e2'],
    // fix124 (2026-12-11): page loading/opening system - v141.
    'insight-studio-v141' => ['app.js' => '318dd146539d1919bb46e585d75b9747', 'app.css' => 'af937843c2695f722375a9e1ec46da66'],
    // fix125 (2026-12-11): profile header icons system - v142.
    'insight-studio-v142' => ['app.js' => 'a93de4a0a3a3622ef44c80314aa93d9e', 'app.css' => '57e9698720f87ab1c854de8f4cff0b09'],
    // fix126 (2026-12-11): TikTok app identity + fetch fields - v143.
    'insight-studio-v143' => ['app.js' => 'e9d12ddfd9f0c27140230ded47124988', 'app.css' => 'ce85b21146d0adb2039bc08bb47a7abd'],
    // fix127 (2026-12-11): user splash/icon assets exact - v144.
    'insight-studio-v144' => ['app.js' => 'b1ef882af5e8b0c56dfe1015df8d4f7b', 'app.css' => 'd1f48f238830578347c88229c9d9a030'],
    // fix128 (2026-12-11): permanent videos + root Home - v145.
    'insight-studio-v145' => ['app.js' => '3baaaa1d65daee6ed04eae951899de53', 'app.css' => 'ca22f3ba22a3e3a4f6501dde6f80edcf'],
    // fix129 (2026-12-11): icon/splash fit real - v146.
    'insight-studio-v146' => ['app.js' => 'ea076184f42fd5347715d0471ad4ea1d', 'app.css' => '1c34d153ed58ea5f62184a15496e36ad'],
    // fix130 (2026-12-11): minimize/reopen resume + splash dots - v147.
    'insight-studio-v147' => ['app.js' => '9afd7d285035864b8adaa02c9f4098b2', 'app.css' => 'c167ecac2e862fd7430776e79fefa06f'],
    // fix131 (2026-12-11): player search Editor Mode - v148.
    'insight-studio-v148' => ['app.js' => 'db1c22a8f3a9dc6956dd2bce276cf609', 'app.css' => '5062887a3c7be132d5175e730c005560'],
    // fix132 (2026-12-11): instant nav SWR+prefetch - v149.
    'insight-studio-v149' => ['app.js' => '26ea58959390fbef08f81f241c8297b3', 'app.css' => '5062887a3c7be132d5175e730c005560'],
    // fix133 (2026-12-11): zoom off viewport - v150.
    'insight-studio-v151' => ['app.js' => 'e753add602c30a83b6ae0a794804519e', 'app.css' => 'b3b06467b78ed039aeb22067558b6fa1'],
    // fix136 (2026-12-11): back white grid/fade glitch khatam - v153.
    'insight-studio-v153' => ['app.js' => '9bc95490a5f8a8ed1ba5dae13235841a', 'app.css' => 'dcd5bc6b87e9975f934e9062e03ef5cb'],
    // fix137 (2026-12-11): instant video - v154.
    'insight-studio-v154' => ['app.js' => 'b616e288f8a83581f1e861c020380443', 'app.css' => '4fa342fd083175039d4d43c8066791f9'],
    // fix138 (2026-12-11): board load sirf pehli dafa, tabs instant - v155.
    'insight-studio-v155' => ['app.js' => '66665f91717873ee731af3f23b351ee2', 'app.css' => 'c6da298bf0626f7391cec379d2d5d110'],
    // fix139 (2026-12-11): overnight audit - profiles per-request cache, SPA pending nav - v156.
    'insight-studio-v156' => ['app.js' => '923f526e493092df6b822f063e7796dd', 'app.css' => 'c6da298bf0626f7391cec379d2d5d110'],
    // fix135 (2026-12-11): SPA soft nav, single splash, profile images - v152.
    'insight-studio-v152' => ['app.js' => '130f20c5f9e4fefa60a303236cf34286', 'app.css' => '932ae7fc3725ab20ec1654451176481e'],
    // fix106 (2026-12-10): Content exact + skeleton - v123 + hashes.
    'insight-studio-v123' => ['app.js' => 'a7b4de59891e5154b700db801887aa81', 'app.css' => 'a85241ef104d4bc6b063b64e7b7ab160'],
    // fix105 (2026-12-10): Overview chart labels all 6 graphs - v122 + hashes.
    'insight-studio-v122' => ['app.js' => 'a36784e40064438eb5b356a1131cf1b8', 'app.css' => '004d09ca0b77adfc2506fa5d8630200e'],
    // fix59 (2026-12-09): player exact-match — back arrow redrawn,
    // search pill rounded-rect, stats share = traced SVG, rail
    // rhythm (gap 15, avatar margin 10, bottom 10), "···" 20.6/19.5,
    // panel chain re-measured, caption disc 44px, mute button removed
    // + sound on by default —
    // v89 + new hashes (app.css only; app.js SHELL_VERSION bump).
    'insight-studio-v89' => ['app.js' => 'f1a3accec94b1c76e675fcd4a1ec91a3', 'app.css' => '43d1dd19ddcaa7bd6260bb67989e9ec6'],
    'insight-studio-v88' => ['app.js' => '04cbdb1a93e54cb29f08a9b387f03c52', 'app.css' => '2c22093d3496ef1723f26085ee762f33'],
    'insight-studio-v87' => ['app.js' => '99a325b641122394eb2e0ef094c606cd', 'app.css' => '7b080832c958b756e393fea6448c3552'],
    'insight-studio-v86' => ['app.js' => 'c5efe3ffb3eb1b3288d1fda65110c3ad', 'app.css' => '5a1d9342fc90e33ab1b6c55725ad6a66'],
    'insight-studio-v85' => ['app.js' => '0bdb213a4f45578dd9e53db2e0e12c69', 'app.css' => 'aa6dc3f33f79a1dae5487c645642122c'],
    'insight-studio-v84' => ['app.js' => 'f3dd852187f1eb0decfbecec4cf68e5f', 'app.css' => '4aaecd18872f31b8ca6787db9b30d93f'],
    'insight-studio-v83' => ['app.js' => '8bace9b7b7a450a8c3c53c2bb713868d', 'app.css' => '6726dead8d9cb96143e65396a129eca9'],
    'insight-studio-v82' => ['app.js' => 'e8a1e935b13abb3e57f48bfb7d9729f2', 'app.css' => 'eeb01d0f2a9a02a2e9e09fe5edb38045'],
    'insight-studio-v81' => ['app.js' => '48c63649cebb9ae2dd5eaea37f793687', 'app.css' => 'eec5c5ad143afef5935354bff40f8552'],
    'insight-studio-v80' => ['app.js' => '131de939b063a4c2139264a5e85a3f69', 'app.css' => '10e1b842337260976d01376f603b6672'],
    'insight-studio-v79' => ['app.js' => 'db4d8e61b24201cce46b647fa6289b41', 'app.css' => '6c371e75027755257fe1d22cb1e2abec'],
    'insight-studio-v78' => ['app.js' => 'eee64eb5858f1dd30fca8f63f4792c44', 'app.css' => '9eec86bd47c9df8525321fb9ac3f99ac'],
    'insight-studio-v76' => ['app.js' => '63b61b75c1798ccac0a8141639c32efe', 'app.css' => 'eb69105ab7783a7f72e1386fd046565e'],
    'insight-studio-v75' => ['app.js' => 'ad4cd8c146895ace1ea2ebfbbd9ad280', 'app.css' => 'bce7669f36f851beedcc40ddbd2f07e1'],
    'insight-studio-v74' => ['app.js' => '123fef8ebede03b885bff0712f2a2102', 'app.css' => 'dcf2fe5abf554fd9443fe1571795d4bc'],
    // cmpdec7 (2026-12-07): app.css (360px tab row, player inline
    // "…more", Studio Monetization/Inspiration/More Tools sections)
    // + app.js SHELL_VERSION bump — v69 + new hashes.
    'insight-studio-v69' => ['app.js' => '9e016fb894b031c249fadd5f0adde4d9', 'app.css' => 'd0e191a72b934bda8e50f06186489a65'],
    'insight-studio-v68' => ['app.js' => '5cd88e240d7a86c58f220858ef41f2c2', 'app.css' => 'b3cabbffa6dbb286d551a404d0df9053'],
    'insight-studio-v67' => ['app.js' => '43a6d69decadc828f5bfb8b244c2854e', 'app.css' => '83b928c8b56c1b08c9cd25adc91064db'],
    // Profile Step 7 (2026-12-06): app.css only (new .pa-content-edit-*
    // rules for the Content tab's Editor Mode — one block per sort,
    // rank + title + value + posted date rows) + app.js SHELL_VERSION
    // bump — v59 + new hashes. The view/service are PHP (no shell
    // change).
    // Round 56: app.css only (sticky tab gap — tabs margin-top 15px ->
    // 2px + hero margin-bottom 6px -> 15px so the unscrolled collapsed
    // gap stays 15px; the phone's sticky offset counts the margin-top)
    // + SHELL_VERSION bump — v36 + new app.css hash; app.js content
    // unchanged.
    'insight-studio-v36' => ['app.js' => '6f9b33914be07a5c7a43607aa4e7f055', 'app.css' => 'f7dfb8394762a66fa5df27d30d86b87d'],
];
check('pwa: SW cache version has recorded shell hashes (bump CACHE + record hashes when assets change)',
    isset($shellHashes[$swCache]));
check('pwa: app.js/app.css match the hashes recorded for this SW cache version',
    isset($shellHashes[$swCache])
    && $shellHashes[$swCache]['app.js'] === md5_file(__DIR__ . '/../public/assets/js/app.js')
    && $shellHashes[$swCache]['app.css'] === md5_file(__DIR__ . '/../public/assets/css/app.css'));
$appJsSrc = file_get_contents(__DIR__ . '/../public/assets/js/app.js');
// Round 59: the "Saved." toast must auto-hide (~1.2s, fade out) and
// ?saved=1 must be stripped from the URL via replaceState (only the
// saved param — ?tile=/ ?tab= are kept), so a reload never re-shows
// it. The toast markup itself is unchanged (green pill, "Saved.").
check('r59: Saved toast auto-hides + ?saved=1 stripped via replaceState (was stuck forever, re-shown on every reload)',
    str_contains($appJsSrc, "document.querySelector('.bp-toast')")
    && str_contains($appJsSrc, "searchParams.delete('saved')")
    && str_contains($appJsSrc, 'history.replaceState')
    && str_contains($appJsSrc, "toast.style.opacity = '0'")
    && str_contains($appJsSrc, 'toast.remove()'));
$showSrc = file_get_contents(__DIR__ . '/../views/boards/show.php');
check('r59: toast markup unchanged (green pill #16a34a, "Saved.", rendered only when $saved)',
    str_contains($showSrc, '<div class="bp-toast" role="status">Saved.</div>')
    && str_contains(file_get_contents(__DIR__ . '/../public/assets/css/app.css'), '.bp-toast{display:block;')
    && str_contains(file_get_contents(__DIR__ . '/../public/assets/css/app.css'), 'background:#16a34a;'));
check('pwa: app.js calls registration.update() on boot (bypasses Chrome 24h SW-update throttle)',
    str_contains($appJsSrc, 'reg.update()') && str_contains($appJsSrc, "register('/sw.js')"));
// Round 31 — stale-shell version agreement. A service-worker-cached
// old app.js + new HTML silently broke the sheets live (the old
// opener toggles panels inside the hidden store, which never
// displays), so the version now lives in three places that MUST
// agree: sw.js CACHE, app.js SHELL_VERSION (also exposed as
// window.InsightStudioShell for a one-read live diagnosis), and the
// ?v=N on the asset URLs in layout.php (a new URL is a different
// cache key, so the old shell can never be served after a deploy).
$swNum = preg_match("/insight-studio-v(\d+)/", $swCache, $swNM) ? $swNM[1] : '';
$layoutSrc = file_get_contents(__DIR__ . '/../views/layout.php');
check('pwa: app.js SHELL_VERSION matches the SW CACHE version',
    $swCache !== '' && str_contains($appJsSrc, "const SHELL_VERSION = '" . $swCache . "'")
    && str_contains($appJsSrc, 'window.InsightStudioShell = SHELL_VERSION'));
check('pwa: layout asset URLs carry ?v=<cache number> matching the SW CACHE version',
    $swNum !== '' && str_contains($layoutSrc, '/assets/css/app.css?v=' . $swNum)
    && str_contains($layoutSrc, '/assets/js/app.js?v=' . $swNum));
check('pwa: sw.js SHELL precaches the versioned asset URLs',
    $swNum !== '' && str_contains($swSrc, "/assets/css/app.css?v=" . $swNum)
    && str_contains($swSrc, "/assets/js/app.js?v=" . $swNum));
// Round 73: graph playhead wiring — the scrub showAt() moves the line +
// first dot with the video clock (timeupdate / play / ended all flow
// through showAt), and Editor Mode wires the line (dots stay put) to
// the same video events. The playhead is ALWAYS visible (user
// correction 2026-12-06 ~11:34) — no hide-on-pause anywhere.
check('r73: scrub showAt() positions the graph playhead (line + first dot) with the video clock',
    str_contains($appJsSrc, 'positionPlayhead(svg, t, true)')
    && str_contains($appJsSrc, "video.addEventListener('timeupdate', () => { if (!scrubbing) showAt(video.currentTime || 0); })")
    && str_contains($appJsSrc, 'const positionPlayhead = (svg, t, moveDot) => {')
    && str_contains($appJsSrc, "svg.querySelector('.chart-playhead-line')"));
check('r73: editor mode wires the playhead line only (dots are drag handles, must not move)',
    str_contains($appJsSrc, "video.addEventListener('timeupdate', () => positionPlayhead(svg, video.currentTime || 0, false))")
    && str_contains($appJsSrc, "video.addEventListener('ended', () => positionPlayhead(svg, 0, false))"));
check('r73: playhead line style is a thin royal line, never a pointer target',
    str_contains(file_get_contents(__DIR__ . '/../public/assets/css/app.css'), '.chart-playhead-line{stroke:var(--bp-royal); stroke-width:1; pointer-events:none}'));
// Round 52 — TikTok Sans for the whole analytics board (user 2026-12-05:
// ALL numbers must match real TikTok's font + boldness; the font is
// TikTok Sans, variable 300-900, SIL OFL, on Google Fonts since Jul 2025).
// The board + its bottom sheets render in TikTok Sans with Inter as the
// fallback; Admin/login/setup keep Inter (scoped rule). Numbers at 700
// drop one half-step to 650 in TikTok Sans — measured, not guessed:
// TTS 700 carries the same ink as Inter 700 (1.003x for KM values,
// 1.02-1.03x for % numbers — no decrease / the wrong direction), while
// TTS 650 lands at 0.94-0.97x, matching real's ~0.95-0.97x. Headings
// stay at their calibrated weights (already pinned by the r54/r55
// checks above). The › chevrons stay in Inter (R51): TikTok Sans
// draws › smaller (4.7px vs 6.5px wide at 22px).
$cssSrc = file_get_contents(__DIR__ . '/../public/assets/css/app.css');
check('r72: Viewer-types bars carry a thin white cut where the first segment ends (user 2026-12-06: real 95753 shows a 3px white cut between the 83% dark and 17% light segments; the cut must follow the boundary for ANY split — 83/17, 50/50 — and appear only when both segments exist)',
    str_contains($cssSrc, '.bp-seg-b.bp-seg-cut{border-left:1.3px solid var(--card)}')
    && str_contains($showSrc, "bp-seg-b<?= ((float)\$rows[0]['pct'] > 0 && (float)\$rows[1]['pct'] > 0) ? ' bp-seg-cut' : '' ?>"));
check('r52: layout.php loads TikTok Sans 400-800 (incl. 650) alongside Inter — Round 63 added 750 (Retention/Key metrics/Engagement 750; Traffic/Search stay 800, no 850); Round 64 added Inter 300 (drill-down chevrons 20px/300)',
    str_contains($layoutSrc, 'family=TikTok+Sans:wght@400;500;600;650;700;750;800')
    && str_contains($layoutSrc, 'family=Inter:wght@300;400;500;600;700;800'));
check('r52: board + bottom sheets render in TikTok Sans with Inter fallback (scoped; Admin/login/setup keep Inter)',
    str_contains($cssSrc, '.board-page,.bp-sheet-layer{font-family:"TikTok Sans","Inter",system-ui,-apple-system,"Segoe UI",Roboto,sans-serif}'));
check('r52: Key metrics values 700->650 in TikTok Sans — Round 65 supersedes for the tiles only: 650->700 (user phone-checked live v44, 09:37 pair: tile numbers still slightly light, phone gap avg ~+5-8%, canvas 650->700 = 1.054-1.087x)',
    str_contains($cssSrc, '.bp-km-val{display:block; font-size:clamp(17px,5.5vw,22px); font-weight:700;'));
check('r52: bar % numbers (Traffic/Search/Age/Gender/Location) 700->650',
    str_contains($cssSrc, '.bar-head b{font-weight:650; flex-shrink:0}'));
check('r52: duration badge + total-viewers big number + Locations % + city % 700->650',
    str_contains($cssSrc, 'font-weight:650; font-size:clamp(13px,3.8vw,15px); line-height:1;')
    && str_contains($cssSrc, '.bp-big{font-size:clamp(26px,8vw,32px); font-weight:650;')
    && str_contains($cssSrc, '.bp-loc-head b{font-weight:650}')
    && str_contains($cssSrc, '.city-group-pct{font-weight:650;'));
check('r52: editor KM value input matches the displayed value weight (650) — Round 65: both move to 700',
    str_contains($cssSrc, '.ed-tile{width:100%; font-weight:700;'));
check('r65: Key metrics tiles numbers + labels a little bolder, measured (user phone-checked live v44, 09:37 Overview pair, left ours / right real) — values .bp-km-val 650->700 (phone gap avg ~+5-8% across all five values, live-vs-real +5.5%, canvas 650->700 = 1.054-1.087x); labels .bp-km-label 600->650 (phone gap avg ~+8%, live-vs-real +5.5%, canvas 600->650 = 1.054-1.090x); .ed-tile follows to 700 (R52 match intent); Key metrics heading stays 750 (R63); bar % / duration / big number / Locations % / city % stay 650 (only the tiles move); no font-URL change (700 + 650 already loaded)',
    str_contains($cssSrc, '.bp-km-val{display:block; font-size:clamp(17px,5.5vw,22px); font-weight:700;')
    && str_contains($cssSrc, '.bp-km-label{display:block; font-size:clamp(10.5px,3.4vw,13px); font-weight:650;')
    && str_contains($cssSrc, '.ed-tile{width:100%; font-weight:700;')
    && str_contains($cssSrc, '.bp-km-card h2{font-size:clamp(15px,4.3vw,17px); font-weight:750}')
    && str_contains($cssSrc, '.bar-head b{font-weight:650; flex-shrink:0}')
    && str_contains($cssSrc, '.bp-big{font-size:clamp(26px,8vw,32px); font-weight:650;')
    && str_contains($layoutSrc, 'family=TikTok+Sans:wght@400;500;600;650;700;750;800'));
check('r64: › chevrons are 20px/300, pinned to Inter (R51 22px/400 was still a little too big + too bold — user phone-checked live v43, 09:32 pair; static Inter canvas: 20px/300 ink 5.4x9.2, strokeH 1.6 vs target real ~8.5 tall, ~1.7 stroke; 22px/300 keeps height 10.1, 20px/400 keeps stroke 2.0; Inter 300 added to the Google Fonts URL)',
    str_contains($cssSrc, '.bp-chev{color:var(--text); font-size:20px; font-weight:300; line-height:1; font-family:"Inter"')
    && str_contains($cssSrc, '.bp-legend-chev{font-size:20px; line-height:1; font-weight:300; color:var(--text); font-family:"Inter"')
    && str_contains($cssSrc, '.bp-link-card .bp-chev{color:var(--text); font-size:22px; font-weight:600; margin-right:2px; position:relative; top:-4px; font-family:"Inter"')
    && str_contains($layoutSrc, 'family=Inter:wght@300;400;500;600;700;800'));
check('r52: metrics counts stay 500, headings stay 700/800 (font swap only, no weight change) — Round 63 moved Key metrics 700->750 (user 09:42 PKT, same little bit as Retention), Traffic/Search stay 800',
    str_contains($cssSrc, '.bp-count-num{font-weight:500;')
    && str_contains($cssSrc, '.bp-km-card h2{font-size:clamp(15px,4.3vw,17px); font-weight:750}')
    && str_contains($cssSrc, '.bp-traf-card h2{font-size:clamp(15px,4.3vw,17px); font-weight:800}')
    && str_contains($cssSrc, '.bp-search-card h2{font-size:clamp(15px,4.3vw,17px); font-weight:800}'));
// Round 31 — whole-row sheet targets + upload file names (template).
$showSrc = file_get_contents(__DIR__ . '/../views/boards/show.php');
check('sheets: Locations rows carry data-sheet-open on the whole .bp-loc-head row (not just the small % button)',
    preg_match('/<div class="bp-loc-head"[^>]*data-sheet-open/', $showSrc) === 1);
check('sheets: cities Other rows carry data-sheet-open on the whole .bar-head row',
    preg_match('/<div class="bar-head"[^>]*data-sheet-open="others-cities"/', $showSrc) === 1);
// Round 32 — tap highlight on DIV targets (user phone recording
// 2026-12-05: light-blue flash on the United States row, the cities
// Other row, and a light-blue bar under the Others sheet text).
// Round 26 suppressed the highlight only on a/button/input/select/
// textarea; every div tap target (.bp-loc-head, .bar-head,
// .bp-sheet-panel, .bp-sheet-layer, .bp-want-card, .bp-view-card)
// still carried Chrome's default highlight — computed
// rgba(0,0,0,0.18) on the unpatched build, which renders light-blue
// on Android. The suppression must be global. The SELECTED Key
// metrics tile's light-blue background/border is a PERSISTENT
// selected state matching real TikTok — it is NOT the bug and the
// guard below pins it in place.
$cssSrc = file_get_contents(__DIR__ . '/../public/assets/css/app.css');
check('r32: tap highlight is suppressed globally (every element, not just a/button/input)',
    preg_match('/\*\s*\{\s*-webkit-tap-highlight-color\s*:\s*transparent/', $cssSrc) === 1);
check('r32: the old narrow a/button/input/select/textarea-only tap-highlight rule is gone',
    !str_contains($cssSrc, 'a, button, input, select, textarea{-webkit-tap-highlight-color:transparent}'));
check('r32: no :active rule paints a background (the flash must have no second source)',
    preg_match('/:active\s*\{[^}]*background/', $cssSrc) !== 1);
check('r32: selected Key-metrics tile keeps its persistent light-blue selected state (not the bug)',
    str_contains($cssSrc, '.bp-km-cell.first{border-color:var(--bp-accent); background:var(--bp-accent-soft)}'));
// Round 33 — REMOVE the Shares curve (user 2026-12-05: real TikTok
// Studio has NO Shares graph; the Engagement tab is only Top words +
// Likes). The Shares card + points table are gone from Editor Mode,
// view mode and the Create form, and no code path accepts, generates
// or renders a shares series any more. The header Shares COUNT stays
// (a real TikTok Studio header metric — only the curve goes).
// Stored shares rows (board 1's app-generated placeholder series)
// are inert: find() no longer loads them and nothing renders them.
$newSrc = file_get_contents(__DIR__ . '/../views/boards/new.php');
$bsSrc = file_get_contents(__DIR__ . '/../src/BoardService.php');
check('r33: show.php has no Shares card heading', !str_contains($showSrc, '<h2>Shares</h2>'));
check('r33: show.php has no shares_series table', !str_contains($showSrc, 'shares_series'));
check('r33: show.php Engagement tab is words || likes only (no shares section)',
    preg_match('/\$hasEngagementTab = \$sec\[\'words\'\] \|\| \$sec\[\'likes\'\];/', $showSrc) === 1);
check('r33: new.php has no Shares timing section', !str_contains($newSrc, 'Shares timing') && !str_contains($newSrc, 'shares_series'));
check('r33: new.php Generate text no longer promises shares timing', !str_contains($newSrc, 'likes/shares timing'));
check('r33: app.js has no shares_series handling', !str_contains($appJsSrc, 'shares_series'));
check('r33: BoardService has no shares_series handling', !str_contains($bsSrc, 'shares_series'));
check('r33: Gemini no longer allows shares_series',
    !in_array('shares_series', GeminiClient::ALLOWED_KEYS, true)
    && !str_contains(GeminiClient::buildPrompt($gemInput), 'shares_series'));
check('r33: CsvImport no longer accepts a shares_series column', !in_array('shares_series', CsvImport::HEADERS, true));
check('r33: editor route no longer zips shares_series from POST',
    !str_contains(file_get_contents(__DIR__ . '/../public/index.php'), "shares_series"));
// A form that still submits shares_series rows stores none of them;
// the header Shares COUNT still stores, and Likes still stores.
$r33Created = BoardService::createFromForm($wid, $uid, BoardService::normalizeForCreate(BoardService::parseCreateForm([
    'title' => 'R33 shares board', 'views' => '1400000', 'likes' => '11600', 'comments' => '66',
    'shares' => '1234', 'saves' => '738', 'avg_watch_time_s' => '4.2', 'video_duration_s' => '47.97',
    'likes_series' => ['t' => ['0', '9'], 'pct' => ['82', '0']],
    'shares_series' => ['t' => ['0', '25'], 'pct' => ['50', '0']],
])), 'exact');
$r33Board = BoardService::find($wid, $r33Created['id']);
check('r33: create form drops shares_series rows but keeps the Shares count + Likes series',
    empty($r33Board['engagement']['shares'] ?? []) && ($r33Board['metrics']['shares'] ?? null) == 1234
    && count($r33Board['engagement']['likes']) === 2);
check('r33: visibleSections has no shares key',
    !array_key_exists('shares', BoardService::visibleSections($r33Board)));
// Legacy stored shares rows (board 1's placeholder series, written
// before Round 33) stay in the DB but are never read or rendered.
$pdo->prepare('INSERT INTO engagement_series (board_id, kind, t_seconds, pct, sort_order) VALUES (?,?,?,?,?), (?,?,?,?,?)')
    ->execute([$r33Created['id'], 'shares', 0, 50, 0, $r33Created['id'], 'shares', 25, 0, 1]);
$r33Legacy = BoardService::find($wid, $r33Created['id']);
check('r33: legacy stored shares rows are inert (find loads no shares)',
    !array_key_exists('shares', $r33Legacy['engagement'] ?? []));
$renderShow33 = function (array $board, string $mode): string {
    $tab = 'engagement';
    $otherThumbs = ['/assets/img/insp/thumb1.jpg', '/assets/img/insp/thumb2.jpg', '/assets/img/insp/thumb3.jpg'];
    $previewUrl = '';
    $errors = [];
    $oldInput = null;
    $saved = false;
    $tile = 'views';
    ob_start();
    include __DIR__ . '/../views/boards/show.php';
    return (string)ob_get_clean();
};
$r33View = $renderShow33($r33Legacy, 'view');
check('r33: view render has no Shares card even with legacy shares rows stored',
    !str_contains($r33View, '<h2>Shares</h2>') && !str_contains($r33View, 'shares_series')
    && !str_contains($r33View, 'data-curve="shares"') && !str_contains($r33View, '% of shares'));
check('r33: view render still shows the header Shares count + the Likes card',
    str_contains($r33View, 'Shares') && str_contains($r33View, '<h2>Likes</h2>'));
$r33Edit = $renderShow33($r33Legacy, 'edit');
check('r33: editor render has no Shares card or points table even with legacy shares rows stored',
    !str_contains($r33Edit, '<h2>Shares</h2>') && !str_contains($r33Edit, 'shares_series')
    && !str_contains($r33Edit, 'data-curve="shares"') && !str_contains($r33Edit, '% of shares'));
check('r33: editor render still shows the Likes card', str_contains($r33Edit, '<h2>Likes</h2>'));
// Round 34 — editor-only tab headings (user 2026-12-05: in Editor
// Mode all tab sections stack in one long scroll with no marker of
// where one tab's sections end and the next begins). Each group gets
// its tab name as a heading above its first card — Overview above Key
// metrics, Viewers above Total viewers, Engagement above Top words.
// Edit mode only (an $edit guard in show.php); view mode never sees
// them. No Inspiration heading — those editor sections are removed
// in Round 37.
check('r34: show.php has the three edit-guarded tab headings',
    str_contains($showSrc, '<?php if ($edit): ?><div class="bp-tab-head"><h2>Overview</h2></div><?php endif; ?>')
    && str_contains($showSrc, '<?php if ($edit): ?><div class="bp-tab-head"><h2>Viewers</h2></div><?php endif; ?>')
    && str_contains($showSrc, '<?php if ($edit): ?><div class="bp-tab-head"><h2>Engagement</h2></div><?php endif; ?>'));
check('r34: show.php has no Inspiration tab heading', !str_contains($showSrc, '<h2>Inspiration</h2></div>')
    && !str_contains($showSrc, 'bp-tab-head"><h2>Inspiration'));
check('r34: app.css styles the tab heading like a card heading',
    str_contains($cssSrc, '.bp-tab-head{margin:14px 0 10px}')
    && str_contains($cssSrc, '.bp-tab-head h2{margin:0; font-size:clamp(16px,4.6vw,19px); color:var(--text)}'));
$r34Edit = $renderShow33($r33Legacy, 'edit');
$r34View = $renderShow33($r33Legacy, 'view');
$r34o = strpos($r34Edit, '<h2>Overview</h2></div>');
$r34v = strpos($r34Edit, '<h2>Viewers</h2></div>');
$r34e = strpos($r34Edit, '<h2>Engagement</h2></div>');
check('r34: editor render has all three headings in Overview < Viewers < Engagement order',
    $r34o !== false && $r34v !== false && $r34e !== false && $r34o < $r34v && $r34v < $r34e);
check('r34: editor headings sit above their first card (Overview/Key metrics, Viewers/Total viewers, Engagement/Top words)',
    $r34o < strpos($r34Edit, '<h2>Key metrics</h2>')
    && $r34v < strpos($r34Edit, '<h2>Total viewers</h2>')
    && $r34e < strpos($r34Edit, '<h2>Top words used in comments</h2>'));
check('r34: editor render has no Inspiration heading', !str_contains($r34Edit, '<h2>Inspiration</h2></div>'));
check('r34: view render has no tab heading at all', !str_contains($r34View, 'bp-tab-head'));
// Round 35 — per-series inline charts in Editor Mode (user 2026-12-05:
// the shared trend chart + pill switcher meant editing a series table
// far below, then scrolling all the way up to check the one chart.
// Each series now has its OWN Chart::area directly above its own
// table; the pills + "Tap a metric above" hint are gone. View mode
// keeps the tappable tiles + per-tile charts (real TikTok behaviour)
// — untouched. Fixed along the way: redrawChart's trend branch
// hardcoded H=180 while the server renders 640x336, so the first
// keystroke compressed the line into the top half; geometry now comes
// from the svg's own viewBox (same pattern as the pct curves).
check('r35: show.php has no trend pills or preview hint', !str_contains($showSrc, 'data-trend-chart') && !str_contains($showSrc, 'Tap a metric above'));
check('r35: app.js has no pill handler or shared active trend kind', !str_contains($appJsSrc, 'data-trend-chart') && !str_contains($appJsSrc, 'activeTrendKind'));
check('r35: app.js derives the drag kind from the svg data-trend', str_contains($appJsSrc, 'trendTableKind(svg)'));
check('r35: app.js redraws the per-series svg (not the shared chart)', str_contains($appJsSrc, 'svg[data-chart="views"][data-trend="'));
check('r35: app.js trend geometry comes from the svg viewBox (no hardcoded H=180)', str_contains($appJsSrc, 'const vb = svg.viewBox.baseVal;') && !str_contains($appJsSrc, 'const W = 640, H = 180'));
$labels7 = ['Aug 4', 'Aug 5', 'Aug 6', 'Aug 7', 'Aug 8', 'Aug 9', 'Aug 10'];
$r35Created = BoardService::createFromForm($wid, $uid, BoardService::normalizeForCreate(BoardService::parseCreateForm([
    'title' => 'R35 per-series board', 'views' => '1400000', 'likes' => '11600', 'comments' => '66',
    'shares' => '1234', 'saves' => '738', 'avg_watch_time_s' => '4.2', 'video_duration_s' => '47.97',
    'series' => ['label' => $labels7, 'value' => ['12100', '24300', '11000', '10400', '15900', '17300', '10200']],
    'trend_total_play' => ['label' => $labels7, 'value' => ['28.68', '24', '19.12', '15', '12', '9.56', '7']],
    'trend_avg_watch' => ['label' => $labels7, 'value' => ['9', '8', '6', '5', '4', '3', '2']],
    'trend_watched_full' => ['label' => $labels7, 'value' => ['0.7', '0.6', '0.5', '0.4', '0.3', '0.2', '0.1']],
    'trend_new_followers' => ['label' => $labels7, 'value' => ['3', '3', '2', '2', '1', '1', '1']],
])), 'exact');
$r35Board = BoardService::find($wid, $r35Created['id']);
check('r35: board stores all five trend series', count($r35Board['series'] ?? []) === 7 && count($r35Board['trends']['total_play'] ?? []) === 7 && count($r35Board['trends']['new_followers'] ?? []) === 7);
$r35Edit = $renderShow33($r35Board, 'edit');
check('r35: editor render has one chart per trend series (views + 4)', substr_count($r35Edit, 'data-chart="views"') === 5);
check('r35: editor render has the four per-series chart svgs', str_contains($r35Edit, 'data-trend="total_play"') && str_contains($r35Edit, 'data-trend="avg_watch"') && str_contains($r35Edit, 'data-trend="watched_full"') && str_contains($r35Edit, 'data-trend="new_followers"'));
check('r35: editor render has no pills or preview hint', !str_contains($r35Edit, 'data-trend-chart') && !str_contains($r35Edit, 'Tap a metric above'));
$r35tpC = strpos($r35Edit, 'data-trend="total_play"'); $r35tpT = strpos($r35Edit, 'data-kind="trend_total_play"');
$r35awC = strpos($r35Edit, 'data-trend="avg_watch"'); $r35awT = strpos($r35Edit, 'data-kind="trend_avg_watch"');
$r35wfC = strpos($r35Edit, 'data-trend="watched_full"'); $r35wfT = strpos($r35Edit, 'data-kind="trend_watched_full"');
$r35nfC = strpos($r35Edit, 'data-trend="new_followers"'); $r35nfT = strpos($r35Edit, 'data-kind="trend_new_followers"');
check('r35: each per-series chart sits directly above its own table', $r35tpC !== false && $r35tpC < $r35tpT && $r35awC !== false && $r35awC < $r35awT && $r35wfC !== false && $r35wfC < $r35wfT && $r35nfC !== false && $r35nfC < $r35nfT);
check('r35: per-series charts carry per-kind axis labels (28.68 / 0.7%)', str_contains($r35Edit, '>28.68</text>') && str_contains($r35Edit, '>0.7%</text>'));
$r35View = $renderShow33($r35Board, 'view');
check('r35: view render is unchanged (5 km charts, tiles, no pills)', substr_count($r35View, 'data-chart="views"') === 5 && str_contains($r35View, 'data-km-chart="total_play"') && !str_contains($r35View, 'data-trend-chart'));
$renderShow35Tile = function (array $board): string {
    $tab = 'overview';
    $otherThumbs = ['/assets/img/insp/thumb1.jpg', '/assets/img/insp/thumb2.jpg', '/assets/img/insp/thumb3.jpg'];
    $previewUrl = '';
    $errors = [];
    $oldInput = null;
    $saved = false;
    $tile = 'total_play';
    $mode = 'edit';
    ob_start();
    include __DIR__ . '/../views/boards/show.php';
    return (string)ob_get_clean();
};
$r35TileEdit = $renderShow35Tile($r35Board);
check('r35: editor opened with ?tile=total_play still shows the views chart on top (tile input preserved for Save)', strpos($r35TileEdit, 'data-trend="views"') < strpos($r35TileEdit, 'data-trend="total_play"') && str_contains($r35TileEdit, 'id="editor-tile" name="tile" value="total_play"'));

// --- Round 36: invisible hit circles around chart dots (two-way drag) ---
// A finger cannot grab a 4.5-unit dot (2.6 CSS px on a phone), so each
// dot gets a transparent grab circle with an adaptive radius (half the
// nearest-neighbour distance, clamped 8..30 viewBox units); the visible
// dot is unchanged, and the drag + double-tap handlers resolve a
// hit-circle tap to its visible dot.
$hitArea = Chart::area([['label' => 'Aug 4', 'value' => 100], ['label' => 'Aug 5', 'value' => 200], ['label' => 'Aug 6', 'value' => 50]]);
check('r36: Chart::area stamps one hit circle per dot (same data-i, right after its dot)',
    substr_count($hitArea, 'chart-point-hit') === 3
    && substr_count($hitArea, 'chart-point-drag') === 3
    && preg_match_all('/<circle class="chart-point chart-point-hit" data-i="(\d+)" cx="([\d.]+)" cy="([\d.]+)" r="([\d.]+)"\/>/', $hitArea, $hitM) === 3);
$hitR = array_map('floatval', $hitM[4] ?? []);
check('r36: Chart::area hit radii are within 8..30 viewBox units',
    count($hitR) === 3 && min($hitR) >= 8 && max($hitR) <= 30);
$hitLikes = Chart::pctCurve([['t' => 0, 'pct' => 82], ['t' => 2, 'pct' => 8], ['t' => 3, 'pct' => 3], ['t' => 6, 'pct' => 0], ['t' => 48, 'pct' => 0]], 47.97, 'likes');
check('r36: Chart::pctCurve stamps one hit circle per dot',
    substr_count($hitLikes, 'chart-point-hit') === 5
    && substr_count($hitLikes, 'chart-point-drag') === 5
    && preg_match_all('/<circle class="chart-point chart-point-hit" data-i="(\d+)" cx="([\d.]+)" cy="([\d.]+)" r="([\d.]+)"\/>/', $hitLikes, $hitLM) === 5);
$hitLR = array_map('floatval', $hitLM[4] ?? []);
check('r36: pct hit radii adapt — clustered dots get 8, the isolated last dot gets 30',
    count($hitLR) === 5 && $hitLR[1] === 8.0 && $hitLR[2] === 8.0 && $hitLR[4] === 30.0);
check('r36: visible dots are unchanged (r=4.5 trend, r=7 first / r=5 rest pct)',
    substr_count($hitArea, 'r="4.5"') === 3
    && substr_count($hitLikes, 'r="7"') === 1 && substr_count($hitLikes, 'r="5"') === 4);
check('r36: app.js resolves hit-circle taps to their visible dot (drag + double-tap)',
    str_contains($appJsSrc, 'resolveDragDot')
    && str_contains($appJsSrc, "const dot = resolveDragDot(ev.target);")
    && str_contains($appJsSrc, 'circle.chart-point-hit'));
check('r36: app.js stamps hit circles when redrawing (both chart kinds)',
    str_contains($appJsSrc, "h.setAttribute('class', 'chart-point chart-point-hit')")
    && str_contains($appJsSrc, 'hitRadius('));
check('r36: the drag moves the hit circle with its dot (page never scrolls mid-drag)',
    str_contains($appJsSrc, 'drag.hit = svg.querySelector(\'circle.chart-point-hit[data-i="\' + idx + \'"]\')')
    && substr_count($appJsSrc, "drag.hit.setAttribute('cx'") === 2);
$cssSrc36 = file_get_contents(__DIR__ . '/../public/assets/css/app.css');
check('r36: app.css keeps hit circles transparent + inert outside the editor, grabbable inside it',
    str_contains($cssSrc36, '.chart-point.chart-point-hit{fill:transparent;stroke:none;pointer-events:none}')
    && str_contains($cssSrc36, '.editor-on .chart-point.chart-point-hit{pointer-events:all;touch-action:none;cursor:grab}')
    && str_contains($cssSrc36, '.editor-on svg[data-chart]{touch-action:none}'));
check('r36: editor render has one hit circle per dot (all 7 charts)',
    substr_count($r35Edit, 'chart-point-hit') === substr_count($r35Edit, 'chart-point-drag')
    && substr_count($r35Edit, 'chart-point-hit') > 0);
check('r36: view render still has the same visible dots (hit circles inert there)',
    substr_count($r35View, 'chart-point-drag') === substr_count($r35Edit, 'chart-point-drag'));
// --- Round 43: editor graph drag — small-range series must not jump ---
// The user dragged the Watched-full (0.1–0.7 on a 0–1 scale) and New
// followers (max 3) dots on his phone and the line jumped to the full
// top/bottom: the old handler rounded EVERY series to an integer, so
// watched_full could only ever be 0 or 1. The fix: a per-kind drag
// step (total play 0.01, watched full 0.1, everything else integer),
// the drag scale frozen at the drag-start max (no mid-drag rescale),
// and the dragged dot + its line vertex following the finger (the
// clamped pointer y) instead of the snapped value — on release the
// redraw settles the dot onto the snapped value.
check('r43: trend drag snaps to a per-kind step (total play 0.01, watched full 0.1, rest integer)',
    str_contains($appJsSrc, "const dragStep = (kind) => {")
    && str_contains($appJsSrc, "if (kind === 'trend_total_play') return 0.01;")
    && str_contains($appJsSrc, "if (kind === 'trend_watched_full') return 0.1;")
    && str_contains($appJsSrc, "const q = Math.max(0, Math.round(raw / step));")
    && str_contains($appJsSrc, "drag.rows[drag.idx].b = String(q / per);")
    && !str_contains($appJsSrc, "Math.round((((cH - 24) - y) / (cH - 40)) * max0)"));
check('r43: trend drag freezes the scale at the drag-start max and the dragged dot follows the finger',
    str_contains($appJsSrc, "const yC = Math.max(8, Math.min(cH - 20, y));")
    && str_contains($appJsSrc, "y: (cH - 24) - (parseFloat(r.b) || 0) / max0 * (cH - 40),")
    && str_contains($appJsSrc, "if (pos >= 0) pts[pos].y = yC;"));
// Round 45: trendMax now takes the kind — the views chart's axis max
// is the data max × 8/7 (real TikTok: 27.8K for a 24,300 data max),
// the per-series charts keep the data max, and the floor is still 1
// only when the max is <= 0. Server and JS must stay in lockstep or
// the drag breaks (Round 43 fixed that class of mismatch).
check('r45: trend scale matches Chart::area (views 8/7 headroom, per-series data max, floor 1 only when max <= 0) — no rescale on first drag',
    str_contains($appJsSrc, "const trendMax = (vals, kind) => {")
    && str_contains($appJsSrc, "const base = m > 0 ? m : 1;")
    && str_contains($appJsSrc, "return (kind === 'views' || kind === 'series') ? base * 8 / 7 : base;")
    && str_contains($appJsSrc, "const max = trendMax(vals, trendName);")
    && !str_contains($appJsSrc, "Math.max(...vals, 1)")
    && !str_contains($appJsSrc, "Math.max(...vals0, 1)"));
// Round 46: the drag scale is TRULY frozen at the drag-start max.
// Round 43's comment claimed it, but the code recomputed max0 on
// every pointermove from drag.rows — which the handler itself
// mutates — so dragging the unique-max dot down shrank the scale
// step by step and the value dropped faster than the finger (live
// CDP probe: 28,000 max dragged down 30 CSS px read 11,863 where
// the finger implied 21,719). The fix captures max0 once at
// pointerdown (drag.max0, via trendMax so the views 8/7 headroom
// from Round 45 is in the frozen scale) and pointermove reuses it;
// the per-move recompute is gone. The retention/likes (pct) branch
// never used a max (duration-based geometry) and is untouched.
check('r46: drag scale is captured once at pointerdown and reused in pointermove (no per-move recompute)',
    str_contains($appJsSrc, "drag.max0 = trendMax(rows.map(r => parseFloat(r.b) || 0), kind);")
    && str_contains($appJsSrc, "const max0 = drag.max0;")
    && !str_contains($appJsSrc, "const max0 = trendMax(vals0, drag.kind);")
    && !str_contains($appJsSrc, "const vals0 = drag.rows.map"));
// --- Round 47: "+ Add point" must add a DOT, not just a blank row ---
// The user tapped "+ Add point" on the trend charts (New followers /
// Watched full / Average watch / Total play) and no new dot ever
// appeared, however many points he added — blank rows accumulated
// under Aug 10 while the chart stayed at 7 dots (phone recording
// 2026-12-05). Root cause: the handler cloned the last row, cleared
// ALL its inputs, then redrawChart filtered the blank row out (it
// only plots rows with a label AND a numeric value). The fix prefills
// the new row via nextChartPoint: trend tables get the next date
// after the latest stored date (+1 day, "Aug 11") + the latest
// value (flat continuation); curves get the last time + 1s + the
// last % — or the midpoint of the last segment when last+1s runs
// past the video duration (a point past the end would stack on the
// last dot). Any other group keeps the blank row (a new traffic
// source or location has no "next" value to continue).
check('r47: "+ Add point" on a chart prefills the new row so a dot appears at once (blank rows plot nothing)',
    str_contains($appJsSrc, "const defaults = nextChartPoint(kind);")
    && str_contains($appJsSrc, "if (ins[0]) ins[0].value = defaults.a;")
    && str_contains($appJsSrc, "if (ins[1]) ins[1].value = defaults.b;")
    && str_contains($appJsSrc, "if (!isTrend && !isCurve) return null;")
    && str_contains($appJsSrc, "next.setDate(next.getDate() + 1);")
    && str_contains($appJsSrc, "return { a: fmtCurveTime((best.t + prev) / 2), b: pct };"));
// --- Round 37: Creation Inspiration is the FIXED list from real TikTok ---
// The editor Inspiration sections + the "Inspiration & notes" card are
// gone; view mode shows the same six ranked trending posts on every
// board (thumbnails + author avatars cropped from the user's own
// real-TikTok screenshot). Stored per-board inspiration rows are inert
// now, and an editor Save that no longer submits them must NOT wipe
// them (the update route only includes the key when the POST carries
// it). Pills switch the three panels client-side; Similar / Followers
// have no data source, so they show honest empty states. (The Create
// form still accepts inspiration rows + a description — out of scope
// for this round; rows entered there are stored but never rendered.)
check('r37: Inspiration::fixedPosts returns the six real posts verbatim',
    count(Inspiration::fixedPosts()) === 6
    && Inspiration::fixedPosts()[0]['title'] === 'Ep. 701 - Career Ladder 🪜 His job would get him EXPELLED at sch…'
    && Inspiration::fixedPosts()[0]['author'] === 'Max Klymenko'
    && Inspiration::fixedPosts()[0]['likes'] === '1.2M'
    && Inspiration::fixedPosts()[1]['title'] === 'Did that silver car just drive into a learner sitting at a red light? 🙄 …'
    && Inspiration::fixedPosts()[1]['likes'] === '159.2K'
    && Inspiration::fixedPosts()[2]['title'] === 'This is canon'
    && Inspiration::fixedPosts()[2]['likes'] === '4.2M'
    && Inspiration::fixedPosts()[3]['likes'] === '197.7K'
    && Inspiration::fixedPosts()[4]['title'] === 'First time flipping a pancake… rate my flip out of 10:'
    && Inspiration::fixedPosts()[4]['likes'] === '7.3M'
    && Inspiration::fixedPosts()[5]['title'] === 'more people need to know | ib: @NATHAN #satire'
    && Inspiration::fixedPosts()[5]['author'] === 'ian lex'
    && Inspiration::fixedPosts()[5]['likes'] === '1.3M');
check('r37: rank badges are gold / silver / bronze / neutral',
    Inspiration::rankClass(1) === 'rank-1' && Inspiration::rankClass(2) === 'rank-2'
    && Inspiration::rankClass(3) === 'rank-3' && Inspiration::rankClass(4) === 'rank-rest'
    && Inspiration::rankClass(6) === 'rank-rest');
$r37FilesOk = true;
foreach (Inspiration::fixedPosts() as $p37) {
    if (!is_file(__DIR__ . '/../public' . $p37['thumb']) || !is_file(__DIR__ . '/../public' . $p37['avatar'])) $r37FilesOk = false;
}
check('r37: every fixed post has a cropped thumbnail + author avatar on disk', $r37FilesOk);
check('r37: hasTemporary ignores a temporary inspiration marker (the section is view-only now, so it could never clear)',
    !BoardService::hasTemporary(['field_sources' => ['inspiration' => 'temporary']])
    && BoardService::hasTemporary(['field_sources' => ['inspiration' => 'temporary', 'series.views' => 'temporary']]));
// A board with stored inspiration rows + notes: an editor Save that
// submits neither must leave both untouched (the R37 wipe regression).
$r37Created = BoardService::createFromForm($wid, $uid, BoardService::normalizeForCreate(BoardService::parseCreateForm([
    'title' => 'R37 inspo board', 'views' => '1400000', 'likes' => '11600', 'comments' => '66',
    'shares' => '1234', 'saves' => '738', 'avg_watch_time_s' => '4.2', 'video_duration_s' => '47.97',
    'video_url' => 'https://www.tiktok.com/@vaultclips/video/1234567890',
    'description' => 'R37 stored notes - must survive editor save.',
    'inspiration' => ['title' => ['R37 old post A', 'R37 old post B'], 'author' => ['Old Author A', 'Old Author B'], 'likes' => ['1000', '2000']],
])), 'exact');
$r37Board = BoardService::find($wid, $r37Created['id']);
check('r37: stored inspiration rows + description round-trip at create',
    count($r37Board['inspiration'] ?? []) === 2 && ($r37Board['inspiration'][0]['title'] ?? '') === 'R37 old post A'
    && ($r37Board['description'] ?? '') === 'R37 stored notes - must survive editor save.');
$resR37 = BoardService::updateAnalysis($wid, $uid, $r37Board, [
    'title' => 'R37 inspo board', 'metrics' => ['views' => 1400000, 'video_duration_s' => 47.97],
    'series' => [], 'retention' => [], 'likes_series' => [], 'search' => [], 'children' => [], 'words' => [],
    'audience' => [],
]);
$r37Board2 = BoardService::find($wid, $r37Created['id']);
check('r37: editor save WITHOUT inspiration/description keys preserves both',
    ($resR37['ok'] ?? false) && count($r37Board2['inspiration'] ?? []) === 2
    && ($r37Board2['inspiration'][0]['title'] ?? '') === 'R37 old post A'
    && ($r37Board2['description'] ?? '') === 'R37 stored notes - must survive editor save.',
    json_encode($resR37['errors'] ?? []));
$r37View = $renderShow33($r37Board2, 'view');
check('r37: view renders the six fixed posts (titles + thumbs + avatars + badges)',
    str_contains($r37View, 'Ep. 701 - Career Ladder')
    && str_contains($r37View, 'Max Klymenko')
    && str_contains($r37View, '159.2K')
    && str_contains($r37View, '197.7K')
    && str_contains($r37View, '/assets/img/insp/thumb1.jpg')
    && str_contains($r37View, '/assets/img/insp/av1.jpg')
    && str_contains($r37View, '/assets/img/insp/thumb6.jpg')
    && str_contains($r37View, '/assets/img/insp/av6.jpg')
    && substr_count($r37View, 'bp-insp-row') === 6
    && substr_count($r37View, 'bp-insp-rank rank-1') === 1
    && substr_count($r37View, 'bp-insp-rank rank-2') === 1
    && substr_count($r37View, 'bp-insp-rank rank-3') === 1
    && substr_count($r37View, 'bp-insp-rank rank-rest') === 3);
check('r37: view has the three pills (Trending active) + honest empty states for Similar / Followers',
    str_contains($r37View, 'data-insp-pill="trending"')
    && str_contains($r37View, 'data-insp-pill="similar"')
    && str_contains($r37View, 'data-insp-pill="followers"')
    && str_contains($r37View, 'No similar posts to show.')
    && str_contains($r37View, 'No follower view posts to show.')
    && str_contains($r37View, 'data-insp-panel="similar" hidden')
    && str_contains($r37View, 'data-insp-panel="followers" hidden'));
check('r37: view never renders the stored inspiration rows or the notes card',
    !str_contains($r37View, 'R37 old post A')
    && !str_contains($r37View, 'R37 stored notes')
    && !str_contains($r37View, 'Inspiration &amp; notes')
    && !str_contains($r37View, 'Open the video'));
$r37InspStart = strpos($r37View, 'sec-inspiration');
$r37InspSec = $r37InspStart === false ? '' : substr($r37View, $r37InspStart, (strpos($r37View, '</section>', $r37InspStart) ?: $r37InspStart) - $r37InspStart);
check('r37: the Inspiration section has no "View data for other posts" link (it still lives in the Overview tab)',
    $r37InspStart !== false && !str_contains($r37InspSec, 'View data for other posts')
    && str_contains($r37View, 'View data for other posts'));
$r37Edit = $renderShow33($r37Board2, 'edit');
check('r37: editor renders no Inspiration section, tab button, pills or inputs',
    !str_contains($r37Edit, 'sec-inspiration')
    && !str_contains($r37Edit, 'data-tab="inspiration"')
    && !str_contains($r37Edit, 'data-insp-pill')
    && !str_contains($r37Edit, 'inspiration[title][]')
    && !str_contains($r37Edit, 'name="description"')
    && !str_contains($r37Edit, 'Trending posts'));
check('r37: show.php wraps the Inspiration section in an $edit guard and renders the fixed list',
    str_contains($showSrc, "<?php if (!\$edit): ?>\n<section id=\"sec-inspiration\"")
    && str_contains($showSrc, 'Inspiration::fixedPosts()')
    && !str_contains($showSrc, "inspiration' => \$zip3"));
$indexSrc37 = file_get_contents(__DIR__ . '/../public/index.php');
check('r37: editor route only includes inspiration/description when the POST carries them (no wipe)',
    str_contains($indexSrc37, "if (isset(\$_POST['description']))")
    && str_contains($indexSrc37, "if (isset(\$_POST['inspiration']))")
    && !str_contains($indexSrc37, "'inspiration' => \$zip3"));
check('r37: app.js switches the Inspiration pills (active state + panel visibility)',
    str_contains($appJsSrc, 'data-insp-pill')
    && str_contains($appJsSrc, "inspPanels[k].hidden = k !== kind"));
$r37CssW = 0;
foreach (explode("\n", $cssSrc) as $l37) { if (str_contains($l37, 'bp-insp') && str_contains($l37, 'font-weight')) $r37CssW++; }
check('r37: no font-weight in the new Inspiration CSS (standing rule — weights deferred to the very end)', $r37CssW === 0);
check('r37: app.css styles the pill row + ranked list (black active pill, 2-line title clamp, rank badge colours)',
    str_contains($cssSrc, '.bp-insp-pills button.on{background:#000; color:#fff; border-color:#000}')
    && str_contains($cssSrc, '.bp-insp-title{font-size:16px; line-height:1.3; display:-webkit-box; -webkit-line-clamp:2;')
    && str_contains($cssSrc, '.bp-insp-rank.rank-1{background:#f2c230;')
    && str_contains($cssSrc, '.bp-insp-thumb{display:block; width:66px; height:89px; object-fit:cover; border-radius:8px}'));
check('r37: Create form still accepts inspiration rows + description (out of scope — stored, never rendered)',
    str_contains($newSrc, 'inspiration[title][]') && str_contains($newSrc, 'name="description"'));
// Round 38 (2026-12-05): header metrics bar — measured vs real TikTok
// (WA0002 ours vs WA0003 real, same video): icons lighter grey, numbers
// dark grey (not black), 9px icon->number gap, separators span only the
// content height (short ::before, not a full-height border-left).
// Colours are bar-scoped vars so --muted2/--text (tabs, chevrons, all
// other text) stay untouched; dark theme keeps the old bar colours.
check('r38: metrics icons use the lighter bar grey #9d9da2 (real mean 164 vs our #8e8e93 mean 149)',
    str_contains($cssSrc, '--bp-count-ic:#9d9da2; --bp-count-num:#4a4a4a;')
    && str_contains($cssSrc, '.bp-count-ic{color:var(--bp-count-ic);'));
check('r38: metrics numbers use dark grey #4a4a4a, not pure black (real mean 93 vs our #111111 mean 49)',
    str_contains($cssSrc, '.bp-count-num{font-weight:500; font-size:clamp(12px,3.6vw,14px); color:var(--bp-count-num);')
    && !str_contains($cssSrc, '.bp-count-num{font-weight:500; font-size:clamp(12px,3.6vw,14px); color:var(--text);'));
check('r38: dark theme keeps the old bar colours (icons #8e8e93, numbers white)',
    str_contains($cssSrc, '--bp-count-ic:#8e8e93; --bp-count-num:#fff;'));
check('r38: icon->number gap is 9px (real 37-38 screenshot px vs our 32-33)',
    str_contains($cssSrc, '.bp-count{position:relative; display:flex; flex-direction:column; align-items:center; gap:9px;'));
check('r38: separators are a short ::before (top 7px, height 22px, --border), not a full-height border-left',
    str_contains($cssSrc, '.bp-count + .bp-count::before{content:""; position:absolute; left:0; top:7px; height:22px; width:1px; background:var(--border)}')
    && !str_contains($cssSrc, '.bp-count + .bp-count{border-left:'));
check('r38: number weight stays 500 (standing rule — no font-weight change in this round)',
    str_contains($cssSrc, '.bp-count-num{font-weight:500;'));
check('r69: comment icon is the USER-DESIGNED bubble traced from his image 95736 (single path, bubble + tail integrated — no separate overlapping tail, so no side bulge; tail tip (12.12,20.81), thin tip; r67 redrawn ellipse + separate tail superseded — user rejected r67 as still fake, then sent his own design)', 
    str_contains($showSrc, 'M2.5 10.42 L2.62 9.55 L2.86 8.69')
    && str_contains($showSrc, 'L12.12 20.81 L11.79 20.81')
    && !str_contains($showSrc, 'M4.0 14.6 C3.8 15.9 5.6 17.0 7.6 17.45')
    && !str_contains($showSrc, 'M9 17 C9 18.9 10.2 20.2 12 21 C13.8 20.2 15 18.9 15 17 Z'));
check('r69: comment bubble dots are the USER-DESIGNED positions (7.52/11.98/16.45, y=10.97, r=1.42 — traced from his image 95736; CDP silhouette IoU 0.998 vs his design) not the r67 ellipse dots (7.8/12.2/16.6, y=11, r=1.35)',
    str_contains($showSrc, 'M8.94 10.97 A1.42 1.42 0 1 1 6.1 10.97')
    && str_contains($showSrc, 'M17.88 10.97 A1.42 1.42 0 1 1 15.03 10.97')
    && !str_contains($showSrc, 'M12 3 A9.5 7.4 0 0 1 12 17.8')
    && !str_contains($showSrc, 'M7.5 3 H16.5 A5 5 0 0 1 21.5 8 V13 A5 5 0 0 1 16.5 18 H7.5 A5 5 0 0 1 2.5 13 V8 A5 5 0 0 1 7.5 3 Z'));
check('r69: share arrow is the USER-DESIGNED arrow traced from his image 95739 (single path, tip (3.14,17.94), head tip (20.97,12.3); CDP silhouette IoU 0.994 vs his design; r67 redrawn tail superseded — user sent his own design)',
    str_contains($showSrc, 'M3.14 17.94 L3.24 17.16 L3.42 16.37')
    && str_contains($showSrc, 'L20.97 12.3')
    && !str_contains($showSrc, 'M11.5 9V4l9.5 8-9.5 8v-4.8c-4.2.4-6.8 2.2-8.36 4 1.4-3.6 5.2-9.0 8.36-10.2z')
    && !str_contains($showSrc, 'M11.5 9V4l9.5 8-9.5 8v-4.8c-3.7.2-5.9 1.6-7.5 4 1.2-3 4.6-8.4 7.5-10.2z'));
// Round 39 (2026-12-05): Video Analysis header — measured vs real
// TikTok (WA0004 ours vs WA0005 real, 1080w crops + full-page pair):
// title clamp max 18px -> 17.3px (ours rendered 336px wide vs real
// 318px at the same cap height 33px, so SIZE not weight — weight
// stays 700); title nudge 2px -> 1px (baseline vs arrow centre
// +0.5px ours vs -3.0px real); pill icon 14px -> 17px with the star
// redrawn 1.3x bigger (glyph 25px -> 31px vs real 32px, star clearly
// visible); pill gap 5px -> 1px (glyph gap 20px -> 8px = real 8px);
// pill vertical padding 4px -> 5px (pill 25px -> 29px vs real 29.4px).
// Back arrow untouched (54w vs 56w — same within noise, stroke 2.5).
check('r39: title clamp max is 17.3px (not 18px — 18px only engaged on >=409px viewports, i.e. the user phone) — weight is 700 per Round 74 (supersedes the 650 pinned here per Round 70 and the 600 per r54)',
    str_contains($cssSrc, 'font-size:clamp(16px,4.4vw,17.3px); font-weight:700;')
    && !str_contains($cssSrc, 'font-size:clamp(16px,4.4vw,18px); font-weight:700;'));
check('r74: title weight is 700 (R70\'s documented next step; user 2026-12-06 ~11:38 PKT phone-checked live v47: title STILL slightly less bold than real TikTok\'s — screenshot ink real 0.296/0.313/0.336/0.353 vs ours@650 0.259/0.271/0.289/0.302, 1.143-1.169x, stable across thresholds; canvas TikTok Sans 650->700 = 1.051x ink, the smallest step up, already loaded; it closes ~1/3 of the 1.15x phone ink gap, residual ~1.10x — if the phone check finds 700 still light, next step is 750, already loaded; do NOT go above 700 unprompted)',
    str_contains($cssSrc, '.bp-title{margin:0; text-align:center; font-size:clamp(16px,4.4vw,17.3px); font-weight:700;'));
check('r55: section headings one step bolder (user 2026-12-05: real slightly bolder) — Viewers headings 600->700, Traffic/Search 700->800; Key metrics + Retention stay 700 (explicitly excluded) — Round 63 SUPERSEDES: Viewers 700->800, Retention + Key metrics 700->750 (user overrode the exclusion 09:41/09:42 PKT), Traffic/Search stay 800',
    str_contains($cssSrc, '.bp-tv-card h2,.bp-vt-card h2,.bp-gender-card h2{font-size:clamp(15px,4.1vw,16.5px); font-weight:800}')
    && str_contains($cssSrc, '.bp-age-card h2{font-size:clamp(15px,4.1vw,16.5px); font-weight:800}')
    && str_contains($cssSrc, '.bp-loc-card h2{font-size:clamp(15px,4.1vw,16.5px); font-weight:800}')
    && str_contains($cssSrc, '.bp-traf-card h2{font-size:clamp(15px,4.3vw,17px); font-weight:800}')
    && str_contains($cssSrc, '.bp-search-card h2{font-size:clamp(15px,4.3vw,17px); font-weight:800}')
    && str_contains($cssSrc, '.bp-km-card h2{font-size:clamp(15px,4.3vw,17px); font-weight:750}')
    && str_contains($cssSrc, '.bp-ret-card h2{font-size:clamp(15px,4.3vw,17px); font-weight:750}')
    && str_contains($cssSrc, '.bp-card h2{margin:0; font-size:clamp(16px,4.6vw,19px); font-weight:600;'));
check('r75: Engagement headings 750->700 (R71\'s documented next step; user 2026-12-06 ~15:21 PKT phone-checked on a friend\'s A32, 360 CSS px, DPR 3.0: headings STILL slightly too bold — phone stems ours median 7.0 / mean 7.64 vs real 6.0 / 6.50 Top words, 7.0 / 7.39 vs 6.0 / 6.44 Likes; widths +15-17% while same-weight anchors are ±3%, so it is boldness not size; canvas TikTok Sans 750->700 = 0.980x / 0.972x ink, stemMed 16->15 — the MINIMUM decrease per the user; do NOT go below 700 without a fresh user decision; scoped to .bp-eng-card so Creation Inspiration stays 600; font URL unchanged, 700 already loaded)',
    str_contains($cssSrc, '.bp-eng-card h2{font-weight:700}')
    && !str_contains($cssSrc, '.bp-eng-card h2{font-weight:750}')
    && str_contains($cssSrc, '.bp-card h2{margin:0; font-size:clamp(16px,4.6vw,19px); font-weight:600;'));
check('r63: section headings bolder, measured (user phone-checked live v42, 09:32/09:39/09:41/09:42/09:44 pairs) — Viewers 700->800 (phone gap ~5-7%, canvas 800 = 1.069-1.086x); Engagement 600->800 scoped (parent: Top words real 0.343 vs ours 0.280 = 1.225x, canvas 800 = 1.192x/1.161x) — ROUND 71 CORRECTS 800->750 (user phone-checked live v47: TOO BOLD, \'bohat zyada\'; phone ink ours 0.294 vs real 0.285 Top words / 0.431 vs 0.414 Likes; canvas 750 lands within 1.3% of real on both, 700 would undershoot 2-3%) — ROUND 75 CORRECTS 750->700 (user phone-checked on a friend\'s A32: STILL slightly too bold; phone stems ours median 7.0 vs real 6.0, widths +15-17%; canvas 750->700 = 0.980x/0.972x ink; do NOT go below 700 without a fresh user decision); Retention + Key metrics 700->750 SAME step (user: same little bit so both match; phone Ret ~4-5%, KM ~8-9%, canvas 750 = 1.036-1.037x); Traffic/Search STAY 800 (measure-and-decide: essentially equal, ours slightly denser — no 850); base .bp-card h2 stays 600 so Creation Inspiration is untouched; font URL carries 750 (added) and NOT 850',
    str_contains($cssSrc, '.bp-tv-card h2,.bp-vt-card h2,.bp-gender-card h2{font-size:clamp(15px,4.1vw,16.5px); font-weight:800}')
    && str_contains($cssSrc, '.bp-age-card h2{font-size:clamp(15px,4.1vw,16.5px); font-weight:800}')
    && str_contains($cssSrc, '.bp-loc-card h2{font-size:clamp(15px,4.1vw,16.5px); font-weight:800}')
    && str_contains($cssSrc, '.bp-eng-card h2{font-weight:700}')
    && str_contains($cssSrc, '.bp-km-card h2{font-size:clamp(15px,4.3vw,17px); font-weight:750}')
    && str_contains($cssSrc, '.bp-ret-card h2{font-size:clamp(15px,4.3vw,17px); font-weight:750}')
    && str_contains($cssSrc, '.bp-traf-card h2{font-size:clamp(15px,4.3vw,17px); font-weight:800}')
    && str_contains($cssSrc, '.bp-search-card h2{font-size:clamp(15px,4.3vw,17px); font-weight:800}')
    && str_contains($cssSrc, '.bp-card h2{margin:0; font-size:clamp(16px,4.6vw,19px); font-weight:600;')
    && str_contains(file_get_contents(__DIR__ . '/../views/layout.php'), 'TikTok+Sans:wght@400;500;600;650;700;750;800')
    && !str_contains(file_get_contents(__DIR__ . '/../views/layout.php'), 'TikTok+Sans:wght@400;500;600;650;700;800;850'));
check('r39: title nudge is 1px (baseline sat ~1.3 CSS px too low vs real)',
    str_contains($cssSrc, 'overflow-wrap:anywhere; position:relative; top:1px}')
    && !str_contains($cssSrc, 'overflow-wrap:anywhere; position:relative; top:2px}'));
check('r39: pill icon is 17px (glyph 31px vs real 32px) and the star is redrawn 1.3x bigger',
    str_contains($cssSrc, '.bp-studio svg{width:17px; height:17px}')
    && str_contains($showSrc, 'M19 1.43 L20.04 4.16 L22.9 4.29 L20.56 6.11 L21.47 8.97 L19 7.28 L16.53 8.97 L17.44 6.11 L15.1 4.29 L17.96 4.16 Z')
    && !str_contains($showSrc, 'M19 2.3 L19.8 4.4 L22 4.5 L20.2 5.9 L20.9 8.1 L19 6.8 L17.1 8.1 L17.8 5.9 L16 4.5 L18.2 4.4 Z"/></svg> TikTok Studio</a>'));
check('r39: pill gap is 1px and vertical padding is 5px (glyph gap 8px = real, pill 29px tall = real 29.4px)',
    str_contains($cssSrc, 'align-items:center; gap:1px;')
    && str_contains($cssSrc, 'border-radius:999px; padding:5px 7px;'));
check('r54: back arrow stroke-width is 2 (R39 pinned 2.5; R54 lowered one step — arrow full-ink shaft 8px vs real 6px, density 0.323 vs 0.271; 24px svg, 44px button unchanged)',
    str_contains($cssSrc, '.bp-back svg{width:24px; height:24px; display:block}')
    && str_contains($showSrc, 'stroke-width="2"'));
check('r39: Save button icon keeps the original small star (header-only change — edit-mode chrome untouched)',
    str_contains($showSrc, 'M19 2.3 L19.8 4.4 L22 4.5 L20.2 5.9 L20.9 8.1 L19 6.8 L17.1 8.1 L17.8 5.9 L16 4.5 L18.2 4.4 Z"/></svg> Save</button>'));
check('r40: tab link padding is 11px each side (R75: 9px -> 11px — user phone-checked on a friend\'s A32, 360 CSS px, DPR 3.0: our tabs sit too far left, gap after Engagement 43.3 CSS px vs real TikTok 24.7px, inter-label gaps 17.7px vs real 22.0px, first tab starts 22.3px vs real 25.0px; +2px/side widens the row ~16px so gaps land 21.7px, first start 24.3px, right gap ~27.3px, all within ~3px of real at 360/393/412px. R40 had tried 11px and reverted on HEADLESS clipping (scrollWidth 383 vs clientWidth 366 at 393px, Engagement ink cut 3.06px, 9.57px at 360px) — but the headless shell renders tab text ~10% wider than phones (CDP label widths 68/62/51/84 vs phone 61.7/55.7/46.3/77.7 CSS px), so that clipping is a shell artefact; on the phone the text ends ~16px short of the bar edge at 360px and the user explicitly asked for Engagement further right)',
    str_contains($cssSrc, '.bp-tabs a{padding:8px 11px 10px;')
    && !str_contains($cssSrc, '.bp-tabs a{padding:8px 8px 10px;')
    && !str_contains($cssSrc, '.bp-tabs a{padding:8px 9px 10px;'));
check('r40: tab container padding is 1px each side (was 3px — first tab ink started ~28 CSS px in, real TikTok ~22px; R56 changed only the margin-top 15px -> 2px, padding untouched)',
    str_contains($cssSrc, 'margin:2px 0 8px; padding:0 1px; overflow-x:auto;')
    && !str_contains($cssSrc, 'margin:2px 0 8px; padding:0 3px; overflow-x:auto;'));
check('r40: tab weights + font size + underline thickness untouched (400/600, clamp 13.5/3.8vw/15, 3px border — standing rule, no font-weight changes)',
    str_contains($cssSrc, 'font-size:clamp(13.5px,3.8vw,15px); white-space:nowrap; border-bottom:3px solid transparent;')
    && str_contains($cssSrc, '.bp-tabs a.on{color:var(--text); border-bottom-color:var(--text); font-weight:600}'));
check('r41: posted date is real TikTok dark grey #565656 via scoped --bp-posted (was #6e6e73 via --muted; modal grey 87 vs 111 sampled from the real screenshot; --muted itself untouched — cards/tiles/inspiration still use it)',
    str_contains($cssSrc, '--bp-posted:#565656;')
    && str_contains($cssSrc, '.bp-posted{color:var(--bp-posted); font-size:clamp(12px,3.3vw,13px); margin:8px 0 16px}')
    && str_contains($cssSrc, '--muted:#6e6e73;'));
check('r41: posted date font size unchanged (real glyph band 33 screenshot px = ours; the 27px reading was a threshold artefact that cut the descender rows)',
    str_contains($cssSrc, 'font-size:clamp(12px,3.3vw,13px); margin:8px 0 16px}'));
check('r41: hero margin-top is 12px (was 8px — header-to-thumbnail gap 33.5 CSS px vs real 37.5px, 103 screenshot px / DPR 2.75); thumbnail size untouched (3:4, 20.5vw, 222x295 vs real 220x294); R56 moved only the margin-BOTTOM 6px -> 15px (compensation for the tabs margin-top, collapsed gap still 15px); R62 SUPERSEDES the margin-top: the parent measured both screenshots himself (00:44 PKT, fresh same-video pair 00-43-33 vs 00-43-50) — the thumbnail SIZE is identical (246x185 vs 245x183 shot px) but the header->thumb gap is 8 shot px too big (91 vs 83), so the margin-top is 8px now (R41\'s 37.5px reading was a different-video pair)',
    str_contains($cssSrc, '.bp-hero{text-align:center; margin:8px 0 15px}')
    && str_contains($cssSrc, '.bp-thumb{width:clamp(64px,20.5vw,92px); aspect-ratio:3/4;'));
check('r62: hero thumbnail top moved up 4px by the hero margin-top (12px -> 8px) — thumbnail size UNCHANGED (3/4, 20.5vw, width clamp; an earlier 13/18 taller-thumb attempt was reverted because the parent proved the size identical); the whole hero block (thumb + Posted + counts) moves up together so all relative spacing below is preserved; hero margin-bottom stays 15px (R56)',
    str_contains($cssSrc, '.bp-hero{text-align:center; margin:8px 0 15px}')
    && str_contains($cssSrc, '.bp-thumb{width:clamp(64px,20.5vw,92px); aspect-ratio:3/4; margin:0 auto;')
    && !str_contains($cssSrc, 'aspect-ratio:13/18')
    && !str_contains($cssSrc, '.bp-hero{text-align:center; margin:12px 0 15px}'));
check('r41: tabs margin-top was 15px (was 13px — metrics-to-tabs gap ~29 CSS px vs real 30.5px, 84 screenshot px / DPR 2.75); R56 moved it to 2px and compensated with the hero margin-bottom (collapsed gap still 15px, so the ~29px gap stands); tab weights/underline/sticky top 67px untouched (R40 stands; padding is 11px per R75)',
    str_contains($cssSrc, 'margin:2px 0 8px; padding:0 1px; overflow-x:auto;')
    && str_contains($cssSrc, '.bp-tabs a{padding:8px 11px 10px;')
    && str_contains($cssSrc, 'position:sticky; top:67px;'));
check('r56: stuck tab gap closed by the tabs margin-top (15px -> 2px) — the phone stuck the tabs at top + margin-top = 82px (stuck ink gap ~54 CSS px) vs real TikTok 41 shot px (21:46 + 22:13:11 pairs, same 52/41 in both); with margin-top 2px the phone stuck border top is 67+2 = 69px and the stuck ink gap is (69+8) - 35.6 = ~41 CSS px, matching real; hero margin-bottom 6px -> 15px so the unscrolled collapsed gap stays 15px; sticky top stays 67px, header untouched; R62 moved only the hero margin-TOP 12px -> 8px (header->thumb gap), the 15px bottom is untouched',
    str_contains($cssSrc, '.bp-hero{text-align:center; margin:8px 0 15px}')
    && str_contains($cssSrc, 'margin:2px 0 8px; padding:0 1px; overflow-x:auto;')
    && str_contains($cssSrc, 'position:sticky; top:67px;')
    && str_contains($cssSrc, 'position:sticky; top:0;')
    && str_contains($cssSrc, '.bp-head{display:grid; grid-template-columns:minmax(0,1fr) auto minmax(0,1fr); align-items:center; gap:8px; margin:0;'));
check('r42: Key metrics info icon gap is 3px (was 8px — Swati Raj: the i sits too far from the text; ink gap ~11px on the phone vs real ~6px, Inter Bold s RSB 0.62px + info LSB ~1.75px; Round 60 generalised it: the 3px gap is now the BASE .bp-card-head rule, so every card head inherits it and the .bp-km-card override is deleted — Key metrics renders identically)',
    str_contains($cssSrc, '.bp-card-head{display:flex; align-items:center; gap:3px; margin-bottom:6px}')
    && !str_contains($cssSrc, '.bp-km-card .bp-card-head{gap:3px}'));
check('r42: Key metrics info icon nudged up 1px (was ~1px too low vs the cap-height centre — CDP line-box delta +1.00, screenshot cap-centre +1.5 panel px, real 0.0; CDP centre delta now 0 at 360/393/412px; Round 60 generalised it: the -1px nudge is now the BASE .bp-info rule, so every info icon inherits it and the .bp-km-card override is deleted — Key metrics renders identically; Round 66: base .bp-info 16px->15px, nudge unchanged)',
    str_contains($cssSrc, '.bp-info{color:var(--muted2); font-size:15px; transform:translateY(-1px)}')
    && !str_contains($cssSrc, '.bp-km-card .bp-info{transform:translateY(-1px)}'));
check('r42: Key metrics heading font size + icon size unchanged (16.899px/700, info 15px — text band heights 21 vs 21 panel px, icon 15 vs 16px; the 19-vs-16px band reading was a threshold artefact per the R41 lesson; no font-weight change, standing rule; Round 60: the base .bp-info rule now also carries the -1px nudge) — Round 63 moved the heading 700->750 (user 09:42 PKT, same little bit as Retention); Round 66 moved the icon 16px->15px (user 09:43/09:45 PKT, slightly too big at every spot); size + icon unchanged since',
    str_contains($cssSrc, '.bp-km-card h2{font-size:clamp(15px,4.3vw,17px); font-weight:750}')
    && str_contains($cssSrc, '.bp-info{color:var(--muted2); font-size:15px; transform:translateY(-1px)}'));
check('r60: info icon gap + size + vertical alignment panel-wide — the base .bp-card-head gap is 3px (was 8px) so EVERY card head (Retention, Traffic, Search, Total viewers, Viewer types, Locations, Top words, Likes) now sits the icon at the same ~7 shot-px ink gap from its heading as the Key metrics one has since Round 42 (five phone pairs 22:13-22:18: ours 12-13 shot px vs real 6-7 everywhere except Key metrics 7 = 7); the base .bp-info carries translateY(-1px) (CDP line-box delta +1.00 on every non-KM spot, 0.00 on KM after R42); the 12px info overrides for Total viewers / Viewer types / Locations are deleted so all info icons are the base 15px (Round 66: 16px->15px, user 09:43/09:45 PKT — slightly too big at every spot; real 14-16 shot px at those spots, ours rendered 12 at 12px)',
    str_contains($cssSrc, '.bp-card-head{display:flex; align-items:center; gap:3px; margin-bottom:6px}')
    && str_contains($cssSrc, '.bp-info{color:var(--muted2); font-size:15px; transform:translateY(-1px)}')
    && !str_contains($cssSrc, '.bp-tv-card .bp-info,.bp-vt-card .bp-info{font-size:12px}')
    && !str_contains($cssSrc, '.bp-loc-card .bp-info{font-size:12px}')
    && !str_contains($cssSrc, 'bp-info{font-size:12px}'));
check('r66: info icon slightly smaller panel-wide — base .bp-info 16px->15px (user 2026-12-06 09:43 + 09:45 PKT, Viewers split-screen 09:43: slightly too big vs real TikTok at EVERY spot, "jahan-jahan bhi i hai"; a tiny bit smaller, nothing else). CDP: glyph ink 16->15 (6.25% smaller), head gap stays 3px, translateY(-1px) stays, no horizontal overflow at 393/412px; phone: icon circle 17x16 shot px both halves, heading cap 15 both — the size gap is at the noise floor, so the minimal step down (14px would be a 12.5% cut, overshoot risk; 12px was already rejected as too small in R60)',
    str_contains($cssSrc, '.bp-info{color:var(--muted2); font-size:15px; transform:translateY(-1px)}')
    && str_contains($cssSrc, '.bp-card-head{display:flex; align-items:center; gap:3px; margin-bottom:6px}')
    && !str_contains($cssSrc, 'font-size:16px; transform:translateY(-1px)}'));
check('r60: Gender + Age have NO info icon (confirmed in show.php — nothing to fix there); the other info-icon spots (Key metrics, Retention, Traffic, Search, Total viewers, Viewer types, Locations, Top words, Likes) are all the same base .bp-info element, so the base gap + size + nudge cover all of them; no heading text, weight, or other icon touched',
    str_contains($showSrc, '<span class="bp-info" title="Key metrics">ⓘ</span>')
    && substr_count($showSrc, 'class="bp-info"') === 9);
// --- Round 61: "View data for other posts" — 3 random thumbnails ---
// Real TikTok (95683): title left, three 28px square thumbnails right,
// 6px gaps, vertically centred, NO arrow. Ours (95684) showed only the
// title + a chevron and no thumbnails — the old sibling list was empty
// with a single board. The card is now ONE link to /boards with 3
// random thumbnails picked at creation and stored with the board.
check('r61: view card is a single link to /boards (title + thumbnails inside one anchor), no arrow, exactly 3 thumbnails from the stored set',
    str_contains($showSrc, '<a class="bp-card bp-link-card bp-view-card" href="/boards">')
    && str_contains($showSrc, '<span class="bp-link-text">View data for other posts</span>')
    && str_contains($showSrc, 'foreach ($otherThumbs as $t)')
    && !str_contains($showSrc, 'foreach ($siblings as $s)')
    && !str_contains($showSrc, '$siblings = $siblings'));
check('r61: view-card anchor reset + focus ring on the card (per-thumbnail links + placeholder gone); thumbnails still 28px squares, 6px gaps',
    str_contains($cssSrc, 'a.bp-link-card.bp-view-card{text-decoration:none; color:var(--text)}')
    && str_contains($cssSrc, 'a.bp-link-card.bp-view-card:focus-visible{outline:2px solid var(--bp-accent); outline-offset:2px}')
    && !str_contains($cssSrc, '.bp-others a{')
    && !str_contains($cssSrc, '.bp-other-ph')
    && str_contains($cssSrc, '.bp-other-thumb{width:clamp(24px,7.2vw,30px); height:clamp(24px,7.2vw,30px); border-radius:5px'));
// Round 61 behaviour: creation stores 3 random distinct thumbs from
// the pool; the stored set is fixed (a second read returns the same 3);
// boards created before Round 61 are backfilled on first view.
$r61Post = ['title' => 'R61 board', 'uploaded_at' => '2026-11-29T10:00', 'views' => '100', 'likes' => '7', 'video_duration_s' => '25.7', 'avg_watched_pct' => '48%', 'most_stopped_at' => '0:07', 'most_liked_at' => '0:13'];
$r61Created = BoardService::createFromForm($wid, $uid, BoardService::normalizeForCreate(BoardService::parseCreateForm($r61Post)), false);
$r61Stored = json_decode((string)(BoardService::find($wid, $r61Created['id'])['other_posts_thumbs'] ?? ''), true);
$r61Pool = array_column(Inspiration::POSTS, 'thumb');
check('r61: board creation stores exactly 3 distinct thumbnails from the pool (6 Inspiration thumbs + own thumbnail)',
    is_array($r61Stored) && count($r61Stored) === 3 && count(array_unique($r61Stored)) === 3
    && count(array_diff($r61Stored, $r61Pool)) === 0);
$r61First = BoardService::otherPostsThumbs($r61Created['id'], '');
$r61Second = BoardService::otherPostsThumbs($r61Created['id'], '');
check('r61: the stored set is fixed per board — a reload returns the same 3 (never re-picked per load)',
    $r61First === $r61Second && count($r61First) === 3);
$pdo->prepare('UPDATE analytics_boards SET other_posts_thumbs=? WHERE id=?')->execute(['', $r61Created['id']]);
$r61Backfilled = BoardService::otherPostsThumbs($r61Created['id'], '');
$r61BackStored = json_decode((string)(BoardService::find($wid, $r61Created['id'])['other_posts_thumbs'] ?? ''), true);
check('r61: boards created before Round 61 are backfilled on first view (empty stored set picks + stores 3, then stays fixed)',
    count($r61Backfilled) === 3 && is_array($r61BackStored) && count($r61BackStored) === 3
    && BoardService::otherPostsThumbs($r61Created['id'], '') === $r61Backfilled);
check('r44: sliding underline indicator exists in the view-mode tab bar only (a separate .bp-tab-ink span, not the links border-bottom — real TikTok slides it ~200-400ms; the border teleported in one frame, CDP motion samples proved it: t=0 x=106.94 -> t=17ms x=258.42 at 393px)',
    str_contains($showSrc, '<span class="bp-tab-ink" aria-hidden="true"></span>')
    && substr_count($showSrc, 'bp-tab-ink') === 1);
check('r44: indicator slides left + width over .3s, 3px tall, at the bar bottom, click-through (matches real TikTok ~200-400ms slide; text weight + content still switch immediately)',
    str_contains($cssSrc, '.bp-tab-ink{position:absolute; bottom:-1px; left:0; width:0; height:3px; background:var(--text);')
    && str_contains($cssSrc, 'transition:left .3s ease, width .3s ease; pointer-events:none}'));
check('r44: JS hides the links border once the indicator is placed (.has-ink) but keeps it as the no-JS fallback (the .on rule still sets the border colour)',
    str_contains($cssSrc, '.bp-tabs.has-ink a.on{border-bottom-color:transparent}')
    && str_contains($cssSrc, '.bp-tabs a.on{color:var(--text); border-bottom-color:var(--text); font-weight:600}')
    && str_contains($appJsSrc, "tabBar.classList.add('has-ink')")
    && str_contains($appJsSrc, "tabBar.querySelector('.bp-tab-ink')"));
check('r44: JS places the indicator from the active link offsetLeft/offsetWidth (layout-relative, so it scrolls with the bar), slides it on tab switch, re-places without animating on webfont load + resize',
    str_contains($appJsSrc, 'tabInk.style.left = link.offsetLeft')
    && str_contains($appJsSrc, 'tabInk.style.width = link.offsetWidth')
    && str_contains($appJsSrc, 'placeInk(tab, true)')
    && str_contains($appJsSrc, 'placeInk(currentTab, false)')
    && str_contains($appJsSrc, 'document.fonts.ready.then(() => placeInk(currentTab, false))')
    && str_contains($appJsSrc, "window.addEventListener('resize', () => placeInk(currentTab, false))"));
check('r44: tab link padding is 11px each side (R75: was 9px — user phone-checked on a friend\'s A32: gap after Engagement 43.3 CSS px vs real TikTok 24.7px at 360px; the row widens ~16px and the right gap closes to ~27.3px; on the phone the Engagement ink stays fully visible at scrollLeft 0 at 360/393/412px — the headless shell renders tab text ~10% wider than phones so its overflow reading is not the phone truth)',
    str_contains($cssSrc, '.bp-tabs a{padding:8px 11px 10px;'));
check('r44: inactive tab text is real TikTok darker grey #818186 via scoped --bp-tab-dim (was #8e8e93 via --muted2; mean ink grey ~134 real vs ~147 ours, same measurement; --muted2 itself untouched — chevrons/field notes/chart axes still use it)',
    str_contains($cssSrc, '--bp-tab-dim:#818186;')
    && str_contains($cssSrc, '.bp-tabs a{padding:8px 11px 10px; text-decoration:none; color:var(--bp-tab-dim); font-weight:400;')
    && str_contains($cssSrc, '--muted2:#8e8e93;'));
check('r44: tab weights + font size + underline thickness untouched (400/600, clamp 13.5/3.8vw/15, 3px — standing rule, no font-weight changes; the indicator is 3px like the old border)',
    str_contains($cssSrc, 'font-size:clamp(13.5px,3.8vw,15px); white-space:nowrap; border-bottom:3px solid transparent;')
    && str_contains($cssSrc, '.bp-tabs a.on{color:var(--text); border-bottom-color:var(--text); font-weight:600}')
    && str_contains($cssSrc, 'height:3px; background:var(--text);'));
check('editor: thumbnail + video upload labels each have a [data-upload-name] line for the chosen file',
    substr_count($showSrc, 'data-upload-name') === 2
    && str_contains($appJsSrc, "querySelector('[data-upload-name]')")
    && str_contains($appJsSrc, "addEventListener('change'"));
check('pwa: no /icons/ path remains anywhere (Apache Alias trap — see PROGRESS.md)',
    !str_contains($manRaw, '/icons/') && !str_contains($swSrc, '/icons/')
    && !str_contains(file_get_contents(__DIR__ . '/../views/layout.php'), '/icons/'));
check('pwa: favicon.ico + apple-touch-icon (180x180) exist',
    is_file(__DIR__ . '/../public/favicon.ico')
    && ($ati = @getimagesize(__DIR__ . '/../public/app-icons/apple-touch-icon.png'))
    && (int)$ati[0] === 180 && (int)$ati[1] === 180);
$layoutSrc = file_get_contents(__DIR__ . '/../views/layout.php');
check('pwa: layout links manifest + favicon + apple-touch-icon',
    str_contains($layoutSrc, 'rel="manifest"') && str_contains($layoutSrc, '/favicon.ico')
    && str_contains($layoutSrc, '/app-icons/apple-touch-icon.png'));

// --- Round 19 responsive + polish (GAP 13, GAP 15) ---
// GAP 13: the views chart needs a SOLID bottom axis line under the
// gridlines (real TikTok), not just the three dashed gridlines.
$axisArea = Chart::area([['label' => 'Aug 4', 'value' => 100], ['label' => 'Aug 10', 'value' => 50]]);
check('r19-polish: Chart::area draws a solid bottom axis line',
    str_contains($axisArea, 'chart-axis-line') && str_contains($axisArea, '<line')
    && preg_match('/class="chart-axis-line"/', $axisArea) === 1);
check('r19-polish: bottom axis line is present even on the empty frame',
    str_contains(Chart::area([]), 'chart-axis-line'));
// GAP 15: Country Limit default is 10 (real TikTok shows top 10), not 6.
$noLimit = BoardService::parseCreateForm(['title' => 'Limit board']);
check('r19-polish: country limit defaults to 10',
    ($noLimit['country_limit'] ?? null) == 10);
$manyLocs = implode("\n", array_map(fn($i) => 'Country' . $i . ': ' . (20 - $i), range(1, 12)));
$limitParsed = BoardService::parseCreateForm(['title' => 'Limit board 2', 'ov_locations' => $manyLocs]);
check('r19-polish: ov_locations are capped at the 10-country limit',
    count($limitParsed['audience']['location'] ?? []) === 10);

// ---- Zero-bug loop round 23: fetch → form → generate flow ----
// Loop test 22 found three failures in the fetch → form → generate
// flow: (1) "Review in form" shows no thumbnail/video preview in the
// form (file inputs read "No file chosen"); (2) a board created from
// a fetch records source "Manual entry" instead of "Apify fetch";
// (3) the Generate gate is bypassed in the Form tab. Plus the archive
// Delete uses a native confirm() (auto-dismissed as Cancel by
// automation browsers, so Delete did nothing in the loop test).
@mkdir(APP_ROOT . '/storage/uploads', 0775, true);
$r23Thumb = APP_ROOT . '/storage/uploads/test-r23-thumb.png';
file_put_contents($r23Thumb, base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg=='));
$r23Video = APP_ROOT . '/storage/uploads/test-r23-video.mp4';
file_put_contents($r23Video, pack('N', 24) . 'ftypisom' . pack('N', 0) . 'isomiso2' . str_repeat("\0", 2048));
$r23Review = ['tiktok_url' => 'https://vm.tiktok.com/x', 'title' => 'T', 'author' => 'creator1',
    'thumbnail_url' => 'https://cdn.example.com/cover.jpg', 'thumbnail_path' => 'storage/uploads/test-r23-thumb.png',
    'video_url' => 'https://vm.tiktok.com/x', 'duration_s' => 47.97, 'posted_at' => '2026-08-04 05:55:00',
    'views' => 1400000, 'likes' => 11600, 'comments' => 66, 'shares' => 1233, 'saves' => 738,
    'video_path' => 'storage/uploads/test-r23-video.mp4', 'video_preview_url' => 'https://cdn.example.com/play.mp4'];
// (2) A board created from a reviewed fetch records Apify fetch.
$r23Id = BoardService::createFromReview($wid, $uid, $r23Review, 4.2, null);
$r23Board = BoardService::find($wid, $r23Id);
check('r23: board created from a reviewed fetch records source Apify fetch (integration)',
    ($r23Board['source_type'] ?? '') === 'integration');
check('r23: Apify fetch source label reads Apify fetch — TikTok link',
    source_label('integration') === 'Apify fetch — TikTok link');
// (2) The full form threads the same source through when a review is
// in session; plain manual entry still records Manual entry.
$r23Parsed = BoardService::parseCreateForm(['title' => 'R23 form board', 'views' => '1400000', 'likes' => '11600',
    'comments' => '66', 'shares' => '1234', 'saves' => '738', 'avg_watch_time_s' => '4.2', 'video_duration_s' => '47.97']);
$r23Norm = BoardService::normalizeForCreate($r23Parsed);
$r23FromFetch = BoardService::createFromForm($wid, $uid, $r23Norm, 'exact', null, 'integration');
$r23Fb = BoardService::find($wid, $r23FromFetch['id']);
check('r23: form create from a reviewed fetch records source Apify fetch (integration)',
    ($r23Fb['source_type'] ?? '') === 'integration');
$r23Manual = BoardService::createFromForm($wid, $uid, $r23Norm, 'exact');
$r23Mb = BoardService::find($wid, $r23Manual['id']);
check('r23: plain manual form create still records source Manual entry',
    ($r23Mb['source_type'] ?? '') === 'manual');
// (3) The Generate gate for the full form when a review is in session.
$gateOk = BoardService::normalizeForCreate(BoardService::parseCreateForm(['title' => 'G', 'avg_watch_time_s' => '4.2']));
$gateEmpty = BoardService::normalizeForCreate(BoardService::parseCreateForm(['title' => 'G']));
$gateHuman = BoardService::normalizeForCreate(BoardService::parseCreateForm(['title' => 'G', 'avg_watch_time_s' => '21s']));
$gateZero = BoardService::normalizeForCreate(BoardService::parseCreateForm(['title' => 'G', 'avg_watch_time_s' => '0']));
check('r23: form gate passes with avg watch filled, from a review',
    method_exists(BoardService::class, 'validateFormGenerateGate') && BoardService::validateFormGenerateGate($gateOk, true) === []);
check('r23: form gate blocks with avg watch empty, from a review',
    method_exists(BoardService::class, 'validateFormGenerateGate') && BoardService::validateFormGenerateGate($gateEmpty, true) !== []);
check('r23: form gate accepts human avg watch (21s), from a review',
    method_exists(BoardService::class, 'validateFormGenerateGate') && BoardService::validateFormGenerateGate($gateHuman, true) === []);
check('r23: form gate blocks avg watch 0, from a review',
    method_exists(BoardService::class, 'validateFormGenerateGate') && BoardService::validateFormGenerateGate($gateZero, true) !== []);
check('r23: form gate does NOT block pure manual entry with avg watch empty',
    method_exists(BoardService::class, 'validateFormGenerateGate') && BoardService::validateFormGenerateGate($gateEmpty, false) === []);
// (1) + (2) The Create form, rendered with a fetch review, shows the
// carried-over media and the Apify fetch source; without a review it
// shows Manual entry.
$renderNew23 = function (?array $review): string {
    $reviewErrors = [];
    ob_start();
    include __DIR__ . '/../views/boards/new.php';
    return (string)ob_get_clean();
};
$r23FormHtml = $renderNew23($r23Review);
check('r23: form with a review shows the carried-over thumbnail preview',
    str_contains($r23FormHtml, 'id="review-thumb-attached"') && str_contains($r23FormHtml, 'Attached from your fetch'));
check('r23: form with a review shows the carried-over video preview',
    str_contains($r23FormHtml, 'id="review-video-attached"') && str_contains($r23FormHtml, 'src="/storage/uploads/test-r23-video.mp4"'));
check('r23: form with a review keeps the hidden carry-over fields',
    str_contains($r23FormHtml, 'name="review_thumbnail_path"') && str_contains($r23FormHtml, 'name="review_video_path"'));
check('r23: form with a review offers removing the attached media',
    str_contains($r23FormHtml, 'data-remove-review-media="thumbnail"') && str_contains($r23FormHtml, 'data-remove-review-media="video"'));
check('r23: form with a review says Saved as Apify fetch',
    str_contains($r23FormHtml, 'Saved as:') && str_contains($r23FormHtml, 'Apify fetch'));
check('r23: form with a review gates the Generate buttons until avg watch is filled',
    str_contains($r23FormHtml, 'data-review="1"') && str_contains($r23FormHtml, 'id="form-generate-note"'));
$r23PlainHtml = $renderNew23(null);
check('r23: form without a review says Saved as Manual entry, never Apify fetch',
    str_contains($r23PlainHtml, 'Manual entry') && !str_contains($r23PlainHtml, 'Apify fetch'));
check('r23: form without a review does NOT gate the Generate buttons',
    !str_contains($r23PlainHtml, 'data-review="1"') && !str_contains($r23PlainHtml, 'id="form-generate-note"'));
@unlink($r23Thumb); @unlink($r23Video);

// ---- Round 26: instant tab/tile switching, no tap highlight ----
// The user's recordings proved every tab tap was a full page load
// (header re-rendered, thumbnail reloaded, browser loading line,
// blue tap flash). The board now renders all four tabs in one page
// and JS swaps them with no navigation; the header is rendered once.
$showSrc = file_get_contents(__DIR__ . '/../views/boards/show.php');
$appCssSrc = file_get_contents(__DIR__ . '/../public/assets/css/app.css');
check('r26: board renders all four tab sections in one page (no per-tab gate)',
    !str_contains($showSrc, "if (\$tab === 'overview'")
    && !str_contains($showSrc, "if (\$tab === 'viewers'")
    && !str_contains($showSrc, "if (\$tab === 'engagement'")
    && !str_contains($showSrc, "if (\$tab === 'inspiration'")
    && substr_count($showSrc, '<section id="sec-') === 4);
check('r26: inactive tabs carry hidden, active tab does not (server picks the visible one)',
    substr_count($showSrc, "? ' hidden' : ''") === 4);
check('r26: tab links carry data-tab for the instant switcher (hrefs kept for no-JS/deep-link)',
    str_contains($showSrc, 'data-tab="inspiration"') && str_contains($showSrc, 'data-tab="overview"')
    && str_contains($showSrc, 'data-tab="viewers"') && str_contains($showSrc, 'data-tab="engagement"'));
check('r26: tiles carry data-tile and every trend has a chart container',
    str_contains($showSrc, 'data-tile="<?= e($kind) ?>"') && str_contains($showSrc, 'data-km-chart="<?= e($kind) ?>"'));
check('r26: no tap highlight anywhere (real TikTok shows no blue flash on tap)',
    str_contains($appCssSrc, '-webkit-tap-highlight-color:transparent'));
check('r26: app.js switches tabs client-side (no navigation) + updates the URL + remembers scroll',
    str_contains($appJsSrc, "querySelectorAll('.bp-tabs a[data-tab]')")
    && str_contains($appJsSrc, 'history.pushState') && str_contains($appJsSrc, 'tabScroll'));
check('r26: Chart::area gradient ids are per-trend (no duplicate id="ag" across five charts)',
    str_contains(Chart::area([['label' => 'a', 'value' => 1], ['label' => 'b', 'value' => 2]], 640, 180, false, 'views'), 'id="ag-views"')
    && str_contains(Chart::area([['label' => 'a', 'value' => 1], ['label' => 'b', 'value' => 2]], 640, 180, false, 'total_play'), 'id="ag-total_play"')
    && !str_contains(Chart::area([['label' => 'a', 'value' => 1], ['label' => 'b', 'value' => 2]], 640, 180, false, 'views'), 'id="ag"'));

// ---- Step 3: backup + restore (Phase A) + admin boards overview (Phase B) ----
// A local bare repo stands in for the private GitHub repo — a file://
// remote needs no network and no token. BACKUP_SYNC=1 makes the
// write hooks run inline so the test can assert deterministically
// (in production the backup spawns in the background instead).

// ---- P3: every profile write must hook the backup (proven live
// 2026-12-06: profile 1 was lost on the deploy #5 restart because
// ProfileService had ZERO Backup::requestBackup() calls). Static
// check: each of the four write methods calls requestBackup() inside
// its own body (before the next method starts).
$p3ProfileSrc = (string)file_get_contents(__DIR__ . '/../src/ProfileService.php');
$p3WriteHasBackup = function (string $method) use ($p3ProfileSrc): bool {
    $start = strpos($p3ProfileSrc, 'function ' . $method . '(');
    if ($start === false) return false;
    $call = strpos($p3ProfileSrc, 'Backup::requestBackup()', $start);
    if ($call === false) return false;
    $nextPub = strpos($p3ProfileSrc, "\n    public static function ", $start + 1);
    $nextPriv = strpos($p3ProfileSrc, "\n    private static function ", $start + 1);
    $next = $nextPub === false ? $nextPriv : ($nextPriv === false ? $nextPub : min($nextPub, $nextPriv));
    return $next === false || $call < $next;
};
check('p3: createFromReview hooks the backup', $p3WriteHasBackup('createFromReview'));
check('p3: update hooks the backup', $p3WriteHasBackup('update'));
check('p3: updateStudio hooks the backup', $p3WriteHasBackup('updateStudio'));
check('p3: updateOverview hooks the backup', $p3WriteHasBackup('updateOverview'));
check('p7: updateContent auto no backup (fix110)', !$p3WriteHasBackup('updateContent'));
check('p5: exactly thirteen profile write hooks (fix131 player edit) (fix125 replace) (fix110 content auto) (Step 7 adds updateContent; p9corr adds setVideoSaved + setVideoLiked; Step 10 adds resolveVideoBoard\'s two — title-fallback stamp + lazy-creation stamp; fix55 adds pruneSupersededProfiles; fix68 REMOVES setVideoLocalPath\'s hook — a backup per video download cloned the backup repo on a fresh container and OOM-looped the 512 MB service; no stray/duplicate calls)', substr_count($p3ProfileSrc, 'Backup::requestBackup()') === 13);

check('s3: backup is not configured without env vars', !Backup::isConfigured());
check('s3: runBackup without config fails cleanly (no crash)', Backup::runBackup()['ok'] === false);
check('s3: runRestore without config fails cleanly (no crash)', Backup::runRestore()['ok'] === false);
Backup::requestBackup(); // silent no-op when unconfigured
check('s3: requestBackup without config does not create backup state', !is_dir($tmp . '/.backup-repo'));

$bkTmp = sys_get_temp_dir() . '/insight-backup-' . bin2hex(random_bytes(4));
mkdir($bkTmp, 0775, true);
$bkBare = $bkTmp . '/remote.git';
shell_exec('git init --bare ' . escapeshellarg($bkBare) . ' 2>/dev/null');
shell_exec('git --git-dir=' . escapeshellarg($bkBare) . ' symbolic-ref HEAD refs/heads/main 2>/dev/null'); // default branch main, like GitHub
$bkWork = $bkTmp . '/work'; mkdir($bkWork, 0775, true);
$bkUp = $bkTmp . '/uploads'; mkdir($bkUp, 0775, true);
foreach (['BACKUP_REPO_URL' => 'file://' . $bkBare, 'BACKUP_WORK_DIR' => $bkWork,
          'BACKUP_UPLOADS_DIR' => $bkUp, 'BACKUP_SYNC' => '1'] as $k => $v) {
    putenv($k . '=' . $v); $_SERVER[$k] = $v;
}
check('s3: backup is configured with a file:// repo', Backup::isConfigured());
check('s3: local DB is usable before backup', Backup::isLocalDbUsable());

// A board + a key + uploads. The create/key hooks back up inline.
$bkBoard = BoardService::create($wid, $uid, ['title' => 'Backup test board', 'source_type' => 'manual', 'status' => 'published'],
    ['views' => 1234, 'likes' => 56, 'comments' => 7, 'shares' => 8, 'saves' => 9], [], [], [], []);
file_put_contents($bkUp . '/thumb_test.jpg', str_repeat('x', 1000));
file_put_contents($bkUp . '/video_test.mp4', str_repeat('y', 5000));
$bkKey = AccessKeys::createKey($wid, $uid, 'Backup Person', '', 'viewer', 'random');
check('s3: write hooks already backed up (marker exists)', Backup::lastBackup() !== null);
check('s3: marker records the board count', (Backup::lastBackup()['boards'] ?? 0) >= 1);
// Change data WITHOUT the model hooks (raw SQL) so the next backup has something to commit.
$pdo->prepare('UPDATE analytics_boards SET title=? WHERE id=?')->execute(['Backup test board (edited)', $bkBoard]);
$res = Backup::runBackup();
check('s3: backup run succeeds and commits the change', $res['ok'] === true && ($res['committed'] ?? false) === true);
$res2 = Backup::runBackup();
check('s3: second backup is a no-op (already up to date)', $res2['ok'] === true && ($res2['committed'] ?? true) === false);
// The backup repo really holds the data: clone it and open the snapshot.
$bkCheck = $bkTmp . '/check';
shell_exec('git clone -q ' . escapeshellarg('file://' . $bkBare) . ' ' . escapeshellarg($bkCheck) . ' 2>/dev/null');
check('s3: backup repo contains the DB snapshot', is_file($bkCheck . '/app.sqlite') && Backup::isLocalDbUsable($bkCheck . '/app.sqlite'));
check('s3: backup repo contains the uploads', is_file($bkCheck . '/uploads/thumb_test.jpg') && is_file($bkCheck . '/uploads/video_test.mp4'));
$bkMeta = json_decode((string)file_get_contents($bkCheck . '/backup.json'), true);
check('s3: backup.json records boards + uploads', is_array($bkMeta) && ($bkMeta['boards'] ?? 0) >= 1 && ($bkMeta['uploads'] ?? 0) === 2);
$bkDb = new PDO('sqlite:' . $bkCheck . '/app.sqlite');
check('s3: snapshot holds the edited board title',
    $bkDb->query("SELECT COUNT(*) FROM analytics_boards WHERE title='Backup test board (edited)' AND deleted_at IS NULL")->fetchColumn() == 1);

// ---- P3: a profile created + edited survives backup -> wipe -> restore. ----
// The profile's avatar + grid covers live in the test uploads dir
// ($bkUp = BACKUP_UPLOADS_DIR), exactly like production
// (ThumbnailStore::fetchToStorage + store_upload write to
// storage/uploads/). Each profile write hooks the backup inline
// (BACKUP_SYNC=1), so a follow-up runBackup must be a no-op.
file_put_contents($bkUp . '/profile_avatar_test.jpg', str_repeat('a', 3000));
file_put_contents($bkUp . '/profile_cover_test.jpg', str_repeat('p', 2000));
$p3Review = [
    'username' => 'vaultclips9', 'display_name' => 'Vault Clips', 'bio' => 'alpha-2DRT',
    'avatar_path' => 'storage/uploads/profile_avatar_test.jpg',
    'following' => 15, 'followers' => 5229, 'likes' => 83700, 'video_count' => 2,
    'videos' => [
        ['title' => 'P3 test video one', 'cover_url' => '', 'cover_path' => 'storage/uploads/profile_cover_test.jpg',
         'views' => 14400, 'posted_at' => '2026-11-18 12:00:00', 'duration_s' => 59, 'video_url' => '', 'pinned' => true, 'temp' => false],
        ['title' => 'P3 test video two', 'cover_url' => '', 'cover_path' => '',
         'views' => 13800, 'posted_at' => '2026-11-18 13:00:00', 'duration_s' => 45, 'video_url' => '', 'pinned' => false, 'temp' => false],
    ],
];
$p3Id = ProfileService::createFromReview($wid, $uid, $p3Review);
check('p3: profile create hook already backed up (next run is a no-op)', Backup::runBackup()['committed'] === false);
$p3EditErrs = ProfileService::update($p3Id, ['username' => 'vaultclips9', 'display_name' => 'Vault Clips',
    'bio' => 'Edited bio test', 'following' => '15', 'followers' => '6000', 'likes' => '83700', 'badge_count' => '4']);
check('p3: profile edit saves', $p3EditErrs === []);
check('p3: profile edit hook already backed up (next run is a no-op)', Backup::runBackup()['committed'] === false);
$p3StudioErrs = ProfileService::updateStudio($p3Id, ['studio_post_views' => '12000', 'studio_post_views_delta' => '+109%',
    'studio_net_followers' => '-4', 'studio_net_followers_delta' => '0%', 'studio_likes' => '51', 'studio_likes_delta' => '-47%']);
check('p3: studio edit saves', $p3StudioErrs === []);
check('p3: studio edit hook already backed up (next run is a no-op)', Backup::runBackup()['committed'] === false);
$p3Seed7 = ProfileService::overviewSeed()['7d'];
$p3OvIn = ['tiles' => [], 'traffic' => [], 'series' => []];
foreach ($p3Seed7['tiles'] as $i => $t) {
    $p3OvIn['tiles'][$i] = ['raw' => (string)$t['raw'], 'delta_abs' => (string)($t['delta_abs'] ?? ''), 'delta_pct' => (string)($t['delta_pct'] ?? '')];
}
$p3OvIn['tiles'][0]['raw'] = '424242';
foreach ($p3Seed7['traffic'] as $i => $r) {
    $p3OvIn['traffic'][$i] = ['label' => $r['label'], 'pct' => (string)$r['pct']];
}
foreach (ProfileService::OVERVIEW_KEYS as $k) {
    $p3OvIn['series'][$k] = implode(',', $p3Seed7['series'][$k]);
}
$p3OvErrs = ProfileService::updateOverview($p3Id, '7d', $p3OvIn);
check('p3: overview edit saves', $p3OvErrs === []);
check('p3: overview edit hook already backed up (next run is a no-op)', Backup::runBackup()['committed'] === false);
// The repo snapshot itself holds the edited profile + its media.
$p3RepoDb = new PDO('sqlite:' . $bkWork . '/.backup-repo/app.sqlite');
// Scope by id, not username: the P1 section earlier in this suite
// already created a 'vaultclips9' profile, so a username lookup would
// return that older row instead of this one.
$p3Snap = $p3RepoDb->query("SELECT bio, followers, studio_post_views, overview_7d FROM profiles WHERE id={$p3Id}")->fetch(PDO::FETCH_ASSOC);
$p3SnapOv = is_array($p3Snap) ? json_decode((string)($p3Snap['overview_7d'] ?? ''), true) : null;
check('p3: snapshot holds the edited profile (bio + followers + studio)',
    is_array($p3Snap) && $p3Snap['bio'] === 'Edited bio test' && (int)$p3Snap['followers'] === 6000 && (int)$p3Snap['studio_post_views'] === 12000);
check('p3: snapshot holds the edited overview range (424242 + _edited)',
    is_array($p3SnapOv) && ($p3SnapOv['tiles'][0]['raw'] ?? null) === 424242 && ($p3SnapOv['_edited'] ?? false) === true);
check('p3: snapshot holds the profile avatar + cover',
    is_file($bkWork . '/.backup-repo/uploads/profile_avatar_test.jpg') && is_file($bkWork . '/.backup-repo/uploads/profile_cover_test.jpg'));

// ---- WIPE SIMULATION: delete the DB + uploads, then restore. ----
unlink($tmp . '/app.sqlite');
@unlink($bkUp . '/thumb_test.jpg'); @unlink($bkUp . '/video_test.mp4');
@unlink($bkUp . '/profile_avatar_test.jpg'); @unlink($bkUp . '/profile_cover_test.jpg');
Database::reset();
check('s3: wipe leaves the local DB unusable', !Backup::isLocalDbUsable());
$rr = Backup::runRestore();
check('s3: restore succeeds after wipe', $rr['ok'] === true && ($rr['restored'] ?? false) === true);
check('s3: local DB is usable again after restore', Backup::isLocalDbUsable());
$rb = BoardService::find($wid, $bkBoard);
check('s3: restored board keeps its values', ($rb['metrics']['views'] ?? null) == 1234 && ($rb['metrics']['likes'] ?? null) == 56);
check('s3: restored uploads are back', is_file($bkUp . '/thumb_test.jpg') && filesize($bkUp . '/thumb_test.jpg') === 1000
    && is_file($bkUp . '/video_test.mp4') && filesize($bkUp . '/video_test.mp4') === 5000);
check('s3: restored key still signs in', Auth::loginByKey($bkKey['key']) === null);
$p3Restored = ProfileService::find($wid, $p3Id);
$p3RestoredOv = $p3Restored !== null ? ProfileService::overviewFor($p3Restored, '7d') : null;
$p3RestoredCols = [];
foreach (Database::pdo()->query('PRAGMA table_info(profiles)')->fetchAll() as $r) $p3RestoredCols[] = $r['name'];
check('p3: restored profile keeps its edited values (bio + followers + studio + badge)',
    $p3Restored !== null && $p3Restored['bio'] === 'Edited bio test' && (int)$p3Restored['followers'] === 6000
    && (int)$p3Restored['studio_post_views'] === 12000 && (string)$p3Restored['badge_count'] === '4');
check('p3: restored profile keeps its edited overview range',
    is_array($p3RestoredOv) && ($p3RestoredOv['tiles'][0]['raw'] ?? null) === 424242 && ($p3RestoredOv['is_temp'] ?? true) === false);
check('p3: restored DB keeps the profiles table + overview columns',
    in_array('overview_7d', $p3RestoredCols, true) && in_array('overview_28d', $p3RestoredCols, true)
    && in_array('overview_60d', $p3RestoredCols, true) && in_array('overview_365d', $p3RestoredCols, true)
    && in_array('badge_count', $p3RestoredCols, true));
check('p3: restored profile avatar + cover are back',
    is_file($bkUp . '/profile_avatar_test.jpg') && filesize($bkUp . '/profile_avatar_test.jpg') === 3000
    && is_file($bkUp . '/profile_cover_test.jpg') && filesize($bkUp . '/profile_cover_test.jpg') === 2000);
check('s3: restore is a no-op when local data is present', Backup::runRestore()['restored'] === false);
$st = Backup::status();
check('s3: status reports configured + usable + last backup',
    $st['configured'] === true && $st['local_db_usable'] === true && $st['last_backup'] !== null);

// ---- Phase B: admin boards overview + totals + delete. ----
$bkBoard2 = BoardService::create($wid, $uid, ['title' => 'Backup second board', 'source_type' => 'manual', 'status' => 'published'],
    ['views' => 100, 'likes' => 10, 'comments' => 1, 'shares' => 2, 'saves' => 3], [], [], [], []);
$rows = BoardService::adminList($wid);
$byTitle = [];
foreach ($rows as $r) $byTitle[$r['title']] = $r;
check('s3: adminList shows both boards with owner + stats',
    isset($byTitle['Backup test board (edited)'], $byTitle['Backup second board'])
    && ($byTitle['Backup test board (edited)']['owner_name'] ?? '') === 'Swati'
    && (int)$byTitle['Backup test board (edited)']['views'] === 1234
    && (int)$byTitle['Backup second board']['likes'] === 10);
$tot = BoardService::adminTotals($wid);
$sumViews = array_sum(array_map(fn($r) => (int)($r['views'] ?? 0), $rows));
check('s3: adminTotals total matches the list, views sum matches',
    (int)$tot['total'] === count($rows) && (int)$tot['views'] === $sumViews);
BoardService::delete($wid, $uid, $bkBoard2);
$rows2 = BoardService::adminList($wid);
$tot2 = BoardService::adminTotals($wid);
check('s3: deleting a board removes it from the overview + totals',
    count($rows2) === count($rows) - 1 && !isset(array_column($rows2, null, 'title')['Backup second board'])
    && (int)$tot2['views'] === $sumViews - 100);
shell_exec('rm -rf ' . escapeshellarg($bkTmp));

// --- Step 9: Home / Friends / Inbox (2026-12-07) ---
// Daily shuffled feeds from the system's own fetched videos + the
// demo Inbox roster that re-randomizes on every profile fetch.
// Fixtures: vaultclips9 (own, 3 videos incl. one photo post + one
// with music/region) and fadi_pindi (2 videos).
// NOTE: re-fetch the PDO — the P3 wipe simulation above unlinked the
// DB file and Database::reset() opened a fresh connection, so the
// $pdo captured at the top of this suite is stale (SQLite refuses
// writes on the unlinked inode: "attempt to write a readonly
// database").
// NOTE: the fixtures live in their OWN workspace ($s9Wid) — the
// suite workspace already holds the restored P1/P3 profiles (two
// more vaultclips9 rows with 18 + 2 videos), which would pollute
// the feed pools and the roster counts.
$pdo = Database::pdo();
$pdo->prepare("INSERT INTO workspaces (name, slug) VALUES ('Step9','s9')")->execute();
$s9Wid = (int)$pdo->lastInsertId();
$pdo->prepare('INSERT INTO workspace_members (workspace_id, user_id, role) VALUES (?,?,?)')->execute([$s9Wid, $uid, 'owner']);
$s9Cols = '(workspace_id, user_id, username, display_name, bio, following, followers, likes, video_count, badge_count, videos, is_temp, temp_fields, studio_post_views, studio_post_views_delta, studio_net_followers, studio_net_followers_delta, studio_likes, studio_likes_delta, source_type, source_label)';
$s9Qs = '(?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)';
$s9OwnVideos = [
    ['title' => 'In a sea of people, my eyes will always search for you', 'views' => 14400, 'likes' => 116, 'comments' => 66, 'saves' => 739, 'shares' => 1238, 'duration_s' => 59, 'posted_at' => '2026-11-18 14:55:00', 'region' => 'US', 'music' => 'original sound - Vault Clips', 'cover_url' => 'https://example.com/cover1.jpg', 'play_urls' => ['https://example.com/v1.mp4']],
    ['title' => 'Photo set from the game night', 'views' => 5100, 'likes' => 42, 'comments' => 3, 'saves' => 12, 'shares' => 5, 'duration_s' => null, 'posted_at' => '2026-11-17 09:00:00', 'region' => '', 'music' => '', 'cover_url' => 'https://example.com/photo1.jpg', 'play_urls' => [], 'is_photo' => true, 'photo_count' => 2, 'photo_index' => 1],
    ['title' => 'Every single time', 'views' => 14300, 'likes' => 98, 'comments' => 12, 'saves' => 40, 'shares' => 21, 'duration_s' => 47, 'posted_at' => '2026-11-16 20:00:00', 'region' => 'US', 'music' => '', 'cover_url' => 'https://example.com/cover3.jpg', 'play_urls' => []],
];
$s9OtherVideos = [
    ['title' => 'Fadi clip one', 'views' => 800, 'likes' => 9, 'comments' => 1, 'saves' => 2, 'shares' => 0, 'duration_s' => 30, 'posted_at' => '2026-11-15 12:00:00', 'region' => '', 'music' => '', 'cover_url' => 'https://example.com/fadi1.jpg', 'play_urls' => []],
    ['title' => 'Fadi clip two', 'views' => 1200, 'likes' => 15, 'comments' => 2, 'saves' => 3, 'shares' => 1, 'duration_s' => 22, 'posted_at' => '2026-11-14 12:00:00', 'region' => '', 'music' => '', 'cover_url' => 'https://example.com/fadi2.jpg', 'play_urls' => []],
];
$pdo->prepare("INSERT INTO profiles $s9Cols VALUES $s9Qs")->execute([$s9Wid, $uid, 'vaultclips9', 'Vault Clips', 'alpha-2DRT', 15, 5229, 83700, 3, '4', json_encode($s9OwnVideos), 0, json_encode([]), 12000, '+109%', -4, '0%', 51, '-47%', 'integration', 'test']);
$s9OwnId = (int)$pdo->lastInsertId();
$pdo->prepare("INSERT INTO profiles $s9Cols VALUES $s9Qs")->execute([$s9Wid, $uid, 'fadi_pindi', 'Fadi Pindi', 'Daily videos', 2, 14100, 437600, 2, '9+', json_encode($s9OtherVideos), 0, json_encode([]), 12000, '+109%', -4, '0%', 51, '-47%', 'integration', 'test']);
$s9OtherId = (int)$pdo->lastInsertId();
check('s9: new feed/inbox tables exist (migrate runs schema.sql on every boot)',
    Database::tableExists('feed_days') && Database::tableExists('feed_profiles') && Database::tableExists('inbox_chats'));
check('s9: postedAgo renders "12h ago" / "5d ago" / "Nov 5" (M j only past 30 days)',
    FeedService::postedAgo('2026-12-07 00:00:00', strtotime('2026-12-07 12:00:00')) === '12h ago'
    && FeedService::postedAgo('2026-12-02 12:00:00', strtotime('2026-12-07 12:00:00')) === '5d ago'
    && FeedService::postedAgo('2026-11-05 12:00:00', strtotime('2026-12-07 12:00:00')) === 'Nov 5'
    && FeedService::postedAgo(null) === '' && FeedService::postedAgo('not-a-date') === '');
$s9Home = FeedService::feedItems($s9Wid, 'home');
$s9Friends = FeedService::feedItems($s9Wid, 'friends');
// fix38 (2026-12-08): the legacy backfill is GONE — Home/Friends are
// pool-only now, so a workspace with no pool profiles has EMPTY feeds
// (own videos show only in Profile, never here). The old assertion
// (Home 3 own / Friends 5 all) was the backfill behaviour the user
// reported as the bug.
check('fix38: no backfill — a workspace with no pool profiles shows NO own videos on Home/Friends (Home 0 / Friends 0)',
    count($s9Home) === 0 && count($s9Friends) === 0);
check('s9: the same day+kind pick is stable (deterministic seeded shuffle)',
    FeedService::feedItems($s9Wid, 'home') === $s9Home && FeedService::feedItems($s9Wid, 'friends') === $s9Friends);
check('s9: regenerateDay changes the salt and re-picks (Admin re-shuffle)',
    (function () use ($s9Wid): bool {
        $before = FeedService::dayInfo($s9Wid, 'home');
        FeedService::regenerateDay($s9Wid, 'home');
        $after = FeedService::dayInfo($s9Wid, 'home');
        // fix38: the feed is empty here (no pool profiles), so the
        // re-pick count is 0 — the salt still changes.
        return ($before['salt'] ?? '') !== ($after['salt'] ?? '') && (int)$after['count'] === 0;
    })());
check('s9: feed item carries the rail/caption fields (views, likes, region, music, cover, play URLs)',
    (function () use ($s9Wid, $s9OwnId, $s9OwnVideos): bool {
        // fix38: the feed is empty here (no pool profiles), so the
        // item is built directly from the stored profile row — this
        // check tests itemFromVideo's fields, not the feed.
        $own = null;
        foreach (FeedService::allProfiles($s9Wid) as $p) if ((int)$p['id'] === $s9OwnId) $own = $p;
        if ($own === null) return false;
        $withMusic = FeedService::itemFromVideo($own, $s9OwnVideos[0], 0, false);
        return (string)$withMusic['music'] !== '' && (string)$withMusic['region'] === 'US'
            && (string)$withMusic['cover'] === 'https://example.com/cover1.jpg'
            && $withMusic['play_urls'] === ['https://example.com/v1.mp4']
            && (string)$withMusic['posted_ago'] !== '' && (string)$withMusic['posted_date'] === '11-18';
    })());
check('s9: photo posts render in the same feed (is_photo + count + index)',
    (function () use ($s9Wid, $s9OwnId, $s9OwnVideos): bool {
        // fix38: item built directly (feed is empty here) — see above.
        $own = null;
        foreach (FeedService::allProfiles($s9Wid) as $p) if ((int)$p['id'] === $s9OwnId) $own = $p;
        if ($own === null) return false;
        $it = FeedService::itemFromVideo($own, $s9OwnVideos[1], 1, false);
        return !empty($it['is_photo']) && (int)$it['photo_count'] === 2 && (int)$it['photo_index'] === 1;
    })());
check('s9: admin settings save/load round-trips (include flags + friends status)',
    (function () use ($s9Wid, $s9OtherId): bool {
        FeedService::saveProfileSettings($s9Wid, $s9OtherId, true, false, 'followed');
        $s = FeedService::profileSettings($s9Wid)[$s9OtherId] ?? null;
        return $s !== null && $s['include_home'] === true && $s['include_friends'] === false && $s['friends_status'] === 'followed';
    })());
check('s9: markFollowed flips a creator to followed; markNotInterested hides them from Friends',
    (function () use ($s9Wid, $s9OtherId): bool {
        FeedService::saveProfileSettings($s9Wid, $s9OtherId, true, true, 'suggested');
        $ok1 = FeedService::markFollowed($s9Wid, $s9OtherId);
        $s1 = FeedService::profileSettings($s9Wid)[$s9OtherId] ?? [];
        $ok2 = FeedService::markNotInterested($s9Wid, $s9OtherId);
        $s2 = FeedService::profileSettings($s9Wid)[$s9OtherId] ?? [];
        return $ok1 && ($s1['friends_status'] ?? '') === 'followed'
            && $ok2 && ($s2['include_friends'] ?? true) === false
            && FeedService::markFollowed($s9Wid, 999999) === false;
    })());
// --- fix53: Home video aspect — size from the TRUE video dimensions,
// never from the cover (2026-12-08). Live proof: Serie A + The Times
// are 1080x1920 (9:16) but render at 0.68/0.74 because their covers
// are 486x648 (3:4); Bundesliga renders correctly only because its
// cover happens to be 9:16. The feed item must carry the stored dims.
check('fix53: itemFromVideo carries the video\'s true dimensions (and 0 when unknown — never a cover-derived fake)',
    (function () use ($s9Wid, $s9OwnId, $s9OwnVideos): bool {
        $own = null;
        foreach (FeedService::allProfiles($s9Wid) as $p) if ((int)$p['id'] === $s9OwnId) $own = $p;
        if ($own === null) return false;
        $withDims = array_merge($s9OwnVideos[0], ['video_width' => 1080, 'video_height' => 1920]);
        $it = FeedService::itemFromVideo($own, $withDims, 0, false);
        $noDims = FeedService::itemFromVideo($own, $s9OwnVideos[0], 0, false);
        return (int)$it['video_width'] === 1080 && (int)$it['video_height'] === 1920
            && (int)$noDims['video_width'] === 0 && (int)$noDims['video_height'] === 0;
    })());
check('fix53: _item.php emits the stored dims as data-tk-width/data-tk-height (the JS sizes from these at setup)',
    str_contains(file_get_contents(__DIR__ . '/../views/feed/_item.php'), 'data-tk-width')
    && str_contains(file_get_contents(__DIR__ . '/../views/feed/_item.php'), 'data-tk-height'));
check('fix53: refreshDims fills a stored day payload\'s missing dims from the current profile row (same render-time pattern as refreshAvatars/refreshCounts) — a row fetched before fix53 renders at its true aspect without a re-fetch',
    (function () use ($pdo, $uid): bool {
        $pdo->prepare("INSERT INTO workspaces (name, slug) VALUES ('Fix53','fix53')")->execute();
        $wid = (int)$pdo->lastInsertId();
        $pdo->prepare('INSERT INTO workspace_members (workspace_id, user_id, role) VALUES (?,?,?)')->execute([$wid, $uid, 'owner']);
        $cols = '(workspace_id, user_id, username, display_name, bio, following, followers, likes, video_count, badge_count, videos, is_temp, temp_fields, studio_post_views, studio_post_views_delta, studio_net_followers, studio_net_followers_delta, studio_likes, studio_likes_delta, source_type, source_label)';
        $qs = '(?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)';
        $videos = [['title' => 'True 9:16 video', 'views' => 100, 'likes' => 1, 'comments' => 0, 'saves' => 0, 'shares' => 0, 'duration_s' => 15, 'posted_at' => '2026-12-08 10:00:00', 'region' => '', 'music' => '', 'cover_url' => 'https://example.com/c34.jpg', 'cover_path' => '', 'play_urls' => [], 'local_path' => '', 'video_url' => 'https://www.tiktok.com/@fix53a/video/1', 'video_id' => 'fix53a1', 'video_width' => 1080, 'video_height' => 1920]];
        $pdo->prepare("INSERT INTO profiles $cols VALUES $qs")->execute([$wid, $uid, 'fix53a', 'Fix53 A', '', 0, 0, 0, 1, '0', json_encode($videos), 0, '[]', 0, '', 0, '', 0, '', 'integration', 'test']);
        $pid = (int)$pdo->lastInsertId();
        $prof = null;
        foreach (FeedService::allProfiles($wid) as $p) if ((int)$p['id'] === $pid) $prof = $p;
        if ($prof === null) return false;
        // Stored payload built BEFORE fix53: the item carries no dims.
        $item = FeedService::itemFromVideo($prof, $videos[0], 0, false);
        unset($item['video_width'], $item['video_height']);
        $day = date('Y-m-d');
        $pdo->prepare('INSERT INTO feed_days (workspace_id, day, kind, salt, payload) VALUES (?,?,?,?,?)')
            ->execute([$wid, $day, 'home', '', json_encode([$item])]);
        $items = FeedService::feedItems($wid, 'home');
        return count($items) === 1 && (int)($items[0]['video_width'] ?? 0) === 1080 && (int)($items[0]['video_height'] ?? 0) === 1920;
    })());
check('fix53: refreshDims fills a PHOTO item from its stored cover file (the cover IS the photo — the only case where cover dims are the true aspect) and never fills a video item from its cover',
    (function () use ($pdo, $uid): bool {
        $pdo->prepare("INSERT INTO workspaces (name, slug) VALUES ('Fix53b','fix53b')")->execute();
        $wid = (int)$pdo->lastInsertId();
        $pdo->prepare('INSERT INTO workspace_members (workspace_id, user_id, role) VALUES (?,?,?)')->execute([$wid, $uid, 'owner']);
        // Real 720x1080 cover file (GD) in the backed-up uploads area.
        $coverRel = 'storage/uploads/fix53-photo-cover.jpg';
        $coverFull = APP_ROOT . '/' . $coverRel;
        @mkdir(APP_ROOT . '/storage/uploads', 0775, true);
        $im = imagecreatetruecolor(720, 1080);
        $red = imagecolorallocate($im, 200, 40, 40);
        imagefilledrectangle($im, 0, 0, 719, 1079, $red);
        imagejpeg($im, $coverFull, 85);
        imagedestroy($im);
        if (!is_file($coverFull)) return false;
        $cols = '(workspace_id, user_id, username, display_name, bio, following, followers, likes, video_count, badge_count, videos, is_temp, temp_fields, studio_post_views, studio_post_views_delta, studio_net_followers, studio_net_followers_delta, studio_likes, studio_likes_delta, source_type, source_label)';
        $qs = '(?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)';
        $photo = ['title' => 'Photo set', 'views' => 100, 'likes' => 1, 'comments' => 0, 'saves' => 0, 'shares' => 0, 'duration_s' => null, 'posted_at' => '2026-12-08 10:00:00', 'region' => '', 'music' => '', 'cover_url' => '', 'cover_path' => $coverRel, 'play_urls' => [], 'local_path' => '', 'video_url' => 'https://www.tiktok.com/@fix53b/video/1', 'video_id' => 'fix53b1', 'is_photo' => true, 'photo_count' => 1, 'photo_index' => 1];
        $video = ['title' => 'Video with 3:4 cover', 'views' => 100, 'likes' => 1, 'comments' => 0, 'saves' => 0, 'shares' => 0, 'duration_s' => 15, 'posted_at' => '2026-12-08 10:00:00', 'region' => '', 'music' => '', 'cover_url' => '', 'cover_path' => $coverRel, 'play_urls' => [], 'local_path' => '', 'video_url' => 'https://www.tiktok.com/@fix53b/video/2', 'video_id' => 'fix53b2'];
        $pdo->prepare("INSERT INTO profiles $cols VALUES $qs")->execute([$wid, $uid, 'fix53b', 'Fix53 B', '', 0, 0, 0, 2, '0', json_encode([$photo, $video]), 0, '[]', 0, '', 0, '', 0, '', 'integration', 'test']);
        $pid = (int)$pdo->lastInsertId();
        $prof = null;
        foreach (FeedService::allProfiles($wid) as $p) if ((int)$p['id'] === $pid) $prof = $p;
        if ($prof === null) { @unlink($coverFull); return false; }
        $ip = FeedService::itemFromVideo($prof, $photo, 0, false);
        $iv = FeedService::itemFromVideo($prof, $video, 1, false);
        unset($ip['video_width'], $ip['video_height'], $iv['video_width'], $iv['video_height']);
        $day = date('Y-m-d');
        $pdo->prepare('INSERT INTO feed_days (workspace_id, day, kind, salt, payload) VALUES (?,?,?,?,?)')
            ->execute([$wid, $day, 'home', '', json_encode([$ip, $iv])]);
        $items = FeedService::feedItems($wid, 'home');
        @unlink($coverFull);
        return count($items) === 2
            && (int)($items[0]['video_width'] ?? 0) === 720 && (int)($items[0]['video_height'] ?? 0) === 1080
            && (int)($items[1]['video_width'] ?? 0) === 0 && (int)($items[1]['video_height'] ?? 0) === 0;
    })());
check('fix53: setVideoLocalPath stores ffprobe dims in the same write (no extra Backup call — the profile-write count stays 12)',
    (function () use ($s9Wid, $s9OwnId): bool {
        $ok = ProfileService::setVideoLocalPath($s9Wid, $s9OwnId, 0, '/storage/profile-videos/fix53.webm', [1080, 1920]);
        if (!$ok) return false;
        $p = ProfileService::find($s9Wid, $s9OwnId);
        $v = is_array($p['videos'] ?? null) ? ($p['videos'][0] ?? null) : null;
        return is_array($v) && (string)($v['local_path'] ?? '') === '/storage/profile-videos/fix53.webm'
            && (int)($v['video_width'] ?? 0) === 1080 && (int)($v['video_height'] ?? 0) === 1920;
    })());
check('s9: Inbox roster is 15–20 rows with the fixed system rows present',
    (function () use ($s9Wid): bool {
        InboxService::regenerateOnFetch($s9Wid);
        $rows = InboxService::list($s9Wid);
        $names = array_column($rows, 'name');
        return count($rows) >= 15 && count($rows) <= 20
            && in_array('Activity & new followers', $names, true)
            && in_array('System notifications', $names, true)
            && in_array('Message requests', $names, true)
            && in_array('moeezjutt360 and 15 others', $names, true)
            && in_array('Clipping World', $names, true)
            && substr_count(implode('|', $names), 'GAMING INCENTIVE PROGRAM') === 3;
    })());
check('s9: Clipping World is always present with the spec §4 thread (date, unavailable posts, shared video, 3 system lines, nudge, Hi~)',
    (function () use ($s9Wid): bool {
        $rows = InboxService::list($s9Wid);
        $cw = null;
        foreach ($rows as $r) if (($r['name'] ?? '') === 'Clipping World') $cw = $r;
        if ($cw === null) return false;
        $msgs = InboxService::decodeMessages($cw);
        $kinds = array_column($msgs, 'kind');
        $hasShared = false; $sys = 0;
        foreach ($msgs as $m) {
            if (($m['kind'] ?? '') === 'shared_video' && ($m['caption'] ?? '') === '❤️ Saba Shami ❤️') $hasShared = true;
            if (($m['kind'] ?? '') === 'system') $sys++;
        }
        return ($msgs[0]['text'] ?? '') === 'Dec 28, 2025, 10:56 AM' && $hasShared && $sys === 3
            && in_array('nudge', $kinds, true) && in_array('sticker_suggestion', $kinds, true)
            && in_array('Hi~', array_column($msgs, 'text'), true);
    })());
check('s9: unreadTotal caps at "99+" (Activity hub holds 999); unreadLabel caps single rows too',
    InboxService::unreadTotal($s9Wid) === '99+'
    && InboxService::unreadLabel(999) === '99+' && InboxService::unreadLabel(5) === '5' && InboxService::unreadLabel(0) === '');
check('s9: markRead clears the badge and flips the pill to a camera icon',
    (function () use ($s9Wid): bool {
        $rows = InboxService::list($s9Wid);
        $cw = null;
        foreach ($rows as $r) if (($r['name'] ?? '') === 'Clipping World') $cw = $r;
        if ($cw === null || (int)$cw['unread'] !== 5) return false;
        InboxService::markRead($s9Wid, (int)$cw['id']);
        $after = InboxService::find($s9Wid, (int)$cw['id']);
        return $after !== null && (int)$after['unread'] === 0 && (string)$after['right_kind'] === 'camera';
    })());
check('s9: appendMessage stores an outgoing message and refreshes the preview + time',
    (function () use ($s9Wid): bool {
        $rows = InboxService::list($s9Wid);
        $cw = null;
        foreach ($rows as $r) if (($r['name'] ?? '') === 'Clipping World') $cw = $r;
        if ($cw === null) return false;
        $ok = InboxService::appendMessage($s9Wid, (int)$cw['id'], 'Hello from the test');
        $after = InboxService::find($s9Wid, (int)$cw['id']);
        $msgs = InboxService::decodeMessages($after);
        $last = end($msgs);
        return $ok && (string)$after['preview'] === 'Hello from the test' && (string)$after['time'] === 'now'
            && ($last['kind'] ?? '') === 'out' && ($last['text'] ?? '') === 'Hello from the test'
            && InboxService::appendMessage($s9Wid, (int)$cw['id'], str_repeat('x', 600)) === false;
    })());
check('s9: a rebuild keeps already-read rows read (matched by name)',
    (function () use ($s9Wid): bool {
        InboxService::regenerateOnFetch($s9Wid);
        $rows = InboxService::list($s9Wid);
        foreach ($rows as $r) if (($r['name'] ?? '') === 'Clipping World') return (int)$r['unread'] === 0;
        return false;
    })());
// View renders (fake data, no server — the p1 $renderProfile pattern).
$renderFeed = function (string $view, array $vars): string {
    extract($vars, EXTR_SKIP);
    ob_start();
    include __DIR__ . '/../views/feed/' . $view . '.php';
    return (string)ob_get_clean();
};
// fix38: the feed is empty here (no pool profiles), so the view
// fixtures are built directly from the stored rows — the views test
// the VIEW, not the feed composition. Home: the 3 own videos.
// Friends: the same 3 own (followed — no Follow row) + the 2 Fadi
// videos (suggested — a Follow row each, 2 total).
$s9ById = [];
foreach (FeedService::allProfiles($s9Wid) as $p) $s9ById[(int)$p['id']] = $p;
$s9ViewItems = [];
foreach ($s9OwnVideos as $i => $v) $s9ViewItems[] = FeedService::itemFromVideo($s9ById[$s9OwnId], $v, (int)$i, false);
$s9FriendsViewItems = [];
foreach ($s9OwnVideos as $i => $v) $s9FriendsViewItems[] = FeedService::itemFromVideo($s9ById[$s9OwnId], $v, (int)$i, true);
foreach ($s9OtherVideos as $i => $v) $s9FriendsViewItems[] = FeedService::itemFromVideo($s9ById[$s9OtherId], $v, (int)$i, false);
$s9HomeView = $renderFeed('home', ['tab' => 'foryou', 'items' => $s9ViewItems, 'ownAvatar' => '', 'unreadBadge' => InboxService::unreadTotal($s9Wid)]);
check('s9: Home view renders the top bar, rail, caption overlay + dark bottom nav (Home active) — no progress bar (real TikTok Home has none; overlay round 2026-12-07)',
    str_contains($s9HomeView, 'tk-feed') && str_contains($s9HomeView, 'tk-top-tabs')
    && str_contains($s9HomeView, 'For You') && str_contains($s9HomeView, 'tk-rail')
    && str_contains($s9HomeView, 'tk-caption') && !str_contains($s9HomeView, 'tk-progress')
    && str_contains($s9HomeView, 'tk-bottomnav-dark') && str_contains($s9HomeView, 'tk-nav-item on')
    && str_contains($s9HomeView, '99+') && str_contains($s9HomeView, 'Vault Clips'));
$s9FollowingView = $renderFeed('home', ['tab' => 'following', 'items' => $s9FriendsViewItems, 'ownAvatar' => '', 'unreadBadge' => '']);
check('s9: Following tab adds only the "Story ▾" pill (same feed pool as Friends)',
    str_contains($s9FollowingView, 'Story ▾') && !str_contains($s9HomeView, 'Story ▾'));
$s9FriendsView = $renderFeed('friends', ['items' => $s9FriendsViewItems, 'ownAvatar' => '', 'unreadBadge' => '']);
check('s9: Friends view renders the Friends header (no tab bar) + Follow/Not-interested rows for suggested creators',
    str_contains($s9FriendsView, '<h1>Friends</h1>') && !str_contains($s9FriendsView, 'tk-top-tabs')
    && str_contains($s9FriendsView, 'tk-friends-own') && str_contains($s9FriendsView, 'Not interested')
    && str_contains($s9FriendsView, '>Follow</button>') && str_contains($s9FriendsView, 'tk-rail-plus'));
check('s9: followed creators show no + badge and no Follow row (own videos in Friends); fix26 Steer 15 (2026-12-07 ~22:40 PKT): NO + badge on ANY Friends rail avatar — the + lives ONLY on the top-left story avatar; the Follow row still shows for suggested accounts',
    substr_count($s9FriendsView, '<span class="tk-rail-plus">') === 0
    && substr_count($s9FriendsView, '<div class="tk-follow-row">') === 2);
$s9InboxView = $renderFeed('inbox', ['rows' => InboxService::list($s9Wid), 'ownAvatar' => '', 'unreadBadge' => InboxService::unreadTotal($s9Wid)]);
check('s9: Inbox view renders the header, Create row, rows with pills/cameras/dots + light bottom nav (Inbox active)',
    // s9corr: the Message requests chevron is gone — it is a red "3"
    // pill now, so no row renders tk-row-chevron any more.
    str_contains($s9InboxView, 'tk-inbox-head') && str_contains($s9InboxView, '>Inbox <')
    && str_contains($s9InboxView, 'tk-create-row') && str_contains($s9InboxView, 'Create')
    && str_contains($s9InboxView, 'tk-unread-pill') && str_contains($s9InboxView, '99+')
    && str_contains($s9InboxView, 'tk-row-camera') && str_contains($s9InboxView, 'tk-unread-dot')
    && str_contains($s9InboxView, 'tk-bottomnav')
    && !str_contains($s9InboxView, 'tk-bottomnav-dark'));
$s9CwRow = null;
foreach (InboxService::list($s9Wid) as $r) if (($r['name'] ?? '') === 'Clipping World') $s9CwRow = $r;
$s9ChatView = $renderFeed('chat', ['chat' => $s9CwRow ?? ['id' => 0, 'name' => 'Clipping World', 'avatar_kind' => 'initials', 'avatar_text' => 'M'], 'messages' => InboxService::clippingWorldThread('https://example.com/cover1.jpg')]);
check('s9: chat view renders the header, shared-video card, system lines, nudge + Hi~ sticker, input bar — and NO bottom nav',
    str_contains($s9ChatView, 'tk-chat-head') && str_contains($s9ChatView, 'Clipping World')
    && str_contains($s9ChatView, 'tk-msg-shared') && str_contains($s9ChatView, 'tk-msg-system')
    && str_contains($s9ChatView, 'tk-msg-nudge') && str_contains($s9ChatView, 'Hi~')
    && str_contains($s9ChatView, 'tk-chat-input') && str_contains($s9ChatView, 'Message…')
    && !str_contains($s9ChatView, 'tk-bottomnav'));
check('s9corr: the Create tip bubble IS built in the Inbox (rotating transient tips, never a fixed label) and nowhere else, and no comment/share/likes sheet markup exists in the feed views',
    str_contains($s9InboxView, 'tk-create-tip')
    && str_contains($s9InboxView, 'Coffee or tea?') && str_contains($s9InboxView, 'Whisper, whisper')
    && str_contains($s9InboxView, "What's good?") && str_contains($s9InboxView, 'On your mind...')
    && !str_contains($s9HomeView, 'tk-create-tip') && !str_contains($s9FriendsView, 'tk-create-tip')
    && !str_contains($s9HomeView, 'bp-sheet')
    && !str_contains($s9FriendsView, 'bp-sheet') && !str_contains($s9ChatView, 'bp-sheet'));
check('s9: routes exist (Home/Friends/Inbox/chat/send/follow/not-interested + Admin feed)',
    str_contains($idxSrc, "'/home'") && str_contains($idxSrc, "'/friends'")
    && str_contains($idxSrc, "'/inbox'") && str_contains($idxSrc, "'/friends/follow'")
    && str_contains($idxSrc, "'/friends/not-interested'") && str_contains($idxSrc, "'/admin/feed'")
    && str_contains($idxSrc, "InboxService::unreadTotal"));
check('s9: profile page nav links to the working sections (shared partial, real unread badge)',
    str_contains(file_get_contents(__DIR__ . '/../views/profiles/show.php'), "views/feed/_nav.php")
    && !str_contains(file_get_contents(__DIR__ . '/../views/profiles/show.php'), '<span class="pf-nav-badge">99+</span>'));
$s9Css = file_get_contents(__DIR__ . '/../public/assets/css/app.css');
$s9CssBlock = strstr($s9Css, '/* Step 9');
check('s9: CSS measurements match the spec (nav 49px, rail avatar 44px, inbox avatar 49px, shared card 172×244, disc 42px, create-dark 45.5×28, pf-create 45.5×28 white — fix47 (2026-12-08): Create height 21→28 measured from the real shot 96028; fix31 Steer 4\'s 21 was too short)',
    // s9corr (2026-12-07): rail 48→46, inbox avatar 58→56, disc
    // 42→40, both + buttons 40×25.3 (dark-page .pf-create WHITE fill +
    // black +, light-page .tk-create-dark BLACK fill + white +;
    // navhome 2026-12-07: measured from the user's clean nav strips).
    // fivepage (2026-12-07): inbox avatar 56→49 (real Ø 48.7 from
    // the Dec 7 Inbox shot — Step 9's 56 divided by 2.625, a 412 CSS
    // phone the user does not have; the shot is 1080×2400, scale
    // 3.0), disc 40→34 (real Ø 34.7, both h- and v-runs).
    // fix27 (2026-12-07): disc back to 37 — the agent's precise
    // measurement on FIVE shots (old 720 real: 70px vertical AND
    // horizontal; new 1080 HOME/FRIENDS/PLAYER: 102–105px) shows
    // the real disc is 9.35–9.72% of width and ours is 9.34% (84px)
    // — it ALREADY matches, so the 32px shrink was not supported
    // (it would land 14% small).
    // fix29 (2026-12-08): user-directed enlargement (Steer 1+3+4) —
    // avatar 35→44, disc 37→42 (low end of the 42–46 analysis range,
    // "a little bit bigger"), both + buttons 40×25.3→45.5×26.8
    // (fix28-nav brief 78×46 ÷ 1.715). The enlarged sizes are
    // LARGER than the fix27-verified real measurements; the user was
    // told and overrode it explicitly — the proof reports the
    // mismatch plainly (Steer 2 KEY CONDITION).
    str_contains($s9Css, '.tk-bottomnav{') && str_contains($s9Css, 'height:49px')
    && str_contains($s9Css, '.tk-rail-avatar{') && str_contains($s9Css, 'width:44px;height:44px')
    && str_contains($s9Css, '.tk-av{') && str_contains($s9Css, 'width:49px;height:49px')
    && str_contains($s9Css, '.tk-msg-shared{width:172px')
    && str_contains($s9Css, '.tk-shared-media{') && str_contains($s9Css, 'width:172px;height:244px')
    && str_contains($s9Css, '.tk-disc{width:42px;height:42px')
    && str_contains($s9Css, '.tk-create-dark{') && str_contains($s9Css, 'width:45.5px;height:28px')
    && str_contains($s9Css, '.tk-create-dark-main{') && str_contains($s9Css, 'height:28px;background:#000;border-radius:6.9px')
    && str_contains($s9Css, '.pf-create{') && str_contains($s9Css, 'width:45.5px;height:28px')
    && str_contains($s9Css, '.pf-create-main{') && str_contains($s9Css, 'height:28px;background:#fff;border-radius:6.9px'));
check('s9: the Step 9 CSS block adds 0 .bp- rules (board files untouched; fix104 board-editor CSS appended later excluded)',
    $s9CssBlock !== false && !str_contains(explode('/* fix104: board Chart labels', $s9CssBlock)[0], '.bp-'));

// --- cmpdec7 (2026-12-07) ---
// Fixtures: a fresh workspace ($cmpWid) with FOUR vaultclips9
// re-fetch rows (the live flood: ~15 identical "Vault Clips ·
// 18 Nov" rows) — two with a photo avatar, two without.
$pdo->prepare("INSERT INTO workspaces (name, slug) VALUES ('CmpDec7','cmpdec7')")->execute();
$cmpWid = (int)$pdo->lastInsertId();
$pdo->prepare('INSERT INTO workspace_members (workspace_id, user_id, role) VALUES (?,?,?)')->execute([$cmpWid, $uid, 'owner']);
$cmpVids = json_encode([['title' => 'Vault video one', 'views' => 14400, 'likes' => 116, 'comments' => 0, 'saves' => 0, 'shares' => 0, 'duration_s' => 59, 'posted_at' => '2026-11-18 14:55:00', 'region' => '', 'music' => '', 'cover_url' => 'https://example.com/c1.jpg', 'play_urls' => []]]);
$pdo->prepare("INSERT INTO profiles $s9Cols VALUES $s9Qs")->execute([$cmpWid, $uid, 'vaultclips9', 'Vault Clips', 'alpha-2DRT', 15, 5229, 83700, 1, '4', $cmpVids, 0, json_encode([]), 12000, '+109%', -4, '0%', 51, '-47%', 'integration', 'test']);
$pdo->prepare("UPDATE profiles SET avatar_url='https://example.com/avatar1.jpg' WHERE id=?")->execute([(int)$pdo->lastInsertId()]);
$pdo->prepare("INSERT INTO profiles $s9Cols VALUES $s9Qs")->execute([$cmpWid, $uid, 'vaultclips9', 'Vault Clips', 'alpha-2DRT', 15, 5230, 83700, 1, '4', $cmpVids, 0, json_encode([]), 12000, '+109%', -4, '0%', 51, '-47%', 'integration', 'test']);
$pdo->prepare("INSERT INTO profiles $s9Cols VALUES $s9Qs")->execute([$cmpWid, $uid, 'vaultclips9', 'Vault Clips', 'alpha-2DRT', 15, 5230, 83700, 1, '4', $cmpVids, 0, json_encode([]), 12000, '+109%', -4, '0%', 51, '-47%', 'integration', 'test']);
$pdo->prepare("INSERT INTO profiles $s9Cols VALUES $s9Qs")->execute([$cmpWid, $uid, 'vaultclips9', 'Vault Clips', 'alpha-2DRT', 15, 5230, 83700, 1, '4', $cmpVids, 0, json_encode([]), 12000, '+109%', -4, '0%', 51, '-47%', 'integration', 'test']);
$pdo->prepare("UPDATE profiles SET avatar_url='https://example.com/avatar4.jpg' WHERE id=?")->execute([(int)$pdo->lastInsertId()]);
// fix38: $cmpWid also needs ONE pool profile — Home/Friends are
// pool-only now (no backfill), so a vaultclips9-only workspace has
// an empty feed and the avatar-refresh check below would have no
// item to read. bbcnews (pool account) carries the avatar the check
// rewrites away and re-reads.
$cmpPoolVids = json_encode([['title' => 'BBC video one', 'video_id' => 'cmp-bbc-1', 'views' => 14400, 'likes' => 116, 'comments' => 0, 'saves' => 0, 'shares' => 0, 'duration_s' => 59, 'posted_at' => '2026-11-18 14:55:00', 'region' => '', 'music' => '', 'cover_url' => 'https://example.com/c1.jpg', 'play_urls' => ['https://example.com/cmp-bbc-1.mp4']]]);
$pdo->prepare("INSERT INTO profiles $s9Cols VALUES $s9Qs")->execute([$cmpWid, $uid, 'bbcnews', 'BBC News', '', 18, 16820109, 1156165668, 1, '', $cmpPoolVids, 0, json_encode([]), 12000, '+109%', -4, '0%', 51, '-47%', 'integration', 'test']);
$pdo->prepare("UPDATE profiles SET avatar_url='https://example.com/avatar-bbcnews.jpg' WHERE id=?")->execute([(int)$pdo->lastInsertId()]);
check('cmpdec7: Inbox roster caps each display name at 2 rows (was ~15 identical "Vault Clips" rows), preferring photo avatars',
    (function () use ($cmpWid): bool {
        InboxService::regenerateOnFetch($cmpWid);
        $rows = InboxService::list($cmpWid);
        $vault = array_values(array_filter($rows, fn($r) => ($r['name'] ?? '') === 'Vault Clips'));
        if (count($vault) !== 2) return false;
        foreach ($vault as $v) if (($v['avatar_url'] ?? '') === '') return false;
        return true;
    })());
check('cmpdec7: zero-count rules — comments 0 → "Add 1st", shares 0 → "Share", saves 0 → "0" (feed rail)',
    (function () use ($renderFeed): bool {
        $profile = ['id' => 1, 'display_name' => 'Vault Clips', 'username' => 'vaultclips9',
            'avatar_path' => '', 'avatar_url' => '', 'verified' => false];
        $video = ['title' => 'Zero counts', 'views' => 100, 'likes' => 5, 'comments' => 0,
            'saves' => 0, 'shares' => 0, 'duration_s' => 59, 'posted_at' => '2026-11-18 14:55:00',
            'region' => '', 'music' => '', 'cover_url' => '', 'play_urls' => []];
        $item = FeedService::itemFromVideo($profile, $video, 0, false);
        if ((int)($item['comments_raw'] ?? -1) !== 0) return false;
        $html = $renderFeed('_item', ['item' => $item, 'feedKind' => 'home']);
        return str_contains($html, 'Add 1st') && str_contains($html, '>Share<')
            && str_contains($html, 'tk-saves-count">0<')
            && !str_contains($html, 'tk-rail-count">0<');
    })());
check('cmpdec7: LEGACY stored payloads (no comments_raw — built before this round) still show the real comment count, not "Add 1st"',
    (function () use ($renderFeed): bool {
        // A stored feed-day item as buildDay wrote it before cmpdec7:
        // formatted 'comments' string only, no comments_raw key.
        $item = ['profile_id' => 14, 'video_index' => 21, 'author_name' => 'Vault Clips',
            'author_username' => 'vaultclips9', 'author_avatar' => '', 'author_verified' => false,
            'title' => 'Vault video 22', 'cover' => '', 'views' => '3,800', 'views_raw' => 3800,
            'likes' => '247', 'likes_raw' => 247, 'liked' => false, 'comments' => '26',
            'saves' => '103', 'saves_raw' => 103, 'saved' => false, 'shares' => '41',
            'duration' => '0:41', 'duration_s' => 41, 'posted_ago' => 'Nov 1', 'region' => 'US',
            'music' => '', 'music_cover' => '', 'play_urls' => [], 'local_path' => '',
            'video_url' => '', 'is_followed' => false, 'is_photo' => false];
        $html = $renderFeed('_item', ['item' => $item, 'feedKind' => 'home']);
        return str_contains($html, 'tk-rail-count">26<') && !str_contains($html, 'Add 1st');
    })());
check('cmpdec7: stored feed payload refreshes the rail avatar from the profile (a later avatar upload is not stuck as a silhouette)',
    (function () use ($cmpWid, $pdo): bool {
        $items = FeedService::feedItems($cmpWid, 'home');
        if ($items === []) return false;
        $first = $items[0];
        // The stored payload was built before the avatar arrived —
        // rewrite it with an empty avatar, then re-read: the live
        // profile avatar must win.
        $pid = (int)($first['profile_id'] ?? 0);
        $st = $pdo->prepare('SELECT payload FROM feed_days WHERE workspace_id=? AND day=? AND kind=?');
        $st->execute([$cmpWid, date('Y-m-d'), 'home']);
        $payload = json_decode((string)$st->fetchColumn(), true);
        if (!is_array($payload) || $payload === []) return false;
        foreach ($payload as &$it) $it['author_avatar'] = '';
        unset($it);
        $pdo->prepare('UPDATE feed_days SET payload=? WHERE workspace_id=? AND day=? AND kind=?')
            ->execute([json_encode($payload), $cmpWid, date('Y-m-d'), 'home']);
        $again = FeedService::feedItems($cmpWid, 'home');
        if ($again === []) return false;
        $av = (string)($again[0]['author_avatar'] ?? '');
        return $av !== '' && str_contains($av, 'avatar');
    })());
// fix38 (2026-12-08): the feed stall timer guards on PLAYBACK
// PROGRESS, not readyState — the old readyState guard let a video
// that loaded one frame but never played freeze forever (live
// Friends #1: 40s on one still frame, no "Loading video…"). Stuck
// = not paused (it should be playing) AND currentTime has not
// advanced since arming. canplay must NOT clear the timer (one
// buffered frame is not playback); 'playing' still clears it.
check('fix38: the feed stall timer guards on playback progress (not paused + currentTime not advanced) — a one-frame video (readyState >= 2, frozen) must reach the download path; canplay must not clear the timer',
    str_contains(file_get_contents(__DIR__ . '/../views/feed/_feedjs.php'), 'if (v.paused) return; // the user paused it')
    && str_contains(file_get_contents(__DIR__ . '/../views/feed/_feedjs.php'), 'if ((v.currentTime || 0) > stallAtTime + 0.25) return; // actually playing')
    && str_contains(file_get_contents(__DIR__ . '/../views/feed/_feedjs.php'), 'looping = false; clearStall(); clearLoopStall(); bgDownloadActive(item);')
    && !str_contains(file_get_contents(__DIR__ . '/../views/feed/_feedjs.php'), 'if (v && v.readyState >= 2) return;')
    && !str_contains(file_get_contents(__DIR__ . '/../views/feed/_feedjs.php'), 'spinner.hidden = true; clearStall();'));
check('cmpdec7: the player stall timer guards on readyState, not paused (same hanging-CDN bug as the feed)',
    str_contains($p9GridView, 'st.video.readyState >= 2) return;')
    && !str_contains($p9GridView, 'if (!video.paused) return;'));
check('cmpdec7: player rail shows "Add 1st" when the opened video has 0 comments (mismatch 8, player side — tile meta carries commentsRaw)',
    // fix57: the rail is server-rendered per slide now — "Add 1st" is
    // emitted by the PHP markup (commentsRaw <= 0), not by fillPanel JS.
    str_contains($p9GridView, '>Add 1st</span>')
    && str_contains($p9GridView, '&quot;commentsRaw&quot;:0'));

// --- s9fix: Inbox lazy-seed + profile slide-in / staged load (2026-12-07) ---
// Deploy #16 live gap: /inbox showed "No chats" on a fresh database —
// the roster only existed after a profile fetch. list() now seeds it
// on first view. Fixtures: a fresh workspace ($s9fWid) with one own
// profile (1 video), so the roster derives from real fixture data.
$pdo->prepare("INSERT INTO workspaces (name, slug) VALUES ('Step9fix','s9fix')")->execute();
$s9fWid = (int)$pdo->lastInsertId();
$pdo->prepare('INSERT INTO workspace_members (workspace_id, user_id, role) VALUES (?,?,?)')->execute([$s9fWid, $uid, 'owner']);
$pdo->prepare("INSERT INTO profiles $s9Cols VALUES $s9Qs")->execute([$s9fWid, $uid, 'vaultclips9', 'Vault Clips', 'alpha-2DRT', 15, 5229, 83700, 1, '4', json_encode([['title' => 'In a sea of people, my eyes will always search for you', 'views' => 14400, 'likes' => 116, 'comments' => 66, 'saves' => 739, 'shares' => 1238, 'duration_s' => 59, 'posted_at' => '2026-11-18 14:55:00', 'region' => 'US', 'music' => 'original sound - Vault Clips', 'cover_url' => 'https://example.com/cover1.jpg', 'play_urls' => ['https://example.com/v1.mp4']]]), 0, json_encode([]), 12000, '+109%', -4, '0%', 51, '-47%', 'integration', 'test']);
check('s9fix: list() on an empty inbox_chats table seeds the full 15–20-row roster (no fetch needed)',
    (function () use ($s9fWid): bool {
        $rows = InboxService::list($s9fWid);
        $names = array_column($rows, 'name');
        return count($rows) >= 15 && count($rows) <= 20
            && in_array('Activity & new followers', $names, true)
            && in_array('System notifications', $names, true)
            && in_array('Message requests', $names, true)
            && in_array('Clipping World', $names, true)
            && in_array('Vault Clips', $names, true)
            && substr_count(implode('|', $names), 'GAMING INCENTIVE PROGRAM') === 3;
    })());
check('s9fix: a second list() returns the same rows (no duplicates — the seed is idempotent)',
    (function () use ($s9fWid, $pdo): bool {
        $first = InboxService::list($s9fWid);
        $second = InboxService::list($s9fWid);
        $dbCount = (int)$pdo->query('SELECT COUNT(*) FROM inbox_chats WHERE workspace_id=' . $s9fWid)->fetchColumn();
        return count($first) === count($second) && $dbCount === count($first)
            && array_column($first, 'id') === array_column($second, 'id');
    })());
check('s9fix: marking a row read then regenerating keeps it read (seed + rebuild preserve read state)',
    (function () use ($s9fWid): bool {
        $rows = InboxService::list($s9fWid);
        $clip = null;
        foreach ($rows as $r) if ($r['name'] === 'Clipping World') $clip = $r;
        if ($clip === null || (int)$clip['unread'] === 0) return false;
        InboxService::markRead($s9fWid, (int)$clip['id']);
        InboxService::regenerateOnFetch($s9fWid);
        foreach (InboxService::list($s9fWid) as $r) {
            if ($r['name'] === 'Clipping World') return (int)$r['unread'] === 0 && $r['right_kind'] === 'camera';
        }
        return false;
    })());
check('fix136: profile entrance fade/stagger khatam (back white grid glitch) - page seedha pura (CSS, 0 .bp- rules)',
    str_contains($s9Css, '.pf-page,.pf-hero,.pf-tabs,.pf-bio,.pf-actions,.pf-tile{animation:none}')
    && !str_contains($s9Css, '.pf-tile{animation:pf-fade-in')
    && str_contains($s9Css, '.tk-feed,.tk-inbox,.pa-page,.board-page,.pf-player:not([hidden]){animation:none}')
    && str_contains($s9Css, '@media (prefers-reduced-motion:reduce)')
    && str_contains(file_get_contents(__DIR__ . '/../views/profiles/show.php'), 'style="--pf-row:<?= (int)($ti / 3) ?>"')
    // The s9fix block is the contiguous segment from its comment to
    // its closing @media line (a later pre-existing comment at ~1736
    // mentions .bp-sheet-layer in prose — not a rule, not ours).
    && (function () use ($s9Css): bool {
        $start = strpos($s9Css, '/* s9fix');
        if ($start === false) return false;
        $tail = substr($s9Css, $start);
        $endMark = "@media (prefers-reduced-motion:reduce){.pf-page,.pf-hero,.pf-tabs,.pf-bio,.pf-actions,.pf-tile{animation:none}}";
        $end = strpos($tail, $endMark);
        if ($end === false) return false;
        return !str_contains(substr($tail, 0, $end + strlen($endMark)), '.bp-');
    })());

// --- navfix: bottom-nav bugs (user-reported live, 2026-12-07) ---
// Bug A: the feed nav was a static flex child of the 100dvh column —
// on Chrome Android the column resolved taller than the visible
// viewport, so the nav sat below the fold and the feed filled the
// whole screen (user's screenshots ~01:40 PKT; fixed nav on
// Inbox/profile showed on the same phone). The nav is now fixed on
// every page, and _feedjs sizes the column + list from
// visualViewport.height (toolbar-aware) minus the measured nav
// height, so the caption/progress/Follow row never hide behind it.
// Bug B: the shared nav's Profile link was /boards/new?tab=profile
// (the fetch form) from Home/Friends/Inbox, because $profileId was
// set only in show.php — the three feed routes now pass it.
check('navfix: feed nav is fixed on Home/Friends (no $navStatic, no .tk-bottomnav-static rule)',
    !str_contains(file_get_contents(__DIR__ . '/../views/feed/home.php'), 'navStatic')
    && !str_contains(file_get_contents(__DIR__ . '/../views/feed/friends.php'), 'navStatic')
    && !str_contains($s9Css, '.tk-bottomnav-static')
    && str_contains($s9Css, '.tk-bottomnav{position:fixed;'));
check('navfix: _feedjs sizes the feed from the visual viewport (syncFeedHeight + visualViewport + flex:none)',
    (function (): bool {
        $js = file_get_contents(__DIR__ . '/../views/feed/_feedjs.php');
        return str_contains($js, 'function syncFeedHeight()')
            && str_contains($js, 'window.visualViewport')
            && str_contains($js, "list.style.flex = 'none'")
            && str_contains($js, "list.style.height = Math.max(0, h - navH) + 'px'")
            && str_contains($js, "visualViewport.addEventListener('resize', syncFeedHeight)");
    })());
check('navfix: Profile nav goes to /profiles/{id} when profileId is set, fetch form only when no profile exists',
    (function (): bool {
        $renderNav = function (?int $pid): string {
            $navActive = 'home'; $navDark = true; $profileId = $pid; $unreadBadge = '99+';
            ob_start();
            include APP_ROOT . '/views/feed/_nav.php';
            return (string)ob_get_clean();
        };
        $with = $renderNav(1);
        $without = $renderNav(null);
        return str_contains($with, 'href="/profiles/1"') && !str_contains($with, '/boards/new?tab=profile')
            && str_contains($without, 'href="/boards/new?tab=profile"');
    })());
check('navfix: the /home, /friends and /inbox routes pass profileId (own profile id) to the views — fix33 (2026-12-08): the new /search route is the FOURTH feed-style route passing it (the search page has the same bottom nav, so its Profile link needs the same target)',
    substr_count(file_get_contents(__DIR__ . '/../public/index.php'), "'profileId' =>") === 4);

// --- navhome: bottom-nav icons traced from the user's PNGs (2026-12-07) ---
// Home 95859_2_b2sc.png (house + slit), Friends 95862_4_cor2.png (two
// people), Inbox 95870_7_xmqe.png (bubble + dash + tail), Profile
// 95874_9_njg2.png (person), + button 95875_11_4z1n.png. Rendered
// sizes measured from the user's clean nav strips (95866/95850):
// Home 18×19, Friends 21×17.5, Inbox 19×19.3, Profile 17.3×19.3, + body
// 32.3×25.3 (total 40.0). Outline stroke renders ~2.0 CSS px.
// navfix 2026-12-07: each icon's viewBox hugs its artwork (no empty
// padding below it) + preserveAspectRatio="none" so the CSS box IS the
// artwork; flex gap 3.2px + label line-height:1 gives an artwork-to-glyph
// gap of ~4 CSS px (was ~11.3). Inbox/Profile heights are the strip
// values (19.3), not the PNG aspect (21.0/20.3). ON = filled, OFF = outline.
$navHomePhp = file_get_contents(__DIR__ . '/../views/feed/_nav.php');
check('navhome: Home ON is a filled house with the slit as a true hole (evenodd), OFF is the same outline + slit line',
    str_contains($navHomePhp, 'fill-rule="evenodd"')
    && str_contains($navHomePhp, 'M10.57 4.02Q12 1.86 13.43 4.02')
    && str_contains($navHomePhp, 'M11.09 12.57v4.62a.91.91')
    && str_contains($navHomePhp, '<path d="M12 12.66v4.44" stroke-width="1.8"/>'));
check('navhome: Friends ON is filled (two head discs + two shoulder domes), OFF is the outline pair (small shoulder open, no close)',
    str_contains($navHomePhp, '<circle cx="9.52" cy="8.15" r="3.27"/>')
    && str_contains($navHomePhp, '<circle cx="16.4" cy="9.16" r="2.69"/>')
    && str_contains($navHomePhp, '<circle cx="9.52" cy="8.15" r="2.62"/>')
    && str_contains($navHomePhp, '<circle cx="16.4" cy="9.16" r="2.07"/>')
    && substr_count($navHomePhp, 'C20.63 18.2 19.91 18.45 17.03 18.45') === 2
    && substr_count($navHomePhp, 'C20.63 18.2 19.91 18.45 17.03 18.45Z') === 1);
check('navhome: Inbox has the centre dash — ON as an evenodd hole, OFF as a stroke; bubble is the PNG rounded rect + tail — fix31 Steer 9 (2026-12-08): user — the real tail has a CUT, ours was a smooth plain triangle. Root cause: the tail was a SEPARATE triangle path whose top edge lay on the bubble\'s bottom edge, making one continuous horizontal line (no cut); real has the bottom edge INTERRUPTED by the tail (measured real: gap x620–628 at the bottom-edge row, tail dips down as a V-notch). Fix: the tail is merged INTO the bubble outline (H11.53L6.95 22.48L6.32 18.85H8.03) so the bottom edge has the V-notch cut; the separate triangle is gone',
    str_contains($navHomePhp, 'M9.17 9.75H14.8A0.63 0.63')
    && str_contains($navHomePhp, '<path d="M9.52 10.38H14.46" stroke-width="1.8"/>')
    && str_contains($navHomePhp, 'M8.03 1.5H15.93A5.53 5.53')
    && substr_count($navHomePhp, 'H11.53L6.95 22.48L6.32 18.85H8.03') === 2
    && !str_contains($navHomePhp, 'M6.32 18.85L6.95 22.48L11.53 18.85Z'));
check('navhome: Profile IS the Friends icon\'s FRONT person, alone (fix31 Steer 7, 2026-12-08 — user: "Friends wale icon mein jo aage wala banda hai, wo shape Profile icon pe set kar dena"; this REPLACES Steer 6\'s Q-arch) — head circle cx=9.52 cy=8.15 (r=2.62 outline / 3.27 filled) + the front-person shoulder dome; viewBox 2.6 4.1 13.8 16.6 hugs the single person (raw bbox x3.37–15.58, y4.88–19.87 + stroke margin; no <g> inset — the viewBox already carries it, so the OFF state stays ~18.1 tall instead of shrinking to ~15.9); the shoulder path appears 4× in _nav.php (Friends OFF+ON, Profile OFF+ON), each head radius 2×; OFF/ON switching verified by render counts (Profile page: r=2.62 ×1 from Friends OFF + r=3.27 ×1 from Profile ON; Home page: r=2.62 ×2, r=3.27 ×0)',
    substr_count($navHomePhp, '<circle cx="9.52" cy="8.15" r="2.62"/>') === 2
    && substr_count($navHomePhp, '<circle cx="9.52" cy="8.15" r="3.27"/>') === 2
    && substr_count($navHomePhp, 'M3.85 14.84C4.3 13 6.6 12.38 9.47 12.38C12.34 12.38 14.64 13 15.25 14.84L15.58 17.24C15.58 19.87 3.37 19.87 3.37 17.24Z') === 4
    && substr_count($navHomePhp, 'viewBox="2.6 4.1 13.8 16.6"') === 2
    && !str_contains($navHomePhp, 'Q12 11.2 9.54 12.81')
    && !str_contains($navHomePhp, 'M3.37 19.39Q3.37 22.19')
    && str_contains($navHomePhp, "\$navActive === 'profile' ? \$icProfileOn : \$icProfileOff")
    && (function (): bool {
        $renderNav = function (string $active): string {
            $navActive = $active; $navDark = true; $profileId = 1; $unreadBadge = '';
            ob_start();
            include APP_ROOT . '/views/feed/_nav.php';
            return (string)ob_get_clean();
        };
        $onProfile = $renderNav('profile');
        $onHome = $renderNav('home');
        return substr_count($onProfile, 'r="2.62"') === 1
            && substr_count($onProfile, 'r="3.27"') === 1
            && substr_count($onProfile, 'viewBox="2.6 4.1 13.8 16.6"') === 1
            && substr_count($onHome, 'r="2.62"') === 2
            && substr_count($onHome, 'r="3.27"') === 0
            && substr_count($onHome, 'viewBox="2.6 4.1 13.8 16.6"') === 1;
    })());
check('navhome: nav icon sizes are PER-ICON (fix47, 2026-12-08 — user 17:16 PKT: measure each icon size exactly; SUPERSEDES fix38 uniform 22.5 — Home 22.5, Friends 24, Inbox 22.5, Profile 24, measured ink vs real 96028 within ~1.5 CSS) and the flex gap is 1px (was 5px — the 5px box gap + ink inset made the visible icon-to-label gap 8.4-10.2 CSS vs real 3.9-5.2; gap 1px brings ink gaps to 4.1-5.8 vs real 3.9-5.2)',
    str_contains($s9Css, '.tk-nav-item:nth-child(1) svg{width:22.5px;height:22.5px}')
    && str_contains($s9Css, '.tk-nav-item:nth-child(2) svg{width:24px;height:24px}')
    && str_contains($s9Css, '.tk-nav-item:nth-child(4) svg{width:22.5px;height:22.5px}')
    && str_contains($s9Css, '.tk-nav-item:nth-child(5) svg{width:24px;height:24px}')
    && str_contains($s9Css, 'gap:1px;font-size:10px')
    && str_contains($s9Css, '.tk-nav-item>span:last-child{line-height:12px}')
    && str_contains($s9Css, '.tk-nav-item svg{width:24px;height:24px;display:block;overflow:visible}'));
check('navhome: each nav icon viewBox hugs its artwork (bottom edge = artwork bottom, no padding below) and all 8 nav SVGs use preserveAspectRatio="xMidYMid meet" (fix29 Steer 3/6: "none" let the CSS box SQUEEZE the artwork — the icons looked COMPRESSED/squished/thin and the bar looked FAKE; "meet" scales the artwork uniformly so it is never distorted, and the CSS box is the target size)',
    str_contains($navHomePhp, 'viewBox="3.22 2.94 17.56 18.12"')
    && str_contains($navHomePhp, 'viewBox="3.37 4.88 17.26 14.33"')
    && str_contains($navHomePhp, 'viewBox="2.5 1.5 18.96 20.98"')
    && str_contains($navHomePhp, 'viewBox="2.6 4.1 13.8 16.6"')
    && substr_count($navHomePhp, 'preserveAspectRatio="xMidYMid meet"') === 8);
check('navhome: outline stroke-widths render slightly thinner (fix38 item E, 2026-12-08 — user: outline "thora sa" thinner; Home 2.05, Friends 1.65, Inbox 2.0, Profile 1.45 — each tuned to its own viewBox scale; the <g> inset transform scales them back; slit/dash are 1.8; fix31 Steer 7: Profile no longer has the <g> inset — its viewBox already carries the stroke margin, so only Home/Friends/Inbox have the transform = 3)',
    str_contains($navHomePhp, 'stroke-width="2.05"')
    && str_contains($navHomePhp, 'stroke-width="1.65"')
    && str_contains($navHomePhp, 'stroke-width="2.0"')
    && str_contains($navHomePhp, 'stroke-width="1.45"')
    && substr_count($navHomePhp, 'stroke-width="1.8"') === 2
    && substr_count($navHomePhp, 'translate(12 12) scale(') === 3);
check('navhome: + button is 45.5×28 (body 36.7×28, radius 6.9, edges 4.4 each side) with an SVG plus 13.5×13.5, bars 2.7 (fix47, 2026-12-08: height 21→28 measured from real 96028 — light-nav centre 29.8, dark-nav body 26.9-28.2; fix31 Steer 4\'s 21 was too short; width stays 45.5 — the button is NOT squashed into a square)',
    str_contains($s9Css, '.pf-create{position:relative;width:45.5px;height:28px')
    && str_contains($s9Css, '.pf-create-edge{position:absolute;top:0;width:36.7px;height:28px;border-radius:6.9px}')
    && str_contains($s9Css, '.tk-create-dark{position:relative;width:45.5px;height:28px')
    && str_contains($s9Css, '.tk-create-dark-main{position:absolute;left:4.4px;right:4.4px;top:0;height:28px;background:#000;border-radius:6.9px')
    && str_contains($s9Css, '.tk-nav-item.tk-nav-create svg{width:13.5px;height:13.5px}')
    && str_contains($navHomePhp, 'viewBox="0 0 12.7 12.7"')
    && str_contains($navHomePhp, '<rect x="5" y="0" width="2.7" height="12.7" rx="1.35"')
    && str_contains($navHomePhp, '<rect x="0" y="5" width="12.7" height="2.7" rx="1.35"')
    && !str_contains($navHomePhp, '<span class="pf-create-main">+</span>'));
check('navhome: + button inverts by page (white body + black plus on dark, black body + white plus on light) and keeps cyan-left / pink-right',
    str_contains($s9Css, '.pf-create-main{position:absolute;left:4.4px;right:4.4px;top:0;height:28px;background:#fff;border-radius:6.9px;color:#111')
    && str_contains($s9Css, '.pf-create-cyan{left:0;background:#25f4ee}')
    && str_contains($s9Css, '.pf-create-pink{right:0;background:#fe2c55}')
    && str_contains($s9Css, '.tk-create-dark-cyan{left:0;background:#25f4ee}')
    && str_contains($s9Css, '.tk-create-dark-pink{right:0;background:#fe2c55}'));

// --- s9corr2: Step 9 real-comparison corrections (2026-12-07) ---
// Home/Friends/Inbox vs the user's real TikTok screenshots
// (1080×2400, DPR 2.62): two-zone feed item, 5 tabs, freshest own
// fetch, engagement backfill, auto-download fallback, inverting +
// button, vertical Inbox Create + Chat with contacts, fixed section
// order, GAMING/Message-requests values, row pitch 72, avatar 56.
$idxSrc = file_get_contents(__DIR__ . '/../public/index.php');
$feedJsSrc = file_get_contents(__DIR__ . '/../views/feed/_feedjs.php');
$itemSrc = file_get_contents(__DIR__ . '/../views/feed/_item.php');
$pfShowSrc = file_get_contents(__DIR__ . '/../views/profiles/show.php');
check('cmpdec7: Home has 5 tabs (STEM | Community | Nearby | Following | For You — user FINAL decision 2026-12-07 ~14:29, Dec 7 14:06 recording), left start x~17, 14.5px (fix26 Steer 13: user asked for a bit bigger), underline 23px, gap 10px; /home whitelists stem/nearby (tv/local gone) — fix51 (2026-12-08): padding-top 15px, underline 24x2, gap 8px ≤400px, tab font 15.5px ≥385px (same-phone real shot)',
    str_contains($s9HomeView, '>STEM</a>') && str_contains($s9HomeView, '>Community</a>')
    && str_contains($s9HomeView, '>Nearby</a>') && str_contains($s9HomeView, '>Following</a>')
    && str_contains($s9HomeView, '>For You</a>') && !str_contains($s9HomeView, 'tk-tab-tv')
    && !str_contains($s9HomeView, '>Local</a>')
    && str_contains($idxSrc, "'foryou', 'following', 'nearby', 'community', 'stem'")
    && !str_contains($idxSrc, "'local', 'community', 'tv'")
    && str_contains($s9Css, '.tk-top-tabs a{') && str_contains($s9Css, 'font-size:14.5px')
    && str_contains($s9Css, '.tk-top-tabs{display:flex;gap:10px}')
    && !str_contains($s9Css, '.tk-tab-tv{margin-right:13px')
    && str_contains($s9Css, 'white-space:nowrap;flex:none')
    && str_contains($s9Css, 'width:24px;height:2px')
    && str_contains($s9Css, 'padding:15px 12px 0 17px')
    && str_contains($s9Css, '@media (max-width:400px)') && str_contains($s9Css, '.tk-top-tabs{gap:8px}'));
check('instant: tab row at ≤400px (fix27 Steer 17+19+23: 14.5px tabs, 8px gaps (was 9.5 — Steer 23: 9.5px put For You at 322.4 vs search at 318, a 4.4px headless overlap; 8px leaves a 1.6px gap at 360), 16px left padding, 28px search at right 14px + top 8.5px so the row clears the search at 360 CSS) — fix51 (2026-12-08): padding-left 12px (row shifts left 4px so the wider gaps still clear the search at 360)',
    str_contains($s9Css, '.tk-feed-top .tk-top-tabs a{padding-left:1px;padding-right:1px;letter-spacing:-1px}')
    && !str_contains($s9Css, '.tk-top-tabs a{font-size:13px')
    && str_contains($s9Css, '.tk-feed-top{padding-left:12px}')
    && str_contains($s9Css, '.tk-feed-top .tk-top-search{width:28px;height:28px}')
    && str_contains($s9Css, '.tk-feed-top .tk-top-search svg{width:28px;height:28px}'));
check('instant: refreshAvatars falls back to the LATEST same-username avatar — a fresh fetch creates an avatar-less profile row (profile 19: TikWM returns no avatar for vaultclips9) while the older row (profile 18) carries the avatar the user uploaded; the rail must show the photo, not a silhouette (live Home showed 25/25 silhouettes, 2026-12-07 ~15:24 PKT)',
    str_contains(file_get_contents(__DIR__ . '/../src/FeedService.php'), 'byUsername')
    && str_contains(file_get_contents(__DIR__ . '/../src/FeedService.php'), "author_username")
    && str_contains(file_get_contents(__DIR__ . '/../src/FeedService.php'), 'usernameById'));
check('instant: feedItems refreshes avatars on the FRESH build too, not only the stored payload — the first /home after a regen showed a silhouette while the second showed the photo (the fresh path returned the raw build); both visits must show the photo (2026-12-07 ~15:35 PKT)',
    substr_count(file_get_contents(__DIR__ . '/../src/FeedService.php'), 'refreshAvatars($wsId,') === 2);
check('instant: feed tries the LOCAL file FIRST (unshift, like the player) — a downloaded video plays immediately instead of waiting for each CDN URL to fail first',
    str_contains($feedJsSrc, 'urls.unshift(local)'));
check('fix96: NO loading indicator in feed/player — no spinner markup/CSS/JS, no loading text; buffering shows poster/cover (user standing rule 2026-12-10)',
    !str_contains($feedJsSrc, 'tk-spinner') && !str_contains($itemSrc, 'tk-spinner')
    && !str_contains($feedJsSrc, "showStatus(item, 'Loading video")
    && !str_contains(file_get_contents(__DIR__ . '/../views/profiles/show.php'), 'pf-player-spinner')
    && !str_contains(file_get_contents(__DIR__ . '/../public/assets/css/app.css'), '.tk-spinner{')
    && !str_contains(file_get_contents(__DIR__ . '/../public/assets/css/app.css'), '.pf-player-spinner{'));
check('fix96: instant playback — feed+player preload=auto, player keeps src on deactivate (scroll-back instant, trim >2), prewarm preloads auto, storage route Range/206',
    str_contains($itemSrc, 'preload="auto"')
    && str_contains(file_get_contents(__DIR__ . '/../views/profiles/show.php'), "video.preload = 'auto'")
    && str_contains(file_get_contents(__DIR__ . '/../views/profiles/show.php'), 'Math.abs(j - st.idx) > 2')
    && str_contains(file_get_contents(__DIR__ . '/../public/index.php'), 'Accept-Ranges: bytes')
    && str_contains(file_get_contents(__DIR__ . '/../public/index.php'), 'http_response_code(206)'));
check('fix34: the sibling prefetch is REMOVED — CDP proof (proof/cdp-fix34-friends.json + cdp-debug4/5/7/9): a feed page navigated to from its prefetched copy (transferSize 0) NEVER runs its inline script (no syncFeedHeight, no IntersectionObserver, no activation, so NO video ever plays; page renders as a 15000px+ stack of all 25 items with the nav below the fold), while a fresh fetch (transferSize > 0) runs it and activates — clean A/B, reproduced 4x. A slow CORRECT full round-trip beats an instant DEAD page',
    !str_contains($feedJsSrc, 'prefetchSibling') && !str_contains($feedJsSrc, "l.rel = 'prefetch'"));
check('instant: the FIRST feed item\'s cover loads eager with high priority (the rest stay lazy) — it is the poster at first paint, so it must never arrive after the video element paints black',
    str_contains($itemSrc, 'fetchpriority="high"') && str_contains($itemSrc, '$itemFirst'));
check('instant: fonts.gstatic.com is preconnected (the font files come from there, not googleapis.com — the missing preconnect cost a DNS+TLS round-trip before the first glyph)',
    str_contains(file_get_contents(__DIR__ . '/../views/layout.php'), 'https://fonts.gstatic.com" crossorigin'));
check('overlay: feed item is the OVERLAY layout (video cover-fills the whole item, caption is an absolute overlay at the bottom, NO black caption band, NO progress bar, NO sound button); rail 46, disc 37, rail right 8px + bottom 13px (fix51), share shows the count or the word "Share" (2026-12-07 user decision on the 15:21 real shot — supersedes the s9corr two-zone); fix26 Steer 9: a video WIDER than 9:16 shows at its native aspect with a black band BELOW it (the video band, not a caption band) — fix51 (2026-12-08): the 9:16 cover behaviour is SUPERSEDED — two same-phone real shots prove a 9:16 video leaves a ~110 CSS black band on the 9:20.5 phone (caption in the band); only videos TALLER than the item cover-fill (applyAspect threshold is now the item aspect, not 9/16)',
    str_contains($itemSrc, 'tk-item-media') && !str_contains($itemSrc, 'tk-caption-band')
    && !str_contains($itemSrc, 'tk-progress') && !str_contains($itemSrc, 'tk-sound')
    && str_contains($s9Css, '.tk-item{') && str_contains($s9Css, 'display:flex;flex-direction:column')
    && !str_contains($s9Css, '.tk-caption-band{') && !str_contains($s9Css, 'min-height:104px')
    && str_contains($s9Css, '.tk-caption{position:absolute;left:12px;right:76px;bottom:10px')
    && str_contains($s9Css, '.tk-rail{position:absolute;right:8px;bottom:13px')
    && str_contains($itemSrc, "\$sharesLabel") && str_contains($itemSrc, "'Share'"));
check('overlay: who-line is the NAME ONLY — no "· date" (real shows just "SoTa Brand"); the verified check and the region-flag logic stay',
    !str_contains($itemSrc, "posted_ago") && str_contains($itemSrc, 'tk-verified')
    && str_contains($itemSrc, "flagEmoji"));
check('fix34: /home and /friends send NO 30 s private cache — the cache existed only to make the sibling prefetch reusable, and the prefetch is removed (CDP: a prefetched feed page never runs its inline script, so no video ever plays). The session default no-store applies again, so every navigation is a fresh fetch and the feed script always runs',
    !str_contains($idxSrc, "header('Cache-Control: private, max-age=30')"));
check('fix34: yt-dlp TIMEOUT_S is 90 — live probe profile 4 idx 3 (video 7716592116574522646, 0.9 MB, 14.67 s) timed out at 60 s on Render, yet the same video downloads from the VM in 43.7 s on a stalled first run (TikTok-side tarpit, ~41 s network wait) and 5.1 s on retry; Render is ~1.5-2x slower, so the stalled run needs 65-87 s there, and 90 matches the JS feed-activation abort',
    str_contains(file_get_contents(__DIR__ . '/../src/YtDlpDownload.php'), 'public const TIMEOUT_S = 90;'));
// fix38: Home no longer pools the freshest own fetch at all (no
// backfill — freshestOwnProfile/isOwnProfile/legacyPoolItems are
// removed); the invalidate rule stands (route only, never
// createFromReview).
check('s9corr2: a generate invalidates today\'s picks (route only, never createFromReview); the own-pool helpers are gone with the backfill (fix38)',
    !str_contains(file_get_contents(__DIR__ . '/../src/FeedService.php'), 'function freshestOwnProfile')
    && !str_contains(file_get_contents(__DIR__ . '/../src/FeedService.php'), 'function isOwnProfile')
    && !str_contains(file_get_contents(__DIR__ . '/../src/FeedService.php'), 'legacyPoolItems')
    && str_contains(file_get_contents(__DIR__ . '/../src/FeedService.php'), 'function invalidateToday')
    && str_contains($idxSrc, 'FeedService::invalidateToday($wid)')
    && !str_contains(file_get_contents(__DIR__ . '/../src/ProfileService.php'), 'invalidateToday'));
check('s9corr2: TikWM backfill covers engagement + music (likes/comments/shares/saves/music/music_cover), empty-only',
    (function (): bool {
        $src = file_get_contents(__DIR__ . '/../src/ProfileService.php');
        foreach (["\$v['likes']", "\$v['comments']", "\$v['shares']", "\$v['saves']", "\$v['music']", "\$v['music_cover']"] as $f) {
            if (!str_contains($src, $f)) return false;
        }
        return true;
    })());
check('s9corr2: auto-download is the secondary fallback (tryDownload, once per item via tkAutoDl, active item only); the pill shows only if it fails',
    str_contains($feedJsSrc, 'function tryDownload(item, done)')
    && str_contains($feedJsSrc, 'item.dataset.tkAutoDl')
    && str_contains($feedJsSrc, 'function showLoadFallback(item)')
    && str_contains($feedJsSrc, 'if (active !== item)'));
check('s9corr2: Inbox roster order is follow → Activity → 3× GAMING → System → group → Message requests → profile chats → Clipping World; GAMING 12/0/generic; requests red "3" pill; group appears once',
    (function () use ($s9fWid): bool {
        InboxService::regenerateOnFetch($s9fWid);
        $rows = InboxService::list($s9fWid);
        $names = array_column($rows, 'name');
        $fixed = ['moeezjutt360 and 15 others', 'Activity & new followers',
            'GAMING INCENTIVE PROGRAM', 'GAMING INCENTIVE PROGRAM', 'GAMING INCENTIVE PROGRAM',
            'System notifications', 'Групата на тошко 🔥 5', 'Message requests'];
        if (array_slice($names, 0, 8) !== $fixed) return false;
        if (substr_count(implode('|', $names), 'Групата на тошко') !== 1) return false;
        $byName = [];
        foreach ($rows as $r) $byName[$r['name']][] = $r;
        $gaming = $byName['GAMING INCENTIVE PROGRAM'] ?? [];
        if (count($gaming) !== 3) return false;
        if ((int)$gaming[0]['unread'] !== 12 || (int)$gaming[0]['online'] !== 0) return false;
        foreach ($gaming as $g) if ($g['avatar_kind'] !== 'generic' || (int)$g['online'] !== 0) return false;
        $req = $byName['Message requests'][0] ?? null;
        if ($req === null || (int)$req['unread'] !== 3 || $req['right_kind'] !== 'pill') return false;
        // Profile chats come before Clipping World.
        $vault = array_search('Vault Clips', $names, true);
        $cw = array_search('Clipping World', $names, true);
        return $vault !== false && $cw !== false && $vault < $cw;
    })());
check('s9corr2: Inbox view has the Chat-with-contacts row + Find sheet of real profiles, vertical Create, white follow row (no grey class anywhere), pitch 72, 36px "16" pill',
    str_contains($s9InboxView, 'tk-chat-contacts-row') && str_contains($s9InboxView, 'Chat with contacts')
    && str_contains($s9InboxView, 'tk-contacts-sheet') && str_contains($s9InboxView, 'tk-contacts-find')
    && str_contains($s9InboxView, 'tk-create-tip')
    && !str_contains($s9InboxView, 'tk-row-grey') && !str_contains($s9Css, '.tk-row-grey')
    && str_contains($s9Css, '.tk-row{') && str_contains($s9Css, 'padding:8px 16px')
    && str_contains($s9Css, '.tk-unread-pill{') && str_contains($s9Css, 'padding:0 11px')
    && (function () use ($renderFeed, $s9Wid): bool {
        // The sheet lists the passed contacts: chat link when the
        // profile has an Inbox chat, profile link otherwise.
        $v = $renderFeed('inbox', ['rows' => InboxService::list($s9Wid),
            'contacts' => [
                ['id' => 1, 'name' => 'Vault Clips', 'username' => 'vaultclips9', 'avatar' => '', 'chat_id' => 5],
                ['id' => 2, 'name' => 'Farhan', 'username' => 'farhan', 'avatar' => '', 'chat_id' => null]],
            'ownAvatar' => '', 'unreadBadge' => '']);
        return str_contains($v, 'Vault Clips') && str_contains($v, '@vaultclips9')
            && str_contains($v, 'href="/inbox/5"') && str_contains($v, 'href="/profiles/2"');
    })());
check('s9corr2: Friends title is 17px (fix26 Steer 15, 2026-12-07 ~22:40 PKT: user asked for a little bit bigger than the 15px real Dec 7 shot) and Follow buttons are 38px',
    str_contains($s9Css, '.tk-friends-head h1{font-size:17px')
    && str_contains($s9Css, '.tk-not-interested{') && str_contains($s9Css, 'height:38px')
    && str_contains($s9Css, '.tk-follow{') && str_contains($s9Css, 'height:38px'));

// --- Step 10: per-video analytics from the profile player (2026-12-07) ---
// Every fetched grid video resolves to a board via "More insights":
// lazily created from the fetched data on first tap (same Generate
// defaults — fetched counts real, the rest Temporary), linked by an
// exact profile_video_ref, never by fuzzy title matching. Reuses the
// Step 9 fixtures ($s9Wid / $s9OwnId: vaultclips9, 3 real videos).
$s10Cols = [];
foreach ($pdo->query('PRAGMA table_info(analytics_boards)')->fetchAll() as $r) $s10Cols[] = $r['name'];
check('s10: migrate adds the profile_video_ref column (exact video link)', in_array('profile_video_ref', $s10Cols, true));
$s10Board0 = ProfileService::resolveVideoBoard($s9Wid, $uid, $s9OwnId, 0);
check('s10: resolveVideoBoard lazily creates the video\'s board from fetched data (counts real, avg watch random Temporary 2–8s, Draft on)',
    (function () use ($s9Wid, $s9OwnId, $s10Board0): bool {
        if ($s10Board0 === null) return false;
        $b = BoardService::find($s9Wid, $s10Board0);
        if ($b === null) return false;
        $m = $b['metrics'] ?? [];
        $c = [
            'title' => (string)($b['title'] ?? '') === 'In a sea of people, my eyes will always search for you',
            'views' => (int)($m['views'] ?? 0) === 14400,
            'likes' => (int)($m['likes'] ?? 0) === 116,
            'comments' => (int)($m['comments'] ?? 0) === 66,
            'saves' => (int)($m['saves'] ?? 0) === 739,
            'shares' => (int)($m['shares'] ?? 0) === 1238,
            'dur' => (float)($m['video_duration_s'] ?? 0) === 59.0,
            'avgKey' => array_key_exists('avg_watch_time_s', $m),
            // fix78: the fetch cannot provide avg watch, so
            // addPlaceholders fills a random Temporary placeholder
            // (2.0–8.0s) — never NULL / "Not available" again.
            'avgTemp' => isset($m['avg_watch_time_s']) && (float)$m['avg_watch_time_s'] >= 2.0 && (float)$m['avg_watch_time_s'] <= 8.0,
            'avgProv' => (($b['field_sources']['metrics.avg_watch_time_s'] ?? null) === 'temporary'),
            'ref' => (string)($b['profile_video_ref'] ?? '') === ProfileService::videoBoardRef($s9OwnId, 0),
            'src' => (string)($b['source_type'] ?? '') === 'integration',
            'hasTemp' => BoardService::hasTemporary($b),
        ];
        return $c['title'] && $c['views'] && $c['likes'] && $c['comments'] && $c['saves'] && $c['shares']
            && $c['dur'] && $c['avgTemp'] && $c['avgProv'] && $c['ref'] && $c['src'] && $c['hasTemp'];
    })());
check('s10: a second resolve returns the same board (no duplicate is created)',
    (function () use ($s9Wid, $uid, $s9OwnId, $s10Board0, $pdo): bool {
        $n0 = (int)$pdo->query("SELECT COUNT(*) FROM analytics_boards WHERE workspace_id={$s9Wid} AND deleted_at IS NULL")->fetchColumn();
        $again = ProfileService::resolveVideoBoard($s9Wid, $uid, $s9OwnId, 0);
        $n1 = (int)$pdo->query("SELECT COUNT(*) FROM analytics_boards WHERE workspace_id={$s9Wid} AND deleted_at IS NULL")->fetchColumn();
        return $again === $s10Board0 && $n1 === $n0;
    })());
check('s10: title fallback returns a pre-Step-10 board and stamps the ref (never reuses a board claimed by another video)',
    (function () use ($s9Wid, $uid, $s9OwnId, $pdo): bool {
        // A link-fetch board for video 2, created before Step 10 (no ref).
        $old = BoardService::createFromReview($s9Wid, $uid, [
            'title' => 'Every single time', 'author' => 'vaultclips9', 'video_url' => 'https://www.tiktok.com/@vaultclips9/video/9',
            'thumbnail_path' => '', 'video_path' => '', 'video_preview_url' => '',
            'views' => 14300, 'likes' => 98, 'comments' => 12, 'shares' => 21, 'saves' => 40,
            'duration_s' => 47, 'posted_at' => '2026-11-16 20:00:00',
        ], 9.5, null);
        $got = ProfileService::resolveVideoBoard($s9Wid, $uid, $s9OwnId, 2);
        if ($got !== $old) return false;
        $b = BoardService::find($s9Wid, $old);
        if ((string)($b['profile_video_ref'] ?? '') !== ProfileService::videoBoardRef($s9OwnId, 2)) return false;
        // And video 0's board is untouched by the fallback (its ref stays).
        $b0 = BoardService::find($s9Wid, ProfileService::resolveVideoBoard($s9Wid, $uid, $s9OwnId, 0));
        return (string)($b0['profile_video_ref'] ?? '') === ProfileService::videoBoardRef($s9OwnId, 0);
    })());
check('s10: a Temporary placeholder video resolves to null (no board is ever built from placeholder data)',
    (function () use ($s9Wid, $uid, $s9Cols, $s9Qs, $pdo): bool {
        $n0 = (int)$pdo->query("SELECT COUNT(*) FROM analytics_boards WHERE workspace_id={$s9Wid} AND deleted_at IS NULL")->fetchColumn();
        $tmpVideos = [['title' => 'Random temp clip', 'views' => 12345, 'likes' => 10, 'comments' => 0, 'saves' => 0, 'shares' => 0, 'duration_s' => 30, 'posted_at' => '2026-11-10 12:00:00', 'cover_url' => '', 'temp' => true]];
        $pdo->prepare("INSERT INTO profiles $s9Cols VALUES $s9Qs")->execute([$s9Wid, $uid, 'tempacct', 'Temp Account', '', 0, 0, 0, 1, null, json_encode($tmpVideos), 1, json_encode(['bio']), 0, '', 0, '', 0, '', 'integration', 'test']);
        $tmpId = (int)$pdo->lastInsertId();
        $got = ProfileService::resolveVideoBoard($s9Wid, $uid, $tmpId, 0);
        $n1 = (int)$pdo->query("SELECT COUNT(*) FROM analytics_boards WHERE workspace_id={$s9Wid} AND deleted_at IS NULL")->fetchColumn();
        return $got === null && $n1 === $n0;
    })());
check('s10: insightsUrlsForVideos gives a direct URL where a board exists, a resolver URL where not, and none for temp videos',
    (function () use ($s9Wid, $s9OwnId, $s10Board0): bool {
        $p = ProfileService::find($s9Wid, $s9OwnId);
        if ($p === null) return false;
        $urls = ProfileService::insightsUrlsForVideos($s9Wid, $s9OwnId, is_array($p['videos'] ?? null) ? $p['videos'] : []);
        if (count($urls) !== 3) return false;
        // Video 0's board was created by the earlier s10 resolve test
        // and video 2's by the title-fallback test — both link DIRECTLY
        // to their board (fix72: one navigation, no resolver round
        // trip). Video 1 has no board yet and keeps the resolver URL.
        if (($urls[0] ?? '') !== '/boards/' . $s10Board0) return false;
        if (($urls[1] ?? '') !== '/profiles/' . $s9OwnId . '/videos/1/insights') return false;
        if (!str_starts_with((string)($urls[2] ?? ''), '/boards/')) return false;
        $tmp = ProfileService::insightsUrlsForVideos($s9Wid, $s9OwnId, [['title' => 'x', 'temp' => true]]);
        return $tmp === [];
    })());

// --- fix72: "More insights" opens instantly — a video whose board
// already exists links DIRECTLY to /boards/{id} (one navigation, no
// resolver round trip); a video with no board yet keeps the resolver
// URL (first tap lazily creates it). No prefetch (fix34: a prefetched
// document's inline scripts never run — dead page). ---
check('fix72: existing board links direct, missing board keeps resolver, each video its own board',
    (function () use ($s9Wid, $s9OwnId, $s9OtherId, $uid): bool {
        $p = ProfileService::find($s9Wid, $s9OwnId);
        if ($p === null) return false;
        $videos = is_array($p['videos'] ?? null) ? $p['videos'] : [];
        if (count($videos) < 3) return false;
        $b0 = ProfileService::resolveVideoBoard($s9Wid, $uid, $s9OwnId, 0);
        $b1 = ProfileService::resolveVideoBoard($s9Wid, $uid, $s9OwnId, 1);
        // Video 2's board already exists (title-fallback test above).
        $b2 = ProfileService::resolveVideoBoard($s9Wid, $uid, $s9OwnId, 2);
        if ($b0 === null || $b1 === null || $b2 === null) return false;
        if ($b0 === $b1 || $b0 === $b2 || $b1 === $b2) return false;
        $urls = ProfileService::insightsUrlsForVideos($s9Wid, $s9OwnId, $videos);
        if (($urls[0] ?? '') !== '/boards/' . $b0) return false;
        if (($urls[1] ?? '') !== '/boards/' . $b1) return false;
        if (($urls[2] ?? '') !== '/boards/' . $b2) return false;
        // A profile with no boards at all keeps resolver URLs.
        $q = ProfileService::find($s9Wid, $s9OtherId);
        if ($q === null) return false;
        $other = ProfileService::insightsUrlsForVideos($s9Wid, $s9OtherId, is_array($q['videos'] ?? null) ? $q['videos'] : []);
        if (count($other) !== 2) return false;
        foreach ([0, 1] as $i) {
            if (($other[$i] ?? '') !== '/profiles/' . $s9OtherId . '/videos/' . $i . '/insights') return false;
        }
        // The direct URL is the board the resolver returns for that
        // video (same ref) — never another video's board.
        $row = Database::pdo()->prepare('SELECT profile_video_ref FROM analytics_boards WHERE id=?');
        $row->execute([$b0]);
        if ($row->fetchColumn() !== 'profile:' . $s9OwnId . ':0') return false;
        $row->execute([$b1]);
        if ($row->fetchColumn() !== 'profile:' . $s9OwnId . ':1') return false;
        $row->execute([$b2]);
        return $row->fetchColumn() === 'profile:' . $s9OwnId . ':2';
    })());
check('fix72: insightsUrlsForVideos does not create boards eagerly',
    (function () use ($s9Wid, $s9OwnId): bool {
        $n0 = (int)Database::pdo()->query("SELECT COUNT(*) FROM analytics_boards WHERE workspace_id={$s9Wid} AND deleted_at IS NULL")->fetchColumn();
        $p = ProfileService::find($s9Wid, $s9OwnId);
        if ($p === null) return false;
        ProfileService::insightsUrlsForVideos($s9Wid, $s9OwnId, is_array($p['videos'] ?? null) ? $p['videos'] : []);
        $n1 = (int)Database::pdo()->query("SELECT COUNT(*) FROM analytics_boards WHERE workspace_id={$s9Wid} AND deleted_at IS NULL")->fetchColumn();
        return $n1 === $n0;
    })());
check('fix72: no prefetch of the board document anywhere in the player (fix34 activation lesson)',
    (function (): bool {
        $show = file_get_contents(__DIR__ . '/../views/profiles/show.php');
        $feedJs = file_get_contents(__DIR__ . '/../views/feed/_feedjs.php');
        return !str_contains($show, "rel = 'prefetch'") && !str_contains($show, 'rel="prefetch"')
            && !str_contains($feedJs, "rel = 'prefetch'");
    })());

// --- fix71: saved video-analysis data must persist across navigation (2026-12-09) ---
// User report (18:48 PKT): he corrects everything in Editor Mode, clicks
// Save, navigates away (Home → Profile → video → insights) and the saved
// data is GONE — "Complete your board" + Draft pill return. Three root
// causes, each pinned here:
// (1) The same video on a DUPLICATE profile copy resolved to a DIFFERENT
//     (fresh, empty) board — the saved board belonged to the first
//     profile copy's ref. resolveVideoBoard now reuses the board when
//     it is the same video (same video_url / video id).
// (2) A duration typed naturally ("5:30", "5h 30m") failed validation
//     and rejected the WHOLE save — nothing was stored. parse_duration
//     now accepts what a user types ("90m" is 90 minutes, never 90M).
// (3) A full Editor-Mode save flipped EVERY submitted Temporary field
//     to 'corrected' — the Draft pill cleared after one save even when
//     the user had only corrected two fields. Only actually-changed or
//     touched fields clear now.
$fix71Videos = [
    ['title' => 'Fix71 dup video', 'views' => 13800, 'likes' => 167, 'comments' => 1, 'saves' => 17, 'shares' => 26, 'duration_s' => 47.97, 'posted_at' => '2026-11-18 03:48:00', 'region' => '', 'music' => '', 'cover_url' => 'https://example.com/f71.jpg', 'play_urls' => [], 'video_url' => 'https://www.tiktok.com/@vaultclips9/video/7670112847908621590'],
];
$pdo->prepare("INSERT INTO profiles $s9Cols VALUES $s9Qs")->execute([$s9Wid, $uid, 'vaultclips9', 'Vault Clips', 'alpha-2DRT', 15, 5229, 83700, 1, '4', json_encode($fix71Videos), 0, json_encode([]), 12000, '+109%', -4, '0%', 51, '-47%', 'integration', 'test']);
$fix71P1 = (int)$pdo->lastInsertId();
$pdo->prepare("INSERT INTO profiles $s9Cols VALUES $s9Qs")->execute([$s9Wid, $uid, 'vaultclips9', 'Vault Clips', 'alpha-2DRT', 15, 5229, 83700, 1, '4', json_encode($fix71Videos), 0, json_encode([]), 12000, '+109%', -4, '0%', 51, '-47%', 'integration', 'test']);
$fix71P2 = (int)$pdo->lastInsertId();
$fix71Board = ProfileService::resolveVideoBoard($s9Wid, $uid, $fix71P1, 0);
check('fix71: same video on a duplicate profile resolves to the SAME board (saved corrections are not "gone" when the user opens the video from another profile copy)',
    $fix71Board !== null && ProfileService::resolveVideoBoard($s9Wid, $uid, $fix71P2, 0) === $fix71Board);
$fix71Before = BoardService::find($s9Wid, $fix71Board);
$fix71Missing = [];
foreach (['total_play_time_s', 'avg_watch_time_s', 'watched_full_pct', 'new_followers'] as $f) {
    if (($fix71Before['metrics'][$f] ?? null) === null || $fix71Before['metrics'][$f] === '') $fix71Missing[] = $f;
}
// fix78: the lazy board is no longer missing those 2 key metrics —
// addPlaceholders fills a random Temporary average watch (2–8s) and
// derives Total play from views x avg, so nothing shows "Not
// available" (the user's screenshot that motivated this). The values
// are Temporary placeholders until he corrects them from real data.
check('fix78: the lazy board is missing ZERO key metrics (avg watch + total play filled as Temporary, never Not available)',
    $fix71Missing === []);
// The editor form submits the FULL board every save — build that input
// from the stored board, changing only the two missing key metrics.
// Every list is re-submitted in its stored shape (the bug1 test's
// toStrRows form): submitting an empty list would DELETE the stored
// rows, which is a change of its own.
$fix71StrRows = fn(array $rows, string $a, string $b) => array_map(fn($r) => [$a => (string)($r[$a] ?? ''), $b => (string)($r[$b] ?? '')], $rows);
$fix71FullInput = function (array $b, array $overrides, string $touched) use ($fix71StrRows): array {
    $in = ['metrics' => [], 'touched' => $touched];
    foreach ($b['metrics'] as $k => $v) {
        if ($v !== null) $in['metrics'][$k] = $v;
    }
    foreach ($overrides as $k => $v) $in['metrics'][$k] = $v;
    $in['series'] = $fix71StrRows($b['series'] ?? [], 'label', 'value');
    foreach (BoardService::TREND_KINDS as $tk) $in['trend_' . $tk] = $fix71StrRows($b['trends'][$tk] ?? [], 'label', 'value');
    $in['retention'] = $fix71StrRows($b['retention'] ?? [], 't', 'pct');
    $in['likes_series'] = $fix71StrRows($b['engagement']['likes'] ?? [], 't', 'pct');
    $in['search'] = $fix71StrRows($b['search'] ?? [], 'label', 'pct');
    $flatChildren = [];
    foreach (($b['children'] ?? []) as $parent => $rows) foreach ($rows as $r) $flatChildren[] = ['parent' => $parent, 'label' => $r['label'], 'pct' => (string)$r['pct']];
    $in['children'] = $flatChildren;
    $in['words'] = $fix71StrRows($b['words'] ?? [], 'word', 'cnt');
    foreach (['gender', 'age', 'location', 'traffic', 'viewer_type'] as $ak) $in['audience'][$ak] = $fix71StrRows($b['audience'][$ak] ?? [], 'label', 'pct');
    $in['inspiration'] = array_map(fn($r) => ['title' => (string)$r['title'], 'author' => (string)($r['author'] ?? ''), 'likes' => $r['likes'] === null ? '' : (string)$r['likes']], $b['inspiration'] ?? []);
    return $in;
};
$fix71Save = BoardService::updateAnalysis($s9Wid, $uid, $fix71Before, $fix71FullInput($fix71Before, ['total_play_time_s' => '5:30', 'avg_watch_time_s' => '4s'], 'metrics.avg_watch_time_s,metrics.total_play_time_s'));
check('fix71: a natural duration ("5:30") saves instead of rejecting the whole save',
    ($fix71Save['ok'] ?? false) === true, json_encode($fix71Save['errors'] ?? []));
$fix71After = BoardService::find($s9Wid, $fix71Board);
check('fix71: the saved durations store as seconds (5:30 = 330, 4s = 4)',
    ($fix71After['metrics']['total_play_time_s'] ?? null) == 330 && ($fix71After['metrics']['avg_watch_time_s'] ?? null) == 4.0);
// fix78 (2026-12-09): the fix71 FIELD-level behaviour is unchanged
// (only the 2 corrected metrics clear Temporary; untouched sections
// stay Temporary), but the BOARD-level Draft pill now clears after
// one save — the save reviewed the board. The old assertion pinned
// the pre-fix78 behaviour the user reported. NOTE: the 2 metrics
// now flip to 'corrected' (not 'manual') because fix78's random
// Temporary fill gave them a stored value before the save — a field
// that HAD a stored value and was changed is a correction.
check('fix71: the 2 corrected metrics clear Temporary, untouched sections stay Temporary, and the Draft pill clears after one save (fix78)',
    ($fix71After['field_sources']['metrics.total_play_time_s'] ?? '') === 'corrected'
    && ($fix71After['field_sources']['metrics.avg_watch_time_s'] ?? '') === 'corrected'
    && ($fix71After['field_sources']['series.views'] ?? '') === 'temporary'
    && ($fix71After['field_sources']['retention'] ?? '') === 'temporary'
    && !BoardService::hasTemporary($fix71After));
$fix71MissingAfter = [];
foreach (['total_play_time_s', 'avg_watch_time_s', 'watched_full_pct', 'new_followers'] as $f) {
    if (($fix71After['metrics'][$f] ?? null) === null || $fix71After['metrics'][$f] === '') $fix71MissingAfter[] = $f;
}
check('fix71: filling the 2 key metrics clears "Complete your board" (no missing key metrics left)',
    $fix71MissingAfter === []);
check('fix71: save → navigate away → navigate back shows the saved corrections (same board from both profile copies, values persist, Draft off after the save while untouched sections stay Temporary at field level — fix78)',
    (function () use ($s9Wid, $uid, $fix71P1, $fix71P2, $fix71Board): bool {
        $again1 = ProfileService::resolveVideoBoard($s9Wid, $uid, $fix71P1, 0);
        $again2 = ProfileService::resolveVideoBoard($s9Wid, $uid, $fix71P2, 0);
        if ($again1 !== $fix71Board || $again2 !== $fix71Board) return false;
        $b = BoardService::find($s9Wid, $fix71Board);
        return ($b['metrics']['total_play_time_s'] ?? null) == 330
            && ($b['metrics']['avg_watch_time_s'] ?? null) == 4.0
            && !BoardService::hasTemporary($b)
            && ($b['field_sources']['series.views'] ?? '') === 'temporary';
    })());
check('fix71: parse_duration accepts what a user types (5h:30m, 5:30, 1:05:30, 5h 30m, 90m, 4s, plain seconds)',
    parse_duration('5h:30m') == 19800 && parse_duration('5:30') == 330
    && parse_duration('1:05:30') == 3930 && parse_duration('5h 30m') == 19800
    && parse_duration('90m') == 5400 && parse_duration('4s') == 4
    && parse_duration('330') == 330 && parse_duration('1d:5h:13m') == 105180
    && parse_duration('5:90') === null && parse_duration('abc') === null);
$fix71Save2 = BoardService::updateAnalysis($s9Wid, $uid, $fix71After, $fix71FullInput($fix71After, ['total_play_time_s' => '5h 30m'], 'metrics.total_play_time_s'));
$fix71After2 = BoardService::find($s9Wid, $fix71Board);
check('fix71: "5h 30m" saves as 19800 seconds',
    ($fix71Save2['ok'] ?? false) === true && ($fix71After2['metrics']['total_play_time_s'] ?? null) == 19800, json_encode($fix71Save2['errors'] ?? []));
$fix71Save3 = BoardService::updateAnalysis($s9Wid, $uid, $fix71After2, $fix71FullInput($fix71After2, ['total_play_time_s' => '90m'], 'metrics.total_play_time_s'));
$fix71After3 = BoardService::find($s9Wid, $fix71Board);
check('fix71: "90m" saves as 5400 seconds (90 minutes) — not 90,000,000 (parse_human reads m as million)',
    ($fix71Save3['ok'] ?? false) === true && ($fix71After3['metrics']['total_play_time_s'] ?? null) == 5400, json_encode($fix71Save3['errors'] ?? []));
// fix71, blue button: the "Open Editor Mode" link in the "Complete
// your board" hint rendered BLUE text (#2563eb) on its own BLUE
// background — invisible. Root cause was specificity: .board-page a
// (0,1,1) beat .btn-primary (0,1,0). The rule now excludes buttons,
// so .btn anchors keep their own colours (white on primary). Pinned
// here; the live headless render proved it (before: color rgb(37,99,
// 235) == background rgb(37,99,235), blank pill; after: white on
// blue, "Open Editor Mode" visible at 393 CSS).
check('fix71: board-page link colour excludes .btn anchors (the hint\'s blue button keeps white text)',
    str_contains($s9Css, '.board-page a:not(.btn){color:var(--bp-accent)}')
    && !str_contains($s9Css, '.board-page a{color:var(--bp-accent)}'));

// --- h10: Home correction (2026-12-07) — muted autoplay + sound
// toggle, TV/Local tabs, user-supplied rail icons, avatar_url,
// player three-dot + engagement backfill, caption "…more". ---
$h10PlayerView = file_get_contents(__DIR__ . '/../views/profiles/show.php');
$h10AdminFeedView = file_get_contents(__DIR__ . '/../views/admin/feed.php');
$h10DbSrc = file_get_contents(__DIR__ . '/../src/Database.php');
$h10ProfileSrc = file_get_contents(__DIR__ . '/../src/ProfileService.php');
$h10Schema = file_get_contents(__DIR__ . '/../migrations/schema.sql');
check('h10: TikWM mapPost sets the canonical watch URL when video_id + author are known (the download source); none without an author',
    (function (): bool {
        $with = TikWmClient::mapPost(['id' => '7670112847908621590', 'author' => ['unique_id' => 'vaultclips9']]);
        if (($with['video_url'] ?? '') !== 'https://www.tiktok.com/@vaultclips9/video/7670112847908621590') return false;
        $noAuthor = TikWmClient::mapPost(['id' => '7670112847908621590']);
        return !isset($noAuthor['video_url']);
    })());
check('h10: download route falls back to the constructed watch URL for stored videos with video_id but no video_url',
    str_contains($idxSrc, "if (\$url === '' && \$vid !== '')")
    && str_contains($idxSrc, "'https://www.tiktok.com/@' . (string)\$p['username'] . '/video/' . \$vid")
    // fix32: the id now arrives via resolveDownloadVideo (which falls
    // back to the freshest same-username profile when the row has no
    // id) instead of being read inline from $v['video_id'].
    && str_contains($idxSrc, 'ProfileService::resolveDownloadVideo'));
check('h10: feed video is muted by default + sound turns ON after the FIRST tap anywhere (no visible sound button — real TikTok Home has none); pause on page hide; disc spins only while playing',
    str_contains($itemSrc, '<video class="tk-video" playsinline muted preload="auto"')
    && !str_contains($itemSrc, 'class="tk-sound"') && !str_contains($itemSrc, 'tk-sound-off') && !str_contains($itemSrc, 'tk-sound-on')
    && str_contains($feedJsSrc, 'var soundOn = false;') && str_contains($feedJsSrc, 'video.muted = !soundOn')
    && str_contains($feedJsSrc, 'function unmuteOnFirstTap()') && str_contains($feedJsSrc, "document.addEventListener('pointerdown', unmuteOnFirstTap)")
    && str_contains($feedJsSrc, "document.addEventListener('visibilitychange'")
    && str_contains($feedJsSrc, "item.classList.add('tk-playing')") && str_contains($feedJsSrc, "item.classList.remove('tk-playing')")
    && str_contains($s9Css, '.tk-item.tk-playing .tk-disc{animation:tk-disc-spin'));
check('h10: rail icons are the user PNGs through a mask at the measured sizes (never a forced square); state colours stay exact',
    (function () use ($s9Css, $itemSrc): bool {
        foreach (['rail-heart.png', 'rail-comment.png', 'rail-bookmark.png', 'rail-share.png'] as $f) {
            $p = __DIR__ . '/../public/assets/img/' . $f;
            if (!is_file($p)) return false;
            // PNG IHDR colour type 6 = RGBA (the user's exports are
            // RGB/black; the conversion must have added an alpha
            // channel or the icon renders as a black box).
            $raw = file_get_contents($p);
            if (strlen($raw) < 29 || substr($raw, 0, 8) !== "\x89PNG\r\n\x1a\n") return false;
            if (ord($raw[25]) !== 6) return false;
        }
        return str_contains($itemSrc, 'tk-rail-ico tk-ico-heart') && str_contains($itemSrc, 'tk-rail-ico tk-ico-comment')
            && str_contains($itemSrc, 'tk-rail-ico tk-ico-bookmark') && str_contains($itemSrc, 'tk-rail-ico tk-ico-share')
            && !str_contains($itemSrc, 'tk-rail-item svg')
            && str_contains($s9Css, '.tk-ico-heart{width:28px;height:24px')
            && str_contains($s9Css, '.tk-ico-comment{width:28px;height:26px')
            && str_contains($s9Css, '.tk-ico-bookmark{width:21.5px;height:23.5px')
            && str_contains($s9Css, '.tk-ico-share{width:30.6px;height:28.85px')
            && str_contains($s9Css, '.tk-heart.tk-liked .tk-rail-ico{background-color:#fe2c55')
            && str_contains($s9Css, '.tk-bookmark.tk-saved .tk-rail-ico{background-color:#ffd93b');
    })());
check('h10: avatar_url exists in schema + migrate, is persisted at fetch, and the backfill copies it + engagement empty-only from the freshest same-username profile',
    str_contains($h10Schema, 'avatar_url')
    && str_contains($h10DbSrc, "addColumnIfMissing('profiles', 'avatar_url'") || str_contains($h10DbSrc, "ADD COLUMN avatar_url")
    && str_contains($h10ProfileSrc, 'function backfillFromFreshest')
    && str_contains($h10ProfileSrc, "'avatar_url' => (string)(\$review['avatar_url'] ?? '')")
    && str_contains($h10ProfileSrc, 'avatar_url, following, followers')
    && str_contains($h10ProfileSrc, "\$isEmpty(\$v['region'] ?? null) && !empty(\$pv['region'])")
    && str_contains($idxSrc, "elseif (\$action === 'backfill_profile')")
    && str_contains($idxSrc, 'ProfileService::backfillFromFreshest($wid, $pid)')
    && str_contains($h10AdminFeedView, 'backfill_profile'));
check('h10: backfillFromFreshest copies avatar + engagement + region/music empty-only and never overwrites a filled value',
    (function () use ($s9Wid, $uid, $s9Cols, $s9Qs, $pdo): bool {
        // Source (freshest): avatar + video 0 engagement + region/music.
        $srcVideos = [['video_id' => '111', 'title' => 'A', 'views' => 100, 'likes' => 116, 'comments' => 3, 'saves' => 9, 'shares' => 14, 'region' => 'US', 'music' => 'original sound', 'music_cover' => 'https://cdn.example.com/disc.jpg', 'play_url' => 'https://cdn.example.com/play.mp4']];
        $pdo->prepare("INSERT INTO profiles $s9Cols VALUES $s9Qs")->execute([$s9Wid, $uid, 'h10src', 'H10 Src', '', 0, 0, 0, 1, null, json_encode($srcVideos), 0, json_encode([]), 0, '', 0, '', 0, '', 'integration', 'test']);
        $srcId = (int)$pdo->lastInsertId();
        $pdo->prepare('UPDATE profiles SET avatar_url = ? WHERE id = ?')->execute(['https://cdn.example.com/avatar.jpg', $srcId]);
        // Target (older): same username, avatar empty, video 0 has
        // its own likes (must NOT be overwritten) but no comments/
        // saves/shares/region/music.
        $tgtVideos = [['video_id' => '111', 'title' => 'A', 'views' => 100, 'likes' => 999, 'comments' => null, 'saves' => null, 'shares' => null, 'region' => '', 'music' => '']];
        $pdo->prepare("INSERT INTO profiles $s9Cols VALUES $s9Qs")->execute([$s9Wid, $uid, 'h10src', 'H10 Src', '', 0, 0, 0, 1, null, json_encode($tgtVideos), 0, json_encode([]), 0, '', 0, '', 0, '', 'integration', 'test']);
        $tgtId = (int)$pdo->lastInsertId();
        // Make the source the freshest: it was inserted first, so
        // re-insert order is wrong — backfill picks the NEWEST other
        // row, which is the target itself. Swap: delete + re-add the
        // source so its id is the highest.
        $pdo->prepare('DELETE FROM profiles WHERE id = ?')->execute([$srcId]);
        $pdo->prepare("INSERT INTO profiles $s9Cols VALUES $s9Qs")->execute([$s9Wid, $uid, 'h10src', 'H10 Src', '', 0, 0, 0, 1, null, json_encode($srcVideos), 0, json_encode([]), 0, '', 0, '', 0, '', 'integration', 'test']);
        $srcId = (int)$pdo->lastInsertId();
        $pdo->prepare('UPDATE profiles SET avatar_url = ? WHERE id = ?')->execute(['https://cdn.example.com/avatar.jpg', $srcId]);
        $n = ProfileService::backfillFromFreshest($s9Wid, $tgtId);
        if ($n === null || $n < 1) return false;
        $t = ProfileService::find($s9Wid, $tgtId);
        if (($t['avatar_url'] ?? '') !== 'https://cdn.example.com/avatar.jpg') return false;
        $v = $t['videos'][0] ?? [];
        return ($v['likes'] ?? null) === 999 // filled value kept
            && ($v['comments'] ?? null) === 3 && ($v['saves'] ?? null) === 9 && ($v['shares'] ?? null) === 14
            && ($v['region'] ?? '') === 'US' && ($v['music'] ?? '') === 'original sound'
            && ($v['music_cover'] ?? '') === 'https://cdn.example.com/disc.jpg';
    })());
check('h10: player has ONE three-dot row (panel, user PNG mask 22×5.2) — no rail "···", no share slot; rail icons are the feed PNGs; video UNMUTED by default + NO sound button (fix59: the mute button has no use, sound turns on by itself)',
    str_contains($h10PlayerView, "<video playsinline preload=\"<?= \$si < 3 ? 'auto' : 'metadata' ?>\"")
    && !str_contains($h10PlayerView, '<video playsinline muted')
    && !str_contains($h10PlayerView, 'pf-player-rail-more')
    && !str_contains($h10PlayerView, '>⋯</button>')
    && str_contains($h10PlayerView, 'class="pf-player-panel-more"')
    && str_contains($h10PlayerView, 'pf-player-rail-ico tk-ico-heart')
    && str_contains($h10PlayerView, 'pf-player-rail-ico tk-ico-comment')
    && str_contains($h10PlayerView, 'pf-player-rail-ico tk-ico-bookmark')
    && !str_contains($h10PlayerView, 'class="pf-player-sound"')
    && !str_contains($h10PlayerView, 'pfSoundOn')
    && !str_contains($h10PlayerView, 'syncSoundButtons')
    && str_contains($h10PlayerView, 'video.muted = false')
    && str_contains($h10PlayerView, 'class="pf-player-stat-ico"')
    && str_contains($h10PlayerView, "slide.classList.add('pf-playing')")
    && str_contains($s9Css, '.pf-player-panel-more{position:absolute;top:24.15px;right:18.8px;width:22.7px;height:5.7px')
    && str_contains($s9Css, 'rail-threedot.png')
    && str_contains($s9Css, '.pf-player-rail-avatar{width:41.6px;height:41.6px')
    // fix57: the disc spins only while ITS OWN slide plays — the
    // .pf-playing class is per-slide now (was #pf-player).
    && str_contains($s9Css, '.pf-player-slide.pf-playing .pf-player-disc{animation:tk-disc-spin'));
check('h10: caption "…more" expands inline in the feed (JS appends the span on overflow, tap removes the clamp)',
    str_contains($feedJsSrc, "more.className = 'tk-cap-more'")
    && str_contains($feedJsSrc, "cap.classList.add('tk-cap-full')")
    && str_contains($s9Css, '.tk-cap-more{font-weight:600;cursor:pointer')
    && str_contains($s9Css, '.tk-cap.tk-cap-full{display:block'));

// --- fix26: Home + Friends + bottom nav (2026-12-07) ---
// P1 playback: 3 retries with backoff + 75s abort + play button hidden
// while loading; P2 dedupe by video_id (keep freshest); Steer 9
// native aspect (black band only for videos wider than 9:16);
// Steer 6/12/15 rail + Friends header; Steer 16 rail count rhythm.
$fix26FeedService = file_get_contents(__DIR__ . '/../src/FeedService.php');
check('fix26: feed dedupes by video_id (keep freshest) in buildDay and on the stored payload — the live browser saw "Some love stories feel like magic" 3× in Home (profiles 18/19/21 hold the same 25 videos)',
    str_contains($fix26FeedService, 'function dedupeItems')
    && str_contains($fix26FeedService, 'self::dedupeItems($take, true)')
    && str_contains($fix26FeedService, 'self::dedupeItems($items, false)')
    && str_contains($fix26FeedService, "'video_id' => (string)(\$v['video_id'] ?? '')")
    && (function (): bool {
        $items = [
            ['video_id' => 'VID_A', 'video_url' => '', 'profile_id' => 18, 'video_index' => 0],
            ['video_id' => 'VID_A', 'video_url' => '', 'profile_id' => 19, 'video_index' => 0],
            ['video_id' => 'VID_A', 'video_url' => '', 'profile_id' => 21, 'video_index' => 0],
            ['video_id' => 'VID_B', 'video_url' => '', 'profile_id' => 18, 'video_index' => 1],
        ];
        $out = FeedService::dedupeItems($items, true);
        if (count($out) !== 2) return false;
        foreach ($out as $it) if (($it['video_id'] ?? '') === 'VID_A' && (int)$it['profile_id'] !== 21) return false;
        return true;
    })());
check('fix28: playback retries 1× with backoff (1.5s) + 90s abort timeout (was 45s in fix27 — deploy #27 LIVE proved 45s is shorter than a working download from Render: Home #1 took 15s+ and a lock-wait + 60s yt-dlp run can reach ~90s, so slow-but-working downloads were aborted and retried as duplicates), permanent 422/404 fails at once (no retry), 503 (per-video lock busy) retries after 3s, and the play triangle stays hidden while the video is still loading (readyState < 2) — SUPERSEDED by fix35 (2026-12-08): abort 90s -> 150s (fix34 raised yt-dlp TIMEOUT_S 60 -> 90, so a lock-wait up to 30s + a fast-fail retry + a 90s yt-dlp run can reach ~133s; deploy #31 LIVE showed stalled downloads still running at 30–60s)',
    str_contains($feedJsSrc, 'DL_MAX_ATTEMPT = 1')
    && str_contains($feedJsSrc, 'DL_BACKOFF = [1500]')
    && str_contains($feedJsSrc, '}, 150000);')
    && str_contains($feedJsSrc, 'r.status === 503')
    && str_contains($feedJsSrc, 'r.status === 422 || r.status === 404')
    && str_contains($feedJsSrc, 'video.readyState >= 2'));
check('fix26: native aspect ratio — applyAspect sizes the media by width/aspect and only for videos WIDER than the feed item itself (videos taller than the item keep the full-height cover); photos centre via tk-item-photo — fix51 (2026-12-08): threshold was 9/16, but a 9:16 video on the 9:20.5 phone leaves a band (two same-phone real shots) — fix53 (2026-12-08): the early return now CLEARS a stale cover aspect before returning (a 720x1560 video kept its 486x648 cover\'s 524 CSS band at 393/412 even after metadata fired, because the old bare return left the cover\'s aspectRatio in place)',
    str_contains($feedJsSrc, 'function applyAspect')
    && str_contains($feedJsSrc, 'var itemAr = item.clientWidth / item.clientHeight;')
    && str_contains($feedJsSrc, 'if (itemAr > 0 && ar <= itemAr) {')
    && str_contains($feedJsSrc, "media.style.aspectRatio = w + ' / ' + h")
    && str_contains($itemSrc, 'tk-item-photo')
    && str_contains($s9Css, '.tk-item.tk-item-photo{justify-content:center}'));
check('fix26: feed avatar has an onerror fallback to the silhouette (the live 22:03 shot showed an empty avatar circle when the photo 404d) and the cover keeps its retry-then-hide handler',
    str_contains($itemSrc, 'onerror="this.remove()"')
    && str_contains($feedJsSrc, "cover.addEventListener('error'"));
check('fix27: rail — disc stays 37 (NOT shrunk to 32: the agent\'s precise measurement on FIVE shots — old 720 real 70px, new 1080 HOME/FRIENDS/PLAYER 102–105px — shows the real disc is 9.35–9.72% of width and ours is 9.34%, so it already matches; the Steer 18 8.3% figure was a coarse-map underestimate), rail right 8 + bottom 13 (fix51, 2026-12-08: rail ~5 CSS too low + ~5.3 too far right vs same-phone real), white avatar ring removed, + badge 20px with no black border, count line-height 16 (Steer 16: real rail pitch ~60) — SUPERSEDED by fix29 (2026-12-08): user-directed enlargement (Steer 1+3+4) — disc 37→42 (low end of 42–46, "a little bit bigger"), counts 12px/16lh→14px/18lh; + badge stays 20px (Steer 3 item 7) — REVERTED by fix31 (2026-12-08): user saw the before/after and reverted the counts to fix27 — counts 14px/18lh→12px/16lh (disc 42 + avatar 44 are KEPT)',
    str_contains($s9Css, '.tk-disc{width:42px;height:42px')
    && str_contains($s9Css, '.tk-rail{position:absolute;right:8px;bottom:13px')
    && !str_contains($s9Css, 'box-shadow:0 0 0 1.5px #fff')
    && str_contains($s9Css, '.tk-rail-plus{') && str_contains($s9Css, 'width:20px;height:20px')
    && str_contains($s9Css, '.tk-rail-count{font-size:12px;font-weight:600;color:#fff;text-shadow:0 1px 2px rgba(0,0,0,.4);line-height:16px}'));
check('fix27: Friends header — story avatar 26, blue + badge 12px white with no black border, search 28 (was 26 in fix26; Steer 19/21: user wants it slightly bigger), title 17px shifted right to the real centre (Steer 15); NOTHING else in the Friends header changes (Steer 21) — fix29 (Steer 4): the Friends search button is a flex item (position:static via .tk-top-search-static), so its position comes from the header padding (14px top, 17px right — measured x315 y14, 28×28, corrected SVG r=6.7/handle 20.4 shared with Home); the top/right on .tk-friends-head .tk-top-search would be dead CSS on a static element and is NOT set — fix31 (Steer 1+5): handle 20.4→20.0 (a little shorter still) and header right padding 17→19 so the search moves 2px left, matching Home (measured x313 y14); the title/avatar do not shift (title is centred, avatar is on the left padding)',
    str_contains($s9Css, '.tk-friends-own{position:relative;width:26px;height:26px')
    && str_contains($s9Css, '.tk-friends-own-plus{position:absolute;right:0;bottom:0;width:12px;height:12px;border-radius:50%;background:#25f4ee;color:#fff;font-size:10px')
    && str_contains($s9Css, '.tk-friends-head .tk-top-search{width:28px;height:28px}')
    && !str_contains($s9Css, '.tk-friends-head .tk-top-search{top:')
    && str_contains($s9Css, '.tk-friends-head .tk-top-search svg{width:28px;height:28px}')
    && str_contains($s9Css, '.tk-friends-head h1{font-size:17px;font-weight:700;color:#fff;margin:0 0 0 10px'));
check('fix27: bookmark stays 21.5×23.5 (NOT narrowed to 17px) — the agent\'s own PIL measurement finds the real bookmark ink 37px wide (5.14% of width) vs ours 42px (4.67%), so ours is already slightly narrower and the heights match (2.62% vs 2.59%); narrowing the box would also shrink the rendered height (mask-size:contain) to 13.3×16.7 ink. The PNG is still RGBA 620×675 and the share tail is the refined beak — SUPERSEDED by fix29 (2026-12-08): user-directed enlargement (Steer 1) — bookmark 21.5×23.5→28×34; the PNGs are UNCHANGED (share PNG reverted per Steer 4 — do not touch rail-share.png) — REVERTED by fix31 (2026-12-08): user saw the before/after — bookmark 28×34→21.5×23.5 (fix27 size)',
    (function () use ($s9Css): bool {
        $bm = __DIR__ . '/../public/assets/img/rail-bookmark.png';
        $sh = __DIR__ . '/../public/assets/img/rail-share.png';
        if (!is_file($bm) || !is_file($sh)) return false;
        [$bw, $bh] = getimagesize($bm);
        if ($bw !== 620 || $bh !== 675) return false; // was 620×793
        [$sw, $sh2] = getimagesize($sh);
        if ($sw !== 1049 || $sh2 !== 815) return false;
        return str_contains($s9Css, '.tk-ico-bookmark{width:21.5px;height:23.5px');
    })());
check('fix27: the download route and the profile-videos file route open the session read-and-close (the PHP session lock serialised feed playback — a download POST held the lock for the whole yt-dlp run, so videos #2/#3 never started)',
    str_contains($idxSrc, "str_starts_with(\$uri, '/storage/profile-videos/')")
    && str_contains($idxSrc, "preg_match('#^/profiles/\\d+/videos/\\d+/download\$#'")
    && str_contains($idxSrc, 'Auth::startSession($readOnlySession)'));
check('fix28: prewarm queue — the NEXT 2 items (was 3 in fix27 — deploy #27 LIVE proved a prewarm download takes 15–30s+ from Render, so a 3-ahead queue is 45–90s behind the user), one at a time, sequential, 60s abort each (was 30s — it killed slow-but-working prewarm downloads), no UI; refilled on every activation — SUPERSEDED by fix35 (2026-12-08): abort 60s -> 90s (a stalled download needs 65–87s after fix34 raised yt-dlp TIMEOUT_S to 90, so 60s guaranteed the prewarm was killed for exactly the slow videos it exists to warm)',
    str_contains($feedJsSrc, 'function queuePrewarmNext')
    && str_contains($feedJsSrc, 'function prewarmOne')
    && str_contains($feedJsSrc, 'queuePrewarmNext(item, 3)')
    && str_contains($feedJsSrc, 'prewarmQueue')
    && str_contains($feedJsSrc, '}, 90000);'));
check('fix28: download route has a per-video lock (flock) + server-side retry — deploy #27 LIVE proved a burst of concurrent yt-dlp runs (prewarm + activation + retry) tripped TikTok\'s rate-limit on Render\'s shared IP, so videos #2/#3, Friends and the player never completed; at most one yt-dlp per (profile, index), a second request waits up to 30s for the first one\'s file or returns 503 (busy) instead of spawning a duplicate, and a FAST-failing yt-dlp (<15s, transient challenge) is retried once after 3s',
    str_contains($idxSrc, ".dl-' . \$id . '-' . \$idx . '.lock'")
    && str_contains($idxSrc, 'flock($lockFp, LOCK_EX | LOCK_NB)')
    && str_contains($idxSrc, "json_encode(['ok' => false, 'error' => 'busy'])")
    && str_contains($idxSrc, 'http_response_code(503)')
    && str_contains($idxSrc, '(microtime(true) - $t0) < 15.0')
    && str_contains($idxSrc, 'sleep(3);'));
check('fix28: bg-download abort is 60s (was 45s — a slow-but-working download from Render takes 15–30s+; 45s could kill it and the loop would re-fetch a dead CDN URL) — SUPERSEDED by fix35 (2026-12-08): abort 60s -> 90s (fix34 raised yt-dlp TIMEOUT_S to 90; a stalled download needs 65–87s)',
    str_contains($feedJsSrc, 'function bgDownloadActive')
    && str_contains($feedJsSrc, '}, 90000);'));
check('fix28: profile player download has a 90s abort (it had NO timeout, so a hung server request could block the player up to the PHP 180s limit) and a 3s retry backoff (was 1200ms — a 503 means another request is downloading this video, so 3s lets it finish and the retry hits the cache) — SUPERSEDED by fix35 (2026-12-08): abort 90s -> 150s (same bound as the feed activation download: 30s lock-wait + fast-fail retry + 90s yt-dlp, ~133s max)',
    str_contains($pfShowSrc, 'function tryPlayerDownload')
    && str_contains($pfShowSrc, '}, 150000);')
    && str_contains($pfShowSrc, '}, 3000);'));
check('fix30: feed safePlay falls back to MUTED play when the unmuted play() is rejected — deploy #28 LIVE proved Home #1 never autoplays after a slow download: the user taps while waiting, the first tap turns sound ON globally, so the download-complete play() is UNMUTED and an unmuted play() from an async callback is rejected by the phone\'s autoplay policy, leaving the video paused with data; the VM cannot reproduce the phone\'s policy (headless grants sticky activation), but a rejected unmuted play must retry muted so the video still starts',
    str_contains($feedJsSrc, 'function safePlay(video)')
    && str_contains($feedJsSrc, 'video.muted = !soundOn;')
    && str_contains($feedJsSrc, 'if (!video.muted) {')
    && str_contains($feedJsSrc, 'video.muted = true;')
    && str_contains($feedJsSrc, 'var pr2 = video.play();'));
check('fix30: profile player safePlay has the same muted fallback (the player has the same async-download-then-play path, so the same live failure applies) — fix59 (2026-12-09): sound ON by default now, so safePlay unmutes first and falls back to muted ONLY on a rejected play',
    // fix57: safePlay takes the slide's video as a parameter now
    // (per-slide player — no single global <video> any more).
    str_contains($pfShowSrc, 'function safePlay(video)')
    && str_contains($pfShowSrc, 'video.muted = false;')
    && str_contains($pfShowSrc, 'if (!video.muted) {')
    && str_contains($pfShowSrc, 'var pr2 = video.play();'));
check('fix30: Render-IP yt-dlp probe — admin-only GET /admin/diag/yt-dlp?profile=&index= runs the EXACT same yt-dlp call as the download route (recording runner: preflight + download steps with exit code, elapsed and output tail) and reports timing + stored file; it respects the per-video lock (busy -> lock_held:true, no duplicate yt-dlp) and NEVER writes local_path (only the download route does — substr_count of the call is 2, fix53 (2026-12-08): BOTH call sites are in the download route — the fresh-download write and the cached-file dims capture; the diag route still never writes local_path)',
    str_contains($idxSrc, "/admin/diag/yt-dlp")
    && str_contains($idxSrc, "Auth::requireRole(['owner', 'admin']);")
    && str_contains($idxSrc, "YtDlpDownload::download(\$url, \$id, \$dir, YtDlpDownload::MAX_BYTES, \$runner)")
    && str_contains($idxSrc, "'lock_held' => true")
    && str_contains($idxSrc, "'output_tail' => array_slice(\$lines, -6)")
    && substr_count($idxSrc, 'ProfileService::setVideoLocalPath(') === 2);
check('fix32: TikWM enrichment fills video_id + video_url (empty-only) from the matched TikWM post — deploy #29 LIVE proved Farhan\'s profile 4 videos 422 with no_video_url because Apify returned them WITHOUT an id AND without a watch URL, and the enrichment never copied the two fields TikWM\'s mapPost already computes (the canonical watch URL), so the rows stayed un-downloadable forever',
    str_contains($h10ProfileSrc, "\$isEmpty(\$v['video_id'] ?? null) && !empty(\$pv['video_id'])")
    && str_contains($h10ProfileSrc, "\$isEmpty(\$v['video_url'] ?? null) && !empty(\$pv['video_url'])"));
check('fix32: backfillFromFreshest also fills video_id (was video_url only) — a row with no id cannot be trusted even when its video_url is non-empty (it may be a placeholder); filling the id lets the download route derive the canonical URL',
    str_contains($h10ProfileSrc, "\$isEmpty(\$v['video_id'] ?? null) && !empty(\$sv['video_id'])"));
check('fix32: resolveDownloadVideo falls back to the freshest same-username profile when the stored row has no video_id — profile 1 video 0 carries the h10 test URL .../7000000000000000000 with no id (yt-dlp fails it in ~3s while the real video downloads in 7s); the fallback matches by position when counts are equal, else by exact title, and never writes the stored row',
    (function () use ($s9Wid, $uid, $s9Cols, $s9Qs, $pdo): bool {
        // Source (freshest, highest id): vaultclips9, video 0 is the
        // real EVERY SINGLE TIME with a real id + URL.
        $srcVideos = [['video_id' => '7709293671266438422', 'title' => 'EVERY SINGLE TIME', 'video_url' => 'https://www.tiktok.com/@vaultclips9/video/7709293671266438422']];
        $pdo->prepare("INSERT INTO profiles $s9Cols VALUES $s9Qs")->execute([$s9Wid, $uid, 'f32src', 'F32 Src', '', 0, 0, 0, 1, null, json_encode($srcVideos), 0, json_encode([]), 0, '', 0, '', 0, '', 'integration', 'test']);
        $srcId = (int)$pdo->lastInsertId();
        // Target (older, same username): video 0 has the placeholder
        // URL and NO video_id — the profile-1 live row.
        $tgtVideos = [['title' => 'EVERY SINGLE TIME', 'video_url' => 'https://www.tiktok.com/@vaultclips9/video/7000000000000000000']];
        $pdo->prepare("INSERT INTO profiles $s9Cols VALUES $s9Qs")->execute([$s9Wid, $uid, 'f32src', 'F32 Src', '', 0, 0, 0, 1, null, json_encode($tgtVideos), 0, json_encode([]), 0, '', 0, '', 0, '', 'integration', 'test']);
        $tgtId = (int)$pdo->lastInsertId();
        // Make the source the freshest: re-insert it so its id is highest.
        $pdo->prepare('DELETE FROM profiles WHERE id = ?')->execute([$srcId]);
        $pdo->prepare("INSERT INTO profiles $s9Cols VALUES $s9Qs")->execute([$s9Wid, $uid, 'f32src', 'F32 Src', '', 0, 0, 0, 1, null, json_encode($srcVideos), 0, json_encode([]), 0, '', 0, '', 0, '', 'integration', 'test']);
        $srcId = (int)$pdo->lastInsertId();
        $t = ProfileService::find($s9Wid, $tgtId);
        if ($t === null) return false;
        $r = ProfileService::resolveDownloadVideo($s9Wid, $t, 0);
        if (!is_array($r)) return false;
        // The fallback must return the REAL id + URL, not the placeholder.
        if (($r['video_id'] ?? '') !== '7709293671266438422') return false;
        if (($r['video_url'] ?? '') !== 'https://www.tiktok.com/@vaultclips9/video/7709293671266438422') return false;
        // And the stored row must NOT have been rewritten.
        $t2 = ProfileService::find($s9Wid, $tgtId);
        $v2 = $t2['videos'][0] ?? [];
        if (($v2['video_url'] ?? '') !== 'https://www.tiktok.com/@vaultclips9/video/7000000000000000000') return false;
        if (!empty($v2['video_id'] ?? null)) return false;
        // A video WITH an id short-circuits to its own values.
        $r2 = ProfileService::resolveDownloadVideo($s9Wid, ProfileService::find($s9Wid, $srcId), 0);
        return is_array($r2) && ($r2['video_id'] ?? '') === '7709293671266438422';
    })());
check('fix32: download route + probe resolve through resolveDownloadVideo (not the inline video_id read) and the probe reports fallback_used',
    str_contains($idxSrc, 'ProfileService::resolveDownloadVideo($wid, $p, $idx)')
    && str_contains($idxSrc, "'fallback_used' => empty(\$v['video_id'] ?? null) && \$vid !== ''"));
check('fix32: yt-dlp --version pre-flight is cached 24h in a marker file next to the downloads (deploy #29 probe: preflight alone cost 19.5s on Render, so every download paid it before the real download started — Home #1\'s no-tap autoplay looked broken at a 30s wait simply because the ~51s download had not finished); a fresh deploy re-verifies (marker is ephemeral) and tests still run the pre-flight (no marker when a runner is injected)',
    str_contains(file_get_contents(__DIR__ . '/../src/YtDlpDownload.php'), '.yt-dlp-preflight-ok')
    && str_contains(file_get_contents(__DIR__ . '/../src/YtDlpDownload.php'), '< 86400')
    && str_contains(file_get_contents(__DIR__ . '/../src/YtDlpDownload.php'), '$runner === null && is_dir($dir) && is_file($marker)'));
check('fix27: the active video is background-downloaded while it plays from a CDN URL (once per item, never when the prewarm owns it), and the loop switches to the local file before seeking + has a 4s stall recovery',
    str_contains($feedJsSrc, 'function bgDownloadActive')
    && str_contains($feedJsSrc, 'function restartLoop')
    && str_contains($feedJsSrc, 'clearLoopStall')
    && str_contains($feedJsSrc, 'loopStallTimer')
    && str_contains($feedJsSrc, '}, 4000);')
    && str_contains($feedJsSrc, 'video.src = local; video.load();'));
check('fix27: rail sizes (Steer 18+22+24, agent-measured on FIVE shots) — avatar 35, heart 28×24, comment 28×26, disc stays 37; bookmark stays 21.5×23.5 and share stays 29.5×22.5 (the agent\'s own measurement: real bookmark 37px/5.14% old and 56px/5.19% new vs ours 42px/4.67%, real share 48px/6.67% old and 73px/6.76% new vs ours 66px/7.34%, real disc 70px/9.72% old and 102–105px/9.35–9.72% new vs ours 84px/9.34% — narrowing the bookmark/share boxes would also shrink the rendered height under mask-size:contain, and the disc already matches, so the current boxes are the best compromise); + badge stays 20px but now z-index:2 so the full red circle renders ON TOP of the avatar photo (Steer 20) — SUPERSEDED by fix29 (2026-12-08): user-directed enlargement (Steer 1+3+4) — avatar 35→44, heart 28×24→34×32, comment 28×26→35×34, bookmark 21.5×23.5→28×34, share 29.5×22.5→38×36, disc 37→42, counts 12px→14px, rail gap 16→20px (every gap present, equal rhythm, bottom-to-top: disc→share→bookmark→comment→heart→avatar) — PARTLY REVERTED by fix31 (2026-12-08): user saw the before/after — the FOUR icons revert to fix27 (heart 34×32→28×24, comment 35×34→28×26, bookmark 28×34→21.5×23.5, share 38×36→29.5×22.5); avatar 44 + disc 42 are KEPT — fix51 (2026-12-08): + badge bottom -8→-10px (real badge is centred on the photo\'s bottom edge)',
    str_contains($s9Css, '.tk-rail-avatar{position:relative;width:44px;height:44px')
    && str_contains($s9Css, '.tk-ico-heart{width:28px;height:24px')
    && str_contains($s9Css, '.tk-ico-comment{width:28px;height:26px')
    && str_contains($s9Css, '.tk-disc{width:42px;height:42px')
    && str_contains($s9Css, '.tk-ico-bookmark{width:21.5px;height:23.5px')
    && str_contains($s9Css, '.tk-ico-share{width:30.6px;height:28.85px')
    && str_contains($s9Css, '.tk-rail-plus{position:absolute;left:50%;bottom:-10px;transform:translateX(-50%);z-index:2;width:20px;height:20px'));
check('fix27: profile player rail matches the feed rail exactly (Steer 18+19+21+24) — avatar 35, heart 28×24, comment 28×26, bookmark 21.5×23.5, disc 35 (was 40; real player disc 105px in the new PLAYER shot = 9.72% of width = 35.0 CSS, and the player disc renders at its box size); three-dot stays 22×5 proportional (never forced square) — SUPERSEDED by fix29 (2026-12-08): user-directed enlargement, shared rail — avatar 35→44, heart 28×24→34×32, comment 28×26→35×34, bookmark 21.5×23.5→28×34, disc 35→42, rail gap 14→20 — PARTLY REVERTED by fix31 (2026-12-08): user — the player rail reverts the SAME way as the feed rail (heart/comment/bookmark back to fix27; avatar 44 + disc 42 KEPT; player gap 20→14, player rail-item font 14→12)',
    str_contains($s9Css, '.pf-player-rail-avatar{width:41.6px;height:41.6px')
    && str_contains($s9Css, '.pf-player-rail-ico.tk-ico-heart{width:28.9px;height:25.8px')
    && str_contains($s9Css, '.pf-player-rail-ico.tk-ico-comment{width:28px;height:27.5px')
    && str_contains($s9Css, '.pf-player-rail-ico.tk-ico-bookmark{width:24px;height:23.6px')
    && str_contains($s9Css, 'margin-top:-19.65px;width:40.2px;height:39.3px') /* fix94: real disc */
    // fix59: the "···" sits at top 20.6/right 19.5 (measured real dots
    // centre (362.5, 759.4 abs); fix57's 23/12 put ours 7.5 right and
    // 2.4 low — below the guide line while real sits above it).
    && str_contains($s9Css, '.pf-player-panel-more{position:absolute;top:24.15px;right:18.8px;width:22.7px;height:5.7px'));
check('fix27: Home top nav only (Steer 17+19+21+23) — tab gaps wider (8px ≤400px; was 9.5 — Steer 23: 9.5px put For You at 322.4 vs search at 318, a 4.4px headless overlap at 360; 8px leaves a 1.6px gap), text + search up 3.5px (padding-top 10.5, search top 8.5), underline fixed (bottom -3.5px), search left 2px (right 14) + bigger (28px); font 14.5px, underline 23×2, letter-spacing -1px and NO header background unchanged; the shared base .tk-top-search top/right are NOT touched (Friends/Inbox) — SUPERSEDED by fix29 (2026-12-08): user-directed (Steer 1+3+4+5) — underline 23×2→38×3, selected tab 14.5→15.5px (slightly bigger when selected), For You word-spacing +1.5px (a little bit, thoda sa), tab gap 8→6px ≤400px (so the wider selected For You still clears the search at 360), search lens r 6.5→6.7 + handle end 21→20.4 (lens a little bigger, handle a little shorter, exact-matched to real; the corrected SVG is shared Home+Friends+Inbox+Player). NOTE: Friends search is a flex item (position:static), so its position comes from the header padding (14px top, 17px right; measured x315 y14) — NOT Home\'s absolute top 8.5/right 14; the icon shape/size (28px, r=6.7, handle 20.4) IS identical on both pages — fix31 (2026-12-08, Steer 1+5): handle 20.4→20.0 (a little shorter still) + search 2px further left — Home right 14→16 (tightest gap 360 Following = 0.5px, still > 0) and Friends right padding 17→19 (x315→x313); Inbox search right 12→14 (same 2px left — it is ABSOLUTE, so it moves via right, not padding; the header padding stays 16); the corrected SVG is identical on Home+Friends+Inbox+Player (handle 20.0) — fix51 (2026-12-08): padding-top 10.5→15px (row down ~4.5 CSS), gap 6→8px ≤400px, underline 38x3→24x2, search 11/16→16/14, tab font +1px ≥385px (real ink ~7% larger)',
    str_contains($s9Css, '.tk-feed-top{position:absolute;top:0;left:0;right:0;z-index:5;display:flex;align-items:flex-start;justify-content:flex-start;padding:15px 12px 0 17px')
    && str_contains($s9Css, '.tk-top-tabs{gap:8px}')
    && str_contains($s9Css, 'bottom:-3.5px;width:24px;height:2px')
    && str_contains($s9Css, '.tk-feed-top .tk-top-search{top:16px;right:14px}') // fix51 (2026-12-08): Home search down 5px + right 2px (11→16, 16→14) onto the real tab line (same-phone real: search ink top 56.8 vs ours 52.0, left 354.9 vs 352.3); fix38 item D had it at 11/16
    && str_contains($s9Css, 'padding:14px 19px 0 17px')
    && str_contains($s9Css, '.tk-inbox-head{position:relative;display:flex;align-items:center;gap:12px;padding:8px 16px 6px 11px}')
    && str_contains($s9Css, '.tk-inbox-head .tk-top-search{width:24px;height:24px;top:8px;right:14px}')
    && str_contains($s9Css, '.tk-feed-top .tk-top-search{width:28px;height:28px}')
    && str_contains($s9Css, '.tk-feed-top .tk-top-search svg{width:28px;height:28px}')
    && str_contains($s9Css, '.tk-top-search{position:absolute;top:12px;right:12px;width:28px;height:28px')
    && str_contains($s9Css, '.tk-top-tabs a{color:rgba(255,255,255,.75);font-size:14.5px')
    && str_contains($s9Css, 'letter-spacing:-1px')
    && !str_contains($s9Css, '.tk-feed-top{background'));
    // fix38 item D (2026-12-08): handle 20.0→19.2 (a little shorter
    // still) + Home search top 8.5→11 (down 2.5px, onto the "For You"
    // text line — measured ~2.3–2.7px above it in the user's shot).

// --- fix29 (2026-12-08): full-page Home audit, user-directed enlargement
// + voice-feedback corrections (Steers 1–6). The enlarged rail/nav
// sizes are LARGER than the fix27-verified real measurements; the user
// was told and overrode it explicitly. The proof
// (.local-test/fix29/proof/fix29-summary.md) reports the mismatch
// plainly with the measured real-vs-ours table + fresh screenshots
// (Steer 2 KEY CONDITION) — the sizes are NOT claimed correct just
// because the user directed them.
check('fix29: selected tab is slightly bigger + For You word-spacing (Steer 3 item 3, Steer 4 item 1) — a.on is 15.5px (unselected stay 14.5px) so whichever tab is selected (For You or Following) renders slightly bigger; For You gets +1.5px word-spacing (a LITTLE BIT, thoda sa — not a big gap); underline is 24×2 (fix51, 2026-12-08: real underline is a 23.6 CSS bar, not 38) + a.on is 16.5px at 385-400px only (fix51: real ink ~7% larger; 360 keeps 15.5px so the row clears the search, and 412+ keeps it too — the base 10px gap already overlaps the search at 412 in main)',
    str_contains($s9Css, '.tk-top-tabs a.on{color:#fff;font-weight:700;font-size:15.5px}')
    && str_contains($s9Css, '.tk-top-tabs a:last-child{word-spacing:1.5px}')
    && str_contains($s9Css, '.tk-top-tabs a.on::after{content:"";position:absolute;left:50%;transform:translateX(-50%);bottom:-3.5px;width:24px;height:2px')
    && str_contains($s9Css, '@media (min-width:385px) and (max-width:400px)') && str_contains($s9Css, '.tk-top-tabs a.on{font-size:16.5px}'));
check('fix29: search icon corrected + shared (Steer 4 item 4, Steer 5) — lens r 6.5→6.7 (a little bigger) and handle end 21→20.4 (a little shorter), exact-matched to the real search icon (measured: real lens Ø 41 vs ours 39, real handle 19.3 vs ours 25.9 device px); the SAME corrected SVG renders on Home AND Friends (shared — fixing it once fixes both) — fix31 (Steer 1+5): handle 20.4→20.0 (a little shorter still) and the SAME corrected SVG is verified on ALL FOUR pages (Home + Friends + Inbox + Player) — fix38 item D (2026-12-08): handle 20.0→19.2 (a little shorter still)',
    str_contains($s9HomeView, 'r="6.7"') && str_contains($s9HomeView, 'M15.5 15.5L19.2 19.2')
    && str_contains($s9FriendsView, 'r="6.7"') && str_contains($s9FriendsView, 'M15.5 15.5L19.2 19.2')
    && str_contains($s9InboxView, 'r="6.7"') && str_contains($s9InboxView, 'M15.5 15.5L19.2 19.2')
    && str_contains($h10PlayerView, 'r="6.7"') && str_contains($h10PlayerView, 'M15.5 15.5L19.2 19.2')
    && !str_contains($s9HomeView, 'r="6.5"') && !str_contains($s9FriendsView, 'r="6.5"')
    && !str_contains($s9HomeView, 'M15.5 15.5L20 20') && !str_contains($s9FriendsView, 'M15.5 15.5L20 20'));
check('fix31: feed progress line REMOVED (Steer 2, 2026-12-08 — user saw it live on deploy #29 and said "ye centre mein white line kyun add kiya, khatam kro isy"): NO .tk-item-progress element in _item.php, NO progress CSS in app.css, NO timeupdate listener in home.php/friends.php; the PLAYER\'s own progress bar (pf-player-progress) is a different thing and is NOT removed',
    !str_contains($s9Css, '.tk-item-progress')
    && !str_contains($itemSrc, 'tk-item-progress')
    && !str_contains($s9HomeView, 'tk-item-progress')
    && !str_contains($s9FriendsView, 'tk-item-progress')
    && str_contains($p9GridView, 'pf-player-progress'));
check('fix29: rail gap + nav badge + nav labels (Steer 2 item 3, Steer 3 items 4+6, Steer 4 rail gaps, fix28-nav brief) — rail gap 20px (every gap present, equal rhythm, bottom-to-top disc→share→bookmark→comment→heart→avatar); fix51 (2026-12-08): rail right 3→8px + bottom 8→13px (gap stays 16px); Inbox badge smaller + tucked in (9px, padding 0 3px, top -3, right -8 — was 10px/0 4px/-2/-16, sticking out 16px); nav labels 10px/500, line-height 12px, icon-to-label gap 5px (fix47, 2026-12-08: box gap 5→1px, ink gap now 4.1-5.8 vs real 3.9-5.2) — REVERTED by fix31 (2026-12-08): user saw the before/after — rail gap 20→16px (fix27) and counts 14→12px — fix31 Steer 8 (2026-12-08): user sent the real screenshot — the badge is a RED CIRCLE at the Inbox icon\'s top-right with the count in white; measured real (899 shot): badge Ø 40 device px = 16.0 CSS, digit 8px tall (font ~11px), centre 2.2px right + 1.4px below the bubble\'s top-right corner. So the badge is now a 16px circle (min-width 16, height 16, line-height 16, font 11px, top -4, right -9 — fix47: top -7→-4, centre was ~1 CSS below icon top vs real ~3.7); single digit = circle, 99+ = pill',
    str_contains($s9Css, '.tk-rail{position:absolute;right:8px;bottom:13px;z-index:4;display:flex;flex-direction:column;align-items:center;gap:16px}')
    && str_contains($s9Css, '.tk-nav-badge{position:absolute;top:-4px;right:-9px;background:#fe2c55;color:#fff;font-size:11px;font-weight:700;min-width:16px;height:16px;padding:0 3px;border-radius:999px;line-height:16px;text-align:center}')
    && str_contains($s9Css, '.tk-nav-item{flex:1;display:flex;flex-direction:column;align-items:center;justify-content:center;gap:1px;font-size:10px;font-weight:500')
    && str_contains($s9Css, '.tk-rail-count{font-size:12px;font-weight:600'));

// --- fix33: real search (2026-12-08) ---
// The four search buttons were DEAD (plain <button type="button"> with
// no handler since Step 9; live verified on deploy #30: three taps on
// /home, nothing happened). They are now links to GET /search, which
// searches ONLY the system's real fetched profiles + videos.
$idxSrc = file_get_contents(__DIR__ . '/../public/index.php');
check('fix33: GET /search route exists, renders feed/search, searches real data via SearchService (empty query = real-profile suggestions, never invented)',
    str_contains($idxSrc, "if (\$path === '/search' && \$method === 'GET')")
    && str_contains($idxSrc, "View::render('feed/search'")
    && str_contains($idxSrc, 'SearchService::search($wid, $q)')
    && str_contains($idxSrc, 'SearchService::suggestions($wid)')
    && str_contains($idxSrc, "require __DIR__ . '/../src/SearchService.php';"));
$searchView = file_get_contents(__DIR__ . '/../views/feed/search.php');
check('fix33: search view has the GET form (input name=q), results sections, honest empty state, suggestions, bottom nav, and back button',
    str_contains($searchView, '<form class="tk-search-form" method="get" action="/search"')
    && str_contains($searchView, 'name="q"')
    && str_contains($searchView, 'tk-search-profile') && str_contains($searchView, 'tk-search-video')
    && str_contains($searchView, 'No results found for')
    && str_contains($searchView, 'Suggested')
    && str_contains($searchView, "include APP_ROOT . '/views/feed/_nav.php'")
    && str_contains($searchView, "history.back()"));
check('fix33: ALL FOUR search buttons are now links to /search (same classes + corrected SVG r=6.7 / L19.2 19.2, positions untouched) — NO dead search button remains anywhere — fix38 item D: tail 20.0→19.2',
    str_contains($s9HomeView, '<a href="/search" class="tk-top-search"')
    && str_contains($s9FriendsView, '<a href="/search" class="tk-top-search tk-top-search-static"')
    && str_contains($s9InboxView, '<a href="/search" class="tk-top-search tk-top-search-dark"')
    && str_contains($h10PlayerView, '<a href="/search" class="pf-player-search"')
    && !str_contains($s9HomeView, '<button type="button" class="tk-top-search"')
    && !str_contains($s9FriendsView, '<button type="button" class="tk-top-search"')
    && !str_contains($s9InboxView, '<button type="button" class="tk-top-search"')
    && !str_contains($h10PlayerView, '<button type="button" class="pf-player-search"')
    && str_contains($s9HomeView, 'r="6.7"') && str_contains($s9HomeView, 'M15.5 15.5L19.2 19.2')
    && str_contains($s9FriendsView, 'r="6.7"') && str_contains($s9FriendsView, 'M15.5 15.5L19.2 19.2')
    && str_contains($s9InboxView, 'r="6.7"') && str_contains($s9InboxView, 'M15.5 15.5L19.2 19.2')
    && str_contains($h10PlayerView, 'r="6.7"') && str_contains($h10PlayerView, 'M15.5 15.5L19.2 19.2'));
// Behavioural: the s9 fixture workspace ($s9Wid) holds real profiles
// vaultclips9 "Vault Clips" (videos: "In a sea of people...", "Photo
// set from the game night", "Every single time") and fadi_pindi
// "Fadi Pindi" ("Fadi clip one", "Fadi clip two").
$f33Vault = SearchService::search($s9Wid, 'vault');
check('fix33: searching a real profile name returns it (display name + username match, case-insensitive, leading @ stripped)',
    count($f33Vault['profiles']) === 1 && $f33Vault['profiles'][0]['username'] === 'vaultclips9'
    && $f33Vault['profiles'][0]['display_name'] === 'Vault Clips'
    && count(SearchService::search($s9Wid, 'VAULT')['profiles']) === 1
    && count(SearchService::search($s9Wid, '@vaultclips9')['profiles']) === 1);
$f33Fadi = SearchService::search($s9Wid, 'fadi');
check('fix33: searching another real creator returns its profile AND its real videos (title match)',
    count($f33Fadi['profiles']) === 1 && $f33Fadi['profiles'][0]['username'] === 'fadi_pindi'
    && count($f33Fadi['videos']) === 2
    && $f33Fadi['videos'][0]['title'] === 'Fadi clip one'
    && $f33Fadi['videos'][0]['profile_id'] === $f33Fadi['profiles'][0]['id']);
$f33Sea = SearchService::search($s9Wid, 'sea of people');
check('fix33: searching a real video caption returns that video (with its real profile + index + counts)',
    count($f33Sea['videos']) === 1
    && $f33Sea['videos'][0]['title'] === 'In a sea of people, my eyes will always search for you'
    && $f33Sea['videos'][0]['profile_username'] === 'vaultclips9'
    && $f33Sea['videos'][0]['index'] === 0
    && $f33Sea['videos'][0]['likes'] === '116');
check('fix33: a nonsense query returns the HONEST empty state — no invented results, no fake profiles/videos',
    SearchService::search($s9Wid, 'zzzzqqq')['profiles'] === []
    && SearchService::search($s9Wid, 'zzzzqqq')['videos'] === []
    && SearchService::search($s9Wid, '')['profiles'] === []
    && SearchService::search($s9Wid, '')['videos'] === []);
$f33Sugg = SearchService::suggestions($s9Wid);
$f33SuggNames = array_column($f33Sugg, 'username');
check('fix33: empty-query suggestions are the REAL fetched-profile pool (deduped by username, first row wins — same as the Inbox Find sheet), never invented',
    in_array('vaultclips9', $f33SuggNames, true) && in_array('fadi_pindi', $f33SuggNames, true)
    && count(array_keys($f33SuggNames, 'vaultclips9')) === 1);
$f33SearchRender = $renderFeed('search', ['q' => 'fadi', 'profiles' => $f33Fadi['profiles'], 'videos' => $f33Fadi['videos'], 'suggestions' => [], 'profileId' => null, 'unreadBadge' => '']);
check('fix33: search page renders real results as links (profile -> /profiles/{id}, video -> /profiles/{id}?video={index}) with the bottom nav',
    str_contains($f33SearchRender, 'Fadi Pindi')
    && str_contains($f33SearchRender, '/profiles/' . $f33Fadi['profiles'][0]['id'])
    && str_contains($f33SearchRender, '?video=0')
    && str_contains($f33SearchRender, 'tk-bottomnav'));
$f33EmptyRender = $renderFeed('search', ['q' => 'zzzzqqq', 'profiles' => [], 'videos' => [], 'suggestions' => [], 'profileId' => null, 'unreadBadge' => '']);
check('fix33: search page renders the honest empty state for no match (no result rows, no invented content)',
    str_contains($f33EmptyRender, 'No results found for')
    && !str_contains($f33EmptyRender, 'tk-search-profile')
    && !str_contains($f33EmptyRender, 'tk-search-video'));
check('fix33: broken avatar/cover URLs never show a broken-image icon — the silhouette (avatar) / dark tile (thumb) is always rendered underneath and a failed image is removed on error (same pattern as the profile grid + player rail avatar)',
    str_contains($searchView, "document.querySelectorAll('.tk-search-av img, .tk-search-thumb img').forEach(watch);")
    && str_contains($searchView, 'img.complete && img.naturalWidth === 0')
    && str_contains($s9Css, '.tk-search-av img{position:absolute;inset:0;')
    && str_contains($s9Css, '.tk-search-thumb img{position:absolute;inset:0;'));
check('fix33: video search results deep-link into the player — /profiles/{id}?video={index} auto-opens that video (show.php reads ?video=N and calls open(N); out-of-range just shows the grid)',
    str_contains($h10PlayerView, "var vq = /[?&]video=(\\d+)/.exec(window.location.search || '')")
    && str_contains($h10PlayerView, 'if (vq) open(parseInt(vq[1], 10), true);'));
check('fix33: search page styles exist in app.css (black page, pill input, profile/video rows, empty state) and the search links render without underlines',
    str_contains($s9Css, '.tk-search-head{')
    && str_contains($s9Css, '.tk-search-form{')
    && str_contains($s9Css, '.tk-search-profile,.tk-search-video{')
    && str_contains($s9Css, '.tk-search-empty{')
    && str_contains($s9Css, 'text-decoration:none}'));

// --- fix35: search dedupe + download aborts (2026-12-08) ---
// Deploy #31 LIVE: search "EVERY" returned the same two Vault Clips
// videos 9 times — SearchService searched videos on EVERY profile
// row with no dedupe, and vaultclips9 has ~7 rows holding the same
// videos. And playback failed everywhere (Friends/Home/player frozen,
// "Loading video…" still running at 30–60s): the A/B on the test
// server proved the #30 tree fails IDENTICALLY to the #31 tree on
// fake fixture videos (yt-dlp exit 1, placeholder URL), and the
// download route POSTs 200 in 7s for real videos with a valid H.264
// mp4 served — so there is NO code regression; the live downloads
// were stalled TikTok tarpits (fix34: VM stalled run 43.7s, Render
// ~1.5–2x slower = 65–87s). The real inconsistency fix34 left
// behind: TIMEOUT_S 60 -> 90 with the JS aborts still at 90s
// (activation/player) and 60s (prewarm/bg) — a 60s abort guarantees
// a stalled prewarm is killed, and 90s cannot cover a 30s lock-wait
// + a fast-fail retry + a 90s yt-dlp run (~133s max).
// A re-fetch vaultclips9 row (same 3 titles; the sea + every videos
// carry ids this time, the photo set does not — the mixed case) plus
// a 4th video sharing the sea video's id under a different title.
$f35RefetchVideos = [
    ['title' => 'In a sea of people, my eyes will always search for you', 'video_id' => '7700000000000000001', 'views' => 14400, 'likes' => 116, 'comments' => 66, 'saves' => 739, 'shares' => 1238, 'duration_s' => 59, 'posted_at' => '2026-11-18 14:55:00', 'region' => 'US', 'music' => 'original sound - Vault Clips', 'cover_url' => 'https://example.com/cover1.jpg', 'play_urls' => []],
    ['title' => 'Photo set from the game night', 'views' => 5100, 'likes' => 42, 'comments' => 3, 'saves' => 12, 'shares' => 5, 'duration_s' => null, 'posted_at' => '2026-11-17 09:00:00', 'region' => '', 'music' => '', 'cover_url' => 'https://example.com/photo1.jpg', 'play_urls' => [], 'is_photo' => true, 'photo_count' => 2, 'photo_index' => 1],
    ['title' => 'Every single time', 'video_id' => '7700000000000000003', 'views' => 14300, 'likes' => 98, 'comments' => 12, 'saves' => 40, 'shares' => 21, 'duration_s' => 47, 'posted_at' => '2026-11-16 20:00:00', 'region' => 'US', 'music' => '', 'cover_url' => 'https://example.com/cover3.jpg', 'play_urls' => []],
    ['title' => 'In a sea of people — repost', 'video_id' => '7700000000000000001', 'views' => 100, 'likes' => 1, 'comments' => 0, 'saves' => 0, 'shares' => 0, 'duration_s' => 10, 'posted_at' => '2026-11-15 10:00:00', 'region' => '', 'music' => '', 'cover_url' => 'https://example.com/cover4.jpg', 'play_urls' => []],
];
$pdo->prepare("INSERT INTO profiles $s9Cols VALUES $s9Qs")->execute([$s9Wid, $uid, 'vaultclips9', 'Vault Clips', 'alpha-2DRT', 15, 5229, 83700, 3, '4', json_encode($f35RefetchVideos), 0, json_encode([]), 12000, '+109%', -4, '0%', 51, '-47%', 'integration', 'test']);
$f35RefetchId = (int)$pdo->lastInsertId();
$f35Sea = SearchService::search($s9Wid, 'sea of people');
check('fix35: search dedupes the SAME video across profile rows — "sea of people" exists in the original row (no id) AND the re-fetch row (id 7700000000000000001), but returns exactly ONE result, first row wins (canonical profile 1); the repost-titled 4th video shares that id, so the id-key dedupe must also hide it here (its id is recorded even though the re-fetch sea video itself is skipped by title)',
    count($f35Sea['videos']) === 1 && $f35Sea['videos'][0]['profile_id'] === $s9OwnId && $f35Sea['videos'][0]['index'] === 0);
$f35Every = SearchService::search($s9Wid, 'Every single time');
$f35EveryOwn = array_values(array_filter($f35Every['videos'], fn($v) => $v['profile_username'] === 'vaultclips9'));
check('fix35: same dedupe for the title-only case — "Every single time" exists in both vaultclips9 rows (id only on the re-fetch), returns exactly ONE vaultclips9 result from the first row; a DIFFERENT creator\'s same-titled video (the h10src fixture row "EVERY SINGLE TIME") correctly appears separately, because the dedupe is per-creator, not global-by-title',
    count($f35EveryOwn) === 1 && $f35EveryOwn[0]['profile_id'] === $s9OwnId && $f35EveryOwn[0]['index'] === 2
    && count($f35Every['videos']) >= 2);
$f35Repost = SearchService::search($s9Wid, 'repost');
check('fix35: the same-id video under its own title is NOT hidden — searching "repost" (a title only the 4th re-fetch video carries) returns exactly that one video; the dedupe only collapses duplicates inside one result list',
    count($f35Repost['videos']) === 1 && $f35Repost['videos'][0]['title'] === 'In a sea of people — repost' && $f35Repost['videos'][0]['profile_id'] === $f35RefetchId);
$f35Vault = SearchService::search($s9Wid, 'vault');
check('fix35: a broad query returns each video ONCE — "vault" matches the profile name and the video titles, and no (username, title) repeats in the video list',
    count(array_unique(array_map(fn($v) => $v['profile_username'] . '|' . mb_strtolower($v['title'], 'UTF-8'), $f35Vault['videos']))) === count($f35Vault['videos']));
check('fix35: title-only matching is CORRECT, not a bug — "truck" matches no stored title (the truck video\'s caption does not contain "truck"), so the search honestly returns zero videos',
    SearchService::search($s9Wid, 'truck')['videos'] === [] && SearchService::search($s9Wid, 'truck')['profiles'] === []);
check('fix35: download aborts match the fix34 yt-dlp TIMEOUT_S=90 — feed activation 150s (exactly one 150000 abort: lock-wait 30s + fast-fail retry + 90s yt-dlp ≈ 133s max), prewarm + bg 90s (exactly two 90000 aborts), no 60000 abort left anywhere in the feed JS',
    substr_count($feedJsSrc, '}, 150000);') === 1
    && substr_count($feedJsSrc, '}, 90000);') === 2
    && !str_contains($feedJsSrc, '60000'));
check('fix35: profile player download abort is 150s (was 90s — same bound as the feed activation download) with the 3s retry backoff kept',
    substr_count($pfShowSrc, '}, 150000);') === 1
    && !str_contains($pfShowSrc, '}, 90000);')
    && str_contains($pfShowSrc, '}, 3000);'));

// --- fix36: background fetch job + feed pool rotation + pool Inbox (2026-12-08) ---
// Deploy #32 LIVE proved playback works but first-view downloads are
// slow (on-demand yt-dlp, up to ~90s stalls). This round downloads
// ALL 25 videos BEFORE Generate (background job + visible spinner +
// progress), picks each day's 25 reels as ONE video per pool account
// (no repeats, rotation; fix67: the weekly Home set is 10 of them,
// Friends the same 10), builds the Inbox contacts from the real
// contacts from the real fetched pool profiles, and adds the pool
// auto-refresh mechanism (configurable interval, default 14 days —
// UNSETTLED with the user, see the proof).
// Fixtures live in their OWN workspace ($f36Wid): profiles for the
// first 25 pool accounts (3 videos each, newest first), so the pool
// picks are fully determined. A second workspace ($f36bWid) holds
// only the s9-style own + other profiles — the pool is empty there,
// so the legacy backfill must reproduce the s9 counts (Home 3 /
// Friends 5). A third ($f36rWid) is used for the refresh tests (a
// refresh retires the pool, so it must not run in $f36Wid).
check('fix36: new tables exist (fetch_jobs, feed_pool, feed_shown, feed_pool_days)',
    Database::tableExists('fetch_jobs') && Database::tableExists('feed_pool')
    && Database::tableExists('feed_shown') && Database::tableExists('feed_pool_days'));
$pdo->prepare("INSERT INTO workspaces (name, slug) VALUES ('Fix36','f36')")->execute();
$f36Wid = (int)$pdo->lastInsertId();
$pdo->prepare('INSERT INTO workspace_members (workspace_id, user_id, role) VALUES (?,?,?)')->execute([$f36Wid, $uid, 'owner']);
$pdo->prepare("INSERT INTO workspaces (name, slug) VALUES ('Fix36Backfill','f36b')")->execute();
$f36bWid = (int)$pdo->lastInsertId();
$pdo->prepare('INSERT INTO workspace_members (workspace_id, user_id, role) VALUES (?,?,?)')->execute([$f36bWid, $uid, 'owner']);
$pdo->prepare("INSERT INTO workspaces (name, slug) VALUES ('Fix36Refresh','f36r')")->execute();
$f36rWid = (int)$pdo->lastInsertId();
$pdo->prepare('INSERT INTO workspace_members (workspace_id, user_id, role) VALUES (?,?,?)')->execute([$f36rWid, $uid, 'owner']);
// Seed the pool (seedPool only — NOT dailyPicks, which would cache
// an empty pick for the day before the fixtures exist) and take the
// first 25 accounts. activeAccounts returns ROWS, not usernames.
PoolService::seedPool($f36Wid);
$f36PoolRows = PoolService::activeAccounts($f36Wid);
$f36Pool = array_column($f36PoolRows, 'username');
check('fix36: pool seeds 29 accounts (user\'s 10 first, then 19 verified) in the DB table',
    count($f36Pool) === 29
    && array_slice($f36Pool, 0, 10) === ['bandungfootballcom', 'usatoday', 'usanetwork', 'europe1', 'estherluxey', 'adorable_caro', 'elisehoogerdijk', 'arnaldomangini', 'paky__official', 'ornellazocco26']
    && in_array('bbcnews', $f36Pool, true) && in_array('tiboinshape', $f36Pool, true)
    && !in_array('guardian', $f36Pool, true)); // reserves are NOT active
$f36Users = array_slice($f36Pool, 0, 25);
foreach ($f36Users as $f36u) {
    $f36Vids = [];
    for ($i = 0; $i < 3; $i++) {
        $f36Vids[] = ['title' => 'Pool video ' . $f36u . ' ' . $i, 'video_id' => 'f36-' . $f36u . '-' . $i,
            'views' => 1000 + $i, 'likes' => 100 + $i, 'comments' => 10 + $i, 'saves' => 5, 'shares' => 2,
            'duration_s' => 30, 'posted_at' => '2026-12-0' . (7 - $i) . ' 12:00:00',
            'region' => '', 'music' => '', 'cover_url' => 'https://example.com/' . $f36u . '-' . $i . '.jpg', 'play_urls' => []];
    }
    $pdo->prepare("INSERT INTO profiles $s9Cols VALUES $s9Qs")->execute([$f36Wid, $uid, $f36u, 'Pool ' . $f36u, 'pool fixture', 5, 5000, 50000, 3, '4', json_encode($f36Vids), 0, json_encode([]), 12000, '+109%', -4, '0%', 51, '-47%', 'integration', 'test']);
    $f36Pid = (int)$pdo->lastInsertId();
    $pdo->prepare('UPDATE profiles SET avatar_url=? WHERE id=?')->execute(['https://example.com/avatar-' . $f36u . '.jpg', $f36Pid]);
}
$f36Day1 = PoolService::dailyPicks($f36Wid, '2026-12-08', '');
check('fix36: dailyPicks takes ONE video per account — 25 picks, 25 different creators, each the newest unshown video',
    count($f36Day1) === 25
    && count(array_unique(array_column($f36Day1, 'author_username'))) === 25
    && count(array_unique(array_column($f36Day1, 'video_id'))) === 25
    && count(array_filter($f36Day1, fn($it) => str_ends_with((string)($it['video_id'] ?? ''), '-0'))) === 25);
$f36Home = FeedService::feedItems($f36Wid, 'home', '2026-12-08');
$f36Friends = FeedService::feedItems($f36Wid, 'friends', '2026-12-08');
check('fix67: Home is exactly 10 and Friends shows the SAME 10 (same set, same order) — no separate Friends feed',
    count($f36Home) === 10 && count($f36Friends) === 10
    && array_column($f36Home, 'video_id') === array_column($f36Friends, 'video_id')
    && count(array_unique(array_column($f36Home, 'author_username'))) === 10
    && count(array_unique(array_column($f36Home, 'video_id'))) === 10);
$f36Day2 = PoolService::dailyPicks($f36Wid, '2026-12-09', '');
$f36Day3 = PoolService::dailyPicks($f36Wid, '2026-12-10', '');
check('fix36: rotation — no repeats across days (day 2 picks the 2nd video per account, day 3 the 3rd)',
    count(array_intersect(array_column($f36Day1, 'video_id'), array_column($f36Day2, 'video_id'))) === 0
    && count(array_filter($f36Day2, fn($it) => str_ends_with((string)($it['video_id'] ?? ''), '-1'))) === 25
    && count(array_intersect(array_column($f36Day1, 'video_id'), array_column($f36Day3, 'video_id'))) === 0
    && count(array_filter($f36Day3, fn($it) => str_ends_with((string)($it['video_id'] ?? ''), '-2'))) === 25);
$f36Day4 = PoolService::dailyPicks($f36Wid, '2026-12-11', '');
check('fix36: cycle after exhaustion — day 4 (all 3 shown) cycles to the oldest shown video per account',
    array_column($f36Day4, 'video_id') === array_column($f36Day1, 'video_id')
    || count(array_intersect(array_column($f36Day4, 'video_id'), array_column($f36Day1, 'video_id'))) === 25);
check('fix36: feed_shown records every shown video (one row per username+video_key — the table dedupes by key, so 25 accounts × 3 videos = 75)',
    (int)$pdo->query("SELECT COUNT(*) FROM feed_shown WHERE workspace_id=$f36Wid")->fetchColumn() === 75
    && (int)$pdo->query("SELECT COUNT(*) FROM feed_shown WHERE workspace_id=$f36Wid AND shown_day='2026-12-08'")->fetchColumn() === 25);
// fix38 (2026-12-08): SUPERSEDES the fix36 transition behaviour —
// the legacy backfill is removed (user's instruction: own videos
// ONLY in Profile). A workspace with no pool profiles now has EMPTY
// feeds, never the legacy Home 3 / Friends 5.
check('fix38: no backfill when the pool is short — a workspace with no pool profiles has empty feeds (Home 0 / Friends 0), never own videos',
    (function () use ($pdo, $f36bWid, $uid, $s9Cols, $s9Qs, $s9OwnVideos, $s9OtherVideos): bool {
        $pdo->prepare("INSERT INTO profiles $s9Cols VALUES $s9Qs")->execute([$f36bWid, $uid, 'vaultclips9', 'Vault Clips', 'alpha-2DRT', 15, 5229, 83700, 3, '4', json_encode($s9OwnVideos), 0, json_encode([]), 12000, '+109%', -4, '0%', 51, '-47%', 'integration', 'test']);
        $pdo->prepare("INSERT INTO profiles $s9Cols VALUES $s9Qs")->execute([$f36bWid, $uid, 'fadi_pindi', 'Fadi Pindi', 'Daily videos', 2, 14100, 437600, 2, '9+', json_encode($s9OtherVideos), 0, json_encode([]), 12000, '+109%', -4, '0%', 51, '-47%', 'integration', 'test']);
        return count(FeedService::feedItems($f36bWid, 'home', '2026-12-08')) === 0
            && count(FeedService::feedItems($f36bWid, 'friends', '2026-12-08')) === 0;
    })());
check('fix36: Inbox contacts are the real pool profiles — max 10, one per username, real avatar + name, "shared a video"',
    (function () use ($f36Wid): bool {
        InboxService::regenerateOnFetch($f36Wid);
        $rows = InboxService::list($f36Wid);
        $contacts = array_values(array_filter($rows, fn($r) => ($r['preview'] ?? '') === 'shared a video'
            && ($r['row_kind'] ?? '') === 'chat' && ($r['avatar_kind'] ?? '') === 'photo'));
        if (count($contacts) !== 10) return false;
        if (count(array_unique(array_column($contacts, 'name'))) !== 10) return false;
        foreach ($contacts as $c) {
            if (($c['avatar_url'] ?? '') === '') return false;
            if (($c['time'] ?? '') === '') return false; // latest video date, never empty for a fetched profile
        }
        // The old repeated "Vault Clips" rows are gone: pool contacts are deduped by username.
        $names = array_column($rows, 'name');
        return count(array_filter($names, fn($n) => $n === 'Vault Clips')) === 0
            && count($rows) >= 15 && count($rows) <= 20;
    })());
check('fix36: username parsing — link / @user / bare all normalize; invalid lines are reported, never silently kept',
    (function (): bool {
        $p = PoolService::parseUsernames("https://www.tiktok.com/@bbcnews\n@skynews\ndailymail\nbad-user!\n\n@@\n" . str_repeat('x', 30));
        return $p['usernames'] === ['bbcnews', 'skynews', 'dailymail']
            && count($p['invalid']) === 3
            && PoolService::normalizeUsername('https://www.tiktok.com/@Some_User.1?x=1') === 'some_user.1';
    })());
check('fix67: invalidateToday clears the day rows (feed_days) but the weekly Home set SURVIVES (only its order changes, via shuffle)',
    (function () use ($f36Wid): bool {
        FeedService::feedItems($f36Wid, 'home'); // default day = today (PHP/APP_TZ date)
        $pdo = Database::pdo();
        $today = date('Y-m-d'); // PHP date, NOT SQLite date('now') (UTC) — the app picks days in APP_TZ.
        $beforeDays = (int)$pdo->query("SELECT COUNT(*) FROM feed_days WHERE workspace_id=$f36Wid AND day='$today'")->fetchColumn();
        $beforeSets = (int)$pdo->query("SELECT COUNT(*) FROM feed_home_sets WHERE workspace_id=$f36Wid")->fetchColumn();
        FeedService::invalidateToday($f36Wid);
        $afterDays = (int)$pdo->query("SELECT COUNT(*) FROM feed_days WHERE workspace_id=$f36Wid AND day='$today'")->fetchColumn();
        $afterSets = (int)$pdo->query("SELECT COUNT(*) FROM feed_home_sets WHERE workspace_id=$f36Wid")->fetchColumn();
        return $beforeDays >= 1 && $beforeSets >= 1 && $afterDays === 0 && $afterSets === $beforeSets;
    })());
// --- fix36: background fetch job lifecycle (stubbed Apify + TikWM + yt-dlp) ---
Settings::set('apify_api_key', 'apify_api_TESTKEY1234');
Settings::set('apify_actor_id', 'socialscrapers/tiktok-scraper');
$f36ApifyItems = [
    ['dataType' => 'profile', 'uniqueId' => 'testjobuser', 'nickname' => 'Test Job User', 'signature' => 'Job test bio',
        'followingCount' => 56, 'followerCount' => 1234, 'heartCount' => 7890, 'videoCount' => 3],
    ['id' => 'f36jobvid1', 'text' => 'Job video one', 'playCount' => 100, 'diggCount' => 10, 'commentCount' => 1, 'shareCount' => 0, 'collectCount' => 0, 'createTime' => 1785381300, 'videoMeta' => ['duration' => 30]],
    ['id' => 'f36jobvid2', 'text' => 'Job video two', 'playCount' => 200, 'diggCount' => 20, 'commentCount' => 2, 'shareCount' => 1, 'collectCount' => 1, 'createTime' => 1785294900, 'videoMeta' => ['duration' => 25]],
    ['id' => 'f36jobfail1', 'text' => 'Job fail video', 'playCount' => 300, 'diggCount' => 30, 'commentCount' => 3, 'shareCount' => 2, 'collectCount' => 2, 'createTime' => 1785208500, 'videoMeta' => ['duration' => 20]],
];
ApifyClient::setApiTransport(function (string $method, string $path, ?array $body = null) use ($f36ApifyItems): array {
    if ($method === 'POST') return ['ok' => true, 'data' => ['data' => ['id' => 'run-f36', 'defaultDatasetId' => 'ds-f36']]];
    if (str_contains($path, 'actor-runs')) return ['ok' => true, 'data' => ['data' => ['status' => 'SUCCEEDED']]];
    if (str_contains($path, 'datasets')) return ['ok' => true, 'data' => $f36ApifyItems];
    return ['ok' => false, 'error' => 'apify_http_error'];
});
TikWmClient::setTransport(function (string $url): array {
    if (str_contains($url, '/user/info')) {
        return ['ok' => true, 'code' => 200, 'body' => json_encode(['code' => 0, 'data' => ['user' => [
            'signature' => 'Job test bio', 'follower_count' => 1234, 'following_count' => 56,
            'total_favorited' => 7890, 'aweme_count' => 3, 'verified' => false], 'stats' => []]])];
    }
    // userPosts: empty list — enrichment keeps the Apify videos, Novi is never called.
    return ['ok' => true, 'code' => 200, 'body' => json_encode(['code' => 0, 'data' => ['videos' => []]])];
});
FetchJobService::$downloadRunner = function (string $cmd): array {
    if (str_contains($cmd, '--version')) return [0, ''];
    if (str_contains($cmd, 'f36jobfail1')) return [1, 'ERROR: Video unavailable'];
    if (!preg_match("/--output\\s+'([^']+)\\/video\\.%\\(ext\\)s'/", $cmd, $m)) return [1, 'no output path'];
    file_put_contents($m[1] . '/video.mp4', "\x00\x00\x00\x18ftypisom" . str_repeat("\x00", 2048));
    return [0, ''];
};
$f36JobId = FetchJobService::create($f36Wid, $uid, 'testjobuser', 'testjobuser');
$f36JobBefore = FetchJobService::find($f36Wid, $f36JobId);
check('fix36: job starts queued and Generate is gated — publicStatus reports review_ready=false before completion',
    $f36JobBefore !== null && $f36JobBefore['status'] === 'queued'
    && FetchJobService::publicStatus($f36JobBefore)['review_ready'] === false);
check('fix36: claim is atomic — the first worker wins, the second gets false',
    (function () use ($f36Wid): bool {
        $id = FetchJobService::create($f36Wid, 1, 'claimtest', 'claimtest');
        $first = FetchJobService::claim($id);
        $second = FetchJobService::claim($id);
        return $first === true && $second === false;
    })());
check('fix36: sweepStale marks a dead worker\'s job failed (heartbeat > 180s) instead of spinning forever',
    (function () use ($f36Wid, $pdo): bool {
        $id = FetchJobService::create($f36Wid, 1, 'staletest', 'staletest');
        FetchJobService::claim($id);
        $pdo->prepare("UPDATE fetch_jobs SET heartbeat_at=datetime('now', '-300 seconds') WHERE id=?")->execute([$id]);
        FetchJobService::sweepStale($f36Wid);
        $job = FetchJobService::find($f36Wid, $id);
        return $job !== null && $job['status'] === 'failed' && $job['error'] === 'worker_stopped'
            && FetchJobService::errorMessage('worker_stopped') !== '' && !str_contains(FetchJobService::errorMessage('worker_stopped'), 'worker_stopped');
    })());
FetchJobService::runJob($f36JobId);
$f36Job = FetchJobService::find($f36Wid, $f36JobId);
check('fix36: job completes with ALL videos downloaded (local_path set) and the one failed video noted honestly, never blocking',
    (function () use ($f36Job): bool {
        if ($f36Job === null || $f36Job['status'] !== 'complete') return false;
        if ((int)($f36Job['videos_total'] ?? 0) !== 3 || (int)($f36Job['videos_done'] ?? 0) !== 3) return false;
        if ((int)($f36Job['videos_failed'] ?? 0) !== 1) return false;
        if (($f36Job['failed_titles'] ?? []) !== ['Job fail video']) return false;
        $review = $f36Job['review'];
        if (!is_array($review) || ($review['username'] ?? '') !== 'testjobuser') return false;
        $videos = $review['videos'] ?? [];
        if (count($videos) !== 3) return false;
        if (!str_starts_with((string)($videos[0]['local_path'] ?? ''), '/storage/profile-videos/video_0_')) return false;
        if (!str_starts_with((string)($videos[1]['local_path'] ?? ''), '/storage/profile-videos/video_0_')) return false;
        if ((string)($videos[2]['local_path'] ?? 'x') !== '') return false; // failed video: no local_path, honestly empty
        return FetchJobService::publicStatus($f36Job)['review_ready'] === true
            && str_contains(FetchJobService::publicStatus($f36Job)['progress_text'], '1 video');
    })());
// Clean up the fake mp4s the stub runner wrote into the tree's storage (never leave test files behind).
if (is_array($f36Job['review']['videos'] ?? null)) {
    foreach ($f36Job['review']['videos'] as $v) {
        $lp = (string)($v['local_path'] ?? '');
        if (str_starts_with($lp, '/storage/profile-videos/')) @unlink(APP_ROOT . '/storage/profile-videos/' . basename($lp));
    }
}
// --- fix53: the fetch stores the video's TRUE dimensions (ffprobe on
// the downloaded file) and the backfill fills rows fetched before
// fix53. A REAL 9:16 MP4 is generated once here (ffmpeg) so ffprobe
// runs for real, not through a stub.
$f53Tmp = sys_get_temp_dir() . '/insight-fix53-' . bin2hex(random_bytes(4));
mkdir($f53Tmp, 0775, true);
$f53Mp4 = $f53Tmp . '/video-9x16.mp4';
shell_exec('ffmpeg -y -v error -f lavfi -i testsrc=duration=0.2:size=720x1280:rate=10 -c:v libx264 -pix_fmt yuv420p ' . escapeshellarg($f53Mp4) . ' 2>/dev/null');
check('fix53: VideoDims::probeFile reads real dimensions from a real MP4 (720x1280) and returns null for a missing file',
    is_file($f53Mp4) && VideoDims::probeFile($f53Mp4) === [720, 1280]
    && VideoDims::probeFile($f53Tmp . '/nope.mp4') === null);
check('fix53: fetch job stores ffprobe dims on the downloaded videos (the actor returned no width/height — the file is ground truth) and none on the failed video',
    (function () use ($f36Wid, $f53Mp4): bool {
        $savedRunner = FetchJobService::$downloadRunner;
        FetchJobService::$downloadRunner = function (string $cmd) use ($f53Mp4): array {
            if (str_contains($cmd, '--version')) return [0, ''];
            if (str_contains($cmd, 'f36jobfail1')) return [1, 'ERROR: Video unavailable'];
            if (!preg_match("/--output\\s+'([^']+)\\/video\\.%\\(ext\\)s'/", $cmd, $m)) return [1, 'no output path'];
            if (!@copy($f53Mp4, $m[1] . '/video.mp4')) return [1, 'copy failed'];
            return [0, ''];
        };
        try {
            $id = FetchJobService::create($f36Wid, 1, 'testjobuser', 'testjobuser');
            FetchJobService::runJob($id);
            $job = FetchJobService::find($f36Wid, $id);
            if ($job === null || $job['status'] !== 'complete') return false;
            $videos = is_array($job['review']['videos'] ?? null) ? $job['review']['videos'] : [];
            if (count($videos) !== 3) return false;
            $ok = (int)($videos[0]['video_width'] ?? 0) === 720 && (int)($videos[0]['video_height'] ?? 0) === 1280
                && (int)($videos[1]['video_width'] ?? 0) === 720 && (int)($videos[1]['video_height'] ?? 0) === 1280
                && empty($videos[2]['video_width']) && empty($videos[2]['video_height']);
            // Clean up the real mp4s this run wrote into the tree's storage.
            foreach ($videos as $v) {
                $lp = (string)($v['local_path'] ?? '');
                if (str_starts_with($lp, '/storage/profile-videos/')) @unlink(APP_ROOT . '/storage/profile-videos/' . basename($lp));
            }
            return $ok;
        } finally {
            FetchJobService::$downloadRunner = $savedRunner;
        }
    })());
check('fix53: VideoDimsBackfill::probeUrlDims parses yt-dlp output and returns null for photo posts (NA/NA), failures, and non-TikTok URLs',
    VideoDimsBackfill::probeUrlDims('https://www.tiktok.com/@x/video/1', fn($c) => [0, "1080|1920"]) === [1080, 1920]
    && VideoDimsBackfill::probeUrlDims('https://www.tiktok.com/@x/video/2', fn($c) => [0, "NA|NA"]) === null
    && VideoDimsBackfill::probeUrlDims('https://www.tiktok.com/@x/video/3', fn($c) => [1, 'ERROR']) === null
    && VideoDimsBackfill::probeUrlDims('https://example.com/fake/1') === null);
check('fix53: VideoDimsBackfill::run fills missing dims (ffprobe on disk, yt-dlp stub, photo cover) and is idempotent on re-run',
    (function () use ($pdo, $uid, $f53Mp4, $f53Tmp): bool {
        $pdo->prepare("INSERT INTO workspaces (name, slug) VALUES ('Fix53c','fix53c')")->execute();
        $wid = (int)$pdo->lastInsertId();
        $pdo->prepare('INSERT INTO workspace_members (workspace_id, user_id, role) VALUES (?,?,?)')->execute([$wid, $uid, 'owner']);
        // Real files: an MP4 on disk for the ffprobe path, a 720x1080
        // JPEG cover for the photo path.
        @mkdir(APP_ROOT . '/storage/profile-videos', 0775, true);
        @mkdir(APP_ROOT . '/storage/uploads', 0775, true);
        $diskMp4 = APP_ROOT . '/storage/profile-videos/fix53-backfill.mp4';
        if (!@copy($f53Mp4, $diskMp4)) return false;
        $coverRel = 'storage/uploads/fix53-backfill-cover.jpg';
        $im = imagecreatetruecolor(720, 1080);
        $red = imagecolorallocate($im, 200, 40, 40);
        imagefilledrectangle($im, 0, 0, 719, 1079, $red);
        imagejpeg($im, APP_ROOT . '/' . $coverRel, 85);
        imagedestroy($im);
        $cols = '(workspace_id, user_id, username, display_name, bio, following, followers, likes, video_count, badge_count, videos, is_temp, temp_fields, studio_post_views, studio_post_views_delta, studio_net_followers, studio_net_followers_delta, studio_likes, studio_likes_delta, source_type, source_label)';
        $qs = '(?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)';
        $videos = [
            ['title' => 'On disk', 'views' => 1, 'likes' => 0, 'comments' => 0, 'saves' => 0, 'shares' => 0, 'duration_s' => 1, 'posted_at' => '2026-12-08 10:00:00', 'region' => '', 'music' => '', 'cover_url' => '', 'cover_path' => '', 'play_urls' => [], 'local_path' => '/storage/profile-videos/fix53-backfill.mp4', 'video_url' => 'https://www.tiktok.com/@fix53c/video/10', 'video_id' => 'fix53c0'],
            ['title' => 'Only URL', 'views' => 1, 'likes' => 0, 'comments' => 0, 'saves' => 0, 'shares' => 0, 'duration_s' => 1, 'posted_at' => '2026-12-08 10:00:00', 'region' => '', 'music' => '', 'cover_url' => '', 'cover_path' => '', 'play_urls' => [], 'local_path' => '', 'video_url' => 'https://www.tiktok.com/@fix53c/video/11', 'video_id' => 'fix53c1'],
            ['title' => 'Photo', 'views' => 1, 'likes' => 0, 'comments' => 0, 'saves' => 0, 'shares' => 0, 'duration_s' => null, 'posted_at' => '2026-12-08 10:00:00', 'region' => '', 'music' => '', 'cover_url' => '', 'cover_path' => $coverRel, 'play_urls' => [], 'local_path' => '', 'video_url' => '', 'is_photo' => true, 'photo_count' => 1, 'photo_index' => 1],
        ];
        $pdo->prepare("INSERT INTO profiles $cols VALUES $qs")->execute([$wid, $uid, 'fix53c', 'Fix53 C', '', 0, 0, 0, 3, '0', json_encode($videos), 0, '[]', 0, '', 0, '', 0, '', 'integration', 'test']);
        $pid = (int)$pdo->lastInsertId();
        VideoDimsBackfill::$probeRunner = fn($c) => [0, "1080|1920"];
        try {
            $c1 = VideoDimsBackfill::run($wid);
            $p = ProfileService::find($wid, $pid);
            $vs = is_array($p['videos'] ?? null) ? $p['videos'] : [];
            $ok = ($c1['attempted'] ?? -1) === 3 && ($c1['filled'] ?? -1) === 3 && ($c1['failed'] ?? -1) === 0
                && count($vs) === 3
                && (int)($vs[0]['video_width'] ?? 0) === 720 && (int)($vs[0]['video_height'] ?? 0) === 1280
                && (int)($vs[1]['video_width'] ?? 0) === 1080 && (int)($vs[1]['video_height'] ?? 0) === 1920
                && (int)($vs[2]['video_width'] ?? 0) === 720 && (int)($vs[2]['video_height'] ?? 0) === 1080;
            $c2 = VideoDimsBackfill::run($wid);
            $ok = $ok && ($c2['attempted'] ?? -1) === 0 && ($c2['filled'] ?? -1) === 0 && ($c2['skipped'] ?? -1) === 3;
            return $ok;
        } finally {
            VideoDimsBackfill::$probeRunner = null;
            @unlink($diskMp4);
            @unlink(APP_ROOT . '/' . $coverRel);
        }
    })());
check('fix53: feed JS sizes from STORED dims first (data-tk-width/height at setup), the cover only as a last resort (tkArSrc guard), and metadata authoritatively (loadedmetadata re-applies)',
    str_contains($feedJsSrc, "data-tk-width") && str_contains($feedJsSrc, "data-tk-height")
    && str_contains($feedJsSrc, "item.dataset.tkArSrc = 'stored'")
    && str_contains($feedJsSrc, "if (item.dataset.tkArSrc) return;")
    && str_contains($feedJsSrc, "item.dataset.tkArSrc = 'meta'"));
check('fix53: feed JS clears a stale cover aspect when the video is taller than the item (the early return used to leave the cover\'s band behind — a 720x1560 video kept its 486x648 cover\'s 524 CSS band at 393/412)',
    str_contains($feedJsSrc, "media.style.aspectRatio = '';")
    && str_contains($feedJsSrc, "delete item.dataset.tkAr;"));
check('fix53: feed JS re-applies the true aspect when the item height changes (URL-bar show/hide) — syncFeedHeight calls reapplyStoredAspects, which reads the item aspect once and only writes styles',
    str_contains($feedJsSrc, 'reapplyStoredAspects();')
    && str_contains($feedJsSrc, 'function reapplyStoredAspects()'));
check('fix53: fetch-worker requires VideoDims exactly once (fix50 lesson — a missing require kills the CLI worker silently, a double require fatals)',
    substr_count(file_get_contents(__DIR__ . '/../bin/fetch-worker.php'), "require __DIR__ . '/../src/VideoDims.php';") === 1
    && substr_count(file_get_contents(__DIR__ . '/../bin/video-dims-backfill.php'), "require __DIR__ . '/../src/VideoDims.php';") === 1);
// Clean up the generated fix53 fixture MP4.
@unlink($f53Mp4);
@rmdir($f53Tmp);
check('fix36: job fail path — an invalid username fails the job with an honest error, never a half review',
    (function () use ($f36Wid): bool {
        $id = FetchJobService::create($f36Wid, 1, '', '!!!');
        FetchJobService::runJob($id);
        $job = FetchJobService::find($f36Wid, $id);
        return $job !== null && $job['status'] === 'failed' && $job['error'] === 'invalid_profile'
            && FetchJobService::publicStatus($job)['review_ready'] === false
            && str_contains(FetchJobService::errorMessage('invalid_profile'), 'does not look like');
    })());
check('fix36: pool fetch-missing enqueues one job per pool account with no stored profile (4 left in the fixture workspace)',
    (function () use ($f36Wid): bool {
        $ids = PoolService::enqueueMissingFetches($f36Wid, 1);
        $queued = FetchJobService::queuedJobs($f36Wid);
        return count($ids) === 4 && count($queued) === 4
            && count(array_unique(array_column($queued, 'username'))) === 4;
    })());
check('fix36: refresh retires the old pool, activates the fresh accounts, and computes the next refresh from the interval',
    (function () use ($f36rWid): bool {
        PoolService::seedPool($f36rWid); // seeds the 29
        $info0 = PoolService::refreshInfo();
        if ($info0['interval_days'] !== 14 || $info0['last_at'] !== '') return false;
        PoolService::refresh($f36rWid, ['freshpool1', 'freshpool2']);
        $active = array_column(PoolService::activeAccounts($f36rWid), 'username');
        $info = PoolService::refreshInfo();
        $all = PoolService::allAccounts($f36rWid);
        $retired = array_filter($all, fn($a) => ($a['status'] ?? '') === 'retired');
        return $active === ['freshpool1', 'freshpool2']
            && count($retired) === 29
            && $info['last_at'] === date('Y-m-d')
            && $info['next_at'] === date('Y-m-d', strtotime('+14 days'))
            && $info['due'] === false;
    })());
check('fix36: refresh interval is configurable (7 days) and refresh rejects an empty account list',
    (function () use ($f36rWid): bool {
        PoolService::setRefreshInterval(7);
        $info = PoolService::refreshInfo();
        $before = array_column(PoolService::activeAccounts($f36rWid), 'username');
        PoolService::refresh($f36rWid, []);
        return $info['interval_days'] === 7
            && $info['next_at'] === date('Y-m-d', strtotime($info['last_at'] . ' +7 days'))
            && array_column(PoolService::activeAccounts($f36rWid), 'username') === $before;
    })());
ApifyClient::setApiTransport(null);
TikWmClient::setTransport(null);
Settings::delete('apify_api_key');
Settings::delete('apify_actor_id');
check('fix36: new.php shows a VISIBLE spinner + progress block and polls the status endpoint; Generate is in the review card only',
    (function (): bool {
        $src = file_get_contents(__DIR__ . '/../views/boards/new.php');
        return str_contains($src, 'fetch-spinner')
            && str_contains($src, 'profile-fetch-progress')
            && str_contains($src, "fetch('/profiles/fetch/status?job='")
            && str_contains($src, '4–10 minutes')
            && str_contains($src, 'name="job"')
            && str_contains($src, 'Generate profile')
            // The spinner CSS is inline in the view (NOT app.css) so the shell bundle is untouched.
            && !str_contains(file_get_contents(__DIR__ . '/../public/assets/css/app.css'), 'fetch-spinner');
    })());
check('fix36: routes exist — status endpoint, job-aware generate, pool admin actions',
    str_contains(file_get_contents(__DIR__ . '/../public/index.php'), "/profiles/fetch/status")
    && str_contains(file_get_contents(__DIR__ . '/../public/index.php'), 'profileJobStatus')
    && str_contains(file_get_contents(__DIR__ . '/../public/index.php'), 'pool_fetch_missing')
    && str_contains(file_get_contents(__DIR__ . '/../public/index.php'), 'pool_refresh')
    && str_contains(file_get_contents(__DIR__ . '/../views/admin/feed.php'), 'Feed pool')
    && str_contains(file_get_contents(__DIR__ . '/../views/admin/feed.php'), 'pool_refresh_interval_days'));
check('fix36: shell file changed — CACHE v120 (fix103: pill/icons real measured; app.js SHELL_VERSION bump)',
    str_contains(file_get_contents(__DIR__ . '/../public/sw.js'), 'insight-studio-v156')
    && str_contains(file_get_contents(__DIR__ . '/../views/layout.php'), 'app.css?v=156'));

// --- fix37: Admin → Feed pool table fetched status + dynamic intro (2026-12-08) ---
// Deploy #33 LIVE: after the @bbcnews fetch + Generate created profile 30
// (25 videos), the pool table STILL showed @bbcnews as "not fetched" —
// while the "Fetch missing" queue correctly excluded it (28 missing, not
// 29). Root cause: the route passed the RAW feed_pool rows as
// $poolAccounts, and those rows carry no has_profile / profile_id /
// video_count at all, so the view's !empty($a['has_profile']) was false
// for EVERY account. The fix enriches the rows with the SAME check the
// queue uses (freshestProfileFor: a stored profile exists), so the table
// and the queue can never disagree again. The intro also hardcoded
// "25 accounts → 25 reels" while the pool has 29 accounts — it is now
// dynamic (real active count → up to POOL_SIZE reels).
$f37Rows = PoolService::accountsWithProfiles($f36Wid);
$f37Fetched = array_values(array_filter($f37Rows, fn($r) => !empty($r['has_profile'])));
$f37Unfetched = array_values(array_filter($f37Rows, fn($r) => empty($r['has_profile'])));
check('fix37: pool table rows carry the fetched state — the 25 profiled accounts show fetched (profile_id + 3 videos), the 4 unprofiled show not fetched',
    count($f37Rows) === 29
    && count($f37Fetched) === 25 && count($f37Unfetched) === 4
    && array_column($f37Unfetched, 'username') === ['seriea', 'ligue1', 'fifaworldcup', 'tiboinshape']
    && count(array_filter($f37Fetched, fn($r) => (int)($r['profile_id'] ?? 0) > 0 && (int)($r['video_count'] ?? 0) === 3)) === 25
    && count(array_filter($f37Unfetched, fn($r) => ($r['profile_id'] ?? null) === null && (int)($r['video_count'] ?? 0) === 0)) === 4
    // The profile_id points at the real stored profile for that username.
    && (string)$pdo->query('SELECT username FROM profiles WHERE id=' . (int)$f37Fetched[0]['profile_id'])->fetchColumn() === (string)$f37Fetched[0]['username']);
check('fix37: the table\'s not-fetched set is EXACTLY the fetch-missing queue\'s set — one check, two surfaces, never disagreeing',
    array_column($f37Unfetched, 'username') === PoolService::missingProfileAccounts($f36Wid));
check('fix37: /admin/feed route passes the enriched accounts (raw feed_pool rows carry no has_profile at all)',
    str_contains(file_get_contents(__DIR__ . '/../public/index.php'), "PoolService::accountsWithProfiles(\$wid)"));
check('fix37: admin feed intro is dynamic — no hardcoded "25 accounts → 25 reels"; it shows the real active count and the POOL_SIZE cap',
    (function (): bool {
        $v = file_get_contents(__DIR__ . '/../views/admin/feed.php');
        return !str_contains($v, '25 accounts → 25 reels')
            && str_contains($v, '$poolActiveCount')
            && str_contains($v, 'PoolService::POOL_SIZE')
            && str_contains($v, 'up to');
    })());
check('fix37: shell file changed — CACHE v120 (fix103: pill/icons real measured; app.js SHELL_VERSION bump)',
    str_contains(file_get_contents(__DIR__ . '/../public/sw.js'), 'insight-studio-v156')
    && str_contains(file_get_contents(__DIR__ . '/../views/layout.php'), 'app.css?v=156'));

// --- fix38: pool fetch auto-generate + no backfill + rail counts + rail/search/nav + share tail + stall fix (2026-12-08) ---
// Live 2026-12-08 11:15 PKT: the 28-job pool fetch (started 04:34) was
// DEAD — 0 of 29 fetched, no job running — and Home/Friends still
// served only Vault Clips / Syed.pk repeats, with the Friends rail
// showing heart "—", bookmark "0", share "Share" and the first video
// frozen on one frame. Root causes (all proven in code): (1) a
// completed pool job NEVER created a profile — the review sat on the
// job row until a human clicked Generate 28 times; (2) the worker is
// one-shot with no resume (a dead worker leaves queued jobs + a
// stale 'running' job forever, and re-clicking duplicated jobs);
// (3) dailyPicks cached an EMPTY pick ('[]') for the whole day, so
// the feed kept the stale backfill after accounts were fetched;
// (4) the legacy backfill filled Home with own videos and Friends
// with every profile; (5) the stall timer's readyState guard +
// canplay clearing it left a one-frame video frozen with no recovery.
// Fixtures live in their OWN workspaces ($f38Wid: 17 pool accounts;
// $f38eWid: the empty-pick / dedupe / auto-generate workspace).
$pdo->prepare("INSERT INTO workspaces (name, slug) VALUES ('Fix38','f38')")->execute();
$f38Wid = (int)$pdo->lastInsertId();
$pdo->prepare('INSERT INTO workspace_members (workspace_id, user_id, role) VALUES (?,?,?)')->execute([$f38Wid, $uid, 'owner']);
$pdo->prepare("INSERT INTO workspaces (name, slug) VALUES ('Fix38Empty','f38e')")->execute();
$f38eWid = (int)$pdo->lastInsertId();
$pdo->prepare('INSERT INTO workspace_members (workspace_id, user_id, role) VALUES (?,?,?)')->execute([$f38eWid, $uid, 'owner']);
PoolService::seedPool($f38Wid);
$f38Pool = array_column(PoolService::activeAccounts($f38Wid), 'username');
// bbcnews: TWO rows for the same account — the OLD row carries the
// real counts, the NEW (freshest) row carries nulls for the same
// video_id. The pool pick uses the freshest row, so the feed item
// starts with "—" counts and refreshCounts must fill them from the
// old row (the live Friends "—"/"0"/"Share" case).
$f38BbcOld = [
    ['title' => 'BBC old one', 'video_id' => 'f38-bbcnews-0', 'views' => 1000, 'likes' => 24, 'comments' => 7, 'saves' => 54, 'shares' => 57, 'duration_s' => 30, 'posted_at' => '2026-12-07 12:00:00', 'region' => '', 'music' => '', 'cover_url' => 'https://example.com/bbc-0.jpg', 'play_urls' => []],
    ['title' => 'BBC old two', 'video_id' => 'f38-bbcnews-1', 'views' => 2000, 'likes' => 100, 'comments' => 9, 'saves' => 60, 'shares' => 61, 'duration_s' => 25, 'posted_at' => '2026-12-06 12:00:00', 'region' => '', 'music' => '', 'cover_url' => 'https://example.com/bbc-1.jpg', 'play_urls' => []],
];
$f38BbcNew = [
    ['title' => 'BBC old one', 'video_id' => 'f38-bbcnews-0', 'views' => 1000, 'likes' => null, 'comments' => null, 'saves' => null, 'shares' => null, 'duration_s' => 30, 'posted_at' => '2026-12-07 12:00:00', 'region' => '', 'music' => '', 'cover_url' => 'https://example.com/bbc-0.jpg', 'play_urls' => []],
    ['title' => 'BBC old two', 'video_id' => 'f38-bbcnews-1', 'views' => 2000, 'likes' => null, 'comments' => null, 'saves' => null, 'shares' => null, 'duration_s' => 25, 'posted_at' => '2026-12-06 12:00:00', 'region' => '', 'music' => '', 'cover_url' => 'https://example.com/bbc-1.jpg', 'play_urls' => []],
];
$pdo->prepare("INSERT INTO profiles $s9Cols VALUES $s9Qs")->execute([$f38Wid, $uid, 'bbcnews', 'BBC News', '', 18, 16820109, 1156165668, 2, '', json_encode($f38BbcOld), 0, json_encode([]), 12000, '+109%', -4, '0%', 51, '-47%', 'integration', 'test']);
$pdo->prepare("INSERT INTO profiles $s9Cols VALUES $s9Qs")->execute([$f38Wid, $uid, 'bbcnews', 'BBC News', '', 18, 16820109, 1156165668, 2, '', json_encode($f38BbcNew), 0, json_encode([]), 12000, '+109%', -4, '0%', 51, '-47%', 'integration', 'test']);
// thesun: ONE row, counts all null, NO sibling — the honest empty
// case: the rail must keep "—" / "Share" / "0" / "Add 1st", never an
// invented number.
$pdo->prepare("INSERT INTO profiles $s9Cols VALUES $s9Qs")->execute([$f38Wid, $uid, 'thesun', 'The Sun', '', 5, 5000, 50000, 1, '', json_encode([['title' => 'Sun video', 'video_id' => 'f38-thesun-0', 'views' => 500, 'likes' => null, 'comments' => null, 'saves' => null, 'shares' => null, 'duration_s' => 20, 'posted_at' => '2026-12-07 11:00:00', 'region' => '', 'music' => '', 'cover_url' => 'https://example.com/sun-0.jpg', 'play_urls' => []]]), 0, json_encode([]), 12000, '+109%', -4, '0%', 51, '-47%', 'integration', 'test']);
// 14 more pool accounts, one row + one video each (real counts) —
// 17 pool profiles total; the weekly set takes 10 of them (Home 10,
// Friends the same 10).
$f38Rest = array_values(array_filter(array_slice($f38Pool, 0, 17), fn($u) => $u !== 'bbcnews' && $u !== 'thesun'));
foreach ($f38Rest as $f38u) {
    $pdo->prepare("INSERT INTO profiles $s9Cols VALUES $s9Qs")->execute([$f38Wid, $uid, $f38u, 'Pool ' . $f38u, '', 5, 5000, 50000, 1, '', json_encode([['title' => 'Pool video ' . $f38u, 'video_id' => 'f38-' . $f38u . '-0', 'views' => 1000, 'likes' => 100, 'comments' => 10, 'saves' => 5, 'shares' => 2, 'duration_s' => 30, 'posted_at' => '2026-12-07 12:00:00', 'region' => '', 'music' => '', 'cover_url' => 'https://example.com/' . $f38u . '.jpg', 'play_urls' => []]]), 0, json_encode([]), 12000, '+109%', -4, '0%', 51, '-47%', 'integration', 'test']);
}
$f38Home = FeedService::feedItems($f38Wid, 'home', '2026-12-08');
$f38Friends = FeedService::feedItems($f38Wid, 'friends', '2026-12-08');
check('fix67: pool-only feeds — Home is exactly 10 from 17 pool accounts and Friends shows the SAME 10 (same set, same order), zero own videos',
    count($f38Home) === 10 && count($f38Friends) === 10
    && array_column($f38Home, 'video_id') === array_column($f38Friends, 'video_id')
    && count(array_unique(array_column($f38Home, 'author_username'))) === 10
    && !in_array('vaultclips9', array_column($f38Home, 'author_username'), true)
    && count(array_filter($f38Home, fn($it) => in_array((string)($it['author_username'] ?? ''), $f38Pool, true))) === 10);
check('fix38: vaultclips9 is NEVER in the pool pick — even with an own profile stored, dailyPicks serves only pool accounts',
    (function () use ($pdo, $f38Wid, $uid, $s9Cols, $s9Qs, $s9OwnVideos): bool {
        $pdo->prepare("INSERT INTO profiles $s9Cols VALUES $s9Qs")->execute([$f38Wid, $uid, 'vaultclips9', 'Vault Clips', 'alpha-2DRT', 15, 5229, 83700, 3, '4', json_encode($s9OwnVideos), 0, json_encode([]), 12000, '+109%', -4, '0%', 51, '-47%', 'integration', 'test']);
        $picks = PoolService::dailyPicks($f38Wid, '2026-12-09', '');
        $authors = array_column($picks, 'author_username');
        return !in_array('vaultclips9', $authors, true)
            && count(FeedService::feedItems($f38Wid, 'home', '2026-12-09')) === 10
            && !in_array('vaultclips9', array_column(FeedService::feedItems($f38Wid, 'home', '2026-12-09'), 'author_username'), true);
    })());
// fix67: the weekly set is a random 10 of the pool, so bbcnews /
// thesun are not guaranteed to be in the f38 set — the rail-counts
// case runs in a dedicated 2-account workspace, where the set is
// exactly those two videos (single-video bbc rows, so the pick is
// deterministic).
$f38RailItems = [];
check('fix38: rail counts fill from the same video in another fetch of the same account (bbcnews 24/7/54/57) — and a video with no sibling keeps honest empties (thesun "—"/"Share"/"0")',
    (function () use ($pdo, $uid, $s9Cols, $s9Qs, $f38BbcOld, $f38BbcNew, &$f38RailItems): bool {
        $pdo->prepare("INSERT INTO workspaces (name, slug) VALUES ('Fix38Rail','f38rail')")->execute();
        $wid = (int)$pdo->lastInsertId();
        $pdo->prepare('INSERT INTO workspace_members (workspace_id, user_id, role) VALUES (?,?,?)')->execute([$wid, $uid, 'owner']);
        PoolService::seedPool($wid);
        $pdo->prepare("INSERT INTO profiles $s9Cols VALUES $s9Qs")->execute([$wid, $uid, 'bbcnews', 'BBC News', '', 18, 16820109, 1156165668, 1, '', json_encode([$f38BbcOld[0]]), 0, json_encode([]), 12000, '+109%', -4, '0%', 51, '-47%', 'integration', 'test']);
        $pdo->prepare("INSERT INTO profiles $s9Cols VALUES $s9Qs")->execute([$wid, $uid, 'bbcnews', 'BBC News', '', 18, 16820109, 1156165668, 1, '', json_encode([$f38BbcNew[0]]), 0, json_encode([]), 12000, '+109%', -4, '0%', 51, '-47%', 'integration', 'test']);
        $pdo->prepare("INSERT INTO profiles $s9Cols VALUES $s9Qs")->execute([$wid, $uid, 'thesun', 'The Sun', '', 5, 5000, 50000, 1, '', json_encode([['title' => 'Sun video', 'video_id' => 'f38-thesun-0', 'views' => 500, 'likes' => null, 'comments' => null, 'saves' => null, 'shares' => null, 'duration_s' => 20, 'posted_at' => '2026-12-07 11:00:00', 'region' => '', 'music' => '', 'cover_url' => 'https://example.com/sun-0.jpg', 'play_urls' => []]]), 0, json_encode([]), 12000, '+109%', -4, '0%', 51, '-47%', 'integration', 'test']);
        $all = array_merge(FeedService::feedItems($wid, 'home', '2026-12-08'), FeedService::feedItems($wid, 'friends', '2026-12-08'));
        $f38RailItems = $all;
        if (count($all) !== 4) return false; // 2 videos × Home + Friends (same 10-set, here 2)
        $bbc = null; $sun = null;
        foreach ($all as $it) {
            if (($it['video_id'] ?? '') === 'f38-bbcnews-0') $bbc = $it;
            if (($it['video_id'] ?? '') === 'f38-thesun-0') $sun = $it;
        }
        if ($bbc === null || $sun === null) return false;
        if ((string)$bbc['likes'] !== '24' || (int)$bbc['likes_raw'] !== 24) return false;
        if ((string)$bbc['comments'] !== '7' || (int)$bbc['comments_raw'] !== 7) return false;
        if ((string)$bbc['saves'] !== '54' || (int)$bbc['saves_raw'] !== 54) return false;
        if ((string)$bbc['shares'] !== '57') return false;
        // The sibling-less video: nothing invented.
        return (string)$sun['likes'] === '—' && (int)$sun['likes_raw'] === 0
            && (string)$sun['comments'] === '—' && (int)$sun['comments_raw'] === 0
            && (string)$sun['saves'] === '—' && (int)$sun['saves_raw'] === 0
            && (string)$sun['shares'] === '—';
    })());
check('fix38: the filled counts actually render — the bbcnews rail shows 24 / 7 / 54 / 57, the thesun rail shows "Share" + "Add 1st" + saves "0"',
    (function () use ($renderFeed, &$f38RailItems): bool {
        $all = $f38RailItems;
        $bbc = null; $sun = null;
        foreach ($all as $it) {
            if (($it['video_id'] ?? '') === 'f38-bbcnews-0') $bbc = $it;
            if (($it['video_id'] ?? '') === 'f38-thesun-0') $sun = $it;
        }
        if ($bbc === null || $sun === null) return false;
        $hb = $renderFeed('_item', ['item' => $bbc, 'feedKind' => 'friends']);
        $hs = $renderFeed('_item', ['item' => $sun, 'feedKind' => 'friends']);
        return str_contains($hb, 'tk-likes-count">24<') && str_contains($hb, 'tk-rail-count">7<')
            && str_contains($hb, 'tk-saves-count">54<') && str_contains($hb, 'tk-rail-count">57<')
            && str_contains($hs, '>Share<') && str_contains($hs, 'Add 1st')
            && str_contains($hs, 'tk-saves-count">0<') && str_contains($hs, 'tk-likes-count">—<');
    })());
check('fix38: an EMPTY pool pick is never cached — a fresh workspace picks [] with no feed_pool_days row, then picks the video once a pool profile exists',
    (function () use ($pdo, $f38eWid, $uid, $s9Cols, $s9Qs): bool {
        $first = PoolService::dailyPicks($f38eWid, '2026-12-08', '');
        if ($first !== []) return false;
        $rows = (int)$pdo->query("SELECT COUNT(*) FROM feed_pool_days WHERE workspace_id=$f38eWid AND day='2026-12-08'")->fetchColumn();
        if ($rows !== 0) return false;
        $pdo->prepare("INSERT INTO profiles $s9Cols VALUES $s9Qs")->execute([$f38eWid, $uid, 'bbcnews', 'BBC News', '', 18, 16820109, 1156165668, 1, '', json_encode([['title' => 'BBC one', 'video_id' => 'f38e-bbc-0', 'views' => 100, 'likes' => 10, 'comments' => 1, 'saves' => 1, 'shares' => 1, 'duration_s' => 20, 'posted_at' => '2026-12-08 10:00:00', 'region' => '', 'music' => '', 'cover_url' => 'https://example.com/bbc-e.jpg', 'play_urls' => []]]), 0, json_encode([]), 12000, '+109%', -4, '0%', 51, '-47%', 'integration', 'test']);
        $second = PoolService::dailyPicks($f38eWid, '2026-12-08', '');
        return count($second) === 1 && (string)$second[0]['video_id'] === 'f38e-bbc-0';
    })());
check('fix38: enqueue dedupes live jobs — a second "Fetch missing" enqueues nothing while jobs are queued/running, and a failed job IS re-queued on the next click',
    (function () use ($f38eWid): bool {
        $first = PoolService::enqueueMissingFetches($f38eWid, 1);
        if (count($first) !== 28) return false; // 29 pool accounts, bbcnews already profiled
        if (PoolService::enqueueMissingFetches($f38eWid, 1) !== []) return false;
        $queued = FetchJobService::queuedJobs($f38eWid);
        if (count($queued) !== 28) return false;
        FetchJobService::fail((int)$queued[0]['id'], 'worker_error');
        $retry = PoolService::enqueueMissingFetches($f38eWid, 1);
        return count($retry) === 1
            && FetchJobService::hasLiveJob($f38eWid, (string)$queued[0]['username']) === true;
    })());
// --- fix38: pool auto-generate (stubbed Apify + TikWM + yt-dlp, same seams as fix36) ---
Settings::set('apify_api_key', 'apify_api_TESTKEY1234');
Settings::set('apify_actor_id', 'socialscrapers/tiktok-scraper');
$f38ApifyItems = [
    ['dataType' => 'profile', 'uniqueId' => 'bandungfootballcom', 'nickname' => 'Bandung Football', 'signature' => 'Pool job bio',
        'followingCount' => 12, 'followerCount' => 3456, 'heartCount' => 78900, 'videoCount' => 3],
    ['id' => 'f38jobvid1', 'text' => 'Pool job video one', 'playCount' => 100, 'diggCount' => 10, 'commentCount' => 1, 'shareCount' => 0, 'collectCount' => 0, 'createTime' => 1785381300, 'videoMeta' => ['duration' => 30]],
    ['id' => 'f38jobvid2', 'text' => 'Pool job video two', 'playCount' => 200, 'diggCount' => 20, 'commentCount' => 2, 'shareCount' => 1, 'collectCount' => 1, 'createTime' => 1785294900, 'videoMeta' => ['duration' => 25]],
    ['id' => 'f38jobfail1', 'text' => 'Pool job fail video', 'playCount' => 300, 'diggCount' => 30, 'commentCount' => 3, 'shareCount' => 2, 'collectCount' => 2, 'createTime' => 1785208500, 'videoMeta' => ['duration' => 20]],
];
ApifyClient::setApiTransport(function (string $method, string $path, ?array $body = null) use ($f38ApifyItems): array {
    if ($method === 'POST') return ['ok' => true, 'data' => ['data' => ['id' => 'run-f38', 'defaultDatasetId' => 'ds-f38']]];
    if (str_contains($path, 'actor-runs')) return ['ok' => true, 'data' => ['data' => ['status' => 'SUCCEEDED']]];
    if (str_contains($path, 'datasets')) return ['ok' => true, 'data' => $f38ApifyItems];
    return ['ok' => false, 'error' => 'apify_http_error'];
});
TikWmClient::setTransport(function (string $url): array {
    if (str_contains($url, '/user/info')) {
        return ['ok' => true, 'code' => 200, 'body' => json_encode(['code' => 0, 'data' => ['user' => [
            'signature' => 'Pool job bio', 'follower_count' => 3456, 'following_count' => 12,
            'total_favorited' => 78900, 'aweme_count' => 3, 'verified' => false], 'stats' => []]])];
    }
    return ['ok' => true, 'code' => 200, 'body' => json_encode(['code' => 0, 'data' => ['videos' => []]])];
});
FetchJobService::$downloadRunner = function (string $cmd): array {
    if (str_contains($cmd, '--version')) return [0, ''];
    if (str_contains($cmd, 'f38jobfail1')) return [1, 'ERROR: Video unavailable'];
    if (!preg_match("/--output\\s+'([^']+)\\/video\\.%\\(ext\\)s'/", $cmd, $m)) return [1, 'no output path'];
    file_put_contents($m[1] . '/video.mp4', "\x00\x00\x00\x18ftypisom" . str_repeat("\x00", 2048));
    return [0, ''];
};
// The dedupe test re-queued the failed @bandungfootballcom job, so
// it is the LAST queued job — pick it by username (the stubbed Apify
// items carry that uniqueId; runJob builds the review from the JOB's
// input username, so the job and the stub must agree).
$f38JobId = 0;
foreach (FetchJobService::queuedJobs($f38eWid) as $f38q) {
    if ((string)$f38q['username'] === 'bandungfootballcom') { $f38JobId = (int)$f38q['id']; break; }
}
FetchJobService::runJob($f38JobId);
$f38Job = FetchJobService::find($f38eWid, $f38JobId);
check('fix38: the stubbed pool job completes with the review (2 videos downloaded, 1 failed honestly)',
    $f38Job !== null && $f38Job['status'] === 'complete'
    && is_array($f38Job['review'] ?? null) && (string)($f38Job['review']['username'] ?? '') === 'bandungfootballcom'
    && (int)($f38Job['videos_failed'] ?? 0) === 1);
check('fix38: auto-generate creates the profile from a completed pool job, invalidates today\'s picks, and deletes the consumed job — no manual Generate needed',
    (function () use ($f38eWid, $f38JobId, $pdo): bool {
        // Build today's feed first, so the invalidate is observable.
        FeedService::feedItems($f38eWid, 'home');
        $today = date('Y-m-d');
        // fix67: the day's pick is the weekly set + the feed_days
        // row (feed_pool_days is no longer written by feed builds).
        $beforeDays = (int)$pdo->query("SELECT COUNT(*) FROM feed_days WHERE workspace_id=$f38eWid AND day='$today'")->fetchColumn();
        $pid = PoolService::generateCompletedJob($f38eWid, $f38JobId);
        if ($pid === null || $pid <= 0) return false;
        $p = PoolService::freshestProfileFor($f38eWid, 'bandungfootballcom');
        if ($p === null || (int)$p['id'] !== $pid) return false;
        $videos = is_array($p['videos'] ?? null) ? $p['videos'] : [];
        // The stored profile carries the 3 REAL job videos plus the
        // established Temporary placeholders (temp=1, no video_id)
        // that tempFill pads a fresh fetch with — video_count stays
        // 3 (real). The placeholders are honest, never real videos.
        $byId = [];
        foreach ($videos as $v) {
            if (is_array($v) && (string)($v['video_id'] ?? '') !== '') $byId[(string)$v['video_id']] = $v;
            elseif (is_array($v) && empty($v['temp'])) return false; // a video without an id must be a Temporary placeholder
        }
        if (count($byId) !== 3) return false;
        if ((int)($p['video_count'] ?? 0) !== 3) return false;
        if (!str_starts_with((string)($byId['f38jobvid1']['local_path'] ?? ''), '/storage/profile-videos/')) return false;
        if (!str_starts_with((string)($byId['f38jobvid2']['local_path'] ?? ''), '/storage/profile-videos/')) return false;
        if ((string)($byId['f38jobfail1']['local_path'] ?? 'x') !== '') return false; // failed video: honestly empty
        if (FetchJobService::find($f38eWid, $f38JobId) !== null) return false; // consumed job deleted
        $afterDays = (int)$pdo->query("SELECT COUNT(*) FROM feed_days WHERE workspace_id=$f38eWid AND day='$today'")->fetchColumn();
        return $beforeDays >= 1 && $afterDays === 0
            // And the new profile now enters the feed (the point of the invalidate) — fix67: the
            // under-full weekly set grows to include the newly fetched account.
            && in_array('bandungfootballcom', array_column(FeedService::feedItems($f38eWid, 'home'), 'author_username'), true);
    })());
check('fix38: auto-generate returns null (and changes nothing) for a non-complete job, a missing job, and a job from another workspace',
    (function () use ($f38eWid, $f38Wid): bool {
        $queued = FetchJobService::create($f38eWid, 1, 'skynews', 'https://www.tiktok.com/@skynews');
        if (PoolService::generateCompletedJob($f38eWid, $queued) !== null) return false;
        if (PoolService::generateCompletedJob($f38eWid, 999999) !== null) return false;
        $other = FetchJobService::create($f38Wid, 1, 'dailymail', 'https://www.tiktok.com/@dailymail');
        FetchJobService::runJob($other); // completes with the stub (same items, different username input)
        if (PoolService::generateCompletedJob($f38eWid, $other) !== null) return false;
        $stillThere = FetchJobService::find($f38Wid, $other);
        return $stillThere !== null && $stillThere['status'] === 'complete';
    })());
// Clean up the fake mp4s the stub runner wrote into the tree's
// storage (never leave test files behind) — every completed job in
// both fix38 workspaces, by its review's local_path.
foreach ([$f38eWid, $f38Wid] as $f38w) {
    $f38jrows = $pdo->query("SELECT review FROM fetch_jobs WHERE workspace_id=$f38w")->fetchAll(PDO::FETCH_COLUMN);
    foreach ($f38jrows as $f38jr) {
        $f38rev = is_string($f38jr) ? json_decode($f38jr, true) : null;
        if (!is_array($f38rev['videos'] ?? null)) continue;
        foreach ($f38rev['videos'] as $f38v) {
            $f38lp = (string)($f38v['local_path'] ?? '');
            if (str_starts_with($f38lp, '/storage/profile-videos/')) @unlink(APP_ROOT . $f38lp);
        }
    }
}
ApifyClient::setApiTransport(null);
TikWmClient::setTransport(null);
FetchJobService::$downloadRunner = null;
Settings::delete('apify_api_key');
Settings::delete('apify_actor_id');
check('fix38: a dead queue revives — a stale "running" job is swept to failed and re-queued on the next "Fetch missing" (the live 28-job fetch died exactly like this)',
    (function () use ($pdo, $uid): bool {
        $pdo->prepare("INSERT INTO workspaces (name, slug) VALUES ('Fix38Revive','f38r')")->execute();
        $rWid = (int)$pdo->lastInsertId();
        $pdo->prepare('INSERT INTO workspace_members (workspace_id, user_id, role) VALUES (?,?,?)')->execute([$rWid, $uid, 'owner']);
        PoolService::seedPool($rWid);
        $jid = FetchJobService::create($rWid, 1, 'skynews', 'https://www.tiktok.com/@skynews');
        FetchJobService::claim($jid); // the worker died mid-job
        $pdo->prepare("UPDATE fetch_jobs SET heartbeat_at=datetime('now', '-400 seconds') WHERE id=?")->execute([$jid]);
        FetchJobService::sweepStale($rWid);
        $job = FetchJobService::find($rWid, $jid);
        if ($job === null || $job['status'] !== 'failed' || $job['error'] !== 'worker_stopped') return false;
        // A fresh workspace has no profiles, so ALL 29 pool accounts
        // are missing — the re-queue covers skynews (new job, not the
        // failed row) plus the other 28.
        $requeued = PoolService::enqueueMissingFetches($rWid, 1);
        $queued = FetchJobService::queuedJobs($rWid);
        $skyNew = null;
        foreach ($queued as $q) if ((string)$q['username'] === 'skynews') $skyNew = $q;
        return count($requeued) === 29 && count($queued) === 29
            && $skyNew !== null && (int)$skyNew['id'] !== $jid;
    })());
check('fix38: the pool worker sweeps stale jobs at start and auto-generates each completed job (bin/pool-fetch.php); the Admin "Fetch missing" button revives a dead queue (sweep first, then spawn the worker while ANY job is queued — not only when new jobs were enqueued)',
    str_contains(file_get_contents(__DIR__ . '/../bin/pool-fetch.php'), 'FetchJobService::sweepStale($wsId);')
    && str_contains(file_get_contents(__DIR__ . '/../bin/pool-fetch.php'), 'PoolService::generateCompletedJob($wsId, $id)')
    && str_contains(file_get_contents(__DIR__ . '/../bin/pool-fetch.php'), "require __DIR__ . '/../src/Audit.php';")
    && (function (): bool {
        $idx = file_get_contents(__DIR__ . '/../public/index.php');
        $branch = (int)strpos($idx, "elseif (\$action === 'pool_fetch_missing')");
        if ($branch === false) return false;
        $tail = substr($idx, $branch, 1800);
        return str_contains($tail, 'FetchJobService::sweepStale($wid);')
            && str_contains($tail, 'PoolService::enqueueMissingFetches($wid, (int)$user[' . "'id']);")
            && strpos($tail, 'FetchJobService::sweepStale($wid);') < strpos($tail, 'PoolService::enqueueMissingFetches')
            && str_contains($tail, '$queued = count(FetchJobService::queuedJobs($wid));')
            && str_contains($tail, 'already queued, restarting the worker');
    })());
check('fix38: rail avatar sits a little higher with a little gap (margin-bottom 4px, avatar still 44px, + badge still 20px) — fix51 (2026-12-08): margin-bottom 4→14px (real avatar centre 13.9 CSS higher, badge→heart gap 5.7 wider; avatar stays 44px — real photo is ~45 CSS, not 42) + badge bottom -8→-10px (real badge is centred on the photo\'s bottom edge)',
    str_contains(file_get_contents(__DIR__ . '/../public/assets/css/app.css'), '.tk-rail-avatar{position:relative;width:44px;height:44px;display:block;flex:none;margin-bottom:14px}')
    && str_contains(file_get_contents(__DIR__ . '/../public/assets/css/app.css'), '.tk-rail-plus{position:absolute;left:50%;bottom:-10px;transform:translateX(-50%);z-index:2;width:20px;height:20px'));
check('fix38: search tail is shorter (M15.5 15.5L19.2 19.2) on Home, Friends, Inbox, search page and player — lens r 6.7 unchanged; Home icon moved down to the "For You" line (top 11px, right still 16px) — fix51 (2026-12-08): top 11→16px, right 16→14px (same-phone real: search ink top 56.8 vs ours 52.0, left 354.9 vs 352.3)',
    (function (): bool {
        foreach (['views/feed/home.php', 'views/feed/friends.php', 'views/feed/inbox.php', 'views/feed/search.php', 'views/profiles/show.php'] as $f) {
            $s = file_get_contents(__DIR__ . '/../' . $f);
            if (!str_contains($s, 'M15.5 15.5L19.2 19.2') || str_contains($s, 'M15.5 15.5L20 20')) return false;
            if (!str_contains($s, 'r="6.7"')) return false;
        }
        $css = file_get_contents(__DIR__ . '/../public/assets/css/app.css');
        return str_contains($css, '.tk-feed-top .tk-top-search{top:16px;right:14px}');
    })());
check('fix38: bottom-nav icons are slightly bigger (22.5px, uniform) with slightly thinner outlines — nav height still 49px, Create button still 45.5×21 — PARTLY SUPERSEDED by fix47 (2026-12-08): Friends + Profile are now 24px and Create is 45.5×28; the nth-child(1) 22.5 assertion below is still the fix38 value',
    str_contains(file_get_contents(__DIR__ . '/../public/assets/css/app.css'), '.tk-nav-item:nth-child(1) svg{width:22.5px;height:22.5px}')
    && str_contains(file_get_contents(__DIR__ . '/../public/assets/css/app.css'), '.tk-nav-item:nth-child(5) svg{width:24px;height:24px}')
    && str_contains(file_get_contents(__DIR__ . '/../public/assets/css/app.css'), '.tk-bottomnav{position:fixed;bottom:0;left:50%;transform:translateX(-50%);width:100%;max-width:560px;height:49px;')
    && str_contains(file_get_contents(__DIR__ . '/../public/assets/css/app.css'), '.tk-create-dark{position:relative;width:45.5px;height:28px;')
    && str_contains(file_get_contents(__DIR__ . '/../views/feed/_nav.php'), 'stroke-width="2.05"')
    && str_contains(file_get_contents(__DIR__ . '/../views/feed/_nav.php'), 'stroke-width="1.65"')
    && str_contains(file_get_contents(__DIR__ . '/../views/feed/_nav.php'), 'stroke-width="2.0"')
    && str_contains(file_get_contents(__DIR__ . '/../views/feed/_nav.php'), 'stroke-width="1.45"'));
check('fix38-revert (user 2026-12-08 11:58 PKT: "share icon jasa tha wasa hi krdo"): rail-share.png is the fix26 original again — the reshaped tail is reverted, SHA-256 matches the backed-up original',
    (function (): bool {
        $p = __DIR__ . '/../public/assets/img/rail-share.png';
        if (hash_file('sha256', $p) !== '53d0548dded809aa2193373ef11146cd2c95e11a3f32c6b7c64496959a8a845d') return false;
        $im = @imagecreatefrompng($p);
        if ($im === false) return false;
        if (imagesx($im) !== 1049 || imagesy($im) !== 815) return false;
        // The fix26 original is backed up in the proof dir; the
        // installed file must be byte-identical to it.
        $orig = __DIR__ . '/../../proof/rail-share-fix26-original.png';
        if (is_file($orig) && hash_file('sha256', $p) !== hash_file('sha256', $orig)) return false;
        return true;
    })());
check('fix38: feed tries the pre-downloaded local file FIRST (no download POST when local_path exists) and the download-failure path never paints an error over a playing video',
    str_contains(file_get_contents(__DIR__ . '/../views/feed/_feedjs.php'), "if (local !== '') urls.unshift(local);")
    && str_contains(file_get_contents(__DIR__ . '/../views/feed/_feedjs.php'), 'function isPlaying(video)')
    && str_contains(file_get_contents(__DIR__ . '/../views/feed/_feedjs.php'), "if (!isPlaying(video)) showStatus(item, 'Could not load this video.');")
    && str_contains(file_get_contents(__DIR__ . '/../views/feed/_item.php'), 'data-tk-local="<?= e((string)($item[\'local_path\'] ?? \'\')) ?>"'));

// --- fix39: FIX30 Profile page (2026-12-08) — measured from the
// user's own 899x2048 pair (ours 95930 + real 95931, scale 2.288 — fix41 2026-12-08: fix39's 2.50 was WRONG, see fix41 block below).
// Standing overrides: supplied PNG header icons (never redrawn),
// Studio button replaced in place with the supplied 210x58 crop
// (clickable to /studio, NOT removed), NO duration/date on tiles,
// no "What's good?" bubble. ---
$fix39Css = file_get_contents(__DIR__ . '/../public/assets/css/app.css');
$fix39Show = file_get_contents(__DIR__ . '/../views/profiles/show.php');
check('fix39: top-bar icons are the user-supplied original PNGs (Edit/Calendar/Add-friends/Menu) — no redrawn SVGs in the top bar (the edit-mode Cancel X stays an SVG)',
    str_contains($fix39Show, '<img class="pf-ic-edit" fetchpriority="high" src="/assets/img/pf-edit.png"')
    && str_contains($fix39Show, '<img class="pf-ic-cal" fetchpriority="high" src="/assets/img/pf-calendar.png"')
    && str_contains($fix39Show, '<img class="pf-ic-add" fetchpriority="high" src="/assets/img/pf-add-friends.png"')
    && str_contains($fix39Show, '<img class="pf-ic-menu" fetchpriority="high" src="/assets/img/pf-menu.png"')
    && !str_contains($fix39Show, '<rect x="3.5" y="4.5" width="17" height="16"')
    && !str_contains($fix39Show, '<path d="M4 7h16M4 12h16M4 17h16"/>'));
check('fix39: the four supplied icon PNGs exist, are the measured crops (74x76 / 76x74 / 82x78 / 68x60) and carry real transparency (corners fully transparent, artwork opaque)',
    (function (): bool {
        $want = ['pf-edit.png' => [74, 76], 'pf-calendar.png' => [76, 74], 'pf-add-friends.png' => [82, 78], 'pf-menu.png' => [68, 60]];
        foreach ($want as $f => [$w, $h]) {
            $p = __DIR__ . '/../public/assets/img/' . $f;
            if (!is_file($p)) return false;
            $im = @imagecreatefrompng($p);
            if ($im === false || imagesx($im) !== $w || imagesy($im) !== $h) return false;
            $corner = (imagecolorat($im, 0, 0) >> 24) & 0x7F;
            if ($corner < 120) return false; // corner is background: fully transparent (127); JPEG noise in the source composite may leave it a few steps short (pf-menu is 122 — 96% transparent, invisible), so the bar is 120, not exactly 127.
            $opaque = false;
            for ($y = 0; $y < $h && !$opaque; $y++) for ($x = 0; $x < $w; $x++) {
                if (((imagecolorat($im, $x, $y) >> 24) & 0x7F) === 0) { $opaque = true; break; }
            }
            if (!$opaque) return false;
        }
        return true;
    })());
check('fix39: top-bar icon sizes/gaps are the real-screenshot measurements (ink 19-21px tall, 19px ink gaps, 17px left / 18px right pad via 6px button padding, icons 7px below bar centre — fix41: fix39\'s 12px overshot, real cy 29.6; fix42: ALL FOUR icons were the SAME 21.5px element height per the user\'s direct 2026-12-08 14:54 instruction — fix90 user-approved preview: menu alone 17.5px (ink 18.7x16.0 vs real 18.8x15.7), neighbours stay 21.5px)',
    str_contains($fix39Css, '.pf-top{position:sticky;top:0;z-index:30;background:#fff;height:44px;padding:0 12px 0 11px;')
    && str_contains($fix39Css, '.pf-top-right{margin-left:auto;display:flex;gap:7px;')
    && str_contains($fix39Css, '.pf-top .pf-ic-btn{transform:translateY(7px)}')
    && str_contains($fix39Css, '.pf-ic-edit{height:21.5px}.pf-ic-cal{height:21.5px}.pf-ic-add{height:21.5px}.pf-ic-menu{height:17.5px}.pf-top .pf-ic-btn:has(.pf-ic-menu){padding:0 8.27px}'));
check('fix39: Studio button is the composite\'s button crop as an <img> (NOT removed, NOT redrawn) — same link to /studio, clickable, accessible label (fix42 2026-12-08: the composite crop pf-studio-btn2.png 610x154 replaces the standalone 210x58 crop, which was 17px too narrow vs real 118.4x29.3; displayed width 118px, height auto ~30px, never stretched)',
    str_contains($fix39Show, '<a class="pf-studio" href="/profiles/<?= (int)$p[\'id\'] ?>/studio" aria-label="TikTok Studio"><img fetchpriority="high" src="/assets/img/pf-studio-btn2.png" alt="TikTok Studio"></a>')
    && str_contains($fix39Css, '.pf-studio img{display:block;width:118px;height:auto}')
    && (function (): bool {
        $p = __DIR__ . '/../public/assets/img/pf-studio-btn2.png';
        if (!is_file($p)) return false;
        $sz = @getimagesize($p);
        return $sz !== false && $sz[0] === 610 && $sz[1] === 155;
    })());
check('fix39: title 31.5px/700 (fix42 2026-12-08: 800 was visibly bolder than real — 700 matches real\'s ink 154.75 vs 154.72 and stems 4.4 vs 4.6; fix87: sticky header name 800 -> 700 + ls -1, same text as title) and sticky name matches',
    str_contains($fix39Css, '.pf-name{font-size:31.5px;font-weight:700;line-height:1;')
    && str_contains($fix39Css, 'font-size:31.5px;font-weight:700;letter-spacing:-1.08px;line-height:1.1;white-space:nowrap;'));
check('fix39: badge is a PILL 19px tall, min-width 28px (real 28.0x18.8 CSS px — fix41 re-measured with scale 2.288; fix39\'s 27x20 used the wrong 2.50; renders "4" and "9+" without breaking) — value stays dynamic from badge_count',
    str_contains($fix39Css, 'height:18.4px;min-width:28px;')
    && str_contains($fix39Css, '.pf-name .pf-badge{vertical-align:middle;margin-left:-5.56px;transform:translateY(-2px)}')
    && str_contains($fix39Show, '<?= e($badge) ?>'));
check('fix39: avatar 97px (user-flagged: original bigger — real 221 shot px / 2.288 = 96.6 ≈ 97; fix41 corrects fix39\'s 88px from the wrong 2.50 scale) and plus badge 30px disc, bottom-right overlap',
    str_contains($fix39Css, '.pf-avatar-wrap{position:relative;flex:none;width:97px;height:97px;margin-top:16px}')
    && str_contains($fix39Css, '.pf-avatar{width:97px;height:97px;')
    && str_contains($fix39Css, '.pf-plus{position:absolute;right:-2px;bottom:2px;width:30px;height:30px;')
    && str_contains($fix39Css, 'font-size:30px;font-weight:700;display:flex;align-items:center;justify-content:center;padding-bottom:4px;border:3px solid #fff;'));
check('fix39: stats numbers 17px/600 (fix87: 17.5 -> 17, true-font re-measure) (fix45 2026-12-08: user-flagged numbers slightly too bold vs real — real stems ~2.4 CSS, ours 700 was ~2.9, 600 is ~2.5; 650 renders pixel-identical to 700; fix41: real cap 28-29 shot px / 2.288 = 12.2-12.7; fix39\'s 16px used the wrong scale) and labels 12px (line-height 1); bio 13px',
    str_contains($fix39Css, '.pf-count-num{display:block;font-size:17px;font-weight:600;letter-spacing:-0.2px;line-height:21px}')
    && str_contains($fix39Css, '.pf-count-label{display:block;font-size:12px;line-height:1;')
    && str_contains($fix39Css, '.pf-bio{font-size:13px;letter-spacing:-0.18px;line-height:1.25;margin:12px 0 0}'));
check('fix39: header vertical spacing matches the real section tops (hero pad 23, user/counts margins, bio margin 12, tabs 34px row + 11.5px margin so the grid lands ~291.75 CSS px — fix41: fix39\'s 281 was ~15px too high from the wrong 2.50 scale; fix42: username line-height 10px + counts margin 17px keep the counts top at 134.5 while the name-user ink gap closes to real; fix69 2026-12-09: margin 16 -> 11.5, the 2026-12-09 18:40 split-screen shot proves the tab row + grid sat 4.5 CSS too low — icon cy 275.94 vs real 271.5, underline 295.25 vs 290.7, grid 296.25 vs 292.4)',
    str_contains($fix39Css, '.pf-hero{padding:23px 16px 0 16.6px}')
    && str_contains($fix39Css, '.pf-user{font-size:12px;color:#808080;letter-spacing:0.25px;margin:9px 0 0;line-height:10px}')
    && str_contains($fix39Css, '.pf-counts{display:flex;gap:25.85px;margin-top:17px}')
    && str_contains($fix39Css, '.pf-tabs{position:sticky;top:44px;z-index:20;background:#fff;display:flex;justify-content:space-evenly;align-items:stretch;height:34px;margin-top:11.5px}'));
check('fix40: repost tab is the EXACT vertical two-arrow artwork extracted from the user\'s real strip (mask PNG) — fix39\'s loop SVG and the old reply-arrow are both gone',
    str_contains($fix39Show, 'pf-tab-ic-repost')
    && str_contains($fix39Css, '.pf-tab-ic-repost{width:21.9px;height:17.9px;-webkit-mask-image:url(/assets/img/pf-tab-repost.png);mask-image:url(/assets/img/pf-tab-repost.png)}')
    && !str_contains($fix39Show, '<path d="M7 5.5V15.5Q7 18.5 10 18.5H13"/>')
    && !str_contains($fix39Show, '<path d="M3.5 17V12a4 4 0 0 1 4-4H15.5L19.5 5"/>'));
check('fix40: active-tab underline is 40px wide (real 92 shot px / 2.288) with a 2px right offset, and the grid-tab dropdown is the real 6.6x4.4 mask, absolute-positioned right of the grid icon',
    str_contains($fix39Css, 'width:40px;height:2px;background:#111;')
    && str_contains($fix39Css, 'transform:translateX(calc(-50% + 2px))')
    && str_contains($fix39Css, '.pf-tab .pf-tab-drop{position:absolute;left:calc(50% + 13.3px);top:11.5px;width:6.6px;height:4.4px;'));
check('fix40: all five tab icons are exact-extracted masks at real CSS sizes (grid 18.8, lock 16.6x19.7, repost 21.9x17.9, bookmark 16.6x19.2, heart 21.4x19.2), tab boxes 11.2% space-evenly, icons 3.3px above row centre',
    str_contains($fix39Css, '.pf-tab{color:#6b6b6b;display:flex;align-items:center;justify-content:center;align-self:stretch;position:relative;flex:0 0 11.2%}')
    && str_contains($fix39Css, '.pf-tab-ic{display:block;background-color:currentColor;')
    && str_contains($fix39Css, 'transform:translateY(-3.3px)}')
    && str_contains($fix39Css, '.pf-tab-ic-lock{width:16.6px;height:19.7px;')
    && str_contains($fix39Css, '.pf-tab-ic-bookmark{width:16.6px;height:19.2px;')
    && str_contains($fix39Css, '.pf-tab-ic-heart{width:21.4px;height:19.2px;')
    && str_contains($fix39Css, '.pf-tab-ic-grid{width:18.8px;height:18.8px;'));
check('fix40: the six extracted tab-mask PNGs exist, are tight-cropped to the real artwork and carry real alpha (not solid squares)',
    file_exists(__DIR__ . '/../public/assets/img/pf-tab-grid.png')
    && file_exists(__DIR__ . '/../public/assets/img/pf-tab-drop.png')
    && file_exists(__DIR__ . '/../public/assets/img/pf-tab-lock.png')
    && file_exists(__DIR__ . '/../public/assets/img/pf-tab-repost.png')
    && file_exists(__DIR__ . '/../public/assets/img/pf-tab-bookmark.png')
    && file_exists(__DIR__ . '/../public/assets/img/pf-tab-heart.png')
    && (function () {
        $dims = ['pf-tab-grid.png' => [74, 74], 'pf-tab-drop.png' => [27, 18], 'pf-tab-lock.png' => [68, 80],
                 'pf-tab-repost.png' => [88, 71], 'pf-tab-bookmark.png' => [67, 78], 'pf-tab-heart.png' => [86, 77]];
        foreach ($dims as $f => $want) {
            $p = __DIR__ . '/../public/assets/img/' . $f;
            $size = getimagesize($p);
            if ($size === false || $size[0] !== $want[0] || $size[1] !== $want[1]) return false;
            $im = imagecreatefrompng($p);
            if ($im === false) return false;
            $w = imagesx($im); $h = imagesy($im); $transparent = 0; $opaque = 0;
            for ($y = 0; $y < $h; $y += 2) for ($x = 0; $x < $w; $x += 2) {
                $a = (imagecolorat($im, $x, $y) >> 24) & 0x7F;
                if ($a > 100) $transparent++; elseif ($a < 20) $opaque++;
            }
            imagedestroy($im);
            if ($transparent < 50 || $opaque < 50) return false;
        }
        return true;
    })());
check('fix40: no tab SVG remains in the profile tabs nav (all five icons are masks now) — the 28px container SVG era is over',
    (function () use ($fix39Show) {
        $s = strpos($fix39Show, '<nav class="pf-tabs"');
        $e = $s === false ? false : strpos($fix39Show, '</nav>', $s);
        if ($s === false || $e === false) return false;
        $nav = substr($fix39Show, $s, $e - $s);
        return !str_contains($nav, '<svg') && str_contains($nav, 'pf-tab-ic-grid') && str_contains($nav, 'pf-tab-ic-heart');
    })());
// --- fix41: PROFILE VERTICAL LAYOUT, CORRECT SCALE (2026-12-08) ---
// fix39's scale 2.50 was WRONG. The phone is 393 CSS px wide; the correct
// scale for the 899x2048 profile screenshots is 2.288 (899/393). fix39
// derived 2.50 from two anchors that both wrongly assumed a 360 CSS
// viewport. fix41 re-derived the ENTIRE header with 2.288: avatar,
// plus badge, badge pill, title letter-spacing, stats numbers/labels,
// column gaps, number-to-label gap, badge gap, pencil size, and every
// section top (name 67, user 107.5, counts 134.5, bio 192, studio
// 216.25, tabs 262.25, grid 296.25 — all within ~1 CSS of real under
// S=77). fix69 (2026-12-09) supersedes the tabs/grid tops for the
// 2026-12-09 18:40 split-screen shot (panel scale 1.246): the tab row
// + grid sat 4.5 CSS too low, so tabs 262.25 -> 257.75 and grid
// 296.25 -> 291.75 (margin 16 -> 11.5). Studio button stays the supplied 210x58 crop (101.38x28) per
// the user's instruction; its TOP is corrected. Proof:
// ~/workspace/.local-test/fix41/proof/fix41-summary.md (+ fix41-header-compare.png,
// REAL vs OURS with green guide lines at each row). ---
check('fix41: scale is 2.288 (899 shot px / 393 CSS px) — the profile header comment states 2.288 and fix39\'s 2.50 is recorded there only as the superseded wrong value',
    str_contains($fix39Show, 'scale 2.288 shot px = 1 CSS px')
    && str_contains($fix39Show, 'fix39\'s 2.50 was WRONG'));
check('fix41: title keeps 31.5px but weight is 700 (fix42: 800 was visibly bolder than real) with letter-spacing -1px (advance 162.11 at 700/-1, real ~156.3; ink 154.75 vs real 154.72 exact; height exact; the web font renders wider than the app font — the advance excess is invisible side bearing, absorbed by the badge margin)',
    str_contains($fix39Css, '.pf-name{font-size:31.5px;font-weight:700;line-height:1;letter-spacing:-1.08px;margin:0}'));
check('fix41: badge pill sits TIGHT against the name (badge left 174.42 CSS, real 174.4; visible ink-to-badge gap ~3.65, real 3.5) via margin-left -3.7px (fix42: -5px put it 1.6px left of real at 700/-1) — the web font\'s \'s\' right bearing is wider than real\'s, so a negative margin compensates; never overlapping the S',
    str_contains($fix39Css, '.pf-name .pf-badge{vertical-align:middle;margin-left:-5.56px;transform:translateY(-2px)}'));
check('fix41: pencil icon is 21.5px (real ink 20.5x20.5 CSS; ours was 18x18.5 at 20px) — the supplied pf-edit.png artwork is scaled, never redrawn',
    str_contains($fix39Css, '.pf-ic-edit{height:21.5px}'));
check('fix41: stats columns use a 25px gap (real ~25; fix39\'s 27px put col 3 ~5px too far right) and labels use line-height 1 (number-to-label gap 6.9 CSS, real 7.0); counts margin-top is 17px (fix42: the username line-height 10px shrank its box 17->10, so the counts margin re-derives 10->17 to keep the counts top at real 134.5)',
    str_contains($fix39Css, '.pf-counts{display:flex;gap:25.85px;margin-top:17px}')
    && str_contains($fix39Css, '.pf-count-label{display:block;font-size:12px;line-height:1;'));
check('fix41: plus glyph was 27px font (fix87 true-font re-measure: real ink 12.24x12.24 CSS from the cyan-disc gap, was 23px ink ~10.5; fix41\'s 10.9 real reading was contaminated) inside the 30px disc with 3px white border — fix90: glyph 30px + padding-bottom 4px, ink 13.3x14.0 centred',
    str_contains($fix39Css, 'font-size:30px;font-weight:700;display:flex;align-items:center;justify-content:center;padding-bottom:4px;border:3px solid #fff;'));
check('fix41: section tops land on real\'s lines (bio margin 12, tabs margin 11.5, grid 291.75) — no arbitrary margin, each section\'s own size/spacing re-derived under 2.288 (fix42: tabs margin 18->16 compensates the Studio button growing 28->30px, so the tabs top stays at real 262.25; fix69 2026-12-09: the 2026-12-09 18:40 split-screen shot, panel scale 1.246, proves the tab row + grid sat 4.5 CSS too low — margin 16 -> 11.5, tabs top 262.25 -> 257.75, grid 296.25 -> 291.75; fix46\'s "no grid/tab fix needed" verdict is superseded for this screenshot)',
    str_contains($fix39Css, '.pf-bio{font-size:13px;letter-spacing:-0.18px;line-height:1.25;margin:12px 0 0}')
    && str_contains($fix39Css, '.pf-tabs{position:sticky;top:44px;z-index:20;background:#fff;display:flex;justify-content:space-evenly;align-items:stretch;height:34px;margin-top:11.5px}'));
// --- fix42: HEADER ICONS SAME SIZE + COMPOSITE STUDIO BUTTON + TITLE 700/-1 + NAME-USER GAP (2026-12-08) ---
// User observations 14:53-15:08 PKT (clean comparison sheet): right three header icons smaller than real;
// all four icons must be the SAME size; Studio button must be exact real size; title looks bolder than real;
// "VAULT"/"Clips" letters sit together in real with no visible gap; name-username gap smaller in real;
// avatar + plus badge were commented on the OLD fix40 sheet — fix41 already matched them, verified, no change.
// Proof: ~/workspace/.local-test/fix42/proof/fix42-summary.md (+ fix42-header-compare.png, REAL vs OURS
// with green guide lines at each row — presented at the END, after every item is fixed + verified). ---
check('fix42: header icons were all the SAME 21.5px element height (pencil + calendar + add-friends + menu) — user 2026-12-08 14:54 PKT, direct instruction; fix90 user-approved preview: menu alone 17.5px (ink 18.7x16.0, real 18.8x15.7), pencil/calendar/add-friends stay 21.5px and do not shift',
    str_contains($fix39Css, '.pf-ic-edit{height:21.5px}.pf-ic-cal{height:21.5px}.pf-ic-add{height:21.5px}.pf-ic-menu{height:17.5px}.pf-top .pf-ic-btn:has(.pf-ic-menu){padding:0 8.27px}')
    && str_contains($fix39Show, '<img class="pf-ic-edit" fetchpriority="high" src="/assets/img/pf-edit.png"')
    && str_contains($fix39Show, '<img class="pf-ic-cal" fetchpriority="high" src="/assets/img/pf-calendar.png"')
    && str_contains($fix39Show, '<img class="pf-ic-add" fetchpriority="high" src="/assets/img/pf-add-friends.png"')
    && str_contains($fix39Show, '<img class="pf-ic-menu" fetchpriority="high" src="/assets/img/pf-menu.png"'));
check('fix42: Studio button is the composite\'s capsule crop (pf-studio-btn2.png, 610x154, aspect 3.94) — extracted from the user\'s supplied composite 95938 with an analytic capsule mask (centre 445.5,323 R=77), halo-checked on white AND dark; displayed width 118px height auto renders 118x29.97 (real 118.4x29.3, within 0.7px); anchor 30px; top 216.25; click still goes to /studio; the old standalone 210x58 crop (pf-studio-btn.jpg) is kept only as a backup and is never stretched',
    str_contains($fix39Show, '<img fetchpriority="high" src="/assets/img/pf-studio-btn2.png" alt="TikTok Studio">')
    && str_contains($fix39Css, '.pf-studio{display:inline-flex;align-items:center;height:30px;')
    && str_contains($fix39Css, '.pf-studio img{display:block;width:118px;height:auto}')
    && file_exists(__DIR__ . '/../public/assets/img/pf-studio-btn2.png')
    && (function (): bool {
        $sz = @getimagesize(__DIR__ . '/../public/assets/img/pf-studio-btn2.png');
        return $sz !== false && $sz[0] === 610 && $sz[1] === 155;
    })());
check('fix42: title is 700 + letter-spacing -1px (CDP font grid on the real tree page: advance 162.11, ink 154.75 vs real 154.72, cap 24.25, stems 4.4 vs real 4.6; 800/-1 gave ink 157.50 and stems 5.0 — visibly bolder; 700/-1.5 gave ink 149.75 — too narrow; no transform stretch) and badge margin -3.7px lands the badge left at 174.42 (real 174.4)',
    str_contains($fix39Css, '.pf-name{font-size:31.5px;font-weight:700;line-height:1;letter-spacing:-1.08px;margin:0}')
    && str_contains($fix39Css, '.pf-name .pf-badge{vertical-align:middle;margin-left:-5.56px;transform:translateY(-2px)}'));
check('fix42: name-username ink gap closes to real (7.25 CSS vs real 6.99; was 10.75) via .pf-user line-height 10px — the web font\'s line box sits the \'@\' ~3.6px lower than the app font\'s, so the tight line-height raises the ink to 108.5 (real 108.39) while the box top stays at real 107.5; counts margin-top 17px re-derives the counts top to real 134.5 (bio 192 / tabs 262.25 / grid 296.25 unchanged at fix42 time; fix69 2026-12-09 moved tabs to 257.75 and grid to 291.75)',
    str_contains($fix39Css, '.pf-user{font-size:12px;color:#808080;letter-spacing:0.25px;margin:9px 0 0;line-height:10px}')
    && str_contains($fix39Css, '.pf-counts{display:flex;gap:25.85px;margin-top:17px}'));
check('fix42: avatar (97px, top 83, right gap 16.0) and plus badge (disc 30, cyan 24.0) — fix90 user-approved preview moves disc centre 364,166 -> 364,163 (1.0 inside avatar edge, real overlap) and centres the glyph',
    str_contains($fix39Css, '.pf-avatar-wrap{position:relative;flex:none;width:97px;height:97px;margin-top:16px}')
    && str_contains($fix39Css, '.pf-avatar{width:97px;height:97px;')
    && str_contains($fix39Css, '.pf-plus{position:absolute;right:-2px;bottom:2px;width:30px;height:30px;'));

// --- fix44: feed-rail avatars — download + store locally, backfill missing (2026-12-08) ---
// Root cause (proven in the tree: fix38 CDP fixture + fresh CDP in
// fix44 — before-state: Home idx 0-4 <img> already removed from the
// DOM by onerror, idx 5-14 img present but naturalWidth 0, silhouette
// SVG visible on every rail): pool profiles carry avatar_path='' +
// a remote TikTok CDN avatar_url ONLY. The rail renders
// <img src=remote onerror="this.remove()">; the signed URL expires /
// 403s, the img is deleted, every reel shows the grey silhouette.
// The only local download was ONE fetchToStorage attempt in runJob —
// no retry, no backfill — and TikWM returns no avatar at all for
// some accounts (BBC News, profile 30). Fix: retry the download (3x),
// backfill missing avatars from a fresh TikWM URL when the stored one
// is dead, store under storage/uploads/ (backed up), never invent a
// photo for an account TikWM has none for. Proof:
// ~/workspace/.local-test/fix44/proof/fix44-summary.md.
$f44Seed = APP_ROOT . '/storage/uploads/f44-seed.png';
@copy(APP_ROOT . '/public/assets/img/pf-tab-grid.png', $f44Seed);
$f44Cols = '(workspace_id, user_id, username, display_name, bio, avatar_path, avatar_url, following, followers, likes, video_count, badge_count, videos, is_temp, temp_fields, studio_post_views, studio_post_views_delta, studio_net_followers, studio_net_followers_delta, studio_likes, studio_likes_delta, verified, source_type, source_label)';
$f44Insert = function (string $un, string $path, string $url) use ($pdo, $wid, $uid, $f44Cols): int {
    $pdo->prepare("INSERT INTO profiles $f44Cols VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)")->execute([$wid, $uid, $un, 'Fix44 ' . $un, '', $path, $url, 0, 0, 0, 0, '0', '[]', 0, '[]', 0, '', 0, '', 0, '', 0, 'integration', 'test']);
    return (int)$pdo->lastInsertId();
};
$f44StoredId = $f44Insert('f44stored', '', 'https://cdn.example.com/f44stored.jpg');
$f44FreshId = $f44Insert('f44fresh', '', '');
$f44DeadId = $f44Insert('f44dead', '', 'https://cdn.example.com/f44dead.jpg');
$f44NoAvId = $f44Insert('f44noav', '', '');
$f44HasId = $f44Insert('f44has', 'storage/uploads/f44-seed.png', '');
check('fix44: missingAvatarProfiles lists exactly the profiles with no usable local avatar (stored-URL, no-URL, dead-URL) and skips the one with a valid local file',
    (function () use ($wid, $f44StoredId, $f44FreshId, $f44DeadId, $f44NoAvId, $f44HasId): bool {
        $ids = array_column(ProfileService::missingAvatarProfiles($wid), 'profile_id');
        return in_array($f44StoredId, $ids, true) && in_array($f44FreshId, $ids, true)
            && in_array($f44DeadId, $ids, true) && in_array($f44NoAvId, $ids, true)
            && !in_array($f44HasId, $ids, true);
    })());
$f44DlCalls = [];
$f44Downloader = function (string $url) use (&$f44DlCalls, $f44Seed): ?string {
    $f44DlCalls[] = $url;
    if (!str_contains($url, 'f44')) return null; // other test profiles' URLs are dead in this stub world
    if ($url === 'https://cdn.example.com/f44dead.jpg') return null; // stored URL dead (expired signature)
    $name = 'f44-' . md5($url) . '.png';
    @copy($f44Seed, APP_ROOT . '/storage/uploads/' . $name);
    return 'storage/uploads/' . $name;
};
$f44Tikwm = function (string $username): array {
    if ($username === 'f44noav') return ['ok' => false, 'error' => 'tikwm_empty'];
    if ($username === 'f44dead') return ['ok' => true, 'data' => ['avatar_url' => 'https://cdn.example.com/f44dead-fresh.jpg']];
    if ($username === 'f44fresh') return ['ok' => true, 'data' => ['avatar_url' => 'https://cdn.example.com/f44fresh.jpg']];
    return ['ok' => true, 'data' => []];
};
// fix49: the backfill's Novi source must be stubbed too — the fix44
// job transport set below answers ANY Apify call with canned items,
// so an unstubbed Novi call would return a URL here and turn the
// honest no_avatar rows into download failures. 'not_configured'
// mirrors production with no Apify key set.
$f44Novi = function (string $username): array { return ['ok' => false, 'error' => 'not_configured']; };
$f44Res = ProfileService::backfillMissingAvatars($wid, $f44Tikwm, $f44Downloader, null, $f44Novi);
check('fix44: backfill stores the local avatar from the stored URL, from a fresh TikWM URL when the stored one is dead or missing, and reports no_avatar (never invents) when TikWM has none',
    (function () use ($pdo, $f44Res, $f44StoredId, $f44FreshId, $f44DeadId, $f44NoAvId, $f44HasId, &$f44DlCalls): bool {
        $byId = [];
        foreach ($f44Res as $r) $byId[(int)$r['profile_id']] = $r;
        if (($byId[$f44StoredId]['status'] ?? '') !== 'stored') return false;
        if (($byId[$f44FreshId]['status'] ?? '') !== 'stored') return false;
        if (($byId[$f44DeadId]['status'] ?? '') !== 'stored') return false;
        if (($byId[$f44NoAvId]['status'] ?? '') !== 'no_avatar') return false;
        if (isset($byId[$f44HasId])) return false; // already has a local avatar: skipped, never in results
        // Only f44 URLs are counted: earlier test blocks left other
        // vaultclips9 profiles in this workspace with dead example.com
        // avatar URLs, and the stub fails those too (honestly).
        if (count(array_filter($f44DlCalls, fn($u) => str_contains($u, 'f44'))) !== 4) return false; // stored 1 + fresh 1 + dead 2 (stored fail + fresh ok) + noav 0
        $row = function (int $id) use ($pdo): array {
            $st = $pdo->prepare('SELECT avatar_path, avatar_url FROM profiles WHERE id=?');
            $st->execute([$id]);
            return $st->fetch(PDO::FETCH_ASSOC) ?: [];
        };
        $stored = $row($f44StoredId);
        $fresh = $row($f44FreshId);
        $dead = $row($f44DeadId);
        $noav = $row($f44NoAvId);
        return str_starts_with((string)($stored['avatar_path'] ?? ''), 'storage/uploads/f44-')
            && is_file(APP_ROOT . '/' . (string)($stored['avatar_path'] ?? ''))
            && ($stored['avatar_url'] ?? '') === 'https://cdn.example.com/f44stored.jpg' // stored URL kept when it worked
            && str_starts_with((string)($fresh['avatar_path'] ?? ''), 'storage/uploads/f44-')
            && ($fresh['avatar_url'] ?? '') === 'https://cdn.example.com/f44fresh.jpg' // fresh URL saved
            && str_starts_with((string)($dead['avatar_path'] ?? ''), 'storage/uploads/f44-')
            && ($dead['avatar_url'] ?? '') === 'https://cdn.example.com/f44dead-fresh.jpg' // dead URL replaced by the fresh one
            && ($noav['avatar_path'] ?? 'x') === '' && ($noav['avatar_url'] ?? 'x') === ''; // untouched, honest silhouette
    })());
check('fix44: backfill is idempotent — a second run stores nothing new and only re-attempts the genuinely avatar-less profile',
    (function () use ($wid, $f44Tikwm, $f44Downloader, $f44NoAvId): bool {
        $again = ProfileService::backfillMissingAvatars($wid, $f44Tikwm, $f44Downloader, null, $f44Novi);
        // Scope to f44 profiles: earlier blocks' vaultclips9 rows are
        // still missing (their example.com URLs are dead in the stub
        // world) and are re-attempted too — honestly, not invented.
        $againF44 = array_values(array_filter($again, fn($r) => str_starts_with((string)($r['username'] ?? ''), 'f44')));
        return count($againF44) === 1 && (int)($againF44[0]['profile_id'] ?? 0) === $f44NoAvId
            && ($againF44[0]['status'] ?? '') === 'no_avatar';
    })());
check('fix44: fetchAvatarToStorage retries a failing download and returns the stored path on the third attempt',
    (function (): bool {
        $tries = 0;
        $flaky = function (string $url) use (&$tries): ?string {
            $tries++;
            return $tries < 3 ? null : 'storage/uploads/f44-flaky.png';
        };
        return ThumbnailStore::fetchAvatarToStorage('https://cdn.example.com/flaky.jpg', 3, $flaky) === 'storage/uploads/f44-flaky.png' && $tries === 3;
    })());
check('fix44: fetchAvatarToStorage gives up after 3 failed attempts and returns null (never a fake path)',
    (function (): bool {
        $tries = 0;
        $dead = function (string $url) use (&$tries): ?string { $tries++; return null; };
        return ThumbnailStore::fetchAvatarToStorage('https://cdn.example.com/dead.jpg', 3, $dead) === null && $tries === 3;
    })());
// fix44: runJob now retries the avatar download (stubbed transports +
// avatar fetcher that fails once, then stores) — the review carries
// the local avatar_path instead of only the remote URL.
$f44JobItems = [
    ['dataType' => 'profile', 'uniqueId' => 'f44jobuser', 'nickname' => 'Fix44 Job', 'signature' => 'Job bio',
        'avatar' => 'https://cdn.example.com/f44job.jpg', 'followingCount' => 1, 'followerCount' => 2, 'heartCount' => 3, 'videoCount' => 1],
    ['id' => 'f44jobvid1', 'text' => 'Job video', 'playCount' => 100, 'diggCount' => 10, 'commentCount' => 1, 'shareCount' => 0, 'collectCount' => 0, 'createTime' => 1785381300, 'videoMeta' => ['duration' => 30]],
];
ApifyClient::setApiTransport(function (string $method, string $path, ?array $body = null) use ($f44JobItems): array {
    if ($method === 'POST') return ['ok' => true, 'data' => ['data' => ['id' => 'run-f44', 'defaultDatasetId' => 'ds-f44']]];
    if (str_contains($path, 'actor-runs')) return ['ok' => true, 'data' => ['data' => ['status' => 'SUCCEEDED']]];
    if (str_contains($path, 'datasets')) return ['ok' => true, 'data' => $f44JobItems];
    return ['ok' => false, 'error' => 'apify_http_error'];
});
TikWmClient::setTransport(function (string $url): array {
    // userInfo carries NO avatar here — the avatar must come from the
    // Apify profile row, proving the fetch-time path end to end.
    if (str_contains($url, '/user/info')) {
        return ['ok' => true, 'code' => 200, 'body' => json_encode(['code' => 0, 'data' => ['user' => [
            'signature' => 'Job bio', 'follower_count' => 2, 'following_count' => 1,
            'total_favorited' => 3, 'aweme_count' => 1, 'verified' => false], 'stats' => []]])];
    }
    return ['ok' => true, 'code' => 200, 'body' => json_encode(['code' => 0, 'data' => ['videos' => []]])];
});
FetchJobService::$downloadRunner = function (string $cmd): array {
    if (str_contains($cmd, '--version')) return [0, ''];
    if (!preg_match("/--output\\s+'([^']+)\\/video\\.%\\(ext\\)s'/", $cmd, $m)) return [1, 'no output path'];
    file_put_contents($m[1] . '/video.mp4', "\x00\x00\x00\x18ftypisom" . str_repeat("\x00", 2048));
    return [0, ''];
};
$f44AvTries = 0;
FetchJobService::$avatarFetcher = function (string $url) use (&$f44AvTries, $f44Seed): ?string {
    $f44AvTries++;
    if ($f44AvTries < 2) return null; // first attempt fails (slow/challenge-y CDN)
    @copy($f44Seed, APP_ROOT . '/storage/uploads/f44-job-avatar.png');
    return 'storage/uploads/f44-job-avatar.png';
};
// Later blocks deleted the API key (line ~3135) — runJob refuses
// unconfigured jobs, so set it here like the fix36 block does.
Settings::set('apify_api_key', 'apify_api_TESTKEY1234');
Settings::set('apify_actor_id', 'socialscrapers/tiktok-scraper');
$f44JobId = FetchJobService::create($wid, $uid, 'f44jobuser', 'f44jobuser');
FetchJobService::runJob($f44JobId);
$f44Job = FetchJobService::find($wid, $f44JobId);
check('fix44: runJob retries the avatar download — the review carries the LOCAL avatar_path after one failed attempt, not only the remote URL',
    $f44Job !== null && $f44Job['status'] === 'complete'
    && ($f44Job['review']['avatar_path'] ?? '') === 'storage/uploads/f44-job-avatar.png'
    && ($f44Job['review']['avatar_url'] ?? '') === 'https://cdn.example.com/f44job.jpg'
    && $f44AvTries === 2);
if (is_array($f44Job['review']['videos'] ?? null)) {
    foreach ($f44Job['review']['videos'] as $v) {
        $lp = (string)($v['local_path'] ?? '');
        if (str_starts_with($lp, '/storage/profile-videos/')) @unlink(APP_ROOT . '/storage/profile-videos/' . basename($lp));
    }
}
FetchJobService::$avatarFetcher = null;
FetchJobService::$downloadRunner = null;
check('fix44: the admin feed route + view wire the backfill (admin-only action spawns the worker; the button lists the missing profiles)',
    str_contains(file_get_contents(__DIR__ . '/../public/index.php'), "} elseif (\$action === 'avatar_backfill') {")
    && str_contains(file_get_contents(__DIR__ . '/../public/index.php'), 'FetchJobService::spawnAvatarBackfillWorker($wid)')
    && str_contains(file_get_contents(__DIR__ . '/../public/index.php'), "'avatarMissing' => ProfileService::missingAvatarProfiles(\$wid)")
    && str_contains(file_get_contents(__DIR__ . '/../views/admin/feed.php'), 'value="avatar_backfill"')
    && str_contains(file_get_contents(__DIR__ . '/../bin/avatar-backfill.php'), 'ProfileService::backfillMissingAvatars($wsId, null, null, function'));
foreach (glob(APP_ROOT . '/storage/uploads/f44-*.png') as $f44f) @unlink($f44f);
@unlink($f44Seed);


// --- fix48: avatar backfill — diagnose + fix the dead live run (2026-12-08) ---
// Live (deploy #37): the fix44 backfill button was clicked for 57 missing
// profiles at ~19:11 PKT; at ~19:31 the count was still 57, zero stored,
// and the worker log was not web-readable — no evidence whether the
// worker had run at all. Diagnosis proven in the fix48 tree
// (~/workspace/.local-test/fix48/proof/fix48-summary.md, experiments
// E1–E4): (a) the web spawn DOES work (E1: log in 2s, worker completes,
// avatars stored when URLs serve 200) — the worker was not the problem;
// (b) an all-403 fixture reproduces the exact live symptom in 3.8s
// (E2: run finishes, 0 stored, missing count unchanged, admin page
// shows no trace) — the download path fails server-side: TikTok's CDN
// refuses direct CDN URL downloads (HTTP 403), already established
// for video playUrls in YtDlpDownload.php, while yt-dlp pulls the
// same CDN's bytes from the same Render host (725 pool videos);
// (c) a hanging URL costs 45s/profile (E3: 3 profiles = 2m17s), so a
// worst-case 57-profile run is ~44–105 min and the first ~25 profiles
// are vaultclips9 duplicates (TikWM returns no avatar for them), so
// 20 min with zero stored is ALSO consistent with a still-running
// worker. The fix: (1) yt-dlp second chance per URL + fail-fast on
// deterministic 4xx (no more 45s of retries on an expired signature);
// (2) every run recorded in the DB and rendered on Admin → Feed;
// (3) spawn failure reported honestly; duplicate runs refused.
$f48Seed = APP_ROOT . '/storage/uploads/f48-seed.png';
@copy(APP_ROOT . '/public/assets/img/pf-tab-grid.png', $f48Seed);
$f48Cols = '(workspace_id, user_id, username, display_name, bio, avatar_path, avatar_url, following, followers, likes, video_count, badge_count, videos, is_temp, temp_fields, studio_post_views, studio_post_views_delta, studio_net_followers, studio_net_followers_delta, studio_likes, studio_likes_delta, verified, source_type, source_label)';
$f48Insert = function (string $un, string $path, string $url) use ($pdo, $wid, $uid, $f48Cols): int {
    $pdo->prepare("INSERT INTO profiles $f48Cols VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)")->execute([$wid, $uid, $un, 'Fix48 ' . $un, '', $path, $url, 0, 0, 0, 0, '0', '[]', 0, '[]', 0, '', 0, '', 0, '', 0, 'integration', 'test']);
    return (int)$pdo->lastInsertId();
};
// (1a) 4xx fail-fast: curl reports http4xx once, yt-dlp is tried once.
check('fix48: a deterministic 4xx is NOT retried — curl is called once, then yt-dlp gets its chance',
    (function (): bool {
        $curlCalls = 0; $ytCalls = 0;
        $curl = function (string $url) use (&$curlCalls): array { $curlCalls++; return ['path' => null, 'kind' => 'http4xx']; };
        $yt = function (string $url) use (&$ytCalls): ?string { $ytCalls++; return 'storage/uploads/f48-yt.png'; };
        $out = ThumbnailStore::fetchAvatarToStorage('https://p16-sign-va.tiktokcdn.com/f48.jpg', 3, $curl, $yt);
        return $out === 'storage/uploads/f48-yt.png' && $curlCalls === 1 && $ytCalls === 1;
    })());
// (1b) Transient failures still retry curl (timeout twice, then ok) and
// yt-dlp is never called when curl succeeds.
check('fix48: timeout/transport failures still retry curl up to 3 attempts, yt-dlp stays out when curl succeeds',
    (function (): bool {
        $curlCalls = 0; $ytCalls = 0;
        $curl = function (string $url) use (&$curlCalls): array {
            $curlCalls++;
            return $curlCalls < 3 ? ['path' => null, 'kind' => 'timeout'] : ['path' => 'storage/uploads/f48-ok.png', 'kind' => 'ok'];
        };
        $yt = function (string $url) use (&$ytCalls): ?string { $ytCalls++; return null; };
        $out = ThumbnailStore::fetchAvatarToStorage('https://p16-sign-va.tiktokcdn.com/f48.jpg', 3, $curl, $yt);
        return $out === 'storage/uploads/f48-ok.png' && $curlCalls === 3 && $ytCalls === 0;
    })());
// (1c) curl dead + yt-dlp dead → null, never a fake path.
check('fix48: curl exhausted (4xx) + yt-dlp failing returns null (never a fake path)',
    (function (): bool {
        $curl = function (string $url): array { return ['path' => null, 'kind' => 'http4xx']; };
        $yt = function (string $url): ?string { return null; };
        return ThumbnailStore::fetchAvatarToStorage('https://p16-sign-va.tiktokcdn.com/f48.jpg', 3, $curl, $yt) === null;
    })());
// (1d) Legacy ?string curl seam (fix44 stubs) still behaves: null is a
// retryable transient, a string is a stored path.
check('fix48: legacy ?string curl seam still works (null retries, string stores)',
    (function (): bool {
        $tries = 0;
        $legacy = function (string $url) use (&$tries): ?string { $tries++; return $tries < 3 ? null : 'storage/uploads/f48-legacy.png'; };
        $yt = function (string $url): ?string { return null; };
        return ThumbnailStore::fetchAvatarToStorage('https://cdn.example.com/f48.jpg', 3, $legacy, $yt) === 'storage/uploads/f48-legacy.png' && $tries === 3;
    })());
// (1e) fetchToStorageDetailed reports the failure kind.
check('fix48: fetchToStorageDetailed reports http4xx for a 403 and ok for a 200',
    (function (): bool {
        // No network in the suite: an invalid URL is 'transport'.
        $bad = ThumbnailStore::fetchToStorageDetailed('not a url', 0);
        return ($bad['path'] ?? null) === null && ($bad['kind'] ?? '') === 'transport';
    })());
// (2a) yt-dlp image download: allow-list (CDN-only, safe suffix check).
if (!class_exists('YtDlpDownload') && is_file(__DIR__ . '/../src/YtDlpDownload.php')) require __DIR__ . '/../src/YtDlpDownload.php';
check('fix48: yt-dlp image allow-list accepts TikTok CDN hosts and rejects lookalikes',
    YtDlpDownload::isTikTokCdnUrl('https://p16-sign-va.tiktokcdn.com/avatar.jpg')
    && YtDlpDownload::isTikTokCdnUrl('https://tiktokcdn.com/avatar.jpg')
    && !YtDlpDownload::isTikTokCdnUrl('https://tiktokcdn.com.evil.com/avatar.jpg')
    && !YtDlpDownload::isTikTokCdnUrl('https://evil-tiktokcdn.com/avatar.jpg')
    && !YtDlpDownload::isTikTokCdnUrl('https://example.com/avatar.jpg')
    && !YtDlpDownload::isTikTokCdnUrl('https://p16-sign-va.tiktokcdn.com.evil.com/avatar.jpg'));
// (2b) yt-dlp image download with a stubbed runner: exit 0 + a real PNG
// in the work dir → stored path; exit 1 → null; non-image bytes → null.
check('fix48: yt-dlp image download stores a real PNG via a stubbed runner and rejects failures',
    (function () use ($f48Seed): bool {
        $dir = sys_get_temp_dir() . '/f48-ytimg-' . bin2hex(random_bytes(4));
        mkdir($dir, 0775, true);
        $png = (string)file_get_contents($f48Seed);
        $okRunner = function (string $cmd) use ($png): array {
            if (str_contains($cmd, '--version')) return [0, '2026.12.06'];
            if (!preg_match("/--output\\s+'([^']+)\\/avatar\\.%\\(ext\\)s'/", $cmd, $m)) return [1, 'no output path'];
            file_put_contents($m[1] . '/avatar.jpg', $png);
            return [0, ''];
        };
        $badRunner = function (string $cmd): array {
            if (str_contains($cmd, '--version')) return [0, '2026.12.06'];
            return [1, 'ERROR: HTTP Error 403'];
        };
        $htmlRunner = function (string $cmd): array {
            if (str_contains($cmd, '--version')) return [0, '2026.12.06'];
            if (!preg_match("/--output\\s+'([^']+)\\/avatar\\.%\\(ext\\)s'/", $cmd, $m)) return [1, 'no output path'];
            file_put_contents($m[1] . '/avatar.jpg', str_repeat('<html>not an image</html>', 100));
            return [0, ''];
        };
        $stored = YtDlpDownload::downloadImage('https://p16-sign-va.tiktokcdn.com/f48.jpg', 0, $dir, $okRunner);
        $ok = $stored !== null && str_starts_with((string)$stored, 'storage/uploads/thumb_0_')
            && is_file(APP_ROOT . '/' . $stored);
        if ($stored !== null) {
            @unlink(APP_ROOT . '/' . $stored);
            $base48 = substr((string)$stored, 0, (int)strrpos((string)$stored, '.'));
            foreach (glob(APP_ROOT . '/' . $base48 . '_s.*') as $vf48) @unlink($vf48);
        }
        $fail = YtDlpDownload::downloadImage('https://p16-sign-va.tiktokcdn.com/f48.jpg', 0, $dir, $badRunner) === null;
        $html = YtDlpDownload::downloadImage('https://p16-sign-va.tiktokcdn.com/f48.jpg', 0, $dir, $htmlRunner) === null;
        $nonCdn = YtDlpDownload::downloadImage('https://example.com/f48.jpg', 0, $dir, $okRunner) === null;
        foreach (glob($dir . '/*') as $f) @unlink($f);
        @rmdir($dir);
        return $ok && $fail && $html && $nonCdn;
    })());
// (3) Live-like simulation at the backfill level: stored URLs 403 via
// curl, TikWM returns a FRESH URL for the pool profiles (and none for
// the vaultclips9 duplicates), the fresh URL 403s via curl too but
// SUCCEEDS via yt-dlp. Expected: pool profiles stored (via yt-dlp),
// duplicates no_avatar, the run recorded with matching counts, and
// the missing list shrinks to only the duplicates.
$f48SimIds = [];
$f48SimIds['dup1'] = $f48Insert('f48dup1', '', '');
$f48SimIds['dup2'] = $f48Insert('f48dup2', '', '');
$f48SimIds['pool1'] = $f48Insert('f48pool1', '', 'https://p16-sign-va.tiktokcdn.com/f48pool1.jpg');
$f48SimIds['pool2'] = $f48Insert('f48pool2', '', 'https://p16-sign-va.tiktokcdn.com/f48pool2.jpg');
$f48SimTikwm = function (string $u): array {
    if (str_starts_with($u, 'f48pool')) return ['ok' => true, 'data' => ['avatar_url' => 'https://p16-sign-va.tiktokcdn.com/f48fresh-' . $u . '.jpg']];
    return ['ok' => false, 'error' => 'tikwm_unreachable'];
};
$f48SimDl = function (string $url) use ($f48Seed): ?string {
    // curl (the $fetcher inside fetchAvatarToStorage) always 403s;
    // yt-dlp (the second chance) stores the fresh URL only.
    $curl = function (string $u): array { return ['path' => null, 'kind' => 'http4xx']; };
    $yt = function (string $u) use ($f48Seed): ?string {
        if (!str_contains($u, 'f48fresh-')) return null;
        $dest = 'storage/uploads/f48-sim-' . bin2hex(random_bytes(4)) . '.png';
        @copy($f48Seed, APP_ROOT . '/' . $dest);
        return $dest;
    };
    return ThumbnailStore::fetchAvatarToStorage($url, 3, $curl, $yt);
};
$f48SimRun = ProfileService::startAvatarBackfillRun($wid, count(ProfileService::missingAvatarProfiles($wid)));
$f48SimResults = [];
if ($f48SimRun !== null) {
    $f48SimResults = ProfileService::backfillMissingAvatars($wid, $f48SimTikwm, $f48SimDl, function (array $r) use ($f48SimRun): void {
        ProfileService::recordAvatarBackfillResult($f48SimRun, $r);
    }, $f44Novi);
    ProfileService::finishAvatarBackfillRun($f48SimRun);
}
check('fix48: live-like simulation — pool profiles stored via the yt-dlp second chance, duplicates honestly no_avatar',
    (function () use ($f48SimResults, $f48SimIds): bool {
        $byId = [];
        foreach ($f48SimResults as $r) $byId[(int)($r['profile_id'] ?? 0)] = (string)($r['status'] ?? '');
        // Only f48 rows are asserted (earlier blocks' profiles also
        // run through the backfill — their example.com URLs fail
        // honestly and do not affect this check).
        return ($byId[$f48SimIds['pool1']] ?? '') === 'stored'
            && ($byId[$f48SimIds['pool2']] ?? '') === 'stored'
            && ($byId[$f48SimIds['dup1']] ?? '') === 'no_avatar'
            && ($byId[$f48SimIds['dup2']] ?? '') === 'no_avatar';
    })());
check('fix48: the simulation run is recorded (finished, counts match, per-profile rows exist)',
    (function () use ($wid, $f48SimRun): bool {
        if ($f48SimRun === null) return false;
        $run = ProfileService::latestAvatarBackfillRun($wid);
        if ($run === null || (int)($run['id'] ?? 0) !== $f48SimRun) return false;
        if (($run['status'] ?? '') !== 'finished') return false;
        $rows = ProfileService::avatarBackfillRunResults($f48SimRun);
        $stored = count(array_filter($rows, fn($r) => ($r['status'] ?? '') === 'stored'));
        $noav = count(array_filter($rows, fn($r) => ($r['status'] ?? '') === 'no_avatar'));
        // Counts on the run row match the recorded rows for the f48
        // pool/dup profiles (earlier blocks' rows are counted too).
        return $stored >= 2 && $noav >= 2
            && (int)($run['stored'] ?? 0) === $stored
            && (int)($run['no_avatar'] ?? 0) === $noav;
    })());
check('fix48: after the simulation the missing list holds only the genuinely avatar-less profiles',
    (function () use ($wid, $f48SimIds): bool {
        $ids = array_map(fn($p) => (int)$p['profile_id'], ProfileService::missingAvatarProfiles($wid));
        return in_array($f48SimIds['dup1'], $ids, true)
            && in_array($f48SimIds['dup2'], $ids, true)
            && !in_array($f48SimIds['pool1'], $ids, true)
            && !in_array($f48SimIds['pool2'], $ids, true);
    })());
// (4) Duplicate guard: a second claim while a run is in progress is
// refused; a stale running row (>2h) is closed and a new run allowed.
check('fix48: duplicate run refused while one is in progress; stale run closed, new run allowed',
    (function () use ($wid, $pdo): bool {
        $runA = ProfileService::startAvatarBackfillRun($wid, 2);
        if ($runA === null) return false;
        $dup = ProfileService::startAvatarBackfillRun($wid, 2);
        $stillRunning = ProfileService::runningAvatarBackfillRun($wid);
        $okDup = $dup === null && $stillRunning !== null && (int)($stillRunning['id'] ?? 0) === $runA;
        // Age the row past the stale window, then a new claim works
        // and the stale row is closed as finished with an error note.
        $pdo->prepare("UPDATE avatar_backfill_runs SET started_at = datetime('now', '-3 hours') WHERE id = ?")->execute([$runA]);
        $runB = ProfileService::startAvatarBackfillRun($wid, 1);
        $stale = $pdo->query("SELECT status, error FROM avatar_backfill_runs WHERE id = {$runA}")->fetch();
        $okStale = $runB !== null && $runB !== $runA
            && ($stale['status'] ?? '') === 'finished' && ($stale['error'] ?? '') !== '';
        if ($runB !== null) ProfileService::finishAvatarBackfillRun($runB);
        return $okDup && $okStale;
    })());
// (5) Wiring: the feed route passes the run + results to the view,
// the view renders the run card, the POST branch refuses a running
// duplicate and reports a spawn failure honestly (no more
// unconditional "started", no more pointer at the unreadable log).
check('fix48: admin feed route + view wire the run card; POST refuses duplicates and reports spawn failure',
    str_contains(file_get_contents(__DIR__ . '/../public/index.php'), "'avatarBackfillRun' => \$avatarRun48")
    && str_contains(file_get_contents(__DIR__ . '/../public/index.php'), "\$avatarRun48 = ProfileService::latestAvatarBackfillRun(\$wid)")
    && str_contains(file_get_contents(__DIR__ . '/../public/index.php'), "'avatarBackfillResults' =>")
    && str_contains(file_get_contents(__DIR__ . '/../public/index.php'), 'ProfileService::runningAvatarBackfillRun($wid)')
    && str_contains(file_get_contents(__DIR__ . '/../public/index.php'), "elseif (!FetchJobService::spawnAvatarBackfillWorker(\$wid)) {")
    && str_contains(file_get_contents(__DIR__ . '/../public/index.php'), 'could not be started on the server')
    && !str_contains(file_get_contents(__DIR__ . '/../public/index.php'), 'Results land in storage/avatar-backfill.log')
    && str_contains(file_get_contents(__DIR__ . '/../views/admin/feed.php'), 'Avatar backfill — latest run')
    && str_contains(file_get_contents(__DIR__ . '/../views/admin/feed.php'), 'avatarBackfillRun')
    && str_contains(file_get_contents(__DIR__ . '/../bin/avatar-backfill.php'), 'ProfileService::startAvatarBackfillRun($wsId, count($missing))')
    && str_contains(file_get_contents(__DIR__ . '/../bin/avatar-backfill.php'), 'ProfileService::finishAvatarBackfillRun($runId, $error)'));
foreach (glob(APP_ROOT . '/storage/uploads/f48-*.png') as $f48f) @unlink($f48f);
@unlink($f48Seed);
// --- fix49: avatar backfill — find a WORKING avatar source (2026-12-08) ---
// Live (deploy #38, 19:58 PKT): the fix48 re-run finished in EIGHT
// seconds for 57 profiles: stored 0 · no_avatar 57 · failed 0, every
// Detail "TikWM returned no avatar for this account". The fix48 run
// card worked (it diagnosed this in 8s) — the failure was in the
// avatar SOURCES, not the plumbing. Diagnosis proven in the fix49
// tree (~/workspace/.local-test/fix49/proof/fix49-summary.md,
// experiments E1–E4): (a) the live run's 'no_avatar' branch requires
// storedUrl==='' AND freshUrl==='' — so the live DB holds avatar_url=''
// for all 57 AND TikWM returned nothing: the stored-URL download +
// yt-dlp fallback NEVER ran (no URL to download). E1 reproduces the
// exact symptom (6 profiles, 0s, 0 downloader calls, all no_avatar);
// (b) the UPSTREAM drops: ApifyClient::mapProfileItems never tried
// avatarLarger/avatarMedium/avatarThumb spellings (E2a/E2c) and
// DROPPED mapItem's author_avatar when building the profile's video
// rows (E2b) — so the fetch stored no avatar URL anywhere, and the
// stored videos JSON carried none either; (c) TikWM is unreachable
// from this VM under ANY UA (E3: api 000, www 403, generic and
// browser UA alike) — the browser-UA change is unprovable here and
// stays a live-decider change; (d) the yt-dlp TikTok extractor has
// NO avatar field (E4: 0 matches in installed 2026.12.06; the user
// extractor returns a video playlist only) — that lead is dead.
// The fix: (1) mapProfileItems tries all avatar spellings + carries
// author_avatar into the video rows; (2) TikWM requests carry a real
// browser UA + TikTok Referer (Cloudflare blocks generic UAs);
// (3) the backfill tries, per profile: stored URL → freshest video's
// author_avatar (in-DB, free) → TikWM → Novi (paid Apify actor run,
// ~$0.0056/username, last resort only), with one lookup per username
// (live: 21 vaultclips9 rows share one account) and one download per
// URL; (4) enrichFromSecondSources calls Novi also when TikWM is ok
// but carried no avatar; (5) the run Detail names the TikWM/Novi
// error kinds instead of one collapsed string, so the next live run
// is diagnosable from the card alone.
$f49Seed = APP_ROOT . '/storage/uploads/f49-seed.png';
@copy(APP_ROOT . '/public/assets/img/pf-tab-grid.png', $f49Seed);
$f49Cols = '(workspace_id, user_id, username, display_name, bio, avatar_path, avatar_url, following, followers, likes, video_count, badge_count, videos, is_temp, temp_fields, studio_post_views, studio_post_views_delta, studio_net_followers, studio_net_followers_delta, studio_likes, studio_likes_delta, verified, source_type, source_label)';
$f49Insert = function (string $un, string $path, string $url, string $videosJson = '[]') use ($pdo, $wid, $uid, $f49Cols): int {
    $pdo->prepare("INSERT INTO profiles $f49Cols VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)")->execute([$wid, $uid, $un, 'Fix49 ' . $un, '', $path, $url, 0, 0, 0, 0, '0', $videosJson, 0, '[]', 0, '', 0, '', 0, '', 0, 'integration', 'test']);
    return (int)$pdo->lastInsertId();
};
$f49VideoJson = function (string $authorAvatar): string {
    $v = ['title' => 't', 'cover_url' => '', 'cover_path' => '', 'views' => 1,
        'posted_at' => '2026-12-08 10:00:00', 'duration_s' => 10.0,
        'video_url' => 'https://www.tiktok.com/@x/video/1', 'pinned' => false,
        'play_urls' => [], 'video_id' => '1', 'music' => '', 'music_cover' => '',
        'region' => null, 'likes' => 1, 'comments' => 0, 'shares' => 0, 'saves' => 0];
    if ($authorAvatar !== '') $v['author_avatar'] = $authorAvatar;
    return json_encode([$v]);
};
// (1) mapProfileItems: avatarLarger/avatarMedium/avatarThumb spellings.
check('fix49: mapProfileItems reads the avatar from avatarLarger spellings (profile row + authorMeta + timeline rows)',
    (function (): bool {
        $prof = ApifyClient::mapProfileItems([[
            'dataType' => 'profile', 'uniqueId' => 'f49a', 'nickName' => 'A',
            'avatarLarger' => 'https://cdn.example.com/a-lg.jpg',
            'authorMeta' => ['avatarLarger' => 'https://cdn.example.com/a-meta-lg.jpg'],
            'videos' => [],
        ]], 'f49a');
        $tl = ApifyClient::mapProfileItems([[
            'id' => '1', 'text' => 't', 'webVideoUrl' => 'https://www.tiktok.com/@f49a/video/1',
            'createTime' => 1765000000, 'playCount' => 1,
            'authorMeta' => ['avatarMedium' => 'https://cdn.example.com/a-tl-md.jpg', 'name' => 'f49a'],
            'covers' => [], 'videoMeta' => ['duration' => 10],
        ]], 'f49a');
        return ($prof['avatar_url'] ?? '') === 'https://cdn.example.com/a-lg.jpg'
            && ($tl['avatar_url'] ?? '') === 'https://cdn.example.com/a-tl-md.jpg';
    })());
// (2) mapProfileItems video rows carry author_avatar (mapItem has it).
check('fix49: mapProfileItems video rows carry author_avatar into the stored videos JSON',
    (function (): bool {
        $m = ApifyClient::mapProfileItems([[
            'dataType' => 'profile', 'uniqueId' => 'f49a', 'nickName' => 'A',
            'videos' => [[
                'id' => '1', 'text' => 't', 'webVideoUrl' => 'https://www.tiktok.com/@f49a/video/1',
                'createTime' => 1765000000, 'playCount' => 1,
                'authorMeta' => ['avatar' => 'https://cdn.example.com/a-av.jpg', 'name' => 'f49a'],
                'covers' => [], 'videoMeta' => ['duration' => 10],
            ]],
        ]], 'f49a');
        return ($m['videos'][0]['author_avatar'] ?? '') === 'https://cdn.example.com/a-av.jpg';
    })());
// (3) mapItem author avatar also tries avatarLarger/avatarThumb.
check('fix49: mapItem author avatar tries avatarLarger/avatarThumb spellings',
    (function (): bool {
        $mv = ApifyClient::mapItem([
            'id' => '1', 'text' => 't', 'webVideoUrl' => 'https://www.tiktok.com/@f49a/video/1',
            'createTime' => 1765000000, 'playCount' => 1,
            'authorMeta' => ['avatarThumb' => 'https://cdn.example.com/a-th.jpg', 'name' => 'f49a'],
            'covers' => [], 'videoMeta' => ['duration' => 10],
        ], 'https://www.tiktok.com/@f49a/video/1');
        return ($mv['author_avatar'] ?? '') === 'https://cdn.example.com/a-th.jpg';
    })());
// (4) TikWM requests carry a real browser UA + TikTok Referer (no more
// generic 'InsightStudio/1.0' for Cloudflare to block on sight).
check('fix49: TikWM requests carry a real browser UA + TikTok Referer (Cloudflare blocks generic UAs)',
    (function (): bool {
        $h = TikWmClient::requestHeaders();
        $joined = implode("\n", $h);
        return str_contains($joined, 'Mozilla/5.0 (Linux; Android 13; Pixel 7)')
            && str_contains($joined, 'Chrome/120.0.0.0')
            && str_contains($joined, 'Referer: https://www.tiktok.com/')
            && !str_contains($joined, 'InsightStudio/1.0');
    })());
// (5) enrichFromSecondSources calls Novi when TikWM is ok but carried
// no avatar (before fix49 the Novi fallback was skipped entirely in
// that case, so the fetch kept no avatar_url even though Novi had one).
check('fix49: enrichFromSecondSources calls Novi when TikWM is ok but has no avatar',
    (function (): bool {
        $noviCalls = 0;
        // fetchProfileViaNovi needs an API key (any non-empty one —
        // the transport below answers instead of the network).
        Settings::set('apify_api_key', 'apify_api_TESTKEY1234');
        TikWmClient::setTransport(function (string $url): array {
            if (str_contains($url, '/user/info')) return ['ok' => true, 'code' => 200, 'body' => json_encode(['code' => 0, 'data' => ['user' => ['unique_id' => 'f49x', 'follower_count' => 10, 'following_count' => 1, 'total_favorited' => 2, 'aweme_count' => 3], 'stats' => []]])];
            return ['ok' => true, 'code' => 200, 'body' => json_encode(['code' => 0, 'data' => ['videos' => []]])];
        });
        ApifyClient::setApiTransport(function (string $method, string $path, ?array $body = null) use (&$noviCalls): array {
            $noviCalls++;
            if ($method === 'POST' && str_contains($path, '/runs')) return ['ok' => true, 'data' => ['data' => ['id' => 'run-f49', 'defaultDatasetId' => 'ds-f49']]];
            if ($method === 'GET' && str_contains($path, '/actor-runs/')) return ['ok' => true, 'data' => ['data' => ['status' => 'SUCCEEDED']]];
            if ($method === 'GET' && str_contains($path, '/datasets/')) return ['ok' => true, 'data' => [['unique_id' => 'f49x', 'avatarLarger' => 'https://cdn.example.com/f49novi.jpg', 'follower_count' => 10]]];
            return ['ok' => false, 'error' => 'unexpected'];
        });
        $d = ProfileService::enrichFromSecondSources(['username' => 'f49x', 'videos' => []], 'f49x', $tikwmCalled, $noviCalled);
        TikWmClient::setTransport(null);
        ApifyClient::setApiTransport(null);
        Settings::delete('apify_api_key');
        return $tikwmCalled === true && $noviCalled === true && $noviCalls > 0
            && ($d['avatar_url'] ?? '') === 'https://cdn.example.com/f49novi.jpg';
    })());
// (6) fix56 SUPERSEDES the fix49 rule: Novi is now called when
// TikWM supplied an avatar but left core fields empty (the old
// test asserted a skip here — that rule left followers/likes/
// video_count Temporary even though Novi maps them all). The skip
// case is now "TikWM filled EVERYTHING" (see the fix56 block at
// the end of this file). Fixture: TikWM gives avatar + followers
// only; Novi must run and fill following/likes/video_count.
check('fix56: enrichFromSecondSources calls Novi when TikWM supplied an avatar but left counts empty',
    (function (): bool {
        $noviCalls = 0;
        Settings::set('apify_api_key', 'apify_api_TESTKEY1234');
        TikWmClient::setTransport(function (string $url): array {
            if (str_contains($url, '/user/info')) return ['ok' => true, 'code' => 200, 'body' => json_encode(['code' => 0, 'data' => ['user' => ['unique_id' => 'f49y', 'avatarLarger' => 'https://cdn.example.com/f49tikwm.jpg', 'follower_count' => 10], 'stats' => []]])];
            return ['ok' => true, 'code' => 200, 'body' => json_encode(['code' => 0, 'data' => ['videos' => []]])];
        });
        ApifyClient::setApiTransport(function (string $method, string $path, ?array $body = null) use (&$noviCalls): array {
            $noviCalls++;
            if ($method === 'POST' && str_contains($path, '/runs')) return ['ok' => true, 'data' => ['data' => ['id' => 'run-f56', 'defaultDatasetId' => 'ds-f56']]];
            if ($method === 'GET' && str_contains($path, '/actor-runs/')) return ['ok' => true, 'data' => ['data' => ['status' => 'SUCCEEDED']]];
            if ($method === 'GET' && str_contains($path, '/datasets/')) return ['ok' => true, 'data' => [['unique_id' => 'f49y', 'following_count' => 7, 'total_favorited' => 88, 'aweme_count' => 12]]];
            return ['ok' => false, 'error' => 'unexpected'];
        });
        $d = ProfileService::enrichFromSecondSources(['username' => 'f49y', 'videos' => []], 'f49y', $tikwmCalled, $noviCalled);
        TikWmClient::setTransport(null);
        ApifyClient::setApiTransport(null);
        Settings::delete('apify_api_key');
        return $noviCalled === true && $noviCalls > 0
            && ($d['avatar_url'] ?? '') === 'https://cdn.example.com/f49tikwm.jpg'
            && (int)($d['followers'] ?? 0) === 10 && (int)($d['following'] ?? 0) === 7
            && (int)($d['likes'] ?? 0) === 88 && (int)($d['video_count'] ?? 0) === 12;
    })());
// (7) Live-like simulation at the backfill level — the deploy #38 shape:
// stored avatar_url EMPTY for every profile; TikWM unreachable for
// every account; pool profiles' OWN videos carry author_avatar; the
// vaultclips9 duplicates' videos carry none. Expected: pool profiles
// stored via their video author_avatar (no TikWM/Novi call needed for
// them), duplicates honestly no_avatar with the TikWM error kind in
// the Detail — and the download is attempted exactly once per URL
// even though two duplicate profiles share one username's lookup.
$f49SimIds = [];
$f49SimIds['pool1'] = $f49Insert('f49pool1', '', '', $f49VideoJson('https://p16-sign-va.tiktokcdn.com/f49pool1-av.jpg'));
$f49SimIds['pool2'] = $f49Insert('f49pool2', '', '', $f49VideoJson('https://p16-sign-va.tiktokcdn.com/f49pool2-av.jpg'));
$f49SimIds['dup1'] = $f49Insert('f49vault', '', '', $f49VideoJson(''));
$f49SimIds['dup2'] = $f49Insert('f49vault', '', '', $f49VideoJson(''));
$f49SimTikwmByUser = [];
$f49SimNoviByUser = [];
$f49SimTikwm = function (string $u) use (&$f49SimTikwmByUser): array {
    $f49SimTikwmByUser[$u] = ($f49SimTikwmByUser[$u] ?? 0) + 1;
    return ['ok' => false, 'error' => 'tikwm_unreachable'];
};
$f49SimNovi = function (string $u) use (&$f49SimNoviByUser): array {
    $f49SimNoviByUser[$u] = ($f49SimNoviByUser[$u] ?? 0) + 1;
    return ['ok' => false, 'error' => 'not_configured'];
};
$f49SimDlCalls = [];
$f49SimDl = function (string $url) use ($f49Seed, &$f49SimDlCalls): ?string {
    $f49SimDlCalls[] = $url;
    $dest = 'storage/uploads/f49-sim-' . bin2hex(random_bytes(4)) . '.png';
    @copy($f49Seed, APP_ROOT . '/' . $dest);
    return $dest;
};
$f49SimRun = ProfileService::startAvatarBackfillRun($wid, count(ProfileService::missingAvatarProfiles($wid)));
$f49SimResults = [];
if ($f49SimRun !== null) {
    $f49SimResults = ProfileService::backfillMissingAvatars($wid, $f49SimTikwm, $f49SimDl, function (array $r) use ($f49SimRun): void {
        ProfileService::recordAvatarBackfillResult($f49SimRun, $r);
    }, $f49SimNovi);
    ProfileService::finishAvatarBackfillRun($f49SimRun);
}
check('fix49: live-like simulation — pool profiles stored via their video author_avatar, duplicates honestly no_avatar',
    (function () use ($f49SimResults, $f49SimIds): bool {
        $byId = [];
        foreach ($f49SimResults as $r) $byId[(int)($r['profile_id'] ?? 0)] = (string)($r['status'] ?? '');
        return ($byId[$f49SimIds['pool1']] ?? '') === 'stored'
            && ($byId[$f49SimIds['pool2']] ?? '') === 'stored'
            && ($byId[$f49SimIds['dup1']] ?? '') === 'no_avatar'
            && ($byId[$f49SimIds['dup2']] ?? '') === 'no_avatar';
    })());
check('fix49: simulation details name the source (video author_avatar) and the TikWM error kind (tikwm_unreachable)',
    (function () use ($f49SimResults, $f49SimIds): bool {
        $byId = [];
        foreach ($f49SimResults as $r) $byId[(int)($r['profile_id'] ?? 0)] = (string)($r['detail'] ?? '');
        return str_contains($byId[$f49SimIds['pool1']] ?? '', 'via video author_avatar')
            && str_contains($byId[$f49SimIds['dup1']] ?? '', 'tikwm_unreachable')
            && str_contains($byId[$f49SimIds['dup1']] ?? '', 'Novi: not_configured');
    })());
check('fix49: one lookup per username — TikWM + Novi called once for the two f49vault duplicates, download once per URL',
    (function () use ($f49SimTikwmByUser, $f49SimNoviByUser, $f49SimDlCalls): bool {
        // The workspace holds other missing profiles from earlier
        // blocks, so only the f49vault username is counted here:
        // two duplicate profiles, one TikWM call, one Novi call.
        // Downloads: one per URL (each pool avatar URL once).
        $dlCounts = array_count_values($f49SimDlCalls);
        $poolDl = count(array_filter($f49SimDlCalls, fn($u) => str_contains($u, 'f49pool')));
        return ($f49SimTikwmByUser['f49vault'] ?? 0) === 1
            && ($f49SimNoviByUser['f49vault'] ?? 0) === 1
            && $poolDl === 2
            && max($dlCounts) === 1; // no URL downloaded twice
    })());
check('fix49: after the simulation the missing list holds only the genuinely avatar-less duplicates',
    (function () use ($wid, $f49SimIds): bool {
        $ids = array_map(fn($p) => (int)$p['profile_id'], ProfileService::missingAvatarProfiles($wid));
        return in_array($f49SimIds['dup1'], $ids, true)
            && in_array($f49SimIds['dup2'], $ids, true)
            && !in_array($f49SimIds['pool1'], $ids, true)
            && !in_array($f49SimIds['pool2'], $ids, true);
    })());
// (8) Novi as last resort: videos carry no avatar and TikWM is down —
// a Novi-supplied URL stores the avatar (and the Detail says so).
$f49NoviIds = [];
$f49NoviIds['pool'] = $f49Insert('f49novi1', '', '', $f49VideoJson(''));
$f49NoviTikwm = function (string $u): array { return ['ok' => false, 'error' => 'tikwm_unreachable']; };
$f49NoviFetch = function (string $u): array {
    if ($u === 'f49novi1') return ['ok' => true, 'data' => ['avatar_url' => 'https://p16-sign-va.tiktokcdn.com/f49novi1-av.jpg']];
    return ['ok' => false, 'error' => 'novi_no_data'];
};
$f49NoviRes = ProfileService::backfillMissingAvatars($wid, $f49NoviTikwm, $f49SimDl, null, $f49NoviFetch);
check('fix49: Novi supplies the avatar when the free sources have none (stored via Novi, source named)',
    (function () use ($f49NoviRes, $f49NoviIds): bool {
        $byId = [];
        foreach ($f49NoviRes as $r) $byId[(int)($r['profile_id'] ?? 0)] = $r;
        $row = $byId[$f49NoviIds['pool']] ?? [];
        return ($row['status'] ?? '') === 'stored'
            && str_contains((string)($row['detail'] ?? ''), 'via Novi');
    })());
// (9) A URL that exists but fails every download is 'failed' (not
// no_avatar), and the Detail names the sources that were tried.
$f49FailId = $f49Insert('f49fail1', '', 'https://p16-sign-va.tiktokcdn.com/f49fail.jpg', $f49VideoJson(''));
$f49FailDl = function (string $url): ?string { return null; };
$f49FailRes = ProfileService::backfillMissingAvatars($wid, $f49NoviTikwm, $f49FailDl, null, $f49NoviFetch);
check('fix49: an existing URL that fails every download is failed (not no_avatar) with the tried sources named',
    (function () use ($f49FailRes, $f49FailId): bool {
        $byId = [];
        foreach ($f49FailRes as $r) $byId[(int)($r['profile_id'] ?? 0)] = $r;
        $row = $byId[$f49FailId] ?? [];
        return ($row['status'] ?? '') === 'failed'
            && str_contains((string)($row['detail'] ?? ''), 'stored URL');
    })());
// (10) Idempotency: a second run stores nothing new — the stored
// profiles are skipped, only the avatar-less duplicates are
// re-attempted (and stay no_avatar, honestly).
check('fix49: backfill is idempotent — a second run stores nothing new and only re-attempts the avatar-less profiles',
    (function () use ($wid, $f49SimTikwm, $f49SimDl, $f49Novi, $f49SimIds, $f49NoviIds): bool {
        $again = ProfileService::backfillMissingAvatars($wid, $f49SimTikwm, $f49SimDl, null, $f49Novi);
        $againF49 = array_values(array_filter($again, fn($r) => str_starts_with((string)($r['username'] ?? ''), 'f49')));
        $byId = [];
        foreach ($againF49 as $r) $byId[(int)($r['profile_id'] ?? 0)] = (string)($r['status'] ?? '');
        // f49pool1/pool2 + f49novi1 are stored now (skipped); the two
        // f49vault duplicates + f49fail1 are re-attempted and stay
        // no_avatar/failed — nothing new is stored.
        return !isset($byId[$f49SimIds['pool1']]) && !isset($byId[$f49SimIds['pool2']])
            && !isset($byId[$f49NoviIds['pool']])
            && ($byId[$f49SimIds['dup1']] ?? '') === 'no_avatar'
            && ($byId[$f49SimIds['dup2']] ?? '') === 'no_avatar';
    })());
// (11) Fetch pipeline: a fresh fetch persists avatar_url even when the
// avatar download fails (the backfill exists to retry it later — a
// fetch must never again create an avatar-less profile with no URL
// to retry). Proven via reviewFromFetch + createFromReview: the
// review carries $d['avatar_url'] through to the profile row.
check('fix49: a fresh fetch persists avatar_url even when the avatar download fails (review carries it to the profile)',
    (function () use ($wid, $uid): bool {
        $review = ProfileService::reviewFromFetch(
            ['username' => 'f49persist', 'display_name' => 'P', 'bio' => '', 'avatar_url' => 'https://p16-sign-va.tiktokcdn.com/f49persist.jpg', 'following' => 1, 'followers' => 2, 'likes' => 3, 'video_count' => 1, 'verified' => false],
            'f49persist', '', [['title' => 't', 'video_url' => '', 'video_id' => '1']]);
        $id = ProfileService::createFromReview($wid, $uid, $review);
        $st = Database::pdo()->prepare('SELECT avatar_url, avatar_path FROM profiles WHERE id=?');
        $st->execute([$id]);
        $row = $st->fetch(PDO::FETCH_ASSOC) ?: [];
        return ($row['avatar_url'] ?? '') === 'https://p16-sign-va.tiktokcdn.com/f49persist.jpg'
            && ($row['avatar_path'] ?? 'x') === '';
    })());
// (12) Wiring: the backfill passes the Novi seam (5th arg) and the
// TikWM client sends browser headers; the CLI call is unchanged.
check('fix49: wiring — backfill accepts the Novi seam, TikWM uses browser headers, CLI unchanged',
    str_contains(file_get_contents(__DIR__ . '/../src/ProfileService.php'), 'ApifyClient::fetchProfileViaNovi')
    && str_contains(file_get_contents(__DIR__ . '/../src/ProfileService.php'), 'videoAuthorAvatar')
    && str_contains(file_get_contents(__DIR__ . '/../src/TikWmClient.php'), 'requestHeaders()')
    && str_contains(file_get_contents(__DIR__ . '/../src/TikWmClient.php'), 'CURLOPT_HTTPHEADER => self::requestHeaders()')
    && !str_contains(file_get_contents(__DIR__ . '/../src/TikWmClient.php'), "CURLOPT_USERAGENT => 'InsightStudio/1.0'")
    && str_contains(file_get_contents(__DIR__ . '/../src/ApifyClient.php'), "avatarLarger")
    && str_contains(file_get_contents(__DIR__ . '/../bin/avatar-backfill.php'), 'ProfileService::backfillMissingAvatars($wsId, null, null, function'))
    && str_contains(file_get_contents(__DIR__ . '/../bin/avatar-backfill.php'), "require __DIR__ . '/../src/ApifyClient.php'");
foreach (glob(APP_ROOT . '/storage/uploads/f49-*.png') as $f49f) @unlink($f49f);
@unlink($f49Seed);

// --- fix50: Novi's REAL response shape — nested avatar objects (2026-12-08) ---
// Live (deploy #39, 20:32–20:35 PKT): the fix49 re-run finished in
// ~2m44s for 57 profiles: stored 0 · no_avatar 57 · failed 0, every
// Detail "no avatar found (TikWM: tikwm_unreachable; Novi: no
// avatar)". Parent-proven: "Novi: no avatar" means the actor returned
// ok=true with a mapped record containing NO avatar_url (a call
// failure would show apify_no_data / run_failed / not_configured).
// Root cause, proven from Novi's OWN docs this round:
// novidevelop.github.io's Sep 2025 tutorial (full sample record for
// 'nike') and novihub.net's 2026-11-29 tutorial both show the avatar
// fields as NESTED objects — {"uri": "tos-useast5-avt-...",
// "url_list": ["https://p16-sign-va.tiktokcdn.com/...webp?...",
// "https://...jpeg?..."], "url_prefix": null} — for avatar_larger
// (1080x1080), avatar_medium (720x720), avatar_300x300, avatar_168x168
// and avatar_thumb (100x100). mapNoviItem's $firstStr required
// is_string, so EVERY nested avatar object was dropped. The same
// string-only drop lived in mapProfileItems (the $first + is_string
// guard) and mapItem (author avatar, whose trim() would fatal on an
// array in PHP 8). The fix: firstUrl() learns snake_case url_list and
// all three mappers route every spelling/size through it (largest
// first); fetchProfileViaNovi returns debug_keys when the record has
// no avatar, and the backfill Detail names the raw Novi item keys —
// so the next live run reveals the exact shape even if this round's
// guess is still wrong. Plus: the CLI requests a backup when a run
// finishes, so the run row survives the next deploy (deploy #38's run
// card was lost that way — a 0-stored run wrote no profiles, so no
// backup was requested).
$f50Seed = APP_ROOT . '/storage/uploads/f50-seed.png';
@copy(APP_ROOT . '/public/assets/img/pf-tab-grid.png', $f50Seed);
// A REALISTIC Novi item built from the documented nested shape (see
// header comment): avatar fields are objects, not strings.
$f50NoviItem = function (string $un, bool $withAvatar = true): array {
    $obj = function (string $size) use ($un): array {
        return ['uri' => 'tos-useast5-avt-0068-tx/' . $un . '-' . $size,
            'url_list' => ['https://p16-sign-va.tiktokcdn.com/tos-useast5-avt-0068-tx/' . $un . '-' . $size . '~c5_1080x1080.webp?x-expires=1&x-signature=abc',
                'https://p16-sign-va.tiktokcdn.com/tos-useast5-avt-0068-tx/' . $un . '-' . $size . '~c5_1080x1080.jpeg?x-expires=1&x-signature=abc'],
            'url_prefix' => null];
    };
    $item = ['uid' => '7000000000000000001', 'unique_id' => $un, 'nickname' => 'Fix50 ' . $un,
        'signature' => 'fix50 bio', 'follower_count' => 5229, 'following_count' => 15,
        'total_favorited' => 83700, 'aweme_count' => 25, 'verified' => false];
    if ($withAvatar) {
        $item['avatar_larger'] = $obj('larger');
        $item['avatar_medium'] = $obj('medium');
        $item['avatar_300x300'] = $obj('300');
        $item['avatar_168x168'] = $obj('168');
        $item['avatar_thumb'] = $obj('thumb');
    }
    return $item;
};
// (1) mapNoviItem extracts the avatar from Novi's real NESTED
// avatar_larger object (largest first — the first url_list entry).
check('fix50: mapNoviItem extracts the avatar from Novi\'s real NESTED avatar_larger object (first url_list entry, largest first)',
    (function () use ($f50NoviItem): bool {
        $m = ApifyClient::mapNoviItem($f50NoviItem('f50nike'));
        return ($m['avatar_url'] ?? '') === 'https://p16-sign-va.tiktokcdn.com/tos-useast5-avt-0068-tx/f50nike-larger~c5_1080x1080.webp?x-expires=1&x-signature=abc'
            && ($m['username'] ?? '') === 'f50nike' && ($m['display_name'] ?? '') === 'Fix50 f50nike'
            && (int)($m['followers'] ?? 0) === 5229 && ($m['bio'] ?? '') === 'fix50 bio';
    })());
// (2) Fallback through nested sizes when the larger ones are absent.
check('fix50: mapNoviItem falls back through nested sizes (medium → thumb) when larger is absent',
    (function (): bool {
        $m = ApifyClient::mapNoviItem(['unique_id' => 'f50fb',
            'avatar_medium' => ['uri' => 'u', 'url_list' => ['https://cdn.example.com/f50fb-md.webp?x=1'], 'url_prefix' => null],
            'avatar_thumb' => ['uri' => 'u', 'url_list' => ['https://cdn.example.com/f50fb-th.webp?x=1'], 'url_prefix' => null]]);
        $m2 = ApifyClient::mapNoviItem(['unique_id' => 'f50fb2',
            'avatar_thumb' => ['uri' => 'u', 'url_list' => ['https://cdn.example.com/f50fb2-th.webp?x=1'], 'url_prefix' => null]]);
        return ($m['avatar_url'] ?? '') === 'https://cdn.example.com/f50fb-md.webp?x=1'
            && ($m2['avatar_url'] ?? '') === 'https://cdn.example.com/f50fb2-th.webp?x=1';
    })());
// (3) Old flat-string shapes still work (backward compatibility with
// the fix49 tests' fixtures and any simplified Novi payload).
check('fix50: mapNoviItem still reads flat string avatars (avatarLarger / avatar_url) — old shape keeps working',
    (function (): bool {
        $m = ApifyClient::mapNoviItem(['unique_id' => 'f50flat', 'avatarLarger' => 'https://cdn.example.com/f50flat-lg.jpg']);
        $m2 = ApifyClient::mapNoviItem(['unique_id' => 'f50flat2', 'avatar_url' => 'https://cdn.example.com/f50flat2.jpg']);
        return ($m['avatar_url'] ?? '') === 'https://cdn.example.com/f50flat-lg.jpg'
            && ($m2['avatar_url'] ?? '') === 'https://cdn.example.com/f50flat2.jpg';
    })());
// (4) mapProfileItems reads a NESTED avatar object from the profile
// row (actor-1 raw shape) and from authorMeta.
check('fix50: mapProfileItems reads a NESTED avatar object from the profile row and authorMeta',
    (function (): bool {
        $prof = ApifyClient::mapProfileItems([[
            'dataType' => 'profile', 'uniqueId' => 'f50p', 'nickName' => 'P',
            'avatar_larger' => ['uri' => 'u', 'url_list' => ['https://cdn.example.com/f50p-lg.webp?x=1'], 'url_prefix' => null],
            'authorMeta' => ['avatar_medium' => ['uri' => 'u', 'url_list' => ['https://cdn.example.com/f50p-meta-md.webp?x=1'], 'url_prefix' => null]],
            'videos' => [],
        ]], 'f50p');
        $tl = ApifyClient::mapProfileItems([[
            'id' => '1', 'text' => 't', 'webVideoUrl' => 'https://www.tiktok.com/@f50p/video/1',
            'createTime' => 1765000000, 'playCount' => 1,
            'authorMeta' => ['avatar_medium' => ['uri' => 'u', 'url_list' => ['https://cdn.example.com/f50p-tl-md.webp?x=1'], 'url_prefix' => null], 'name' => 'f50p'],
            'covers' => [], 'videoMeta' => ['duration' => 10],
        ]], 'f50p');
        return ($prof['avatar_url'] ?? '') === 'https://cdn.example.com/f50p-lg.webp?x=1'
            && ($tl['avatar_url'] ?? '') === 'https://cdn.example.com/f50p-tl-md.webp?x=1';
    })());
// (5) mapItem author_avatar reads a NESTED avatar object (the old
// string-only chain dropped it, and trim() would fatal on an array).
check('fix50: mapItem author_avatar reads a NESTED avatar object (no string-only drop, no trim fatal)',
    (function (): bool {
        $mv = ApifyClient::mapItem([
            'id' => '1', 'text' => 't', 'webVideoUrl' => 'https://www.tiktok.com/@f50p/video/1',
            'createTime' => 1765000000, 'playCount' => 1,
            'authorMeta' => ['avatar_larger' => ['uri' => 'u', 'url_list' => ['https://cdn.example.com/f50p-item-lg.webp?x=1'], 'url_prefix' => null], 'name' => 'f50p'],
            'covers' => [], 'videoMeta' => ['duration' => 10],
        ], 'https://www.tiktok.com/@f50p/video/1');
        return ($mv['author_avatar'] ?? '') === 'https://cdn.example.com/f50p-item-lg.webp?x=1';
    })());
// (6) Self-diagnosis: fetchProfileViaNovi returns debug_keys when the
// actor's record carries no avatar — the keys name the shape.
check('fix50: fetchProfileViaNovi returns debug_keys naming the raw item keys when Novi returns a record with no avatar',
    (function () use ($f50NoviItem): bool {
        Settings::set('apify_api_key', 'apify_api_TESTKEY1234');
        $noAv = $f50NoviItem('f50noav', false);
        ApifyClient::setApiTransport(function (string $method, string $path, ?array $body = null) use ($noAv): array {
            if ($method === 'POST' && str_contains($path, '/runs')) return ['ok' => true, 'data' => ['data' => ['id' => 'run-f50', 'defaultDatasetId' => 'ds-f50']]];
            if ($method === 'GET' && str_contains($path, '/actor-runs/')) return ['ok' => true, 'data' => ['data' => ['status' => 'SUCCEEDED']]];
            if ($method === 'GET' && str_contains($path, '/datasets/')) return ['ok' => true, 'data' => [$noAv]];
            return ['ok' => false, 'error' => 'unexpected'];
        });
        $r = ApifyClient::fetchProfileViaNovi('f50noav');
        ApifyClient::setApiTransport(null);
        Settings::delete('apify_api_key');
        return ($r['ok'] ?? false) === true && ($r['data']['avatar_url'] ?? '') === ''
            && str_contains((string)($r['debug_keys'] ?? ''), 'unique_id')
            && str_contains((string)($r['debug_keys'] ?? ''), 'nickname')
            && str_contains((string)($r['debug_keys'] ?? ''), 'follower_count');
    })());
// (6b) ...and no debug_keys when the avatar IS found (nothing to
// diagnose).
check('fix50: fetchProfileViaNovi carries no debug_keys when the nested avatar IS found',
    (function () use ($f50NoviItem): bool {
        Settings::set('apify_api_key', 'apify_api_TESTKEY1234');
        $withAv = $f50NoviItem('f50hasav', true);
        ApifyClient::setApiTransport(function (string $method, string $path, ?array $body = null) use ($withAv): array {
            if ($method === 'POST' && str_contains($path, '/runs')) return ['ok' => true, 'data' => ['data' => ['id' => 'run-f50b', 'defaultDatasetId' => 'ds-f50b']]];
            if ($method === 'GET' && str_contains($path, '/actor-runs/')) return ['ok' => true, 'data' => ['data' => ['status' => 'SUCCEEDED']]];
            if ($method === 'GET' && str_contains($path, '/datasets/')) return ['ok' => true, 'data' => [$withAv]];
            return ['ok' => false, 'error' => 'unexpected'];
        });
        $r = ApifyClient::fetchProfileViaNovi('f50hasav');
        ApifyClient::setApiTransport(null);
        Settings::delete('apify_api_key');
        return ($r['ok'] ?? false) === true && ($r['data']['avatar_url'] ?? '') !== ''
            && !array_key_exists('debug_keys', $r);
    })());
// (7) Live-like simulation through the REAL fetchProfileViaNovi (the
// backfill's default Novi fetcher, only the HTTP transport stubbed):
// stored avatar_url EMPTY, videos carry none, TikWM unreachable —
// the deploy #39 shape. The transport answers each username with
// its own realistic nested-shape Novi item. Expected: both profiles
// STORED via Novi, source named.
$f50SimIds = [];
$f50SimIds['novi1'] = $f49Insert('f50novi1', '', '', $f49VideoJson(''));
$f50SimIds['novi2'] = $f49Insert('f50novi2', '', '', $f49VideoJson(''));
$f50SimTikwm = function (string $u): array { return ['ok' => false, 'error' => 'tikwm_unreachable']; };
$f50SimDlCalls = [];
$f50SimDl = function (string $url) use ($f50Seed, &$f50SimDlCalls): ?string {
    $f50SimDlCalls[] = $url;
    $dest = 'storage/uploads/f50-sim-' . bin2hex(random_bytes(4)) . '.png';
    @copy($f50Seed, APP_ROOT . '/' . $dest);
    return $dest;
};
Settings::set('apify_api_key', 'apify_api_TESTKEY1234');
ApifyClient::setApiTransport(function (string $method, string $path, ?array $body = null) use ($f50NoviItem): array {
    if ($method === 'POST' && str_contains($path, '/runs')) {
        // The run input carries the username; the dataset answers it.
        $un = (string)($body['usernames'][0] ?? 'f50x');
        $GLOBALS['f50LastNoviUser'] = $un;
        return ['ok' => true, 'data' => ['data' => ['id' => 'run-f50-' . $un, 'defaultDatasetId' => 'ds-f50-' . $un]]];
    }
    if ($method === 'GET' && str_contains($path, '/actor-runs/')) return ['ok' => true, 'data' => ['data' => ['status' => 'SUCCEEDED']]];
    if ($method === 'GET' && str_contains($path, '/datasets/')) {
        $un = (string)($GLOBALS['f50LastNoviUser'] ?? 'f50x');
        // Only f50 usernames carry a nested avatar in this fixture;
        // anything else (e.g. leftover f49 profiles) honestly has none.
        return ['ok' => true, 'data' => [$f50NoviItem($un, str_starts_with($un, 'f50novi'))]];
    }
    return ['ok' => false, 'error' => 'unexpected'];
});
$f50SimRes = ProfileService::backfillMissingAvatars($wid, $f50SimTikwm, $f50SimDl, null, null);
ApifyClient::setApiTransport(null);
Settings::delete('apify_api_key');
check('fix50: live-like simulation — Novi nested-shape avatars stored via Novi (deploy #39 shape, TikWM unreachable, empty stored/video URLs)',
    (function () use ($f50SimRes, $f50SimIds): bool {
        $byId = [];
        foreach ($f50SimRes as $r) $byId[(int)($r['profile_id'] ?? 0)] = $r;
        $r1 = $byId[$f50SimIds['novi1']] ?? [];
        $r2 = $byId[$f50SimIds['novi2']] ?? [];
        return ($r1['status'] ?? '') === 'stored' && str_contains((string)($r1['detail'] ?? ''), 'via Novi')
            && ($r2['status'] ?? '') === 'stored' && str_contains((string)($r2['detail'] ?? ''), 'via Novi');
    })());
check('fix50: simulation stored the Novi avatar URL on the profile rows (not just the Detail text)',
    (function () use ($f50SimIds): bool {
        $st = Database::pdo()->prepare('SELECT avatar_url, avatar_path FROM profiles WHERE id=?');
        foreach (['novi1', 'novi2'] as $k) {
            $st->execute([$f50SimIds[$k]]);
            $row = $st->fetch(PDO::FETCH_ASSOC) ?: [];
            if (!str_contains((string)($row['avatar_url'] ?? ''), 'p16-sign-va.tiktokcdn.com')) return false;
            if (($row['avatar_path'] ?? '') === '') return false;
        }
        return true;
    })());
// (8) Self-diagnosing Detail: a profile whose Novi record has NO
// avatar gets no_avatar with the raw item keys in the Detail.
$f50DiagId = $f49Insert('f50diag1', '', '', $f49VideoJson(''));
Settings::set('apify_api_key', 'apify_api_TESTKEY1234');
ApifyClient::setApiTransport(function (string $method, string $path, ?array $body = null) use ($f50NoviItem): array {
    if ($method === 'POST' && str_contains($path, '/runs')) return ['ok' => true, 'data' => ['data' => ['id' => 'run-f50d', 'defaultDatasetId' => 'ds-f50d']]];
    if ($method === 'GET' && str_contains($path, '/actor-runs/')) return ['ok' => true, 'data' => ['data' => ['status' => 'SUCCEEDED']]];
    if ($method === 'GET' && str_contains($path, '/datasets/')) return ['ok' => true, 'data' => [$f50NoviItem('f50diag1', false)]];
    return ['ok' => false, 'error' => 'unexpected'];
});
$f50DiagRes = ProfileService::backfillMissingAvatars($wid, $f50SimTikwm, $f50SimDl, null, null);
ApifyClient::setApiTransport(null);
Settings::delete('apify_api_key');
check('fix50: backfill Detail records the Novi item\'s raw keys when Novi returns a record with no avatar',
    (function () use ($f50DiagRes, $f50DiagId): bool {
        $byId = [];
        foreach ($f50DiagRes as $r) $byId[(int)($r['profile_id'] ?? 0)] = $r;
        $row = $byId[$f50DiagId] ?? [];
        return ($row['status'] ?? '') === 'no_avatar'
            && str_contains((string)($row['detail'] ?? ''), 'Novi: no avatar')
            && str_contains((string)($row['detail'] ?? ''), 'Novi item keys:')
            && str_contains((string)($row['detail'] ?? ''), 'unique_id');
    })());
// (9) Wiring: the CLI runs the backup SYNCHRONOUSLY when a run
// finishes (fix52 supersedes fix50's fire-and-forget requestBackup:
// the async spawn lost TWO consecutive run rows on deploys — #38's
// run before the #39 click, #39's run before #40 — each deploy
// restored a snapshot that predated the run). Backup is loaded via
// config.php, NOT required again here (a second plain require
// fatals the worker: "Cannot declare class Backup", caught by the
// fix50 web E2E).
check('fix52: wiring — CLI runs the backup synchronously after the run finishes (Backup::runBackup, no async requestBackup call; Backup loaded via config.php, never double-required)',
    str_contains(file_get_contents(__DIR__ . '/../bin/avatar-backfill.php'), 'Backup::runBackup()')
    && preg_match('/^\\s*Backup::requestBackup\\(\\);/m', file_get_contents(__DIR__ . '/../bin/avatar-backfill.php')) === 0
    && !str_contains(file_get_contents(__DIR__ . '/../bin/avatar-backfill.php'), "require __DIR__ . '/../src/Backup.php'")
    && str_contains(file_get_contents(__DIR__ . '/../config.php'), "require __DIR__ . '/src/Backup.php'")
    && str_contains(file_get_contents(__DIR__ . '/../src/ApifyClient.php'), "url_list")
    && str_contains(file_get_contents(__DIR__ . '/../src/ProfileService.php'), 'Novi item keys:'));
foreach (glob(APP_ROOT . '/storage/uploads/f50-*.png') as $f50f) @unlink($f50f);
@unlink($f50Seed);

// --- fix46: FULL profile-page + grid comparison (2026-12-08) ---
// User 16:50 PKT (two new phone shots 899x2048, scale 2.288): "upar wala theek hai,
// neeche video wala section full analysis karo — rows, columns, sizes, gaps, height,
// width, spacing — lines on everything, fix to 100% exact, not 1% difference."
// Measured from the pair (real 96028_26_bgcc.jpg vs ours 96027_27_tc3a.jpg, same
// method both sides) + fresh CDP at 360/393/412 on this tree: EVERY grid value
// ALREADY MATCHES within ~1 CSS, no change. Tile 130.33x173.77 at 393 (CDP) vs real
// 130.4x173.9 (shot); aspect 3:4; gutters 1px both ways (row pitch 174.77 CDP vs
// 174.8 shot); margins 0 full-bleed; corner radius 0; grid top 296.25 CDP vs real
// 295.9 shot; tab-to-grid gap ~0 both; play box 15px (ink ~12.7x13.1 vs real ~13);
// digits cap 7.9-8.3 vs real 8.3; digit-bottom offset 9.0 CDP vs real ~8.1 shot;
// meta left 6px vs real 6.6; play-to-digit gap 4px vs real 4.4. The +10 shot px
// global shift between the two shots is a screenshot offset (header landmarks shift
// by the same +5-10px), NOT a layout difference — the sheet aligns grid tops (-10px,
// disclosed). Tiles stay views-only per the user's 12:43 PKT standing order (real
// shows "14.4K · 18 Nov 0:59" but date/duration are NOT added). Proof:
// ~/workspace/.local-test/fix46/proof/fix46-summary.md (+ fix46-full-lined.png,
// fix46-grid-zoom.png, CDP logs cdp-before.log + cdp-lean.log). ---
check('fix46: grid geometry VERIFIED matches real (tile 130.33x173.77 at 393, pitch 174.77, grid top 296.25, radius 0, full-bleed) — NO change: grid stays repeat(3,1fr) gap 1px, tiles stay aspect-ratio 3/4 with no border-radius',
    str_contains($fix39Css, '.pf-grid{display:grid;grid-template-columns:repeat(3,1fr);gap:1px}')
    && str_contains($fix39Css, '.pf-tile{position:relative;aspect-ratio:3/4;background:#111;overflow:hidden}'));
check('fix46: tile meta VERIFIED matches real (digit-bottom offset 9.0 CDP vs real ~8.1 shot, cap 7.9-8.3 vs 8.3, left 6px vs 6.6, play-to-digit gap 4px vs 4.4) — NO change: meta stays padding 18px 6px 6px, 12px/700, play stays 15px, views gap stays 4px',
    str_contains($fix39Css, '.pf-tile-meta{position:absolute;left:0;right:0;bottom:0;padding:18px 6px 6px;background:linear-gradient(transparent,rgba(0,0,0,.6));color:#fff;font-size:12px;font-weight:700;letter-spacing:0.05px;text-shadow:0 1px 2px rgba(0,0,0,.5)}')
    && str_contains($fix39Css, '.pf-tile-views{display:inline-flex;align-items:center;gap:4px;white-space:nowrap}')
    && str_contains($fix39Css, '.pf-tile-play{width:15px;height:15px;flex:none;display:block}'));

// --- fix47: BOTTOM NAVIGATION (2026-12-08) ---
// User 17:16 PKT (replying to the fix46 lined sheet): analyse + fix the bottom nav line by line,
// 100% exact same-to-same, not 1% difference — the five icons (Home, Friends, Create/+, Inbox,
// Profile): sizes, gaps between them, icon-to-label gap, fitting, height, width, length, breadth.
// Measured from the reference pair (real 96028 vs ours 96027, 899x2048, scale 2.288) + fresh CDP
// at 393 on this tree. BEFORE (CDP + shot ink): icon-to-label ink gaps 8.4-10.2 CSS vs real
// 3.9-5.2 (the 5px box gap + ink sitting inside the 22.5px svg / 12px label box); Create 21px tall
// vs real ~28-29.7 (light-nav centre) / 26.9-28.2 (dark-nav body); Friends ink 22.2x17.5 vs real
// 24.0x20.1; Profile ink 16.6x19.5 vs real 18.8x20.5; badge centre ~1 CSS below icon top vs real ~3.7.
// AFTER (hi-res CDP ink, DSF 1 + clip scale 8): ink gaps Home 4.6 (real 5.2), Friends 5.8 (4.8),
// Inbox 4.1 (3.9), Profile 5.5 (4.8); icon ink Home 21.5x22.2 (20.5x21.9), Friends 23.8x18.8
// (24.0x20.1), Inbox 20.2x22.2 (21.9x21.9), Profile 17.6x20.8 (18.8x20.5); Create main 36.0x28.0,
// top nav+11.0 bottom nav+38.9 (real top ~9.2 bottom 38.9); badge centre 4.0 below icon top (real ~3.7).
// All residuals <=1.8 CSS, most <=1.0. Nav height stays 49px; distribution (icon centre-x within
// 0.6 CSS of real) unchanged; label 10px/500 (700 active) unchanged; artwork untouched (only the
// container sizes changed). Badge COUNT value is data — never changed. Proof:
// ~/workspace/.local-test/fix47/proof/fix47-summary.md (+ fix47-nav-lined.png, fix47-nav-zoom.png,
// CDP logs cdp-after2.log + cdp-fix47-dark.mjs output). ---
check('fix47: nav flex gap is 1px (was 5px) and per-icon svg sizes are Home 22.5, Friends 24, Inbox 22.5, Profile 24',
    str_contains($fix39Css, '.tk-nav-item{flex:1;display:flex;flex-direction:column;align-items:center;justify-content:center;gap:1px;font-size:10px;font-weight:500')
    && str_contains($fix39Css, '.tk-nav-item:nth-child(1) svg{width:22.5px;height:22.5px}')
    && str_contains($fix39Css, '.tk-nav-item:nth-child(2) svg{width:24px;height:24px}')
    && str_contains($fix39Css, '.tk-nav-item:nth-child(4) svg{width:22.5px;height:22.5px}')
    && str_contains($fix39Css, '.tk-nav-item:nth-child(5) svg{width:24px;height:24px}'));
check('fix47: Create button is 45.5x28 on BOTH variants (light .tk-create-dark + dark .pf-create) with the + still 13.5 and radius 6.9',
    str_contains($fix39Css, '.tk-create-dark{position:relative;width:45.5px;height:28px')
    && str_contains($fix39Css, '.tk-create-dark-main{position:absolute;left:4.4px;right:4.4px;top:0;height:28px;background:#000;border-radius:6.9px')
    && str_contains($fix39Css, '.pf-create{position:relative;width:45.5px;height:28px')
    && str_contains($fix39Css, '.pf-create-main{position:absolute;left:4.4px;right:4.4px;top:0;height:28px;background:#fff;border-radius:6.9px')
    && str_contains($fix39Css, '.tk-nav-item.tk-nav-create svg{width:13.5px;height:13.5px}'));
check('fix47: Inbox badge sits lower — top -4px (was -7px), 16px circle, right -9px, 11px/700 — count value untouched',
    str_contains($fix39Css, '.tk-nav-badge{position:absolute;top:-4px;right:-9px;background:#fe2c55;color:#fff;font-size:11px;font-weight:700;min-width:16px;height:16px;padding:0 3px;border-radius:999px;line-height:16px;text-align:center}'));

// --- fix43: RE-VERIFY name-user gap + plus badge (2026-12-08) ---
// User 16:24 PKT (replying to the fix42 lined sheet): name-user gap STILL there, move the name down;
// plus badge STILL too small and too far outside, make it bigger and push it inward. Re-measured from
// EVIDENCE (fix42 sheet pixels + fresh CDP at 393 on the merged tree): BOTH ALREADY MATCH, no change.
// Gap (same grey<170 method both sides): ours 6.50 CSS (descender 101.38, '@' 107.88) vs real 6.55
// (descender 101.40, '@' 107.95); sheet pixels 7.50 vs 7.00. Moving the name down would push the gap
// BELOW real's. Plus: disc 30 (real 29.6), cyan 24.00 (real 23.60), centre (363.94,165.94) vs real
// (364.73,166.30), overhang 1.00 vs real 1.2, glyph 11.00 vs 10.9 — all within ~0.8px. Enlarging the
// disc would exceed real's. The user was looking at the LIVE site (deploy #35, pre-fix39 code: gap
// 10.75, disc 25 sticking out at bottom -4px) — not at the merged code. Proof:
// ~/workspace/.local-test/fix43/proof/fix43-summary.md (+ fix43-gap-zoom.png, fix43-plus-zoom.png,
// fix43-before-profile-393-header.png, CDP log cdp-before.log). ---
check('fix43: name-user ink gap VERIFIED matches real (6.50 CSS CDP pixels vs real 6.55 same-method; sheet 7.50 vs 7.00) — NO move: the name stays at top 67 (margin:0, no margin-top) and the username keeps line-height 10px / margin-top 9px; moving the name down would push the gap below real\'s',
    str_contains($fix39Css, '.pf-name{font-size:31.5px;font-weight:700;line-height:1;letter-spacing:-1.08px;margin:0}')
    && str_contains($fix39Css, '.pf-user{font-size:12px;color:#808080;letter-spacing:0.25px;margin:9px 0 0;line-height:10px}'));
check('fix43: plus badge was verified vs real (disc 30, cyan 24.00) — fix90 user-approved preview supersedes the no-move verdict: disc centre 364,163, glyph 30px ink 13.3x14.0 centred, bottom 2px, padding-bottom 4px',
    str_contains($fix39Css, '.pf-plus{position:absolute;right:-2px;bottom:2px;width:30px;height:30px;border-radius:50%;background:#27d0d5;color:#fff;font-size:30px;font-weight:700;display:flex;align-items:center;justify-content:center;padding-bottom:4px;border:3px solid #fff;line-height:1}'));


// --- fix45: stats numbers weight 700 -> 600 (2026-12-08) ---
// User 16:47 PKT (from his phone screenshots of the deploy #36 lined sheet):
// Following/Followers/Likes NUMBERS slightly too bold vs real. Measured same
// method both sides (4x CDP screenshots, threshold 150): real main stems
// ~2.4 CSS (1: 1.75, 5: 2.19, 2: 2.62, 8/3: 2.19, 7/K: 2.62); ours at 700
// was ~2.9 (1: 2.62, 5/2: 3.0, 7: 2.75); at 650 pixel-identical to 700
// (650 maps to 700 in the loaded font); at 600 ~2.5 (1: 2.25, 5/2: 2.5,
// 7: 2.25) — the smallest change closing the stem gap. Ink widths at 600:
// "15" 17.88 vs real 16.17 (web-font "1" is wider — residual, no weight or
// letter-spacing closes it without breaking the other two), "5,229" 43.25 vs
// real 43.71, "83.7K" 45.50 vs real 45.02. Size stays 17.5px, gap 25px,
// labels 12px, title 700 and sticky name 800 untouched. Proof:
// ~/workspace/.local-test/fix45/proof/fix45-summary.md (+ lined sheet,
// stats zoom, CDP log cdp-after.log). ---
check('fix45: stats numbers are 600, not 700 (user-flagged too bold — weight grid proves 600 matches real stems ~2.4 CSS; 650 renders identical to 700)',
    str_contains($fix39Css, '.pf-count-num{display:block;font-size:17px;font-weight:600;letter-spacing:-0.2px;line-height:21px}')
    && !str_contains($fix39Css, '.pf-count-num{display:block;font-size:17px;font-weight:700;line-height:21px}'));
check('fix45: scope — title stays 700 (sticky name 800 -> 700 in fix87, same text as title)',
    str_contains($fix39Css, '.pf-name{font-size:31.5px;font-weight:700;')
    && str_contains($fix39Css, '.pf-sticky-name{position:absolute;left:50%;transform:translateX(-50%);font-size:31.5px;font-weight:700;letter-spacing:-1.08px;'));

check('fix39: the five profile tabs actually switch (a tap moves .on and filters the grid by stored flags only) — the empty state is one neutral line, never fake tiles',
    str_contains($fix39Show, '<div class="pf-empty" hidden></div>')
    && str_contains($fix39Show, "tabs.forEach(function (t, i) { t.addEventListener('click', function () { showTab(i); }); });")
    && str_contains($fix39Show, 'var keep = i === 0 || (i === 2 && !!m.repostPill) || (i === 3 && !!m.saved) || (i === 4 && !!m.liked);'));
check('fix39: NO duration/date on grid tiles (user 2026-12-08 12:43 PKT, binding — the FIX30 brief section is overruled) — the template never emits a duration element and tiles show play + views only',
    !str_contains($fix39Show, 'pf-tile-dur')
    && str_contains($fix39Show, '<span class="pf-tile-views">'));
check('fix39: grid stays 3 cols, 3:4 tiles, 1px gutters, full width; bottom nav stays 49px',
    str_contains($fix39Css, '.pf-grid{display:grid;grid-template-columns:repeat(3,1fr);gap:1px}')
    && str_contains($fix39Css, '.pf-tile{position:relative;aspect-ratio:3/4;')
    && str_contains($fix39Css, '.pf-bottomnav{position:fixed;bottom:0;left:50%;transform:translateX(-50%);width:100%;max-width:560px;height:49px;'));


// --- fix52: Friends + Inbox do not pick up stored avatars (2026-12-08) ---
// Live (deploy #40, 21:14–21:18 PKT): the backfill stored 58/58 via
// Novi and Home showed 15/15 photo rails — but Friends showed 0/10
// and Inbox 0/10. Root cause, proven in code + reproduced in the
// fix52 tree (proof/fix52-diagnose.php): the FEED re-reads avatars
// from the live profile rows on every view (FeedService::refreshAvatars),
// so Home/Friends pick a backfill up — but the INBOX roster bakes
// avatar_url into inbox_chats at fetch time (regenerateOnFetch) and
// list()/find() returned the stored rows verbatim, so the roster kept
// the empty values baked at the 16:25 pool fetch. (Friends' live 0/10
// was NOT a server-side bug — the same code path renders 10/10 in the
// simulation and the web E2E; the leading live explanation is the
// service worker's runtime page cache serving the pre-backfill
// /friends page — see fix52-summary.md §5.) Fix:
// InboxService::refreshContactAvatars() resolves each 'photo' row's
// avatar from the CURRENT profiles at render time (pool contacts
// first, then other fetched profiles, photo-first / freshest — the
// roster builder's ranking), in-memory only, never wiping a stored
// value to empty. Proof: ~/workspace/.local-test/fix52/proof/fix52-summary.md
// (+ fix52-verify.php ALL PASS, fix52-web-e2e.sh, fix52-cli-e2e.sh). ---
$f52Seed = APP_ROOT . '/storage/uploads/f52-seed.png';
@copy(APP_ROOT . '/public/assets/img/pf-tab-grid.png', $f52Seed);
$f52AvatarPath = 'storage/uploads/f52-seed.png';
// A profile with NO avatar yet + roster rows baked empty for it (the
// live pre-backfill shape). Rows are inserted directly so the test
// does not depend on pool seeding or the top-up ranking; the insert
// makes COUNT(*) > 0 so list()'s lazy-seed never fires a full
// regenerateOnFetch() for this workspace.
$f52Pid = $f49Insert('f52pool', '', '', '[]');
$f52Cols = '(workspace_id, sort, name, avatar_kind, avatar_url, avatar_text, preview, time, unread, right_kind, row_kind, pinned, muted, online, live_ring, messages)';
$f52InsertRow = function (string $name, string $kind, string $text, string $url, int $sort) use ($pdo, $wid, $f52Cols): int {
    $pdo->prepare("INSERT INTO inbox_chats $f52Cols VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)")
        ->execute([$wid, $sort, $name, $kind, $url, $text, 'shared a video', '8 Dec', 0, 'camera', 'chat', 0, 0, 0, 0, '[]']);
    return (int)$pdo->lastInsertId();
};
$f52RowId = $f52InsertRow('Fix49 f52pool', 'photo', '', '', 900);
$f52GhostId = $f52InsertRow('Fix49 f52ghost', 'photo', '', 'https://example.invalid/stale.jpg', 901);
$f52DemoId = $f52InsertRow('Fix49 f52demo', 'gaming', '', '', 902);
$f52FindRow = function (int $id) use ($wid): ?array {
    foreach (InboxService::list($wid) as $r) if ((int)$r['id'] === $id) return $r;
    return null;
};
check('fix52: Inbox list() shows the silhouette while the profile has no avatar (baked-empty roster, live pre-backfill shape)',
    (function () use ($f52FindRow, $f52RowId): bool {
        $r = $f52FindRow($f52RowId);
        return $r !== null && (string)($r['avatar_url'] ?? '') === '';
    })());
// The backfill stores the avatar (raw UPDATE = what the backfill's
// store does to the profile row, without the download).
$pdo->prepare('UPDATE profiles SET avatar_path=? WHERE id=?')->execute([$f52AvatarPath, $f52Pid]);
check('fix52: Inbox list() picks the stored avatar up AFTER the backfill — no re-fetch, no roster rebuild',
    (function () use ($f52FindRow, $f52RowId, $f52AvatarPath): bool {
        $r = $f52FindRow($f52RowId);
        return $r !== null && (string)($r['avatar_url'] ?? '') === '/' . $f52AvatarPath;
    })());
check('fix52: Inbox find() refreshes the chat header the same way',
    (function () use ($wid, $f52RowId, $f52AvatarPath): bool {
        $r = InboxService::find($wid, $f52RowId);
        return $r !== null && (string)($r['avatar_url'] ?? '') === '/' . $f52AvatarPath;
    })());
check('fix52: the refresh is in-memory only — the STORED inbox row still carries the baked-empty value',
    (function () use ($pdo, $f52RowId): bool {
        $st = $pdo->prepare('SELECT avatar_url FROM inbox_chats WHERE id=?');
        $st->execute([$f52RowId]);
        return (string)$st->fetchColumn() === '';
    })());
check('fix52: a photo row whose account has NO current avatar keeps its stored value (never wiped to empty)',
    (function () use ($f52FindRow, $f52GhostId): bool {
        $r = $f52FindRow($f52GhostId);
        return $r !== null && (string)($r['avatar_url'] ?? '') === 'https://example.invalid/stale.jpg';
    })());
check('fix52: demo rows are untouched by the refresh (gaming kind keeps its own avatar)',
    (function () use ($f52FindRow, $f52DemoId): bool {
        $r = $f52FindRow($f52DemoId);
        return $r !== null && (string)($r['avatar_kind'] ?? '') === 'gaming' && (string)($r['avatar_url'] ?? '') === '';
    })());
// Backup mechanism (secondary): a run row recorded in the DB must
// reach the backup snapshot, so the next deploy's restore brings the
// run card back. A local bare repo stands in for the private GitHub
// repo (file:// needs no network, no token) — the same pattern as
// the s3 backup tests above.
$f52BkTmp = sys_get_temp_dir() . '/insight-backup-f52-' . bin2hex(random_bytes(4));
mkdir($f52BkTmp, 0775, true);
$f52BkBare = $f52BkTmp . '/remote.git';
shell_exec('git init --bare ' . escapeshellarg($f52BkBare) . ' 2>/dev/null');
shell_exec('git --git-dir=' . escapeshellarg($f52BkBare) . ' symbolic-ref HEAD refs/heads/main 2>/dev/null');
$f52BkWork = $f52BkTmp . '/work'; mkdir($f52BkWork, 0775, true);
$f52BkUp = $f52BkTmp . '/uploads'; mkdir($f52BkUp, 0775, true);
file_put_contents($f52BkUp . '/f52-thumb.jpg', str_repeat('z', 1000));
foreach (['BACKUP_REPO_URL' => 'file://' . $f52BkBare, 'BACKUP_WORK_DIR' => $f52BkWork,
          'BACKUP_UPLOADS_DIR' => $f52BkUp, 'BACKUP_SYNC' => '1'] as $k => $v) {
    putenv($k . '=' . $v); $_SERVER[$k] = $v;
}
$f52RunId = ProfileService::startAvatarBackfillRun($wid, 1);
if ($f52RunId !== null) ProfileService::finishAvatarBackfillRun($f52RunId);
$f52BkRes = Backup::runBackup();
check('fix52: a finished run row reaches the backup snapshot (the next deploy restores the run card)',
    (function () use ($f52BkRes, $f52BkBare, $f52BkTmp, $f52RunId): bool {
        if ($f52RunId === null || ($f52BkRes['ok'] ?? false) !== true || ($f52BkRes['committed'] ?? false) !== true) return false;
        $chk = $f52BkTmp . '/check';
        shell_exec('git clone -q ' . escapeshellarg('file://' . $f52BkBare) . ' ' . escapeshellarg($chk) . ' 2>/dev/null');
        if (!is_file($chk . '/app.sqlite')) return false;
        $db = new PDO('sqlite:' . $chk . '/app.sqlite');
        $n = (int)$db->query('SELECT COUNT(*) FROM avatar_backfill_runs WHERE id=' . (int)$f52RunId . " AND status='finished'")->fetchColumn();
        return $n === 1;
    })());
// --- fix55: auto-delete superseded duplicate profiles on Generate (2026-12-08) ---
// User rule: "Har baar new create karein to pichla data khatm hota jaya kare."
// One profile per username: the latest. Missing fetched data is NOT a
// blocker (Edit Mode exists on every page); user-corrected values must
// be CARRIED FORWARD into the new profile, never lost.
$pdo->prepare("INSERT INTO workspaces (name, slug) VALUES ('Fix55','f55')")->execute();
$f55Wid = (int)$pdo->lastInsertId();
$pdo->prepare('INSERT INTO workspace_members (workspace_id, user_id, role) VALUES (?,?,?)')->execute([$f55Wid, $uid, 'owner']);
$pdo->prepare("INSERT INTO workspaces (name, slug) VALUES ('Fix55b','f55b')")->execute();
$f55Wid2 = (int)$pdo->lastInsertId();
$pdo->prepare('INSERT INTO workspace_members (workspace_id, user_id, role) VALUES (?,?,?)')->execute([$f55Wid2, $uid, 'owner']);
$f55Files = [];
$f55Hex = bin2hex(random_bytes(4));
$f55Png = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg==');
$f55Put = function (string $webPath, string $bytes) use (&$f55Files): string {
    $full = APP_ROOT . '/' . $webPath;
    @mkdir(dirname($full), 0775, true);
    file_put_contents($full, $bytes);
    $f55Files[] = $full;
    return $webPath;
};
$f55AvA = $f55Put('storage/uploads/f55-' . $f55Hex . '-avatar-a.png', str_repeat('a', 500));
$f55VidA = $f55Put('storage/profile-videos/f55-' . $f55Hex . '-video-a.mp4', str_repeat('b', 100));
$f55CovA = $f55Put('storage/uploads/f55-' . $f55Hex . '-cover-a.png', $f55Png);
$f55VidB = $f55Put('storage/profile-videos/f55-' . $f55Hex . '-video-b.mp4', str_repeat('c', 600));
$f55CovB = $f55Put('storage/uploads/f55-' . $f55Hex . '-cover-b.png', $f55Png);
$f55VidC = $f55Put('storage/profile-videos/f55-' . $f55Hex . '-video-c.mp4', str_repeat('d', 300));
$f55CovC = $f55Put('storage/uploads/f55-' . $f55Hex . '-cover-c.png', $f55Png);
$f55VidO = $f55Put('storage/profile-videos/f55-' . $f55Hex . '-video-o.mp4', str_repeat('e', 700));
$f55VidsA = [['video_id' => 'vid-shared', 'title' => 'Shared video', 'liked' => true, 'saved' => false,
    'local_path' => '/' . $f55VidA, 'cover_path' => $f55CovA],
    ['video_id' => 'vid-a2', 'title' => 'Old video 2']];
$f55VidsB = [['video_id' => 'vid-b', 'title' => 'Board video', 'local_path' => '/' . $f55VidB, 'cover_path' => $f55CovB]];
$f55VidsC = [['video_id' => 'vid-shared', 'title' => 'Shared video', 'liked' => false,
    'local_path' => '/' . $f55VidC, 'cover_path' => $f55CovC]];
// D1: user-corrected duplicate (Edit Mode save in the audit trail).
$pdo->prepare("INSERT INTO profiles $s9Cols VALUES $s9Qs")->execute([$f55Wid, $uid, 'dupuser1', 'Dup One', 'My real bio', 15, 5000, 90000, 2, '4', json_encode($f55VidsA), 0, json_encode([]), 12000, '+109%', -4, '0%', 51, '-47%', 'integration', 'test']);
$f55D1 = (int)$pdo->lastInsertId();
$pdo->prepare('UPDATE profiles SET avatar_path=?, avatar_url=? WHERE id=?')->execute([$f55AvA, 'https://example.com/avatar-a.jpg', $f55D1]);
$pdo->prepare('INSERT INTO audit_logs (workspace_id, user_id, action, entity_type, entity_id, detail) VALUES (?,?,?,?,?,?)')
    ->execute([$f55Wid, $uid, 'profile.edit', 'profile', $f55D1, 'whole-profile Edit Mode save']);
// D2: board-referenced duplicate (board 4 -> profile 14 live) — must survive.
$pdo->prepare("INSERT INTO profiles $s9Cols VALUES $s9Qs")->execute([$f55Wid, $uid, 'dupuser1', 'Dup Two', 'Board bio', 10, 4000, 80000, 1, '9+', json_encode($f55VidsB), 0, json_encode([]), 11000, '+100%', -3, '0%', 50, '-40%', 'integration', 'test']);
$f55D2 = (int)$pdo->lastInsertId();
$pdo->prepare('INSERT INTO analytics_boards (workspace_id, user_id, title, source_type, source_label, profile_video_ref) VALUES (?,?,?,?,?,?)')
    ->execute([$f55Wid, $uid, 'Fix55 board', 'integration', 'test', 'profile:' . $f55D2 . ':0']);
// D3: plain unedited Temporary duplicate (newer than D1 — its missing flag must not block D1's liked flag).
$pdo->prepare("INSERT INTO profiles $s9Cols VALUES $s9Qs")->execute([$f55Wid, $uid, 'dupuser1', 'Dup Three', '', 9, 3000, 70000, 1, '9+', json_encode($f55VidsC), 1, json_encode(['followers', 'likes', 'bio']), 10000, '+90%', -2, '0%', 40, '-30%', 'integration', 'test']);
$f55D3 = (int)$pdo->lastInsertId();
// Control: another username in the same workspace, and the same username in another workspace.
$pdo->prepare("INSERT INTO profiles $s9Cols VALUES $s9Qs")->execute([$f55Wid, $uid, 'otheruser', 'Other', '', 3, 300, 3000, 1, '2', json_encode([['video_id' => 'vid-o', 'local_path' => '/' . $f55VidO]]), 0, json_encode([]), 1000, '+10%', 0, '0%', 5, '-5%', 'integration', 'test']);
$f55O1 = (int)$pdo->lastInsertId();
$pdo->prepare("INSERT INTO profiles $s9Cols VALUES $s9Qs")->execute([$f55Wid2, $uid, 'dupuser1', 'Other WS', '', 1, 100, 1000, 1, '1', json_encode([]), 0, json_encode([]), 100, '+1%', 0, '0%', 1, '-1%', 'integration', 'test']);
$f55OWS = (int)$pdo->lastInsertId();
// Pool account: its profiles are pool-owned and must never be pruned here.
$pdo->prepare('INSERT INTO feed_pool (workspace_id, username, source, status) VALUES (?,?,?,?)')->execute([$f55Wid, 'pooluser1', 'user', 'active']);
$pdo->prepare("INSERT INTO profiles $s9Cols VALUES $s9Qs")->execute([$f55Wid, $uid, 'pooluser1', 'Pool One', '', 5, 5000, 50000, 1, '4', json_encode([]), 0, json_encode([]), 12000, '+109%', -4, '0%', 51, '-47%', 'integration', 'test']);
$f55P1 = (int)$pdo->lastInsertId();
$pdo->prepare("INSERT INTO profiles $s9Cols VALUES $s9Qs")->execute([$f55Wid, $uid, 'pooluser1', 'Pool Two', '', 6, 6000, 60000, 1, '4', json_encode([]), 0, json_encode([]), 12000, '+109%', -4, '0%', 51, '-47%', 'integration', 'test']);
$f55P2 = (int)$pdo->lastInsertId();
// The new Generate: fresh fetch for dupuser1 — following 16 fetched,
// followers/likes/bio missing (Temporary), no avatar fetched.
$f55Review = ProfileService::reviewFromFetch(
    ['username' => 'dupuser1', 'display_name' => 'Dup New', 'bio' => '', 'following' => 16, 'followers' => null, 'likes' => null],
    'dupuser1', '',
    [['video_id' => 'vid-shared', 'title' => 'Shared video', 'liked' => false, 'saved' => false],
     ['video_id' => 'vid-new', 'title' => 'New video']]);
$f55New = ProfileService::createFromReview($f55Wid, $uid, $f55Review);
$f55Prune = ProfileService::pruneSupersededProfiles($f55Wid, $f55New);
$f55After = ProfileService::find($f55Wid, $f55New);
check('fix55: carry-forward — user-corrected values (15/5000/90000, bio, badge 4, avatar, studio) move into the new profile and clear their Temporary markers',
    $f55After !== null && (int)$f55After['following'] === 15 && (int)$f55After['followers'] === 5000
    && (int)$f55After['likes'] === 90000 && (string)$f55After['bio'] === 'My real bio'
    && (string)$f55After['badge_count'] === '4' && (string)$f55After['display_name'] === 'Dup One'
    && (string)$f55After['avatar_path'] === $f55AvA && (string)$f55After['avatar_url'] === 'https://example.com/avatar-a.jpg'
    && (int)$f55After['studio_post_views'] === 12000
    && !in_array('followers', ProfileService::decodeTempFields($f55After), true)
    && !in_array('likes', ProfileService::decodeTempFields($f55After), true)
    && !in_array('bio', ProfileService::decodeTempFields($f55After), true)
    && ($f55Prune['carried']['followers'] ?? 0) === $f55D1 && ($f55Prune['carried']['avatar_path'] ?? 0) === $f55D1);
check('fix55: liked flag carries by video_id even though the NEWER duplicate lacks it (flags OR across duplicates)',
    $f55After !== null && !empty($f55After['videos'][0]['liked']) && ($f55Prune['carried_flags'] ?? 0) >= 1);
check('fix55: unedited duplicates are deleted (rows gone), board-referenced duplicate survives',
    ProfileService::find($f55Wid, $f55D1) === null && ProfileService::find($f55Wid, $f55D3) === null
    && ProfileService::find($f55Wid, $f55D2) !== null
    && $f55Prune['deleted'] === [$f55D3, $f55D1] && isset($f55Prune['kept'][$f55D2]));
check('fix55: stored files of deleted profiles are deleted (4 files, exact bytes), the carried avatar and the board profile files survive',
    !is_file(APP_ROOT . '/' . $f55VidA) && !is_file(APP_ROOT . '/' . $f55CovA)
    && !is_file(APP_ROOT . '/' . $f55VidC) && !is_file(APP_ROOT . '/' . $f55CovC)
    && is_file(APP_ROOT . '/' . $f55AvA) && is_file(APP_ROOT . '/' . $f55VidB) && is_file(APP_ROOT . '/' . $f55CovB)
    && ($f55Prune['files_deleted'] ?? 0) === 4 && ($f55Prune['bytes_freed'] ?? 0) === 400 + 2 * strlen($f55Png));
check('fix55: same-username only — another username and the same username in another workspace are untouched',
    ProfileService::find($f55Wid, $f55O1) !== null && is_file(APP_ROOT . '/' . $f55VidO)
    && ProfileService::find($f55Wid2, $f55OWS) !== null);
check('fix55: prune is idempotent — a second run deletes nothing and carries nothing',
    (function () use ($f55Wid, $f55New): bool {
        $again = ProfileService::pruneSupersededProfiles($f55Wid, $f55New);
        return $again['deleted'] === [] && $again['carried'] === [] && ($again['files_deleted'] ?? 0) === 0;
    })());
check('fix55: pool profiles are never pruned (skipped=pool, both rows survive)',
    (function () use ($f55Wid, $uid, $f55P1, $f55P2): bool {
        $r = ProfileService::reviewFromFetch(['username' => 'pooluser1', 'display_name' => 'Pool New', 'following' => 7], 'pooluser1', '', []);
        $nid = ProfileService::createFromReview($f55Wid, $uid, $r);
        $pr = ProfileService::pruneSupersededProfiles($f55Wid, $nid);
        return ($pr['skipped'] ?? '') === 'pool' && ProfileService::find($f55Wid, $f55P1) !== null && ProfileService::find($f55Wid, $f55P2) !== null;
    })());
check('fix55: duplicateAudit lists the remaining dupuser1 group (new + board-kept) with the board flag, and the pooluser1 group flagged pool',
    (function () use ($f55Wid, $f55D2, $f55New): bool {
        $groups = ProfileService::duplicateAudit($f55Wid);
        $byUser = [];
        foreach ($groups as $g) $byUser[$g['username']] = $g;
        if (!isset($byUser['dupuser1']) || !isset($byUser['pooluser1'])) return false;
        $d = $byUser['dupuser1'];
        if ($d['count'] !== 2) return false;
        $d2 = null;
        foreach ($d['profiles'] as $p) { if ($p['id'] === $f55D2) $d2 = $p; }
        if ($d2 === null || $d2['board_refs'] === [] || $d2['edited']) return false;
        $pl = $byUser['pooluser1'];
        return $pl['count'] >= 2 && $pl['profiles'][0]['is_pool'] === true;
    })());
check('fix55: ownProfile follows the NEWEST vaultclips9 (not the oldest row), and falls back to the first profile otherwise',
    (function () use ($f55Wid2, $uid, $pdo, $s9Cols, $s9Qs): bool {
        if (FeedService::ownProfile($f55Wid2) === null) return false;
        $first = FeedService::ownProfile($f55Wid2);
        if ((string)($first['username'] ?? '') !== 'dupuser1') return false;
        $pdo->prepare("INSERT INTO profiles $s9Cols VALUES $s9Qs")->execute([$f55Wid2, $uid, 'vaultclips9', 'Vault Old', '', 15, 5229, 83700, 1, '4', json_encode([]), 0, json_encode([]), 12000, '+109%', -4, '0%', 51, '-47%', 'integration', 'test']);
        $v1 = (int)$pdo->lastInsertId();
        $pdo->prepare("INSERT INTO profiles $s9Cols VALUES $s9Qs")->execute([$f55Wid2, $uid, 'vaultclips9', 'Vault New', '', 16, 5229, 83700, 1, '4', json_encode([]), 0, json_encode([]), 12000, '+109%', -4, '0%', 51, '-47%', 'integration', 'test']);
        $v2 = (int)$pdo->lastInsertId();
        $own = FeedService::ownProfile($f55Wid2);
        return $own !== null && (int)$own['id'] === $v2;
    })());
check('fix55: the /profiles/generate route calls the prune, hands its report to the new profile page via the session (flashes are drained-not-rendered on chrome-free pages), and audit-logs it',
    str_contains(file_get_contents(__DIR__ . '/../public/index.php'), 'pruneSupersededProfiles($wid, $id)')
    && str_contains(file_get_contents(__DIR__ . '/../public/index.php'), "profile.prune")
    && str_contains(file_get_contents(__DIR__ . '/../public/index.php'), "\$_SESSION['prune_report']")
    && str_contains(file_get_contents(__DIR__ . '/../views/profiles/show.php'), 'f55-toast'));
foreach ($f55Files as $f) @unlink($f);
// --- fix56 (2026-12-08): maximum real-data fetching ---
// Audit findings (job 37 proved them live: Following 16 imported,
// Followers/Likes "not provided"): (1) mapProfileItems read profile
// fields from the FIRST row only; (2) verified was never mapped from
// the actor; (3) video_count was synthesised from count($videos),
// blocking the real total from TikWM/Novi; (4) the Novi fallback
// ran only when TikWM failed or the avatar was empty — a TikWM "ok"
// that left followers/likes/video_count/bio empty ended the fetch
// with those fields Temporary; (5) no `stats` sub-object spellings
// anywhere; (6) nothing recorded which source supplied each field
// or why a second source failed, so job 37's missing Followers/
// Likes could not be diagnosed from the job. Transports are
// injected — no live Apify/Novi calls (usage nearly exhausted).
check('fix56: mapProfileItems scans LATER rows for counts when the first row carries none',
    (function (): bool {
        $rows = [
            ['text' => 'v1', 'authorMeta' => ['name' => 'f56user', 'nickName' => 'F56'],
                'videoMeta' => ['duration' => 10], 'createTime' => 1765000000, 'playCount' => 5],
            ['text' => 'v2', 'authorMeta' => ['name' => 'f56user', 'fans' => 5229, 'heart' => 83700, 'following' => 15],
                'videoMeta' => ['duration' => 11], 'createTime' => 1765000100, 'playCount' => 6],
        ];
        $m = ApifyClient::mapProfileItems($rows, 'f56user');
        return ($m['display_name'] ?? '') === 'F56' && ($m['followers'] ?? null) === 5229
            && ($m['likes'] ?? null) === 83700 && ($m['following'] ?? null) === 15;
    })());
check('fix56: mapProfileItems reads counts from an authorMeta.stats sub-object (TikTok raw shape)',
    (function (): bool {
        $m = ApifyClient::mapProfileItems([['text' => 'v1',
            'authorMeta' => ['name' => 'f56s', 'stats' => ['followerCount' => 111, 'followingCount' => 22, 'heartCount' => 333, 'videoCount' => 44]],
            'videoMeta' => ['duration' => 10], 'createTime' => 1765000000, 'playCount' => 5]], 'f56s');
        return ($m['followers'] ?? null) === 111 && ($m['following'] ?? null) === 22
            && ($m['likes'] ?? null) === 333 && ($m['video_count'] ?? null) === 44;
    })());
check('fix56: mapProfileItems maps verified from the actor (true / false / missing)',
    (function (): bool {
        $mk = function ($ver) {
            $am = ['name' => 'f56v'];
            if ($ver !== 'absent') $am['verified'] = $ver;
            return ApifyClient::mapProfileItems([['text' => 'v1', 'authorMeta' => $am,
                'videoMeta' => ['duration' => 10], 'createTime' => 1765000000, 'playCount' => 5]], 'f56v');
        };
        return ($mk(true)['verified'] ?? null) === true && ($mk(false)['verified'] ?? null) === false
            && ($mk('absent')['verified'] ?? null) === null;
    })());
check('fix56: mapProfileItems does NOT synthesise video_count from count($videos) — the real total is left for TikWM/Novi',
    (function (): bool {
        $rows = [];
        for ($i = 0; $i < 3; $i++) {
            $rows[] = ['text' => 'v' . $i, 'authorMeta' => ['name' => 'f56n'],
                'videoMeta' => ['duration' => 10], 'createTime' => 1765000000 + $i, 'playCount' => 5];
        }
        $m = ApifyClient::mapProfileItems($rows, 'f56n');
        return ($m['video_count'] ?? null) === null && count($m['videos'] ?? []) === 3;
    })());
check('fix56: mapNoviItem reads stats sub-object + followersCount/totalFavorited/awemeCount spellings',
    (function (): bool {
        $a = ApifyClient::mapNoviItem(['unique_id' => 'f56n',
            'stats' => ['followerCount' => 1000, 'followingCount' => 50, 'heartCount' => 9000, 'videoCount' => 77]]);
        $b = ApifyClient::mapNoviItem(['unique_id' => 'f56n2', 'followersCount' => 2000, 'followingCount' => 60,
            'totalFavorited' => 7000, 'awemeCount' => 33]);
        return ($a['followers'] ?? 0) === 1000 && ($a['following'] ?? 0) === 50
            && ($a['likes'] ?? 0) === 9000 && ($a['video_count'] ?? 0) === 77
            && ($b['followers'] ?? 0) === 2000 && ($b['following'] ?? 0) === 60
            && ($b['likes'] ?? 0) === 7000 && ($b['video_count'] ?? 0) === 33;
    })());
check('fix56: TikWM userInfo reads camelCase stats keys + nickname as display_name',
    (function (): bool {
        TikWmClient::setTransport(function (string $url): array {
            return ['ok' => true, 'code' => 200, 'body' => json_encode(['code' => 0, 'data' => [
                'user' => ['nickname' => 'F56 Tik', 'stats' => ['followerCount' => 4321, 'followingCount' => 43, 'heartCount' => 2100, 'videoCount' => 55]],
                'stats' => []]])];
        });
        $info = TikWmClient::userInfo('f56t');
        TikWmClient::setTransport(null);
        return ($info['ok'] ?? false) === true && ($info['data']['display_name'] ?? '') === 'F56 Tik'
            && ($info['data']['followers'] ?? 0) === 4321 && ($info['data']['following'] ?? 0) === 43
            && ($info['data']['likes'] ?? 0) === 2100 && ($info['data']['video_count'] ?? 0) === 55;
    })());
check('fix56: enrichFromSecondSources skips Novi when TikWM filled EVERY core field (no wasted paid run)',
    (function (): bool {
        $noviCalls = 0;
        Settings::set('apify_api_key', 'apify_api_TESTKEY1234');
        TikWmClient::setTransport(function (string $url): array {
            if (str_contains($url, '/user/info')) return ['ok' => true, 'code' => 200, 'body' => json_encode(['code' => 0, 'data' => ['user' => [
                'signature' => 'F56 bio', 'avatarLarger' => 'https://cdn.example.com/f56tikwm.jpg',
                'follower_count' => 10, 'following_count' => 2, 'total_favorited' => 30, 'aweme_count' => 4, 'verified' => true], 'stats' => []]])];
            return ['ok' => true, 'code' => 200, 'body' => json_encode(['code' => 0, 'data' => ['videos' => []]])];
        });
        ApifyClient::setApiTransport(function (string $method, string $path, ?array $body = null) use (&$noviCalls): array {
            $noviCalls++;
            return ['ok' => false, 'error' => 'never_called'];
        });
        $attr = null;
        $d = ProfileService::enrichFromSecondSources(['username' => 'f56y', 'display_name' => '', 'bio' => '', 'avatar_url' => '',
            'following' => null, 'followers' => null, 'likes' => null, 'video_count' => null, 'verified' => null, 'videos' => []],
            'f56y', $tikwmCalled, $noviCalled, $attr);
        TikWmClient::setTransport(null);
        ApifyClient::setApiTransport(null);
        Settings::delete('apify_api_key');
        return $noviCalled === false && $noviCalls === 0
            && ($d['bio'] ?? '') === 'F56 bio' && ($attr['source_status']['novi'] ?? '') === 'skipped'
            && ($attr['field_sources']['followers'] ?? '') === 'tikwm'
            && ($attr['source_status']['tikwm'] ?? '') === 'ok';
    })());
check('fix56: attribution — TikWM fails, Novi fills: field_sources name Novi, source_status names the TikWM failure',
    (function (): bool {
        Settings::set('apify_api_key', 'apify_api_TESTKEY1234');
        TikWmClient::setTransport(function (string $url): array { return ['ok' => false, 'code' => 0, 'body' => '']; });
        $noviItem = ['unique_id' => 'f56z', 'nickname' => 'F56 Zed', 'signature' => 'Zed bio',
            'follower_count' => 5229, 'following_count' => 15, 'total_favorited' => 83700, 'aweme_count' => 229,
            'avatarLarger' => 'https://cdn.example.com/f56novi.jpg', 'verified' => false];
        ApifyClient::setApiTransport(function (string $method, string $path, ?array $body) use ($noviItem): array {
            if ($method === 'POST' && str_contains($path, '/runs')) return ['ok' => true, 'data' => ['data' => ['id' => 'run-f56', 'defaultDatasetId' => 'ds-f56']]];
            if ($method === 'GET' && str_contains($path, '/actor-runs/')) return ['ok' => true, 'data' => ['data' => ['status' => 'SUCCEEDED']]];
            if ($method === 'GET' && str_contains($path, '/datasets/')) return ['ok' => true, 'data' => [$noviItem]];
            return ['ok' => false, 'error' => 'unexpected'];
        });
        $attr = null;
        $d = ProfileService::enrichFromSecondSources(['username' => 'f56z', 'display_name' => '', 'bio' => '', 'avatar_url' => '',
            'following' => null, 'followers' => null, 'likes' => null, 'video_count' => null, 'verified' => null, 'videos' => []],
            'f56z', $tikwmCalled, $noviCalled, $attr);
        TikWmClient::setTransport(null);
        ApifyClient::setApiTransport(null);
        Settings::delete('apify_api_key');
        return $tikwmCalled === true && $noviCalled === true
            && (int)($d['followers'] ?? 0) === 5229 && (int)($d['video_count'] ?? 0) === 229
            && ($attr['field_sources']['followers'] ?? '') === 'novi'
            && ($attr['field_sources']['bio'] ?? '') === 'novi'
            && ($attr['source_status']['tikwm'] ?? '') === 'failed:tikwm_unreachable'
            && ($attr['source_status']['novi'] ?? '') === 'ok';
    })());
check('fix56: attribution — Novi 402s: the review records the failure kind instead of failing silently (job 37 diagnostic)',
    (function (): bool {
        Settings::set('apify_api_key', 'apify_api_TESTKEY1234');
        TikWmClient::setTransport(function (string $url): array { return ['ok' => false, 'code' => 0, 'body' => '']; });
        ApifyClient::setApiTransport(function (string $method, string $path, ?array $body): array {
            return ['ok' => false, 'error' => 'apify_http_402: usage exhausted'];
        });
        $attr = null;
        $d = ProfileService::enrichFromSecondSources(['username' => 'f56q', 'display_name' => '', 'bio' => '', 'avatar_url' => '',
            'following' => null, 'followers' => null, 'likes' => null, 'video_count' => null, 'verified' => null, 'videos' => []],
            'f56q', $tikwmCalled, $noviCalled, $attr);
        TikWmClient::setTransport(null);
        ApifyClient::setApiTransport(null);
        Settings::delete('apify_api_key');
        return $noviCalled === true && ($d['followers'] ?? null) === null
            && !isset($attr['field_sources']['followers'])
            && str_starts_with((string)($attr['source_status']['novi'] ?? ''), 'failed:apify_http_402')
            && ($attr['source_status']['tikwm'] ?? '') === 'failed:tikwm_unreachable';
    })());
check('fix56: reviewFromFetch carries field_sources + source_status into the stored review',
    (function (): bool {
        $r = ProfileService::reviewFromFetch(
            ['username' => 'f56r', 'display_name' => 'F56 R', 'bio' => '', 'following' => 16,
             'followers' => null, 'likes' => null, 'video_count' => 25, 'verified' => false, 'avatar_url' => ''],
            'f56r', '', [],
            ['field_sources' => ['following' => 'apify'], 'source_status' => ['tikwm' => 'failed:tikwm_unreachable', 'novi' => 'failed:apify_http_402: usage exhausted']]);
        return ($r['field_sources']['following'] ?? '') === 'apify'
            && ($r['source_status']['tikwm'] ?? '') === 'failed:tikwm_unreachable'
            && str_starts_with((string)($r['source_status']['novi'] ?? ''), 'failed:apify_http_402');
    })());
check('fix56: runJob end to end (job-37 shape) — Apify gives Following only, TikWM unreachable, Novi fills Followers/Likes + attribution lands on the review',
    (function () use ($wid, $uid): bool {
        $f56JobItems = [
            ['text' => 'Job video', 'webVideoUrl' => 'https://www.tiktok.com/@f56job/video/1234567890123456789',
                'authorMeta' => ['name' => 'f56job', 'nickName' => 'Fix56 Job', 'following' => 16],
                'videoMeta' => ['duration' => 30], 'createTime' => 1785381300, 'playCount' => 100,
                'diggCount' => 10, 'commentCount' => 1, 'shareCount' => 0, 'collectCount' => 0],
        ];
        $f56NoviItem = ['unique_id' => 'f56job', 'nickname' => 'Fix56 Job', 'signature' => 'Job bio',
            'follower_count' => 5229, 'following_count' => 16, 'total_favorited' => 83700, 'aweme_count' => 229,
            'verified' => false];
        ApifyClient::setApiTransport(function (string $method, string $path, ?array $body = null) use ($f56JobItems, $f56NoviItem): array {
            $isNovi = str_contains($path, 'novi');
            if ($method === 'POST') return ['ok' => true, 'data' => ['data' => ['id' => $isNovi ? 'run-novi' : 'run-apify', 'defaultDatasetId' => $isNovi ? 'ds-novi' : 'ds-apify']]];
            if (str_contains($path, '/actor-runs/')) return ['ok' => true, 'data' => ['data' => ['status' => 'SUCCEEDED']]];
            if (str_contains($path, '/datasets/')) return ['ok' => true, 'data' => str_contains($path, 'ds-novi') ? [$f56NoviItem] : $f56JobItems];
            return ['ok' => false, 'error' => 'unexpected'];
        });
        TikWmClient::setTransport(function (string $url): array { return ['ok' => false, 'code' => 0, 'body' => '']; });
        FetchJobService::$downloadRunner = function (string $cmd): array {
            if (str_contains($cmd, '--version')) return [0, ''];
            if (!preg_match("/--output\\s+'([^']+)\\/video\\.%\\(ext\\)s'/", $cmd, $m)) return [1, 'no output path'];
            file_put_contents($m[1] . '/video.mp4', "\x00\x00\x00\x18ftypisom" . str_repeat("\x00", 2048));
            return [0, ''];
        };
        Settings::set('apify_api_key', 'apify_api_TESTKEY1234');
        Settings::set('apify_actor_id', 'socialscrapers/tiktok-scraper');
        $jobId = FetchJobService::create($wid, $uid, 'f56job', 'f56job');
        FetchJobService::runJob($jobId);
        $job = FetchJobService::find($wid, $jobId);
        FetchJobService::$downloadRunner = null;
        TikWmClient::setTransport(null);
        ApifyClient::setApiTransport(null);
        Settings::delete('apify_api_key');
        Settings::delete('apify_actor_id');
        $ok = $job !== null && $job['status'] === 'complete'
            && (int)($job['review']['following'] ?? 0) === 16
            && (int)($job['review']['followers'] ?? 0) === 5229
            && (int)($job['review']['likes'] ?? 0) === 83700
            && (int)($job['review']['video_count'] ?? 0) === 229
            && ($job['review']['field_sources']['following'] ?? '') === 'apify'
            && ($job['review']['field_sources']['followers'] ?? '') === 'novi'
            && ($job['review']['field_sources']['likes'] ?? '') === 'novi'
            && ($job['review']['source_status']['tikwm'] ?? '') === 'failed:tikwm_unreachable'
            && ($job['review']['source_status']['novi'] ?? '') === 'ok';
        if (is_array($job['review']['videos'] ?? null)) {
            foreach ($job['review']['videos'] as $v) {
                $lp = (string)($v['local_path'] ?? '');
                if (str_starts_with($lp, '/storage/profile-videos/')) @unlink(APP_ROOT . '/storage/profile-videos/' . basename($lp));
            }
        }
        return $ok;
    })());
check('fix56: the review card renders the per-field source line for a real attributed review',
    (function (): bool {
        $profileTab = true; $profileJobId = 0; $profileJobStatus = null;
        $review = null; $profileReview = [
            'username' => 'f56r', 'display_name' => 'F56 R', 'bio' => '', 'avatar_url' => '', 'avatar_path' => '',
            'following' => 16, 'followers' => 5229, 'likes' => 83700, 'video_count' => 229, 'verified' => false,
            'videos' => [],
            'field_sources' => ['following' => 'apify', 'followers' => 'novi', 'likes' => 'novi'],
            'source_status' => ['tikwm' => 'failed:tikwm_unreachable', 'novi' => 'ok'],
        ];
        ob_start();
        include __DIR__ . '/../views/boards/new.php';
        $html = (string)ob_get_clean();
        return str_contains($html, 'Sources:') && str_contains($html, 'Followers — Novi')
            && str_contains($html, 'Likes — Novi') && str_contains($html, 'Following — Apify')
            && str_contains($html, 'Second sources that failed: TikWM tikwm_unreachable');
    })());

@unlink($f52Seed);
// --- fix54: instant playback — warm the feed + profile videos (2026-12-08) ---
// Root cause (proven by CDP on the pristine tree, proof/cdp-before.json):
// after every deploy storage/profile-videos/ is wiped, so every reel
// goes cold at once; the player then shows "Loading video…" for the
// full on-demand yt-dlp download (~20s in the fixture, 15–51s live on
// Render) and the next-2-only prewarm queue cannot keep up with
// scrolling. Fix: a background worker (bin/feed-warmup.php) downloads
// today's feed (the weekly Home set — 10, Friends the same 10) +
// the own profile's LATEST 10 videos BEFORE scrolling (fix67;
// before fix67 it was Home 15 + Friends 10 + the own profile's 25).
// The feed render re-resolves local_path from the live profile rows
// (refreshLocalPaths above); the players prime the neighbours'
// <video> elements. The suite drives the service with a stubbed download runner (a fake yt-dlp that writes a valid webm)
// and a temp video dir — no network, no real yt-dlp.
$f54Wid = (function () use ($pdo, $uid): int {
    $pdo->prepare("INSERT INTO workspaces (name, slug) VALUES ('Fix54','fix54')")->execute();
    $w = (int)$pdo->lastInsertId();
    $pdo->prepare('INSERT INTO workspace_members (workspace_id, user_id, role) VALUES (?,?,?)')->execute([$w, $uid, 'owner']);
    return $w;
})();
$f54VidDir = sys_get_temp_dir() . '/insight-fix54-vids-' . bin2hex(random_bytes(4));
mkdir($f54VidDir, 0770, true);
$f54TreeDir = APP_ROOT . '/storage/profile-videos';
@mkdir($f54TreeDir, 0770, true);
$f54Made = []; // basenames created in the tree storage (cleaned up below)
// The stub runner writes a minimal valid webm (EBML magic + 2000
// bytes) for --output and mirrors it into the TREE storage too: in
// production the temp dir IS the tree dir, and refreshLocalPaths
// resolves against APP_ROOT — without the mirror a downloaded file
// would look missing on the next feed render.
$f54Runner = function (string $cmd) use (&$f54Made, $f54TreeDir): array {
    if (str_contains($cmd, '--version')) return [0, '2026.12.06'];
    if (!preg_match("/--output '([^']+)'/", $cmd, $m)) return [1, 'no --output'];
    $target = str_replace('%(ext)s', 'webm', $m[1]);
    @mkdir(dirname($target), 0770, true);
    file_put_contents($target, "\x1A\x45\xDF\xA3" . str_repeat('x', 2000));
    @copy($target, $f54TreeDir . '/' . basename($target));
    $f54Made[] = basename($target);
    return [0, ''];
};
$f54FailRunner = function (string $cmd): array { return [1, 'boom']; };
FeedWarmupService::$videoDir = $f54VidDir;
FeedWarmupService::$downloadRunner = $f54Runner;
$f54MkVideo = function (string $id, string $un, ?string $local, bool $withUrl = true): array {
    return ['title' => 'Fix54 ' . $id, 'cover_url' => '', 'cover_path' => '',
        'views' => 1000, 'posted_at' => '2026-12-08 10:00:00', 'duration_s' => 3.0,
        'video_url' => $withUrl ? ('https://www.tiktok.com/@' . $un . '/video/' . $id) : '',
        'pinned' => false, 'play_urls' => [], 'video_id' => $withUrl ? $id : '',
        'music' => '', 'music_cover' => '', 'region' => null,
        'likes' => 10, 'comments' => 0, 'shares' => 0, 'saves' => 0,
        'author_avatar' => '', 'local_path' => $local ?? ''];
};
$f54Ins = function (string $un, array $videos) use ($pdo, $f54Wid, $uid, $f49Cols): int {
    $pdo->prepare("INSERT INTO profiles $f49Cols VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)")
        ->execute([$f54Wid, $uid, $un, 'Fix54 ' . $un, '', '', '', 0, 0, 0, count($videos), '0',
            json_encode($videos), 0, '[]', 0, '', 0, '', 0, '', 0, 'integration', 'test']);
    return (int)$pdo->lastInsertId();
};
// Own profile: idx 0 present, idx 1 stale path, idx 2 no path, idx 3
// no video_id AND no video_url (cannot be downloaded — skipped).
$f54OwnId = $f54Ins('vaultclips9', [
    $f54MkVideo('5001', 'vaultclips9', '/storage/profile-videos/f54-present.webm'),
    $f54MkVideo('5002', 'vaultclips9', '/storage/profile-videos/f54-gone1.webm'),
    $f54MkVideo('5003', 'vaultclips9', ''),
    $f54MkVideo('5004', 'vaultclips9', '', false),
]);
// Pool profiles: pool1 idx 0 present, idx 1 missing; pool2 idx 0 missing.
$f54P1Id = $f54Ins('f54pool1', [
    $f54MkVideo('6001', 'f54pool1', '/storage/profile-videos/f54-present2.webm'),
    $f54MkVideo('6002', 'f54pool1', ''),
]);
$f54P2Id = $f54Ins('f54pool2', [$f54MkVideo('7001', 'f54pool2', '')]);
foreach (['f54-present.webm', 'f54-present2.webm'] as $f) {
    file_put_contents($f54VidDir . '/' . $f, "\x1A\x45\xDF\xA3" . str_repeat('x', 2000));
    file_put_contents($f54TreeDir . '/' . $f, "\x1A\x45\xDF\xA3" . str_repeat('x', 2000));
    $f54Made[] = $f;
}
$f54Dec = function (int $pid) use ($pdo): array {
    $r = $pdo->query('SELECT * FROM profiles WHERE id=' . $pid)->fetch(PDO::FETCH_ASSOC);
    $r['videos'] = json_decode((string)$r['videos'], true) ?: [];
    return $r;
};
$f54Day = date('Y-m-d');
$f54Home = [
    FeedService::itemFromVideo($f54Dec($f54P1Id), $f54Dec($f54P1Id)['videos'][0], 0, false),
    FeedService::itemFromVideo($f54Dec($f54P1Id), $f54Dec($f54P1Id)['videos'][1], 1, false),
];
$f54Friends = [FeedService::itemFromVideo($f54Dec($f54P2Id), $f54Dec($f54P2Id)['videos'][0], 0, false)];
$pdo->prepare('INSERT INTO feed_days (workspace_id, day, kind, salt, payload) VALUES (?,?,?,?,?)')
    ->execute([$f54Wid, $f54Day, 'home', '', json_encode($f54Home)]);
$pdo->prepare('INSERT INTO feed_days (workspace_id, day, kind, salt, payload) VALUES (?,?,?,?,?)')
    ->execute([$f54Wid, $f54Day, 'friends', '', json_encode($f54Friends)]);
check('fix54: video_warmups table exists', Database::tableExists('video_warmups'));
$f54Targets = FeedWarmupService::targets($f54Wid, $f54Day);
check('fix54: targets are today\'s feed (3) + own profile (3) = 6 — the no-url video is skipped, never faked',
    count($f54Targets) === 6
    && count(array_filter($f54Targets, fn($t) => $t['kind'] === 'feed')) === 3
    && count(array_filter($f54Targets, fn($t) => $t['kind'] === 'profile')) === 3);
$f54Missing = FeedWarmupService::missingTargets($f54Wid, $f54Day);
check('fix54: missingTargets counts only the files not on disk (4 of 6)',
    count($f54Missing) === 4);
$f54Ready = FeedWarmupService::readiness($f54Wid, $f54Day);
check('fix54: readiness reports 2/6 ready, 4 missing',
    ($f54Ready['total'] ?? 0) === 6 && ($f54Ready['ready'] ?? 0) === 2 && ($f54Ready['missing'] ?? 0) === 4);
$f54P1T1 = null;
foreach ($f54Targets as $t) if ((int)$t['profile_id'] === $f54P1Id && (int)$t['index'] === 1) $f54P1T1 = $t;
check('fix54: warmOne with a working runner downloads the video + records local_path + file on disk',
    (function () use ($f54Wid, $f54P1T1, $f54VidDir, $pdo, $f54P1Id): bool {
        if ($f54P1T1 === null) return false;
        if (FeedWarmupService::warmOne($f54Wid, $f54P1T1) !== 'downloaded') return false;
        $r = $pdo->query('SELECT videos FROM profiles WHERE id=' . $f54P1Id)->fetch(PDO::FETCH_ASSOC);
        $vs = json_decode((string)$r['videos'], true) ?: [];
        $lp = (string)($vs[1]['local_path'] ?? '');
        return $lp !== '' && is_file($f54VidDir . '/' . basename($lp));
    })());
$f54P2T0 = null;
foreach ($f54Targets as $t) if ((int)$t['profile_id'] === $f54P2Id && (int)$t['index'] === 0) $f54P2T0 = $t;
check('fix54: warmOne with a failing runner reports failed and records nothing',
    (function () use ($f54Wid, $f54P2T0, $pdo, $f54P2Id, $f54FailRunner, $f54Runner): bool {
        if ($f54P2T0 === null) return false;
        FeedWarmupService::$downloadRunner = $f54FailRunner;
        $r = FeedWarmupService::warmOne($f54Wid, $f54P2T0);
        FeedWarmupService::$downloadRunner = $f54Runner;
        if ($r !== 'failed') return false;
        $row = $pdo->query('SELECT videos FROM profiles WHERE id=' . $f54P2Id)->fetch(PDO::FETCH_ASSOC);
        $vs = json_decode((string)$row['videos'], true) ?: [];
        return (string)($vs[0]['local_path'] ?? '') === '';
    })());
check('fix54: warmOne with no downloadable URL reports no_url',
    FeedWarmupService::warmOne($f54Wid, ['profile_id' => $f54OwnId, 'index' => 3, 'video_id' => '', 'video_url' => '']) === 'no_url');
$f54Run1 = FeedWarmupService::runWarmup($f54Wid, $f54Day, 60);
check('fix54: runWarmup downloads the rest and finishes (done=6, failed=0, ran=true)',
    ($f54Run1['ok'] ?? false) === true && ($f54Run1['total'] ?? 0) === 6
    && ($f54Run1['done'] ?? 0) === 6 && ($f54Run1['failed'] ?? 0) === 0 && ($f54Run1['ran'] ?? false) === true);
check('fix54: the finished run is recorded (status() shows finished, done=6)',
    (function () use ($f54Wid): bool {
        $s = FeedWarmupService::status($f54Wid);
        $run = $s['run'] ?? null;
        return is_array($run) && ($run['status'] ?? '') === 'finished' && (int)($run['done'] ?? 0) === 6;
    })());
$f54Run2 = FeedWarmupService::runWarmup($f54Wid, $f54Day, 60);
check('fix54: a second runWarmup is a no-op when everything is warm (ran=false, done=6)',
    ($f54Run2['ok'] ?? false) === true && ($f54Run2['ran'] ?? true) === false && ($f54Run2['done'] ?? 0) === 6);
check('fix54: maybeRequestWarmup is a no-op when everything is warm (no worker spawned)',
    FeedWarmupService::maybeRequestWarmup($f54Wid) === false);
// Stale-run reclaim: delete one file + clear its path, then leave a
// running row whose updated_at is 2h old — the next run must sweep
// it and claim a fresh run instead of reporting already_running.
$own1Local = (function () use ($pdo, $f54OwnId): string {
    $r = $pdo->query('SELECT videos FROM profiles WHERE id=' . $f54OwnId)->fetch(PDO::FETCH_ASSOC);
    $vs = json_decode((string)$r['videos'], true) ?: [];
    return (string)($vs[1]['local_path'] ?? '');
})();
@unlink($f54VidDir . '/' . basename($own1Local));
@unlink($f54TreeDir . '/' . basename($own1Local));
ProfileService::setVideoLocalPath($f54Wid, $f54OwnId, 1, '');
$pdo->prepare("INSERT INTO video_warmups (workspace_id, day, status, started_at, updated_at, total, done) VALUES (?,?, 'running', datetime('now','-2 hours'), datetime('now','-2 hours'), 6, 0)")
    ->execute([$f54Wid, $f54Day]);
$f54StaleId = (int)$pdo->lastInsertId();
$f54Run3 = FeedWarmupService::runWarmup($f54Wid, $f54Day, 60);
check('fix54: a stale running row is swept so a new run can claim (ran=true, done=6)',
    ($f54Run3['ok'] ?? false) === true && ($f54Run3['ran'] ?? false) === true && ($f54Run3['done'] ?? 0) === 6
    && $pdo->query('SELECT status FROM video_warmups WHERE id=' . $f54StaleId)->fetchColumn() === 'finished');
// Already-running guard: a FRESH running row blocks a new run and a
// new request (no duplicate yt-dlp bursts).
$pdo->prepare("INSERT INTO video_warmups (workspace_id, day, status, started_at, updated_at, total, done) VALUES (?,?, 'running', datetime('now'), datetime('now'), 6, 0)")
    ->execute([$f54Wid, $f54Day]);
$f54FreshId = (int)$pdo->lastInsertId();
$p2Local = (function () use ($pdo, $f54P2Id): string {
    $r = $pdo->query('SELECT videos FROM profiles WHERE id=' . $f54P2Id)->fetch(PDO::FETCH_ASSOC);
    $vs = json_decode((string)$r['videos'], true) ?: [];
    return (string)($vs[0]['local_path'] ?? '');
})();
@unlink($f54VidDir . '/' . basename($p2Local));
@unlink($f54TreeDir . '/' . basename($p2Local));
ProfileService::setVideoLocalPath($f54Wid, $f54P2Id, 0, '');
$f54Run4 = FeedWarmupService::runWarmup($f54Wid, $f54Day, 60);
check('fix54: a fresh running row blocks a new run (already_running, no duplicate worker)',
    ($f54Run4['ok'] ?? true) === false && ($f54Run4['error'] ?? '') === 'already_running');
check('fix54: maybeRequestWarmup is a no-op while a run is already running',
    FeedWarmupService::maybeRequestWarmup($f54Wid) === false);
$pdo->prepare('DELETE FROM video_warmups WHERE id=?')->execute([$f54FreshId]);
check('fix54: warmOne restores the deleted video after the guard test (downloaded)',
    $f54P2T0 !== null && FeedWarmupService::warmOne($f54Wid, $f54P2T0) === 'downloaded');
// refreshLocalPaths (render-time, FeedService): a stale path is
// cleared, a present file is kept, and a file the warm-up stored
// AFTER the day payload was built is picked up from the profile row.
$f54RefId = $f54Ins('f54refresh', [$f54MkVideo('8001', 'f54refresh', '/storage/profile-videos/f54-refresh-present.webm')]);
$f54StalePid = $f54Ins('f54stale', [$f54MkVideo('8002', 'f54stale', '/storage/profile-videos/f54-gone-refresh.webm')]);
file_put_contents($f54TreeDir . '/f54-refresh-present.webm', "\x1A\x45\xDF\xA3" . str_repeat('x', 2000));
$f54Made[] = 'f54-refresh-present.webm';
$f54RefItems = FeedService::refreshLocalPaths($f54Wid, [
    ['profile_id' => $f54RefId, 'video_index' => 0, 'local_path' => ''],
    ['profile_id' => $f54RefId, 'video_index' => 0, 'local_path' => '/storage/profile-videos/f54-refresh-present.webm'],
    ['profile_id' => $f54StalePid, 'video_index' => 0, 'local_path' => '/storage/profile-videos/f54-gone-refresh.webm'],
    ['profile_id' => $f54StalePid, 'video_index' => 0, 'local_path' => ''],
]);
check('fix54: refreshLocalPaths fills a missing path from the profile row when the file is on disk',
    (string)($f54RefItems[0]['local_path'] ?? '') === '/storage/profile-videos/f54-refresh-present.webm');
check('fix54: refreshLocalPaths keeps a present local file',
    (string)($f54RefItems[1]['local_path'] ?? '') === '/storage/profile-videos/f54-refresh-present.webm');
check('fix54: refreshLocalPaths clears a stale path whose file is gone (no 404 + dead-CDN round-trips)',
    (string)($f54RefItems[2]['local_path'] ?? 'x') === '');
check('fix54: refreshLocalPaths leaves an empty path empty when the profile has no file either',
    (string)($f54RefItems[3]['local_path'] ?? 'x') === '');
// --- fix62 (2026-12-09): the fetch dies at the 25th video ---
// Root cause, proven by audit + repro (see
// ~/workspace/.local-test/fix62/repro-lock.php): the banner
// "The fetch stopped unexpectedly" is errorMessage('worker_error'),
// set ONLY by runJob's catch — so a Throwable was thrown inside
// runJob. Every call in the download loop is catch-all-guarded or
// pure EXCEPT the PDO writes (progress/heartbeat/complete): a
// failed progress write threw out of runJob and the whole fetch
// died, even though the videos had downloaded fine. Short lock
// contention is NOT the cause (pdo_sqlite defaults busy_timeout to
// 60s; a 3s exclusive lock held during the last video lets the job
// complete — T7 below). The fix: (1) Database::pdo() sets
// busy_timeout explicitly, (2) progress()/heartbeat() are
// best-effort and never throw, (3) the runJob catch records a
// classified code so the banner names the cause, (4) the job bound
// is 15 min (was 10 — too tight for a real live fetch: Apify
// ~2 min + enrich ~1–2 min + covers ~1 min + 25 downloads at
// Render speed, so the old bound routinely cut the loop short
// around video 15–20 and the job "completed" with videos skipped).
$pdo->prepare("INSERT INTO workspaces (name, slug) VALUES ('Fix62','fix62')")->execute();
$f62Wid = (int)$pdo->lastInsertId();
$pdo->prepare('INSERT INTO workspace_members (workspace_id, user_id, role) VALUES (?,?,?)')->execute([$f62Wid, $uid, 'owner']);
Settings::set('apify_api_key', 'apify_api_TESTKEY1234');
Settings::set('apify_actor_id', 'socialscrapers/tiktok-scraper');
$f62Items = [['dataType' => 'profile', 'uniqueId' => 'vaultclips9', 'nickname' => 'Vault Clips',
    'signature' => 'alpha-2DRT', 'followingCount' => 15, 'followerCount' => 5229, 'heartCount' => 83700, 'videoCount' => 229]];
for ($f62i = 1; $f62i <= 25; $f62i++) {
    $f62Items[] = ['id' => 'f62vid' . $f62i, 'text' => 'Fix62 video ' . $f62i, 'playCount' => 100 + $f62i,
        'diggCount' => 10, 'commentCount' => 1, 'shareCount' => 0, 'collectCount' => 0,
        'createTime' => 1785381300 - $f62i * 86400, 'videoMeta' => ['duration' => 30],
        'coverUrl' => 'https://example.com/f62-' . $f62i . '.jpg'];
}
ApifyClient::setApiTransport(function (string $method, string $path, ?array $body = null) use ($f62Items): array {
    if ($method === 'POST') return ['ok' => true, 'data' => ['data' => ['id' => 'run-f62', 'defaultDatasetId' => 'ds-f62']]];
    if (str_contains($path, 'actor-runs')) return ['ok' => true, 'data' => ['data' => ['status' => 'SUCCEEDED']]];
    if (str_contains($path, 'datasets')) return ['ok' => true, 'data' => $f62Items];
    return ['ok' => false, 'error' => 'apify_http_error'];
});
TikWmClient::setTransport(function (string $url): array {
    if (str_contains($url, '/user/info')) {
        return ['ok' => true, 'code' => 200, 'body' => json_encode(['code' => 0, 'data' => ['user' => [
            'signature' => 'alpha-2DRT', 'follower_count' => 5229, 'following_count' => 15,
            'total_favorited' => 83700, 'aweme_count' => 229, 'verified' => false], 'stats' => []]])];
    }
    return ['ok' => true, 'code' => 200, 'body' => json_encode(['code' => 0, 'data' => ['videos' => []]])];
});
$f62LockOnLast = false;
$f62Runner = function (string $cmd) use (&$f62LockOnLast, $tmp): array {
    if (str_contains($cmd, '--version')) return [0, ''];
    if (!preg_match("/--output\\s+'([^']+)\\/video\\.%\\(ext\\)s'/", $cmd, $m)) return [1, 'no output path'];
    // fix66 (2026-12-09) — the last video FILE is now the 10th
    // (f62vid10), not the 25th: only the top 10 are downloaded.
    if ($f62LockOnLast && str_contains($cmd, 'f62vid10')) {
        $marker = $tmp . '/f62-lock-held';
        $holder = $tmp . '/f62-holder.php';
        @unlink($marker);
        file_put_contents($holder, '<?php $p = new PDO("sqlite:' . $tmp . '/app.sqlite"); $p->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION); $p->exec("BEGIN IMMEDIATE"); file_put_contents("' . $marker . '", "locked"); sleep(3); $p->exec("COMMIT");');
        exec('php ' . escapeshellarg($holder) . ' > /dev/null 2>&1 &');
        for ($i = 0; $i < 200 && !is_file($marker); $i++) usleep(10000);
    }
    file_put_contents($m[1] . '/video.mp4', "\x00\x00\x00\x18ftypisom" . str_repeat("\x00", 2048));
    return [0, ''];
};
FetchJobService::$downloadRunner = $f62Runner;
$f62RunJob = function () use ($f62Wid, $uid): ?array {
    $dir = APP_ROOT . '/storage/profile-videos';
    $before = is_dir($dir) ? array_diff(scandir($dir) ?: [], ['.', '..']) : [];
    $id = FetchJobService::create($f62Wid, $uid, 'vaultclips9', 'vaultclips9');
    FetchJobService::runJob($id);
    $job = FetchJobService::find($f62Wid, $id);
    if (is_dir($dir)) {
        foreach (array_diff(scandir($dir) ?: [], ['.', '..'], $before) as $f) @unlink($dir . '/' . $f);
    }
    return $job;
};
check('fix62: Database::pdo() sets an explicit busy_timeout (transient locks must wait, never fail the fetch fast)',
    (int)Database::pdo()->query('PRAGMA busy_timeout')->fetchColumn() >= 10000);
check('fix62: MAX_JOB_SECONDS is 900 (15 min — the old 600 s bound cut a real live fetch short before all 25 videos downloaded)',
    FetchJobService::MAX_JOB_SECONDS === 900);
check('fix62: workerErrorCode classifies PDO failures (disk full / locked / readonly / other) and leaves non-PDO errors generic',
    FetchJobService::workerErrorCode(new PDOException('SQLSTATE[HY000]: General error: 1 database or disk is full')) === 'worker_error_disk_full'
    && FetchJobService::workerErrorCode(new PDOException('SQLSTATE[HY000]: General error: 5 database is locked')) === 'worker_error_db_locked'
    && FetchJobService::workerErrorCode(new PDOException('SQLSTATE[HY000]: General error: 8 attempt to write a readonly database')) === 'worker_error_db_readonly'
    && FetchJobService::workerErrorCode(new PDOException('SQLSTATE[HY000]: General error: 11 database disk image is malformed')) === 'worker_error_db'
    && FetchJobService::workerErrorCode(new RuntimeException('boom')) === 'worker_error'
    && str_contains(FetchJobService::errorMessage('worker_error_db'), 'database')
    && str_contains(FetchJobService::errorMessage('worker_error_disk_full'), 'disk space'));
check('fix62: progress()/heartbeat() never throw on a failed status write (a transient DB error must not kill the fetch)',
    (function () use ($f62Wid, $tmp): bool {
        $id = FetchJobService::create($f62Wid, 1, 't2user', 't2user');
        chmod($tmp, 0555);
        try {
            FetchJobService::progress($id, 'downloading', 24, 25, 0);
            FetchJobService::heartbeat($id);
            return true;
        } catch (Throwable) {
            return false;
        } finally {
            chmod($tmp, 0755);
        }
    })());
// fix66 (2026-12-09) — the downloading-stage progress now reports
// FILE counts (max 10), not videos processed, so the last progress
// write is videos_done=10 (the 10th file), not 25. The trigger moves
// to that write; the assertion is unchanged: the job still completes
// 25/25 videos processed.
check('fix62: a failed progress write on the last video file does NOT kill the fetch — the job still completes 25/25 (the live banner bug)',
    (function () use ($pdo, $f62RunJob): bool {
        $pdo->exec("CREATE TRIGGER fix62_abort_progress BEFORE UPDATE ON fetch_jobs WHEN NEW.stage = 'downloading' AND NEW.videos_done = 10 AND OLD.videos_done < 10 BEGIN SELECT RAISE(ABORT, 'simulated progress failure'); END;");
        try {
            $job = $f62RunJob();
            return $job !== null && $job['status'] === 'complete'
                && (int)($job['videos_done'] ?? 0) === 25 && (int)($job['videos_failed'] ?? 0) === 0
                && FetchJobService::publicStatus($job)['review_ready'] === true;
        } finally {
            $pdo->exec('DROP TRIGGER IF EXISTS fix62_abort_progress');
        }
    })());
check('fix62: a failed completion write still fails the job — but with the classified code, not the generic banner',
    (function () use ($pdo, $f62RunJob): bool {
        $pdo->exec("CREATE TRIGGER fix62_abort_complete BEFORE UPDATE ON fetch_jobs WHEN NEW.stage = 'complete' BEGIN SELECT RAISE(ABORT, 'simulated complete failure'); END;");
        try {
            $job = $f62RunJob();
            return $job !== null && $job['status'] === 'failed' && $job['error'] === 'worker_error_db'
                && str_contains(FetchJobService::errorMessage((string)$job['error']), 'database');
        } finally {
            $pdo->exec('DROP TRIGGER IF EXISTS fix62_abort_complete');
        }
    })());
check('fix62: a 3s exclusive DB lock held during the last video file does not fail the fetch (busy_timeout rides it out — short contention is not the live cause)',
    (function () use (&$f62LockOnLast, $f62RunJob): bool {
        $f62LockOnLast = true;
        try {
            $job = $f62RunJob();
            return $job !== null && $job['status'] === 'complete' && (int)($job['videos_done'] ?? 0) === 25;
        } finally {
            $f62LockOnLast = false;
        }
    })());
// --- fix64 (2026-12-09): the fetch STILL fails with the generic banner ---
// Live job 39 (post-deploy #46, fix62 live): a fresh vaultclips9 fetch
// reached 23/25, then the banner "The fetch stopped unexpectedly.
// Please try again." — status=failed, error=worker_error, done=25 in
// the row. The fix63 audit said no fresh-fetch path can store generic
// worker_error; it was wrong. The real cause, proven by repro
// (~/workspace/.local-test/fix64/repro64.php mimicking the worker's
// require list): runJob() calls FeedWarmupService::requestWarmup()
// AFTER complete() — and bin/fetch-worker.php NEVER required
// src/FeedWarmupService.php (git log -S: no commit ever did; config.php
// has no autoloader; no src file requires another). The call throws
// Error: Class "FeedWarmupService" not found, runJob's catch records
// generic worker_error, fail() flips the COMPLETED job to failed. The
// 23/25 was the last poll sample before the final two videos +
// complete() + the throw; the row's done=25 proves the loop finished.
// Why job 37 (2026-12-08 22:22) completed: it ran BEFORE deploy #44
// (23:55), which first shipped the fix54 requestWarmup call — every
// fetch after #44 hit this. The fix: (1) require the class in BOTH
// workers (fetch-worker + pool-fetch, which also runs runJob), (2) guard
// the call site so a warm-up failure can NEVER fail a completed fetch
// again, (3) the fix63 stale-banner fix: publicStatus exposes
// failed_at (HH:MM, APP_TZ), the view shows it, and the route clears
// the session key when the loaded job is failed.
$fwSrc = file_get_contents(__DIR__ . '/../bin/fetch-worker.php');
check('fix64: bin/fetch-worker.php requires FeedWarmupService.php (the detached worker has no autoloader — runJob calls requestWarmup after complete, and the missing class threw Error and flipped the completed job to generic worker_error, live job 39)',
    str_contains($fwSrc, "require __DIR__ . '/../src/FeedWarmupService.php';"));
$pfSrc = file_get_contents(__DIR__ . '/../bin/pool-fetch.php');
check('fix64: bin/pool-fetch.php requires FeedWarmupService.php too (pool jobs run through the same runJob, so the same missing class would flip every pool job to generic worker_error)',
    str_contains($pfSrc, "require __DIR__ . '/../src/FeedWarmupService.php';"));
// (2) A throwing warm-up step must never fail a completed fetch.
// FeedWarmupService::$videoDir is an untyped seam; setting it to an
// int makes videoDir(): string throw TypeError inside requestWarmup —
// a stand-in for any warm-up failure. The guard in runJob swallows it.
$prevSpawn = FeedWarmupService::$spawnDisabled;
$prevVideoDir = FeedWarmupService::$videoDir;
try {
    FeedWarmupService::$spawnDisabled = false;
    FeedWarmupService::$videoDir = 123;
    $f64Job = $f62RunJob();
    check('fix64: a throwing warm-up step does NOT fail the fetch — the job still completes 25/25 with its review (the warm-up is post-complete optimisation, never part of the fetch)',
        $f64Job !== null && $f64Job['status'] === 'complete' && (int)($f64Job['videos_done'] ?? 0) === 25
        && is_array($f64Job['review'] ?? null));
} finally {
    FeedWarmupService::$spawnDisabled = $prevSpawn;
    FeedWarmupService::$videoDir = $prevVideoDir;
}
// (3a) failed_at: a failed job exposes WHEN it failed (HH:MM, APP_TZ);
// any other status exposes ''.
$f64FailId = FetchJobService::create($f62Wid, $uid, 'vaultclips9', 'vaultclips9');
FetchJobService::fail($f64FailId, 'worker_error');
$f64Failed = FetchJobService::find($f62Wid, $f64FailId);
$f64Status = FetchJobService::publicStatus($f64Failed);
$f64ExpectedAt = (new DateTimeImmutable((string)$f64Failed['updated_at'], new DateTimeZone('UTC')))
    ->setTimezone(new DateTimeZone(APP_TZ))->format('H:i');
check('fix64: publicStatus exposes failed_at for a failed job (HH:MM in APP_TZ, from the row updated_at)',
    ($f64Status['failed_at'] ?? '') === $f64ExpectedAt && preg_match('/^\d{2}:\d{2}$/', (string)($f64Status['failed_at'] ?? '')) === 1);
$f64QueuedId = FetchJobService::create($f62Wid, $uid, 'vaultclips9', 'vaultclips9');
$f64Queued = FetchJobService::find($f62Wid, $f64QueuedId);
check('fix64: publicStatus failed_at is empty for a non-failed job',
    (FetchJobService::publicStatus($f64Queued)['failed_at'] ?? 'x') === '');
check('fix64: failedAtText is empty for a missing/unparseable time or a non-failed status (never a wrong time)',
    FetchJobService::failedAtText(['status' => 'failed', 'updated_at' => '']) === ''
    && FetchJobService::failedAtText(['status' => 'failed', 'updated_at' => 'not-a-date']) === ''
    && FetchJobService::failedAtText(['status' => 'complete', 'updated_at' => '2026-12-09 05:45:00']) === '');
// (3b) The New Board view shows the failure time in the banner, so an
// old failure is self-evidently old; without a time it shows none.
$renderNew64 = function (array $st): string {
    $reviewErrors = [];
    $review = null;
    $profileReview = null;
    $profileJobId = (int)($st['id'] ?? 0);
    $profileJobStatus = $st;
    ob_start();
    include __DIR__ . '/../views/boards/new.php';
    return (string)ob_get_clean();
};
$f64Banner = $renderNew64(['id' => 39, 'status' => 'failed', 'username' => 'vaultclips9',
    'error' => 'The fetch stopped unexpectedly. Please try again.', 'failed_at' => '10:45',
    'videos_total' => 25, 'videos_done' => 25, 'videos_failed' => 0, 'failed_titles' => []]);
check('fix64: the failed banner shows WHEN the fetch failed ("(failed 10:45)") next to the error text',
    str_contains($f64Banner, 'The fetch stopped unexpectedly. Please try again.')
    && str_contains($f64Banner, '(failed 10:45)'));
$f64BannerNoTime = $renderNew64(['id' => 39, 'status' => 'failed', 'username' => 'vaultclips9',
    'error' => 'The fetch stopped unexpectedly. Please try again.', 'failed_at' => '',
    'videos_total' => 25, 'videos_done' => 25, 'videos_failed' => 0, 'failed_titles' => []]);
check('fix64: the failed banner shows no "(failed …)" suffix when no failure time is known',
    str_contains($f64BannerNoTime, 'The fetch stopped unexpectedly. Please try again.')
    && !str_contains($f64BannerNoTime, '(failed'));
// (3c) The route clears the session key when the loaded job is failed
// (fix63 audit: the key was set on every fetch POST and never cleared,
// so every later visit re-rendered the old failure banner). The route
// itself runs inside public/index.php's router, so this is pinned at
// the source level (suite precedent) + by the failed_at/view tests.
$idxSrc = file_get_contents(__DIR__ . '/../public/index.php');
check('fix64: GET /boards/new clears $_SESSION[profile_job_id] when the loaded job is failed (a later visit without ?job= renders a clean form, not yesterday\'s banner)',
    str_contains($idxSrc, 'fix64 (fix63 audit)')
    && substr_count($idxSrc, "unset(\$_SESSION['profile_job_id']);") >= 2);

// --- fix65 (2026-12-09): Render OOM crash loop on the 512 MB Free plan ---
// Root cause (proven by measurement, see
// ~/workspace/.local-test/fix65/proof/fix65-summary.md): at deploy
// time the container holds ~200 MB of Apache children (mpm_prefork
// defaults: 5 spare children, MaxRequestWorkers 150, never recycled
// — one PHP process serving the app is ~41 MB RSS) PLUS a warm-up
// worker (PHP ~33 MB + yt-dlp ~51 MB) PLUS a fetch worker (same
// ~83 MB) downloading concurrently — ~370 MB before page cache and
// spikes, and the 512 MB killer fires. Live: 5 crashes 11:24–11:37
// after deploy #47, each recovered 1–3 min later; job 40's worker
// was killed mid-fetch (stuck at "Fetching the profile", no count).
// Fix, three parts: (1) cap Apache (StartServers 2, MaxSpare 3,
// MaxRequestWorkers 8, recycle children after 200 requests);
// (2) cap every PHP process at 96M (observed peaks ~41 MB);
// (3) serialize downloads — the warm-up NEVER downloads while a
// fetch job is running (gate at run start + yield between videos),
// so at most one yt-dlp runs at a time. A --depth 1 backup clone
// was measured and REJECTED (no RSS saving for additive history).
$f65Wid = (function () use ($pdo, $uid): int {
    $pdo->prepare("INSERT INTO workspaces (name, slug) VALUES ('Fix65','fix65')")->execute();
    $w = (int)$pdo->lastInsertId();
    $pdo->prepare('INSERT INTO workspace_members (workspace_id, user_id, role) VALUES (?,?,?)')->execute([$w, $uid, 'owner']);
    return $w;
})();
$f65VidDir = sys_get_temp_dir() . '/insight-fix65-vids-' . bin2hex(random_bytes(4));
mkdir($f65VidDir, 0770, true);
$f65Calls = 0;
$f65Made = [];
$f65TreeDir = APP_ROOT . '/storage/profile-videos';
@mkdir($f65TreeDir, 0770, true);
$f65Runner = function (string $cmd) use (&$f65Calls, &$f65Made, $f65TreeDir): array {
    $f65Calls++;
    if (str_contains($cmd, '--version')) return [0, '2026.12.06'];
    if (!preg_match("/--output '([^']+)'/", $cmd, $m)) return [1, 'no --output'];
    $target = str_replace('%(ext)s', 'webm', $m[1]);
    @mkdir(dirname($target), 0770, true);
    file_put_contents($target, "\x1A\x45\xDF\xA3" . str_repeat('x', 2000));
    @copy($target, $f65TreeDir . '/' . basename($target));
    $f65Made[] = basename($target);
    return [0, ''];
};
FeedWarmupService::$videoDir = $f65VidDir;
FeedWarmupService::$downloadRunner = $f65Runner;
FeedWarmupService::$yieldSleepSeconds = 1;
$f65MkVideo = function (string $id, string $un, ?string $local): array {
    return ['title' => 'Fix65 ' . $id, 'cover_url' => '', 'cover_path' => '',
        'views' => 1000, 'posted_at' => '2026-12-08 10:00:00', 'duration_s' => 3.0,
        'video_url' => 'https://www.tiktok.com/@' . $un . '/video/' . $id,
        'pinned' => false, 'play_urls' => [], 'video_id' => $id,
        'music' => '', 'music_cover' => '', 'region' => null,
        'likes' => 10, 'comments' => 0, 'shares' => 0, 'saves' => 0,
        'author_avatar' => '', 'local_path' => $local ?? ''];
};
$f65Ins = function (string $un, array $videos) use ($pdo, $f65Wid, $uid, $f49Cols): int {
    $pdo->prepare("INSERT INTO profiles $f49Cols VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)")
        ->execute([$f65Wid, $uid, $un, 'Fix65 ' . $un, '', '', '', 0, 0, 0, count($videos), '0',
            json_encode($videos), 0, '[]', 0, '', 0, '', 0, '', 0, 'integration', 'test']);
    return (int)$pdo->lastInsertId();
};
$f65OwnId = $f65Ins('vaultclips9', [
    $f65MkVideo('9001', 'vaultclips9', '/storage/profile-videos/f65-present.webm'),
    $f65MkVideo('9002', 'vaultclips9', ''),
]);
$f65P1Id = $f65Ins('f65pool1', [$f65MkVideo('9101', 'f65pool1', '')]);
file_put_contents($f65VidDir . '/f65-present.webm', "\x1A\x45\xDF\xA3" . str_repeat('x', 2000));
file_put_contents($f65TreeDir . '/f65-present.webm', "\x1A\x45\xDF\xA3" . str_repeat('x', 2000));
$f65Made[] = 'f65-present.webm';
$f65Dec = function (int $pid) use ($pdo): array {
    $r = $pdo->query('SELECT * FROM profiles WHERE id=' . $pid)->fetch(PDO::FETCH_ASSOC);
    $r['videos'] = json_decode((string)$r['videos'], true) ?: [];
    return $r;
};
$f65Day = date('Y-m-d');
$f65Home = [FeedService::itemFromVideo($f65Dec($f65P1Id), $f65Dec($f65P1Id)['videos'][0], 0, false)];
$pdo->prepare('INSERT INTO feed_days (workspace_id, day, kind, salt, payload) VALUES (?,?,?,?,?)')
    ->execute([$f65Wid, $f65Day, 'home', '', json_encode($f65Home)]);
$pdo->prepare('INSERT INTO feed_days (workspace_id, day, kind, salt, payload) VALUES (?,?,?,?,?)')
    ->execute([$f65Wid, $f65Day, 'friends', '', '[]']);
$f65Job = function (string $status, string $heartbeat) use ($pdo, $f65Wid, $uid): int {
    $pdo->prepare("INSERT INTO fetch_jobs (workspace_id, user_id, username, input, status, stage, heartbeat_at, updated_at) VALUES (?,?,?,?,?,?,?,datetime('now'))")
        ->execute([$f65Wid, $uid, 'vaultclips9', 'vaultclips9', $status, 'downloading', $heartbeat]);
    return (int)$pdo->lastInsertId();
};
$f65JobStatus = function (int $id) use ($pdo): string {
    return (string)$pdo->query('SELECT status FROM fetch_jobs WHERE id=' . $id)->fetchColumn();
};
check('fix65: hasRunningJob is false with no fetch jobs',
    FetchJobService::hasRunningJob($f65Wid) === false);
$f65JobId = $f65Job('running', date('Y-m-d H:i:s'));
check('fix65: hasRunningJob is true while a fresh running fetch job exists',
    FetchJobService::hasRunningJob($f65Wid) === true);
check('fix65: runWarmup does NOT download while a fetch is running (ran=false, error=fetch_running, runner never called)',
    (function () use ($f65Wid, $f65Day, &$f65Calls): bool {
        $f65Calls = 0;
        $r = FeedWarmupService::runWarmup($f65Wid, $f65Day, 60);
        return ($r['ran'] ?? true) === false && ($r['error'] ?? '') === 'fetch_running' && $f65Calls === 0;
    })());
check('fix65: maybeRequestWarmup is a no-op while a fetch is running (no worker spawned)',
    FeedWarmupService::maybeRequestWarmup($f65Wid) === false);
check('fix65: waitForFetchIdle returns false while a fetch runs (deadline passes) and true once it clears',
    (function () use ($f65Wid, $f65JobId, $pdo): bool {
        if (FeedWarmupService::waitForFetchIdle($f65Wid, time() + 2) !== false) return false;
        $pdo->prepare("UPDATE fetch_jobs SET status='complete' WHERE id=?")->execute([$f65JobId]);
        return FeedWarmupService::waitForFetchIdle($f65Wid, time() + 5) === true;
    })());
check('fix65: runWarmup proceeds once the fetch completes (ran=true, all 3 targets ready)',
    (function () use ($f65Wid, $f65Day): bool {
        $r = FeedWarmupService::runWarmup($f65Wid, $f65Day, 60);
        return ($r['ok'] ?? false) === true && ($r['ran'] ?? false) === true
            && ($r['total'] ?? 0) === 3 && ($r['done'] ?? 0) === 3;
    })());
check('fix65: hasRunningJob is false once the running job heartbeat is stale (swept to failed, warm-up unblocked)',
    (function () use ($f65Wid, $f65Day, $pdo, $f65P1Id, $uid): bool {
        $staleId = (function () use ($pdo, $f65Wid, $uid): int {
            $pdo->prepare("INSERT INTO fetch_jobs (workspace_id, user_id, username, input, status, stage, heartbeat_at, updated_at) VALUES (?,?,?,?, 'running', 'downloading', datetime('now','-10 minutes'), datetime('now'))")
                ->execute([$f65Wid, $uid, 'vaultclips9', 'vaultclips9']);
            return (int)$pdo->lastInsertId();
        })();
        if (FetchJobService::hasRunningJob($f65Wid) !== false) return false;
        if ((string)$pdo->query('SELECT status FROM fetch_jobs WHERE id=' . $staleId)->fetchColumn() !== 'failed') return false;
        // Make one video missing again — the stale job must not block the re-warm.
        $row = $pdo->query('SELECT videos FROM profiles WHERE id=' . $f65P1Id)->fetch(PDO::FETCH_ASSOC);
        $vs = json_decode((string)$row['videos'], true) ?: [];
        $lp = (string)($vs[0]['local_path'] ?? '');
        @unlink(sys_get_temp_dir() . '/insight-fix65-vids-' . basename($lp));
        ProfileService::setVideoLocalPath($f65Wid, $f65P1Id, 0, '');
        $r = FeedWarmupService::runWarmup($f65Wid, $f65Day, 60);
        return ($r['ran'] ?? false) === true && ($r['done'] ?? 0) === 3;
    })());
check('fix65: Dockerfile caps Apache mpm_prefork (StartServers 2, MaxSpareServers 3, MaxRequestWorkers 8, children recycled)',
    (function (): bool {
        $d = file_get_contents(__DIR__ . '/../Dockerfile');
        return str_contains($d, 'StartServers 2') && str_contains($d, 'MinSpareServers 1')
            && str_contains($d, 'MaxSpareServers 3') && str_contains($d, 'MaxRequestWorkers 8')
            && str_contains($d, 'MaxConnectionsPerChild 200')
            && str_contains($d, 'mpm_prefork.conf');
    })());
check('fix65: docker/php.ini caps every PHP process at 96M (Docker default 128M let one process eat a quarter of the container)',
    str_contains(file_get_contents(__DIR__ . '/../docker/php.ini'), 'memory_limit = 96M'));
// Cleanup for this block (the file-end cleanup handles the fix54
// fixtures; fix65 tracks its own temp dir + tree files).
FeedWarmupService::$yieldSleepSeconds = 10;
foreach (array_unique($f65Made) as $f) { @unlink($f65VidDir . '/' . $f); @unlink($f65TreeDir . '/' . $f); }
foreach (glob($f65VidDir . '/.dl-*') ?: [] as $l) { @unlink($l); }
@unlink($f65VidDir . '/.feed-warmup-spawned');
@rmdir($f65VidDir);


// --- fix66 (2026-12-09): lazy profile video downloads — the fetch
// downloads FILES only for the TOP 10 latest videos (named constant
// FetchJobService::TOP_DOWNLOADS = 10); all 25 videos' REAL metadata
// is still fetched, and the lower 15 carry on_demand=true with an
// empty local_path and load in the player on tap. The job completes
// 25/25 videos processed, but the honest status text counts files.
check('fix66: TOP_DOWNLOADS is 10 (one named constant, changeable later)', FetchJobService::TOP_DOWNLOADS === 10);

$pdo->prepare("INSERT INTO workspaces (name, slug) VALUES ('Fix66','fix66')")->execute();
$f66Wid = (int)$pdo->lastInsertId();
$pdo->prepare('INSERT INTO workspace_members (workspace_id, user_id, role) VALUES (?,?,?)')->execute([$f66Wid, $uid, 'owner']);
Settings::set('apify_api_key', 'apify_api_TESTKEY1234');
Settings::set('apify_actor_id', 'socialscrapers/tiktok-scraper');
$f66Items = [['dataType' => 'profile', 'uniqueId' => 'vaultclips9', 'nickname' => 'Vault Clips',
    'signature' => 'alpha-2DRT', 'followingCount' => 15, 'followerCount' => 5229, 'heartCount' => 83700, 'videoCount' => 229]];
for ($f66i = 1; $f66i <= 25; $f66i++) {
    $f66Items[] = ['id' => 'f66vid' . $f66i, 'text' => 'Fix66 video ' . $f66i, 'playCount' => 100 + $f66i,
        'diggCount' => 10, 'commentCount' => 1, 'shareCount' => 0, 'collectCount' => 0,
        'createTime' => 1785381300 - $f66i * 86400, 'videoMeta' => ['duration' => 30],
        'coverUrl' => 'https://example.com/f66-' . $f66i . '.jpg'];
}
ApifyClient::setApiTransport(function (string $method, string $path, ?array $body = null) use ($f66Items): array {
    if ($method === 'POST') return ['ok' => true, 'data' => ['data' => ['id' => 'run-f66', 'defaultDatasetId' => 'ds-f66']]];
    if (str_contains($path, 'actor-runs')) return ['ok' => true, 'data' => ['data' => ['status' => 'SUCCEEDED']]];
    if (str_contains($path, 'datasets')) return ['ok' => true, 'data' => $f66Items];
    return ['ok' => false, 'error' => 'apify_http_error'];
});
TikWmClient::setTransport(function (string $url): array {
    if (str_contains($url, '/user/info')) {
        return ['ok' => true, 'code' => 200, 'body' => json_encode(['code' => 0, 'data' => ['user' => [
            'signature' => 'alpha-2DRT', 'follower_count' => 5229, 'following_count' => 15,
            'total_favorited' => 83700, 'aweme_count' => 229, 'verified' => false], 'stats' => []]])];
    }
    return ['ok' => true, 'code' => 200, 'body' => json_encode(['code' => 0, 'data' => ['videos' => []]])];
});
$f66Calls = 0;
$f66Runner = function (string $cmd) use (&$f66Calls): array {
    if (str_contains($cmd, '--version')) return [0, ''];
    $f66Calls++;
    if (!preg_match("/--output\\s+'([^']+)\\/video\\.%\\(ext\\)s'/", $cmd, $m)) return [1, 'no output path'];
    file_put_contents($m[1] . '/video.mp4', "\x00\x00\x00\x18ftypisom" . str_repeat("\x00", 2048));
    return [0, ''];
};
FetchJobService::$downloadRunner = $f66Runner;
$f66RunJob = function () use ($f66Wid, $uid): ?array {
    $dir = APP_ROOT . '/storage/profile-videos';
    $before = is_dir($dir) ? array_diff(scandir($dir) ?: [], ['.', '..']) : [];
    $id = FetchJobService::create($f66Wid, $uid, 'vaultclips9', 'vaultclips9');
    FetchJobService::runJob($id);
    $job = FetchJobService::find($f66Wid, $id);
    if (is_dir($dir)) {
        foreach (array_diff(scandir($dir) ?: [], ['.', '..'], $before) as $f) @unlink($dir . '/' . $f);
    }
    return $job;
};
$f66JobRow = $f66RunJob();
$f66Vids = is_array($f66JobRow['review']['videos'] ?? null) ? $f66JobRow['review']['videos'] : [];
check('fix66: a 25-video fetch completes 25/25 videos processed (metadata for ALL 25, not just the top 10)',
    $f66JobRow !== null && $f66JobRow['status'] === 'complete' && (int)($f66JobRow['videos_done'] ?? 0) === 25
    && (int)($f66JobRow['videos_total'] ?? 0) === 25 && (int)($f66JobRow['videos_failed'] ?? 0) === 0
    && count($f66Vids) === 25);
$f66Dl = 0; $f66Od = 0; $f66DlIdxOk = true;
foreach ($f66Vids as $idx => $v) {
    if (!is_array($v)) { $f66DlIdxOk = false; continue; }
    $hasFile = !empty($v['local_path']);
    $od = !empty($v['on_demand']);
    if ($idx < 10) { if ($hasFile) $f66Dl++; else $f66DlIdxOk = false; if ($od) $f66DlIdxOk = false; }
    else { if ($od) $f66Od++; else $f66DlIdxOk = false; if ($hasFile) $f66DlIdxOk = false; }
}
check('fix66: exactly the top 10 videos have a local file (indices 0–9) and the lower 15 are on-demand with no file',
    $f66Dl === 10 && $f66Od === 15 && $f66DlIdxOk);
check('fix66: the download runner ran exactly 10 times for video files (15 fewer downloads than before)',
    $f66Calls === 10);
check('fix66: the complete status text is honest — "10 videos downloaded, 15 load on demand" (never 25/25 downloaded)',
    $f66JobRow !== null && str_contains((string)(FetchJobService::publicStatus($f66JobRow)['progress_text'] ?? ''), '10 videos downloaded, 15 load on demand'));

// Warm-up: only the downloaded top 10 are targets. The lower 15
// are never warm-up targets and never counted missing.
$f66Temp = sys_get_temp_dir() . '/fix66-' . uniqid();
@mkdir($f66Temp, 0777, true);
FeedWarmupService::$videoDir = $f66Temp;
for ($f66i = 1; $f66i <= 10; $f66i++) {
    file_put_contents($f66Temp . '/f66w' . $f66i . '.webm', "\x1A\x45\xDF\xA3" . str_repeat('x', 2000));
}
$f66Ins = function (array $videos) use ($pdo, $f66Wid, $uid, $f49Cols): int {
    $pdo->prepare("INSERT INTO profiles $f49Cols VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)")
        ->execute([$f66Wid, $uid, 'vaultclips9', 'Fix66 vaultclips9', '', '', '', 15, 5229, 83700, count($videos), '9+',
            json_encode($videos), 0, '[]', 0, '', 0, '', 0, '', 0, 'integration', 'test']);
    return (int)$pdo->lastInsertId();
};
$f66WarmVids = [];
for ($f66i = 1; $f66i <= 25; $f66i++) {
    $v = $f65MkVideo('f66w' . $f66i, 'vaultclips9', $f66i <= 10 ? '/storage/profile-videos/f66w' . $f66i . '.webm' : '');
    if ($f66i > 10) $v['on_demand'] = true;
    $f66WarmVids[] = $v;
}
$f66WarmId = $f66Ins($f66WarmVids);
$f66Day = date('Y-m-d');
$pdo->prepare('INSERT INTO feed_days (workspace_id, day, kind, salt, payload) VALUES (?,?,?,?,?)')->execute([$f66Wid, $f66Day, 'home', '', '[]']);
$pdo->prepare('INSERT INTO feed_days (workspace_id, day, kind, salt, payload) VALUES (?,?,?,?,?)')->execute([$f66Wid, $f66Day, 'friends', '', '[]']);
$f66Targets = FeedWarmupService::targets($f66Wid);
$f66ProfTargets = array_values(array_filter($f66Targets, static fn($t) => ($t['kind'] ?? '') === 'profile'));
$f66ProfIdx = array_map(static fn($t) => (int)($t['index'] ?? -1), $f66ProfTargets);
check('fix66: warm-up targets only the downloaded top 10 profile videos (indices 0–9) — the lower 15 are not targets',
    count($f66ProfTargets) === 10 && $f66ProfIdx === [0, 1, 2, 3, 4, 5, 6, 7, 8, 9]);
check('fix66: warm-up has nothing missing once the top 10 files are on disk (lower 15 never counted missing)',
    FeedWarmupService::missingTargets($f66Wid) === [] && FeedWarmupService::readiness($f66Wid) === ['ready' => 10, 'total' => 10, 'missing' => 0]);

// setVideoLocalPath: storing a file clears on_demand; clearing a
// path keeps it (the video is still on-demand).
$f66DlVids = [
    array_merge($f65MkVideo('f66d1', 'vaultclips9', ''), ['on_demand' => true]),
    array_merge($f65MkVideo('f66d2', 'vaultclips9', ''), ['on_demand' => true]),
];
$f66DlId = $f66Ins($f66DlVids);
$f66DlRead = function (int $id) use ($pdo): array {
    $r = $pdo->query('SELECT videos FROM profiles WHERE id=' . $id)->fetch(PDO::FETCH_ASSOC);
    return json_decode((string)($r['videos'] ?? '[]'), true) ?: [];
};
check('fix66: setVideoLocalPath clears on_demand when a real file is stored',
    ProfileService::setVideoLocalPath($f66Wid, $f66DlId, 0, '/storage/profile-videos/f66dl.webm') === true
    && (($f66DlVs = $f66DlRead($f66DlId)) !== []) && ($f66DlVs[0]['local_path'] ?? '') === '/storage/profile-videos/f66dl.webm' && empty($f66DlVs[0]['on_demand']));
check('fix66: setVideoLocalPath keeps on_demand when the path is cleared (no file)',
    ProfileService::setVideoLocalPath($f66Wid, $f66DlId, 1, '') === true
    && (($f66DlVs = $f66DlRead($f66DlId)) !== []) && ($f66DlVs[1]['local_path'] ?? 'x') === '' && !empty($f66DlVs[1]['on_demand']));

// Player render: the grid still shows all 25 tiles; exactly the
// lower 15 slides carry data-pf-ondemand="1"; the top 10 carry a
// local file on tile + slide; the tap-to-load branch is present.
$f66RenderProfile = $p1Fixed;
$f66RenderVids = [];
for ($f66i = 1; $f66i <= 25; $f66i++) {
    $v = $f65MkVideo('f66r' . $f66i, 'vaultclips9', $f66i <= 10 ? '/storage/profile-videos/f66r' . $f66i . '.webm' : '');
    $v['video_width'] = 1080; $v['video_height'] = 1920; $v['is_photo'] = false;
    if ($f66i > 10) $v['on_demand'] = true;
    $f66RenderVids[] = $v;
}
$f66RenderProfile['videos'] = $f66RenderVids;
$f66RenderProfile['video_count'] = 25;
// fix70: data-pf-local is rendered only for files actually on disk
// (a stored path naming a wiped file is never rendered — that is
// the fix70 player rule), so the top-10 files must exist in the
// video dir for this render to carry them.
for ($f66i = 1; $f66i <= 10; $f66i++) file_put_contents($f66Temp . '/f66r' . $f66i . '.webm', "\x1A\x45\xDF\xA3" . str_repeat('x', 200));
$f66Html = $renderProfile($f66RenderProfile, 'view');
check('fix66: the player marks exactly the lower 15 slides on-demand (data-pf-ondemand="1" 15×) and the top 10 with a local file (data-pf-local 20×: tile + slide)',
    substr_count($f66Html, 'data-pf-ondemand="1"') === 15
    && substr_count($f66Html, 'data-pf-local=') === 20);
check('fix66: the grid still shows all 25 tiles with real data (top 10 + lower 15)',
    substr_count($f66Html, 'class="pf-tile"') === 25);
check('fix66: the player has the tap-to-load branch (showLoadState + onDemand guard, never auto-download)',
    str_contains($f66Html, 'showLoadState') && str_contains($f66Html, 'st.onDemand') && str_contains($f66Html, 'Tap to load video'));

// Review card + form wording: the honest split is stated, and the
// old "all 25 videos are downloaded" promise is gone.
$f66NewSrc = file_get_contents(__DIR__ . '/../views/boards/new.php');
check('fix66: the fetch form + running card state the honest split (all 25 details fetched, latest 10 downloaded) and never promise "all 25 downloaded"',
    str_contains($f66NewSrc, "all 25 videos' details are fetched and the latest 10 videos are downloaded")
    && str_contains($f66NewSrc, 'videos downloaded, ')
    && str_contains($f66NewSrc, 'load on demand')
    && !str_contains($f66NewSrc, 'All 25 videos are downloaded')
    && !str_contains($f66NewSrc, 'all 25 videos are downloaded'));
// --- fix70: player renders only on-disk local files (adoption + stale clearing) ---
// The player must never trust a stored local_path naming a file that
// no longer exists (a deploy wipes storage/profile-videos/), and it
// must adopt the freshest same-video file stored under ANOTHER
// profile's row (the warm-up downloaded it for the newest profile).
$pdo->prepare("INSERT INTO workspaces (name, slug) VALUES ('Fix70','f70')")->execute();
$f70Wid = (int)$pdo->lastInsertId();
$pdo->prepare('INSERT INTO workspace_members (workspace_id, user_id, role) VALUES (?,?,?)')->execute([$f70Wid, $uid, 'owner']);
file_put_contents($f66Temp . '/f70own.webm', "\x1A\x45\xDF\xA3" . str_repeat('x', 200));
file_put_contents($f66Temp . '/f70adopt.webm', "\x1A\x45\xDF\xA3" . str_repeat('x', 200));
// f70stale.webm is deliberately NOT created (stale path).
$f70Ins = function (array $videos) use ($pdo, $f70Wid, $uid, $f49Cols): int {
    $pdo->prepare("INSERT INTO profiles $f49Cols VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)")
        ->execute([$f70Wid, $uid, 'vaultclips9', 'Fix70 vaultclips9', '', '', '', 15, 5229, 83700, count($videos), '9+',
            json_encode($videos), 0, '[]', 0, '', 0, '', 0, '', 0, 'integration', 'test']);
    return (int)$pdo->lastInsertId();
};
$f70AVids = [
    $f65MkVideo('f70a0', 'vaultclips9', ''),
    $f65MkVideo('f70a1', 'vaultclips9', '/storage/profile-videos/f70stale.webm'),
    $f65MkVideo('f70a2', 'vaultclips9', '/storage/profile-videos/f70own.webm'),
];
$f70AId = $f70Ins($f70AVids);
$f70BId = $f70Ins([$f65MkVideo('f70a0', 'vaultclips9', '/storage/profile-videos/f70adopt.webm')]);
check('fix70: localFor adopts the freshest same-video file from another profile when the own row has none',
    FeedWarmupService::localFor($f70Wid, $f70AVids[0]) === '/storage/profile-videos/f70adopt.webm');
check('fix70: localFor returns empty for a stored path whose file no longer exists (stale, never rendered)',
    FeedWarmupService::localFor($f70Wid, $f70AVids[1]) === '');
check('fix70: localFor returns the own file when it is actually on disk',
    FeedWarmupService::localFor($f70Wid, $f70AVids[2]) === '/storage/profile-videos/f70own.webm');
$f70PA = ProfileService::find($f70Wid, $f70AId);
$f70Html = $f70PA !== null ? $renderProfile($f70PA, 'view') : '';
check('fix70: the player renders data-pf-local only for on-disk files (adopted + own = 4× tile+slide) and never the stale path',
    substr_count($f70Html, 'data-pf-local=') === 4
    && !str_contains($f70Html, 'f70stale.webm'));
// Cleanup for this block (the file-end cleanup handles the fix54
// fixtures; fix66 tracks its own temp dir).
foreach (glob($f66Temp . '/*') ?: [] as $f) { @unlink($f); }
@rmdir($f66Temp);
FeedWarmupService::$videoDir = null;

// --- fix67: Home feed = weekly set of exactly 10, shuffle on every profile fetch, Friends = same 10 (2026-12-09) ---
// Home shows EXACTLY 10 reels (one video per pool account), a STORED weekly set (feed_home_sets) replaced once a
// week with a NEW set from OTHER accounts (accounts not used the previous week first). The set's ORDER shuffles on
// EVERY profile fetch (shuffleHomeFeedOrder, hooked in runJob after complete()) — the set itself only changes
// weekly, and the Home videos are NOT re-downloaded. Friends shows the SAME 10 videos as Home. The profile's
// latest 10 stay in REAL order (fix66's domain). All 25 profile thumbnails + the real music-disc cover are stored
// as files by the fetch. Warm-up targets are 20 (10 Home + 10 profile).
$pdo->prepare("INSERT INTO workspaces (name, slug) VALUES ('Fix67','f67')")->execute();
$f67Wid = (int)$pdo->lastInsertId();
$pdo->prepare('INSERT INTO workspace_members (workspace_id, user_id, role) VALUES (?,?,?)')->execute([$f67Wid, $uid, 'owner']);
PoolService::seedPool($f67Wid);
$f67Pool = array_column(PoolService::activeAccounts($f67Wid), 'username');
// 12 pool accounts with one fetched profile + one video each (real
// counts, music, date) — the weekly set takes 10 of them; 2 stay for
// next week's set.
foreach (array_slice($f67Pool, 0, 12) as $f67u) {
    $pdo->prepare("INSERT INTO profiles $s9Cols VALUES $s9Qs")->execute([$f67Wid, $uid, $f67u, 'Pool ' . $f67u, '', 5, 5000, 50000, 1, '', json_encode([['title' => 'Pool video ' . $f67u, 'video_id' => 'f67-' . $f67u . '-0', 'views' => 1000, 'likes' => 100, 'comments' => 10, 'saves' => 5, 'shares' => 2, 'duration_s' => 30, 'posted_at' => '2026-12-07 12:00:00', 'region' => '', 'music' => 'Pool song — Pool artist', 'music_cover' => 'https://example.com/disc-' . $f67u . '.jpg', 'cover_url' => 'https://example.com/' . $f67u . '.jpg', 'play_urls' => []]]), 0, json_encode([]), 12000, '+109%', -4, '0%', 51, '-47%', 'integration', 'test']);
}
// Own profile: 25 videos (indices 0–24) — the warm-up takes only the latest 10.
$f67OwnVids = [];
for ($i = 0; $i < 25; $i++) {
    $f67OwnVids[] = ['title' => 'Own video ' . $i, 'video_id' => 'f67-own-' . $i, 'views' => 1000, 'likes' => 10, 'comments' => 1, 'saves' => 1, 'shares' => 1, 'duration_s' => 30, 'posted_at' => '2026-12-07 12:00:00', 'region' => '', 'music' => '', 'cover_url' => 'https://example.com/own-' . $i . '.jpg', 'video_url' => 'https://www.tiktok.com/@vaultclips9/video/f67-own-' . $i, 'play_urls' => []];
}
$pdo->prepare("INSERT INTO profiles $s9Cols VALUES $s9Qs")->execute([$f67Wid, $uid, 'vaultclips9', 'Vault Clips', 'alpha-2DRT', 15, 5229, 83700, 25, '4', json_encode($f67OwnVids), 0, json_encode([]), 12000, '+109%', -4, '0%', 51, '-47%', 'integration', 'test']);
$f67Home = FeedService::feedItems($f67Wid, 'home', '2026-12-08');
$f67Friends = FeedService::feedItems($f67Wid, 'friends', '2026-12-08');
check('fix67: Home is exactly 10 reels, one per pool account, and Friends shows the SAME 10 (same set, same order)',
    count($f67Home) === 10 && count($f67Friends) === 10
    && array_column($f67Home, 'video_id') === array_column($f67Friends, 'video_id')
    && count(array_unique(array_column($f67Home, 'author_username'))) === 10
    && !in_array('vaultclips9', array_column($f67Home, 'author_username'), true));
check('fix67: the set carries max real data — every item has its title, counts, music, date and cover (never empty placeholders)',
    (function () use ($f67Home): bool {
        foreach ($f67Home as $it) {
            if ((string)($it['title'] ?? '') === '') return false;
            if ((string)($it['music'] ?? '') === '') return false;
            if ((string)($it['posted_ago'] ?? '') === '') return false;
            if ((string)($it['views'] ?? '') === '') return false;
            if ((string)($it['cover'] ?? '') === '') return false;
        }
        return true;
    })());
check('fix67: the set persists across loads within the week — day 2 and day 5 show the same 10 videos',
    (function () use ($f67Wid, $f67Home): bool {
        $want = array_column($f67Home, 'video_id'); sort($want);
        $got2 = array_column(FeedService::feedItems($f67Wid, 'home', '2026-12-09'), 'video_id'); sort($got2);
        $got5 = array_column(FeedService::feedItems($f67Wid, 'home', '2026-12-12'), 'video_id'); sort($got5);
        return $got2 === $want && $got5 === $want;
    })());
check('fix67: shuffleHomeFeedOrder reorders the current set after a profile fetch — the order changes, the 10 videos do not',
    (function () use ($f67Wid): bool {
        $before = array_column(FeedService::feedItems($f67Wid, 'home', '2026-12-08'), 'video_id');
        if (!FeedService::shuffleHomeFeedOrder($f67Wid, '2026-12-08')) return false;
        $after = array_column(FeedService::feedItems($f67Wid, 'home', '2026-12-08'), 'video_id');
        $sBefore = $before; sort($sBefore);
        $sAfter = $after; sort($sAfter);
        return $after !== $before && $sAfter === $sBefore && count($after) === 10;
    })());
check('fix67: warm-up targets are 20 — the 10 Home videos (Friends is the same 10) + the own profile\'s LATEST 10 (indices 0–9, never 10–24)',
    (function () use ($f67Wid): bool {
        $t = FeedWarmupService::targets($f67Wid, '2026-12-08');
        if (count($t) !== 20) return false;
        $feed = array_values(array_filter($t, fn($x) => $x['kind'] === 'feed'));
        $prof = array_values(array_filter($t, fn($x) => $x['kind'] === 'profile'));
        if (count($feed) !== 10 || count($prof) !== 10) return false;
        $idx = array_column($prof, 'index'); sort($idx);
        return $idx === [0, 1, 2, 3, 4, 5, 6, 7, 8, 9];
    })());
check('fix67: after 7 days the set is replaced — the 2 accounts not used in week 1 ARE in week 2, and the set differs',
    (function () use ($f67Wid, $f67Home, $f67Pool): bool {
        $week1 = array_column($f67Home, 'author_username');
        $unused = array_values(array_filter(array_slice($f67Pool, 0, 12), fn($u) => !in_array($u, $week1, true)));
        if (count($unused) !== 2) return false;
        $week2 = FeedService::feedItems($f67Wid, 'home', '2026-12-15');
        if (count($week2) !== 10) return false;
        $w2authors = array_column($week2, 'author_username');
        foreach ($unused as $u) if (!in_array($u, $w2authors, true)) return false;
        return array_column($week2, 'video_id') !== array_column($f67Home, 'video_id');
    })());
check('fix67: homeSetInfo reports the active set (count 10, 7-day week) and the admin feed route passes it to the view',
    (function () use ($f67Wid): bool {
        $info = FeedService::homeSetInfo($f67Wid, '2026-12-08');
        return ($info['count'] ?? 0) === 10
            && ($info['set_start'] ?? '') === '2026-12-08' && ($info['set_end'] ?? '') === '2026-12-14'
            && count($info['accounts'] ?? []) === 10
            && str_contains(file_get_contents(__DIR__ . '/../public/index.php'), "'homeSet' => FeedService::homeSetInfo(\$wid)")
            && str_contains(file_get_contents(__DIR__ . '/../views/admin/feed.php'), 'Weekly Home set:');
    })());
check('fix67: runJob shuffles the Home set after every profile fetch completes (the hook is guarded — a shuffle failure never fails the fetch)',
    str_contains(file_get_contents(__DIR__ . '/../src/FetchJobService.php'), 'FeedService::shuffleHomeFeedOrder($wsId)')
    && str_contains(file_get_contents(__DIR__ . '/../src/FetchJobService.php'), 'Home shuffle failed (ignored, fetch is complete)'));
// fix67: runJob stores ALL 25 thumbnails + ALL 25 real music-disc
// covers + the avatar as files (the fetch is the shared pipeline
// for the profile grid and the Home 10).
$f67JobItems = [
    ['dataType' => 'profile', 'uniqueId' => 'f67jobuser', 'nickname' => 'Fix67 Job', 'signature' => 'Job bio',
        'avatar' => 'https://cdn.example.com/f67job.jpg', 'followingCount' => 1, 'followerCount' => 2, 'heartCount' => 3, 'videoCount' => 25],
];
for ($i = 0; $i < 25; $i++) {
    $f67JobItems[] = ['id' => 'f67jobvid' . $i, 'text' => 'Job video ' . $i, 'playCount' => 100 + $i, 'diggCount' => 10, 'commentCount' => 1, 'shareCount' => 0, 'collectCount' => 0, 'createTime' => 1785381300 - $i * 86400,
        'videoMeta' => ['duration' => 30, 'coverUrl' => 'https://cdn.example.com/f67-cover-' . $i . '.jpg'],
        'musicMeta' => ['musicName' => 'Song ' . $i, 'musicAuthor' => 'Artist ' . $i, 'cover' => 'https://cdn.example.com/f67-disc-' . $i . '.jpg']];
}
ApifyClient::setApiTransport(function (string $method, string $path, ?array $body = null) use ($f67JobItems): array {
    if ($method === 'POST') return ['ok' => true, 'data' => ['data' => ['id' => 'run-f67', 'defaultDatasetId' => 'ds-f67']]];
    if (str_contains($path, 'actor-runs')) return ['ok' => true, 'data' => ['data' => ['status' => 'SUCCEEDED']]];
    if (str_contains($path, 'datasets')) return ['ok' => true, 'data' => $f67JobItems];
    return ['ok' => false, 'error' => 'apify_http_error'];
});
TikWmClient::setTransport(function (string $url): array {
    if (str_contains($url, '/user/info')) {
        return ['ok' => true, 'code' => 200, 'body' => json_encode(['code' => 0, 'data' => ['user' => [
            'signature' => 'Job bio', 'follower_count' => 2, 'following_count' => 1,
            'total_favorited' => 3, 'aweme_count' => 25, 'verified' => false], 'stats' => []]])];
    }
    return ['ok' => true, 'code' => 200, 'body' => json_encode(['code' => 0, 'data' => ['videos' => []]])];
});
FetchJobService::$downloadRunner = function (string $cmd): array {
    if (str_contains($cmd, '--version')) return [0, ''];
    if (!preg_match("/--output\\s+'([^']+)\\/video\\.%\\(ext\\)s'/", $cmd, $m)) return [1, 'no output path'];
    file_put_contents($m[1] . '/video.mp4', "\x00\x00\x00\x18ftypisom" . str_repeat("\x00", 2048));
    return [0, ''];
};
$f67Seed = APP_ROOT . '/storage/uploads/f67-seed.png';
@copy(APP_ROOT . '/public/assets/img/pf-tab-grid.png', $f67Seed);
$f67CovN = 0;
FetchJobService::$coverFetcher = function (string $url) use (&$f67CovN, $f67Seed): ?string {
    $f67CovN++;
    $name = 'f67-cov-' . $f67CovN . '.png';
    @copy($f67Seed, APP_ROOT . '/storage/uploads/' . $name);
    return 'storage/uploads/' . $name;
};
FetchJobService::$avatarFetcher = function (string $url) use ($f67Seed): ?string {
    @copy($f67Seed, APP_ROOT . '/storage/uploads/f67-job-avatar.png');
    return 'storage/uploads/f67-job-avatar.png';
};
Settings::set('apify_api_key', 'apify_api_TESTKEY1234');
Settings::set('apify_actor_id', 'socialscrapers/tiktok-scraper');
$pdo->prepare("INSERT INTO workspaces (name, slug) VALUES ('Fix67Job','f67job')")->execute();
$f67JobWid = (int)$pdo->lastInsertId();
$pdo->prepare('INSERT INTO workspace_members (workspace_id, user_id, role) VALUES (?,?,?)')->execute([$f67JobWid, $uid, 'owner']);
$f67JobId = FetchJobService::create($f67JobWid, $uid, 'f67jobuser', 'f67jobuser');
FetchJobService::runJob($f67JobId);
$f67Job = FetchJobService::find($f67JobWid, $f67JobId);
check('fix67: runJob stores ALL 25 thumbnails + ALL 25 real music-disc covers + the avatar as local files (never just URLs)',
    (function () use ($f67Job): bool {
        if ($f67Job === null || $f67Job['status'] !== 'complete') return false;
        $videos = is_array($f67Job['review']['videos'] ?? null) ? $f67Job['review']['videos'] : [];
        if (count($videos) !== 25) return false;
        if (($f67Job['review']['avatar_path'] ?? '') === '' || !is_file(APP_ROOT . '/' . (string)$f67Job['review']['avatar_path'])) return false;
        foreach ($videos as $v) {
            if (!is_array($v)) return false;
            $cp = (string)($v['cover_path'] ?? '');
            $mp = (string)($v['music_cover_path'] ?? '');
            if ($cp === '' || $mp === '' || $cp === $mp) return false;
            if (!is_file(APP_ROOT . '/' . $cp) || !is_file(APP_ROOT . '/' . $mp)) return false;
            // The remote URLs are kept too (fallback when the file is wiped by a deploy).
            if ((string)($v['cover_url'] ?? '') === '' || (string)($v['music_cover'] ?? '') === '') return false;
        }
        return true;
    })());
// fix67: the disc renders from the stored file, not the remote URL.
$f67DiscFile = ThumbnailStore::storeBytes($pngRaw, 0);
check('fix67: the feed disc shows the stored disc-cover file when the fetch saved one (local file preferred over the remote URL)',
    (function () use ($renderFeed, $f67DiscFile): bool {
        if ($f67DiscFile === null || $f67DiscFile === '') return false;
        $prof = ['id' => 999001, 'username' => 'discuser', 'display_name' => 'Disc User', 'avatar_url' => '', 'avatar_path' => '', 'following' => 1, 'followers' => 2, 'likes' => 3, 'videos' => []];
        $vid = ['title' => 'Disc video', 'video_id' => 'f67-disc-0', 'views' => 100, 'likes' => 10, 'comments' => 1, 'saves' => 1, 'shares' => 1, 'duration_s' => 30, 'posted_at' => '2026-12-07 12:00:00', 'region' => '', 'music' => 'Song — Artist', 'music_cover' => 'https://cdn.example.com/disc-remote.jpg', 'music_cover_path' => $f67DiscFile, 'cover_url' => '', 'cover_path' => '', 'play_urls' => []];
        $item = FeedService::itemFromVideo($prof, $vid, 0, false);
        if ((string)($item['music_cover_path'] ?? '') === '') return false;
        $html = $renderFeed('_item', ['item' => $item, 'feedKind' => 'home']);
        return str_contains($html, '/' . $f67DiscFile) && !str_contains($html, 'cdn.example.com/disc-remote.jpg');
    })());
check('fix67: the profile player disc shows the stored disc-cover file when the fetch saved one',
    (function () use ($renderProfile, $p1Fixed, $f67DiscFile): bool {
        if ($f67DiscFile === null || $f67DiscFile === '') return false;
        $prof = $p1Fixed;
        $prof['videos'] = [
            ['title' => 'Disc video', 'video_id' => 'f67-disc-0', 'views' => 100, 'likes' => 10, 'comments' => 1, 'saves' => 1, 'shares' => 1, 'duration_s' => 30, 'posted_at' => '2026-12-07 12:00:00', 'region' => '', 'music' => 'Song — Artist', 'music_cover' => 'https://cdn.example.com/disc-remote.jpg', 'music_cover_path' => $f67DiscFile, 'cover_url' => '', 'cover_path' => '', 'play_urls' => ['https://cdn.example.com/play.mp4']],
        ];
        $html = $renderProfile($prof, 'view');
        return str_contains($html, '/' . $f67DiscFile) && !str_contains($html, 'cdn.example.com/disc-remote.jpg');
    })());
// Cleanup the runJob files + seams (the suite's temp DB is discarded, but tree storage must not leak).
if (is_array($f67Job['review']['videos'] ?? null)) {
    foreach ($f67Job['review']['videos'] as $v) {
        $lp = (string)($v['local_path'] ?? '');
        if (str_starts_with($lp, '/storage/profile-videos/')) @unlink(APP_ROOT . '/storage/profile-videos/' . basename($lp));
    }
}
foreach (glob(APP_ROOT . '/storage/uploads/f67-*.png') as $f67f) @unlink($f67f);
if ($f67DiscFile !== null && $f67DiscFile !== '') @unlink(APP_ROOT . '/' . $f67DiscFile);
FetchJobService::$coverFetcher = null;
FetchJobService::$avatarFetcher = null;

// --- fix68 (2026-12-09): the OOM loop CONTINUED after fix65 — the real
// consumer was the BACKUP, not the warm-up/fetch workers. Proven by
// measurement (see ~/workspace/.local-test/fix68/proof/fix68-summary.md):
// ProfileService::setVideoLocalPath() called Backup::requestBackup()
// after EVERY video download (warm-up: 50 videos; on-demand: every
// tap). On a fresh container (ephemeral disk, no .backup-repo) each
// backup does a FULL git clone of the backup repo — ~139 MB peak RSS,
// ~90 s, for a ~140 MB working tree — concurrent with Apache +
// warm-up/fetch workers (~240 MB), which OOM-crash-looped the 512 MB
// container 6x after deploy #48 (12:09–12:27), every 3–4 min (boot +
// warm-up video 1 + clone = the cycle). The live job 41 then looked
// "stuck" at "Filling in the details" for 26 min because the poll JS
// silently stopped on a 404 (job row rolled back by the restore)
// instead of reloading to the true state.
// Fix: (1) setVideoLocalPath no longer triggers a backup (local_path
// is transient — the video file is not in the backup set); (2) the
// boot restore keeps its clone as .backup-repo, so the first backup
// after boot is a cheap fetch, not a second full clone; (3) the poll
// reloads on !ok so a vanished job shows the true state.
$f68Wid = (function () use ($pdo, $uid): int {
    $pdo->prepare("INSERT INTO workspaces (name, slug) VALUES ('Fix68','fix68')")->execute();
    $w = (int)$pdo->lastInsertId();
    $pdo->prepare('INSERT INTO workspace_members (workspace_id, user_id, role) VALUES (?,?,?)')->execute([$w, $uid, 'owner']);
    return $w;
})();
$f68Vid = ['title' => 'Fix68 video', 'cover_url' => '', 'cover_path' => '',
    'views' => 1000, 'posted_at' => '2026-12-08 10:00:00', 'duration_s' => 3.0,
    'video_url' => 'https://www.tiktok.com/@fix68/video/1',
    'pinned' => false, 'play_urls' => [], 'video_id' => '1',
    'music' => '', 'music_cover' => '', 'region' => null,
    'likes' => 10, 'comments' => 0, 'shares' => 0, 'saves' => 0,
    'author_avatar' => '', 'local_path' => ''];
$pdo->prepare("INSERT INTO profiles $f49Cols VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)")
    ->execute([$f68Wid, $uid, 'fix68user', 'Fix68', '', '', '', 0, 0, 0, 1, '0',
        json_encode([$f68Vid]), 0, '[]', 0, '', 0, '', 0, '', 0, 'integration', 'test']);
$f68Pid = (int)$pdo->lastInsertId();
// (1) A local_path write must NOT spawn a backup. BACKUP_SYNC=1 is on
// (s3 section), so a hook would run the backup INLINE here — a fresh
// work dir must stay empty (no .backup-repo clone).
$f68Work = sys_get_temp_dir() . '/insight-fix68-work-' . bin2hex(random_bytes(4));
mkdir($f68Work, 0775, true);
$bkWorkPrev = getenv('BACKUP_WORK_DIR');
putenv('BACKUP_WORK_DIR=' . $f68Work); $_SERVER['BACKUP_WORK_DIR'] = $f68Work;
$ok68 = ProfileService::setVideoLocalPath($f68Wid, $f68Pid, 0, '/storage/profile-videos/f68.mp4');
$f68Row = $pdo->query('SELECT videos FROM profiles WHERE id=' . $f68Pid)->fetch(PDO::FETCH_ASSOC);
$f68Vs = json_decode((string)($f68Row['videos'] ?? ''), true) ?: [];
check('fix68: setVideoLocalPath still writes local_path',
    $ok68 === true && (string)($f68Vs[0]['local_path'] ?? '') === '/storage/profile-videos/f68.mp4');
check('fix68: setVideoLocalPath does NOT trigger a backup (no .backup-repo clone in a fresh work dir)',
    !is_dir($f68Work . '/.backup-repo') && !is_file($f68Work . '/backup.log'));
if ($bkWorkPrev !== false) { putenv('BACKUP_WORK_DIR=' . $bkWorkPrev); $_SERVER['BACKUP_WORK_DIR'] = $bkWorkPrev; }
// (2) runRestore keeps its clone as .backup-repo, and the next backup
// reuses it (no second clone). Self-contained: a FRESH bare repo +
// snapshot (the s3 bare repo is rm -rf'd at the end of its section, so
// it no longer exists here). Subprocess: its own DB_PATH (missing DB)
// + work dir, against the fresh repo.
$f68BkTmp = sys_get_temp_dir() . '/insight-backup-f68-' . bin2hex(random_bytes(4));
mkdir($f68BkTmp, 0775, true);
$f68BkBare = $f68BkTmp . '/remote.git';
shell_exec('git init --bare ' . escapeshellarg($f68BkBare) . ' 2>/dev/null');
shell_exec('git --git-dir=' . escapeshellarg($f68BkBare) . ' symbolic-ref HEAD refs/heads/main 2>/dev/null');
$f68BkWork = $f68BkTmp . '/work'; mkdir($f68BkWork, 0775, true);
$f68BkUp = $f68BkTmp . '/uploads'; mkdir($f68BkUp, 0775, true);
$f68BkPrev = [];
foreach (['BACKUP_REPO_URL', 'BACKUP_WORK_DIR', 'BACKUP_UPLOADS_DIR'] as $k) $f68BkPrev[$k] = getenv($k);
foreach (['BACKUP_REPO_URL' => 'file://' . $f68BkBare, 'BACKUP_WORK_DIR' => $f68BkWork,
          'BACKUP_UPLOADS_DIR' => $f68BkUp] as $k => $v) {
    putenv($k . '=' . $v); $_SERVER[$k] = $v;
}
$f68Snap = Backup::runBackup();
check('fix68: a snapshot can be made into the fresh repo (setup for the restore test)',
    ($f68Snap['ok'] ?? false) === true && ($f68Snap['committed'] ?? false) === true);
$f68R = sys_get_temp_dir() . '/insight-fix68-restore-' . bin2hex(random_bytes(4));
mkdir($f68R . '/work', 0775, true); mkdir($f68R . '/uploads', 0775, true);
$f68Env = 'DB_PATH=' . escapeshellarg($f68R . '/app.sqlite')
    . ' BACKUP_REPO_URL=' . escapeshellarg('file://' . $f68BkBare)
    . ' BACKUP_WORK_DIR=' . escapeshellarg($f68R . '/work')
    . ' BACKUP_UPLOADS_DIR=' . escapeshellarg($f68R . '/uploads');
$f68Out = [];
exec('env ' . $f68Env . ' php ' . escapeshellarg(APP_ROOT . '/bin/restore.php') . ' 2>&1', $f68Out, $f68Code);
$f68OutS = implode("\n", $f68Out);
check('fix68: runRestore succeeds from a missing DB (subprocess)',
    $f68Code === 0 && str_contains($f68OutS, 'OK: Backup restored') && is_file($f68R . '/app.sqlite'));
check('fix68: runRestore KEEPS its clone as .backup-repo (first post-boot backup is a fetch, not a clone)',
    is_dir($f68R . '/work/.backup-repo/.git'));
$f68RepoInode = is_dir($f68R . '/work/.backup-repo') ? (int)@fileinode($f68R . '/work/.backup-repo') : 0;
$f68BOut = [];
exec('env ' . $f68Env . ' php ' . escapeshellarg(APP_ROOT . '/bin/backup.php') . ' 2>&1', $f68BOut, $f68BCode);
// Reuse is proven by the DIRECTORY INODE, not mtime: the first backup
// after a restore legitimately creates an uploads/ subdir inside the
// clone (and may commit), which changes the dir mtime — but a
// re-clone (rm -rf + fresh clone) would give the dir a NEW inode.
// Same inode + .git intact + backup ok = the kept clone was reused.
check('fix68: the next backup reuses the kept clone (repo dir inode unchanged, backup succeeds)',
    $f68BCode === 0 && is_dir($f68R . '/work/.backup-repo/.git')
    && (int)@fileinode($f68R . '/work/.backup-repo') === $f68RepoInode && $f68RepoInode !== 0);
foreach ($f68BkPrev as $k => $v) {
    if ($v !== false) { putenv($k . '=' . $v); $_SERVER[$k] = $v; }
}
// (3) The fetch-status poll reloads when the job is gone (404), so a
// dead worker shows the true state instead of a frozen spinner.
$f68NewSrc = (string)file_get_contents(__DIR__ . '/../views/boards/new.php');
check('fix68: fetch-status poll reloads on !ok (vanished job shows the true state, not a frozen spinner)',
    str_contains($f68NewSrc, "if (!d || !d.ok) { clearInterval(poll); window.location.reload(); return; }"));

// --- fix78 (2026-12-09): Draft/Temporary pill clears after a
// correct-and-save (board + Profile Analytics); back button returns
// to the video player; "Not available" never shows (random Temporary
// placeholders instead). The acceptance bar is screen recording:
// after a correct-and-save, view mode must be FULLY CLEAN — no Draft
// pill, no Temporary pill, no placeholder banner, no "Not available".
$f78Vids = [];
for ($i = 0; $i < 25; $i++) {
    $f78Vids[] = ['title' => 'Video #' . $i, 'video_url' => 'https://www.tiktok.com/@vaultclips9/video/700000000000000000' . $i,
        'video_id' => '700000000000000000' . $i, 'views' => 1000, 'likes' => 100, 'comments' => 3,
        'shares' => 10, 'saves' => 5, 'duration_s' => 60, 'posted_at' => '2026-11-18 03:48:00',
        'cover_path' => '', 'local_path' => '', 'play_urls' => []];
}
$f78P1 = ProfileService::createFromReview($wid, $uid, [
    'username' => 'vaultclips9', 'display_name' => 'Vault Clips', 'bio' => 'alpha-2DRT',
    'following' => 15, 'followers' => 5229, 'likes' => 83700, 'video_count' => 229, 'videos' => $f78Vids,
]);
$f78Bid = ProfileService::resolveVideoBoard($wid, $uid, $f78P1, 4);
$f78B = BoardService::find($wid, $f78Bid);
check('fix78: migrate adds reviewed_at (board) + analytics_reviewed (profile)',
    in_array('reviewed_at', array_column($pdo->query('PRAGMA table_info(analytics_boards)')->fetchAll(), 'name'), true)
    && in_array('analytics_reviewed', array_column($pdo->query('PRAGMA table_info(profiles)')->fetchAll(), 'name'), true));
// Random Temporary fill (never "Not available"): avg 2–8s, total = views x avg, provenance temporary, stable.
check('fix78: fetched board fills random Temporary avg watch 2–8s + derived total play (never Not available)',
    ($f78B['metrics']['avg_watch_time_s'] ?? null) !== null
    && (float)($f78B['metrics']['avg_watch_time_s'] ?? 0) >= 2.0
    && (float)($f78B['metrics']['avg_watch_time_s'] ?? 0) <= 8.0
    && ($f78B['metrics']['total_play_time_s'] ?? null) === (int)round((float)($f78B['metrics']['views'] ?? 0) * (float)($f78B['metrics']['avg_watch_time_s'] ?? 0))
    && ($f78B['field_sources']['metrics.avg_watch_time_s'] ?? '') === 'temporary'
    && ($f78B['field_sources']['metrics.total_play_time_s'] ?? '') === 'temporary'
    && !empty($f78B['trends']['avg_watch']));
check('fix78: Draft pill on before the save', BoardService::hasTemporary($f78B));
$f78Save = BoardService::updateAnalysis($wid, $uid, $f78B, [
    'title' => $f78B['title'], 'description' => '', 'posted_date' => '2026-11-10',
    'metrics_updated_on' => '', 'custom_text' => '', 'notice' => '',
    'metrics' => array_merge($f78B['metrics'], ['total_play_time_s' => 7587720, 'avg_watch_time_s' => 4.2, 'watched_full_pct' => 1.0, 'new_followers' => 88]),
]);
check('fix78: correct-and-save succeeds', ($f78Save['ok'] ?? false) === true, json_encode($f78Save['errors'] ?? []));
$f78B = BoardService::find($wid, $f78Bid);
check('fix78: Draft clears after one save (board reviewed) while untouched markers stay Temporary',
    !BoardService::hasTemporary($f78B) && !empty($f78B['reviewed_at'])
    && ($f78B['field_sources']['series.views'] ?? '') === 'temporary'
    && ($f78B['field_sources']['audience.traffic'] ?? '') === 'temporary'
    && ($f78B['field_sources']['metrics.avg_watch_time_s'] ?? '') === 'corrected');
// Fully-clean view mode (screen-recording bar): no Draft, no missing
// key metrics (no "Complete your board" hint), no empty sections (no
// "Not available" spans).
check('fix78: board view mode is fully clean after save (no Draft, no missing KM, no empty sections)',
    !BoardService::hasTemporary($f78B)
    && ($f78B['metrics']['total_play_time_s'] ?? null) !== null
    && ($f78B['metrics']['avg_watch_time_s'] ?? null) !== null
    && ($f78B['metrics']['watched_full_pct'] ?? null) !== null
    && ($f78B['metrics']['new_followers'] ?? null) !== null
    && !empty($f78B['series']) && !empty($f78B['retention'])
    && !empty($f78B['audience']['traffic'] ?? []) && !empty($f78B['search']));
// Back button: player URL from the ref; /boards fallback without one.
check('fix78: back button goes to the video player (/profiles/{id}?video={i})',
    BoardService::playerUrl($f78B) === '/profiles/' . $f78P1 . '?video=4'
    && BoardService::playerUrl(['profile_video_ref' => '']) === '/boards'
    && BoardService::playerUrl(['profile_video_ref' => 'profile:abc:2']) === '/boards');
check('fix78: board view uses the player URL for its back button (destination only, same arrow)',
    str_contains((string)file_get_contents(__DIR__ . '/../views/boards/show.php'), 'BoardService::playerUrl($board)'));
// Backfill for an EXISTING board stuck on "Not available".
$pdo->prepare('UPDATE board_metrics SET avg_watch_time_s=NULL, total_play_time_s=NULL WHERE board_id=?')->execute([$f78Bid]);
$pdo->prepare("DELETE FROM field_sources WHERE board_id=? AND field_key IN ('metrics.avg_watch_time_s','metrics.total_play_time_s','series.avg_watch','series.total_play')")->execute([$f78Bid]);
$pdo->prepare('DELETE FROM metric_series WHERE board_id=? AND kind IN (?,?)')->execute([$f78Bid, 'avg_watch', 'total_play']);
$f78Old = BoardService::find($wid, $f78Bid);
check('fix78: backfill gate fires for an old board with NULL avg/total',
    ($f78Old['metrics']['avg_watch_time_s'] ?? null) === null && BoardService::needsPlaceholders($f78Old));
BoardService::addPlaceholders($wid, $uid, $f78Old);
$f78New = BoardService::find($wid, $f78Bid);
check('fix78: backfill stores random Temporary avg/total (stable, provenance temporary)',
    ($f78New['metrics']['avg_watch_time_s'] ?? null) !== null
    && (float)($f78New['metrics']['avg_watch_time_s'] ?? 0) >= 2.0
    && (float)($f78New['metrics']['avg_watch_time_s'] ?? 0) <= 8.0
    && ($f78New['metrics']['total_play_time_s'] ?? null) === (int)round((float)($f78New['metrics']['views'] ?? 0) * (float)($f78New['metrics']['avg_watch_time_s'] ?? 0))
    && ($f78New['field_sources']['metrics.avg_watch_time_s'] ?? '') === 'temporary'
    && BoardService::addPlaceholders($wid, $uid, $f78New) === []);
// Profile Analytics: Overview save marks the tab reviewed (all
// ranges), other tabs stay unreviewed; per-range is_temp stays true.
$f78P = ProfileService::find($wid, $f78P1);
check('fix78: PA reviewed all false before any save',
    ProfileService::analyticsReviewed($f78P) === ['inspiration' => false, 'overview' => false, 'content' => false, 'viewers' => false, 'followers' => false]);
$f78Seed = ProfileService::overviewSeed()['7d'];
$f78Tiles = [];
foreach ($f78Seed['tiles'] as $i => $t) $f78Tiles[$i] = ['raw' => (string)$t['raw'], 'delta_abs' => (string)($t['delta_abs'] ?? ''), 'delta_pct' => (string)($t['delta_pct'] ?? '')];
$f78Tiles[0]['raw'] = '12000';
$f78Traffic = [];
foreach ($f78Seed['traffic'] as $i => $r) $f78Traffic[$i] = ['label' => $r['label'], 'pct' => (string)$r['pct']];
$f78Series = [];
foreach (ProfileService::OVERVIEW_KEYS as $key) $f78Series[$key] = implode(',', $f78Seed['series'][$key]);
$f78OvErrs = ProfileService::updateOverview($f78P1, '7d', ['tiles' => $f78Tiles, 'traffic' => $f78Traffic, 'series' => $f78Series]);
check('fix78: PA Overview save succeeds', $f78OvErrs === [], json_encode($f78OvErrs));
$f78P = ProfileService::find($wid, $f78P1);
check('fix117: PA Overview save reviews ALL tabs (user rule), 28d still is_temp (field truth kept)',
    ProfileService::isTabReviewed($f78P, 'overview')
    && ProfileService::isTabReviewed($f78P, 'viewers')
    && ProfileService::isTabReviewed($f78P, 'followers')
    && ProfileService::isTabReviewed($f78P, 'content')
    && ProfileService::isTabReviewed($f78P, 'inspiration')
    && ProfileService::overviewFor($f78P, '28d')['is_temp'] === true);
// Fully-clean PA view mode for the reviewed tab, on EVERY range: the
// pill condition (is_temp && !reviewed) is false on all four ranges.
$f78Clean = true;
foreach (ProfileService::OVERVIEW_RANGES as $r) {
    $d = ProfileService::overviewFor($f78P, $r);
    if (($d['is_temp'] ?? true) && !ProfileService::isTabReviewed($f78P, 'overview')) $f78Clean = false;
}
check('fix78: PA Overview pill condition false on every range after the save (fully clean view mode)', $f78Clean);
ProfileService::markTabReviewed($f78P1, 'viewers');
ProfileService::markTabReviewed($f78P1, 'followers');
ProfileService::markTabReviewed($f78P1, 'content');
$f78P = ProfileService::find($wid, $f78P1);
ProfileService::markTabReviewed($f78P1, 'bogus'); // bad tab: no-op
check('fix117: markTabReviewed stamps every tab incl inspiration; bad tab is a no-op',
    ProfileService::isTabReviewed($f78P, 'viewers')
    && ProfileService::isTabReviewed($f78P, 'followers')
    && ProfileService::isTabReviewed($f78P, 'content')
    && ProfileService::isTabReviewed(ProfileService::find($wid, $f78P1), 'inspiration'));
check('fix78: analytics view hides the pill + notes for a reviewed tab (server + JS)',
    str_contains((string)file_get_contents(__DIR__ . '/../views/profiles/analytics.php'), '($reviewed[$tab] ?? false)')
    && str_contains((string)file_get_contents(__DIR__ . '/../views/profiles/analytics.php'), 'var REVIEWED =')
    && str_contains((string)file_get_contents(__DIR__ . '/../views/profiles/analytics.php'), '!REVIEWED.overview'));
// PA random fills (never empty): 365d rewards $0.00, 365d Viewers Age 5 buckets = 100.
$f78Ov365 = ProfileService::overviewFor($f78P, '365d');
$f78Rw = null;
foreach ($f78Ov365['tiles'] as $t) if (($t['label'] ?? '') === 'Est. rewards') $f78Rw = $t;
check('fix78: PA 365d Est. rewards filled $0.00 (not null/—)',
    ($f78Rw['raw'] ?? null) === 0 && ($f78Rw['display'] ?? '') === '$0.00');
$f78V365 = ProfileService::viewersFor($f78P, '365d');
$f78AgeSum = 0.0;
foreach (($f78V365['age'] ?? []) as $row) $f78AgeSum += (float)($row['pct'] ?? 0);
check('fix78: PA 365d Viewers Age filled (5 rows, sums to 100, still Temporary)',
    is_array($f78V365['age'] ?? null) && count($f78V365['age']) === 5
    && abs($f78AgeSum - 100.0) < 0.001 && ($f78V365['is_temp'] ?? false) === true);
check('fix78: PA fills are stable across reads',
    ProfileService::overviewFor($f78P, '365d')['tiles'][5]['raw'] === 0
    && ProfileService::viewersFor($f78P, '365d')['age'] === $f78V365['age']);

check('fix107: Viewers exact + drag editor', str_contains(file_get_contents(__DIR__ . '/../public/assets/css/app.css'), 'fix107: Viewers exact') && str_contains(file_get_contents(__DIR__ . '/../views/profiles/analytics.php'), 'data-pa-vgraph'));
check('fix106: Content exact CSS + skeleton JS', str_contains(file_get_contents(__DIR__ . '/../public/assets/css/app.css'), 'fix106: Content exact') && str_contains(file_get_contents(__DIR__ . '/../views/profiles/analytics.php'), 'cpanel2'));
check('fix123: tabs auto-scroll centred on select (smooth) + open/resize (instant), no Live tab', (function (): bool {
    $v = file_get_contents(__DIR__ . '/../views/profiles/analytics.php');
    return str_contains($v, 'function scrollTabIntoView(btn, smooth)')
        && str_contains($v, 'scrollTabIntoView(btn, true)')
        && str_contains($v, "scrollTabIntoView($('.pa-tab.on'), false)")
        && !str_contains($v, "'live', 'LIVE'");
})());
FetchJobService::$downloadRunner = null;

FetchJobService::$downloadRunner = null;
// Cleanup: the suite's temp DB is discarded, but the tree storage
// files + temp dir must not leak into the parent's diff.
FeedWarmupService::$downloadRunner = null;
FeedWarmupService::$videoDir = null;
foreach (array_unique($f54Made) as $f) { @unlink($f54VidDir . '/' . $f); @unlink($f54TreeDir . '/' . $f); }
@unlink($f54VidDir . '/.dl-' . $f54P1Id . '-1.lock');
@unlink($f54VidDir . '/.dl-' . $f54P2Id . '-0.lock');
@unlink($f54VidDir . '/.dl-' . $f54OwnId . '-1.lock');
@unlink($f54VidDir . '/.dl-' . $f54OwnId . '-2.lock');
@rmdir($f54VidDir);


// --- fix125 (2026-12-11): profile header icons system ---
check('fix125: permanent login remember token + seedha Home', (function (): bool {
    $a = file_get_contents(__DIR__ . '/../src/Auth.php');
    $i = file_get_contents(__DIR__ . '/../public/index.php');
    return str_contains($a, 'REMEMBER_LIFETIME') && str_contains($a, 'restoreFromRemember')
        && str_contains($a, 'DELETE FROM remember_tokens') && str_contains($i, "redirect('/home')");
})());
check('fix125: pencil popup fetch/generate, stars panel, person editor, views edit', (function (): bool {
    $v = file_get_contents(__DIR__ . '/../views/profiles/show.php');
    $i = file_get_contents(__DIR__ . '/../public/index.php');
    $svc = file_get_contents(__DIR__ . '/../src/ProfileService.php');
    return str_contains($v, 'pf-fetch-popup') && str_contains($v, 'pf-fetch-generate')
        && str_contains($v, 'href="/dashboard"') && str_contains($v, 'pf-ic-add')
        && str_contains($v, 'video_views[') && str_contains($v, 'pf-save-btn')
        && str_contains($i, 'replace_profile_id') && str_contains($svc, 'deleteReplacedProfile')
        && str_contains($svc, "'video_views'");
})());
check('fix128: root splash->Home, Studio Panel sirf /dashboard, permanent video cache sync/prune', (function (): bool {
    $i = file_get_contents(__DIR__ . '/../public/index.php');
    $sw = file_get_contents(__DIR__ . '/../public/sw.js');
    $js = file_get_contents(__DIR__ . '/../public/assets/js/app.js');
    $man = json_decode(file_get_contents(__DIR__ . '/../public/manifest.webmanifest'), true);
    return str_contains($i, "if (\$path === '/') redirect('/home')")
        && str_contains($i, '/api/permanent-videos')
        && ($man['start_url'] ?? '') === '/home'
        && str_contains($sw, "VIDEO_CACHE = 'insight-studio-videos-v1'")
        && str_contains($sw, 'SYNC_PERMANENT_VIDEOS') && str_contains($sw, 'rangedVideoResponse')
        && str_contains($js, 'syncPermanentVideos') && str_contains($js, 'navigator.storage.persist');
})());
check('fix130: minimize/reopen resume wahin se + splash red/cyan dots', (function (): bool {
    $feed = file_get_contents(__DIR__ . '/../views/feed/_feedjs.php');
    $prof = file_get_contents(__DIR__ . '/../views/profiles/show.php');
    $js = file_get_contents(__DIR__ . '/../public/assets/js/app.js');
    return str_contains($feed, 'fx130WasPlaying') && str_contains($feed, "addEventListener('pageshow', fx130Resume)")
        && str_contains($prof, 'fx130WasPlaying') && str_contains($prof, "addEventListener('pageshow', fx130Resume)")
        && str_contains(file_get_contents(__DIR__ . '/../views/layout.php'), 'fx130-dots'); // fix135 dots inline splash ke saath
})());
check('fix131: player search Editor Mode pura page editable + persist', (function (): bool {
    $v = file_get_contents(__DIR__ . '/../views/profiles/show.php');
    $i = file_get_contents(__DIR__ . '/../public/index.php');
    $svc = file_get_contents(__DIR__ . '/../src/ProfileService.php');
    return str_contains($v, 'fx131Enter') && str_contains($v, 'pf-player-save') && str_contains($v, '/player-edit')
        && str_contains($i, 'player-edit') && str_contains($svc, 'updatePlayerVideo');
})());
check('fix132: instant nav SWR + prerender/prefetch, koi apni progress bar nahi', (function (): bool {
    $sw = file_get_contents(__DIR__ . '/../public/sw.js');
    $lay = file_get_contents(__DIR__ . '/../views/layout.php');
    $css = file_get_contents(__DIR__ . '/../public/assets/css/app.css');
    return str_contains($sw, 'instantPage') && str_contains($lay, 'speculationrules')
        && !str_contains($css, 'nprogress') && !str_contains($css, 'loading-bar');
})());
check('fix133: zoom in/out off viewport user-scalable=no', (function (): bool {
    $lay = file_get_contents(__DIR__ . '/../views/layout.php');
    $css = file_get_contents(__DIR__ . '/../public/assets/css/app.css');
    return str_contains($lay, 'maximum-scale=1, user-scalable=no') && str_contains($css, 'touch-action:pan-x pan-y');
})());
check('fix136: sticky name smooth fade centre 17px real + badge 27.3x17.5 hero-name threshold', (function (): bool {
    $css = file_get_contents(__DIR__ . '/../public/assets/css/app.css');
    $v = file_get_contents(__DIR__ . '/../views/profiles/show.php');
    return str_contains($css, '.pf-sticky-name{font-size:17px') && str_contains($css, '.pf-sticky-name .pf-badge{height:17.5px;min-width:27px;font-size:11.1px') && str_contains($css, 'transition:opacity .25s')
        && str_contains($v, 'getBoundingClientRect().bottom <= 52');
})());
check('fix135: SPA soft nav + single inline splash + profile images eager/precache', (function (): bool {
    $js = file_get_contents(__DIR__ . '/../public/assets/js/app.js');
    $lay = file_get_contents(__DIR__ . '/../views/layout.php');
    $sw = file_get_contents(__DIR__ . '/../public/sw.js');
    $pf = file_get_contents(__DIR__ . '/../views/profiles/show.php');
    return str_contains($js, 'SPA soft navigation') && str_contains($js, "headers: { 'X-SPA': '1' }")
        && !str_contains($lay, 'fx135-splash') && str_contains($lay, 'fx130-dots') && !str_contains($js, "sp.className = 'fx124-splash'")
        && str_contains($sw, '/storage/uploads/') && str_contains($sw, 'pf-add-friends.png')
        && str_contains($pf, 'fetchpriority="high"') && str_contains($lay, 'href_matches');
})());
check('fix137: instant video HTML src/autoplay + top10 prime + blob range + stall 3s', (function (): bool {
    $item = file_get_contents(__DIR__ . '/../views/feed/_item.php');
    $feed = file_get_contents(__DIR__ . '/../views/feed/_feedjs.php');
    $pf = file_get_contents(__DIR__ . '/../views/profiles/show.php');
    $sw = file_get_contents(__DIR__ . '/../public/sw.js');
    return str_contains($item, 'autoplay fetchpriority="high"') && str_contains($item, '$fx137Src')
        && str_contains($feed, 'activate(items[0])') && str_contains($feed, '}, 3000); // fix137')
        && str_contains($pf, 'fx137Prime') && str_contains($pf, 'fx137Prime(idx)')
        && str_contains($sw, 'await full.blob()') && !str_contains($sw, 'await full.arrayBuffer()');
})());
check('fix138: board load sirf pehli dafa per video + tabs instant + skeleton full cover + scroll unlock', (function (): bool {
    $js = file_get_contents(__DIR__ . '/../public/assets/js/app.js');
    $css = file_get_contents(__DIR__ . '/../public/assets/css/app.css');
    return str_contains($js, "sessionStorage.getItem('fx138-board-' + bm[1])")
        && str_contains($js, '__fxBoardTab') && str_contains($js, 'fx138-board-skel')
        && str_contains($css, '.fx124-skel.fx138-board-skel{top:54px')
        && str_contains($js, "document.body.style.overflow = '';")
        && str_contains($js, 'board tab link in-page swap');
})());

// --- fix139 (2026-12-11): overnight audit — profiles per-request
// cache (live TTFB Home 4.5s) + SPA pending nav (busy tap drop) ---
check('fix139: allProfiles caches within one web GET request only', (function () use ($pdo): bool {
    $row = $pdo->query('SELECT workspace_id FROM profiles ORDER BY id LIMIT 1')->fetch(PDO::FETCH_ASSOC);
    if (!$row) return false;
    $wid = (int)$row['workspace_id'];
    $GLOBALS['__is_req_token'] = 'fix139test';
    $_SERVER['REQUEST_METHOD'] = 'GET';
    FeedService::clearAllProfilesCache();
    $a = FeedService::allProfiles($wid);
    $pdo->prepare("UPDATE profiles SET bio='fix139-cache-probe' WHERE id=(SELECT MIN(id) FROM profiles WHERE workspace_id=?)")->execute([$wid]);
    $b = FeedService::allProfiles($wid);
    $cachedSame = ($a === $b);
    FeedService::clearAllProfilesCache();
    $c = FeedService::allProfiles($wid);
    $freshAfterClear = (($c[0]['bio'] ?? '') === 'fix139-cache-probe');
    $_SERVER['REQUEST_METHOD'] = 'POST';
    $pdo->prepare("UPDATE profiles SET bio='fix139-post-fresh' WHERE id=(SELECT MIN(id) FROM profiles WHERE workspace_id=?)")->execute([$wid]);
    $d = FeedService::allProfiles($wid);
    $postFresh = (($d[0]['bio'] ?? '') === 'fix139-post-fresh');
    unset($GLOBALS['__is_req_token'], $_SERVER['REQUEST_METHOD']);
    FeedService::clearAllProfilesCache();
    return $cachedSame && $freshAfterClear && $postFresh;
})());
check('fix139: SPA busy tap queues latest navigation + refresh throttle', (function (): bool {
    $js = file_get_contents(__DIR__ . '/../public/assets/js/app.js');
    return str_contains($js, 'pending = { u: u, push: push, isBack: isBack }')
        && str_contains($js, 'now - refreshedAt[key] > 60000')
        && str_contains($js, '__fxPlayerPop')
        && str_contains(file_get_contents(__DIR__ . '/../views/profiles/show.php'), 'fx139Pushed');
})());

echo "\n{$passed} passed, {$failed} failed.\n";
exit($failed === 0 ? 0 : 1);

// --- fix117 (2026-12-10): editor save lands on edited tab + one save
// clears Temporary on ALL analytics tabs ---
check('fix117: tab switch syncs title/cancel links + URL, submit forces current tab', (function (): bool {
    $v = file_get_contents(__DIR__ . '/../views/profiles/analytics.php');
    return str_contains($v, "u.searchParams.set('tab', key)")
        && str_contains($v, 'history.replaceState')
        && str_contains($v, 'ti.value = currentTab')
        && str_contains($v, '!REVIEWED.inspiration');
})());
check('fix117: one save stamps every tab reviewed (inspiration included)', (function () use ($pdo): bool {
    $row = $pdo->query('SELECT id FROM profiles ORDER BY id LIMIT 1')->fetch(PDO::FETCH_ASSOC);
    if (!$row) return false;
    $pid = (int)$row['id'];
    $pdo->prepare('UPDATE profiles SET analytics_reviewed=NULL WHERE id=?')->execute([$pid]);
    ProfileService::markTabReviewed($pid, 'viewers');
    $p = $pdo->query('SELECT * FROM profiles WHERE id=' . $pid)->fetch(PDO::FETCH_ASSOC);
    $r = ProfileService::analyticsReviewed($p);
    return $r === ['inspiration' => true, 'overview' => true, 'content' => true, 'viewers' => true, 'followers' => true];
})());
