<?php // Admin Panel — access keys. Owner/admin only (route-enforced). ?>
<p class="eyebrow">Admin Panel</p>
<h1 class="display">Access <span class="grad">keys</span></h1>
<p class="lede">Sign-in is by access key only — no email login. Create one key per person, share it with them once, and revoke it any time. Full keys are never shown again after creation; only the first 8 characters (prefix) are listed here.</p>

<p><a href="/admin/apify">Apify settings (TikTok link fetch) →</a> · <a href="/admin/gemini">Gemini settings (Generate AI) →</a> · <a href="/admin/boards">Boards →</a> · <a href="/admin/backup">Backup →</a> · <a href="/dashboard">← Back to Dashboard</a></p>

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
    <label class="fl" for="expires_at">Expires (optional — leave empty for never)</label>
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
    <thead><tr style="text-align:left"><th>Person</th><th>Role</th><th>Key prefix</th><th>Status</th><th>Created</th><th>Last used</th><th>Expires</th><th>Actions</th></tr></thead>
    <tbody>
    <?php foreach ($keys as $k): ?>
      <tr style="border-top:1px solid var(--hatch-widget-border, #ddd)">
        <td><?= e($k['holder_name']) ?><?php if (!empty($k['holder_email'])): ?><br><span class="small muted"><?= e($k['holder_email']) ?></span><?php endif; ?></td>
        <td><?= e($k['role']) ?></td>
        <td><code><?= e($k['key_prefix']) ?>…</code></td>
        <td><?= e($k['status']) ?></td>
        <td class="small"><?= e($k['created_at']) ?></td>
        <td class="small"><?= e($k['last_used_at'] ?? '—') ?></td>
        <td class="small"><?= e($k['expires_at'] ?? 'Never') ?></td>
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
