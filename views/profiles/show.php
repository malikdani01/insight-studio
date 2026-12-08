<?php
// Profile Step 1 — whole-profile page (spec §1, frames f_0001–f_0004 +
// f_0456–f_0467) + the user's 05:04 screenshot correction
// (2026-12-06 ~15:06 PKT). Layout is measured from the user's own
// screenshots, not guessed. fix39 (2026-12-08, FIX30) + fix41
// (2026-12-08, correct scale): re-measured from the 899x2048 pair
// (ours 95930 + real 95931, scale 2.288 shot px = 1 CSS px — the
// phone is 393 CSS px wide, 899/393 = 2.288; fix39's 2.50 was WRONG):
// name 31.5px/800 + letter-spacing -1px, badge pill 28x19px #FE2C55
// (value DYNAMIC from badge_count — 4 here, 9+ live, never hardcoded),
// avatar 97px, counts 17.5px/700 + 12px labels, bio 13px, Studio
// button = the composite's button crop (pf-studio-btn2.png, 610x154,
// capsule extracted from the user's supplied composite 95938, width
// 118px, height auto ~30px — matches real 118.4x29.3 within ~0.7px;
// the standalone 210x58 crop (pf-studio-btn.jpg) was 17px too narrow
// and is kept only as a backup, never stretched), plus badge 30px disc
// tab icons 28px, grid tiles 3 cols, aspect 3:4, gap 1px, bottom nav
// 49px fixed. Top-bar icons are the user's supplied original PNGs
// (pf-edit/pf-calendar/pf-add-friends/pf-menu), never redrawn; their
// sizes/gaps are measured from the real screenshot (ink 19-21px,
// gaps 19px). The "What's good?" tooltip above the avatar is a
// transient TikTok tip — deliberately NOT built.
// GRID TILES (fix39, 2026-12-08): the overlay shows "▷ 14.4K"
// bottom-left ONLY — no duration pill, no date on tiles. The user
// RULED duration/date OUT explicitly (12:43 PKT, binding): the
// FIX30 brief's duration/date section is overruled. Duration and
// posted_at ARE stored per video and travel in the tile meta for
// the player's who-line — they are simply never rendered on tiles.
// The triangle is a HOLLOW outline (▷,
// rounded joins), not the filled ▶ — drawn as an inline SVG so it
// renders identically in every font. A tile with no views shows "—",
// never an invented count.
// TAP-TO-PLAY (p9corr, tap-to-play spec §2): tap a tile → the TWO-ZONE
// player: video 9:16 on top + BLACK caption panel below ("Vault Clips
// · 11-18 · 🇺🇸 US", 2-line caption + "…more", music row + spinning
// disc, thin display-only progress bar with a dot knob, bottom row
// "▶ views ↗ shares" + "More insights" pill). Back arrow + "Find
// related content" search pill overlay the video top; right rail =
// avatar / heart / comment / bookmark / "⋯" (NO share button). The
// <video> plays the stored CDN URL directly; when every candidate has
// expired, "Tap to load video" downloads that ONE video on demand.
// Swipe up/down = next/previous video in grid order, autoplaying.
// "More insights" opens the video's Video analysis board — Step 10:
// EVERY real video resolves (see ProfileService::resolveVideoBoard);
// the first tap lazily creates that video's board from the fetched
// data, so the pill shows for every real video. Temporary
// placeholder videos get no URL and the pill stays hidden for them.
// Pause-on-tap is standard (NOT evidenced in the
// recording). The Boost banner is an owner promo — NOT built.
// The "Whisper, whisper" tooltip above the avatar is a transient
// TikTok tip — deliberately NOT built. The red badge next to the name
// is DYNAMIC (9+ in the recording, 4 in a later screenshot) — it
// renders from the stored badge_count, never hardcoded. A blue check
// renders next to the name only when the account is verified
// (TikWM/Novi fetch); vaultclips9 is unverified, so none shows.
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
  <?php $pruneReport = $pruneReport ?? null; ?>
  <?php if (is_array($pruneReport) && ($pruneReport['deleted'] !== [] || $pruneReport['kept'] !== [])): ?>
    <?php // fix55: one-time superseded-duplicate report after Generate.
          // position:fixed overlay — it never shifts the measured
          // profile layout; dismissible, shown once (the route clears
          // it from the session). Inline styles only: no shell change. ?>
    <?php $f55Kept = [];
          foreach (($pruneReport['kept'] ?? []) as $f55Kid => $f55Why) $f55Kept[] = 'kept profile ' . (int)$f55Kid . ' (' . $f55Why . ')'; ?>
    <div class="f55-toast" style="position:fixed;top:0;left:0;right:0;z-index:200;background:#111;color:#fff;font:13px/1.45 Inter,system-ui,sans-serif;padding:10px 36px 10px 14px;box-shadow:0 2px 12px rgba(0,0,0,.45)">
      <span><?= e('Removed ' . count($pruneReport['deleted']) . ' older @' . ($pruneReport['username'] ?? '') . ' profile(s) (' . (int)$pruneReport['files_deleted'] . ' files, ' . ($pruneReport['bytes_freed_human'] ?? '0 B') . ' freed)' . ($f55Kept !== [] ? '; ' . implode('; ', $f55Kept) : '') . (($pruneReport['carried'] ?? []) !== [] ? ' — your corrected values were carried forward.' : '')) ?></span>
      <button type="button" aria-label="Dismiss" onclick="this.parentElement.remove()" style="position:absolute;top:6px;right:10px;background:none;border:0;color:#fff;font-size:18px;line-height:1;cursor:pointer">×</button>
    </div>
  <?php endif; ?>
  <?php if ($edit): ?><form method="post" action="/profiles/<?= (int)$p['id'] ?>/edit" enctype="multipart/form-data"><?php endif; ?>
  <?php if ($edit): ?><?= Csrf::field() ?><?php endif; ?>
  <div class="pf-top">
    <?php if ($edit): ?>
      <a class="pf-ic-btn" href="/profiles/<?= (int)$p['id'] ?>" aria-label="Cancel editing" title="Cancel"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><path d="M5 5l14 14M19 5L5 19"/></svg></a>
    <?php else: ?>
      <a class="pf-ic-btn" href="/profiles/<?= (int)$p['id'] ?>?mode=edit" aria-label="Edit profile" title="Edit profile"><img class="pf-ic-edit" src="/assets/img/pf-edit.png" alt="" aria-hidden="true"></a>
    <?php endif; ?>
    <span class="pf-sticky-name"><?= e($f['display_name'] !== '' ? $f['display_name'] : '@' . $f['username']) ?><?php if ($badge !== null): ?> <span class="pf-badge"><?= e($badge) ?></span><?php endif; ?></span>
    <span class="pf-top-right">
      <span class="pf-ic-btn" aria-hidden="true" title="Calendar"><img class="pf-ic-cal" src="/assets/img/pf-calendar.png" alt="" aria-hidden="true"></span>
      <span class="pf-ic-btn" aria-hidden="true" title="Add friends"><img class="pf-ic-add" src="/assets/img/pf-add-friends.png" alt="" aria-hidden="true"></span>
      <?php if ($edit): ?>
        <button class="pf-save-btn" type="submit">Save</button>
      <?php else: ?>
        <a class="pf-ic-btn" href="/profiles/<?= (int)$p['id'] ?>?mode=edit" aria-label="Edit profile" title="Edit profile"><img class="pf-ic-menu" src="/assets/img/pf-menu.png" alt="" aria-hidden="true"></a>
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
          <h1 class="pf-name"><?= e($f['display_name'] !== '' ? $f['display_name'] : '@' . $f['username']) ?><?php if (!empty($p['verified'])): ?> <svg class="pf-verified" viewBox="0 0 24 24" aria-label="Verified account" role="img"><path d="M12 1.8l2.4 2.1 3.1-.5 1 3 3 1-1.5 2.8 1.5 2.8-3 1-1 3-3.1-.5L12 18.6l-2.4-2.1-3.1.5-1-3-3-1L4 10.2 2.5 7.4l3-1 1-3 3.1.5L12 1.8z" fill="#20d5ec"/><path d="M10.9 14.6l-2.5-2.5 1.1-1.1 1.4 1.4 3.9-3.9 1.1 1.1-5 5z" fill="#fff"/></svg><?php endif; ?><?php if ($badge !== null): ?> <span class="pf-badge"><?= e($badge) ?></span><?php endif; ?></h1>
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
      <a class="pf-studio" href="/profiles/<?= (int)$p['id'] ?>/studio" aria-label="TikTok Studio"><img src="/assets/img/pf-studio-btn2.png" alt="TikTok Studio"></a>
      <?php if ($isTemp): ?><span class="pf-temp-pill" title="Temporary — some values are placeholders. Correct them in Edit Mode from your real TikTok profile.">Temporary</span><?php endif; ?>
    </div>
  </section>
  <?php if ($edit): ?></form><?php endif; ?>

  <?php /* fix40 (2026-12-08): tab icons are the EXACT artwork extracted from the user's real
              TikTok strip (~/workspace/user/files/95956_5_n579.png, 1300x136), rendered as CSS
              masks (background-color:currentColor) so active/inactive/dark all work from one asset
              per icon. Real measurements, scale 2.288 (phone 393 CSS px — fix39's 2.50 was wrong:
              the ours-strip forensics prove 393, see fix40-summary.md): grid 18.8x18.8,
              lock 16.6x19.7, repost 21.9x17.9, bookmark 16.6x19.2, heart 21.4x19.2,
              dropdown 6.6x4.4; row 34px; underline 40x2; tab boxes 11.2% space-evenly (icon
              centres 50.8/123.7/196.5/269.4/342.2 at 393, within 1.7px of real
              49.4/123.5/195.6/268.1/340.5); icons sit 3.3px above row centre. */ ?>
  <nav class="pf-tabs" aria-label="Profile tabs">
    <span class="pf-tab on" aria-current="true" title="Videos"><span class="pf-tab-ic pf-tab-ic-grid" aria-hidden="true"></span><span class="pf-tab-drop" aria-hidden="true"></span></span>
    <span class="pf-tab" title="Private videos"><span class="pf-tab-ic pf-tab-ic-lock" aria-hidden="true"></span></span>
    <span class="pf-tab" title="Reposts"><span class="pf-tab-ic pf-tab-ic-repost" aria-hidden="true"></span></span>
    <span class="pf-tab" title="Saved"><span class="pf-tab-ic pf-tab-ic-bookmark" aria-hidden="true"></span></span>
    <span class="pf-tab" title="Liked"><span class="pf-tab-ic pf-tab-ic-heart" aria-hidden="true"></span></span>
  </nav>

  <div class="pf-grid">
    <?php foreach ($videos as $ti => $v): ?>
      <?php $cover = pf_cover_src(is_array($v) ? $v : []); ?>
      <?php $playUrls = is_array($v) && !empty($v['play_urls']) && is_array($v['play_urls']) ? array_values(array_filter(array_map('strval', $v['play_urls']))) : []; ?>
      <?php /* p9corr tap-to-play: one JSON blob per tile — everything the
         two-zone player needs (caption panel + right rail + "More
         insights"). Values are the stored fetched fields; anything a
         source did not return is ''/null and the player hides that row
         (never an invented value). 'board' is the "More insights"
         resolver URL (Step 10: /profiles/{id}/videos/{i}/insights —
         the first tap lazily creates that video's board) for every
         real video, else ''. */ ?>
      <?php $pfMeta = [
          'title' => (string)($v['title'] ?? ''),
          'date' => ProfileService::fmtPlayerDate(is_array($v) ? ($v['posted_at'] ?? null) : null),
          'region' => (string)($v['region'] ?? ''),
          'views' => ProfileService::fmtCount($v['views'] ?? null),
          'shares' => ProfileService::fmtCount($v['shares'] ?? null),
          'likes' => ProfileService::fmtCount($v['likes'] ?? null),
          'likesRaw' => (int)($v['likes'] ?? 0),
          'liked' => !empty($v['liked']),
          'repostPill' => !empty($v['repostPill']),
          'comments' => ProfileService::fmtCount($v['comments'] ?? null),
          'commentsRaw' => (int)($v['comments'] ?? 0),
          'saves' => ProfileService::fmtCount($v['saves'] ?? null),
          'savesRaw' => (int)($v['saves'] ?? 0),
          'saved' => !empty($v['saved']),
          'music' => (string)($v['music'] ?? ''),
          'musicCover' => (string)($v['music_cover'] ?? ''),
          'board' => (string)(($boardUrls ?? [])[(int)$ti] ?? ''),
      ]; ?>
      <div class="pf-tile" style="--pf-row:<?= (int)($ti / 3) ?>" data-pf-index="<?= (int)$ti ?>" data-pf-meta="<?= e(json_encode($pfMeta)) ?>"<?php if ($playUrls !== []): ?> data-pf-play="<?= e(json_encode($playUrls)) ?>"<?php endif; ?><?php if (!empty($v['local_path'])): ?> data-pf-local="<?= e((string)$v['local_path']) ?>"<?php endif; ?>>
        <?php if ($cover !== ''): ?><img src="<?= e($cover) ?>" alt="" loading="lazy"><?php else: ?><span class="pf-tile-empty"></span><?php endif; ?>
        <?php if (!empty($v['pinned'])): ?><span class="pf-pinned">Pinned</span><?php endif; ?>
        <span class="pf-tile-meta"><span class="pf-tile-views"><svg class="pf-tile-play" viewBox="0 0 16 16" fill="none" aria-hidden="true"><path d="M2 1.5 L14.5 8 L2 14.5 Z" stroke="#fff" stroke-width="1.7" stroke-linejoin="round"/></svg> <?= e(ProfileService::fmtCount($v['views'] ?? null)) ?></span></span>
      </div>
    <?php endforeach; ?>
  </div>
  <div class="pf-empty" hidden></div>

  <?php /* Step 9 — the profile page's bottom nav is now the shared
     partial, so Home/Friends/Inbox link to the working sections and
     the + button swaps to the black-square variant on this light
     page (spec §0/§5). The badge is the real unread total, never
     hardcoded. */
  $navActive = 'profile'; $navDark = false; $profileId = (int)($p['id'] ?? 0);
  include APP_ROOT . '/views/feed/_nav.php'; ?>
  <?php /* p9corr tap-to-play — TWO-ZONE player, built from the
     tap-to-play recording spec (~/workspace/profile-analytics/analysis/
     tap-to-play-spec.md §2.2, measured device px ÷ 2.62):
     video area 9:16 on top (letterboxed for landscape) + BLACK caption
     panel below — NOT a fullscreen overlay and NOT the board's analytics
     scrubber. Back arrow + "Find related content" search pill overlay
     the video top; right rail = avatar / heart / comment / bookmark /
     "⋯" (NO share button — the recording's rail has none); caption
     panel = "Name · 11-18 · 🇺🇸 US", 2-line caption + "…more", music row
     + spinning disc, thin progress bar with a dot knob (display-only —
     the recording never shows it dragged), bottom row "▶ views ↗
     shares" + "More insights" pill (Step 10: shown for every real
     video — the resolver creates the board on first tap). The bottom
     nav is covered while the player is open (the overlay sits above
     it). Open is instant: the overlay appears with
     a black video area (the recording's one dark frame) and the video
     plays as soon as it can; a spinner shows ONLY while the video
     actually buffers ('waiting'). Swipe up/down = next/previous video
     in grid order; back arrow returns to the grid at the same scroll
     position. Pause-on-tap is the standard behaviour (NOT evidenced in
     the recording — the user never tapped to pause there). The Boost
     banner is an owner promo — deliberately NOT built. The rail avatar
     starts as a grey placeholder and swaps in the photo when it loads
     (the recording's avatar loads ~2–3 s late). */ ?>
  <div class="pf-player" id="pf-player" hidden data-pf-avatar="<?= e($avatarSrc) ?>">
    <div class="pf-player-card" id="pf-player-card">
      <div class="pf-player-video" id="pf-player-video-wrap">
        <video id="pf-player-video" playsinline muted preload="metadata"></video>
        <button type="button" class="pf-player-back" id="pf-player-back" aria-label="Back to profile"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round"><path d="M15 5l-7 7 7 7"/></svg></button>
        <a href="/search" class="pf-player-search" id="pf-player-search" aria-label="Find related content"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><circle cx="10.5" cy="10.5" r="6.7"/><path d="M15.5 15.5L19.2 19.2"/></svg><span class="pf-player-search-text">Find related content</span><span class="pf-player-search-div"></span><span class="pf-player-search-go">Search</span></a>
        <div class="pf-player-rail">
          <span class="pf-player-rail-avatar" id="pf-player-rail-avatar"><svg viewBox="0 0 24 24" fill="#fff" aria-hidden="true"><circle cx="12" cy="8" r="3.6"/><path d="M5 20c.7-3.6 3.6-5.5 7-5.5s6.3 1.9 7 5.5v.5H5v-.5z"/></svg><img id="pf-player-rail-avatar-img" alt="" hidden></span>
          <button type="button" class="pf-player-rail-item pf-player-heart" id="pf-player-heart" aria-label="Like video"><span class="pf-player-rail-ico tk-ico-heart" aria-hidden="true"></span><span id="pf-player-rail-likes"></span></button>
          <span class="pf-player-rail-item"><span class="pf-player-rail-ico tk-ico-comment" aria-hidden="true"></span><span id="pf-player-rail-comments"></span></span>
          <button type="button" class="pf-player-rail-item pf-player-bookmark" id="pf-player-bookmark" aria-label="Save video"><span class="pf-player-rail-ico tk-ico-bookmark" aria-hidden="true"></span><span id="pf-player-rail-saves"></span></button>
        </div>
        <button type="button" class="pf-player-play" id="pf-player-play" aria-label="Play video" hidden><svg viewBox="0 0 32 38" aria-hidden="true"><path d="M3 2 L29 19 L3 36 Z"/></svg></button>
        <button type="button" class="pf-player-sound" id="pf-player-sound" aria-label="Unmute video" title="Sound off — tap to unmute"><svg class="pf-sound-off" viewBox="0 0 24 24" fill="none" aria-hidden="true"><path d="M3 9.5v5h3.5L12 19.5v-15L6.5 9.5H3z" fill="#fff" stroke="none"/><path d="M16 9.5l5 5M21 9.5l-5 5" stroke="#fff" stroke-width="1.8" stroke-linecap="round"/></svg><svg class="pf-sound-on" viewBox="0 0 24 24" fill="none" aria-hidden="true"><path d="M3 9.5v5h3.5L12 19.5v-15L6.5 9.5H3z" fill="#fff" stroke="none"/><path d="M15.5 9a4.5 4.5 0 0 1 0 6M18 6.5a8 8 0 0 1 0 11" stroke="#fff" stroke-width="1.8" stroke-linecap="round"/></svg></button>
        <span class="pf-player-spinner" id="pf-player-spinner" hidden></span>
        <span class="pf-player-big-heart" id="pf-player-big-heart" hidden><svg class="pf-player-big-heart-back" viewBox="0 0 24 24" aria-hidden="true"><path d="M12 20.5C6.5 16.8 3 13.8 3 9.9 3 7 5.2 5 7.8 5c1.7 0 3.2.9 4.2 2.3C13 5.9 14.5 5 16.2 5 18.8 5 21 7 21 9.9c0 3.9-3.5 6.9-9 10.6z"/></svg><svg class="pf-player-big-heart-front" viewBox="0 0 24 24" aria-hidden="true"><path d="M12 20.5C6.5 16.8 3 13.8 3 9.9 3 7 5.2 5 7.8 5c1.7 0 3.2.9 4.2 2.3C13 5.9 14.5 5 16.2 5 18.8 5 21 7 21 9.9c0 3.9-3.5 6.9-9 10.6z"/></svg></span>
        <div class="pf-player-toast" id="pf-player-toast" hidden><span>✓ Saved</span><button type="button" id="pf-player-toast-view">View ›</button></div>
        <div class="pf-player-reactions" id="pf-player-reactions" hidden><span>👀</span><span>🥰</span><span>❤️</span><span>😁</span><span>😂</span><span>😳</span><span>😉</span></div>
      </div>
      <div class="pf-player-panel">
        <button type="button" class="pf-player-repost" id="pf-player-repost" hidden>🔁 Repost to followers</button>
        <button type="button" class="pf-player-panel-more" aria-label="More options"></button>
        <p class="pf-player-who"><b id="pf-player-name"></b><span class="pf-player-who-dim" id="pf-player-who-dim"></span></p>
        <p class="pf-player-caption" id="pf-player-caption"></p>
        <div class="pf-player-music" id="pf-player-music" hidden><span class="pf-player-music-note">♫</span><span class="pf-player-music-title" id="pf-player-music-title"></span><span class="pf-player-disc" id="pf-player-disc"></span></div>
        <div class="pf-player-progress" id="pf-player-progress"><div class="pf-player-progress-fill" id="pf-player-progress-fill"></div><span class="pf-player-progress-knob" id="pf-player-progress-knob"></span></div>
        <div class="pf-player-bottom">
          <span class="pf-player-stats"><span class="pf-player-stat">▶ <b id="pf-player-views"></b></span><span class="pf-player-stat">↗ <b id="pf-player-shares"></b></span></span>
          <a class="pf-player-insights" id="pf-player-insights" href="#" hidden><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><path d="M4 20V10M10 20V4M16 20v-7M22 20H2"/></svg> More insights</a>
        </div>
        <p class="pf-player-status" id="pf-player-status" hidden></p>
        <button type="button" class="pf-player-load" id="pf-player-load" hidden>Tap to load video</button>
        <input type="hidden" id="pf-player-csrf" value="<?= e(Csrf::token()) ?>">
      </div>
    </div>
  </div>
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
/* fix39 (FIX30) — profile grid tabs actually switch. The five tabs
   were visual-only spans with no handler: a tap never moved .on.
   A tap now moves .on + aria-current and filters the grid by the
   tab's criterion, using ONLY the stored per-video flags in each
   tile's data-pf-meta blob (liked / saved / repostPill). No private
   flag is stored, so Private is always empty — honest, never
   invented. Empty tabs show one neutral line, never fake tiles. The
   player keeps its full-grid list (video system untouched): swiping
   in the player still walks the whole grid. */
(function () {
  var tabs = Array.prototype.slice.call(document.querySelectorAll('.pf-tab'));
  var grid = document.querySelector('.pf-grid');
  var empty = document.querySelector('.pf-empty');
  if (!tabs.length || !grid) return;
  var labels = ['No videos here yet', 'No private videos', 'No reposts yet', 'No saved videos', 'No liked videos'];
  function metaOf(tile) { try { return JSON.parse(tile.getAttribute('data-pf-meta') || '{}'); } catch (e) { return {}; } }
  function showTab(i) {
    tabs.forEach(function (t, j) {
      var on = j === i;
      t.classList.toggle('on', on);
      if (on) t.setAttribute('aria-current', 'true'); else t.removeAttribute('aria-current');
    });
    var tiles = grid.querySelectorAll('.pf-tile');
    var shown = 0;
    Array.prototype.forEach.call(tiles, function (tile) {
      var m = metaOf(tile);
      var keep = i === 0 || (i === 2 && !!m.repostPill) || (i === 3 && !!m.saved) || (i === 4 && !!m.liked);
      tile.hidden = !keep;
      if (keep) shown++;
    });
    if (empty) { empty.textContent = labels[i] || labels[0]; empty.hidden = shown !== 0; }
  }
  tabs.forEach(function (t, i) { t.addEventListener('click', function () { showTab(i); }); });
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
/* p9corr tap-to-play — TWO-ZONE player (tap-to-play spec §2):
   video 9:16 on top + black caption panel below. Tap a tile → the
   overlay opens instantly (black video area = the recording's one dark
   frame) and the video autoplays. Swipe up/down (touch, or ArrowUp /
   ArrowDown on a keyboard) = next/previous video in grid order, each
   autoplaying. Back arrow / Escape returns to the grid at the same
   scroll position (the page never scrolled under the overlay).
   Play URLs are the stored CDN candidates (Apify + TikWM); they
   expire, so a failed candidate falls through to the next, and when
   every one fails the "Tap to load video" button downloads that ONE
   video on demand (never all 25 at fetch time). The progress bar is
   DISPLAY-ONLY (the recording never shows it dragged — the board's
   analytics scrubber is a different feature). It was seen in recording
   1 but is ABSENT throughout recording 2 — do not assume it is always
   visible; seek behaviour is entirely unproven. The spinner shows ONLY
   while the video actually buffers ('waiting'). Tap the video toggles
   pause + the white triangle (PROVEN in spec 2: triangle ~32×38 CSS px,
   SOLID white per spec 3 §12.5 — build the solid one; centred in the
   9:16 area, appears instantly on pause, vanishes within 0.125 s of
   resume; resume continues from the exact frozen frame). A single tap
   pauses only after a ~250 ms double-tap window, so a double-tap can
   like WITHOUT pausing (spec 3 §4). At the end the video LOOPS (spec 2
   §2): the video area goes black ~0.7 s, then restarts from frame 0 —
   chrome stays visible, no spinner, no replay button, no end card. The
   bookmark is a TOGGLE (spec 2 §3): saved = yellow filled (#efd31a,
   measured) + count+1, unsaved = white outline + count−1, instant; a
   SAVE shows a dark "✓ Saved" toast + blue "View ›" for ~1 s (spec 3
   §8), an unsave shows no toast. The heart is a TOGGLE too (spec 3 §4):
   single-tap heart likes/unlikes (red filled #fe2c55 / white outline,
   count ±1, NO big-heart animation); DOUBLE-TAP on the video likes +
   shows a big red heart animation (~1.5 s, light-pink behind + solid
   red front) + a black "🔁 Repost to followers" pill at the top of the
   caption panel that PERSISTS. LONG-PRESS the rail heart shows a white
   pill with 7 emojis (👀 🥰 ❤️ 😁 😂 😳 😉, spec 3 §5), auto-dismissed
   ~11.5 s; tapping an emoji only dismisses it (the reaction effect was
   never observed). The music row shows a STATIC round cover (spec 2 §11)
   and ONLY when the video has an attributed sound (spec 3 §2 — this
   video's panel has none). The "⋯" buttons open the SHARE sheet (spec 3
   §9 — NOT a menu); the sheet itself is a SEPARATE round, so they stay
   inert here and no ⋯ menu is built. The comment icon stays display-only
   (the comment sheet + likes list are the separate round). Floating
   reaction pills + avatar+heart like chips are LIVE-activity UI (spec 3
   §3) — not built: no live source, inventing them would be fabrication.
   Disabled in Edit Mode. The "Find related content" pill is inert: the
   recording never opens it, so its destination is unknown. */
(function () {
  var page = document.querySelector('.pf-page');
  var grid = document.querySelector('.pf-grid');
  var player = document.getElementById('pf-player');
  if (!grid || !player || (page && page.classList.contains('pf-edit'))) return;
  var profileId = <?= (int)$p['id'] ?>;
  var displayName = <?= json_encode($f['display_name'] !== '' ? $f['display_name'] : '@' . $f['username']) ?>;
  var video = document.getElementById('pf-player-video');
  var videoWrap = document.getElementById('pf-player-video-wrap');
  var playBtn = document.getElementById('pf-player-play');
  var spinner = document.getElementById('pf-player-spinner');
  var status = document.getElementById('pf-player-status');
  var loadBtn = document.getElementById('pf-player-load');
  var csrfInput = document.getElementById('pf-player-csrf');
  var backBtn = document.getElementById('pf-player-back');
  var nameEl = document.getElementById('pf-player-name');
  var whoDim = document.getElementById('pf-player-who-dim');
  var captionEl = document.getElementById('pf-player-caption');
  var musicRow = document.getElementById('pf-player-music');
  var musicTitle = document.getElementById('pf-player-music-title');
  var disc = document.getElementById('pf-player-disc');
  var progFill = document.getElementById('pf-player-progress-fill');
  var progKnob = document.getElementById('pf-player-progress-knob');
  var viewsEl = document.getElementById('pf-player-views');
  var sharesEl = document.getElementById('pf-player-shares');
  var likesEl = document.getElementById('pf-player-rail-likes');
  var commentsEl = document.getElementById('pf-player-rail-comments');
  var savesEl = document.getElementById('pf-player-rail-saves');
  var insightsEl = document.getElementById('pf-player-insights');
  var bookmarkBtn = document.getElementById('pf-player-bookmark');
  var heartBtn = document.getElementById('pf-player-heart');
  var bigHeart = document.getElementById('pf-player-big-heart');
  var repostPill = document.getElementById('pf-player-repost');
  var toast = document.getElementById('pf-player-toast');
  var toastView = document.getElementById('pf-player-toast-view');
  var reactions = document.getElementById('pf-player-reactions');
  var railAvatarImg = document.getElementById('pf-player-rail-avatar-img');
  var railAvatar = document.getElementById('pf-player-rail-avatar');
  var soundBtn = document.getElementById('pf-player-sound');
  // h10: muted autoplay by default (Chrome Android rejects unmuted
  // autoplay on real TikTok videos, which have audio). The sound
  // toggle flips the preference for this player session; the <video>
  // carries the muted attribute and we also set it in JS (the
  // attribute alone is not honoured by every browser after a src
  // change). Disc spin is driven by .pf-playing on #pf-player.
  var pfSoundOn = false;
  var urls = [], urlIdx = 0, videoIdx = -1, swiped = false;
  // fix54: neighbour preload — the player has ONE visible <video>,
  // so the next/previous tiles cannot hold their own elements. Two
  // off-DOM <video preload="auto"> elements buffer the neighbours'
  // local files instead: the file route sends Cache-Control:
  // immutable + Range support, so when open() later sets the main
  // element's src to the same URL, the bytes come from the browser
  // cache and the swipe plays instantly — forward AND back. No new
  // downloads are started here (the warm-up worker owns downloads);
  // a neighbour with no local file is simply not primed, and open()
  // still auto-downloads it as before.
  var pfPreloadNext = document.createElement('video');
  var pfPreloadPrev = document.createElement('video');
  pfPreloadNext.preload = 'auto'; pfPreloadNext.muted = true;
  pfPreloadPrev.preload = 'auto'; pfPreloadPrev.muted = true;
  function pfPrimeNeighbours(idx) {
    var tiles = grid.querySelectorAll('.pf-tile');
    var next = tiles[idx + 1], prev = tiles[idx - 1];
    var nl = next ? (next.getAttribute('data-pf-local') || '') : '';
    var pl = prev ? (prev.getAttribute('data-pf-local') || '') : '';
    if (nl !== '') { if (pfPreloadNext.getAttribute('src') !== nl) { pfPreloadNext.src = nl; pfPreloadNext.load(); } }
    else { pfPreloadNext.removeAttribute('src'); pfPreloadNext.load(); }
    if (pl !== '') { if (pfPreloadPrev.getAttribute('src') !== pl) { pfPreloadPrev.src = pl; pfPreloadPrev.load(); } }
    else { pfPreloadPrev.removeAttribute('src'); pfPreloadPrev.load(); }
  }
  var savesBase = 0, bookmarkSaved = false, loopTimer = null, looping = false;
  var likesBase = 0, videoLiked = false, repostShown = false;
  var lastTap = 0, tapTimer = null, longPressTimer = null, longPressed = false;
  var suppressHeartClick = false, reactionTimer = null, bigHeartTimer = null, toastTimer = null;
  // fmtCount mirrors ProfileService::fmtCount (1.4M / 14.4K / 9,916).
  function fmtCount(v) {
    v = Math.round(Number(v) || 0);
    if (v >= 1000000) { var m = v / 1000000; return (m % 1 === 0 ? String(m) : String(Math.round(m * 10) / 10)) + 'M'; }
    if (v >= 10000) { var k = v / 1000; return (k % 1 === 0 ? String(k) : String(Math.round(k * 10) / 10)) + 'K'; }
    return String(v).replace(/\B(?=(\d{3})+(?!\d))/g, ',');
  }
  function renderBookmark() {
    if (!bookmarkBtn) return;
    bookmarkBtn.classList.toggle('pf-player-bookmark-saved', bookmarkSaved);
    setText(savesEl, fmtCount(savesBase + (bookmarkSaved ? 1 : 0)));
  }
  function renderHeart() {
    if (!heartBtn) return;
    heartBtn.classList.toggle('pf-player-heart-liked', videoLiked);
    setText(likesEl, fmtCount(likesBase + (videoLiked ? 1 : 0)));
  }
  // Write a toggle back into the tile's own meta blob, so reopening the
  // video in the same session (swipe away + back) restores it — the
  // server persist (below) covers a page reload.
  function updateTileMeta(patch) {
    if (videoIdx < 0) return;
    var tiles = grid.querySelectorAll('.pf-tile');
    var tile = tiles[videoIdx];
    if (!tile) return;
    var m = metaOf(tile);
    for (var k in patch) { if (Object.prototype.hasOwnProperty.call(patch, k)) m[k] = patch[k]; }
    tile.setAttribute('data-pf-meta', JSON.stringify(m));
  }
  function persistToggle(path, body) {
    fetch('/profiles/' + profileId + path, {
      method: 'POST', headers: { 'Content-Type': 'application/x-www-form-urlencoded' }, body: body
    }).catch(function () {});
  }
  function showStatus(msg) { status.textContent = msg; status.hidden = false; }
  function hideStatus() { status.hidden = true; }
  // fix30 (2026-12-08): muted fallback — same as the feed's safePlay.
  // The player has the same async-download-then-play path
  // (tryPlayerDownload success -> safePlay), so the same live failure
  // applies: a tap before the download completes turns sound on, the
  // download-complete unmuted play() is rejected by the phone's
  // autoplay policy, and the video sits paused with data. A rejected
  // unmuted play falls back to MUTED play so the video still starts;
  // the sound toggle / next tap unmutes the playing video.
  function safePlay() {
    video.muted = !pfSoundOn;
    try {
      var pr = video.play();
      if (pr && pr.catch) pr.catch(function () {
        if (!video.muted) {
          video.muted = true;
          try { var pr2 = video.play(); if (pr2 && pr2.catch) pr2.catch(function () {}); } catch (e2) {}
        }
      });
    } catch (e) {}
  }
  // h10: sound toggle — tap flips the global sound preference for
  // this player session; the button swaps its speaker icon.
  if (soundBtn) soundBtn.addEventListener('click', function (ev) {
    ev.stopPropagation();
    pfSoundOn = !pfSoundOn;
    video.muted = !pfSoundOn;
    soundBtn.classList.toggle('pf-sound-unmuted', pfSoundOn);
    soundBtn.setAttribute('aria-label', pfSoundOn ? 'Mute video' : 'Unmute video');
    soundBtn.setAttribute('title', pfSoundOn ? 'Sound on — tap to mute' : 'Sound off — tap to unmute');
  });
  // h10: disc spins only while the video plays.
  video.addEventListener('play', function () { player.classList.add('pf-playing'); });
  video.addEventListener('pause', function () { player.classList.remove('pf-playing'); });
  video.addEventListener('ended', function () { player.classList.remove('pf-playing'); });
  // h10: pause when the page hides (tab switch / lock screen).
  document.addEventListener('visibilitychange', function () {
    if (document.hidden && !player.hidden) video.pause();
  });
  // cmpdec7 (P0-2): the player had NO auto-download — when the CDN
  // candidates were exhausted it showed the pill and WAITED for a
  // manual tap, so the video sat black (the user's Dec 7 14:17
  // recording: black + triangle for 8+s and across swipes). The
  // download now starts automatically, with the same robustness as
  // the feed: text-first parse (the 500 is TEXT, not JSON), a fresh
  // csrf + one retry on a 500, one delayed retry on any other
  // failure. The pill stays only as the last resort + manual retry.
  var dlTried = false, dlBusy = false, stallTimer = null;
  function clearStall() { if (stallTimer) { clearTimeout(stallTimer); stallTimer = null; } }
  function armStall() {
    clearStall();
    stallTimer = setTimeout(function () {
      stallTimer = null;
      if (player.hidden || videoIdx < 0) return;
      // cmpdec7: the guard is readyState, NOT paused — paused is
      // already false while play() awaits data, so a hanging video
      // would pass a paused check and the timer would never fire
      // (same bug as the feed, caught by the CDP stall test).
      if (video.readyState >= 2) return;
      if (dlBusy) return;
      goDownload();
    }, 8000);
  }
  function refreshPlayerCsrf(cb) {
    fetch(window.location.pathname + window.location.search, { credentials: 'same-origin' })
      .then(function (res) { return res.text(); })
      .then(function (html) {
        var m = html.match(/id="pf-player-csrf" value="([^"]+)"/);
        if (m && m[1]) { if (csrfInput) csrfInput.value = m[1]; if (cb) cb(true); }
        else if (cb) cb(false);
      }).catch(function () { if (cb) cb(false); });
  }
  function tryPlayerDownload(done) {
    if (videoIdx < 0) { if (done) done(false); return; }
    showStatus('Loading video…');
    dlBusy = true;
    var idx = videoIdx;
    function postDownload(attempt) {
      var body = 'csrf=' + encodeURIComponent(csrfInput ? csrfInput.value : '');
      // fix35 (2026-12-08): 150s abort (was 90s — fix34 raised yt-dlp
      // TIMEOUT_S 60 -> 90, so 90s no longer covers a 30s lock-wait +
      // a fast-fail retry + a 90s yt-dlp run, ~133s max; the PHP 180s
      // limit still bounds the POST above the abort).
      var pCtrl = null, pTimer = null;
      try {
        pCtrl = new AbortController();
        pTimer = setTimeout(function () { try { pCtrl.abort(); } catch (e) {} }, 150000);
      } catch (e) { pCtrl = null; }
      var pOpts = { method: 'POST', headers: { 'Content-Type': 'application/x-www-form-urlencoded' }, body: body };
      if (pCtrl) pOpts.signal = pCtrl.signal;
      fetch('/profiles/' + profileId + '/videos/' + idx + '/download', pOpts).then(function (res) {
        if (pTimer) clearTimeout(pTimer);
        return res.text().then(function (txt) {
          var data = null;
          if (res.ok) { try { data = JSON.parse(txt); } catch (e) { data = null; } }
          return { status: res.status, ok: res.ok, data: data };
        });
      }).then(function (r) {
        if (videoIdx !== idx) { dlBusy = false; if (done) done(true); return; }
        if (r.ok && r.data && r.data.ok && r.data.url) {
          video.src = r.data.url; video.load(); safePlay(); dlBusy = false; hideStatus(); if (done) done(true);
          return;
        }
        if (attempt === 0) {
          if (r.status === 500) {
            refreshPlayerCsrf(function () { if (videoIdx === idx) postDownload(1); else { dlBusy = false; if (done) done(true); } });
          } else {
            // fix28: backoff 1200ms -> 3000ms (a 503 means another
            // request is downloading this video; 3s lets it finish
            // so the retry hits the cache instead of a duplicate).
            setTimeout(function () { if (videoIdx === idx) postDownload(1); else { dlBusy = false; if (done) done(true); } }, 3000);
          }
          return;
        }
        dlBusy = false; if (done) done(false);
      }).catch(function () {
        if (pTimer) clearTimeout(pTimer);
        if (videoIdx !== idx) { dlBusy = false; if (done) done(true); return; }
        if (attempt === 0) {
          setTimeout(function () { if (videoIdx === idx) postDownload(1); else { dlBusy = false; if (done) done(true); } }, 3000);
          return;
        }
        dlBusy = false; if (done) done(false);
      });
    }
    postDownload(0);
  }
  function goDownload() {
    if (dlTried) { loadBtn.hidden = false; showStatus('This video needs a moment to load.'); return; }
    dlTried = true;
    loadBtn.hidden = true;
    tryPlayerDownload(function (ok) { if (!ok) { loadBtn.hidden = false; showStatus('This video needs a moment to load.'); } });
  }
  function tryUrl() {
    if (urlIdx >= urls.length) {
      goDownload();
      return;
    }
    video.src = urls[urlIdx];
    video.load();
    // cmpdec7: re-call play after EVERY src change (a rejected play
    // promise after an onerror advance used to leave the element
    // paused on a good source).
    safePlay();
  }
  function metaOf(tile) {
    try { var m = JSON.parse(tile.getAttribute('data-pf-meta') || '{}'); return (m && typeof m === 'object') ? m : {}; }
    catch (e) { return {}; }
  }
  function setText(el, v) { if (el) el.textContent = (v === null || v === undefined) ? '' : String(v); }
  function fillPanel(tile) {
    var m = metaOf(tile);
    nameEl.textContent = displayName;
    // "Vault Clips · 11-18 · 🇺🇸 US" — name bold, date + region grey.
    // The flag is rendered server-side text here: the region code is
    // stored on the tile, and the flag emoji is two regional-indicator
    // code points (U+1F1E6 + letter). No region → no flag, no country.
    var dim = '';
    if (m.date) dim += ' · ' + m.date;
    if (m.region) {
      var code = String(m.region).toUpperCase();
      if (/^[A-Z]{2}$/.test(code)) {
        var flag = String.fromCodePoint(0x1F1E6 + code.charCodeAt(0) - 65) +
          String.fromCodePoint(0x1F1E6 + code.charCodeAt(1) - 65);
        dim += ' · ' + flag + ' ' + code;
      }
    }
    whoDim.textContent = dim;
    captionEl.textContent = m.title || '';
    captionEl.classList.remove('pf-player-caption-full');
    // cmpdec7 (mismatch 9): "…more" is INLINE at the end of line 2
    // (real TikTok never puts it on its own line). The old standalone
    // button rendered on its own row below the caption. Now the span
    // is appended inside the caption when it actually overflows its
    // 2 lines (measured after layout, not by length); tap expands
    // the full caption and removes the span — the same pattern as
    // the feed's tk-cap-more.
    requestAnimationFrame(function () {
      if (captionEl.scrollHeight > captionEl.clientHeight + 2) {
        var more = document.createElement('span');
        more.className = 'pf-player-caption-more';
        more.textContent = '…more';
        more.addEventListener('click', function (ev) {
          ev.stopPropagation();
          captionEl.classList.add('pf-player-caption-full');
          more.remove();
        });
        captionEl.appendChild(more);
      }
    });
    // cmpdec7 (P0-4): the video area was pure black until the video
    // played — the player had no cover at all. The tile's LOCAL
    // thumbnail becomes the <video> poster, so the frame shows until
    // the first frame renders (the poster hides itself on play).
    var tileImg = tile.querySelector('img');
    var coverSrc = tileImg ? (tileImg.getAttribute('src') || '') : '';
    if (coverSrc !== '') video.poster = coverSrc; else video.removeAttribute('poster');
    if (m.music) {
      musicRow.hidden = false;
      musicTitle.textContent = m.music;
      if (m.musicCover) { disc.style.backgroundImage = 'url("' + m.musicCover.replace(/"/g, '') + '")'; disc.classList.add('pf-player-disc-img'); }
      else { disc.style.backgroundImage = ''; disc.classList.remove('pf-player-disc-img'); }
    } else { musicRow.hidden = true; }
    progFill.style.width = '0%';
    progKnob.style.left = '0%';
    setText(viewsEl, m.views || '—');
    setText(sharesEl, m.shares || '—');
    // Heart: the stored likes count is the fetched count; a liked video
    // shows +1 (spec 3 §4: 116↔117 on a single tap).
    likesBase = parseInt(m.likesRaw, 10) || 0;
    videoLiked = !!m.liked;
    renderHeart();
    setText(commentsEl, (parseInt(m.commentsRaw, 10) || 0) <= 0 ? 'Add 1st' : (m.comments || ''));
    // cmpdec7 (mismatch 8): comments 0 → "Add 1st" (frame-proven);
    // saves 0 → "0" via renderBookmark's fmtCount, already correct.
    // Bookmark: the stored saves count is the fetched count; a saved
    // video shows +1 (spec 2 §3: 8 → 7 when the user un-bookmarked).
    savesBase = parseInt(m.savesRaw, 10) || 0;
    bookmarkSaved = !!m.saved;
    renderBookmark();
    // Repost pill: shown only after a double-tap like on this video
    // (spec 3 §4) — it persists across swipe-away + swipe-back.
    repostShown = !!m.repostPill;
    if (repostPill) repostPill.hidden = !repostShown;
    if (m.board) { insightsEl.href = m.board; insightsEl.hidden = false; }
    else { insightsEl.hidden = true; insightsEl.removeAttribute('href'); }
  }
  function open(idx) {
    var tiles = grid.querySelectorAll('.pf-tile');
    if (idx < 0 || idx >= tiles.length) return false;
    var tile = tiles[idx];
    var local = tile.getAttribute('data-pf-local') || '';
    var list = [];
    try { list = JSON.parse(tile.getAttribute('data-pf-play') || '[]'); } catch (e) { list = []; }
    if (!Array.isArray(list)) list = [];
    if (loopTimer) { clearTimeout(loopTimer); loopTimer = null; }
    looping = false; video.style.opacity = '';
    videoIdx = idx; urls = list.slice(); urlIdx = 0;
    dlTried = false; dlBusy = false;
    loadBtn.hidden = true; hideStatus();
    fillPanel(tile);
    player.hidden = false; document.body.style.overflow = 'hidden';
    if (local !== '') { video.src = local; video.load(); safePlay(); }
    else if (urls.length > 0) { tryUrl(); safePlay(); }
    else {
      // No playable source yet: stop the PREVIOUS video and clear its
      // src, so the video area shows the tile's cover poster (not the
      // previous tile's video still playing under this tile's
      // caption), and auto-download this video (cmpdec7 P0-2 — the
      // pill is only the fallback when even the download fails).
      video.pause(); video.removeAttribute('src'); video.load();
      goDownload();
    }
    armStall();
    // fix54: buffer the neighbours' local files now, so the next
    // swipe (either direction) plays from the browser cache.
    pfPrimeNeighbours(idx);
    return true;
  }
  function close() {
    if (loopTimer) { clearTimeout(loopTimer); loopTimer = null; }
    looping = false; video.style.opacity = '';
    clearStall();
    video.pause(); video.removeAttribute('src'); video.load();
    player.hidden = true; document.body.style.overflow = '';
    videoIdx = -1;
  }
  video.addEventListener('error', function () { urlIdx++; tryUrl(); });
  video.addEventListener('loadedmetadata', function () { hideStatus(); });
  video.addEventListener('waiting', function () { if (!looping) spinner.hidden = false; });
  video.addEventListener('playing', function () { spinner.hidden = true; looping = false; clearStall(); });
  video.addEventListener('canplay', function () { spinner.hidden = true; clearStall(); });
  video.addEventListener('timeupdate', function () {
    if (!video.duration) return;
    var pct = Math.max(0, Math.min(100, video.currentTime / video.duration * 100));
    progFill.style.width = pct + '%';
    progKnob.style.left = pct + '%';
  });
  video.addEventListener('play', function () { playBtn.hidden = true; });
  // At the loop point the video is ended, not paused — the triangle
  // must NOT appear during the black gap (spec 2 §2).
  video.addEventListener('pause', function () { if (!video.ended) playBtn.hidden = false; });
  // LOOP (spec 2 §2, PROVEN twice): at the end the video area goes
  // BLACK for ~0.7 s, then restarts from frame 0. Chrome stays visible,
  // no spinner, no replay button, no end card. The video wrap already
  // has a black background, so hiding the <video> is the black gap.
  video.addEventListener('ended', function () {
    if (looping) return;
    looping = true; playBtn.hidden = true; spinner.hidden = true;
    video.style.opacity = '0';
    loopTimer = setTimeout(function () {
      loopTimer = null;
      video.currentTime = 0;
      video.style.opacity = '';
      // looping stays true until 'playing' fires, so a 'waiting'
      // during the restart never shows the spinner (spec 2 §2).
      safePlay();
    }, 700);
  });
  function toggle() { if (video.paused) { safePlay(); } else { video.pause(); } }
  // DOUBLE-TAP TO LIKE (spec 3 §4): a big red heart animation (~1.5 s,
  // light-pink behind + solid red front) + the rail heart turns red with
  // count+1 + the black "🔁 Repost to followers" pill appears at the top
  // of the caption panel and PERSISTS. A double-tap on an already-liked
  // video shows the animation only (no second +1, no new pill).
  function showBigHeart() {
    if (!bigHeart) return;
    if (bigHeartTimer) { clearTimeout(bigHeartTimer); bigHeartTimer = null; }
    bigHeart.hidden = false;
    bigHeart.classList.remove('pf-player-big-heart-anim');
    void bigHeart.offsetWidth;
    bigHeart.classList.add('pf-player-big-heart-anim');
    bigHeartTimer = setTimeout(function () { bigHeart.hidden = true; bigHeartTimer = null; }, 1500);
  }
  function doubleTapLike() {
    showBigHeart();
    if (videoLiked) return;
    videoLiked = true;
    repostShown = true;
    renderHeart();
    if (repostPill) repostPill.hidden = false;
    updateTileMeta({ liked: true, repostPill: true });
    persistToggle('/videos/' + videoIdx + '/liked',
      'csrf=' + encodeURIComponent(csrfInput ? csrfInput.value : '') + '&liked=1&repost=1');
  }
  // Tap on the video: a single tap pauses/resumes, a double-tap likes.
  // The single tap waits ~250 ms for a possible second tap, so a
  // double-tap likes WITHOUT pausing (spec 3 §4: no pause flash at
  // ~92 s). The triangle button itself resumes immediately (it is only
  // visible while paused, so no double-tap ambiguity there).
  video.addEventListener('click', function () {
    if (swiped) return;
    hideReactions();
    var now = Date.now();
    if (now - lastTap < 300) {
      if (tapTimer) { clearTimeout(tapTimer); tapTimer = null; }
      lastTap = 0;
      doubleTapLike();
    } else {
      lastTap = now;
      tapTimer = setTimeout(function () { tapTimer = null; toggle(); }, 250);
    }
  });
  playBtn.addEventListener('click', function (ev) { ev.stopPropagation(); toggle(); });
  // HEART TOGGLE (spec 3 §4): single-tap the rail heart likes/unlikes —
  // red filled #fe2c55 + count+1 / white outline + count−1. NO big-heart
  // animation on a single tap (that is double-tap-only).
  if (heartBtn) heartBtn.addEventListener('click', function () {
    if (suppressHeartClick) { suppressHeartClick = false; return; }
    if (videoIdx < 0) return;
    videoLiked = !videoLiked;
    renderHeart();
    updateTileMeta({ liked: videoLiked });
    persistToggle('/videos/' + videoIdx + '/liked',
      'csrf=' + encodeURIComponent(csrfInput ? csrfInput.value : '') +
      '&liked=' + (videoLiked ? '1' : '0') + '&repost=' + (repostShown ? '1' : '0'));
  });
  // LONG-PRESS the rail heart → the 7-emoji reaction bar (spec 3 §5):
  // white pill, bottom-centre just above the caption panel, auto-dismiss
  // ~11.5 s. Tapping an emoji only dismisses it — the reaction effect
  // was never observed, so none is invented.
  function hideReactions() {
    if (!reactions) return;
    reactions.hidden = true;
    if (reactionTimer) { clearTimeout(reactionTimer); reactionTimer = null; }
  }
  function showReactions() {
    if (!reactions) return;
    reactions.hidden = false;
    if (reactionTimer) clearTimeout(reactionTimer);
    reactionTimer = setTimeout(hideReactions, 11500);
  }
  if (heartBtn) {
    heartBtn.addEventListener('pointerdown', function () {
      longPressed = false;
      if (longPressTimer) clearTimeout(longPressTimer);
      longPressTimer = setTimeout(function () {
        longPressed = true; suppressHeartClick = true;
        showReactions();
      }, 500);
    });
    ['pointerup', 'pointerleave', 'pointercancel'].forEach(function (t) {
      heartBtn.addEventListener(t, function () {
        if (longPressTimer) { clearTimeout(longPressTimer); longPressTimer = null; }
      });
    });
  }
  if (reactions) reactions.addEventListener('click', function (ev) {
    if (ev.target && ev.target.tagName === 'SPAN') hideReactions();
  });
  // BOOKMARK TOGGLE (spec 2 §3, PROVEN both directions): tap flips the
  // icon instantly — saved = yellow filled + count+1, unsaved = white
  // outline + count−1. A SAVE shows the dark "✓ Saved" toast + blue
  // "View ›" for ~1 s (spec 3 §8); an unsave shows no toast. The UI
  // updates immediately; the state is persisted fire-and-forget (a
  // failed save keeps the session-only toggle, never blocks the tap).
  function hideToast() {
    if (!toast) return;
    toast.hidden = true;
    if (toastTimer) { clearTimeout(toastTimer); toastTimer = null; }
  }
  function showToast() {
    if (!toast) return;
    toast.hidden = false;
    if (toastTimer) clearTimeout(toastTimer);
    toastTimer = setTimeout(hideToast, 1200);
  }
  if (toastView) toastView.addEventListener('click', hideToast);
  if (bookmarkBtn) bookmarkBtn.addEventListener('click', function () {
    if (videoIdx < 0) return;
    bookmarkSaved = !bookmarkSaved;
    renderBookmark();
    updateTileMeta({ saved: bookmarkSaved });
    if (bookmarkSaved) showToast(); else hideToast();
    persistToggle('/videos/' + videoIdx + '/saved',
      'csrf=' + encodeURIComponent(csrfInput ? csrfInput.value : '') +
      '&saved=' + (bookmarkSaved ? '1' : '0'));
  });
  loadBtn.addEventListener('click', function () {
    // cmpdec7: manual tap reuses the robust download (text-first
    // parse, csrf refresh + retry) and resets the per-open guard so
    // the tap always gets a fresh attempt.
    loadBtn.hidden = true;
    dlTried = false;
    tryPlayerDownload(function (ok) { if (!ok) { loadBtn.hidden = false; showStatus('Could not load this video.'); } });
  });
  backBtn.addEventListener('click', close);
  document.addEventListener('keydown', function (ev) {
    if (player.hidden) return;
    if (ev.key === 'Escape') { close(); }
    else if (ev.key === 'ArrowUp') { ev.preventDefault(); if (open(videoIdx + 1)) { swiped = true; setTimeout(function () { swiped = false; }, 300); } }
    else if (ev.key === 'ArrowDown') { ev.preventDefault(); if (open(videoIdx - 1)) { swiped = true; setTimeout(function () { swiped = false; }, 300); } }
  });
  // Swipe up/down on the video area = next/previous video in grid
  // order (spec §2.3, proven 5 times). A tap (no real movement) must
  // NOT navigate — the threshold below keeps taps as play/pause.
  var touchY = null, touchX = null;
  videoWrap.addEventListener('touchstart', function (ev) {
    if (!ev.touches || ev.touches.length !== 1) return;
    touchY = ev.touches[0].clientY; touchX = ev.touches[0].clientX;
  }, { passive: true });
  // A drag on the video area is a swipe (navigate), never a scroll:
  // without this the page/overlay can drift under a synthetic drag
  // (CDP saw the page reach max scroll during a swipe step).
  videoWrap.addEventListener('touchmove', function (ev) { ev.preventDefault(); }, { passive: false });
  videoWrap.addEventListener('touchend', function (ev) {
    if (touchY === null || !ev.changedTouches || ev.changedTouches.length !== 1) { touchY = null; touchX = null; return; }
    var dy = ev.changedTouches[0].clientY - touchY;
    var dx = ev.changedTouches[0].clientX - (touchX || 0);
    touchY = null; touchX = null;
    if (Math.abs(dy) < 60 || Math.abs(dy) < Math.abs(dx) * 1.5) return;
    var ok = dy < 0 ? open(videoIdx + 1) : open(videoIdx - 1);
    if (ok) { swiped = true; setTimeout(function () { swiped = false; }, 300); }
  }, { passive: true });
  // Rail avatar: grey placeholder first, photo swaps in when it loads
  // (the recording's avatar loads ~2–3 s late — reproduce that, do not
  // fake it with a delay: the image simply arrives when it arrives).
  (function () {
    var src = player.getAttribute('data-pf-avatar') || '';
    if (!src || !railAvatarImg) return;
    railAvatarImg.addEventListener('load', function () {
      railAvatarImg.hidden = false;
      var ph = railAvatar.querySelector('svg');
      if (ph) ph.style.display = 'none';
    });
    railAvatarImg.src = src;
  })();
  grid.addEventListener('click', function (ev) {
    var tile = ev.target.closest('.pf-tile');
    if (!tile) return;
    var idx = parseInt(tile.getAttribute('data-pf-index') || '-1', 10);
    open(idx);
  });
  // fix33 (2026-12-08): ?video=N deep-link — a video search result
  // links to /profiles/{id}?video={index}; open that video's player
  // on load. open() returns false for an out-of-range index, so a
  // bad value just shows the grid. (Edit Mode returns before this
  // IIFE runs, so the deep-link never fires there.)
  try {
    var vq = /[?&]video=(\d+)/.exec(window.location.search || '');
    if (vq) open(parseInt(vq[1], 10));
  } catch (e) {}
})();
</script>
