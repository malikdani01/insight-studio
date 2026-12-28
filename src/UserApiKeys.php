<?php
declare(strict_types=1);
// fix353: non-owner (editor/viewer — jis ko key di gayi) ka context
// STRICT hai: apni key na ho to Apify/Gemini ko koi key nahi milti,
// owner ki system key par fallback BILKUL nahi — us ke credits kabhi
// nahi kat sakte. Owner/admin strict nahi: unhein alag se key add
// nahi karni, system keys hi chalti hain (apni add ki ho to wo pehle).
// fix341: har user ki APNI Apify + Gemini API keys (second-image wala
// system). Nayi access key se login karne walay (editor/viewer) ko
// profile fetch/refresh se pehle dono keys add karna lazmi hai, taake
// har banda apni quota use kare, owner ki nahi. Owner/admin ka
// maujooda system (Admin Panel settings / env keys) bilkul waisa hi
// chalta hai — un par ye lazmi gate nahi lagta, lekin wo bhi chahein
// to apni keys add/change kar sakte hain (phir unki apni key pehle
// use hogi).
//
// SECURITY: key value sirf server DB mein rehti hai (waisi hi jaise
// Admin Panel wali global keys Settings table mein rehti hain). Value
// kabhi client ko wapas nahi bheji jati, kabhi log/audit mein nahi
// likhi jati — UI ko sirf Added / Not added status milta hai, masked
// last-4 bhi nahi.
final class UserApiKeys {
    public const PROVIDERS = ['apify', 'gemini'];

    /** Is request/job ke user ka context: ApifyClient/GeminiClient
        apiKey() pehle isi user ki key uthate hain. Null = koi user
        context nahi (daily-15/pool/system kaam global keys par hi
        rehta hai, kisi user ki quota kabhi system kaam mein nahi). */
    private static ?int $ctxWid = null;
    private static ?int $ctxUid = null;
    private static bool $ctxStrict = false;

    /**
     * $role null ho (fetch worker — session nahi) to role DB se
     * workspace_members se parha jata hai. Owner/admin = system keys
     * allowed; baaki sab (editor/viewer/unknown) = strict own-only.
     */
    public static function useContext(?int $wid, ?int $uid, ?string $role = null): void {
        self::$ctxWid = ($wid !== null && $wid > 0) ? $wid : null;
        self::$ctxUid = ($uid !== null && $uid > 0) ? $uid : null;
        if (self::$ctxWid === null || self::$ctxUid === null) {
            self::$ctxWid = null;
            self::$ctxUid = null;
            self::$ctxStrict = false;
            return;
        }
        if ($role === null) $role = self::roleOf(self::$ctxWid, self::$ctxUid);
        self::$ctxStrict = !in_array($role, ['owner', 'admin'], true);
    }

    public static function clearContext(): void {
        self::$ctxWid = null;
        self::$ctxUid = null;
        self::$ctxStrict = false;
    }

    /** fix353: true = is context mein sirf user ki apni key chalegi,
        owner/system key fallback band hai (credits hifazat). */
    public static function contextStrictOwnOnly(): bool {
        return self::$ctxWid !== null && self::$ctxUid !== null && self::$ctxStrict;
    }

    public static function roleOf(int $wid, int $uid): ?string {
        try {
            $st = Database::pdo()->prepare(
                'SELECT role FROM workspace_members WHERE workspace_id=? AND user_id=?');
            $st->execute([$wid, $uid]);
            $r = $st->fetchColumn();
            return $r === false ? null : (string)$r;
        } catch (Throwable) {
            return null; // unknown = strict (owner credits safe side)
        }
    }

    public static function ensure(): void {
        Database::pdo()->exec("CREATE TABLE IF NOT EXISTS user_api_keys (
            workspace_id INTEGER NOT NULL,
            user_id INTEGER NOT NULL,
            provider TEXT NOT NULL,
            api_key TEXT NOT NULL,
            updated_at TEXT NOT NULL DEFAULT (datetime('now')),
            PRIMARY KEY (workspace_id, user_id, provider)
        )");
    }

    /** Sirf status — values kabhi bahar nahi. ['apify'=>bool,'gemini'=>bool] */
    public static function status(int $wid, int $uid): array {
        self::ensure();
        $out = ['apify' => false, 'gemini' => false];
        $st = Database::pdo()->prepare(
            'SELECT provider FROM user_api_keys WHERE workspace_id=? AND user_id=? AND api_key<>\'\'');
        $st->execute([$wid, $uid]);
        foreach ($st->fetchAll() as $r) {
            if (isset($out[$r['provider']])) $out[$r['provider']] = true;
        }
        return $out;
    }

    /** Server-side value (sirf API call ke liye). Client ko kabhi nahi. */
    public static function get(int $wid, int $uid, string $provider): string {
        if (!in_array($provider, self::PROVIDERS, true)) return '';
        self::ensure();
        $st = Database::pdo()->prepare(
            'SELECT api_key FROM user_api_keys WHERE workspace_id=? AND user_id=? AND provider=?');
        $st->execute([$wid, $uid, $provider]);
        $v = $st->fetchColumn();
        return $v === false ? '' : (string)$v;
    }

    /** Context user ki key, ya '' jab context nahi / key add nahi. */
    public static function contextKey(string $provider): string {
        if (self::$ctxWid === null || self::$ctxUid === null) return '';
        return self::get(self::$ctxWid, self::$ctxUid, $provider);
    }

    /**
     * Key add/change. Galat shape par InvalidArgumentException saaf
     * message ke saath (value message mein kabhi nahi). Purani key
     * nayi se replace ho jati hai — Change keys button yahi karta hai.
     */
    public static function set(int $wid, int $uid, string $provider, string $key): void {
        if (!in_array($provider, self::PROVIDERS, true)) {
            throw new InvalidArgumentException('Ye API key type theek nahi hai.');
        }
        $key = trim($key);
        if ($key === '' || strlen($key) < 10 || strlen($key) > 300
            || preg_match('/\s/', $key)) {
            throw new InvalidArgumentException(
                ($provider === 'apify' ? 'Apify' : 'Gemini')
                . ' API key theek se paste karein (bina spaces ke poori key).');
        }
        self::ensure();
        Database::pdo()->prepare(
            "INSERT INTO user_api_keys (workspace_id, user_id, provider, api_key, updated_at)
             VALUES (?,?,?,?,datetime('now'))
             ON CONFLICT(workspace_id, user_id, provider)
             DO UPDATE SET api_key=excluded.api_key, updated_at=datetime('now')")
            ->execute([$wid, $uid, $provider, $key]);
        Backup::requestBackup();
    }

    /**
     * Lazmi gate: owner/admin bypass (maujooda system keys), baaki
     * (editor/viewer — nayi access key walay) dono keys lazmi.
     * Return null = theek hai, warna user ko dikhane wala message.
     */
    public static function requiredError(int $wid, int $uid, ?string $role): ?string {
        if (in_array($role, ['owner', 'admin'], true)) return null;
        $st = self::status($wid, $uid);
        $missing = [];
        if (!$st['apify']) $missing[] = 'Apify API key';
        if (!$st['gemini']) $missing[] = 'Gemini API key';
        if ($missing === []) return null;
        return 'Pehle apni ' . implode(' aur ', $missing)
            . ' add karein — profile fetch/refresh ke liye dono keys lazmi hain. '
            . 'Profile page par pencil (Fetch new profile) khol kar neeche Add key se add karein.';
    }
}
