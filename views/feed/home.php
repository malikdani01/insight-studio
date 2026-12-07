<?php
// Step 9 — Home / For You feed (spec §1). Full-screen 9:16 vertical
// feed, edge-to-edge, black background. Top bar: STEM | Community |
// Nearby | Following | For You (active bold + white underline),
// search top-right. FINAL tab set per the user's 2026-12-07 ~14:29
// decision: the latest original recording (Dec 7 14:06) is the final
// reference and the set must NOT be changed again on later TikTok
// variance (it flipped STEM → TV|Local → STEM within one day). The
// Following tab shows the same feed from followed accounts + the
// "Story ▾" pill (spec §1.5). STEM / Community / Nearby switch the
// active tab only — their own feeds are not in the recording, so the
// feed pool stays the For You pool (no fake feeds).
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
      <a href="/home?tab=stem" class="<?= $tab === 'stem' ? ' on' : '' ?>">STEM</a>
      <a href="/home?tab=community" class="<?= $tab === 'community' ? ' on' : '' ?>">Community</a>
      <a href="/home?tab=nearby" class="<?= $tab === 'nearby' ? ' on' : '' ?>">Nearby</a>
      <a href="/home?tab=following" class="<?= $tab === 'following' ? ' on' : '' ?>">Following</a>
      <a href="/home?tab=foryou" class="<?= $tab === 'foryou' ? ' on' : '' ?>">For You</a>
    </nav>
    <button type="button" class="tk-top-search" aria-label="Search"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><circle cx="10.5" cy="10.5" r="6.7"/><path d="M15.5 15.5L20.4 20.4"/></svg></button>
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
      <?php foreach ($items as $i => $item): ?>
        <?php $itemFirst = ($i === 0); include APP_ROOT . '/views/feed/_item.php'; ?>
      <?php endforeach; ?>
    <?php endif; ?>
  </div>
  <?php $navActive = 'home'; $navDark = true; $profileId = $profileId ?? null; /* navfix: Profile link target — /profiles/{id} when set, fetch form when no profile exists yet */ include APP_ROOT . '/views/feed/_nav.php'; ?>
  <input type="hidden" id="tk-csrf" value="<?= e(Csrf::token()) ?>">
</div>
<?php include APP_ROOT . '/views/feed/_feedjs.php'; ?>
<script>
// fix29: feed progress line — thin white fill above the nav showing the
// active video's playback position (real TikTok Home has this line).
// UI-only: reads video.currentTime/duration, sets a width. Does NOT
// touch playback (no play/pause/seek/src changes) and does NOT modify
// _feedjs.php (fix28 owns that file).
(function(){
  document.querySelectorAll('.tk-item').forEach(function(item){
    var v = item.querySelector('.tk-video');
    var fill = item.querySelector('.tk-item-progress-fill');
    if (!v || !fill) return;
    v.addEventListener('timeupdate', function(){
      var d = v.duration;
      if (d && isFinite(d) && d > 0) fill.style.width = (v.currentTime / d * 100).toFixed(1) + '%';
    });
    v.addEventListener('ended', function(){ fill.style.width = '100%'; });
  });
})();
</script>
