<?php
// Phase 2 — Video analysis board detail. ONE template, TWO themes: Light
// by default (white cards, black text, blue bars — the original light
// reference screenshots), Dark when Settings → Appearance is Dark (black
// page, #1c1c1e cards, #5aa9ff bars). The theme comes from the
// data-theme attribute on <html>; the board CSS switches on it.
// Insight Studio branding only (no TikTok logo, never an official
// TikTok record — provenance stays visible only in the Inspiration
// tab's "Inspiration & notes" card, never as a footer on the
// Overview / Viewers / Engagement tabs, which real TikTok does not
// have).
// Board pages are CHROME-FREE (layout hides the top bar, bottom nav,
// footer and flashes when hideChrome is set) so the user can
// screen-record the analytics cleanly; the board's OWN header (back
// arrow, "Video analysis", "TikTok Studio" pill) stays — it is part of
// the analytics screen itself.
// View mode: tabs Inspiration / Overview / Viewers / Engagement, charts
// from stored series only, missing data = "Not available from this data
// source". Optional sections with no data are hidden entirely — EXCEPT
// Top words, which always renders on the Engagement tab (the reference
// always shows the card; empty state is the "not ready yet" text).
// Missing data reads "Not available from this data source" everywhere
// except the compact Key metrics tiles, where the short "Not available"
// keeps every tile the same height as the reference grid.
// Editor Mode (?mode=edit, editors only): the TOP button becomes a red
// Save button; every section is editable in TikTok Studio section order
// so a user can copy values from their own TikTok Studio record on one
// phone into Insight Studio on the other. Leaving without Save discards
// edits (nothing is saved until Save). Every saved value is labelled
// "Manual entry — from user's own TikTok Studio record" and audited.
// The top button in view mode reads "TikTok Studio" (the reference
// button); it only OPENS Editor Mode.
$m = $board['metrics'] ?? [];
$aud = $board['audience'] ?? [];
$src = $board['field_sources'] ?? [];
$siblings = $siblings ?? [];
$tab = $tab ?? 'overview';
$mode = $mode ?? 'view';
$tile = in_array($tile ?? '', ['views', 'total_play', 'avg_watch', 'watched_full', 'new_followers'], true) ? $tile : 'views';
// Round 19 — the five Key metrics tiles and their trend series.
// Views reuses time_series; the other four live in metric_series
// ($board['trends']). Chart axis formatting is per-kind (Helpers
// fmt_axis_for). Labels for the editor trend tables.
$trendDefs = [
    'views' => ['label' => 'Video views', 'unit' => 'Views'],
    'total_play' => ['label' => 'Total play time', 'unit' => 'Hours'],
    'avg_watch' => ['label' => 'Average watch time', 'unit' => 'Seconds'],
    'watched_full' => ['label' => 'Watched full video', 'unit' => '%'],
    'new_followers' => ['label' => 'New followers', 'unit' => 'Followers'],
];
$chartSeries = $tile === 'views' ? ($board['series'] ?? []) : ($board['trends'][$tile] ?? []);
$edit = ($mode === 'edit' && Auth::canEdit());
$errors = $errors ?? [];
$old = $oldInput ?? null; // editor input to re-populate after a validation failure
$saved = $saved ?? false;
$previewUrl = $previewUrl ?? '';
$duration = isset($m['video_duration_s']) && $m['video_duration_s'] !== null ? (float)$m['video_duration_s'] : null;
$posted = $board['period_start'] ?? substr((string)$board['created_at'], 0, 10);
// Time part of the posted date ('' when none stored — never fabricated).
$postedTime = '';
if ($posted !== '' && ($pts = strtotime((string)$posted)) !== false && date('H:i:s', $pts) !== '00:00:00') $postedTime = date('H:i', $pts);
// Theme-aware chart colours: the reference palette is royal blue +
// light blue (+ pale blue for the gender Other sliver) in Light theme,
// bright blue in Dark theme. The legend dots use the same constants
// as Chart::donut so they can never drift apart.
$darkTheme = app_theme() === 'dark';
$genderColors = $darkTheme ? Chart::GENDER_DARK : Chart::GENDER_LIGHT;
// "Updated on" is the date the analytics were last refreshed — the
// board's own updated_at (or the explicit metrics_updated_on date the
// user set in Editor Mode). It is NEVER the posted date: a board posted
// Aug 4 2026 but refreshed Dec 2 2026 must read "Updated on 12/2/2026",
// not "Updated on 8/4/2026". Posted-on and Updated-on are different
// values for fetched boards.
$updatedOn = !empty($board['metrics_updated_on']) ? $board['metrics_updated_on'] : substr((string)$board['updated_at'], 0, 10);
// Hero thumbnail: only a real, valid stored image is ever rendered as
// an <img> — a stale path renders the clean grey placeholder instead
// of a broken-image icon (see thumb_src()).
$heroThumb = thumb_src($board['thumbnail_path'] ?? '');
// Width/height attributes for the hero <img> (see thumb_dims): the
// header never paints a blank strip while the image decodes.
$heroDims = thumb_dims($board['thumbnail_path'] ?? '');
$heroDimAttrs = $heroDims[0] ? ' width="' . $heroDims[0] . '" height="' . $heroDims[1] . '"' : '';
// "Complete your board" hint (view mode only): which real TikTok
// Studio numbers are still missing, so the user knows what to copy
// from the second phone in Editor Mode. Never auto-filled.
$missingKm = [];
foreach (['total_play_time_s', 'avg_watch_time_s', 'watched_full_pct', 'new_followers'] as $f) {
    if (($m[$f] ?? null) === null || $m[$f] === '') $missingKm[] = $f;
}
$prov = fn(array $keys) => e(provenance_label(BoardService::sectionProvenance($src, $keys, $board['source_type'])));
$provBadge = fn(array $keys) => '<span class="badge">' . $prov($keys) . '</span>';
// Editor Mode amber tint: a field whose stored value is still a
// placeholder gets .ed-temp so the user can see exactly which values
// still need correcting. The tint clears automatically when the value
// is corrected and saved (its provenance flips to 'corrected').
// View mode has NO per-value marking — only the single Draft pill.
$t = fn(string $key) => ($src[$key] ?? '') === 'temporary' ? ' ed-temp' : '';
// Optional sections with no data are hidden entirely in view mode (real
// TikTok Studio only shows Search when searches exist, and so on). Editor
// Mode always shows every section so missing values can be filled in.
// A requested tab with no content at all falls back to Overview.
$sec = BoardService::visibleSections($board);
$hasViewersTab = $sec['total_viewers'] || $sec['viewer_types'] || $sec['gender'] || $sec['age'] || $sec['locations'];
$hasEngagementTab = $sec['words'] || $sec['likes'] || $sec['shares'];
// All four tabs ALWAYS render (real TikTok always shows Inspiration /
// Overview / Viewers / Engagement). An empty tab shows a short "No data
// yet" line with a link to Editor Mode instead of vanishing.
// Editor helpers: value from failed-submission input first, then stored data.
$ev = function (string $path, $fallback) use ($old) {
    if ($old === null) return $fallback;
    $parts = explode('.', $path);
    $v = $old;
    foreach ($parts as $p) { if (!is_array($v) || !array_key_exists($p, $v)) return $fallback; $v = $v[$p]; }
    return $v;
};
// Editor numbers: exact stored numbers, rounded to 2 decimals max so
// no float artefact (92.6999969482422) ever shows in an input.
$fmtN = fn($v) => fmt_ed_num($v);
// Editor display values: exact stored numbers (no rounding loss), human
// durations ("1d:5h:13m", "21s") — the editor accepts those formats back.
// On a validation-failure re-render the value is the RAW submitted text
// ("2107h:42m"), not seconds — parse the human format first, or
// (int)"2107h:42m" = 2107 would render as "35m:07s".
$edVal = function (string $field) use ($m, $ev) {
    $v = $ev('metrics.' . $field, $m[$field] ?? null);
    if ($v === null || $v === '') return '';
    if ($field === 'total_play_time_s') {
        $secs = parse_human($v);
        return $secs !== null ? fmt_play_time($secs) : (string)$v;
    }
    if ($field === 'avg_watch_time_s') {
        $secs = parse_human($v);
        return $secs !== null ? fmt_duration($secs) : (string)$v;
    }
    if (in_array($field, ['watched_full_pct', 'avg_watched_pct'], true)) return rtrim(rtrim(number_format((float)$v, 2), '0'), '.') . '%';
    return (string)$v;
};
// One editable audience row (red X on the left, label + value inputs,
// blue bar underneath) — matches the reference editor's Age/Locations rows.
// $temp tints the row's inputs amber when the rows are still placeholders.
// $reorder adds ↑/↓ move buttons (round 19, GAP 8) — NOT for groups
// whose order is derived from their values (Traffic / Search /
// Locations: value-desc auto-sort wins, so they get no manual controls).
$audEditor = function (string $kind, array $rows, array $defaults = [], bool $temp = false, bool $reorder = true) use ($old, $fmtN) {
    $rws = $old ? ($old['audience'][$kind] ?? []) : $rows;
    if (!$rws) $rws = $defaults;
    // REMAINING 3: no blank row for an empty group — the old fallback
    // re-added one empty row after every save + reload (the top-words
    // ghost row), and the save already stores zero rows. The "+ Add
    // row" button rebuilds a blank row from data-names when needed.
    $tc = $temp ? ' ed-temp' : '';
    $out = '<div class="ed-rows dp-group" data-kind="' . e($kind) . '" data-names="audience[' . e($kind) . '][label][],audience[' . e($kind) . '][pct][]">';
    foreach ($rws as $r) {
        $pct = ($r['pct'] ?? '') === '' ? '' : (float)$r['pct'];
        $w = $pct === '' ? 0 : max(0, min(100, $pct));
        $move = $reorder
            ? '<button type="button" class="row-up" title="Move row up" style="width:24px;height:28px;border:none;background:none;cursor:pointer;font-size:14px;padding:0">↑</button>'
                . '<button type="button" class="row-down" title="Move row down" style="width:24px;height:28px;border:none;background:none;cursor:pointer;font-size:14px;padding:0">↓</button>'
            : '';
        $grid = $reorder ? ' style="grid-template-columns:28px 24px 24px minmax(0,1fr) 88px"' : '';
        $out .= '<div class="ed-row"' . $grid . '><button type="button" class="ed-del" title="Delete row">✕</button>' . $move
            . '<input class="in ed-label' . $tc . '" name="audience[' . e($kind) . '][label][]" value="' . e((string)($r['label'] ?? '')) . '" placeholder="Label">'
            . '<input class="in ed-val' . $tc . '" name="audience[' . e($kind) . '][pct][]" type="text" inputmode="decimal" value="' . e($fmtN($r['pct'] ?? null)) . '" placeholder="0">'
            . '<div class="ed-bar"><div class="ed-bar-fill" style="width:' . e((string)$w) . '%"></div></div></div>';
    }
    $out .= '<button type="button" class="btn btn-addrow dp-add" data-table="' . e($kind) . '">+ Add row</button></div>';
    return $out;
};
// One editable data-points table (label/value or time/pct rows, X per row).
// $temp tints the value inputs amber when the points are still placeholders.
// $reorder adds ↑/↓ move buttons per row (round 19, GAP 8) — NOT for
// Search (value-desc auto-sort wins there).
$dpTable = function (string $kind, array $rows, string $c1, string $c2, string $n1, string $n2, string $inputType = 'text', bool $temp = false, bool $reorder = true) use ($old, $fmtN) {
    $rws = $old ? ($old[$kind] ?? []) : $rows;
    // REMAINING 3: no blank row for an empty group — the old fallback
    // re-added one empty row after every save + reload (the top-words
    // ghost row), and the save already stores zero rows. Every group
    // has a "+ Add" button that rebuilds a blank row from data-names.
    $tc = $temp ? ' ed-temp' : '';
    $out = '<div class="table-wrap"><table class="tbl dp-table dp-group" data-kind="' . e($kind) . '" data-names="' . e($kind) . '[' . e($n1) . '][],' . e($kind) . '[' . e($n2) . '][]"><thead><tr><th>' . e($c1) . '</th><th>' . e($c2) . '</th><th></th></tr></thead><tbody>';
    foreach ($rws as $r) {
        $move = $reorder
            ? '<button type="button" class="row-up" title="Move point up" style="border:none;background:none;cursor:pointer;font-size:14px;padding:0 2px">↑</button>'
                . '<button type="button" class="row-down" title="Move point down" style="border:none;background:none;cursor:pointer;font-size:14px;padding:0 2px">↓</button>'
            : '';
        $out .= '<tr><td><input class="in" name="' . e($kind) . '[' . e($n1) . '][]" value="' . e((string)($r[$n1] ?? '')) . '"></td>'
            . '<td><input class="in' . $tc . '" name="' . e($kind) . '[' . e($n2) . '][]" type="' . e($inputType) . '" inputmode="decimal" value="' . e($fmtN($r[$n2] ?? null)) . '"></td>'
            . '<td>' . $move . '<button type="button" class="btn-icon dp-del" title="Delete point">✕</button></td></tr>';
    }
    return $out . '</tbody></table></div>';
};
// Reference date formats: "Posted on Aug 4, 2026, 2:55 PM", "Updated on 12/2/2026."
// posted_label() adds the time only when the stored value has one.
$postedLabel = posted_label($posted);
$updatedLabel = $updatedOn && strtotime((string)$updatedOn) ? date('n/j/Y', strtotime((string)$updatedOn)) : '';
// "37.0" -> "37", "8.6" stays "8.6" — the reference shows whole numbers
// without a decimal and one decimal otherwise.
$trimPct = fn($v) => rtrim(rtrim(number_format((float)$v, 1), '0'), '.') . '%';
// Locations: top 10 countries by share + Other last (reference).
// Anything past the top 10 that is not already "Other" is folded into
// the Other row. sort_location_rows() sorts by share, keeps the top
// 10, folds the rest into Other, and always renders Other last.
$locRows = sort_location_rows($aud['location'] ?? []);
$slug = fn($s) => trim(preg_replace('/[^a-z0-9]+/i', '-', strtolower(trim((string)$s))), '-');
// City drill-down is keyed by the location's parent label, typed by
// hand in the editor — so the lookup is case/whitespace-insensitive:
// "United states" must still find children stored under
// "United States", or the cities silently vanish from view mode while
// still showing in the editor (live bug, round 9). Parents that
// normalize to the same key merge (a duplicated parent can only come
// from a mistyped re-entry).
$normLoc = fn($s) => strtolower(trim((string)preg_replace('/\s+/', ' ', (string)$s)));
$childrenByLoc = [];
foreach (($board['children'] ?? []) as $par => $list) {
    $k = $normLoc($par);
    $childrenByLoc[$k] = array_merge($childrenByLoc[$k] ?? [], $list);
}
$childrenFor = fn($label) => $childrenByLoc[$normLoc($label)] ?? [];
$hasGenderOther = count($aud['gender'] ?? []) >= 3; // Round 19: the
// gender sheet belongs to the THIRD gender row by position, not to a
// label called 'Other' — a rename must not kill the sheet.
// Video preview (retention + likes cards): real video file with a play
// overlay, else the CDN preview player, else the thumbnail still WITH
// the play triangle on top. The triangle ALWAYS shows on a still — user
// reversal 2026-12-04 (he shows the board in screen recordings, so the
// thumbnail + triangle look matters even when there is no video): the
// round-10 rule "never show a dead play button on a still" is reversed
// for this case. The still's triangle is a <span>, not a <button> —
// same design, same size, same white colour, but not a control that
// pretends to play. A stored path is only rendered when the file
// actually exists (thumb_src / upload_src) — a stale path falls through.
$preview = function () use ($board, $duration, $previewUrl) {
    // Round 19: the player box takes the VIDEO'S OWN aspect ratio
    // (stored columns → ffprobe → thumbnail dims → '' = CSS 9:16
    // default, which keeps the loop-test portrait video exactly as
    // it is). The <video>/<img> inside stay object-fit:contain, so
    // the full picture shows with no cropping — and no black bars
    // when box and video share the ratio. The top hero thumbnail is
    // explicitly NOT touched by this (user correction 2026-12-04).
    $aspect = video_aspect_style($board);
    $videoSrc = upload_src($board['video_path'] ?? '', ['mp4', 'webm', 'mov']);
    if ($videoSrc !== '') {
        // NO poster on the <video> (round 16): the TikTok cover is
        // 1080x1454 (aspect 0.743 — wider than 9:16), so as a poster
        // under object-fit:cover it crops ~16% left/right on BOTH
        // players — the caption's edges ("YOU ARE WATER, I CAN'T
        // HOLD YOU," read "OU ARE WATER, I CAN'T HO"). The paused
        // video shows its own first frame instead: exact 9:16, full
        // frame, no side crop, no black bars. The hidden thumbnail
        // fallback stays — if the stored file fails to load, JS hides
        // the dead player and shows the still, and the triangle STAYS
        // visible on the still (user reversal above).
        // Round 18 evidence — do NOT "fix" the paused frame again:
        // the video's TRUE first frame (ffmpeg, keyframe at t=0) IS
        // the reclining-couple scene with NO caption; the caption
        // animates in from ~0.3s ("YOU ARE WATER," at t=0.5). The
        // captioned frame the fetch first-paint shows is TikTok's
        // dynamicCover (1080x1454, a ~t=1s frame), NOT the first
        // frame — and the standing-couple bow scene only occurs
        // mid-video (t≈16/26/44). The board players show the true
        // first frame at currentTime=0 and after the ended-reset
        // (verified in a real browser: pixel-matched to t=0, MAD
        // 7.4 vs 22+ for t=0.5). Seeking the paused player to the
        // cover moment would lie about the timeline (scrubber reads
        // 00:00 while the video sits at ~1s), so the paused frame
        // stays at t=0 by design.
        // Round 21 (loop test 20 failure 3) re-verified this in a
        // real browser and it does NOT reproduce: the fresh-load
        // Retention + Likes players AND the after-ended reset all
        // paint the true t=0 frame (canvas snapshots byte-identical
        // to the t=0 reference), and the hero <img> is the SAME file
        // on all four tabs (same src, complete). The "embrace
        // close-up" the loop test reported IS the t=0 frame itself —
        // it is a close-up of the embracing couple — read against
        // the wider, captioned ~t=1s cover, which is the same moment
        // ~1s later, not a different scene. The hero's tab-to-tab
        // variation was its loading state: the box is one static
        // <img>, so it cannot vary; it only renders blank while the
        // bytes arrive (round 21 gave it the visible var(--card2)
        // placeholder background). Do NOT seek the player to the
        // cover moment and do NOT re-add a poster/cover over the
        // video — round 15 (frozen picture) and round 16 (poster
        // crop) both still apply.
        $thumb = thumb_src($board['thumbnail_path'] ?? '');
        return '<div class="bp-video"' . $aspect . '><video playsinline preload="metadata" src="' . e($videoSrc) . '" data-scrub-video></video>'
            . ($thumb !== '' ? '<img src="' . e($thumb) . '" alt="Video preview" hidden data-preview-fallback>' : '')
            . '<button type="button" class="bp-play" aria-label="Play video">▶</button></div>';
    }
    // Playable preview from the Apify fetch (expiring CDN link, kept
    // on the board when no downloaded video exists — a real <video>
    // player, like the reference. Falls back to the thumbnail still
    // when the session is gone or the actor returned no playable URL;
    // the JS error fallback swaps in the still if the link has
    // expired by the time the browser tries it.
    if ($previewUrl !== '') {
        $thumb = thumb_src($board['thumbnail_path'] ?? '');
        // No poster here either (round 16 — same wide-cover crop as
        // the stored branch above): the paused player shows the
        // video's own first frame. The CDN link sends NO Referer:
        // TikTok's CDN rejects hotlinked requests carrying a foreign
        // Referer. If the player still errors, JS swaps in the
        // thumbnail still (data-preview-fallback) and the triangle
        // stays visible on it.
        return '<div class="bp-video"' . $aspect . '><video playsinline preload="metadata" referrerpolicy="no-referrer" src="' . e($previewUrl) . '" data-scrub-video data-preview-video></video>'
            . ($thumb !== '' ? '<img src="' . e($thumb) . '" alt="Video preview" hidden data-preview-fallback>' : '')
            . '<button type="button" class="bp-play" aria-label="Play video">▶</button></div>';
    }
    $thumb = thumb_src($board['thumbnail_path'] ?? '');
    if ($thumb !== '') {
        // Static still — the triangle ALWAYS shows on top (user
        // reversal 2026-12-04, see the $preview comment above). A
        // <span>, not a <button>: the look is what matters here, and
        // there is no video to play. The original link stays reachable
        // from the Inspiration tab ("Open the video ↗").
        return '<div class="bp-video"' . $aspect . '><img src="' . e($thumb) . '" alt="Video preview"><span class="bp-play" aria-hidden="true">▶</span></div>';
    }
    return '<div class="bp-video-ph"' . $aspect . '><span class="bp-ph-play">▶</span><span class="bp-ph-dur">' . ($duration !== null ? e(fmt_duration($duration)) : 'No video uploaded') . '</span></div>';
};
// Headline icons (grey, as in the reference header row).
// Section matching 1: shapes/sizes measured vs real TikTok — big
// rounded play triangle, slightly smaller heart, comments as a rounded
// bubble with THREE dot holes + bottom-right tail, larger reply arrow.
$hic = [
    'views' => '<svg viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><path d="M4.5 2.5 L20.5 12 L4.5 21.5 Z" stroke="currentColor" stroke-width="2" stroke-linejoin="round"/></svg>',
    'likes' => '<svg viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><path d="M12 21.35l-1.45-1.32C5.4 15.36 2 12.28 2 8.5 2 5.42 4.42 3 7.5 3c1.74 0 3.41.81 4.5 2.09C13.09 3.81 14.76 3 16.5 3 19.58 3 22 5.42 22 8.5c0 3.78-3.4 6.86-8.55 11.54L12 21.35z" transform="translate(1.2 1.2) scale(.9)"/></svg>',
    'comments' => '<svg viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><g transform="translate(12 12) scale(1.17) translate(-12 -12)"><path fill-rule="evenodd" d="M9.5 3 H14.5 A7 7 0 0 1 21.5 10 V11 A7 7 0 0 1 14.5 18 H9.5 A7 7 0 0 1 2.5 11 V10 A7 7 0 0 1 9.5 3 Z M9.4 10.5 A1.4 1.4 0 1 1 6.6 10.5 A1.4 1.4 0 1 1 9.4 10.5 Z M13.4 10.5 A1.4 1.4 0 1 1 10.6 10.5 A1.4 1.4 0 1 1 13.4 10.5 Z M17.4 10.5 A1.4 1.4 0 1 1 14.6 10.5 A1.4 1.4 0 1 1 17.4 10.5 Z"/><path d="M15.8 17.3 L20.2 21.8 L21 16.9 Z"/></g></svg>',
    'shares' => '<svg viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><path d="M14 9V5l7 7-7 7v-4.1c-5 0-8.5 1.6-11 5.1 1-5 4-10 11-11z" transform="translate(12 12) scale(1.3) translate(-12 -12)"/></svg>',
    'saves' => '<svg viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><path d="M17 3H7c-1.1 0-2 .9-2 2v16l7-3 7 3V5c0-1.1-.9-2-2-2z"/></svg>',
];
?>
<div class="board-page<?= $edit ? ' editor-on' : '' ?>">
<?php if ($edit): ?>
<form id="editor-form" method="post" action="/boards/<?= (int)$board['id'] ?>/analysis" enctype="multipart/form-data">
<?= Csrf::field() ?>
<input type="hidden" id="editor-touched" name="touched" value="">
<?php /* Round 19: the active Key metrics tile rides along with the
   save — the redirect after Save keeps ?tile= so the chart the user
   was editing stays active (JS updates this when a trend pill is
   tapped; the edit link carries the tile in too). */ ?>
<input type="hidden" id="editor-tile" name="tile" value="<?= e($tile) ?>">
<?php endif; ?>

<div class="bp-head">
  <a href="/boards" class="bp-back" aria-label="Back to saved analytics"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M20.5 12H3.5 M10.5 19l-7-7 7-7"/></svg></a>
  <h1 class="bp-title">Video analysis<?php if (BoardService::hasTemporary($board)): ?> <span class="bp-draft" title="Draft — some values are placeholders. Correct them in Editor Mode from your real TikTok Studio record.">Draft</span><?php endif; ?></h1>
  <div class="bp-head-actions">
    <?php if ($edit): ?>
      <a class="bp-cancel" href="/boards/<?= (int)$board['id'] ?><?= $tile !== 'views' ? '?tile=' . e($tile) : '' ?>">Cancel</a>
      <button class="bp-save" type="submit" form="editor-form"><svg viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><path d="M12 12a3.5 3.5 0 1 0-3.5-3.5A3.5 3.5 0 0 0 12 12zm0 1.6c-2.9 0-6.5 1.5-6.5 3.2v1.2h13v-1.2c0-1.7-3.6-3.2-6.5-3.2zM19 2.3 L19.8 4.4 L22 4.5 L20.2 5.9 L20.9 8.1 L19 6.8 L17.1 8.1 L17.8 5.9 L16 4.5 L18.2 4.4 Z"/></svg> Save</button>
    <?php elseif (Auth::canEdit()): ?>
      <a class="bp-studio" href="/boards/<?= (int)$board['id'] ?>?mode=edit<?= $tile !== 'views' ? '&amp;tile=' . e($tile) : '' ?>" title="Open Editor Mode" aria-label="Open Editor Mode"><svg viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><path d="M12 12a3.5 3.5 0 1 0-3.5-3.5A3.5 3.5 0 0 0 12 12zm0 1.6c-2.9 0-6.5 1.5-6.5 3.2v1.2h13v-1.2c0-1.7-3.6-3.2-6.5-3.2zM19 2.3 L19.8 4.4 L22 4.5 L20.2 5.9 L20.9 8.1 L19 6.8 L17.1 8.1 L17.8 5.9 L16 4.5 L18.2 4.4 Z"/></svg> TikTok Studio</a>
    <?php endif; ?>
  </div>
</div>

<?php /* Save confirmation: board pages are chrome-free (flashes are
     hidden with the chrome), so the toast renders on the board itself
     after ?saved=1. */ ?>
<?php if (!$edit && $saved): ?><div class="bp-toast" role="status">Saved.</div><?php endif; ?>

<?php if ($errors): ?>
  <div class="flash err"><b>Could not save — please fix these:</b><br><?= implode('<br>', array_map(fn($x) => e($x), $errors)) ?></div>
<?php endif; ?>

<div class="bp-hero">
  <?php if ($edit): ?>
    <?php /* Editor Mode, in place (friend's pattern): the SAME hero as
         view mode — same thumbnail size/position with "Tap to upload"
         ON it, same "Posted on" line (now an input), same counts row
         (values become small input boxes under the icons). No separate
         upload box, no instruction essay, nothing moves. */ ?>
    <?php $edThumb = thumb_src($board['thumbnail_path'] ?? ''); ?>
    <label class="bp-thumb<?= $edThumb === '' ? ' bp-thumb-edit-ph' : '' ?>" for="ed-thumb">
      <?php if ($edThumb !== ''): ?><img src="<?= e($edThumb) ?>"<?= $heroDimAttrs ?> loading="eager" decoding="async" fetchpriority="high" alt="Current thumbnail"><?php endif; ?>
      <span class="bp-thumb-tap">Tap to upload</span>
      <input type="file" id="ed-thumb" name="thumbnail" accept="image/*" hidden>
    </label>
    <span class="tap-upload-name" data-upload-name><?= ($board['thumbnail_path'] ?? '') !== '' ? e('Current: ' . basename((string)$board['thumbnail_path'])) : '' ?></span>
    <input class="in bp-title-in" name="title" required maxlength="255" value="<?= e((string)$ev('title', $board['title'])) ?>" placeholder="Video title" aria-label="Video title">
    <p class="bp-posted">Posted on <input class="in in-inline" name="posted_date" type="text" inputmode="numeric" autocomplete="off" placeholder="YYYY-MM-DD" title="YYYY-MM-DD, or M/D/YYYY like 12/2/2026" value="<?= e((string)$ev('posted_date', substr((string)$posted, 0, 10))) ?>" aria-label="Posted on"> <input class="in in-inline" name="posted_time" type="text" inputmode="numeric" autocomplete="off" placeholder="HH:MM" pattern="([01]?\d|2[0-3]):[0-5]\d" style="width:74px" value="<?= e((string)$ev('posted_time', $postedTime)) ?>" aria-label="Posted time"> <button type="button" class="date-pick-btn" data-date-target="posted_date" aria-label="Choose date">📅</button><input type="date" class="date-native" data-date-source="posted_date" tabindex="-1" aria-hidden="true"></p>
    <div class="bp-counts">
      <?php foreach ([['views','Views'],['likes','Likes'],['comments','Comments'],['shares','Shares'],['saves','Saves']] as [$f,$label]): ?>
        <div class="bp-count"><span class="bp-count-ic" aria-hidden="true"><?= $hic[$f] ?></span><input class="in ed-count<?= $t('metrics.' . $f) ?>" name="metrics[<?= $f ?>]" type="text" inputmode="decimal" value="<?= e($fmtN($ev('metrics.' . $f, $m[$f] ?? null))) ?>" placeholder="0" aria-label="<?= $label ?>"></div>
      <?php endforeach; ?>
    </div>
  <?php else: ?>
    <?php if ($heroThumb !== ''): ?>
      <div class="bp-thumb"><img src="<?= e($heroThumb) ?>"<?= $heroDimAttrs ?> loading="eager" decoding="async" fetchpriority="high" alt="Video thumbnail"><?php if ($duration !== null): ?><span class="bp-dur"><?= e(fmt_duration($duration)) ?></span><?php endif; ?></div>
    <?php else: ?>
      <div class="bp-thumb bp-thumb-ph"><span class="bp-ph-play">▶</span><?php if ($duration !== null): ?><span class="bp-dur"><?= e(fmt_duration($duration)) ?></span><?php endif; ?></div>
    <?php endif; ?>
    <?php if ($postedLabel !== ''): ?><p class="bp-posted">Posted on <?= e($postedLabel) ?></p><?php endif; ?>
    <div class="bp-counts">
      <?php foreach ([['views','Views'],['likes','Likes'],['comments','Comments'],['shares','Shares'],['saves','Saves']] as [$f,$label]): ?>
        <div class="bp-count"><span class="bp-count-ic" aria-hidden="true"><?= $hic[$f] ?></span><span class="bp-count-num"><?= ($m[$f] ?? null) === null || $m[$f] === '' ? '—' : e(fmt_headline($m[$f])) ?></span> <span class="bp-sr"><?= $label ?></span></div>
      <?php endforeach; ?>
    </div>
    <?php /* Header counts: compact like the reference (1.4M / 11K / 66 /
         1,234 / 738) — fmt_headline truncates the K values the way
         TikTok does (11,600 -> 11K). */ ?>
  <?php endif; ?>
</div>

<?php if ($edit): ?>
  <div class="bp-tabs" role="tablist" aria-label="Analysis sections">
    <a href="#sec-inspiration">Inspiration</a><a href="#sec-overview">Overview</a><a href="#sec-viewers">Viewers</a><a href="#sec-engagement">Engagement</a>
  </div>
<?php else: ?>
  <div class="bp-tabs" role="tablist" aria-label="Analysis tabs">
    <?php /* Round 19 integration: the tab links carry the active tile
         along (?tile=), so switching tabs does not silently reset the
         chart to views — same preservation as the Save redirect. */ ?>
    <a href="/boards/<?= (int)$board['id'] ?>?tab=inspiration<?= $tile !== 'views' ? '&amp;tile=' . e($tile) : '' ?>" class="<?= $tab === 'inspiration' ? 'on' : '' ?>" role="tab" aria-selected="<?= $tab === 'inspiration' ? 'true' : 'false' ?>" data-tab="inspiration">Inspiration</a>
    <a href="/boards/<?= (int)$board['id'] ?>?tab=overview<?= $tile !== 'views' ? '&amp;tile=' . e($tile) : '' ?>" class="<?= $tab === 'overview' ? 'on' : '' ?>" role="tab" aria-selected="<?= $tab === 'overview' ? 'true' : 'false' ?>" data-tab="overview">Overview</a>
    <a href="/boards/<?= (int)$board['id'] ?>?tab=viewers<?= $tile !== 'views' ? '&amp;tile=' . e($tile) : '' ?>" class="<?= $tab === 'viewers' ? 'on' : '' ?>" role="tab" aria-selected="<?= $tab === 'viewers' ? 'true' : 'false' ?>" data-tab="viewers">Viewers</a>
    <a href="/boards/<?= (int)$board['id'] ?>?tab=engagement<?= $tile !== 'views' ? '&amp;tile=' . e($tile) : '' ?>" class="<?= $tab === 'engagement' ? 'on' : '' ?>" role="tab" aria-selected="<?= $tab === 'engagement' ? 'true' : 'false' ?>" data-tab="engagement">Engagement</a>
  </div>
<?php endif; ?>

<?php
// "Complete your board" hint (view mode only, under the tabs): lists
// exactly which real numbers are still missing, with one button into
// Editor Mode where the user copies them from the second phone. Never
// auto-fills anything; hidden once every section has data, or when
// dismissed (POST /boards/{id}/hint-dismiss, session flag).
if (!$edit):
    $missing = [];
    if ($missingKm) $missing[] = count($missingKm) . ' key metric' . (count($missingKm) > 1 ? 's' : '');
    if (!$sec['series']) $missing[] = 'views chart';
    if (!$sec['retention']) $missing[] = 'retention';
    if (!$sec['traffic']) $missing[] = 'traffic';
    if (!$sec['search']) $missing[] = 'search';
    if (!$hasViewersTab) $missing[] = 'viewers';
    if (!$hasEngagementTab) $missing[] = 'engagement';
    $hintDismissed = !empty($_SESSION['complete_hint_dismissed'][(int)$board['id']]);
    if ($missing && !$hintDismissed):
?>
  <div class="bp-hint">
    <div class="bp-hint-text"><b>Complete your board</b><span>Still missing: <?= e(implode(', ', $missing)) ?> — copy them from your own TikTok Studio record.</span></div>
    <div class="bp-hint-actions">
      <a class="btn btn-primary btn-sm" href="/boards/<?= (int)$board['id'] ?>?mode=edit">Open Editor Mode</a>
      <form method="post" action="/boards/<?= (int)$board['id'] ?>/hint-dismiss"><?= Csrf::field() ?><button class="btn btn-ghost btn-sm" type="submit">Dismiss</button></form>
    </div>
  </div>
<?php endif; ?>
<?php endif; ?>
<?php
// Empty-tab state (view mode): the tab stays, with one clean line and
// a link into Editor Mode — the board structure matches real TikTok
// while staying honest about what is missing.
$emptyTab = function (string $what) use ($board): string {
    return '<div class="bp-card bp-empty"><p><b>No data yet.</b> Add ' . e($what) . ' from your own TikTok Studio record in Editor Mode.</p>'
        . '<a class="btn btn-primary btn-sm" href="/boards/' . (int)$board['id'] . '?mode=edit">Open Editor Mode</a></div>';
};
?>

<?php /* Round 26: ALL FOUR tab sections render in the single board
   page (view mode) — the old per-tab gate made every tab tap a full
   page load (header re-rendered, thumbnail reloaded, browser loading
   line, blue tap flash). Only the active tab is visible; the rest
   carry `hidden` and JS swaps them instantly with no navigation, no
   fetch, no spinner. The header (.bp-head/.bp-hero/.bp-tabs) is
   rendered ONCE, above the sections, and no tab switch touches it.
   Editor Mode keeps all sections visible (anchor-jump tabs,
   unchanged). ?tab= still picks the visible section on first load /
   refresh / deep link. */ ?>
<section id="sec-overview"<?= (!$edit && $tab !== 'overview') ? ' hidden' : '' ?>>
<?php /* No eligibility notice anywhere: the orange "not eligible for
   recommendation" box is NOT analytics — it only appears on some
   videos (copyright / not-eligible cases) and is useless, so it is
   never rendered on any board (user reversal, 2026-12-03). */ ?>

<div class="bp-card bp-km-card">
  <div class="bp-card-head"><h2>Key metrics</h2><span class="bp-info" title="Key metrics">ⓘ</span><?= $edit ? $provBadge(['metrics.views','metrics.likes','metrics.comments','metrics.shares','metrics.saves','metrics.total_play_time_s','metrics.avg_watch_time_s','metrics.watched_full_pct','metrics.new_followers']) : '' ?></div>
  <?php if ($edit): ?>
    <?php /* Editor Mode, in place: the SAME Key metrics card as view
         mode — "Updated on" + date input on the same line, Custom text
         input below, and the SAME 5 tiles with the values as inputs
         INSIDE the tiles. Video duration stays editable below the tiles
         (it has no tile in view mode). */ ?>
    <?php $updatedOnInput = $ev('metrics_updated_on', $board['metrics_updated_on'] ?? ''); ?>
    <p class="bp-sub bp-updated">Updated on <input class="in in-inline" id="ed-updated" name="metrics_updated_on" type="text" inputmode="numeric" autocomplete="off" placeholder="Auto — today" title="YYYY-MM-DD, or M/D/YYYY like 12/2/2026 — empty means today" value="<?= e((string)$updatedOnInput) ?>" aria-label="Updated on"> <button type="button" class="date-pick-btn" data-date-target="metrics_updated_on" aria-label="Choose date">📅</button><input type="date" class="date-native" data-date-source="metrics_updated_on" tabindex="-1" aria-hidden="true"></p>
    <input class="in bp-custom-in" id="ed-custom" name="custom_text" maxlength="500" value="<?= e((string)$ev('custom_text', $board['custom_text'] ?? '')) ?>" placeholder="Custom text (optional)" aria-label="Custom text (optional)">
    <div class="bp-km">
      <div class="bp-km-cell first"><span class="bp-km-label">Video views</span><input class="in ed-tile<?= $t('metrics.views') ?>" name="metrics[views]" type="text" inputmode="decimal" value="<?= e($edVal('views')) ?>" placeholder="0" aria-label="Video views"></div>
      <div class="bp-km-cell"><span class="bp-km-label">Total play time</span><input class="in ed-tile<?= $t('metrics.total_play_time_s') ?>" name="metrics[total_play_time_s]" type="text" value="<?= e($edVal('total_play_time_s')) ?>" placeholder="0h:0m:0s" aria-label="Total play time"></div>
      <div class="bp-km-cell"><span class="bp-km-label">Average watch time</span><input class="in ed-tile<?= $t('metrics.avg_watch_time_s') ?>" name="metrics[avg_watch_time_s]" type="text" value="<?= e($edVal('avg_watch_time_s')) ?>" placeholder="0s" aria-label="Average watch time"></div>
      <div class="bp-km-cell"><span class="bp-km-label">Watched full video</span><input class="in ed-tile<?= $t('metrics.watched_full_pct') ?>" name="metrics[watched_full_pct]" type="text" inputmode="decimal" value="<?= e($edVal('watched_full_pct')) ?>" placeholder="0%" aria-label="Watched full video"></div>
      <div class="bp-km-cell"><span class="bp-km-label">New followers</span><input class="in ed-tile<?= $t('metrics.new_followers') ?>" name="metrics[new_followers]" type="text" inputmode="decimal" value="<?= e($edVal('new_followers')) ?>" placeholder="0" aria-label="New followers"></div>
    </div>
    <div style="margin-top:12px"><label class="fl" for="ed-m-dur">Video duration (seconds)</label>
    <input class="in" id="ed-m-dur" name="metrics[video_duration_s]" type="text" inputmode="decimal" value="<?= e($edVal('video_duration_s')) ?>" placeholder="e.g. 25.7"></div>
  <?php else: ?>
    <?php if ($updatedLabel !== ''): ?><p class="bp-sub bp-updated">Updated on <?= e($updatedLabel) ?>.</p><?php endif; ?>
    <?php if (($board['custom_text'] ?? '') !== ''): ?><p class="bp-sub"><?= e($board['custom_text']) ?></p><?php endif; ?>
    <div class="bp-km">
      <?php /* Round 19: tiles are tappable — tapping one switches the
           chart below to that metric's 7-day trend (?tile=). The blue
           border + tint (class "first") moves to the tapped tile. */ ?>
      <?php $tileVals = [
          'views' => metric_or_na($m['views'] ?? null, fn($v) => fmt_headline($v)),
          'total_play' => metric_or_na($m['total_play_time_s'] ?? null, fn($v) => fmt_play_time($v)),
          'avg_watch' => metric_or_na($m['avg_watch_time_s'] ?? null, fn($v) => fmt_duration($v)),
          'watched_full' => metric_or_na($m['watched_full_pct'] ?? null, fn($v) => rtrim(rtrim(number_format((float)$v, 2), '0'), '.') . '%'),
          'new_followers' => metric_or_na($m['new_followers'] ?? null, fn($v) => fmt_full($v)),
      ]; ?>
      <?php foreach ($trendDefs as $kind => $def): ?>
        <a class="bp-km-cell<?= $tile === $kind ? ' first' : '' ?>" href="/boards/<?= (int)$board['id'] ?>?tab=overview&amp;tile=<?= e($kind) ?>" aria-label="<?= e($def['label']) ?> trend" data-tile="<?= e($kind) ?>"><span class="bp-km-label"><?= e($def['label']) ?></span> <span class="bp-km-val"><?= $tileVals[$kind] ?></span></a>
      <?php endforeach; ?>
    </div>
  <?php endif; ?>
  <?php /* Round 26: the chart block shows ALL FIVE trend series in
       view mode (one container per tile, only the active tile's
       visible) so a tile tap swaps the chart instantly with no page
       load — the old code rendered only the active tile's series.
       A tile with no series renders the same "no trend" line the old
       code showed for the active tile. Editor Mode is unchanged: one
       chart + the trend tables below, driven by the trend pills. */ ?>
  <?php $anyTrend = $sec['series'] || !empty($chartSeries) || !empty(array_filter($board['trends'] ?? [])); ?>
  <?php if ($anyTrend || $edit): ?>
    <?php if ($edit): ?><h3 class="bp-chart-title">Views over time <?= $provBadge(['series.views']) ?></h3><?php endif; ?>
    <?php if ($edit): ?>
      <?= Chart::area($chartSeries, 640, 336, $darkTheme, $tile) ?>
    <?php else: ?>
      <?php foreach ($trendDefs as $kind => $def): $kSeries = $kind === 'views' ? ($board['series'] ?? []) : ($board['trends'][$kind] ?? []); ?>
      <div data-km-chart="<?= e($kind) ?>"<?= $tile === $kind ? '' : ' hidden' ?>>
        <?php if (!empty($kSeries)): ?><?= Chart::area($kSeries, 640, 336, $darkTheme, $kind) ?>
        <?php else: ?><p><span class="na">Not available</span> — no <?= e($def['label']) ?> trend was provided for this board.</p><?php endif; ?>
      </div>
      <?php endforeach; ?>
      <div class="bp-note">Chart shows the data trend during the first 7 days after posting.</div>
    <?php endif; ?>
    <?php if ($edit): ?>
      <div class="row between"><h3 style="margin-top:14px">Data points</h3>
      <button type="button" class="btn btn-ghost btn-sm dp-add" data-table="series">+ Add point</button></div>
      <p class="small">Drag dots to reshape. Edit label (date/time) and views value per point.</p>
      <?= $dpTable('series', array_map(fn($p) => ['label' => $p['label'], 'value' => $p['value']], $board['series']), 'Label (date / hour)', 'Views', 'label', 'value', 'text', BoardService::sectionIsTemporary($src, ['series.views'])) ?>
      <?php /* Round 19: the other four trend series, editable per day
           exactly like the views chart. The chart above previews the
           series picked with the buttons below (views by default). */ ?>
      <div class="row" style="margin-top:18px;gap:8px;flex-wrap:wrap" role="group" aria-label="Trend chart preview">
        <?php foreach ($trendDefs as $kind => $def): ?>
          <button type="button" class="btn <?= $kind === $tile ? 'btn-primary' : 'btn-ghost' ?> btn-sm" data-trend-chart="<?= e($kind) ?>" aria-pressed="<?= $kind === $tile ? 'true' : 'false' ?>"><?= e($def['label']) ?></button>
        <?php endforeach; ?>
      </div>
      <p class="small">Tap a metric above to preview its trend on the chart. Edit each series below — every point stays editable.</p>
      <?php foreach (['total_play' => 'Total play time (hours per day)', 'avg_watch' => 'Average watch time (seconds per day)', 'watched_full' => 'Watched full video (% per day)', 'new_followers' => 'New followers (per day)'] as $kind => $heading): ?>
        <h3 style="margin-top:14px"><?= e($heading) ?> <?= $provBadge(['series.' . $kind]) ?></h3>
        <?= $dpTable('trend_' . $kind, array_map(fn($p) => ['label' => $p['label'], 'value' => $p['value']], $board['trends'][$kind] ?? []), 'Label (date)', $trendDefs[$kind]['unit'], 'label', 'value', 'text', BoardService::sectionIsTemporary($src, ['series.' . $kind])) ?>
        <button type="button" class="btn btn-ghost btn-sm dp-add" data-table="trend_<?= e($kind) ?>">+ Add point</button>
      <?php endforeach; ?>
    <?php endif; ?>
  <?php endif; ?>
</div>

<?php if ($sec['retention'] || $edit): ?>
<div class="bp-card bp-ret-card">
  <div class="bp-card-head"><h2>Retention rate</h2><span class="bp-info" title="Retention rate">ⓘ</span><?= $edit ? $provBadge(['retention','metrics.avg_watched_pct','metrics.most_stopped_at']) : '' ?></div>
  <?php if ($edit): ?>
    <p>On average, viewers watched <input class="in in-inline<?= $t('metrics.avg_watched_pct') ?>" name="metrics[avg_watched_pct]" type="text" inputmode="decimal" style="width:70px" value="<?= e($edVal('avg_watched_pct')) ?>" placeholder="—" aria-label="Average watched percent"> of your video.</p>
    <p>Most viewers stopped watching at <input class="in in-inline<?= $t('metrics.most_stopped_at') ?>" name="metrics[most_stopped_at]" style="width:80px" value="<?= e((string)$ev('metrics.most_stopped_at', $m['most_stopped_at'] ?? '')) ?>" placeholder="0:07" aria-label="Most viewers stopped watching at">.</p>
    <label class="tap-upload tap-upload-video" for="ed-video">Tap to upload video
      <input type="file" id="ed-video" name="video" accept="video/*" hidden>
    </label>
    <span class="tap-upload-name" data-upload-name><?= ($board['video_path'] ?? '') !== '' ? e('Current: ' . basename((string)$board['video_path'])) : '' ?></span>
  <?php else: ?>
    <?php /* Zero-bug loop round 6: the value is NOT wrapped in <b>
         here on purpose. A <b> splits the sentence into three text
         nodes ("watched ", "9%", " of …") and the live page-text
         extraction concatenates inline nodes with no separator, so it
         read "watched9%of" although the source carried literal
         spaces. One text node per sentence keeps the spaces. */ ?>
    <?php if (($m['avg_watched_pct'] ?? null) !== null && ($m['avg_watched_pct'] ?? '') !== ''): ?>
      <p class="bp-lead">On average, viewers watched <?= e($trimPct($m['avg_watched_pct'])) ?> of your video.</p>
    <?php endif; ?>
    <?php if (($m['most_stopped_at'] ?? '') !== ''): ?>
      <p class="bp-sub">Most viewers stopped watching at <?= e($m['most_stopped_at']) ?>. Check out the moment in your video where most viewers lost interest.</p>
    <?php endif; ?>
  <?php endif; ?>
  <?= $preview() ?>
  <?php if ((!empty($board['retention']) && $duration !== null) || $edit): ?>
    <?= Chart::pctCurve($board['retention'], (float)($duration ?? 0), 'retention', 640, 166, $darkTheme) ?>
    <?php if (!$edit): ?>
    <div class="bp-scrub">
      <input type="range" class="bp-range" data-scrub="retention" min="0" max="<?= e((string)$duration) ?>" step="0.1" value="0"
        data-points='<?= e(json_encode($board['retention'])) ?>' aria-label="Scrub retention">
      <div class="bp-scrub-labels"><span data-scrub-read="retention"><?= e(fmt_mmss2(0)) ?> (<?= e($trimPct($board['retention'][0]['pct'])) ?>)</span> <span><?= e(fmt_mmss2($duration)) ?></span></div>
    </div>
    <?php endif; ?>
  <?php elseif (!$edit): ?>
    <p><span class="na"><?= e(na()) ?></span> — no retention curve was provided for this board.</p>
  <?php endif; ?>
  <?php if ($edit): ?>
    <div class="row between"><h3 style="margin-top:14px">Retention data points</h3>
    <button type="button" class="btn btn-ghost btn-sm" data-autograph="retention">Auto graph</button></div>
    <p class="small">Drag dots to reshape. Double-tap chart to add a point, double-tap a dot to delete. Auto graph builds a starter curve from the average-watched % you entered above — drag it to match your real curve.</p>
    <?= $dpTable('retention', $board['retention'], 'Time (s)', '% watching', 't', 'pct', 'text', BoardService::sectionIsTemporary($src, ['retention'])) ?>
    <button type="button" class="btn btn-ghost btn-sm dp-add" data-table="retention">+ Add point</button>
  <?php endif; ?>
</div>
<?php endif; ?>

<?php if ($sec['traffic'] || $edit): ?>
<div class="bp-card bp-traf-card">
  <div class="bp-card-head"><h2>Traffic sources</h2><span class="bp-info" title="Traffic sources">ⓘ</span><?= $edit ? $provBadge(['audience.traffic']) : '' ?></div>
  <?php if (!empty($aud['traffic'])): ?><?= Chart::bars($aud['traffic'], false, true) ?>
  <?php elseif (!$edit): ?><p><span class="na"><?= e(na()) ?></span></p><?php endif; ?>
  <?php if ($edit): ?>
    <?= $audEditor('traffic', $aud['traffic'] ?? [], [['label' => 'Search', 'pct' => ''], ['label' => 'For You', 'pct' => ''], ['label' => 'Other', 'pct' => ''], ['label' => 'Personal profile', 'pct' => ''], ['label' => 'Sound', 'pct' => ''], ['label' => 'Following', 'pct' => '']], BoardService::sectionIsTemporary($src, ['audience.traffic']), false) ?>
  <?php endif; ?>
</div>
<?php endif; ?>

<?php if ($sec['search'] || $edit): ?>
<div class="bp-card bp-search-card">
  <div class="bp-card-head"><h2>Search queries</h2><span class="bp-info" title="Search queries">ⓘ</span><?= $edit ? $provBadge(['search']) : '' ?></div>
  <?php if (!empty($board['search'])): ?><?= Chart::bars($board['search'], false, true) ?>
  <?php elseif (!$edit): ?><p class="bp-sub">Each search query has low traffic at the moment. <span class="na"><?= e(na()) ?></span></p><?php endif; ?>
  <?php if ($edit): ?>
    <?= $dpTable('search', $board['search'], 'Query', '%', 'label', 'pct', 'text', BoardService::sectionIsTemporary($src, ['search']), false) ?>
    <button type="button" class="btn btn-ghost btn-sm dp-add" data-table="search">+ Add query</button>
  <?php endif; ?>
</div>
<?php endif; ?>

<?php /* No bottom summary cards: real TikTok goes straight from Search
   queries to "Want more traffic?" — Watched-full / Average-watch-time
   already live inside the Key metrics card. The two cards here were
   copied from the friend's board, not from real TikTok. */ ?>
<?php if (!$edit): ?>
<div class="bp-card bp-link-card bp-want-card">
  <div><h2>Want more traffic?</h2><p class="bp-sub">Use Promote to grow your audience.</p></div><span class="bp-chev" aria-hidden="true">›</span>
</div>
<div class="bp-card bp-link-card bp-view-card">
  <?php /* Round 19 (GAP 11): each sibling thumbnail links to ITS OWN
       board — the title still links to the archive. (The old markup
       wrapped everything in one link to /boards, so tapping a
       thumbnail went to the archive, not the sibling.) */ ?>
  <a class="bp-link-text" href="/boards">View data for other posts</a>
  <span class="bp-others">
    <?php foreach ($siblings as $s): ?>
      <?php $sThumb = thumb_src($s['thumbnail_path'] ?? ''); ?>
      <a href="/boards/<?= (int)$s['id'] ?>" aria-label="<?= e(trim((string)($s['title'] ?? '')) !== '' ? 'View data for ' . $s['title'] : 'View data for another post') ?>">
        <?php if ($sThumb !== ''): ?><img class="bp-other-thumb" src="<?= e($sThumb) ?>" alt="">
        <?php else: ?><span class="bp-other-thumb bp-other-ph">▶</span><?php endif; ?>
      </a>
    <?php endforeach; ?>
    <?php if (!$siblings): ?><span class="bp-chev" aria-hidden="true">›</span><?php endif; ?>
  </span>
</div>
<?php endif; ?>
</section>

<section id="sec-viewers"<?= (!$edit && $tab !== 'viewers') ? ' hidden' : '' ?>>
<?php if (!$edit && !$hasViewersTab): ?><?= $emptyTab('viewer data') ?><?php endif; ?>
<?php if ($sec['total_viewers'] || $edit): ?>
<div class="bp-card bp-tv-card">
  <div class="bp-card-head"><h2>Total viewers</h2><span class="bp-info" title="Total viewers">ⓘ</span><?= $edit ? $provBadge(['metrics.total_viewers']) : '' ?></div>
  <?php if (($m['total_viewers'] ?? null) !== null && ($m['total_viewers'] ?? '') !== ''): ?>
    <div class="bp-big"><?= e(fmt_num($m['total_viewers'])) ?></div>
    <?php if (($m['total_viewers_delta'] ?? null) !== null && ($m['total_viewers_delta'] ?? '') !== ''): ?>
      <?php /* Round 6: the delta is ONE text node inside .bp-delta-txt
           (same reason as the retention sentences — a <b> around the
           value + a span around the label read as "+1.5K(vs 1d ago)"
           in the live page text). The editor live preview mirrors into
           .bp-delta-txt; see app.js refreshPreviews. */
      /* Round 27: the growth line is conditional on the real data —
           positive keeps the blue ↑ + blue text, zero is grey text
           with NO arrow (real TikTok shows "+0 (vs 1d ago)" bare),
           negative gets ↓ + red text. The stored label "vs 1 day
           ago" (old fetch) renders as real TikTok's "vs 1d ago";
           stored data is NOT changed. fmt_axis has no K-form for
           negatives, so the magnitude is formatted from abs(). */ ?>
      <?php $deltaVal = (float)$m['total_viewers_delta'];
      $deltaLabel = (string)($m['total_viewers_delta_label'] ?? 'vs 1d ago');
      if ($deltaLabel === 'vs 1 day ago') $deltaLabel = 'vs 1d ago';
      $deltaSign = $deltaVal > 0 ? '+' : ($deltaVal < 0 ? '-' : '+');
      $deltaCls = $deltaVal > 0 ? '' : ($deltaVal < 0 ? ' bp-delta-neg' : ' bp-delta-zero'); ?>
      <p class="bp-delta<?= $deltaCls ?>"><?php if ($deltaVal != 0): ?><span class="bp-delta-ic" aria-hidden="true"><?= $deltaVal > 0 ? '↑' : '↓' ?></span> <?php endif; ?><span class="bp-delta-txt"><?= $deltaSign ?><?= e(fmt_axis(abs($deltaVal))) ?> (<?= e($deltaLabel) ?>)</span></p>
    <?php endif; ?>
  <?php elseif (!$edit): ?><p><span class="na"><?= e(na()) ?></span></p><?php endif; ?>
  <?php if ($edit): ?>
    <div class="grid2">
      <div><label class="fl" for="ed-tv">Total viewers</label><input class="in<?= $t('metrics.total_viewers') ?>" id="ed-tv" name="metrics[total_viewers]" type="text" inputmode="decimal" value="<?= e($fmtN($ev('metrics.total_viewers', $m['total_viewers'] ?? null))) ?>"></div>
      <div><label class="fl" for="ed-tvd">Change (vs 1d ago)</label><input class="in<?= $t('metrics.total_viewers_delta') ?>" id="ed-tvd" name="metrics[total_viewers_delta]" type="text" inputmode="decimal" value="<?= e($fmtN($ev('metrics.total_viewers_delta', $m['total_viewers_delta'] ?? null))) ?>"></div>
      <div><label class="fl" for="ed-tvdl">Change label</label><input class="in" id="ed-tvdl" name="metrics[total_viewers_delta_label]" maxlength="40" value="<?= e((string)$ev('metrics.total_viewers_delta_label', $m['total_viewers_delta_label'] ?? 'vs 1d ago')) ?>"></div>
    </div>
  <?php endif; ?>
</div>
<?php endif; ?>

<?php if ($sec['viewer_types'] || $edit): ?>
<div class="bp-card bp-vt-card">
  <div class="bp-card-head"><h2>Viewer types</h2><span class="bp-info" title="Viewer types">ⓘ</span><?= $edit ? $provBadge(['audience.viewer_type']) : '' ?></div>
  <?php
    $vt = $aud['viewer_type'] ?? [];
    $pick = fn($a, $b) => array_values(array_filter($vt, fn($r) => in_array($r['label'], [$a, $b], true)));
    $hasVt = !empty($vt);
  ?>
  <?php if ($hasVt): foreach ([['New viewers', 'Returning viewers'], ['Non-followers', 'Followers']] as [$a, $b]): $rows = $pick($a, $b); if ($rows): ?>
    <div class="bp-seg">
      <div class="bp-seg-head"><span><?= e($trimPct($rows[0]['pct'])) ?></span> <span><?= count($rows) > 1 ? e($trimPct($rows[1]['pct'])) : '' ?></span></div>
      <div class="bp-seg-bar"><span class="bp-seg-a" style="width:<?= e((string)max(0, min(100, (float)$rows[0]['pct']))) ?>%"></span><?php if (count($rows) > 1): ?><span class="bp-seg-b" style="width:<?= e((string)max(0, min(100, (float)$rows[1]['pct']))) ?>%"></span><?php endif; ?></div>
      <div class="bp-seg-labels"><span><?= e($rows[0]['label']) ?></span> <span><?= count($rows) > 1 ? e($rows[1]['label']) : '' ?></span></div>
      <?php // The pcts sit in the head row above their labels, so the
        // page text would read "83% 17% New viewers Returning viewers"
        // with no label/value pairing — this visually-hidden line pairs
        // each label with its value for screen readers and text
        // extraction, without changing the visible layout. ?>
      <span class="sr-only"><?= e($rows[0]['label']) ?> <?= e($trimPct($rows[0]['pct'])) ?><?= count($rows) > 1 ? ', ' . e($rows[1]['label']) . ' ' . e($trimPct($rows[1]['pct'])) : '' ?></span>
    </div>
  <?php endif; endforeach; elseif (!$edit): ?><p><span class="na"><?= e(na()) ?></span></p><?php endif; ?>
  <?php if ($edit): ?>
    <?= $audEditor('viewer_type', $vt, [['label' => 'New viewers', 'pct' => ''], ['label' => 'Returning viewers', 'pct' => ''], ['label' => 'Non-followers', 'pct' => ''], ['label' => 'Followers', 'pct' => '']], BoardService::sectionIsTemporary($src, ['audience.viewer_type'])) ?>
  <?php endif; ?>
</div>
<?php endif; ?>

<?php if ($sec['gender'] || $edit): ?>
<div class="bp-card bp-gender-card">
  <div class="bp-card-head"><h2>Gender</h2><?= $edit ? $provBadge(['audience.gender']) : '' ?></div>
  <?php if (!empty($aud['gender'])): ?>
    <div class="bp-donut-wrap"><?= Chart::donut($aud['gender'], $darkTheme) ?></div>
    <?php foreach ($aud['gender'] as $i => $r): ?>
      <?php /* Round 27: real TikTok's legend is flex space-between —
           LEFT: dot + name, RIGHT: percentage (Other adds a grey
           chevron). The single space between the left group and the
           pct span is load-bearing for text extraction: text_of()
           (verify-board-render.sh) strips tags and collapses
           whitespace, so "Male 37%" must read with exactly one space
           and never glued ("Male37%") — the Round 6 rule survives
           the restructure. The space is a whitespace-only text node
           inside a flex row, so it renders nothing visually. */ ?>
      <?php /* Round 19: the sheet button keys off ROW POSITION (the
           third gender row), not the label text — under the no-lock
           rule the user may rename "Other" and the sheet must still
           open. Title is "Others" (real TikTok), not "Other". */ ?>
      <?php if ($i === 2): ?>
        <button type="button" class="bp-legend-btn" data-sheet-open="gender-other" data-sheet-title="Others"><span class="bp-legend-left"><span class="dot" style="background:<?= e($genderColors[2]) ?>"></span><span class="bp-legend-name bp-legend-txt"><?= e($r['label']) ?></span></span> <span class="bp-legend-right"><span class="bp-legend-pct bp-legend-txt"><?= e($trimPct($r['pct'])) ?></span> <span class="bp-legend-chev" aria-hidden="true">›</span></span></button>
      <?php else: ?>
        <div class="bp-legend-row"><span class="bp-legend-left"><span class="dot" style="background:<?= e($genderColors[$i % 4]) ?>"></span><span class="bp-legend-name bp-legend-txt"><?= e($r['label']) ?></span></span> <span class="bp-legend-pct bp-legend-txt"><?= e($trimPct($r['pct'])) ?></span></div>
      <?php endif; ?>
    <?php endforeach; ?>
  <?php elseif (!$edit): ?><p><span class="na"><?= e(na()) ?></span></p><?php endif; ?>
  <?php if ($edit): ?>
    <?= $audEditor('gender', $aud['gender'] ?? [], [['label' => 'Male', 'pct' => ''], ['label' => 'Female', 'pct' => ''], ['label' => 'Other', 'pct' => '']], BoardService::sectionIsTemporary($src, ['audience.gender'])) ?>
  <?php endif; ?>
</div>
<?php endif; ?>

<?php if ($sec['age'] || $edit): ?>
<div class="bp-card bp-age-card">
  <div class="bp-card-head"><h2>Age</h2><?= $edit ? $provBadge(['audience.age']) : '' ?></div>
  <?php if (!empty($aud['age'])): ?><?= Chart::bars(array_map(fn($r) => ['label' => fmt_age_label((string)$r['label']), 'pct' => $r['pct']], $aud['age']), true) ?>
  <?php elseif (!$edit): ?><p><span class="na"><?= e(na()) ?></span></p><?php endif; ?>
  <?php if ($edit): ?>
    <?= $audEditor('age', $aud['age'] ?? [], [['label' => '18 - 24', 'pct' => ''], ['label' => '25 - 34', 'pct' => ''], ['label' => '35 - 44', 'pct' => ''], ['label' => '45 - 54', 'pct' => ''], ['label' => '55+', 'pct' => '']], BoardService::sectionIsTemporary($src, ['audience.age'])) ?>
    <?php /* Round 19 Age total: live running total of the five age
         buckets (JS updates it as he types). Display only — no bucket
         is ever auto-adjusted; on Save the existing group-total
         warning fires if the five do not sum to ~100%. */ ?>
    <div class="small" data-age-total>Age total: —</div>
  <?php endif; ?>
</div>
<?php endif; ?>

<?php if ($sec['locations'] || $edit): ?>
<div class="bp-card bp-loc-card">
  <div class="bp-card-head"><h2>Locations</h2><span class="bp-info" title="Locations">ⓘ</span><?= $edit ? $provBadge(['audience.location','locations.children']) : '' ?></div>
  <?php if (!empty($locRows)): ?>
    <?php foreach ($locRows as $loc): $isOther = strtolower(trim((string)$loc['label'])) === 'other'; $hasCities = !empty($childrenFor($loc['label'])); $slugLoc = $slug($loc['label']); $rowSheet = $isOther ? 'others' : ($hasCities ? 'loc-' . $slugLoc : ''); $rowSheetTitle = $isOther ? 'Others' : (string)$loc['label']; ?>
    <div class="bp-loc">
      <div class="bp-loc-head"<?= $rowSheet !== '' ? ' data-sheet-open="' . e($rowSheet) . '" data-sheet-title="' . e($rowSheetTitle) . '"' : '' ?>><span><?= e($loc['label']) ?></span> <?php if ($isOther): ?><button type="button" class="bp-loc-open" data-sheet-open="others" data-sheet-title="Others"><b><?= e(number_format((float)$loc['pct'], 1)) ?>%</b> <span class="bp-chev" aria-hidden="true">›</span></button><?php elseif ($hasCities): ?><button type="button" class="bp-loc-open" data-sheet-open="loc-<?= e($slugLoc) ?>" data-sheet-title="<?= e($loc['label']) ?>"><b><?= e(number_format((float)$loc['pct'], 1)) ?>%</b> <span class="bp-chev" aria-hidden="true">›</span></button><?php else: ?><b><?= e(number_format((float)$loc['pct'], 1)) ?>%</b><?php endif; ?></div>
      <div class="bar-track"><div class="bar-fill" style="width:<?= e((string)max(0, min(100, (float)$loc['pct']))) ?>%"></div></div>
    </div>
    <?php endforeach; ?>
  <?php elseif (!$edit): ?><p><span class="na"><?= e(na()) ?></span></p><?php endif; ?>
  <?php if ($edit): ?>
    <?= $audEditor('location', $aud['location'] ?? [], [], BoardService::sectionIsTemporary($src, ['audience.location']), false) ?>
    <h3 style="margin-top:14px">City drill-down (country → cities)</h3>
    <?php
      $crows = [];
      if ($old) { $crows = $old['children'] ?? []; }
      else { foreach ($board['children'] as $par => $list) foreach ($list as $c) $crows[] = ['parent' => $par, 'label' => $c['label'], 'pct' => $c['pct']]; }
      // REMAINING 3: no blank row for an empty drill-down (same ghost
      // row as top words) — "+ Add country" rebuilds a blank group.
      // Round 19 (GAP 15): cities are grouped UNDER their country —
      // country name + % first, then that country's cities. The group
      // heading input is un-named (display/sync only); each city row
      // carries its parent in a hidden input, so the posted shape
      // (children[parent/label/pct][]) is unchanged.
      $cityGroups = [];
      foreach ($crows as $c) {
          $par = (string)($c['parent'] ?? '');
          if (!isset($cityGroups[$par])) $cityGroups[$par] = [];
          $cityGroups[$par][] = $c;
      }
      // No blank group for an empty drill-down (REMAINING 3: the old
      // flat table rendered zero rows when empty — "+ Add country"
      // rebuilds a blank group when needed).
      $locPctByName = [];
      foreach ($aud['location'] ?? [] as $lr) $locPctByName[$normLoc($lr['label'] ?? '')] = $lr['pct'] ?? null;
    ?>
    <div class="city-groups dp-group" data-kind="children" data-names="children[parent][],children[label][],children[pct][]">
      <?php foreach ($cityGroups as $par => $cities): ?>
      <div class="city-group">
        <div class="city-group-head">
          <input class="in city-parent" value="<?= e($par) ?>" placeholder="Country" aria-label="Country">
          <?php $lp = $locPctByName[$normLoc($par)] ?? null; if ($lp !== null && $lp !== ''): ?><span class="city-group-pct"><?= e($trimPct($lp)) ?></span><?php endif; ?>
          <button type="button" class="btn btn-ghost btn-sm city-add">+ Add city</button>
        </div>
        <?php foreach ($cities as $c): ?>
        <div class="city-row">
          <input type="hidden" class="city-parent-hidden" name="children[parent][]" value="<?= e((string)($c['parent'] ?? '')) ?>">
          <input class="in" name="children[label][]" value="<?= e((string)($c['label'] ?? '')) ?>" placeholder="City" aria-label="City">
          <input class="in<?= BoardService::sectionIsTemporary($src, ['locations.children']) ? ' ed-temp' : '' ?>" name="children[pct][]" type="text" inputmode="decimal" value="<?= e($fmtN($c['pct'] ?? null)) ?>" placeholder="%" aria-label="City share %">
          <button type="button" class="city-del" title="Delete city">✕</button>
        </div>
        <?php endforeach; ?>
      </div>
      <?php endforeach; ?>
      <button type="button" class="btn btn-ghost btn-sm" data-city-add-group>+ Add country</button>
    </div>
  <?php endif; ?>
</div>
<?php endif; ?>
</section>

<section id="sec-engagement"<?= (!$edit && $tab !== 'engagement') ? ' hidden' : '' ?>>
<?php if (!$edit && !$hasEngagementTab): ?><?= $emptyTab('engagement data') ?><?php endif; ?>
<?php /* Top words always renders on the Engagement tab (the reference
     always shows the card; empty state is the "not ready yet" text). */ ?>
<div class="bp-card bp-eng-card">
  <div class="bp-card-head"><h2>Top words used in comments</h2><span class="bp-info" title="Top words used in comments">ⓘ</span><?= $edit ? $provBadge(['top_words']) : '' ?></div>
  <?php if (!empty($board['words'])): ?>
    <div class="table-wrap"><table class="tbl bp-words-view"><thead><tr><th>Word</th><th>Count</th></tr></thead><tbody>
      <?php foreach ($board['words'] as $w): ?><tr><td><?= e($w['word']) ?></td><td><?= e((string)$w['cnt']) ?></td></tr><?php endforeach; ?>
    </tbody></table></div>
  <?php else: ?><p class="bp-sub">Top word insights are not ready yet. Please check back later.</p><?php endif; ?>
  <?php if ($edit): ?>
    <div class="row between"><h3 style="margin-top:14px">Top words</h3>
    <button type="button" class="btn btn-addword dp-add" data-table="words" title="Add a word">+</button></div>
    <?= $dpTable('words', $board['words'], 'Word', 'Count', 'word', 'cnt', 'text', BoardService::sectionIsTemporary($src, ['top_words'])) ?>
  <?php endif; ?>
</div>

<?php if ($sec['likes'] || $edit): ?>
<div class="bp-card bp-eng-card bp-likes-card">
  <div class="bp-card-head"><h2>Likes</h2><span class="bp-info" title="Likes">ⓘ</span><?= $edit ? $provBadge(['engagement.likes','metrics.most_liked_at']) : '' ?></div>
  <?php if ($edit): ?>
    <p>Most viewers liked this video at <input class="in in-inline<?= $t('metrics.most_liked_at') ?>" name="metrics[most_liked_at]" style="width:80px" value="<?= e((string)$ev('metrics.most_liked_at', $m['most_liked_at'] ?? '')) ?>" placeholder="0:26" aria-label="Most viewers liked this video at">.</p>
  <?php elseif (($m['most_liked_at'] ?? '') !== ''): ?>
    <p class="bp-sub">Most viewers liked this video at <?= e($m['most_liked_at']) ?>. Check out the moment where most viewers liked your video.</p>
  <?php endif; ?>
  <?= $preview() ?>
  <?php if ((!empty($board['engagement']['likes']) && $duration !== null) || $edit): ?>
    <?= Chart::pctCurve($board['engagement']['likes'], (float)($duration ?? 0), 'likes', 640, 166, $darkTheme) ?>
    <?php if (!$edit): ?>
    <div class="bp-scrub">
      <input type="range" class="bp-range" data-scrub="likes" min="0" max="<?= e((string)$duration) ?>" step="0.1" value="0"
        data-points='<?= e(json_encode($board['engagement']['likes'])) ?>' aria-label="Scrub likes">
      <div class="bp-scrub-labels"><span data-scrub-read="likes"><?= e(fmt_mmss2(0)) ?> (<?= e($trimPct($board['engagement']['likes'][0]['pct'])) ?>)</span> <span><?= e(fmt_mmss2($duration)) ?></span></div>
    </div>
    <?php endif; ?>
  <?php elseif (!$edit): ?><p><span class="na"><?= e(na()) ?></span> — no likes-timing data was provided for this board.</p><?php endif; ?>
  <?php if ($edit): ?>
    <div class="row between"><h3 style="margin-top:14px">Likes-timing data points</h3>
    <button type="button" class="btn btn-ghost btn-sm" data-autograph="likes">Auto graph</button></div>
    <p class="small">Drag dots to reshape. Double-tap chart to add a point, double-tap a dot to delete. Auto graph builds a starter curve peaking at the “most liked” time you entered above.</p>
    <?= $dpTable('likes_series', $board['engagement']['likes'], 'Time (s)', '% of likes', 't', 'pct', 'text', BoardService::sectionIsTemporary($src, ['engagement.likes'])) ?>
    <button type="button" class="btn btn-ghost btn-sm dp-add" data-table="likes_series">+ Add point</button>
  <?php endif; ?>
</div>
<?php endif; ?>

<?php /* No Shares card in view mode: real TikTok's Engagement tab has
   only Top words + Likes. Shares timing stays editable/stored in
   Editor Mode when the user enters real values, but never renders a
   card on the board. */ ?>
<?php if ($edit): ?>
<div class="bp-card">
  <div class="bp-card-head"><h2>Shares</h2><?= $edit ? $provBadge(['engagement.shares']) : '' ?></div>
  <?php if ((!empty($board['engagement']['shares']) && $duration !== null) || $edit): ?>
    <?= Chart::pctCurve($board['engagement']['shares'], (float)($duration ?? 0), 'shares', 640, 166, $darkTheme) ?>
    <?php if (!$edit): ?><div class="bp-scrub-labels"><span><?= e(fmt_mmss2(0)) ?></span> <span><?= e(fmt_mmss2($duration)) ?></span></div><?php endif; ?>
  <?php elseif (!$edit): ?><p><span class="na"><?= e(na()) ?></span></p><?php endif; ?>
  <?php if ($edit): ?>
    <?= $dpTable('shares_series', $board['engagement']['shares'], 'Time (s)', '% of shares', 't', 'pct', 'text', BoardService::sectionIsTemporary($src, ['engagement.shares'])) ?>
    <button type="button" class="btn btn-ghost btn-sm dp-add" data-table="shares_series">+ Add point</button>
  <?php endif; ?>
</div>
<?php endif; ?>
</section>

<section id="sec-inspiration"<?= (!$edit && $tab !== 'inspiration') ? ' hidden' : '' ?>>
<?php /* Round 19 — Creation Inspiration (real TikTok Inspiration tab):
   heading + subtitle + pill row + "Post videos like these…" note +
   ranked list (rank badge, title, author, likes). Manual entry only:
   trending posts are not fetchable from the video. Rows are editable
   in Editor Mode + the Create form; empty boards show placeholder
   rows (Draft) until the user enters real posts. Thumbnails are NOT
   implemented (no upload flow for them yet) — the list renders
   without them; see the round-19 report. */ ?>
<div class="bp-card">
  <div class="bp-card-head"><h2>Creation Inspiration</h2><?= $edit ? $provBadge(['inspiration']) : '' ?></div>
  <p class="bp-sub">Discover your next big idea!</p>
  <div class="seg" role="tablist" aria-label="Inspiration lists">
    <button type="button" class="on" data-insp-pill="trending">Trending posts</button>
    <button type="button" data-insp-pill="similar">Similar posts</button>
    <button type="button" data-insp-pill="followers">Followers view</button>
  </div>
  <p class="bp-sub">Post videos like these for possible virality.</p>
  <?php $insp = $board['inspiration'] ?? []; ?>
  <?php if (!empty($insp)): ?>
    <div class="bp-insp-list">
      <?php foreach ($insp as $i => $post): ?>
        <div class="bp-insp-row"><span class="bp-insp-rank"><?= $i + 1 ?></span>
          <span class="bp-insp-main"><span class="bp-insp-title"><?= e($post['title']) ?></span>
          <?php if (($post['author'] ?? '') !== ''): ?><span class="bp-insp-author"><?= e($post['author']) ?></span><?php endif; ?></span>
          <?php if (($post['likes'] ?? null) !== null): ?><span class="bp-insp-likes">♥ <?= e(fmt_headline($post['likes'])) ?></span><?php endif; ?>
        </div>
      <?php endforeach; ?>
    </div>
  <?php elseif (!$edit): ?><p><span class="na"><?= e(na()) ?></span> — no trending posts were entered for this board.</p><?php endif; ?>
  <?php if ($edit): ?>
    <h3 style="margin-top:14px">Trending posts</h3>
    <p class="small">Rank is the row order — move rows up/down to re-rank. Enter real trending posts from TikTok Studio; the list shows the same order.</p>
    <?php
      $irows = $old ? ($old['inspiration'] ?? []) : $insp;
    ?>
    <div class="table-wrap"><table class="tbl dp-table dp-group" data-kind="inspiration" data-names="inspiration[title][],inspiration[author][],inspiration[likes][]"><thead><tr><th>Title</th><th>Author</th><th>Likes</th><th></th></tr></thead><tbody>
      <?php foreach ($irows as $r): ?><tr>
        <td><input class="in" name="inspiration[title][]" value="<?= e((string)($r['title'] ?? '')) ?>"></td>
        <td><input class="in" name="inspiration[author][]" value="<?= e((string)($r['author'] ?? '')) ?>"></td>
        <td><input class="in<?= BoardService::sectionIsTemporary($src, ['inspiration']) ? ' ed-temp' : '' ?>" name="inspiration[likes][]" type="text" inputmode="decimal" value="<?= e($fmtN($r['likes'] ?? null)) ?>"></td>
        <td><button type="button" class="row-up" title="Move post up" style="border:none;background:none;cursor:pointer;font-size:14px;padding:0 2px">↑</button><button type="button" class="row-down" title="Move post down" style="border:none;background:none;cursor:pointer;font-size:14px;padding:0 2px">↓</button><button type="button" class="btn-icon dp-del" title="Delete post">✕</button></td>
      </tr><?php endforeach; ?>
    </tbody></table></div>
    <button type="button" class="btn btn-ghost btn-sm dp-add" data-table="inspiration">+ Add post</button>
  <?php endif; ?>
</div>
<div class="bp-card">
  <div class="bp-card-head"><h2>Inspiration &amp; notes</h2><?= $edit ? $provBadge([]) : '' ?></div>
  <?php if ($edit): ?>
    <label class="fl" for="ed-desc">Notes</label>
    <textarea class="in" id="ed-desc" name="description" rows="4"><?= e((string)$ev('description', $board['description'])) ?></textarea>
  <?php elseif (($board['title'] ?? '') !== '' || $board['description'] !== ''): ?>
    <?php /* Zero-bug loop round 6: the video caption (stored title)
         renders here on EVERY load, from the database. Before this,
         the caption showed only on the post-fetch review screen
         (.review-title, fed by $_SESSION['fetch_review']) and in the
         browser tab title — a fresh load of the board showed nothing
         but "No notes yet". A plain paragraph, never a heading: the
         board title is never rendered as a heading. */ ?>
    <?php if (($board['title'] ?? '') !== ''): ?><p class="bp-sub"><?= e($board['title']) ?></p><?php endif; ?>
    <?php if ($board['description'] !== ''): ?><p class="bp-sub"><?= e($board['description']) ?></p><?php endif; ?>
  <?php else: ?>
    <p><span class="na">No notes yet for this board.</span></p>
  <?php endif; ?>
  <?php
    // Display safety net: a board created before the period-span fix
    // stores end = start; derive the span from the chart at render time
    // so Inspiration never shows a same-day range for a multi-day chart.
    $pEnd = $board['period_end'] ?? null;
    if (($pEnd === null || $pEnd === ($board['period_start'] ?? null)) && !empty($board['series'])) {
        $pEnd = BoardService::computePeriodEnd($board['period_start'] ?? null, $board['series']);
    }
  ?>
  <p class="small">Period: <?= e(fmt_period($board['period_start'] ?? null, $pEnd ?? null)) ?> · Source: <?= e(source_label($board['source_type'], $board['source_label'])) ?></p>
  <?php if ($board['video_url'] !== ''): ?><p><a href="<?= e($board['video_url']) ?>" target="_blank" rel="noopener">Open the video ↗</a></p><?php endif; ?>
  <p><a href="/boards">View data for other posts →</a></p>
</div>
</section>

<?php if ($edit): ?>
</form>
<?php endif; ?>

<?php /* No source footer on the board: real TikTok has no such line.
   Provenance stays visible only in the Inspiration tab's
   "Inspiration & notes" card. */ ?>

<?php
// Bottom sheets (locations drill-down, Others, gender Other). Panels are
// pre-rendered; JS only shows the right one. Only rendered when used.
$sheetPanels = '';
$hasCitiesOther = false;
foreach ($locRows as $loc) {
    if (!empty($childrenFor($loc['label']))) {
        // City rows: the "Other" row inside a country sheet opens the
        // cities-level Others sheet ("didn't rank within the top 5"),
        // exactly like the countries-level Other opens the top-10 one.
        $cityRows = '';
        // Cities sort by share, descending — "Other" always last
        // however big it is (real TikTok: Other 81.0% is the last row,
        // after New York 1.4%, not 4th).
        foreach (sort_rows_desc($childrenFor($loc['label']), true) as $c) {
            $pct = max(0, min(100, (float)($c['pct'] ?? 0)));
            $isCityOther = strtolower(trim((string)($c['label'] ?? ''))) === 'other';
            if ($isCityOther) $hasCitiesOther = true;
            $head = $isCityOther
                ? '<button type="button" class="bp-loc-open" data-sheet-open="others-cities" data-sheet-title="Others"><b>' . e(number_format($pct, 1)) . '%</b> <span class="bp-chev" aria-hidden="true">›</span></button>'
                : '<b>' . e(number_format($pct, 1)) . '%</b>';
            $cityRows .= '<div class="bar-row"><div class="bar-head"' . ($isCityOther ? ' data-sheet-open="others-cities" data-sheet-title="Others"' : '') . '><span>' . e($c['label']) . '</span> ' . $head . '</div>'
                . '<div class="bar-track"><div class="bar-fill" style="width:' . $pct . '%"></div></div></div>';
        }
        $sheetPanels .= '<div class="bp-sheet-panel" data-panel="loc-' . e($slug($loc['label'])) . '" hidden>' . $cityRows . '</div>';
    }
}
if ($hasCitiesOther) {
    $sheetPanels .= '<div class="bp-sheet-panel" data-panel="others-cities" hidden><p class="bp-sheet-text">Others refer to viewers whose locations weren\'t accessible or didn\'t rank within the top 5.</p></div>';
}
if (!empty($locRows)) {
    $sheetPanels .= '<div class="bp-sheet-panel" data-panel="others" hidden><p class="bp-sheet-text">Others refer to viewers whose locations weren\'t accessible or didn\'t rank within the top 10.</p></div>';
}
if ($hasGenderOther) {
    $sheetPanels .= '<div class="bp-sheet-panel" data-panel="gender-other" hidden><p class="bp-sheet-text">Others refer to viewers whose genders weren\'t accessible.</p></div>';
}
?>
<?php if ($sheetPanels !== ''): ?>
<?php /* Round 29 (Parts B/D) — the sheet is a STACK, not one panel:
   JS builds one layer (own backdrop + own card) per open() call and
   moves that panel out of this store into the layer; closing the top
   layer moves its panel back here. So a cities sheet stays open
   (dimmed by the new layer's backdrop) underneath an Others sheet,
   and closing the top sheet reveals it intact. The store itself is
   never rendered; each panel keeps its own hidden attribute until
   it is moved into a layer. */ ?>
<div class="bp-sheet" id="bp-sheet" hidden>
  <div class="bp-sheet-store" hidden><?= $sheetPanels ?></div>
</div>
<?php endif; ?>
</div>
