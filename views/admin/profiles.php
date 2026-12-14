<?php // fix198: Admin profiles — har profile ka full control.
$mainId = (string)($control['main_profile_id'] ?? '');
?>
<p class="eyebrow">Admin Panel</p>
<h1 class="display">Pro<span class="grad">files</span></h1>
<p class="lede">Har fetched profile yahan se control karein — main profile set karein, avatar manually upload karein, profile/studio/analytics/editor kholein, ya profile delete karein. Delete permanent hai (confirmation ke sath).</p>
<?php include __DIR__ . '/_nav.php'; ?>

<div class="card">
  <form method="get" action="/admin/profiles" style="display:flex;gap:10px;flex-wrap:wrap">
    <input class="in" style="flex:1;min-width:180px" name="q" value="<?= e($q ?? '') ?>" placeholder="Search username ya display name">
    <button class="btn btn-sm" type="submit">Search</button>
    <?php if (($q ?? '') !== ''): ?><a class="btn btn-sm btn-ghost" href="/admin/profiles">Clear</a><?php endif; ?>
    <a class="btn btn-sm btn-ghost" href="/boards/new?tab=profile">Fetch new profile</a>
  </form>
</div>

<div class="card">
  <h3>All profiles (<?= count($profiles ?? []) ?>)</h3>
  <?php if (empty($profiles)): ?><p>No profiles found.</p><?php else: ?>
  <div style="overflow-x:auto"><table style="width:100%;border-collapse:collapse">
    <thead><tr style="text-align:left"><th>#</th><th>Profile</th><th>Followers</th><th>Videos</th><th>Updated</th><th>Control</th></tr></thead>
    <tbody>
    <?php foreach ($profiles as $p): $pid = (int)$p['id']; $isMain = $mainId === (string)$pid; ?>
      <tr style="border-top:1px solid #ddd">
        <td><?= $pid ?><?= $isMain ? ' <b title="Main profile">★</b>' : '' ?></td>
        <td><b><?= e($p['display_name'] ?: '@' . $p['username']) ?></b><br><span class="small muted">@<?= e($p['username']) ?><?= !empty($p['is_temp']) ? ' · Temporary' : '' ?></span></td>
        <td><?= isset($p['followers']) && $p['followers'] !== null ? number_format((int)$p['followers']) : '—' ?></td>
        <td><?= is_array($p['videos'] ?? null) ? count($p['videos']) : 0 ?></td>
        <td class="small"><?= e($p['updated_at'] ?? '') ?></td>
        <td>
          <p class="small" style="margin:4px 0">
            <a href="/profiles/<?= $pid ?>">Profile</a> ·
            <a href="/profiles/<?= $pid ?>?mode=edit">Edit</a> ·
            <a href="/profiles/<?= $pid ?>/studio">Studio</a> ·
            <a href="/profiles/<?= $pid ?>/analytics">Analytics</a> ·
            <a href="/profiles/<?= $pid ?>/analytics?mode=edit">Analytics editor</a>
          </p>
          <form method="post" action="/admin/profiles/<?= $pid ?>/main" style="display:inline">
            <?= Csrf::field() ?>
            <button class="btn btn-sm btn-ghost" type="submit"><?= $isMain ? 'Main profile ★' : 'Set main' ?></button>
          </form>
          <form method="post" action="/admin/profiles/<?= $pid ?>/avatar" enctype="multipart/form-data" style="display:inline-flex;gap:6px;align-items:center;margin:4px 0">
            <?= Csrf::field() ?>
            <input type="file" name="avatar" accept="image/jpeg,image/png,image/webp,image/gif" required style="max-width:170px">
            <button class="btn btn-sm btn-ghost" type="submit">Upload avatar</button>
          </form>
          <form method="post" action="/admin/profiles/<?= $pid ?>/delete" style="display:inline"
                onsubmit="return confirm('Delete profile @<?= e($p['username']) ?> permanently?')">
            <?= Csrf::field() ?>
            <button class="btn btn-sm btn-danger" type="submit">Delete</button>
          </form>
        </td>
      </tr>
    <?php endforeach; ?>
    </tbody></table></div>
  <?php endif; ?>
</div>
