<?php include __DIR__ . '/_nav.php'; ?>
<p class="eyebrow">Admin Panel · Daily-15</p>
<h1 class="display">Daily<span class="grad">-15</span></h1>
<p class="lede">Roz ke 15 new videos ka real status aur control — fetch trigger, feed refresh, bundle accounts aur warm-pool readiness.</p>

<div class="card adm-card">
  <h3>🎬 Daily-15 status</h3>
  <div class="adm-stats">
    <div><b><?= (int)($dailyDiag['got'] ?? 0) ?>/15</b><span>Videos ready</span></div>
    <div><b><?= (int)($dailyDiag['new_accounts'] ?? 0) ?></b><span>New accounts</span></div>
    <div><b><?= (int)($dailyDiag['overlap_accounts'] ?? 0) ?></b><span>Overlap</span></div>
    <div><b><?= count($dailyDiag['partial_accounts'] ?? []) ?></b><span>Partial</span></div>
    <div><b><?= (int)($dailyDiag['warm_ready'] ?? 0) ?>/<?= (int)($dailyDiag['warm_target'] ?? 0) ?></b><span>Warm ready</span></div>
    <div><b><?= (int)($dailyDiag['pool_size'] ?? 0) ?></b><span>Pool accounts</span></div>
  </div>
  <p class="small" style="margin-top:14px">Aaj ke videos progress — <?= (int)($dailyDiag['got'] ?? 0) ?>/15</p>
  <div class="adm-progress"><i style="width:<?= max(2, min(100, (int)round(((int)($dailyDiag['got'] ?? 0) / 15) * 100))) ?>%"></i></div>
  <?php if ((int)($dailyDiag['warm_target'] ?? 0) > 0): ?>
  <p class="small">Warm pool — <?= (int)($dailyDiag['warm_ready'] ?? 0) ?>/<?= (int)$dailyDiag['warm_target'] ?></p>
  <div class="adm-progress"><i style="width:<?= max(2, min(100, (int)round(((int)($dailyDiag['warm_ready'] ?? 0) / max(1, (int)$dailyDiag['warm_target'])) * 100))) ?>%"></i></div>
  <?php endif; ?>
  <p style="margin-top:14px">Status: <b><?= e($dailyDiag['status'] ?? 'not available') ?></b>
   · Done date: <b><?= e(($dailyDiag['done_date'] ?? '') ?: '—') ?></b>
   · Due now: <b><?= !empty($dailyDiag['due']) ? 'YES' : 'no' ?></b></p>
  <?php if (!empty($dailyDiag['accounts'])): ?><p class="small">Bundle: <?= e(implode(', ', array_map(fn($a)=>'@'.$a, $dailyDiag['accounts']))) ?></p><?php endif; ?>
  <?php /* fix358: live hamesha dikhao, mismatch saaf */ if (!empty($dailyDiag['live_accounts'])): ?><p class="small">Live bundle: <?= e(implode(', ', array_map(fn($a)=>'@'.$a, $dailyDiag['live_accounts']))) ?><?= !empty($dailyDiag['live_mismatch']) ? ' — ⚠ installed se match nahi' : ' — installed se match ✓' ?></p><?php endif; ?>
  <?php if (!empty($dailyDiag['partial_accounts'])): ?><p class="small">Partial: <?= e(implode(', ', array_map(fn($a)=>'@'.$a, $dailyDiag['partial_accounts']))) ?></p><?php endif; ?>
  <form method="post" action="/admin/daily/run" style="display:inline"><?= Csrf::field() ?>
    <button class="btn btn-sm" type="submit">▶ Daily-15 fetch trigger</button></form>
  <form method="post" action="/admin/feed/refresh" style="display:inline"><?= Csrf::field() ?>
    <button class="btn btn-sm btn-ghost" type="submit">↻ Feed refresh (Home+Friends)</button></form>
  <a class="btn btn-sm btn-ghost" href="/admin/feed">Feed &amp; Pool full control →</a>
</div>
