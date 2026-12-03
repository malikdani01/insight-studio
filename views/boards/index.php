<?php // Screen C — Saved analytics archive (reference archive screenshot). ?>
<div class="arch-head">
  <div>
    <p class="eyebrow">Archive</p>
    <h1 class="display">Saved <span class="grad">analytics</span></h1>
    <p class="lede" style="margin-bottom:0"><?= (int)$list['total'] ?> boards in the workspace</p>
  </div>
  <a class="btn" href="/boards/new">+&nbsp; New</a>
</div>

<form class="searchbar" method="get" action="/boards">
  <input class="in" type="search" name="q" placeholder="Search boards…" value="<?= e($q) ?>">
  <select class="in" name="source" style="max-width:170px">
    <option value="">All sources</option>
    <?php foreach (['manual' => 'Manual entry', 'csv' => 'CSV import', 'demo' => 'Demo data', 'integration' => 'Apify fetch'] as $v => $l): ?>
      <option value="<?= $v ?>" <?= $source === $v ? 'selected' : '' ?>><?= $l ?></option>
    <?php endforeach; ?>
  </select>
  <button class="btn btn-ghost" type="submit">Search</button>
</form>

<?php if (empty($list['rows'])): ?>
  <div class="empty">No saved analytics match. <?php if ($q !== '' || $source !== ''): ?><a href="/boards">Clear search</a><?php else: ?><a href="/boards/new">Create your first board</a><?php endif; ?></div>
<?php else: ?>
  <div class="board-grid">
  <?php $i = ($list['page'] - 1) * 20; ?>
  <?php foreach ($list['rows'] as $b): $i++; ?>
    <div class="card flat board-row">
      <span class="board-num"><?= str_pad((string)$i, 2, '0', STR_PAD_LEFT) ?></span>
      <?php $bt = thumb_src($b['thumbnail_path'] ?? ''); ?>
      <?php if ($bt !== ''): ?>
        <img class="board-thumb" src="<?= e($bt) ?>" alt="" width="52" height="52" loading="lazy">
      <?php else: ?>
        <span class="board-thumb board-thumb-ph" aria-hidden="true"></span>
      <?php endif; ?>
      <div class="grow">
        <div class="board-title"><?= e($b['title']) ?></div>
        <div class="board-meta">Updated <?= e(date('j M Y', strtotime($b['updated_at']))) ?> ·
          <span class="badge <?= source_badge_class($b['source_type']) ?>"><?= e(source_label($b['source_type'])) ?></span>
        </div>
      </div>
      <div class="board-actions">
        <?php if (Auth::canEdit()): ?>
        <form method="post" action="/boards/<?= (int)$b['id'] ?>/delete" data-confirm="Delete this board? This is audited and cannot be undone.">
          <?= Csrf::field() ?><button class="btn-icon" type="submit" title="Delete board">🗑</button>
        </form>
        <?php endif; ?>
        <a class="btn-icon" href="/boards/<?= (int)$b['id'] ?>" title="Open board">↗</a>
      </div>
    </div>
  <?php endforeach; ?>
  </div>

  <?php if ($list['pages'] > 1): ?>
    <div class="pager">
      <?php for ($p = 1; $p <= $list['pages']; $p++): ?>
        <a class="<?= $p === $list['page'] ? 'cur' : '' ?>" href="/boards?q=<?= urlencode($q) ?>&amp;source=<?= e($source) ?>&amp;page=<?= $p ?>"><?= $p ?></a>
      <?php endfor; ?>
    </div>
  <?php endif; ?>
<?php endif; ?>
