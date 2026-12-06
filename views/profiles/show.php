<?php
// Profile Step 1 — whole-profile page (spec §1, frames f_0001–f_0004 +
// f_0456–f_0467) + the user's 05:04 screenshot correction
// (2026-12-06 ~15:06 PKT). Layout is measured from the recording
// frames + the 05:04 screenshot, not guessed: name 26px/800, badge
// 27x17px #FE2C55, avatar ~84px, counts 16px/700 + 12px labels, bio
// 12px (both references agree ~11.5px, was 14px), Studio pill 30px,
// plus badge 23px (both references agree ~23px, was 28px), tab icons
// 22px, grid tiles 3 cols, aspect 3:4, gap 0, bottom nav 56px fixed.
// GRID TILES (user correction 15:06 PKT): the overlay shows ONLY the
// play triangle + view count ("▷ 14.4K", bottom-left) — NO posting
// date, NO duration. The recording's tiles showed "▷ 14.4K · 18 Nov
// 0:59", but the user's 05:04 screenshot shows views-only, and the
// user is explicit: date + duration are OUT. The triangle is a HOLLOW
// outline (▷, rounded joins), not the filled ▶ — drawn as an inline
// SVG so it renders identically in every font. The date/duration data
// STAYS stored in the videos JSON (Step 3 Content tab needs the post
// date); only the tile overlay rendering changed.
// The "Whisper, whisper" tooltip above the avatar is a transient
// TikTok tip — deliberately NOT built. The red badge next to the name
// is DYNAMIC (9+ in the recording, 4 in a later screenshot) — it
// renders from the stored badge_count, never hardcoded.
// Edit Mode (?mode=edit, editors only): pencil (top-left) and the
// hamburger (top-right) both open it; in edit mode the hamburger
// becomes a Save button and the pencil becomes Cancel (✕). The grid
// itself is not editable in this step.
$p = $profile;
$edit = ($mode ?? 'view') === 'edit' && Auth::canEdit();
$errors = $editErrors ?? [];
$old = $editOld ?? null;
$tempFields = ProfileService::decodeTempFields($p);
$isTemp = ProfileService::isTemp($p);
$videos = $p['videos'] ?? [];
$badge = $p['badge_count'] ?? null;
$badge = ($badge === '' || $badge === null) ? null : (string)$badge;
$f = [
    'display_name' => (string)($old['display_name'] ?? $p['display_name'] ?? ''),
    'username' => (string)($old['username'] ?? $p['username'] ?? ''),
    'bio' => (string)($old['bio'] ?? $p['bio'] ?? ''),
    'following' => (string)($old['following'] ?? ($p['following'] ?? '')),
    'followers' => (string)($old['followers'] ?? ($p['followers'] ?? '')),
    'likes' => (string)($old['likes'] ?? ($p['likes'] ?? '')),
    'badge_count' => (string)($old['badge_count'] ?? ($badge ?? '')),
];
$avatarSrc = thumb_src($p['avatar_path'] ?? '');
if ($avatarSrc === '' && ($p['avatar_url'] ?? '') !== '') $avatarSrc = (string)$p['avatar_url'];
if (!function_exists('pf_cover_src')) {
    function pf_cover_src(array $v): string {
        $path = (string)($v['cover_path'] ?? '');
        if ($path !== '') {
            // Step 8-thumb: the grid serves the 240px variant (~10-25 KB)
            // instead of the full cover (up to 1.1 MB live) — on a slow
            // link the full covers starved and Chrome left broken tiles.
            // Falls back to the full cover when the variant is missing
            // (pre-backfill file), then to the remote URL.
            $small = ThumbnailStore::smallVariantSrc($path);
            if ($small !== '') return $small;
            $s = thumb_src($path);
            if ($s !== '') return $s;
            if (str_starts_with($path, 'assets/')) return '/' . $path;
        }
        return (string)($v['cover_url'] ?? '');
    }
}
$tempCls = function (string $field) use ($tempFields): string {
    return in_array($field, $tempFields, true) ? ' pf-temp' : '';
};
?>
<div class="pf-page<?= $edit ? ' pf-edit' : '' ?>">
  <?php if ($edit): ?><form method="post" action="/profiles/<?= (int)$p['id'] ?>/edit" enctype="multipart/form-data"><?php endif; ?>
  <?php if ($edit): ?><?= Csrf::field() ?><?php endif; ?>
  <div class="pf-top">
    <?php if ($edit): ?>
      <a class="pf-ic-btn" href="/profiles/<?= (int)$p['id'] ?>" aria-label="Cancel editing" title="Cancel"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><path d="M5 5l14 14M19 5L5 19"/></svg></a>
    <?php else: ?>
      <a class="pf-ic-btn" href="/profiles/<?= (int)$p['id'] ?>?mode=edit" aria-label="Edit profile" title="Edit profile"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M17 3.5l3.5 3.5L8 19.5l-4.5 1 1-4.5L17 3.5z"/><path d="M14.5 6l3.5 3.5"/></svg></a>
    <?php endif; ?>
    <span class="pf-sticky-name"><?= e($f['display_name'] !== '' ? $f['display_name'] : '@' . $f['username']) ?><?php if ($badge !== null): ?> <span class="pf-badge"><?= e($badge) ?></span><?php endif; ?></span>
    <span class="pf-top-right">
      <span class="pf-ic-btn" aria-hidden="true" title="Calendar"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><rect x="3.5" y="4.5" width="17" height="16" rx="2"/><path d="M12 8.2l.85 1.72 1.9.28-1.38 1.34.33 1.9L12 12.6l-1.7.84.33-1.9-1.38-1.34 1.9-.28L12 8.2z"/></svg></span>
      <span class="pf-ic-btn" aria-hidden="true" title="Add friends"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><circle cx="10" cy="8" r="3.4"/><path d="M3.5 19.5c.6-3.2 3.2-5 6.5-5s5.9 1.8 6.5 5"/><path d="M18.5 8.5v5M16 11h5"/></svg></span>
      <?php if ($edit): ?>
        <button class="pf-save-btn" type="submit">Save</button>
      <?php else: ?>
        <a class="pf-ic-btn" href="/profiles/<?= (int)$p['id'] ?>?mode=edit" aria-label="Edit profile" title="Edit profile"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><path d="M4 7h16M4 12h16M4 17h16"/></svg></a>
      <?php endif; ?>
    </span>
  </div>

  <?php if ($errors): ?>
    <div class="flash err" style="margin:8px 16px 0"><b>Could not save — please fix these:</b><br><?= implode('<br>', array_map(fn($x) => e($x), $errors)) ?></div>
  <?php endif; ?>

  <section class="pf-hero">
    <div class="pf-hero-top">
      <div class="pf-identity">
        <?php if ($edit): ?>
          <div class="pf-name-edit-row">
            <input class="pf-in pf-name-in<?= $tempCls('display_name') ?>" type="text" name="display_name" value="<?= e($f['display_name']) ?>" placeholder="Display name" aria-label="Display name">
            <span class="pf-badge-in"><input class="pf-in pf-badge-input<?= $tempCls('badge_count') ?>" type="text" name="badge_count" value="<?= e($f['badge_count']) ?>" placeholder="9+" aria-label="Badge count (number or 9+)"></span>
          </div>
          <div class="pf-user-in"><span>@</span><input class="pf-in<?= $tempCls('username') ?>" type="text" name="username" value="<?= e($f['username']) ?>" placeholder="username" aria-label="Username"></div>
        <?php else: ?>
          <h1 class="pf-name"><?= e($f['display_name'] !== '' ? $f['display_name'] : '@' . $f['username']) ?><?php if ($badge !== null): ?> <span class="pf-badge"><?= e($badge) ?></span><?php endif; ?></h1>
          <p class="pf-user">@<?= e($f['username']) ?></p>
        <?php endif; ?>
        <div class="pf-counts">
          <div class="pf-count"><span class="pf-count-num"><?php if ($edit): ?><input class="pf-in<?= $tempCls('following') ?>" type="number" min="0" name="following" value="<?= e($f['following']) ?>" aria-label="Following"><?php else: ?><?= e(ProfileService::fmtCount($p['following'] ?? null)) ?><?php endif; ?></span><span class="pf-count-label">Following</span></div>
          <div class="pf-count"><span class="pf-count-num"><?php if ($edit): ?><input class="pf-in<?= $tempCls('followers') ?>" type="number" min="0" name="followers" value="<?= e($f['followers']) ?>" aria-label="Followers"><?php else: ?><?= e(ProfileService::fmtCount($p['followers'] ?? null)) ?><?php endif; ?></span><span class="pf-count-label">Followers</span></div>
          <div class="pf-count"><span class="pf-count-num"><?php if ($edit): ?><input class="pf-in<?= $tempCls('likes') ?>" type="number" min="0" name="likes" value="<?= e($f['likes']) ?>" aria-label="Likes"><?php else: ?><?= e(ProfileService::fmtCount($p['likes'] ?? null)) ?><?php endif; ?></span><span class="pf-count-label">Likes</span></div>
        </div>
      </div>
      <div class="pf-avatar-wrap">
        <?php if ($avatarSrc !== ''): ?>
          <img class="pf-avatar" src="<?= e($avatarSrc) ?>" alt="<?= e($f['display_name'] !== '' ? $f['display_name'] : '@' . $f['username']) ?>">
        <?php else: ?>
          <span class="pf-avatar pf-avatar-fallback"><?= e(mb_strtoupper(mb_substr($f['display_name'] !== '' ? $f['display_name'] : $f['username'], 0, 1))) ?></span>
        <?php endif; ?>
        <span class="pf-plus" aria-hidden="true">+</span>
      </div>
    </div>
    <?php if ($edit): ?>
      <input class="pf-in pf-bio-in<?= $tempCls('bio') ?>" type="text" name="bio" value="<?= e($f['bio']) ?>" placeholder="Bio" aria-label="Bio">
      <label class="pf-avatar-upload">Change avatar <input type="file" name="avatar" accept="image/jpeg,image/png,image/webp,image/gif" hidden></label>
    <?php else: ?>
      <?php if (($p['bio'] ?? '') !== ''): ?><p class="pf-bio"><?= e($p['bio']) ?></p><?php endif; ?>
    <?php endif; ?>
    <div class="pf-actions">
      <a class="pf-studio" href="/profiles/<?= (int)$p['id'] ?>/studio"><svg viewBox="0 0 24 24" fill="#fe2c55" aria-hidden="true"><path d="M12 12a3.5 3.5 0 1 0-3.5-3.5A3.5 3.5 0 0 0 12 12zm0 1.6c-2.9 0-6.5 1.5-6.5 3.2v1.2h13v-1.2c0-1.7-3.6-3.2-6.5-3.2z"/><path d="M19 1.43 L20.04 4.16 L22.9 4.29 L20.56 6.11 L21.47 8.97 L19 7.28 L16.53 8.97 L17.44 6.11 L15.1 4.29 L17.96 4.16 Z"/></svg> TikTok Studio</a>
      <?php if ($isTemp): ?><span class="pf-temp-pill" title="Temporary — some values are placeholders. Correct them in Edit Mode from your real TikTok profile.">Temporary</span><?php endif; ?>
    </div>
  </section>
  <?php if ($edit): ?></form><?php endif; ?>

  <nav class="pf-tabs" aria-label="Profile tabs">
    <span class="pf-tab on" aria-current="true" title="Videos"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><rect x="3.5" y="3.5" width="7" height="7" rx="1"/><rect x="13.5" y="3.5" width="7" height="7" rx="1"/><rect x="3.5" y="13.5" width="7" height="7" rx="1"/><rect x="13.5" y="13.5" width="7" height="7" rx="1"/><path d="M18.5 19.8l1.8 1.8 1.8-1.8" stroke-width="1.6"/></svg></span>
    <span class="pf-tab" title="Private videos"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><rect x="5" y="10.5" width="14" height="9.5" rx="2"/><path d="M8 10.5V8a4 4 0 0 1 8 0v2.5"/></svg></span>
    <span class="pf-tab" title="Reposts"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M17 2.5l3.5 3.5L17 9.5"/><path d="M3.5 11.5v-1a4 4 0 0 1 4-4h12"/><path d="M7 21.5L3.5 18 7 14.5"/><path d="M20.5 12.5v1a4 4 0 0 1-4 4H4.5"/></svg></span>
    <span class="pf-tab" title="Saved"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M6.5 3.5h11V21L12 16.5 6.5 21V3.5z"/></svg></span>
    <span class="pf-tab" title="Liked"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M12 20.5C7 16.5 3.5 13.6 3.5 9.9 3.5 7 5.7 5 8.2 5c1.6 0 3 .8 3.8 2 .8-1.2 2.2-2 3.8-2 2.5 0 4.7 2 4.7 4.9 0 3.7-3.5 6.6-8.5 10.6z"/></svg></span>
  </nav>

  <div class="pf-grid">
    <?php foreach ($videos as $v): ?>
      <?php $cover = pf_cover_src(is_array($v) ? $v : []); ?>
      <div class="pf-tile">
        <?php if ($cover !== ''): ?><img src="<?= e($cover) ?>" alt="" loading="lazy"><?php else: ?><span class="pf-tile-empty"></span><?php endif; ?>
        <?php if (!empty($v['pinned'])): ?><span class="pf-pinned">Pinned</span><?php endif; ?>
        <span class="pf-tile-meta"><span class="pf-tile-views"><svg class="pf-tile-play" viewBox="0 0 16 16" fill="none" aria-hidden="true"><path d="M2 1.5 L14.5 8 L2 14.5 Z" stroke="#fff" stroke-width="1.7" stroke-linejoin="round"/></svg> <?= e(ProfileService::fmtCount($v['views'] ?? null)) ?></span></span>
      </div>
    <?php endforeach; ?>
  </div>

  <nav class="pf-bottomnav" aria-label="TikTok navigation">
    <span class="pf-nav-item"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M4 11.5L12 4l8 7.5"/><path d="M6 10.5V20h12v-9.5"/></svg><span>Home</span></span>
    <span class="pf-nav-item"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><circle cx="9" cy="8.5" r="3"/><path d="M3.5 19.5c.5-3 2.8-4.8 5.5-4.8s5 1.8 5.5 4.8"/><circle cx="17" cy="9.5" r="2.4"/><path d="M15.5 14.6c2.3.2 4.2 1.7 4.7 4.1"/></svg><span>Friends</span></span>
    <span class="pf-nav-item pf-nav-create" aria-hidden="true"><span class="pf-create"><span class="pf-create-edge pf-create-cyan"></span><span class="pf-create-edge pf-create-pink"></span><span class="pf-create-main">+</span></span></span>
    <span class="pf-nav-item"><span class="pf-nav-ic-wrap"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M4 5.5h16a1.5 1.5 0 0 1 1.5 1.5v9a1.5 1.5 0 0 1-1.5 1.5H9l-4.5 3.5v-3.5H4A1.5 1.5 0 0 1 2.5 16V7A1.5 1.5 0 0 1 4 5.5z"/></svg><span class="pf-nav-badge">99+</span></span><span>Inbox</span></span>
    <span class="pf-nav-item on"><svg viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><circle cx="12" cy="8" r="3.6"/><path d="M5 20c.7-3.6 3.6-5.5 7-5.5s6.3 1.9 7 5.5v.5H5v-.5z"/></svg><span>Profile</span></span>
  </nav>
</div>
<script>
/* Profile Step 1 — sticky header only (profile page, no shared JS).
   The centred name appears once the hero name has scrolled away. */
(function () {
  var page = document.querySelector('.pf-page');
  if (!page) return;
  function onScroll() { page.classList.toggle('pf-scrolled', window.scrollY > 120); }
  window.addEventListener('scroll', onScroll, { passive: true });
  onScroll();
})();
/* Profile Step 8-thumb — grid thumbnails on slow links: the user's
   phone runs ~16-20 KB/s and Chrome sometimes gives up on a tile,
   leaving a broken-image icon. Retry the same src once after a short
   delay (cache-buster forces a fresh request — the /storage/ route
   strips the query string, so the file still resolves); if it still
   fails, hide the <img> so the tile shows its dark background + the
   play triangle + view count instead of a broken icon. Error events
   do not bubble, so the listener runs in the capture phase; it only
   ever fires for images inside .pf-grid. */
(function () {
  var grid = document.querySelector('.pf-grid');
  if (!grid) return;
  grid.addEventListener('error', function (ev) {
    var img = ev.target;
    if (!img || img.tagName !== 'IMG') return;
    if (!img.dataset.pfThumbRetry) {
      img.dataset.pfThumbRetry = '1';
      var src = img.getAttribute('src') || '';
      setTimeout(function () {
        img.setAttribute('src', src + (src.indexOf('?') === -1 ? '?r=1' : '&r=1'));
      }, 800);
      return;
    }
    img.style.display = 'none';
  }, true);
})();
</script>
