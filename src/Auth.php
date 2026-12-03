<?php
declare(strict_types=1);
// Authentication + team roles. Email + password (Argon2id/bcrypt via
// password_hash). The sign-in field is labelled "Passkey" in the UI to
// match the reference, but it is a real password: hashed, never stored
// in plain text, never hardcoded, never accepted without verification.
// WebAuthn upgrade is documented in docs/api-integration.md.
final class Auth {
    public static function startSession(): void {
        if (session_status() === PHP_SESSION_ACTIVE) return;
        session_name(SESSION_NAME);
        session_set_cookie_params([
            'lifetime' => 0, 'path' => '/', 'httponly' => true,
            'samesite' => 'Lax', 'secure' => (defined('APP_ENV') && APP_ENV === 'production'),
        ]);
        session_start();
    }

    public static function user(): ?array {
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
    public static function login(string $email, string $password): ?string {
        $pdo = Database::pdo();
        $ip = $_SERVER['REMOTE_ADDR'] ?? '';
        // Rate limit: 5 failed attempts per email in 15 minutes.
        $st = $pdo->prepare(
            "SELECT COUNT(*) FROM login_attempts WHERE email=? AND success=0
             AND attempted_at >= datetime('now','-15 minutes')");
        $st->execute([$email]);
        if ((int)$st->fetchColumn() >= 5) {
            return 'Too many failed sign-in attempts. Please wait 15 minutes.';
        }
        $st = $pdo->prepare('SELECT * FROM users WHERE email=?');
        $st->execute([$email]);
        $user = $st->fetch();
        $ok = $user && password_verify($password, $user['password_hash']);
        $pdo->prepare('INSERT INTO login_attempts (email, ip, success) VALUES (?,?,?)')
            ->execute([$email, $ip, $ok ? 1 : 0]);
        if (!$ok) return 'Invalid email or passkey. Please try again.';
        if (!headers_sent()) session_regenerate_id(true);
        $_SESSION['uid'] = (int)$user['id'];
        $st = $pdo->prepare(
            'SELECT workspace_id FROM workspace_members WHERE user_id=? ORDER BY id LIMIT 1');
        $st->execute([$user['id']]);
        $_SESSION['wid'] = (int)$st->fetchColumn();
        $_SESSION['csrf'] = bin2hex(random_bytes(32));
        return null;
    }

    public static function logout(): void {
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

    public static function createUser(string $email, string $password, string $name): int {
        if (strlen($password) < 8) throw new InvalidArgumentException('Passkey must be at least 8 characters.');
        $st = Database::pdo()->prepare(
            'INSERT INTO users (email, password_hash, display_name) VALUES (?,?,?)');
        $st->execute([$email, password_hash($password, PASSWORD_DEFAULT), $name]);
        return (int)Database::pdo()->lastInsertId();
    }

    public static function changePassword(int $userId, string $current, string $next): ?string {
        $st = Database::pdo()->prepare('SELECT * FROM users WHERE id=?');
        $st->execute([$userId]);
        $user = $st->fetch();
        if (!$user || !password_verify($current, $user['password_hash'])) {
            return 'Your current passkey is incorrect.';
        }
        if (strlen($next) < 8) return 'New passkey must be at least 8 characters.';
        Database::pdo()->prepare('UPDATE users SET password_hash=?, updated_at=datetime(\'now\') WHERE id=?')
            ->execute([password_hash($next, PASSWORD_DEFAULT), $userId]);
        return null;
    }
}
