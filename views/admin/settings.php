<?php // fix326: admin Settings / Control — toggles, messages, admin login, page map.
$c = $control ?? []; $own = $ownProfile ?? null;
include __DIR__ . '/_nav.php'; ?>
<p class="eyebrow">Admin Panel · Settings</p>
<h1 class="display">Settings / <span class="grad">Control</span></h1>
<p class="lede">Har page, har section, har tab ON/OFF, Editor Mode locks, maintenance, announcement, main profile aur admin login — sab yahan se. Locks sirf editor/viewer par lagte hain; owner/admin hamesha bypass karte hain. Har change Save par permanent ho jata hai (backup mein bhi jata hai).</p>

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

