<?php // fix198: full-control Admin Panel — user panel ka pura control ek jagah.
$c = $control ?? []; $s = $stats ?? []; $own = $ownProfile ?? null;
$fmtBytes = fn($b) => $b >= 1048576 ? round($b / 1048576, 1) . ' MB' : round($b / 1024, 1) . ' KB';
?>
<div class="adm-hero"><p class="eyebrow">✦ Admin Panel</p>
<h1 class="display">Control <span class="grad">Centre</span></h1>
<p class="lede">Yahan se pura user panel control hota hai — har page, har section, har tab on/off, Editor Mode locks (har Analytics tab alag), fetch/generate, maintenance, announcement, main profile aur inbox badge. Locks sirf editor/viewer par lagte hain; owner/admin hamesha bypass karte hain taake aap khud lock-out na hon. Har change Save par permanent ho jata hai (backup mein bhi jata hai).</p>
</div>
<?php include __DIR__ . '/_nav.php'; ?>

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

<div class="card">
  <h3>Har page / har section — full control map</h3>
  <p class="small">Har page aur section yahan hai: <b>Open</b> se woh page khulta hai, <b>Edit / Control</b> se usi section ka editor/control khulta hai, aur neeche wale toggles se woh section user panel ke liye ON/OFF hota hai. Owner/admin ko sab hamesha khula milta hai.</p>
  <div style="overflow-x:auto"><table style="width:100%;border-collapse:collapse">
    <thead><tr style="text-align:left"><th>Page / Section</th><th>State</th><th>Open</th><th>Edit / Control</th></tr></thead>
    <tbody>
    <?php foreach (AdminControl::pageMap($own ? (int)$own['id'] : null) as [$label, $open, $edit, $key]): ?>
      <tr style="border-top:1px solid #ddd">
        <td><b><?= e($label) ?></b></td>
        <td><?= ($c[$key] ?? '1') === '1' ? 'ON' : 'OFF for users' ?></td>
        <td><a href="<?= e($open) ?>">Open →</a></td>
        <td><a href="<?= e($edit) ?>">Edit / Control →</a></td>
      </tr>
    <?php endforeach; ?>
    </tbody></table></div>
</div>


<div class="card adm-card">
  <h3>📊 Analytics overview <span class="small muted">(real stored board data)</span></h3>
  <div class="adm-stats">
    <div><b><?= number_format((int)($analytics['views'] ?? 0)) ?></b><span>Views</span></div>
    <div><b><?= number_format((int)($analytics['likes'] ?? 0)) ?></b><span>Likes</span></div>
    <div><b><?= number_format((int)($analytics['comments'] ?? 0)) ?></b><span>Comments</span></div>
    <div><b><?= number_format((int)($analytics['shares'] ?? 0)) ?></b><span>Shares</span></div>
    <div><b><?= (int)($analytics['published'] ?? 0) ?> / <?= (int)($analytics['draft'] ?? 0) ?></b><span>Published / Draft</span></div>
  </div>
</div>

<div class="card adm-card">
  <h3>🗂 User panels / Workspaces</h3>
  <?php if (empty($workspaces)): ?><p>Workspaces not available.</p><?php else: ?>
  <div style="overflow-x:auto"><table class="adm-table">
    <thead><tr><th>#</th><th>Workspace</th><th>Members</th><th>Profiles</th><th>Boards</th><th>Keys</th><th>State</th><th>Manage</th></tr></thead>
    <tbody><?php foreach ($workspaces as $w): ?>
      <tr><td><?= (int)$w['id'] ?></td>
      <td><b><?= e($w['name']) ?></b><br><span class="small muted"><?= e($w['slug']) ?> · <?= e($w['created_at']) ?></span></td>
      <td><?= (int)$w['members'] ?></td><td><?= (int)$w['profiles'] ?></td><td><?= (int)$w['boards'] ?></td><td><?= (int)$w['keys_active'] ?></td>
      <td><?= !empty($w['disabled']) ? '⛔ Disabled' : '✅ Active' ?><?= (int)$w['id'] === (int)($currentWid ?? 0) ? ' (current)' : '' ?></td>
      <td><?php if ((int)$w['id'] !== (int)($currentWid ?? 0)): ?>
        <form method="post" action="/admin/workspaces/<?= (int)$w['id'] ?>/<?= !empty($w['disabled']) ? 'enable' : 'disable' ?>" style="display:inline">
          <?= Csrf::field() ?><button class="btn btn-sm btn-ghost" type="submit"><?= !empty($w['disabled']) ? 'Enable' : 'Disable' ?></button></form>
        <form method="post" action="/admin/workspaces/<?= (int)$w['id'] ?>/delete" style="display:inline"
              onsubmit="return prompt('Workspace delete permanent hai. Confirm ke liye DELETE likhein:')==='DELETE' && (this.confirm.value='DELETE',true)">
          <?= Csrf::field() ?><input type="hidden" name="confirm" value="">
          <button class="btn btn-sm btn-danger" type="submit">Delete</button></form>
      <?php else: ?><span class="small muted">protected</span><?php endif; ?></td></tr>
    <?php endforeach; ?></tbody></table></div><?php endif; ?>
</div>

<div class="card adm-card">
  <h3>🎬 Daily-15 + Feed control</h3>
  <p>Status: <b><?= e($dailyDiag['status'] ?? 'not available') ?></b>
   · Done date: <b><?= e(($dailyDiag['done_date'] ?? '') ?: '—') ?></b>
   · Got: <b><?= (int)($dailyDiag['got'] ?? 0) ?>/15</b>
   · New accounts: <b><?= (int)($dailyDiag['new_accounts'] ?? 0) ?></b>
   · Overlap: <b><?= (int)($dailyDiag['overlap_accounts'] ?? 0) ?></b>
   · Partial: <b><?= count($dailyDiag['partial_accounts'] ?? []) ?></b>
   · Warm ready: <b><?= (int)($dailyDiag['warm_ready'] ?? 0) ?>/<?= (int)($dailyDiag['warm_target'] ?? 0) ?></b>
   · Pool: <b><?= (int)($dailyDiag['pool_size'] ?? 0) ?> accounts</b>
   · Due now: <b><?= !empty($dailyDiag['due']) ? 'YES' : 'no' ?></b></p>
  <?php if (!empty($dailyDiag['accounts'])): ?><p class="small">Bundle: <?= e(implode(', ', array_map(fn($a)=>'@'.$a, $dailyDiag['accounts']))) ?></p><?php endif; ?>
  <form method="post" action="/admin/daily/run" style="display:inline"><?= Csrf::field() ?>
    <button class="btn btn-sm" type="submit">▶ Daily-15 fetch trigger</button></form>
  <form method="post" action="/admin/feed/refresh" style="display:inline"><?= Csrf::field() ?>
    <button class="btn btn-sm btn-ghost" type="submit">↻ Feed refresh (Home+Friends)</button></form>
  <a class="btn btn-sm btn-ghost" href="/admin/feed">Feed &amp; Pool full control →</a>
</div>

<div class="card adm-card">
  <h3>⛁ Backup + diagnostics</h3>
  <p>Configured: <b><?= !empty($backupStatus['configured']) ? 'YES' : 'NO — not available' ?></b>
   · Repo host: <b><?= e($backupStatus['repo_host'] ?? '—') ?></b>
   · Local DB usable: <b><?= !empty($backupStatus['local_db_usable']) ? 'YES' : 'NO' ?></b>
   · Restore failed: <b><?= !empty($backupStatus['restore_failed']) ? 'YES ⚠' : 'no' ?></b>
   <?php if (!empty($backupStatus['config_error'])): ?>· Error: <b><?= e($backupStatus['config_error']) ?></b><?php endif; ?></p>
  <p class="small">Last backup: <?= !empty($backupStatus['last_backup']) ? e(json_encode($backupStatus['last_backup'])) : 'not available' ?></p>
  <a class="btn btn-sm" href="/admin/backup">Backup now / restore →</a>
  <a class="btn btn-sm btn-ghost" href="/admin/audit">Logs / audit →</a>
  <a class="btn btn-sm btn-ghost" href="/admin/diag/yt-dlp">yt-dlp diagnostic →</a>
</div>

<form method="post" action="/admin/control">
  <?= Csrf::field() ?>
  <?php $group = ''; foreach (AdminControl::TOGGLES as $key => $meta): ?>
    <?php if ($meta[2] !== $group): $group = $meta[2]; ?>
      <?php if ($group !== 'System'): ?></div><?php endif; ?>
      <div class="card"><h3><?= e($group) ?></h3>
    <?php endif; ?>
    <label class="admin-toggle">
      <input type="checkbox" name="<?= e($key) ?>" value="1" <?= ($c[$key] ?? $meta[0]) === '1' ? 'checked' : '' ?>>
      <span><?= e($meta[1]) ?></span>
      <b class="admin-state"><?= ($c[$key] ?? $meta[0]) === '1' ? 'ON' : 'OFF' ?></b>
    </label>
  <?php endforeach; ?>
  </div>

  <div class="card">
    <h3>Messages &amp; main profile</h3>
    <label class="fl" for="maintenance_message">Maintenance message (user panel par dikhega)</label>
    <input class="in" id="maintenance_message" name="maintenance_message" maxlength="300" value="<?= e($c['maintenance_message'] ?? '') ?>">
    <label class="fl" for="announcement_text">Announcement text (Studio Panel dashboard/settings par)</label>
    <input class="in" id="announcement_text" name="announcement_text" maxlength="300" value="<?= e($c['announcement_text'] ?? '') ?>" placeholder="e.g. New analytics ready — check Viewers tab">
    <label class="fl" for="inbox_badge_override">Inbox badge override (khali = auto real unread, 0 = badge hide, ya fixed number jaisay 9+)</label>
    <input class="in" id="inbox_badge_override" name="inbox_badge_override" maxlength="4" value="<?= e($c['inbox_badge_override'] ?? '') ?>" placeholder="auto">
    <label class="fl" for="main_profile_id">Main profile (Profile nav / avatar / Inbox Create isi profile ka hoga)</label>
    <select class="in" id="main_profile_id" name="main_profile_id">
      <option value="0">Auto — newest @vaultclips9</option>
      <?php foreach (($profiles ?? []) as $p): ?>
        <option value="<?= (int)$p['id'] ?>" <?= (string)($c['main_profile_id'] ?? '') === (string)(int)$p['id'] ? 'selected' : '' ?>>
          #<?= (int)$p['id'] ?> @<?= e($p['username']) ?><?= ($p['display_name'] ?? '') !== '' ? ' — ' . e($p['display_name']) : '' ?>
        </option>
      <?php endforeach; ?>
    </select>
    <div style="height:14px"></div>
    <button class="btn" type="submit">Save full control &nbsp;→</button>
    <p class="small muted">Save ke baad changes foran user panel par apply hote hain. Splash aur app icon is panel se kabhi nahi badalte — woh locked hain.</p>
  </div>
</form>


<div class="card">
  <h3>Admin login — Inbox search icon</h3>
  <p>User panel ke <b>Inbox search icon</b> par click karne se Admin login page khulta hai (email + password). Yahan woh email/password set karein. Password sirf hash mein save hota hai, kabhi show nahi hota.
  <?php if (($adminLoginEmail ?? '') !== ''): ?>Abhi set hai: <b><?= e($adminLoginEmail) ?></b>.<?php else: ?><b>Abhi set nahi hai</b> — pehle yahan set karein.<?php endif; ?></p>
  <form method="post" action="/admin/credentials">
    <?= Csrf::field() ?>
    <label class="fl" for="admin_email">Admin email</label>
    <input class="in" id="admin_email" name="admin_email" type="email" required autocomplete="username"
           value="<?= e($adminLoginEmail ?? '') ?>" placeholder="admin@example.com">
    <label class="fl" for="admin_password">Admin password (kam se kam 8 characters)</label>
    <input class="in" id="admin_password" name="admin_password" type="password" required autocomplete="new-password" placeholder="New admin password">
    <label class="fl" for="admin_password_confirm">Confirm password</label>
    <input class="in" id="admin_password_confirm" name="admin_password_confirm" type="password" required autocomplete="new-password" placeholder="Password dobara likhein">
    <div style="height:14px"></div>
    <button class="btn" type="submit">Set admin login &nbsp;→</button>
    <?php if (($adminLoginEmail ?? '') !== ''): ?>
    <button class="btn btn-danger" type="submit" name="clear_credentials" value="1" formnovalidate
            onclick="return confirm('Admin email/password login band kar dein?')">Remove admin login</button>
    <?php endif; ?>
  </form>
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
