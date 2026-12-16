<?php
declare(strict_types=1);
// Authentication — KEY ONLY. There is no email/password sign-in: a user
// signs in by typing a single access key, created for them in the Admin
// Panel (or at /setup for the workspace owner). Keys are never stored in
// plain text — only a SHA-256 hash + an 8-char prefix live in the
// access_keys table (see src/AccessKeys.php). User rows still exist
// (display name + record-only email) but their password_hash is a random
// unusable value; it is never checked anywhere.
final class Auth {
    /**
     * Start the session. $readOnly opens it read-and-close: the data is
     * loaded into $_SESSION, then the lock is released immediately.
     * Thumbnail requests (storage route) only READ the session
     * (Auth::user() → $_SESSION['uid']), and a normal session_start
     * holds the lock for the whole request — so while the board page
     * was still generating HTML, its thumbnail request queued behind
     * it and the hero painted blank white on first paint. Read-only
     * sessions never block on each other.
     */
    // fix125 permanent login: ek dafa login, app band/reopen par login
    // page kabhi nahi — seedha Home. Sirf khud logout (Settings) par
    // login page. Long-lived session cookie + DB remember token
    // (deploy par session files wipe hon to bhi token se auto-login).
    public const REMEMBER_COOKIE = 'insight_remember';
    public const REMEMBER_LIFETIME = 315360000; // 10 years

    public static function startSession(bool $readOnly = false): void {
        if (session_status() === PHP_SESSION_ACTIVE) return;
        session_name(SESSION_NAME);
        ini_set('session.gc_maxlifetime', (string)self::REMEMBER_LIFETIME);
        session_set_cookie_params([
            'lifetime' => self::REMEMBER_LIFETIME, 'path' => '/', 'httponly' => true,
            'samesite' => 'Lax', 'secure' => (defined('APP_ENV') && APP_ENV === 'production'),
        ]);
        session_start($readOnly ? ['read_and_close' => true] : []);
    }

    private static function ensureRememberTable(): void {
        Database::pdo()->exec("CREATE TABLE IF NOT EXISTS remember_tokens (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            user_id INTEGER NOT NULL, workspace_id INTEGER NOT NULL,
            token_hash TEXT NOT NULL UNIQUE,
            created_at TEXT NOT NULL DEFAULT (datetime('now')),
            last_used_at TEXT)");
    }
    private static function rememberCookie(string $token): void {
        if (headers_sent()) return;
        setcookie(self::REMEMBER_COOKIE, $token, [
            'expires' => time() + self::REMEMBER_LIFETIME, 'path' => '/',
            'httponly' => true, 'samesite' => 'Lax',
            'secure' => (defined('APP_ENV') && APP_ENV === 'production')]);
    }
    private static function issueRememberToken(int $uid, int $wid): void {
        try {
            self::ensureRememberTable();
            $token = bin2hex(random_bytes(32));
            Database::pdo()->prepare('INSERT INTO remember_tokens (user_id, workspace_id, token_hash) VALUES (?,?,?)')
                ->execute([$uid, $wid, hash('sha256', $token)]);
            self::rememberCookie($token);
        } catch (Throwable) {}
    }
    private static function restoreFromRemember(): bool {
        $token = (string)($_COOKIE[self::REMEMBER_COOKIE] ?? '');
        if ($token === '') return false;
        try {
            self::ensureRememberTable();
            $st = Database::pdo()->prepare('SELECT * FROM remember_tokens WHERE token_hash=?');
            $st->execute([hash('sha256', $token)]);
            $row = $st->fetch();
            if (!$row) return false;
            $_SESSION['uid'] = (int)$row['user_id'];
            $_SESSION['wid'] = (int)$row['workspace_id'];
            if (empty($_SESSION['csrf'])) $_SESSION['csrf'] = bin2hex(random_bytes(32));
            Database::pdo()->prepare("UPDATE remember_tokens SET last_used_at=datetime('now') WHERE id=?")
                ->execute([(int)$row['id']]);
            self::rememberCookie($token); // refresh expiry har visit par
            return true;
        } catch (Throwable) { return false; }
    }

    public static function user(): ?array {
        if (empty($_SESSION['uid'])) self::restoreFromRemember();
        if (empty($_SESSION['uid'])) return null;
        $st = Database::pdo()->prepare('SELECT * FROM users WHERE id=?');
        $st->execute([$_SESSION['uid']]);
        return $st->fetch() ?: null;
    }

    public static function workspaceId(): ?int {
        return $_SESSION['wid'] ?? null;
    }

    public static function role(): ?string {
        if (empty($_SESSION['wid']) || empty($_SESSION['uid'])) return null;
        $st = Database::pdo()->prepare(
            'SELECT role FROM workspace_members WHERE workspace_id=? AND user_id=?');
        $st->execute([$_SESSION['wid'], $_SESSION['uid']]);
        return $st->fetchColumn() ?: null;
    }

    /** @return string|null error message, null on success */
    public static function loginByKey(string $key): ?string {
        $pdo = Database::pdo();
        $key = trim($key);
        // fix238: exact typed key first (manual keys are case-sensitive),
        // then the canonical generated-key form (lowercase / spaces /
        // missing dashes from a phone keyboard still opens the same key).
        $normalized = AccessKeys::normalizeGenerated($key);
        $candidates = [$key];
        if ($normalized !== null && $normalized !== $key) $candidates[] = $normalized;
        $ip = $_SERVER['REMOTE_ADDR'] ?? '';
        $prefix = substr($normalized ?? $key, 0, 8);
        // Rate limit: 5 failed attempts per key-prefix + IP in 15 minutes.
        // The prefix (not the full key) is what login_attempts records.
        $st = $pdo->prepare(
            "SELECT COUNT(*) FROM login_attempts WHERE email=? AND ip=? AND success=0
             AND attempted_at >= datetime('now','-15 minutes')");
        $st->execute([$prefix, $ip]);
        if ((int)$st->fetchColumn() >= 5) {
            return 'Too many failed sign-in attempts. Please wait 15 minutes.';
        }
        $ok = false;
        $row = null;
        if ($key !== '') {
            foreach ($candidates as $candidate) {
                $st = $pdo->prepare('SELECT * FROM access_keys WHERE key_hash=?');
                $st->execute([AccessKeys::hashKey($candidate)]);
                $found = $st->fetch() ?: null;
                if (!$found) continue;
                $row = $found;
                if ($found['status'] === 'active') {
                    $exp = $found['expires_at'] ?? null;
                    if ($exp === null || $exp === '') {
                        $ok = true;
                    } else {
                        $expNorm = strlen((string)$exp) === 10 ? $exp . ' 23:59:59' : (string)$exp;
                        $ok = $expNorm >= gmdate('Y-m-d H:i:s');
                    }
                }
                if ($ok) break;
            }
            // fix238 owner-key restore: if the old key row is missing /
            // revoked / expired in the current DB, the operator can set
            // OWNER_ACCESS_KEY_HASH (SHA-256 only, never the plaintext)
            // in the host env. A typed key matching that hash is
            // re-attached to the existing fetched-profile workspace —
            // no new profile, no re-fetch. Without the env hash this
            // branch can never fire, so revocation stays meaningful.
            if (!$ok) {
                $restoreHash = strtolower(trim(envv('OWNER_ACCESS_KEY_HASH', '')));
                $restoreKey = $normalized ?? $key;
                if (preg_match('/^[a-f0-9]{64}$/', $restoreHash)
                    && hash_equals($restoreHash, AccessKeys::hashKey($restoreKey))) {
                    $restored = AccessKeys::restoreOwnerKey($restoreKey);
                    if ($restored) {
                        $row = $restored;
                        $ok = true;
                    }
                }
            }
        }
        $pdo->prepare('INSERT INTO login_attempts (email, ip, success) VALUES (?,?,?)')
            ->execute([$prefix, $ip, $ok ? 1 : 0]);
        // Generic failure — never reveal revoked / expired / not-found.
        if (!$ok || !$row) return 'Invalid access key. Please try again.';
        if (!headers_sent()) session_regenerate_id(true);
        $_SESSION['uid'] = (int)$row['user_id'];
        $_SESSION['wid'] = (int)$row['workspace_id'];
        $_SESSION['csrf'] = bin2hex(random_bytes(32));
        self::issueRememberToken((int)$row['user_id'], (int)$row['workspace_id']);
        $pdo->prepare("UPDATE access_keys SET last_used_at=datetime('now') WHERE id=?")
            ->execute([(int)$row['id']]);
        return null;
    }

    /** fix198: admin email/password login ke baad session set karo. */
    public static function loginAsUser(int $uid, int $wid): void {
        if (!headers_sent()) session_regenerate_id(true);
        $_SESSION['uid'] = $uid;
        $_SESSION['wid'] = $wid;
        $_SESSION['csrf'] = bin2hex(random_bytes(32));
        self::issueRememberToken($uid, $wid);
    }

    public static function logout(): void {
        // Sirf khud logout par permanent login khatam hota hai.
        try {
            $token = (string)($_COOKIE[self::REMEMBER_COOKIE] ?? '');
            if ($token !== '') {
                self::ensureRememberTable();
                Database::pdo()->prepare('DELETE FROM remember_tokens WHERE token_hash=?')
                    ->execute([hash('sha256', $token)]);
            }
        } catch (Throwable) {}
        if (!headers_sent()) setcookie(self::REMEMBER_COOKIE, '', ['expires' => time() - 42000, 'path' => '/', 'httponly' => true, 'samesite' => 'Lax']);
        $_SESSION = [];
        if (ini_get('session.use_cookies')) {
            $p = session_get_cookie_params();
            setcookie(session_name(), '', time() - 42000, $p['path'], $p['domain'], $p['secure'], $p['httponly']);
        }
        session_destroy();
    }

    public static function requireAuth(): array {
        $u = self::user();
        if (!$u) redirect('/login');
        return $u;
    }

    /** Server-side role enforcement — hiding a button is never authorization. */
    public static function requireRole(array $roles): array {
        $u = self::requireAuth();
        $role = self::role();
        if (!in_array($role, $roles, true)) {
            http_response_code(403);
            echo 'Forbidden: your role (' . e($role ?? 'none') . ') cannot do this.';
            exit;
        }
        return $u;
    }

    public static function canEdit(): bool {
        return in_array(self::role(), ['owner', 'admin', 'editor'], true);
    }
    public static function canManageTeam(): bool {
        return in_array(self::role(), ['owner', 'admin'], true);
    }
    public static function isAdmin(): bool {
        return in_array(self::role(), ['owner', 'admin'], true);
    }

    /**
     * Internal helper only — creates the user row a key holder signs in
     * as. The password_hash is a random unusable value: there is no
     * password login, and this hash is never verified anywhere.
     */
    public static function createUser(string $email, string $name): int {
        $st = Database::pdo()->prepare(
            'INSERT INTO users (email, password_hash, display_name) VALUES (?,?,?)');
        $st->execute([$email, password_hash(bin2hex(random_bytes(32)), PASSWORD_DEFAULT), $name]);
        return (int)Database::pdo()->lastInsertId();
    }
}
