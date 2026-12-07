<?php
// Profile Step 1 — TikTok Studio page (spec §2, frames f_0005–f_0013
// + cmpdec7 Dec 7 14:06 recording frames f208s/f210s/f211s).
// Analytics card + Scheduled Posts promo + Monetization +
// Inspiration (11 real topics) + More Tools. Top numbers are Post
// views / Net followers / Likes + % deltas + "7d" — the brief's "net
// views" does NOT exist; the recording proves it is Net followers.
// Values are temporary until the user enters real ones in Editor Mode
// (gear → edit → Save); the delta "▲/▼" direction comes from the sign
// of the delta text ("+" = up blue, anything else = down grey). The
// Analytics card IS a link — tapping it opens the Analytics page
// (Step 2: Overview tab; Content/Viewers/Followers/Inspiration
// arrive in later steps).
$p = $profile;
$edit = ($mode ?? 'view') === 'edit' && Auth::canEdit();
$errors = $studioErrors ?? [];
$cols = [
    ['label' => 'Post views', 'key' => 'studio_post_views', 'delta' => 'studio_post_views_delta'],
    ['label' => 'Net followers', 'key' => 'studio_net_followers', 'delta' => 'studio_net_followers_delta'],
    ['label' => 'Likes', 'key' => 'studio_likes', 'delta' => 'studio_likes_delta'],
];
$deltaIsUp = function ($d): bool {
    return str_starts_with(trim((string)$d), '+');
};
$deltaNum = function ($d): string {
    $d = trim((string)$d);
    return ltrim($d, '+-');
};
?>
<div class="pf-page pf-studio-page">
  <?php if ($edit): ?><form method="post" action="/profiles/<?= (int)$p['id'] ?>/studio"><?php endif; ?>
  <?php if ($edit): ?><?= Csrf::field() ?><?php endif; ?>
  <header class="pf-studio-head">
    <?php if ($edit): ?>
      <a class="pf-ic-btn" href="/profiles/<?= (int)$p['id'] ?>/studio" aria-label="Cancel editing" title="Cancel"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><path d="M5 5l14 14M19 5L5 19"/></svg></a>
    <?php else: ?>
      <a class="pf-ic-btn" href="/profiles/<?= (int)$p['id'] ?>" aria-label="Back to profile" title="Back to profile"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="M15 5l-7 7 7 7"/></svg></a>
    <?php endif; ?>
    <h1 class="pf-studio-title">TikTok Studio</h1>
    <?php if ($edit): ?>
      <button class="pf-save-btn" type="submit">Save</button>
    <?php else: ?>
      <span class="pf-top-right"><a class="pf-ic-btn" href="/profiles/<?= (int)$p['id'] ?>/studio?mode=edit" aria-label="Edit Studio numbers" title="Edit Studio numbers"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="3.2"/><path d="M19 12a7 7 0 0 0-.14-1.4l2-1.55-2-3.46-2.36.95a7 7 0 0 0-2.42-1.4L13.7 2.6h-3.4l-.38 2.54a7 7 0 0 0-2.42 1.4l-2.36-.95-2 3.46 2 1.55A7 7 0 0 0 5 12c0 .48.05.94.14 1.4l-2 1.55 2 3.46 2.36-.95a7 7 0 0 0 2.42 1.4l.38 2.54h3.4l.38-2.54a7 7 0 0 0 2.42-1.4l2.36.95 2-3.46-2-1.55c.09-.46.14-.92.14-1.4z"/></svg></a></span>
    <?php endif; ?>
  </header>
  <?php if ($errors): ?>
    <div class="flash err" style="margin:8px 16px 0"><b>Could not save — please fix these:</b><br><?= implode('<br>', array_map(fn($x) => e($x), $errors)) ?></div>
  <?php endif; ?>
  <div class="pf-studio-tabs" role="tablist">
    <span class="pf-studio-tab on" aria-current="true">Posts</span>
    <span class="pf-studio-tab">LIVE</span>
  </div>
  <a class="pf-analytics-card" href="/profiles/<?= (int)$p['id'] ?>/analytics">
    <div class="pf-card-head">
      <h2>Analytics</h2>
      <span class="pf-card-chevron" aria-hidden="true">›</span>
    </div>
    <div class="pf-card-cols">
      <?php foreach ($cols as $c): ?>
        <?php $d = (string)($p[$c['delta']] ?? ''); $up = $deltaIsUp($d); ?>
        <div class="pf-col">
          <span class="pf-col-label"><?= e($c['label']) ?></span>
          <?php if ($edit): ?>
            <input class="pf-in pf-col-input" type="number" name="<?= e($c['key']) ?>" value="<?= e((string)($p[$c['key']] ?? '')) ?>" aria-label="<?= e($c['label']) ?>">
            <span class="pf-col-delta pf-col-delta-in"><input class="pf-in pf-delta-input" type="text" name="<?= e($c['delta']) ?>" value="<?= e($d) ?>" aria-label="<?= e($c['label']) ?> change" placeholder="+0%"></span>
          <?php else: ?>
            <span class="pf-col-val"><?= e(ProfileService::fmtCount($p[$c['key']] ?? null)) ?></span>
            <span class="pf-col-delta <?= $up ? 'up' : 'down' ?>"><span class="pf-tri"><?= $up ? '▲' : '▼' ?></span> <?= e($deltaNum($d)) ?> <span class="pf-7d">7d</span></span>
          <?php endif; ?>
        </div>
      <?php endforeach; ?>
    </div>
  </a>
  <?php if ($edit): ?></form><?php endif; ?>
  <?php /* cmpdec7 (mismatch 3): the rest of the Studio page, built
     from the real Dec 7 14:06 recording (frames f208s/f210s/f211s) —
     Scheduled Posts promo + Monetization + Inspiration (the 11 real
     topics from the seed) + More Tools. The player ad banner is
     deliberately NOT built (an intermittent ad, not UI). The "More
     Tools" row names come from the recording brief; their exact
     layout was never reached on camera, so they render as plain
     rows in this card's style, nothing more. */ ?>
  <section class="pf-studio-card pf-sched-card" aria-label="Scheduled Posts">
    <span class="pf-sched-logo" aria-hidden="true"><svg viewBox="0 0 24 24" fill="#fff"><path d="M12.5 3.5v10.6a3.9 3.9 0 1 1-2.6-3.67V6.9a6.4 6.4 0 1 0 5.1 6.25V8.2l3.4 2.5V6.4l-3.4-2.5V3.5h-2.5z"/></svg></span>
    <p class="pf-sched-text">Post when the time is right with Scheduled Posts on the TikTok Studio</p>
    <span class="pf-sched-dl">Download</span>
    <span class="pf-sched-dots" aria-hidden="true"><i class="on"></i><i></i><i></i><i></i></span>
  </section>
  <section class="pf-studio-card" aria-label="Monetization">
    <div class="pf-card-head">
      <h2>Monetization</h2>
      <span class="pf-card-chevron" aria-hidden="true">›</span>
    </div>
    <div class="pf-monet-tiles">
      <div class="pf-monet-tile pf-monet-gifts">
        <svg viewBox="0 0 24 24" fill="none" stroke="#111" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="3.5" y="8" width="17" height="12.5" rx="1.5"/><path d="M12 8v12.5M3.5 12h17M12 8c-4.5 0-5.5-2.5-4-4.5C9.5 1.5 12 3.5 12 8zm0 0c4.5 0 5.5-2.5 4-4.5C14.5 1.5 12 3.5 12 8z"/></svg>
        <b>Video Gifts</b>
        <span>Get Gifts for your top-performing videos.</span>
        <span class="pf-monet-join">Join</span>
      </div>
      <div class="pf-monet-tile pf-monet-service">
        <svg viewBox="0 0 24 24" fill="none" stroke="#111" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M21 12a8 8 0 0 1-8 8H4l2.3-2.9A8 8 0 1 1 21 12z"/><path d="M8.5 11h.01M12 11h.01M15.5 11h.01"/></svg>
        <b>Service+</b>
        <span>Build connections with potential clients when you're LIVE.</span>
        <span class="pf-monet-join">Join</span>
      </div>
    </div>
    <div class="pf-monet-small">
      <span class="pf-monet-cell"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M9 18V6l10-2v11"/><circle cx="6.5" cy="18" r="2.5"/><circle cx="16.5" cy="15" r="2.5"/></svg><span>Work with Artists</span></span>
      <span class="pf-monet-cell"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="3.5" y="8" width="17" height="12.5" rx="1.5"/><path d="M12 8v12.5M3.5 12h17"/></svg><span>LIVE rewards</span></span>
      <span class="pf-monet-cell"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M5 8h14l-1.2 12H6.2L5 8z"/><path d="M8.5 8V6.5a3.5 3.5 0 0 1 7 0V8"/></svg><span>Creator Marketplace</span></span>
      <span class="pf-monet-cell"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 3l2.7 5.6 6.1.8-4.5 4.2 1.1 6-5.4-3-5.4 3 1.1-6L3.2 9.4l6.1-.8L12 3z"/></svg><span>Subscription</span></span>
    </div>
    <button type="button" class="pf-monet-more">More ways to get paid</button>
  </section>
  <?php $insp = ProfileService::inspirationFor($p); ?>
  <section class="pf-studio-card" aria-label="Inspiration">
    <div class="pf-card-head">
      <h2>Inspiration</h2>
      <span class="pf-card-chevron" aria-hidden="true">›</span>
    </div>
    <div class="pf-insp-pills" role="group" aria-label="Inspiration lists">
      <span class="pf-insp-pill on">Topics</span>
      <span class="pf-insp-pill">Posts</span>
      <span class="pf-insp-pill">Creators</span>
      <span class="pf-insp-pill">Searches</span>
    </div>
    <div class="pf-insp-list">
      <?php foreach ($insp['topics'] as $row): ?>
        <?php $rk = (int)($row['rank'] ?? 0); $rkCls = $rk === 1 ? 'rank-1' : ($rk === 2 ? 'rank-2' : ($rk === 3 ? 'rank-3' : 'rank-rest')); ?>
        <div class="pf-insp-row">
          <span class="pa-insp-badge <?= $rkCls ?>"><?= $rk ?></span>
          <span class="pf-insp-main">
            <span class="pf-insp-title"><?= e((string)($row['title'] ?? '')) ?></span>
            <span class="pf-insp-views"><svg class="pa-insp-flame" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M8.5 14.5A2.5 2.5 0 0 0 11 12c0-1.38-.5-2-1-3-1.072-2.143-.224-4.054 2-6 .5 2.5 2 4.9 4 6.5 2 1.6 3 3.5 3 5.5a7 7 0 1 1-14 0c0-1.153.433-2.294 1-3a2.5 2.5 0 0 0 2.5 2.5z"/></svg><span><?= e((string)($row['views'] ?? '')) ?></span></span>
          </span>
        </div>
      <?php endforeach; ?>
    </div>
    <a class="pf-insp-more" href="/profiles/<?= (int)$p['id'] ?>/analytics?tab=inspiration">Get more inspiration</a>
    <p class="pf-studio-note pf-insp-note">Temporary — these Inspiration topics are placeholders from the recording's values ledger (Dec 7, 2026).</p>
  </section>
  <section class="pf-studio-card" aria-label="More Tools">
    <div class="pf-card-head">
      <h2>More Tools</h2>
      <span class="pf-card-chevron" aria-hidden="true">›</span>
    </div>
    <div class="pf-tools-list">
      <span class="pf-tools-row"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 3l7 3v5c0 4.5-3 8.5-7 10-4-1.5-7-5.5-7-10V6l7-3z"/><path d="M9 12l2 2 4-4"/></svg><span>Account check</span><span class="pf-card-chevron" aria-hidden="true">›</span></span>
      <span class="pf-tools-row"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M10 14a5 5 0 0 0 7.1 0l2.4-2.4a5 5 0 0 0-7.1-7.1L11 5.9"/><path d="M14 10a5 5 0 0 0-7.1 0l-2.4 2.4a5 5 0 0 0 7.1 7.1L13 18.1"/></svg><span>Linked Account</span><span class="pf-card-chevron" aria-hidden="true">›</span></span>
      <span class="pf-tools-row"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M3 11l14-5v12L3 13v-2z"/><path d="M17 8a4 4 0 0 1 0 8M7 13v4a2 2 0 0 0 4 0v-3"/></svg><span>Promote</span><span class="pf-card-chevron" aria-hidden="true">›</span></span>
      <span class="pf-tools-row"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 3l1.8 4.6L18.5 9l-3.6 3.2.9 4.8L12 14.7 8.2 17l.9-4.8L5.5 9l4.7-1.4L12 3z"/></svg><span>Benefits</span><span class="pf-card-chevron" aria-hidden="true">›</span></span>
    </div>
  </section>
  <?php if (ProfileService::isTemp($p)): ?><p class="pf-studio-note">Temporary — the Studio numbers above are placeholders until you enter your real TikTok Studio record in Editor Mode (gear, top right).</p><?php endif; ?>
</div>
