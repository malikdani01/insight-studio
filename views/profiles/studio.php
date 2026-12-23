<?php
// Profile Step 1 — TikTok Studio page (spec §2, frames f_0005–f_0013
// + cmpdec7 Dec 7 14:06 recording frames f208s/f210s/f211s).
// Analytics card (functional) + dummy cropped sections below it.
// fix73 (2026-12-09): Posts/LIVE tabs added (real has them, ours
// was missing — Posts selected, no LIVE view yet). Values ledger is
// the user's own real Studio record (11K ▲25% / -1 ▼0% / 49 ▼2%,
// measured from his real screenshot 96150_60_sr23.jpg). Everything
// below the Analytics card is a DUMMY cropped image from that real
// screenshot — display only, exact match, no working (user's explicit
// instruction). Top numbers are Post views / Net followers / Likes +
// % deltas + "7d" — the brief's "net views" does NOT exist; the
// recording proves it is Net followers.
// Values are temporary until the user enters real ones in Editor Mode
// (gear → edit → Save); the delta "▲/▼" direction comes from the sign
// of the delta text ("+" = up blue, anything else = down grey). The
// Analytics card IS a link in view mode — tapping it opens the
// Analytics page. fix200: in Editor Mode it must NOT be a link:
// the quantity inputs were nested inside the <a>, so tapping a
// quantity to edit it redirected straight to Analytics. Edit mode
// renders the same card as a plain <div>; Save returns to view
// mode, where the card is a link again.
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
  <?php if ($edit): ?><?= Csrf::field() ?><input type="hidden" name="fx_edit_version" value="<?= (int)($p['edit_version'] ?? 0) ?>"><?php endif; ?>
  <header class="pf-studio-head">
    <?php if ($edit): ?>
      <a class="pf-ic-btn" href="/profiles/<?= (int)$p['id'] ?>/studio" aria-label="Cancel editing" title="Cancel"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><path d="M5 5l14 14M19 5L5 19"/></svg></a>
    <?php else: ?>
      <a class="pf-ic-btn" href="/profiles/<?= (int)$p['id'] ?>" aria-label="Back to profile" title="Back to profile"><svg viewBox="0 0 24 24" fill="currentColor"><path d="M7.57 12 L15.02 4.15 L16.47 5.53 L10.33 12 L16.47 18.47 L15.02 19.85 Z"/></svg></a>
    <?php endif; ?>
    <h1 class="pf-studio-title">TikTok Studio</h1>
    <?php if ($edit): ?>
      <button class="pf-save-btn" type="submit">Save</button>
    <?php else: ?>
      <span class="pf-top-right"><a class="pf-ic-btn" href="/profiles/<?= (int)$p['id'] ?>/studio?mode=edit" aria-label="Edit Studio numbers" title="Edit Studio numbers"><svg viewBox="0 0 24 24" fill="currentColor" fill-rule="evenodd"><path d="M20.16 12.00 L20.16 12.28 L20.22 12.57 L20.41 12.88 L20.69 13.22 L21.02 13.59 L21.33 13.98 L21.57 14.39 L21.69 14.78 L21.66 15.14 L21.48 15.45 L21.15 15.70 L20.72 15.88 L20.23 16.02 L19.75 16.12 L19.32 16.23 L18.98 16.36 L18.76 16.56 L18.60 16.80 L18.43 17.02 L18.25 17.25 L18.06 17.46 L17.92 17.72 L17.87 18.08 L17.87 18.52 L17.89 19.02 L17.88 19.52 L17.80 19.98 L17.64 20.36 L17.38 20.62 L17.04 20.73 L16.63 20.71 L16.18 20.58 L15.73 20.37 L15.29 20.14 L14.89 19.94 L14.55 19.83 L14.25 19.84 L13.97 19.92 L13.70 19.98 L13.42 20.04 L13.14 20.08 L12.86 20.19 L12.59 20.43 L12.31 20.77 L12.00 21.16 L11.67 21.54 L11.31 21.84 L10.95 22.03 L10.59 22.06 L10.25 21.93 L9.95 21.65 L9.69 21.26 L9.48 20.81 L9.29 20.35 L9.11 19.94 L8.91 19.64 L8.68 19.45 L8.42 19.33 L8.17 19.20 L7.92 19.07 L7.68 18.92 L7.39 18.83 L7.03 18.84 L6.60 18.92 L6.11 19.02 L5.61 19.09 L5.15 19.10 L4.75 19.00 L4.45 18.80 L4.28 18.48 L4.22 18.07 L4.28 17.61 L4.41 17.12 L4.56 16.65 L4.68 16.23 L4.73 15.87 L4.67 15.58 L4.55 15.32 L4.43 15.06 L4.33 14.79 L4.24 14.52 L4.08 14.27 L3.80 14.04 L3.41 13.82 L2.98 13.59 L2.55 13.33 L2.19 13.03 L1.94 12.70 L1.85 12.35 L1.92 12.00 L2.14 11.66 L2.48 11.33 L2.89 11.04 L3.31 10.78 L3.68 10.53 L3.94 10.29 L4.08 10.03 L4.16 9.75 L4.24 9.48 L4.33 9.21 L4.43 8.94 L4.48 8.65 L4.40 8.29 L4.25 7.88 L4.07 7.42 L3.91 6.94 L3.82 6.48 L3.84 6.07 L3.99 5.74 L4.28 5.52 L4.67 5.40 L5.14 5.37 L5.64 5.41 L6.13 5.48 L6.57 5.52 L6.93 5.51 L7.20 5.40 L7.44 5.24 L7.68 5.08 L7.92 4.93 L8.17 4.80 L8.39 4.60 L8.56 4.28 L8.71 3.86 L8.87 3.39 L9.05 2.92 L9.28 2.52 L9.56 2.22 L9.89 2.06 L10.25 2.07 L10.63 2.23 L11.00 2.51 L11.36 2.86 L11.69 3.23 L12.00 3.55 L12.29 3.77 L12.57 3.86 L12.85 3.88 L13.14 3.92 L13.42 3.96 L13.70 4.02 L13.99 4.01 L14.33 3.87 L14.71 3.65 L15.13 3.39 L15.57 3.15 L16.01 2.99 L16.42 2.94 L16.77 3.03 L17.04 3.27 L17.23 3.63 L17.34 4.09 L17.38 4.59 L17.40 5.08 L17.43 5.52 L17.51 5.88 L17.67 6.13 L17.87 6.33 L18.06 6.54 L18.25 6.75 L18.43 6.98 L18.66 7.16 L19.01 7.27 L19.44 7.35 L19.93 7.42 L20.43 7.52 L20.87 7.67 L21.21 7.90 L21.42 8.19 L21.48 8.55 L21.38 8.95 L21.17 9.37 L20.89 9.78 L20.59 10.18 L20.32 10.53 L20.16 10.85 L20.12 11.15 L20.14 11.43 L20.16 11.72 Z M5.59 12 A6.41 6.41 0 1 0 18.41 12 A6.41 6.41 0 1 0 5.59 12 Z"/></svg></a></span>
    <?php endif; ?>
  </header>
  <div class="pf-studio-tabs" role="tablist" aria-label="Studio sections">
    <span class="pf-studio-tab on" role="tab" aria-selected="true">Posts</span>
    <span class="pf-studio-tab" role="tab" aria-selected="false">LIVE</span>
  </div>
  <?php if ($errors): ?>
    <div class="flash err" style="margin:8px 16px 0"><b>Could not save — please fix these:</b><br><?= implode('<br>', array_map(fn($x) => e($x), $errors)) ?></div>
  <?php endif; ?>
  <?php if ($edit): ?><div class="pf-analytics-card pf-analytics-card-edit"><?php else: ?><a class="pf-analytics-card" href="/profiles/<?= (int)$p['id'] ?>/analytics"><?php endif; ?>
    <div class="pf-card-head">
      <h2>Analytics</h2>
      <span class="pf-card-chevron" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M9 5l7 7-7 7"/></svg></span>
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
  <?php if ($edit): ?></div><?php else: ?></a><?php endif; ?>
  <?php if ($edit): ?></form><?php endif; ?>
  <?php /* fix73 (2026-12-09): everything below the Analytics card
     is DUMMY — display only, exact match, no working — per the user's
     explicit instruction. The sections (Scheduled Posts, Monetization,
     Inspiration header/tabs, lower sections) are CROPS from his real
     TikTok Studio screenshot (96150_60_sr23.jpg), cut from the
     Analytics card's bottom edge (shot y=658) to the screenshot bottom
     (y=2048), fitted at full page width so every section sits at
     exactly the real position/size. No HTML rebuild, no invented
     content, nothing below Analytics responds to taps. Only the
     settings gear (top right — opens Studio Editor Mode) and the
     Analytics card above are functional. The old cmpdec7 HTML sections
     (sched/monet/insp/tools/activities/academy) were deleted here;
     their CSS stays in app.css as dead rules for now. */ ?>
  <img class="pf-studio-dummy" src="/assets/img/studio-below-analytics.jpg" alt="" aria-hidden="true">
  <?php /* fix77 (2026-12-09): the lower sections arrive as THREE more
     DUMMY crops from the user's real screenshots, stacked flush below
     the fix73 crop — same user-directed crop-and-fit method, display
     only, no working. Crop chain (all 899 wide, scale 2.2875; offsets
     confirmed by template matching + landmarks, seams verified invisible
     in the stitched image):
     - studio-inspiration-rest.jpg (shot2 96158 y677-1911): Inspiration
       list rows 1-11 + "Get more inspiration" + card bottom. Starts
       exactly where the fix73 crop ends (pills bottom, page y2048).
     - studio-tools-activities.jpg (shot3 96155 y304-1483): More Tools
       (full grid) + Activities (Godzilla card). Seam in the grey gap
       before More Tools (page y3282).
     - studio-academy.jpg (shot4 96156 y1077-1690): Creator Academy
       card (horizontal video cards + titles). Seam in the grey gap
       before Academy (page y4461); ends at the card bottom (page y5074).
     "Start creating" (below) is a real static button at the true page
     end — it appears only when scrolled to the bottom. */ ?>
  <img class="pf-studio-dummy" src="/assets/img/studio-inspiration-rest.jpg" alt="" aria-hidden="true">
  <img class="pf-studio-dummy" src="/assets/img/studio-tools-activities.jpg" alt="" aria-hidden="true">
  <img class="pf-studio-dummy" src="/assets/img/studio-academy.jpg" alt="" aria-hidden="true">
  <div class="pf-studio-create">
    <button type="button" class="pf-studio-create-btn"><svg viewBox="0 0 24 24" fill="#fff" aria-hidden="true"><path d="M17 10.5V7a1 1 0 0 0-1-1H4a1 1 0 0 0-1 1v10a1 1 0 0 0 1 1h12a1 1 0 0 0 1-1v-3.5l4 4v-11l-4 4z"/></svg> Start creating</button>
  </div>
  <?php if (ProfileService::isTemp($p)): ?><p class="pf-studio-note">Temporary — the Studio numbers above are placeholders until you enter your real TikTok Studio record in Editor Mode (gear, top right).</p><?php endif; ?>
</div>
