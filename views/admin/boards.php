<?php // Admin Panel — all boards overview (Step 3, Phase B). Owner/admin only (route-enforced). ?>
<p class="eyebrow">Admin Panel</p>
<h1 class="display">All <span class="grad">boards</span></h1>
<p class="lede">Every analytics board in this workspace, with its owner and key stats. Open a board to view it, or delete it (with confirmation).</p>

<p><a href="/admin/keys">← Back to Access keys</a> · <a href="/admin/apify">Apify settings →</a> · <a href="/admin/gemini">Gemini settings →</a> · <a href="/admin/backup">Backup →</a> · <a href="/dashboard">← Back to Dashboard</a></p>

<?php $t = $totals ?? []; ?>
<div class="card">
  <h3>Totals across all boards</h3>
  <p>
    Boards: <b><?= number_format((int)($t['total'] ?? 0)) ?></b>
    · Today: <b><?= number_format((int)($t['today'] ?? 0)) ?></b>
    · This week: <b><?= number_format((int)($t['week'] ?? 0)) ?></b>
  </p>
  <p>
    Views: <b><?= number_format((int)($t['views'] ?? 0)) ?></b>
    · Likes: <b><?= number_format((int)($t['likes'] ?? 0)) ?></b>
    · Comments: <b><?= number_format((int)($t['comments'] ?? 0)) ?></b>
    · Shares: <b><?= number_format((int)($t['shares'] ?? 0)) ?></b>
    · Saves: <b><?= number_format((int)($t['saves'] ?? 0)) ?></b>
  </p>
</div>

<div class="card">
  <h3>All boards (<?= count($boards ?? []) ?>)</h3>
  <?php if (empty($boards)): ?>
    <p>No boards yet. Create one from the dashboard.</p>
  <?php else: ?>
  <div style="overflow-x:auto">
  <table style="width:100%;border-collapse:collapse">
    <thead><tr style="text-align:left"><th>Title</th><th>Owner</th><th>Created</th><th>Views</th><th>Likes</th><th>Comments</th><th>Shares</th><th>Saves</th><th>Status</th><th>Actions</th></tr></thead>
    <tbody>
    <?php foreach ($boards as $b): ?>
      <tr style="border-top:1px solid var(--hatch-widget-border, #ddd)">
        <td><a href="/boards/<?= (int)$b['id'] ?>"><?= e($b['title']) ?></a></td>
        <td><?= e($b['owner_name'] ?? '—') ?></td>
        <td class="small"><?= e($b['created_at']) ?></td>
        <td><?= $b['views'] === null ? '—' : number_format((int)$b['views']) ?></td>
        <td><?= $b['likes'] === null ? '—' : number_format((int)$b['likes']) ?></td>
        <td><?= $b['comments'] === null ? '—' : number_format((int)$b['comments']) ?></td>
        <td><?= $b['shares'] === null ? '—' : number_format((int)$b['shares']) ?></td>
        <td><?= $b['saves'] === null ? '—' : number_format((int)$b['saves']) ?></td>
        <td><?= e($b['status']) ?></td>
        <td style="white-space:nowrap">
          <a class="btn btn-ghost btn-sm" href="/boards/<?= (int)$b['id'] ?>">Open</a>
          <form method="post" action="/admin/boards/<?= (int)$b['id'] ?>/delete" style="display:inline" data-confirm="Delete this board? It will be removed from the workspace (its data stays in the backup).">
            <?= Csrf::field() ?><button class="btn btn-danger btn-sm" type="submit">Delete</button>
          </form>
        </td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table>
  </div>
  <?php endif; ?>
</div>
