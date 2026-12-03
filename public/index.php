<?php
// Insight Studio — front controller. Plain PHP 8.3 MVC, zero external deps.
// Run locally: php -S localhost:8000 -t public public/index.php
// Phase 1 scope: User Panel only (Login, Dashboard, Archive, Create,
// Settings). Admin Panel and Phase 2 video analysis are NOT wired here;
// see PROGRESS.md for the pending list.
declare(strict_types=1);

require __DIR__ . '/../config.php';
require __DIR__ . '/../src/Database.php';
require __DIR__ . '/../src/Helpers.php';
require __DIR__ . '/../src/Csrf.php';
require __DIR__ . '/../src/Auth.php';
require __DIR__ . '/../src/Audit.php';
require __DIR__ . '/../src/ApifyClient.php';
require __DIR__ . '/../src/Providers.php';
require __DIR__ . '/../src/CsvImport.php';
require __DIR__ . '/../src/Chart.php';
require __DIR__ . '/../src/BoardService.php';
require __DIR__ . '/../src/View.php';

Auth::startSession();

// Static files: let the built-in server serve them directly.
$uri = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';
if (PHP_SAPI === 'cli-server') {
    $file = __DIR__ . $uri;
    if ($uri !== '/' && is_file($file) && !str_ends_with($uri, '.php')) {
        return false;
    }
}

// Database must exist for every route except setup (which creates it).
if (!Database::tableExists('users')) {
    try { Database::migrate(); } catch (Throwable $e) { /* setup will surface the error */ }
}

$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
$path = rtrim($uri, '/') ?: '/';

function not_found(): void {
    http_response_code(404);
    echo '<h1>404 — page not found</h1><p><a href="/dashboard">Back to Overview</a></p>';
    exit;
}
function num_or_null($v): mixed {
    return ($v === null || $v === '') ? null : (is_numeric($v) ? $v + 0 : null);
}
function store_upload(string $field, array $allowed, int $maxBytes): ?string {
    $f = $_FILES[$field] ?? null;
    if (!$f || $f['error'] === UPLOAD_ERR_NO_FILE) return null;
    if ($f['error'] !== UPLOAD_ERR_OK) throw new RuntimeException('Upload failed.');
    if ($f['size'] > $maxBytes) throw new RuntimeException('File is too large.');
    $mime = mime_content_type($f['tmp_name']);
    if (!in_array($mime, $allowed, true)) throw new RuntimeException('Unsupported file type: ' . $mime);
    $ext = pathinfo($f['name'], PATHINFO_EXTENSION);
    $name = bin2hex(random_bytes(12)) . '.' . preg_replace('/[^a-z0-9]/i', '', $ext);
    $dest = APP_ROOT . '/storage/uploads/' . $name;
    if (!move_uploaded_file($f['tmp_name'], $dest)) throw new RuntimeException('Could not store upload.');
    return 'storage/uploads/' . $name;
}

// ---------- Public routes ----------
if ($path === '/manifest.webmanifest') {
    header('Content-Type: application/manifest+json');
    readfile(__DIR__ . '/manifest.webmanifest');
    exit;
}
if ($path === '/offline') {
    View::render('offline', [], 'Offline');
    exit;
}
if ($path === '/docs/csv-template.csv') {
    header('Content-Type: text/csv');
    header('Content-Disposition: attachment; filename="csv-template.csv"');
    echo CsvImport::template();
    exit;
}

if ($path === '/setup') {
    $count = (int)Database::pdo()->query('SELECT COUNT(*) FROM users')->fetchColumn();
    if ($count > 0) redirect('/login');
    if ($method === 'POST') {
        Csrf::requireValid();
        $name = trim($_POST['name'] ?? '');
        $email = trim($_POST['email'] ?? '');
        $pass = $_POST['password'] ?? '';
        if ($name === '' || !filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($pass) < 8) {
            View::render('auth/setup', ['error' => 'Enter a display name, a valid email, and a passkey of at least 8 characters.'], 'Set up');
            exit;
        }
        $pdo = Database::pdo();
        $pdo->beginTransaction();
        $uid = Auth::createUser($email, $pass, $name);
        $pdo->prepare("INSERT INTO workspaces (name, slug, timezone) VALUES ('Studio','studio',?)")
            ->execute([APP_TZ]);
        $wid = (int)$pdo->lastInsertId();
        $pdo->prepare('INSERT INTO workspace_members (workspace_id, user_id, role) VALUES (?,?,?)')
            ->execute([$wid, $uid, 'owner']);
        $pdo->commit();
        Auth::login($email, $pass);
        flash('ok', 'Welcome to Insight Studio, ' . $name . '.');
        redirect('/dashboard');
    }
    View::render('auth/setup', [], 'Set up');
    exit;
}

if ($path === '/login') {
    if (Auth::user()) redirect('/dashboard');
    $error = null;
    if ($method === 'POST') {
        Csrf::requireValid();
        $error = Auth::login(trim($_POST['email'] ?? ''), $_POST['password'] ?? '');
        if ($error === null) redirect('/dashboard');
    }
    View::render('auth/login', ['error' => $error], 'Studio sign in');
    exit;
}

if ($path === '/logout') {
    Auth::logout();
    redirect('/login');
}

// ---------- Authenticated routes ----------
$user = Auth::requireAuth();
$wid = Auth::workspaceId();
if (!$wid) { http_response_code(403); echo 'Your account has no workspace. Contact the workspace owner.'; exit; }
$ws = Database::pdo()->query('SELECT * FROM workspaces WHERE id=' . (int)$wid)->fetch();

if ($path === '/' || $path === '/dashboard') {
    $counts = BoardService::counts($wid);
    $recent = BoardService::list($wid, '', '', 1, 5)['rows'];
    View::render('dashboard', ['counts' => $counts, 'recent' => $recent, 'active' => 'overview', 'workspace' => $ws], 'Studio dashboard');
    exit;
}

if ($path === '/boards' && $method === 'GET') {
    $q = trim($_GET['q'] ?? '');
    $source = $_GET['source'] ?? '';
    if (!in_array($source, ['', 'manual', 'csv', 'demo', 'integration'], true)) $source = '';
    $page = max(1, (int)($_GET['page'] ?? 1));
    $list = BoardService::list($wid, $q, $source, $page);
    View::render('boards/index', ['list' => $list, 'q' => $q, 'source' => $source, 'active' => 'analytics'], 'Saved analytics');
    exit;
}

if ($path === '/boards/new' && $method === 'GET') {
    Auth::requireRole(['owner', 'admin', 'editor']);
    View::render('boards/new', ['active' => 'analytics'], 'Generate TikTok analytics');
    exit;
}

if ($path === '/boards' && $method === 'POST') {
    Auth::requireRole(['owner', 'admin', 'editor']);
    Csrf::requireValid();
    try {
        $title = trim($_POST['title'] ?? '');
        if ($title === '') throw new RuntimeException('Video title is required.');
        $thumb = store_upload('thumbnail', ['image/jpeg', 'image/png', 'image/webp', 'image/gif'], 5 * 1024 * 1024);
        $video = store_upload('video', ['video/mp4', 'video/webm', 'video/quicktime'], 50 * 1024 * 1024);
        // Viewer Split Overrides: only values the user actually entered.
        $aud = [];
        $newPct = num_or_null($_POST['ov_new_viewers'] ?? null);
        if ($newPct !== null) $aud['viewer_type'] = [['label' => 'New viewers', 'pct' => $newPct], ['label' => 'Returning viewers', 'pct' => 100 - $newPct]];
        $folPct = num_or_null($_POST['ov_followers'] ?? null);
        if ($folPct !== null) $aud['viewer_type'] = array_merge($aud['viewer_type'] ?? [], [['label' => 'Followers', 'pct' => $folPct], ['label' => 'Non-followers', 'pct' => 100 - $folPct]]);
        $malePct = num_or_null($_POST['ov_male'] ?? null);
        if ($malePct !== null) $aud['gender'] = [['label' => 'Male', 'pct' => $malePct], ['label' => 'Female', 'pct' => 100 - $malePct]];
        $limit = max(1, min(20, (int)($_POST['country_limit'] ?? 6)));
        $locText = trim($_POST['ov_locations'] ?? '');
        if ($locText !== '') {
            $pairs = CsvImport::parsePairs(str_replace("\n", ';', $locText));
            if ($pairs !== null) $aud['location'] = array_slice($pairs, 0, $limit);
        }
        $metrics = [
            'views' => num_or_null($_POST['views'] ?? null), 'likes' => num_or_null($_POST['likes'] ?? null),
            'comments' => num_or_null($_POST['comments'] ?? null), 'shares' => num_or_null($_POST['shares'] ?? null),
            'saves' => num_or_null($_POST['saves'] ?? null),
            'avg_watch_time_s' => num_or_null($_POST['avg_watch_time_s'] ?? null),
            'video_duration_s' => num_or_null($_POST['video_duration_s'] ?? null),
            'new_followers' => num_or_null($_POST['new_followers'] ?? null),
        ];
        $uploadedAt = trim($_POST['uploaded_at'] ?? '');
        $period = $uploadedAt !== '' ? substr(str_replace('T', ' ', $uploadedAt), 0, 10) : null;
        $id = BoardService::create($wid, (int)$user['id'], [
            'title' => $title, 'description' => trim($_POST['description'] ?? ''),
            'source_type' => 'manual', 'video_url' => trim($_POST['video_url'] ?? ''),
            'status' => 'published', 'period_start' => $period, 'period_end' => $period,
        ], $metrics, [], $aud, []);
        if ($thumb || $video) {
            Database::pdo()->prepare('UPDATE analytics_boards SET thumbnail_path=?, video_path=? WHERE id=?')
                ->execute([$thumb ?? '', $video ?? '', $id]);
        }
        Audit::log($wid, (int)$user['id'], 'board.create', 'board', $id,
            'manual entry; country preset: ' . ($_POST['country_preset'] ?? 'Tier 1 mostly') . ' (label only — no data generated)');
        flash('ok', 'Board saved as Manual entry — your own record, not verified by TikTok.');
        redirect('/boards/' . $id);
    } catch (Throwable $e) {
        flash('err', $e->getMessage());
        redirect('/boards/new');
    }
}

if ($path === '/boards/fetch' && $method === 'POST') {
    Auth::requireRole(['owner', 'admin', 'editor']);
    Csrf::requireValid();
    $url = trim($_POST['tiktok_url'] ?? '');
    $res = (new TikTokApifyProvider())->fetchPost($url);
    if (!$res['ok']) {
        $msg = $res['error'] === 'not_configured'
            ? 'TikTok link fetch is not configured. Set APIFY_API_KEY and APIFY_ACTOR_ID in .env.'
            : 'Fetch failed: ' . $res['error'];
        flash('err', $msg);
        redirect('/boards/new');
    }
    $d = $res['data'];
    $id = BoardService::create($wid, (int)$user['id'], [
        'title' => $d['title'] !== '' ? $d['title'] : 'TikTok video',
        'description' => 'Fetched from TikTok link. Author: ' . ($d['author'] ?? ''),
        'source_type' => 'integration', 'video_url' => $d['video_url'] ?? $url,
        'status' => 'published',
        'period_start' => $d['posted_at'] ?? null, 'period_end' => $d['posted_at'] ?? null,
    ], [
        'views' => $d['views'], 'likes' => $d['likes'], 'comments' => $d['comments'],
        'shares' => $d['shares'], 'saves' => $d['saves'], 'video_duration_s' => $d['duration_s'],
    ], [], [], []);
    flash('ok', 'Fetched public fields only. Detailed data shows as Not available.');
    redirect('/boards/' . $id);
}

if ($path === '/boards/demo' && $method === 'POST') {
    Auth::requireRole(['owner', 'admin', 'editor']);
    Csrf::requireValid();
    $n = BoardService::seedDemo($wid, (int)$user['id']);
    flash('ok', "Loaded {$n} demo boards (DEMO DATA).");
    redirect('/boards');
}

if ($path === '/boards/csv' && $method === 'GET') {
    Auth::requireRole(['owner', 'admin', 'editor']);
    // NOTE: do NOT unset the preview here — the user must be able to
    // view it and then click Confirm. Confirm clears it (see below).
    View::render('boards/csv', ['preview' => $_SESSION['csv_preview'] ?? null, 'errors' => $_SESSION['csv_errors'] ?? [], 'active' => 'analytics'], 'CSV import');
    exit;
}
if ($path === '/boards/csv' && $method === 'POST') {
    Auth::requireRole(['owner', 'admin', 'editor']);
    Csrf::requireValid();
    $f = $_FILES['csvfile'] ?? null;
    if (!$f || $f['error'] !== UPLOAD_ERR_OK) { flash('err', 'Choose a CSV file to upload.'); redirect('/boards/csv'); }
    $content = file_get_contents($f['tmp_name']);
    $parsed = CsvImport::parse($content);
    $_SESSION['csv_preview'] = $parsed['rows'];
    $_SESSION['csv_errors'] = $parsed['errors'];
    if (empty($parsed['rows']) && !empty($parsed['errors'])) { flash('err', 'CSV validation failed — see errors below.'); }
    redirect('/boards/csv');
}
if ($path === '/boards/csv/confirm' && $method === 'POST') {
    Auth::requireRole(['owner', 'admin', 'editor']);
    Csrf::requireValid();
    $rows = $_SESSION['csv_preview'] ?? [];
    unset($_SESSION['csv_preview'], $_SESSION['csv_errors']);
    if (empty($rows)) { flash('err', 'Nothing to import — preview expired. Upload the CSV again.'); redirect('/boards/csv'); }
    $n = 0;
    foreach ($rows as $r) {
        $aud = [];
        foreach (['gender', 'age', 'location', 'traffic', 'viewer_type'] as $k) {
            if (($r[$k] ?? '') !== '') $aud[$k] = CsvImport::parsePairs($r[$k]) ?? [];
        }
        BoardService::create($wid, (int)$user['id'], [
            'title' => $r['title'], 'description' => $r['description'] ?? '',
            'source_type' => 'csv', 'video_url' => $r['video_url'] ?? '',
            'status' => 'published',
            'period_start' => ($r['period_start'] ?? '') !== '' ? $r['period_start'] : null,
            'period_end' => ($r['period_end'] ?? '') !== '' ? $r['period_end'] : null,
        ], [
            'views' => num_or_null($r['views'] ?? null), 'likes' => num_or_null($r['likes'] ?? null),
            'comments' => num_or_null($r['comments'] ?? null), 'shares' => num_or_null($r['shares'] ?? null),
            'saves' => num_or_null($r['saves'] ?? null),
            'avg_watch_time_s' => num_or_null($r['avg_watch_time_s'] ?? null),
            'video_duration_s' => num_or_null($r['video_duration_s'] ?? null),
            'new_followers' => num_or_null($r['new_followers'] ?? null),
            'total_play_time_s' => num_or_null($r['total_play_time_s'] ?? null),
            'watched_full_pct' => num_or_null($r['watched_full_pct'] ?? null),
            'most_stopped_at' => ($r['most_stopped_at'] ?? '') !== '' ? $r['most_stopped_at'] : null,
            'most_liked_at' => ($r['most_liked_at'] ?? '') !== '' ? $r['most_liked_at'] : null,
            'total_viewers' => num_or_null($r['total_viewers'] ?? null),
            'total_viewers_delta' => num_or_null($r['total_viewers_delta'] ?? null),
        ],
            ($r['time_series'] ?? '') !== '' ? (CsvImport::parseSeries($r['time_series']) ?? []) : [],
            $aud,
            ($r['top_words'] ?? '') !== '' ? CsvImport::parseWords($r['top_words']) : [],
            // Phase 2 detail fields — the only way to get retention, traffic,
            // demographics, search queries and likes timing is the owner's
            // own TikTok Studio CSV export. A public link fetch cannot
            // provide any of these.
            array_filter([
                'retention' => ($r['retention'] ?? '') !== '' ? (CsvImport::parseTimed($r['retention']) ?? []) : [],
                'engagement' => array_filter([
                    'likes' => ($r['likes_series'] ?? '') !== '' ? (CsvImport::parseTimed($r['likes_series']) ?? []) : [],
                    'shares' => ($r['shares_series'] ?? '') !== '' ? (CsvImport::parseTimed($r['shares_series']) ?? []) : [],
                ]),
                'search' => ($r['search_queries'] ?? '') !== '' ? (CsvImport::parsePairs($r['search_queries']) ?? []) : [],
                'children' => ($r['location_children'] ?? '') !== '' ? (CsvImport::parseLocationChildren($r['location_children']) ?? []) : [],
                'notice' => ($r['eligibility_notice'] ?? '') !== '' ? $r['eligibility_notice'] : '',
            ]));
        $n++;
    }
    flash('ok', "Imported {$n} board(s) from CSV — your own TikTok Studio export.");
    redirect('/boards');
}

if (preg_match('#^/boards/(\d+)$#', $path, $m)) {
    $board = BoardService::find($wid, (int)$m[1]);
    if (!$board) not_found();
    // Phase 2: tabs Inspiration / Overview / Viewers / Engagement; Editor
    // Mode via ?mode=edit (editors only — viewers are read-only).
    $tab = in_array($_GET['tab'] ?? '', ['inspiration', 'overview', 'viewers', 'engagement'], true) ? $_GET['tab'] : 'overview';
    $mode = ($_GET['mode'] ?? '') === 'edit' ? 'edit' : 'view';
    if ($mode === 'edit' && !Auth::canEdit()) {
        flash('err', 'Viewers are read-only — only owner, admin or editor can open Editor Mode.');
        redirect('/boards/' . $m[1]);
    }
    View::render('boards/show', ['board' => $board, 'active' => 'analytics', 'tab' => $tab, 'mode' => $mode], $board['title']);
    exit;
}
// Phase 2 — Editor Mode save: POST /boards/{id}/analysis.
// One transaction, validation first (nothing saved on failure), changed
// fields marked 'manual' provenance + one audit row. Leaving the editor
// without Save discards edits (no save happens here unless posted).
if (preg_match('#^/boards/(\d+)/analysis$#', $path, $m) && $method === 'POST') {
    Auth::requireRole(['owner', 'admin', 'editor']);
    Csrf::requireValid();
    $board = BoardService::find($wid, (int)$m[1]);
    if (!$board) not_found();
    $zip2 = function (array $arr, string $k1, string $k2): array {
        $out = [];
        $a = $arr[$k1] ?? []; $b = $arr[$k2] ?? [];
        for ($i = 0, $n = max(count($a), count($b)); $i < $n; $i++) {
            $out[] = [$k1 => $a[$i] ?? '', $k2 => $b[$i] ?? ''];
        }
        return $out;
    };
    $zip3 = function (array $arr, string $k1, string $k2, string $k3): array {
        $out = [];
        $a = $arr[$k1] ?? []; $b = $arr[$k2] ?? []; $c = $arr[$k3] ?? [];
        for ($i = 0, $n = max(count($a), count($b), count($c)); $i < $n; $i++) {
            $out[] = [$k1 => $a[$i] ?? '', $k2 => $b[$i] ?? '', $k3 => $c[$i] ?? ''];
        }
        return $out;
    };
    $input = [
        'title' => trim($_POST['title'] ?? ''),
        'description' => trim($_POST['description'] ?? ''),
        'posted_date' => trim($_POST['posted_date'] ?? ''),
        'metrics_updated_on' => trim($_POST['metrics_updated_on'] ?? ''),
        'custom_text' => trim($_POST['custom_text'] ?? ''),
        'notice' => trim($_POST['notice'] ?? ''),
        'metrics' => $_POST['metrics'] ?? [],
        'series' => $zip2($_POST['series'] ?? [], 'label', 'value'),
        'retention' => $zip2($_POST['retention'] ?? [], 't', 'pct'),
        'likes_series' => $zip2($_POST['likes_series'] ?? [], 't', 'pct'),
        'shares_series' => $zip2($_POST['shares_series'] ?? [], 't', 'pct'),
        'search' => $zip2($_POST['search'] ?? [], 'label', 'pct'),
        'children' => $zip3($_POST['children'] ?? [], 'parent', 'label', 'pct'),
        'words' => $zip2($_POST['words'] ?? [], 'word', 'cnt'),
    ];
    $aud = [];
    foreach (['gender', 'age', 'location', 'traffic', 'viewer_type'] as $k) {
        $aud[$k] = $zip2($_POST['audience'][$k] ?? [], 'label', 'pct');
    }
    $input['audience'] = $aud;
    try {
        $thumb = store_upload('thumbnail', ['image/jpeg', 'image/png', 'image/webp', 'image/gif'], 5 * 1024 * 1024);
        $video = store_upload('video', ['video/mp4', 'video/webm', 'video/quicktime'], 50 * 1024 * 1024);
    } catch (Throwable $e) {
        View::render('boards/show', ['board' => $board, 'active' => 'analytics', 'tab' => 'overview', 'mode' => 'edit',
            'errors' => [$e->getMessage()], 'oldInput' => $input], $board['title']);
        exit;
    }
    if ($thumb) $input['thumbnail_path'] = $thumb;
    if ($video) $input['video_path'] = $video;
    $res = BoardService::updateAnalysis($wid, (int)$user['id'], $board, $input);
    if (!$res['ok']) {
        View::render('boards/show', ['board' => $board, 'active' => 'analytics', 'tab' => 'overview', 'mode' => 'edit',
            'errors' => $res['errors'], 'oldInput' => $input], $board['title']);
        exit;
    }
    flash('ok', 'Saved. Manually entered values are labelled "Manual entry — from your own TikTok Studio record".');
    redirect('/boards/' . $m[1]);
}
if (preg_match('#^/boards/(\d+)/edit$#', $path, $m) && $method === 'POST') {
    Auth::requireRole(['owner', 'admin', 'editor']);
    Csrf::requireValid();
    $board = BoardService::find($wid, (int)$m[1]);
    if (!$board) not_found();
    $title = trim($_POST['title'] ?? '');
    if ($title === '') { flash('err', 'Title is required.'); redirect('/boards/' . $m[1]); }
    BoardService::updateMetadata($wid, (int)$user['id'], (int)$m[1], [
        'title' => $title, 'description' => trim($_POST['description'] ?? ''),
        'status' => in_array($_POST['status'] ?? '', ['draft', 'published'], true) ? $_POST['status'] : 'draft',
        'period_start' => $_POST['period_start'] ?? null, 'period_end' => $_POST['period_end'] ?? null,
    ]);
    flash('ok', 'Board details updated.');
    redirect('/boards/' . $m[1]);
}
if (preg_match('#^/boards/(\d+)/delete$#', $path, $m) && $method === 'POST') {
    Auth::requireRole(['owner', 'admin', 'editor']);
    Csrf::requireValid();
    BoardService::delete($wid, (int)$user['id'], (int)$m[1]);
    flash('ok', 'Board deleted.');
    redirect('/boards');
}

if ($path === '/settings' && $method === 'GET') {
    View::render('settings', ['workspace' => $ws, 'active' => 'settings'], 'Settings');
    exit;
}
if ($path === '/settings/passkey' && $method === 'POST') {
    Csrf::requireValid();
    $err = Auth::changePassword((int)$user['id'], $_POST['current'] ?? '', $_POST['newpass'] ?? '');
    if ($err) { flash('err', $err); } else { flash('ok', 'Passkey updated.'); Audit::log($wid, (int)$user['id'], 'user.passkey', 'user', (int)$user['id'], 'passkey rotated'); }
    redirect('/settings');
}
if ($path === '/settings/profile' && $method === 'POST') {
    Csrf::requireValid();
    $name = trim($_POST['display_name'] ?? '');
    if ($name === '') { flash('err', 'Display name is required.'); redirect('/settings'); }
    Database::pdo()->prepare("UPDATE users SET display_name=?, updated_at=datetime('now') WHERE id=?")
        ->execute([$name, $user['id']]);
    flash('ok', 'Profile saved.');
    redirect('/settings');
}

not_found();
