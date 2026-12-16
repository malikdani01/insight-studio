# Backup & restore — keeping data safe on Render Free (Step 3)

Render Free has an **ephemeral filesystem**: every deploy AND every
restart/sleep wipes `storage/app.sqlite` (boards, keys, settings) and
`storage/uploads/` (thumbnails, videos). Proven live twice — the last
time on 2026-12-05 ~10:49 PKT, when a plain restart (no deploy) killed
the owner key and board 1.

This system fixes that with **zero paid services and zero changes to
how the app works**: the database + uploads are backed up to a **private
GitHub repository** after every write, and restored automatically on
boot when the local data is gone.

## How it works

- **Automatic backup after every write** — creating, editing or deleting
  a board, creating/changing/deleting an access key, or changing a
  setting calls `Backup::requestBackup()`, which spawns a background
  `php bin/backup.php`. The request never waits for it. If backup is not
  configured, the call is a silent no-op and the app behaves exactly as
  before.
- **Full snapshot, only when something changed** — each backup is a
  consistent copy of the database (`VACUUM INTO`, so the file is never
  half-written) plus a mirror of `storage/uploads/` plus a `backup.json`
  (boards/keys/uploads counts, DB checksum, app commit). The backup
  commits and pushes only when the snapshot actually differs, so an
  idle server makes no noise. A missed or interrupted backup is healed
  by the next one.
- **Automatic restore on boot** — `docker-entrypoint.sh` runs
  `php bin/restore.php` **before** `php bin/migrate.php`. If the local
  database is missing, empty or unreadable AND a backup is configured,
  it clones the backup repo, copies the snapshot + uploads back, and
  the app starts with all its data. Usable local data is always
  authoritative — restore never overwrites a working database.
- **Manual controls** — Admin Panel → **Backup**: status (configured?,
  local counts, last backup), **Back up now**, **Restore from backup**
  (with a warning: live data is replaced; changes since the last backup
  are lost). Both actions are logged in the audit log.
- **What the backup repo holds** — only `app.sqlite`, `uploads/` and
  `backup.json`. Never `.env`, credentials, or app code. The database
  stores access keys as SHA-256 hashes only (never plaintext), and the
  repo **must stay private**.

## One-time setup (owner, ~10 minutes)

1. **Create a private GitHub repository** (for example
   `insight-studio-backup`). Private — never public. It will hold the
   database and uploads.
2. **Create a fine-grained personal access token** (GitHub → Settings →
   Developer settings → Personal access tokens → Fine-grained tokens):
   - Repository access: **Only select repositories** → the backup repo.
   - Permissions → Repository permissions → **Contents: Read and write**.
   - Copy the token (it is shown once).
3. **Set the Render environment variables** on the `insight-studio`
   service (Dashboard → Environment), then **Manual Deploy**:
   - `BACKUP_REPO_URL` = the repo's HTTPS URL, e.g.
     `https://github.com/malikdani01/insight-studio-backup.git`
   - `BACKUP_TOKEN` = the token from step 2.
4. **Verify** (after the deploy): Admin Panel → Backup shows
   "Configured". Press **Back up now** — the status shows the last
   backup time and counts. Open the private repo on GitHub and confirm
   it contains `app.sqlite`, `uploads/` and `backup.json`.

Until these variables are set, the app works exactly as before and the
Backup page says "Not configured — your data is at risk."

## How to verify it works (after any deploy)

1. Create or edit a board, then check Admin → Backup: the last-backup
   time is recent and the counts match.
2. The real test: after a deploy or a restart, sign in with your
   **existing** key — if the board and the key are still there, the
   restore worked. No `/setup`, no new key.

## Files

- `src/Backup.php` — the backup/restore engine (git clone/fetch/push,
  locking, snapshots, upload mirroring, status).
- `bin/backup.php` — CLI runner (exit 0 = backed up / already up to
  date / already running; exit 1 = failed). Never prints the token.
- `bin/restore.php` — CLI runner (`--force` restores even when local
  data exists). **Always exits 0** so it can never block boot.
- `docker-entrypoint.sh` — runs `php bin/restore.php` before migrate.
- `render.yaml` / `.env.example` — `BACKUP_REPO_URL` + `BACKUP_TOKEN`.
- `views/admin/backup.php` — the Backup page; `views/admin/boards.php`
  — the boards overview (Step 3, Phase B).
- Hooks: `src/BoardService.php` (create/update/delete),
  `src/AccessKeys.php` (create/setStatus/delete), `src/Settings.php`
  (set/delete) — each calls `Backup::requestBackup()` after a
  successful write.

## Troubleshooting

- **"Not configured"** — one of the two env vars is missing (or the URL
  is not `https://`). Check Render → Environment, then redeploy.
- **Backup page shows a push/fetch error** — the token may be expired,
  revoked, or scoped to the wrong repo. Regenerate it (step 2) and
  update `BACKUP_TOKEN` in Render, then redeploy. The app keeps working
  with the last good backup in the meantime.
- **Restore did not bring data back** — check the container logs for
  `restore:` lines in `storage/backup.log` (also in the Render logs
  during boot). A restore only runs when the local DB is missing or
  unusable; if the local DB is present but empty of boards, that means
  a backup had not run yet — back up first, then it restores.
- **Two servers backing up at once** — a file lock (`storage/.backup.lock`)
  makes the second run skip with "already running"; the next write
  retries.
- **Token rotation** — change `BACKUP_TOKEN` in Render and redeploy.
  No code change, no repo change. The old token stops working
  immediately; the new one is used from the next backup.

## Local proof (wipe simulation)

Proven locally in `~/workspace/.local-test/s3/` (see
`proof/02-build-board.txt` and `proof/03-wipe-and-restore.txt`):
a board with real values + a 2.9 MB video + thumbnail was built, backed
up to a local bare repo, then `storage/` was fully deleted (simulating
a Render restart) and the server was booted again — `bin/restore.php`
brought back the board, its values, the key and both media files, and
the same key still signed in. A clean-copy boot (fresh deploy
equivalent) restored the same way. The PHP suite also covers the full
round-trip (`tests/run_tests.php`, the `s3:` checks).


## Owner access-key restore (fix238)

If the old owner key stops working because its row is missing/revoked in
the current database but the fetched profile/workspace still exists, set
`OWNER_ACCESS_KEY_HASH` in the host environment to the SHA-256 hash of
that key (never the plaintext key), redeploy, and sign in with the same
key once. The key is re-attached to the existing profile workspace — no
new profile and no re-fetch. Remove the env var afterwards. A fresh,
empty migrated database (no active key/profile/board) also restores from
backup on boot instead of stranding the old key.
