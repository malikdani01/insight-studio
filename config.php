<?php
// Insight Studio — configuration. Reads .env (key=value, no quotes needed).
// No secrets are hardcoded here; all credentials come from the environment.
declare(strict_types=1);

$root = __DIR__;
$envFile = $root . '/.env';
$env = [];
if (is_file($envFile)) {
    foreach (file($envFile, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) as $line) {
        $line = trim($line);
        if ($line === '' || str_starts_with($line, '#')) continue;
        [$k, $v] = array_pad(explode('=', $line, 2), 2, '');
        $env[trim($k)] = trim($v, " \t\"'");
    }
}
function envv(string $key, string $default = ''): string {
    global $env;
    return $_SERVER[$key] ?? getenv($key) ?: ($env[$key] ?? $default);
}
define('APP_NAME', envv('APP_NAME', 'Insight Studio'));
define('APP_ENV', envv('APP_ENV', 'local'));
define('APP_URL', envv('APP_URL', envv('RENDER_EXTERNAL_URL', 'http://localhost:8000')));
define('APP_TZ', envv('APP_TIMEZONE', 'UTC'));
// DB_PATH may be relative (e.g. storage/app.sqlite in .env) — resolve it
// against the project root so it works from any working directory / host.
$dbPath = envv('DB_PATH', __DIR__ . '/storage/app.sqlite');
if ($dbPath !== '' && $dbPath[0] !== '/' && !preg_match('/^[A-Za-z]:[\\\\\/]/', $dbPath)) {
    $dbPath = __DIR__ . '/' . $dbPath;
}
define('DB_PATH', $dbPath);
define('APIFY_API_KEY', envv('APIFY_API_KEY', ''));
define('APIFY_ACTOR_ID', envv('APIFY_ACTOR_ID', ''));
define('APIFY_MONTHLY_CAP_USD', envv('APIFY_MONTHLY_CAP_USD', '4.50'));
define('APIFY_ACTOR2_ID', envv('APIFY_ACTOR2_ID', ''));
define('YT_DLP_PATH', envv('YT_DLP_PATH', '/usr/local/bin/yt-dlp'));
define('GEMINI_API_KEY', envv('GEMINI_API_KEY', ''));
define('SESSION_NAME', envv('SESSION_NAME', 'insight_studio'));
define('APP_ROOT', $root);
// Step 3 (backup/restore): BACKUP_REPO_URL / BACKUP_TOKEN are read
// LIVE from the environment by src/Backup.php (envv) — no constants,
// so a rotated token takes effect without a code change. Empty =
// backup not configured; the app works exactly as before.
require __DIR__ . '/src/Backup.php';
date_default_timezone_set(APP_TZ);
