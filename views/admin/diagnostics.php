<?php include __DIR__ . '/_nav.php'; ?>
<p class="eyebrow">Admin Panel · Diagnostics</p>
<h1 class="display">Diag<span class="grad">nostics</span></h1>
<p class="lede">System health — backup status, database size, fetch jobs aur yt-dlp check. Jo data available nahi, waisa hi likha hai.</p>

<?php $fmtBytes = fn($b) => $b >= 1048576 ? round($b / 1048576, 1) . ' MB' : round($b / 1024, 1) . ' KB'; ?>
<div class="card adm-card">
  <h3>🩺 System</h3>
  <p>Database: <b><?= e($fmtBytes((int)($stats['db_bytes'] ?? 0))) ?></b>
   · Uploads: <b><?= (int)($stats['uploads'] ?? 0) ?> files (<?= e($fmtBytes((int)($stats['upload_bytes'] ?? 0))) ?>)</b>
   · Feed pool active: <b><?= (int)($stats['pool_active'] ?? 0) ?></b>
   · Inbox unread: <b><?= (int)($stats['inbox_unread'] ?? 0) ?></b></p>
  <p>Apify fetch: <b><?= ApifyClient::configured() ? 'Configured' : 'Not configured' ?></b>
   · Gemini: <b><?= GeminiClient::configured() ? 'Configured' : 'Not configured' ?></b>
   · Maintenance: <b><?= ($control['maintenance_mode'] ?? '0') === '1' ? 'ON — user panel band hai' : 'OFF' ?></b>
   · Editor Mode: <b><?= ($control['editor_mode'] ?? '1') === '1' ? 'ON' : 'LOCKED for users' ?></b></p>
  <a class="btn btn-sm btn-ghost" href="/admin/diag/yt-dlp">yt-dlp diagnostic →</a>
  <a class="btn btn-sm btn-ghost" href="/admin/audit">Logs / audit →</a>
</div>
<div class="card adm-card">
  <h3>⛁ Backup status</h3>
  <p>Configured: <b><?= !empty($backupStatus['configured']) ? 'YES' : 'NO — not available' ?></b>
   · Repo host: <b><?= e($backupStatus['repo_host'] ?? '—') ?></b>
   · Local DB usable: <b><?= !empty($backupStatus['local_db_usable']) ? 'YES' : 'NO' ?></b>
   · Restore failed: <b><?= !empty($backupStatus['restore_failed']) ? 'YES ⚠' : 'no' ?></b>
   <?php if (!empty($backupStatus['config_error'])): ?>· Error: <b><?= e($backupStatus['config_error']) ?></b><?php endif; ?></p>
  <p class="small">Last backup: <?= !empty($backupStatus['last_backup']) ? e(json_encode($backupStatus['last_backup'])) : 'not available' ?></p>
  <a class="btn btn-sm" href="/admin/backup">Backup now / restore →</a>
</div>
<div class="card adm-card">
  <h3>◷ Recent fetch jobs</h3>
  <?php if (empty($jobs)): ?><p>No fetch jobs yet.</p><?php else: ?>
  <div style="overflow-x:auto"><table class="adm-table">
    <thead><tr><th>#</th><th>Account</th><th>Status</th><th>Stage</th><th>Updated</th><th></th></tr></thead>
    <tbody><?php foreach ($jobs as $j): ?>
      <tr><td><?= (int)$j['id'] ?></td><td>@<?= e($j['username']) ?></td>
        <td><b><?= e($j['status']) ?></b></td>
        <td class="small"><?= e($j['stage'] ?? '') ?><?= ($j['error'] ?? '') !== '' ? ' — ' . e($j['error']) : '' ?></td>
        <td class="small"><?= e($j['updated_at']) ?></td>
        <td><?php if (in_array($j['status'], ['queued', 'running'], true)): ?>
          <form method="post" action="/admin/jobs/<?= (int)$j['id'] ?>/cancel" onsubmit="return confirm('Cancel this fetch job?')">
            <?= Csrf::field() ?><button class="btn btn-sm btn-danger" type="submit">Cancel</button>
          </form><?php endif; ?></td></tr>
    <?php endforeach; ?></tbody></table></div><?php endif; ?>
</div>
