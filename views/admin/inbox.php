<?php // fix198: Admin inbox control. ?>
<?php include __DIR__ . '/_nav.php'; ?>
<p class="eyebrow">Admin Panel</p>
<h1 class="display">Inbox <span class="grad">control</span></h1>
<p class="lede">Inbox badge aur unread counts yahan se control karein. Badge override Control Centre mein hai (khali = auto real unread, 0 = hide, ya fixed number).</p>

<div class="card">
  <h3>Unread</h3>
  <p>Total unread: <b><?= (int)($unreadTotal ?? 0) ?></b> · Badge override: <b><?= ($control['inbox_badge_override'] ?? '') === '' ? 'auto' : e($control['inbox_badge_override']) ?></b> · Inbox section: <b><?= ($control['inbox_enabled'] ?? '1') === '1' ? 'ON' : 'OFF for users' ?></b> · Send: <b><?= ($control['inbox_send'] ?? '1') === '1' ? 'ON' : 'OFF for users' ?></b></p>
  <form method="post" action="/admin/inbox/mark-all-read" style="display:inline">
    <?= Csrf::field() ?><button class="btn btn-sm" type="submit">Mark all read</button>
  </form>
  <a class="btn btn-sm btn-ghost" href="/admin">Badge / section control →</a>
  <a class="btn btn-sm btn-ghost" href="/inbox">Open Inbox</a>
</div>

<div class="card">
  <h3>Chats (<?= count($chats ?? []) ?>)</h3>
  <?php if (empty($chats)): ?><p>No chats yet — roster pehli profile fetch par banta hai.</p><?php else: ?>
  <div style="overflow-x:auto"><table style="width:100%;border-collapse:collapse">
    <thead><tr style="text-align:left"><th>Name</th><th>Preview</th><th>Unread</th><th>Kind</th><th>Control</th></tr></thead>
    <tbody>
    <?php foreach ($chats as $ch): ?>
      <tr style="border-top:1px solid #ddd">
        <td><b><?= e($ch['name']) ?></b><?= !empty($ch['pinned']) ? ' 📌' : '' ?><?= !empty($ch['muted']) ? ' 🔕' : '' ?></td>
        <td class="small"><?= e($ch['preview'] ?? '') ?></td>
        <td><b><?= (int)$ch['unread'] ?></b></td>
        <td class="small"><?= e($ch['row_kind']) ?></td>
        <td>
          <form method="post" action="/admin/inbox/<?= (int)$ch['id'] ?>/unread" style="display:inline-flex;gap:6px;align-items:center">
            <?= Csrf::field() ?>
            <input class="in" type="number" name="unread" min="0" max="999" value="<?= (int)$ch['unread'] ?>" style="width:80px;padding:8px">
            <button class="btn btn-sm btn-ghost" type="submit">Set</button>
          </form>
          <a class="small" href="/inbox/<?= (int)$ch['id'] ?>">Open →</a>
          <form method="post" action="/admin/inbox/<?= (int)$ch['id'] ?>/edit" style="display:flex;gap:6px;flex-wrap:wrap;align-items:center;margin-top:6px">
            <?= Csrf::field() ?>
            <input class="in" name="name" maxlength="120" value="<?= e($ch['name']) ?>" style="width:150px;padding:8px" aria-label="Chat name">
            <input class="in" name="preview" maxlength="200" value="<?= e($ch['preview'] ?? '') ?>" style="width:190px;padding:8px" aria-label="Chat preview">
            <label class="small"><input type="checkbox" name="pinned" value="1" <?= !empty($ch['pinned']) ? 'checked' : '' ?>> Pin</label>
            <label class="small"><input type="checkbox" name="muted" value="1" <?= !empty($ch['muted']) ? 'checked' : '' ?>> Mute</label>
            <button class="btn btn-sm" type="submit">Save</button>
          </form>
          <form method="post" action="/admin/inbox/<?= (int)$ch['id'] ?>/delete" style="display:inline" onsubmit="return confirm('Delete this chat?')">
            <?= Csrf::field() ?><button class="btn btn-sm btn-danger" type="submit">Delete chat</button>
          </form>
        </td>
      </tr>
    <?php endforeach; ?>
    </tbody></table></div>
  <?php endif; ?>
</div>
