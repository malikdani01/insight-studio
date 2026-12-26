<?php
// fix33 (2026-12-08) — real search. The four search buttons were DEAD
// (plain <button> with no handler since Step 9; live verified on
// deploy #30: three taps on /home, nothing happened). This page
// searches ONLY the system's real fetched data: profiles (by display
// name / username) and their real fetched videos (by title). An empty
// query shows the real fetched-profile pool as suggestions (the same
// pool the Inbox Find sheet lists). A query with no match shows an
// honest empty state — never invented results. Profile results open
// the profile; video results open the profile with ?video={index},
// which auto-opens that video's player (show.php deep-link).
$q = $q ?? '';
$profiles = $profiles ?? [];
$videos = $videos ?? [];
$suggestions = $suggestions ?? [];
$personSvg = '<svg viewBox="0 0 24 24" fill="#fff" aria-hidden="true"><circle cx="12" cy="8" r="3.6"/><path d="M5 20c.7-3.6 3.6-5.5 7-5.5s6.3 1.9 7 5.5v.5H5v-.5z"/></svg>';
?>
<div class="tk-feed tk-search" data-tk-search>
  <header class="tk-search-head">
    <button type="button" class="tk-search-back" id="tk-search-back" aria-label="Back"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round"><path d="M15 5l-7 7 7 7"/></svg></button>
    <form class="tk-search-form" method="get" action="/search" role="search">
      <span class="tk-search-mag" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><circle cx="10.5" cy="10.5" r="6.7"/><path d="M15.5 15.5L19.2 19.2"/></svg></span>
      <input class="tk-search-input" type="search" name="q" value="<?= e($q) ?>" placeholder="Search" autocomplete="off" autocapitalize="off" spellcheck="false" autofocus aria-label="Search">
      <?php if ($q !== ''): ?><a class="tk-search-clear" href="/search" aria-label="Clear search">✕</a><?php endif; ?>
    </form>
  </header>
  <div class="tk-search-body">
    <?php if ($q === ''): ?>
      <p class="tk-search-hint">Search creators and videos</p>
      <?php if ($suggestions === []): ?>
        <p class="tk-search-empty">No creators yet.</p>
        <p class="tk-search-empty-sub">Fetch a TikTok profile and it will appear here.</p>
      <?php else: ?>
        <h2 class="tk-search-sec">Suggested</h2>
        <?php foreach ($suggestions as $s): ?>
          <a class="tk-search-profile" href="/profiles/<?= (int)$s['id'] ?>">
            <span class="tk-search-av"><?= $personSvg ?><?php if (($s['avatar'] ?? '') !== ''): ?><img src="<?= e((string)$s['avatar']) ?>" alt="" loading="lazy"><?php endif; ?></span>
            <span class="tk-search-text"><span class="tk-search-name"><?= e((string)$s['display_name'] !== '' ? $s['display_name'] : '@' . $s['username']) ?></span><span class="tk-search-sub">@<?= e((string)$s['username']) ?> · <?= e((string)$s['followers']) ?> followers</span></span>
          </a>
        <?php endforeach; ?>
      <?php endif; ?>
    <?php elseif ($profiles === [] && $videos === []): ?>
      <p class="tk-search-empty">No results found for “<?= e($q) ?>”</p>
      <p class="tk-search-empty-sub">Try a different search.</p>
    <?php else: ?>
      <?php if ($profiles !== []): ?>
        <h2 class="tk-search-sec">Profiles</h2>
        <?php foreach ($profiles as $pr): ?>
          <a class="tk-search-profile" href="/profiles/<?= (int)$pr['id'] ?>">
            <span class="tk-search-av"><?= $personSvg ?><?php if (($pr['avatar'] ?? '') !== ''): ?><img src="<?= e((string)$pr['avatar']) ?>" alt="" loading="lazy"><?php endif; ?></span>
            <span class="tk-search-text"><span class="tk-search-name"><?= e((string)$pr['display_name'] !== '' ? $pr['display_name'] : '@' . $pr['username']) ?></span><span class="tk-search-sub">@<?= e((string)$pr['username']) ?> · <?= e((string)$pr['followers']) ?> followers</span></span>
          </a>
        <?php endforeach; ?>
      <?php endif; ?>
      <?php if ($videos !== []): ?>
        <h2 class="tk-search-sec">Videos</h2>
        <?php foreach ($videos as $vr): ?>
          <a class="tk-search-video" href="/profiles/<?= (int)$vr['profile_id'] ?>?video=<?= (int)$vr['index'] ?>">
            <span class="tk-search-thumb"><span class="tk-search-thumb-empty"></span><?php if (($vr['cover'] ?? '') !== ''): ?><img src="<?= e((string)$vr['cover']) ?>" alt="" loading="lazy"><?php endif; ?></span>
            <span class="tk-search-text"><span class="tk-search-title"><?= e((string)$vr['title']) ?></span><span class="tk-search-sub"><?= e((string)$vr['profile_name']) ?> · <?= e((string)$vr['views']) ?> views</span></span>
          </a>
        <?php endforeach; ?>
      <?php endif; ?>
    <?php endif; ?>
  </div>
  <?php $navActive = ''; $navDark = true; $profileId = $profileId ?? null; include APP_ROOT . '/views/feed/_nav.php'; ?>
</div>
<script>
(function () {
  var back = document.getElementById('tk-search-back');
  if (!back) return;
  back.addEventListener('click', function () {
    if (window.history.length > 1) window.history.back();
    else if (!(window.__fxGo && window.__fxGo('/home?tab=foryou')) && window.__fxSoftRefresh) window.__fxSoftRefresh(); // fix325: full navigation/loading line kabhi nahi
  });
  // A stored avatar/cover URL can 404 (e.g. an expired CDN URL or a
  // fixture-only test path) — a failed image is removed so the grey
  // silhouette / dark tile behind it shows instead of a broken-image
  // icon. Same pattern as the profile grid + player rail avatar.
  function watch(img) {
    if (img.complete && img.naturalWidth === 0) { img.remove(); return; }
    img.addEventListener('error', function () { img.remove(); });
  }
  document.querySelectorAll('.tk-search-av img, .tk-search-thumb img').forEach(watch);
})();
</script>
