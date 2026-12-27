<?php
declare(strict_types=1);
// App settings (key/value) stored in the `settings` table. Used for
// integration credentials the admin pastes in the Admin Panel (Apify API
// key + Actor ID) instead of only via env vars.
// The API key is stored as-is (never hashed — the app needs the value to
// call Apify). It is never displayed in full anywhere: only the last 4
// characters are ever shown (see ApifyClient::maskedKey()).
// NOTE: on Render Free the SQLite database is ephemeral — a
// redeploy/restart wipes these settings. Env vars (APIFY_API_KEY /
// APIFY_ACTOR_ID) remain the permanent store; see docs/api-integration.md.
final class Settings {
    // fix344 instant: pehle har get() par CREATE TABLE IF NOT EXISTS
    // (DDL = write lock ki koshish) + SELECT chalti thi - ek page par
    // darjanon dafa (AdminControl toggles/texts, theme, gates). Worker/
    // backup writer lock pakde ho to page wahi atak jata tha. Ab ensure
    // request mein ek dafa, values request-cache se; set/delete cache
    // foran update karte hain, is liye isi request mein bhi fresh.
    private static bool $ensured = false;
    private static array $cache = [];

    public static function ensure(): void {
        if (self::$ensured) return;
        self::$ensured = true;
        Database::pdo()->exec("CREATE TABLE IF NOT EXISTS settings (
            key TEXT PRIMARY KEY,
            value TEXT NOT NULL DEFAULT '',
            updated_at TEXT NOT NULL DEFAULT (datetime('now'))
        )");
    }

    public static function get(string $key, string $default = ''): string {
        if (array_key_exists($key, self::$cache)) {
            $v = self::$cache[$key];
            return $v === null ? $default : $v;
        }
        self::ensure();
        $st = Database::pdo()->prepare('SELECT value FROM settings WHERE key=?');
        $st->execute([$key]);
        $v = $st->fetchColumn();
        self::$cache[$key] = $v === false ? null : (string)$v;
        return $v === false ? $default : (string)$v;
    }

    public static function set(string $key, string $value): void {
        self::ensure();
        Database::pdo()->prepare("INSERT INTO settings (key, value, updated_at) VALUES (?,?,datetime('now'))
            ON CONFLICT(key) DO UPDATE SET value=excluded.value, updated_at=datetime('now')")
            ->execute([$key, $value]);
        self::$cache[$key] = $value; // fix344 request-cache fresh
        // Step 3: a setting changed — back it up.
        Backup::requestBackup();
    }

    public static function delete(string $key): void {
        self::ensure();
        Database::pdo()->prepare('DELETE FROM settings WHERE key=?')->execute([$key]);
        self::$cache[$key] = null; // fix344 request-cache fresh
        // Step 3: a setting was deleted — back it up.
        Backup::requestBackup();
    }
}
