<?php
// Phase 2 — Video analysis board detail.
// Light board page, Insight Studio branding (no TikTok logo, never an
// official TikTok record — the source label is always shown). Reference:
// the user's own TikTok Studio video analysis, used as information
// hierarchy only. View mode: tabs Inspiration / Overview / Viewers /
// Engagement, charts from stored series only, missing data = "Not
// available from this data source".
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
$tab = $tab ?? 'overview';
$mode = $mode ?? 'view';
$edit = ($mode === 'edit' && Auth::canEdit());
$errors = $errors ?? [];
$old = $oldInput ?? null; // editor input to re-populate after a validation failure
$duration = isset($m['video_duration_s']) && $m['video_duration_s'] !== null ? (float)$m['video_duration_s'] : null;
$posted = $board['period_start'] ?? substr((string)$board['created_at'], 0, 10);
$updatedOn = $board['metrics_updated_on'] ?? $posted;
$prov = fn(array $keys) => e(provenance_label(BoardService::sectionProvenance($src, $keys, $board['source_type'])));
$provBadge = fn(array $keys) => '<span class="badge">' . $prov($keys) . '</span>';
// Optional sections with no data are hidden entirely in view mode (real
// TikTok Studio only shows Search when searches exist, and so on). Editor
// Mode always shows every section so missing values can be filled in.
// A requested tab with no content at all falls back to Overview.
$sec = BoardService::visibleSections($board);
$hasViewersTab = $sec['total_viewers'] || $sec['viewer_types'] || $sec['gender'] || $sec['age'] || $sec['locations'];
$hasEngagementTab = $sec['words'] || $sec['likes'] || $sec['shares'];
if (!$edit) {
    if ($tab === 'viewers' && !$hasViewersTab) $tab = 'overview';
    if ($tab === 'engagement' && !$hasEngagementTab) $tab = 'overview';
}
// Editor helpers: value from failed-submission input first, then stored data.
$ev = function (string $path, $fallback) use ($old) {
    if ($old === null) return $fallback;
    $parts = explode('.', $path);
    $v = $old;
    foreach ($parts as $p) { if (!is_array($v) || !array_key_exists($p, $v)) return $fallback; $v = $v[$p]; }
    return $v;
};
$fmtN = fn($v) => $v === null || $v === '' ? '' : (string)$v;
// Editor display values: exact stored numbers (no rounding loss), human
// durations ("1d:5h:13m", "21s") — the editor accepts those formats back.
$edVal = function (string $field) use ($m, $ev) {
    $v = $ev('metrics.' . $field, $m[$field] ?? null);
    if ($v === null || $v === '') return '';
    if ($field === 'total_play_time_s') return fmt_play_time($v);
    if ($field === 'avg_watch_time_s') return fmt_duration($v);
    if (in_array($field, ['watched_full_pct', 'avg_watched_pct'], true)) return rtrim(rtrim(number_format((float)$v, 2), '0'), '.') . '%';
    return (string)$v;
};
// One editable audience row (red X on the left, label + value inputs,
// blue bar underneath) — matches the reference editor's Age/Locations rows.
$audEditor = function (string $kind, array $rows, array $defaults = []) use ($old, $fmtN) {
    $rws = $old ? ($old['audience'][$kind] ?? []) : $rows;
    if (!$rws) $rws = $defaults;
    if (!$rws) $rws = [['label' => '', 'pct' => '']];
    $out = '<div class="ed-rows dp-group" data-kind="' . e($kind) . '">';
    foreach ($rws as $r) {
        $pct = ($r['pct'] ?? '') === '' ? '' : (float)$r['pct'];
        $w = $pct === '' ? 0 : max(0, min(100, $pct));
        $out .= '<div class="ed-row"><button type="button" class="ed-del" title="Delete row">✕</button>'
            . '<input class="in ed-label" name="audience[' . e($kind) . '][label][]" value="' . e((string)($r['label'] ?? '')) . '" placeholder="Label">'
            . '<input class="in ed-val" name="audience[' . e($kind) . '][pct][]" type="text" inputmode="decimal" value="' . e($fmtN($r['pct'] ?? null)) . '" placeholder="0">'
            . '<div class="ed-bar"><div class="ed-bar-fill" style="width:' . e((string)$w) . '%"></div></div></div>';
    }
    $out .= '<button type="button" class="btn btn-addrow dp-add" data-table="' . e($kind) . '">+ Add row</button></div>';
    return $out;
};
// One editable data-points table (label/value or time/pct rows, X per row).
$dpTable = function (string $kind, array $rows, string $c1, string $c2, string $n1, string $n2, string $inputType = 'text') use ($old, $fmtN) {
    $rws = $old ? ($old[$kind] ?? []) : $rows;
    if (!$rws) $rws = [[$n1 => '', $n2 => '']];
    $out = '<div class="table-wrap"><table class="tbl dp-table dp-group" data-kind="' . e($kind) . '"><thead><tr><th>' . e($c1) . '</th><th>' . e($c2) . '</th><th></th></tr></thead><tbody>';
    foreach ($rws as $r) {
        $out .= '<tr><td><input class="in" name="' . e($kind) . '[' . e($n1) . '][]" value="' . e((string)($r[$n1] ?? '')) . '"></td>'
            . '<td><input class="in" name="' . e($kind) . '[' . e($n2) . '][]" type="' . e($inputType) . '" inputmode="decimal" value="' . e($fmtN($r[$n2] ?? null)) . '"></td>'
            . '<td><button type="button" class="btn-icon dp-del" title="Delete point">✕</button></td></tr>';
    }
    return $out . '</tbody></table></div>';
};
?>
<div class="board-light<?= $edit ? ' editor-on' : '' ?>">
<?php if ($edit): ?>
<form id="editor-form" method="post" action="/boards/<?= (int)$board['id'] ?>/analysis" enctype="multipart/form-data">
<?= Csrf::field() ?>
<?php endif; ?>

<div class="board-top">
  <a href="/boards" class="board-back" aria-label="Back to archive">←</a>
  <h1 class="board-title">Video analysis</h1>
  <div class="board-top-actions">
    <?php if ($edit): ?>
      <a class="btn btn-ghost" href="/boards/<?= (int)$board['id'] ?>">Cancel</a>
      <button class="btn btn-save" type="submit" form="editor-form">✎ Save</button>
    <?php elseif (Auth::canEdit()): ?>
      <a class="btn btn-studio" href="/boards/<?= (int)$board['id'] ?>?mode=edit" title="Open Editor Mode" aria-label="Open Editor Mode">✎ TikTok Studio</a>
    <?php endif; ?>
  </div>
</div>

<?php if ($errors): ?>
  <div class="flash err"><b>Could not save — please fix these:</b><br><?= implode('<br>', array_map(fn($x) => e($x), $errors)) ?></div>
<?php endif; ?>
<?php if ($edit): ?>
  <p class="small ed-note">Editor Mode — fill in missing values from your own TikTok Studio record. Fetched values are pre-filled; empty fields show as “Not available” until you fill them. Leaving without Save discards your edits. Every saved value is labelled “Manual entry — from your own TikTok Studio record” and audited. You can type values the way TikTok Studio shows them — “5k”, “1.4M”, “21s”, “1d:5h:13m”, “0%”.</p>
<?php endif; ?>

<div class="card flat">
  <div class="row" style="gap:14px;flex-wrap:wrap">
    <?php if ($edit): ?>
      <label class="tap-upload" for="ed-thumb">Tap to upload
        <input type="file" id="ed-thumb" name="thumbnail" accept="image/*" hidden>
      </label>
    <?php elseif (!empty($board['thumbnail_path'])): ?>
      <img src="/<?= e($board['thumbnail_path']) ?>" alt="Video thumbnail" style="width:72px;height:96px;object-fit:cover;border-radius:12px">
    <?php else: ?>
      <div style="width:72px;height:96px;border-radius:12px;background:rgba(0,0,0,.06);border:1px solid var(--border);display:grid;place-items:center;font-size:22px">▶</div>
    <?php endif; ?>
    <div class="grow">
      <?php if ($edit): ?>
        <label class="fl" for="ed-title">Video title</label>
        <input class="in" id="ed-title" name="title" required maxlength="255" value="<?= e((string)$ev('title', $board['title'])) ?>">
        <label class="fl" for="ed-posted">Posted on</label>
        <input class="in" id="ed-posted" name="posted_date" type="date" value="<?= e((string)$ev('posted_date', $posted)) ?>">
      <?php else: ?>
        <h2 style="margin:0 0 4px"><?= e($board['title']) ?></h2>
        <div class="small">Posted on <?= e($posted) ?></div>
        <div class="small">Duration <?= $duration !== null ? e(fmt_duration($duration)) : '<span class="na">' . e(na()) . '</span>' ?></div>
      <?php endif; ?>
      <div style="margin-top:8px"><span class="badge <?= source_badge_class($board['source_type']) ?>"><?= e(source_label($board['source_type'], $board['source_label'])) ?></span> <span class="small">Updated <?= e($board['updated_at']) ?></span></div>
    </div>
  </div>
  <?php if ($edit): ?>
    <div class="grid2" style="margin-top:14px">
      <?php foreach ([['views','Views'],['likes','Likes'],['comments','Comments'],['shares','Shares'],['saves','Saves']] as [$f,$label]): ?>
        <div><label class="fl" for="ed-<?= $f ?>"><?= $label ?></label>
        <input class="in" id="ed-<?= $f ?>" name="metrics[<?= $f ?>]" type="text" inputmode="decimal" value="<?= e($fmtN($ev('metrics.' . $f, $m[$f] ?? null))) ?>" placeholder="Not available"></div>
      <?php endforeach; ?>
    </div>
    <p class="small" style="margin-top:10px">Headline counts — empty = Not available.</p>
  <?php else: ?>
    <div class="headline">
      <?php foreach ([['▶','Views','views'],['♥','Likes','likes'],['💬','Comments','comments'],['↗','Shares','shares'],['🔖','Saves','saves']] as [$ic,$label,$f]): ?>
        <div class="hcell"><div class="hic"><?= $ic ?></div><div class="hnum"><?= ($m[$f] ?? null) === null || $m[$f] === '' ? '—' : e(fmt_num($m[$f])) ?></div><div class="small"><?= $label ?></div></div>
      <?php endforeach; ?>
    </div>
  <?php endif; ?>
</div>

<?php if (!empty($board['notice'])): ?>
  <div class="notice">⚠ <?= e($board['notice']) ?></div>
<?php elseif ($edit): ?>
  <label class="fl" for="ed-notice">Eligibility notice (only if your source shows one)</label>
  <textarea class="in" id="ed-notice" name="notice" rows="2" maxlength="500" placeholder="Leave blank if there is no notice"><?= e((string)$ev('notice', '')) ?></textarea>
<?php endif; ?>

<?php if ($edit): ?>
  <div class="tabs" role="tablist" aria-label="Analysis sections">
    <a href="#sec-overview">Overview</a><a href="#sec-viewers">Viewers</a><a href="#sec-engagement">Engagement</a><a href="#sec-inspiration">Inspiration</a>
  </div>
<?php else: ?>
  <div class="tabs" role="tablist" aria-label="Analysis tabs">
    <?php foreach ([['inspiration','Inspiration'],['overview','Overview']] as [$k,$label]): ?>
      <a href="/boards/<?= (int)$board['id'] ?>?tab=<?= $k ?>" class="<?= $tab === $k ? 'on' : '' ?>" role="tab" aria-selected="<?= $tab === $k ? 'true' : 'false' ?>"><?= $label ?></a>
    <?php endforeach; ?>
    <?php if ($edit || $hasViewersTab): ?>
      <a href="/boards/<?= (int)$board['id'] ?>?tab=viewers" class="<?= $tab === 'viewers' ? 'on' : '' ?>" role="tab" aria-selected="<?= $tab === 'viewers' ? 'true' : 'false' ?>">Viewers</a>
    <?php endif; ?>
    <?php if ($edit || $hasEngagementTab): ?>
      <a href="/boards/<?= (int)$board['id'] ?>?tab=engagement" class="<?= $tab === 'engagement' ? 'on' : '' ?>" role="tab" aria-selected="<?= $tab === 'engagement' ? 'true' : 'false' ?>">Engagement</a>
    <?php endif; ?>
  </div>
<?php endif; ?>

<?php if ($tab === 'overview' || $edit): ?>
<section id="sec-overview">
<div class="card">
  <div class="row between"><h3>Key metrics</h3><?= $provBadge(['metrics.views','metrics.likes','metrics.comments','metrics.shares','metrics.saves','metrics.total_play_time_s','metrics.avg_watch_time_s','metrics.watched_full_pct','metrics.new_followers']) ?></div>
  <?php if ($edit): ?>
    <label class="fl" for="ed-updated">Updated on</label>
    <input class="in" id="ed-updated" name="metrics_updated_on" type="date" value="<?= e((string)$ev('metrics_updated_on', $updatedOn)) ?>">
    <label class="fl" for="ed-custom">Custom text (optional)</label>
    <input class="in" id="ed-custom" name="custom_text" maxlength="500" value="<?= e((string)$ev('custom_text', $board['custom_text'] ?? '')) ?>" placeholder="Custom text (optional)">
    <div class="grid2" style="margin-top:12px">
      <div><label class="fl" for="ed-m-views">Video views</label>
      <input class="in" id="ed-m-views" name="metrics[views]" type="text" inputmode="decimal" value="<?= e($edVal('views')) ?>" placeholder="Not available"></div>
      <div><label class="fl" for="ed-m-play">Total play time</label>
      <input class="in" id="ed-m-play" name="metrics[total_play_time_s]" type="text" value="<?= e($edVal('total_play_time_s')) ?>" placeholder="e.g. 1d:5h:13m"></div>
      <div><label class="fl" for="ed-m-avg">Average watch time</label>
      <input class="in" id="ed-m-avg" name="metrics[avg_watch_time_s]" type="text" value="<?= e($edVal('avg_watch_time_s')) ?>" placeholder="e.g. 21s"></div>
      <div><label class="fl" for="ed-m-full">Watched full video</label>
      <input class="in" id="ed-m-full" name="metrics[watched_full_pct]" type="text" inputmode="decimal" value="<?= e($edVal('watched_full_pct')) ?>" placeholder="e.g. 0%"></div>
      <div><label class="fl" for="ed-m-fol">New followers</label>
      <input class="in" id="ed-m-fol" name="metrics[new_followers]" type="text" inputmode="decimal" value="<?= e($edVal('new_followers')) ?>" placeholder="Not available"></div>
      <div><label class="fl" for="ed-m-dur">Video duration (seconds)</label>
      <input class="in" id="ed-m-dur" name="metrics[video_duration_s]" type="text" inputmode="decimal" value="<?= e($edVal('video_duration_s')) ?>" placeholder="e.g. 25.7"></div>
    </div>
  <?php else: ?>
    <p class="small">Updated on <?= e($updatedOn) ?></p>
    <?php if (($board['custom_text'] ?? '') !== ''): ?><p class="small"><?= e($board['custom_text']) ?></p><?php endif; ?>
    <div class="kv">
      <div><div class="k">Video views</div><div class="v"><?= metric_or_na($m['views'] ?? null, fn($v) => fmt_num($v)) ?></div></div>
      <div><div class="k">Total play time</div><div class="v"><?= metric_or_na($m['total_play_time_s'] ?? null, fn($v) => fmt_play_time($v)) ?></div></div>
      <div><div class="k">Average watch time</div><div class="v"><?= metric_or_na($m['avg_watch_time_s'] ?? null, fn($v) => fmt_duration($v)) ?></div></div>
      <div><div class="k">Watched full video</div><div class="v"><?= metric_or_na($m['watched_full_pct'] ?? null, fn($v) => rtrim(rtrim(number_format((float)$v, 2), '0'), '.') . '%') ?></div></div>
      <div><div class="k">New followers</div><div class="v"><?= metric_or_na($m['new_followers'] ?? null, fn($v) => fmt_full($v)) ?></div></div>
      <div><div class="k">Total viewers</div><div class="v"><?= metric_or_na($m['total_viewers'] ?? null, fn($v) => fmt_num($v)) ?></div></div>
    </div>
  <?php endif; ?>
  <?php if ($sec['series'] || $edit): ?>
  <h3 style="margin-top:18px">Views over time <?= $provBadge(['series.views']) ?></h3>
  <?php if (!empty($board['series'])): ?>
    <?= Chart::area($board['series']) ?>
  <?php else: ?>
    <p><span class="na"><?= e(na()) ?></span> — no views-over-time series was provided for this board.</p>
  <?php endif; ?>
  <?php if ($edit): ?>
    <div class="row between"><h3 style="margin-top:14px">Data points</h3>
    <button type="button" class="btn btn-ghost btn-sm dp-add" data-table="series">+ Add point</button></div>
    <p class="small">Drag dots to reshape. Edit label (date/time) and views value per point.</p>
    <?= $dpTable('series', array_map(fn($p) => ['label' => $p['label'], 'value' => $p['value']], $board['series']), 'Label (date / hour)', 'Views', 'label', 'value') ?>
  <?php endif; ?>
  <?php endif; ?>
</div>

<?php if ($sec['retention'] || $edit): ?>
<div class="card">
  <div class="row between"><h3>Retention rate</h3><?= $provBadge(['retention','metrics.avg_watched_pct','metrics.most_stopped_at']) ?></div>
  <?php if ($edit): ?>
    <p>On average, viewers watched <input class="in in-inline" name="metrics[avg_watched_pct]" type="text" inputmode="decimal" style="width:70px" value="<?= e($edVal('avg_watched_pct')) ?>" placeholder="—"> of your video.</p>
    <p>Most viewers stopped watching at <input class="in in-inline" name="metrics[most_stopped_at]" style="width:80px" value="<?= e((string)$ev('metrics.most_stopped_at', $m['most_stopped_at'] ?? '')) ?>" placeholder="0:07">.</p>
    <label class="tap-upload tap-upload-video" for="ed-video">Tap to upload video
      <input type="file" id="ed-video" name="video" accept="video/*" hidden>
    </label>
  <?php else: ?>
    <?php if (($m['avg_watched_pct'] ?? null) !== null && ($m['avg_watched_pct'] ?? '') !== ''): ?>
      <p>On average, viewers watched <b><?= e(rtrim(rtrim(number_format((float)$m['avg_watched_pct'], 2), '0'), '.')) ?>%</b> of your video.</p>
    <?php endif; ?>
    <?php if (($m['most_stopped_at'] ?? '') !== ''): ?>
      <p>Most viewers stopped watching at <b><?= e($m['most_stopped_at']) ?></b>. Check out the moment in your video where most viewers lost interest.</p>
    <?php endif; ?>
  <?php endif; ?>
  <?php if (!empty($board['video_path'])): ?>
    <video controls playsinline preload="metadata" src="/<?= e($board['video_path']) ?>" style="width:100%;max-width:340px;border-radius:16px;display:block;margin:10px auto" data-scrub-video></video>
  <?php elseif (!empty($board['thumbnail_path'])): ?>
    <img src="/<?= e($board['thumbnail_path']) ?>" alt="Video preview" style="width:100%;max-width:340px;border-radius:16px;display:block;margin:10px auto">
  <?php else: ?>
    <div class="video-ph"><span>▶</span><span class="small"><?= $duration !== null ? e(fmt_duration($duration)) : 'No video uploaded' ?></span></div>
  <?php endif; ?>
  <?php if (!empty($board['retention']) && $duration !== null): ?>
    <?= Chart::pctCurve($board['retention'], $duration, 'retention') ?>
    <?php if (!$edit): ?>
    <div class="scrub-row">
      <input type="range" class="scrub" data-scrub="retention" min="0" max="<?= e((string)$duration) ?>" step="0.1" value="0"
        data-points='<?= e(json_encode($board['retention'])) ?>' aria-label="Scrub retention">
      <span class="scrub-read" data-scrub-read="retention">0:00 (<?= e((string)$board['retention'][0]['pct']) ?>%)</span>
    </div>
    <?php endif; ?>
  <?php else: ?>
    <p><span class="na"><?= e(na()) ?></span> — no retention curve was provided for this board.</p>
  <?php endif; ?>
  <?php if ($edit): ?>
    <div class="row between"><h3 style="margin-top:14px">Retention data points</h3>
    <button type="button" class="btn btn-ghost btn-sm" data-autograph="retention">Auto graph</button></div>
    <p class="small">Drag dots to reshape. Double-tap chart to add a point, double-tap a dot to delete. Auto graph builds a starter curve from the average-watched % you entered above — drag it to match your real curve.</p>
    <?= $dpTable('retention', $board['retention'], 'Time (s)', '% watching', 't', 'pct') ?>
  <?php endif; ?>
</div>
<?php endif; ?>

<?php if ($sec['traffic'] || $edit): ?>
<div class="card">
  <div class="row between"><h3>Traffic sources</h3><?= $provBadge(['audience.traffic']) ?></div>
  <?php if (!empty($aud['traffic'])): ?><?= Chart::bars($aud['traffic']) ?>
  <?php else: ?><p><span class="na"><?= e(na()) ?></span></p><?php endif; ?>
  <?php if ($edit): ?>
    <?= $audEditor('traffic', $aud['traffic'] ?? [], [['label' => 'For You', 'pct' => ''], ['label' => 'Search', 'pct' => ''], ['label' => 'Personal profile', 'pct' => ''], ['label' => 'Following', 'pct' => '']]) ?>
  <?php endif; ?>
</div>
<?php endif; ?>

<?php if ($sec['search'] || $edit): ?>
<div class="card">
  <div class="row between"><h3>Search queries</h3><?= $provBadge(['search']) ?></div>
  <?php if (!empty($board['search'])): ?><?= Chart::bars($board['search']) ?>
  <?php else: ?><p>Each search query has low traffic at the moment. <span class="na"><?= e(na()) ?></span></p><?php endif; ?>
  <?php if ($edit): ?>
    <?= $dpTable('search', $board['search'], 'Query', '%', 'label', 'pct') ?>
    <button type="button" class="btn btn-ghost btn-sm dp-add" data-table="search">+ Add query</button>
  <?php endif; ?>
  <div class="card flat" style="margin-top:14px"><h3>Want more traffic?</h3><p>Use Promote to grow your audience.</p></div>
  <p><a href="/boards">View data for other posts →</a></p>
</div>
<?php endif; ?>
</section>
<?php endif; ?>

<?php if ($tab === 'viewers' || $edit): ?>
<section id="sec-viewers">
<?php if ($sec['total_viewers'] || $edit): ?>
<div class="card">
  <div class="row between"><h3>Total viewers</h3><?= $provBadge(['metrics.total_viewers']) ?></div>
  <?php if (($m['total_viewers'] ?? null) !== null && ($m['total_viewers'] ?? '') !== ''): ?>
    <div class="t-num"><?= e(fmt_num($m['total_viewers'])) ?></div>
    <?php if (($m['total_viewers_delta'] ?? null) !== null && ($m['total_viewers_delta'] ?? '') !== ''): ?>
      <p class="small">+<?= e(fmt_full($m['total_viewers_delta'])) ?> (<?= e($m['total_viewers_delta_label'] ?? 'vs 1d ago') ?>)</p>
    <?php endif; ?>
  <?php else: ?><p><span class="na"><?= e(na()) ?></span></p><?php endif; ?>
  <?php if ($edit): ?>
    <div class="grid2">
      <div><label class="fl" for="ed-tv">Total viewers</label><input class="in" id="ed-tv" name="metrics[total_viewers]" type="text" inputmode="decimal" value="<?= e($fmtN($ev('metrics.total_viewers', $m['total_viewers'] ?? null))) ?>"></div>
      <div><label class="fl" for="ed-tvd">Change (vs 1d ago)</label><input class="in" id="ed-tvd" name="metrics[total_viewers_delta]" type="text" inputmode="decimal" value="<?= e($fmtN($ev('metrics.total_viewers_delta', $m['total_viewers_delta'] ?? null))) ?>"></div>
      <div><label class="fl" for="ed-tvdl">Change label</label><input class="in" id="ed-tvdl" name="metrics[total_viewers_delta_label]" maxlength="40" value="<?= e((string)$ev('metrics.total_viewers_delta_label', $m['total_viewers_delta_label'] ?? 'vs 1d ago')) ?>"></div>
    </div>
  <?php endif; ?>
</div>
<?php endif; ?>

<?php if ($sec['viewer_types'] || $edit): ?>
<div class="card">
  <div class="row between"><h3>Viewer types</h3><?= $provBadge(['audience.viewer_type']) ?></div>
  <?php
    $vt = $aud['viewer_type'] ?? [];
    $pick = fn($a, $b) => array_values(array_filter($vt, fn($r) => in_array($r['label'], [$a, $b], true)));
    $hasVt = !empty($vt);
  ?>
  <?php if ($hasVt): foreach ([['New viewers', 'Returning viewers'], ['Non-followers', 'Followers']] as [$a, $b]): $rows = $pick($a, $b); if ($rows): ?>
    <div class="bar-row"><div class="bar-head"><span><?= e(number_format((float)$rows[0]['pct'], 1)) ?>%</span><span><?= count($rows) > 1 ? e(number_format((float)$rows[1]['pct'], 1)) . '%' : '' ?></span></div>
    <div class="bar-track"><div class="bar-fill" style="width:<?= e((string)$rows[0]['pct']) ?>%"></div></div>
    <div class="bar-head"><span><?= e($rows[0]['label']) ?></span><span><?= count($rows) > 1 ? e($rows[1]['label']) : '' ?></span></div></div>
  <?php endif; endforeach; else: ?><p><span class="na"><?= e(na()) ?></span></p><?php endif; ?>
  <?php if ($edit): ?>
    <?= $audEditor('viewer_type', $vt, [['label' => 'New viewers', 'pct' => ''], ['label' => 'Returning viewers', 'pct' => ''], ['label' => 'Non-followers', 'pct' => ''], ['label' => 'Followers', 'pct' => '']]) ?>
  <?php endif; ?>
</div>
<?php endif; ?>

<?php if ($sec['gender'] || $edit): ?>
<div class="card">
  <div class="row between"><h3>Gender</h3><?= $provBadge(['audience.gender']) ?></div>
  <?php if (!empty($aud['gender'])): ?>
    <div style="text-align:center"><?= Chart::donut($aud['gender']) ?></div>
    <?php foreach ($aud['gender'] as $i => $r): ?>
      <div class="bar-head"><span><span class="dot" style="background:<?= ['#2563eb','#7fb3f5','#c7d6ea','#94a3b8'][$i % 4] ?>"></span> <?= e($r['label']) ?></span><b><?= e(number_format((float)$r['pct'], 1)) ?>%</b></div>
    <?php endforeach; ?>
    <?php if (in_array('Other', array_column($aud['gender'], 'label'), true)): ?>
      <details class="popup"><summary>About “Other”</summary><p>Others refer to viewers whose genders weren’t accessible.</p></details>
    <?php endif; ?>
  <?php else: ?><p><span class="na"><?= e(na()) ?></span></p><?php endif; ?>
  <?php if ($edit): ?>
    <?= $audEditor('gender', $aud['gender'] ?? [], [['label' => 'Male', 'pct' => ''], ['label' => 'Female', 'pct' => ''], ['label' => 'Other', 'pct' => '']]) ?>
  <?php endif; ?>
</div>
<?php endif; ?>

<?php if ($sec['age'] || $edit): ?>
<div class="card">
  <div class="row between"><h3>Age</h3><?= $provBadge(['audience.age']) ?></div>
  <?php if (!empty($aud['age'])): ?><?= Chart::bars($aud['age']) ?>
  <?php else: ?><p><span class="na"><?= e(na()) ?></span></p><?php endif; ?>
  <?php if ($edit): ?>
    <?= $audEditor('age', $aud['age'] ?? [], [['label' => '18-24', 'pct' => ''], ['label' => '25-34', 'pct' => ''], ['label' => '35-44', 'pct' => ''], ['label' => '45-54', 'pct' => ''], ['label' => '55+', 'pct' => '']]) ?>
  <?php endif; ?>
</div>
<?php endif; ?>

<?php if ($sec['locations'] || $edit): ?>
<div class="card">
  <div class="row between"><h3>Top locations</h3><?= $provBadge(['audience.location','locations.children']) ?></div>
  <?php if (!empty($aud['location'])): ?><?= Chart::bars($aud['location']) ?>
    <?php foreach ($aud['location'] as $loc): if (!empty($board['children'][$loc['label']])): ?>
      <div style="margin-top:10px">
        <button type="button" class="btn btn-ghost btn-sm loc-toggle" data-loc="<?= e($loc['label']) ?>"><?= e($loc['label']) ?> — cities ▾</button>
        <div class="loc-children" id="loc-<?= e(preg_replace('/[^a-z0-9]+/i', '-', strtolower($loc['label']))) ?>" hidden>
          <?= Chart::bars($board['children'][$loc['label']]) ?>
        </div>
      </div>
    <?php endif; endforeach; ?>
  <?php else: ?><p><span class="na"><?= e(na()) ?></span></p><?php endif; ?>
  <?php if ($edit): ?>
    <?= $audEditor('location', $aud['location'] ?? []) ?>
    <h3 style="margin-top:14px">City drill-down (country → cities)</h3>
    <?php
      $crows = [];
      if ($old) { $crows = $old['children'] ?? []; }
      else { foreach ($board['children'] as $par => $list) foreach ($list as $c) $crows[] = ['parent' => $par, 'label' => $c['label'], 'pct' => $c['pct']]; }
      if (!$crows) $crows = [['parent' => '', 'label' => '', 'pct' => '']];
    ?>
    <div class="table-wrap"><table class="tbl dp-table dp-group" data-kind="children"><thead><tr><th>Country</th><th>City</th><th>%</th><th></th></tr></thead><tbody>
      <?php foreach ($crows as $c): ?><tr>
        <td><input class="in" name="children[parent][]" value="<?= e((string)($c['parent'] ?? '')) ?>"></td>
        <td><input class="in" name="children[label][]" value="<?= e((string)($c['label'] ?? '')) ?>"></td>
        <td><input class="in" name="children[pct][]" type="text" inputmode="decimal" value="<?= e($fmtN($c['pct'] ?? null)) ?>"></td>
        <td><button type="button" class="btn-icon dp-del" title="Delete row">✕</button></td>
      </tr><?php endforeach; ?>
    </tbody></table></div>
    <button type="button" class="btn btn-ghost btn-sm dp-add" data-table="children">+ Add city</button>
  <?php endif; ?>
</div>
<?php endif; ?>
</section>
<?php endif; ?>

<?php if ($tab === 'engagement' || $edit): ?>
<section id="sec-engagement">
<?php if ($sec['words'] || $edit): ?>
<div class="card">
  <div class="row between"><h3>Top words used in comments</h3><?= $provBadge(['top_words']) ?></div>
  <?php if (!empty($board['words'])): ?>
    <div class="table-wrap"><table class="tbl"><thead><tr><th>Word</th><th>Count</th></tr></thead><tbody>
      <?php foreach ($board['words'] as $w): ?><tr><td><?= e($w['word']) ?></td><td><?= e((string)$w['cnt']) ?></td></tr><?php endforeach; ?>
    </tbody></table></div>
  <?php else: ?><p>Top word insights are not ready yet. Please check back later. <span class="na"><?= e(na()) ?></span></p><?php endif; ?>
  <?php if ($edit): ?>
    <div class="row between"><h3 style="margin-top:14px">Top words</h3>
    <button type="button" class="btn btn-addword dp-add" data-table="words" title="Add a word">+</button></div>
    <?= $dpTable('words', $board['words'], 'Word', 'Count', 'word', 'cnt') ?>
  <?php endif; ?>
</div>
<?php endif; ?>

<?php if ($sec['likes'] || $edit): ?>
<div class="card">
  <div class="row between"><h3>Likes</h3><?= $provBadge(['engagement.likes','metrics.most_liked_at']) ?></div>
  <?php if ($edit): ?>
    <p>Most viewers liked this video at <input class="in in-inline" name="metrics[most_liked_at]" style="width:80px" value="<?= e((string)$ev('metrics.most_liked_at', $m['most_liked_at'] ?? '')) ?>" placeholder="0:26">.</p>
  <?php elseif (($m['most_liked_at'] ?? '') !== ''): ?>
    <p>Most viewers liked this video at <b><?= e($m['most_liked_at']) ?></b>.</p>
  <?php endif; ?>
  <?php if (!empty($board['video_path'])): ?>
    <video controls playsinline preload="metadata" src="/<?= e($board['video_path']) ?>" style="width:100%;max-width:340px;border-radius:16px;display:block;margin:10px auto" data-scrub-video></video>
  <?php elseif (!empty($board['thumbnail_path'])): ?>
    <img src="/<?= e($board['thumbnail_path']) ?>" alt="Video preview" style="width:100%;max-width:340px;border-radius:16px;display:block;margin:10px auto">
  <?php endif; ?>
  <?php if (!empty($board['engagement']['likes']) && $duration !== null): ?>
    <?= Chart::pctCurve($board['engagement']['likes'], $duration, 'likes') ?>
    <?php if (!$edit): ?>
    <div class="scrub-row">
      <input type="range" class="scrub" data-scrub="likes" min="0" max="<?= e((string)$duration) ?>" step="0.1" value="0"
        data-points='<?= e(json_encode($board['engagement']['likes'])) ?>' aria-label="Scrub likes">
      <span class="scrub-read" data-scrub-read="likes">0:00 (<?= e((string)$board['engagement']['likes'][0]['pct']) ?>%)</span>
    </div>
    <?php endif; ?>
  <?php else: ?><p><span class="na"><?= e(na()) ?></span> — no likes-timing data was provided for this board.</p><?php endif; ?>
  <?php if ($edit): ?>
    <div class="row between"><h3 style="margin-top:14px">Likes-timing data points</h3>
    <button type="button" class="btn btn-ghost btn-sm" data-autograph="likes">Auto graph</button></div>
    <p class="small">Drag dots to reshape. Double-tap chart to add a point, double-tap a dot to delete. Auto graph builds a starter curve peaking at the “most liked” time you entered above.</p>
    <?= $dpTable('likes_series', $board['engagement']['likes'], 'Time (s)', '% of likes', 't', 'pct') ?>
  <?php endif; ?>
</div>
<?php endif; ?>

<?php if (!empty($board['engagement']['shares']) || $edit): ?>
<div class="card">
  <div class="row between"><h3>Shares</h3><?= $provBadge(['engagement.shares']) ?></div>
  <?php if (!empty($board['engagement']['shares']) && $duration !== null): ?>
    <?= Chart::pctCurve($board['engagement']['shares'], $duration, 'shares') ?>
  <?php else: ?><p><span class="na"><?= e(na()) ?></span></p><?php endif; ?>
  <?php if ($edit): ?>
    <?= $dpTable('shares_series', $board['engagement']['shares'], 'Time (s)', '% of shares', 't', 'pct') ?>
    <button type="button" class="btn btn-ghost btn-sm dp-add" data-table="shares_series">+ Add point</button>
  <?php endif; ?>
</div>
<?php endif; ?>
</section>
<?php endif; ?>

<?php if ($tab === 'inspiration' || $edit): ?>
<section id="sec-inspiration">
<div class="card">
  <div class="row between"><h3>Inspiration &amp; notes</h3><?= $provBadge([]) ?></div>
  <?php if ($edit): ?>
    <label class="fl" for="ed-desc">Notes</label>
    <textarea class="in" id="ed-desc" name="description" rows="4"><?= e((string)$ev('description', $board['description'])) ?></textarea>
  <?php elseif ($board['description'] !== ''): ?>
    <p><?= e($board['description']) ?></p>
  <?php else: ?>
    <p><span class="na">No notes yet for this board.</span></p>
  <?php endif; ?>
  <p class="small">Period: <?= e($board['period_start'] ?? '—') ?> → <?= e($board['period_end'] ?? '—') ?> · Source: <?= e(source_label($board['source_type'], $board['source_label'])) ?></p>
  <?php if ($board['video_url'] !== ''): ?><p><a href="<?= e($board['video_url']) ?>" target="_blank" rel="noopener">Open the video ↗</a></p><?php endif; ?>
  <p><a href="/boards">View data for other posts →</a></p>
</div>
</section>
<?php endif; ?>

<?php if ($edit): ?>
</form>
<div class="card">
  <p class="small">Save validates everything first: percentages must total ~100% per group, retention and likes % must be 0–100, times must be within the video duration, and dates must be valid. If anything fails, nothing is saved and the errors are shown above.</p>
</div>
<?php endif; ?>

<?php if (!$edit): ?>
<div class="card">
  <h3>Stored metrics</h3>
  <p class="small">Only values this source actually provided are shown. Everything else is Not available — never guessed. To complete missing values, open Editor Mode with the “TikTok Studio” button above and fill them in from your own TikTok Studio record.</p>
  <div class="kv">
    <div><div class="k">Views</div><div class="v"><?= metric_or_na($m['views'] ?? null, fn($v) => fmt_full($v)) ?></div></div>
    <div><div class="k">Likes</div><div class="v"><?= metric_or_na($m['likes'] ?? null, fn($v) => fmt_full($v)) ?></div></div>
    <div><div class="k">Comments</div><div class="v"><?= metric_or_na($m['comments'] ?? null, fn($v) => fmt_full($v)) ?></div></div>
    <div><div class="k">Shares</div><div class="v"><?= metric_or_na($m['shares'] ?? null, fn($v) => fmt_full($v)) ?></div></div>
    <div><div class="k">Saves</div><div class="v"><?= metric_or_na($m['saves'] ?? null, fn($v) => fmt_full($v)) ?></div></div>
    <div><div class="k">Avg watch time</div><div class="v"><?= metric_or_na($m['avg_watch_time_s'] ?? null, fn($v) => fmt_duration($v)) ?></div></div>
  </div>
</div>
<?php endif; ?>

<?php if (Auth::canEdit() && !$edit): ?>
<div class="card">
  <h3>Edit board details</h3>
  <p class="small">Only board metadata (title, notes, status, period) can be edited here. For the full analysis, use Editor Mode above. Every edit is audited.</p>
  <form method="post" action="/boards/<?= (int)$board['id'] ?>/edit">
    <?= Csrf::field() ?>
    <label class="fl" for="title">Title</label>
    <input class="in" id="title" name="title" required maxlength="255" value="<?= e($board['title']) ?>">
    <label class="fl" for="description">Description / notes</label>
    <textarea class="in" id="description" name="description" rows="3"><?= e($board['description']) ?></textarea>
    <div class="grid2">
      <div><label class="fl" for="period_start">Period start</label><input class="in" id="period_start" name="period_start" type="date" value="<?= e($board['period_start'] ?? '') ?>"></div>
      <div><label class="fl" for="period_end">Period end</label><input class="in" id="period_end" name="period_end" type="date" value="<?= e($board['period_end'] ?? '') ?>"></div>
    </div>
    <label class="fl" for="status">Status</label>
    <select class="in" id="status" name="status">
      <option value="draft" <?= $board['status'] === 'draft' ? 'selected' : '' ?>>Draft</option>
      <option value="published" <?= $board['status'] === 'published' ? 'selected' : '' ?>>Published</option>
    </select>
    <div style="height:14px"></div>
    <button class="btn" type="submit">Save changes</button>
  </form>
  <div style="height:14px"></div>
  <form method="post" action="/boards/<?= (int)$board['id'] ?>/delete" data-confirm="Delete this board? This is audited and cannot be undone.">
    <?= Csrf::field() ?><button class="btn btn-danger" type="submit">Delete board</button>
  </form>
</div>
<?php endif; ?>
</div>
