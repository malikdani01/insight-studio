<?php
// Profile Step 1 — TikTok Studio page, ANALYTICS CARD ONLY (spec §2,
// frames f_0005–f_0013). The rest of the Studio page (Monetisation,
// Scheduled Posts, Inspiration list, More Tools, Activities, Creator
// Academy) is OUT OF SCOPE for this step — it is not built, and the
// note below says so plainly instead of faking it.
// Top numbers are Post views / Net followers / Likes + % deltas + "7d"
// — the brief's "net views" does NOT exist; the recording proves it is
// Net followers. Values are temporary until the user enters real ones
// in Editor Mode (gear → edit → Save); the delta "▲/▼" direction comes
// from the sign of the delta text ("+" = up blue, anything else = down
// grey). The Analytics card IS a link — tapping it opens the Analytics
// page (Step 2: Overview tab; Content/Viewers/Followers/Inspiration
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
  <p class="pf-studio-note">More Studio sections (Monetisation, Scheduled Posts, Inspiration, More Tools, Activities, Creator Academy) arrive in later steps — this step builds the Analytics card only.</p>
  <?php if (ProfileService::isTemp($p)): ?><p class="pf-studio-note">Temporary — the Studio numbers above are placeholders until you enter your real TikTok Studio record in Editor Mode (gear, top right).</p><?php endif; ?>
</div>
