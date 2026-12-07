<?php
// Step 9 — Home / For You feed (spec §1). Full-screen 9:16 vertical
// feed, edge-to-edge, black background. Top bar: TV icon | Local |
// Community | Following | For You (active bold + white underline),
// search top-right. The Following tab shows the same feed from
// followed accounts + the "Story ▾" pill (spec §1.5). TV / Local /
// Community switch the active tab only — their own feeds are not in
// the recording, so the feed pool stays the For You pool (no fake
// feeds). The TV icon is the measured TikTok TV/live icon (IMAGE 2,
// 10:49: body rect + Λ antenna + 3 solid signal bars, 24×24).
// Reels are the system's own fetched videos, shuffled daily
// (FeedService) — not a live feed.
// Swipe up/down = next video, autoplay; tap = pause + white triangle.
// Rail heart/bookmark toggle (persisted via the profile endpoints);
// comment/share stay display-only (their sheets are a separate round).
$tab = $tab ?? 'foryou';
$items = $items ?? [];
$ownAvatar = $ownAvatar ?? '';
?>
<div class="tk-feed" data-tk-feed>
  <header class="tk-feed-top">
    <nav class="tk-top-tabs" aria-label="Feed tabs">
      <a href="/home?tab=tv" class="tk-tab-tv<?= $tab === 'tv' ? ' on' : '' ?>" aria-label="TV"><svg viewBox="0 0 24 24" fill="none" stroke="#fff" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M1.8 6 L12 0.5 L22 6"/><rect x="0.5" y="5.5" width="23" height="18" rx="4.5"/><rect x="5.7" y="13.8" width="2.8" height="5" fill="#fff" stroke="none"/><rect x="10.3" y="9.6" width="2.8" height="9.2" fill="#fff" stroke="none"/><rect x="14.9" y="12.4" width="2.8" height="6.4" fill="#fff" stroke="none"/></svg></a>
      <a href="/home?tab=local" class="<?= $tab === 'local' ? ' on' : '' ?>">Local</a>
      <a href="/home?tab=community" class="<?= $tab === 'community' ? ' on' : '' ?>">Community</a>
      <a href="/home?tab=following" class="<?= $tab === 'following' ? ' on' : '' ?>">Following</a>
      <a href="/home?tab=foryou" class="<?= $tab === 'foryou' ? ' on' : '' ?>">For You</a>
    </nav>
    <button type="button" class="tk-top-search" aria-label="Search"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><circle cx="10.5" cy="10.5" r="6.5"/><path d="M15.5 15.5L21 21"/></svg></button>
  </header>
  <?php if ($tab === 'following'): ?><span class="tk-story-pill">Story ▾</span><?php endif; ?>
  <div class="tk-feed-list" id="tk-feed-list">
    <?php if ($items === []): ?>
      <div class="tk-feed-empty">
        <p><b>No videos in your feed yet.</b></p>
        <p>Fetch a TikTok profile and its videos will appear here, shuffled fresh every day.</p>
        <p><a href="/boards/new?tab=profile">Fetch a profile →</a></p>
      </div>
    <?php else: ?>
      <?php foreach ($items as $item): ?>
        <?php include APP_ROOT . '/views/feed/_item.php'; ?>
      <?php endforeach; ?>
    <?php endif; ?>
  </div>
  <?php $navActive = 'home'; $navDark = true; $profileId = $profileId ?? null; /* navfix: Profile link target — /profiles/{id} when set, fetch form when no profile exists yet */ include APP_ROOT . '/views/feed/_nav.php'; ?>
  <input type="hidden" id="tk-csrf" value="<?= e(Csrf::token()) ?>">
</div>
<?php include APP_ROOT . '/views/feed/_feedjs.php'; ?>
