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
    public static function createKey(int $workspaceId, ?int $createdBy, string $holderName, string $holderEmail, string $role, string $mode, ?string $manualKey = null, ?string $expiresAt = null): array {
        $holderName = trim($holderName);
        $holderEmail = trim($holderEmail);
        if ($holderName === '') throw new InvalidArgumentException('Holder name is required.');
        if ($holderEmail !== '' && !filter_var($holderEmail, FILTER_VALIDATE_EMAIL)) {
            throw new InvalidArgumentException('Holder email is not a valid email address.');
        }
        if (!in_array($role, self::ROLES, true)) throw new InvalidArgumentException('Role is not valid.');
        if (!in_array($mode, ['random', 'manual'], true)) throw new InvalidArgumentException('Key mode is not valid.');
        $expires = self::normalizeExpires($expiresAt);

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
                'INSERT INTO access_keys (workspace_id, user_id, holder_name, holder_email, key_hash, key_prefix, role, status, expires_at, created_by)
                 VALUES (?,?,?,?,?,?,?,?,?,?)');
            $st->execute([$workspaceId, $userId, $holderName, $holderEmail, self::hashKey($key), self::prefix($key), $role, 'active', $expires, $createdBy]);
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
