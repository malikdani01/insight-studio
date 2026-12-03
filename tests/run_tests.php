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
require __DIR__ . '/../src/Audit.php';
require __DIR__ . '/../src/CsvImport.php';
require __DIR__ . '/../src/Chart.php';
require __DIR__ . '/../src/ApifyClient.php';
require __DIR__ . '/../src/Providers.php';
require __DIR__ . '/../src/BoardService.php';
if (session_status() !== PHP_SESSION_ACTIVE) session_start();
$_SESSION = [];

Database::migrate();
check('migrations create users table', Database::tableExists('users'));
check('migrations create analytics_boards table', Database::tableExists('analytics_boards'));

// --- Auth: hashing, login, wrong password rejected ---
$uid = Auth::createUser('owner@example.com', 'correct-horse-1', 'Swati');
$pdo = Database::pdo();
$row = $pdo->query("SELECT password_hash FROM users WHERE id={$uid}")->fetch();
check('password is hashed, not plaintext', $row['password_hash'] !== 'correct-horse-1' && password_verify('correct-horse-1', $row['password_hash']));
$pdo->prepare("INSERT INTO workspaces (name, slug) VALUES ('Studio','studio')")->execute();
$wid = (int)$pdo->lastInsertId();
$pdo->prepare('INSERT INTO workspace_members (workspace_id, user_id, role) VALUES (?,?,?)')->execute([$wid, $uid, 'owner']);
check('login succeeds with correct passkey', Auth::login('owner@example.com', 'correct-horse-1') === null);
check('login fails with wrong passkey', Auth::login('owner@example.com', 'wrong-passkey') !== null);
check('role is owner', Auth::role() === 'owner');
check('owner can edit', Auth::canEdit());
check('owner is admin', Auth::isAdmin());

// Viewer cannot edit (server-side role check).
$viewerId = Auth::createUser('viewer@example.com', 'viewer-pass-1', 'Viewer');
$pdo->prepare('INSERT INTO workspace_members (workspace_id, user_id, role) VALUES (?,?,?)')->execute([$wid, $viewerId, 'viewer']);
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
check('chart with <2 points renders nothing', Chart::area([['label' => 'a', 'value' => 1]]) === '');

// --- Apify placeholder: unconfigured returns not_configured, never invents data ---
check('Apify unconfigured is reported, not faked', ApifyClient::fetchVideo('https://www.tiktok.com/@x/video/1')['error'] === 'not_configured');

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
$viewsDel = BoardService::updateAnalysis($wid, $uid, $g3, [
    'series' => [['label' => '5h', 'value' => '859'], ['label' => '8h', 'value' => '1283']],
]);
$g4 = BoardService::find($wid, $fetched);
check('views series points saved', $viewsDel['ok'] === true && count($g4['series']) === 2 && $g4['series'][1]['value'] == 1283);

// --- Editor Mode: validation rejects bad data and saves nothing (discard) ---
$before = BoardService::find($wid, $b1);
$bad1 = BoardService::updateAnalysis($wid, $uid, $before, [
    'metrics' => ['views' => '9k'],
    'audience' => ['gender' => [['label' => 'Male', 'pct' => '60'], ['label' => 'Female', 'pct' => '30']]],
]);
check('gender total 90% rejected', $bad1['ok'] === false && !empty($bad1['errors']));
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

// --- Charts: pct curve + donut render SVG from stored points ---
check('pct curve renders SVG with data points', str_contains(Chart::pctCurve([['t' => 0, 'pct' => 100], ['t' => 7, 'pct' => 18]], 47.97, 'retention'), 'data-t="0"'));
check('donut renders SVG', str_contains(Chart::donut([['label' => 'Male', 'pct' => 54.3], ['label' => 'Female', 'pct' => 45.7]]), '<svg'));
check('pct curve with no duration renders nothing', Chart::pctCurve([['t' => 0, 'pct' => 100]], 0, 'retention') === '');

// --- CSV: Phase 2 columns parse (retention, likes timing, search, children) ---
check('CSV timed series parses', CsvImport::parseTimed('0:100;7:18;11:10') !== null && count(CsvImport::parseTimed('0:100;7:18;11:10')) === 3);
check('CSV location children parse', CsvImport::parseLocationChildren('United States>Austin:8.0;United States>Other:81.0') !== null);
check('CSV bad timed series errors', CsvImport::parseTimed('0:150') === null);
check('CSV template has phase 2 columns', str_contains(CsvImport::template(), 'retention') && str_contains(CsvImport::template(), 'total_viewers'));

echo "\n{$passed} passed, {$failed} failed.\n";
exit($failed === 0 ? 0 : 1);
