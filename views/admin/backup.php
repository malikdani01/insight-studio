<?php // Admin Panel — backup & restore (Step 3, Phase A). Owner/admin only (route-enforced). ?>
<p class="eyebrow">Admin Panel</p>
<h1 class="display">Back<span class="grad">up</span></h1>
<p class="lede">Render Free wipes the database and uploads on every deploy and restart. This backup keeps a copy of everything — boards, keys, settings and uploads — in a private repository, and restores it automatically on boot when the local data is gone.</p>

<p><a href="/admin/keys">← Back to Access keys</a> · <a href="/admin/apify">Apify settings →</a> · <a href="/admin/gemini">Gemini settings →</a> · <a href="/admin/boards">Boards →</a> · <a href="/dashboard">← Back to Dashboard</a></p>

<?php $st = $status ?? []; $last = $st['last_backup'] ?? null; $loc = $st['local'] ?? []; ?>
<div class="card">
  <h3>Status</h3>
  <?php if (!empty($st['configured'])): ?>
    <p><b>Configured.</b> Backups go to a private repository on <code><?= e($st['repo_host'] ?? '') ?></code>.</p>
  <?php else: ?>
    <p><b>Not configured — your data is at risk.</b> <?= e($st['config_error'] ?? '') ?> Until backup is set up, boards, keys and uploads live only on this server and are lost on the next deploy or restart.</p>
    <p>Set it up (once, ~10 minutes — full steps in <code>docs/backup.md</code> in the repo):</p>
    <ol>
      <li>Create a <b>private</b> GitHub repository (for example <code>insight-studio-backup</code>).</li>
      <li>Create a fine-grained personal access token with <b>Contents: read and write</b> on that repository only.</li>
      <li>Set the Render environment variables <code>BACKUP_REPO_URL</code> (the repo&rsquo;s <code>https://</code> URL) and <code>BACKUP_TOKEN</code> (the token), then redeploy.</li>
    </ol>
  <?php endif; ?>
  <p class="small">
    Local database: <b><?= !empty($st['local_db_usable']) ? 'present' : 'missing' ?></b>
    · Boards: <b><?= (int)($loc['boards'] ?? 0) ?></b>
    · Active keys: <b><?= (int)($loc['keys'] ?? 0) ?></b>
    · Uploads: <b><?= (int)($loc['uploads'] ?? 0) ?></b>
    (<?= isset($loc['upload_bytes']) && $loc['upload_bytes'] >= 1048576 ? round($loc['upload_bytes'] / 1048576, 1) . ' MB' : round(($loc['upload_bytes'] ?? 0) / 1024, 1) . ' KB' ?>)
    · Backup copy on this server: <b><?= !empty($st['repo_present']) ? 'present' : 'not downloaded yet' ?></b>
  </p>
  <?php if ($last): ?>
    <p class="small">Last backup: <b><?= e($last['backed_up_at'] ?? '') ?></b>
      · <?= (int)($last['boards'] ?? 0) ?> boards, <?= (int)($last['uploads'] ?? 0) ?> uploads
      <?php if (!empty($last['commit'])): ?>· commit <code><?= e($last['commit']) ?></code><?php endif; ?>
    </p>
  <?php else: ?>
    <p class="small muted">No backup has run yet<?= empty($st['configured']) ? '' : ' — save a board or press “Back up now” below' ?>.</p>
  <?php endif; ?>
</div>

<div class="card">
  <h3>Back up now</h3>
  <p class="small muted">Backups also run automatically after every save (board, key or setting change) and on boot the data is restored if it is missing. This button runs one right now and shows the result.</p>
  <form method="post" action="/admin/backup">
    <?= Csrf::field() ?>
    <button class="btn" type="submit" <?= empty($st['configured']) ? 'disabled' : '' ?>>Back up now &nbsp;→</button>
  </form>
  <?php if (empty($st['configured'])): ?><p class="small muted">Set up the backup first (see Status above).</p><?php endif; ?>
</div>

<div class="card">
  <h3>Restore from backup</h3>
  <p class="small muted">Replaces the live database and uploads with the last backup. Anything changed since the last backup will be lost. Use it if the data on this server was wiped or damaged — normally the boot restore already does this automatically.</p>
  <form method="post" action="/admin/backup/restore" data-confirm="Restore the backup? The live database and uploads will be replaced with the last backup. Anything changed since the last backup will be lost.">
    <?= Csrf::field() ?>
    <button class="btn btn-danger" type="submit" <?= empty($st['configured']) ? 'disabled' : '' ?>>Restore from backup</button>
  </form>
  <?php if (empty($st['configured'])): ?><p class="small muted">Set up the backup first (see Status above).</p><?php endif; ?>
</div>
