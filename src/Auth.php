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
        $pdo = Database::pdo();
        $pdo->exec("CREATE TABLE IF NOT EXISTS remember_tokens (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            user_id INTEGER NOT NULL, workspace_id INTEGER NOT NULL,
            token_hash TEXT NOT NULL UNIQUE,
            created_at TEXT NOT NULL DEFAULT (datetime('now')),
            last_used_at TEXT)");
        // fix329: remember token usi access key se bandha ho, taake
        // auto-login device/IP lock ko bypass na kare.
        $cols = [];
        foreach ($pdo->query('PRAGMA table_info(remember_tokens)')->fetchAll() as $r) $cols[] = $r['name'];
        if (!in_array('key_id', $cols, true)) $pdo->exec('ALTER TABLE remember_tokens ADD COLUMN key_id INTEGER');
    }
    private static function rememberCookie(string $token): void {
        if (headers_sent()) return;
        setcookie(self::REMEMBER_COOKIE, $token, [
            'expires' => time() + self::REMEMBER_LIFETIME, 'path' => '/',
            'httponly' => true, 'samesite' => 'Lax',
            'secure' => (defined('APP_ENV') && APP_ENV === 'production')]);
    }
    private static function issueRememberToken(int $uid, int $wid, ?int $keyId = null): void {
        try {
            self::ensureRememberTable();
            $token = bin2hex(random_bytes(32));
            Database::pdo()->prepare('INSERT INTO remember_tokens (user_id, workspace_id, token_hash, key_id) VALUES (?,?,?,?)')
                ->execute([$uid, $wid, hash('sha256', $token), $keyId]);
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
            // fix329: auto-login bhi device/IP lock ke andar hai.
            // Key wala token: key active + expiry + wahi mobile/IP.
            // Purana token (key_id nahi): sirf owner/admin, warna
            // delete karke key login lazmi (wahi pehla bind hoga).
            $keyId = isset($row['key_id']) && $row['key_id'] !== null ? (int)$row['key_id'] : null;
            if ($keyId !== null) {
                AccessKeys::ensureBindingColumns();
                $kst = Database::pdo()->prepare('SELECT * FROM access_keys WHERE id=?');
                $kst->execute([$keyId]);
                $krow = $kst->fetch() ?: null;
                $exp = $krow['expires_at'] ?? null;
                $expOk = $exp === null || $exp === ''
                    || (strlen((string)$exp) === 10 ? $exp . ' 23:59:59' : (string)$exp) >= gmdate('Y-m-d H:i:s');
                if (!$krow || $krow['status'] !== 'active' || !$expOk
                    || !AccessKeys::bindingMatches($krow)) return false;
                $_SESSION['key_id'] = $keyId;
            } else {
                $rst = Database::pdo()->prepare(
                    'SELECT role FROM workspace_members WHERE workspace_id=? AND user_id=?');
                $rst->execute([(int)$row['workspace_id'], (int)$row['user_id']]);
                if (!AccessKeys::isLockBypassRole($rst->fetchColumn() ?: null)) {
                    Database::pdo()->prepare('DELETE FROM remember_tokens WHERE id=?')->execute([(int)$row['id']]);
                    return false;
                }
                unset($_SESSION['key_id']);
            }
            $_SESSION['uid'] = (int)$row['user_id'];
            $_SESSION['wid'] = (int)$row['workspace_id'];
            if (empty($_SESSION['csrf'])) $_SESSION['csrf'] = bin2hex(random_bytes(32));
            Database::pdo()->prepare("UPDATE remember_tokens SET last_used_at=datetime('now') WHERE id=?")
                ->execute([(int)$row['id']]);
            self::rememberCookie($token); // refresh expiry har visit par
            return true;
        } catch (Throwable) { return false; }
    }

    private static ?string $sessionCheckedFor = null;

    public static function user(): ?array {
        if (empty($_SESSION['uid'])) self::restoreFromRemember();
        if (empty($_SESSION['uid'])) return null;
        // fix329: chalti session bhi lock check kare — IP/mobile
        // badla, key revoke/expire/unbind hui to session band.
        // Owner/admin bypass; bina key_id wali purani editor/viewer
        // session ek dafa key login par majboor (pehla bind wahi).
        $checkKey = (int)$_SESSION['uid'] . ':' . (int)($_SESSION['wid'] ?? 0)
            . ':' . (int)($_SESSION['key_id'] ?? 0);
        if (self::$sessionCheckedFor !== $checkKey) {
            self::$sessionCheckedFor = $checkKey;
            try {
                $role = self::role();
                if (!AccessKeys::isLockBypassRole($role)) {
                    $kid = (int)($_SESSION['key_id'] ?? 0);
                    $ok = false;
                    if ($kid > 0) {
                        AccessKeys::ensureBindingColumns();
                        $kst = Database::pdo()->prepare('SELECT * FROM access_keys WHERE id=?');
                        $kst->execute([$kid]);
                        $krow = $kst->fetch() ?: null;
                        $exp = $krow['expires_at'] ?? null;
                        $expOk = $exp === null || $exp === ''
                            || (strlen((string)$exp) === 10 ? $exp . ' 23:59:59' : (string)$exp) >= gmdate('Y-m-d H:i:s');
                        $ok = $krow && $krow['status'] === 'active' && $expOk
                            && (int)$krow['user_id'] === (int)$_SESSION['uid']
                            && AccessKeys::bindingMatches($krow);
                    }
                    if (!$ok) {
                        unset($_SESSION['uid'], $_SESSION['wid'], $_SESSION['key_id']);
                        return null;
                    }
                }
            } catch (Throwable) {}
        }
        $st = Database::pdo()->prepare('SELECT * FROM users WHERE id=?');
        $st->execute([$_SESSION['uid']]);
        return $st->fetch() ?: null;
    }

    public static function workspaceId(): ?int {
        return $_SESSION['wid'] ?? null;
    }

    // fix344 instant: role() har admin_gate/isAdmin/View par DB query
    // thi - ek page par darjanon. Request-cache (uid:wid key, login
    // badle to key badal jati hai; role change aglay request se).
    private static ?string $roleCacheKey = null;
    private static ?string $roleCache = null;
    public static function role(): ?string {
        if (empty($_SESSION['wid']) || empty($_SESSION['uid'])) return null;
        $k = (int)$_SESSION['uid'] . ':' . (int)$_SESSION['wid'];
        if (self::$roleCacheKey === $k) return self::$roleCache;
        $st = Database::pdo()->prepare(
            'SELECT role FROM workspace_members WHERE workspace_id=? AND user_id=?');
        $st->execute([$_SESSION['wid'], $_SESSION['uid']]);
        self::$roleCacheKey = $k;
        return self::$roleCache = ($st->fetchColumn() ?: null);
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
        $ip = AccessKeys::clientIp();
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
        // fix329: sahi key ke baad device/IP lock — pehli dafa bind,
        // doosra mobile/IP saaf message ke saath band. Owner/admin
        // bypass, is liye existing owner login kabhi nahi rukta.
        $lockError = null;
        if ($ok && $row) {
            $lockError = AccessKeys::checkAndBind($row);
            if ($lockError !== null) $ok = false;
        }
        $pdo->prepare('INSERT INTO login_attempts (email, ip, success) VALUES (?,?,?)')
            ->execute([$prefix, $ip, $ok ? 1 : 0]);
        // Generic failure — never reveal revoked / expired / not-found.
        if (!$ok || !$row) return $lockError ?? 'Invalid access key. Please try again.';
        if (!headers_sent()) session_regenerate_id(true);
        $_SESSION['uid'] = (int)$row['user_id'];
        $_SESSION['wid'] = (int)$row['workspace_id'];
        $_SESSION['key_id'] = (int)$row['id'];
        $_SESSION['csrf'] = bin2hex(random_bytes(32));
        self::$sessionCheckedFor = null;
        self::issueRememberToken((int)$row['user_id'], (int)$row['workspace_id'], (int)$row['id']);
        $pdo->prepare("UPDATE access_keys SET last_used_at=datetime('now') WHERE id=?")
            ->execute([(int)$row['id']]);
        return null;
    }

    /** fix198: admin email/password login ke baad session set karo. */
    public static function loginAsUser(int $uid, int $wid): void {
        if (!headers_sent()) session_regenerate_id(true);
        $_SESSION['uid'] = $uid;
        $_SESSION['wid'] = $wid;
        unset($_SESSION['key_id']); // admin email login: lock bypass
        $_SESSION['csrf'] = bin2hex(random_bytes(32));
        self::$sessionCheckedFor = null;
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
