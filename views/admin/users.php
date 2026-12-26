<?php // fix198: Admin users — role change + session revoke. ?>
<?php include __DIR__ . '/_nav.php'; ?>
<p class="eyebrow">Admin Panel</p>
<h1 class="display">Us<span class="grad">ers</span></h1>
<p class="lede">Har user ka role yahan se badlein aur unke signed-in sessions revoke karein. Owner ka role yahan se nahi badalta, aur aap apna khud ka role bhi nahi gira sakte — lock-out se bachne ke liye. Naya user chahiye to <a href="/admin/keys">Access keys</a> se key banayein.</p>

<div class="card">
  <h3>All users (<?= count($users ?? []) ?>)</h3>
  <?php if (empty($users)): ?><p>No users yet.</p><?php else: ?>
  <div style="overflow-x:auto"><table style="width:100%;border-collapse:collapse">
    <thead><tr style="text-align:left"><th>User</th><th>Role</th><th>Active keys</th><th>Sessions</th><th>Last used</th><th>Control</th></tr></thead>
    <tbody>
    <?php foreach ($users as $u): $uid = (int)$u['id']; $isSelf = $uid === (int)($user['id'] ?? 0); ?>
      <tr style="border-top:1px solid #ddd">
        <td><b><?= e($u['display_name']) ?></b><?= $isSelf ? ' <span class="small muted">(you)</span>' : '' ?><br>
            <span class="small muted"><?= e($u['email']) ?> · since <?= e(substr((string)$u['created_at'], 0, 10)) ?></span></td>
        <td><b><?= e($u['role']) ?></b></td>
        <td><?= (int)$u['keys_active'] ?></td>
        <td><?= (int)$u['sessions'] ?></td>
        <td class="small"><?= e($u['last_used_at'] ?? '—') ?></td>
        <td>
          <?php if ($u['role'] !== 'owner' && !$isSelf): ?>
          <form method="post" action="/admin/users/<?= $uid ?>/role" style="display:inline-flex;gap:6px;align-items:center">
            <?= Csrf::field() ?>
            <select class="in" name="role" style="width:auto;padding:8px">
              <?php foreach (['admin', 'editor', 'viewer'] as $r): ?>
                <option value="<?= $r ?>" <?= $u['role'] === $r ? 'selected' : '' ?>><?= ucfirst($r) ?></option>
              <?php endforeach; ?>
            </select>
            <button class="btn btn-sm btn-ghost" type="submit">Set role</button>
          </form>
          <?php endif; ?>
          <?php if (!$isSelf && (int)$u['sessions'] > 0): ?>
          <form method="post" action="/admin/users/<?= $uid ?>/revoke-sessions" style="display:inline"
                onsubmit="return confirm('Sign out <?= e($u['display_name']) ?> from all devices?')">
            <?= Csrf::field() ?>
            <button class="btn btn-sm btn-danger" type="submit">Revoke sessions</button>
          </form>
          <?php endif; ?>
          <p class="small" style="margin:4px 0"><a href="/admin/keys">Keys →</a></p>
        </td>
      </tr>
    <?php endforeach; ?>
    </tbody></table></div>
  <?php endif; ?>
</div>
