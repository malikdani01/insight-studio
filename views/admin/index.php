<?php // fix198: full-control Admin Panel — user panel ka pura control ek jagah.
$c = $control ?? []; $s = $stats ?? []; $own = $ownProfile ?? null;
$fmtBytes = fn($b) => $b >= 1048576 ? round($b / 1048576, 1) . ' MB' : round($b / 1024, 1) . ' KB';
include __DIR__ . '/_nav.php'; ?>
<div class="adm-hero"><div class="adm-crest">♛</div><p class="eyebrow">✦ Royal Admin Panel</p>
<h1 class="display">Control <span class="grad">Centre</span></h1>
<p class="lede">Pura user panel yahan se control hota hai. Left sidebar (mobile par ☰ menu) se har section ka apna page khulta hai — Workspaces, Profiles, Videos, Daily-15, Analytics, Keys, Backup, Settings sab alag.</p>
<div class="adm-quick">
  <a href="/admin/workspaces">🗂 Workspaces</a><a href="/admin/daily">🎬 Daily-15</a>
  <a href="/admin/keys">🔑 Access Keys</a><a href="/admin/analytics">📊 Analytics</a>
  <a href="/admin/backup">⛁ Backup</a><a href="/admin/settings">⚙ Settings</a>
</div>
</div>

<?php $chartMax = max(1, (int)($s['profiles'] ?? 0), (int)($s['boards'] ?? 0),
  (int)($s['users'] ?? 0), (int)($s['keys_active'] ?? 0),
  (int)($s['pool_active'] ?? 0), (int)($s['inbox_unread'] ?? 0)); ?>
<div class="card">
  <h3>👑 Panel overview <span class="small muted">(real counts)</span></h3>
  <div class="adm-chart">
  <?php foreach ([['Profiles', $s['profiles'] ?? 0], ['Boards', $s['boards'] ?? 0],
      ['Users', $s['users'] ?? 0], ['Active keys', $s['keys_active'] ?? 0],
      ['Feed pool', $s['pool_active'] ?? 0], ['Inbox unread', $s['inbox_unread'] ?? 0]]
      as [$cl, $cv]): ?>
    <div class="adm-bar-row"><b><?= e($cl) ?></b>
      <span class="adm-bar"><i style="width:<?= max(2, (int)round(((int)$cv / $chartMax) * 100)) ?>%"></i></span>
      <output><?= number_format((int)$cv) ?></output></div>
  <?php endforeach; ?>
  </div>
  <div class="adm-pills">
    <span class="adm-pill<?= ApifyClient::configured() ? '' : ' off' ?>"><i></i>Apify <?= ApifyClient::configured() ? 'ready' : 'not configured' ?></span>
    <span class="adm-pill<?= GeminiClient::configured() ? '' : ' off' ?>"><i></i>Gemini <?= GeminiClient::configured() ? 'ready' : 'not configured' ?></span>
    <span class="adm-pill<?= !empty($backupConfigured) ? '' : ' off' ?>"><i></i>Backup <?= !empty($backupConfigured) ? 'ready' : 'not configured' ?></span>
    <span class="adm-pill<?= ($c['maintenance_mode'] ?? '0') === '1' ? ' off' : '' ?>"><i></i>Maintenance <?= ($c['maintenance_mode'] ?? '0') === '1' ? 'ON' : 'OFF' ?></span>
    <span class="adm-pill<?= ($c['editor_mode'] ?? '1') === '1' ? '' : ' off' ?>"><i></i>Editor <?= ($c['editor_mode'] ?? '1') === '1' ? 'ON' : 'LOCKED' ?></span>
  </div>
</div>

<div class="tiles">
  <div class="tile"><div class="t-label"><span>Profiles</span><span>◎</span></div><div class="t-num"><?= (int)($s['profiles'] ?? 0) ?></div><p class="small"><a href="/admin/profiles">Manage profiles →</a></p></div>
  <div class="tile"><div class="t-label"><span>Boards</span><span>▤</span></div><div class="t-num"><?= (int)($s['boards'] ?? 0) ?></div><p class="small"><a href="/admin/boards">All boards →</a></p></div>
  <div class="tile"><div class="t-label"><span>Users / Keys</span><span>⚿</span></div><div class="t-num"><?= (int)($s['users'] ?? 0) ?> / <?= (int)($s['keys_active'] ?? 0) ?></div><p class="small"><?= (int)($s['keys_revoked'] ?? 0) ?> revoked · <a href="/admin/users">Users</a> · <a href="/admin/keys">Keys</a></p></div>
  <div class="tile"><div class="t-label"><span>Feed pool</span><span>▦</span></div><div class="t-num"><?= (int)($s['pool_active'] ?? 0) ?></div><p class="small"><a href="/admin/feed">Feed &amp; pool settings →</a></p></div>
  <div class="tile"><div class="t-label"><span>Inbox unread</span><span>✉</span></div><div class="t-num"><?= (int)($s['inbox_unread'] ?? 0) ?></div><p class="small"><a href="/admin/inbox">Inbox control →</a></p></div>
  <div class="tile"><div class="t-label"><span>Fetch jobs</span><span>◷</span></div><div class="t-num"><?= (int)($s['jobs_running'] ?? 0) ?></div><p class="small"><?= (int)($s['jobs_failed'] ?? 0) ?> failed · running/queued abhi</p></div>
</div>

<div class="card">
  <h3>System status</h3>
  <p>Main profile: <b><?= $own ? e(($own['display_name'] ?: '@' . $own['username']) . ' (@' . $own['username'] . ' #' . (int)$own['id'] . ')') : 'none yet' ?></b>
  · Theme: <b><?= e(ucfirst($theme ?? 'light')) ?></b> (<a href="/settings">change</a>)
  · Apify fetch: <b><?= ApifyClient::configured() ? 'Configured' : 'Not configured' ?></b>
  · Gemini: <b><?= GeminiClient::configured() ? 'Configured' : 'Not configured' ?></b>
  · Backup: <b><?= !empty($backupConfigured) ? 'Configured' : 'Not configured' ?></b></p>
  <p class="small">Database <?= e($fmtBytes((int)($s['db_bytes'] ?? 0))) ?> · Uploads <?= (int)($s['uploads'] ?? 0) ?> files (<?= e($fmtBytes((int)($s['upload_bytes'] ?? 0))) ?>)
  · Maintenance: <b><?= ($c['maintenance_mode'] ?? '0') === '1' ? 'ON — user panel band hai' : 'OFF' ?></b>
  · Editor Mode: <b><?= ($c['editor_mode'] ?? '1') === '1' ? 'ON' : 'LOCKED for users' ?></b></p>
  <p>
    <a class="btn btn-sm" href="/home?tab=foryou">Open User Panel</a>
    <a class="btn btn-sm btn-ghost" href="/boards/new?tab=profile">Fetch profile</a>
    <a class="btn btn-sm btn-ghost" href="/admin/backup">Backup now</a>
    <a class="btn btn-sm btn-ghost" href="/admin/audit">Audit log</a>
  </p>
</div>


<div class="adm-sections">
  <a class="adm-sec" href="/admin/workspaces"><span>🗂</span><b>Workspaces</b><small>User panels manage</small></a>
  <a class="adm-sec" href="/admin/profiles"><span>◎</span><b>Profiles</b><small>Fetch, main, avatar</small></a>
  <a class="adm-sec" href="/admin/boards"><span>▤</span><b>Videos / Boards</b><small>All video analytics</small></a>
  <a class="adm-sec" href="/admin/feed"><span>▦</span><b>Feed &amp; Pool</b><small>Home / Friends control</small></a>
  <a class="adm-sec" href="/admin/daily"><span>🎬</span><b>Daily-15</b><small>Roz ke 15 videos</small></a>
  <a class="adm-sec" href="/admin/analytics"><span>📊</span><b>Analytics</b><small>Views · likes · shares</small></a>
  <a class="adm-sec" href="/admin/users"><span>⚿</span><b>Users / Roles</b><small>Admin · editor · viewer</small></a>
  <a class="adm-sec" href="/admin/keys"><span>🔑</span><b>Access Keys</b><small>Login keys manage</small></a>
  <a class="adm-sec" href="/admin/settings"><span>⚙</span><b>Settings / Control</b><small>Toggles · locks · login</small></a>
  <a class="adm-sec" href="/admin/backup"><span>⛁</span><b>Backup</b><small>Backup now / restore</small></a>
  <a class="adm-sec" href="/admin/audit"><span>☰</span><b>Logs / Audit</b><small>Har action ka record</small></a>
  <a class="adm-sec" href="/admin/diagnostics"><span>🩺</span><b>Diagnostics</b><small>System health · jobs</small></a>
</div>

<div class="card">
  <h3>Recent activity</h3>
  <?php if (empty($recentAudit)): ?><p>No activity yet.</p><?php else: ?>
  <div style="overflow-x:auto"><table style="width:100%;border-collapse:collapse">
    <thead><tr style="text-align:left"><th>When</th><th>Who</th><th>Action</th><th>Detail</th></tr></thead>
    <tbody>
    <?php foreach ($recentAudit as $a): ?>
      <tr style="border-top:1px solid #ddd">
        <td class="small"><?= e($a['created_at']) ?></td>
        <td><?= e($a['display_name'] ?? '—') ?></td>
        <td><code><?= e($a['action']) ?></code></td>
        <td class="small"><?= e($a['detail'] ?? '') ?></td>
      </tr>
    <?php endforeach; ?>
    </tbody></table></div>
  <p><a href="/admin/audit">Full audit log →</a></p>
  <?php endif; ?>
</div>

<?php if (!empty($jobs)): ?>
<div class="card">
  <h3>Recent fetch jobs</h3>
  <div style="overflow-x:auto"><table style="width:100%;border-collapse:collapse">
    <thead><tr style="text-align:left"><th>#</th><th>Account</th><th>Status</th><th>Stage</th><th>Updated</th><th></th></tr></thead>
    <tbody>
    <?php foreach ($jobs as $j): ?>
      <tr style="border-top:1px solid #ddd">
        <td><?= (int)$j['id'] ?></td><td>@<?= e($j['username']) ?></td>
        <td><b><?= e($j['status']) ?></b></td><td class="small"><?= e($j['stage'] ?? '') ?><?= ($j['error'] ?? '') !== '' ? ' — ' . e($j['error']) : '' ?></td>
        <td class="small"><?= e($j['updated_at']) ?></td>
        <td><?php if (in_array($j['status'], ['queued', 'running'], true)): ?>
          <form method="post" action="/admin/jobs/<?= (int)$j['id'] ?>/cancel" onsubmit="return confirm('Cancel this fetch job?')">
            <?= Csrf::field() ?><button class="btn btn-sm btn-danger" type="submit">Cancel</button>
          </form><?php endif; ?></td>
      </tr>
    <?php endforeach; ?>
    </tbody></table></div>
</div>
<?php endif; ?>
