<?php include __DIR__ . '/_nav.php'; ?>
<p class="eyebrow">Admin Panel · Workspaces</p>
<h1 class="display">Work<span class="grad">spaces</span></h1>
<p class="lede">Har user panel / workspace yahan se manage karein — members, profiles, boards, keys real counts ke sath. Disable karne se us workspace ke non-admin users band ho jate hain; delete permanent hai (DELETE type confirm). Current workspace protected hai.</p>

<div class="card adm-card">
  <h3>🗂 All user panels / workspaces (<?= count($workspaces ?? []) ?>)</h3>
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
