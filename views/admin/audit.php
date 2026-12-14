<?php // fix198: Admin audit log. ?>
<p class="eyebrow">Admin Panel</p>
<h1 class="display">Audit <span class="grad">log</span></h1>
<p class="lede">Har admin aur editor action yahan record hota hai — kis ne, kab, kya change kiya.</p>
<?php include __DIR__ . '/_nav.php'; ?>
<div class="card">
  <h3>Recent activity (<?= count($entries ?? []) ?>)</h3>
  <?php if (empty($entries)): ?><p>No activity yet.</p><?php else: ?>
  <div style="overflow-x:auto"><table style="width:100%;border-collapse:collapse">
    <thead><tr style="text-align:left"><th>When</th><th>Who</th><th>Action</th><th>Entity</th><th>Detail</th></tr></thead>
    <tbody>
    <?php foreach ($entries as $a): ?>
      <tr style="border-top:1px solid #ddd">
        <td class="small"><?= e($a['created_at']) ?></td>
        <td><?= e($a['display_name'] ?? '—') ?></td>
        <td><code><?= e($a['action']) ?></code></td>
        <td class="small"><?= e($a['entity_type']) ?><?= !empty($a['entity_id']) ? ' #' . (int)$a['entity_id'] : '' ?></td>
        <td class="small"><?= e($a['detail'] ?? '') ?></td>
      </tr>
    <?php endforeach; ?>
    </tbody></table></div>
  <?php endif; ?>
</div>
