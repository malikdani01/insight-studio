<?php include __DIR__ . '/_nav.php'; ?>
<p class="eyebrow">Admin Panel · Analytics</p>
<h1 class="display">Analy<span class="grad">tics</span></h1>
<p class="lede">Stored board data ka real overview — views, likes, comments, shares. Har video ki detail Boards section mein hai.</p>

<div class="card adm-card">
  <h3>📊 Analytics overview <span class="small muted">(real stored board data)</span></h3>
  <div class="adm-stats">
    <div><b><?= number_format((int)($analytics['views'] ?? 0)) ?></b><span>Views</span></div>
    <div><b><?= number_format((int)($analytics['likes'] ?? 0)) ?></b><span>Likes</span></div>
    <div><b><?= number_format((int)($analytics['comments'] ?? 0)) ?></b><span>Comments</span></div>
    <div><b><?= number_format((int)($analytics['shares'] ?? 0)) ?></b><span>Shares</span></div>
    <div><b><?= (int)($analytics['published'] ?? 0) ?> / <?= (int)($analytics['draft'] ?? 0) ?></b><span>Published / Draft</span></div>
    <div><b><?= (int)($stats['boards'] ?? 0) ?></b><span>Total boards</span></div>
  </div>
  <p style="margin-top:14px"><a class="btn btn-sm" href="/admin/boards">All videos / boards →</a>
  <a class="btn btn-sm btn-ghost" href="/dashboard">Studio Panel analytics →</a></p>
</div>
