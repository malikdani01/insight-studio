<?php
// Profile Step 2 — Analytics shell + Overview tab (spec §3, frames
// f_0016–f_0113). Header: back arrow (→ TikTok Studio) + "Analytics"
// centred. Tab bar: Inspiration | Overview | Content | Viewers |
// Followers — exactly 5 tabs, NO Live tab (user rule; real TikTok HAS
// a Live tab — never built). Overview is the default tab; the other
// tabs render an honest placeholder until their steps land.
// Overview: date pills (7/28/60/365 days + Custom calendar sheet),
// 6-tile Key metrics (selected tile = light-blue border, chart shows
// that metric), per-day line chart with point tooltips, Traffic
// source, Search queries EMPTY state, "Want more traffic?" card
// (non-tappable). "Article link metrics" is LEFT OUT (spec §9 —
// content unknown, do not guess). Overview numbers are TEMPORARY seed
// data from the recording's values ledger until corrected in Editor
// Mode — the Temporary pill marks them. Editor Mode: tap the
// "Analytics" title → edit every number/graph point → Save (top
// right). Nothing is locked.
// Profile Step 3 — Content tab (spec §4, frames f_0121–f_0202):
// "Your top posts" — ranked lists per range and sort (Most views /
// Most new viewers / Most likes / New followers), from the recording's
// ledger (src/content_seed.php). NO editing in view mode (user brief);
// editing happens in Editor Mode (Step 7); rows the recording does
// not show are omitted, never invented.
$p = $profile;
$ov = $overview;
$range = $range ?? '7d';
$baseRange = $baseRange ?? $range;
$tab = $tab ?? 'overview';
// fix78: per-tab reviewed stamps (see ProfileService::analyticsReviewed).
// A tab the user saved in Editor Mode is reviewed — its Temporary pill
// and note hide for every range, even while per-range is_temp stays
// truthful. Inspiration has no editor and is never reviewed.
$reviewed = ProfileService::analyticsReviewed($p);
$custom = $custom ?? null;
$edit = ($mode ?? 'view') === 'edit' && Auth::canEdit();
$errors = $editErrors ?? [];
$old = $editOld ?? null;
$keys = ProfileService::OVERVIEW_KEYS;
// fix84: delta icon is a blue/grey circle + white SHAFTED arrow (real
// TikTok) — measured: circle 12.7-13.1 CSS, arrow 5.6 wide x 6.4 tall,
// head 3.0 tall, shaft 1.8 wide. One SVG reused by the Overview and
// Viewers tile renders (server + the JS deltaHtml mirror below); the
// DOWN arrow is the same SVG rotated 180deg by CSS.
$paDeltaArrow = '<svg class="pa-tri-svg" viewBox="0 0 12 12" aria-hidden="true"><path d="M6 2.8L8.8 5.8H6.9V9.2H5.1V5.8H3.2Z" fill="#fff"/></svg>';
// fix100: zero change renders GREY with NO icon in real TikTok
// (Likes "0", Est. rewards "+$0.00" in 96168) — never blue/up.
$paDeltaZero = function ($t): bool {
    $abs = preg_replace('/[^0-9.\-]/', '', (string)($t['delta_abs'] ?? ''));
    if ($abs === '' || $abs === '-' || (float)$abs != 0.0) return false;
    if (($t['delta_pct'] ?? null) === null) return true;
    $pct = preg_replace('/[^0-9.\-]/', '', (string)$t['delta_pct']);
    return $pct === '' || (float)$pct == 0.0;
};
$allRanges = [];
foreach (ProfileService::OVERVIEW_RANGES as $r) {
    $allRanges[$r] = ProfileService::overviewFor($p, $r);
}
$tabs = [['inspiration', 'Inspiration'], ['overview', 'Overview'], ['content', 'Content'], ['viewers', 'Viewers'], ['followers', 'Followers']];
$pills = [['7d', '7 days'], ['28d', '28 days'], ['60d', '60 days'], ['365d', '365 days'], ['custom', 'Custom']];
// Step 3 — Content data for every range (seed ledger; always Temporary).
$contentRanges = [];
foreach (ProfileService::OVERVIEW_RANGES as $r) {
    $contentRanges[$r] = ProfileService::contentFor($p, $r);
}
$contentSorts = [];
foreach (ProfileService::CONTENT_SORTS as $s) {
    $contentSorts[] = [$s, ProfileService::CONTENT_SORT_LABELS[$s]];
}
$contentRangeKey = ($range === 'custom') ? $baseRange : $range;
$contentRows = $contentRanges[$contentRangeKey]['sorts']['views'] ?? [];
$content = $contentRanges[$contentRangeKey];
// Step 7 — Content edit-mode values: repost the failed POST when
// present, else the stored range (same pattern as the other tabs).
// Input names are crows[sort][i][title|value|posted] — the c- prefix
// keeps them apart from every other tab's inputs in the shared edit
// form (P5 collision lesson: never reuse an existing input name).
$oldC = ($old && isset($old['crows'])) ? $old : null;
$cRowVal = function (string $sort, int $i, string $field) use ($content, $oldC) {
    if ($oldC !== null && isset($oldC['crows'][$sort][$i][$field])) return (string)$oldC['crows'][$sort][$i][$field];
    $row = $content['sorts'][$sort][$i] ?? null;
    if ($row === null) return '';
    return (string)($row[$field] ?? '');
};
// Step 4 — Viewers data for every range (seed ledger; Temporary until
// corrected in Editor Mode). Donut SVGs are server-rendered per range
// (Chart::donut, same R72 separators as the video board) so range
// switches swap markup instead of re-implementing the donut math.
$viewersRanges = [];
$viewersDonuts = [];
foreach (ProfileService::OVERVIEW_RANGES as $r) {
    $viewersRanges[$r] = ProfileService::viewersFor($p, $r);
    $viewersDonuts[$r] = Chart::donut($viewersRanges[$r]['gender']);
}
$viewers = $viewersRanges[$contentRangeKey];
$viewersRangeKey = $contentRangeKey;
// Step 5 — Followers data for every range (seed ledger; Temporary until
// corrected in Editor Mode). Donut SVGs are server-rendered per range
// (Chart::donut, same R72 separators as the video board) so range
// switches swap markup instead of re-implementing the donut math.
$followersRanges = [];
$followersDonuts = [];
foreach (ProfileService::OVERVIEW_RANGES as $r) {
    $followersRanges[$r] = ProfileService::followersFor($p, $r);
    $followersDonuts[$r] = Chart::donut($followersRanges[$r]['gender']);
}
$followers = $followersRanges[$contentRangeKey];
$followersRangeKey = $contentRangeKey;
// Step 6 — Inspiration data (seed ledger; always Temporary, no
// Editor Mode — the tab is auto/random per the brief, and the
// randomisation rules come in Step 8).
$inspiration = ProfileService::inspirationFor($p);
// One Content row (server-side initial render; the JS renderContent()
// below builds the identical markup for sort/range switches).
$contentRow = function (array $row): string {
    $thumb = $row['cover'] !== ''
        ? '<img src="' . e($row['cover']) . '" alt="" loading="lazy">'
        : '';
    return '<div class="pa-content-row">'
        . '<span class="pa-content-rank">' . (int)$row['rank'] . '</span>'
        . '<span class="pa-content-thumb">' . $thumb . '</span>'
        . '<span class="pa-content-text">'
        . '<span class="pa-content-title">' . e($row['title']) . '</span>'
        . '<span class="pa-content-metric">' . e($row['metric']) . '</span>'
        . '<span class="pa-content-date">' . e($row['date']) . '</span>'
        . '</span></div>';
};
// Step 6 — One Inspiration row (server-side initial render; the JS
// below rebuilds the identical markup for sub-tab switches). Rank
// badge (1 gold, 2 silver, 3 bronze, 4+ grey — the R37 pattern) +
// title (bold, up to 2 lines) + 🔥 views + tiny sparkline, thumbnail
// right. The badge sits on the TITLE line (centred on the title
// block), and the views line starts under the title, not under the
// badge — exactly as frames f_0437–f_0440 show.
$inspFlame = '<svg class="pa-insp-flame" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M8.5 14.5A2.5 2.5 0 0 0 11 12c0-1.38-.5-2-1-3-1.072-2.143-.224-4.054 2-6 .5 2.5 2 4.9 4 6.5 2 1.6 3 3.5 3 5.5a7 7 0 1 1-14 0c0-1.153.433-2.294 1-3a2.5 2.5 0 0 0 2.5 2.5z"/></svg>';
$inspSpark = '<svg class="pa-insp-spark" viewBox="0 0 18 12" fill="none" stroke="#d4d4d4" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><polyline points="0,8 4,8.5 7,10 11,6 14,3.5 18,1"/></svg>';
$inspRow = function (array $row) use ($inspFlame, $inspSpark): string {
    $rankClass = $row['rank'] === 1 ? 'rank-1' : ($row['rank'] === 2 ? 'rank-2' : ($row['rank'] === 3 ? 'rank-3' : 'rank-rest'));
    $thumb = $row['cover'] !== ''
        ? '<img src="' . e($row['cover']) . '" alt="" loading="lazy">'
        : '';
    return '<div class="pa-insp-row">'
        . '<div class="pa-insp-main">'
        . '<div class="pa-insp-titleline">'
        . '<span class="pa-insp-badge ' . $rankClass . '">' . (int)$row['rank'] . '</span>'
        . '<span class="pa-insp-title">' . e($row['title']) . '</span>'
        . '</div>'
        . '<div class="pa-insp-views">' . $inspFlame . '<span>' . e($row['views']) . '</span>' . $inspSpark . '</div>'
        . '</div>'
        . '<span class="pa-insp-thumb">' . $thumb . '</span>'
        . '</div>';
};
// Edit-mode form values: repost the failed POST when present, else the stored range.
$oldTiles = ($old && isset($old['tiles'])) ? $old['tiles'] : null;
$oldTraffic = ($old && isset($old['traffic'])) ? $old['traffic'] : null;
$oldSeries = ($old && isset($old['series'])) ? $old['series'] : null;
$tileVal = function (int $i, string $field) use ($ov, $oldTiles) {
    if ($oldTiles !== null && isset($oldTiles[$i][$field])) return (string)$oldTiles[$i][$field];
    $t = $ov['tiles'][$i];
    if ($field === 'raw') return $t['raw'] === null ? '' : (string)$t['raw'];
    return (string)($t[$field] ?? '');
};
$trafficVal = function (int $i, string $field) use ($ov, $oldTraffic) {
    if ($oldTraffic !== null && isset($oldTraffic[$i][$field])) return (string)$oldTraffic[$i][$field];
    $row = $ov['traffic'][$i];
    return (string)$row[$field];
};
$seriesVal = function (string $key) use ($ov, $oldSeries) {
    if ($oldSeries !== null && isset($oldSeries[$key])) return (string)$oldSeries[$key];
    // fix102: keep decimals (rewards series) — was (int) cast, which
    // silently truncated $0.50 points to 0 in the editor.
    return implode(', ', array_map(fn($v) => rtrim(rtrim(number_format((float)$v, 4, '.', ''), '0'), '.'), $ov['series'][$key] ?? []));
};
// fix102: section texts (headings/bodies/button/note) — editable in
// Editor Mode, defaults from ProfileService::OVERVIEW_TEXT_DEFAULTS.
$ovTexts = ProfileService::overviewTexts($ov);
$oldTexts = ($old && isset($old['texts'])) ? $old['texts'] : null;
$textVal = function (string $key) use ($ovTexts, $oldTexts) {
    if ($oldTexts !== null && isset($oldTexts[$key])) return (string)$oldTexts[$key];
    return (string)$ovTexts[$key];
};
$ovFieldVal = function (string $field) use ($ov, $old) {
    if ($old !== null && isset($old[$field]) && !is_array($old[$field])) return (string)$old[$field];
    return (string)($ov[$field] ?? '');
};
// Step 4 — Viewers edit-mode values: repost the failed POST when
// present, else the stored range (same pattern as the Overview).
$oldV = ($old && isset($old['vtiles']) && isset($old['gender'])) ? $old : null;
$vTileVal = function (int $i, string $field) use ($viewers, $oldV) {
    if ($oldV !== null && isset($oldV['vtiles'][$i][$field])) return (string)$oldV['vtiles'][$i][$field];
    $t = $viewers['tiles'][$i];
    if ($field === 'raw') return $t['raw'] === null ? '' : (string)$t['raw'];
    return (string)($t[$field] ?? '');
};
$vSeriesVal = function (string $key) use ($viewers, $oldV) {
    if ($oldV !== null && isset($oldV['series'][$key])) return (string)$oldV['series'][$key];
    return implode(', ', array_map(fn($v) => (string)(int)$v, $viewers['series'][$key] ?? []));
};
$vGenderVal = function (int $i, string $field) use ($viewers, $oldV) {
    if ($oldV !== null && isset($oldV['gender'][$i][$field])) return (string)$oldV['gender'][$i][$field];
    return (string)$viewers['gender'][$i][$field];
};
$vAgeVal = function (int $i, string $field) use ($viewers, $oldV) {
    if ($oldV !== null && isset($oldV['age'][$i][$field])) return (string)$oldV['age'][$i][$field];
    return (string)$viewers['age'][$i][$field];
};
$vLocVal = function (int $i, string $field) use ($viewers, $oldV) {
    if ($oldV !== null && isset($oldV['locations'][$i][$field])) return (string)$oldV['locations'][$i][$field];
    return (string)$viewers['locations'][$i][$field];
};
$vCityVal = function (int $i, int $j, string $field) use ($viewers, $oldV) {
    if ($oldV !== null && isset($oldV['cities'][$i][$j][$field])) return (string)$oldV['cities'][$i][$j][$field];
    return (string)$viewers['locations'][$i]['cities'][$j][$field];
};
// fix204: dynamic Locations editor rows. Failed Save par added/removed
// country/city rows bhi wapas waisi hi dikhti hain (old POST count).
$vEditLocations = [];
if ($oldV !== null && isset($oldV['locations']) && is_array($oldV['locations'])) {
    foreach ($oldV['locations'] as $i => $row) {
        if (!is_array($row)) continue;
        $cities = [];
        foreach ((is_array($oldV['cities'][$i] ?? null) ? $oldV['cities'][$i] : []) as $c) {
            if (is_array($c)) $cities[] = ['label' => (string)($c['label'] ?? ''), 'pct' => (string)($c['pct'] ?? '')];
        }
        $vEditLocations[] = ['label' => (string)($row['label'] ?? ''), 'pct' => (string)($row['pct'] ?? ''), 'cities' => $cities];
    }
} else {
    foreach ($viewers['locations'] as $loc) {
        $vEditLocations[] = ['label' => (string)$loc['label'], 'pct' => (string)$loc['pct'], 'cities' => $loc['cities'] ?? []];
    }
}
$vMaVal = function (string $field, ?int $i = null) use ($viewers, $oldV) {
    $ma = $viewers['most_active'];
    if ($oldV !== null && isset($oldV['most_active'][$field])) {
        $v = $oldV['most_active'][$field];
        return $i === null ? (string)$v : (string)($v[$i] ?? '');
    }
    if ($field === 'sentence') return (string)$ma['sentence'];
    return (string)($ma[$field][$i] ?? '');
};
// Step 4 — one Locations row (server-side initial render; the JS
// renderViewersLocations() below builds the identical markup for
// range switches).
$viewersLocRow = function (array $loc, bool $inSheet = false): string {
    $label = $loc['label'];
    $pct = number_format((float)$loc['pct'], 1);
    $chev = '<span class="pa-viewers-chev">›</span>';
    $head = '<span class="pa-viewers-loc-label">' . e($label) . '</span>'
        . '<span class="pa-viewers-loc-pct">' . e($pct) . '% ' . $chev . '</span>';
    return '<div class="pa-viewers-loc-row" data-pa-viewers-loc="' . e($label) . '" data-pa-viewers-loc-kind="country" role="button" tabindex="0" aria-label="Cities in ' . e($label) . '">'
        . '<div class="pa-viewers-loc-head">' . $head . '</div>'
        . '<div class="pa-viewers-loc-track"><div class="pa-viewers-loc-bar" style="width:' . e((string)max(0, min(100, (float)$loc['pct']))) . '%"></div></div></div>';
};
// Step 5 — Followers edit-mode values: repost the failed POST when
// present, else the stored range (same pattern as the Viewers).
// NOTE: the Followers inputs use f-prefixed names (ftiles, fseries,
// fgender, fage, flocations, fcities, fmost_active) — the one edit form
// is shared by all panels, so every tab's inputs are prefixed per tab:
// Overview keeps the unprefixed tiles[], Viewers uses vtiles[] (the
// unprefixed tiles[] were shared by Overview + Viewers until the P5
// fix — a full-form Overview save stored the Viewers' numbers in Post
// views / Profile views, proven by curl on the P4 tree). The f- prefix
// keeps the Followers save independent of both.
$oldF = ($old && isset($old['ftiles']) && isset($old['fgender'])) ? $old : null;
$fTileVal = function (int $i, string $field) use ($followers, $oldF) {
    if ($oldF !== null && isset($oldF['ftiles'][$i][$field])) return (string)$oldF['ftiles'][$i][$field];
    $t = $followers['tiles'][$i];
    if ($field === 'raw') return $t['raw'] === null ? '' : (string)$t['raw'];
    return (string)($t[$field] ?? '');
};
$fSeriesVal = function (string $key) use ($followers, $oldF) {
    if ($oldF !== null && isset($oldF['fseries'][$key])) return (string)$oldF['fseries'][$key];
    return implode(', ', array_map(fn($v) => (string)(int)$v, $followers['series'][$key] ?? []));
};
$fGenderVal = function (int $i, string $field) use ($followers, $oldF) {
    if ($oldF !== null && isset($oldF['fgender'][$i][$field])) return (string)$oldF['fgender'][$i][$field];
    return (string)$followers['gender'][$i][$field];
};
$fAgeVal = function (int $i, string $field) use ($followers, $oldF) {
    if ($oldF !== null && isset($oldF['fage'][$i][$field])) return (string)$oldF['fage'][$i][$field];
    return (string)$followers['age'][$i][$field];
};
$fLocVal = function (int $i, string $field) use ($followers, $oldF) {
    if ($oldF !== null && isset($oldF['flocations'][$i][$field])) return (string)$oldF['flocations'][$i][$field];
    return (string)$followers['locations'][$i][$field];
};
$fCityVal = function (int $i, int $j, string $field) use ($followers, $oldF) {
    if ($oldF !== null && isset($oldF['fcities'][$i][$j][$field])) return (string)$oldF['fcities'][$i][$j][$field];
    return (string)$followers['locations'][$i]['cities'][$j][$field];
};
// fix204: Followers dynamic Locations editor rows (Viewers jaisi).
$fEditLocations = [];
if ($oldF !== null && isset($oldF['flocations']) && is_array($oldF['flocations'])) {
    foreach ($oldF['flocations'] as $i => $row) {
        if (!is_array($row)) continue;
        $cities = [];
        foreach ((is_array($oldF['fcities'][$i] ?? null) ? $oldF['fcities'][$i] : []) as $c) {
            if (is_array($c)) $cities[] = ['label' => (string)($c['label'] ?? ''), 'pct' => (string)($c['pct'] ?? '')];
        }
        $fEditLocations[] = ['label' => (string)($row['label'] ?? ''), 'pct' => (string)($row['pct'] ?? ''), 'cities' => $cities];
    }
} else {
    foreach ($followers['locations'] as $loc) {
        $fEditLocations[] = ['label' => (string)$loc['label'], 'pct' => (string)$loc['pct'], 'cities' => $loc['cities'] ?? []];
    }
}
$fMaVal = function (string $field, ?int $i = null) use ($followers, $oldF) {
    $ma = $followers['most_active'];
    if ($oldF !== null && isset($oldF['fmost_active'][$field])) {
        $v = $oldF['fmost_active'][$field];
        return $i === null ? (string)$v : (string)($v[$i] ?? '');
    }
    if ($field === 'sentence') return (string)$ma['sentence'];
    return (string)($ma[$field][$i] ?? '');
};
// Step 5 — one Locations row (server-side initial render; the JS
// renderFollowersLocations() below builds the identical markup for
// range switches).
$followersLocRow = function (array $loc, bool $inSheet = false): string {
    $label = $loc['label'];
    $pct = number_format((float)$loc['pct'], 1);
    $chev = '<span class="pa-followers-chev">›</span>';
    $head = '<span class="pa-followers-loc-label">' . e($label) . '</span>'
        . '<span class="pa-followers-loc-pct">' . e($pct) . '% ' . $chev . '</span>';
    return '<div class="pa-followers-loc-row" data-pa-followers-loc="' . e($label) . '" data-pa-followers-loc-kind="country" role="button" tabindex="0" aria-label="Cities in ' . e($label) . '">'
        . '<div class="pa-followers-loc-head">' . $head . '</div>'
        . '<div class="pa-followers-loc-track"><div class="pa-followers-loc-bar" style="width:' . e((string)max(0, min(100, (float)$loc['pct']))) . '%"></div></div></div>';
};
$dates = ProfileService::overviewDates($ov);
$fmtDateShort = function (string $d): string {
    $ts = strtotime($d);
    return $ts === false ? $d : date('M j', $ts);
};
?>
<div class="pa-page">
  <?php if ($edit): ?><form method="post" action="/profiles/<?= (int)$p['id'] ?>/analytics"><?php endif; ?>
  <?php if ($edit): ?><?= Csrf::field() ?><input type="hidden" name="fx_edit_version" value="<?= (int)($p['edit_version'] ?? 0) ?>"><input type="hidden" name="range" value="<?= e($baseRange) ?>"><input type="hidden" name="tab" id="pa-edit-tab" value="<?= e($tab) ?>"><?php endif; ?>
  <header class="pa-head">
    <?php if ($edit): ?>
      <a class="pf-ic-btn" href="/profiles/<?= (int)$p['id'] ?>/analytics?range=<?= e($range) ?>&tab=<?= e($tab) ?>" aria-label="Cancel editing" title="Cancel"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><path d="M5 5l14 14M19 5L5 19"/></svg></a>
    <?php else: ?>
      <?php /* fix80: back arrow redrawn from the real TikTok shot —
             measured ink x 17.9-37.6, y 17.9-34.5 CSS: a left-arrow
             WITH a horizontal shaft (2.2 thick), not a chevron.
             The 28px SVG sits flush-left in the button (x=16), so
             the path below renders on the real ink box (stroke 1.9
             viewBox units = 2.2 CSS; round caps inset the vertices
             by the cap radius so the RENDERED ink matches). */ ?>
      <a class="pf-ic-btn pa-back-btn" href="/profiles/<?= (int)$p['id'] ?>/studio" aria-label="Back to TikTok Studio" title="Back to TikTok Studio"><svg class="pa-back-svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round"><path d="M2.6 10.5H17.6M9.5 4.3L2.6 10.5 9.5 16.6"/></svg></a>
    <?php endif; ?>
    <?php if ($edit): ?>
      <h1 class="pa-title">Analytics</h1>
      <button class="pf-save-btn" type="submit">Save</button>
    <?php else: ?>
      <a class="pa-title-link" href="/profiles/<?= (int)$p['id'] ?>/analytics?range=<?= e($range) ?>&tab=<?= e($tab) ?>&mode=edit" title="Edit Analytics (Editor Mode)"><h1 class="pa-title">Analytics</h1></a>
    <?php endif; ?>
  </header>
  <?php if ($errors): ?>
    <div class="flash err" style="margin:8px 16px 0"><b>Could not save — please fix these:</b><br><?= implode('<br>', array_map(fn($x) => e($x), $errors)) ?></div>
  <?php endif; ?>
  <?php $tempData = $tab === 'viewers' ? $viewers : ($tab === 'followers' ? $followers : ($tab === 'inspiration' ? $inspiration : ($tab === 'content' ? $contentRanges[$contentRangeKey] : $ov))); ?>
  <?php if (!$edit): ?>
    <div class="pa-temp-row"<?= (($tempData['is_temp'] ?? true) && !($reviewed[$tab] ?? false)) ? '' : ' style="display:none"' ?>><span class="pa-temp-pill">Temporary</span><span class="pa-temp-note" id="pa-temp-note"><?= $tab === 'viewers' ? 'Viewers numbers are placeholders — tap “Analytics” above to correct them in Editor Mode.' : ($tab === 'followers' ? 'Followers numbers are placeholders — tap “Analytics” above to correct them in Editor Mode.' : ($tab === 'inspiration' ? 'Inspiration topics are placeholders from the recording’s values ledger (Dec 7, 2026).' : ($tab === 'content' ? 'Top posts are placeholders — tap “Analytics” above to correct them in Editor Mode.' : 'Overview numbers are placeholders — tap “Analytics” above to correct them in Editor Mode.'))) ?></span></div>
  <?php endif; ?>
  <nav class="pa-tabs" role="tablist" aria-label="Analytics sections">
    <?php foreach ($tabs as [$key, $label]): ?>
      <button type="button" role="tab" class="pa-tab<?= $tab === $key ? ' on' : '' ?>" data-pa-tab="<?= e($key) ?>" aria-selected="<?= $tab === $key ? 'true' : 'false' ?>"><?= e($label) ?></button>
    <?php endforeach; ?>
    <span class="pa-tab-underline" aria-hidden="true"></span>
  </nav>

  <?php /* ---- Overview panel ---- */ ?>
  <div class="pa-panel" data-pa-panel="overview"<?= $tab === 'overview' ? '' : ' hidden' ?>>
    <div class="pa-pills" role="group" aria-label="Date range">
      <?php foreach ($pills as [$key, $label]): ?>
        <?php if ($edit): ?>
          <a class="pa-pill<?= $range === $key ? ' on' : '' ?>" href="/profiles/<?= (int)$p['id'] ?>/analytics?range=<?= e($key) ?>&tab=overview&mode=edit"><?= e($label) ?><?= $key === 'custom' ? ' ⌄' : '' ?></a>
        <?php else: ?>
          <button type="button" class="pa-pill<?= $range === $key ? ' on' : '' ?>" data-pa-range="<?= e($key) ?>"><?= e($label) ?><?= $key === 'custom' ? ' ⌄' : '' ?></button>
        <?php endif; ?>
      <?php endforeach; ?>
    </div>

    <section class="pa-card pa-km-card">
      <div class="pa-card-head">
        <h2 data-pa-text="km_heading"><?= e($ovTexts['km_heading']) ?></h2>
        <span class="pa-info" title="Key metrics for the selected date range">i</span>
      </div>
      <?php if ($edit): ?><input class="pa-in pa-date-in" type="text" name="date_label" value="<?= e($ovFieldVal('date_label')) ?>" aria-label="Date range label"><?php else: ?><p class="pa-date-label" data-pa-date-label><?= e($ov['date_label']) ?></p><?php endif; ?>
      <div class="pa-tiles">
        <?php foreach ($ov['tiles'] as $i => $t): ?>
          <?php $key = $keys[$i]; ?>
          <div class="pa-tile<?= $i === 0 ? ' on' : '' ?>" data-pa-tile="<?= e($key) ?>"<?= $edit ? '' : ' role="button" tabindex="0" aria-label="Show ' . e($t['label']) . ' chart"' ?>>
            <?php if ($edit): ?>
              <span class="pa-tile-label" data-pa-tile-label><?= e($t['label']) ?></span>
              <input class="pa-in pa-tile-input" id="tile-<?= $i ?>-raw" type="text" inputmode="decimal" name="tiles[<?= $i ?>][raw]" value="<?= e($tileVal($i, 'raw')) ?>" aria-label="<?= e($t['label']) ?> value" placeholder="<?= $key === 'rewards' ? '0.00 (empty = –)' : '0' ?>">
              <span class="pa-tile-delta-edit">
                <input class="pa-in pa-delta-input" type="text" name="tiles[<?= $i ?>][delta_abs]" value="<?= e($tileVal($i, 'delta_abs')) ?>" aria-label="<?= e($t['label']) ?> change" placeholder="+0">
                <input class="pa-in pa-delta-input" type="text" name="tiles[<?= $i ?>][delta_pct]" value="<?= e($tileVal($i, 'delta_pct')) ?>" aria-label="<?= e($t['label']) ?> change percent" placeholder="+0%">
              </span>
            <?php else: ?>
              <span class="pa-tile-label" data-pa-tile-label><?= e($t['label']) ?></span>
              <span class="pa-tile-val" data-pa-tile-val><?= e(ProfileService::overviewTileDisplay($key, $t['raw'])) ?></span>
              <?php if ($t['delta_abs'] !== null): ?>
                <?php $dz = $paDeltaZero($t); ?><span class="pa-delta <?= $dz ? 'zero' : (($t['dir'] ?? 'up') === 'down' ? 'down' : 'up') ?>" data-pa-tile-delta><?php if (!$dz): ?><span class="pa-tri"><?= $paDeltaArrow ?></span> <?php endif; ?><span class="pa-delta-abs"><?= e($t['delta_abs']) ?></span><?php if ($t['delta_pct'] !== null): ?> <span class="pa-delta-pct">(<?= e($t['delta_pct']) ?>)</span><?php endif; ?></span>
              <?php else: ?>
                <!-- fix79: 365d tiles carry no delta — real TikTok still
                     shows a BLANK delta line, so the tile keeps its third
                     row and the same height in every range. -->
                <span class="pa-delta pa-delta-blank" data-pa-tile-delta aria-hidden="true">&nbsp;</span>
              <?php endif; ?>
            <?php endif; ?>
          </div>
        <?php endforeach; ?>
      </div>
        <?php if (!$edit): ?>
        <div class="pa-chart" id="pa-chart" aria-label="Per-day chart">
          <svg id="pa-chart-svg" viewBox="0 0 560 320" role="img" aria-label="Per-day chart"></svg>
          <div class="pa-tooltip" id="pa-tooltip" hidden></div>
        </div>
        <?php else: ?>
        <?php /* fix102 (user design): Editor Mode = step-by-step named
                 graph sections, one per Key metric — Post views,
                 Profile views, Likes, Comments, Shares AND Est.
                 rewards (flat at zero until earning, still a real
                 drag-editable graph). Drag points up/down, graph
                 redraws live, no typing quantities. View mode above
                 stays exact real TikTok. */ ?>
        <div class="pa-graph-sections">
          <p class="pa-drag-hint">Value = us din ki quantity (views / viewers / followers). Label = date. Pehle neeche Chart axis set karo (upar wali line ki value), phir dots drag karo — Fine ON = slow exact drag, +/- = exact step, value mein 3.7K bhi likh sakte ho.</p>
          <?php foreach ($ov['tiles'] as $i => $t): ?>
            <?php $key = $keys[$i]; ?>
            <section class="pa-graph-section" data-pa-graph="<?= e($key) ?>">
              <h3 class="pa-graph-name"><?= e($t['label']) ?></h3>
              <span class="pa-source-pill"><?= (($ov['is_temp'] ?? true) && !($reviewed['overview'] ?? false)) ? 'Temporary — correct from your own TikTok Studio record' : 'Manual entry — corrected from your own TikTok Studio record' ?></span>
              <div class="pa-chart pa-chart-edit">
                <svg id="pa-chart-svg-<?= e($key) ?>" viewBox="0 0 560 320" role="img" aria-label="<?= e($t['label']) ?> graph"></svg>
                <div class="pa-tooltip" id="pa-tooltip-<?= e($key) ?>" hidden></div>
              </div>
              <div class="pa-dp-head"><h4>Data points</h4><button type="button" class="pa-add-point" data-pa-add="<?= e($key) ?>">+ Add point</button></div>
              <button type="button" class="pa-add-point" data-pa-autofill="<?= e($key) ?>">Auto Fill Graph</button>
              <p class="pa-drag-hint">Drag dots to reshape. Edit label (date) and value per point.</p>
              <div class="pa-dp-cols"><span>LABEL (DATE)</span><span>VALUE</span><span></span></div>
              <div class="pa-dp-rows" data-pa-rows="<?= e($key) ?>">
                <?php foreach (($ov['series'][$key] ?? []) as $pi => $pv): ?>
                  <?php $plabel = $ov['series_labels'][$key][$pi] ?? $fmtDateShort($dates[$pi] ?? ''); ?>
                  <div class="pa-dp-row">
                    <input class="pa-dp-label" type="text" value="<?= e($plabel) ?>" aria-label="<?= e($t['label']) ?> point <?= $pi + 1 ?> label">
                    <input class="pa-dp-value" type="text" inputmode="decimal" value="<?= e(rtrim(rtrim(number_format((float)$pv, 4, '.', ''), '0'), '.')) ?>" aria-label="<?= e($t['label']) ?> point <?= $pi + 1 ?> value">
                    <span class="pa-dp-ctl"><button type="button" class="pa-dp-up" aria-label="Move point up">↑</button><button type="button" class="pa-dp-down" aria-label="Move point down">↓</button><button type="button" class="pa-dp-del" aria-label="Delete point">×</button></span>
                  </div>
                <?php endforeach; ?>
              </div>
              <input type="hidden" name="points_json[<?= e($key) ?>]" value="">
            </section>
          <?php endforeach; ?>
        </div>
        <?php endif; ?>
        <p class="pa-rewards-note" id="pa-rewards-note" hidden><span class="pa-info" aria-hidden="true">i</span><span data-pa-text="rewards_note"><?= e($ovTexts['rewards_note']) ?></span></p>
        <div class="pa-rewards-btn" id="pa-rewards-btn" data-pa-text="rewards_btn" hidden><?= e($ovTexts['rewards_btn']) ?></div>
      <?php if ($edit): ?>
        <div class="pa-series-edit">
          <details class="pa-series-details">
          <summary>Typed chart values (optional)</summary>
          <p class="pa-series-hint">Dates run <?= e($fmtDateShort($dates[0] ?? '')) ?> → <?= e($fmtDateShort($dates[count($dates) - 1] ?? '')) ?>. Leave a series empty to keep its current values.</p>
          <?php foreach ($ov['tiles'] as $i => $t): ?>
            <?php $key = $keys[$i]; ?>
            <label class="pa-series-label" for="series-<?= e($key) ?>"><?= e($t['label']) ?> (per day)</label>
            <textarea class="pa-in pa-series-input" id="series-<?= e($key) ?>" name="series[<?= e($key) ?>]" rows="2"><?= e($seriesVal($key)) ?></textarea>
          <?php endforeach; ?>
          </details>
          <h3 style="margin-top:16px">Chart labels</h3>
          <p class="pa-series-hint">Har graph ke apne labels — Y-axis, X-axis aur chart start date har metric ke liye alag correct kar sakte ho. Jo label nahi badloge wo graph ke saath khud rescale hoga.</p>
          <?php foreach ($ov['tiles'] as $i => $t): ?>
            <?php $key = $keys[$i];
              $clAxis = ProfileService::overviewAxisFor($ov, $key);
              $clX = ProfileService::overviewXFor($ov, $key);
              $clStart = ProfileService::overviewChartStartFor($ov, $key);
              $clOld = $old['chart_labels'][$key] ?? null; ?>
            <h4 class="pa-graph-name" style="margin-top:14px"><?= e($t['label']) ?></h4>
            <label class="pa-series-label">Y-axis (top / middle / bottom)</label>
            <span class="pa-axis-edit">
              <?php foreach ([0, 1, 2] as $ai): ?><input class="pa-in pa-axis-in" type="text" name="chart_labels[<?= e($key) ?>][y_axis][<?= $ai ?>]" value="<?= e((string)($clOld['y_axis'][$ai] ?? $clAxis[$ai] ?? '')) ?>" aria-label="<?= e($t['label']) ?> Y-axis label <?= $ai + 1 ?>" data-pa-cl="<?= e($key) ?>" data-pa-cl-field="y_axis" data-pa-cl-i="<?= $ai ?>"><?php endforeach; ?>
            </span>
            <label class="pa-series-label">X-axis (start / end)</label>
            <span class="pa-axis-edit">
              <input class="pa-in pa-axis-in" type="text" name="chart_labels[<?= e($key) ?>][x_start]" value="<?= e((string)($clOld['x_start'] ?? $clX[0])) ?>" aria-label="<?= e($t['label']) ?> X-axis start label" data-pa-cl="<?= e($key) ?>" data-pa-cl-field="x_start">
              <input class="pa-in pa-axis-in" type="text" name="chart_labels[<?= e($key) ?>][x_end]" value="<?= e((string)($clOld['x_end'] ?? $clX[1])) ?>" aria-label="<?= e($t['label']) ?> X-axis end label" data-pa-cl="<?= e($key) ?>" data-pa-cl-field="x_end">
            </span>
            <label class="pa-series-label" for="pa-chart-start-<?= e($key) ?>">Chart start date</label>
            <input class="pa-in" id="pa-chart-start-<?= e($key) ?>" type="date" name="chart_labels[<?= e($key) ?>][chart_start]" value="<?= e((string)($clOld['chart_start'] ?? $clStart)) ?>" data-pa-cl="<?= e($key) ?>" data-pa-cl-field="chart_start">
          <?php endforeach; ?>
          <h3 style="margin-top:16px">Rewards texts</h3>
          <label class="pa-series-label" for="pa-rewards-btn-in">Button text</label>
          <input class="pa-in pa-text-in" id="pa-rewards-btn-in" type="text" name="texts[rewards_btn]" value="<?= e($textVal('rewards_btn')) ?>">
          <label class="pa-series-label" for="pa-rewards-note-in">365-day note</label>
          <input class="pa-in pa-text-in" id="pa-rewards-note-in" type="text" name="texts[rewards_note]" value="<?= e($textVal('rewards_note')) ?>">
        </div>
      <?php endif; ?>
    </section>

    <?php if (!$edit): ?>
    <!-- fix101: real TikTok shows an "Article link metrics" card
         (heading + View all + skeleton tiles) ONLY while a range
         switch loads; loaded Overview goes Key metrics -> Traffic
         directly in every range (recording 2026-12-10). -->
    <section class="pa-card pa-article-card" id="pa-article-card" hidden>
      <div class="pa-card-head">
        <h2 data-pa-text="article_heading"><?= e($ovTexts['article_heading']) ?></h2>
        <span class="pa-info" title="Article link metrics for the selected date range">i</span>
        <span class="pa-view-all">View all &rsaquo;</span>
      </div>
      <div class="pa-tiles pa-skel-tiles"><div class="pa-skel-box"></div><div class="pa-skel-box"></div></div>
    </section>
    <?php endif; ?>

    <section class="pa-card pa-traffic-card">
      <div class="pa-card-head">
        <h2 data-pa-text="traffic_heading"><?= e($ovTexts['traffic_heading']) ?></h2>
        <span class="pa-info" title="Where your profile views came from">i</span>
      </div>
      <?php if ($edit): ?><p class="pa-drag-hint">Drag a bar left / right to set its %. Drag dots to reshape — same system as the graphs.</p><?php endif; ?>
      <div class="pa-traffic">
        <?php foreach ($ov['traffic'] as $i => $row): ?>
          <div class="pa-traffic-row">
            <?php if ($edit): ?>
              <input class="pa-in pa-traffic-label-in" type="text" name="traffic[<?= $i ?>][label]" value="<?= e($trafficVal($i, 'label')) ?>" aria-label="Traffic source <?= $i + 1 ?> name">
              <span class="pa-traffic-pct-wrap"><input class="pa-in pa-traffic-pct-in" type="text" inputmode="decimal" name="traffic[<?= $i ?>][pct]" value="<?= e($trafficVal($i, 'pct')) ?>" aria-label="Traffic source <?= $i + 1 ?> percent"> %</span>
            <?php else: ?>
              <span class="pa-traffic-label" data-pa-traffic-label><?= e($row['label']) ?></span>
              <span class="pa-traffic-pct" data-pa-traffic-pct><?= e(number_format((float)$row['pct'], 1)) ?>%</span>
            <?php endif; ?>
            <div class="pa-traffic-track<?= $edit ? ' pa-traffic-track-edit' : '' ?>"><div class="pa-traffic-bar" data-pa-traffic-bar style="width:<?= e((string)max(0, min(100, (float)$row['pct']))) ?>%"></div><?php if ($edit): ?><span class="pa-traffic-handle" style="left:<?= e((string)max(0, min(100, (float)$row['pct']))) ?>%" aria-hidden="true"></span><?php endif; ?></div>
          </div>
        <?php endforeach; ?>
      </div>
    </section>

    <section class="pa-card">
      <div class="pa-card-head">
        <h2 data-pa-text="search_heading"><?= e($ovTexts['search_heading']) ?></h2>
        <span class="pa-info" title="Search queries that led viewers to your profile">i</span>
      </div>
      <p class="pa-empty" data-pa-text="search_body"><?= e($ovTexts['search_body']) ?></p>
    </section>

    <div class="pa-want-card">
      <div>
        <h3 data-pa-text="want_heading"><?= e($ovTexts['want_heading']) ?></h3>
        <p data-pa-text="want_body"><?= e($ovTexts['want_body']) ?></p>
      </div>
      <span class="pa-chev" aria-hidden="true"><svg viewBox="0 0 7 12" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"><path d="M0.8 0.8L6.2 6 0.8 11.2"/></svg></span>
    </div>
    <?php if (($ov['is_temp'] ?? true) && !($reviewed['overview'] ?? false)): ?>
      <p class="pa-note">Temporary — these Overview numbers are placeholders from the recording's values ledger. Correct them in Editor Mode (tap “Analytics” above) from your own TikTok Studio record; the Temporary pill clears once you save.</p>
    <?php endif; ?>
  </div>

  <?php /* ---- Content panel (Step 3) — "Your top posts", no editing ---- */ ?>
  <div class="pa-panel" data-pa-panel="content"<?= $tab === 'content' ? '' : ' hidden' ?>>
    <div class="pa-pills" role="group" aria-label="Date range">
      <?php foreach ($pills as [$key, $label]): ?>
        <?php if ($edit): ?>
          <a class="pa-pill<?= $range === $key ? ' on' : '' ?>" href="/profiles/<?= (int)$p['id'] ?>/analytics?range=<?= e($key) ?>&tab=content&mode=edit"><?= e($label) ?><?= $key === 'custom' ? ' ⌄' : '' ?></a>
        <?php else: ?>
          <button type="button" class="pa-pill<?= $range === $key ? ' on' : '' ?>" data-pa-range="<?= e($key) ?>"><?= e($label) ?><?= $key === 'custom' ? ' ⌄' : '' ?></button>
        <?php endif; ?>
      <?php endforeach; ?>
    </div>
    <section class="pa-card">
      <div class="pa-content-head">
        <h2>Your top posts</h2>
        <span class="pa-info" title="Your top posts for the selected date range">i</span>
      </div>
      <?php if ($edit): ?>
        <p class="pa-series-hint">Content auto setup hai — fetched videos ke real views/likes se rank khud banta hai (Most views / Most likes top par, range ke hisaab se). Edit karne ki zaroorat nahi.</p>
      <?php endif; ?>
        <div class="pa-sort-pills" role="group" aria-label="Sort top posts">
          <?php foreach ($contentSorts as [$skey, $slabel]): ?>
            <button type="button" class="pa-sort-pill<?= $skey === 'views' ? ' on' : '' ?>" data-pa-sort="<?= e($skey) ?>"><?= e($slabel) ?></button>
          <?php endforeach; ?>
        </div>
        <div class="pa-content-list" id="pa-content-list" aria-live="polite">
          <?php if ($contentRows): ?>
            <?php foreach ($contentRows as $row): ?><?= $contentRow($row) ?><?php endforeach; ?>
          <?php else: ?>
            <p class="pa-empty">No top posts recorded for this range yet.</p>
            </div>
      <?php endif; ?>
    </section>
    <p class="pa-note" id="pa-content-note"<?= (($content['is_temp'] ?? true) && !($reviewed['content'] ?? false)) ? '' : ' style="display:none"' ?>>Temporary — these top posts are placeholders from the recording's values ledger (Dec 4, 2026). Per-range values are TikTok Studio data the profile fetch does not return, so rows the recording didn't show are left out rather than guessed.</p>
  </div>

  <?php /* ---- Viewers panel (Step 4, spec §5, frames f_0203–f_0335) ----
    Key metrics (Total/New tiles + per-day line chart; New selected
    shows the blue New line + grey Returning line + legend), Viewer
    insights (Gender donut / Age bars / Locations top-5 + sheets),
    Most active times (Hours/Days bar charts + sentence), Creators
    row, Posts list. All values are the recording's ledger (seed) and
    Temporary until corrected in Editor Mode (per range). */ ?>
  <div class="pa-panel" data-pa-panel="viewers"<?= $tab === 'viewers' ? '' : ' hidden' ?>>
    <div class="pa-pills" role="group" aria-label="Date range">
      <?php foreach ($pills as [$key, $label]): ?>
        <?php if ($edit): ?>
          <a class="pa-pill<?= $viewersRangeKey === $key ? ' on' : '' ?>" href="/profiles/<?= (int)$p['id'] ?>/analytics?range=<?= e($key) ?>&tab=viewers&mode=edit"><?= e($label) ?><?= $key === 'custom' ? ' ⌄' : '' ?></a>
        <?php else: ?>
          <button type="button" class="pa-pill<?= $viewersRangeKey === $key ? ' on' : '' ?>" data-pa-viewers-range="<?= e($key) ?>"><?= e($label) ?><?= $key === 'custom' ? ' ⌄' : '' ?></button>
        <?php endif; ?>
      <?php endforeach; ?>
    </div>

    <section class="pa-card pa-viewers-km-card">
      <div class="pa-card-head">
        <h2>Key metrics</h2>
        <span class="pa-info" title="Key metrics for the selected date range">i</span>
      </div>
      <?php if ($edit): ?><input class="pa-in pa-date-input" type="text" name="vdate_label" value="<?= e($oldV['vdate_label'] ?? $viewers['date_label']) ?>" aria-label="Viewers date range label"><?php else: ?><p class="pa-date-label" data-pa-viewers-date-label><?= e($viewers['date_label']) ?></p><?php endif; ?>
      <div class="pa-tiles">
        <?php foreach ($viewers['tiles'] as $i => $t): ?>
          <?php $vkey = $i === 0 ? 'total' : 'new'; ?>
          <div class="pa-tile<?= $i === 0 ? ' on' : '' ?>" data-pa-viewers-tile="<?= e($vkey) ?>"<?= $edit ? '' : ' role="button" tabindex="0" aria-label="Show ' . e($t['label']) . ' chart"' ?>>
            <?php if ($edit): ?>
              <label class="pa-tile-label" for="vtile-<?= $i ?>-raw"><?= e($t['label']) ?></label>
              <input class="pa-in pa-tile-input" id="vtile-<?= $i ?>-raw" type="text" inputmode="decimal" name="vtiles[<?= $i ?>][raw]" value="<?= e($vTileVal($i, 'raw')) ?>" aria-label="<?= e($t['label']) ?> value" placeholder="0">
              <span class="pa-tile-delta-edit">
                <input class="pa-in pa-delta-input" type="text" name="vtiles[<?= $i ?>][delta_abs]" value="<?= e($vTileVal($i, 'delta_abs')) ?>" aria-label="<?= e($t['label']) ?> change" placeholder="+0">
                <input class="pa-in pa-delta-input" type="text" name="vtiles[<?= $i ?>][delta_pct]" value="<?= e($vTileVal($i, 'delta_pct')) ?>" aria-label="<?= e($t['label']) ?> change percent" placeholder="+0%">
              </span>
            <?php else: ?>
              <span class="pa-tile-label"><?= e($t['label']) ?></span>
              <span class="pa-tile-val" data-pa-viewers-tile-val><?= e($t['display']) ?></span>
              <?php if ($t['delta_abs'] !== null): ?>
                <?php $dz = $paDeltaZero($t); ?><span class="pa-delta <?= $dz ? 'zero' : (($t['dir'] ?? 'up') === 'down' ? 'down' : 'up') ?>" data-pa-viewers-tile-delta><?php if (!$dz): ?><span class="pa-tri"><?= $paDeltaArrow ?></span> <?php endif; ?><span class="pa-delta-abs"><?= e($t['delta_abs']) ?></span><?php if ($t['delta_pct'] !== null): ?> <span class="pa-delta-pct">(<?= e($t['delta_pct']) ?>)</span><?php endif; ?></span>
              <?php else: ?>
                <!-- fix79: blank delta line (same as Overview) so the
                     tile keeps its height in a range with no deltas. -->
                <span class="pa-delta pa-delta-blank" data-pa-viewers-tile-delta aria-hidden="true">&nbsp;</span>
              <?php endif; ?>
            <?php endif; ?>
          </div>
        <?php endforeach; ?>
      </div>
      <?php if (!$edit): ?>
        <div class="pa-viewers-legend" id="pa-viewers-legend" hidden><span><i class="pa-viewers-legend-dot" style="background:#0374d8"></i>New viewers</span><span><i class="pa-viewers-legend-dot" style="background:#9ca3af"></i>Returning viewers</span></div>
        <div class="pa-chart" id="pa-viewers-chart" aria-label="Viewers per-day chart">
          <svg id="pa-viewers-chart-svg" viewBox="0 0 560 300" role="img" aria-label="Viewers per-day chart"></svg>
          <div class="pa-tooltip" id="pa-viewers-tooltip" hidden></div>
        </div>
      <?php else: ?>
        <div class="pa-graph-sections">
          <p class="pa-drag-hint">Value = us din ki quantity (views / viewers / followers). Label = date. Pehle neeche Chart axis set karo (upar wali line ki value), phir dots drag karo — Fine ON = slow exact drag, +/- = exact step, value mein 3.7K bhi likh sakte ho.</p>
          <?php foreach ([['total', 'Total viewers'], ['new', 'New viewers'], ['returning', 'Returning viewers']] as [$skey, $slabel]): ?>
            <section class="pa-graph-section" data-pa-vgraph="<?= e($skey) ?>">
              <h3 class="pa-graph-name"><?= e($slabel) ?></h3>
              <span class="pa-source-pill"><?= (($viewers['is_temp'] ?? true) && !($reviewed['viewers'] ?? false)) ? 'Temporary — correct from your own TikTok Studio record' : 'Manual entry — corrected from your own TikTok Studio record' ?></span>
              <div class="pa-chart pa-chart-edit"><svg id="pa-vchart-svg-<?= e($skey) ?>" viewBox="0 0 560 320" role="img" aria-label="<?= e($slabel) ?> graph"></svg></div>
              <div class="pa-dp-head"><h4>Data points</h4><button type="button" class="pa-add-point" data-pa-vadd="<?= e($skey) ?>">+ Add point</button></div>
              <button type="button" class="pa-add-point" data-pa-vautofill="<?= e($skey) ?>">Auto Fill Graph</button>
              <p class="pa-drag-hint">Drag dots to reshape. Edit label (date) and value per point.</p>
              <div class="pa-dp-cols"><span>LABEL (DATE)</span><span>VALUE</span><span></span></div>
              <div class="pa-dp-rows" data-pa-vrows="<?= e($skey) ?>">
                <?php $vCnt = count($viewers['series'][$skey] ?? []); foreach (($viewers['series'][$skey] ?? []) as $pi => $pv): ?>
                  <?php /* fix210: points days se kam hon (28d ke 7 points) to dates poori range par phailti hain — pehla Nov 16, aakhri Dec 13. */ $vOff = $vCnt > 1 ? (int)round($pi * ((int)$viewers['days'] - 1) / ($vCnt - 1)) : 0; ?>
                  <div class="pa-dp-row">
                    <input class="pa-dp-label" type="text" value="<?= e($viewers['series_labels'][$skey][$pi] ?? $fmtDateShort(date('Y-m-d', strtotime($viewers['chart_start'] . ' +' . $vOff . ' days')))) ?>" aria-label="<?= e($slabel) ?> point <?= $pi + 1 ?> label">
                    <input class="pa-dp-value" type="text" inputmode="decimal" value="<?= e(rtrim(rtrim(number_format((float)$pv, 4, '.', ''), '0'), '.')) ?>" aria-label="<?= e($slabel) ?> point <?= $pi + 1 ?> value">
                    <span class="pa-dp-ctl"><button type="button" class="pa-dp-up" aria-label="Move point up">↑</button><button type="button" class="pa-dp-down" aria-label="Move point down">↓</button><button type="button" class="pa-dp-del" aria-label="Delete point">×</button></span>
                  </div>
                <?php endforeach; ?>
              </div>
              <input type="hidden" name="vpoints_json[<?= e($skey) ?>]" value="">
            </section>
          <?php endforeach; ?>
        </div>
        <div class="pa-series-edit">
          <details class="pa-series-details"><summary>Typed chart values (optional)</summary>
          <h3>Chart data — one value per day (<?= (int)$viewers['days'] ?> values, comma-separated)</h3>
          <p class="pa-series-hint">Dates run <?= e($fmtDateShort($viewers['chart_start'])) ?> → <?= e($fmtDateShort($viewers['chart_end'])) ?>. Leave a series empty to keep its current values.</p>
          <?php foreach ([['total', 'Total viewers'], ['new', 'New viewers'], ['returning', 'Returning viewers']] as [$skey, $slabel]): ?>
            <label class="pa-series-label" for="vseries-<?= e($skey) ?>"><?= e($slabel) ?> (per day)</label>
            <textarea class="pa-in pa-series-input" id="vseries-<?= e($skey) ?>" name="series[<?= e($skey) ?>]" rows="2"><?= e($vSeriesVal($skey)) ?></textarea>
          <?php endforeach; ?>
          </details>
          <h3 style="margin-top:16px">Chart axis (exact graph ke liye pehle ye set karo)</h3>
          <p class="pa-series-hint">Y-axis = right side wali 3 lines ki values (top / middle / bottom), jaise real screenshot mein 16.9K / 11.3K / 5.6K. X-axis = graph ke neeche start / end date. Axis set karne ke baad dots drag karne se shape rescale nahi hoga.</p>
          <?php foreach ([['vaxis_total', 'Total viewers Y-axis', $viewers['y_axis_total'] ?? []], ['vaxis_new', 'New viewers Y-axis', $viewers['y_axis_new'] ?? []], ['vaxis_returning', 'Returning viewers Y-axis', $viewers['y_axis_returning'] ?? ProfileService::viewersYAxis($viewers['series']['returning'] ?? [])]] as [$axName, $axLabel, $axVals]): ?>
            <label class="pa-series-label"><?= e($axLabel) ?></label>
            <span class="pa-axis-edit">
              <?php foreach ([0, 1, 2] as $ai): ?><input class="pa-in pa-axis-in" type="text" name="<?= e($axName) ?>[<?= $ai ?>]" value="<?= e((string)($axVals[$ai] ?? '')) ?>" aria-label="<?= e($axLabel) ?> <?= $ai + 1 ?>"><?php endforeach; ?>
            </span>
          <?php endforeach; ?>
          <label class="pa-series-label">X-axis (start / end)</label>
          <span class="pa-axis-edit">
            <input class="pa-in pa-axis-in" type="text" name="vx_start" value="<?= e((string)($viewers['x_start'] ?? '')) ?>" aria-label="Viewers X-axis start">
            <input class="pa-in pa-axis-in" type="text" name="vx_end" value="<?= e((string)($viewers['x_end'] ?? '')) ?>" aria-label="Viewers X-axis end">
          </span>
          <label class="pa-series-label" for="pa-vchart-start">Chart start date</label>
          <input class="pa-in" id="pa-vchart-start" type="date" name="vchart_start" value="<?= e((string)($viewers['chart_start'] ?? '')) ?>">
        </div>
      <?php endif; ?>
    </section>

    <section class="pa-card pa-viewers-insights-card">
      <div class="pa-card-head">
        <h2>Viewer insights</h2>
        <span class="pa-info" title="Who your viewers are">i</span>
      </div>
      <div class="pa-sort-pills" role="group" aria-label="Viewer insights">
        <?php foreach ([['gender', 'Gender'], ['age', 'Age'], ['locations', 'Locations']] as [$skey, $slabel]): ?>
          <button type="button" class="pa-sort-pill<?= $skey === 'gender' ? ' on' : '' ?>" data-pa-viewers-sub="<?= e($skey) ?>"><?= e($slabel) ?></button>
        <?php endforeach; ?>
      </div>
      <div class="pa-viewers-subpanel" data-pa-viewers-subpanel="gender">
        <?php if ($edit): ?>
          <div class="pa-viewers-edit-block">
            <h3>Gender split (percentages — manual, total 100% yourself)</h3>
            <?php foreach ($viewers['gender'] as $i => $g): ?>
              <div class="pa-viewers-edit-row">
                <input class="pa-in pa-viewers-edit-label" type="text" name="gender[<?= $i ?>][label]" value="<?= e($vGenderVal($i, 'label')) ?>" aria-label="Gender row <?= $i + 1 ?> label">
                <span class="pa-viewers-edit-pct-wrap"><input class="pa-in pa-viewers-edit-pct" type="text" inputmode="decimal" name="gender[<?= $i ?>][pct]" value="<?= e($vGenderVal($i, 'pct')) ?>" aria-label="Gender row <?= $i + 1 ?> percent"> %</span>
              </div>
            <?php endforeach; ?>
            <p class="pa-series-hint">Type each percentage yourself — nothing auto-distributes.</p>
          </div>
        <?php else: ?>
          <div class="pa-viewers-donut" id="pa-viewers-donut"><?= $viewersDonuts[$viewersRangeKey] ?></div>
          <div class="pa-viewers-gender-rows" id="pa-viewers-gender-rows">
            <?php $gcolors = ['#0374d8', '#7ebaec', '#c3d9f9']; ?>
            <?php foreach ($viewers['gender'] as $i => $g): ?>
              <?php $isOther = strtolower(trim($g['label'])) === 'other'; ?>
              <div class="pa-viewers-gender-row"<?= $isOther ? ' data-pa-viewers-sheet="gender-other" data-pa-viewers-sheet-title="Others" role="button" tabindex="0" aria-label="About Others"' : '' ?>>
                <span><i class="pa-viewers-gender-dot" style="background:<?= e($gcolors[$i % 3]) ?>"></i><?= e($g['label']) ?></span>
                <span class="pa-viewers-gender-pct"><?= e(trim_num((float)$g['pct'])) ?>%<?= $isOther ? ' <span class="pa-viewers-chev">›</span>' : '' ?></span>
              </div>
            <?php endforeach; ?>
          </div>
        <?php endif; ?>
      </div>
      <div class="pa-viewers-subpanel" data-pa-viewers-subpanel="age" hidden>
        <?php if ($edit): ?>
          <?php if ($viewers['age'] !== null): ?>
            <div class="pa-viewers-edit-block">
              <h3>Age buckets (must total 100%)</h3>
              <?php foreach ($viewers['age'] as $i => $a): ?>
                <div class="pa-viewers-edit-row">
                  <input class="pa-in pa-viewers-edit-label" type="text" name="age[<?= $i ?>][label]" value="<?= e($vAgeVal($i, 'label')) ?>" aria-label="Age row <?= $i + 1 ?> label">
                  <span class="pa-viewers-edit-pct-wrap"><input class="pa-in pa-viewers-edit-pct pa-viewers-age-pct" type="text" inputmode="decimal" name="age[<?= $i ?>][pct]" value="<?= e($vAgeVal($i, 'pct')) ?>" aria-label="Age row <?= $i + 1 ?> percent"> %</span>
                </div>
              <?php endforeach; ?>
              <p class="pa-viewers-age-total" id="pa-viewers-age-total">Total: 100%</p>
            </div>
          <?php else: ?>
            <p class="pa-empty">Age breakdown isn't available for this range yet.</p>
          <?php endif; ?>
        <?php else: ?>
          <div id="pa-viewers-age-bars">
            <?php if ($viewers['age'] !== null): ?>
              <?= Chart::bars($viewers['age']) ?>
            <?php else: ?>
              <p class="pa-empty">Age breakdown isn't available for this range yet.</p>
            <?php endif; ?>
          </div>
        <?php endif; ?>
      </div>
      <div class="pa-viewers-subpanel" data-pa-viewers-subpanel="locations" hidden>
        <?php if ($edit): ?>
          <div class="pa-viewers-edit-block" data-pa-loc-editor="viewers">
            <h3>Locations (sorted biggest first on save — Other auto remainder to 100, always last)</h3>
            <?php foreach ($vEditLocations as $i => $loc): ?>
              <div class="pa-loc-group" data-pa-loc-group>
                <div class="pa-viewers-edit-row">
                  <input class="pa-in pa-viewers-edit-label" type="text" name="locations[<?= $i ?>][label]" value="<?= e($loc['label']) ?>" placeholder="Country" aria-label="Location row <?= $i + 1 ?> label">
                  <span class="pa-viewers-edit-pct-wrap"><input class="pa-in pa-viewers-edit-pct" type="text" inputmode="decimal" name="locations[<?= $i ?>][pct]" value="<?= e($loc['pct']) ?>" placeholder="0" aria-label="Location row <?= $i + 1 ?> percent"> %</span>
                  <button type="button" class="pa-loc-remove" data-pa-loc-remove-country aria-label="Remove <?= e($loc['label'] !== '' ? $loc['label'] : 'country') ?>">×</button>
                </div>
                <div class="pa-viewers-edit-cities">
                  <p class="pa-viewers-edit-cities-head">Cities in <?= e($loc['label'] !== '' ? $loc['label'] : 'this country') ?></p>
                  <?php foreach ($loc['cities'] as $j => $c): ?>
                    <div class="pa-viewers-edit-row pa-viewers-edit-city-row" data-pa-city-row>
                      <input class="pa-in pa-viewers-edit-label" type="text" name="cities[<?= $i ?>][<?= $j ?>][label]" value="<?= e($c['label']) ?>" placeholder="City" aria-label="City <?= $j + 1 ?> of <?= e($loc['label']) ?> name">
                      <span class="pa-viewers-edit-pct-wrap"><input class="pa-in pa-viewers-edit-pct" type="text" inputmode="decimal" name="cities[<?= $i ?>][<?= $j ?>][pct]" value="<?= e($c['pct']) ?>" placeholder="0" aria-label="City <?= $j + 1 ?> of <?= e($loc['label']) ?> percent"> %</span>
                      <button type="button" class="pa-loc-remove" data-pa-loc-remove-city aria-label="Remove <?= e($c['label'] !== '' ? $c['label'] : 'city') ?>">×</button>
                    </div>
                  <?php endforeach; ?>
                  <button type="button" class="pa-loc-add pa-loc-add-city" data-pa-loc-add-city>+ Add city</button>
                </div>
              </div>
            <?php endforeach; ?>
            <button type="button" class="pa-loc-add pa-loc-add-country" data-pa-loc-add-country>+ Add country</button>
          </div>
        <?php else: ?>
          <div id="pa-viewers-loc-rows">
            <?php foreach (array_slice($viewers['locations'], 0, 5) as $loc): ?><?= $viewersLocRow($loc) ?><?php endforeach; ?>
          </div>
          <button type="button" class="pa-viewers-see-more" id="pa-viewers-see-more">See more</button>
        <?php endif; ?>
      </div>
    </section>

    <section class="pa-card pa-viewers-active-card">
      <div class="pa-card-head">
        <h2>Most active times</h2>
        <span class="pa-info" title="When your viewers are most active">i</span>
      </div>
      <div class="pa-sort-pills" role="group" aria-label="Most active times">
        <button type="button" class="pa-sort-pill on" data-pa-viewers-ma="hours">Hours</button>
        <button type="button" class="pa-sort-pill" data-pa-viewers-ma="days">Days</button>
      </div>
      <?php if ($edit): ?>
        <div class="pa-viewers-edit-block">
          <label class="pa-series-label" for="vma-sentence">“Most active” sentence</label>
          <input class="pa-in pa-viewers-sentence-in" id="vma-sentence" type="text" name="most_active[sentence]" value="<?= e($vMaVal('sentence')) ?>" aria-label="Most active sentence">
          <p class="pa-series-hint">The dark peak bar and its tooltip follow the numbers below automatically; the sentence above is the wording shown (real TikTok's says Friday even though the Days peak is Thursday Dec 3).</p>
          <label class="pa-series-label" for="vma-date">Most active date label</label>
          <input class="pa-in pa-viewers-sentence-in" id="vma-date" type="text" name="most_active[hours_date]" value="<?= e($viewers['most_active']['hours_date']) ?>" aria-label="Most active date label">
          <h3>Viewers per hour (12am – 6pm)</h3>
          <div class="pa-viewers-edit-grid">
            <?php foreach (ProfileService::VIEWERS_HOURS_LABELS as $i => $hl): ?>
              <label class="pa-viewers-edit-hour"><span><?= e($hl) ?></span><input class="pa-in" type="text" inputmode="decimal" name="most_active[hours][<?= $i ?>]" value="<?= e($vMaVal('hours', $i)) ?>" aria-label="Viewers at <?= e($hl) ?>"></label>
            <?php endforeach; ?>
          </div>
          <h3>Viewers per day</h3>
          <div class="pa-viewers-edit-grid">
            <?php foreach (ProfileService::VIEWERS_DAYS_LABELS as $i => $dl): ?>
              <label class="pa-viewers-edit-hour"><span><?= e($dl) ?></span><input class="pa-in" type="text" inputmode="decimal" name="most_active[days][<?= $i ?>]" value="<?= e($vMaVal('days', $i)) ?>" aria-label="Viewers on <?= e($dl) ?>"></label>
            <?php endforeach; ?>
          </div>
        </div>
      <?php else: ?>
        <p class="pa-viewers-sentence" id="pa-viewers-sentence"><?= e($viewers['most_active']['sentence']) ?></p>
        <p class="pa-viewers-nav"><button type="button" class="pa-viewers-nav-btn" data-pa-viewers-nav="-1" aria-label="Previous day">‹</button> <span id="pa-viewers-nav-date"><?= e($viewers['most_active']['hours_date']) ?></span> <button type="button" class="pa-viewers-nav-btn" data-pa-viewers-nav="1" aria-label="Next day">›</button></p>
        <div class="pa-viewers-bars" id="pa-viewers-hours-wrap">
          <svg id="pa-viewers-hours-svg" viewBox="0 0 560 292" role="img" aria-label="Viewers by hour"></svg>
          <div class="pa-tooltip pa-viewers-bar-tooltip" id="pa-viewers-hours-tooltip" hidden></div>
        </div>
        <div class="pa-viewers-bars" id="pa-viewers-days-wrap" hidden>
          <svg id="pa-viewers-days-svg" viewBox="0 0 560 292" role="img" aria-label="Viewers by day"></svg>
          <div class="pa-tooltip pa-viewers-bar-tooltip" id="pa-viewers-days-tooltip" hidden></div>
        </div>
      <?php endif; ?>
    </section>

    <section class="pa-card pa-viewers-creators-card">
      <div class="pa-card-head">
        <h2>Creators your viewers also watched</h2>
        <span class="pa-info" title="Creators your viewers also watched">i</span>
      </div>
      <div class="pa-viewers-creators" id="pa-viewers-creators">
        <?php $pool = ProfileService::tempCoverPool(); if ($pool === []) $pool = ['assets/img/insp/thumb1.jpg']; ?>
        <?php foreach ($viewers['creators'] as $ci => $cr): ?>
          <div class="pa-viewers-creator">
            <span class="pa-viewers-creator-avatar"><img src="/<?= e($pool[$ci % count($pool)]) ?>" alt="" loading="lazy"></span>
            <?php if ($edit): ?>
              <input class="pa-in" type="text" name="creators[<?= $ci ?>][name]" value="<?= e($cr['name']) ?>" aria-label="Creator <?= $ci + 1 ?> name">
              <input class="pa-in" type="text" name="creators[<?= $ci ?>][followers]" value="<?= e($cr['followers']) ?>" aria-label="Creator <?= $ci + 1 ?> followers">
            <?php else: ?>
              <span class="pa-viewers-creator-name"><?= e($cr['name']) ?></span>
              <span class="pa-viewers-creator-followers"><?= e($cr['followers']) ?> followers</span>
            <?php endif; ?>
          </div>
        <?php endforeach; ?>
      </div>
    </section>

    <section class="pa-card pa-viewers-posts-card">
      <div class="pa-card-head">
        <h2>Posts your viewers also viewed</h2>
        <span class="pa-info" title="Posts your viewers also viewed">i</span>
      </div>
      <div class="pa-viewers-posts" id="pa-viewers-posts">
        <?php foreach ($viewers['posts'] as $pi => $post): ?>
          <div class="pa-viewers-post-row">
            <span class="pa-viewers-post-rank"><?= $pi + 1 ?></span>
            <span class="pa-viewers-post-thumb"><img src="/<?= e($pool[($pi + 2) % count($pool)]) ?>" alt="" loading="lazy"></span>
            <span class="pa-viewers-post-text">
              <?php if ($edit): ?>
                <input class="pa-in" type="text" name="posts[<?= $pi ?>][title]" value="<?= e($post['title']) ?>" aria-label="Post <?= $pi + 1 ?> caption">
                <input class="pa-in" type="text" name="posts[<?= $pi ?>][views]" value="<?= e($post['views']) ?>" aria-label="Post <?= $pi + 1 ?> views">
                <input class="pa-in" type="text" name="posts[<?= $pi ?>][creator]" value="<?= e($post['creator']) ?>" aria-label="Post <?= $pi + 1 ?> creator">
              <?php else: ?>
                <?php if ($post['title'] !== ''): ?><span class="pa-viewers-post-title"><?= e($post['title']) ?></span><?php endif; ?>
                <span class="pa-viewers-post-views"><?= e($post['views']) ?> views</span>
              <?php endif; ?>
              <?php if (!$edit && $post['creator'] !== ''): ?><span class="pa-viewers-post-creator"><span class="pa-viewers-post-creator-avatar"><img src="/<?= e($pool[($pi + 4) % count($pool)]) ?>" alt="" loading="lazy"></span><?= e($post['creator']) ?></span><?php endif; ?>
            </span>
          </div>
        <?php endforeach; ?>
      </div>
    </section>
    <p class="pa-note" id="pa-viewers-note"<?= (($viewers['is_temp'] ?? true) && !($reviewed['viewers'] ?? false)) ? '' : ' style="display:none"' ?>>Temporary — these Viewers numbers are placeholders from the recording's values ledger. Correct them in Editor Mode (tap “Analytics” above) from your own TikTok Studio record; the Temporary pill clears once you save.</p>
  </div>

  <?php /* ---- Followers panel (Step 5, spec §6, frames f_0336–f_0432) ----
    Key metrics (Total/Net tiles + per-day line chart; Total tile has
    the static "All time" sub-label and NO delta, Net tile shows the
    grey circled-arrow delta), Follower insights (Gender donut / Age
    bars / Locations top-5 + sheets incl. Romania + Italy cities),
    Most active times (Hours 24 bars / Days 7 bars + sentence). NO
    Creators / Posts sections on this tab (the recording shows none).
    All values are the recording's ledger (seed) and Temporary until
    corrected in Editor Mode (per range). */ ?>
  <div class="pa-panel" data-pa-panel="followers"<?= $tab === 'followers' ? '' : ' hidden' ?>>
    <div class="pa-pills" role="group" aria-label="Date range">
      <?php foreach ($pills as [$key, $label]): ?>
        <?php if ($edit): ?>
          <a class="pa-pill<?= $followersRangeKey === $key ? ' on' : '' ?>" href="/profiles/<?= (int)$p['id'] ?>/analytics?range=<?= e($key) ?>&tab=followers&mode=edit"><?= e($label) ?><?= $key === 'custom' ? ' ⌄' : '' ?></a>
        <?php else: ?>
          <button type="button" class="pa-pill<?= $followersRangeKey === $key ? ' on' : '' ?>" data-pa-followers-range="<?= e($key) ?>"><?= e($label) ?><?= $key === 'custom' ? ' ⌄' : '' ?></button>
        <?php endif; ?>
      <?php endforeach; ?>
    </div>

    <section class="pa-card pa-followers-km-card">
      <div class="pa-card-head">
        <h2>Key metrics</h2>
        <span class="pa-info" title="Key metrics for the selected date range">i</span>
      </div>
      <?php if ($edit): ?><input class="pa-in pa-date-in" type="text" name="fdate_label" value="<?= e($oldF['fdate_label'] ?? $followers['date_label']) ?>" aria-label="Followers date label"><?php else: ?><p class="pa-date-label" data-pa-followers-date-label><?= e($followers['date_label']) ?></p><?php endif; ?>
      <div class="pa-tiles">
        <?php foreach ($followers['tiles'] as $i => $t): ?>
          <?php $vkey = $i === 0 ? 'total' : 'net'; ?>
          <div class="pa-tile<?= $i === 0 ? ' on' : '' ?>" data-pa-followers-tile="<?= e($vkey) ?>"<?= $edit ? '' : ' role="button" tabindex="0" aria-label="Show ' . e($t['label']) . ' chart"' ?>>
            <?php if ($edit): ?>
              <label class="pa-tile-label" for="ftile-<?= $i ?>-raw"><?= e($t['label']) ?></label>
              <input class="pa-in pa-tile-input" id="ftile-<?= $i ?>-raw" type="text" inputmode="decimal" name="ftiles[<?= $i ?>][raw]" value="<?= e($fTileVal($i, 'raw')) ?>" aria-label="<?= e($t['label']) ?> value" placeholder="0">
              <?php if ($i === 1): ?>
              <span class="pa-tile-delta-edit">
                <input class="pa-in pa-delta-input" type="text" name="ftiles[<?= $i ?>][delta_abs]" value="<?= e($fTileVal($i, 'delta_abs')) ?>" aria-label="<?= e($t['label']) ?> change" placeholder="+0">
                <input class="pa-in pa-delta-input" type="text" name="ftiles[<?= $i ?>][delta_pct]" value="<?= e($fTileVal($i, 'delta_pct')) ?>" aria-label="<?= e($t['label']) ?> change percent" placeholder="+0%">
              </span>
              <?php endif; ?>
            <?php else: ?>
              <span class="pa-tile-label"><?= e($t['label']) ?></span>
              <span class="pa-tile-val" data-pa-followers-tile-val><?= e($t['display']) ?></span>
              <?php if (($t['sub'] ?? null) !== null): ?>
                <span class="pa-tile-sub"><?= e($t['sub']) ?></span>
              <?php elseif ($t['delta_abs'] !== null): ?>
                <span class="pa-delta <?= ($t['dir'] ?? 'up') === 'down' ? 'down' : 'up' ?>" data-pa-followers-tile-delta><?php if (($t['dir'] ?? null) !== null): ?><span class="pa-tri"><?= $paDeltaArrow ?></span> <?php endif; ?><span class="pa-delta-abs"><?= e($t['delta_abs']) ?></span><?php if ($t['delta_pct'] !== null): ?> <span class="pa-delta-pct">(<?= e($t['delta_pct']) ?>)</span><?php endif; ?></span>
              <?php endif; ?>
            <?php endif; ?>
          </div>
        <?php endforeach; ?>
      </div>
      <?php if (!$edit): ?>
        <div class="pa-chart" id="pa-followers-chart" aria-label="Followers per-day chart">
          <svg id="pa-followers-chart-svg" viewBox="0 0 560 300" role="img" aria-label="Followers per-day chart"></svg>
          <div class="pa-tooltip" id="pa-followers-tooltip" hidden></div>
        </div>
      <?php else: ?>
        <div class="pa-graph-sections">
          <p class="pa-drag-hint">Value = us din ki quantity (views / viewers / followers). Label = date. Pehle neeche Chart axis set karo (upar wali line ki value), phir dots drag karo — Fine ON = slow exact drag, +/- = exact step, value mein 3.7K bhi likh sakte ho.</p>
          <?php foreach ([['total', 'Total followers'], ['net', 'Net followers']] as [$skey, $slabel]): ?>
            <section class="pa-graph-section" data-pa-fgraph="<?= e($skey) ?>">
              <h3 class="pa-graph-name"><?= e($slabel) ?></h3>
              <span class="pa-source-pill"><?= (($followers['is_temp'] ?? true) && !($reviewed['followers'] ?? false)) ? 'Temporary — correct from your own TikTok Studio record' : 'Manual entry — corrected from your own TikTok Studio record' ?></span>
              <div class="pa-chart pa-chart-edit"><svg id="pa-fchart-svg-<?= e($skey) ?>" viewBox="0 0 560 320" role="img" aria-label="<?= e($slabel) ?> graph"></svg></div>
              <div class="pa-dp-head"><h4>Data points</h4><button type="button" class="pa-add-point" data-pa-fadd="<?= e($skey) ?>">+ Add point</button></div>
              <button type="button" class="pa-add-point" data-pa-fautofill="<?= e($skey) ?>">Auto Fill Graph</button>
              <p class="pa-drag-hint">Drag dots to reshape. Edit label (date) and value per point.</p>
              <div class="pa-dp-cols"><span>LABEL (DATE)</span><span>VALUE</span><span></span></div>
              <div class="pa-dp-rows" data-pa-frows="<?= e($skey) ?>">
                <?php $fCnt = count($followers['series'][$skey] ?? []); foreach (($followers['series'][$skey] ?? []) as $pi => $pv): ?>
                  <?php $fOff = $fCnt > 1 ? (int)round($pi * ((int)$followers['days'] - 1) / ($fCnt - 1)) : 0; ?>
                  <div class="pa-dp-row">
                    <input class="pa-dp-label" type="text" value="<?= e($followers['series_labels'][$skey][$pi] ?? $fmtDateShort(date('Y-m-d', strtotime($followers['chart_start'] . ' +' . $fOff . ' days')))) ?>" aria-label="<?= e($slabel) ?> point <?= $pi + 1 ?> label">
                    <input class="pa-dp-value" type="text" inputmode="decimal" value="<?= e(rtrim(rtrim(number_format((float)$pv, 4, '.', ''), '0'), '.')) ?>" aria-label="<?= e($slabel) ?> point <?= $pi + 1 ?> value">
                    <span class="pa-dp-ctl"><button type="button" class="pa-dp-up" aria-label="Move point up">↑</button><button type="button" class="pa-dp-down" aria-label="Move point down">↓</button><button type="button" class="pa-dp-del" aria-label="Delete point">×</button></span>
                  </div>
                <?php endforeach; ?>
              </div>
              <input type="hidden" name="fpoints_json[<?= e($skey) ?>]" value="">
            </section>
          <?php endforeach; ?>
        </div>
        <div class="pa-series-edit">
          <details class="pa-series-details"><summary>Typed chart values (optional)</summary>
          <h3>Chart data — one value per day (comma-separated)</h3>
          <p class="pa-series-hint">Leave a series empty to keep its current values. Net followers may be negative.</p>
          <?php foreach ([['total', 'Total followers'], ['net', 'Net followers']] as [$skey, $slabel]): ?>
            <label class="pa-series-label" for="fseries-<?= e($skey) ?>"><?= e($slabel) ?> (per day)</label>
            <textarea class="pa-in pa-series-input" id="fseries-<?= e($skey) ?>" name="fseries[<?= e($skey) ?>]" rows="2"><?= e($fSeriesVal($skey)) ?></textarea>
          <?php endforeach; ?>
          </details>
          <h3 style="margin-top:16px">Chart axis (exact graph ke liye pehle ye set karo)</h3>
          <p class="pa-series-hint">Y-axis = right side wali lines ki values. X-axis = graph ke neeche start / end date.</p>
          <label class="pa-series-label">Total followers Y-axis (top / middle / bottom)</label>
          <span class="pa-axis-edit">
            <?php foreach ([0, 1, 2] as $ai): ?><input class="pa-in pa-axis-in" type="text" name="faxis_total[<?= $ai ?>]" value="<?= e((string)(($followers['y_axis_total'] ?? [])[$ai] ?? '')) ?>" aria-label="Total followers Y-axis <?= $ai + 1 ?>"><?php endforeach; ?>
          </span>
          <label class="pa-series-label">Net followers Y-axis (4 lines)</label>
          <span class="pa-axis-edit">
            <?php foreach ([0, 1, 2, 3] as $ai): ?><input class="pa-in pa-axis-in" type="text" name="faxis_net[<?= $ai ?>]" value="<?= e((string)(($followers['y_axis_net'] ?? [])[$ai] ?? '')) ?>" aria-label="Net followers Y-axis <?= $ai + 1 ?>"><?php endforeach; ?>
          </span>
          <label class="pa-series-label">X-axis (start / end)</label>
          <span class="pa-axis-edit">
            <input class="pa-in pa-axis-in" type="text" name="fx_start" value="<?= e((string)($followers['x_start'] ?? '')) ?>" aria-label="Followers X-axis start">
            <input class="pa-in pa-axis-in" type="text" name="fx_end" value="<?= e((string)($followers['x_end'] ?? '')) ?>" aria-label="Followers X-axis end">
          </span>
          <label class="pa-series-label" for="pa-fchart-start">Chart start date</label>
          <input class="pa-in" id="pa-fchart-start" type="date" name="fchart_start" value="<?= e((string)($followers['chart_start'] ?? '')) ?>">
        </div>
      <?php endif; ?>
    </section>

    <section class="pa-card pa-followers-insights-card">
      <div class="pa-card-head">
        <h2>Follower insights</h2>
        <span class="pa-info" title="Who your followers are">i</span>
      </div>
      <div class="pa-sort-pills" role="group" aria-label="Follower insights">
        <?php foreach ([['gender', 'Gender'], ['age', 'Age'], ['locations', 'Locations']] as [$skey, $slabel]): ?>
          <button type="button" class="pa-sort-pill<?= $skey === 'gender' ? ' on' : '' ?>" data-pa-followers-sub="<?= e($skey) ?>"><?= e($slabel) ?></button>
        <?php endforeach; ?>
      </div>
      <div class="pa-followers-subpanel" data-pa-followers-subpanel="gender">
        <?php if ($edit): ?>
          <div class="pa-followers-edit-block">
            <h3>Gender split (percentages — manual, total 100% yourself)</h3>
            <?php foreach ($followers['gender'] as $i => $g): ?>
              <div class="pa-followers-edit-row">
                <input class="pa-in pa-followers-edit-label" type="text" name="fgender[<?= $i ?>][label]" value="<?= e($fGenderVal($i, 'label')) ?>" aria-label="Gender row <?= $i + 1 ?> label">
                <span class="pa-followers-edit-pct-wrap"><input class="pa-in pa-followers-edit-pct" type="text" inputmode="decimal" name="fgender[<?= $i ?>][pct]" value="<?= e($fGenderVal($i, 'pct')) ?>" aria-label="Gender row <?= $i + 1 ?> percent"> %</span>
              </div>
            <?php endforeach; ?>
            <p class="pa-series-hint">Type each percentage yourself — nothing auto-distributes.</p>
          </div>
        <?php else: ?>
          <div class="pa-followers-donut" id="pa-followers-donut"><?= $followersDonuts[$followersRangeKey] ?></div>
          <div class="pa-followers-gender-rows" id="pa-followers-gender-rows">
            <?php $gcolors = ['#0374d8', '#7ebaec', '#c3d9f9']; ?>
            <?php foreach ($followers['gender'] as $i => $g): ?>
              <?php $isOther = strtolower(trim($g['label'])) === 'other'; ?>
              <div class="pa-followers-gender-row"<?= $isOther ? ' data-pa-followers-sheet="gender-other" data-pa-followers-sheet-title="Others" role="button" tabindex="0" aria-label="About Others"' : '' ?>>
                <span><i class="pa-followers-gender-dot" style="background:<?= e($gcolors[$i % 3]) ?>"></i><?= e($g['label']) ?></span>
                <span class="pa-followers-gender-pct"><?= e(trim_num((float)$g['pct'])) ?>%<?= $isOther ? ' <span class="pa-followers-chev">›</span>' : '' ?></span>
              </div>
            <?php endforeach; ?>
          </div>
        <?php endif; ?>
      </div>
      <div class="pa-followers-subpanel" data-pa-followers-subpanel="age" hidden>
        <?php if ($edit): ?>
          <?php if ($followers['age'] !== null): ?>
            <div class="pa-followers-edit-block">
              <h3>Age buckets (must total 100%)</h3>
              <?php foreach ($followers['age'] as $i => $a): ?>
                <div class="pa-followers-edit-row">
                  <input class="pa-in pa-followers-edit-label" type="text" name="fage[<?= $i ?>][label]" value="<?= e($fAgeVal($i, 'label')) ?>" aria-label="Age row <?= $i + 1 ?> label">
                  <span class="pa-followers-edit-pct-wrap"><input class="pa-in pa-followers-edit-pct pa-followers-age-pct" type="text" inputmode="decimal" name="fage[<?= $i ?>][pct]" value="<?= e($fAgeVal($i, 'pct')) ?>" aria-label="Age row <?= $i + 1 ?> percent"> %</span>
                </div>
              <?php endforeach; ?>
              <p class="pa-followers-age-total" id="pa-followers-age-total">Total: 100%</p>
            </div>
          <?php else: ?>
            <p class="pa-empty">Age breakdown isn’t available for this range yet.</p>
          <?php endif; ?>
        <?php else: ?>
          <div id="pa-followers-age-bars">
            <?php if ($followers['age'] !== null): ?>
              <?= Chart::bars($followers['age']) ?>
            <?php else: ?>
              <p class="pa-empty">Age breakdown isn’t available for this range yet.</p>
            <?php endif; ?>
          </div>
        <?php endif; ?>
      </div>
      <div class="pa-followers-subpanel" data-pa-followers-subpanel="locations" hidden>
        <?php if ($edit): ?>
          <div class="pa-followers-edit-block" data-pa-loc-editor="followers">
            <h3>Locations (sorted biggest first on save — Other auto remainder to 100, always last)</h3>
            <?php foreach ($fEditLocations as $i => $loc): ?>
              <div class="pa-loc-group" data-pa-loc-group>
                <div class="pa-followers-edit-row">
                  <input class="pa-in pa-followers-edit-label" type="text" name="flocations[<?= $i ?>][label]" value="<?= e($loc['label']) ?>" placeholder="Country" aria-label="Location row <?= $i + 1 ?> label">
                  <span class="pa-followers-edit-pct-wrap"><input class="pa-in pa-followers-edit-pct" type="text" inputmode="decimal" name="flocations[<?= $i ?>][pct]" value="<?= e($loc['pct']) ?>" placeholder="0" aria-label="Location row <?= $i + 1 ?> percent"> %</span>
                  <button type="button" class="pa-loc-remove" data-pa-loc-remove-country aria-label="Remove <?= e($loc['label'] !== '' ? $loc['label'] : 'country') ?>">×</button>
                </div>
                <div class="pa-followers-edit-cities">
                  <p class="pa-followers-edit-cities-head">Cities in <?= e($loc['label'] !== '' ? $loc['label'] : 'this country') ?></p>
                  <?php foreach ($loc['cities'] as $j => $c): ?>
                    <div class="pa-followers-edit-row pa-followers-edit-city-row" data-pa-city-row>
                      <input class="pa-in pa-followers-edit-label" type="text" name="fcities[<?= $i ?>][<?= $j ?>][label]" value="<?= e($c['label']) ?>" placeholder="City" aria-label="City <?= $j + 1 ?> of <?= e($loc['label']) ?> name">
                      <span class="pa-followers-edit-pct-wrap"><input class="pa-in pa-followers-edit-pct" type="text" inputmode="decimal" name="fcities[<?= $i ?>][<?= $j ?>][pct]" value="<?= e($c['pct']) ?>" placeholder="0" aria-label="City <?= $j + 1 ?> of <?= e($loc['label']) ?> percent"> %</span>
                      <button type="button" class="pa-loc-remove" data-pa-loc-remove-city aria-label="Remove <?= e($c['label'] !== '' ? $c['label'] : 'city') ?>">×</button>
                    </div>
                  <?php endforeach; ?>
                  <button type="button" class="pa-loc-add pa-loc-add-city" data-pa-loc-add-city>+ Add city</button>
                </div>
              </div>
            <?php endforeach; ?>
            <button type="button" class="pa-loc-add pa-loc-add-country" data-pa-loc-add-country>+ Add country</button>
          </div>
        <?php else: ?>
          <div id="pa-followers-loc-rows">
            <?php foreach (array_slice($followers['locations'], 0, 5) as $loc): ?><?= $followersLocRow($loc) ?><?php endforeach; ?>
          </div>
          <button type="button" class="pa-followers-see-more" id="pa-followers-see-more">See more</button>
        <?php endif; ?>
      </div>
    </section>

    <section class="pa-card pa-followers-active-card">
      <div class="pa-card-head">
        <h2>Most active times</h2>
        <span class="pa-info" title="When your followers are most active">i</span>
      </div>
      <div class="pa-sort-pills" role="group" aria-label="Most active times">
        <button type="button" class="pa-sort-pill on" data-pa-followers-ma="hours">Hours</button>
        <button type="button" class="pa-sort-pill" data-pa-followers-ma="days">Days</button>
      </div>
      <?php if ($edit): ?>
        <div class="pa-followers-edit-block">
          <label class="pa-series-label" for="fma-sentence">“Most active” sentence</label>
          <input class="pa-in pa-followers-sentence-in" id="fma-sentence" type="text" name="fmost_active[sentence]" value="<?= e($fMaVal('sentence')) ?>" aria-label="Most active sentence">
          <label class="pa-series-label" for="fma-hours-date">Most active date</label>
          <input class="pa-in pa-followers-sentence-in" id="fma-hours-date" type="text" name="fmost_active[hours_date]" value="<?= e($oldF['fmost_active']['hours_date'] ?? $followers['most_active']['hours_date']) ?>" aria-label="Most active date">
          <p class="pa-series-hint">The dark peak bar and its tooltip follow the numbers below automatically; the sentence above is the wording shown (real TikTok’s says Nov 30 at 1pm even though the Days peak is Nov 29).</p>
          <h3>Followers per hour (12am – 11pm)</h3>
          <div class="pa-followers-edit-grid">
            <?php foreach (ProfileService::FOLLOWERS_HOURS_LABELS as $i => $hl): ?>
              <label class="pa-followers-edit-hour"><span><?= e($hl) ?></span><input class="pa-in" type="text" inputmode="decimal" name="fmost_active[hours][<?= $i ?>]" value="<?= e($fMaVal('hours', $i)) ?>" aria-label="Followers at <?= e($hl) ?>"></label>
            <?php endforeach; ?>
          </div>
          <h3>Followers per day</h3>
          <div class="pa-followers-edit-grid">
            <?php foreach (ProfileService::FOLLOWERS_DAYS_LABELS as $i => $dl): ?>
              <label class="pa-followers-edit-hour"><span><?= e($dl) ?></span><input class="pa-in" type="text" inputmode="decimal" name="fmost_active[days][<?= $i ?>]" value="<?= e($fMaVal('days', $i)) ?>" aria-label="Followers on <?= e($dl) ?>"></label>
            <?php endforeach; ?>
          </div>
        </div>
      <?php else: ?>
        <p class="pa-followers-sentence" id="pa-followers-sentence"><?= e($followers['most_active']['sentence']) ?></p>
        <p class="pa-followers-nav"><button type="button" class="pa-followers-nav-btn" data-pa-followers-nav="-1" aria-label="Previous day">‹</button> <span id="pa-followers-nav-date"><?= e($followers['most_active']['hours_date']) ?></span> <button type="button" class="pa-followers-nav-btn" data-pa-followers-nav="1" aria-label="Next day">›</button></p>
        <div class="pa-followers-bars" id="pa-followers-hours-wrap">
          <svg id="pa-followers-hours-svg" viewBox="0 0 560 292" role="img" aria-label="Followers by hour"></svg>
          <div class="pa-tooltip pa-followers-bar-tooltip" id="pa-followers-hours-tooltip" hidden></div>
        </div>
        <div class="pa-followers-bars" id="pa-followers-days-wrap" hidden>
          <svg id="pa-followers-days-svg" viewBox="0 0 560 292" role="img" aria-label="Followers by day"></svg>
          <div class="pa-tooltip pa-followers-bar-tooltip" id="pa-followers-days-tooltip" hidden></div>
        </div>
      <?php endif; ?>
    </section>
    <p class="pa-note" id="pa-followers-note"<?= (($followers['is_temp'] ?? true) && !($reviewed['followers'] ?? false)) ? '' : ' style="display:none"' ?>>Temporary — these Followers numbers are placeholders from the recording’s values ledger. Correct them in Editor Mode (tap “Analytics” above) from your own TikTok Studio record; the Temporary pill clears once you save.</p>
  </div>

  <?php /* ---- Inspiration panel (Step 6, spec §7, frames f_0436–f_0440) ----
    "Creation Inspiration" — Trending topics (11 ranked rows from the
    recording's ledger, Temporary) + Similar posts + "Followers view…"
    (never tapped in the recording — honest empty states, never guessed
    rows). NO editing on this tab (user brief: auto/random;
    randomisation rules come in Step 8). The panel is WHITE, full-bleed
    (the recording shows a white list area under the #f5f5f5 tab bar),
    with the heading/subtitle/list inset 26px and the pills row bleeding
    to the right edge (the third pill is cut there, as in the frame). */ ?>
  <div class="pa-panel pa-insp" data-pa-panel="inspiration"<?= $tab === 'inspiration' ? '' : ' hidden' ?>>
    <h2 class="pa-insp-head">Creation Inspiration</h2>
    <p class="pa-insp-sub">Discover your next big idea!</p>
    <div class="pa-insp-pills" role="group" aria-label="Inspiration lists">
      <button type="button" class="pa-insp-pill on" data-pa-insp-sub="trending">Trending topics</button>
      <button type="button" class="pa-insp-pill" data-pa-insp-sub="similar">Similar posts</button>
      <button type="button" class="pa-insp-pill" data-pa-insp-sub="followers">Followers view…</button>
    </div>
    <p class="pa-insp-viral">Post on these topics for possible virality.</p>
    <div class="pa-insp-list" id="pa-insp-list" data-pa-insp-subpanel="trending">
      <?php foreach ($inspiration['topics'] as $row): ?><?= $inspRow($row) ?><?php endforeach; ?>
    </div>
    <div class="pa-insp-empty" data-pa-insp-subpanel="similar" hidden>
      <p class="pa-empty">No similar posts recorded for this profile yet.</p>
    </div>
    <div class="pa-insp-empty" data-pa-insp-subpanel="followers" hidden>
      <p class="pa-empty">No follower-view topics recorded for this profile yet.</p>
    </div>
    <p class="pa-note" id="pa-inspiration-note"<?= !($reviewed['inspiration'] ?? false) ? '' : ' style="display:none"' ?>>Temporary — these Inspiration topics are placeholders from the recording's values ledger (Dec 7, 2026). Similar posts and the third sub-tab were never opened in the recording, so they show an honest empty state rather than guessed data. Randomisation rules come in Step 8.</p>
  </div>
  <?php if ($edit): ?></form><?php endif; ?>

  <?php /* ---- Custom date-range bottom sheet (spec §3.4) ---- */ ?>
  <div class="pa-sheet-backdrop" id="pa-sheet-backdrop" hidden></div>
  <div class="pa-sheet" id="pa-custom-sheet" hidden role="dialog" aria-modal="true" aria-label="Custom date range">
    <div class="pa-sheet-head">
      <h2>Custom</h2>
      <button type="button" class="pa-sheet-close" id="pa-sheet-close" aria-label="Close">✕</button>
    </div>
    <div class="pa-cal-weekdays"><span>Sun</span><span>Mon</span><span>Tue</span><span>Wed</span><span>Thu</span><span>Fri</span><span>Sat</span></div>
    <div class="pa-cal-nav">
      <button type="button" class="pa-cal-nav-btn" id="pa-cal-prev" aria-label="Previous month">‹</button>
      <span class="pa-cal-month" id="pa-cal-month"></span>
      <button type="button" class="pa-cal-nav-btn" id="pa-cal-next" aria-label="Next month">›</button>
    </div>
    <div class="pa-cal-grid" id="pa-cal-grid"></div>
    <p class="pa-cal-hint" id="pa-cal-hint">Tap a start date, then an end date.</p>
    <form method="post" action="/profiles/<?= (int)$p['id'] ?>/analytics/custom">
      <?= Csrf::field() ?>
      <input type="hidden" name="custom_start" id="pa-custom-start" value="">
      <input type="hidden" name="custom_end" id="pa-custom-end" value="">
      <button type="submit" class="pa-update-btn" id="pa-custom-update" disabled>Update</button>
    </form>
  </div>
  <?php /* ---- Viewers sheets (Step 4) — a STACK like real TikTok: the
    Locations sheet layers under the Cities sheet, which layers under
    the Others sheet; each layer has its own backdrop and ✕, and
    closing the top layer reveals the one below, intact. Panels are
    built by the JS below from VIEWERS (per range), never guessed. */ ?>
  <div class="pa-viewers-sheets" id="pa-viewers-sheets" hidden></div>
  <?php /* ---- Followers sheets (Step 5) — same STACK pattern as the
    Viewers sheets, scoped to the Followers tab: Locations → Cities
    → Others, each with its own backdrop and ✕. */ ?>
  <div class="pa-followers-sheets" id="pa-followers-sheets" hidden></div>
</div>

<script>
(function () {
  'use strict';
  var DATA = <?= json_encode($allRanges, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;
  var KEYS = <?= json_encode($keys) ?>;
  var TILE_LABELS = <?= json_encode(array_column($ov['tiles'], 'label')) ?>;
  // Step 3 — Content lists per range and sort (seed ledger; always Temporary).
  var CONTENT = <?= json_encode($contentRanges, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;
  // Step 4 — Viewers data per range (seed ledger; Temporary until a
  // range is saved in Editor Mode) + server-rendered Gender donuts.
  var VIEWERS = <?= json_encode($viewersRanges, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;
  var VIEWERS_DONUT = <?= json_encode($viewersDonuts, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;
  // Step 5 — Followers data per range (seed ledger; Temporary until a
  // range is saved in Editor Mode) + server-rendered Gender donuts.
  var FOLLOWERS = <?= json_encode($followersRanges, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;
  var FOLLOWERS_DONUT = <?= json_encode($followersDonuts, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;
  // Step 6 — Inspiration data (seed ledger; always Temporary, no
  // Editor Mode — the tab is auto/random per the brief).
  var INSPIRATION = <?= json_encode($inspiration, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;
  // fix78: per-tab reviewed stamps (server) — a tab saved in Editor
  // Mode is reviewed; updateTempRow hides its Temporary pill + note
  // for every range. Inspiration is never reviewed (no editor).
  var REVIEWED = <?= json_encode($reviewed, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;
  var currentInspSub = 'trending';
  var currentFollowersMetric = 'total';
  var currentFollowersSub = 'gender';
  var currentFollowersMa = 'hours';
  var currentViewersMetric = 'total';
  var currentViewersSub = 'gender';
  var currentViewersMa = 'hours';
  var currentSort = 'views';
  var currentRange = <?= json_encode($range === 'custom' ? $baseRange : $range) ?>;
  var currentMetric = 'post_views';
  var PA_EDIT = <?= json_encode($edit) ?>;
  var paDragMax = null; // fix102: axis scale frozen during a drag (board-editor pattern)
  var paDragAxis = null; // frozen axis labels during drag
  var customLabel = <?= json_encode($range === 'custom' ? $ov['date_label'] : null) ?>;
  var isCustom = <?= json_encode($range === 'custom') ?>;
  var $ = function (s, r) { return (r || document).querySelector(s); };
  var $$ = function (s, r) { return Array.prototype.slice.call((r || document).querySelectorAll(s)); };

  function fmtCount(v) {
    if (v === null || v === undefined || v === '') return '—';
    v = Number(v);
    if (v >= 1000000) return trimNum(v / 1000000) + 'M';
    if (v >= 1000) return trimNum(v / 1000) + 'K';
    return String(Math.round(v)).replace(/\B(?=(\d{3})+(?!\d))/g, ',');
  }
  function trimNum(n) {
    var s = (Math.round(n * 10) / 10).toString();
    return s.replace(/\.0$/, '');
  }
  // Chart point tooltip value (spec §2, f_0040): real TikTok abbreviates
  // at 1K ("Dec 4 / 1.5K" for 1500) — NOT the tile fmtCount, which only
  // abbreviates at 10K ("1,500"). Rewards show dollars ("$0.00").
  function fmtTooltip(key, v) {
    if (key === 'rewards') return '$' + Number(v || 0).toFixed(2);
    if (v === null || v === undefined || v === '') return '—';
    v = Number(v);
    if (v >= 1000000) return trimNum(v / 1000000) + 'M';
    if (v >= 1000) return trimNum(v / 1000) + 'K';
    return String(Math.round(v));
  }
  function parseAxis(s) {
    s = String(s).trim();
    if (/M$/i.test(s)) return parseFloat(s) * 1000000;
    if (/K$/i.test(s)) return parseFloat(s) * 1000;
    return parseFloat(s);
  }
  // fix210: exact typed quantity — 3.7K = 3700, 1.2M, commas, $.
  // Pehle K strip ho kar 3.7 ban jata tha, graph galat ho jata tha.
  function parseQty(s) {
    s = String(s === null || s === undefined ? '' : s).trim().replace(/,/g, '').replace(/^\$/, '');
    var m = /^([+-]?[0-9]*\.?[0-9]+)([KMB])?$/i.exec(s);
    if (!m) return 0;
    var mult = m[2] ? { k: 1000, m: 1000000, b: 1000000000 }[m[2].toLowerCase()] : 1;
    return parseFloat(m[1]) * mult;
  }
  // fix210: snap to axis gridline jab value us ke 1.5% ke andar ho.
  function snapAxis(v, axisVals, section) {
    if (!section || section.dataset.snap !== '1') return v;
    var top = Math.max.apply(null, axisVals.concat([1]));
    for (var i = 0; i < axisVals.length; i++) {
      if (Math.abs(v - axisVals[i]) <= top * 0.015) return axisVals[i];
    }
    return v;
  }
  function fmtShortDate(iso) {
    var d = new Date(iso + 'T00:00:00');
    if (isNaN(d)) return iso;
    return d.toLocaleDateString('en-US', { month: 'short', day: 'numeric' });
  }

  /* ---- Tab bar (5 tabs, sliding underline) ---- */
  var tabsNav = $('.pa-tabs');
  var underline = $('.pa-tab-underline');
  var currentTab = <?= json_encode($tab) ?>;
  function moveUnderline(btn) {
    if (!btn || !underline) return;
    underline.style.width = btn.offsetWidth + 'px';
    underline.style.left = btn.offsetLeft + 'px';
  }
  // fix123 (recording 2026-12-11 00:08): selecting a tab auto-scrolls
  // the tab row so the selected tab sits centred — Overview scroll 0
  // (centre clamped), Content centred exact, Viewers centred,
  // Followers at max scroll (real has LIVE after Followers, ours has
  // NO Live tab, so max = Followers fully in view). Reverse taps
  // scroll back to the same settled positions. Smooth on tap,
  // instant on page open / resize.
  function scrollTabIntoView(btn, smooth) {
    if (!btn || !tabsNav) return;
    var max = Math.max(0, tabsNav.scrollWidth - tabsNav.clientWidth);
    var target = btn.offsetLeft - (tabsNav.clientWidth - btn.offsetWidth) / 2;
    target = Math.max(0, Math.min(max, target));
    if (tabsNav.scrollTo) tabsNav.scrollTo({ left: target, behavior: smooth ? 'smooth' : 'auto' });
    else tabsNav.scrollLeft = target;
  }
  $$('.pa-tab').forEach(function (btn) {
    btn.addEventListener('click', function () {
      $$('.pa-tab').forEach(function (b) { b.classList.remove('on'); b.setAttribute('aria-selected', 'false'); });
      btn.classList.add('on');
      btn.setAttribute('aria-selected', 'true');
      moveUnderline(btn);
      scrollTabIntoView(btn, true);
      var key = btn.getAttribute('data-pa-tab');
      currentTab = key;
      // Step 4: the edit form saves the tab it was opened on — keep
      // the hidden input in step when the user switches tabs in
      // Editor Mode, or a Viewers save would land on the Overview.
      var tabInput = $('#pa-edit-tab');
      if (tabInput) tabInput.value = key;
      // fix117 root cause: the "Analytics" title link (Editor Mode
      // entry) and the editor Cancel link were server-rendered with
      // the INITIAL tab. Switching to Viewers client-side then
      // tapping the title opened the OVERVIEW editor, and Save
      // redirected to Overview with Viewers unsaved. Keep both
      // links (and the URL) on the tab actually on screen.
      $$('.pa-title-link, .pa-head .pf-ic-btn').forEach(function (a) {
        try {
          var u = new URL(a.getAttribute('href'), location.origin);
          if (u.pathname.indexOf('/analytics') !== -1) {
            u.searchParams.set('tab', key);
            a.setAttribute('href', u.pathname + u.search);
          }
        } catch (e) {}
      });
      try {
        var cur = new URL(location.href);
        cur.searchParams.set('tab', key);
        history.replaceState(null, '', cur.pathname + cur.search);
      } catch (e) {}
      $$('.pa-panel').forEach(function (p) { p.hidden = p.getAttribute('data-pa-panel') !== key; });
      if (!PA_EDIT && key !== 'content' && window.__fxAnalyticsSkel) window.__fxAnalyticsSkel((key === 'followers' || key === 'viewers') ? 1000 : 1400, (key === 'followers' || key === 'viewers') ? key : null); // fix262+263 Followers/Viewers 1s, header locked
      if (key === 'content') renderContent();
      if (key === 'viewers') renderViewersRange(currentRange);
      if (key === 'followers') renderFollowersRange(currentRange);
      // fix118 (recording): Followers tab opens on skeleton boxes
      // (~1.4s) then fades in; Content/Viewers/Overview tabs swap
      // instantly with the same fade. Editor Mode never skeletons.
      var shown = $('[data-pa-panel="' + key + '"]');
      if (shown && !PA_EDIT && (key === 'followers' || key === 'viewers')) {
        shown.classList.remove('pa-loaded'); shown.classList.add('pa-loading');
        setTimeout(function () { shown.classList.remove('pa-loading'); shown.classList.add('pa-loaded'); }, (key === 'followers' || key === 'viewers') ? 1000 : 1400); // fix262+263 dono sections ek saath
      } else if (shown && !PA_EDIT) {
        shown.classList.remove('pa-loaded'); void shown.offsetWidth; shown.classList.add('pa-loaded');
      }
      updateTempRow();
    });
  });
  // fix117: belt-and-braces — at Save time the hidden tab field is
  // forced to the tab on screen, so the save always lands (and
  // redirects back) on the page the user actually edited.
  var paEditForm = $('#pa-edit-tab') ? $('#pa-edit-tab').form : null;
  if (paEditForm) paEditForm.addEventListener('submit', function () {
    var ti = $('#pa-edit-tab');
    if (ti) ti.value = currentTab;
  });
  window.addEventListener('resize', function () { moveUnderline($('.pa-tab.on')); scrollTabIntoView($('.pa-tab.on'), false); });
  moveUnderline($('.pa-tab.on'));
  scrollTabIntoView($('.pa-tab.on'), false);

  /* ---- Content tab ("Your top posts", Step 3) ---- */
  // Server-side initial render (default range + Most views) matches
  // this markup exactly; sort/range switches re-render from CONTENT.
  // No editing in VIEW mode (user brief) — rows are the seed ledger's
  // ranked lists, and an empty list renders the honest empty state.
  // Editing happens in Editor Mode only (Step 7: server-rendered
  // sections in #pa-content-edit), so renderContent() never runs
  // while that form is on the page.
  var contentList = $('#pa-content-list');
  function renderContent() {
    if (!contentList) return;
    if (document.querySelector('#pa-content-edit')) return;
    var range = CONTENT[currentRange];
    var rows = (range && range.sorts && range.sorts[currentSort]) || [];
    var html = '';
    if (!rows.length) {
      html = '<p class="pa-empty">No top posts recorded for this range yet.</p>';
    } else {
      rows.forEach(function (row) {
        html += '<div class="pa-content-row">'
          + '<span class="pa-content-rank">' + row.rank + '</span>'
          + '<span class="pa-content-thumb">' + (row.cover ? '<img src="' + escapeHtml(row.cover) + '" alt="" loading="lazy">' : '') + '</span>'
          + '<span class="pa-content-text">'
          + '<span class="pa-content-title">' + escapeHtml(row.title) + '</span>'
          + '<span class="pa-content-metric">' + escapeHtml(row.metric) + '</span>'
          + '<span class="pa-content-date">' + escapeHtml(row.date) + '</span>'
          + '</span></div>';
      });
    }
    contentList.innerHTML = html;
  }
  // Scoped to the Content panel ONLY: the Viewers sub-tabs and the
  // Most-active pills reuse the .pa-sort-pill class for styling, and
  // the unscoped handler used to treat every one of them as a Content
  // sort — setting currentSort = null and emptying the Content list.
  var contentSortPills = $$('[data-pa-panel="content"] .pa-sort-pill');
  contentSortPills.forEach(function (btn) {
    btn.addEventListener('click', function () {
      contentSortPills.forEach(function (b) { b.classList.remove('on'); });
      btn.classList.add('on');
      currentSort = btn.getAttribute('data-pa-sort');
      renderContent(); // fix162 Content loading khatam instant
    });
  });

  /* ---- Inspiration tab (Step 6) — sub-tabs: Trending topics (the
    seed's 11 ranked rows, server-rendered) + Similar posts + "Followers
    view…" (never opened in the recording — honest empty states).
    Scoped to the Inspiration panel ONLY (Step-4-bug-1 class): these
    pills reuse the pill styling, and an unscoped handler would treat
    them as Content sorts and empty the Content list. */
  var inspPills = $$('[data-pa-panel="inspiration"] .pa-insp-pill');
  var inspPanels = $$('[data-pa-panel="inspiration"] [data-pa-insp-subpanel]');
  inspPills.forEach(function (btn) {
    btn.addEventListener('click', function () {
      inspPills.forEach(function (b) { b.classList.remove('on'); });
      btn.classList.add('on');
      currentInspSub = btn.getAttribute('data-pa-insp-sub');
      inspPanels.forEach(function (p) { p.hidden = p.getAttribute('data-pa-insp-subpanel') !== currentInspSub; });
    });
  });

  /* ---- Date pills (client-side in view mode) ---- */
  var pills = $$('.pa-pill[data-pa-range]');
  var dateLabel = $('[data-pa-date-label]');
  function renderRange(key) {
    var d = DATA[key];
    if (!d) return;
    currentRange = key;
    isCustom = false;
    customLabel = null;
    pills.forEach(function (p) { p.classList.toggle('on', p.getAttribute('data-pa-range') === key); });
    $$('.pa-tile[data-pa-tile]').forEach(function (t, i) { t.classList.toggle('on', i === 0); }); currentMetric = KEYS[0];
    if (dateLabel) dateLabel.textContent = d.date_label;
    // Tiles
    $$('.pa-tile').forEach(function (tile, i) {
      var t = d.tiles[i];
      if (!t) return;
      var lab = $('[data-pa-tile-label]', tile);
      if (lab) lab.textContent = t.label;
      var val = $('.pa-tile-val', tile);
      if (val) val.textContent = tileDisplay(KEYS[i], t.raw);
      var delta = $('.pa-delta', tile);
      if (t.delta_abs === null || t.delta_abs === undefined) {
        // fix79: keep a blank delta line (never remove the element) so
        // the tile keeps its height in a range with no deltas (365d) —
        // real TikTok shows a blank delta line there.
        if (delta) {
          delta.className = 'pa-delta pa-delta-blank';
          delta.setAttribute('aria-hidden', 'true');
          delta.innerHTML = '&nbsp;';
        } else {
          var blank = document.createElement('span');
          blank.className = 'pa-delta pa-delta-blank';
          blank.setAttribute('data-pa-tile-delta', '');
          blank.setAttribute('aria-hidden', 'true');
          blank.innerHTML = '&nbsp;';
          tile.appendChild(blank);
        }
      } else {
        var html = deltaHtml(t);
        if (delta) {
          delta.className = 'pa-delta ' + (isZeroDelta(t) ? 'zero' : (t.dir === 'down' ? 'down' : 'up'));
          delta.removeAttribute('aria-hidden');
          delta.innerHTML = html;
        } else {
          var span = document.createElement('span');
          span.className = 'pa-delta ' + (isZeroDelta(t) ? 'zero' : (t.dir === 'down' ? 'down' : 'up'));
          span.setAttribute('data-pa-tile-delta', '');
          span.innerHTML = html;
          tile.appendChild(span);
        }
      }
    });
    // Traffic (fix101: rows ordered by % descending like real)
    var traffic = d.traffic.slice().sort(function (a, b) { return Number(b.pct) - Number(a.pct); });
    var twrap = $('.pa-traffic');
    if (twrap && !PA_EDIT) {
      while (twrap.children.length < traffic.length) {
        var nr = document.createElement('div'); nr.className = 'pa-traffic-row';
        nr.innerHTML = '<span class="pa-traffic-label" data-pa-traffic-label></span><span class="pa-traffic-pct" data-pa-traffic-pct></span><div class="pa-traffic-track"><div class="pa-traffic-bar" data-pa-traffic-bar></div></div>';
        twrap.appendChild(nr);
      }
      while (twrap.children.length > traffic.length) twrap.removeChild(twrap.lastChild);
    }
    $$('.pa-traffic-row').forEach(function (row, i) {
      var r = traffic[i];
      if (!r) return;
      var lb = $('.pa-traffic-label', row);
      if (lb) lb.textContent = r.label;
      var pc = $('.pa-traffic-pct', row);
      if (pc) pc.textContent = Number(r.pct).toFixed(1) + '%';
      var bar = $('.pa-traffic-bar', row);
      if (bar) bar.style.width = Math.max(0, Math.min(100, Number(r.pct))) + '%';
    });
    // fix102: section texts follow the range's saved values.
    if (d.texts) $$('[data-pa-text]').forEach(function (el) {
      var k = el.getAttribute('data-pa-text');
      if (d.texts[k]) el.textContent = d.texts[k];
    });
    // Temporary pill follows the range's provenance (tab-aware).
    updateTempRow();
    syncRewardsUi();
    renderChart();
    renderContent();
    renderViewersRange(key);
    renderFollowersRange(key);
  }
  function tileDisplay(key, raw) {
    if (raw === null || raw === undefined || raw === '') return '—';
    if (key === 'rewards') return '$' + Number(raw).toFixed(2);
    return fmtCount(raw);
  }
  // fix84: delta arrow SVG (mirrors the PHP $paDeltaArrow) — real TikTok
  // circle + white shafted arrow; DOWN is the same SVG rotated by CSS.
  // The parenthetical is a separate grey span; the absolute keeps its
  // direction colour (blue up / grey down).
  var PA_DELTA_ARROW = '<svg class="pa-tri-svg" viewBox="0 0 12 12" aria-hidden="true"><path d="M6 2.8L8.8 5.8H6.9V9.2H5.1V5.8H3.2Z" fill="#fff"/></svg>';
  function isZeroDelta(t) {
    var abs = String(t.delta_abs == null ? '' : t.delta_abs).replace(/[^0-9.\-]/g, '');
    if (abs === '' || abs === '-' || parseFloat(abs) !== 0) return false;
    if (t.delta_pct === null || t.delta_pct === undefined) return true;
    var pct = String(t.delta_pct).replace(/[^0-9.\-]/g, '');
    return pct === '' || parseFloat(pct) === 0;
  }
  function deltaHtml(t) {
    var html = (isZeroDelta(t) ? '' : '<span class="pa-tri">' + PA_DELTA_ARROW + '</span> ')
      + '<span class="pa-delta-abs">' + escapeHtml(t.delta_abs) + '</span>';
    if (t.delta_pct !== null && t.delta_pct !== undefined) html += ' <span class="pa-delta-pct">(' + escapeHtml(t.delta_pct) + ')</span>';
    return html;
  }
  function escapeHtml(s) {
    return String(s).replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;');
  }
  // fix101 (recording): range switch shows skeleton grey boxes
  // (6 tiles + chart box + Article link metrics card) briefly,
  // then values. Selected pill scrolls into view (365/Custom).
  var paSkelTimer = null;
  function scrollPillIntoView(p) {
    // fix121 (recording 23:31): 7->28 no scroll, 60 slight left
    // scroll (Cust peek), 365 more (Custom full), back reverse fit.
    var row = p.parentElement;
    if (!row) return;
    var idx = Array.prototype.indexOf.call(row.children, p);
    var max = Math.max(0, row.scrollWidth - row.clientWidth);
    var frac = [0, 0, 0.34, 1, 1][idx] || 0;
    var target = max * frac;
    if (row.scrollTo) row.scrollTo({ left: target, behavior: 'smooth' }); else row.scrollLeft = target;
  }
  pills.forEach(function (p) {
    p.addEventListener('click', function () {
      var key = p.getAttribute('data-pa-range');
      scrollPillIntoView(p);
      if (key === 'custom') { openSheet(); return; }
      // fix166 (user 01:01): range change par loading, pills par nahi
      // (skeleton pills ke neeche, pills saaf). Content instant rehta
      // hai (fix162), Editor mein loading nahi.
      pills.forEach(function (q) { q.classList.toggle('on', q === p); });
      if (!PA_EDIT && currentTab !== 'content' && window.__fxAnalyticsSkel) window.__fxAnalyticsSkel(currentTab === 'followers' ? 1000 : 1400, currentTab === 'followers' ? 'followers' : null); // fix262 range 7/28/60/365 Followers exact
      renderRange(key); // fix166 range loading pills clean
    });
  });

  var chartBox = $('#pa-chart');
  /* ---- Tile selection + chart metric ---- */
  $$('.pa-tile[data-pa-tile]').forEach(function (tile) {
    function select() {
      $$('.pa-tile[data-pa-tile]').forEach(function (t) { t.classList.remove('on'); });
      tile.classList.add('on');
      currentMetric = tile.getAttribute('data-pa-tile');
      syncRewardsUi();
      renderChart();
    }
    tile.addEventListener('click', select);
    tile.addEventListener('keydown', function (e) { if (e.key === 'Enter' || e.key === ' ') { e.preventDefault(); select(); } });
  });

  /* ---- Chart (SVG polyline + area, dots, tooltip) ---- */
  var svg = $('#pa-chart-svg');
  var tooltip = $('#pa-tooltip');
  var NS = 'http://www.w3.org/2000/svg';
  function seriesDates(d, metric) {
    var out = [];
    var cs = (metric && d.chart_labels && d.chart_labels[metric] && d.chart_labels[metric].chart_start) || d.chart_start;
    var start = new Date(cs + 'T00:00:00');
    for (var i = 0; i < d.days; i++) {
      var t = new Date(start.getTime() + i * 86400000);
      out.push(t.toISOString().slice(0, 10));
    }
    return out;
  }
  // fix101 (recording 2026-12-10): per-metric Y axis — real TikTok
  // rescales per tile (Likes 12/8/4, Comments 3/2/1, Shares 13/8/4,
  // rewards 3/2/1 flat). Stored y_axis is the Post views axis only;
  // other metrics derive thirds of max x 8/7 (viewersYAxis rule).
  function axisForMetric(metric, series) {
    var d = DATA[currentRange];
    var cl = d && d.chart_labels && d.chart_labels[metric];
    if (cl && cl.y_axis && cl.y_axis.length === 3) return cl.y_axis;
    if (metric === 'post_views' && d && d.y_axis) return d.y_axis;
    var max = 0;
    (series || []).forEach(function (v) { max = Math.max(max, Number(v) || 0); });
    if (max <= 0) return ['3', '2', '1'];
    var third = Math.ceil(max * 8 / 7 / 3 * 10) / 10;
    if (third < 10) third = Math.ceil(third);
    return [3, 2, 1].map(function (m) {
      var v = third * m;
      return v >= 10000 ? trimNum(v / 1000) + 'K' : String(Math.round(v * 10) / 10).replace(/\.0$/, '');
    });
  }
  function axisFor(series) {
    var d = DATA[currentRange];
    if (paDragMax !== null) {
      if (paDragAxis) return paDragAxis;
      var third0 = paDragMax / 3;
      return [3, 2, 1].map(function (m) {
        var v = third0 * m;
        return v >= 10000 ? trimNum(v / 1000) + 'K' : String(Math.round(v * 10) / 10).replace(/\.0$/, '');
      });
    }
    var clA = d && d.chart_labels && d.chart_labels[currentMetric];
    if (clA && clA.y_axis && clA.y_axis.length === 3) return clA.y_axis;
    if (currentMetric === 'post_views' && d && d.y_axis) return d.y_axis;
    var max = 0;
    (series || []).forEach(function (v) { max = Math.max(max, Number(v) || 0); });
    if (max <= 0) return ['3', '2', '1'];
    var third = Math.ceil(max * 8 / 7 / 3 * 10) / 10;
    if (third < 10) third = Math.ceil(third);
    return [3, 2, 1].map(function (m) {
      var v = third * m;
      return v >= 10000 ? trimNum(v / 1000) + 'K' : String(Math.round(v * 10) / 10).replace(/\.0$/, '');
    });
  }
  // fix101: Est. rewards selected shifts the date label + chart X
  // labels one day later (Nov 11 - Dec 8 -> Nov 12 - Dec 9); on
  // 365d the chart is replaced by the 60-days note + button.
  function shiftLabel(label, days) {
    return String(label).replace(/([A-Z][a-z]{2}) (\d{1,2})(, (\d{4}))?/g, function (m, mon, day, _c, yr) {
      var dt = new Date((yr || new Date().getFullYear()) + ' ' + mon + ' ' + day);
      if (isNaN(dt)) return m;
      dt.setDate(dt.getDate() + days);
      var out = dt.toLocaleDateString('en-US', { month: 'short', day: 'numeric' });
      return yr ? out + ', ' + dt.getFullYear() : out;
    });
  }
  function syncRewardsUi() {
    var d = DATA[currentRange];
    var isRewards = currentMetric === 'rewards';
    var is365 = currentRange === '365d';
    var btn = $('#pa-rewards-btn');
    if (btn) btn.hidden = !isRewards;
    var note = $('#pa-rewards-note');
    if (note) note.hidden = !(isRewards && is365);
    if (chartBox) chartBox.hidden = isRewards && is365;
    if (dateLabel && d) dateLabel.textContent = (isRewards && !is365) ? shiftLabel(d.date_label, 1) : d.date_label;
  }
  function renderChart() {
    if (PA_EDIT) { renderEditCharts(); return; }
    if (!svg) return;
    var d = DATA[currentRange];
    if (!d) return;
    var series = d.series[currentMetric] || [];
    var n = series.length;
    var axis = axisFor(series);
    var max = parseAxis(axis[0]) || 1;
    var W = 560, H = 320, L = 8, R = 510, T = 21, B = 272;
    // fix80: plot geometry re-measured from the real chart — the top
    // gridline sits at CSS 547.1 and the bottom at 649.2 (ours were
    // 543.4/645.0), and the line ends at CSS 337.0, 2.7 left of the
    // y-labels (ours ended at 325.6, 28.4 short). T 15->21, B 256->272
    // (gridline spacing 80.3->83.7 SVG units) and R 492->510.
    var X = function (i) { return n <= 1 ? L : L + (R - L) * i / (n - 1); };
    var Y = function (v) { return T + (1 - Math.max(0, v) / max) * (B - T); };
    while (svg.firstChild) svg.removeChild(svg.firstChild);
    // Area fill gradient (blue .20 at the line fading to 0 at the
    // baseline — same shape as the video board's area fill).
    var defs = document.createElementNS(NS, 'defs');
    var grad = document.createElementNS(NS, 'linearGradient');
    grad.setAttribute('id', 'pa-fill-grad');
    grad.setAttribute('gradientUnits', 'userSpaceOnUse');
    grad.setAttribute('x1', '0'); grad.setAttribute('y1', T);
    grad.setAttribute('x2', '0'); grad.setAttribute('y2', B);
    var s1 = document.createElementNS(NS, 'stop');
    s1.setAttribute('offset', '0%'); s1.setAttribute('stop-color', '#0374d8'); s1.setAttribute('stop-opacity', '0.30');
    var s2 = document.createElementNS(NS, 'stop');
    s2.setAttribute('offset', '100%'); s2.setAttribute('stop-color', '#0374d8'); s2.setAttribute('stop-opacity', '0');
    grad.appendChild(s1); grad.appendChild(s2); defs.appendChild(grad); svg.appendChild(defs);
    // gridlines + Y labels (right)
    var yVals = [parseAxis(axis[0]), parseAxis(axis[1]), parseAxis(axis[2])];
    yVals.forEach(function (yv, gi) {
      var y = Y(yv);
      var line = document.createElementNS(NS, 'line');
      line.setAttribute('x1', L); line.setAttribute('x2', R);
      line.setAttribute('y1', y); line.setAttribute('y2', y);
      line.setAttribute('class', 'pa-gridline');
      svg.appendChild(line);
      var tx = document.createElementNS(NS, 'text');
      tx.setAttribute('x', 558); tx.setAttribute('y', y + 8);
      // fix80: y-label dy 6->8 — with the 17px label font the glyphs
      // centre on the gridline + ~5 SVG units, as in real TikTok
      // (real "2.4K" spans CSS 543.8-550.4 around gridline 547.1).
      tx.setAttribute('class', 'pa-axis-label');
      tx.setAttribute('text-anchor', 'end');
      tx.textContent = axis[gi];
      svg.appendChild(tx);
    });
    // X labels
    // fix80: end x-label anchored at R-5 — real "Dec 8" ends at CSS
    // 334.0, 3.0 left of the line end (337.0); the start label stays
    // anchored at L (real "Dec 2" starts at 31.0 = L exactly).
    [['start', L, 'start'], ['end', R - 5, 'end']].forEach(function (pair) {
      var tx = document.createElementNS(NS, 'text');
      tx.setAttribute('x', pair[1]);
      tx.setAttribute('y', 299);
      tx.setAttribute('class', 'pa-axis-label pa-x-label');
      tx.setAttribute('text-anchor', pair[2]);
      var labs = d.series_labels && d.series_labels[currentMetric];
      var clX = d.chart_labels && d.chart_labels[currentMetric];
      var filledLabs = labs ? labs.map(function (x) { return String(x || '').trim(); }).filter(function (x) { return x !== ''; }) : [];
      var xl = filledLabs.length ? (pair[0] === 'start' ? filledLabs[0] : filledLabs[filledLabs.length - 1]) : (clX && clX[pair[0] === 'start' ? 'x_start' : 'x_end'] ? clX[pair[0] === 'start' ? 'x_start' : 'x_end'] : (labs && labs.length ? '' : (pair[0] === 'start' ? d.x_start : d.x_end))); // fix276 labelled wins
      tx.textContent = (!clX && !labs && currentMetric === 'rewards' && currentRange !== '365d') ? shiftLabel(xl, 1) : xl;
      svg.appendChild(tx);
    });
    // area + line
    var pts = series.map(function (v, i) { return [X(i), Y(v)]; });
    if (pts.length) {
      var base = document.createElementNS(NS, 'line');
      base.setAttribute('x1', L); base.setAttribute('x2', R);
      base.setAttribute('y1', B); base.setAttribute('y2', B);
      base.setAttribute('class', 'pa-baseline');
      svg.appendChild(base);
      var areaD = 'M' + pts[0][0] + ',' + B + ' L' + pts.map(function (p) { return p[0] + ',' + p[1]; }).join(' L') + ' L' + pts[pts.length - 1][0] + ',' + B + ' Z';
      var area = document.createElementNS(NS, 'path');
      area.setAttribute('d', areaD);
      area.setAttribute('class', 'pa-area');
      svg.appendChild(area);
      var line = document.createElementNS(NS, 'polyline');
      line.setAttribute('points', pts.map(function (p) { return p[0] + ',' + p[1]; }).join(' '));
      line.setAttribute('class', 'pa-line');
      svg.appendChild(line);
      // dots (only when sparse enough to see)
      if (n <= 7) { // fix101: dots on 7d only; 28d+ line has no dots (recording)
        pts.forEach(function (p, i) {
          var c = document.createElementNS(NS, 'circle');
          c.setAttribute('cx', p[0]); c.setAttribute('cy', p[1]);
          c.setAttribute('r', 3.2); // fix115 real dot outer ~4.7 CSS
          c.setAttribute('class', 'pa-dot');
          c.setAttribute('data-i', i);
          svg.appendChild(c);
        });
      }
    }
    svg.addEventListener('click', onChartTap);
    svg.addEventListener('mousemove', onChartTap);
    function onChartTap(e) {
      var rect = svg.getBoundingClientRect();
      var px = (e.clientX - rect.left) / rect.width * W;
      var best = 0, bestDx = 1e9;
      for (var i = 0; i < n; i++) {
        var dx = Math.abs(X(i) - px);
        if (dx < bestDx) { bestDx = dx; best = i; }
      }
      showTooltip(best);
    }
    function showTooltip(i) {
      var dates = seriesDates(d, currentMetric);
      var v = series[i];
      tooltip.innerHTML = '<b>' + escapeHtml(fmtShortDate(dates[i] || '')) + '</b><br>' + escapeHtml(fmtTooltip(currentMetric, v));
      tooltip.hidden = false;
      var px = X(i) / W * 100;
      tooltip.style.left = Math.max(2, Math.min(88, px - 8)) + '%';
      tooltip.style.top = '2px';
    }
    if (tooltip) tooltip.hidden = true;
  }
  renderChart();
  if (chartBox) {
    chartBox.addEventListener('mouseleave', function () { if (tooltip) tooltip.hidden = true; });
  }
  /* ---- fix102: Editor Mode step-by-step named graph sections
     (user design, like Video Analytics board editor): SIX graphs —
     Post views, Profile views, Likes, Comments, Shares, Est.
     rewards — each drag-editable, live redraw, value label follows,
     frozen scale during drag, typed series secondary/synced. ---- */
  function drawGraph(svgEl, metric, frozenAxis) {
    if (!svgEl) return;
    var d = DATA[currentRange]; if (!d) return;
    var series = d.series[metric] || [];
    var n = series.length;
    var axis = frozenAxis || axisForMetric(metric, series);
    var max = parseAxis(axis[0]) || 1;
    var L = 8, R = 510, T = 21, B = 272;
    var X = function (i) { return n <= 1 ? L : L + (R - L) * i / (n - 1); };
    var Y = function (v) { return T + (1 - Math.max(0, v) / max) * (B - T); };
    while (svgEl.firstChild) svgEl.removeChild(svgEl.firstChild);
    var defs = document.createElementNS(NS, 'defs');
    var grad = document.createElementNS(NS, 'linearGradient');
    grad.setAttribute('id', 'pa-fill-grad-' + metric);
    grad.setAttribute('x1', '0'); grad.setAttribute('y1', '0');
    grad.setAttribute('x2', '0'); grad.setAttribute('y2', '1');
    var s1 = document.createElementNS(NS, 'stop');
    s1.setAttribute('offset', '0%'); s1.setAttribute('stop-color', '#0374d8'); s1.setAttribute('stop-opacity', '0.30');
    var s2 = document.createElementNS(NS, 'stop');
    s2.setAttribute('offset', '100%'); s2.setAttribute('stop-color', '#0374d8'); s2.setAttribute('stop-opacity', '0');
    grad.appendChild(s1); grad.appendChild(s2); defs.appendChild(grad); svgEl.appendChild(defs);
    [0, 1, 2].forEach(function (gi) {
      var y = Y(parseAxis(axis[gi]));
      var line = document.createElementNS(NS, 'line');
      line.setAttribute('x1', L); line.setAttribute('x2', R);
      line.setAttribute('y1', y); line.setAttribute('y2', y);
      line.setAttribute('class', 'pa-gridline'); svgEl.appendChild(line);
      var tx = document.createElementNS(NS, 'text');
      tx.setAttribute('x', 558); tx.setAttribute('y', y + 8);
      tx.setAttribute('class', 'pa-axis-label'); tx.setAttribute('text-anchor', 'end');
      tx.textContent = axis[gi]; svgEl.appendChild(tx);
    });
    [['start', L, 'start'], ['end', R - 5, 'end']].forEach(function (pair) {
      var tx = document.createElementNS(NS, 'text');
      tx.setAttribute('x', pair[1]); tx.setAttribute('y', 299);
      tx.setAttribute('class', 'pa-axis-label pa-x-label'); tx.setAttribute('text-anchor', pair[2]);
      var labs = d.series_labels && d.series_labels[metric];
      var clX = d.chart_labels && d.chart_labels[metric];
      var filledLabs = labs ? labs.map(function (x) { return String(x || '').trim(); }).filter(function (x) { return x !== ''; }) : [];
      var xl = filledLabs.length ? (pair[0] === 'start' ? filledLabs[0] : filledLabs[filledLabs.length - 1]) : (clX && clX[pair[0] === 'start' ? 'x_start' : 'x_end'] ? clX[pair[0] === 'start' ? 'x_start' : 'x_end'] : (labs && labs.length ? '' : (pair[0] === 'start' ? d.x_start : d.x_end))); // fix276 labelled wins
      tx.textContent = (!clX && !labs && metric === 'rewards' && currentRange !== '365d') ? shiftLabel(xl, 1) : xl;
      svgEl.appendChild(tx);
    });
    var pts = series.map(function (v, i) { return [X(i), Y(v)]; });
    if (pts.length) {
      var base = document.createElementNS(NS, 'line'); // fix116 same design har graph
      base.setAttribute('x1', L); base.setAttribute('x2', R);
      base.setAttribute('y1', B); base.setAttribute('y2', B);
      base.setAttribute('class', 'pa-baseline'); svgEl.appendChild(base);
      var area = document.createElementNS(NS, 'path');
      area.setAttribute('d', 'M' + pts[0][0] + ',' + B + ' L' + pts.map(function (q) { return q[0] + ',' + q[1]; }).join(' L') + ' L' + pts[pts.length - 1][0] + ',' + B + ' Z');
      area.setAttribute('class', 'pa-area');
      // fix103: blue shade under the line — CSS .pa-area points at
      // #pa-fill-grad (view chart) but editor gradients are
      // #pa-fill-grad-<metric>, so the fill never rendered.
      area.style.fill = 'url(#pa-fill-grad-' + metric + ')'; // inline style beats .pa-area CSS
      svgEl.appendChild(area);
      var line = document.createElementNS(NS, 'polyline');
      line.setAttribute('points', pts.map(function (q) { return q[0] + ',' + q[1]; }).join(' '));
      line.setAttribute('class', 'pa-line'); svgEl.appendChild(line);
      var stepH = Math.max(1, Math.ceil(n / 28));
      pts.forEach(function (q, i) {
        if (i % stepH !== 0 && i !== n - 1) return;
        var hit = document.createElementNS(NS, 'circle');
        hit.setAttribute('cx', q[0]); hit.setAttribute('cy', q[1]); hit.setAttribute('r', 26);
        hit.setAttribute('class', 'pa-drag-hit'); hit.setAttribute('data-i', i); svgEl.appendChild(hit);
        var dot = document.createElementNS(NS, 'circle');
        dot.setAttribute('cx', q[0]); dot.setAttribute('cy', q[1]); dot.setAttribute('r', 8);
        dot.setAttribute('class', 'pa-drag-dot'); dot.setAttribute('data-i', i); svgEl.appendChild(dot);
      });
    }
  }
  function renderEditCharts() {
    KEYS.forEach(function (metric) { drawGraph($('#pa-chart-svg-' + metric), metric, null); });
  }
  // fix105: chart-label inputs mirror live onto their graph.
  if (PA_EDIT) {
    $$('[data-pa-cl]').forEach(function (inp) {
      inp.addEventListener('input', function () {
        var metric = inp.getAttribute('data-pa-cl');
        var field = inp.getAttribute('data-pa-cl-field');
        var d = DATA[currentRange]; if (!d) return;
        d.chart_labels = d.chart_labels || {};
        d.chart_labels[metric] = d.chart_labels[metric] || {};
        if (field === 'y_axis') {
          var vals = [0, 1, 2].map(function (ai) {
            var el = document.querySelector('[data-pa-cl="' + metric + '"][data-pa-cl-field="y_axis"][data-pa-cl-i="' + ai + '"]');
            return el ? el.value : '';
          });
          d.chart_labels[metric].y_axis = vals;
        } else {
          d.chart_labels[metric][field] = inp.value;
        }
        drawGraph($('#pa-chart-svg-' + metric), metric, null);
      });
    });
  }
  if (PA_EDIT) {
    var syncSeriesInput = function (metric) {
      var ta = document.querySelector('[name="series[' + metric + ']"]');
      if (ta) ta.value = (DATA[currentRange].series[metric] || []).map(function (v) {
        return String(Math.round(Number(v) * 100) / 100);
      }).join(', ');
    };
    KEYS.forEach(function (metric) {
      var svgEl = $('#pa-chart-svg-' + metric);
      var tip = $('#pa-tooltip-' + metric);
      if (!svgEl) return;
      var drag = null;
      var move = function (ev) {
        if (!drag) return;
        var d = DATA[currentRange];
        var series = d.series[metric] || [];
        var rect = svgEl.getBoundingClientRect();
        var py = (ev.clientY - rect.top) / rect.height * 320;
        var T = 21, B = 272;
        var yC = Math.max(T, Math.min(B, py));
        var raw = (1 - (yC - T) / (B - T)) * drag.max;
        // fix210 Fine: relative slow drag (1/10 speed) exact point ke liye.
        var section = svgEl.closest('.pa-graph-section');
        if (section && section.dataset.fine === '1' && drag.startVal !== undefined) {
          raw = drag.startVal + (raw - drag.startRaw) / 10;
        }
        raw = snapAxis(raw, drag.axis.map(parseAxis), section);
        // fix222 left/right: move value to target date slot.
        var px = (ev.clientX - rect.left) / rect.width * 560;
        if (series.length > 1) {
          var target = Math.max(0, Math.min(series.length - 1, Math.round((px - 8) / (510 - 8) * (series.length - 1))));
          if (target !== drag.idx) {
            var moved = series.splice(drag.idx, 1)[0];
            series.splice(target, 0, moved);
            drag.idx = target;
            if (section) section.dataset.sel = target;
            $$('[data-pa-rows="' + metric + '"] .pa-dp-row').forEach(function (rEl, i) {
              var inp = rEl.querySelector('.pa-dp-value'); if (inp) inp.value = series[i];
            });
          }
        }
        var step = metric === 'rewards' ? 0.01 : 1;
        var v = Math.round(Math.max(0, Math.min(drag.max, Math.round(raw / step) * step)) * 100) / 100;
        series[drag.idx] = v;
        drawGraph(svgEl, metric, drag.axis);
        syncSeriesInput(metric);
        var rowEl = $$('[data-pa-rows="' + metric + '"] .pa-dp-row')[drag.idx];
        if (rowEl) rowEl.querySelector('.pa-dp-value').value = v;
        syncPoints(metric);
        var dates = seriesDates(d, metric);
        var n = series.length;
        var x = n <= 1 ? 8 : 8 + (510 - 8) * drag.idx / (n - 1);
        if (tip) {
          tip.innerHTML = '<b>' + escapeHtml(fmtShortDate(dates[drag.idx] || '')) + '</b><br>' + escapeHtml(fmtTooltip(metric, v));
          tip.hidden = false;
          tip.style.left = Math.max(2, Math.min(88, x / 560 * 100 - 8)) + '%';
          tip.style.top = '2px';
        }
      };
      svgEl.addEventListener('pointerdown', function (ev) {
        var d = DATA[currentRange]; if (!d) return;
        var series = d.series[metric] || []; var n = series.length; if (!n) return;
        var rect = svgEl.getBoundingClientRect();
        var px = (ev.clientX - rect.left) / rect.width * 560;
        var best = 0, bestDx = 1e9;
        for (var i = 0; i < n; i++) {
          var x = n <= 1 ? 8 : 8 + (510 - 8) * i / (n - 1);
          if (Math.abs(x - px) < bestDx) { bestDx = Math.abs(x - px); best = i; }
        }
        var axis = axisForMetric(metric, series);
        drag = { idx: best, axis: axis, max: parseAxis(axis[0]) || 1, startVal: Number(series[best]) || 0 };
        drag.startRaw = (1 - (Math.max(21, Math.min(272, (ev.clientY - rect.top) / rect.height * 320)) - 21) / (272 - 21)) * drag.max;
        var sec210 = svgEl.closest('.pa-graph-section'); if (sec210) sec210.dataset.sel = best;
        ev.preventDefault();
        try { svgEl.setPointerCapture(ev.pointerId); } catch (e) {}
        move(ev);
      });
      svgEl.addEventListener('pointermove', move);
      var end = function () {
        if (!drag) return;
        drag = null;
        drawGraph(svgEl, metric, null); // axis rescales on release
        syncSeriesInput(metric);
        if (tip) tip.hidden = true;
      };
      svgEl.addEventListener('pointerup', end);
      svgEl.addEventListener('pointercancel', end);
    });
    renderEditCharts();
    /* Data points rows (board pattern): label + value inputs,
       up/down reorder, x delete, + Add point. Rows sync into
       points_json[metric] (one hidden field per graph) + DATA. */
    var syncPoints = function (metric) {
      var rows = $$('[data-pa-rows="' + metric + '"] .pa-dp-row');
      var pts = rows.map(function (r) {
        return { label: r.querySelector('.pa-dp-label').value,
                 value: parseQty(r.querySelector('.pa-dp-value').value) };
      });
      var hid = document.querySelector('[name="points_json[' + metric + ']"]');
      if (hid) hid.value = JSON.stringify(pts);
      DATA[currentRange].series[metric] = pts.map(function (p) { return p.value; });
      if (!DATA[currentRange].series_labels) DATA[currentRange].series_labels = {};
      DATA[currentRange].series_labels[metric] = pts.map(function (p) { return p.label; });
      syncSeriesInput(metric);
    };
    var bindRow = function (metric, row) {
      row.querySelector('.pa-dp-value').addEventListener('input', function () {
        syncPoints(metric); drawGraph($('#pa-chart-svg-' + metric), metric, null);
      });
      row.querySelector('.pa-dp-label').addEventListener('input', function () {
        syncPoints(metric); drawGraph($('#pa-chart-svg-' + metric), metric, null);
      });
      row.querySelector('.pa-dp-up').addEventListener('click', function () {
        var prev = row.previousElementSibling;
        if (prev) row.parentNode.insertBefore(row, prev);
        syncPoints(metric); drawGraph($('#pa-chart-svg-' + metric), metric, null);
      });
      row.querySelector('.pa-dp-down').addEventListener('click', function () {
        var next = row.nextElementSibling;
        if (next) row.parentNode.insertBefore(next, row);
        syncPoints(metric); drawGraph($('#pa-chart-svg-' + metric), metric, null);
      });
      row.querySelector('.pa-dp-del').addEventListener('click', function () {
        if (row.parentNode.children.length <= 2) return;
        row.remove();
        syncPoints(metric); drawGraph($('#pa-chart-svg-' + metric), metric, null);
      });
    };
    KEYS.forEach(function (metric) {
      $$('[data-pa-rows="' + metric + '"] .pa-dp-row').forEach(function (row) { bindRow(metric, row); });
      syncPoints(metric);
      var addBtn = document.querySelector('[data-pa-add="' + metric + '"]');
      if (addBtn) addBtn.addEventListener('click', function () {
        // fix210: selected point ke BAAD insert, value dono neighbours
        // ka average (shape exact rehta hai), label agli date.
        var wrap = $('[data-pa-rows="' + metric + '"]');
        var rows210 = $$('.pa-dp-row', wrap);
        var section = wrap.closest('.pa-graph-section');
        var sel = section && section.dataset.sel !== undefined ? Math.min(+section.dataset.sel, rows210.length - 1) : rows210.length - 1;
        var cur = rows210[sel], nxt = rows210[sel + 1];
        var v210 = cur ? parseQty(cur.querySelector('.pa-dp-value').value) : 0;
        if (cur && nxt) v210 = Math.round((v210 + parseQty(nxt.querySelector('.pa-dp-value').value)) / 2 * 100) / 100;
        var row = document.createElement('div');
        row.className = 'pa-dp-row';
        row.innerHTML = '<input class="pa-dp-label" type="text" value="" aria-label="New point label">'
          + '<input class="pa-dp-value" type="text" inputmode="decimal" value="' + v210 + '" aria-label="New point value">'
          + '<span class="pa-dp-ctl"><button type="button" class="pa-dp-up" aria-label="Move point up">↑</button>'
          + '<button type="button" class="pa-dp-down" aria-label="Move point down">↓</button>'
          + '<button type="button" class="pa-dp-del" aria-label="Delete point">×</button></span>';
        if (nxt) wrap.insertBefore(row, nxt); else wrap.appendChild(row);
        if (section) section.dataset.sel = sel + 1;
        bindRow(metric, row);
        syncPoints(metric); drawGraph($('#pa-chart-svg-' + metric), metric, null);
        row.querySelector('.pa-dp-label').focus();
      });
    });
    /* fix278 Auto Fill Graph (Overview) */
    KEYS.forEach(function (metric) {
      var afBtn = document.querySelector('[data-pa-autofill="' + metric + '"]');
      if (!afBtn) return;
      afBtn.addEventListener('click', function () {
        var rows = $$('[data-pa-rows="' + metric + '"] .pa-dp-row');
        var pts = rows.map(function (r) { return { label: r.querySelector('.pa-dp-label').value, value: r.querySelector('.pa-dp-value').value }; });
        window.__fxAutoFill('profile_' + metric, pts, { graph: metric }, afBtn).then(function (d) {
          var wrap = $('[data-pa-rows="' + metric + '"]');
          wrap.innerHTML = '';
          d.points.forEach(function (p) {
            var row = document.createElement('div'); row.className = 'pa-dp-row';
            row.innerHTML = '<input class="pa-dp-label" type="text" aria-label="Point label">'
              + '<input class="pa-dp-value" type="text" inputmode="decimal" aria-label="Point value">'
              + '<span class="pa-dp-ctl"><button type="button" class="pa-dp-up">↑</button>'
              + '<button type="button" class="pa-dp-down">↓</button><button type="button" class="pa-dp-del">×</button></span>';
            row.querySelector('.pa-dp-label').value = p.label;
            row.querySelector('.pa-dp-value').value = p.value;
            wrap.appendChild(row); bindRow(metric, row);
          });
          syncPoints(metric); drawGraph($('#pa-chart-svg-' + metric), metric, null);
        }).catch(function () { afBtn.textContent = 'Auto Fill Graph (try again)'; });
      });
    });
    /* fix104 traffic rule (user correction 2026-12-10): NO
       auto-distribution, total is NOT forced to 100 — Following /
       For You / Sound can be 0% (no traffic from there) and
       distributing would corrupt the real shares. Simple system:
       type a percentage -> that row's blue line fills exactly
       that %; drag syncs that row's % only; other rows NEVER
       change. He distributes 100 manually himself. */
    /* Traffic rows (fix104 user rule): ONLY label + % editable — no add/delete/reorder, heading fixed. */
    var bindTrafficRow = function (row) {
      // fix103: EXACTLY the Video Analytics traffic editor system —
      // typing a % fills the bar to that % immediately (board
      // ed-bar-fill input sync), drag syncs the input (below),
      // auto-sort descending on commit (change/blur + save rule).
      var pctIn = row.querySelector('.pa-traffic-pct-in');
      if (pctIn) {
        var syncBar = function () {
          var pct = Math.max(0, Math.min(100, parseFloat(String(pctIn.value).replace('%', '')) || 0));
          pct = Math.round(pct * 10) / 10;
          var bar = row.querySelector('.pa-traffic-bar');
          var handle = row.querySelector('.pa-traffic-handle');
          if (bar) bar.style.width = pct + '%';
          if (handle) handle.style.left = pct + '%';
        };
        pctIn.addEventListener('input', syncBar);
        pctIn.addEventListener('change', function () {
          syncBar();
          var wrap = row.closest('.pa-traffic'); if (!wrap) return;
          var rows = $$('.pa-traffic-row', wrap);
          rows.sort(function (a, b) {
            var av = parseFloat((a.querySelector('.pa-traffic-pct-in') || {}).value) || 0;
            var bv = parseFloat((b.querySelector('.pa-traffic-pct-in') || {}).value) || 0;
            return bv - av;
          });
          rows.forEach(function (r) { wrap.appendChild(r); });
        });
        syncBar(); // initial render: bar = stored % exact
      }
    };
    $$('.pa-traffic-row').forEach(bindTrafficRow);
    /* Traffic bars: drag end left/right sets % live; rows auto-sort
       descending on release (commit rule), save persists. */
    var bindTrafficDrag = function (track) {
      var row = track.closest('.pa-traffic-row');
      var input = row ? row.querySelector('.pa-traffic-pct-in') : null;
      var bar = track.querySelector('.pa-traffic-bar');
      var handle = track.querySelector('.pa-traffic-handle');
      var dragging = false;
      var setFromEvent = function (ev) {
        var r = track.getBoundingClientRect();
        var pct = Math.max(0, Math.min(100, (ev.clientX - r.left) / r.width * 100));
        pct = Math.round(pct * 10) / 10;
        if (bar) bar.style.width = pct + '%';
        if (handle) handle.style.left = pct + '%';
        if (input) input.value = pct;
      };
      track.addEventListener('pointerdown', function (ev) {
        dragging = true; ev.preventDefault();
        try { track.setPointerCapture(ev.pointerId); } catch (e) {}
        setFromEvent(ev);
      });
      track.addEventListener('pointermove', function (ev) { if (dragging) setFromEvent(ev); });
      var endBar = function () {
        if (!dragging) return; dragging = false;
        var wrap = track.closest('.pa-traffic'); if (!wrap) return;
        var rows = $$('.pa-traffic-row', wrap);
        rows.sort(function (a, b) {
          var av = parseFloat((a.querySelector('.pa-traffic-pct-in') || {}).value) || 0;
          var bv = parseFloat((b.querySelector('.pa-traffic-pct-in') || {}).value) || 0;
          return bv - av;
        });
        rows.forEach(function (r) { wrap.appendChild(r); });
      };
      track.addEventListener('pointerup', endBar);
      track.addEventListener('pointercancel', endBar);
    };
    $$('.pa-traffic-track-edit').forEach(bindTrafficDrag);
  }

  /* ---- Viewers tab (Step 4, spec §5) ---- */
  // Key metrics: Total (single blue line) or New (blue New line +
  // grey Returning line + legend). Viewer insights: Gender donut
  // (server-rendered SVG swapped per range), Age bars, Locations
  // top-5 + stacked bottom sheets. Most active times: Hours/Days
  // bar charts with the dark peak bar + persistent tooltip. All
  // geometry mirrors the Overview chart (viewBox 560x210, L=8, R=492,
  // T=10, B=168) so the two tabs render identically.
  var viewersSvg = $('#pa-viewers-chart-svg');
  var viewersTooltip = $('#pa-viewers-tooltip');
  var viewersLegend = $('#pa-viewers-legend');
  function updateTempRow() {
    var tempRow = $('.pa-temp-row');
    if (!tempRow) return;
    var note = $('#pa-temp-note');
    var vNote = $('#pa-viewers-note');
    var fNote = $('#pa-followers-note');
    var cNote = $('#pa-content-note');
    var ovNote = $('.pa-panel[data-pa-panel="overview"] .pa-note');
    var show = false, text = '';
    if (currentTab === 'followers') {
      var fd = FOLLOWERS[currentRange];
      show = !!(fd && fd.is_temp) && !REVIEWED.followers;
      text = 'Followers numbers are placeholders — tap “Analytics” above to correct them in Editor Mode.';
      if (fNote) fNote.style.display = show ? '' : 'none';
    } else if (currentTab === 'viewers') {
      var vd = VIEWERS[currentRange];
      show = !!(vd && vd.is_temp) && !REVIEWED.viewers;
      text = 'Viewers numbers are placeholders — tap “Analytics” above to correct them in Editor Mode.';
      if (vNote) vNote.style.display = show ? '' : 'none';
    } else if (currentTab === 'overview') {
      var od = DATA[currentRange];
      show = !!(od && od.is_temp) && !REVIEWED.overview;
      text = 'Overview numbers are placeholders — tap “Analytics” above to correct them in Editor Mode.';
      if (ovNote) ovNote.style.display = show ? '' : 'none';
    } else if (currentTab === 'content') {
      var cd = CONTENT[currentRange];
      show = !!(cd && cd.is_temp) && !REVIEWED.content;
      text = 'Top posts are placeholders — tap “Analytics” above to correct them in Editor Mode.';
      if (cNote) cNote.style.display = show ? '' : 'none';
    } else if (currentTab === 'inspiration') {
      show = !REVIEWED.inspiration;
      text = 'Inspiration topics are placeholders from the recording’s values ledger (Dec 7, 2026).';
    } else {
      show = false;
    }
    tempRow.style.display = show ? '' : 'none';
    if (note) note.textContent = text;
  }
  function viewersTileHtml(t) {
    return deltaHtml(t);
  }
  function renderViewersRange(key) {
    var d = VIEWERS[key];
    if (!d) return;
    currentRange = key;
    // Pills (both sets stay in sync — the range is page-wide).
    $$('.pa-pill[data-pa-viewers-range]').forEach(function (p) { p.classList.toggle('on', p.getAttribute('data-pa-viewers-range') === key); });
    $$('.pa-pill[data-pa-range]').forEach(function (p) { p.classList.toggle('on', p.getAttribute('data-pa-range') === key); });
    $$('[data-pa-viewers-tile]').forEach(function (t, i) { t.classList.toggle('on', i === 0); }); currentViewersMetric = 'total';
    var dl = $('[data-pa-viewers-date-label]');
    if (dl) dl.textContent = d.date_label;
    // Tiles
    $$('[data-pa-viewers-tile]').forEach(function (tile, i) {
      var t = d.tiles[i];
      if (!t) return;
      var val = $('[data-pa-viewers-tile-val]', tile);
      if (val) val.textContent = t.display;
      var delta = $('[data-pa-viewers-tile-delta]', tile);
      if (t.delta_abs === null || t.delta_abs === undefined) {
        // fix79: keep a blank delta line (same as Overview).
        if (delta) {
          delta.className = 'pa-delta pa-delta-blank';
          delta.setAttribute('aria-hidden', 'true');
          delta.innerHTML = '&nbsp;';
        } else {
          var blank = document.createElement('span');
          blank.className = 'pa-delta pa-delta-blank';
          blank.setAttribute('data-pa-viewers-tile-delta', '');
          blank.setAttribute('aria-hidden', 'true');
          blank.innerHTML = '&nbsp;';
          tile.appendChild(blank);
        }
      } else if (delta) {
        delta.className = 'pa-delta ' + (isZeroDelta(t) ? 'zero' : (t.dir === 'down' ? 'down' : 'up'));
        delta.removeAttribute('aria-hidden');
        delta.innerHTML = viewersTileHtml(t);
      } else {
        var span = document.createElement('span');
        span.className = 'pa-delta ' + (isZeroDelta(t) ? 'zero' : (t.dir === 'down' ? 'down' : 'up'));
        span.setAttribute('data-pa-viewers-tile-delta', '');
        span.innerHTML = viewersTileHtml(t);
        tile.appendChild(span);
      }
    });
    updateTempRow();
    renderViewersChart();
    renderViewersInsights();
    renderViewersActive();
  }
  function renderViewersChart() {
    if (!viewersSvg) return;
    var d = VIEWERS[currentRange];
    if (!d) return;
    var isNew = currentViewersMetric === 'new';
    var series = d.series[isNew ? 'new' : 'total'] || [];
    var axis = isNew ? (d.y_axis_new || []) : (d.y_axis_total || []);
    var n = series.length;
    var max = parseAxis(axis[0]) || 1;
    // fix114c: viewBox 210 in a 185px box letterboxed the plot to
    // ~129 CSS (gridlines close, no height — user 96308 vs real
    // 96307). Same 300 geometry as Followers: T26 B270 fills 185.
    var W = 560, H = 300, L = 8, R = 510, T = 26, B = 270; // fix115: plot right real 337 CSS (was 327)
    var X = function (i) { return n <= 1 ? L : L + (R - L) * i / (n - 1); };
    var Y = function (v) { return T + (1 - Math.max(0, v) / max) * (B - T); };
    while (viewersSvg.firstChild) viewersSvg.removeChild(viewersSvg.firstChild);
    if (viewersLegend) viewersLegend.hidden = !isNew;
    var defs = document.createElementNS(NS, 'defs');
    var grad = document.createElementNS(NS, 'linearGradient');
    grad.setAttribute('id', 'pa-viewers-fill-grad');
    grad.setAttribute('gradientUnits', 'userSpaceOnUse');
    grad.setAttribute('x1', '0'); grad.setAttribute('y1', T);
    grad.setAttribute('x2', '0'); grad.setAttribute('y2', B);
    var s1 = document.createElementNS(NS, 'stop');
    s1.setAttribute('offset', '0%'); s1.setAttribute('stop-color', '#0374d8'); s1.setAttribute('stop-opacity', '0.30');
    var s2 = document.createElementNS(NS, 'stop');
    s2.setAttribute('offset', '100%'); s2.setAttribute('stop-color', '#0374d8'); s2.setAttribute('stop-opacity', '0');
    grad.appendChild(s1); grad.appendChild(s2); defs.appendChild(grad); viewersSvg.appendChild(defs);
    // gridlines + Y labels (right)
    [0, 1, 2].forEach(function (gi) {
      var yv = parseAxis(axis[gi]);
      if (!yv && yv !== 0) return;
      var y = Y(yv);
      var line = document.createElementNS(NS, 'line');
      line.setAttribute('x1', L); line.setAttribute('x2', R);
      line.setAttribute('y1', y); line.setAttribute('y2', y);
      line.setAttribute('class', 'pa-gridline');
      viewersSvg.appendChild(line);
      var tx = document.createElementNS(NS, 'text');
      tx.setAttribute('x', 558); tx.setAttribute('y', y + 8);
      tx.setAttribute('class', 'pa-axis-label');
      tx.setAttribute('text-anchor', 'end');
      tx.textContent = axis[gi];
      viewersSvg.appendChild(tx);
    });
    // X labels
    [['start', L, 'start'], ['end', R - 5, 'end']].forEach(function (pair) {
      var tx = document.createElementNS(NS, 'text');
      tx.setAttribute('x', pair[1]);
      tx.setAttribute('y', 298);
      tx.setAttribute('class', 'pa-axis-label pa-x-label');
      tx.setAttribute('text-anchor', pair[2]);
      var _sl=(d.series_labels&&d.series_labels.total)||null;
      var _fl=_sl?_sl.map(function(x){return String(x||'').trim()}).filter(function(x){return x!==''}):[];
      tx.textContent = (_fl.length)
        ? (pair[0] === 'start' ? (_fl[0]||'') : (_fl[_fl.length-1]||''))
        : (pair[0] === 'start' ? d.x_start : d.x_end); // fix275 skip empty labels
      viewersSvg.appendChild(tx);
    });
    var pts = series.map(function (v, i) { return [X(i), Y(v)]; });
    if (pts.length) {
      var base = document.createElementNS(NS, 'line');
      base.setAttribute('x1', L); base.setAttribute('x2', R);
      base.setAttribute('y1', B); base.setAttribute('y2', B);
      base.setAttribute('class', 'pa-baseline');
      viewersSvg.appendChild(base);
      var areaD = 'M' + pts[0][0] + ',' + B + ' L' + pts.map(function (p) { return p[0] + ',' + p[1]; }).join(' L') + ' L' + pts[pts.length - 1][0] + ',' + B + ' Z';
      var area = document.createElementNS(NS, 'path');
      area.setAttribute('d', areaD);
      area.setAttribute('fill', 'url(#pa-viewers-fill-grad)');
      viewersSvg.appendChild(area);
      var line = document.createElementNS(NS, 'polyline');
      line.setAttribute('points', pts.map(function (p) { return p[0] + ',' + p[1]; }).join(' '));
      line.setAttribute('class', 'pa-line');
      viewersSvg.appendChild(line);
      if (currentRange === '7d') { // fix114d: dots SIRF 7 days, 28/60/365 no dots (all analytics)
        pts.forEach(function (p, i) {
          var c = document.createElementNS(NS, 'circle');
          c.setAttribute('cx', p[0]); c.setAttribute('cy', p[1]);
          c.setAttribute('r', 3.2); // fix115: real dot outer ~4.7 CSS (crop 96310)
          c.setAttribute('class', 'pa-dot');
          c.setAttribute('data-i', i);
          viewersSvg.appendChild(c);
        });
      }
    }
    // Returning line (grey, no fill) — only when New is selected.
    if (isNew) {
      var ret = d.series.returning || [];
      var rpts = ret.map(function (v, i) { return [X(i), Y(v)]; });
      if (rpts.length) {
        var rline = document.createElementNS(NS, 'polyline');
        rline.setAttribute('points', rpts.map(function (p) { return p[0] + ',' + p[1]; }).join(' '));
        rline.setAttribute('class', 'pa-viewers-ret-line');
        viewersSvg.appendChild(rline);
        if (currentRange === '7d') { // fix114d: dots SIRF 7 days, 28/60/365 no dots (all analytics)
          rpts.forEach(function (p, i) {
            var c = document.createElementNS(NS, 'circle');
            c.setAttribute('cx', p[0]); c.setAttribute('cy', p[1]);
            c.setAttribute('r', 2.4);
            c.setAttribute('class', 'pa-viewers-ret-dot');
            c.setAttribute('data-i', i);
            viewersSvg.appendChild(c);
          });
        }
      }
    }
    viewersSvg.addEventListener('click', onViewersChartTap);
    viewersSvg.addEventListener('mousemove', onViewersChartTap);
    function onViewersChartTap(e) {
      var rect = viewersSvg.getBoundingClientRect();
      var px = (e.clientX - rect.left) / rect.width * W;
      var best = 0, bestDx = 1e9;
      for (var i = 0; i < n; i++) {
        var dx = Math.abs(X(i) - px);
        if (dx < bestDx) { bestDx = dx; best = i; }
      }
      showViewersTooltip(best);
    }
    function showViewersTooltip(i) {
      if (!viewersTooltip) return;
      var dates = seriesDates(d, currentMetric);
      var v = series[i];
      viewersTooltip.innerHTML = '<b>' + escapeHtml(fmtShortDate(dates[i] || '')) + '</b><br>' + escapeHtml(fmtTooltip(isNew ? 'new_viewers' : 'post_views', v));
      viewersTooltip.hidden = false;
      var px = X(i) / W * 100;
      viewersTooltip.style.left = Math.max(2, Math.min(88, px - 8)) + '%';
      viewersTooltip.style.top = '2px';
    }
    if (viewersTooltip) viewersTooltip.hidden = true;
  }
  if (viewersSvg) {
    var viewersChartBox = $('#pa-viewers-chart');
    if (viewersChartBox) viewersChartBox.addEventListener('mouseleave', function () { if (viewersTooltip) viewersTooltip.hidden = true; });
  }
  // Tile selection (Total / New) — mirrors the Overview tile taps.
  $$('[data-pa-viewers-tile]').forEach(function (tile) {
    function select() {
      $$('[data-pa-viewers-tile]').forEach(function (t) { t.classList.remove('on'); });
      tile.classList.add('on');
      currentViewersMetric = tile.getAttribute('data-pa-viewers-tile');
      renderViewersChart();
    }
    tile.addEventListener('click', select);
    tile.addEventListener('keydown', function (e) { if (e.key === 'Enter' || e.key === ' ') { e.preventDefault(); select(); } });
  });

  /* ---- Viewer insights: Gender / Age / Locations ---- */
  var GCOLORS = ['#0374d8', '#7ebaec', '#c3d9f9'];
  function viewersBarRowsHtml(rows) {
    var html = '';
    rows.forEach(function (r) {
      var pct = Math.max(0, Math.min(100, Number(r.pct)));
      html += '<div class="bar-row"><div class="bar-head"><span>' + escapeHtml(r.label) + '</span> <b>' + trimNum(Number(r.pct)) + '%</b></div>'
        + '<div class="bar-track"><div class="bar-fill" style="width:' + pct + '%"></div></div></div>';
    });
    return html;
  }
  function viewersLocRowHtml(loc, withChev, kind) {
    var pct = Math.max(0, Math.min(100, Number(loc.pct)));
    var chev = withChev ? ' <span class="pa-viewers-chev">›</span>' : '';
    return '<div class="pa-viewers-loc-row" data-pa-viewers-loc="' + escapeHtml(loc.label) + '" data-pa-viewers-loc-kind="' + (kind === 'city' ? 'city' : 'country') + '" role="button" tabindex="0" aria-label="Cities in ' + escapeHtml(loc.label) + '">'
      + '<div class="pa-viewers-loc-head"><span class="pa-viewers-loc-label">' + escapeHtml(loc.label) + '</span>'
      + '<span class="pa-viewers-loc-pct">' + trimNum(Number(loc.pct)) + '%' + chev + '</span></div>'
      + '<div class="pa-viewers-loc-track"><div class="pa-viewers-loc-bar" style="width:' + pct + '%"></div></div></div>';
  }
  function renderViewersInsights() {
    var d = VIEWERS[currentRange];
    if (!d) return;
    // Gender donut + legend rows
    var donut = $('#pa-viewers-donut');
    if (donut && VIEWERS_DONUT[currentRange]) donut.innerHTML = VIEWERS_DONUT[currentRange];
    var grows = $('#pa-viewers-gender-rows');
    if (grows) {
      var html = '';
      d.gender.forEach(function (g, i) {
        var isOther = String(g.label).trim().toLowerCase() === 'other';
        html += '<div class="pa-viewers-gender-row"' + (isOther ? ' data-pa-viewers-sheet="gender-other" data-pa-viewers-sheet-title="Others" role="button" tabindex="0" aria-label="About Others"' : '') + '>'
          + '<span><i class="pa-viewers-gender-dot" style="background:' + GCOLORS[i % 3] + '"></i>' + escapeHtml(g.label) + '</span>'
          + '<span class="pa-viewers-gender-pct">' + trimNum(Number(g.pct)) + '%' + (isOther ? ' <span class="pa-viewers-chev">›</span>' : '') + '</span></div>';
      });
      grows.innerHTML = html;
    }
    // Age bars (or the honest empty state at 365d — never shown).
    var ageBars = $('#pa-viewers-age-bars');
    if (ageBars) {
      ageBars.innerHTML = d.age
        ? viewersBarRowsHtml(d.age)
        : '<p class="pa-empty">Age breakdown isn’t available for this range yet.</p>';
    }
    // Locations top-5 inline rows.
    var locRows = $('#pa-viewers-loc-rows');
    if (locRows) {
      var rows = (d.locations || []).slice(0, 5);
      locRows.innerHTML = rows.map(function (l) { return viewersLocRowHtml(l, true); }).join('');
    }
  }
  $$('[data-pa-viewers-sub]').forEach(function (btn) {
    btn.addEventListener('click', function () {
      $$('[data-pa-viewers-sub]').forEach(function (b) { b.classList.remove('on'); });
      btn.classList.add('on');
      currentViewersSub = btn.getAttribute('data-pa-viewers-sub');
      $$('[data-pa-viewers-subpanel]').forEach(function (p) { p.hidden = p.getAttribute('data-pa-viewers-subpanel') !== currentViewersSub; });
    });
  });

  /* ---- Most active times: Hours / Days bar charts ---- */
  // Hours: 19 bars (12a–6p); the axis runs to 8p with empty space
  // after 6p — a real-TikTok quirk (frames f_0251/f_0302), reproduced
  // as shown. Days: 7 bars (Nov 29–Dec 05). The peak bar is dark
  // blue with a persistent white tooltip; the rest are light blue.
  var HOURS_LIGHT = '#cde4f6', HOURS_DARK = '#0374d8';
  function renderBarChart(svg, tooltip, values, labels, yAxis, peakIdx, tipLabel) {
    if (!svg) return;
    var max = parseAxis(yAxis[0]) || 1;
    var W = 560, H = 292, L = 7.5, R = 500, T = 26, B = 237; // fix206 lined real: plot 211u=130CSS, grid pitch 32.8CSS
    while (svg.firstChild) svg.removeChild(svg.firstChild);
    var n = values.length;
    var slot = labels.length === 19 ? 19.8 : (R - L) / n; // fix206 hours pitch 12.2CSS real
    var barW = labels.length === 19 ? 13 : 40; // fix206 days bar 24.9CSS real
    var Y = function (v) { return T + (1 - Math.max(0, v) / max) * (B - T); };
    // gridlines + Y labels (right)
    yAxis.forEach(function (lab) {
      var yv = parseAxis(lab);
      if (isNaN(yv)) return;
      var y = Y(yv);
      var line = document.createElementNS(NS, 'line');
      line.setAttribute('x1', L); line.setAttribute('x2', R);
      line.setAttribute('y1', y); line.setAttribute('y2', y);
      line.setAttribute('class', 'pa-gridline');
      svg.appendChild(line);
      var tx = document.createElementNS(NS, 'text');
      tx.setAttribute('x', 558); tx.setAttribute('y', y + 7);
      tx.setAttribute('class', 'pa-axis-label');
      tx.setAttribute('text-anchor', 'end');
      tx.textContent = lab;
      svg.appendChild(tx);
    });
    // bars
    var peakX = 0, peakTop = 0, peakV = 0;
    var barRects = []; // fix207: selected blue bar click par move hota hai
    values.forEach(function (v, i) {
      if (!v || v <= 0) return;
      var cx = L + (i + 0.5) * slot;
      var top = Y(v);
      var rect = document.createElementNS(NS, 'rect');
      rect.setAttribute('x', cx - barW / 2);
      rect.setAttribute('y', top);
      rect.setAttribute('width', barW);
      rect.setAttribute('height', Math.max(0, B - top));
      rect.setAttribute('rx', 2);
      rect.setAttribute('fill', i === peakIdx ? HOURS_DARK : HOURS_LIGHT);
      rect.style.cursor = 'pointer';
      barRects.push(rect);
      (function (idx, val, bx, btop, clickedRect) {
        rect.addEventListener('click', function () {
          // fix207: pehle wala blue bar light, clicked bar blue.
          barRects.forEach(function (r) { r.setAttribute('fill', HOURS_LIGHT); });
          clickedRect.setAttribute('fill', HOURS_DARK);
          if (!tooltip) return;
          var lab = labels[idx];
          if (labels.length > 10) lab = lab + 'm';
          else if (!/\s/.test(String(lab))) {
            var month = 'Dec';
            for (var k = idx; k >= 0; k--) {
              var parts = String(labels[k]).split(' ');
              if (parts.length > 1) { month = parts[0]; break; }
            }
            lab = month + ' ' + lab;
          }
          // fix207: purana tooltip reverse - bold label, neeche quantity,
          // bar ke upar centre, divider nahi (9am/1.3K, Dec 03 jaisa pehle).
          tooltip.innerHTML = '<b>' + escapeHtml(lab) + '</b><br>' + escapeHtml(fmtTooltip('post_views', val)) + (svg.id.indexOf('followers') > -1 ? ' followers' : '');
          tooltip.hidden = false;
          tooltip.style.left = Math.max(6, Math.min(88, bx / W * 100)) + '%';
          tooltip.style.top = Math.max(0, (btop / H * 100) - 22) + '%';
        });
      })(i, v, cx, top, rect);
      svg.appendChild(rect);
      if (i === peakIdx) { peakX = cx; peakTop = top; peakV = v; }
    });
    // X labels (Hours: 12a/4a/8a/12p/4p/8p only; Days: all 7)
    var labelIdx = labels.length === 19 ? [0, 4, 8, 12, 16, 20] : [0, 1, 2, 3, 4, 5, 6];
    labelIdx.forEach(function (li) {
      var tx = document.createElementNS(NS, 'text');
      var cx = L + (li + 0.5) * slot;
      tx.setAttribute('x', Math.min(R, Math.max(L, cx)));
      tx.setAttribute('y', 283);
      tx.setAttribute('class', 'pa-axis-label pa-x-label');
      tx.setAttribute('text-anchor', 'middle');
      tx.textContent = li < labels.length ? labels[li] : '8p';
      svg.appendChild(tx);
    });
    // Persistent peak tooltip (white box above the dark bar).
    if (tooltip && peakV > 0) {
      tooltip.innerHTML = '<b>' + escapeHtml(tipLabel) + '</b><br>' + escapeHtml(fmtTooltip('post_views', peakV));
      tooltip.hidden = false;
      tooltip.style.left = Math.max(6, Math.min(88, peakX / W * 100)) + '%';
      tooltip.style.top = Math.max(0, (peakTop / H * 100) - 22) + '%';
    } else if (tooltip) {
      tooltip.hidden = true;
    }
  }
  var viewersNavOffset = 0;
  function renderViewersActive() {
    var d = VIEWERS[currentRange];
    if (!d || !d.most_active) return;
    var ma = d.most_active;
    var sentence = $('#pa-viewers-sentence');
    var navDate = $('#pa-viewers-nav-date');
    // fix108: date arrows step through the range days; sentence
    // weekday follows the selected date (peak hour from hours data).
    var baseDate = d.chart_start ? new Date(d.chart_start + 'T00:00:00') : null;
    if (baseDate && !isNaN(baseDate)) {
      var totalDays = Math.max(1, d.days || ma.days.length || 7);
      var idx = Math.max(0, Math.min(totalDays - 1, totalDays - 1 + viewersNavOffset));
      viewersNavOffset = idx - (totalDays - 1);
      var sel = new Date(baseDate.getTime() + idx * 86400000);
      var mon = ['Jan','Feb','Mar','Apr','May','Jun','Jul','Aug','Sep','Oct','Nov','Dec'][sel.getMonth()];
      if (navDate) navDate.textContent = mon + ' ' + sel.getDate();
      if (sentence && viewersNavOffset !== 0) {
        var pk = 0; ma.hours.forEach(function (v, i) { if (v > ma.hours[pk]) pk = i; });
        var hl = (ma.hours_labels || [])[pk] || '9a';
        var h24 = parseInt(hl, 10) + (/p$/.test(hl) && parseInt(hl, 10) !== 12 ? 12 : 0);
        var fmtH = function (h) { var ap = h >= 12 ? 'pm' : 'am'; var hh = h % 12; if (!hh) hh = 12; return hh + ap; };
        var wd = ['Sunday','Monday','Tuesday','Wednesday','Thursday','Friday','Saturday'][sel.getDay()];
        sentence.textContent = 'In the last ' + totalDays + ' days, your viewers were most active on ' + wd + ', between ' + fmtH(h24) + ' to ' + fmtH(h24 + 1) + '.';
      } else if (sentence) sentence.textContent = ma.sentence;
    } else {
      if (sentence) sentence.textContent = ma.sentence;
      if (navDate) navDate.textContent = ma.hours_date;
    }
    var hoursPeak = 0;
    ma.hours.forEach(function (v, i) { if (v > ma.hours[hoursPeak]) hoursPeak = i; });
    var daysPeak = 0;
    ma.days.forEach(function (v, i) { if (v > ma.days[daysPeak]) daysPeak = i; });
    var hoursLabels = ma.hours_labels || ['12a', '1a', '2a', '3a', '4a', '5a', '6a', '7a', '8a', '9a', '10a', '11a', '12p', '1p', '2p', '3p', '4p', '5p', '6p'];
    var daysLabels = ma.days_labels || ['Nov 29', '30', 'Dec 01', '02', '03', '04', '05'];
    renderBarChart($('#pa-viewers-hours-svg'), $('#pa-viewers-hours-tooltip'), ma.hours, hoursLabels, ma.hours_y_axis, hoursPeak, hoursLabels[hoursPeak] + 'm'); // "9am", not "9a" (recording tooltip)
    // Days tooltip label: "Dec 03" — the day labels are bare numbers
    // after the first ("Nov 29", "30", "Dec 01", "02", "03", ...), so
    // the peak's month comes from the nearest earlier month+day label.
    var daysTip = daysLabels[daysPeak];
    if (!/\s/.test(daysTip)) {
      var month = 'Dec';
      for (var k = daysPeak; k >= 0; k--) {
        var parts = String(daysLabels[k]).split(' ');
        if (parts.length > 1) { month = parts[0]; break; }
      }
      daysTip = month + ' ' + daysTip;
    }
    renderBarChart($('#pa-viewers-days-svg'), $('#pa-viewers-days-tooltip'), ma.days, daysLabels, ma.days_y_axis, daysPeak, daysTip);
  }
  $$('[data-pa-viewers-nav]').forEach(function (btn) {
    btn.addEventListener('click', function () {
      viewersNavOffset += parseInt(btn.getAttribute('data-pa-viewers-nav'), 10) || 0;
      renderViewersActive();
    });
  });
  $$('[data-pa-viewers-ma]').forEach(function (btn) {
    btn.addEventListener('click', function () {
      $$('[data-pa-viewers-ma]').forEach(function (b) { b.classList.remove('on'); });
      btn.classList.add('on');
      currentViewersMa = btn.getAttribute('data-pa-viewers-ma');
      var hw = $('#pa-viewers-hours-wrap'), dw = $('#pa-viewers-days-wrap');
      if (hw) hw.hidden = currentViewersMa !== 'hours';
      if (dw) dw.hidden = currentViewersMa !== 'days';
      var sent = $('#pa-viewers-sentence'), nav = document.querySelector('.pa-viewers-nav');
      if (sent) sent.hidden = currentViewersMa !== 'hours';
      if (nav) nav.hidden = currentViewersMa !== 'hours';
    });
  });

  /* ---- Viewers bottom sheets (a STACK, like the video board) ---- */
  // Each open() builds its own layer (own backdrop + card); the
  // layer below stays open, dimmed, behind it. ✕ / backdrop /
  // Escape / back-arrow all close only the top layer.
  var viewersSheets = $('#pa-viewers-sheets');
  var viewersStack = [];
  function closeViewersSheetTop() {
    var top = viewersStack[viewersStack.length-1];
    if (!top || top.closing) return;
    top.closing = true;
    // fix120 slide: top sheet neeche slide down, phir peeche wali
    // Locations sheet neeche se slide up wapas.
    var card = top.layer.querySelector('.pa-viewers-sheet-card');
    var bd = top.layer.querySelector('.pa-viewers-sheet-backdrop');
    if (card) { card.classList.remove('pa-sheet-in'); card.classList.add('pa-sheet-out'); }
    if (bd) bd.style.opacity = '0';
    setTimeout(function () {
      viewersStack.pop();
      top.layer.remove();
      if (viewersStack.length) {
        var below = viewersStack[viewersStack.length-1].layer;
        below.hidden = false;
        var bc = below.querySelector('.pa-viewers-sheet-card');
        if (bc) { bc.classList.remove('pa-sheet-out'); void bc.offsetWidth; bc.classList.add('pa-sheet-in'); }
        var bb = below.querySelector('.pa-viewers-sheet-backdrop');
        if (bb) bb.style.opacity = '';
      }
      if (!viewersStack.length && viewersSheets) viewersSheets.hidden = true;
    }, 300);
  }
  function viewersSheetBody(kind, arg) {
    var d = VIEWERS[currentRange];
    if (!d) return '';
    if (kind === 'gender-other') {
      return '<p class="pa-viewers-sheet-text">Others refer to viewers whose genders weren’t accessible.</p>';
    }
    if (kind === 'others-countries') {
      return '<p class="pa-viewers-sheet-text">Others refer to viewers whose locations weren’t accessible or didn’t rank within the top 10.</p>';
    }
    if (kind === 'others-cities') {
      return '<p class="pa-viewers-sheet-text">Others refer to viewers whose locations weren’t accessible or didn’t rank within the top 5.</p>';
    }
    if (kind === 'locations') {
      return (d.locations || []).map(function (l) { return viewersLocRowHtml(l, true, 'country'); }).join('');
    }
    if (kind === 'cities') {
      var loc = null;
      (d.locations || []).forEach(function (l) { if (l.label === arg) loc = l; });
      if (!loc) return '<p class="pa-empty">No city data for this country yet.</p>';
      if (!loc.cities || !loc.cities.length) return '<p class="pa-empty">No city data for ' + escapeHtml(loc.label) + ' yet.</p>';
      return loc.cities.map(function (c) {
        var isOther = String(c.label).trim().toLowerCase() === 'other';
        return viewersLocRowHtml(c, isOther, 'city');
      }).join('');
    }
    return '';
  }
  function openViewersSheet(kind, title, arg, withBack) {
    if (!viewersSheets) return;
    var layer = document.createElement('div');
    layer.className = 'pa-viewers-sheet-layer';
    var backdrop = document.createElement('div');
    backdrop.className = 'pa-viewers-sheet-backdrop';
    backdrop.addEventListener('click', closeViewersSheetTop);
    backdrop.addEventListener('wheel', function (e) { e.preventDefault(); }, { passive: false });
    backdrop.addEventListener('touchmove', function (e) { e.preventDefault(); }, { passive: false });
    var card = document.createElement('div');
    card.className = 'pa-viewers-sheet-card pa-sheet-in';
    card.setAttribute('role', 'dialog');
    card.setAttribute('aria-modal', 'true');
    var head = document.createElement('div');
    head.className = 'pa-viewers-sheet-head';
    if (withBack) {
      var back = document.createElement('button');
      back.type = 'button';
      back.className = 'pa-viewers-sheet-back';
      back.setAttribute('aria-label', 'Back');
      back.textContent = '‹';
      back.addEventListener('click', closeViewersSheetTop);
      head.appendChild(back);
    }
    var h2 = document.createElement('h2');
    h2.textContent = title || '';
    head.appendChild(h2);
    var x = document.createElement('button');
    x.type = 'button';
    x.className = 'pa-viewers-sheet-x';
    x.setAttribute('aria-label', 'Close');
    x.textContent = '✕';
    x.addEventListener('click', closeViewersSheetTop);
    head.appendChild(x);
    var body = document.createElement('div');
    body.className = 'pa-viewers-sheet-body';
    body.innerHTML = viewersSheetBody(kind, arg);
    card.append(head, body);
    layer.append(backdrop, card);
    // fix120 slide: purani sheet neeche slide down hokar hat jaye,
    // nayi (cities) sheet neeche se slide up — stacked show na hon.
    viewersStack.forEach(function (e) {
      var pc = e.layer.querySelector('.pa-viewers-sheet-card');
      if (pc) { pc.classList.remove('pa-sheet-in'); pc.classList.add('pa-sheet-out'); }
      setTimeout(function () { e.layer.hidden = true; if (pc) pc.classList.remove('pa-sheet-out'); }, 300);
    });
    viewersSheets.appendChild(layer);
    viewersSheets.hidden = false;
    viewersStack.push({ layer: layer });
  }
  document.addEventListener('keydown', function (ev) {
    if (ev.key === 'Escape' && viewersStack.length) closeViewersSheetTop();
  });
  // Delegated taps: location rows (inline + in sheets) and the
  // Gender Other row open their sheets. The Other rows open the
  // Others sheets; a country row opens its Cities sheet.
  document.addEventListener('click', function (ev) {
    var row = ev.target.closest('[data-pa-viewers-loc]');
    if (row) {
      var label = row.getAttribute('data-pa-viewers-loc');
      if (String(label).trim().toLowerCase() === 'other') {
        // The Other row of a CITIES sheet -> top-5 text; the Other row
        // of the LOCATIONS sheet (or the inline list) -> top-10 text.
        // (The old check — "inside any sheet card" — sent the
        // Locations sheet's Other row to the top-5 text by mistake.)
        var inCities = row.getAttribute('data-pa-viewers-loc-kind') === 'city';
        openViewersSheet(inCities ? 'others-cities' : 'others-countries', 'Others', null, false);
      } else {
        openViewersSheet('cities', label, label, true);
      }
      return;
    }
    var grow = ev.target.closest('[data-pa-viewers-sheet="gender-other"]');
    if (grow) { openViewersSheet('gender-other', 'Others', null, false); return; }
    var seeMore = ev.target.closest('#pa-viewers-see-more');
    if (seeMore) { openViewersSheet('locations', 'Locations', null, false); }
  });
  // Keyboard access for the sheet rows.
  document.addEventListener('keydown', function (ev) {
    if ((ev.key === 'Enter' || ev.key === ' ') && ev.target && ev.target.getAttribute) {
      if (ev.target.hasAttribute('data-pa-viewers-loc') || ev.target.hasAttribute('data-pa-viewers-sheet')) {
        ev.preventDefault();
        ev.target.click();
      }
    }
  });
  // Viewers date pills (view mode) — same page-wide range as Overview.
  $$('.pa-pill[data-pa-viewers-range]').forEach(function (p) {
    p.addEventListener('click', function () {
      var key = p.getAttribute('data-pa-viewers-range');
      scrollPillIntoView(p);
      if (key === 'custom') { openSheet(); return; }
      $$('.pa-pill[data-pa-viewers-range]').forEach(function(q){q.classList.toggle('on',q===p)});
      if (!PA_EDIT && window.__fxAnalyticsSkel) window.__fxAnalyticsSkel(1000, 'viewers'); // fix263 range change 1s crop-fit, fix166 range loading pills clean
      renderRange(key); // fix166 range loading pills clean
    });
  });

  /* fix107 + fix210: Viewers Editor drag graphs (Total/New/Returning)
     — stored axis par draw (view jaisa exact shape), axis inputs live,
     Fine slow drag, gridline snap, Add point selected ke baad. */
  ['total','new','returning'].forEach(function(metric){
    var svg=document.getElementById('pa-vchart-svg-'+metric); if(!svg) return;
    var rowsWrap=document.querySelector('[data-pa-vrows="'+metric+'"]');
    var seriesIn=document.getElementById('vseries-'+metric);
    var section=svg.closest('.pa-graph-section');
    function vals(){return [...rowsWrap.querySelectorAll('.pa-dp-value')].map(i=>parseQty(i.value))}
    function axisVals(){
      var name=metric==='total'?'vaxis_total':(metric==='new'?'vaxis_new':'vaxis_returning');
      var ins=[0,1,2].map(i=>document.querySelector('[name="'+name+'['+i+']"]'));
      if(ins[0]&&ins[0].value!=='')return ins.map(i=>i.value);
      var d=VIEWERS[currentRange]||{};
      return metric==='total'?(d.y_axis_total||[]):(metric==='new'?(d.y_axis_new||[]):(d.y_axis_returning||[]));
    }
    function labs(){return [...rowsWrap.querySelectorAll('.pa-dp-label')].map(i=>i.value)}
    function sync(){if(seriesIn)seriesIn.value=vals().join(', ');
      var hid=document.querySelector('[name="vpoints_json['+metric+']"]');
      if(hid)hid.value=JSON.stringify(labs().map(function(l,i){return{label:l,value:vals()[i]}}));}
    function draw(){
      var v=vals(),axis=axisVals(),max=parseAxis(axis[0])||Math.max(...v,1)*1.15;
      var W=560,H=320,pl=8,pr=50,pt=21,pb=48,B=H-pb;
      var X=i=>pl+i*(W-pl-pr)/Math.max(v.length-1,1), Y=x=>pt+(1-Math.max(0,x)/max)*(B-pt);
      var pts=v.map((x,i)=>X(i)+','+Y(x)).join(' ');
      var xs=(document.querySelector('[name="vx_start"]')||{}).value||(VIEWERS[currentRange]||{}).x_start||'';
      var xe=(document.querySelector('[name="vx_end"]')||{}).value||(VIEWERS[currentRange]||{}).x_end||'';
      var _labs=labs(),_filled=_labs.map(x=>String(x||'').trim()).filter(x=>x!=='');
      if(_labs.some(x=>String(x||'').trim()==='')){xs=_filled[0]||'';xe=_filled[_filled.length-1]||'';} // fix275 first/last labelled
      var stepH=Math.max(1,Math.ceil(v.length/28));
      svg.innerHTML='<defs><linearGradient id="pa-vfill-'+metric+'" x1="0" y1="0" x2="0" y2="1"><stop offset="0" stop-color="#0374d8" stop-opacity="0.30"/><stop offset="1" stop-color="#0374d8" stop-opacity="0"/></linearGradient></defs>'
       +axis.map(function(a){var y=Y(parseAxis(a));return '<line x1="'+pl+'" x2="'+(W-pr)+'" y1="'+y+'" y2="'+y+'" class="pa-gridline"/><text x="558" y="'+(y+8)+'" class="pa-axis-label" text-anchor="end">'+escapeHtml(a)+'</text>'}).join('')
       +'<text x="'+pl+'" y="299" class="pa-axis-label pa-x-label">'+escapeHtml(xs)+'</text><text x="'+(W-pr-5)+'" y="299" class="pa-axis-label pa-x-label" text-anchor="end">'+escapeHtml(xe)+'</text>'
       +'<polygon points="'+pl+','+B+' '+pts+' '+(W-pr)+','+B+'" fill="url(#pa-vfill-'+metric+')"/>'
       +'<line x1="'+pl+'" x2="'+(W-pr)+'" y1="'+B+'" y2="'+B+'" class="pa-baseline"/><polyline points="'+pts+'" fill="none" stroke="#0374d8" stroke-width="1.3" stroke-linejoin="round" stroke-linecap="round"/>'
       +v.map((x,i)=>'<circle class="pa-vdrag" data-i="'+i+'" cx="'+X(i)+'" cy="'+Y(x)+'" r="16" fill="transparent" style="touch-action:none;cursor:grab"/>'+((i%stepH===0||i===v.length-1)?'<circle class="pa-drag-dot" data-i="'+i+'" cx="'+X(i)+'" cy="'+Y(x)+'" r="8"/>':'')).join('');
    }
    function setVal(i,val){
      var inp=rowsWrap.querySelectorAll('.pa-dp-value')[i];
      if(inp){inp.value=Math.round(val); inp.dispatchEvent(new Event('input',{bubbles:true}));}
    }
    svg.addEventListener('pointerdown',function(ev){
      var v=vals(); if(!v.length)return;
      var axis=axisVals(),max=parseAxis(axis[0])||1,W=560,H=320,pl=8,pr=50,pt=21,B=H-48;
      var r=svg.getBoundingClientRect(),px=(ev.clientX-r.left)/r.width*W;
      var best=0,bd=1e9; v.forEach(function(_,i){var x=pl+i*(W-pl-pr)/Math.max(v.length-1,1);if(Math.abs(x-px)<bd){bd=Math.abs(x-px);best=i}});
      if(section)section.dataset.sel=best;
      var startRaw=(1-(Math.max(pt,Math.min(B,(ev.clientY-r.top)/r.height*H))-pt)/(B-pt))*max;
      var startVal=v[best];
      ev.preventDefault(); try{svg.setPointerCapture(ev.pointerId)}catch(e){}
      var move=function(e){
        var yy=(e.clientY-r.top)/r.height*H;
        var raw=(1-(Math.max(pt,Math.min(B,yy))-pt)/(B-pt))*max;
        if(section&&section.dataset.fine==='1')raw=startVal+(raw-startRaw)/10;
        raw=snapAxis(raw,axis.map(parseAxis),section);
        // fix222 left/right reorder value slot
        var vv=vals(),px=(e.clientX-r.left)/r.width*W;
        if(vv.length>1){var target=Math.max(0,Math.min(vv.length-1,Math.round((px-pl)/(W-pl-pr)*(vv.length-1))));
          if(target!==best){var moved=vv.splice(best,1)[0];vv.splice(target,0,moved);best=target;if(section)section.dataset.sel=best;
            rowsWrap.querySelectorAll('.pa-dp-value').forEach(function(inp,i){inp.value=vv[i]});}}
        setVal(best,Math.max(0,Math.min(max,raw)));
      };
      var up=function(){svg.removeEventListener('pointermove',move);svg.removeEventListener('pointerup',up);svg.removeEventListener('pointercancel',up)};
      svg.addEventListener('pointermove',move);svg.addEventListener('pointerup',up);svg.addEventListener('pointercancel',up);
      move(ev);
    });
    function bind(row){
      row.querySelector('.pa-dp-value').addEventListener('input',function(){sync();draw()});
      row.querySelector('.pa-dp-label').addEventListener('input',function(){sync();draw()});
      row.querySelector('.pa-dp-up').addEventListener('click',function(){var p=row.previousElementSibling;if(p)row.parentNode.insertBefore(row,p);sync();draw()});
      row.querySelector('.pa-dp-down').addEventListener('click',function(){var n=row.nextElementSibling;if(n)row.parentNode.insertBefore(n,row);sync();draw()});
      row.querySelector('.pa-dp-del').addEventListener('click',function(){if(row.parentNode.children.length<=2)return;row.remove();sync();draw()});
    }
    [...rowsWrap.querySelectorAll('.pa-dp-row')].forEach(bind);
    var add=document.querySelector('[data-pa-vadd="'+metric+'"]');
    if(add)add.addEventListener('click',function(){
      var rows=[...rowsWrap.querySelectorAll('.pa-dp-row')];
      var sel=section&&section.dataset.sel!==undefined?Math.min(+section.dataset.sel,rows.length-1):rows.length-1;
      var cur=rows[sel],nxt=rows[sel+1];
      var nv=cur?parseQty(cur.querySelector('.pa-dp-value').value):0;
      if(cur&&nxt)nv=Math.round((nv+parseQty(nxt.querySelector('.pa-dp-value').value))/2);
      var row=document.createElement('div');row.className='pa-dp-row';
      row.innerHTML='<input class="pa-dp-label" type="text" value="" aria-label="New point label"><input class="pa-dp-value" type="text" inputmode="decimal" value="'+nv+'" aria-label="New point value"><span class="pa-dp-ctl"><button type="button" class="pa-dp-up">↑</button><button type="button" class="pa-dp-down">↓</button><button type="button" class="pa-dp-del">×</button></span>';
      if(nxt)rowsWrap.insertBefore(row,nxt);else rowsWrap.appendChild(row);
      if(section)section.dataset.sel=sel+1;
      bind(row);sync();draw();row.querySelector('.pa-dp-label').focus();
    });
    ['vaxis_total','vaxis_new','vaxis_returning','vx_start','vx_end'].forEach(function(n){
      document.querySelectorAll('[name^="'+n+'"]').forEach(function(inp){inp.addEventListener('input',draw)});
    });
    var afBtn=document.querySelector('[data-pa-vautofill="'+metric+'"]');
    if(afBtn)afBtn.addEventListener('click',function(){
      var pts=[...rowsWrap.querySelectorAll('.pa-dp-row')].map(function(r){return{label:r.querySelector('.pa-dp-label').value,value:r.querySelector('.pa-dp-value').value}});
      window.__fxAutoFill('viewers_'+metric,pts,{graph:'viewers '+metric},afBtn).then(function(d){
        rowsWrap.innerHTML='';
        d.points.forEach(function(p){var row=document.createElement('div');row.className='pa-dp-row';
          row.innerHTML='<input class="pa-dp-label" type="text"><input class="pa-dp-value" type="text" inputmode="decimal"><span class="pa-dp-ctl"><button type="button" class="pa-dp-up">↑</button><button type="button" class="pa-dp-down">↓</button><button type="button" class="pa-dp-del">×</button></span>';
          row.querySelector('.pa-dp-label').value=p.label;row.querySelector('.pa-dp-value').value=p.value;
          rowsWrap.appendChild(row);bind(row);});
        sync();draw();
      }).catch(function(){afBtn.textContent='Auto Fill Graph (try again)';});
    });
    sync();draw();
  });
  /* fix111 + fix210: Followers Editor drag graphs (Total/Net) —
     stored axis, Fine, snap, Add point selected ke baad. */
  ['total','net'].forEach(function(metric){
    var svg=document.getElementById('pa-fchart-svg-'+metric); if(!svg) return;
    var rowsWrap=document.querySelector('[data-pa-frows="'+metric+'"]');
    var seriesIn=document.getElementById('fseries-'+metric);
    var section=svg.closest('.pa-graph-section');
    function vals(){return [...rowsWrap.querySelectorAll('.pa-dp-value')].map(i=>parseQty(i.value))}
    function axisVals(){
      var name=metric==='total'?'faxis_total':'faxis_net';
      var cnt=metric==='total'?3:4;
      var ins=[]; for(var i=0;i<cnt;i++)ins.push(document.querySelector('[name="'+name+'['+i+']"]'));
      if(ins[0]&&ins[0].value!=='')return ins.map(i=>i.value);
      var d=FOLLOWERS[currentRange]||{};
      return metric==='total'?(d.y_axis_total||[]):(d.y_axis_net||[]);
    }
    function labs(){return [...rowsWrap.querySelectorAll('.pa-dp-label')].map(i=>i.value)}
    function sync(){if(seriesIn)seriesIn.value=vals().join(', ');
      var hid=document.querySelector('[name="fpoints_json['+metric+']"]');
      if(hid)hid.value=JSON.stringify(labs().map(function(l,i){return{label:l,value:vals()[i]}}));}
    function draw(){
      var v=vals(),axis=axisVals();
      var mx=parseAxis(axis[0]),mn=parseAxis(axis[axis.length-1]);
      if(isNaN(mx)||isNaN(mn)||mx<=mn){mx=Math.max(...v,1)*1.15;mn=Math.min(...v,0);}
      var W=560,H=320,pl=8,pr=50,pt=21,B=H-48;
      var X=i=>pl+i*(W-pl-pr)/Math.max(v.length-1,1), Y=x=>pt+(1-(x-mn)/(mx-mn))*(B-pt);
      var pts=v.map((x,i)=>X(i)+','+Y(x)).join(' ');
      var zeroY=Y(Math.max(mn,Math.min(mx,0)));
      var xs=(document.querySelector('[name="fx_start"]')||{}).value||(FOLLOWERS[currentRange]||{}).x_start||'';
      var xe=(document.querySelector('[name="fx_end"]')||{}).value||(FOLLOWERS[currentRange]||{}).x_end||'';
      var _labs=labs(),_filled=_labs.map(x=>String(x||'').trim()).filter(x=>x!=='');
      if(_labs.some(x=>String(x||'').trim()==='')){xs=_filled[0]||'';xe=_filled[_filled.length-1]||'';} // fix275 first/last labelled
      var stepH=Math.max(1,Math.ceil(v.length/28));
      svg.innerHTML='<defs><linearGradient id="pa-ffill-'+metric+'" x1="0" y1="0" x2="0" y2="1"><stop offset="0" stop-color="#0374d8" stop-opacity="0.30"/><stop offset="1" stop-color="#0374d8" stop-opacity="0"/></linearGradient></defs>'
       +axis.map(function(a){var y=Y(parseAxis(a));return '<line x1="'+pl+'" x2="'+(W-pr)+'" y1="'+y+'" y2="'+y+'" class="pa-gridline"/><text x="558" y="'+(y+8)+'" class="pa-axis-label" text-anchor="end">'+escapeHtml(a)+'</text>'}).join('')
       +'<text x="'+pl+'" y="299" class="pa-axis-label pa-x-label">'+escapeHtml(xs)+'</text><text x="'+(W-pr-5)+'" y="299" class="pa-axis-label pa-x-label" text-anchor="end">'+escapeHtml(xe)+'</text>'
       +'<polygon points="'+pl+','+zeroY+' '+pts+' '+(W-pr)+','+zeroY+'" fill="url(#pa-ffill-'+metric+')"/>'
       +'<line x1="'+pl+'" x2="'+(W-pr)+'" y1="'+B+'" y2="'+B+'" class="pa-baseline"/><polyline points="'+pts+'" fill="none" stroke="#0374d8" stroke-width="1.3" stroke-linejoin="round" stroke-linecap="round"/>'
       +v.map((x,i)=>'<circle class="pa-fdrag" data-i="'+i+'" cx="'+X(i)+'" cy="'+Y(x)+'" r="16" fill="transparent" style="touch-action:none;cursor:grab"/>'+((i%stepH===0||i===v.length-1)?'<circle class="pa-drag-dot" data-i="'+i+'" cx="'+X(i)+'" cy="'+Y(x)+'" r="8"/>':'')).join('');
    }
    svg.addEventListener('pointerdown',function(ev){
      var v=vals(); if(!v.length)return;
      var axis=axisVals(),mx=parseAxis(axis[0]),mn=parseAxis(axis[axis.length-1]);
      if(isNaN(mx)||isNaN(mn)||mx<=mn){mx=Math.max(...v,1)*1.15;mn=Math.min(...v,0);}
      var W=560,H=320,pl=8,pr=50,pt=21,B=H-48;
      var r=svg.getBoundingClientRect(),px=(ev.clientX-r.left)/r.width*W;
      var best=0,bd=1e9; v.forEach(function(_,i){var x=pl+i*(W-pl-pr)/Math.max(v.length-1,1);if(Math.abs(x-px)<bd){bd=Math.abs(x-px);best=i}});
      if(section)section.dataset.sel=best;
      var rawAt=function(e){var yy=(e.clientY-r.top)/r.height*H;return mn+(1-(Math.max(pt,Math.min(B,yy))-pt)/(B-pt))*(mx-mn)};
      var startRaw=rawAt(ev),startVal=v[best];
      ev.preventDefault(); try{svg.setPointerCapture(ev.pointerId)}catch(e){}
      var move=function(e){
        var raw=rawAt(e);
        if(section&&section.dataset.fine==='1')raw=startVal+(raw-startRaw)/10;
        raw=snapAxis(raw,axis.map(parseAxis),section);
        // fix222 left/right reorder value slot
        var vv=vals(),px=(e.clientX-r.left)/r.width*W;
        if(vv.length>1){var target=Math.max(0,Math.min(vv.length-1,Math.round((px-pl)/(W-pl-pr)*(vv.length-1))));
          if(target!==best){var moved=vv.splice(best,1)[0];vv.splice(target,0,moved);best=target;if(section)section.dataset.sel=best;
            rowsWrap.querySelectorAll('.pa-dp-value').forEach(function(inp,i){inp.value=vv[i]});}}
        var val=Math.max(mn,Math.min(mx,raw)); if(metric==='total')val=Math.max(0,val);
        var inp=rowsWrap.querySelectorAll('.pa-dp-value')[best];
        if(inp){inp.value=Math.round(val);inp.dispatchEvent(new Event('input',{bubbles:true}));}
      };
      var up=function(){svg.removeEventListener('pointermove',move);svg.removeEventListener('pointerup',up);svg.removeEventListener('pointercancel',up)};
      svg.addEventListener('pointermove',move);svg.addEventListener('pointerup',up);svg.addEventListener('pointercancel',up);
      move(ev);
    });
    function bind(row){
      row.querySelector('.pa-dp-value').addEventListener('input',function(){sync();draw()});
      row.querySelector('.pa-dp-label').addEventListener('input',function(){sync();draw()});
      row.querySelector('.pa-dp-up').addEventListener('click',function(){var p=row.previousElementSibling;if(p)row.parentNode.insertBefore(row,p);sync();draw()});
      row.querySelector('.pa-dp-down').addEventListener('click',function(){var n=row.nextElementSibling;if(n)row.parentNode.insertBefore(n,row);sync();draw()});
      row.querySelector('.pa-dp-del').addEventListener('click',function(){if(row.parentNode.children.length<=2)return;row.remove();sync();draw()});
    }
    [...rowsWrap.querySelectorAll('.pa-dp-row')].forEach(bind);
    var add=document.querySelector('[data-pa-fadd="'+metric+'"]');
    if(add)add.addEventListener('click',function(){
      var rows=[...rowsWrap.querySelectorAll('.pa-dp-row')];
      var sel=section&&section.dataset.sel!==undefined?Math.min(+section.dataset.sel,rows.length-1):rows.length-1;
      var cur=rows[sel],nxt=rows[sel+1];
      var nv=cur?parseQty(cur.querySelector('.pa-dp-value').value):0;
      if(cur&&nxt)nv=Math.round((nv+parseQty(nxt.querySelector('.pa-dp-value').value))/2);
      var row=document.createElement('div');row.className='pa-dp-row';
      row.innerHTML='<input class="pa-dp-label" type="text" value="" aria-label="New point label"><input class="pa-dp-value" type="text" inputmode="decimal" value="'+nv+'" aria-label="New point value"><span class="pa-dp-ctl"><button type="button" class="pa-dp-up">↑</button><button type="button" class="pa-dp-down">↓</button><button type="button" class="pa-dp-del">×</button></span>';
      if(nxt)rowsWrap.insertBefore(row,nxt);else rowsWrap.appendChild(row);
      if(section)section.dataset.sel=sel+1;
      bind(row);sync();draw();row.querySelector('.pa-dp-label').focus();
    });
    ['faxis_total','faxis_net','fx_start','fx_end'].forEach(function(n){
      document.querySelectorAll('[name^="'+n+'"]').forEach(function(inp){inp.addEventListener('input',draw)});
    });
    var afBtn=document.querySelector('[data-pa-fautofill="'+metric+'"]');
    if(afBtn)afBtn.addEventListener('click',function(){
      var pts=[...rowsWrap.querySelectorAll('.pa-dp-row')].map(function(r){return{label:r.querySelector('.pa-dp-label').value,value:r.querySelector('.pa-dp-value').value}});
      window.__fxAutoFill('followers_'+metric,pts,{graph:'followers '+metric},afBtn).then(function(d){
        rowsWrap.innerHTML='';
        d.points.forEach(function(p){var row=document.createElement('div');row.className='pa-dp-row';
          row.innerHTML='<input class="pa-dp-label" type="text"><input class="pa-dp-value" type="text" inputmode="decimal"><span class="pa-dp-ctl"><button type="button" class="pa-dp-up">↑</button><button type="button" class="pa-dp-down">↓</button><button type="button" class="pa-dp-del">×</button></span>';
          row.querySelector('.pa-dp-label').value=p.label;row.querySelector('.pa-dp-value').value=p.value;
          rowsWrap.appendChild(row);bind(row);});
        sync();draw();
      }).catch(function(){afBtn.textContent='Auto Fill Graph (try again)';});
    });
    sync();draw();
  });

  /* fix210: precision toolbar har graph section mein — selected
     point readout, exact value, step +/-, Fine slow drag, gridline
     Snap, points sum (tile total se match check karne ke liye). */
  if (PA_EDIT) {
    $$('.pa-graph-section').forEach(function (section) {
      var chart = section.querySelector('.pa-chart-edit');
      if (!chart) return;
      var bar = document.createElement('div');
      bar.className = 'pa-precision';
      bar.innerHTML = '<span class="pa-precision-read" aria-live="polite"></span>'
        + '<input class="pa-precision-val" type="text" inputmode="decimal" aria-label="Selected point exact value">'
        + '<select class="pa-precision-step" aria-label="Step size"><option value="1">±1</option><option value="10">±10</option><option value="100">±100</option><option value="1000">±1K</option></select>'
        + '<button type="button" class="pa-precision-btn" data-pa-nudge="-1" aria-label="Decrease point">−</button>'
        + '<button type="button" class="pa-precision-btn" data-pa-nudge="1" aria-label="Increase point">+</button>'
        + '<button type="button" class="pa-precision-btn" data-pa-fine aria-pressed="false">Fine</button>'
        + '<button type="button" class="pa-precision-btn" data-pa-snap aria-pressed="false">Snap</button>'
        + '<span class="pa-precision-sum"></span>';
      chart.after(bar);
      var read = bar.querySelector('.pa-precision-read');
      var valIn = bar.querySelector('.pa-precision-val');
      var stepSel = bar.querySelector('.pa-precision-step');
      var sumEl = bar.querySelector('.pa-precision-sum');
      function rows() { return $$('.pa-dp-row', section); }
      function selIdx() {
        var n = rows().length;
        var i = section.dataset.sel !== undefined ? +section.dataset.sel : 0;
        return Math.max(0, Math.min(n - 1, i || 0));
      }
      function refresh() {
        var rs = rows(); if (!rs.length) return;
        var i = selIdx(); section.dataset.sel = i;
        rs.forEach(function (r, j) { r.classList.toggle('pa-dp-sel', j === i); });
        var label = rs[i].querySelector('.pa-dp-label').value || ('Point ' + (i + 1));
        var v = parseQty(rs[i].querySelector('.pa-dp-value').value);
        read.textContent = label + ' • ' + fmtCount(v);
        if (document.activeElement !== valIn) valIn.value = v;
        var sum = 0; rs.forEach(function (r) { sum += parseQty(r.querySelector('.pa-dp-value').value); });
        sumEl.textContent = 'Sum ' + fmtCount(sum) + ' • ' + rs.length + ' points';
        // selected dot highlight (editor svg circles data-i)
        $$('circle[data-i]', section).forEach(function (c) {
          c.classList.toggle('pa-dot-sel', +c.getAttribute('data-i') === i);
        });
      }
      function setSelected(v) {
        var rs = rows(); var i = selIdx(); if (!rs[i]) return;
        var inp = rs[i].querySelector('.pa-dp-value');
        inp.value = Math.round(v * 100) / 100;
        inp.dispatchEvent(new Event('input', { bubbles: true }));
        refresh();
      }
      section.addEventListener('click', function (ev) {
        var row = ev.target.closest('.pa-dp-row');
        if (row) { section.dataset.sel = rows().indexOf(row); refresh(); }
      });
      section.addEventListener('input', function () { refresh(); });
      var svgEl = section.querySelector('svg');
      if (svgEl) svgEl.addEventListener('pointerdown', function () { setTimeout(refresh, 0); });
      valIn.addEventListener('change', function () { setSelected(parseQty(valIn.value)); });
      bar.querySelectorAll('[data-pa-nudge]').forEach(function (btn) {
        btn.addEventListener('click', function () {
          var rs = rows(); var i = selIdx();
          var cur = parseQty(rs[i].querySelector('.pa-dp-value').value);
          setSelected(cur + (+btn.getAttribute('data-pa-nudge')) * (+stepSel.value));
        });
      });
      var fineBtn = bar.querySelector('[data-pa-fine]');
      fineBtn.addEventListener('click', function () {
        var on = section.dataset.fine !== '1';
        section.dataset.fine = on ? '1' : '0';
        fineBtn.classList.toggle('on', on);
        fineBtn.setAttribute('aria-pressed', on ? 'true' : 'false');
      });
      var snapBtn = bar.querySelector('[data-pa-snap]');
      snapBtn.addEventListener('click', function () {
        var on = section.dataset.snap !== '1';
        section.dataset.snap = on ? '1' : '0';
        snapBtn.classList.toggle('on', on);
        snapBtn.setAttribute('aria-pressed', on ? 'true' : 'false');
      });
      refresh();
    });
  }
  /* fix212: reference screenshot overlay + auto-trace — real TikTok
     screenshot graph ke upar halka (transparent) lagao, sliders se
     align karo (real wali blue line hamari gridlines par), phir
     Auto-trace dabao: system screenshot ki blue line ko har point
     par parh kar exact quantity khud set kar deta hai. Drag/Add
     point se phir bhi mamuli correction ho sakti hai. Screenshot
     sirf phone par rehta hai, upload/save nahi hota. */
  if (PA_EDIT) {
    $$('.pa-graph-section').forEach(function (section) {
      var chart = section.querySelector('.pa-chart-edit');
      if (!chart) return;
      chart.classList.add('pa-ref-host');
      var key = section.getAttribute('data-pa-graph') || section.getAttribute('data-pa-vgraph') || section.getAttribute('data-pa-fgraph') || 'graph';
      var kind = section.hasAttribute('data-pa-vgraph') ? 'v' : (section.hasAttribute('data-pa-fgraph') ? 'f' : 'o');
      var bar = document.createElement('div');
      bar.className = 'pa-ref';
      bar.innerHTML = '<label class="pa-ref-btn pa-ref-pick">Reference screenshot<input type="file" accept="image/*" data-pa-ref-file hidden></label>'
        + '<button type="button" class="pa-ref-btn" data-pa-ref-fit disabled>Auto fit</button>'
        + '<button type="button" class="pa-ref-btn pa-ref-trace" data-pa-ref-trace disabled>Auto-trace exact</button>'
        + '<button type="button" class="pa-ref-btn" data-pa-ref-undo disabled>Undo</button>'
        + '<button type="button" class="pa-ref-btn" data-pa-ref-clear disabled>Clear</button>'
        + '<span class="pa-ref-sliders">'
        + '<label>Halka<input type="range" min="10" max="90" value="45" data-pa-ref-opacity></label>'
        + '<label>Size<input type="range" min="40" max="320" value="100" data-pa-ref-scale></label>'
        + '<label>Left/Right<input type="range" min="-260" max="260" value="0" data-pa-ref-x></label>'
        + '<label>Up/Down<input type="range" min="-320" max="320" value="0" data-pa-ref-y></label>'
        + '</span>'
        + '<p class="pa-ref-status">Real screenshot lagao, sliders se blue line ko hamari lines par align karo, phir Auto-trace dabao — har point ki exact quantity khud set ho jayegi. Phir Save karo.</p>';
      var prec = section.querySelector('.pa-precision');
      if (prec) prec.after(bar); else chart.after(bar);
      var fileIn = bar.querySelector('[data-pa-ref-file]');
      var fitBtn = bar.querySelector('[data-pa-ref-fit]');
      var traceBtn = bar.querySelector('[data-pa-ref-trace]');
      var undoBtn = bar.querySelector('[data-pa-ref-undo]');
      var clearBtn = bar.querySelector('[data-pa-ref-clear]');
      var status = bar.querySelector('.pa-ref-status');
      var sOp = bar.querySelector('[data-pa-ref-opacity]');
      var sSc = bar.querySelector('[data-pa-ref-scale]');
      var sX = bar.querySelector('[data-pa-ref-x]');
      var sY = bar.querySelector('[data-pa-ref-y]');
      var img = null, imgUrl = null, prevVals = null;
      var storeKey = 'pa-ref-align-' + kind + '-' + key;
      try {
        var saved = JSON.parse(localStorage.getItem(storeKey) || 'null');
        if (saved) { sOp.value = saved.o; sSc.value = saved.s; sX.value = saved.x; sY.value = saved.y; }
      } catch (e) {}
      function applyAlign() {
        if (!img) return;
        img.style.opacity = (+sOp.value) / 100;
        img.style.transform = 'translate(' + (+sX.value) + 'px,' + (+sY.value) + 'px) scale(' + ((+sSc.value) / 100) + ')';
        try { localStorage.setItem(storeKey, JSON.stringify({ o: sOp.value, s: sSc.value, x: sX.value, y: sY.value })); } catch (e) {}
      }
      [sOp, sSc, sX, sY].forEach(function (s) { s.addEventListener('input', applyAlign); });
      fileIn.addEventListener('change', function () {
        var f = fileIn.files && fileIn.files[0];
        if (!f) return;
        if (imgUrl) URL.revokeObjectURL(imgUrl);
        imgUrl = URL.createObjectURL(f);
        if (!img) {
          img = document.createElement('img');
          img.className = 'pa-ref-img';
          img.alt = '';
          chart.appendChild(img);
        }
        img.onload = function () {
          fitBtn.disabled = false; traceBtn.disabled = false; clearBtn.disabled = false;
          status.textContent = 'Screenshot lag gaya. Auto fit dabao, phir sliders se blue line align karke Auto-trace dabao.';
          autoFit();
        };
        img.src = imgUrl;
      });
      clearBtn.addEventListener('click', function () {
        if (img) { img.remove(); img = null; }
        if (imgUrl) { URL.revokeObjectURL(imgUrl); imgUrl = null; }
        fileIn.value = '';
        fitBtn.disabled = true; traceBtn.disabled = true; clearBtn.disabled = true;
        status.textContent = 'Reference hata diya. Graph values waisi hi hain.';
      });
      // Blue line pixel? Real line #0374d8 jaisi saturated blue.
      function isLine(r, g, b) { return b > 140 && r < 95 && g > 60 && g < 180 && b > r + 70; }
      function canvasData() {
        if (!img || !img.naturalWidth) return null;
        var nw = img.naturalWidth, nh = img.naturalHeight;
        var scale = Math.min(1, 1200 / nw);
        var cv = document.createElement('canvas');
        cv.width = Math.round(nw * scale); cv.height = Math.round(nh * scale);
        var cx2 = cv.getContext('2d');
        cx2.drawImage(img, 0, 0, cv.width, cv.height);
        return { data: cx2.getImageData(0, 0, cv.width, cv.height).data, w: cv.width, h: cv.height, nw: nw, nh: nh };
      }
      function lineBBox(cd) {
        // Full screenshot mein neeche donut bhi blue hota hai —
        // pehle upar wale 65% hisse mein graph line dhoondo.
        function scan(yMax) {
          var minX = 1e9, maxX = -1, minY = 1e9, maxY = -1;
          for (var y = 0; y < yMax; y++) {
            for (var x = 0; x < cd.w; x++) {
              var i = (y * cd.w + x) * 4;
              if (isLine(cd.data[i], cd.data[i + 1], cd.data[i + 2])) {
                if (x < minX) minX = x; if (x > maxX) maxX = x;
                if (y < minY) minY = y; if (y > maxY) maxY = y;
              }
            }
          }
          return { minX: minX, maxX: maxX, minY: minY, maxY: maxY };
        }
        var bb = scan(Math.floor(cd.h * 0.65));
        if (bb.maxX - bb.minX < cd.w * 0.4) bb = scan(cd.h);
        var minX = bb.minX, maxX = bb.maxX, minY = bb.minY, maxY = bb.maxY;
        if (maxX < 0) return null;
        var fx = cd.nw / cd.w, fy = cd.nh / cd.h;
        return { l: minX * fx, r: maxX * fx, t: minY * fy, b: maxY * fy };
      }
      function plotGeom() {
        var r = chart.getBoundingClientRect();
        return { W: r.width, H: r.height, pl: 8 / 560 * r.width, pr: 510 / 560 * r.width, pt: 21 / 320 * r.height, B: 272 / 320 * r.height };
      }
      function autoFit() {
        var cd = canvasData(); if (!cd) return;
        var bb = lineBBox(cd);
        if (!bb) { status.textContent = 'Screenshot mein blue graph line nahi mili — graph wala hissa clear screenshot lagao.'; return; }
        var g = plotGeom();
        // Line ke left/right ko plot left/right par, neeche wali
        // satah (baseline) ko plot baseline par rakho.
        var dispW = (g.pr - g.pl) / Math.max(1, (bb.r - bb.l)) * cd.nw;
        var sc = dispW / g.W;
        var dispH = dispW * cd.nh / cd.nw;
        sSc.value = Math.max(40, Math.min(320, Math.round(sc * 100)));
        var realSc = (+sSc.value) / 100;
        var realW = g.W * realSc, realH = realW * cd.nh / cd.nw;
        sX.value = Math.max(-260, Math.min(260, Math.round(g.pl - bb.l / cd.nw * realW)));
        sY.value = Math.max(-320, Math.min(320, Math.round(g.B - bb.b / cd.nh * realH)));
        applyAlign();
        status.textContent = 'Auto fit ho gaya. Blue line hamari line se upar/neeche ho to Up/Down aur Size slider se mamuli align karke Auto-trace dabao.';
      }
      fitBtn.addEventListener('click', autoFit);
      function axisTopBot() {
        var names = kind === 'v' ? ['vaxis_' + key] : (kind === 'f' ? ['faxis_' + key] : []);
        var vals = $$('.pa-dp-row .pa-dp-value', section).map(function (i) { return parseQty(i.value); });
        var top = null, bot = 0;
        if (kind === 'o') {
          var ins = [0, 1, 2].map(function (i) { return document.querySelector('[name="chart_labels[' + key + '][y_axis][' + i + ']"]'); });
          if (ins[0] && ins[0].value !== '') top = parseAxis(ins[0].value);
        } else {
          var a0 = document.querySelector('[name="' + names[0] + '[0]"]');
          if (a0 && a0.value !== '') top = parseAxis(a0.value);
          if (kind === 'f' && key === 'net') {
            var a3 = document.querySelector('[name="faxis_net[3]"]');
            if (a3 && a3.value !== '') bot = parseAxis(a3.value);
          }
        }
        if (!top || isNaN(top)) top = Math.max.apply(null, vals.concat([1])) * 1.15;
        return { top: top, bot: bot };
      }
      traceBtn.addEventListener('click', function () {
        var cd = canvasData(); if (!cd) return;
        var rows = $$('.pa-dp-row', section);
        var n = rows.length; if (!n) return;
        var g = plotGeom();
        var sc = (+sSc.value) / 100, ox = +sX.value, oy = +sY.value;
        var dispW = g.W * sc, dispH = dispW * cd.nh / cd.nw;
        var ab = axisTopBot();
        var fx = cd.w / cd.nw, fy = cd.h / cd.nh;
        var out = [], found = 0;
        for (var pi = 0; pi < n; pi++) {
          var cxPx = g.pl + (n <= 1 ? 0 : (g.pr - g.pl) * pi / (n - 1));
          var ix = (cxPx - ox) / dispW * cd.nw * fx;
          var ys = [];
          for (var dx = -2; dx <= 2; dx++) {
            var col = Math.round(ix) + dx;
            if (col < 0 || col >= cd.w) continue;
            for (var y = 0; y < cd.h; y++) {
              var cyPx = oy + (y / fy) / cd.nh * dispH;
              if (cyPx < g.pt - 6 || cyPx > g.B + 6) continue;
              var i = (y * cd.w + col) * 4;
              if (isLine(cd.data[i], cd.data[i + 1], cd.data[i + 2])) ys.push(cyPx);
            }
          }
          if (!ys.length) { out.push(null); continue; }
          ys.sort(function (a, b) { return a - b; });
          var med = ys[Math.floor(ys.length / 2)];
          var t = (g.B - med) / Math.max(1, (g.B - g.pt));
          out.push(Math.max(ab.bot, Math.min(ab.top, ab.bot + t * (ab.top - ab.bot))));
          found++;
        }
        if (!found) { status.textContent = 'Blue line align nahi hui — sliders se line ko graph area ke andar lao, phir Auto-trace dabao.'; return; }
        // Khali points padosi values se bharo (line wahan patli thi).
        for (var a = 0; a < n; a++) {
          if (out[a] !== null) continue;
          var l = a - 1; while (l >= 0 && out[l] === null) l--;
          var r2 = a + 1; while (r2 < n && out[r2] === null) r2++;
          if (l >= 0 && r2 < n) out[a] = out[l] + (out[r2] - out[l]) * (a - l) / (r2 - l);
          else if (l >= 0) out[a] = out[l];
          else if (r2 < n) out[a] = out[r2];
          else out[a] = 0;
        }
        prevVals = rows.map(function (r) { return r.querySelector('.pa-dp-value').value; });
        undoBtn.disabled = false;
        rows.forEach(function (r, i) {
          var inp = r.querySelector('.pa-dp-value');
          inp.value = Math.round(out[i]);
          inp.dispatchEvent(new Event('input', { bubbles: true }));
        });
        status.textContent = 'Auto-trace ho gaya — ' + n + ' points exact set. Shape check karke Save karo. Pasand na aaye to Undo dabao.';
      });
      undoBtn.addEventListener('click', function () {
        if (!prevVals) return;
        $$('.pa-dp-row', section).forEach(function (r, i) {
          if (prevVals[i] === undefined) return;
          var inp = r.querySelector('.pa-dp-value');
          inp.value = prevVals[i];
          inp.dispatchEvent(new Event('input', { bubbles: true }));
        });
        prevVals = null; undoBtn.disabled = true;
        status.textContent = 'Trace wapas le liya — purani values aa gayin.';
      });
    });
  }
  // Age running total (Editor Mode): buckets must total 100%.
  var ageTotal = $('#pa-viewers-age-total');
  if (ageTotal) {
    var ageInputs = $$('.pa-viewers-age-pct');
    var syncAgeTotal = function () {
      var sum = 0;
      ageInputs.forEach(function (inp) { sum += parseFloat(inp.value) || 0; });
      ageTotal.textContent = 'Total: ' + trimNum(Math.round(sum * 10) / 10) + '%' + (Math.abs(sum - 100) > 0.01 ? ' — must total 100%' : '');
    };
    ageInputs.forEach(function (inp) { inp.addEventListener('input', syncAgeTotal); });
    syncAgeTotal();
  }
  // Initial render (server already rendered the current range; the
  // JS charts need one pass, and the Locations rows are re-built so
  // range switches and the initial paint match exactly).
  renderViewersChart();
  renderViewersInsights();
  renderViewersActive();

  /* ---- Followers tab (Step 5, spec §6, frames f_0336–f_0432) ----
    Total (5,229, "All time" sub, NO delta) + Net (−4/−8/+77/+5.2K)
    tiles; per-day chart — Total = cumulative curve (3 Y labels,
    fill to the baseline), Net = jagged daily-net curve (4 Y labels,
    fill down to the ZERO line, which sits 3/4 down). Net values may
    be negative; the Net delta glyph is a grey circle with a white
    ↓/↑ inside (f_0392 crop), NOT the ▲/▼ triangles — and a zero
    delta ("0 (0%)") shows no arrow. Hours: 24 bars (12a–11p), NOT
    the Viewers' 19. Days: 7 bars (Nov 29–Dec 05), Dec 05 = 0 (no
    bar). All handlers are scoped to the Followers panel (the Step 4
    bug-1 lesson: a Followers click must never empty another tab). */
  var followersSvg = $('#pa-followers-chart-svg');
  var followersTooltip = $('#pa-followers-tooltip');
  function followersTileHtml(t) {
    var html = '';
    if (t.dir) html += '<span class="pa-tri">' + PA_DELTA_ARROW + '</span> ';
    html += '<span class="pa-delta-abs">' + escapeHtml(t.delta_abs) + '</span>';
    if (t.delta_pct !== null && t.delta_pct !== undefined) html += ' <span class="pa-delta-pct">(' + escapeHtml(t.delta_pct) + ')</span>';
    return html;
  }
  function renderFollowersRange(key) {
    var d = FOLLOWERS[key];
    if (!d) return;
    currentRange = key;
    // Pills (both sets stay in sync — the range is page-wide).
    $$('.pa-pill[data-pa-followers-range]').forEach(function (p) { p.classList.toggle('on', p.getAttribute('data-pa-followers-range') === key); });
    $$('.pa-pill[data-pa-range]').forEach(function (p) { p.classList.toggle('on', p.getAttribute('data-pa-range') === key); });
    $$('[data-pa-followers-tile]').forEach(function (t, i) { t.classList.toggle('on', i === 0); }); currentFollowersMetric = 'total';
    var dl = $('[data-pa-followers-date-label]');
    if (dl) dl.textContent = d.date_label;
    // Tiles: Total shows the static "All time" sub-label (no delta);
    // Net shows the circled-arrow delta, grey in both directions.
    $$('[data-pa-followers-tile]').forEach(function (tile, i) {
      var t = d.tiles[i];
      if (!t) return;
      var val = $('[data-pa-followers-tile-val]', tile);
      if (val) val.textContent = t.display;
      var sub = $('.pa-tile-sub', tile);
      if (sub) sub.textContent = t.sub || '';
      var delta = $('[data-pa-followers-tile-delta]', tile);
      if (t.delta_abs === null || t.delta_abs === undefined) {
        // fix79: keep a blank delta line (same as Overview).
        if (delta) {
          delta.className = 'pa-delta pa-delta-blank';
          delta.setAttribute('aria-hidden', 'true');
          delta.innerHTML = '&nbsp;';
        } else {
          var blank = document.createElement('span');
          blank.className = 'pa-delta pa-delta-blank';
          blank.setAttribute('data-pa-followers-tile-delta', '');
          blank.setAttribute('aria-hidden', 'true');
          blank.innerHTML = '&nbsp;';
          tile.appendChild(blank);
        }
      } else if (delta) {
        delta.className = 'pa-delta ' + (t.dir === 'down' ? 'down' : 'up');
        delta.removeAttribute('aria-hidden');
        delta.innerHTML = followersTileHtml(t);
      } else {
        var span = document.createElement('span');
        span.className = 'pa-delta ' + (t.dir === 'down' ? 'down' : 'up');
        span.setAttribute('data-pa-followers-tile-delta', '');
        span.innerHTML = followersTileHtml(t);
        tile.appendChild(span);
      }
    });
    updateTempRow();
    renderFollowersChart();
    renderFollowersInsights();
    renderFollowersActive();
  }
  function renderFollowersChart() {
    if (!followersSvg) return;
    var d = FOLLOWERS[currentRange];
    if (!d) return;
    var isNet = currentFollowersMetric === 'net';
    var series = d.series[isNet ? 'net' : 'total'] || [];
    var axis = isNet ? (d.y_axis_net || []) : (d.y_axis_total || []);
    var n = series.length;
    var W = 560, H = 300, L = 8, R = 510, T = 26, B = 270; // fix115: plot right real 337 CSS (was 327)
    var X = function (i) { return n <= 1 ? L : L + (R - L) * i / (n - 1); };
    var Y, fillBase;
    if (isNet) {
      var top = parseAxis(axis[0]) || 1;
      var bot = parseAxis(axis[3]) || 0;
      // 0 line sits 3/4 down: top is 3x the bottom magnitude.
      Y = function (v) { return T + (1 - (Number(v) - bot) / (top - bot)) * (B - T); };
      fillBase = Y(0);
    } else {
      var max = parseAxis(axis[0]) || 1;
      Y = function (v) { return T + (1 - Math.max(0, v) / max) * (B - T); };
      fillBase = B;
    }
    while (followersSvg.firstChild) followersSvg.removeChild(followersSvg.firstChild);
    var defs = document.createElementNS(NS, 'defs');
    var grad = document.createElementNS(NS, 'linearGradient');
    grad.setAttribute('id', 'pa-followers-fill-grad');
    grad.setAttribute('gradientUnits', 'userSpaceOnUse');
    grad.setAttribute('x1', '0'); grad.setAttribute('y1', T);
    grad.setAttribute('x2', '0'); grad.setAttribute('y2', B);
    var s1 = document.createElementNS(NS, 'stop');
    s1.setAttribute('offset', '0%'); s1.setAttribute('stop-color', '#0374d8'); s1.setAttribute('stop-opacity', '0.30');
    var s2 = document.createElementNS(NS, 'stop');
    s2.setAttribute('offset', '100%'); s2.setAttribute('stop-color', '#0374d8'); s2.setAttribute('stop-opacity', '0');
    grad.appendChild(s1); grad.appendChild(s2); defs.appendChild(grad); followersSvg.appendChild(defs);
    // gridlines + Y labels (right): 3 for Total, 4 for Net.
    axis.forEach(function (lab, gi) {
      if (!isNet && gi > 2) return;
      var yv = parseAxis(lab);
      if (isNaN(yv)) return;
      var y = Y(yv);
      var line = document.createElementNS(NS, 'line');
      line.setAttribute('x1', L); line.setAttribute('x2', R);
      line.setAttribute('y1', y); line.setAttribute('y2', y);
      line.setAttribute('class', 'pa-gridline');
      followersSvg.appendChild(line);
      var tx = document.createElementNS(NS, 'text');
      tx.setAttribute('x', 558); tx.setAttribute('y', y + 8);
      tx.setAttribute('class', 'pa-axis-label');
      tx.setAttribute('text-anchor', 'end');
      tx.textContent = lab;
      followersSvg.appendChild(tx);
    });
    // X labels
    [['start', L, 'start'], ['end', R - 5, 'end']].forEach(function (pair) {
      var tx = document.createElementNS(NS, 'text');
      tx.setAttribute('x', pair[1]);
      tx.setAttribute('y', 298);
      tx.setAttribute('class', 'pa-axis-label pa-x-label');
      tx.setAttribute('text-anchor', pair[2]);
      var _sl=(d.series_labels&&d.series_labels.total)||null;
      var _fl=_sl?_sl.map(function(x){return String(x||'').trim()}).filter(function(x){return x!==''}):[];
      tx.textContent = (_fl.length)
        ? (pair[0] === 'start' ? (_fl[0]||'') : (_fl[_fl.length-1]||''))
        : (pair[0] === 'start' ? d.x_start : d.x_end); // fix275 skip empty labels
      followersSvg.appendChild(tx);
    });
    var pts = series.map(function (v, i) { return [X(i), Y(v)]; });
    if (pts.length) {
      var base = document.createElementNS(NS, 'line');
      base.setAttribute('x1', L); base.setAttribute('x2', R);
      base.setAttribute('y1', B); base.setAttribute('y2', B);
      base.setAttribute('class', 'pa-baseline');
      followersSvg.appendChild(base);
      var areaD = 'M' + pts[0][0] + ',' + fillBase + ' L' + pts.map(function (p) { return p[0] + ',' + p[1]; }).join(' L') + ' L' + pts[pts.length - 1][0] + ',' + fillBase + ' Z';
      var area = document.createElementNS(NS, 'path');
      area.setAttribute('d', areaD);
      area.setAttribute('fill', 'url(#pa-followers-fill-grad)');
      followersSvg.appendChild(area);
      var line = document.createElementNS(NS, 'polyline');
      line.setAttribute('points', pts.map(function (p) { return p[0] + ',' + p[1]; }).join(' '));
      line.setAttribute('class', 'pa-line');
      followersSvg.appendChild(line);
      if (currentRange === '7d') { // fix114d: dots SIRF 7 days, 28/60/365 no dots (all analytics)
        pts.forEach(function (p, i) {
          var c = document.createElementNS(NS, 'circle');
          c.setAttribute('cx', p[0]); c.setAttribute('cy', p[1]);
          c.setAttribute('r', 3.2); // fix115: real dot outer ~4.7 CSS (crop 96310)
          c.setAttribute('class', 'pa-dot');
          c.setAttribute('data-i', i);
          followersSvg.appendChild(c);
        });
      }
    }
    followersSvg.addEventListener('click', onFollowersChartTap);
    followersSvg.addEventListener('mousemove', onFollowersChartTap);
    function onFollowersChartTap(e) {
      var rect = followersSvg.getBoundingClientRect();
      var px = (e.clientX - rect.left) / rect.width * W;
      var best = 0, bestDx = 1e9;
      for (var i = 0; i < n; i++) {
        var dx = Math.abs(X(i) - px);
        if (dx < bestDx) { bestDx = dx; best = i; }
      }
      showFollowersTooltip(best);
    }
    function showFollowersTooltip(i) {
      if (!followersTooltip) return;
      var dates = seriesDates(d, currentMetric);
      var v = series[i];
      followersTooltip.innerHTML = '<b>' + escapeHtml(fmtShortDate(dates[i] || '')) + '</b><br>' + escapeHtml(fmtTooltip('post_views', v));
      followersTooltip.hidden = false;
      var px = X(i) / W * 100;
      followersTooltip.style.left = Math.max(2, Math.min(88, px - 8)) + '%';
      followersTooltip.style.top = '2px';
    }
    if (followersTooltip) followersTooltip.hidden = true;
  }
  if (followersSvg) {
    var followersChartBox = $('#pa-followers-chart');
    if (followersChartBox) followersChartBox.addEventListener('mouseleave', function () { if (followersTooltip) followersTooltip.hidden = true; });
  }
  // Tile selection (Total / Net) — mirrors the Viewers tile taps.
  $$('[data-pa-followers-tile]').forEach(function (tile) {
    function select() {
      $$('[data-pa-followers-tile]').forEach(function (t) { t.classList.remove('on'); });
      tile.classList.add('on');
      currentFollowersMetric = tile.getAttribute('data-pa-followers-tile');
      renderFollowersChart();
    }
    tile.addEventListener('click', select);
    tile.addEventListener('keydown', function (e) { if (e.key === 'Enter' || e.key === ' ') { e.preventDefault(); select(); } });
  });

  /* ---- Follower insights: Gender / Age / Locations ---- */
  function followersBarRowsHtml(rows) {
    var html = '';
    rows.forEach(function (r) {
      var pct = Math.max(0, Math.min(100, Number(r.pct)));
      html += '<div class="bar-row"><div class="bar-head"><span>' + escapeHtml(r.label) + '</span> <b>' + Number(r.pct).toFixed(1) + '%</b></div>'
        + '<div class="bar-track"><div class="bar-fill" style="width:' + pct + '%"></div></div></div>';
    });
    return html;
  }
  function followersLocRowHtml(loc, withChev, kind) {
    var pct = Math.max(0, Math.min(100, Number(loc.pct)));
    var chev = withChev ? ' <span class="pa-followers-chev">›</span>' : '';
    return '<div class="pa-followers-loc-row" data-pa-followers-loc="' + escapeHtml(loc.label) + '" data-pa-followers-loc-kind="' + (kind === 'city' ? 'city' : 'country') + '" role="button" tabindex="0" aria-label="Cities in ' + escapeHtml(loc.label) + '">'
      + '<div class="pa-followers-loc-head"><span class="pa-followers-loc-label">' + escapeHtml(loc.label) + '</span>'
      + '<span class="pa-followers-loc-pct">' + Number(loc.pct).toFixed(1) + '%' + chev + '</span></div>'
      + '<div class="pa-followers-loc-track"><div class="pa-followers-loc-bar" style="width:' + pct + '%"></div></div></div>';
  }
  function renderFollowersInsights() {
    var d = FOLLOWERS[currentRange];
    if (!d) return;
    // Gender donut + legend rows
    var donut = $('#pa-followers-donut');
    if (donut && FOLLOWERS_DONUT[currentRange]) donut.innerHTML = FOLLOWERS_DONUT[currentRange];
    var grows = $('#pa-followers-gender-rows');
    if (grows) {
      var html = '';
      d.gender.forEach(function (g, i) {
        var isOther = String(g.label).trim().toLowerCase() === 'other';
        html += '<div class="pa-followers-gender-row"' + (isOther ? ' data-pa-followers-sheet="gender-other" data-pa-followers-sheet-title="Others" role="button" tabindex="0" aria-label="About Others"' : '') + '>'
          + '<span><i class="pa-followers-gender-dot" style="background:' + GCOLORS[i % 3] + '"></i>' + escapeHtml(g.label) + '</span>'
          + '<span class="pa-followers-gender-pct">' + trimNum(Number(g.pct)) + '%' + (isOther ? ' <span class="pa-followers-chev">›</span>' : '') + '</span></div>';
      });
      grows.innerHTML = html;
    }
    // Age bars (always present on Followers — every range has them).
    var ageBars = $('#pa-followers-age-bars');
    if (ageBars) {
      ageBars.innerHTML = d.age
        ? followersBarRowsHtml(d.age)
        : '<p class="pa-empty">Age breakdown isn’t available for this range yet.</p>';
    }
    // Locations top-5 inline rows.
    var locRows = $('#pa-followers-loc-rows');
    if (locRows) {
      var rows = (d.locations || []).slice(0, 5);
      locRows.innerHTML = rows.map(function (l) { return followersLocRowHtml(l, true); }).join('');
    }
  }
  $$('[data-pa-followers-sub]').forEach(function (btn) {
    btn.addEventListener('click', function () {
      $$('[data-pa-followers-sub]').forEach(function (b) { b.classList.remove('on'); });
      btn.classList.add('on');
      currentFollowersSub = btn.getAttribute('data-pa-followers-sub');
      $$('[data-pa-followers-subpanel]').forEach(function (p) { p.hidden = p.getAttribute('data-pa-followers-subpanel') !== currentFollowersSub; });
    });
  });

  /* ---- Most active times: Hours (24 bars) / Days (7 bars) ---- */
  // Hours: 24 bars (12a–11p) with 12px bars and X labels at
  // 12a/4a/8a/12p/4p/8p; Days: 7 bars (Nov 29–Dec 05) with 30px bars
  // and all 7 X labels. Peak bar dark blue with a persistent tooltip
  // whose value carries a " followers" suffix ("1pm / 1.3K followers").
  function renderFollowersBarChart(svg, tooltip, values, labels, yAxis, peakIdx, tipLabel) {
    if (!svg) return;
    var max = parseAxis(yAxis[0]) || 1;
    var W = 560, H = 292, L = 7.5, R = 500, T = 26, B = 237; // fix206 same lined geometry as Viewers
    while (svg.firstChild) svg.removeChild(svg.firstChild);
    var n = values.length;
    var slot = n > 10 ? 19.8 : (R - L) / n;
    var barW = n > 10 ? 13 : 40;
    var Y = function (v) { return T + (1 - Math.max(0, v) / max) * (B - T); };
    // gridlines + Y labels (right)
    yAxis.forEach(function (lab) {
      var yv = parseAxis(lab);
      if (isNaN(yv)) return;
      var y = Y(yv);
      var line = document.createElementNS(NS, 'line');
      line.setAttribute('x1', L); line.setAttribute('x2', R);
      line.setAttribute('y1', y); line.setAttribute('y2', y);
      line.setAttribute('class', 'pa-gridline');
      svg.appendChild(line);
      var tx = document.createElementNS(NS, 'text');
      tx.setAttribute('x', 558); tx.setAttribute('y', y + 7);
      tx.setAttribute('class', 'pa-axis-label');
      tx.setAttribute('text-anchor', 'end');
      tx.textContent = lab;
      svg.appendChild(tx);
    });
    // bars
    var peakX = 0, peakTop = 0, peakV = 0;
    var barRects = []; // fix207: selected blue bar click par move hota hai
    values.forEach(function (v, i) {
      if (!v || v <= 0) return;
      var cx = L + (i + 0.5) * slot;
      var top = Y(v);
      var rect = document.createElementNS(NS, 'rect');
      rect.setAttribute('x', cx - barW / 2);
      rect.setAttribute('y', top);
      rect.setAttribute('width', barW);
      rect.setAttribute('height', Math.max(0, B - top));
      rect.setAttribute('rx', 2);
      rect.setAttribute('fill', i === peakIdx ? HOURS_DARK : HOURS_LIGHT);
      rect.style.cursor = 'pointer';
      barRects.push(rect);
      (function (idx, val, bx, btop, clickedRect) {
        rect.addEventListener('click', function () {
          // fix207: pehle wala blue bar light, clicked bar blue.
          barRects.forEach(function (r) { r.setAttribute('fill', HOURS_LIGHT); });
          clickedRect.setAttribute('fill', HOURS_DARK);
          if (!tooltip) return;
          var lab = labels[idx];
          if (labels.length > 10) lab = lab + 'm';
          else if (!/\s/.test(String(lab))) {
            var month = 'Dec';
            for (var k = idx; k >= 0; k--) {
              var parts = String(labels[k]).split(' ');
              if (parts.length > 1) { month = parts[0]; break; }
            }
            lab = month + ' ' + lab;
          }
          // fix207: purana tooltip reverse - bold label, neeche quantity,
          // bar ke upar centre, divider nahi (9am/1.3K, Dec 03 jaisa pehle).
          tooltip.innerHTML = '<b>' + escapeHtml(lab) + '</b><br>' + escapeHtml(fmtTooltip('post_views', val)) + (svg.id.indexOf('followers') > -1 ? ' followers' : '');
          tooltip.hidden = false;
          tooltip.style.left = Math.max(6, Math.min(88, bx / W * 100)) + '%';
          tooltip.style.top = Math.max(0, (btop / H * 100) - 22) + '%';
        });
      })(i, v, cx, top, rect);
      svg.appendChild(rect);
      if (i === peakIdx) { peakX = cx; peakTop = top; peakV = v; }
    });
    // X labels (Hours: 12a/4a/8a/12p/4p/8p only; Days: all 7)
    var labelIdx = n > 10 ? [0, 4, 8, 12, 16, 20] : [0, 1, 2, 3, 4, 5, 6];
    labelIdx.forEach(function (li) {
      var tx = document.createElementNS(NS, 'text');
      var cx = L + (li + 0.5) * slot;
      tx.setAttribute('x', Math.min(R, Math.max(L, cx)));
      tx.setAttribute('y', 283);
      tx.setAttribute('class', 'pa-axis-label pa-x-label');
      tx.setAttribute('text-anchor', 'middle');
      tx.textContent = li < labels.length ? labels[li] : '';
      svg.appendChild(tx);
    });
    // Persistent peak tooltip (white box above the dark bar).
    if (tooltip && peakV > 0) {
      tooltip.innerHTML = '<b>' + escapeHtml(tipLabel) + '</b><br>' + escapeHtml(fmtTooltip('post_views', peakV)) + ' followers';
      tooltip.hidden = false;
      tooltip.style.left = Math.max(6, Math.min(88, peakX / W * 100)) + '%';
      tooltip.style.top = Math.max(0, (peakTop / H * 100) - 22) + '%';
    } else if (tooltip) {
      tooltip.hidden = true;
    }
  }
  function renderFollowersActive() {
    var d = FOLLOWERS[currentRange];
    if (!d || !d.most_active) return;
    var ma = d.most_active;
    var sentence = $('#pa-followers-sentence');
    if (sentence) sentence.textContent = ma.sentence;
    var navDate = $('#pa-followers-nav-date');
    if (navDate) navDate.textContent = ma.hours_date;
    var hoursPeak = 0;
    ma.hours.forEach(function (v, i) { if (v > ma.hours[hoursPeak]) hoursPeak = i; });
    var daysPeak = 0;
    ma.days.forEach(function (v, i) { if (v > ma.days[daysPeak]) daysPeak = i; });
    var hoursLabels = ma.hours_labels || [];
    var daysLabels = ma.days_labels || [];
    renderFollowersBarChart($('#pa-followers-hours-svg'), $('#pa-followers-hours-tooltip'), ma.hours, hoursLabels, ma.hours_y_axis, hoursPeak, hoursLabels[hoursPeak] + 'm'); // "1pm", not "1p" (recording tooltip)
    // Days tooltip label: "Nov 29" — the day labels are bare numbers
    // after the first ("Nov 29", "30", "Dec 01", "02", "03", ...), so
    // the peak's month comes from the nearest earlier month+day label.
    var daysTip = daysLabels[daysPeak];
    if (!/\s/.test(daysTip)) {
      var month = 'Dec';
      for (var k = daysPeak; k >= 0; k--) {
        var parts = String(daysLabels[k]).split(' ');
        if (parts.length > 1) { month = parts[0]; break; }
      }
      daysTip = month + ' ' + daysTip;
    }
    renderFollowersBarChart($('#pa-followers-days-svg'), $('#pa-followers-days-tooltip'), ma.days, daysLabels, ma.days_y_axis, daysPeak, daysTip);
  }
  $$('[data-pa-followers-ma]').forEach(function (btn) {
    btn.addEventListener('click', function () {
      $$('[data-pa-followers-ma]').forEach(function (b) { b.classList.remove('on'); });
      btn.classList.add('on');
      currentFollowersMa = btn.getAttribute('data-pa-followers-ma');
      var hw = $('#pa-followers-hours-wrap'), dw = $('#pa-followers-days-wrap');
      if (hw) hw.hidden = currentFollowersMa !== 'hours';
      if (dw) dw.hidden = currentFollowersMa !== 'days';
      var sent = $('#pa-followers-sentence'), nav = document.querySelector('.pa-followers-nav');
      if (sent) sent.hidden = currentFollowersMa !== 'hours';
      if (nav) nav.hidden = currentFollowersMa !== 'hours';
    });
  });

  /* ---- Followers bottom sheets (a STACK, like the Viewers) ---- */
  // Same pattern as the Viewers sheets, scoped to the Followers tab.
  var followersSheets = $('#pa-followers-sheets');
  var followersStack = [];
  function closeFollowersSheetTop() {
    var top = followersStack[followersStack.length-1];
    if (!top || top.closing) return;
    top.closing = true;
    // fix120 slide: top sheet neeche slide down, phir peeche wali
    // Locations sheet neeche se slide up wapas.
    var card = top.layer.querySelector('.pa-followers-sheet-card');
    var bd = top.layer.querySelector('.pa-followers-sheet-backdrop');
    if (card) { card.classList.remove('pa-sheet-in'); card.classList.add('pa-sheet-out'); }
    if (bd) bd.style.opacity = '0';
    setTimeout(function () {
      followersStack.pop();
      top.layer.remove();
      if (followersStack.length) {
        var below = followersStack[followersStack.length-1].layer;
        below.hidden = false;
        var bc = below.querySelector('.pa-followers-sheet-card');
        if (bc) { bc.classList.remove('pa-sheet-out'); void bc.offsetWidth; bc.classList.add('pa-sheet-in'); }
        var bb = below.querySelector('.pa-followers-sheet-backdrop');
        if (bb) bb.style.opacity = '';
      }
      if (!followersStack.length && followersSheets) followersSheets.hidden = true;
    }, 300);
  }
  function followersSheetBody(kind, arg) {
    var d = FOLLOWERS[currentRange];
    if (!d) return '';
    if (kind === 'gender-other') {
      return '<p class="pa-followers-sheet-text">Others refer to viewers whose genders weren’t accessible.</p>';
    }
    if (kind === 'others-countries') {
      return '<p class="pa-followers-sheet-text">Others refer to viewers whose locations weren’t accessible or didn’t rank within the top 10.</p>';
    }
    if (kind === 'others-cities') {
      return '<p class="pa-followers-sheet-text">Others refer to viewers whose locations weren’t accessible or didn’t rank within the top 5.</p>';
    }
    if (kind === 'locations') {
      return (d.locations || []).map(function (l) { return followersLocRowHtml(l, true, 'country'); }).join('');
    }
    if (kind === 'cities') {
      var loc = null;
      (d.locations || []).forEach(function (l) { if (l.label === arg) loc = l; });
      if (!loc) return '<p class="pa-empty">No city data for this country yet.</p>';
      if (!loc.cities || !loc.cities.length) return '<p class="pa-empty">No city data for ' + escapeHtml(loc.label) + ' yet.</p>';
      return loc.cities.map(function (c) {
        var isOther = String(c.label).trim().toLowerCase() === 'other';
        return followersLocRowHtml(c, isOther, 'city');
      }).join('');
    }
    return '';
  }
  function openFollowersSheet(kind, title, arg, withBack) {
    if (!followersSheets) return;
    var layer = document.createElement('div');
    layer.className = 'pa-followers-sheet-layer';
    var backdrop = document.createElement('div');
    backdrop.className = 'pa-followers-sheet-backdrop';
    backdrop.addEventListener('click', closeFollowersSheetTop);
    backdrop.addEventListener('wheel', function (e) { e.preventDefault(); }, { passive: false });
    backdrop.addEventListener('touchmove', function (e) { e.preventDefault(); }, { passive: false });
    var card = document.createElement('div');
    card.className = 'pa-followers-sheet-card pa-sheet-in';
    card.setAttribute('role', 'dialog');
    card.setAttribute('aria-modal', 'true');
    var head = document.createElement('div');
    head.className = 'pa-followers-sheet-head';
    if (withBack) {
      var back = document.createElement('button');
      back.type = 'button';
      back.className = 'pa-followers-sheet-back';
      back.setAttribute('aria-label', 'Back');
      back.textContent = '‹';
      back.addEventListener('click', closeFollowersSheetTop);
      head.appendChild(back);
    }
    var h2 = document.createElement('h2');
    h2.textContent = title || '';
    head.appendChild(h2);
    var x = document.createElement('button');
    x.type = 'button';
    x.className = 'pa-followers-sheet-x';
    x.setAttribute('aria-label', 'Close');
    x.textContent = '✕';
    x.addEventListener('click', closeFollowersSheetTop);
    head.appendChild(x);
    var body = document.createElement('div');
    body.className = 'pa-followers-sheet-body';
    body.innerHTML = followersSheetBody(kind, arg);
    card.append(head, body);
    layer.append(backdrop, card);
    // fix120 slide: purani sheet neeche slide down hokar hat jaye,
    // nayi (cities) sheet neeche se slide up — stacked show na hon.
    followersStack.forEach(function (e) {
      var pc = e.layer.querySelector('.pa-followers-sheet-card');
      if (pc) { pc.classList.remove('pa-sheet-in'); pc.classList.add('pa-sheet-out'); }
      setTimeout(function () { e.layer.hidden = true; if (pc) pc.classList.remove('pa-sheet-out'); }, 300);
    });
    followersSheets.appendChild(layer);
    followersSheets.hidden = false;
    followersStack.push({ layer: layer });
  }
  document.addEventListener('keydown', function (ev) {
    if (ev.key === 'Escape' && followersStack.length) closeFollowersSheetTop();
  });
  // Delegated taps (scoped to Followers): location rows (inline + in
  // sheets) and the Gender Other row open their sheets. The Other
  // rows open the Others sheets; a country row opens its Cities sheet.
  document.addEventListener('click', function (ev) {
    var row = ev.target.closest('[data-pa-followers-loc]');
    if (row) {
      var label = row.getAttribute('data-pa-followers-loc');
      if (String(label).trim().toLowerCase() === 'other') {
        // The Other row of a CITIES sheet -> top-5 text; the Other row
        // of the LOCATIONS sheet (or the inline list) -> top-10 text.
        var inCities = row.getAttribute('data-pa-followers-loc-kind') === 'city';
        openFollowersSheet(inCities ? 'others-cities' : 'others-countries', 'Others', null, false);
      } else {
        openFollowersSheet('cities', label, label, true);
      }
      return;
    }
    var grow = ev.target.closest('[data-pa-followers-sheet="gender-other"]');
    if (grow) { openFollowersSheet('gender-other', 'Others', null, false); return; }
    var seeMore = ev.target.closest('#pa-followers-see-more');
    if (seeMore) { openFollowersSheet('locations', 'Locations', null, false); }
  });
  // Keyboard access for the sheet rows.
  document.addEventListener('keydown', function (ev) {
    if ((ev.key === 'Enter' || ev.key === ' ') && ev.target && ev.target.getAttribute) {
      if (ev.target.hasAttribute('data-pa-followers-loc') || ev.target.hasAttribute('data-pa-followers-sheet')) {
        ev.preventDefault();
        ev.target.click();
      }
    }
  });
  // Followers date pills (view mode) — same page-wide range as Overview.
  $$('.pa-pill[data-pa-followers-range]').forEach(function (p) {
    p.addEventListener('click', function () {
      var key = p.getAttribute('data-pa-followers-range');
      scrollPillIntoView(p);
      if (key === 'custom') { openSheet(); return; }
      $$('.pa-pill[data-pa-followers-range]').forEach(function(q){q.classList.toggle('on',q===p)});
      if (!PA_EDIT && window.__fxAnalyticsSkel) window.__fxAnalyticsSkel(1000, 'followers'); // fix262 range 7/28/60/365 1s exact
      renderRange(key); // fix166 range loading pills clean
    });
  });
  // Age running total (Editor Mode): buckets must total 100%.
  var fAgeTotal = $('#pa-followers-age-total');
  if (fAgeTotal) {
    var fAgeInputs = $$('.pa-followers-age-pct');
    var syncFAgeTotal = function () {
      var sum = 0;
      fAgeInputs.forEach(function (inp) { sum += parseFloat(inp.value) || 0; });
      fAgeTotal.textContent = 'Total: ' + trimNum(Math.round(sum * 10) / 10) + '%' + (Math.abs(sum - 100) > 0.01 ? ' — must total 100%' : '');
    };
    fAgeInputs.forEach(function (inp) { inp.addEventListener('input', syncFAgeTotal); });
    syncFAgeTotal();
  }
  // Initial render (server already rendered the current range; the
  // JS charts need one pass).
  var followersNavOffset=0;
  $$('[data-pa-followers-nav]').forEach(function(btn){btn.addEventListener('click',function(){
    followersNavOffset=Math.max(-6,Math.min(0,followersNavOffset+(parseInt(btn.getAttribute('data-pa-followers-nav'),10)||0)));
    var d=FOLLOWERS[currentRange]; var base=d&&d.chart_end?new Date(d.chart_end+'T00:00:00'):null;
    var navDate=$('#pa-followers-nav-date'); var sentence=$('#pa-followers-sentence');
    if(base&&!isNaN(base)){var sel=new Date(base.getTime()+followersNavOffset*86400000);
      var mon=['Jan','Feb','Mar','Apr','May','Jun','Jul','Aug','Sep','Oct','Nov','Dec'][sel.getMonth()];
      if(navDate)navDate.textContent=mon+' '+sel.getDate();
      if(sentence)sentence.textContent=followersNavOffset===0?d.most_active.sentence:('Over the past 7 days, most of your followers were active on '+mon+' '+sel.getDate()+' at 2pm.');}
  });});
  renderFollowersChart();
  renderFollowersInsights();
  renderFollowersActive();

  /* ---- Custom date-range sheet ---- */
  var sheet = $('#pa-custom-sheet');
  var backdrop = $('#pa-sheet-backdrop');
  var calGrid = $('#pa-cal-grid');
  var calMonth = $('#pa-cal-month');
  var hint = $('#pa-cal-hint');
  var startInput = $('#pa-custom-start');
  var endInput = $('#pa-custom-end');
  var updateBtn = $('#pa-custom-update');
  var today = new Date();
  today.setHours(0, 0, 0, 0);
  var viewYear = today.getFullYear(), viewMonth = today.getMonth();
  var selStart = null, selEnd = null;
  function iso(y, m, d) {
    return y + '-' + String(m + 1).padStart(2, '0') + '-' + String(d).padStart(2, '0');
  }
  function renderCal() {
    var first = new Date(viewYear, viewMonth, 1);
    var startDay = first.getDay();
    var daysIn = new Date(viewYear, viewMonth + 1, 0).getDate();
    calMonth.textContent = first.toLocaleDateString('en-US', { month: 'long', year: 'numeric' });
    calGrid.innerHTML = '';
    for (var i = 0; i < startDay; i++) {
      var blank = document.createElement('span');
      blank.className = 'pa-cal-day blank';
      calGrid.appendChild(blank);
    }
    for (var d = 1; d <= daysIn; d++) {
      (function (day) {
        var dt = new Date(viewYear, viewMonth, day);
        var b = document.createElement('button');
        b.type = 'button';
        b.className = 'pa-cal-day';
        b.textContent = day;
        if (dt.getTime() === today.getTime()) b.classList.add('today');
        if (dt > today) { b.disabled = true; b.classList.add('disabled'); }
        if (selStart && dt.getTime() === selStart.getTime()) b.classList.add('sel-start');
        if (selEnd && dt.getTime() === selEnd.getTime()) b.classList.add('sel-end');
        if (selStart && selEnd && dt > selStart && dt < selEnd) b.classList.add('in-range');
        b.addEventListener('click', function () {
          if (!selStart || (selStart && selEnd)) { selStart = dt; selEnd = null; }
          else if (dt < selStart) { selEnd = selStart; selStart = dt; }
          else { selEnd = dt; }
          syncCustom();
          renderCal();
        });
        calGrid.appendChild(b);
      })(d);
    }
  }
  function syncCustom() {
    if (selStart) startInput.value = iso(selStart.getFullYear(), selStart.getMonth(), selStart.getDate());
    if (selEnd) endInput.value = iso(selEnd.getFullYear(), selEnd.getMonth(), selEnd.getDate());
    updateBtn.disabled = !(selStart && selEnd);
    if (hint) {
      hint.textContent = !selStart ? 'Tap a start date, then an end date.'
        : !selEnd ? 'Start: ' + startInput.value + ' — now tap an end date.'
        : 'Range: ' + startInput.value + ' → ' + endInput.value + '.';
    }
  }
  function openSheet() {
    sheet.hidden = false;
    backdrop.hidden = false;
    renderCal();
    syncCustom();
  }
  function closeSheet() {
    sheet.hidden = true;
    backdrop.hidden = true;
  }
  var closeBtn = $('#pa-sheet-close');
  if (closeBtn) closeBtn.addEventListener('click', closeSheet);
  if (backdrop) backdrop.addEventListener('click', closeSheet);
  var prevBtn = $('#pa-cal-prev'), nextBtn = $('#pa-cal-next');
  if (prevBtn) prevBtn.addEventListener('click', function () {
    viewMonth--; if (viewMonth < 0) { viewMonth = 11; viewYear--; } renderCal();
  });
  if (nextBtn) nextBtn.addEventListener('click', function () {
    var nm = new Date(viewYear, viewMonth + 1, 1);
    if (nm <= new Date(today.getFullYear(), today.getMonth(), 1)) {
      viewMonth++; if (viewMonth > 11) { viewMonth = 0; viewYear++; } renderCal();
    }
  });
  if (isCustom && customLabel) {
    // A custom range is applied: show its label on the active pill.
    var customPill = $('.pa-pill[data-pa-range="custom"]');
    if (customPill) { customPill.classList.add('on'); customPill.textContent = customLabel + ' ⌄'; }
    pills.forEach(function (p) { if (p.getAttribute('data-pa-range') !== 'custom') p.classList.remove('on'); });
    if (dateLabel) dateLabel.textContent = customLabel;
  }
})();
</script>
