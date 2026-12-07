<?php
// Step 9 — Friends feed (spec §2). The SAME full-screen 9:16 vertical
// feed as For You; only the header differs (own avatar + cyan + badge
// top-left, centred bold "Friends" title, search top-right — no tab
// bar, no Story pill) and the follow affordances: followed accounts
// show NO + badge on the rail avatar; suggested accounts show the red
// + badge AND the "Not interested" + "Follow" row above the progress
// bar (spec §2.2). Same account may repeat with several videos in a
// row. Reels are the fetched profiles' videos, shuffled daily
// (FeedService) — a different shuffle from Home.
$items = $items ?? [];
$ownAvatar = $ownAvatar ?? '';
$feedKind = 'friends';
?>
<div class="tk-feed" data-tk-feed>
  <header class="tk-friends-head">
    <span class="tk-friends-own"><?php if ($ownAvatar !== ''): ?><img src="<?= e($ownAvatar) ?>" alt="" loading="lazy"><?php else: ?><svg viewBox="0 0 24 24" fill="#fff" aria-hidden="true"><circle cx="12" cy="8" r="3.6"/><path d="M5 20c.7-3.6 3.6-5.5 7-5.5s6.3 1.9 7 5.5v.5H5v-.5z"/></svg><?php endif; ?><span class="tk-friends-own-plus">+</span></span>
    <h1>Friends</h1>
    <button type="button" class="tk-top-search tk-top-search-static" aria-label="Search"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><circle cx="10.5" cy="10.5" r="6.7"/><path d="M15.5 15.5L20.4 20.4"/></svg></button>
  </header>
  <div class="tk-feed-list" id="tk-feed-list">
    <?php if ($items === []): ?>
      <div class="tk-feed-empty">
        <p><b>No videos from your friends yet.</b></p>
        <p>Fetch a TikTok profile and its videos will appear here, shuffled fresh every day.</p>
        <p><a href="/boards/new?tab=profile">Fetch a profile →</a></p>
      </div>
    <?php else: ?>
      <?php foreach ($items as $i => $item): ?>
        <?php $itemFirst = ($i === 0); include APP_ROOT . '/views/feed/_item.php'; ?>
      <?php endforeach; ?>
    <?php endif; ?>
  </div>
  <?php $navActive = 'friends'; $navDark = true; $profileId = $profileId ?? null; /* navfix: Profile link target — /profiles/{id} when set, fetch form when no profile exists yet */ include APP_ROOT . '/views/feed/_nav.php'; ?>
  <input type="hidden" id="tk-csrf" value="<?= e(Csrf::token()) ?>">
</div>
<?php include APP_ROOT . '/views/feed/_feedjs.php'; ?>
<script>
// fix29: feed progress line (same as Home — see home.php). UI-only.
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
