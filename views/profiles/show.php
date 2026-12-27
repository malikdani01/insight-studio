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
// gaps 19px). The "On your mind..." tooltip above the avatar is a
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
// · 11-18", 2-line caption + "…more", music row + spinning
// disc, thin display-only progress bar with a dot knob, bottom row
// "▶ views ↗ shares" + "More insights" pill). Back arrow + magnifier
// search icon (fix61: no search pill) overlay the video top; right rail =
// avatar / heart / comment / bookmark / "⋯" (NO share button). The
// <video> plays the stored CDN URL directly; when every candidate has
// expired, fix346: silent auto-download peeche chalta hai, koi button nahi.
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
<div class="pf-page<?= $edit ? ' pf-edit' : '' ?>" data-pf-username="<?= e($f['username']) ?>" data-pf-id="<?= (int)$p['id'] ?>">
  <?php /* fix135: avatar/header icons foran - grey avatar, black
     thumbs aur gayab add/person icon lazy/uncached images ki wajah
     se thay. */ ?>
  <link rel="preload" as="image" href="/assets/img/pf-add-friends.png?v=355">
  <link rel="preload" as="image" href="/assets/img/pf-calendar.png?v=355">
  <link rel="preload" as="image" href="/assets/img/pf-edit.png?v=355">
  <link rel="preload" as="image" href="/assets/img/pf-menu.png?v=355">
  <?php if ($avatarSrc !== ''): ?><link rel="preload" as="image" href="<?= e($avatarSrc) ?>"><?php endif; ?>
  <?php /* fix142: pehle 9 thumbnails bhi preload - grid instant, black tiles nahi */ foreach (array_slice($videos, 0, 9) as $pv): $pc = pf_cover_src($pv); if ($pc !== ''): ?><link rel="preload" as="image" href="<?= e($pc) ?>"><?php endif; endforeach; ?>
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
  <?php if ($edit): ?><?= Csrf::field() ?><input type="hidden" name="fx_edit_version" value="<?= (int)($p['edit_version'] ?? 0) ?>"><?php endif; ?>
  <div class="pf-top">
    <?php if ($edit): ?>
      <span class="pf-sticky-name"><?= e($f['display_name'] !== '' ? $f['display_name'] : '@' . $f['username']) ?></span>
      <span class="pf-top-right"><button class="pf-save-btn" type="submit">Save</button></span>
    <?php else: ?>
      <button type="button" class="pf-ic-btn pf-fetch-open" aria-label="Fetch new profile" title="Fetch new profile"><img class="pf-ic-edit" fetchpriority="high" src="/assets/img/pf-edit.png?v=355" alt="" aria-hidden="true"></button>
      <span class="pf-sticky-name"><?= e($f['display_name'] !== '' ? $f['display_name'] : '@' . $f['username']) ?><?php if ($badge !== null): ?> <span class="pf-badge"><?= e($badge) ?></span><?php endif; ?></span>
      <span class="pf-top-right">
        <a class="pf-ic-btn" href="/dashboard" aria-label="Insight Studio panel" title="Insight Studio panel"><img class="pf-ic-cal" fetchpriority="high" src="/assets/img/pf-calendar.png?v=355" alt="" aria-hidden="true"></a>
        <a class="pf-ic-btn" href="/profiles/<?= (int)$p['id'] ?>?mode=edit" aria-label="Edit profile" title="Edit profile"><img class="pf-ic-add" fetchpriority="high" src="/assets/img/pf-add-friends.png?v=355" alt="" aria-hidden="true"></a>
        <button type="button" class="pf-ic-btn pf-menu-open" aria-label="Menu" title="Menu" aria-haspopup="dialog" aria-expanded="false"><img class="pf-ic-menu" fetchpriority="high" src="/assets/img/pf-menu.png?v=355" alt="" aria-hidden="true"></button>
      </span>
    <?php endif; ?>
  </div>
  <?php if (!$edit): /* fix146: three-lines drawer - user crop dummy exact, right se slide in, left dim profile click par right slide out */ ?>
  <div class="pf-drawer-wrap" aria-hidden="true">
    <button type="button" class="pf-drawer-scrim" aria-label="Close menu" tabindex="-1"></button>
    <aside class="pf-drawer" role="dialog" aria-modal="true" aria-label="Menu"><img src="/assets/img/pf-menu-drawer-real.jpg" alt="" aria-hidden="true" decoding="async"></aside>
  </div>
  <?php endif; ?>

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
          <h1 class="pf-name"><?= e($f['display_name'] !== '' ? $f['display_name'] : '@' . $f['username']) ?><?php if (!empty($p['verified'])): ?> <svg class="pf-verified" viewBox="0 0 24 24" aria-label="Verified account" role="img"><circle cx="12" cy="12" r="12" fill="#20d5ec"/><path d="M5.6 11.6l4.4 4.3 7.6-7.8" fill="none" stroke="#fff" stroke-width="2.7" stroke-linecap="round" stroke-linejoin="round"/></svg><?php endif; ?><span class="pf-name-caret" aria-hidden="true">▾</span></h1>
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
          <img class="pf-avatar" fetchpriority="high" decoding="async" src="<?= e($avatarSrc) ?>" alt="<?= e($f['display_name'] !== '' ? $f['display_name'] : '@' . $f['username']) ?>">
        <?php else: ?>
          <span class="pf-avatar pf-avatar-fallback"><?= e(mb_strtoupper(mb_substr($f['display_name'] !== '' ? $f['display_name'] : $f['username'], 0, 1))) ?></span>
        <?php endif; ?>
        <span class="pf-plus" aria-hidden="true">+</span><?php if (!$edit): ?><?php
          // fix316: bubble prompt har 24 ghante randomly badalta hai —
          // time bucket (86400s = 24 hours) se deterministic hash, sab devices par
          // ek hi waqt ek hi text. Chotay trending texts; bubble size
          // text ke hisaab se auto-fit (CSS max-content, cap 100px).
          $pfBubbleTexts = ["Spill the tea", "What's up?", "What's good?", 'On your mind...', 'Hot take?', 'Tea time', 'Say less', 'Vibe check', 'Thoughts?', 'Your turn'];
          $pfBubbleBucket = intdiv(time(), 86400);
          $pfBubbleIdx = (int)floor((($pfBubbleBucket * 2654435761) % 4294967296) / 4294967296 * count($pfBubbleTexts));
        ?><span class="pf-thought-bubble" aria-hidden="true"><?= e($pfBubbleTexts[$pfBubbleIdx]) ?></span><?php endif; ?>
      </div>
    </div>
    <?php if ($edit): ?>
      <input class="pf-in pf-bio-in<?= $tempCls('bio') ?>" type="text" name="bio" value="<?= e($f['bio']) ?>" placeholder="Bio" aria-label="Bio">
      <label class="pf-avatar-upload">Change avatar <input type="file" name="avatar" accept="image/jpeg,image/png,image/webp,image/gif" hidden></label>
    <?php else: ?>
      <?php if (($p['bio'] ?? '') !== ''): ?><p class="pf-bio"><?= e($p['bio']) ?></p><?php endif; ?>
    <?php endif; ?>
    <div class="pf-actions">
      <a class="pf-studio" href="/profiles/<?= (int)$p['id'] ?>/studio" aria-label="TikTok Studio"><img fetchpriority="high" src="/assets/img/pf-studio-btn2.png?v=355" alt="TikTok Studio"></a>
      <?php if ($isTemp): ?><span class="pf-temp-pill" title="Temporary — some values are placeholders. Correct them in Edit Mode from your real TikTok profile.">Temporary</span><?php endif; ?>
    </div>
  </section>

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

  <?php $pfSlideData = []; ?>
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
          'views' => ProfileService::fmtPlayerViews($v['views'] ?? null),
          'viewsRaw' => (int)($v['views'] ?? 0),
          'sharesRaw' => (int)($v['shares'] ?? 0),
          'shares' => ProfileService::fmtCount($v['shares'] ?? null),
          'likes' => ProfileService::fmtCount($v['likes'] ?? null),
          'likesRaw' => (int)($v['likes'] ?? 0),
          'liked' => !empty($v['liked']),
          'repostPill' => !empty($v['repostPill']),
          'comments' => ProfileService::fmtCount($v['comments'] ?? null),
          'commentsRaw' => (int)($v['comments'] ?? 0),
          'commentsSample' => is_array($v['comments_sample'] ?? null) ? $v['comments_sample'] : [],
          'videoKey' => (string)($v['video_id'] ?? $ti),
          'saves' => ProfileService::fmtCount($v['saves'] ?? null),
          'savesRaw' => (int)($v['saves'] ?? 0),
          'saved' => !empty($v['saved']),
          'music' => (string)($v['music'] ?? ''),
          // fix67: the player disc shows the stored disc-cover FILE
          // when the fetch saved one, else the remote URL, else ''.
          'musicCover' => (string)(thumb_src((string)($v['music_cover_path'] ?? '')) ?: ($v['music_cover'] ?? '')),
          'board' => (string)(($boardUrls ?? [])[(int)$ti] ?? ''),
      ]; ?>
      <?php /* fix57: collect the same row for the player slides (the
         player renders one slide per video from this array, so the
         tile meta is computed once and shared). */ ?>
      <?php /* fix66/fix346: 'onDemand' marks a video whose FILE was
         never downloaded during the fetch (lower 15) — real
         metadata, no local file YET. fix346: koi Tap-to-load button
         nahi - server warm-up saari profile videos background mein
         download karta hai, aur player activation par bhi silent
         auto-download foran shuru ho jata hai (poster clean). */ ?>
      <?php /* fix70: resolve the playable file the way the warm-up
         resolves it — the stored local_path is trusted ONLY when
         the file is actually on disk; a deploy wipes
         storage/profile-videos/, so a stored path can name a file
         that no longer exists (the player then 404s it and burns
         seconds on dead CDN candidates before downloading). The
         resolver also adopts the freshest same-video file stored
         under ANOTHER profile's row (e.g. the warm-up downloaded
         it for the newest profile) — the player then plays
         instantly instead of re-downloading. '' when no file
         exists anywhere: the player silent auto-download /
         download exactly as before. */ ?>
      <?php $pfLocal = FeedWarmupService::localFor((int)($p['workspace_id'] ?? 0), is_array($v) ? $v : []); ?>
      <?php $pfSlideData[] = ['meta' => $pfMeta, 'play' => $playUrls, 'local' => $pfLocal, 'cover' => $cover, 'onDemand' => !empty($v['on_demand']) && empty($v['local_path'])]; ?>
      <div class="pf-tile" style="--pf-row:<?= (int)($ti / 3) ?>" data-pf-index="<?= (int)$ti ?>" data-pf-meta="<?= e(json_encode($pfMeta)) ?>"<?php if ($playUrls !== []): ?> data-pf-play="<?= e(json_encode($playUrls)) ?>"<?php endif; ?><?php if ($pfLocal !== ''): ?> data-pf-local="<?= e($pfLocal) ?>"<?php endif; ?>>
        <?php if ($cover !== ''): ?><img src="<?= e($cover) ?>" alt="" <?php if ((int)$ti < 12): ?> loading="eager" decoding="sync" fetchpriority="high"<?php else: ?> loading="lazy"<?php endif; ?>><?php else: ?><span class="pf-tile-empty"></span><?php endif; ?>
        <?php if (!empty($v['pinned'])): ?><span class="pf-pinned">Pinned</span><?php endif; ?>
        <?php if ($edit): ?><label class="pf-tile-views-edit"><span>Views</span><input type="number" min="0" name="video_views[<?= (int)$ti ?>]" value="<?= e((string)($v['views'] ?? '')) ?>" aria-label="Video <?= (int)$ti + 1 ?> views"></label><?php endif; ?>
        <span class="pf-tile-meta"><span class="pf-tile-views"><svg class="pf-tile-play" viewBox="0 0 16 16" fill="none" aria-hidden="true"><path d="M2 1.5 L14.5 8 L2 14.5 Z" stroke="#fff" stroke-width="1.7" stroke-linejoin="round"/></svg> <?= e(ProfileService::fmtCount($v['views'] ?? null)) ?></span></span>
      </div>
    <?php endforeach; ?>
  </div>
  <div class="pf-empty" hidden></div>
  <?php if ($edit): ?></form><?php endif; ?>

  <?php /* Step 9 — the profile page's bottom nav is now the shared
     partial, so Home/Friends/Inbox link to the working sections and
     the + button swaps to the black-square variant on this light
     page (spec §0/§5). The badge is the real unread total, never
     hardcoded. */
  $navActive = 'profile'; $navDark = false; $profileId = (int)($p['id'] ?? 0);
  include APP_ROOT . '/views/feed/_nav.php'; ?>
  <?php /* fix57 (2026-12-08) — PLAYER PORT: the player is now the HOME
     FEED's scrolling system, ported in (user direction 23:02 PKT):
     a vertical scroll list (.pf-player-list) with one slide per grid
     video, CSS scroll-snap (y mandatory + snap-stop always, exactly
     like .tk-feed-list/.tk-item) and an IntersectionObserver (60%)
     that activates the visible slide — the previous video pauses +
     its src is cleared, the new one autoplays. Touch scrolling is
     NATIVE (no touch handlers); ArrowUp/ArrowDown scroll one slide.
     Each slide carries its OWN video + rail + caption panel, so the
     caption always belongs to the visible video (no fillPanel lag)
     and the rail/disc/progress slide with the video, like real
     TikTok. Back arrow + magnifier search icon (fix61: no search pill)
     + top shade are FIXED overlays
     (outside the scroll list) so they stay put while slides move.
     The slides are rendered server-side from the same $pfSlideData
     the grid tiles use (meta computed once). Music row: shown ONLY
     when the stored music has an attributed author ("title — author");
     a bare title shows NO music row, but the disc stays (in the
     caption wrapper, centred on the caption) whenever a music cover
     exists. The region flag is NEVER rendered in the player who-line
     (fix60, user direction 2026-12-09: name · date only, even when the
     stored data HAS a region — the fixture carries region US and the
     who-line still shows no flag). */ ?>
  <?php $pfDisplayName = $f['display_name'] !== '' ? $f['display_name'] : '@' . $f['username']; ?>

  <?php if (!$edit): ?>
  <?php /* fix341: Fetch new profile enhance — second image jaisa
     system: Refresh data button (already fetched profile ka full
     latest sync) + Apify/Gemini API key cards (Added/Not added,
     Add key / Change keys). Nayi access key walay ke liye dono keys
     lazmi (server gate bhi hai), owner/admin system keys par. */ ?>
  <?php $pfKeyStatus = $apiKeyStatus ?? ['apify' => false, 'gemini' => false];
        $pfKeysRequired = !empty($apiKeysRequired); ?>
  <?php /* fix342: reference jaisa bara sheet - saara system (Fetch,
     Refresh, dono key cards, Log out) 393x895 par baghair scroll
     ek saath nazar aata hai; labels ki jagah placeholder-only
     inputs, subtitle/note compact (matlab wahi). */ ?>
  <div class="pf-fetch-popup" id="pf-fetch-popup" hidden>
    <div class="pf-fetch-card" role="dialog" aria-modal="true" aria-label="Fetch new profile">
      <button type="button" class="pf-fetch-x" aria-label="Close">×</button>
      <h2>Fetch new profile</h2>
      <p class="pf-fetch-sub">Username ya link likhein — Generate par purani profile khatam, nayi yahin aayegi.</p>
      <div class="pf-fetch-field"><span class="pf-fetch-field-ico" aria-hidden="true">@</span><input type="text" id="pf-fetch-username" placeholder="username" autocomplete="off" aria-label="Username"></div>
      <div class="pf-fetch-field"><svg class="pf-fetch-field-ico" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M10 14a5 5 0 0 0 7.07 0l2.83-2.83a5 5 0 0 0-7.07-7.07L11 5.93"/><path d="M14 10a5 5 0 0 0-7.07 0L4.1 12.83a5 5 0 0 0 7.07 7.07L13 18.07"/></svg><input type="text" id="pf-fetch-link" placeholder="https://www.tiktok.com/@username" autocomplete="off" aria-label="TikTok profile link"></div>
      <p class="pf-fetch-status" id="pf-fetch-status" hidden></p>
      <button type="button" class="pf-fetch-btn" id="pf-fetch-btn">Fetch profile</button>
      <button type="button" class="pf-fetch-btn pf-fetch-generate" id="pf-fetch-generate" hidden>Generate profile</button>
      <button type="button" class="pf-fetch-refresh" id="pf-fetch-refresh"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M21 12a9 9 0 1 1-2.64-6.36"/><path d="M21 3v6h-6"/></svg> Refresh data</button>
      <p class="pf-fetch-note">Public only — private import nahi hote. Refresh se latest sync; Editor Mode analytics waisi hi.</p>
      <?php foreach (['apify' => 'Apify API key', 'gemini' => 'Gemini API key'] as $pfProv => $pfProvLabel): ?>
      <div class="pf-key-card" data-pf-key-card="<?= $pfProv ?>">
        <div class="pf-key-row">
          <span class="pf-key-name"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="8" cy="15" r="4.5"/><path d="M11.2 11.8 20 3"/><path d="M16 7l3 3"/></svg> <?= $pfProvLabel ?></span>
          <span class="pf-key-state" data-pf-key-state><?= !empty($pfKeyStatus[$pfProv]) ? 'Added' : 'Not added' ?></span>
        </div>
        <div class="pf-key-row">
          <span class="pf-key-sub">Add your own API key<?= $pfKeysRequired ? ' (lazmi)' : '' ?></span>
          <button type="button" class="pf-key-btn" data-pf-key-toggle><?= !empty($pfKeyStatus[$pfProv]) ? 'Change keys' : 'Add key' ?></button>
        </div>
        <div class="pf-key-form" data-pf-key-form hidden>
          <input type="password" data-pf-key-input placeholder="<?= $pfProvLabel ?> paste karein" autocomplete="off">
          <button type="button" class="pf-key-save" data-pf-key-save>Save key</button>
        </div>
      </div>
      <?php endforeach; ?>
      <div class="pf-fetch-divider" aria-hidden="true"></div>
      <a class="pf-fetch-logout" href="/logout"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4"/><path d="m16 17 5-5-5-5"/><path d="M21 12H9"/></svg> Log out</a>
      <input type="hidden" id="pf-fetch-csrf" value="<?= e(Csrf::token()) ?>">
    </div>
  </div>
  <script>
  (function(){
    var pop=document.getElementById('pf-fetch-popup'); if(!pop) return;
    var input=document.getElementById('pf-fetch-username'), linkInput=document.getElementById('pf-fetch-link'), status=document.getElementById('pf-fetch-status');
    var fetchBtn=document.getElementById('pf-fetch-btn'), genBtn=document.getElementById('pf-fetch-generate'), refreshBtn=document.getElementById('pf-fetch-refresh');
    var csrf=document.getElementById('pf-fetch-csrf').value, jobId=0, timer=null, refreshing=false;
    var keysRequired=<?= $pfKeysRequired ? 'true' : 'false' ?>;
    var keyStatus={apify:<?= !empty($pfKeyStatus['apify']) ? 'true' : 'false' ?>,gemini:<?= !empty($pfKeyStatus['gemini']) ? 'true' : 'false' ?>};
    function show(msg){status.hidden=false;status.textContent=msg;}
    document.querySelector('.pf-fetch-open').addEventListener('click',function(){pop.hidden=false;}); // fix342: khulte hi keyboard nahi - poora sheet pehle nazar aaye
    pop.querySelector('.pf-fetch-x').addEventListener('click',function(){pop.hidden=true;});
    pop.addEventListener('click',function(e){if(e.target===pop)pop.hidden=true;});
    function post(url,body){return fetch(url,{method:'POST',headers:{'Content-Type':'application/x-www-form-urlencoded'},credentials:'same-origin',body:body}).then(function(r){return r.json().then(function(d){return{ok:r.ok,data:d};});});}
    function keysGate(){
      if(!keysRequired||(keyStatus.apify&&keyStatus.gemini))return true;
      var miss=[]; if(!keyStatus.apify)miss.push('Apify API key'); if(!keyStatus.gemini)miss.push('Gemini API key');
      show('Pehle apni '+miss.join(' aur ')+' add karein — neeche Add key se. Dono keys lazmi hain.');
      return false;
    }
    function setBusy(b){fetchBtn.disabled=b;refreshBtn.disabled=b;}
    function generate(sync){
      genBtn.disabled=true; show(sync?'Refreshing… latest data sync ho raha hai':'Generating… purani profile replace ho rahi hai');
      post('/profiles/generate','csrf='+encodeURIComponent(csrf)+'&ajax=1'+(sync?'&sync=1':'')+'&job='+jobId+'&replace_profile_id=<?= (int)$p['id'] ?>').then(function(r){
        if(r.ok&&r.data.ok&&r.data.redirect){if(!(window.__fxGo&&window.__fxGo(r.data.redirect))&&window.__fxSoftRefresh)window.__fxSoftRefresh();return;} // fix325: full navigation/loading line kabhi nahi
        show((r.data&&r.data.error)||'Generate nahi hua.');genBtn.disabled=false;setBusy(false);refreshing=false;
      }).catch(function(){show('Generate nahi hua.');genBtn.disabled=false;setBusy(false);refreshing=false;});
    }
    function poll(){
      fetch('/profiles/fetch/status?job='+jobId,{credentials:'same-origin'}).then(function(r){return r.json();}).then(function(d){
        if(d.status==='complete'){clearInterval(timer);if(refreshing){generate(true);}else{show('Fetch complete. Generate karein.');genBtn.hidden=false;fetchBtn.hidden=true;refreshBtn.disabled=false;}}
        else if(d.status==='failed'){clearInterval(timer);show(d.error||'Fetch failed. Dobara try karein.');setBusy(false);refreshing=false;}
        else show(d.progress_text||'Fetching profile… loading');
      }).catch(function(){});
    }
    function startFetch(v,isRefresh){
      if(!keysGate())return;
      refreshing=!!isRefresh; setBusy(true); genBtn.hidden=true;
      show(isRefresh?'Refreshing data… latest profile fetch ho raha hai':'Fetching profile… loading');
      post('/profiles/fetch','csrf='+encodeURIComponent(csrf)+'&ajax=1&replace_profile_id=<?= (int)$p['id'] ?>&profile_username='+encodeURIComponent(v)).then(function(r){
        if(!r.ok||!r.data.ok){show((r.data&&r.data.error)||'Fetch start nahi hua.');setBusy(false);refreshing=false;return;}
        jobId=r.data.job_id; poll(); timer=setInterval(poll,3000);
      }).catch(function(){show('Fetch start nahi hua.');setBusy(false);refreshing=false;});
    }
    fetchBtn.addEventListener('click',function(){
      var v=linkInput.value.trim()||input.value.trim(); if(!v){show('Username ya link likhein.');return;}
      startFetch(v,false);
    });
    refreshBtn.addEventListener('click',function(){
      startFetch(<?= json_encode((string)$f['username']) ?>,true);
    });
    genBtn.addEventListener('click',function(){generate(false);});
    pop.querySelectorAll('[data-pf-key-card]').forEach(function(card){
      var prov=card.getAttribute('data-pf-key-card');
      var toggle=card.querySelector('[data-pf-key-toggle]'), form=card.querySelector('[data-pf-key-form]');
      var keyInput=card.querySelector('[data-pf-key-input]'), save=card.querySelector('[data-pf-key-save]');
      var state=card.querySelector('[data-pf-key-state]');
      toggle.addEventListener('click',function(){form.hidden=!form.hidden;if(!form.hidden)keyInput.focus();});
      save.addEventListener('click',function(){
        var v=keyInput.value.trim(); if(!v){show('Key paste karein.');return;}
        save.disabled=true; show('Key save ho rahi hai…');
        post('/profiles/api-keys','csrf='+encodeURIComponent(csrf)+'&provider='+encodeURIComponent(prov)+'&api_key='+encodeURIComponent(v)).then(function(r){
          save.disabled=false;
          if(!r.ok||!r.data.ok){show((r.data&&r.data.error)||'Key save nahi hui.');return;}
          keyInput.value=''; form.hidden=true;
          if(r.data.status){keyStatus.apify=!!r.data.status.apify;keyStatus.gemini=!!r.data.status.gemini;}
          else keyStatus[prov]=true;
          state.textContent='Added'; toggle.textContent='Change keys';
          show((prov==='apify'?'Apify':'Gemini')+' API key added. '+(keysRequired&&!(keyStatus.apify&&keyStatus.gemini)?'Doosri key bhi add karein.':'Ab fetch/refresh kar sakte hain.'));
        }).catch(function(){save.disabled=false;show('Key save nahi hui.');});
      });
    });
  })();
  </script>
  <?php endif; ?>
  <div class="pf-player" id="pf-player" hidden data-pf-avatar="<?= e($avatarSrc) ?>">
    <div class="pf-player-topshade" aria-hidden="true"></div>
    <button type="button" class="pf-player-back" id="pf-player-back" aria-label="Back to profile"><svg viewBox="0 0 28 28" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="M13 6.5L6.5 14L13 21.5M6.5 14H21.5"/></svg></button>
    <a href="/search" class="pf-player-search" id="pf-player-search" aria-label="Search"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><circle cx="10.5" cy="10.5" r="6.7"/><path d="M15.5 15.5L19.2 19.2"/></svg></a>
    <button type="button" class="pf-player-save pf-save-btn" id="pf-player-save" hidden>Save</button>
    <div class="pf-player-list" id="pf-player-list">
    <?php foreach ($pfSlideData as $si => $s): ?>
      <?php $m = $s['meta']; $hasAuthor = str_contains((string)$m['music'], ' — '); $hasDisc = (string)$m['musicCover'] !== ''; $discInCaption = !$hasAuthor && $hasDisc;
      $whoDim = '';
      if ((string)$m['date'] !== '') $whoDim .= ' · ' . $m['date'];
      // fix60: no region flag in the player who-line, ever (user
      // direction) — name · date only, even when $m['region'] is set. ?>
      <section class="pf-player-slide" data-pf-index="<?= (int)$si ?>"<?php if ($s['local'] !== ''): ?> data-pf-local="<?= e($s['local']) ?>"<?php endif; ?><?php if ($s['play'] !== []): ?> data-pf-play="<?= e(json_encode($s['play'])) ?>"<?php endif; ?><?php if (!empty($s['onDemand'])): ?> data-pf-ondemand="1"<?php endif; ?>>
        <div class="pf-player-video">
          <?php /* fix137/fix346: SAARI local videos ka src HTML mein hi -
             thumbnail tap par instant play (SW phone cache se).
             Pehle 3 preload auto, baqi metadata (JS stagger prime). */ ?>
          <video playsinline preload="<?= $si < 3 ? 'auto' : 'metadata' ?>"<?php if ($s['local'] !== ''): ?> src="<?= e($s['local']) ?>"<?php endif; ?><?php if ($s['cover'] !== ''): ?> poster="<?= e($s['cover']) ?>"<?php endif; ?>></video>
          <div class="pf-player-rail">
            <span class="pf-player-rail-avatar"><svg viewBox="0 0 24 24" fill="#fff" aria-hidden="true"><circle cx="12" cy="8" r="3.6"/><path d="M5 20c.7-3.6 3.6-5.5 7-5.5s6.3 1.9 7 5.5v.5H5v-.5z"/></svg><?php if ($avatarSrc !== ''): ?><img class="pf-player-rail-avatar-img" src="<?= e($avatarSrc) ?>" alt="" hidden><?php endif; ?></span>
            <button type="button" class="pf-player-rail-item pf-player-heart<?= !empty($m['liked']) ? ' pf-player-heart-liked' : '' ?>" aria-label="Like video"><span class="pf-player-rail-ico tk-ico-heart" aria-hidden="true"></span><span class="pf-player-rail-likes"><?= e($m['likes']) ?></span></button>
            <button type="button" class="pf-player-rail-item fx-comments-open" aria-label="View comments" data-comments="<?= e(json_encode($m['commentsSample'] ?? [])) ?>" data-comments-count="<?= (int)$m['commentsRaw'] ?>" data-video-key="<?= e((string)($m['videoKey'] ?? $si)) ?>"><span class="pf-player-rail-ico tk-ico-comment" aria-hidden="true"></span><span class="pf-player-rail-comments<?= (int)$m['commentsRaw'] <= 0 ? ' fx-add-first' : '' ?>"><?= e(((int)$m['commentsRaw'] <= 0) ? 'Add 1st' : $m['comments']) ?></span></button>
            <button type="button" class="pf-player-rail-item pf-player-bookmark<?= !empty($m['saved']) ? ' pf-player-bookmark-saved' : '' ?>" aria-label="Save video"><span class="pf-player-rail-ico tk-ico-bookmark" aria-hidden="true"></span><span class="pf-player-rail-saves"><?= e($m['saves']) ?></span></button>
            <?php /* fix295: new TikTok player - share rail mein (three dots gaya), Home/Friends wala hi share icon + count. */ ?>
            <button type="button" class="pf-player-rail-item pf-player-share" aria-label="Share video"><span class="pf-player-rail-ico tk-ico-share" aria-hidden="true"><img src="/assets/img/rail-share-real.png" alt=""></span><span class="pf-player-rail-shares"><?= e(((int)$m['sharesRaw'] <= 0) ? 'Share' : $m['shares']) ?></span></button>
            <?php if ($hasDisc): ?><span class="pf-player-disc pf-player-rail-disc pf-player-disc-img" style="background-image:url(&quot;<?= e(str_replace('"', '', (string)$m['musicCover'])) ?>&quot;)" aria-hidden="true"></span><?php endif; ?>
          </div>
          <button type="button" class="pf-player-play" aria-label="Play video" hidden><svg viewBox="0 0 32 38" aria-hidden="true"><path d="M3 2 L29 19 L3 36 Z"/></svg></button>
          <span class="pf-player-big-heart" hidden><svg class="pf-player-big-heart-back" viewBox="0 0 24 24" aria-hidden="true"><path d="M12 20.5C6.5 16.8 3 13.8 3 9.9 3 7 5.2 5 7.8 5c1.7 0 3.2.9 4.2 2.3C13 5.9 14.5 5 16.2 5 18.8 5 21 7 21 9.9c0 3.9-3.5 6.9-9 10.6z"/></svg><svg class="pf-player-big-heart-front" viewBox="0 0 24 24" aria-hidden="true"><path d="M12 20.5C6.5 16.8 3 13.8 3 9.9 3 7 5.2 5 7.8 5c1.7 0 3.2.9 4.2 2.3C13 5.9 14.5 5 16.2 5 18.8 5 21 7 21 9.9c0 3.9-3.5 6.9-9 10.6z"/></svg></span>
          <div class="pf-player-toast" hidden><span>✓ Saved</span><button type="button" class="pf-player-toast-view">View ›</button></div>
          <div class="pf-player-reactions" hidden><span>👀</span><span>🥰</span><span>❤️</span><span>😁</span><span>😂</span><span>😳</span><span>😉</span></div>
        </div>
        <div class="pf-player-panel">
          <button type="button" class="pf-player-repost"<?= empty($m['repostPill']) ? ' hidden' : '' ?>>🔁 Repost to followers</button>
          <p class="pf-player-who"><b><?= e($pfDisplayName) ?></b><span class="pf-player-who-dim"><?= e($whoDim) ?></span></p>
          <div class="pf-player-caption-wrap"><p class="pf-player-caption"><?= e($m['title']) ?></p></div>
          <?php if ($hasAuthor): ?><div class="pf-player-music"><span class="pf-player-music-note">♫</span><span class="pf-player-music-title"><?= e($m['music']) ?></span></div><?php endif; ?>
          <?php /* fix296: boost banner, 4 texts rotate deterministic video id se */ $pfBoostTexts = ['Maximise views effortlessly with a quick boost. Spend £8, get 3,825 views', 'Turn viewers into follower with just one tap. Spend £8, get 3,825 views', 'More eyes = more followers. Easy as that. Spend £8, get 3,825 views', 'Start gaining followers today with a quick boost. Spend £8, get 3,825 views']; $pfBoost = $pfBoostTexts[(int)sprintf('%u', crc32((string)($m['videoKey'] ?? $si))) % 4]; ?>
          <div class="pf-player-boost"><svg class="pf-player-boost-flame" viewBox="0 0 12.3 14" preserveAspectRatio="none" fill="#fff" aria-hidden="true"><path d="M6.5.2c.6 2.2 2.8 4 3.2 6.3.2-1 .8-1.9 1.7-2.6.9 1.3 1 2.9.4 4.4-.7 2-2.4 3.5-4.6 3.9-2.4.5-4.9-.7-6-2.9C.3 7.4.8 5.2 2 3.9c.2 1 .7 1.8 1.4 2.4C3.2 4 4.6 1.8 6.5.2z"/></svg><span class="pf-player-boost-text"><?= e($pfBoost) ?></span><svg class="pf-player-boost-chev" viewBox="0 0 6.1 11" preserveAspectRatio="none" fill="none" stroke="#fff" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M1 1l4.1 4.5L1 10"/></svg></div>
          <div class="pf-player-progress"><div class="pf-player-progress-fill"></div><span class="pf-player-progress-knob"></span></div>
          <div class="pf-player-bottom">
            <span class="pf-player-stats"><span class="pf-player-stat"><svg class="pf-player-stat-play" viewBox="0 0 10 12" aria-hidden="true"><path d="M1 1.2 L9 6 L1 10.8 Z" fill="currentColor"/></svg> <b><?= e($m['views']) ?></b></span><span class="pf-player-stat"><img class="pf-player-stat-ico" src="/assets/img/stats-share-real.png" alt="" aria-hidden="true"> <b><?= e($m['shares']) ?></b></span></span>
            <a class="pf-player-insights" href="<?= e((string)$m['board'] !== '' ? (string)$m['board'] : '#') ?>"<?= (string)$m['board'] === '' ? ' hidden' : '' ?>><svg viewBox="0 0 18.8 14.4" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><rect x="0.9" y="0.9" width="17" height="12.6" rx="2"/><path d="M4.5 10.5l3.4-3.4 2.6 2.6 4.3-5.2"/><path d="M14.8 4.5h-2.4M14.8 4.5v2.4"/></svg> More insights</a>
          </div>
        </div>
      </section>
    <?php endforeach; ?>
    </div>
    <?php /* fix146: player three-dots Send to sheet crop dummy, slide up; video click slide down; Analytics icon -> video analytics */ ?>
    <div class="pf-sendto-wrap" aria-hidden="true">
      <button type="button" class="pf-sendto-scrim" aria-label="Close" tabindex="-1"></button>
      <div class="pf-sendto" role="dialog" aria-modal="true" aria-label="Send to">
        <img src="/assets/img/pf-player-sendto-real.jpg" alt="" aria-hidden="true" decoding="async">
        <a class="pf-sendto-analytics" href="#" aria-label="Analytics"></a>
        <button type="button" class="pf-sendto-x" aria-label="Close"></button>
      </div>
    </div>
    <input type="hidden" id="pf-player-csrf" value="<?= e(Csrf::token()) ?>">
  </div>
</div>

<script>
/* Profile Step 1 — sticky header only (profile page, no shared JS).
   The centred name appears once the hero name has scrolled away. */
(function () {
  var page = document.querySelector('.pf-page');
  if (!page) return;
  var heroName = page.querySelector('.pf-name');
  var ticking = false;
  function onScroll() {
    if (ticking) return;
    ticking = true;
    requestAnimationFrame(function () {
      ticking = false;
      // fix135: hero name header (44px) ke neeche jaye tabhi sticky
      // naam fade-in - double name / overlap glitch khatam.
      var show = heroName ? heroName.getBoundingClientRect().bottom <= 52 : window.scrollY > 120;
      page.classList.toggle('pf-scrolled', show);
    });
  }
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
/* fix57 (2026-12-08): PLAYER PORT — the Home feed's scrolling system,
   ported into the profile player (user direction 23:02 PKT). The player
   is a vertical scroll list (.pf-player-list) with ONE SLIDE per grid
   video, the SAME mechanism as .tk-feed-list/.tk-item: overflow-y:auto
   + scroll-snap-type:y mandatory + snap-stop:always, one slide per
   snap, NATIVE touch scrolling (no touch handlers, no preventDefault).
   Each slide has its OWN video + rail + panel, so the caption always
   belongs to the visible video (the old single-panel lag is gone by
   construction) and the rail/disc/progress slide with the video.
   An IntersectionObserver (root:list, threshold 0.6) activates the
   slide that is >=60% visible: pause + clear the previous video's src,
   play the new one (AUTOPLAY on arrival — the old paused-on-arrival
   defect), prewarm the neighbours (prev 1 + next 2, fix54-style element
   priming so the next video is already buffered). open(idx) jumps the
   list to that slide instantly (no animation) BEFORE unhiding, so the
   observer fires on the tapped video; keyboard ArrowUp/Down scroll the
   list by one slide (scrollIntoView smooth) and the observer activates
   it. Back arrow / Escape returns to the grid. The status-bar area is
   painted from theme-color, so open() swaps it to black (the white bar
   above the search pill) and close() restores it. Everything else is
   the old player behaviour, per slide: tap/double-tap like, long-press
   reactions, bookmark/heart toggles + persist, loop (0.7 s black gap),
   stall/download with the same robustness, sound toggle (global for
   the session, synced across slides), "?video=N" deep-link, grid
   click opens that tile's video. The panels are server-rendered now —
   fillPanel is gone; only the per-slide "…more" span is set up in JS
   (on activation, after layout). Disabled in Edit Mode. */
(function () {
  var page = document.querySelector('.pf-page');
  var grid = document.querySelector('.pf-grid');
  var player = document.getElementById('pf-player');
  if (!grid || !player || (page && page.classList.contains('pf-edit'))) return;
  var profileId = <?= (int)$p['id'] ?>;
  var list = document.getElementById('pf-player-list');
  var slides = Array.prototype.slice.call(list.querySelectorAll('.pf-player-slide'));
  var csrfInput = document.getElementById('pf-player-csrf');
  var backBtn = document.getElementById('pf-player-back');
  // fix57: the OS status-bar area is painted from theme-color
  // (layout.php gives #ffffff for the light theme) — that is the white
  // bar above the search pill in the user's split-screen. Swap it to
  // black while the player is open, restore it on close.
  var themeMeta = document.querySelector('meta[name="theme-color"]');
  // fix273: profile light color HAMESHA page se derive hota hai,
  // script-init par capture NAHI. SPA Home(dark)->Profile mein
  // inline script swap ke dauran chalta hai jab meta abhi black
  // hota hai; purana saved color wahi black capture karke
  // close() par restore kar deta tha - Back par Profile light
  // page ke upar status dark reh jata tha. Profile hideChrome
  // light page hai: layout.php usay #f5f5f5 deta hai.
  function fx273ProfileLightColor() { return '#f5f5f5'; }
  // fix273: status color sirf jab destination ACTUALLY visible ho:
  // player/grid rect check + double-rAF + chhota hold, taake
  // thumbnail click par player open honay se pehle dark flip na
  // ho aur Back par grid dikhte hi light aa jaye. Seq +
  // isConnected + hidden guard tez open/close aur SPA swap
  // (More insights) par stale color rokta hai.
  var fx273PlayerThemeSeq = 0;
  function fx273SetThemeWhenVisible(color, wantOpen) {
    var seq = ++fx273PlayerThemeSeq;
    if (!themeMeta || !color) return;
    var tries = 0;
    function visible() {
      var el = wantOpen ? player : grid;
      if (!el || !el.isConnected) return false;
      if (wantOpen && player.hidden) return false;
      if (!wantOpen && !player.hidden) return false;
      var r = el.getBoundingClientRect();
      return r.width > 0 && r.height > 0;
    }
    function step() {
      if (seq !== fx273PlayerThemeSeq || !player.isConnected) return;
      if (!visible()) { if (++tries < 60) requestAnimationFrame(step); return; }
      requestAnimationFrame(function () {
        requestAnimationFrame(function () {
          setTimeout(function () {
            if (seq !== fx273PlayerThemeSeq || !visible()) return;
            themeMeta.setAttribute('content', color);
          }, 80);
        });
      });
    }
    requestAnimationFrame(step);
  }
  // fix59: sound ON by default in the player (user direction: the
  // mute button has no use at all — tap a thumbnail and the video
  // plays with sound on by itself). No sound-state variable, no sound
  // button: safePlay sets video.muted = false, with a muted fallback
  // only if the browser rejects unmuted play. The feed's sound
  // behaviour is untouched. Disc spin is driven by .pf-playing on
  // the SLIDE.
  var activeSlide = null, activeIdx = -1, activeSt = null;
  var scrolling = false, scrollTimer = null;
  // fmtCount mirrors ProfileService::fmtCount (1.4M / 14.4K / 9,916).
  function fmtCount(v) {
    v = Math.round(Number(v) || 0);
    if (v >= 1000000) { var m = v / 1000000; return (m % 1 === 0 ? String(m) : String(Math.round(m * 10) / 10)) + 'M'; }
    if (v >= 10000) { var k = v / 1000; return (k % 1 === 0 ? String(k) : String(Math.round(k * 10) / 10)) + 'K'; }
    return String(v).replace(/\B(?=(\d{3})+(?!\d))/g, ',');
  }
  // fix265: bottom-stat views only, real one-decimal K (9.9K/10.0K).
  function fmtPlayerViews(v) {
    v = Math.round(Number(v) || 0);
    if (v >= 1000000) return (v / 1000000).toFixed(1) + 'M';
    if (v >= 1000) return (v / 1000).toFixed(1) + 'K';
    return String(v);
  }
  function setText(el, v) { if (el) el.textContent = (v === null || v === undefined) ? '' : String(v); }
  function metaOf(tile) {
    try { var m = JSON.parse(tile.getAttribute('data-pf-meta') || '{}'); return (m && typeof m === 'object') ? m : {}; }
    catch (e) { return {}; }
  }
  // Write a toggle back into the tile's own meta blob, so reopening the
  // video in the same session (swipe away + back) restores it — the
  // server persist (below) covers a page reload.
  function updateTileMeta(idx, patch) {
    if (idx < 0) return;
    var tiles = grid.querySelectorAll('.pf-tile');
    var tile = tiles[idx];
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
  // fix59: sound ON by default — safePlay unmutes the video, with a
  // muted fallback ONLY if the browser rejects unmuted play (so the
  // video still starts; the phone is the final proof of audible
  // sound). Same fallback shape as the feed's safePlay.
  function safePlay(video) {
    // fix197: detached/hidden player kabhi play na ho - Insights ya
    // back ke baad purane handlers (error/loop/resume/download)
    // background audio chala dete thay.
    if (!video.isConnected || player.hidden || video.dataset.fxDead) return;
    video.muted = false;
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
  // fix346 FINAL: Tap-to-load red button + status text BILKUL
  // khatam (user: fake lagta hai). Poster clean rehta hai aur
  // download/retry khamoshi se peeche chalta hai - Home feed
  // fix149 wala hi system, ab Profile player mein bhi.
  function isPfPlaying(st) {
    var v = st.video;
    return !!v && v.readyState >= 2 && !v.paused && (v.currentTime || 0) > 0;
  }
  function clearStall(st) { if (st.stallTimer) { clearTimeout(st.stallTimer); st.stallTimer = null; } }
  function armStall(st) {
    clearStall(st);
    var t0 = st.video.currentTime || 0;
    st.stallTimer = setTimeout(function () {
      st.stallTimer = null;
      if (player.hidden || st !== activeSt) return;
      if (st.userPaused) return;
      // fix346: feed fix38 wala progress guard - ek frame load ho
      // kar freeze ho jaye to bhi silent download shuru ho.
      if ((st.video.currentTime || 0) > t0 + 0.25) return;
      if (st.dlBusy) return;
      if (st.local !== '' || st.resolvedUrl) {
        // Local file hai lekin play nahi hua - dobara play try.
        if (st.video.paused) safePlay(st.video);
        return;
      }
      goDownload();
    }, 3000); // fix137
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
  function tryPlayerDownload(st, done) {
    // fix346: poster clean, koi text/button nahi - silent download.
    // Background (neighbour/grid warm) par bhi chalta hai: success
    // par resolvedUrl hamesha save hota hai, active ho to foran
    // play, neighbour ho to prime/buffer.
    if (st.dlBusy) { if (done) done(false); return; }
    st.dlBusy = true;
    var idx = st.idx;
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
        if (!st.video.isConnected) { st.dlBusy = false; if (done) done(false); return; }
        if (r.ok && r.data && r.data.ok && r.data.url) {
          st.resolvedUrl = r.data.url;
          st.local = r.data.url;
          st.onDemand = false;
          st.dlRetry = 0;
          if (st === activeSt && !player.hidden) {
            // CDN se chal raha ho to beech mein restart nahi - local
            // loop / re-activation ke liye ready hai (feed fix149).
            if (!isPfPlaying(st)) { st.video.src = r.data.url; st.video.load(); safePlay(st.video); }
          } else if (!player.hidden && activeIdx >= 0 && Math.abs(idx - activeIdx) <= 2) {
            st.video.preload = 'auto'; st.video.src = r.data.url; st.video.load(); st.primed = true;
          }
          st.dlBusy = false; if (done) done(true);
          return;
        }
        if (r.status === 422 || r.status === 404) { st.dlBusy = false; if (done) done(false); return; }
        if (attempt === 0) {
          if (r.status === 500) {
            refreshPlayerCsrf(function () { postDownload(1); });
          } else {
            setTimeout(function () { postDownload(1); }, 3000);
          }
          return;
        }
        st.dlBusy = false; if (done) done(false);
      }).catch(function () {
        if (pTimer) clearTimeout(pTimer);
        if (!st.video.isConnected) { st.dlBusy = false; if (done) done(false); return; }
        if (attempt === 0) {
          setTimeout(function () { postDownload(1); }, 3000);
          return;
        }
        st.dlBusy = false; if (done) done(false);
      });
    }
    postDownload(0);
  }
  function goDownload() {
    var st = activeSt;
    if (!st || st.dlBusy || st.local !== '' || st.resolvedUrl) return;
    if (st.dlTried) { scheduleDlRetry(st); return; }
    st.dlTried = true;
    tryPlayerDownload(st, function (ok) { if (!ok) scheduleDlRetry(st); });
  }
  // fix346: fail par button kabhi nahi - poster rehta hai, active
  // video ke liye silent retry backoff ke saath (feed fix149 jaisa,
  // bounded 8). Scroll-back / dobara tap par fresh try milta hai.
  function scheduleDlRetry(st) {
    if (st !== activeSt || player.hidden || isPfPlaying(st)) return;
    var n = (st.dlRetry || 0) + 1;
    if (n > 8) return;
    st.dlRetry = n;
    if (st.dlRetryTimer) clearTimeout(st.dlRetryTimer);
    st.dlRetryTimer = setTimeout(function () {
      st.dlRetryTimer = null;
      if (st !== activeSt || player.hidden || isPfPlaying(st) || st.dlBusy) return;
      st.dlTried = false;
      goDownload();
    }, Math.min(15000, 3000 * n));
  }
  function tryUrl(st) {
    var video = st.video;
    if (!video.isConnected || player.hidden || video.dataset.fxDead) return; // fix197
    if (st.urlIdx >= st.urls.length) {
      // Only the ACTIVE slide auto-downloads on exhaustion; a primed
      // neighbour that exhausts its candidates just waits — its
      // activation will trigger the download.
      if (st === activeSt) goDownload();
      return;
    }
    video.src = st.urls[st.urlIdx];
    video.load();
    // cmpdec7: re-call play after EVERY src change (a rejected play
    // promise after an onerror advance used to leave the element
    // paused on a good source).
    if (st === activeSt) safePlay(video);
  }
  // "…more" is INLINE at the end of line 2 (real TikTok never puts it
  // on its own line). The span is appended inside the caption when it
  // actually overflows its 2 lines (measured after layout, not by
  // length); tap expands the full caption and removes the span — the
  // same pattern as the feed's tk-cap-more. Re-evaluated on every
  // activation, same as the old fillPanel on every open.
  function setupMore(st) {
    var captionEl = st.captionEl;
    if (!captionEl) return;
    // fix295: real new player caption ~308 CSS wide, dusri line ke
    // aakhir mein grey '...more' visible (ours full text fit ho jata
    // tha, more nahi aata tha). Text truncate karke more lagao,
    // tap par full wapas. Editor save ke baad naya text hi full hai
    // (truncated state flag se pehchante hain).
    if (captionEl.dataset.fxTrunc !== '1') captionEl.dataset.fxFull = captionEl.textContent;
    var full = captionEl.dataset.fxFull || '';
    captionEl.dataset.fxTrunc = '';
    captionEl.textContent = full;
    captionEl.classList.remove('pf-player-caption-full');
    requestAnimationFrame(function () {
      if (captionEl.scrollHeight > captionEl.clientHeight + 2) {
        var more = document.createElement('span');
        more.className = 'pf-player-caption-more';
        more.textContent = '...more'; // fix93: real shows three dots, not ellipsis glyph
        more.addEventListener('click', function (ev) {
          ev.stopPropagation();
          captionEl.dataset.fxTrunc = '';
          captionEl.textContent = full;
          captionEl.classList.add('pf-player-caption-full');
        });
        var chars = Array.from(full);
        var lo = 0, hi = chars.length;
        while (lo < hi) {
          var mid = Math.ceil((lo + hi) / 2);
          captionEl.textContent = chars.slice(0, mid).join('').replace(/\s+$/, '');
          captionEl.appendChild(more);
          if (captionEl.scrollHeight > captionEl.clientHeight + 2) hi = mid - 1; else lo = mid;
        }
        captionEl.textContent = chars.slice(0, lo).join('').replace(/\s+$/, '');
        captionEl.appendChild(more);
        captionEl.dataset.fxTrunc = '1';
      }
    });
  }
  // fix54-style neighbour prewarm (prev 1 + next 2): set the
  // neighbour slide's video src and load() it, so the next swipe
  // lands on a buffered video. No play() — priming only.
  // fix346: neighbour videos har time ready - local na ho to
  // sequential background download queue (ek waqt mein ek, server
  // par burst nahi), swipe par video pehle se loaded mile.
  var pfWarmQueue = [], pfWarmBusy = false;
  function queueWarmDownload(st) {
    if (!st || st.dlBusy || st.local !== '' || st.resolvedUrl || st.warmQueued) return;
    st.warmQueued = true;
    pfWarmQueue.push(st);
    pumpWarmQueue();
  }
  function pumpWarmQueue() {
    if (pfWarmBusy || pfWarmQueue.length === 0 || document.hidden) return;
    var st = pfWarmQueue.shift();
    st.warmQueued = false;
    if (!st.video.isConnected || st.local !== '' || st.resolvedUrl) { pumpWarmQueue(); return; }
    if (st === activeSt) { goDownload(); pumpWarmQueue(); return; }
    pfWarmBusy = true;
    tryPlayerDownload(st, function () {
      pfWarmBusy = false;
      setTimeout(pumpWarmQueue, 400);
    });
  }
  document.addEventListener('visibilitychange', function () { if (!document.hidden) pumpWarmQueue(); });
  function prewarm(idx) {
    if (idx < 0 || idx >= slides.length) return;
    var st = slides[idx]._pf;
    if (!st || st.primed) return;
    if (st.local === '' && !st.resolvedUrl) { queueWarmDownload(st); return; }
    var video = st.video;
    if (video.getAttribute('src')) return;
    if (st.resolvedUrl) { video.src = st.resolvedUrl; }
    else if (st.local !== '') { video.src = st.local; }
    else if (st.urls.length > 0) { video.src = st.urls[st.urlIdx]; }
    else return;
    video.preload = 'auto'; // fix96: buffer first frames, not just metadata
    video.load();
    st.primed = true;
  }
  function deactivate(slide) {
    var st = slide._pf;
    if (!st) return;
    var video = st.video;
    clearStall(st);
    if (st.loopTimer) { clearTimeout(st.loopTimer); st.loopTimer = null; }
    st.looping = false;
    video.style.opacity = '';
    // fix96: pause only — KEEP the src/buffer (feed fix54 pattern),
    // so scrolling BACK plays instantly instead of reloading cold
    // (the old clear-src here was a root cause of the loading
    // indicator on scroll-back). activate() trims sources more
    // than 2 slides away, bounding buffered elements.
    video.pause();
    st.userPaused = false; // fix197: reopen par triangle na aaye
    if (st.playBtn) st.playBtn.hidden = true;
    // fix103: real TikTok restarts from the beginning on reopen /
    // scroll-back — reset time on deactivate (src/buffer kept,
    // fix96 instant playback preserved).
    try { if (video.currentTime > 0) video.currentTime = 0; } catch (e) { /* not ready */ }
    slide.classList.remove('pf-playing');
    if (activeSlide === slide) { activeSlide = null; activeIdx = -1; activeSt = null; }
  }
  function activate(slide) {
    var st = slide._pf;
    if (!st) return;
    if (activeSlide === slide) return;
    if (activeSlide) deactivate(activeSlide);
    activeSlide = slide; activeIdx = st.idx; activeSt = st;
    st.dlTried = false; st.dlRetry = 0; // fix346: har activation fresh silent try
    if (st.dlRetryTimer) { clearTimeout(st.dlRetryTimer); st.dlRetryTimer = null; }
    st.userPaused = false; // fix197: thumbnail click instant play, triangle nahi
    if (st.playBtn) st.playBtn.hidden = true;
    var video = st.video;
    setupMore(st);
    if (video.getAttribute('src')) {
      // fix103: every activation starts from the beginning (real
      // TikTok), never resumes where it was left.
      try { if (video.currentTime > 0.05) video.currentTime = 0; } catch (e) { /* not ready */ }
      safePlay(video);
    } else if (st.resolvedUrl) {
      video.src = st.resolvedUrl; video.load(); safePlay(video);
    } else if (st.local !== '') {
      video.src = st.local; video.load(); safePlay(video);
    } else if (st.onDemand) {
      // fix346: lower video - button nahi, silent auto-download
      // foran shuru, poster clean, ready hotay hi khud play.
      video.pause(); video.removeAttribute('src'); video.load();
      goDownload();
    } else if (st.urls.length > 0) {
      st.urlIdx = 0; tryUrl(st);
      // fix346: local file nahi to CDN fail/stall ka wait nahi -
      // download foran peeche shuru (feed fix149); CDN chal pare
      // to success playback interrupt nahi karega.
      goDownload();
    } else {
      // No playable source yet: poster dikhe, silent auto-download
      // chale, ready hotay hi khud play - koi button kabhi nahi.
      video.pause(); video.removeAttribute('src'); video.load();
      goDownload();
    }
    armStall(st);
    prewarm(st.idx - 1);
    prewarm(st.idx + 1);
    prewarm(st.idx + 2);
    // fix96: drop sources >2 slides away (kept buffers stay instant
    // for scroll up/down; far slides re-prime on approach).
    slides.forEach(function (sl, j) {
      if (Math.abs(j - st.idx) > 2 && sl._pf && sl._pf.video.getAttribute('src')) {
        sl._pf.video.pause(); sl._pf.video.removeAttribute('src'); sl._pf.video.load();
        sl._pf.primed = false; sl._pf.urlIdx = 0;
      }
    });
  }
  var fx139Pushed = false;
  function open(idx, noPush) {
    if (idx < 0 || idx >= slides.length) return false;
    // fix268: black status player paint ke baad (pehle grid par hi flip ho jata tha).
    // fix139: player khulne par history entry — phone ka system
    // back/gesture player band karke profile par wapas laye (pehle
    // back seedha pichle page par le jata tha, profile scroll gum).
    if (player.hidden && !noPush) {
      try { history.pushState({ fxPlayer: 1 }, '', window.location.href); fx139Pushed = true; } catch (e) {}
    }
    player.hidden = false;
    // fix273: schedule activate() se PEHLE - heavy activate paint
    // block kare to rAF bhi rukta hai, color player ke saath hi
    // badalta hai, thumbnail click par pehle nahi.
    fx273SetThemeWhenVisible('#000000', true);
    document.body.style.overflow = 'hidden';
    // The slides are exactly one list-height tall; jump instantly (no
    // smooth scroll — the grid tap must land on the tapped video, not
    // glide past it). The observer fires on the landed slide.
    list.scrollTop = idx * list.clientHeight;
    activate(slides[idx]);
    return true;
  }
  function close() {
    fx139Pushed = false;
    fx130WasPlaying = false; // fix197: band player resume na ho
    if (activeSlide) deactivate(activeSlide);
    activeSlide = null; activeIdx = -1; activeSt = null;
    player.hidden = true;
    document.body.style.overflow = '';
    fx273SetThemeWhenVisible(fx273ProfileLightColor(), false); // fix273: light status grid visible honay par
  }
  // h10: pause when the page hides (tab switch / lock screen).
  // fix130: minimize/reopen player wahin se auto-play, black/
  // pause button na aaye (feed jaisa; user-paused paused rahe).
  var fx130WasPlaying = false;
  function fx130Resume() {
    if (!fx130WasPlaying || player.hidden || !player.isConnected || !activeSt || document.hidden) return; // fix197
    var v = activeSt.video;
    var b = activeSlide ? activeSlide.querySelector('.pf-player-play') : null;
    if (b) b.hidden = true;
    v.style.opacity = '';
    if (v.paused && !v.ended) safePlay(v);
  }
  document.addEventListener('visibilitychange', function () {
    if (document.hidden && !player.hidden && player.isConnected && activeSt) { // fix197
      fx130WasPlaying = !activeSt.video.paused && !activeSt.video.ended;
      activeSt.video.pause();
      var b = activeSlide ? activeSlide.querySelector('.pf-player-play') : null;
      if (b && fx130WasPlaying) b.hidden = true;
    } else if (!document.hidden) fx130Resume();
  });
  window.addEventListener('pageshow', fx130Resume);
  window.addEventListener('focus', fx130Resume);
  // fix131: search icon click = Player Editor Mode. Pura page
  // editable (name/caption/music/likes/comments/saves/bottom
  // views+shares), search hide Save aaye, save persist + search wapas.
  var searchBtn = document.getElementById('pf-player-search');
  var saveBtn = document.getElementById('pf-player-save');
  var fx131Fields = [];
  function fx131Enter() {
    if (!activeSlide || activeIdx < 0) return;
    var tile = grid.querySelectorAll('.pf-tile')[activeIdx];
    var m = tile ? metaOf(tile) : {};
    var specs = [
      ['display_name', activeSlide.querySelector('.pf-player-who b'), (activeSlide.querySelector('.pf-player-who b') || {}).textContent || '', 'text'],
      ['title', activeSlide.querySelector('.pf-player-caption'), m.title || '', 'text'],
      ['music', activeSlide.querySelector('.pf-player-music-title'), m.music || '', 'text'],
      ['likes', activeSlide.querySelector('.pf-player-rail-likes'), m.likesRaw || 0, 'number'],
      ['comments', activeSlide.querySelector('.pf-player-rail-comments'), m.commentsRaw || 0, 'number'],
      ['saves', activeSlide.querySelector('.pf-player-rail-saves'), m.savesRaw || 0, 'number'],
      ['views', activeSlide.querySelectorAll('.pf-player-stat b')[0], m.viewsRaw || 0, 'number'],
      ['shares', activeSlide.querySelectorAll('.pf-player-stat b')[1], m.sharesRaw || 0, 'number']
    ];
    fx131Fields = [];
    specs.forEach(function (sp) {
      if (!sp[1]) return;
      var inp = document.createElement('input');
      inp.className = 'fx131-input'; inp.type = sp[3]; inp.value = sp[2];
      inp.addEventListener('click', function (ev) { ev.stopPropagation(); });
      inp.addEventListener('pointerdown', function (ev) { ev.stopPropagation(); });
      inp.setAttribute('aria-label', sp[0]);
      sp[1].dataset.fx131Old = sp[1].textContent;
      sp[1].textContent = ''; sp[1].appendChild(inp);
      fx131Fields.push({ key: sp[0], el: sp[1], inp: inp });
    });
    if (searchBtn) searchBtn.hidden = true;
    if (saveBtn) saveBtn.hidden = false;
    player.classList.add('fx131-editing');
    if (activeSt) { activeSt.video.pause(); var pb = activeSlide.querySelector('.pf-player-play'); if (pb) pb.hidden = true; }
  }
  function fx131Exit(data) {
    fx131Fields.forEach(function (f) {
      var v = data ? data[f.key] : null;
      f.el.textContent = (v === null || v === undefined) ? (f.el.dataset.fx131Old || '') :
        (f.inp.type === 'number' ? (f.key === 'comments' && Number(v) <= 0 ? 'Add 1st' : (f.key === 'views' ? fmtPlayerViews(v) : fmtCount(v))) : String(v));
      if (f.key === 'comments') f.el.classList.toggle('fx-add-first', f.el.textContent === 'Add 1st');
    });
    fx131Fields = [];
    if (searchBtn) searchBtn.hidden = false;
    if (saveBtn) saveBtn.hidden = true;
    player.classList.remove('fx131-editing');
    if (activeSt) safePlay(activeSt.video);
  }
  if (searchBtn) searchBtn.addEventListener('click', function (ev) { ev.preventDefault(); fx131Enter(); });
  if (saveBtn) saveBtn.addEventListener('click', function () {
    var data = {};
    fx131Fields.forEach(function (f) { data[f.key] = f.inp.value; });
    saveBtn.disabled = true;
    // fix196: stale CSRF (SPA/SW cached profile page, login rotation)
    // par 419 text aata tha, r.json() throw karta tha aur Save chup
    // chaap fail ho jata tha — editor khula rehta, numbers save nahi
    // hote thay. Ab download wali tarah ek dafa fresh CSRF le kar
    // retry hota hai; editor sirf asal save par band hota hai.
    function postPlayerEdit(attempt) {
      var body = 'csrf=' + encodeURIComponent(csrfInput ? csrfInput.value : '');
      fx131Fields.forEach(function (f) { body += '&' + f.key + '=' + encodeURIComponent(f.inp.value); });
      fetch('/profiles/' + profileId + '/videos/' + activeIdx + '/player-edit', {
        method: 'POST', headers: { 'Content-Type': 'application/x-www-form-urlencoded' }, body: body
      }).then(function (r) {
        return r.text().then(function (txt) {
          var j = null; try { j = JSON.parse(txt); } catch (e) { j = null; }
          return { status: r.status, ok: !!(j && j.ok) };
        });
      }).then(function (r) {
        if (r.ok) {
          saveBtn.disabled = false;
          updateTileMeta(activeIdx, { title: data.title, music: data.music, likesRaw: Number(data.likes) || 0, commentsRaw: Number(data.comments) || 0, savesRaw: Number(data.saves) || 0, viewsRaw: Number(data.views) || 0, sharesRaw: Number(data.shares) || 0 });
          fx131Exit(data);
          return;
        }
        if (attempt === 0) { refreshPlayerCsrf(function () { postPlayerEdit(1); }); return; }
        saveBtn.disabled = false;
      }).catch(function () {
        if (attempt === 0) { refreshPlayerCsrf(function () { postPlayerEdit(1); }); return; }
        saveBtn.disabled = false;
      });
    }
    postPlayerEdit(0);
  });
  // The feed's observer, ported: a slide that is >=60% visible
  // becomes the active one (autoplay + caption + rail all belong to
  // it). Native scrolling does the moving; the observer does the
  // switching — no touch handlers, no preventDefault.
  var observer = new IntersectionObserver(function (entries) {
    entries.forEach(function (entry) {
      if (entry.isIntersecting && entry.intersectionRatio >= 0.6 && !player.hidden && entry.target.isConnected) activate(entry.target); // fix197
    });
  }, { root: list, threshold: [0.6] });
  slides.forEach(function (slide) { observer.observe(slide); });
  // A scroll (native swipe, or a keyboard scrollIntoView) suppresses
  // the tap-toggle for 300 ms after the last scroll event, so a
  // swipe that ends on the video never pauses it by accident.
  list.addEventListener('scroll', function () {
    scrolling = true;
    if (scrollTimer) clearTimeout(scrollTimer);
    scrollTimer = setTimeout(function () { scrolling = false; }, 300);
  }, { passive: true });
  // ---- per-slide wiring (one closure per slide; the slide's own
  // video/button/rail/panel are its locals, so the handlers below read
  // exactly like the old single-video player) ----
  slides.forEach(function (slide, idx) {
    var videoIdx = idx;
    var video = slide.querySelector('video');
    var playBtn = slide.querySelector('.pf-player-play');
    var bigHeart = slide.querySelector('.pf-player-big-heart');
    var repostPill = slide.querySelector('.pf-player-repost');
    var toast = slide.querySelector('.pf-player-toast');
    var toastView = slide.querySelector('.pf-player-toast-view');
    var reactions = slide.querySelector('.pf-player-reactions');
    var heartBtn = slide.querySelector('.pf-player-heart');
    var bookmarkBtn = slide.querySelector('.pf-player-bookmark');
    var likesEl = slide.querySelector('.pf-player-rail-likes');
    var commentsEl = slide.querySelector('.pf-player-rail-comments');
    var savesEl = slide.querySelector('.pf-player-rail-saves');
    var progFill = slide.querySelector('.pf-player-progress-fill');
    var progKnob = slide.querySelector('.pf-player-progress-knob');
    var captionEl = slide.querySelector('.pf-player-caption');
    var railAvatarImg = slide.querySelector('.pf-player-rail-avatar-img');
    var railAvatar = slide.querySelector('.pf-player-rail-avatar');
    var st = {
      slide: slide, idx: idx, video: video, playBtn: playBtn, userPaused: false,
      captionEl: captionEl, local: '', urls: [], urlIdx: 0, resolvedUrl: '',
      primed: false, dlTried: false, dlBusy: false, dlRetry: 0, dlRetryTimer: null,
      warmQueued: false, stallTimer: null,
      loopTimer: null, looping: false,
      // fix346 — file abhi local nahi: silent auto-download, button nahi.
      onDemand: slide.getAttribute('data-pf-ondemand') === '1'
    };
    slide._pf = st;
    // The tile's meta blob is the source of the toggle bases (the
    // server-rendered counts already include the +1 when liked/saved).
    var tiles = grid.querySelectorAll('.pf-tile');
    var tile = tiles[idx];
    var m = tile ? metaOf(tile) : {};
    if (tile) {
      st.local = tile.getAttribute('data-pf-local') || '';
      try { var pl = JSON.parse(tile.getAttribute('data-pf-play') || '[]'); st.urls = Array.isArray(pl) ? pl.slice() : []; }
      catch (e) { st.urls = []; }
    }
    var savesBase = 0, bookmarkSaved = false;
    var likesBase = 0, videoLiked = false, repostShown = false;
    var lastTap = 0, tapTimer = null, longPressTimer = null, longPressed = false;
    var suppressHeartClick = false, reactionTimer = null, bigHeartTimer = null, toastTimer = null;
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
    likesBase = parseInt(m.likesRaw, 10) || 0;
    videoLiked = !!m.liked;
    renderHeart();
    savesBase = parseInt(m.savesRaw, 10) || 0;
    bookmarkSaved = !!m.saved;
    renderBookmark();
    repostShown = !!m.repostPill;
    if (repostPill) repostPill.hidden = !repostShown;
    // h10: disc spins only while THIS slide's video plays.
    video.addEventListener('play', function () { playBtn.hidden = true; slide.classList.add('pf-playing'); });
    // fix197: triangle sirf user ke tap-pause par - open/activate/
    // navigation pause par pause button show na ho.
    video.addEventListener('pause', function () { playBtn.hidden = !(!video.ended && st.userPaused); slide.classList.remove('pf-playing'); });
    video.addEventListener('ended', function () { slide.classList.remove('pf-playing'); });
    video.addEventListener('error', function () { if (!video.isConnected || player.hidden || video.dataset.fxDead) return; st.urlIdx++; tryUrl(st); }); // fix197
    video.addEventListener('loadedmetadata', function () {
      // fix113: landscape centres in the player area (black above +
      // below); portrait keeps the 9:16 box.
      slide.classList.toggle('pf-player-landscape', video.videoWidth > video.videoHeight); });
    // fix96 (2026-12-10): NO loading indicator anywhere (user
    // standing rule) — buffering shows the cover poster cleanly,
    // never a spinner circle. 'waiting' is deliberately unhandled.
    video.addEventListener('playing', function () { st.looping = false; clearStall(st); });
    video.addEventListener('canplay', function () { clearStall(st); });
    video.addEventListener('timeupdate', function () {
      if (!video.duration) return;
      var pct = Math.max(0, Math.min(100, video.currentTime / video.duration * 100));
      progFill.style.width = pct + '%';
      progKnob.style.left = pct + '%';
    });
    // LOOP (spec 2 §2, PROVEN twice): at the end the video area goes
    // BLACK for ~0.7 s, then restarts from frame 0. Chrome stays visible,
    // no spinner, no replay button, no end card. The video wrap already
    // has a black background, so hiding the <video> is the black gap.
    // At the loop point the video is ended, not paused — the triangle
    // must NOT appear during the black gap (spec 2 §2).
    video.addEventListener('ended', function () {
      if (st.looping) return;
      st.looping = true; playBtn.hidden = true;
      video.style.opacity = '0';
      st.loopTimer = setTimeout(function () {
        st.loopTimer = null;
        if (!video.isConnected || player.hidden || video.dataset.fxDead || st !== activeSt) return; // fix197
        // fix346: loop local file se - seek instant, CDN re-fetch nahi.
        var loc = st.resolvedUrl || st.local;
        if (loc && (video.currentSrc || '').indexOf(loc) === -1) { video.src = loc; video.load(); }
        video.currentTime = 0;
        video.style.opacity = '';
        // looping stays true until 'playing' fires, so a 'waiting'
        // during the restart never shows the spinner (spec 2 §2).
        safePlay(video);
      }, 700);
    });
    function toggle() {
      // fix346: video abhi ready nahi to tap = silent retry + play
      // try, pause/triangle kabhi nahi (poster clean rehta hai).
      if (video.readyState < 2 && !isPfPlaying(st)) {
        st.userPaused = false; playBtn.hidden = true;
        if (st.local === '' && !st.resolvedUrl) { st.dlTried = false; st.dlRetry = 0; goDownload(); }
        safePlay(video);
        return;
      }
      if (video.paused) { st.userPaused = false; playBtn.hidden = true; safePlay(video); } else { st.userPaused = true; video.pause(); }
    } // fix197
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
      updateTileMeta(videoIdx, { liked: true, repostPill: true });
      persistToggle('/videos/' + videoIdx + '/liked',
        'csrf=' + encodeURIComponent(csrfInput ? csrfInput.value : '') + '&liked=1&repost=1');
    }
    // Tap on the video: a single tap pauses/resumes, a double-tap likes.
    // The single tap waits ~250 ms for a possible second tap, so a
    // double-tap likes WITHOUT pausing (spec 3 §4: no pause flash at
    // ~92 s). The triangle button itself resumes immediately (it is only
    // visible while paused, so no double-tap ambiguity there).
    video.addEventListener('click', function () {
      if (scrolling) return;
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
    playBtn.addEventListener('click', function (ev) { ev.stopPropagation(); if (scrolling) return; toggle(); });
    // HEART TOGGLE (spec 3 §4): single-tap the rail heart likes/unlikes —
    // red filled #fe2c55 + count+1 / white outline + count−1. NO big-heart
    // animation on a single tap (that is double-tap-only).
    if (heartBtn) heartBtn.addEventListener('click', function (ev) {
      // fix195: Editor Mode mein likes input button ke andar hai - tap
      // sirf input focus kare, like toggle KABHI nahi (user: likes
      // edit hi nahi ho rahe thay).
      if (player.classList.contains('fx131-editing')) { ev.stopPropagation(); return; }
      if (suppressHeartClick) { suppressHeartClick = false; return; }
      videoLiked = !videoLiked;
      renderHeart();
      updateTileMeta(videoIdx, { liked: videoLiked });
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
    // outline + count−1. A SAVE shows a dark "✓ Saved" toast + blue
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
    if (bookmarkBtn) bookmarkBtn.addEventListener('click', function (ev) {
      // fix195: saves input bhi bookmark button ke andar - edit mode
      // mein tap sirf input, save toggle nahi.
      if (player.classList.contains('fx131-editing')) { ev.stopPropagation(); return; }
      bookmarkSaved = !bookmarkSaved;
      renderBookmark();
      updateTileMeta(videoIdx, { saved: bookmarkSaved });
      if (bookmarkSaved) showToast(); else hideToast();
      persistToggle('/videos/' + videoIdx + '/saved',
        'csrf=' + encodeURIComponent(csrfInput ? csrfInput.value : '') +
        '&saved=' + (bookmarkSaved ? '1' : '0'));
    });
    // Rail avatar: grey placeholder first, photo swaps in when it loads
    // (the recording's avatar loads ~2–3 s late — reproduce that, do not
    // fake it with a delay: the image simply arrives when it arrives).
    // The img is server-rendered per slide with its src already set.
    if (railAvatarImg) {
      var avatarSrc = railAvatarImg.getAttribute('src') || '';
      if (avatarSrc !== '') {
        var showAvatar = function () {
          railAvatarImg.hidden = false;
          var ph = railAvatar ? railAvatar.querySelector('svg') : null;
          if (ph) ph.style.display = 'none';
        };
        if (railAvatarImg.complete && railAvatarImg.naturalWidth > 0) showAvatar();
        else {
          railAvatarImg.addEventListener('load', showAvatar);
          railAvatarImg.addEventListener('error', function () { railAvatarImg.hidden = true; });
        }
      }
    }
  });
  // fix139: in-page back bhi history se — entry consume ho jaye,
  // warna agla system back khaali entry par rukta. popstate close
  // karta hai; deep-link (bina push) seedha close.
  // fix345: pehle ye poori function ek line par thi aur beech wala
  // // comment us ke baad ka saara code (function ki closing brace
  // samet) kha jata tha - poori player script syntax error par ruk
  // jati thi, grid thumbnail click handler register hi nahi hota
  // tha, player open nahi hota tha. Ab multi-line, logic wahi.
  function fx139Back() {
    // fix210: share link splash player se back = Home
    // fix325: share back bhi soft, loading line nahi
    if (/[?&]share=1/.test(window.location.search || '')) {
      if (!(window.__fxGo && window.__fxGo('/home?tab=foryou')) && window.__fxSoftRefresh) window.__fxSoftRefresh();
      return;
    }
    if (fx139Pushed) { fx139Pushed = false; history.back(); } else close();
  }
  window.addEventListener('popstate', function () {
    if (!player.isConnected || player.hidden) return;
    window.__fxPlayerPop = Date.now();
    close();
  });
  backBtn.addEventListener('click', fx139Back);
  document.addEventListener('keydown', function (ev) {
    if (player.hidden) return;
    if (ev.key === 'Escape') { fx139Back(); }
    // The feed's keyboard nav, ported: scroll the list by exactly one
    // slide; the observer activates the slide that lands >=60% visible.
    else if (ev.key === 'ArrowUp') {
      ev.preventDefault();
      var next = slides[activeIdx + 1];
      if (next) next.scrollIntoView({ behavior: 'smooth', block: 'start' });
    } else if (ev.key === 'ArrowDown') {
      ev.preventDefault();
      var prev = slides[activeIdx - 1];
      if (prev) prev.scrollIntoView({ behavior: 'smooth', block: 'start' });
    }
  });
  // fix137/fix346: saari slides stagger prime + tile pointerdown
  // par usi video ko foran prime (click se pehle buffer shuru).
  // Local na honay wali videos sequential background download queue
  // mein - Profile khultay hi har video loaded honay ki taraf,
  // thumbnail click par instant play. Pehle top videos, phir lower.
  function fx137Prime(idx) {
    var sl = slides[idx]; if (!sl || !sl._pf) return;
    var v = sl._pf.video;
    if (v.getAttribute('src') && v.preload !== 'auto') { v.preload = 'auto'; try { v.load(); } catch (e) {} }
    else prewarm(idx);
  }
  for (var fxI = 3; fxI < slides.length; fxI++) {
    (function (i) { setTimeout(function () { if (player.hidden && grid.isConnected) fx137Prime(i); }, 600 + (i - 3) * 700); })(fxI);
  }
  // fix346: grid par rehtay hue missing videos background mein
  // ek-ek karke download (server warm-up ke saath per-video lock
  // duplicate rokta hai) - har thumbnail har time ready.
  setTimeout(function () {
    if (!grid.isConnected) return;
    slides.forEach(function (sl) { if (sl._pf) queueWarmDownload(sl._pf); });
  }, 2500);
  grid.addEventListener('pointerdown', function (ev) {
    var tile = ev.target.closest('.pf-tile'); if (!tile) return;
    var idx = parseInt(tile.getAttribute('data-pf-index') || '-1', 10);
    fx137Prime(idx); fx137Prime(idx - 1); fx137Prime(idx + 1);
  }, { passive: true });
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
    if (vq) open(parseInt(vq[1], 10), true);
    // fix210: share link se aaye to splash dots player ke upar 500ms.
    if (/[?&]share=1/.test(window.location.search || '')) {
      var sp = document.createElement('div');
      sp.className = 'fx130-dots'; sp.innerHTML = '<i></i><i></i>';
      document.body.appendChild(sp);
      setTimeout(function () { sp.remove(); }, 500);
    }
  } catch (e) {}
  // fix210: player stats share icon tap = share link copy/native share.
  document.addEventListener('click', function (ev) {
    var stat = ev.target.closest('.pf-player-stat');
    if (!stat || !stat.querySelector('.pf-player-stat-ico')) return;
    var url = location.origin + '/v/' + profileId + '/' + Math.max(0, activeIdx);
    if (navigator.share) { navigator.share({ title: 'TikTok', url: url }).catch(function () {}); }
    else if (navigator.clipboard && navigator.clipboard.writeText) {
      navigator.clipboard.writeText(url).then(function () {
        var t = document.createElement('div');
        t.className = 'tk-share-toast'; t.textContent = 'Link copied';
        document.body.appendChild(t);
        setTimeout(function () { t.remove(); }, 1800);
      }).catch(function () {});
    }
  });
})();

</script>
