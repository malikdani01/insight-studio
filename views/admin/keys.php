<?php // Admin Panel — access keys. Owner/admin only (route-enforced). ?>
<?php include __DIR__ . '/_nav.php'; ?>
<p class="eyebrow">Admin Panel</p>
<h1 class="display">Access <span class="grad">keys</span></h1>
<p class="lede">Sign-in is by access key only — no email login. Create one key per person, share it with them once, and revoke it any time. Full keys are never shown again after creation; only the first 8 characters (prefix) are listed here.</p>
<p class="lede"><b>Device/IP lock:</b> Editor/Viewer key pehli dafa jis mobile aur jis IP se login hogi, usi mobile + usi IP se bind ho jayegi. Doosre mobile ya doosri IP se login nahi hoga. Mobile/IP change ho to yahan se <b>Reset/Unbind</b> karein — agli login par naya mobile/IP bind ho jayega. Owner/Admin keys par lock nahi lagta.</p>


<div class="card">
  <h3>Create an access key</h3>
  <?php if (!empty($error)): ?><div class="flash err"><?= e($error) ?></div><?php endif; ?>
  <form method="post" action="/admin/keys">
    <?= Csrf::field() ?>
    <label class="fl" for="holder_name">Person&rsquo;s name</label>
    <input class="in" id="holder_name" name="holder_name" required maxlength="120" placeholder="e.g. Aizal Malik" value="<?= e($_POST['holder_name'] ?? '') ?>">
    <label class="fl" for="holder_email">Email (optional — record only, never used to sign in)</label>
    <input class="in" id="holder_email" name="holder_email" type="email" placeholder="person@example.com" value="<?= e($_POST['holder_email'] ?? '') ?>">
    <label class="fl" for="role">Role</label>
    <select class="in" id="role" name="role">
      <?php foreach (['viewer', 'editor', 'admin'] as $r): ?>
        <option value="<?= $r ?>" <?= (($_POST['role'] ?? 'viewer') === $r) ? 'selected' : '' ?>><?= ucfirst($r) ?></option>
      <?php endforeach; ?>
    </select>
    <label class="fl" for="duration">Duration</label>
    <select class="in" id="duration" name="duration">
      <?php foreach (['lifetime' => 'Lifetime (kabhi expire nahi)', 'monthly' => 'Monthly (1 month)', 'custom_days' => 'Custom duration (din)', 'custom_date' => 'Custom expiry date'] as $dv => $dl): ?>
        <option value="<?= $dv ?>" <?= (($_POST['duration'] ?? 'lifetime') === $dv) ? 'selected' : '' ?>><?= e($dl) ?></option>
      <?php endforeach; ?>
    </select>
    <label class="fl" for="custom_days">Custom duration — din (sirf Custom duration par)</label>
    <input class="in" id="custom_days" name="custom_days" type="number" min="1" max="3650" placeholder="e.g. 7, 30, 90" value="<?= e($_POST['custom_days'] ?? '') ?>">
    <label class="fl" for="expires_at">Custom expiry date (sirf Custom expiry date par)</label>
    <input class="in" id="expires_at" name="expires_at" type="date" value="<?= e($_POST['expires_at'] ?? '') ?>">
    <label class="fl">Key</label>
    <div style="display:flex;gap:16px;margin-bottom:8px">
      <label><input type="radio" name="key_mode" value="random" <?= (($_POST['key_mode'] ?? 'random') === 'random') ? 'checked' : '' ?>> Random — generate a key</label>
      <label><input type="radio" name="key_mode" value="manual" <?= (($_POST['key_mode'] ?? '') === 'manual') ? 'checked' : '' ?>> Manual — I choose the key</label>
    </div>
    <input class="in" id="manual_key" name="manual_key" type="text" placeholder="Only for Manual: 8–64 chars, letters, numbers, - _" value="<?= e($_POST['manual_key'] ?? '') ?>">
    <div style="height:14px"></div>
    <button class="btn" type="submit">Create access key &nbsp;→</button>
  </form>
</div>

<div class="card">
  <h3>All access keys (<?= count($keys ?? []) ?>)</h3>
  <?php if (empty($keys)): ?>
    <p>No access keys yet. Create the first one above.</p>
  <?php else: ?>
  <div style="overflow-x:auto">
  <table style="width:100%;border-collapse:collapse">
    <thead><tr style="text-align:left"><th>Person</th><th>Role</th><th>Key prefix</th><th>Status</th><th>Duration / Expires</th><th>Bound mobile / IP</th><th>Last used</th><th>Actions</th></tr></thead>
    <tbody>
    <?php foreach ($keys as $k): ?>
      <tr style="border-top:1px solid var(--hatch-widget-border, #ddd)">
        <td><?= e($k['holder_name']) ?><?php if (!empty($k['holder_email'])): ?><br><span class="small muted"><?= e($k['holder_email']) ?></span><?php endif; ?></td>
        <td><?= e($k['role']) ?></td>
        <td><code><?= e($k['key_prefix']) ?>…</code></td>
        <td><?= e($k['status']) ?><br><span class="small muted"><?= e($k['created_at']) ?></span></td>
        <td class="small"><?= e(($k['duration_label'] ?? '') !== '' ? $k['duration_label'] : (empty($k['expires_at']) ? 'Lifetime' : 'Custom date')) ?><br><span class="muted"><?= e($k['expires_at'] ?? 'Never expires') ?></span></td>
        <td class="small">
          <?php if (in_array($k['role'], ['owner', 'admin'], true)): ?>
            <span class="muted">Lock bypass (<?= e($k['role']) ?>)</span>
          <?php elseif (!empty($k['bound_ip']) || !empty($k['device_hash'])): ?>
            🔒 <b><?= e($k['bound_ip'] ?? '—') ?></b>
            <?php if (!empty($k['bound_at'])): ?><br><span class="muted">Bound: <?= e($k['bound_at']) ?></span><?php endif; ?>
            <?php if (!empty($k['device_ua'])): ?><br><span class="muted" title="<?= e($k['device_ua']) ?>"><?= e(mb_strimwidth((string)$k['device_ua'], 0, 60, '…')) ?></span><?php endif; ?>
          <?php else: ?>
            <span class="muted">Abhi bind nahi — pehli login par bind hogi</span>
          <?php endif; ?>
        </td>
        <td class="small"><?= e($k['last_used_at'] ?? '—') ?></td>
        <td style="white-space:nowrap">
          <?php if ($k['status'] === 'active'): ?>
            <form method="post" action="/admin/keys/<?= (int)$k['id'] ?>/revoke" style="display:inline" data-confirm="Revoke this key? The holder will no longer be able to sign in.">
              <?= Csrf::field() ?><button class="btn btn-ghost btn-sm" type="submit">Revoke</button>
            </form>
          <?php else: ?>
            <form method="post" action="/admin/keys/<?= (int)$k['id'] ?>/reactivate" style="display:inline">
              <?= Csrf::field() ?><button class="btn btn-ghost btn-sm" type="submit">Reactivate</button>
            </form>
          <?php endif; ?>
          <?php if (!in_array($k['role'], ['owner', 'admin'], true) && (!empty($k['bound_ip']) || !empty($k['device_hash']))): ?>
            <form method="post" action="/admin/keys/<?= (int)$k['id'] ?>/unbind" style="display:inline" data-confirm="Is key ka device/IP lock reset karein? Agli login jis mobile/IP se hogi key usi se bind ho jayegi, aur purana mobile auto-login se bahir ho jayega.">
              <?= Csrf::field() ?><button class="btn btn-ghost btn-sm" type="submit">Reset/Unbind</button>
            </form>
          <?php endif; ?>
          <form method="post" action="/admin/keys/<?= (int)$k['id'] ?>/delete" style="display:inline" data-confirm="Delete this key permanently? The holder will no longer be able to sign in.">
            <?= Csrf::field() ?><button class="btn btn-danger btn-sm" type="submit">Delete</button>
          </form>
        </td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table>
  </div>
  <?php endif; ?>
  <p class="small muted">Lost key? Revoke it and create a new one — the old key can never be recovered or shown again.</p>
</div>
<script>
document.querySelectorAll('input[name="key_mode"]').forEach(function (r) {
  r.addEventListener('change', function () {
    document.getElementById('manual_key').disabled = document.querySelector('input[name="key_mode"]:checked').value !== 'manual';
  });
});
document.getElementById('manual_key').disabled = (document.querySelector('input[name="key_mode"]:checked') || {}).value !== 'manual';
</script>
