<?php // Screen D — Create: full manual entry + Generate AI starter.
// Every field of a real TikTok Studio board can be entered here from the
// user's own record (second phone), then Generate saves exactly what was
// entered — a blank field gets a Temporary placeholder to correct in
// Editor Mode, nothing presented as real. Generate AI
// additionally fills ONLY starter retention/likes curves from the summary
// values already entered (see BoardService::starterRetention /
// starterLikes); those points stay fully editable in Editor Mode.
// Row tables reuse the Editor Mode markup/classes so the add/delete-row
// script in app.js works here too.
$errors = $errors ?? [];
$old = $oldInput ?? null;
$review = $review ?? null; // Post-fetch review (link mode): fetched public
// details awaiting the one missing value (average watch time). No board
// exists yet — Generate from the review creates it.
$reviewErrors = $reviewErrors ?? [];
$ov = function (string $path, $fallback = '') use ($old) {
    if ($old === null) return $fallback;
    $parts = explode('.', $path);
    $v = $old;
    foreach ($parts as $p) { if (!is_array($v) || !array_key_exists($p, $v)) return $fallback; $v = $v[$p]; }
    return $v === null ? '' : (string)$v;
};
$fmtN = fn($v) => $v === null || $v === '' ? '' : (string)$v;
// One editable data-points table (label/value or time/pct rows, X per row).
// $reorder adds ↑/↓ move buttons (round 19, GAP 8) — NOT for Search
// (value-desc auto-sort wins there).
$dpTable = function (string $kind, string $c1, string $c2, string $n1, string $n2, array $defaults = [], bool $reorder = true) use ($old, $fmtN) {
    $rows = $old ? ($old[$kind] ?? []) : [];
    if (!$rows) $rows = $defaults;
    if (!$rows) $rows = [[$n1 => '', $n2 => '']];
    $out = '<div class="table-wrap"><table class="tbl dp-table dp-group" data-kind="' . e($kind) . '"><thead><tr><th>' . e($c1) . '</th><th>' . e($c2) . '</th><th></th></tr></thead><tbody>';
    foreach ($rows as $r) {
        $move = $reorder
            ? '<button type="button" class="row-up" title="Move point up" style="border:none;background:none;cursor:pointer;font-size:14px;padding:0 2px">↑</button>'
                . '<button type="button" class="row-down" title="Move point down" style="border:none;background:none;cursor:pointer;font-size:14px;padding:0 2px">↓</button>'
            : '';
        $out .= '<tr><td><input class="in" name="' . e($kind) . '[' . e($n1) . '][]" value="' . e((string)($r[$n1] ?? '')) . '"></td>'
            . '<td><input class="in" name="' . e($kind) . '[' . e($n2) . '][]" type="text" inputmode="decimal" value="' . e($fmtN($r[$n2] ?? null)) . '"></td>'
            . '<td>' . $move . '<button type="button" class="btn-icon dp-del" title="Delete point">✕</button></td></tr>';
    }
    return $out . '</tbody></table></div>';
};
// One editable audience row group (red X, label + % inputs, blue bar).
// $reorder adds ↑/↓ move buttons (round 19, GAP 8) — NOT for groups
// whose order is derived from their values (Traffic / Locations).
$audGroup = function (string $kind, array $defaults = [], bool $reorder = true) use ($old, $fmtN) {
    $rows = $old ? ($old['audience'][$kind] ?? []) : [];
    if (!$rows) $rows = $defaults;
    if (!$rows) $rows = [['label' => '', 'pct' => '']];
    $out = '<div class="ed-rows dp-group" data-kind="' . e($kind) . '">';
    foreach ($rows as $r) {
        $pct = ($r['pct'] ?? '') === '' ? '' : (float)$r['pct'];
        $w = $pct === '' ? 0 : max(0, min(100, $pct));
        $move = $reorder
            ? '<button type="button" class="row-up" title="Move row up" style="width:24px;height:28px;border:none;background:none;cursor:pointer;font-size:14px;padding:0">↑</button>'
                . '<button type="button" class="row-down" title="Move row down" style="width:24px;height:28px;border:none;background:none;cursor:pointer;font-size:14px;padding:0">↓</button>'
            : '';
        $grid = $reorder ? ' style="grid-template-columns:28px 24px 24px minmax(0,1fr) 88px"' : '';
        $out .= '<div class="ed-row"' . $grid . '><button type="button" class="ed-del" title="Delete row">✕</button>' . $move
            . '<input class="in ed-label" name="audience[' . e($kind) . '][label][]" value="' . e((string)($r['label'] ?? '')) . '" placeholder="Label">'
            . '<input class="in ed-val" name="audience[' . e($kind) . '][pct][]" type="text" inputmode="decimal" value="' . e($fmtN($r['pct'] ?? null)) . '" placeholder="0">'
            . '<div class="ed-bar"><div class="ed-bar-fill" style="width:' . e((string)$w) . '%"></div></div></div>';
    }
    $out .= '<button type="button" class="btn btn-addrow dp-add" data-table="' . e($kind) . '">+ Add row</button></div>';
    return $out;
};
$crows = $old ? ($old['children'] ?? []) : [];
if (!$crows) $crows = [['parent' => '', 'label' => '', 'pct' => '']];
?>
<p><a href="/boards">← Back to archive</a></p>
<p class="eyebrow">New Board</p>
<h1 class="display">Auto-generate <span class="grad">TikTok analytics</span></h1>
<p class="lede">Enter the full record from your own TikTok Studio — every section below. Charts are generated only from data you actually enter. Anything missing gets a Temporary placeholder to correct in Editor Mode — nothing is presented as real.</p>

<?php $profileTab = ($profileTab ?? false) || ($profileReview ?? null) !== null; ?>
<div class="seg" role="tablist">
  <button type="button" class="<?= ($review || $profileTab) ? '' : 'on' ?>" data-mode="form">Form</button>
  <button type="button" class="<?= ($review && !$profileTab) ? 'on' : '' ?>" data-mode="link">TikTok Video Link</button>
  <button type="button" class="<?= $profileTab ? 'on' : '' ?>" data-profile-tab>TikTok Profile Link</button>
</div>

<div id="pane-form" <?= ($review || $profileTab) ? 'hidden' : '' ?>>
  <form method="post" action="/boards" enctype="multipart/form-data"<?= $review ? ' data-review="1"' : '' ?>>
    <?= Csrf::field() ?>
    <input type="hidden" name="mode" value="form">
    <?php if ($review && ($review['thumbnail_path'] ?? '') !== ''): ?>
    <input type="hidden" name="review_thumbnail_path" value="<?= e($review['thumbnail_path']) ?>">
    <?php endif; ?>
    <?php if ($review && ($review['video_path'] ?? '') !== ''): ?>
    <input type="hidden" name="review_video_path" value="<?= e($review['video_path']) ?>">
    <?php endif; ?>
    <?php if ($errors): ?>
      <div class="flash err"><b>Could not save — please fix these (nothing was saved):</b><br><?= implode('<br>', array_map(fn($x) => e($x), $errors)) ?></div>
    <?php endif; ?>
    <?php /* Round 19 (GAP 15): the form is grouped by tab — FIRST an
         "Other (top/header)" section (title, thumbnail, video file,
         duration, posted date, headline counts, video URL), then
         Overview, then Viewers, then Engagement, with the Generate
         buttons at the very bottom. Fields are MOVED, never deleted. */ ?>
    <p class="eyebrow">Other — top / header</p>
    <div class="card">
      <label class="fl" for="title">Video Title</label>
      <input class="in" id="title" name="title" required placeholder="e.g. Morning routine POV" maxlength="255" value="<?= e($ov('title')) ?>">
      <div class="grid2">
        <div>
          <label class="fl">Thumbnail</label>
          <input class="in" type="file" name="thumbnail" accept="image/*">
          <div class="field-note">Optional. Stored in the workspace, never shared.</div>
          <?php /* Round 23: the fetched media carried over from
             "Review in form" is SHOWN here — a file input's value can
             never be set by script, so without this preview the field
             reads "No file chosen" even though the board would keep
             the media (loop test 22). Uploading a new file replaces
             it; Remove drops the carried-over file. */ ?>
          <?php $reviewThumbSrc = ($review && ($review['thumbnail_path'] ?? '') !== '') ? thumb_src((string)$review['thumbnail_path']) : ''; ?>
          <?php if ($reviewThumbSrc !== ''): ?>
          <div class="review-media" id="review-thumb-attached" style="margin-top:10px">
            <img src="<?= e($reviewThumbSrc) ?>" alt="Fetched thumbnail" style="max-width:120px;border-radius:10px;display:block">
            <p class="small">Attached from your fetch — the fetched cover. Upload a different file above to replace it, or <button type="button" data-remove-review-media="thumbnail" style="background:none;border:none;padding:0;font:inherit;color:var(--bp-accent,#2563eb);text-decoration:underline;cursor:pointer">remove it</button>.</p>
          </div>
          <?php endif; ?>
        </div>
        <div>
          <label class="fl">Video (optional)</label>
          <input class="in" type="file" name="video" accept="video/*">
          <div class="field-note">Optional preview file for your own records.</div>
          <?php $reviewVideoSrc = ($review && ($review['video_path'] ?? '') !== '') ? upload_src((string)$review['video_path'], ['mp4', 'webm', 'mov']) : ''; ?>
          <?php if ($reviewVideoSrc !== ''): ?>
          <div class="review-media" id="review-video-attached" style="margin-top:10px">
            <?php /* No native controls here either: every player in
               the app is a clean screen with the triangle overlay
               (render suite pins it) — this preview shows the first
               frame so the attachment is visible; playback lives on
               the board's Retention/Likes players. */ ?>
            <video src="<?= e($reviewVideoSrc) ?>" muted playsinline preload="metadata" style="max-width:100%;border-radius:10px;display:block"></video>
            <p class="small">Attached from your fetch — the downloaded playable video. Upload a different file above to replace it, or <button type="button" data-remove-review-media="video" style="background:none;border:none;padding:0;font:inherit;color:var(--bp-accent,#2563eb);text-decoration:underline;cursor:pointer">remove it</button>.</p>
          </div>
          <?php endif; ?>
        </div>
      </div>
      <div class="grid2">
        <div><label class="fl" for="duration">Video duration (s)</label><input class="in" id="duration" name="video_duration_s" type="text" inputmode="decimal" value="<?= e($ov('metrics.video_duration_s')) ?>"></div>
        <div><label class="fl" for="uploaded_at">Uploaded at</label><input class="in" id="uploaded_at" name="uploaded_at" type="datetime-local" value="<?= e($ov('uploaded_at', gmdate('Y-m-d\TH:i'))) ?>"></div>
        <div><label class="fl" for="views">Views</label><input class="in" id="views" name="views" type="text" inputmode="decimal" value="<?= e($ov('metrics.views')) ?>"></div>
        <div><label class="fl" for="likes">Likes</label><input class="in" id="likes" name="likes" type="text" inputmode="decimal" value="<?= e($ov('metrics.likes')) ?>"></div>
        <div><label class="fl" for="comments">Comments</label><input class="in" id="comments" name="comments" type="text" inputmode="decimal" value="<?= e($ov('metrics.comments')) ?>"></div>
        <div><label class="fl" for="shares">Shares</label><input class="in" id="shares" name="shares" type="text" inputmode="decimal" value="<?= e($ov('metrics.shares')) ?>"></div>
        <div><label class="fl" for="saves">Saves</label><input class="in" id="saves" name="saves" type="text" inputmode="decimal" value="<?= e($ov('metrics.saves')) ?>"></div>
      </div>
      <label class="fl" for="video_url">Video URL</label>
      <input class="in" id="video_url" name="video_url" type="url" placeholder="https://www.tiktok.com/@creator/video/…" value="<?= e($ov('video_url')) ?>">
    </div>

    <p class="eyebrow">Overview</p>
    <div class="card">
      <p class="eyebrow" style="margin-top:0">Performance</p>
      <p class="small">Enter only values from your own records. Leave a field blank if you don’t have that value — it will get a Temporary placeholder, never a guessed real value. You can type values the way TikTok Studio shows them — “5k”, “1.4M”, “21s”, “1d:5h:13m”, “0%”.</p>
      <div class="grid2">
        <div><label class="fl" for="avg_watch">Avg watch time</label><input class="in" id="avg_watch" name="avg_watch_time_s" type="text" inputmode="decimal" placeholder="e.g. 21s" value="<?= e($ov('metrics.avg_watch_time_s')) ?>"></div>
        <div><label class="fl" for="followers">New followers</label><input class="in" id="followers" name="new_followers" type="text" inputmode="decimal" value="<?= e($ov('metrics.new_followers')) ?>"></div>
        <div><label class="fl" for="total_play">Total play time</label><input class="in" id="total_play" name="total_play_time_s" type="text" inputmode="decimal" placeholder="e.g. 1d:5h:13m" value="<?= e($ov('metrics.total_play_time_s')) ?>"></div>
        <div><label class="fl" for="watched_full">Watched full video (%)</label><input class="in" id="watched_full" name="watched_full_pct" type="text" inputmode="decimal" placeholder="e.g. 0%" value="<?= e($ov('metrics.watched_full_pct')) ?>"></div>
        <div><label class="fl" for="avg_watched">Avg watched (%)</label><input class="in" id="avg_watched" name="avg_watched_pct" type="text" inputmode="decimal" placeholder="e.g. 48%" value="<?= e($ov('metrics.avg_watched_pct')) ?>"></div>
        <div><label class="fl" for="most_stopped">Most stopped at</label><input class="in" id="most_stopped" name="most_stopped_at" type="text" placeholder="e.g. 0:07" value="<?= e($ov('metrics.most_stopped_at')) ?>"></div>
        <div><label class="fl" for="most_liked">Most liked at</label><input class="in" id="most_liked" name="most_liked_at" type="text" placeholder="e.g. 0:26" value="<?= e($ov('metrics.most_liked_at')) ?>"></div>
        <div><label class="fl" for="total_viewers">Total viewers</label><input class="in" id="total_viewers" name="total_viewers" type="text" inputmode="decimal" value="<?= e($ov('metrics.total_viewers')) ?>"></div>
        <div><label class="fl" for="total_viewers_delta">Total viewers change</label><input class="in" id="total_viewers_delta" name="total_viewers_delta" type="text" placeholder="e.g. +928 or -928" value="<?= e($ov('metrics.total_viewers_delta')) ?>"></div>
        <div><label class="fl" for="total_viewers_delta_label">Change label</label><input class="in" id="total_viewers_delta_label" name="total_viewers_delta_label" maxlength="40" placeholder="vs 1d ago" value="<?= e($ov('metrics.total_viewers_delta_label')) ?>"></div>
      </div>
      <label class="fl" for="metrics_updated_on">Metrics updated on</label>
      <input class="in" id="metrics_updated_on" name="metrics_updated_on" type="date" value="<?= e($ov('metrics_updated_on')) ?>">
    </div>

    <div class="card">
      <p class="eyebrow" style="margin-top:0">Views over time</p>
      <p class="small">One row per point — label (date / hour) and views. Leave the table empty if you don’t have this series.</p>
      <?= $dpTable('series', 'Label (date / hour)', 'Views', 'label', 'value') ?>
      <button type="button" class="btn btn-ghost btn-sm dp-add" data-table="series">+ Add point</button>
      <button type="button" class="btn btn-ghost btn-sm" data-autofill="series">Auto Fill Graph</button>
    </div>

    <div class="card">
      <p class="eyebrow" style="margin-top:0">Key metrics trends</p>
      <p class="small">One row per day for each of the other four Key metrics tiles — tap a tile on the board to see its 7-day trend. Total play time in hours, average watch time in seconds, watched-full in %, new followers as counts. Leave a table empty if you don’t have that series.</p>
      <h3>Total play time (hours per day)</h3>
      <?= $dpTable('trend_total_play', 'Label (date)', 'Hours', 'label', 'value') ?>
      <button type="button" class="btn btn-ghost btn-sm dp-add" data-table="trend_total_play">+ Add point</button>
      <button type="button" class="btn btn-ghost btn-sm" data-autofill="trend_total_play">Auto Fill Graph</button>
      <h3 style="margin-top:18px">Average watch time (seconds per day)</h3>
      <?= $dpTable('trend_avg_watch', 'Label (date)', 'Seconds', 'label', 'value') ?>
      <button type="button" class="btn btn-ghost btn-sm dp-add" data-table="trend_avg_watch">+ Add point</button>
      <button type="button" class="btn btn-ghost btn-sm" data-autofill="trend_avg_watch">Auto Fill Graph</button>
      <h3 style="margin-top:18px">Watched full video (% per day)</h3>
      <?= $dpTable('trend_watched_full', 'Label (date)', '%', 'label', 'value') ?>
      <button type="button" class="btn btn-ghost btn-sm dp-add" data-table="trend_watched_full">+ Add point</button>
      <button type="button" class="btn btn-ghost btn-sm" data-autofill="trend_watched_full">Auto Fill Graph</button>
      <h3 style="margin-top:18px">New followers (per day)</h3>
      <?= $dpTable('trend_new_followers', 'Label (date)', 'Followers', 'label', 'value') ?>
      <button type="button" class="btn btn-ghost btn-sm dp-add" data-table="trend_new_followers">+ Add point</button>
      <button type="button" class="btn btn-ghost btn-sm" data-autofill="trend_new_followers">Auto Fill Graph</button>
    </div>

    <div class="card">
      <p class="eyebrow" style="margin-top:0">Retention rate</p>
      <p class="small">One row per point — time in seconds and % still watching. Or leave empty and use Generate AI below: it builds a starter curve from the avg watched % and duration you entered above, which you can then correct point by point in Editor Mode.</p>
      <?= $dpTable('retention', 'Time (s)', '% watching', 't', 'pct') ?>
      <button type="button" class="btn btn-ghost btn-sm dp-add" data-table="retention">+ Add point</button>
      <button type="button" class="btn btn-ghost btn-sm" data-autofill="retention">Auto Fill Graph</button>
    </div>

    <div class="card">
      <p class="eyebrow" style="margin-top:0">Traffic sources</p>
      <p class="small">Each filled group must total 100%. Leave all rows empty if you don’t have this data.</p>
      <?= $audGroup('traffic', [['label' => 'Search', 'pct' => ''], ['label' => 'For You', 'pct' => ''], ['label' => 'Other', 'pct' => ''], ['label' => 'Personal profile', 'pct' => ''], ['label' => 'Sound', 'pct' => ''], ['label' => 'Following', 'pct' => '']], false) ?>
    </div>

    <div class="card">
      <p class="eyebrow" style="margin-top:0">Search queries</p>
      <p class="small">Top search queries that brought viewers, with their share.</p>
      <?= $dpTable('search', 'Query', '%', 'label', 'pct', [], false) ?>
      <button type="button" class="btn btn-ghost btn-sm dp-add" data-table="search">+ Add query</button>
    </div>

    <p class="eyebrow">Viewers</p>
    <div class="card">
      <p class="eyebrow" style="margin-top:0">Audience</p>
      <label class="fl" for="country_preset">Country Preset</label>
      <select class="in" id="country_preset" name="country_preset">
        <?php foreach (['Tier 1 mostly', 'Pakistan', 'Tier 1 + Pakistan', 'Global mix'] as $opt): ?>
          <option <?= $ov('country_preset', 'Tier 1 mostly') === $opt ? 'selected' : '' ?>><?= e($opt) ?></option>
        <?php endforeach; ?>
      </select>
      <div class="field-note">This preset only labels how you describe your own audience data below. It never generates demographics, traffic or locations.</div>
      <label class="fl" for="country_limit">Country Limit</label>
      <input class="in" id="country_limit" name="country_limit" type="number" min="1" max="20" value="<?= e($ov('country_limit', '10')) ?>" style="max-width:180px">
      <div class="field-note">Maximum location rows stored from your own data (CSV import or the fields below).</div>
    </div>

    <details class="card">
      <summary>Viewer Split Overrides</summary>
      <p class="small">Shortcuts — enter only values from your own records. If you fill the full Viewer types / Gender / Locations rows below instead, those win over these shortcuts.</p>
      <div class="grid2">
        <div><label class="fl" for="ov_new">New viewers %</label><input class="in" id="ov_new" name="ov_new_viewers" type="number" min="0" max="100" step="0.1" value="<?= e($ov('ov_new_viewers')) ?>"></div>
        <div><label class="fl" for="ov_fol">Followers %</label><input class="in" id="ov_fol" name="ov_followers" type="number" min="0" max="100" step="0.1" value="<?= e($ov('ov_followers')) ?>"></div>
        <div><label class="fl" for="ov_male">Male %</label><input class="in" id="ov_male" name="ov_male" type="number" min="0" max="100" step="0.1" value="<?= e($ov('ov_male')) ?>"></div>
      </div>
      <label class="fl" for="ov_locations">Locations (your own data, one per line: Country: pct)</label>
      <textarea class="in" id="ov_locations" name="ov_locations" rows="3" placeholder="Pakistan: 100"><?= e($ov('ov_locations')) ?></textarea>
    </details>

    <div class="card">
      <p class="eyebrow" style="margin-top:0">Viewers — full detail</p>
      <h3>Viewer types</h3>
      <?= $audGroup('viewer_type', [['label' => 'New viewers', 'pct' => ''], ['label' => 'Returning viewers', 'pct' => ''], ['label' => 'Non-followers', 'pct' => ''], ['label' => 'Followers', 'pct' => '']]) ?>
      <h3 style="margin-top:18px">Gender</h3>
      <?= $audGroup('gender', [['label' => 'Male', 'pct' => ''], ['label' => 'Female', 'pct' => ''], ['label' => 'Other', 'pct' => '']]) ?>
      <h3 style="margin-top:18px">Age</h3>
      <?= $audGroup('age', [['label' => '18 - 24', 'pct' => ''], ['label' => '25 - 34', 'pct' => ''], ['label' => '35 - 44', 'pct' => ''], ['label' => '45 - 54', 'pct' => ''], ['label' => '55+', 'pct' => '']]) ?>
      <?php /* Round 19 Age total: live running total (see show.php). */ ?>
      <div class="small" data-age-total>Age total: —</div>
      <h3 style="margin-top:18px">Top locations</h3>
      <?= $audGroup('location', [], false) ?>
      <h3 style="margin-top:18px">City drill-down (country → cities)</h3>
      <?php /* Round 19 (GAP 15): cities grouped UNDER their country —
           country name + % first, then that country's cities. Same
           shape as the editor (show.php): the heading input is
           un-named, each city row carries its parent in a hidden
           input, so the posted children[parent/label/pct][] shape is
           unchanged. The flat table is gone — the grouped version
           fully replaces it (same field names, same server parse). */ ?>
      <?php
        $cityGroups = [];
        foreach ($crows as $c) {
            $par = (string)($c['parent'] ?? '');
            if (!isset($cityGroups[$par])) $cityGroups[$par] = [];
            $cityGroups[$par][] = $c;
        }
        if (!$cityGroups) $cityGroups = ['' => [['parent' => '', 'label' => '', 'pct' => '']]];
        $locPctByName = [];
        foreach (($old['audience']['location'] ?? []) as $lr) $locPctByName[strtolower(trim((string)($lr['label'] ?? '')))] = $lr['pct'] ?? null;
      ?>
      <div class="city-groups dp-group" data-kind="children" data-names="children[parent][],children[label][],children[pct][]">
        <?php foreach ($cityGroups as $par => $cities): ?>
        <div class="city-group">
          <div class="city-group-head">
            <input class="in city-parent" value="<?= e($par) ?>" placeholder="Country" aria-label="Country">
            <?php $lp = $locPctByName[strtolower(trim($par))] ?? null; if ($lp !== null && $lp !== ''): ?><span class="city-group-pct"><?= e(rtrim(rtrim(number_format((float)$lp, 1), '0'), '.')) ?>%</span><?php endif; ?>
            <button type="button" class="btn btn-ghost btn-sm city-add">+ Add city</button>
          </div>
          <?php foreach ($cities as $c): ?>
          <div class="city-row">
            <input type="hidden" class="city-parent-hidden" name="children[parent][]" value="<?= e((string)($c['parent'] ?? '')) ?>">
            <input class="in" name="children[label][]" value="<?= e((string)($c['label'] ?? '')) ?>" placeholder="City" aria-label="City">
            <input class="in" name="children[pct][]" type="text" inputmode="decimal" value="<?= e($fmtN($c['pct'] ?? null)) ?>" placeholder="%" aria-label="City share %">
            <button type="button" class="city-del" title="Delete city">✕</button>
          </div>
          <?php endforeach; ?>
        </div>
        <?php endforeach; ?>
        <button type="button" class="btn btn-ghost btn-sm" data-city-add-group>+ Add country</button>
      </div>
    </div>

    <p class="eyebrow">Engagement</p>
    <div class="card">
      <p class="eyebrow" style="margin-top:0">Engagement</p>
      <h3>Top words used in comments</h3>
      <?= $dpTable('words', 'Word', 'Count', 'word', 'cnt') ?>
      <button type="button" class="btn btn-ghost btn-sm dp-add" data-table="words">+ Add word</button>
      <h3 style="margin-top:18px">Likes timing</h3>
      <p class="small">When likes happened — time in seconds and % of total likes by then. Leave empty and Generate AI will build a starter curve peaking at the “Most liked at” time above, if you entered one.</p>
      <?= $dpTable('likes_series', 'Time (s)', '% of likes', 't', 'pct') ?>
      <button type="button" class="btn btn-ghost btn-sm dp-add" data-table="likes_series">+ Add point</button>
      <button type="button" class="btn btn-ghost btn-sm" data-autofill="likes_series">Auto Fill Graph</button>
    </div>

    <p class="eyebrow">Inspiration</p>
    <div class="card">
      <p class="eyebrow" style="margin-top:0">Creation Inspiration</p>
      <p class="small">Trending posts from TikTok Studio — rank is the row order (move rows up/down to re-rank). Enter real posts; leave the table empty if you don’t have them yet.</p>
      <div class="table-wrap"><table class="tbl dp-table dp-group" data-kind="inspiration" data-names="inspiration[title][],inspiration[author][],inspiration[likes][]"><thead><tr><th>Title</th><th>Author</th><th>Likes</th><th></th></tr></thead><tbody>
        <tr>
          <td><input class="in" name="inspiration[title][]" value=""></td>
          <td><input class="in" name="inspiration[author][]" value=""></td>
          <td><input class="in" name="inspiration[likes][]" type="text" inputmode="decimal" value=""></td>
          <td><button type="button" class="row-up" title="Move post up" style="border:none;background:none;cursor:pointer;font-size:14px;padding:0 2px">↑</button><button type="button" class="row-down" title="Move post down" style="border:none;background:none;cursor:pointer;font-size:14px;padding:0 2px">↓</button><button type="button" class="btn-icon dp-del" title="Delete post">✕</button></td>
        </tr>
      </tbody></table></div>
      <button type="button" class="btn btn-ghost btn-sm dp-add" data-table="inspiration">+ Add post</button>
    </div>

    <div class="card">
      <p class="eyebrow" style="margin-top:0">Notes</p>
      <label class="fl" for="description">Description / notes</label>
      <textarea class="in" id="description" name="description" rows="2" placeholder="Optional notes about this board."><?= e($ov('description')) ?></textarea>
      <?php /* No eligibility-notice field: the notice is not analytics
         and must never be entered or shown (user reversal, 2026-12-03). */ ?>
      <label class="fl" for="custom_text">Custom text (optional)</label>
      <input class="in" id="custom_text" name="custom_text" maxlength="500" value="<?= e($ov('custom_text')) ?>" placeholder="Custom text (optional)">
    </div>

    <?php /* Round 23: the Generate gate for the full form when a
       fetch review is in session — the buttons start disabled until
       Average watch time is filled (same gate as the link-tab
       review); pure manual entry is not gated. */ ?>
    <button class="btn btn-block btn-primary" type="submit" name="generate" value="exact"<?= $review ? ' disabled' : '' ?>>✦ &nbsp;Generate analytics</button>
    <?php if ($review): ?><p class="small" id="form-generate-note" style="text-align:center">Fill Average watch time (s) to enable</p><?php endif; ?>
    <div style="height:10px"></div>
    <button class="btn btn-block btn-ghost" type="submit" name="generate" value="ai"<?= $review ? ' disabled' : '' ?>>✦ &nbsp;Generate AI — starter curves from my numbers</button>
    <div style="height:10px"></div>
    <button class="btn btn-block btn-ghost" type="submit" name="generate" value="graphs"<?= $review ? ' disabled' : '' ?>>✦ &nbsp;Generate Graphs — build only the graphs/curves</button>
    <p class="small" style="text-align:center">Generate analytics saves exactly what you entered — blank fields get Temporary placeholders. Generate AI additionally fills <b>only</b> empty curves (retention, likes timing, views over time) and the derived total play time, using Gemini when a key is set (<?= GeminiClient::configured() ? 'Gemini is configured' : 'no Gemini key set — local starter formulas are used instead' ?>) and the local starter formulas otherwise. Generate Graphs builds <b>only</b> the graphs/curves from what you entered — nothing else is filled. All three never fill traffic, gender, age, locations, search queries or top words, and never invent a views trend from nothing (views over time is only interpolated between points you entered). Every starter point stays editable in Editor Mode — check it against your real record and correct it there.</p>
    <?php if ($review): ?>
    <p class="small" style="text-align:center">Saved as: <b>Apify fetch — TikTok Video Link</b>. Public fields came from the fetch; the rest is your own record.</p>
    <?php else: ?>
    <p class="small" style="text-align:center">Saved as: <b>Manual entry — your own record, not verified by TikTok</b>.</p>
    <?php endif; ?>
  </form>

  <div class="card">
    <h3>CSV import — your own TikTok Studio export</h3>
    <p>Upload a CSV in the documented template. You will preview every row and confirm before anything is saved. <a href="/docs/csv-template.csv" download>Download the CSV template</a> · <a href="/boards/csv">Import a CSV</a></p>
  </div>

  <div class="card">
    <h3>Demo dataset</h3>
    <p>Loads two clearly labelled sample boards (DEMO DATA) so you can see the layout. Demo data is never presented as real analytics.</p>
    <form method="post" action="/boards/demo"><?= Csrf::field() ?><button class="btn btn-ghost" type="submit">Load demo dataset</button></form>
  </div>
</div>

<div id="pane-link" <?= ($review && !$profileTab) ? '' : 'hidden' ?>>
  <?php if ($review): ?>
  <?php $reviewDesc = ($review['author'] ?? '') !== '' ? 'Fetched from TikTok Video Link. Author: @' . $review['author'] : 'Fetched from TikTok Video Link.'; ?>
  <div class="card" id="fetch-review"
       data-title="<?= e($review['title']) ?>"
       data-video-url="<?= e($review['video_url']) ?>"
       data-description="<?= e($reviewDesc) ?>"
       data-views="<?= e($review['views'] === null ? '' : (string)$review['views']) ?>"
       data-likes="<?= e($review['likes'] === null ? '' : (string)$review['likes']) ?>"
       data-comments="<?= e($review['comments'] === null ? '' : (string)$review['comments']) ?>"
       data-shares="<?= e($review['shares'] === null ? '' : (string)$review['shares']) ?>"
       data-saves="<?= e($review['saves'] === null ? '' : (string)$review['saves']) ?>"
       data-duration="<?= e($review['duration_s'] === null ? '' : (string)$review['duration_s']) ?>"
       data-posted-at="<?= e($review['posted_at'] ?? '') ?>">
    <?php $reviewVideo = upload_src($review['video_path'] ?? '', ['mp4', 'webm', 'mov']); ?>
    <?php if ($reviewVideo !== ''): ?>
    <div class="flash ok" id="fetch-banner">Public video details imported. Playable video ready.</div>
    <?php elseif (($review['video_preview_url'] ?? '') !== ''): ?>
    <div class="flash ok" id="fetch-banner">Public video details imported. Trying the fetched preview link…</div>
    <?php else: ?>
    <div class="flash ok">Public video details imported.</div>
    <?php endif; ?>
    <?php if ($reviewErrors): ?>
      <div class="flash err"><b>Could not generate — please fix these:</b><br><?= implode('<br>', array_map(fn($x) => e($x), $reviewErrors)) ?></div>
    <?php endif; ?>
    <?php if (($review['title'] ?? '') !== ''): ?><p class="review-title"><?= e($review['title']) ?></p><?php endif; ?>
    <?php if (($review['author'] ?? '') !== ''): ?><p class="small">Author: <b>@<?= e($review['author']) ?></b></p><?php endif; ?>
    <?php $reviewThumb = thumb_src($review['thumbnail_path'] ?? ''); ?>
    <?php /* Round 19: the review player is a PLAYER (not the top
       thumbnail) — same rule as the board players: the box takes the
       video's own aspect ratio (session dims from the fetch probe,
       else the thumbnail's dimensions, else the CSS 9:16 default). */ ?>
    <?php $reviewAspect = '';
    if (!empty($review['video_width']) && !empty($review['video_height'])) $reviewAspect = ' style="aspect-ratio:' . (int)$review['video_width'] . '/' . (int)$review['video_height'] . '"';
    else { $rtd = thumb_dims($review['thumbnail_path'] ?? ''); if ($rtd[0] && $rtd[1]) $reviewAspect = ' style="aspect-ratio:' . $rtd[0] . '/' . $rtd[1] . '"'; } ?>
    <?php if ($reviewVideo !== ''): ?>
      <?php /* Downloaded playable video (REMAINING 1): the fetch
         downloaded the video server-side into our own storage, so
         this player is same-origin and always plays — no expiring CDN
         link, no "Unable to play media". The JS error fallback still
         applies if the stored file ever fails. No poster (round 16):
         the wide TikTok cover crops left/right under cover — the
         paused player shows the video's own first frame instead.
         Round 17: the thumbnail <img> covers the video until it
         fires loadeddata/canplay (JS hides it on the event) — the
         review preview must never first-paint a black rectangle
         (loop test 16: black right after Fetch, self-healing after
         ~60s). The img never covers the video while it plays. */ ?>
      <div class="review-video-wrap" id="review-video-wrap"<?= $reviewAspect ?>><video id="review-video" class="review-video" playsinline preload="metadata" data-scrub-video src="<?= e($reviewVideo) ?>"></video><?php if ($reviewThumb !== ''): ?><img id="review-video-thumb" class="review-video-thumb" src="<?= e($reviewThumb) ?>" alt="Video thumbnail"><?php endif; ?><button type="button" class="bp-play" id="review-video-play" aria-label="Play video">▶</button></div>
      <?php /* Round 14: the review preview gets the SAME scrubber as the
         board's Retention/Likes previews (grey track, white round
         thumb, time left / duration right) — it follows playback and
         drag-seeks the video. The frame itself stays clean. */ ?>
      <?php if ($review['duration_s'] !== null): ?>
      <div class="bp-scrub" id="review-video-scrub">
        <input type="range" class="bp-range" data-scrub="review" min="0" max="<?= e((string)$review['duration_s']) ?>" step="0.1" value="0" aria-label="Scrub preview">
        <div class="bp-scrub-labels"><span data-scrub-read="review"><?= e(fmt_mmss2(0)) ?></span> <span data-scrub-end="review"><?= e(fmt_mmss2($review['duration_s'])) ?></span></div>
      </div>
      <?php endif; ?>
      <p class="small" id="review-video-note">Preview plays from the stored copy. Stored on the board when you generate — never an expiring link.</p>
      <?php if ($reviewThumb !== ''): ?>
      <div id="review-video-fallback" hidden>
        <img class="review-thumb" src="<?= e($reviewThumb) ?>" alt="Video thumbnail">
        <p class="small">No playable preview was returned for this link — the thumbnail above is the fetched cover image.</p>
      </div>
      <?php endif; ?>
    <?php elseif (($review['video_preview_url'] ?? '') !== ''): ?>
      <?php /* No stored copy (the download failed) — fall back to the
         expiring CDN link with the JS error fallback, as before. The
         banner above does NOT claim it is ready until the player
         actually loads. */ ?>
      <div class="review-video-wrap" id="review-video-wrap"<?= $reviewAspect ?>><video id="review-video" class="review-video" playsinline preload="metadata" referrerpolicy="no-referrer" data-scrub-video src="<?= e($review['video_preview_url']) ?>"></video><?php if ($reviewThumb !== ''): ?><img id="review-video-thumb" class="review-video-thumb" src="<?= e($reviewThumb) ?>" alt="Video thumbnail"><?php endif; ?><button type="button" class="bp-play" id="review-video-play" aria-label="Play video">▶</button></div>
      <?php if ($review['duration_s'] !== null): ?>
      <div class="bp-scrub" id="review-video-scrub">
        <input type="range" class="bp-range" data-scrub="review" min="0" max="<?= e((string)$review['duration_s']) ?>" step="0.1" value="0" aria-label="Scrub preview">
        <div class="bp-scrub-labels"><span data-scrub-read="review"><?= e(fmt_mmss2(0)) ?></span> <span data-scrub-end="review"><?= e(fmt_mmss2($review['duration_s'])) ?></span></div>
      </div>
      <?php endif; ?>
      <p class="small" id="review-video-note">Preview plays from the fetched link. The preview link may expire — the board keeps it so the player can try it there too, and shows the thumbnail still if it no longer plays.</p>
      <?php if ($reviewThumb !== ''): ?>
      <div id="review-video-fallback" hidden>
        <img class="review-thumb" src="<?= e($reviewThumb) ?>" alt="Video thumbnail">
        <p class="small">No playable preview was returned for this link — the thumbnail above is the fetched cover image.</p>
      </div>
      <?php endif; ?>
    <?php elseif ($reviewThumb !== ''): ?>
      <img class="review-thumb" src="<?= e($reviewThumb) ?>" alt="Video thumbnail">
      <p class="small">No playable preview was returned for this link — the thumbnail above is the fetched cover image.</p>
    <?php endif; ?>
    <div class="kv">
      <div><span class="k">Views</span><span class="v"><?= $review['views'] === null ? '—' : e(fmt_views_headline($review['views'])) ?></span></div>
      <div><span class="k">Likes</span><span class="v"><?= $review['likes'] === null ? '—' : e(fmt_headline($review['likes'])) ?></span></div>
      <div><span class="k">Comments</span><span class="v"><?= $review['comments'] === null ? '—' : e(fmt_headline($review['comments'])) ?></span></div>
      <div><span class="k">Shares</span><span class="v"><?= $review['shares'] === null ? '—' : e(fmt_headline($review['shares'])) ?></span></div>
      <div><span class="k">Saves</span><span class="v"><?= $review['saves'] === null ? '—' : e(fmt_headline($review['saves'])) ?></span></div>
      <div><span class="k">Duration</span><span class="v" data-review-duration><?= $review['duration_s'] === null ? '—' : e(fmt_duration($review['duration_s'])) ?></span></div>
      <div><span class="k">Uploaded at</span><span class="v"><?= ($review['posted_at'] ?? null) ? e(posted_label($review['posted_at'])) : '—' ?></span></div>
    </div>
    <p class="small review-disclaimer">The values above are the fetched public counts — not estimates. Watch-time, retention, audience and time-based graphs are <b>not</b> auto-generated here — a link fetch cannot provide them. Enter them from your own TikTok Studio record, in the form below or in Editor Mode after generating. Video links may expire.</p>
    <form method="post" action="/boards/fetch/generate">
      <?= Csrf::field() ?>
      <label class="fl" for="review-avg-watch">Average watch time (s)</label>
      <input class="in" id="review-avg-watch" name="avg_watch_time_s" type="text" inputmode="decimal" required placeholder="e.g. 4.2 — from your own TikTok Studio record">
      <label class="fl" for="review-new-followers">New followers (optional)</label>
      <input class="in" id="review-new-followers" name="new_followers" type="text" inputmode="decimal" placeholder="e.g. 707">
      <div style="height:14px"></div>
      <div class="review-generate-bar">
        <button class="btn btn-block btn-primary" type="submit" id="review-generate" disabled>✦ &nbsp;Generate analytics</button>
        <p class="small" id="review-generate-note" style="text-align:center">Fill Average watch time (s) to enable</p>
        <p class="small" style="text-align:center">Generate opens the complete analytic: sections the fetch cannot provide are filled with placeholder values (marked Draft) to correct in Editor Mode from your real TikTok Studio record.</p>
      </div>
    </form>
    <button class="btn btn-block btn-ghost" type="button" id="review-in-form">Review in form</button>
    <p class="small" style="text-align:center">“Review in form” opens the full form with every fetched value pre-filled — only Average watch time and New followers stay blank for you to enter.</p>
  </div>
  <?php endif; ?>
  <form method="post" action="/boards/fetch">
    <?= Csrf::field() ?>
    <div class="card">
      <label class="fl" for="tiktok_url">TikTok Video Link</label>
      <input class="in" id="tiktok_url" name="tiktok_url" type="url" required placeholder="https://www.tiktok.com/@creator/video/…">
      <div style="height:14px"></div>
      <button class="btn" type="submit" <?= ApifyClient::configured() ? '' : 'disabled' ?>>Fetch video</button>
      <p class="small" id="fetch-status" hidden>Fetching video… This can take 10–30 seconds… Running both Apify actors and downloading the playable video.</p>
      <p style="margin-top:14px">Each fetch runs both Apify actors and uses your Apify balance. Download links expire after a few hours.</p>
      <?php if (!ApifyClient::configured()): ?>
        <div class="flash err">TikTok Video Link fetch is not configured: set the key in <a href="/admin/apify">Admin Panel → Apify settings</a>, or as <code>APIFY_API_KEY</code> / <code>APIFY_ACTOR_ID</code> environment variables. A link fetch only provides public fields (title, thumbnail, duration, posted date, author, views, likes, comments, shares, saves) — detailed data (retention, traffic, demographics) is not available from a link and will get Temporary placeholders to correct in Editor Mode.</div>
      <?php else: ?>
        <div class="flash ok">Apify is configured. A fetch provides public fields only; detailed data will show as Not available unless you import your own TikTok Studio export (CSV).</div>
      <?php endif; ?>
      <p class="small">After a fetch, open the board and use Editor Mode (TikTok Studio button) to correct any wrong value or fill in the missing detail from your own TikTok Studio record.</p>
    </div>
  </form>
</div>

<?php /* Profile Step 1 — "TikTok Profile Link" pane (additive). Its tab
   button carries data-profile-tab (NOT data-mode) so the shared app.js
   tab switcher never sees it; the profile-only script below owns the
   three-way switch. The video panes above are untouched. */ ?>
<div id="pane-profile" <?= $profileTab ? '' : 'hidden' ?>>
  <?php $jobId = (int)($profileJobId ?? 0); $jobStatus = $profileJobStatus ?? null;
  $jobRunning = $jobStatus !== null && in_array($jobStatus['status'] ?? '', ['queued', 'running'], true); ?>
  <style>
  /* fix36: fetch-job spinner — inline here (NOT app.css) so the shell
     bundle is untouched and CACHE stays v78. */
  .fetch-spinner{display:inline-block;width:22px;height:22px;flex:none;border:3px solid #e5e7eb;border-top-color:#111827;border-radius:50%;animation:fetch-spin .9s linear infinite}
  @keyframes fetch-spin{to{transform:rotate(360deg)}}
  </style>
  <?php if ($jobRunning): ?>
  <div class="card" id="profile-fetch-progress">
    <div style="display:flex;gap:12px;align-items:center">
      <span class="fetch-spinner" aria-hidden="true"></span>
      <div>
        <p class="review-title" style="margin:0">Fetching @<?= e((string)($jobStatus['username'] ?? '')) ?>…</p>
        <p class="small" id="profile-fetch-progress-text" style="margin:2px 0 0"><?= e((string)($jobStatus['progress_text'] ?? 'Fetching…')) ?></p>
      </div>
    </div>
    <p class="small" style="margin:10px 0 0">All 25 videos' details, thumbnails and the avatar are fetched, and the latest 10 videos are downloaded, before Generate appears — this usually takes 4–10 minutes. Please wait, do not close this page.</p>
  </div>
  <?php elseif ($jobStatus !== null && ($jobStatus['status'] ?? '') === 'failed'): ?>
  <div class="card" id="profile-fetch-progress">
    <div class="flash err"><?= e(($jobStatus['error'] ?? '') !== '' ? (string)$jobStatus['error'] : 'The fetch failed.') ?><?php if (($jobStatus['failed_at'] ?? '') !== ''): ?> (failed <?= e((string)$jobStatus['failed_at']) ?>)<?php endif; ?></div>
    <p class="small">Try the fetch again — the form below is ready.</p>
  </div>
  <?php endif; ?>
  <?php if ($profileReview ?? null): ?>
  <div class="card" id="profile-review">
    <div class="flash ok">Profile details imported. Review them, then Generate opens the profile page.</div>
    <?php $prAvatar = thumb_src($profileReview['avatar_path'] ?? ''); if ($prAvatar === '') $prAvatar = (string)($profileReview['avatar_url'] ?? ''); ?>
    <div style="display:flex;gap:14px;align-items:center">
      <?php if ($prAvatar !== ''): ?><img src="<?= e($prAvatar) ?>" alt="Profile avatar" style="width:72px;height:72px;border-radius:50%;object-fit:cover;flex:none"><?php endif; ?>
      <div>
        <?php if (($profileReview['display_name'] ?? '') !== ''): ?><p class="review-title" style="margin:0"><?= e($profileReview['display_name']) ?></p><?php endif; ?>
        <?php if (($profileReview['username'] ?? '') !== ''): ?><p class="small" style="margin:2px 0 0">@<?= e($profileReview['username']) ?></p><?php endif; ?>
        <?php if (($profileReview['bio'] ?? '') !== ''): ?><p class="small" style="margin:2px 0 0"><?= e($profileReview['bio']) ?></p><?php endif; ?>
      </div>
    </div>
    <div class="kv" style="margin-top:12px">
      <div><span class="k">Following</span><span class="v"><?= ($profileReview['following'] ?? null) === null ? '—' : e(number_format((int)$profileReview['following'])) ?></span></div>
      <div><span class="k">Followers</span><span class="v"><?= ($profileReview['followers'] ?? null) === null ? '—' : e(number_format((int)$profileReview['followers'])) ?></span></div>
      <div><span class="k">Likes</span><span class="v"><?= ($profileReview['likes'] ?? null) === null ? '—' : e(number_format((int)$profileReview['likes'])) ?></span></div>
      <div><span class="k">Videos fetched</span><span class="v"><?= e((string)count($profileReview['videos'] ?? [])) ?></span></div>
    </div>
    <?php /* fix66 — the review states HONESTLY how many video files
         were downloaded and how many load on demand: the fetch
         downloads files only for the top 10 videos, so "25 videos
         downloaded" would be a lie. The counts come from the review
         itself (local_path per downloaded video, on_demand per lazy
         video), never from a guess. */ ?>
    <?php $prDl = 0; $prOd = 0; foreach (($profileReview['videos'] ?? []) as $prV) { if (!is_array($prV)) continue; if (!empty($prV['local_path'])) $prDl++; if (!empty($prV['on_demand'])) $prOd++; } ?>
    <?php if ($prOd > 0): ?><p class="small" style="margin:8px 0 0"><?= $prDl ?> videos downloaded, <?= $prOd ?> load on demand — tap a video in the player to load it.</p><?php endif; ?>
    <?php $prSources = is_array($profileReview['field_sources'] ?? null) ? $profileReview['field_sources'] : [];
    $prStatus = is_array($profileReview['source_status'] ?? null) ? $profileReview['source_status'] : [];
    if ($prSources !== []):
      // fix56 — which source supplied each field, and which second
      // source failed (with its short error kind). A field no source
      // supplied reads Temporary; the failed line says why, so the
      // next "Followers not provided" is diagnosable from this card.
      $prSrcLabels = ['display_name' => 'Name', 'bio' => 'Bio', 'avatar_url' => 'Avatar', 'following' => 'Following', 'followers' => 'Followers', 'likes' => 'Likes', 'video_count' => 'Video count', 'verified' => 'Verified'];
      $prSrcNames = ['apify' => 'Apify', 'tikwm' => 'TikWM', 'novi' => 'Novi'];
      $prParts = [];
      foreach ($prSrcLabels as $prK => $prLabel) {
          $prS = (string)($prSources[$prK] ?? '');
          $prParts[] = $prLabel . ' — ' . ($prS !== '' ? ($prSrcNames[$prS] ?? $prS) : 'Temporary');
      }
      $prFailed = [];
      foreach (['tikwm' => 'TikWM', 'tikwm_posts' => 'TikWM videos', 'novi' => 'Novi'] as $prK => $prLabel) {
          $prSt = (string)($prStatus[$prK] ?? '');
          if (str_starts_with($prSt, 'failed:')) $prFailed[] = $prLabel . ' ' . substr($prSt, 7, 120);
      }
    ?>
      <p class="small" style="margin:8px 0 0">Sources: <?= e(implode(' · ', $prParts)) ?></p>
      <?php if ($prFailed !== []): ?><p class="small" style="margin:2px 0 0">Second sources that failed: <?= e(implode('; ', $prFailed)) ?> — those fields stay Temporary until corrected in Edit Mode.</p><?php endif; ?>
    <?php endif; ?>
    <?php if ($jobStatus !== null && ($jobStatus['videos_failed'] ?? 0) > 0): ?>
      <p class="small" style="margin:8px 0 0"><?= (int)$jobStatus['videos_failed'] ?> video(s) could not be downloaded and were skipped: <?= e(implode(', ', array_slice($jobStatus['failed_titles'] ?? [], 0, 5))) ?><?= count($jobStatus['failed_titles'] ?? []) > 5 ? '…' : '' ?></p>
    <?php endif; ?>
    <p class="small review-disclaimer">The values above are the fetched public profile — not estimates. Anything the fetch could not provide is filled with temporary placeholder data (marked Temporary) to correct in Edit Mode from your real TikTok profile. Studio numbers (Post views / Net followers / Likes) are never fetched — enter them from your own TikTok Studio record in Studio Editor Mode.</p>
    <form method="post" action="/profiles/generate">
      <?= Csrf::field() ?>
      <?php if ($jobId > 0): ?><input type="hidden" name="job" value="<?= $jobId ?>"><?php endif; ?>
      <button class="btn btn-block btn-primary" type="submit">✦ &nbsp;Generate profile</button>
      <p class="small" style="text-align:center">Generate opens the profile page.</p>
    </form>
  </div>
  <?php endif; ?>
  <form method="post" action="/profiles/fetch" id="profile-fetch-form">
    <?= Csrf::field() ?>
    <div class="card">
      <label class="fl" for="profile_username">TikTok username</label>
      <input class="in" id="profile_username" name="profile_username" type="text" autocomplete="off" placeholder="vaultclips9">
      <label class="fl" for="profile_url">Profile link</label>
      <input class="in" id="profile_url" name="profile_url" type="url" placeholder="https://www.tiktok.com/@vaultclips9">
      <p class="small">Enter either one — username or profile link. The fetch reads the public profile (avatar, name, bio, counts, video grid) via Apify. All 25 videos' details are fetched and the latest 10 videos are downloaded in the background before Generate appears (usually 4–10 minutes).</p>
      <div style="height:14px"></div>
      <button class="btn" type="submit" id="profile-fetch-btn" <?= (ApifyClient::configured() && !$jobRunning) ? '' : 'disabled' ?>>Fetch Profile</button>
      <p class="small" id="profile-fetch-status" hidden>Fetching profile… The fetch runs in the background — all 25 videos' details are fetched and the latest 10 videos are downloaded before Generate appears (usually 4–10 minutes). Please wait, do not close this page.</p>
      <?php if ($jobRunning): ?>
        <p class="small">A fetch is already running — wait for it to finish before starting another.</p>
      <?php endif; ?>
      <?php if (!ApifyClient::configured()): ?>
        <div class="flash err">Profile fetch is not configured: set the key in <a href="/admin/apify">Admin Panel → Apify settings</a>, or as <code>APIFY_API_KEY</code> / <code>APIFY_ACTOR_ID</code> environment variables.</div>
      <?php else: ?>
        <div class="flash ok">Apify is configured. A fetch provides public profile fields only; Studio numbers are never fetched.</div>
      <?php endif; ?>
      <p class="small">After Generate, open the profile page and use Edit Mode (pencil, top left, or the three-lines menu) to correct any wrong value from your real TikTok profile.</p>
    </div>
  </form>
</div>
<script>
/* Profile Step 1 — profile-only tab switching + fetch progress. This
   script touches ONLY the profile tab/pane/form; the shared app.js
   [data-mode] switcher owns Form / TikTok Video Link and never sees
   the profile button (no data-mode on it). */
(function () {
  var segProfile = document.querySelector('[data-profile-tab]');
  var paneProfile = document.getElementById('pane-profile');
  var paneForm = document.getElementById('pane-form');
  var paneLink = document.getElementById('pane-link');
  var segBtns = document.querySelectorAll('[data-mode]');
  if (!segProfile || !paneProfile) return;
  segProfile.addEventListener('click', function () {
    paneProfile.hidden = false;
    if (paneForm) paneForm.hidden = true;
    if (paneLink) paneLink.hidden = true;
    segProfile.classList.add('on');
    segBtns.forEach(function (b) { b.classList.remove('on'); });
  });
  segBtns.forEach(function (b) {
    b.addEventListener('click', function () {
      paneProfile.hidden = true;
      segProfile.classList.remove('on');
    });
  });
  var form = document.getElementById('profile-fetch-form');
  if (form) form.addEventListener('submit', function () {
    var btn = document.getElementById('profile-fetch-btn');
    var st = document.getElementById('profile-fetch-status');
    if (btn) btn.disabled = true;
    if (st) st.hidden = false;
  });
  // fix36: poll the background fetch job while it runs (every 3s);
  // the page reloads when it completes (review card + Generate
  // appear) or fails (honest error). The job id/status are rendered
  // by the server — no job, no polling.
  var jobId = <?= (int)($profileJobId ?? 0) ?>;
  var jobStatus = <?= json_encode((string)(($profileJobStatus ?? [])['status'] ?? '')) ?>;
  if (jobId > 0 && (jobStatus === 'queued' || jobStatus === 'running')) {
    var pollText = document.getElementById('profile-fetch-progress-text');
    var poll = setInterval(function () {
      fetch('/profiles/fetch/status?job=' + jobId, {credentials: 'same-origin'})
        .then(function (r) { return r.json(); })
        .then(function (d) {
          // fix68 (2026-12-09) — a !ok answer (e.g. 404 not_found: the
          // job row vanished when a container restart rolled the DB
          // back to the last backup) used to silently STOP polling
          // and leave the page frozen on its last status text — live
          // job 41 showed "Filling in the details" for 26 min after
          // its worker was OOM-killed, because the poll had 404'd and
          // quit. Reload instead: the server renders the TRUE state
          // (the failure banner, or the clean form when the job is
          // gone), and a still-running job just resumes polling.
          if (!d || !d.ok) { clearInterval(poll); if (window.__fxSoftRefresh) window.__fxSoftRefresh(); return; } // fix177: reload/loading line kabhi nahi
          if (pollText && d.progress_text) pollText.textContent = d.progress_text;
          if (d.status === 'complete' || d.status === 'failed') {
            clearInterval(poll);
            if (window.__fxSoftRefresh) window.__fxSoftRefresh(); // fix177: reload/loading line kabhi nahi
          }
        })
        .catch(function () { /* next poll retries; a dead worker is swept server-side */ });
    }, 3000);
  }
})();
</script>
