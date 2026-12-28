<?php
// Insight Studio — front controller. Plain PHP 8.3 MVC, zero external deps.
// Run locally: php -S localhost:8000 -t public public/index.php
// Phase 1 scope: User Panel only (Login, Dashboard, Archive, Create,
// Settings). Admin Panel and Phase 2 video analysis are NOT wired here;
// see PROGRESS.md for the pending list.
declare(strict_types=1);
// fix139: per-request token — FeedService::allProfiles isi token ke
// andar cache karta hai (ek GET request = ek dafa profiles load).
$GLOBALS['__is_req_token'] = bin2hex(random_bytes(6));

require __DIR__ . '/../config.php';
require __DIR__ . '/../src/Database.php';
require __DIR__ . '/../src/Helpers.php';
require __DIR__ . '/../src/Csrf.php';
require __DIR__ . '/../src/Auth.php';
require __DIR__ . '/../src/AccessKeys.php';
require __DIR__ . '/../src/Settings.php';
require __DIR__ . '/../src/UserApiKeys.php'; // fix341
require __DIR__ . '/../src/AdminControl.php';
require __DIR__ . '/../src/Audit.php';
require __DIR__ . '/../src/ScrapeAnalytics.php';
require __DIR__ . '/../src/ApifyClient.php';
require __DIR__ . '/../src/TikWmClient.php';
require __DIR__ . '/../src/MediaDownload.php';
require __DIR__ . '/../src/YtDlpDownload.php';
require __DIR__ . '/../src/PreviewDownload.php';
require __DIR__ . '/../src/ThumbnailStore.php';
require __DIR__ . '/../src/VideoDims.php';
require __DIR__ . '/../src/GeminiClient.php';
require __DIR__ . '/../src/Providers.php';
require __DIR__ . '/../src/CsvImport.php';
require __DIR__ . '/../src/Chart.php';
require __DIR__ . '/../src/Inspiration.php';
require __DIR__ . '/../src/BoardService.php';
require __DIR__ . '/../src/ProfileService.php';
require __DIR__ . '/../src/FeedService.php';
require __DIR__ . '/../src/FeedWarmupService.php';
require __DIR__ . '/../src/InboxService.php';
require __DIR__ . '/../src/PoolService.php';
require __DIR__ . '/../src/FetchJobService.php';
require __DIR__ . '/../src/HomeLinksService.php';
require __DIR__ . '/../src/DailyHomeService.php';
require __DIR__ . '/../src/SearchService.php';
require __DIR__ . '/../src/View.php';

// The URI is parsed before the session starts: thumbnail requests
// (/storage/uploads/…) open the session read-and-close (see
// Auth::startSession) so they never queue behind the page request
// that holds the session lock — that lock is why the hero thumbnail
// painted blank white on first paint after each tab navigation.
// fix27 (2026-12-07): the SAME lock serialised feed playback. The
// on-demand download route (/profiles/{id}/videos/{i}/download) holds
// the session lock for the whole yt-dlp run (up to 60s when TikTok
// tarpits the server IP), and the /storage/profile-videos/ file route
// holds it while streaming the video (tens of seconds on a slow
// mobile connection). Every other same-session request — the next
// item's download POST, the prewarm POST, even the video file request
// itself — queued behind that lock, so videos #2/#3 never started
// (proven: a second process waited 4.64s for a locked session vs
// 0.00s for a read-and-close one). Both routes only READ the session
// (Auth::user() → $_SESSION['uid']; Csrf::requireValid() compares
// $_SESSION['csrf']) and never write it, so they are read-and-close
// too — downloads and file streams no longer block each other.
$uri = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';
$readOnlySession = str_starts_with($uri, '/storage/uploads/')
    || str_starts_with($uri, '/storage/profile-videos/')
    || (bool)preg_match('#^/profiles/\d+/videos/\d+/download$#', $uri);
Auth::startSession($readOnlySession);

// Static files: let the built-in server serve them directly.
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
// fix232: Editor Mode (?mode=edit) HTML kabhi HTTP/BFCache/session
// restore se resurrect na ho - Save ke baad page change/app reopen
// par editor khud khul jata tha. Editor sirf explicit tap par,
// hamesha fresh network se.
if ($method === 'GET' && (($_GET['mode'] ?? '') === 'edit')) {
    header('Cache-Control: no-store');
}

// fix195: har Editor Save ke baad UNIQUE saved token wala view URL -
// phone ki purani SW/SPA cache exact-match miss karti hai, view hamesha
// fresh network se aata hai (save ho kar bhi purane numbers dikhne ka
// asal masla yahi tha). Token sirf cache-bust hai, data nahi.
// fix275 first-Save permanence: stale/prerendered/BFCache editor (ya
// partner ke save ke baad khula purana editor) latest saved graph ko
// overwrite nahi karega. Version mismatch/missing = latest reload.
function fx275_stale_editor(array $row): bool {
    return !isset($_POST['fx_edit_version']) || (int)$_POST['fx_edit_version'] !== (int)($row['edit_version'] ?? 0);
}
function fx195_saved(string $url): string {
    return $url . (str_contains($url, '?') ? '&' : '?') . 'saved=' . time() . bin2hex(random_bytes(3));
}
// fix198: full-control Admin Panel gates. Owner/admin bypass karte
// hain; locks editor/viewer (user panel) par lagte hain.
function admin_blocked_page(string $message): void {
    http_response_code(503);
    View::render('maintenance', ['message' => $message, 'active' => 'settings'], 'Maintenance');
    exit;
}
function admin_gate(string $key, string $label): void {
    if (!AdminControl::allowed($key)) {
        admin_blocked_page($label . ' is turned off by the admin right now.');
    }
}
function admin_editor_gate(string $section, string $backUrl): void {
    if (!AdminControl::editorAllowed($section)) {
        flash('err', 'Editor Mode is locked by the admin right now.');
        redirect($backUrl);
    }
}
function admin_action_gate(string $key, string $backUrl): void {
    if (!AdminControl::allowed($key)) {
        flash('err', 'This action is turned off by the admin right now.');
        redirect($backUrl);
    }
}
function admin_json_gate(string $key): void {
    if (!AdminControl::allowed($key)) {
        http_response_code(403);
        header('Content-Type: application/json');
        echo json_encode(['ok' => false, 'error' => 'Turned off by the admin.']);
        exit;
    }
}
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
/**
 * Download a remote cover image (the Apify fetch's thumbnail URL) into
 * storage/uploads/ so the board hero shows the REAL thumbnail instead
 * of the grey placeholder. Returns the stored relative path, or null on
 * ANY failure (bad URL, HTTP error, not an image, too big) — the caller
 * then keeps the placeholder; a thumbnail is never invented or faked.
 * The file is validated as a real image before it is kept.
 */
// Thumbnail downloads + first-frame extraction live in
// ThumbnailStore (src/ThumbnailStore.php) — the fetch route below
// calls it, and the PHP suite tests it directly.

// fix248 speed: GET page/API par session lock FORAN release.
// Pehle lock poori request (handler ki saari queries + render) tak
// rehta tha: idle prefetch chain ki har request agli tap wali
// request ko queue mein rok deti thi - Profile/thumbnail/More
// insights tap par page seconds baad khulta tha. Ab auth restore +
// CSRF token + flash drain ke baad lock chhod dete hain, saari
// requests parallel chalti hain. Jin GET routes ko session WRITE
// chahiye (fetch review, editor, login/setup/logout) woh pehle
// jaisay hi rehte hain. Loading screen/skeleton bilkul untouched.
if ($method === 'GET' && session_status() === PHP_SESSION_ACTIVE
    && (($_GET['mode'] ?? '') !== 'edit')
    && !in_array($path, ['/boards/new', '/login', '/setup', '/admin/login', '/logout'], true)
    && !str_starts_with($path, '/profiles/fetch')) {
    try {
        if (empty($_SESSION['uid'])) Auth::user(); // remember-token restore pehle
        Csrf::token(); // token persist ho jaye, phir lock release
        flashes(); // drain static mein, layout wahi list dikhayega
        session_write_close();
    } catch (Throwable) { /* lock reh jaye to purana behaviour */ }
}

// ---------- Public routes ----------
if ($path === '/manifest.webmanifest') {
    // fix261: splash-only device variants. Launcher icons (192/320)
    // bilkul locked; sirf 512 splash icon Redmi 12 par bara ratio
    // leta hai. Samsung A32/default current exact chota splash.
    $device = (string)($_GET['device'] ?? '');
    if ($device === '') {
        $ua = (string)($_SERVER['HTTP_USER_AGENT'] ?? '');
        $model = (string)($_SERVER['HTTP_SEC_CH_UA_MODEL'] ?? '');
        $hint = $ua . ' ' . $model;
        if (preg_match('/Redmi\\s*12|23053RN02/i', $hint)) $device = 'redmi12';
        elseif (preg_match('/SM-A32[56]|Galaxy\\s*A32/i', $hint)) $device = 'samsung-a32';
    }
    $manifest = json_decode((string)file_get_contents(__DIR__ . '/manifest.webmanifest'), true);
    if ($device === 'redmi12' && is_array($manifest)) {
        foreach ($manifest['icons'] as &$icon) {
            if (($icon['sizes'] ?? '') === '512x512') $icon['src'] = '/app-icons/icon-splash-redmi12-512-v344.png';
        }
        unset($icon);
    }
    header('Content-Type: application/manifest+json');
    header('Cache-Control: no-cache');
    header('Vary: User-Agent, Sec-CH-UA-Model');
    echo json_encode($manifest, JSON_UNESCAPED_SLASHES);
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

// Stored uploads (thumbnails + videos) live in storage/uploads/ —
// OUTSIDE the public/ document root, so /storage/uploads/... would
// 404 without this route (the broken hero thumbnail on the live board:
// the cover file WAS on disk, but its URL never resolved — Apache
// rewrote it to the front controller and no route served it). Served
// here with the right content type. Names are unguessable random hex,
// and the route is signed-in-only (board pages are behind auth too).
// p9corr: the same route also serves storage/profile-videos/ — the
// on-demand tap-to-play downloads, kept OUT of uploads/ so they never
// bloat the GitHub backup snapshot (uploads/ is snapshotted).
if (str_starts_with($path, '/storage/uploads/') || str_starts_with($path, '/storage/profile-videos/')) {
    $isPv = str_starts_with($path, '/storage/profile-videos/');
    $prefix = $isPv ? '/storage/profile-videos/' : '/storage/uploads/';
    $name = substr($path, strlen($prefix));
    $ext = strtolower(pathinfo($name, PATHINFO_EXTENSION));
    $mime = match ($ext) {
        'jpg', 'jpeg' => 'image/jpeg', 'png' => 'image/png', 'webp' => 'image/webp', 'gif' => 'image/gif',
        'mp4' => 'video/mp4', 'webm' => 'video/webm', 'mov' => 'video/quicktime',
        default => null,
    };
    if ($mime === null || !preg_match('#^[A-Za-z0-9._-]+$#', $name) || str_contains($name, '..')) { http_response_code(404); exit; }
    if (!Auth::user()) { http_response_code(404); exit; }
    $file = APP_ROOT . ($isPv ? '/storage/profile-videos/' : '/storage/uploads/') . $name;
    if (!is_file($file)) { http_response_code(404); exit; }
    // Long cache + ETag/Last-Modified: files never change in place
    // (new uploads get new random names), so repeat loads — tab
    // switches, editor re-opens, the /boards list — come from the
    // browser cache instantly instead of re-fetching (REMAINING 2:
    // the first paint was slow because every load re-downloaded the
    // file behind the session lock). 304 when the browser already has
    // it. private because uploads are signed-in-only.
    $mtime = filemtime($file);
    $etag = '"' . md5($name . ':' . $mtime . ':' . filesize($file)) . '"';
    header('Content-Type: ' . $mime);
    header('Content-Length: ' . filesize($file));
    header('Cache-Control: private, max-age=31536000, immutable');
    header('Last-Modified: ' . gmdate('D, d M Y H:i:s', $mtime) . ' GMT');
    header('ETag: ' . $etag);
    $ifNone = $_SERVER['HTTP_IF_NONE_MATCH'] ?? '';
    $ifMod = $_SERVER['HTTP_IF_MODIFIED_SINCE'] ?? '';
    if ($ifNone !== '' && trim($ifNone) === $etag) { http_response_code(304); exit; }
    if ($ifMod !== '' && strtotime($ifMod) >= $mtime) { http_response_code(304); exit; }
    // Round 14: HTTP Range support — without it a browser cannot SEEK
    // a stored video at all: Chrome only seeks inside buffered data,
    // and for a WebM/MP4 whose index is not at the front the seekable
    // range is [0,0], so every drag-seek (board Retention/Likes AND
    // the review preview) silently clamped back to 0 and the scrubber
    // snapped back. A Range request gets a 206 with just that slice;
    // an unsatisfiable range gets 416. Multi-range is not served
    // (browsers use single ranges for video) — it falls back to 200.
    $size = filesize($file);
    header('Accept-Ranges: bytes');
    $range = $_SERVER['HTTP_RANGE'] ?? '';
    if (preg_match('/^bytes=(\d*)-(\d*)$/', trim($range), $m) && ($m[1] !== '' || $m[2] !== '')) {
        if ($m[1] === '') {
            $start = max(0, $size - (int) $m[2]);
            $end = $size - 1;
        } else {
            $start = (int) $m[1];
            $end = $m[2] === '' ? $size - 1 : min((int) $m[2], $size - 1);
        }
        if ($start > $end || $start >= $size) {
            http_response_code(416);
            header('Content-Range: bytes */' . $size);
            header('Content-Length: 0');
            exit;
        }
        $length = $end - $start + 1;
        http_response_code(206);
        header('Content-Range: bytes ' . $start . '-' . $end . '/' . $size);
        header('Content-Length: ' . $length);
        $fh = fopen($file, 'rb');
        if ($fh === false) { http_response_code(500); exit; }
        fseek($fh, $start);
        stream_copy_to_stream($fh, fopen('php://output', 'wb'), $length);
        fclose($fh);
        exit;
    }
    readfile($file);
    exit;
}

if ($path === '/setup') {
    // Bootstrap is open only while NO active access key exists — a
    // pre-existing DB with users but no keys can still bootstrap.
    $keyCount = 0;
    if (Database::tableExists('access_keys')) {
        $keyCount = AccessKeys::countActive();
    }
    if ($keyCount > 0) redirect('/login');
    if ($method === 'POST') {
        Csrf::requireValid();
        $name = trim($_POST['name'] ?? '');
        $email = trim($_POST['email'] ?? '');
        $mode = ($_POST['key_mode'] ?? 'random') === 'manual' ? 'manual' : 'random';
        $manual = trim($_POST['manual_key'] ?? '');
        if ($name === '' || ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL))) {
            View::render('auth/setup', ['error' => 'Enter a display name and, if given, a valid email.'], 'Set up');
            exit;
        }
        $pdo = Database::pdo();
        $wsRow = $pdo->query('SELECT id FROM workspaces ORDER BY id LIMIT 1')->fetch();
        if ($wsRow) {
            $wid = (int)$wsRow['id'];
        } else {
            $pdo->prepare("INSERT INTO workspaces (name, slug, timezone) VALUES ('Studio','studio',?)")
                ->execute([APP_TZ]);
            $wid = (int)$pdo->lastInsertId();
        }
        try {
            $created = AccessKeys::createKey($wid, null, $name, $email, 'owner', $mode, $mode === 'manual' ? $manual : null);
        } catch (Throwable $e) {
            View::render('auth/setup', ['error' => $e->getMessage()], 'Set up');
            exit;
        }
        Audit::log($wid, $created['user_id'], 'key.create', 'access_key', $created['id'],
            'owner key created for ' . $name . ' (prefix ' . $created['prefix'] . ')');
        // Sign the owner in with the new key, then show the key ONCE —
        // do not redirect straight to the dashboard and lose it.
        Auth::loginByKey($created['key']);
        View::render('auth/key_created', [
            'key' => $created['key'], 'holder_name' => $name, 'holder_email' => $email,
            'role' => 'owner', 'continue_url' => '/home?tab=foryou', 'continue_label' => 'Continue',
        ], 'Your access key');
    }
    View::render('auth/setup', [], 'Set up');
    exit;
}

if ($path === '/login') {
    if ($method === 'GET') DailyHomeService::maybeSpawnFromKeepalive(); // fix270 keepalive clock 06-08 PKT
    if (Auth::user()) redirect('/home?tab=foryou');
    $error = null;
    if ($method === 'POST') {
        Csrf::requireValid();
        $error = Auth::loginByKey(trim($_POST['key'] ?? ''));
        if ($error === null) redirect('/home?tab=foryou');
    }
    View::render('auth/login', ['error' => $error], 'Studio sign in');
    exit;
}

if ($path === '/logout') {
    Auth::logout();
    redirect('/login');
}

// fix198: Inbox search icon -> Admin login (email + password).
// Credentials owner/admin Control Centre mein set karte hain; password
// sirf hash mein save hota hai. Set na hon to page saaf batata hai.
if ($path === '/admin/login') {
    if (Auth::user() && Auth::isAdmin()) redirect('/admin');
    $error = null;
    if ($method === 'POST') {
        Csrf::requireValid();
        $email = trim((string)($_POST['email'] ?? ''));
        $ip = $_SERVER['REMOTE_ADDR'] ?? '';
        $attemptKey = 'admin:' . substr(hash('sha256', strtolower($email)), 0, 16);
        $st = Database::pdo()->prepare(
            "SELECT COUNT(*) FROM login_attempts WHERE email=? AND ip=? AND success=0
             AND attempted_at >= datetime('now','-15 minutes')");
        $st->execute([$attemptKey, $ip]);
        if ((int)$st->fetchColumn() >= 5) {
            $error = 'Too many failed attempts. Please wait 15 minutes.';
        } else {
            $ok = AdminControl::verifyAdminLogin($email, (string)($_POST['password'] ?? ''));
            Database::pdo()->prepare('INSERT INTO login_attempts (email, ip, success) VALUES (?,?,?)')
                ->execute([$attemptKey, $ip, $ok ? 1 : 0]);
            if ($ok) {
                Auth::loginAsUser($ok['uid'], $ok['wid']);
                Audit::log($ok['wid'], $ok['uid'], 'admin.login', 'settings', null,
                    'Admin email/password login');
                redirect('/admin');
            }
            $error = AdminControl::adminLoginConfigured()
                ? 'Invalid email or password. Please try again.'
                : 'Admin email/password abhi set nahi hai. Pehle access key se login karke Admin Panel > Control Centre mein set karein.';
        }
    }
    View::render('admin/login', ['error' => $error,
        'configured' => AdminControl::adminLoginConfigured()], 'Admin login');
    exit;
}

// ---------- Authenticated routes ----------
$user = Auth::requireAuth();
$wid = Auth::workspaceId();
if (!$wid) { http_response_code(403); echo 'Your account has no workspace. Contact the workspace owner.'; exit; }
$ws = Database::pdo()->query('SELECT * FROM workspaces WHERE id=' . (int)$wid)->fetch();
// fix341: is request mein Apify/Gemini pehle is user ki apni added
// key use karein (ho to), warna system settings/env — purana order.
UserApiKeys::useContext((int)$wid, (int)$user['id'], Auth::role()); // fix353: non-owner strict own-only

// fix198: maintenance mode — user panel band, Studio Panel/settings
// aur admin hamesha khule taake admin wapas ON kar sake.
if (AdminControl::enabled('maintenance_mode') && !Auth::isAdmin()
    && !in_array($path, ['/dashboard', '/settings', '/settings/profile', '/settings/theme', '/logout'], true)
    && !str_starts_with($path, '/admin')) {
    admin_blocked_page(AdminControl::text('maintenance_message'));
}

if (AdminControl::workspaceDisabled($wid) && !Auth::isAdmin() && !str_starts_with($path, '/admin') && $path !== '/logout') {
    admin_blocked_page('This workspace is disabled by the admin right now.');
}
if ($path === '/') $path = '/home'; // fix177: root par redirect nahi (dusri navigation = Chrome loading line splash par) - Home seedha yahin serve, Studio Panel sirf calendar icon se
if ($path === '/api/permanent-videos' && $method === 'GET') {
    FeedService::ensureAlwaysReady($wid, (int)$user['id']); // fix239
    FeedWarmupService::maybeRequestWarmup($wid);
    header('Content-Type: application/json');
    header('Cache-Control: no-store');
    echo json_encode(['ok' => true] + FeedWarmupService::permanentVideoUrls($wid));
    exit;
}
if ($path === '/api/auto-fill-graph' && $method === 'POST') {
    Auth::requireRole(['owner', 'admin', 'editor']);
    $body = json_decode((string)file_get_contents('php://input'), true);
    header('Content-Type: application/json'); header('Cache-Control: no-store');
    if (!is_array($body) || !Csrf::check($body['csrf'] ?? null)) {
        http_response_code(419); echo json_encode(['ok'=>false,'error'=>'csrf']); exit;
    }
    $kind = preg_replace('/[^a-z0-9_]/', '', strtolower((string)($body['kind'] ?? 'series')));
    $points = [];
    foreach (array_slice(is_array($body['points'] ?? null) ? $body['points'] : [], 0, 60) as $p) {
        if (is_array($p)) $points[] = ['label'=>substr(trim((string)($p['label'] ?? '')),0,40),
            'value'=>substr(trim((string)($p['value'] ?? '')),0,30)];
    }
    $context = [];
    foreach (array_slice(is_array($body['context'] ?? null) ? $body['context'] : [], 0, 20, true) as $k=>$v) {
        if (is_scalar($v)) $context[substr((string)$k,0,40)] = substr((string)$v,0,120);
    }
    $r = GeminiClient::autoFillGraph($kind ?: 'series', $points, $context);
    echo json_encode(['ok'=>true,'source'=>$r['source'],'points'=>$r['points']]);
    exit;
}
if ($path === '/dashboard') {
    admin_gate('dashboard_enabled', 'Studio Panel');
    $counts = BoardService::counts($wid);
    $recent = BoardService::list($wid, '', '', 1, 5)['rows'];
    View::render('dashboard', ['counts' => $counts, 'recent' => $recent, 'active' => 'overview', 'workspace' => $ws, 'announcement' => AdminControl::enabled('announcement_enabled') ? AdminControl::text('announcement_text') : ''], 'Studio dashboard');
    exit;
}

if ($path === '/boards' && $method === 'GET') {
    admin_gate('boards_enabled', 'Video analysis boards');
    $q = trim($_GET['q'] ?? '');
    $source = $_GET['source'] ?? '';
    if (!in_array($source, ['', 'manual', 'csv', 'demo', 'integration'], true)) $source = '';
    $page = max(1, (int)($_GET['page'] ?? 1));
    $list = BoardService::list($wid, $q, $source, $page);
    View::render('boards/index', ['list' => $list, 'q' => $q, 'source' => $source, 'active' => 'analytics'], 'Saved analytics');
    exit;
}

if ($path === '/boards/new' && $method === 'GET') {
    admin_gate('boards_enabled', 'Video analysis boards');
    Auth::requireRole(['owner', 'admin', 'editor']);
    // Post-fetch review (link mode): a successful fetch leaves the
    // review here until the user fills average watch time and generates,
    // or reviews it in the full form. Errors from a failed Generate are
    // shown with the review and then cleared.
    $reviewErrs = $_SESSION['fetch_review_errors'] ?? [];
    unset($_SESSION['fetch_review_errors']);
    // fix36: the background fetch job (if any) — the view polls its
    // status and shows the spinner + progress; the review card +
    // Generate button render ONLY when the job is complete. The job
    // id comes from ?job= (the fetch POST redirects there) or the
    // session (a refresh keeps the same job). A stale 'running' job
    // is swept first so a dead worker shows failed, not a spinner.
    $jobId = (int)($_GET['job'] ?? $_SESSION['profile_job_id'] ?? 0);
    $jobStatus = null;
    $profileReview = $_SESSION['profile_review'] ?? null;
    if ($jobId > 0) {
        FetchJobService::sweepStale($wid);
        $job = FetchJobService::find($wid, $jobId);
        if ($job !== null) {
            $jobStatus = FetchJobService::publicStatus($job);
            if ($job['status'] === 'failed') {
                // fix64 (fix63 audit) — a failed job must never stick
                // in the session: the session key is set on every
                // fetch POST and was never cleared on failure, so
                // every later visit to /boards/new (no ?job=) rendered
                // the old failure banner with no timestamp, looking
                // like a fresh failure. The banner still renders
                // once, from ?job= (the fetch POST redirects there),
                // now with the failure time — clearing the session
                // only affects later visits.
                unset($_SESSION['profile_job_id']);
            }
            if ($job['status'] === 'complete' && is_array($job['review'] ?? null)) {
                $profileReview = $job['review'];
            } elseif (in_array($job['status'], ['queued', 'running'], true)) {
                // The job is not done — its review (if any) must not
                // render, or Generate would appear before the videos
                // are downloaded.
                $profileReview = null;
            }
        } else {
            $jobId = 0;
            unset($_SESSION['profile_job_id']);
        }
    }
    View::render('boards/new', ['active' => 'analytics', 'review' => $_SESSION['fetch_review'] ?? null,
        'reviewErrors' => $reviewErrs,
        // Profile Step 1 (additive): the profile fetch leaves its review
        // in a SEPARATE session key so the video review is untouched.
        'profileReview' => $profileReview,
        'profileJobId' => $jobId,
        'profileJobStatus' => $jobStatus,
        'profileTab' => ($_GET['tab'] ?? '') === 'profile' || isset($_SESSION['profile_review']) || $jobId > 0], 'Generate TikTok analytics');
    exit;
}

if ($path === '/boards' && $method === 'POST') {
    admin_action_gate('generate_enabled', '/boards');
    Auth::requireRole(['owner', 'admin', 'editor']);
    Csrf::requireValid();
    try {
        $title = trim($_POST['title'] ?? '');
        if ($title === '') throw new RuntimeException('Video title is required.');
        // Full manual entry: parse the whole form (basic metrics + all
        // Phase 2 sections) and validate it like Editor Mode does. On
        // failure the form is re-rendered with the errors and the user's
        // input — NOTHING is saved.
        $input = BoardService::parseCreateForm($_POST);
        $errs = BoardService::validateAnalysis($input, null);
        $norm = BoardService::normalizeForCreate($input);
        // Round 23: the Generate gate + the source for the full form
        // when a fetch review is in session ("Review in form"). The
        // link-tab review already gates Generate on average watch
        // time; the form had no gate, so a board was created with
        // Average watch time "Not available" (loop test 22) — and the
        // form always recorded "Manual entry", so the archive badge
        // and the Inspiration footer never showed the Apify fetch.
        // Pure manual entry (no review) is neither gated nor re-sourced.
        $fromReview = isset($_SESSION['fetch_review']);
        $errs = array_merge($errs, BoardService::validateFormGenerateGate($norm, $fromReview));
        if ($errs) {
            View::render('boards/new', ['active' => 'analytics', 'errors' => $errs, 'oldInput' => $input,
                'review' => $_SESSION['fetch_review'] ?? null], 'Generate TikTok analytics');
            exit;
        }
        $gen = $_POST['generate'] ?? 'exact';
        $mode = in_array($gen, ['exact', 'ai', 'graphs'], true) ? $gen : 'exact';
        $thumb = store_upload('thumbnail', ['image/jpeg', 'image/png', 'image/webp', 'image/gif'], 5 * 1024 * 1024);
        $video = store_upload('video', ['video/mp4', 'video/webm', 'video/quicktime'], 50 * 1024 * 1024);
        $res = BoardService::createFromForm($wid, (int)$user['id'], $norm, $mode, null, $fromReview ? 'integration' : 'manual', (string)($thumb ?? ''));
        $id = $res['id'];
        // Fetched thumbnail carried over from "Review in form": the
        // review downloaded the cover before any board existed; keep it
        // when the user did not upload one here. Strict shape check —
        // the value came from a hidden field, never trust it blindly.
        // The real stored shape is storage/uploads/thumb_0_<hex>.<ext>
        // (ThumbnailStore::storeBytes, underscore — round 22 fixed a
        // dash here that never matched a real stored name, so the
        // carry-over silently dropped the fetched thumbnail); the file
        // must exist on disk.
        $reviewThumb = (string)($_POST['review_thumbnail_path'] ?? '');
        if (!$thumb && $reviewThumb !== '' && preg_match('#^storage/uploads/thumb_0_[a-f0-9]+\.(jpg|png|webp|gif)$#', $reviewThumb)
            && is_file(APP_ROOT . '/' . $reviewThumb)) {
            $thumb = $reviewThumb;
        }
        // Downloaded playable video carried over from "Review in form":
        // same strict shape check as the thumbnail (video_0_<hex>.<ext>,
        // underscore — same round-22 dash fix; YtDlpDownload and
        // MediaDownload both name files video_<id>_<hex>.<ext>),
        // file must exist. The user's own upload wins when given.
        $reviewVideo = (string)($_POST['review_video_path'] ?? '');
        if (!$video && $reviewVideo !== '' && preg_match('#^storage/uploads/video_0_[a-f0-9]+\.(mp4|webm|mov)$#', $reviewVideo)
            && is_file(APP_ROOT . '/' . $reviewVideo)) {
            $video = $reviewVideo;
        }
        if ($thumb || $video) {
            Database::pdo()->prepare('UPDATE analytics_boards SET thumbnail_path=?, video_path=? WHERE id=?')
                ->execute([$thumb ?? '', $video ?? '', $id]);
            // Round 19: store the video's real dimensions with the
            // path (same probe as the fetch route) for the players'
            // aspect ratio.
            if ($video !== '') {
                $vd = VideoDims::probePath($video);
                if ($vd !== null) {
                    Database::pdo()->prepare('UPDATE analytics_boards SET video_width=?, video_height=? WHERE id=?')
                        ->execute([$vd[0], $vd[1], $id]);
                }
            }
        }
        // "Review in form" path (REMAINING 1): when the download failed
        // but the fetch returned a CDN preview URL, keep it in the
        // session for this board — Retention/Likes play it while the
        // session lives, exactly like the direct Generate path does.
        // (Without this, a board created via Review in form never got
        // the hotlink fallback at all.) A stored video always wins on
        // the board itself, so this only matters when there is none.
        // Zero-bug loop round 5: ALSO persist it on the board (like
        // createFromReview does) so the player survives a fresh load
        // after the session is gone.
        $reviewForPreview = $_SESSION['fetch_review'] ?? null;
        if (is_array($reviewForPreview) && ($reviewForPreview['video_preview_url'] ?? '') !== '' && !$video) {
            $_SESSION['board_preview'][$id] = $reviewForPreview['video_preview_url'];
            Database::pdo()->prepare('UPDATE analytics_boards SET video_preview_url=? WHERE id=?')
                ->execute([(string)$reviewForPreview['video_preview_url'], $id]);
            // Round 6: log the column store (host only) — the live log
            // showed only the session stash, never the DB write.
            error_log('Insight Studio fetch: video_preview_url stored on board ' . $id
                . ' (host ' . (string)(parse_url((string)$reviewForPreview['video_preview_url'], PHP_URL_HOST) ?? '?') . ').');
        }
        unset($_SESSION['fetch_review'], $_SESSION['fetch_review_errors']);
        $aiNote = '';
        if ($res['ai_notes']) {
            $src = $res['ai_source'] ?? 'none';
            $who = $src === 'gemini' ? 'Gemini'
                : ($src === 'local-failed' ? 'local starter formulas (Gemini failed, so the local starter was used)'
                : 'local starter formulas (no Gemini key set — add one in Admin Panel → Gemini settings to use Gemini)');
            $aiNote = ' ' . ($mode === 'graphs' ? 'Generate Graphs' : 'Generate AI') . ' built '
                . implode(' + ', $res['ai_notes']) . ' with ' . $who
                . ' — AI starter data to verify in Editor Mode, never TikTok-verified.';
        }
        Audit::log($wid, (int)$user['id'], 'board.create', 'board', $id,
            ($fromReview ? 'link fetch + review in form; ' : 'manual entry; ') . 'country preset: ' . ($input['country_preset'] ?? 'Tier 1 mostly') . ' (label only — no data generated)' . $aiNote);
        if ($res['ai_notes']) {
            flash('ok', 'Board saved.' . $aiNote . ' Open Editor Mode (TikTok Studio button) and correct any point from your real record.');
        } else {
            flash('ok', $fromReview
                ? 'Board saved from the fetched video (Apify fetch). Open Editor Mode (TikTok Studio button) and correct any value from your real record.'
                : 'Board saved as Manual entry — your own record, not verified by TikTok.');
        }
        // Group totals that don't add to ~100% are a WARNING, not a
        // block (see BoardService::validateWarnings) — shown here so the
        // user sees them, without stopping the save.
        $warns = BoardService::validateWarnings($input);
        if ($warns) flash('warn', 'Saved, but please check: ' . implode(' ', $warns));
        redirect('/boards/' . $id);
    } catch (Throwable $e) {
        flash('err', $e->getMessage());
        redirect('/boards/new');
    }
}

if ($path === '/boards/fetch' && $method === 'POST') {
    admin_action_gate('fetch_enabled', '/boards/new');
    Auth::requireRole(['owner', 'admin', 'editor']);
    Csrf::requireValid();
    // fix353: single-video fetch bhi apni keys se hi — non-owner ne
    // dono keys add na ki hon to owner credits par fetch nahi hoga.
    $keyErr = UserApiKeys::requiredError((int)$wid, (int)$user['id'], Auth::role());
    if ($keyErr !== null) { flash('err', $keyErr); redirect('/boards/new'); }
    $url = trim($_POST['tiktok_url'] ?? '');
    $res = (new TikTokApifyProvider())->fetchPost($url);
    if (!$res['ok']) {
        unset($_SESSION['fetch_review'], $_SESSION['fetch_review_errors']);
        $msg = $res['error'] === 'not_configured'
            ? 'TikTok link fetch is not configured. Set the key in Admin Panel → Apify settings, or as APIFY_API_KEY / APIFY_ACTOR_ID environment variables.'
            : 'Fetch failed: ' . $res['error'];
        flash('err', $msg);
        redirect('/boards/new');
    }
    $d = $res['data'];
    // Post-fetch REVIEW (friend-site flow): do NOT create the board yet.
    // The user reviews the fetched public details on the Create page,
    // fills the one value the fetch cannot provide (average watch time),
    // then Generate creates the board. The cover is downloaded now (id 0
    // — no board exists yet) so the review and the board keep the real
    // thumbnail; the grey placeholder is used only when it fails.
    $thumb = '';
    if (!empty($d['thumbnail_url'])) {
        $thumb = ThumbnailStore::fetchToStorage((string)$d['thumbnail_url'], 0) ?? '';
    }
    // Playable preview, downloaded server-side: the friend's site
    // plays the same video because it downloads it to its own
    // storage; our hotlink of the expiring CDN URL kept failing in
    // the live player. Attempt order (PreviewDownload::fetch):
    //   (a) yt-dlp from the TikTok link itself — the free route the
    //       user approved: it resolves the short link and downloads
    //       the real MP4, no Apify URL needed;
    //   (b) direct CDN download of each Apify preview URL;
    //   (c) the review falls back to the CDN hotlink;
    //   (d) thumbnail-only + the honest note, never a dead player.
    // A missing binary or any failure degrades cleanly to the next
    // step. Failure modes are logged distinctly inside the chain
    // (host only, never the URL — expiring CDN credentials).
    $dl = PreviewDownload::fetch($url, $d['video_preview_urls'] ?? [], 0);
    $videoPath = (string)($dl['path'] ?? '');
    // Round 22: the hero thumbnail must be the video's TRUE first
    // frame (t=0). The actor cover downloaded above is TikTok's chosen
    // cover, which for this video is the ~1s captioned frame — the
    // players and the fetch preview show t=0, so the hero must too.
    // Extract t=0 from the downloaded video when there is one; on any
    // failure keep the actor cover (never a dead thumbnail). The
    // replaced cover file is removed so storage does not fill with
    // orphaned thumbs (ephemeral on Render Free, but tidy anyway).
    if ($videoPath !== '') {
        $frame = ThumbnailStore::extractFirstFrame($videoPath, 0);
        if ($frame !== null) {
            if ($thumb !== '' && $thumb !== $frame && str_starts_with($thumb, 'storage/uploads/thumb_0_')) {
                @unlink(APP_ROOT . '/' . $thumb);
            }
            $thumb = $frame;
        }
    }
    // Round 19: the downloaded video's real dimensions (ffprobe on
    // the stored file — cheap, local) ride along in the review so the
    // board stores them and the players render in the video's own
    // aspect ratio. A failed probe degrades to the thumbnail fallback
    // at render time, never to an error.
    $videoDims = $videoPath !== '' ? VideoDims::probePath($videoPath) : null;
    $_SESSION['fetch_review'] = BoardService::reviewFromFetch($d, $url, $thumb, $videoPath, $videoDims);
    redirect('/boards/new');
}

// Generate from the post-fetch review screen: average watch time (the
// one required value the fetch cannot provide) + optional new
// followers. The board is created with the fetched public fields +
// the entered values, and every section the fetch could not provide
// is auto-filled with placeholder values (provenance 'temporary') —
// the board shows the small Draft pill until each one is corrected in
// Editor Mode from the user's own TikTok Studio record.
if ($path === '/boards/fetch/generate' && $method === 'POST') {
    admin_action_gate('generate_enabled', '/boards/new');
    Auth::requireRole(['owner', 'admin', 'editor']);
    Csrf::requireValid();
    $review = $_SESSION['fetch_review'] ?? null;
    if (!$review) { flash('err', 'No fetched video to generate from — fetch a TikTok link first.'); redirect('/boards/new'); }
    $errs = BoardService::validateReviewGenerate($review, $_POST['avg_watch_time_s'] ?? null, $_POST['new_followers'] ?? null);
    if ($errs) {
        $_SESSION['fetch_review_errors'] = $errs;
        redirect('/boards/new');
    }
    $id = BoardService::createFromReview($wid, (int)$user['id'], $review,
        (float)$_POST['avg_watch_time_s'], $_POST['new_followers'] ?? null);
    unset($_SESSION['fetch_review'], $_SESSION['fetch_review_errors']);
    // The expiring playable preview link is kept in the session for the
    // board's Retention/Likes cards AND persisted on the board by
    // createFromReview when no downloaded video exists (zero-bug loop
    // round 5) — the session stash is only a fallback for boards made
    // before the column existed.
    if (($review['video_preview_url'] ?? '') !== '') {
        $_SESSION['board_preview'][$id] = $review['video_preview_url'];
        error_log('Insight Studio fetch: preview stashed in session for board ' . $id
            . ' (field: ' . ($review['video_preview_field'] ?? 'unknown') . ')');
    }
    Audit::log($wid, (int)$user['id'], 'board.create', 'board', $id,
        'link fetch + review; average watch time entered by user from their own record');
    flash('ok', 'Board saved from the fetched video. Sections the fetch cannot provide are filled with placeholder values — open Editor Mode and replace them with your real TikTok Studio numbers (Draft pill clears as you correct each one).');
    redirect('/boards/' . $id);
}

// ---------- Profile Analytics — Step 1 (NEW, additive) ----------
// Whole-profile system, separate from the single-video boards. The
// fix36 (2026-12-08): background fetch job with visible progress.
// The old handler fetched synchronously (set_time_limit 300, up to
// 5 min on a blank page) and Generate appeared with NO videos
// downloaded — first playback then downloaded on demand (slow). Now:
// the POST creates a job, spawns a detached worker
// (bin/fetch-worker.php) that downloads the top 10 videos' files
// (fix66 — all 25 videos' details are fetched, the lower 15 load on
// demand) before Generate, and redirects to /boards/new?tab=profile&job=<id> where
// the UI polls GET /profiles/fetch/status?job=<id> (spinner +
// progress) and shows Generate ONLY when the job is complete. If the
// worker cannot be spawned (exec unavailable), the job runs
// synchronously in this request — the old behaviour — and the review
// lands in the job row (never in $_SESSION['profile_review'] anymore,
// so a half-fetched session cannot produce a Generate button).
// fix341: apni Apify/Gemini key add/change (Fetch new profile popup
// ke key cards). Value sirf save hoti hai — response mein sirf
// Added/Not added status, value/masked kabhi wapas nahi, audit mein
// sirf provider ka naam.
if ($path === '/profiles/api-keys' && $method === 'POST') {
    Auth::requireRole(['owner', 'admin', 'editor']);
    header('Content-Type: application/json');
    header('Cache-Control: no-store');
    if (!Csrf::check($_POST['csrf'] ?? null)) {
        http_response_code(419); echo json_encode(['ok' => false, 'error' => 'Session purana ho gaya — page dobara khol kar try karein.']); exit;
    }
    $provider = (string)($_POST['provider'] ?? '');
    $wasAdded = UserApiKeys::status((int)$wid, (int)$user['id'])[$provider] ?? false;
    try {
        UserApiKeys::set((int)$wid, (int)$user['id'], $provider, (string)($_POST['api_key'] ?? ''));
    } catch (InvalidArgumentException $e) {
        http_response_code(422); echo json_encode(['ok' => false, 'error' => $e->getMessage()]); exit;
    }
    Audit::log($wid, (int)$user['id'], $wasAdded ? 'api_key.change' : 'api_key.add', 'api_key', null,
        ($provider === 'apify' ? 'Apify' : 'Gemini') . ' API key ' . ($wasAdded ? 'changed' : 'added') . ' by user (value never recorded)');
    echo json_encode(['ok' => true, 'status' => UserApiKeys::status((int)$wid, (int)$user['id'])]);
    exit;
}

if ($path === '/profiles/fetch' && $method === 'POST') {
    admin_action_gate('fetch_enabled', '/boards/new?tab=profile');
    Auth::requireRole(['owner', 'admin', 'editor']);
    Csrf::requireValid();
    $input = trim($_POST['profile_url'] ?? '') !== '' ? trim((string)$_POST['profile_url']) : trim((string)($_POST['profile_username'] ?? ''));
    $ajax = ($_POST['ajax'] ?? '') === '1';
    if ($input === '') {
        unset($_SESSION['profile_review']);
        if ($ajax) { header('Content-Type: application/json'); echo json_encode(['ok' => false, 'error' => 'Enter a TikTok username or profile link first.']); exit; }
        flash('err', 'Enter a TikTok username or profile link first.');
        redirect('/boards/new?tab=profile');
    }
    // fix341: nayi access key walay (editor) ke liye apni Apify +
    // Gemini dono keys lazmi — owner/admin system keys par chalte
    // hain. Refresh data bhi yahi route hai, gate dono par hai.
    $keyErr = UserApiKeys::requiredError((int)$wid, (int)$user['id'], Auth::role());
    if ($keyErr !== null) {
        if ($ajax) { header('Content-Type: application/json'); echo json_encode(['ok' => false, 'error' => $keyErr, 'api_keys_required' => true]); exit; }
        flash('err', $keyErr);
        redirect('/boards/new?tab=profile');
    }
    $username = ApifyClient::profileUsername($input);
    if (!ApifyClient::configured()) {
        // Fail fast and HONESTLY — a job that would fail in the
        // worker anyway, but the user sees the reason now instead of
        // watching a spinner die.
        if ($ajax) { header('Content-Type: application/json'); echo json_encode(['ok' => false, 'error' => FetchJobService::errorMessage('not_configured')]); exit; }
        flash('err', FetchJobService::errorMessage('not_configured'));
        redirect('/boards/new?tab=profile');
    }
    $jobId = FetchJobService::create($wid, (int)$user['id'], $username, $input);
    $_SESSION['profile_job_id'] = $jobId;
    if ($ajax) {
        if (!FetchJobService::spawnWorker($jobId)) FetchJobService::runJob($jobId);
        header('Content-Type: application/json'); echo json_encode(['ok' => true, 'job_id' => $jobId]); exit;
    }
    if (!FetchJobService::spawnWorker($jobId)) {
        // exec() unavailable: run in this request (the old
        // synchronous behaviour). The job row still carries the
        // review, so the UI path is identical.
        FetchJobService::runJob($jobId);
    }
    redirect('/boards/new?tab=profile&job=' . $jobId);
}

// fix36: the fetch-job status the new.php spinner polls (every ~3s).
// Sweeps stale jobs first so a dead worker reports failed instead of
// spinning forever. The review is never exposed here — Generate is
// gated on the job row itself.
if ($path === '/profiles/fetch/status' && $method === 'GET') {
    Auth::requireRole(['owner', 'admin', 'editor']);
    FetchJobService::sweepStale($wid);
    $job = FetchJobService::find($wid, (int)($_GET['job'] ?? 0));
    if ($job === null) {
        http_response_code(404);
        header('Content-Type: application/json');
        echo json_encode(['ok' => false, 'error' => 'not_found']);
        exit;
    }
    header('Content-Type: application/json');
    echo json_encode(['ok' => true] + FetchJobService::publicStatus($job));
    exit;
}

// Generate the profile from the reviewed fetch. Missing fields are
// filled with random TEMPORARY data (ProfileService::tempFill) and the
// page shows a Temporary pill until each is corrected in Edit Mode.
if ($path === '/profiles/generate' && $method === 'POST') {
    admin_action_gate('generate_enabled', '/boards/new?tab=profile');
    Auth::requireRole(['owner', 'admin', 'editor']);
    Csrf::requireValid();
    // fix36: Generate reads the COMPLETED job's review first — the
    // review only exists on the job row when the job is complete, so
    // Generate cannot run before the fetch completes (all 25
    // videos' details fetched + the latest 10 videos' files
    // downloaded — fix66). The
    // old session review is kept only as a fallback for fetches
    // started before this change. The job is deleted after Generate
    // (it is consumed).
    $review = null;
    $job = null;
    $jobId = (int)($_POST['job'] ?? $_SESSION['profile_job_id'] ?? 0);
    if ($jobId > 0) {
        $job = FetchJobService::find($wid, $jobId);
        if ($job !== null && $job['status'] === 'complete' && is_array($job['review'] ?? null)) {
            $review = $job['review'];
            FetchJobService::delete($jobId);
            unset($_SESSION['profile_job_id']);
        }
    }
    if ($review === null) $review = $_SESSION['profile_review'] ?? null;
    $ajax = ($_POST['ajax'] ?? '') === '1';
    if (!$review) {
        if ($ajax) { header('Content-Type: application/json'); echo json_encode(['ok' => false, 'error' => 'Fetch complete nahi hua — pehle fetch complete hone dein.']); exit; }
        if ($job !== null && in_array($job['status'], ['queued', 'running'], true)) {
            flash('err', 'The fetch is still running — the Generate button appears when it finishes.');
        } else {
            flash('err', 'No fetched profile to generate from — fetch a TikTok profile first.');
        }
        redirect('/boards/new?tab=profile');
    }
    // fix213: pull-refresh sync (sync=1, sirf app.js profile pull) —
    // old snapshot prune se PEHLE (prune old row delete kar sakta
    // hai), fresh snapshot create ke foran baad (fetched header).
    // Pencil fetch par sync flag nahi aata = full replace fresh.
    // fix214: preserve sync flag par depend NAHI karega — purana
    // cached app.js (profile73 wala reload) sync=1 nahi bhejta tha
    // aur analytics reset ho gaya. Ab replace_profile_id ho to
    // hamesha snapshot; preserveOnSync khud same-username check
    // karta hai, pencil se NAYA username = full fresh replace.
    $syncReplaceId = (int)($_POST['replace_profile_id'] ?? 0);
    $syncOld = ($syncReplaceId > 0) ? ProfileService::find($wid, $syncReplaceId) : null;
    $id = ProfileService::createFromReview($wid, (int)$user['id'], $review);
    $syncFresh = $syncOld !== null ? ProfileService::find($wid, $id) : null;
    unset($_SESSION['profile_review']);
    // fix55: a new Generate supersedes older same-username profiles —
    // carry the user's corrected values into the new profile, then
    // delete the older duplicates (data + stored files) and report it.
    // Board-referenced and pool profiles are never touched (see
    // ProfileService::pruneSupersededProfiles). Never throws: a prune
    // failure must not lose the profile that was just created.
    // The report travels in the session, NOT the flash: the profile
    // page is chrome-free, and chrome-free pages drain flashes
    // without rendering them — a flash line here would never be seen.
    try {
        $prune = ProfileService::pruneSupersededProfiles($wid, $id);
        if (($prune['skipped'] ?? '') === '' && ($prune['deleted'] !== [] || $prune['kept'] !== [])) {
            $_SESSION['prune_report'] = $prune;
            Audit::log($wid, (int)$user['id'], 'profile.prune', 'profile', $id,
                'generate superseded cleanup for @' . ($prune['username'] ?? '') . ': deleted [' . implode(',', $prune['deleted']) . '], kept [' . implode(',', array_keys($prune['kept'])) . '], files ' . (int)$prune['files_deleted'] . ', freed ' . (int)$prune['bytes_freed'] . ' bytes');
        }
    } catch (Throwable $e) {
        error_log('fix55 prune failed for profile ' . $id . ': ' . $e->getMessage());
        Audit::log($wid, (int)$user['id'], 'profile.prune.error', 'profile', $id, 'automatic duplicate cleanup failed: ' . $e->getMessage());
    }
    // s9corr: a fresh fetch must reach the feeds — drop today's
    // stored picks (home + friends) so the next feed view rebuilds
    // from the newest videos. In the ROUTE, not in createFromReview:
    // Step 10's lazy board creation also calls createFromReview and
    // must NOT reshuffle the feed.
    // fix125: pencil popup — Generate replaces the old profile in place.
    $replaceId = (int)($_POST['replace_profile_id'] ?? 0);
    // fix213: sync par Studio/Analytics/board edits preserve, profile
    // header/videos fetched latest — old delete se pehle carry.
    if ($syncOld !== null && $syncFresh !== null && $replaceId === $syncReplaceId && $replaceId !== $id) {
        try {
            $pres = ProfileService::preserveOnSync($wid, $syncOld, $syncFresh, $id);
            Audit::log($wid, (int)$user['id'], 'profile.sync.preserve', 'profile', $id,
                'pull-refresh sync from profile ' . $replaceId . ': preserved [' . implode(',', $pres['preserved']) . '], boards repointed ' . (int)$pres['boards_repointed']);
        } catch (Throwable $e) { error_log('fix213 preserve failed: ' . $e->getMessage()); }
    }
    if ($replaceId > 0 && $replaceId !== $id) {
        try {
            $rep = ProfileService::deleteReplacedProfile($wid, $replaceId, $id);
            Audit::log($wid, (int)$user['id'], 'profile.replace', 'profile', $id,
                'pencil popup generate replaced profile ' . $replaceId . '; deleted [' . implode(',', $rep['deleted']) . '], files ' . (int)$rep['files_deleted']);
        } catch (Throwable $e) { error_log('fix125 replace failed: ' . $e->getMessage()); }
    }
    // fix354: fetch/generate hui profile hi own/main hai — Profile
    // nav wahi kholega, Home par uski videos kabhi nahi aayengi.
    FeedService::markOwnProfile($wid, $id);
    if ($replaceId > 0 && $replaceId !== $id && AdminControl::text('main_profile_id') === (string)$replaceId) {
        Settings::set('admin_main_profile_id', (string)$id);
    }
    FeedService::invalidateToday($wid);
    if ($ajax) { header('Content-Type: application/json'); echo json_encode(['ok' => true, 'profile_id' => $id, 'redirect' => '/profiles/' . $id]); exit; }
    Audit::log($wid, (int)$user['id'], 'profile.create', 'profile', $id,
        'profile fetch + review; @' . ($review['username'] ?? ''));
    flash('ok', 'Profile saved from the fetched account. Anything the fetch could not provide is filled with temporary placeholder data — open Edit Mode (pencil, top left) and replace it with your real TikTok profile values (Temporary pill clears as you correct each one).');
    redirect('/profiles/' . $id);
}

// fix30 (2026-12-08): Render-IP yt-dlp probe — admin-only diagnostic.
// Deploy #28 LIVE proved Home #2/#3 play (prewarmed) while Friends #1
// (Farhan) and the profile player (profile 14 video 0) fail even after
// retries: the download route returns 502 after ~20s per attempt, i.e.
// yt-dlp itself fails from Render's IP (per-video TikTok challenge).
// The VM cannot prove Render-IP behaviour — this endpoint runs the
// EXACT same yt-dlp call the download route runs, from the LIVE server,
// and reports timing + exit code + output tail, so the parent can see
// whether TikTok challenges yt-dlp from Render's IP for a given video
// (and which videos fail vs succeed). Admin-only (owner/admin), GET so
// the parent can run it from a browser. It does NOT set local_path
// (pure diagnostic — a downloaded file lands in storage/profile-videos/
// as an orphan, wiped on redeploy, harmless). It respects the per-video
// lock: if another request is downloading this video it reports
// lock_held:true instead of spawning a duplicate yt-dlp.
if ($path === '/admin/diag/yt-dlp' && $method === 'GET') {
    Auth::requireRole(['owner', 'admin']);
    set_time_limit(180);
    $id = (int)($_GET['profile'] ?? 0);
    $idx = (int)($_GET['index'] ?? 0);
    $p = ProfileService::find($wid, $id);
    if (!$p) { http_response_code(404); header('Content-Type: application/json'); echo json_encode(['ok' => false, 'error' => 'not_found']); exit; }
    $videos = $p['videos'] ?? [];
    $v = is_array($videos) ? ($videos[$idx] ?? null) : null;
    if (!is_array($v)) { http_response_code(404); header('Content-Type: application/json'); echo json_encode(['ok' => false, 'error' => 'not_found']); exit; }
    $url = (string)($v['video_url'] ?? '');
    // fix32 (2026-12-08): resolve via the freshest same-username
    // profile when the stored row has no video_id — its video_url
    // may be a placeholder (profile 1 video 0 carries the h10 test
    // URL .../7000000000000000000 with no video_id; yt-dlp fails it
    // while the real video downloads fine). The helper returns the
    // fallback's video_id/video_url when the row lacks an id.
    $resolved = ProfileService::resolveDownloadVideo($wid, $p, $idx);
    if (is_array($resolved)) {
        $url = (string)($resolved['video_url'] ?? '');
        $vid = (string)($resolved['video_id'] ?? '');
    } else {
        $vid = '';
    }
    if ($url === '' && $vid !== '') {
        $url = 'https://www.tiktok.com/@' . (string)$p['username'] . '/video/' . $vid;
    }
    if ($url === '') { http_response_code(422); header('Content-Type: application/json'); echo json_encode(['ok' => false, 'error' => 'no_video_url']); exit; }
    $dir = APP_ROOT . '/storage/profile-videos';
    if (!is_dir($dir)) mkdir($dir, 0770, true);
    $local = (string)($v['local_path'] ?? '');
    $cached = false;
    if ($local !== '' && str_starts_with($local, '/storage/profile-videos/')) {
        $fname = substr($local, strlen('/storage/profile-videos/'));
        if (preg_match('#^[A-Za-z0-9._-]+$#', $fname) && is_file($dir . '/' . $fname)) $cached = true;
    }
    $lockPath = $dir . '/.dl-' . $id . '-' . $idx . '.lock';
    $lockFp = fopen($lockPath, 'c');
    $haveLock = $lockFp !== false && flock($lockFp, LOCK_EX | LOCK_NB);
    if (!$haveLock) {
        if ($lockFp !== false) fclose($lockFp);
        header('Content-Type: application/json');
        echo json_encode(['ok' => false, 'error' => 'busy', 'profile' => $id, 'index' => $idx, 'video_id' => (string)($v['video_id'] ?? ''), 'url' => $url, 'cached' => $cached, 'lock_held' => true]);
        exit;
    }
    $calls = [];
    $runner = function (string $cmd) use (&$calls): array {
        $t0 = microtime(true);
        $out = []; $code = 0;
        exec($cmd . ' 2>&1', $out, $code);
        $text = implode("\n", $out);
        $text = (string)preg_replace('#https?://\S+#', '[url]', $text);
        $lines = array_values(array_filter(array_map('trim', explode("\n", $text)), fn($l) => $l !== ''));
        $calls[] = [
            'step' => str_contains($cmd, '--version') ? 'preflight' : 'download',
            'exit' => $code,
            'elapsed_s' => round(microtime(true) - $t0, 2),
            'output_tail' => array_slice($lines, -6),
        ];
        return [$code, $text];
    };
    $t0 = microtime(true);
    try {
        $stored = YtDlpDownload::download($url, $id, $dir, YtDlpDownload::MAX_BYTES, $runner);
    } finally {
        if ($lockFp !== false) { flock($lockFp, LOCK_UN); fclose($lockFp); }
    }
    $elapsed = round(microtime(true) - $t0, 2);
    $storedBytes = null; $storedKind = null;
    if (is_string($stored) && is_file($stored)) {
        $storedBytes = filesize($stored);
        $head = (string)file_get_contents($stored, false, null, 0, 12);
        if (strlen($head) >= 8 && substr($head, 4, 4) === 'ftyp') $storedKind = 'mp4';
        elseif (strlen($head) >= 4 && substr($head, 0, 4) === "\x1A\x45\xDF\xA3") $storedKind = 'webm';
        else $storedKind = 'other';
    }
    header('Content-Type: application/json');
    echo json_encode([
        'ok' => $stored !== null,
        'profile' => $id, 'index' => $idx,
        // fix32: report the RESOLVED id/url (the fallback's when the
        // stored row had no id) + whether the fallback was used, so
        // a live probe shows exactly which video was downloaded.
        'video_id' => $vid,
        'url' => $url,
        'fallback_used' => empty($v['video_id'] ?? null) && $vid !== '',
        'cached' => $cached,
        'lock_held' => false,
        'elapsed_s' => $elapsed,
        'calls' => $calls,
        'stored' => is_string($stored) ? basename($stored) : null,
        'stored_bytes' => $storedBytes,
        'stored_kind' => $storedKind,
        'note' => 'Diagnostic only — local_path is NOT updated. A downloaded file is left in storage/profile-videos/ as an orphan (wiped on redeploy).',
    ]);
    exit;
}

// p9corr tap-to-play — on-demand download of ONE grid video (never all
// 25 at fetch time: 25 x several MB would blow the Render Free 5 GB/mo
// bandwidth and bloat the GitHub backup snapshot). The grid player tries
// the stored CDN play URLs first; only when every candidate fails does
// it POST here. The video is downloaded via the existing yt-dlp path
// into storage/profile-videos/ (outside uploads/, so the backup never
// snapshots it) and the local URL is returned for the player. A repeat
// tap reuses the stored file when it is still on disk.
if (preg_match('#^/profiles/(\d+)/videos/(\d+)/download$#', $path, $m) && $method === 'POST') {
    admin_json_gate('video_download_enabled');
    Auth::requireRole(['owner', 'admin', 'editor']);
    Csrf::requireValid();
    set_time_limit(180);
    $id = (int)$m[1]; $idx = (int)$m[2];
    $p = ProfileService::find($wid, $id);
    if (!$p) { http_response_code(404); header('Content-Type: application/json'); echo json_encode(['ok' => false, 'error' => 'not_found']); exit; }
    // find() already decodes videos to an array (see the same bug fixed
    // in setVideoLocalPath, p9corr) — json_decode() on that array would
    // yield null ("Array" is not JSON) and every download would 404.
    $videos = $p['videos'] ?? [];
    $v = is_array($videos) ? ($videos[$idx] ?? null) : null;
    if (!is_array($v)) { http_response_code(404); header('Content-Type: application/json'); echo json_encode(['ok' => false, 'error' => 'not_found']); exit; }
    // Reuse a previous download when the file is still on disk.
    $local = (string)($v['local_path'] ?? '');
    if ($local !== '' && str_starts_with($local, '/storage/profile-videos/')) {
        $fname = substr($local, strlen('/storage/profile-videos/'));
        if (preg_match('#^[A-Za-z0-9._-]+$#', $fname) && is_file(APP_ROOT . '/storage/profile-videos/' . $fname)) {
            // fix53: a cached file is a free ffprobe — capture the
            // TRUE dims the first time this video is served, when the
            // row does not carry them yet (no write when dims exist).
            if (empty($v['video_width']) || empty($v['video_height'])) {
                $dims = VideoDims::probeFile(APP_ROOT . '/storage/profile-videos/' . $fname);
                if ($dims !== null) ProfileService::setVideoLocalPath($wid, $id, $idx, $local, $dims);
            }
            header('Content-Type: application/json');
            echo json_encode(['ok' => true, 'url' => $local, 'cached' => true]);
            exit;
        }
    }
    $url = (string)($v['video_url'] ?? '');
    // fix32 (2026-12-08): resolve via the freshest same-username
    // profile when the stored row has no video_id (see the probe
    // route above — same placeholder-row problem). The helper
    // returns the fallback's video_id/video_url when the row lacks
    // an id; otherwise the row's own values.
    $resolved = ProfileService::resolveDownloadVideo($wid, $p, $idx);
    if (is_array($resolved)) {
        $url = (string)($resolved['video_url'] ?? '');
        $vid = (string)($resolved['video_id'] ?? '');
    } else {
        $vid = '';
    }
    if ($url === '' && $vid !== '') {
        $url = 'https://www.tiktok.com/@' . (string)$p['username'] . '/video/' . $vid;
    }
    if ($url === '') { http_response_code(422); header('Content-Type: application/json'); echo json_encode(['ok' => false, 'error' => 'no_video_url']); exit; }
    $dir = APP_ROOT . '/storage/profile-videos';
    if (!is_dir($dir)) mkdir($dir, 0770, true);
    // fix28 (2026-12-08): per-video download lock + server-side retry.
    // LIVE root cause (deploy #27): TikTok intermittently challenges
    // yt-dlp from Render's shared IP, and the app fired a BURST of
    // concurrent yt-dlp runs (prewarm 3 + activation + retry +
    // bg-download) that tripped the rate-limit — Home #2/#3, Friends
    // and the player never completed, while Home #1 (first, alone)
    // played after 15s+. A single yt-dlp WORKS from Render (Home #1)
    // and from the VM (6–9s for BOTH yt-dlp 2026.11.23 and 2026.12.06
    // — the Docker-pinned version is NOT the cause; concurrent runs
    // from the VM also complete cleanly in 14s). The lock guarantees
    // at most ONE yt-dlp per (profile, index): a second request for
    // the SAME video waits (up to 30s) for the first one's file
    // instead of spawning a duplicate, and returns 503 (busy) if it
    // is still running — the client retries with backoff. The retry
    // (a second yt-dlp only when the first failed FAST, <15s — a
    // slow 60s timeout is NOT retried server-side, it would outrun
    // the client's abort) rides out a transient challenge without
    // the client re-POSTing. Lock files live in storage/profile-videos/
    // (ephemeral, wiped on redeploy) so a stale lock can never wedge
    // the route; flock is released automatically when PHP exits.
    $stored = null;
    $lockPath = $dir . '/.dl-' . $id . '-' . $idx . '.lock';
    $lockFp = fopen($lockPath, 'c');
    $haveLock = $lockFp !== false && flock($lockFp, LOCK_EX | LOCK_NB);
    if (!$haveLock) {
        // Another request is downloading this video. Wait for its file
        // (poll local_path + disk, 1s apart, up to 30s); if the lock
        // frees, fall through and download ourselves.
        if ($lockFp !== false) fclose($lockFp);
        $lockFreed = false;
        for ($w = 0; $w < 30; $w++) {
            sleep(1);
            $p2 = ProfileService::find($wid, $id);
            $vs2 = is_array($p2['videos'] ?? null) ? $p2['videos'] : [];
            $v2 = $vs2[$idx] ?? null;
            $loc2 = is_array($v2) ? (string)($v2['local_path'] ?? '') : '';
            if ($loc2 !== '' && str_starts_with($loc2, '/storage/profile-videos/')) {
                $f2 = substr($loc2, strlen('/storage/profile-videos/'));
                if (preg_match('#^[A-Za-z0-9._-]+$#', $f2) && is_file($dir . '/' . $f2)) {
                    header('Content-Type: application/json');
                    echo json_encode(['ok' => true, 'url' => $loc2, 'cached' => true]);
                    exit;
                }
            }
            $probe = fopen($lockPath, 'c');
            if ($probe !== false) {
                $free = flock($probe, LOCK_EX | LOCK_NB);
                if ($free) { flock($probe, LOCK_UN); fclose($probe); $lockFreed = true; break; }
                fclose($probe);
            }
        }
        if (!$lockFreed) {
            // Still busy after 30s — do NOT spawn a duplicate yt-dlp.
            http_response_code(503);
            header('Content-Type: application/json');
            echo json_encode(['ok' => false, 'error' => 'busy']);
            exit;
        }
        // Lock freed inside the wait — acquire it and download below.
        $lockFp = fopen($lockPath, 'c');
        $haveLock = $lockFp !== false && flock($lockFp, LOCK_EX | LOCK_NB);
        if (!$haveLock) {
            if ($lockFp !== false) fclose($lockFp);
            http_response_code(503);
            header('Content-Type: application/json');
            echo json_encode(['ok' => false, 'error' => 'busy']);
            exit;
        }
    }
    // We hold the per-video lock: run yt-dlp (a second attempt only
    // when the first failed FAST — a transient TikTok challenge).
    try {
        $t0 = microtime(true);
        $stored = YtDlpDownload::download($url, $id, $dir);
        if ($stored === null && (microtime(true) - $t0) < 15.0) {
            sleep(3);
            $stored = YtDlpDownload::download($url, $id, $dir);
        }
    } finally {
        if ($lockFp !== false) { flock($lockFp, LOCK_UN); fclose($lockFp); }
    }
    if ($stored === null) { http_response_code(502); header('Content-Type: application/json'); echo json_encode(['ok' => false, 'error' => 'download_failed']); exit; }
    // download() returns the absolute path for a custom dir; the web
    // path is /storage/profile-videos/<name>.
    $webPath = '/storage/profile-videos/' . basename($stored);
    // fix53: capture the TRUE dims of the file just stored (ffprobe).
    ProfileService::setVideoLocalPath($wid, $id, $idx, $webPath, VideoDims::probeFile($stored));
    header('Content-Type: application/json');
    echo json_encode(['ok' => true, 'url' => $webPath, 'cached' => false]);
    exit;
}

// Step 10 — "More insights": resolve (or lazily create) the grid
// video's analytics board and redirect to it. GET is a navigation
// (the player's pill is a plain link); the creation is idempotent —
// the same video always resolves to the same board — so a refresh or
// double-tap is harmless. Role-gated because the first tap WRITES
// (creates the board); no CSRF token rides on a plain link tap.
if (preg_match('#^/profiles/(\d+)/videos/(\d+)/insights$#', $path, $m) && $method === 'GET') {
    admin_gate('player_insights_enabled', 'More insights');
    Auth::requireRole(['owner', 'admin', 'editor']);
    $id = ProfileService::resolveVideoBoard($wid, (int)$user['id'], (int)$m[1], (int)$m[2]);
    if ($id === null) {
        // fix233: More insights kabhi generic 404 na de - stale/temp
        // video par current own profile par wapas (clean page).
        $own = FeedService::ownProfile($wid);
        redirect($own ? '/profiles/' . (int)$own['id'] : '/home?tab=foryou');
    }
    redirect('/boards/' . $id);
}

// p9corr (spec 2 §3): bookmark toggle — persists the saved flag on the
// video row (videos JSON). The player updates its UI instantly and
// fires this fire-and-forget; a failed save keeps the session-only
// toggle, never blocks the tap.
if (preg_match('#^/profiles/(\d+)/videos/(\d+)/saved$#', $path, $m) && $method === 'POST') {
    admin_json_gate('like_save_actions');
    Auth::requireRole(['owner', 'admin', 'editor']);
    Csrf::requireValid();
    $id = (int)$m[1]; $idx = (int)$m[2];
    $saved = (($_POST['saved'] ?? '') === '1');
    if (!ProfileService::setVideoSaved($wid, $id, $idx, $saved)) {
        http_response_code(404); header('Content-Type: application/json');
        echo json_encode(['ok' => false, 'error' => 'not_found']); exit;
    }
    header('Content-Type: application/json');
    echo json_encode(['ok' => true, 'saved' => $saved]);
    exit;
}

// p9corr (spec 3 §4): like toggle — persists the liked flag and the
// "🔁 Repost to followers" pill flag on the video row (videos JSON).
// Same fire-and-forget pattern as /saved: the player updates its UI
// instantly and the toggle survives a page reload.
if (preg_match('#^/profiles/(\d+)/videos/(\d+)/liked$#', $path, $m) && $method === 'POST') {
    admin_json_gate('like_save_actions');
    Auth::requireRole(['owner', 'admin', 'editor']);
    Csrf::requireValid();
    $id = (int)$m[1]; $idx = (int)$m[2];
    $liked = (($_POST['liked'] ?? '') === '1');
    $repost = (($_POST['repost'] ?? '') === '1');
    if (!ProfileService::setVideoLiked($wid, $id, $idx, $liked, $repost)) {
        http_response_code(404); header('Content-Type: application/json');
        echo json_encode(['ok' => false, 'error' => 'not_found']); exit;
    }
    header('Content-Type: application/json');
    echo json_encode(['ok' => true, 'liked' => $liked, 'repost' => $repost]);
    exit;
}

// fix131: Player Editor Mode save.
if (preg_match('#^/profiles/(\d+)/videos/(\d+)/player-edit$#', $path, $m) && $method === 'POST') {
    if (!AdminControl::editorAllowed('player_editor')) { http_response_code(403); header('Content-Type: application/json'); echo json_encode(['ok' => false, 'error' => 'Player editor is locked by the admin.']); exit; }
    Auth::requireRole(['owner', 'admin', 'editor']);
    Csrf::requireValid();
    if (!ProfileService::updatePlayerVideo($wid, (int)$m[1], (int)$m[2], $_POST)) {
        http_response_code(422); header('Content-Type: application/json');
        echo json_encode(['ok' => false]); exit;
    }
    Audit::log($wid, (int)$user['id'], 'profile.player.edit', 'profile', (int)$m[1], 'Player Editor Mode save');
    header('Content-Type: application/json');
    echo json_encode(['ok' => true]); exit;
}

// fix210: video share link — /v/{profile}/{video} splash (black +
// logo + dots, real TikTok share-open jaisa) phir player deep-link.
// Link preview ke liye OG title/thumbnail bhi.
if (preg_match('#^/v/(\d+)/(\d+)$#', $path, $m) && $method === 'GET') {
    $p = ProfileService::find($wid, (int)$m[1]);
    if (!$p) not_found();
    $vids = is_array($p['videos'] ?? null) ? $p['videos'] : [];
    $vi = (int)$m[2];
    if (!isset($vids[$vi])) not_found();
    $v = $vids[$vi];
    $target = '/home?pin=' . (int)$m[1] . ':' . $vi . '&share=1'; // fix211: splash -> Home, linked video top pin
    $title = trim((string)($v['title'] ?? '')) !== '' ? (string)$v['title'] : 'TikTok';
    $thumb = (string)($v['cover'] ?? $v['thumbnail'] ?? '');
    header('Content-Type: text/html; charset=UTF-8');
    echo '<!DOCTYPE html><html lang="en" class="notranslate"><head><meta charset="UTF-8">'
        . '<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">'
        . '<title>' . e($title) . ' | TikTok</title>'
        . '<meta property="og:title" content="' . e($title) . '">'
        . '<meta property="og:type" content="video.other">'
        . ($thumb !== '' ? '<meta property="og:image" content="' . e($thumb) . '">' : '')
        . '<meta name="theme-color" content="#000000">'
        . '<style>html,body{margin:0;height:100%;background:#000;color:#fff;font-family:system-ui,sans-serif}'
        . '.sp{height:100%;display:flex;flex-direction:column;align-items:center;justify-content:center;gap:26px}'
        . '.sp img{width:120px;height:120px;object-fit:contain}'
        . '.dots{display:flex;gap:1px}.dots i{width:10px;height:10px;border-radius:50%;animation:sw .55s ease-in-out infinite}'
        . '.dots i:nth-child(1){background:#25f4ee}.dots i:nth-child(2){background:#fe2c55;animation-delay:.27s}'
        . '@keyframes sw{0%,100%{transform:scale(.85)}50%{transform:scale(1.15)}}</style></head>'
        . '<body><div class="sp"><img src="/app-icons/icon-splash-512-v344.png" alt="TikTok">'
        . '<div class="dots"><i></i><i></i></div></div>'
        . '<script>setTimeout(function(){location.replace(' . json_encode($target) . ')},900);</script>'
        . '</body></html>';
    exit;
}
// fix211: real TikTok video id wala link — /v/tk/{video_id} splash
// ke baad Home par wahi video pin (APK tiktok.com link yahan bhejega).
if (preg_match('#^/v/tk/([A-Za-z0-9_-]+)$#', $path, $m) && $method === 'GET') {
    $hit = FeedService::findByTkVid($wid, (string)$m[1]);
    if ($hit === null) redirect('/home?tab=foryou');
    redirect('/v/' . $hit['profile_id'] . '/' . $hit['video_index']);
}
// fix252: bottom-nav Profile resolver. Nav href render-time bake
// hota tha; profile row us waqt workspace mein na ho (new key /
// restored workspace) to href fetch form ban jata tha aur cached
// Home copy se tap Studio Panel par le jata tha. Ab href hamesha
// /profile hai aur resolution tap-time par hoti hai: own fetched
// profile (missing ho to canonical workspace se clone inherit,
// re-fetch kabhi nahi). Fetch form sirf tab jab own profile kahin
// bhi fetch hui hi nahi.
if ($path === '/profile' && $method === 'GET') {
    admin_gate('profile_enabled', 'Profile');
    $own = FeedService::ensureOwnProfile($wid, (int)$user['id']);
    if ($own !== null && (int)($own['id'] ?? 0) > 0) {
        redirect('/profiles/' . (int)$own['id']);
    }
    redirect('/boards/new?tab=profile');
}

if (preg_match('#^/profiles/(\d+)$#', $path, $m) && $method === 'GET') {
    admin_gate('profile_enabled', 'Profile');
    $p = ProfileService::find($wid, (int)$m[1]);
    if (!$p) not_found();
    // fix70: same visit-triggered warm-up as /home and /friends —
    // opening a profile whose top-10 files are missing (a deploy
    // wiped storage/profile-videos/) starts the background warm-up
    // so the next tap plays instantly instead of downloading on
    // tap. maybeRequestWarmup only starts when feed/newest-profile
    // files are actually missing, so a warm profile costs nothing.
    FeedWarmupService::maybeRequestWarmup($wid);
    $editErrs = $_SESSION['profile_edit_errors'] ?? [];
    $editOld = $_SESSION['profile_edit_old'] ?? null;
    unset($_SESSION['profile_edit_errors'], $_SESSION['profile_edit_old']);
    // fix55: one-time superseded-duplicate report from the Generate
    // just before this page (session, not flash — chrome-free pages
    // drain flashes without rendering them). Shown only on the new
    // profile it belongs to; anything else discards it.
    $pruneReport = $_SESSION['prune_report'] ?? null;
    unset($_SESSION['prune_report']);
    if (!is_array($pruneReport) || (int)($pruneReport['new_profile_id'] ?? 0) !== (int)$m[1]) $pruneReport = null;
    // Step 10 tap-to-play: "More insights" board links, one resolver
    // URL per real video (see ProfileService::insightsUrlsForVideos) —
    // the first tap lazily creates that video's board from the fetched
    // data; the pill shows for every real video, not only title
    // matches. Temporary placeholder videos get no URL.
    $boardUrls = ProfileService::insightsUrlsForVideos($wid, (int)$m[1], is_array($p['videos'] ?? null) ? $p['videos'] : []);
    View::render('profiles/show', ['active' => 'analytics', 'profile' => $p,
        'mode' => (($_GET['mode'] ?? '') === 'edit' && AdminControl::editorAllowed('profile_editor')) ? 'edit' : 'view',
        'editErrors' => $editErrs, 'editOld' => $editOld, 'hideChrome' => true,
        'unreadBadge' => InboxService::unreadTotal($wid),
        'pruneReport' => $pruneReport,
        // fix341: popup key cards ka Added/Not added status (values nahi)
        'apiKeyStatus' => UserApiKeys::status((int)$wid, (int)$user['id']),
        'apiKeysRequired' => !in_array(Auth::role(), ['owner', 'admin'], true),
        'boardUrls' => $boardUrls], 'Profile — ' . ($p['display_name'] ?: '@' . $p['username']));
    exit;
}

if (preg_match('#^/profiles/(\d+)/edit$#', $path, $m) && $method === 'POST') {
    admin_editor_gate('profile_editor', '/profiles/' . (int)$m[1]);
    Auth::requireRole(['owner', 'admin', 'editor']);
    Csrf::requireValid();
    $id = (int)$m[1];
    $p = ProfileService::find($wid, $id);
    if (!$p) not_found();
    if (fx275_stale_editor($p)) { flash('err', 'A newer save already exists — latest values loaded, nothing overwritten.'); redirect(fx195_saved('/profiles/' . $id . '?mode=edit')); }
    $avatar = store_upload('avatar', ['image/jpeg', 'image/png', 'image/webp', 'image/gif'], 5 * 1024 * 1024);
    $input = $_POST;
    if ($avatar !== null && $avatar !== '') $input['avatar_path'] = $avatar;
    $errs = ProfileService::update($id, $input);
    if ($errs) {
        $_SESSION['profile_edit_errors'] = $errs;
        $_SESSION['profile_edit_old'] = $_POST;
        redirect('/profiles/' . $id . '?mode=edit');
    }
    ProfileService::bumpEditVersion($id);
    Audit::log($wid, (int)$user['id'], 'profile.edit', 'profile', $id, 'whole-profile Edit Mode save');
    flash('ok', 'Profile updated.');
    redirect(fx195_saved('/profiles/' . $id));
}

if (preg_match('#^/profiles/(\d+)/studio$#', $path, $m) && $method === 'GET') {
    admin_gate('studio_enabled', 'TikTok Studio');
    $p = ProfileService::find($wid, (int)$m[1]);
    if (!$p) not_found();
    $studioErrs = $_SESSION['profile_studio_errors'] ?? [];
    unset($_SESSION['profile_studio_errors']);
    View::render('profiles/studio', ['active' => 'analytics', 'profile' => $p,
        'mode' => (($_GET['mode'] ?? '') === 'edit' && AdminControl::editorAllowed('studio_editor')) ? 'edit' : 'view',
        'studioErrors' => $studioErrs, 'hideChrome' => true], 'TikTok Studio — ' . ($p['display_name'] ?: '@' . $p['username']));
    exit;
}

if (preg_match('#^/profiles/(\d+)/studio$#', $path, $m) && $method === 'POST') {
    admin_editor_gate('studio_editor', '/profiles/' . (int)$m[1] . '/studio');
    Auth::requireRole(['owner', 'admin', 'editor']);
    Csrf::requireValid();
    $id = (int)$m[1];
    $p = ProfileService::find($wid, $id);
    if (!$p) not_found();
    if (fx275_stale_editor($p)) { flash('err', 'A newer save already exists — latest values loaded, nothing overwritten.'); redirect(fx195_saved('/profiles/' . $id . '/studio?mode=edit')); }
    $errs = ProfileService::updateStudio($id, $_POST);
    if ($errs) {
        $_SESSION['profile_studio_errors'] = $errs;
        redirect('/profiles/' . $id . '/studio?mode=edit');
    }
    ProfileService::bumpEditVersion($id);
    Audit::log($wid, (int)$user['id'], 'profile.studio.edit', 'profile', $id, 'Studio Analytics-card edit save');
    flash('ok', 'Studio numbers updated.');
    redirect(fx195_saved('/profiles/' . $id . '/studio'));
}

// ---------- Profile Analytics — Step 2: Analytics shell + Overview ----------
// Tab bar: Inspiration | Overview | Content | Viewers | Followers —
// exactly 5 tabs, NO Live tab (user rule; real TikTok HAS a Live tab,
// never built). Overview is the default tab; Content/Viewers/Followers/
// Inspiration arrive in later steps and render an honest placeholder
// until then. The Overview numbers are the spec's values-ledger seed
// (temporary until corrected in Editor Mode).
if (preg_match('#^/profiles/(\d+)/analytics$#', $path, $m) && $method === 'GET') {
    admin_gate('analytics_enabled', 'Profile Analytics');
    $p = ProfileService::find($wid, (int)$m[1]);
    if (!$p) not_found();
    $range = trim((string)($_GET['range'] ?? '7d'));
    $custom = null;
    if ($range === 'custom') {
        $custom = $_SESSION['profile_custom'][(int)$m[1]] ?? null;
        if (!$custom || empty($custom['start']) || empty($custom['end'])) {
            $range = '7d';
        }
    }
    $range = $range === 'custom' ? 'custom' : ProfileService::overviewRange($range);
    $baseRange = $range === 'custom'
        ? ProfileService::customBaseRange((string)$custom['start'], (string)$custom['end'])
        : $range;
    $ov = ProfileService::overviewFor($p, $baseRange);
    if ($range === 'custom') {
        $ov['date_label'] = ProfileService::customLabel((string)$custom['start'], (string)$custom['end']);
    }
    $tab = ProfileService::analyticsTab((string)($_GET['tab'] ?? 'overview'));
    // fix199: har Analytics tab alag control — band tab Overview par
    // bhejta hai (Overview bhi band ho to blocked page).
    if (!AdminControl::allowed('analytics_' . $tab . '_enabled')) {
        if ($tab !== 'overview' && AdminControl::allowed('analytics_overview_enabled')) {
            redirect('/profiles/' . (int)$m[1] . '/analytics?tab=overview');
        }
        admin_blocked_page('This Analytics section is turned off by the admin right now.');
    }
    $ovErrs = $_SESSION['profile_analytics_errors'] ?? [];
    $ovOld = $_SESSION['profile_analytics_old'] ?? null;
    unset($_SESSION['profile_analytics_errors'], $_SESSION['profile_analytics_old']);
    View::render('profiles/analytics', ['active' => 'analytics', 'profile' => $p,
        'mode' => (($_GET['mode'] ?? '') === 'edit' && AdminControl::analyticsTabEditorAllowed($tab)) ? 'edit' : 'view',
        'range' => $range, 'baseRange' => $baseRange, 'overview' => $ov,
        'custom' => $custom, 'tab' => $tab,
        'editErrors' => $ovErrs, 'editOld' => $ovOld, 'hideChrome' => true],
        'Analytics — ' . ($p['display_name'] ?: '@' . $p['username']));
    exit;
}

if (preg_match('#^/profiles/(\d+)/analytics$#', $path, $m) && $method === 'POST') {
    // fix199: jis tab ka Save hai usi tab ka editor lock lagega.
    if (!AdminControl::analyticsTabEditorAllowed(ProfileService::analyticsTab((string)($_POST['tab'] ?? 'overview')))) {
        flash('err', 'Editor Mode is locked by the admin right now.');
        redirect('/profiles/' . (int)$m[1] . '/analytics');
    }
    Auth::requireRole(['owner', 'admin', 'editor']);
    Csrf::requireValid();
    $id = (int)$m[1];
    $p = ProfileService::find($wid, $id);
    if (!$p) not_found();
    if (fx275_stale_editor($p)) { flash('err', 'A newer save already exists — latest values loaded, nothing overwritten.'); redirect(fx195_saved('/profiles/' . $id . '/analytics?range=' . ProfileService::overviewRange(trim((string)($_POST['range'] ?? '7d'))) . '&tab=' . ProfileService::analyticsTab(trim((string)($_POST['tab'] ?? 'overview'))) . '&mode=edit')); }
    $range = ProfileService::overviewRange(trim((string)($_POST['range'] ?? '7d')));
    // Step 4: the edit form carries the tab it was opened on — the
    // Viewers tab saves via updateViewers(), the Followers tab via
    // updateFollowers(), the Content tab via updateContent() (Step 7),
    // everything else via updateOverview() (unchanged behaviour,
    // byte-identical).
    $tab = ProfileService::analyticsTab(trim((string)($_POST['tab'] ?? 'overview')));
    if ($tab === 'content') {
        $errs = ProfileService::updateContent($id, $range, $_POST);
        if ($errs) {
            $_SESSION['profile_analytics_errors'] = $errs;
            $_SESSION['profile_analytics_old'] = $_POST;
            redirect('/profiles/' . $id . '/analytics?range=' . $range . '&tab=content&mode=edit');
        }
        ProfileService::bumpEditVersion($id);
        Audit::log($wid, (int)$user['id'], 'profile.analytics.edit', 'profile', $id, 'Content ' . $range . ' edit save');
        flash('ok', 'Content top posts updated.');
        redirect(fx195_saved('/profiles/' . $id . '/analytics?range=' . $range . '&tab=content'));
    }
    if ($tab === 'viewers') {
        $errs = ProfileService::updateViewers($id, $range, $_POST);
        if ($errs) {
            $_SESSION['profile_analytics_errors'] = $errs;
            $_SESSION['profile_analytics_old'] = $_POST;
            redirect('/profiles/' . $id . '/analytics?range=' . $range . '&tab=viewers&mode=edit');
        }
        ProfileService::bumpEditVersion($id);
        Audit::log($wid, (int)$user['id'], 'profile.analytics.edit', 'profile', $id, 'Viewers ' . $range . ' edit save');
        flash('ok', 'Viewers numbers updated.');
        redirect(fx195_saved('/profiles/' . $id . '/analytics?range=' . $range . '&tab=viewers'));
    }
    if ($tab === 'followers') {
        $errs = ProfileService::updateFollowers($id, $range, $_POST);
        if ($errs) {
            $_SESSION['profile_analytics_errors'] = $errs;
            $_SESSION['profile_analytics_old'] = $_POST;
            redirect('/profiles/' . $id . '/analytics?range=' . $range . '&tab=followers&mode=edit');
        }
        ProfileService::bumpEditVersion($id);
        Audit::log($wid, (int)$user['id'], 'profile.analytics.edit', 'profile', $id, 'Followers ' . $range . ' edit save');
        flash('ok', 'Followers numbers updated.');
        redirect(fx195_saved('/profiles/' . $id . '/analytics?range=' . $range . '&tab=followers'));
    }
    $errs = ProfileService::updateOverview($id, $range, $_POST);
    if ($errs) {
        $_SESSION['profile_analytics_errors'] = $errs;
        $_SESSION['profile_analytics_old'] = $_POST;
        redirect('/profiles/' . $id . '/analytics?range=' . $range . '&tab=overview&mode=edit');
    }
    ProfileService::bumpEditVersion($id);
        Audit::log($wid, (int)$user['id'], 'profile.analytics.edit', 'profile', $id, 'Overview ' . $range . ' edit save');
    flash('ok', 'Overview numbers updated.');
    redirect(fx195_saved('/profiles/' . $id . '/analytics?range=' . $range . '&tab=overview'));
}

// Custom date range (calendar bottom sheet): pick a start + end date;
// the Overview shows the nearest standard range's data under the
// custom label (e.g. "Dec 6 – Dec 5 (365 days)" — the recording's own
// applied label). Dates after today are disabled in the sheet.
if (preg_match('#^/profiles/(\d+)/analytics/custom$#', $path, $m) && $method === 'POST') {
    admin_gate('analytics_enabled', 'Profile Analytics');
    Auth::requireRole(['owner', 'admin', 'editor']);
    Csrf::requireValid();
    $id = (int)$m[1];
    $p = ProfileService::find($wid, $id);
    if (!$p) not_found();
    $start = trim((string)($_POST['custom_start'] ?? ''));
    $end = trim((string)($_POST['custom_end'] ?? ''));
    $today = date('Y-m-d');
    $ok = $start !== '' && $end !== '' && strtotime($start) !== false && strtotime($end) !== false
        && $start <= $end && $end <= $today;
    if (!$ok) {
        flash('err', 'Pick a start and an end date (end date no later than today).');
        redirect('/profiles/' . $id . '/analytics?range=7d');
    }
    $_SESSION['profile_custom'][$id] = ['start' => $start, 'end' => $end];
    redirect('/profiles/' . $id . '/analytics?range=custom');
}

// ---------- Step 9 — Home / Friends / Inbox ----------
// Full-screen vertical feeds (Home For You + Friends) from the
// system's OWN fetched videos — the weekly Home set (FeedService),
// reordered on every profile fetch and replaced once a week — and
// the Inbox list + chat view. The bottom nav on every Step 9 page
// links the three sections together; the profile page's nav does
// the same (see views/feed/_nav.php). Honesty
// boundary: the feeds are the system's own fetched videos, NOT a
// live TikTok feed, and the Inbox roster is stable demo content that
// does not change on profile fetch (fix239) — real TikTok DMs can never
// be fetched by any API. Nothing here touches board code.
if ($path === '/home' && $method === 'GET') {
    admin_gate('home_enabled', 'Home');
    FeedService::ensureAlwaysReady($wid, (int)$user['id']); // fix239: key/profile/deploy jo bhi ho, Home 10 ready
    // fix34 (2026-12-08): the 30 s PRIVATE cache is REMOVED (it was
    // the overlay/instant 2026-12-07 override). It existed ONLY to
    // make the sibling prefetch reusable — and the prefetch is
    // removed too (_feedjs.php): CDP proof (proof/cdp-fix34-friends.
    // json + cdp-debug4/5/7/9) shows a feed page navigated to from
    // its prefetched copy (transferSize 0) NEVER runs its inline
    // script, so no video ever activates. With the prefetch gone the
    // cache serves no purpose, and any cached reuse risks the same
    // class of bug. The session default no-store applies again, so
    // every Home/Friends navigation is a fresh fetch and the feed
    // script always runs. Navigation is a full round-trip again
    // (the "orange line" may flash) — a slow CORRECT navigation
    // beats an instant DEAD page.
    $tab = (string)($_GET['tab'] ?? 'foryou');
    // cmpdec7 (2026-12-07): 5 tabs (STEM | Community | Nearby |
    // Following | For You) — the user's FINAL decision (~14:29 PKT):
    // the latest original recording (Dec 7 14:06) is the final
    // reference and the set must NOT be changed again on later
    // TikTok variance. Old 'tv'/'local' links fall back to For You.
    if (!in_array($tab, ['foryou', 'following', 'nearby', 'community', 'stem'], true)) $tab = 'foryou';
    $own = FeedService::ownProfile($wid);
    // cmpdec7 (mismatch 6): the own avatar is the uploaded local
    // file (avatar_path) first, remote avatar_url second — the old
    // code read avatar_url only, so the Friends header + Inbox
    // Create row stayed silhouettes after the avatar upload.
    $ownAvatar = '';
    if ($own !== null) {
        $ownAvatar = thumb_src((string)($own['avatar_path'] ?? ''));
        if ($ownAvatar === '' && ($own['avatar_url'] ?? '') !== '') $ownAvatar = (string)$own['avatar_url'];
    }
    // fix54: while any feed/profile video is missing its local file
    // (a deploy wiped storage/profile-videos/), start the background
    // warm-up so the reels play instantly instead of each showing
    // "Loading video…" — a no-op when everything is already warm.
    FeedWarmupService::maybeRequestWarmup($wid);
    // fix258: order server par final, phir actual hero preload.
    $homeItems = (function () use ($wid, $tab): array {
        if ($tab !== 'following' && preg_match('/^(\d+):(\d+)$/', (string)($_GET['pin'] ?? ''), $pm)) {
            $pinned = FeedService::pinnedHomeItems($wid, (int)$pm[1], (int)$pm[2]);
            if ($pinned !== null) return $pinned;
        }
        return FeedService::feedItems($wid, $tab === 'following' ? 'friends' : 'home');
    })();
    $isPin = $tab !== 'following' && preg_match('/^\d+:\d+$/', (string)($_GET['pin'] ?? ''));
    // fix355: pichli open ke first 3 persistent cookie mein bhi —
    // app band karke kholne par PHP session mar jaye to bhi repeat nahi.
    $fx270PrevFirst = is_array($_SESSION['fx270_prev_first'] ?? null) ? $_SESSION['fx270_prev_first'] : [];
    $fx355Cookie = json_decode((string)($_COOKIE['fx355_prev_first'] ?? ''), true);
    if (is_array($fx355Cookie)) $fx270PrevFirst = array_values(array_unique(array_merge($fx270PrevFirst, array_map('strval', $fx355Cookie))));
    // fix357: client ki asal dikhai pehli videos JS cookie se bhi —
    // server first aur client first alag ho sakte hain, repeat wahi
    // rokna hai jo user ne dekhi thi.
    $fx357Cookie = json_decode((string)($_COOKIE['fx357_prev_first'] ?? ''), true);
    if (is_array($fx357Cookie)) $fx270PrevFirst = array_values(array_unique(array_merge($fx270PrevFirst, array_map('strval', $fx357Cookie))));
    $fx357PrevFirstKeys = $fx270PrevFirst;
    $homeItems = FeedService::orderForOpen($homeItems, null, !$isPin, $isPin ? [] : $fx270PrevFirst);
    $_SESSION['fx270_prev_first'] = array_map(fn($it) => (string)($it['video_id'] ?? '') !== '' ? 'v:' . (string)$it['video_id'] : ((string)($it['video_url'] ?? '') !== '' ? 'u:' . (string)$it['video_url'] : (int)($it['profile_id'] ?? 0) . ':' . (int)($it['video_index'] ?? 0)), array_slice($homeItems, 0, 3));
    if (!$isPin && !headers_sent()) setcookie('fx355_prev_first', json_encode($_SESSION['fx270_prev_first']), ['expires' => time() + 30 * 86400, 'path' => '/', 'httponly' => true, 'samesite' => 'Lax']);
    // fix259: session order video key se — Friends Home wala hi
    // set/order dikhaye, profile remap par bhi.
    $_SESSION['fx142_feed_order'] = array_map(
        fn($it) => (string)($it['video_id'] ?? '') !== '' ? 'v:' . (string)$it['video_id']
            : ((string)($it['video_url'] ?? '') !== '' ? 'u:' . (string)$it['video_url']
            : (int)($it['profile_id'] ?? 0) . ':' . (int)($it['video_index'] ?? 0)), $homeItems);
    View::render('feed/home', ['hideChrome' => true, 'feedPage' => true, 'tab' => $tab,
        'themeColor' => '#000000', 'headPreloads' => FeedService::heroPreloads($homeItems),
        'items' => $homeItems, 'prevFirstKeys' => $isPin ? [] : $fx357PrevFirstKeys,
        'ownAvatar' => $ownAvatar,
        // navfix: the shared nav's Profile link is /profiles/{id} only
        // when profileId is set — without it the user was sent to the
        // profile-fetch form (/boards/new?tab=profile) from Home.
        'profileId' => $own !== null ? (int)$own['id'] : null,
        'unreadBadge' => InboxService::unreadTotal($wid)], 'Home');
    exit;
}

if ($path === '/friends' && $method === 'GET') {
    admin_gate('friends_enabled', 'Friends');
    FeedService::ensureAlwaysReady($wid, (int)$user['id']); // fix239: Friends = Home wale hi 10, hamesha ready
    // fix34 (2026-12-08): same 30 s private-cache removal as /home
    // (see above) — the sibling prefetch is gone, so the cache that
    // existed only to make it reusable is gone too.
    $own = FeedService::ownProfile($wid);
    // fix54: same visit-triggered warm-up as /home (see above).
    FeedWarmupService::maybeRequestWarmup($wid);
    $friendItems = FeedService::orderForOpen(FeedService::feedItems($wid, 'friends'),
        is_array($_SESSION['fx142_feed_order'] ?? null) ? $_SESSION['fx142_feed_order'] : null, false);
    View::render('feed/friends', ['hideChrome' => true, 'feedPage' => true,
        'themeColor' => '#000000', 'headPreloads' => FeedService::heroPreloads($friendItems),
        'items' => $friendItems,
        'ownAvatar' => (function () use ($own): string {
            if ($own === null) return '';
            $a = thumb_src((string)($own['avatar_path'] ?? ''));
            if ($a === '' && ($own['avatar_url'] ?? '') !== '') $a = (string)$own['avatar_url'];
            return $a;
        })(),
        // navfix: Profile link target (see /home — without this the
        // nav sent the user to the profile-fetch form).
        'profileId' => $own !== null ? (int)$own['id'] : null,
        'unreadBadge' => InboxService::unreadTotal($wid)], 'Friends');
    exit;
}

// Friends: follow a creator in place (no reload — the JS hides the
// Follow row and the rail + badge; tomorrow's feed picks it up as
// followed). Not interested: hide the creator from tomorrow's
// Friends feed and scroll on. Both persist via feed_profiles.
if ($path === '/friends/follow' && $method === 'POST') {
    admin_json_gate('friends_actions');
    Auth::requireRole(['owner', 'admin', 'editor']);
    Csrf::requireValid();
    $pid = (int)($_POST['profile_id'] ?? 0);
    header('Content-Type: application/json');
    echo json_encode(['ok' => FeedService::markFollowed($wid, $pid)]);
    exit;
}
if ($path === '/friends/not-interested' && $method === 'POST') {
    admin_json_gate('friends_actions');
    Auth::requireRole(['owner', 'admin', 'editor']);
    Csrf::requireValid();
    $pid = (int)($_POST['profile_id'] ?? 0);
    header('Content-Type: application/json');
    echo json_encode(['ok' => FeedService::markNotInterested($wid, $pid)]);
    exit;
}

if ($path === '/inbox' && $method === 'GET') {
    admin_gate('inbox_enabled', 'Inbox');
    FeedService::ensureAlwaysReady($wid, (int)$user['id']); // fix239: Inbox har key/profile mein ready + stable
    $own = FeedService::ownProfile($wid);
    $rows = InboxService::list($wid);
    // s9corr: the Find sheet lists the system's REAL fetched
    // profiles (never invented contacts); chat_id links each to its
    // Inbox chat row when one exists, else the profile page.
    // Parent fix: dedupe by username — a re-fetch (e.g. profile 14)
    // is the same person as the original (profile 1) and both link
    // to the same chat; listing it twice is a visible duplicate.
    $contacts = [];
    $seenContacts = [];
    foreach (FeedService::allProfiles($wid) as $p) {
        $unameKey = strtolower((string)$p['username']);
        if (isset($seenContacts[$unameKey])) continue;
        $seenContacts[$unameKey] = true;
        $cname = (string)($p['display_name'] !== '' ? $p['display_name'] : '@' . $p['username']);
        $chatId = null;
        foreach ($rows as $r) {
            if (($r['row_kind'] ?? '') === 'chat' && (string)($r['name'] ?? '') === $cname) { $chatId = (int)$r['id']; break; }
        }
        $cav = thumb_src((string)($p['avatar_path'] ?? ''));
        if ($cav === '' && ($p['avatar_url'] ?? '') !== '') $cav = (string)$p['avatar_url'];
        $contacts[] = ['id' => (int)$p['id'], 'name' => $cname, 'username' => (string)$p['username'], 'avatar' => $cav, 'chat_id' => $chatId];
    }
    View::render('feed/inbox', ['hideChrome' => true,
        'rows' => $rows,
        'contacts' => $contacts,
        'ownAvatar' => (function () use ($own): string {
            if ($own === null) return '';
            $a = thumb_src((string)($own['avatar_path'] ?? ''));
            if ($a === '' && ($own['avatar_url'] ?? '') !== '') $a = (string)$own['avatar_url'];
            return $a;
        })(),
        // navfix: Profile link target (see /home — without this the
        // nav sent the user to the profile-fetch form).
        'profileId' => $own !== null ? (int)$own['id'] : null,
        'unreadBadge' => InboxService::unreadTotal($wid)], 'Inbox');
    exit;
}

// fix33 (2026-12-08): real search — the four search buttons were DEAD
// (plain <button type="button"> with no handler since Step 9; live
// verified on deploy #30: three taps on /home, nothing happened).
// GET /search searches ONLY the workspace's real fetched profiles (by
// display name / username) and real fetched videos (by title) — never
// invented results. An empty query shows the real fetched-profile pool
// as suggestions (the same pool the Inbox Find sheet lists); a query
// with no match renders the honest empty state.
if ($path === '/search' && $method === 'GET') {
    admin_gate('search_enabled', 'Search');
    $q = trim((string)($_GET['q'] ?? ''));
    $res = SearchService::search($wid, $q);
    $own = FeedService::ownProfile($wid);
    View::render('feed/search', ['hideChrome' => true,
        'themeColor' => '#000000',
        'q' => $q,
        'profiles' => $res['profiles'],
        'videos' => $res['videos'],
        'suggestions' => $q === '' ? SearchService::suggestions($wid) : [],
        // navfix: the shared nav's Profile link is /profiles/{id} only
        // when profileId is set (see /home).
        'profileId' => $own !== null ? (int)$own['id'] : null,
        'unreadBadge' => InboxService::unreadTotal($wid)], 'Search');
    exit;
}

// Opening a chat marks it read (server-side, guaranteed — the
// badge clears; the list shows a camera icon afterwards).
if (preg_match('#^/inbox/(\d+)$#', $path, $m) && $method === 'GET') {
    admin_gate('inbox_enabled', 'Inbox');
    admin_gate('chat_enabled', 'Chat');
    $chat = InboxService::find($wid, (int)$m[1]);
    if (!$chat) not_found();
    InboxService::markRead($wid, (int)$m[1]);
    View::render('feed/chat', ['hideChrome' => true, 'chat' => $chat,
        'messages' => InboxService::decodeMessages($chat)], 'Inbox — ' . ($chat['name'] ?? ''));
    exit;
}

if (preg_match('#^/inbox/(\d+)/send$#', $path, $m) && $method === 'POST') {
    admin_action_gate('inbox_send', '/inbox/' . (int)$m[1]);
    Auth::requireRole(['owner', 'admin', 'editor']);
    Csrf::requireValid();
    $id = (int)$m[1];
    $text = trim((string)($_POST['message'] ?? ''));
    if ($text !== '') InboxService::appendMessage($wid, $id, $text);
    redirect('/inbox/' . $id);
}

if ($path === '/boards/demo' && $method === 'POST') {
    admin_action_gate('generate_enabled', '/boards');
    Auth::requireRole(['owner', 'admin', 'editor']);
    Csrf::requireValid();
    $n = BoardService::seedDemo($wid, (int)$user['id']);
    flash('ok', "Loaded {$n} demo boards (DEMO DATA).");
    redirect('/boards');
}

if ($path === '/boards/csv' && $method === 'GET') {
    admin_gate('csv_import_enabled', 'CSV import');
    Auth::requireRole(['owner', 'admin', 'editor']);
    // NOTE: do NOT unset the preview here — the user must be able to
    // view it and then click Confirm. Confirm clears it (see below).
    View::render('boards/csv', ['preview' => $_SESSION['csv_preview'] ?? null, 'errors' => $_SESSION['csv_errors'] ?? [], 'active' => 'analytics'], 'CSV import');
    exit;
}
if ($path === '/boards/csv' && $method === 'POST') {
    admin_action_gate('csv_import_enabled', '/boards');
    admin_action_gate('generate_enabled', '/boards');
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
    admin_action_gate('csv_import_enabled', '/boards');
    admin_action_gate('generate_enabled', '/boards');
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
                ]),
                'search' => ($r['search_queries'] ?? '') !== '' ? (CsvImport::parsePairs($r['search_queries']) ?? []) : [],
                'children' => ($r['location_children'] ?? '') !== '' ? (CsvImport::parseLocationChildren($r['location_children']) ?? []) : [],
            ]));
        $n++;
    }
    flash('ok', "Imported {$n} board(s) from CSV — your own TikTok Studio export.");
    redirect('/boards');
}

if (preg_match('#^/boards/(\d+)$#', $path, $m)) {
    admin_gate('boards_enabled', 'Video analysis boards');
    $board = BoardService::find($wid, (int)$m[1]);
    if (!$board) {
        // fix233: purani cached page ka direct /boards/{id} link stale
        // ho to generic 404 ki jagah usi video ke resolver par bhejo
        // (board dobara resolve/create ho jayega); ref na ho to own
        // profile. More insights se 404 kabhi nahi.
        $st = Database::pdo()->prepare('SELECT profile_video_ref FROM analytics_boards WHERE id=? AND workspace_id=?');
        $st->execute([(int)$m[1], $wid]);
        $ref = (string)($st->fetchColumn() ?: '');
        if (preg_match('#^profile:(\d+):(\d+)$#', $ref, $rm)) {
            redirect('/profiles/' . (int)$rm[1] . '/videos/' . (int)$rm[2] . '/insights');
        }
        $own = FeedService::ownProfile($wid);
        redirect($own ? '/profiles/' . (int)$own['id'] : '/home?tab=foryou');
    }
    // fix78: backfill random Temporary placeholders for boards
    // created before the fill existed (e.g. a fetched board whose
    // average watch / total play still shows "Not available").
    // addPlaceholders only fills sections that are empty, so a
    // complete board is untouched; the board is re-read after a
    // fill so the render uses the stored values (never a fresh
    // random per load — the stored value is stable).
    if (BoardService::needsPlaceholders($board)) {
        BoardService::addPlaceholders($wid, (int)$user['id'], $board);
        $board = BoardService::find($wid, (int)$m[1]);
        if (!$board) not_found();
    }
    // Phase 2: tabs Inspiration / Overview / Viewers / Engagement; Editor
    // Mode via ?mode=edit (editors only — viewers are read-only).
    $tab = in_array($_GET['tab'] ?? '', ['inspiration', 'overview', 'viewers', 'engagement'], true) ? $_GET['tab'] : 'overview';
    // fix199: har video-board tab alag control.
    if (!AdminControl::allowed('board_' . $tab . '_enabled')) {
        if ($tab !== 'overview' && AdminControl::allowed('board_overview_enabled')) {
            redirect('/boards/' . (int)$m[1] . '?tab=overview');
        }
        admin_blocked_page('This board section is turned off by the admin right now.');
    }
    $mode = (($_GET['mode'] ?? '') === 'edit' && AdminControl::editorAllowed('board_editor')) ? 'edit' : 'view';
    // Round 19: the tapped Key metrics tile (?tile=total_play etc.)
    // picks which trend the chart below shows; default is views.
    $tile = in_array($_GET['tile'] ?? '', ['views', 'total_play', 'avg_watch', 'watched_full', 'new_followers'], true) ? $_GET['tile'] : 'views';
    if ($mode === 'edit' && !Auth::canEdit()) {
        flash('err', 'Viewers are read-only — only owner, admin or editor can open Editor Mode.');
        redirect('/boards/' . $m[1]);
    }
    // Round 61: "View data for other posts" — the 3 thumbnails are
    // picked randomly at board creation and stored with the board
    // (fixed per board); otherPostsThumbs() backfills boards created
    // before Round 61 on first view (never re-picks a valid stored
    // set). The old sibling list (other boards' covers) is gone: the
    // card now always shows 3 random thumbnails, even with one board.
    $otherThumbs = BoardService::otherPostsThumbs((int)$m[1], $board['thumbnail_path'] ?? '');
    View::render('boards/show', ['board' => $board, 'otherThumbs' => $otherThumbs, 'active' => 'analytics', 'tab' => $tab, 'mode' => $mode, 'hideChrome' => true, 'tile' => $tile,
        // The preview URL lives ON the board now (zero-bug loop round
        // 5) so the player renders on every fresh load; the session
        // stash is only a fallback for boards made before it existed.
        'saved' => isset($_GET['saved']), 'previewUrl' => ($board['video_preview_url'] ?? '') !== '' ? (string)$board['video_preview_url'] : ($_SESSION['board_preview'][(int)$m[1]] ?? '')], $board['title']);
    exit;
}
// Phase 2 — Editor Mode save: POST /boards/{id}/analysis.
// One transaction, validation first (nothing saved on failure), changed
// fields marked 'manual' provenance + one audit row. Leaving the editor
// without Save discards edits (no save happens here unless posted).
if (preg_match('#^/boards/(\d+)/analysis$#', $path, $m) && $method === 'POST') {
    admin_editor_gate('board_editor', '/boards/' . (int)$m[1]);
    Auth::requireRole(['owner', 'admin', 'editor']);
    Csrf::requireValid();
    $board = BoardService::find($wid, (int)$m[1]);
    if (!$board) not_found();
    if (fx275_stale_editor($board)) { flash('err', 'A newer save already exists — latest graph loaded, nothing overwritten.'); redirect(fx195_saved('/boards/' . (int)$m[1] . '?mode=edit')); }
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
        'posted_date' => trim($_POST['posted_date'] ?? ''),
        'posted_time' => trim($_POST['posted_time'] ?? ''),
        'metrics_updated_on' => trim($_POST['metrics_updated_on'] ?? ''),
        // fix221/222 editor selects + tick: without these passthroughs the
        // whitelist silently dropped them and untick/realtime never saved.
        'metrics_updated_mode' => trim($_POST['metrics_updated_mode'] ?? ''),
        'trend_note_visible_present' => trim($_POST['trend_note_visible_present'] ?? ''),
        'trend_note_visible' => trim($_POST['trend_note_visible'] ?? ''),
        'custom_text' => trim($_POST['custom_text'] ?? ''),
        'metrics' => $_POST['metrics'] ?? [],
        'series' => $zip2($_POST['series'] ?? [], 'label', 'value'),
        // Round 19 trend series.
        'trend_total_play' => $zip2($_POST['trend_total_play'] ?? [], 'label', 'value'),
        'trend_avg_watch' => $zip2($_POST['trend_avg_watch'] ?? [], 'label', 'value'),
        'trend_watched_full' => $zip2($_POST['trend_watched_full'] ?? [], 'label', 'value'),
        'trend_new_followers' => $zip2($_POST['trend_new_followers'] ?? [], 'label', 'value'),
        'retention' => $zip2($_POST['retention'] ?? [], 't', 'pct'),
        'likes_series' => $zip2($_POST['likes_series'] ?? [], 't', 'pct'),
        'search' => $zip2($_POST['search'] ?? [], 'label', 'pct'),
        'children' => $zip3($_POST['children'] ?? [], 'parent', 'label', 'pct'),
        'words' => $zip2($_POST['words'] ?? [], 'word', 'cnt'),
        // Hidden editor input: which fields the user actually typed in
        // (comma list) — a typed summary wins over a curve recompute,
        // and a placeholder reviewed + saved unchanged still counts as
        // corrected (its Draft marker clears).
        'touched' => trim((string)($_POST['touched'] ?? '')),
        // fix104: Chart labels editor section (per-graph Y/X/start
        // date) + typed chart values, passed through as posted.
        'chart_labels' => is_array($_POST['chart_labels'] ?? null) ? $_POST['chart_labels'] : [],
        'typed_values' => is_array($_POST['typed_values'] ?? null) ? $_POST['typed_values'] : [],
    ];
    // Round 37: Creation Inspiration + notes are view-only now — the
    // editor form no longer submits them. updateAnalysis() only touches
    // a section when its key exists, so the keys are included ONLY when
    // the POST actually carries them (the Create form still does).
    // Including them unconditionally as '' / [] would WIPE the stored
    // inspiration rows + description on every editor Save.
    if (isset($_POST['description'])) $input['description'] = trim($_POST['description']);
    if (isset($_POST['inspiration'])) $input['inspiration'] = $zip3($_POST['inspiration'], 'title', 'author', 'likes');
    $aud = [];
    foreach (['gender', 'age', 'location', 'traffic', 'viewer_type'] as $k) {
        $aud[$k] = $zip2($_POST['audience'][$k] ?? [], 'label', 'pct');
    }
    $input['audience'] = $aud;
    try {
        $thumb = store_upload('thumbnail', ['image/jpeg', 'image/png', 'image/webp', 'image/gif'], 5 * 1024 * 1024);
        $video = store_upload('video', ['video/mp4', 'video/webm', 'video/quicktime'], 50 * 1024 * 1024);
    } catch (Throwable $e) {
        View::render('boards/show', ['board' => $board, 'active' => 'analytics', 'tab' => 'overview', 'mode' => 'edit', 'hideChrome' => true,
            'errors' => [$e->getMessage()], 'oldInput' => $input], $board['title']);
        exit;
    }
    if ($thumb) $input['thumbnail_path'] = $thumb;
    if ($video) $input['video_path'] = $video;
    $res = BoardService::updateAnalysis($wid, (int)$user['id'], $board, $input);
    if (!$res['ok']) {
        View::render('boards/show', ['board' => $board, 'active' => 'analytics', 'tab' => 'overview', 'mode' => 'edit', 'hideChrome' => true,
            'errors' => $res['errors'], 'oldInput' => $input], $board['title']);
        exit;
    }
    flash('ok', 'Saved. Manually entered values are labelled "Manual entry — from your own TikTok Studio record".');
    // Group totals that don't add to ~100% are a WARNING, not a block —
    // the save already went through; the user sees what to check.
    if (!empty($res['warnings'])) flash('warn', 'Saved, but please check: ' . implode(' ', $res['warnings']));
    // ?saved=1: board pages are chrome-free (flashes are hidden with
    // the chrome), so the confirmation renders on the board itself.
    // Round 19: keep the active Key metrics tile (?tile=) across the
    // redirect — the editor carries it in a hidden input, updated
    // whenever a trend pill is tapped; without it the view always
    // fell back to the views chart after Save.
    $savedTile = in_array($_POST['tile'] ?? '', ['views', 'total_play', 'avg_watch', 'watched_full', 'new_followers'], true) ? (string)$_POST['tile'] : 'views';
    redirect(fx195_saved('/boards/' . $m[1] . ($savedTile !== 'views' ? '?tile=' . $savedTile : '')));
}
if (preg_match('#^/boards/(\d+)/edit$#', $path, $m) && $method === 'POST') {
    admin_editor_gate('board_editor', '/boards/' . (int)$m[1]);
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
    // fix196: board details save bhi saved-token fresh view par —
    // cached purani copy title/status purana na dikhaye.
    redirect(fx195_saved('/boards/' . $m[1]));
}
if (preg_match('#^/boards/(\d+)/delete$#', $path, $m) && $method === 'POST') {
    admin_action_gate('board_delete_enabled', '/boards/' . (int)$m[1]);
    admin_editor_gate('board_editor', '/boards');
    Auth::requireRole(['owner', 'admin', 'editor']);
    Csrf::requireValid();
    BoardService::delete($wid, (int)$user['id'], (int)$m[1]);
    flash('ok', 'Board deleted.');
    redirect('/boards');
}
// Dismiss the "Complete your board" hint for this board (session-only:
// it reappears only if the board is still incomplete in a new session).
if (preg_match('#^/boards/(\d+)/hint-dismiss$#', $path, $m) && $method === 'POST') {
    Auth::requireRole(['owner', 'admin', 'editor']);
    Csrf::requireValid();
    $board = BoardService::find($wid, (int)$m[1]);
    if (!$board) not_found();
    $_SESSION['complete_hint_dismissed'][(int)$m[1]] = true;
    redirect('/boards/' . $m[1]);
}

// ---------- Admin Panel: full control (fix198, owner/admin only) ----------
if ($path === '/admin' && $method === 'GET') {
    Auth::requireRole(['owner', 'admin']);
    View::render('admin/index', [
        'control' => AdminControl::all(), 'stats' => AdminControl::stats($wid),
        'profiles' => FeedService::allProfiles($wid), 'ownProfile' => FeedService::ownProfile($wid),
        'recentAudit' => Audit::recent($wid, 10), 'jobs' => AdminControl::jobs($wid, 10),
        'backupConfigured' => !empty(Backup::status()['configured']),
        'backupStatus' => Backup::status(), 'workspaces' => AdminControl::workspaces(),
        'dailyDiag' => DailyHomeService::diagnostics($wid),
        'analytics' => AdminControl::analyticsOverview($wid), 'currentWid' => $wid,
        'adminLoginEmail' => AdminControl::text('admin_login_email'),
        'active' => 'settings'], 'Admin Control Centre');
    exit;
}
// fix326: har admin section ka apna page (sidebar navigation).
if ($path === '/admin/workspaces' && $method === 'GET') {
    Auth::requireRole(['owner', 'admin']);
    View::render('admin/workspaces', ['workspaces' => AdminControl::workspaces(),
        'currentWid' => $wid, 'active' => 'settings'], 'Admin workspaces');
    exit;
}
if ($path === '/admin/daily' && $method === 'GET') {
    Auth::requireRole(['owner', 'admin']);
    View::render('admin/daily', ['dailyDiag' => DailyHomeService::diagnostics($wid),
        'active' => 'settings'], 'Admin Daily-15');
    exit;
}
if ($path === '/admin/analytics' && $method === 'GET') {
    Auth::requireRole(['owner', 'admin']);
    View::render('admin/analytics', ['analytics' => AdminControl::analyticsOverview($wid),
        'stats' => AdminControl::stats($wid), 'active' => 'settings'], 'Admin analytics');
    exit;
}
if ($path === '/admin/settings' && $method === 'GET') {
    Auth::requireRole(['owner', 'admin']);
    View::render('admin/settings', ['control' => AdminControl::all(),
        'profiles' => FeedService::allProfiles($wid), 'ownProfile' => FeedService::ownProfile($wid),
        'adminLoginEmail' => AdminControl::text('admin_login_email'),
        'active' => 'settings'], 'Admin settings');
    exit;
}
if ($path === '/admin/diagnostics' && $method === 'GET') {
    Auth::requireRole(['owner', 'admin']);
    View::render('admin/diagnostics', ['control' => AdminControl::all(),
        'stats' => AdminControl::stats($wid), 'backupStatus' => Backup::status(),
        'jobs' => AdminControl::jobs($wid, 20), 'active' => 'settings'], 'Admin diagnostics');
    exit;
}
if (preg_match('#^/admin/workspaces/(\d+)/(disable|enable|delete)$#', $path, $m) && $method === 'POST') {
    Auth::requireRole(['owner', 'admin']);
    Csrf::requireValid();
    $target = (int)$m[1];
    if ($target === $wid) { flash('err', 'Apna current workspace disable/delete nahi kar sakte.'); redirect('/admin/workspaces'); }
    if ($m[2] === 'delete') {
        if (($_POST['confirm'] ?? '') !== 'DELETE') { flash('err', 'Delete ke liye DELETE type karke confirm karein.'); redirect('/admin/workspaces'); }
        try { AdminControl::deleteWorkspace($target); flash('ok', 'Workspace #' . $target . ' delete ho gaya.'); }
        catch (Throwable $e) { flash('err', 'Delete fail: ' . $e->getMessage()); }
        Audit::log($wid, (int)$user['id'], 'admin.workspace.delete', 'workspace', $target, 'Workspace deleted');
    } else {
        AdminControl::setWorkspaceDisabled($target, $m[2] === 'disable');
        Audit::log($wid, (int)$user['id'], 'admin.workspace.' . $m[2], 'workspace', $target, 'Workspace ' . $m[2] . 'd');
        flash('ok', 'Workspace #' . $target . ' ' . ($m[2] === 'disable' ? 'disable' : 'enable') . ' ho gaya.');
    }
    redirect('/admin/workspaces');
}
if ($path === '/admin/daily/run' && $method === 'POST') {
    Auth::requireRole(['owner', 'admin']);
    Csrf::requireValid();
    $spawned = DailyHomeService::maybeSpawn($wid, (int)$user['id']);
    Audit::log($wid, (int)$user['id'], 'admin.daily.run', 'feed', null, 'Daily-15 manual trigger');
    flash('ok', $spawned ? 'Daily-15 fetch worker start ho gaya — status yahan dekhein.' : 'Daily-15 abhi due nahi / worker pehle se chal raha hai — status yahan dekhein.');
    redirect('/admin/daily');
}
if ($path === '/admin/feed/refresh' && $method === 'POST') {
    Auth::requireRole(['owner', 'admin']);
    Csrf::requireValid();
    FeedService::regenerateDay($wid, 'home');
    FeedService::regenerateDay($wid, 'friends');
    Audit::log($wid, (int)$user['id'], 'admin.feed.refresh', 'feed', null, 'Home/Friends re-shuffled');
    flash('ok', 'Home + Friends feed refresh (re-shuffle) ho gaya.');
    redirect('/admin/daily');
}
if ($path === '/admin/control' && $method === 'POST') {
    Auth::requireRole(['owner', 'admin']);
    Csrf::requireValid();
    // Main profile validate: sirf isi workspace ka profile.
    $mainId = (int)($_POST['main_profile_id'] ?? 0);
    if ($mainId > 0 && !ProfileService::find($wid, $mainId)) {
        flash('err', 'Main profile not found in this workspace.');
        redirect('/admin/settings');
    }
    AdminControl::save($_POST);
    Audit::log($wid, (int)$user['id'], 'admin.control.update', 'settings', null,
        'Full control settings updated (maintenance ' . (isset($_POST['maintenance_mode']) ? 'ON' : 'OFF')
        . ', editor ' . (isset($_POST['editor_mode']) ? 'ON' : 'LOCKED') . ')');
    flash('ok', 'Full control saved — changes user panel par foran apply ho gaye hain.');
    redirect('/admin/settings');
}
if ($path === '/admin/credentials' && $method === 'POST') {
    Auth::requireRole(['owner', 'admin']);
    Csrf::requireValid();
    if (isset($_POST['clear_credentials'])) {
        AdminControl::clearAdminCredentials();
        Audit::log($wid, (int)$user['id'], 'admin.credentials.clear', 'settings', null, 'Admin email/password login removed');
        flash('ok', 'Admin email/password login band kar diya gaya hai. Access key login waisa hi chalega.');
        redirect('/admin/settings');
    }
    $err = AdminControl::setAdminCredentials($wid, (int)$user['id'],
        trim((string)($_POST['admin_email'] ?? '')), (string)($_POST['admin_password'] ?? ''),
        (string)($_POST['admin_password_confirm'] ?? ''));
    if ($err !== null) { flash('err', $err); redirect('/admin/settings'); }
    Audit::log($wid, (int)$user['id'], 'admin.credentials.update', 'settings', null,
        'Admin email/password login set for ' . trim((string)($_POST['admin_email'] ?? '')));
    flash('ok', 'Admin login set ho gaya hai — Inbox search icon se email/password se Admin Panel khulega.');
    redirect('/admin/settings');
}
if ($path === '/admin/profiles' && $method === 'GET') {
    Auth::requireRole(['owner', 'admin']);
    $q = trim((string)($_GET['q'] ?? ''));
    View::render('admin/profiles', ['profiles' => AdminControl::profiles($wid, $q), 'q' => $q,
        'control' => AdminControl::all(), 'active' => 'settings'], 'Admin profiles');
    exit;
}
if (preg_match('#^/admin/profiles/(\d+)/(main|avatar|delete)$#', $path, $m) && $method === 'POST') {
    Auth::requireRole(['owner', 'admin']);
    Csrf::requireValid();
    $pid = (int)$m[1]; $action = $m[2];
    $prof = ProfileService::find($wid, $pid);
    if (!$prof) not_found();
    if ($action === 'main') {
        Settings::set('admin_main_profile_id', (string)$pid);
        Audit::log($wid, (int)$user['id'], 'admin.profile.main', 'profile', $pid,
            'Main profile set to @' . $prof['username']);
        flash('ok', 'Main profile set: @' . $prof['username']);
    } elseif ($action === 'avatar') {
        try {
            $avatar = store_upload('avatar', ['image/jpeg', 'image/png', 'image/webp', 'image/gif'], 5 * 1024 * 1024);
        } catch (Throwable $e) {
            flash('err', $e->getMessage()); redirect('/admin/profiles');
        }
        if (!$avatar) { flash('err', 'Avatar image choose karein.'); redirect('/admin/profiles'); }
        Database::pdo()->prepare("UPDATE profiles SET avatar_path=?, updated_at=datetime('now') WHERE id=? AND workspace_id=?")
            ->execute([$avatar, $pid, $wid]);
        FeedService::clearAllProfilesCache();
        Backup::requestBackup();
        Audit::log($wid, (int)$user['id'], 'admin.profile.avatar', 'profile', $pid,
            'Manual avatar uploaded for @' . $prof['username']);
        flash('ok', 'Avatar updated for @' . $prof['username']);
    } else {
        Database::pdo()->prepare('DELETE FROM feed_profiles WHERE workspace_id=? AND profile_id=?')->execute([$wid, $pid]);
        Database::pdo()->prepare('DELETE FROM profiles WHERE id=? AND workspace_id=?')->execute([$pid, $wid]);
        if (AdminControl::text('main_profile_id') === (string)$pid) Settings::set('admin_main_profile_id', '');
        FeedService::clearAllProfilesCache();
        FeedService::invalidateToday($wid);
        Backup::requestBackup();
        Audit::log($wid, (int)$user['id'], 'admin.profile.delete', 'profile', $pid,
            'Profile deleted: @' . $prof['username']);
        flash('ok', 'Profile deleted: @' . $prof['username']);
    }
    redirect('/admin/profiles');
}
if ($path === '/admin/users' && $method === 'GET') {
    Auth::requireRole(['owner', 'admin']);
    View::render('admin/users', ['users' => AdminControl::users($wid), 'active' => 'settings'], 'Admin users');
    exit;
}
if (preg_match('#^/admin/users/(\d+)/(role|revoke-sessions)$#', $path, $m) && $method === 'POST') {
    Auth::requireRole(['owner', 'admin']);
    Csrf::requireValid();
    $uid = (int)$m[1]; $action = $m[2];
    if ($uid === (int)$user['id']) { flash('err', 'Apna khud ka role/session yahan se nahi badal sakte.'); redirect('/admin/users'); }
    $st = Database::pdo()->prepare(
        'SELECT u.display_name, m.role FROM workspace_members m JOIN users u ON u.id=m.user_id
         WHERE m.workspace_id=? AND m.user_id=?');
    $st->execute([$wid, $uid]);
    $target = $st->fetch();
    if (!$target) not_found();
    if ($action === 'role') {
        $role = (string)($_POST['role'] ?? '');
        if ($target['role'] === 'owner') { flash('err', 'Owner ka role yahan se nahi badalta.'); redirect('/admin/users'); }
        if (!in_array($role, ['admin', 'editor', 'viewer'], true)) { flash('err', 'Unknown role.'); redirect('/admin/users'); }
        Database::pdo()->prepare('UPDATE workspace_members SET role=? WHERE workspace_id=? AND user_id=?')
            ->execute([$role, $wid, $uid]);
        Database::pdo()->prepare('UPDATE access_keys SET role=? WHERE workspace_id=? AND user_id=?')
            ->execute([$role, $wid, $uid]);
        Audit::log($wid, (int)$user['id'], 'admin.user.role', 'user', $uid,
            $target['display_name'] . ' role ' . $target['role'] . ' -> ' . $role);
        flash('ok', $target['display_name'] . ' ka role ab ' . $role . ' hai.');
    } else {
        try {
            Database::pdo()->prepare('DELETE FROM remember_tokens WHERE workspace_id=? AND user_id=?')
                ->execute([$wid, $uid]);
        } catch (Throwable) {}
        Audit::log($wid, (int)$user['id'], 'admin.user.revoke_sessions', 'user', $uid,
            $target['display_name'] . ' sessions revoked');
        flash('ok', $target['display_name'] . ' ke sessions revoke ho gaye hain.');
    }
    redirect('/admin/users');
}
if ($path === '/admin/inbox' && $method === 'GET') {
    Auth::requireRole(['owner', 'admin']);
    View::render('admin/inbox', ['chats' => AdminControl::inboxChats($wid),
        'unreadTotal' => AdminControl::stats($wid)['inbox_unread'],
        'control' => AdminControl::all(), 'active' => 'settings'], 'Inbox control');
    exit;
}
if ($path === '/admin/inbox/mark-all-read' && $method === 'POST') {
    Auth::requireRole(['owner', 'admin']);
    Csrf::requireValid();
    Database::pdo()->prepare("UPDATE inbox_chats SET unread=0, updated_at=datetime('now') WHERE workspace_id=?")
        ->execute([$wid]);
    Audit::log($wid, (int)$user['id'], 'admin.inbox.mark_all_read', 'inbox', null, 'All inbox chats marked read');
    flash('ok', 'Inbox ke tamam chats read mark ho gaye hain.');
    redirect('/admin/inbox');
}
if (preg_match('#^/admin/inbox/(\d+)/unread$#', $path, $m) && $method === 'POST') {
    Auth::requireRole(['owner', 'admin']);
    Csrf::requireValid();
    $unread = max(0, min(999, (int)($_POST['unread'] ?? 0)));
    Database::pdo()->prepare("UPDATE inbox_chats SET unread=?, updated_at=datetime('now') WHERE id=? AND workspace_id=?")
        ->execute([$unread, (int)$m[1], $wid]);
    Audit::log($wid, (int)$user['id'], 'admin.inbox.unread', 'inbox', (int)$m[1], 'Unread set to ' . $unread);
    flash('ok', 'Unread count set: ' . $unread);
    redirect('/admin/inbox');
}
// fix199: inbox chat ka full control — name/preview/pinned/muted/delete.
if (preg_match('#^/admin/inbox/(\d+)/(edit|delete)$#', $path, $m) && $method === 'POST') {
    Auth::requireRole(['owner', 'admin']);
    Csrf::requireValid();
    if ($m[2] === 'delete') {
        Database::pdo()->prepare('DELETE FROM inbox_chats WHERE id=? AND workspace_id=?')
            ->execute([(int)$m[1], $wid]);
        Audit::log($wid, (int)$user['id'], 'admin.inbox.delete', 'inbox', (int)$m[1], 'Inbox chat deleted');
        flash('ok', 'Chat delete ho gaya hai.');
    } else {
        Database::pdo()->prepare(
            "UPDATE inbox_chats SET name=?, preview=?, pinned=?, muted=?, updated_at=datetime('now') WHERE id=? AND workspace_id=?")
            ->execute([mb_substr(trim((string)($_POST['name'] ?? '')), 0, 120),
                mb_substr(trim((string)($_POST['preview'] ?? '')), 0, 200),
                isset($_POST['pinned']) ? 1 : 0, isset($_POST['muted']) ? 1 : 0,
                (int)$m[1], $wid]);
        Audit::log($wid, (int)$user['id'], 'admin.inbox.edit', 'inbox', (int)$m[1], 'Inbox chat edited');
        flash('ok', 'Chat save ho gaya hai.');
    }
    redirect('/admin/inbox');
}
if ($path === '/admin/audit' && $method === 'GET') {
    Auth::requireRole(['owner', 'admin']);
    View::render('admin/audit', ['entries' => Audit::recent($wid, 100), 'active' => 'settings'], 'Audit log');
    exit;
}
if (preg_match('#^/admin/jobs/(\d+)/cancel$#', $path, $m) && $method === 'POST') {
    Auth::requireRole(['owner', 'admin']);
    Csrf::requireValid();
    Database::pdo()->prepare(
        "UPDATE fetch_jobs SET status='failed', error='Cancelled by admin', updated_at=datetime('now')
         WHERE id=? AND workspace_id=? AND status IN ('queued','running')")
        ->execute([(int)$m[1], $wid]);
    Audit::log($wid, (int)$user['id'], 'admin.job.cancel', 'fetch_job', (int)$m[1], 'Fetch job cancelled by admin');
    flash('ok', 'Fetch job cancel kar diya gaya hai.');
    redirect('/admin/diagnostics');
}

// ---------- Admin Panel: access keys (owner/admin only) ----------
if ($path === '/admin/keys' && $method === 'GET') {
    Auth::requireRole(['owner', 'admin']);
    View::render('admin/keys', ['keys' => AccessKeys::listKeys($wid), 'active' => 'settings'], 'Access keys');
    exit;
}
if ($path === '/admin/keys' && $method === 'POST') {
    Auth::requireRole(['owner', 'admin']);
    Csrf::requireValid();
    $holder = trim($_POST['holder_name'] ?? '');
    $hemail = trim($_POST['holder_email'] ?? '');
    $role = in_array($_POST['role'] ?? '', ['admin', 'editor', 'viewer'], true) ? $_POST['role'] : 'viewer';
    $mode = ($_POST['key_mode'] ?? 'random') === 'manual' ? 'manual' : 'random';
    $manual = trim($_POST['manual_key'] ?? '');
    $expires = trim($_POST['expires_at'] ?? '');
    // fix329: duration lifetime/monthly/custom days/custom date.
    $duration = in_array($_POST['duration'] ?? '', ['lifetime', 'monthly', 'custom_days', 'custom_date'], true)
        ? $_POST['duration'] : 'lifetime';
    $customDays = isset($_POST['custom_days']) && $_POST['custom_days'] !== '' ? (int)$_POST['custom_days'] : null;
    try {
        $created = AccessKeys::createKey($wid, (int)$user['id'], $holder, $hemail, $role, $mode,
            $mode === 'manual' ? $manual : null, $expires === '' ? null : $expires, $duration, $customDays);
    } catch (Throwable $e) {
        View::render('admin/keys', ['keys' => AccessKeys::listKeys($wid), 'active' => 'settings', 'error' => $e->getMessage()], 'Access keys');
        exit;
    }
    Audit::log($wid, (int)$user['id'], 'key.create', 'access_key', $created['id'],
        'key created for ' . $holder . ' (prefix ' . $created['prefix'] . ', role ' . $role . ')');
    // Show the plaintext key ONCE — never stored, never listed again.
    View::render('auth/key_created', [
        'key' => $created['key'], 'holder_name' => $holder, 'holder_email' => $hemail,
        'role' => $role, 'continue_url' => '/admin/keys', 'continue_label' => 'Back to Access keys',
    ], 'Access key created');
    exit;
}
if (preg_match('#^/admin/keys/(\d+)/(revoke|reactivate|delete|unbind)$#', $path, $m) && $method === 'POST') {
    Auth::requireRole(['owner', 'admin']);
    Csrf::requireValid();
    $kid = (int)$m[1];
    $action = $m[2];
    $k = AccessKeys::find($wid, $kid);
    if (!$k) not_found();
    $detail = 'key ' . $action . 'd for ' . $k['holder_name'] . ' (prefix ' . $k['key_prefix'] . ')';
    if ($action === 'unbind') {
        // fix329: device/IP lock reset — agli login par naya bind.
        AccessKeys::unbind($wid, $kid);
        Audit::log($wid, (int)$user['id'], 'key.unbind', 'access_key', $kid,
            'device/IP lock reset for ' . $k['holder_name'] . ' (prefix ' . $k['key_prefix'] . ')');
        flash('ok', 'Key ka device/IP lock reset ho gaya. Agli login jis mobile/IP se hogi, key usi se bind ho jayegi.');
    } elseif ($action === 'delete') {
        AccessKeys::deleteKey($wid, $kid);
        Audit::log($wid, (int)$user['id'], 'key.delete', 'access_key', $kid, $detail);
        flash('ok', 'Access key deleted.');
    } else {
        AccessKeys::setStatus($wid, $kid, $action === 'revoke' ? 'revoked' : 'active');
        Audit::log($wid, (int)$user['id'], $action === 'revoke' ? 'key.revoke' : 'key.reactivate', 'access_key', $kid, $detail);
        flash('ok', $action === 'revoke' ? 'Access key revoked.' : 'Access key reactivated.');
    }
    redirect('/admin/keys');
}

// ---------- Admin Panel: backup (owner/admin only) — Step 3, Phase A ----------
if ($path === '/admin/backup' && $method === 'GET') {
    Auth::requireRole(['owner', 'admin']);
    View::render('admin/backup', ['status' => Backup::status(), 'active' => 'settings'], 'Backup');
    exit;
}
if ($path === '/admin/backup' && $method === 'POST') {
    Auth::requireRole(['owner', 'admin']);
    Csrf::requireValid();
    $res = Backup::runBackup();
    Audit::log($wid, (int)$user['id'], 'backup.run', 'backup', null, $res['message']);
    flash($res['ok'] ? 'ok' : 'err', $res['message']);
    redirect('/admin/backup');
}
if ($path === '/admin/backup/restore' && $method === 'POST') {
    Auth::requireRole(['owner', 'admin']);
    Csrf::requireValid();
    $res = Backup::runRestore(true);
    Audit::log($wid, (int)$user['id'], 'backup.restore', 'backup', null, $res['message']);
    flash($res['ok'] ? 'ok' : 'err', $res['message']);
    redirect('/admin/backup');
}

// ---------- Admin Panel: Home / Friends feed (owner/admin only) — Step 9 ----------
// Which fetched profiles feed Home and Friends, whether each counts
// as followed or suggested in Friends, today's picked counts, and
// buttons to re-shuffle today's pick (new random salt + rebuild).
if ($path === '/admin/feed' && $method === 'GET') {
    Auth::requireRole(['owner', 'admin']);
    $profiles = FeedService::allProfiles($wid);
    // fix36: the feed pool (29 accounts, rotation, refresh) — the
    // view renders the Pool section from these.
    // fix48: the latest avatar-backfill run (if any) + its
    // per-profile rows, so the page shows the run's live progress.
    $avatarRun48 = ProfileService::latestAvatarBackfillRun($wid);
    // fix54: the latest video warm-up run + live readiness, so the
    // page shows whether the reels are ready to play instantly.
    $warmupStatus = FeedWarmupService::status($wid);
    View::render('admin/feed', ['profiles' => $profiles, 'settings' => FeedService::profileSettings($wid),
        'home' => FeedService::dayInfo($wid, 'home'), 'friends' => FeedService::dayInfo($wid, 'friends'),
        'homeSet' => FeedService::homeSetInfo($wid),
        'poolAccounts' => PoolService::accountsWithProfiles($wid),
        'poolRefresh' => PoolService::refreshInfo(),
        'poolMissing' => PoolService::missingProfileAccounts($wid),
        'avatarMissing' => ProfileService::missingAvatarProfiles($wid),
        'avatarBackfillRun' => $avatarRun48,
        'avatarBackfillResults' => $avatarRun48 !== null ? ProfileService::avatarBackfillRunResults((int)$avatarRun48['id']) : [],
        'warmupStatus' => $warmupStatus,
        // fix251: Admin 10-links Home setup — latest run + progress.
        'homeLinksRun' => HomeLinksService::latestRun($wid),
        'dailyDiag' => DailyHomeService::diagnostics($wid), // fix274
        'active' => 'settings'], 'Feed settings');
    exit;
}
if ($path === '/admin/feed' && $method === 'POST') {
    Auth::requireRole(['owner', 'admin']);
    Csrf::requireValid();
    $action = (string)($_POST['action'] ?? 'save');
    if ($action === 'home_links_fetch') {
        // fix251: Admin 10 video links -> fetch + download + Home/
        // Friends set setup (background worker, sequential). User ka
        // system: links paste karo, Fetch videos click karo, wohi
        // 10 videos Home par instantly play hon — profile fetch se
        // koi lena dena nahi.
        $parsed = HomeLinksService::parseLinks((string)($_POST['home_video_links'] ?? ''));
        if ($parsed['links'] === []) {
            flash('err', 'Koi valid TikTok video link nahi mila — ek line mein ek video link paste karo (zyada se zyada 10).');
        } else {
            $started = HomeLinksService::startRun($wid, (int)$user['id'], $parsed['links']);
            if (!($started['ok'] ?? false)) {
                flash('err', 'Fetch worker start nahi ho saka — kuch download nahi hua. Dobara try karo.');
            } elseif (!empty($started['already'])) {
                flash('ok', 'Ek fetch pehle se chal raha hai — neeche us ki live progress dekho, doosra start nahi kiya.');
            } else {
                $msg = count($parsed['links']) . ' video link(s) fetch ho rahe hain (background mein, ek ek karke) — data, cover, avatar, music cover aur video file download hogi, phir wohi videos Home/Friends set ban jayengi. Progress neeche dekho; page reload karne se update milega.';
                if ($parsed['extra'] > 0) $msg .= ' Sirf pehle 10 liye gaye, ' . $parsed['extra'] . ' extra chhod diye.';
                if ($parsed['invalid'] !== []) $msg .= ' Invalid lines skip: ' . implode(', ', array_slice($parsed['invalid'], 0, 3)) . (count($parsed['invalid']) > 3 ? '…' : '');
                flash('ok', $msg);
            }
            try {
                Audit::log($wid, (int)$user['id'], 'feed.home_links_fetch', 'feed', (int)($started['run_id'] ?? 0),
                    count($parsed['links']) . ' links');
            } catch (Throwable) {}
        }
    } elseif ($action === 'regen_home') {
        FeedService::regenerateDay($wid, 'home');
        flash('ok', "Today's Home feed was re-shuffled.");
    } elseif ($action === 'regen_friends') {
        FeedService::regenerateDay($wid, 'friends');
        flash('ok', "Today's Friends feed was re-shuffled.");
    } elseif ($action === 'pool_refresh_interval') {
        // fix36: how often the pool rotates to fresh accounts. The
        // interval is UNSETTLED with the user (1–2 weeks or monthly)
        // — the admin can set it here; the default is 14 days and
        // must be confirmed before it is treated as agreed. (The
        // interval is a single app-wide setting, not per workspace.)
        $days = (int)($_POST['pool_refresh_interval_days'] ?? 0);
        if ($days < PoolService::REFRESH_INTERVAL_MIN_DAYS || $days > PoolService::REFRESH_INTERVAL_MAX_DAYS) {
            flash('err', 'Refresh interval must be between ' . PoolService::REFRESH_INTERVAL_MIN_DAYS . ' and ' . PoolService::REFRESH_INTERVAL_MAX_DAYS . ' days.');
        } else {
            PoolService::setRefreshInterval($days);
            flash('ok', 'Pool refresh interval set to ' . $days . ' days. (Interval not yet confirmed with the user — treat as provisional.)');
        }
    } elseif ($action === 'pool_refresh') {
        // fix36: retire the old pool, activate the supplied fresh
        // accounts (one username or link per line). Discovery of the
        // fresh accounts is a HUMAN step — the admin pastes the
        // links the user sent; the app never invents accounts.
        // refresh() also invalidates today's feeds.
        $parsed = PoolService::parseUsernames((string)($_POST['pool_usernames'] ?? ''));
        $bad = $parsed['invalid'];
        $names = $parsed['usernames'];
        if ($names === []) {
            flash('err', 'No valid usernames — paste one TikTok username or profile link per line.');
        } else {
            PoolService::refresh($wid, $names);
            $msg = 'Pool refreshed: ' . count($names) . ' fresh account(s) activated, the old pool retired. Fetch the new accounts below, then re-shuffle today’s feeds.';
            if ($bad !== []) $msg .= ' Skipped invalid lines: ' . implode(', ', array_slice($bad, 0, 5)) . (count($bad) > 5 ? '…' : '');
            flash('ok', $msg);
        }
    } elseif ($action === 'pool_fetch_missing') {
        // fix38: revive a DEAD queue before enqueueing. The live
        // 28-job pool fetch (started 04:34 PKT 2026-12-08) DIED with
        // 0/29 fetched and no job running: its 'running' job kept a
        // stale heartbeat and the rest sat 'queued' forever, because
        // nothing re-triggered the worker — and this button only
        // spawned one when it enqueued NEW jobs, so a click on the
        // dead queue reported "already fetched" and did nothing.
        // Sweep the stale job to failed (so it re-queues below),
        // then ALWAYS (re)start the worker while ANY job is queued.
        FetchJobService::sweepStale($wid);
        // fix36: enqueue a background fetch job for every pool
        // account with no stored profile yet; one worker runs them
        // SEQUENTIALLY (bin/pool-fetch.php) so TikTok never sees a
        // concurrent yt-dlp burst.
        $ids = PoolService::enqueueMissingFetches($wid, (int)$user['id']);
        $n = count($ids);
        $queued = count(FetchJobService::queuedJobs($wid));
        if ($queued === 0) {
            flash('ok', 'Every pool account already has a fetched profile.');
        } else {
            FetchJobService::spawnPoolWorker($wid);
            $msg = $n > 0
                ? $n . ' pool fetch job(s) queued'
                : 'No new jobs — ' . $queued . ' pool fetch job(s) already queued, restarting the worker';
            flash('ok', $msg . ' — they run one at a time in the background (a full 25-account fetch takes a while). Check the Inbox/Home feeds after they finish.');
        }
    } elseif ($action === 'avatar_backfill') {
        // fix44: download the avatar photo of every fetched profile
        // that has no usable LOCAL avatar file, one at a time in the
        // background (bin/avatar-backfill.php). The rail falls back
        // to the remote TikTok URL when the local file is missing —
        // a signed URL that expires, so the <img> 403s and
        // onerror="this.remove()" leaves the grey silhouette for
        // every reel. Idempotent: profiles with a local avatar are
        // skipped, so re-running is safe. The rails pick the photos
        // up automatically at render time (refreshAvatars reads the
        // profile's current avatar) — no re-shuffle needed.
        // fix48: the run is recorded in the DB and shown on this
        // page (see the run card below) — fix44's run was invisible,
        // so a run that finished with every profile failed looked
        // identical to a worker that never started. A second click
        // while a run is in progress is refused (the worker claims
        // the run), and a spawn failure is reported honestly instead
        // of flashing "started".
        $missing = ProfileService::missingAvatarProfiles($wid);
        if ($missing === []) {
            flash('ok', 'Every fetched profile already has a local avatar photo.');
        } elseif (($running48 = ProfileService::runningAvatarBackfillRun($wid)) !== null) {
            $done48 = (int)($running48['stored'] ?? 0) + (int)($running48['no_avatar'] ?? 0) + (int)($running48['failed'] ?? 0);
            flash('ok', 'An avatar backfill is already running since ' . (string)($running48['started_at'] ?? '') . ' (' . $done48 . '/' . (int)($running48['total'] ?? 0) . ' done so far) — watch its progress below instead of starting another.');
        } elseif (!FetchJobService::spawnAvatarBackfillWorker($wid)) {
            flash('err', 'The avatar backfill worker could not be started on the server — nothing was downloaded. Try again; if it keeps failing, the server cannot launch background workers.');
        } else {
            flash('ok', 'Avatar backfill started for ' . count($missing) . ' profile(s) — they download one at a time in the background. Watch the run below for live progress (stored / no avatar / failed per profile); the Home/Friends rails pick the photos up automatically.');
        }
    } elseif ($action === 'feed_warmup') {
        // fix54: download the weekly Home set (10, fix67 — Friends
        // is the same 10) + the own profile's latest 10 into local
        // storage, one at a time in the background (bin/feed-warmup.php), so the reels play
        // instantly with no "Loading video…". Idempotent: videos
        // already on disk are skipped. A second click while a run is
        // in progress is refused (the worker claims the run).
        $wu = FeedWarmupService::status($wid);
        if (!empty($wu['running'])) {
            $run = $wu['run'];
            flash('ok', 'A video warm-up is already running since ' . (string)($run['started_at'] ?? '') . ' (' . (int)($wu['ready'] ?? 0) . '/' . (int)($wu['total'] ?? 0) . ' videos ready so far) — watch its progress below instead of starting another.');
        } elseif ((int)($wu['missing'] ?? 0) === 0) {
            flash('ok', 'Every feed + profile video is already downloaded (' . (int)($wu['total'] ?? 0) . '/' . (int)($wu['total'] ?? 0) . ' ready) — the reels play instantly.');
        } elseif (!FeedWarmupService::requestWarmup($wid)) {
            flash('err', 'The video warm-up worker could not be started on the server — nothing was downloaded. Try again; if it keeps failing, the server cannot launch background workers.');
        } else {
            flash('ok', 'Video warm-up started for ' . (int)($wu['missing'] ?? 0) . ' missing video(s) — they download one at a time in the background. Watch the run below for live progress; the Home/Friends reels pick the files up automatically.');
        }
    } elseif ($action === 'backfill_profile') {
        // h10: backfill one profile's avatar URL + per-video
        // engagement from the freshest fetch of the SAME username
        // (profiles fetched before the s9corr TikWM enrichment carry
        // no likes/comments/saves/shares/music/region, so the profile
        // player rail reads 0/—/0 while the feed — pooled from the
        // freshest fetch — shows the real counts). Empty-only, matched
        // by video_id else by position when the counts are equal;
        // nothing is ever overwritten or invented. After a backfill,
        // re-shuffle today's feeds so the new values reach the feed.
        $pid = (int)($_POST['profile_id'] ?? 0);
        $n = ProfileService::backfillFromFreshest($wid, $pid);
        if ($n === null) flash('err', 'No fresher fetch of that account exists to backfill from.');
        else flash('ok', 'Backfilled ' . $n . ' video(s) + avatar from the freshest fetch of the same account. Re-shuffle today’s feeds to apply it.');
    } else {
        foreach (FeedService::allProfiles($wid) as $p) {
            $pid = (int)$p['id'];
            FeedService::saveProfileSettings($wid, $pid,
                isset($_POST['home_' . $pid]), isset($_POST['friends_' . $pid]),
                (string)($_POST['status_' . $pid] ?? 'suggested'));
        }
        flash('ok', 'Feed settings saved. New settings apply from tomorrow’s daily pick.');
    }
    redirect('/admin/feed');
}

// ---------- Admin Panel: all boards (owner/admin only) — Step 3, Phase B ----------
if ($path === '/admin/boards' && $method === 'GET') {
    Auth::requireRole(['owner', 'admin']);
    View::render('admin/boards', ['boards' => BoardService::adminList($wid), 'totals' => BoardService::adminTotals($wid), 'active' => 'settings'], 'All boards');
    exit;
}
if (preg_match('#^/admin/boards/(\\d+)/delete$#', $path, $m) && $method === 'POST') {
    Auth::requireRole(['owner', 'admin']);
    Csrf::requireValid();
    $b = BoardService::find($wid, (int)$m[1]);
    if (!$b) not_found();
    BoardService::delete($wid, (int)$user['id'], (int)$m[1]);
    flash('ok', 'Board deleted.');
    redirect('/admin/boards');
}

if ($path === '/settings' && $method === 'GET') {
    admin_gate('settings_enabled', 'Settings');
    View::render('settings', ['workspace' => $ws, 'active' => 'settings', 'announcement' => AdminControl::enabled('announcement_enabled') ? AdminControl::text('announcement_text') : '',
        'myKeys' => AccessKeys::myKeys($wid, (int)$user['id'])], 'Settings');
    exit;
}
// ---------- Admin Panel: Apify settings (owner/admin only) ----------
// Paste the Apify API key + Actor ID in the app instead of only via env
// vars. Resolution order: settings table first, then env vars, then the
// default actor (see ApifyClient). The key value is NEVER logged.
if ($path === '/admin/apify' && $method === 'GET') {
    Auth::requireRole(['owner', 'admin']);
    View::render('admin/apify', ['active' => 'settings'], 'Apify settings');
    exit;
}
if ($path === '/admin/apify' && $method === 'POST') {
    Auth::requireRole(['owner', 'admin']);
    Csrf::requireValid();
    if (isset($_POST['clear_key'])) {
        Settings::delete('apify_api_key');
        Audit::log($wid, (int)$user['id'], 'apify.settings.update', 'settings', null,
            'Apify settings updated; saved API key cleared');
        flash('ok', 'Saved API key cleared. Link fetch now uses the environment key, if one is set.');
        redirect('/admin/apify');
    }
    $key = trim($_POST['apify_api_key'] ?? '');
    $actor = trim($_POST['apify_actor_id'] ?? '');
    $actor2 = trim($_POST['apify_actor2_id'] ?? '');
    $err = null;
    if ($key !== '' && strlen($key) > 200) $err = 'API key is too long (max 200 characters).';
    if ($err === null && $actor !== '' && !preg_match('#^[A-Za-z0-9][A-Za-z0-9/_.\-]*$#', $actor)) {
        $err = 'Actor ID looks invalid — use the actor name, e.g. socialscrapers/tiktok-scraper.';
    }
    if ($err === null && $actor2 !== '' && !preg_match('#^[A-Za-z0-9][A-Za-z0-9/_.\-]*$#', $actor2)) {
        $err = 'Second Actor ID looks invalid — use the actor name, e.g. clockworks/tiktok-scraper.';
    }
    if ($err !== null) {
        View::render('admin/apify', ['active' => 'settings', 'error' => $err], 'Apify settings');
        exit;
    }
    // Empty key field keeps the existing saved key; a new key replaces it.
    if ($key !== '') Settings::set('apify_api_key', $key);
    // Empty actor field falls back to the env var, or the default actor.
    if ($actor !== '') Settings::set('apify_actor_id', $actor);
    else Settings::delete('apify_actor_id');
    // Empty second-actor field falls back to the env var, or the default.
    if ($actor2 !== '') Settings::set('apify_actor2_id', $actor2);
    else Settings::delete('apify_actor2_id');
    Audit::log($wid, (int)$user['id'], 'apify.settings.update', 'settings', null,
        'Apify settings updated; key ' . ($key !== '' ? 'saved' : 'kept') . ', actor ' . ApifyClient::actorId() . ', second actor ' . ApifyClient::actor2Id());
    flash('ok', 'Apify settings saved. ' . (ApifyClient::configured()
        ? 'TikTok link fetch is now configured.'
        : 'No API key is set yet, so link fetch stays not configured.'));
    redirect('/admin/apify');
}
// ---------- Admin Panel: Gemini settings (owner/admin only) ----------
// Paste the Gemini API key in the app instead of only via env var.
// Resolution order: settings table first, then GEMINI_API_KEY env var.
// Gemini does the AI work (Generate AI / Generate Graphs) — it never
// fetches TikTok data and never invents demographics/traffic. The key
// value is NEVER logged.
if ($path === '/admin/gemini' && $method === 'GET') {
    Auth::requireRole(['owner', 'admin']);
    View::render('admin/gemini', ['active' => 'settings'], 'Gemini settings');
    exit;
}
if ($path === '/admin/gemini' && $method === 'POST') {
    Auth::requireRole(['owner', 'admin']);
    Csrf::requireValid();
    if (isset($_POST['clear_key'])) {
        Settings::delete('gemini_api_key');
        Audit::log($wid, (int)$user['id'], 'gemini.settings.update', 'settings', null,
            'Gemini settings updated; saved API key cleared');
        flash('ok', 'Saved Gemini key cleared. Generate AI now uses the local starter formulas, or the environment key if one is set.');
        redirect('/admin/gemini');
    }
    $key = trim($_POST['gemini_api_key'] ?? '');
    $err = null;
    if ($key !== '' && strlen($key) > 200) $err = 'API key is too long (max 200 characters).';
    if ($err !== null) {
        View::render('admin/gemini', ['active' => 'settings', 'error' => $err], 'Gemini settings');
        exit;
    }
    // Empty key field keeps the existing saved key; a new key replaces it.
    if ($key !== '') Settings::set('gemini_api_key', $key);
    Audit::log($wid, (int)$user['id'], 'gemini.settings.update', 'settings', null,
        'Gemini settings updated; key ' . ($key !== '' ? 'saved' : 'kept'));
    flash('ok', 'Gemini settings saved. ' . (GeminiClient::configured()
        ? 'Generate AI / Generate Graphs will use Gemini when a key is needed.'
        : 'No Gemini key is set yet, so Generate AI uses the local starter formulas.'));
    redirect('/admin/gemini');
}
if ($path === '/settings/profile' && $method === 'POST') {
    admin_action_gate('settings_enabled', '/dashboard');
    Csrf::requireValid();
    $name = trim($_POST['display_name'] ?? '');
    if ($name === '') { flash('err', 'Display name is required.'); redirect('/settings'); }
    Database::pdo()->prepare("UPDATE users SET display_name=?, updated_at=datetime('now') WHERE id=?")
        ->execute([$name, $user['id']]);
    flash('ok', 'Profile saved.');
    redirect('/settings');
}

// ---------- Appearance: Light / Dark (Settings page) ----------
// One tap switches the whole site — including the analytics board
// pages — and the page re-renders in the new theme immediately (the
// redirect below). Saved in the settings table (workspace-wide, so it
// survives refresh/reload/reopen and applies on every device the user
// signs in on) and mirrored in a long-lived cookie so the login/setup
// pages use it too. Default is Light.
if ($path === '/settings/theme' && $method === 'POST') {
    admin_action_gate('settings_enabled', '/dashboard');
    Csrf::requireValid();
    $t = $_POST['theme'] ?? '';
    if (!in_array($t, ['light', 'dark'], true)) { flash('err', 'Unknown theme — choose Light or Dark.'); redirect('/settings'); }
    Settings::set('theme', $t);
    setcookie('is_theme', $t, ['expires' => time() + 365 * 86400, 'path' => '/', 'samesite' => 'Lax']);
    Audit::log($wid, (int)$user['id'], 'settings.theme', 'settings', null, 'Appearance set to ' . $t);
    flash('ok', 'Appearance set to ' . ucfirst($t) . ' mode.');
    redirect('/settings');
}

not_found();
