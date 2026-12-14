<?php // Screen B — Overview / dashboard (reference "Welcome back" screenshot). ?>
<p class="eyebrow"><?= e(strtoupper(gmdate('l j F'))) ?></p>
<h1 class="display">Welcome back,<br><span class="grad"><?= e($user['display_name']) ?></span></h1>
<p class="lede">Here&rsquo;s a quiet snapshot of the workspace. Numbers update in real-time as the team creates analytics.</p>

<?php if (!empty($announcement)): ?><div class="flash warn"><?= e($announcement) ?></div><?php endif; ?>
<?php if (Auth::isAdmin()): ?>
<a class="card cta-card" href="/admin">
  <span class="cta-ico">♛</span>
  <span class="grow"><h3>Admin Panel — Full Control</h3><p>User panel, profiles, users, editor locks, maintenance sab yahan se control karein</p></span>
  <span class="arrow">↗</span>
</a>
<?php endif; ?>

<a class="card cta-card" href="/boards/new">
  <span class="cta-ico">+</span>
  <span class="grow"><h3>Create TikTok analytics</h3><p>Auto-generate charts from your metrics</p></span>
  <span class="arrow">↗</span>
</a>

<div class="tiles">
  <div class="tile"><div class="t-label"><span>Created Today</span><span>▦</span></div><div class="t-num"><?= (int)$counts['today'] ?></div></div>
  <div class="tile"><div class="t-label"><span>This Week</span><span>↗</span></div><div class="t-num"><?= (int)$counts['week'] ?></div></div>
  <div class="tile wide"><div class="t-label"><span>Total Analytics</span><span>▤</span></div><div class="t-num"><?= (int)$counts['total'] ?></div></div>
</div>

<div class="card" id="install-card">
  <div class="row">
    <span class="cta-ico" style="width:48px;height:48px;min-width:48px;font-size:22px">↓</span>
    <div class="grow"><h3>Install Insights Editor</h3><p>Add to your home screen for the app experience</p></div>
    <button class="btn btn-sm" id="install-btn" type="button" hidden>Install</button>
  </div>
  <p class="small" id="install-state" style="margin-top:10px">Checking install status…</p>
</div>

<div class="card">
  <div class="row between">
    <div><div class="eyebrow" style="margin:0 0 6px">Quick Jump</div><h2 class="serif">Saved analytics</h2></div>
    <a href="/boards">View all &nbsp;→</a>
  </div>
  <p>Open any saved board to edit live, or browse the full history grid.</p>
  <?php if (!empty($recent)): ?>
    <div style="margin-top:14px">
      <?php foreach ($recent as $b): ?>
        <div class="row" style="padding:8px 0;border-top:1px solid rgba(255,255,255,.07)">
          <span class="grow" style="overflow-wrap:anywhere"><?= e($b['title']) ?></span>
          <span class="badge <?= source_badge_class($b['source_type']) ?>"><?= e($b['source_type']) ?></span>
          <a href="/boards/<?= (int)$b['id'] ?>">Open →</a>
        </div>
      <?php endforeach; ?>
    </div>
  <?php else: ?>
    <div class="empty" style="margin-top:14px">No analytics yet. <a href="/boards/new">Create your first board</a> — or load the labelled demo dataset from the Create page.</div>
  <?php endif; ?>
</div>
