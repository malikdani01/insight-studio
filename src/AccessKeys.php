<?php
declare(strict_types=1);
// Access keys — the ONLY way to sign in. A key is never stored in plain
// text anywhere (no DB column, no log, no file): only its SHA-256 hash
// (deterministic lookup) and its first 8 characters (display / rate-limit
// prefix) are stored. The plaintext key is returned exactly once, at
// creation, and the caller must show it on a show-once page.
final class AccessKeys {
    /** Alphabet for random keys: no 0/O/1/I (easy to confuse). */
    private const ALPHABET = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';
    private const ROLES = ['owner', 'admin', 'editor', 'viewer'];
    // fix329: device/IP lock. Owner/admin keys bypass (existing owner
    // login kabhi na toote); editor/viewer key pehle successful login
    // par usi mobile (device cookie + UA hash) aur usi IP se bind ho
    // jati hai. Doosra mobile ya doosri IP = login band, admin panel
    // se Reset/Unbind karne par agli dafa naya mobile/IP bind hoga.
    public const DEVICE_COOKIE = 'insight_device';
    private static bool $colsReady = false;

    public static function ensureBindingColumns(): void {
        if (self::$colsReady) return;
        self::$colsReady = true;
        try {
            $pdo = Database::pdo();
            $cols = [];
            foreach ($pdo->query('PRAGMA table_info(access_keys)')->fetchAll() as $r) $cols[] = $r['name'];
            if ($cols === []) return;
            foreach (['device_hash' => 'TEXT', 'device_ua' => 'TEXT', 'bound_ip' => 'TEXT',
                      'bound_at' => 'TEXT', 'duration_label' => "TEXT NOT NULL DEFAULT ''"] as $col => $type) {
                if (!in_array($col, $cols, true)) $pdo->exec("ALTER TABLE access_keys ADD COLUMN {$col} {$type}");
            }
        } catch (Throwable) {}
    }

    public static function isLockBypassRole(?string $role): bool {
        return in_array($role, ['owner', 'admin'], true);
    }

    /** Real client IP: Render proxy X-Forwarded-For deta hai, warna REMOTE_ADDR. */
    public static function clientIp(): string {
        $xff = (string)($_SERVER['HTTP_X_FORWARDED_FOR'] ?? '');
        foreach (explode(',', $xff) as $part) {
            $ip = trim($part);
            if (filter_var($ip, FILTER_VALIDATE_IP)) return $ip;
        }
        $ip = trim((string)($_SERVER['REMOTE_ADDR'] ?? ''));
        return filter_var($ip, FILTER_VALIDATE_IP) ? $ip : $ip;
    }

    private static function normalizedUa(): string {
        $ua = strtolower(trim((string)($_SERVER['HTTP_USER_AGENT'] ?? '')));
        // Version numbers hata do taake browser update par wahi mobile
        // lock-out na ho; device model + browser family rehta hai.
        $ua = preg_replace('/[0-9]+(?:\.[0-9]+)*/', '', $ua) ?? $ua;
        return trim(preg_replace('/\s+/', ' ', $ua) ?? $ua);
    }

    /**
     * Device fingerprint = long-lived device cookie + UA hash.
     * $create=true sirf pehle bind par (cookie na ho to bana kar set
     * karo); check par cookie missing = doosra mobile / cookie clear.
     */
    public static function deviceHash(bool $create = false): ?string {
        $token = trim((string)($_COOKIE[self::DEVICE_COOKIE] ?? ''));
        if (!preg_match('/^[a-f0-9]{32,64}$/', $token)) {
            if (!$create) return null;
            $token = bin2hex(random_bytes(24));
            $_COOKIE[self::DEVICE_COOKIE] = $token;
            if (!headers_sent()) {
                setcookie(self::DEVICE_COOKIE, $token, [
                    'expires' => time() + 315360000, 'path' => '/',
                    'httponly' => true, 'samesite' => 'Lax',
                    'secure' => (defined('APP_ENV') && APP_ENV === 'production')]);
            }
        }
        return hash('sha256', $token . '|' . self::normalizedUa());
    }

    /**
     * Login par lock check/bind. Return null = allow, warna saaf error.
     * Bound IP error mein nahi dikhate (doosre ko leak na ho).
     */
    public static function checkAndBind(array $row): ?string {
        if (self::isLockBypassRole($row['role'] ?? null)) return null;
        self::ensureBindingColumns();
        $pdo = Database::pdo();
        $st = $pdo->prepare('SELECT device_hash, bound_ip FROM access_keys WHERE id=?');
        $st->execute([(int)$row['id']]);
        $cur = $st->fetch() ?: [];
        $boundHash = trim((string)($cur['device_hash'] ?? ''));
        $boundIp = trim((string)($cur['bound_ip'] ?? ''));
        $ip = self::clientIp();
        if ($boundHash === '' && $boundIp === '') {
            $hash = self::deviceHash(true);
            $pdo->prepare("UPDATE access_keys SET device_hash=?, device_ua=?, bound_ip=?, bound_at=datetime('now') WHERE id=?")
                ->execute([$hash, substr((string)($_SERVER['HTTP_USER_AGENT'] ?? ''), 0, 255), $ip, (int)$row['id']]);
            Backup::requestBackup();
            return null;
        }
        $hash = self::deviceHash(false);
        if ($hash === null || !hash_equals($boundHash, $hash)) {
            return 'Ye access key pehle hi kisi aur mobile par lock hai. Sirf usi mobile se login hoga jahan pehli dafa login hua tha. Mobile change karna hai to admin se key Reset/Unbind karwayein.';
        }
        if ($boundIp !== '' && $ip !== $boundIp) {
            return 'Ye access key is mobile par lock hai lekin IP change ho gayi hai. Sirf usi IP se login hoga jahan pehli dafa login hua tha. IP change hai to admin se key Reset/Unbind karwayein.';
        }
        return null;
    }

    /** Session/remember check: bind nahi karta, sirf match verify. */
    public static function bindingMatches(array $row): bool {
        if (self::isLockBypassRole($row['role'] ?? null)) return true;
        self::ensureBindingColumns();
        $boundHash = trim((string)($row['device_hash'] ?? ''));
        $boundIp = trim((string)($row['bound_ip'] ?? ''));
        if ($boundHash === '' && $boundIp === '') return false; // abhi bind nahi: key login lazmi
        $hash = self::deviceHash(false);
        return $hash !== null && hash_equals($boundHash, $hash)
            && ($boundIp === '' || self::clientIp() === $boundIp);
    }

    /** Admin Reset/Unbind: agli login par naya mobile/IP bind hoga. */
    public static function unbind(int $workspaceId, int $id): bool {
        self::ensureBindingColumns();
        $pdo = Database::pdo();
        $st = $pdo->prepare('UPDATE access_keys SET device_hash=NULL, device_ua=NULL, bound_ip=NULL, bound_at=NULL WHERE workspace_id=? AND id=?');
        $st->execute([$workspaceId, $id]);
        $changed = $st->rowCount() > 0;
        if ($changed) {
            // Us key ke purane remember sessions bhi khatam, taake
            // purana mobile auto-login se andar na rahe.
            try {
                $cols = [];
                foreach ($pdo->query('PRAGMA table_info(remember_tokens)')->fetchAll() as $r) $cols[] = $r['name'];
                if (in_array('key_id', $cols, true)) {
                    $pdo->prepare('DELETE FROM remember_tokens WHERE key_id=?')->execute([$id]);
                }
            } catch (Throwable) {}
            Backup::requestBackup();
        }
        return $changed;
    }

    /** Duration option se expiry + label. lifetime/monthly/custom. */
    public static function durationExpiry(?string $duration, ?int $customDays, ?string $customDate): array {
        $duration = trim((string)$duration);
        if ($duration === '' || $duration === 'lifetime') return [null, 'Lifetime'];
        if ($duration === 'monthly') return [gmdate('Y-m-d H:i:s', strtotime('+1 month')), 'Monthly (1 month)'];
        if ($duration === 'custom_days') {
            $days = (int)$customDays;
            if ($days < 1 || $days > 3650) throw new InvalidArgumentException('Custom duration 1 se 3650 din ke darmiyan rakhein.');
            return [gmdate('Y-m-d H:i:s', time() + $days * 86400), 'Custom (' . $days . ' days)'];
        }
        if ($duration === 'custom_date') {
            $exp = self::normalizeExpires($customDate);
            if ($exp === null) throw new InvalidArgumentException('Custom expiry date chunein.');
            return [$exp, 'Custom date'];
        }
        throw new InvalidArgumentException('Duration option theek nahi hai.');
    }

    public static function generateRandom(): string {
        $parts = [];
        for ($g = 0; $g < 4; $g++) {
            $group = '';
            for ($i = 0; $i < 4; $i++) {
                $group .= self::ALPHABET[random_int(0, strlen(self::ALPHABET) - 1)];
            }
            $parts[] = $group;
        }
        return 'IS-' . implode('-', $parts);
    }

    public static function hashKey(string $key): string {
        return hash('sha256', $key);
    }

    public static function prefix(string $key): string {
        return substr($key, 0, 8);
    }

    /**
     * fix238: generated keys are uppercase IS-XXXX-XXXX-XXXX-XXXX.
     * Phone keyboards / copy-paste can lowercase them or insert spaces;
     * normalize only that exact generated shape. Manual keys stay
     * case-sensitive because Auth tries the exact typed key first.
     */
    public static function normalizeGenerated(string $key): ?string {
        $v = strtoupper(trim($key));
        $v = str_replace(["\u{2010}", "\u{2011}", "\u{2012}", "\u{2013}", "\u{2014}", "\u{2212}"], '-', $v);
        $v = preg_replace('/\s+/', '', $v) ?? $v;
        if (preg_match('/^IS-[A-HJ-NP-Z2-9]{4}-[A-HJ-NP-Z2-9]{4}-[A-HJ-NP-Z2-9]{4}-[A-HJ-NP-Z2-9]{4}$/', $v)) {
            return $v;
        }
        if (preg_match('/^IS([A-HJ-NP-Z2-9]{16})$/', $v, $m)) {
            return 'IS-' . implode('-', str_split($m[1], 4));
        }
        return null;
    }

    /**
     * fix238: restore a known owner key into the EXISTING workspace.
     *
     * This is only called by Auth when the typed key's SHA-256 hash
     * exactly matches the operator-set OWNER_ACCESS_KEY_HASH env var.
     * The plaintext is never stored/logged; only its hash + prefix are
     * written, exactly like a normal key. Crucially this does not
     * create a new workspace/profile or require a fresh fetch: when a
     * fetched profile already exists, the key is attached to that
     * profile's workspace (and its existing owner/admin when present).
     */
    public static function restoreOwnerKey(string $key): ?array {
        $key = self::normalizeGenerated($key) ?? trim($key);
        if ($key === '' || self::validateManual($key) !== null) return null;
        $pdo = Database::pdo();
        $hash = self::hashKey($key);
        $ownTx = !$pdo->inTransaction();
        if ($ownTx) $pdo->beginTransaction();
        try {
            $st = $pdo->prepare('SELECT * FROM access_keys WHERE key_hash=?');
            $st->execute([$hash]);
            $row = $st->fetch() ?: null;
            if ($row) {
                $wid = (int)$row['workspace_id'];
                $uid = (int)$row['user_id'];
                $pdo->prepare("UPDATE access_keys SET key_prefix=?, role='owner', status='active', expires_at=NULL WHERE id=?")
                    ->execute([self::prefix($key), (int)$row['id']]);
            } else {
                $hasProfiles = (int)$pdo->query("SELECT COUNT(*) FROM sqlite_master WHERE type='table' AND name='profiles'")->fetchColumn() === 1;
                $hasBoards = (int)$pdo->query("SELECT COUNT(*) FROM sqlite_master WHERE type='table' AND name='analytics_boards'")->fetchColumn() === 1;
                $profileCount = $hasProfiles
                    ? "(SELECT COUNT(*) FROM profiles p WHERE p.workspace_id=w.id)"
                    : '0';
                $boardCount = $hasBoards
                    ? "(SELECT COUNT(*) FROM analytics_boards b WHERE b.workspace_id=w.id AND b.deleted_at IS NULL)"
                    : '0';
                $candidate = $pdo->query(
                    "SELECT w.id AS workspace_id, {$profileCount} AS profile_count, {$boardCount} AS board_count
                     FROM workspaces w
                     ORDER BY profile_count DESC, board_count DESC, w.id ASC
                     LIMIT 1"
                )->fetch() ?: null;
                if ($candidate) {
                    $wid = (int)$candidate['workspace_id'];
                } else {
                    $pdo->prepare("INSERT INTO workspaces (name, slug, timezone) VALUES ('Studio','studio',?)")
                        ->execute([defined('APP_TZ') ? APP_TZ : 'UTC']);
                    $wid = (int)$pdo->lastInsertId();
                }
                $st = $pdo->prepare(
                    "SELECT u.id, u.display_name, u.email
                     FROM workspace_members m JOIN users u ON u.id=m.user_id
                     WHERE m.workspace_id=? AND m.role IN ('owner','admin')
                     ORDER BY CASE m.role WHEN 'owner' THEN 0 ELSE 1 END, u.id ASC
                     LIMIT 1");
                $st->execute([$wid]);
                $owner = $st->fetch() ?: null;
                if ($owner) {
                    $uid = (int)$owner['id'];
                    $holderName = (string)$owner['display_name'];
                    $holderEmail = (string)$owner['email'];
                } else {
                    $holderName = 'Owner';
                    $holderEmail = '';
                    $uid = Auth::createUser('key-' . bin2hex(random_bytes(6)) . '@insight.local', $holderName);
                }
                $pdo->prepare(
                    'INSERT INTO access_keys (workspace_id, user_id, holder_name, holder_email, key_hash, key_prefix, role, status, expires_at, created_by)
                     VALUES (?,?,?,?,?,?,?,?,NULL,?)'
                )->execute([$wid, $uid, $holderName, $holderEmail, $hash, self::prefix($key), 'owner', 'active', $uid]);
            }
            $st = $pdo->prepare('SELECT id FROM workspace_members WHERE workspace_id=? AND user_id=?');
            $st->execute([$wid, $uid]);
            if ($st->fetch()) {
                $pdo->prepare("UPDATE workspace_members SET role='owner' WHERE workspace_id=? AND user_id=?")
                    ->execute([$wid, $uid]);
            } else {
                $pdo->prepare("INSERT INTO workspace_members (workspace_id, user_id, role) VALUES (?,?,'owner')")
                    ->execute([$wid, $uid]);
            }
            $st = $pdo->prepare('SELECT * FROM access_keys WHERE key_hash=?');
            $st->execute([$hash]);
            $restored = $st->fetch() ?: null;
            if ($ownTx) $pdo->commit();
            if ($ownTx && $restored) Backup::requestBackup();
            return $restored ?: null;
        } catch (Throwable) {
            if ($ownTx && $pdo->inTransaction()) $pdo->rollBack();
            return null;
        }
    }

    /** Validate a manual key: 8-64 chars, A-Z a-z 0-9 - _ only. */
    public static function validateManual(string $key): ?string {
        if (strlen($key) < 8 || strlen($key) > 64) return 'Key must be 8–64 characters.';
        if (!preg_match('/^[A-Za-z0-9\-_]+$/', $key)) return 'Key may only contain letters, numbers, hyphens and underscores.';
        return null;
    }

    public static function normalizeExpires(?string $expiresAt): ?string {
        $v = trim((string)$expiresAt);
        if ($v === '') return null;
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $v)) return $v;
        $ts = strtotime($v);
        if ($ts === false) throw new InvalidArgumentException('Expiry date is not valid.');
        return gmdate('Y-m-d H:i:s', $ts);
    }

    /**
     * Create a key (and its holder user + membership if needed).
     * @return array{id:int, key:string, user_id:int, prefix:string}
     * The plaintext 'key' is returned ONCE — callers must show it on a
     * show-once page and never store, log or re-display it.
     */
    public static function createKey(int $workspaceId, ?int $createdBy, string $holderName, string $holderEmail, string $role, string $mode, ?string $manualKey = null, ?string $expiresAt = null, ?string $duration = null, ?int $customDays = null): array {
        $holderName = trim($holderName);
        $holderEmail = trim($holderEmail);
        if ($holderName === '') throw new InvalidArgumentException('Holder name is required.');
        if ($holderEmail !== '' && !filter_var($holderEmail, FILTER_VALIDATE_EMAIL)) {
            throw new InvalidArgumentException('Holder email is not a valid email address.');
        }
        if (!in_array($role, self::ROLES, true)) throw new InvalidArgumentException('Role is not valid.');
        if (!in_array($mode, ['random', 'manual'], true)) throw new InvalidArgumentException('Key mode is not valid.');
        // fix329: duration option (lifetime/monthly/custom) expiry
        // decide karta hai; purana seedha expiresAt bhi chalta hai.
        if ($duration !== null && trim($duration) !== '') {
            [$expires, $durationLabel] = self::durationExpiry($duration, $customDays, $expiresAt);
        } else {
            $expires = self::normalizeExpires($expiresAt);
            $durationLabel = $expires === null ? 'Lifetime' : 'Custom date';
        }
        self::ensureBindingColumns();

        $pdo = Database::pdo();
        // Pick the plaintext key (random retries on the astronomically
        // unlikely hash collision; manual duplicates are an error).
        $key = null;
        if ($mode === 'manual') {
            $err = self::validateManual((string)$manualKey);
            if ($err !== null) throw new InvalidArgumentException($err);
            $key = trim((string)$manualKey);
            $st = $pdo->prepare('SELECT id FROM access_keys WHERE key_hash=?');
            $st->execute([self::hashKey($key)]);
            if ($st->fetch()) throw new InvalidArgumentException('That key already exists — choose a different key.');
        } else {
            for ($i = 0; $i < 10; $i++) {
                $candidate = self::generateRandom();
                $st = $pdo->prepare('SELECT id FROM access_keys WHERE key_hash=?');
                $st->execute([self::hashKey($candidate)]);
                if (!$st->fetch()) { $key = $candidate; break; }
            }
            if ($key === null) throw new RuntimeException('Could not generate a unique key. Please try again.');
        }

        $ownTx = !$pdo->inTransaction();
        if ($ownTx) $pdo->beginTransaction();
        try {
            // Link to an existing holder in this workspace, else create one.
            $userId = null;
            if ($holderEmail !== '') {
                $st = $pdo->prepare(
                    'SELECT u.id FROM users u JOIN workspace_members m ON m.user_id=u.id
                     WHERE u.email=? AND m.workspace_id=?');
                $st->execute([$holderEmail, $workspaceId]);
                $userId = $st->fetchColumn() ?: null;
            }
            if ($userId === null) {
                $email = $holderEmail !== '' ? $holderEmail : 'key-' . bin2hex(random_bytes(6)) . '@insight.local';
                $userId = Auth::createUser($email, $holderName);
            } else {
                $userId = (int)$userId;
                // Keep the holder name current on the linked user row.
                $pdo->prepare('UPDATE users SET display_name=? WHERE id=?')->execute([$holderName, $userId]);
            }
            // Membership with the chosen role (insert or update role).
            $st = $pdo->prepare('SELECT id FROM workspace_members WHERE workspace_id=? AND user_id=?');
            $st->execute([$workspaceId, $userId]);
            if ($st->fetch()) {
                $pdo->prepare('UPDATE workspace_members SET role=? WHERE workspace_id=? AND user_id=?')
                    ->execute([$role, $workspaceId, $userId]);
            } else {
                $pdo->prepare('INSERT INTO workspace_members (workspace_id, user_id, role) VALUES (?,?,?)')
                    ->execute([$workspaceId, $userId, $role]);
            }
            $st = $pdo->prepare(
                'INSERT INTO access_keys (workspace_id, user_id, holder_name, holder_email, key_hash, key_prefix, role, status, expires_at, created_by, duration_label)
                 VALUES (?,?,?,?,?,?,?,?,?,?,?)');
            $st->execute([$workspaceId, $userId, $holderName, $holderEmail, self::hashKey($key), self::prefix($key), $role, 'active', $expires, $createdBy, $durationLabel]);
            $id = (int)$pdo->lastInsertId();
            if ($ownTx) $pdo->commit();
            // Step 3: a key was created — back it up (only when this call
            // owned the transaction; otherwise the outer caller commits
            // first and the route hooks the backup — see /setup + /admin/keys).
            if ($ownTx) Backup::requestBackup();
        } catch (Throwable $e) {
            if ($ownTx && $pdo->inTransaction()) $pdo->rollBack();
            throw $e;
        }
        return ['id' => $id, 'key' => $key, 'user_id' => $userId, 'prefix' => self::prefix($key)];
    }

    public static function listKeys(int $workspaceId): array {
        self::ensureBindingColumns();
        $st = Database::pdo()->prepare(
            'SELECT * FROM access_keys WHERE workspace_id=? ORDER BY created_at DESC, id DESC');
        $st->execute([$workspaceId]);
        return $st->fetchAll();
    }

    /** Keys belonging to one signed-in user (Settings page). */
    public static function myKeys(int $workspaceId, int $userId): array {
        $st = Database::pdo()->prepare(
            'SELECT * FROM access_keys WHERE workspace_id=? AND user_id=? ORDER BY created_at DESC, id DESC');
        $st->execute([$workspaceId, $userId]);
        return $st->fetchAll();
    }

    public static function find(int $workspaceId, int $id): ?array {
        $st = Database::pdo()->prepare('SELECT * FROM access_keys WHERE workspace_id=? AND id=?');
        $st->execute([$workspaceId, $id]);
        return $st->fetch() ?: null;
    }

    public static function setStatus(int $workspaceId, int $id, string $status): bool {
        if (!in_array($status, ['active', 'revoked'], true)) return false;
        $st = Database::pdo()->prepare('UPDATE access_keys SET status=? WHERE workspace_id=? AND id=?');
        $st->execute([$status, $workspaceId, $id]);
        $changed = $st->rowCount() > 0;
        // Step 3: a key status changed — back it up.
        if ($changed) Backup::requestBackup();
        return $changed;
    }

    public static function deleteKey(int $workspaceId, int $id): bool {
        $st = Database::pdo()->prepare('DELETE FROM access_keys WHERE workspace_id=? AND id=?');
        $st->execute([$workspaceId, $id]);
        $changed = $st->rowCount() > 0;
        // Step 3: a key was deleted — back it up.
        if ($changed) Backup::requestBackup();
        return $changed;
    }

    public static function countActive(): int {
        return (int)Database::pdo()->query("SELECT COUNT(*) FROM access_keys WHERE status='active'")->fetchColumn();
    }
}
