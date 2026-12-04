<?php // Screen D — Create: full manual entry + Generate AI starter.
// Every field of a real TikTok Studio board can be entered here from the
// user's own record (second phone), then Generate saves exactly what was
// entered — blank stays Not available, nothing invented. Generate AI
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
$dpTable = function (string $kind, string $c1, string $c2, string $n1, string $n2, array $defaults = []) use ($old, $fmtN) {
    $rows = $old ? ($old[$kind] ?? []) : [];
    if (!$rows) $rows = $defaults;
    if (!$rows) $rows = [[$n1 => '', $n2 => '']];
    $out = '<div class="table-wrap"><table class="tbl dp-table dp-group" data-kind="' . e($kind) . '"><thead><tr><th>' . e($c1) . '</th><th>' . e($c2) . '</th><th></th></tr></thead><tbody>';
    foreach ($rows as $r) {
        $out .= '<tr><td><input class="in" name="' . e($kind) . '[' . e($n1) . '][]" value="' . e((string)($r[$n1] ?? '')) . '"></td>'
            . '<td><input class="in" name="' . e($kind) . '[' . e($n2) . '][]" type="text" inputmode="decimal" value="' . e($fmtN($r[$n2] ?? null)) . '"></td>'
            . '<td><button type="button" class="btn-icon dp-del" title="Delete point">✕</button></td></tr>';
    }
    return $out . '</tbody></table></div>';
};
// One editable audience row group (red X, label + % inputs, blue bar).
$audGroup = function (string $kind, array $defaults = []) use ($old, $fmtN) {
    $rows = $old ? ($old['audience'][$kind] ?? []) : [];
    if (!$rows) $rows = $defaults;
    if (!$rows) $rows = [['label' => '', 'pct' => '']];
    $out = '<div class="ed-rows dp-group" data-kind="' . e($kind) . '">';
    foreach ($rows as $r) {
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
$crows = $old ? ($old['children'] ?? []) : [];
if (!$crows) $crows = [['parent' => '', 'label' => '', 'pct' => '']];
?>
<p><a href="/boards">← Back to archive</a></p>
<p class="eyebrow">New Board</p>
<h1 class="display">Auto-generate <span class="grad">TikTok analytics</span></h1>
<p class="lede">Enter the full record from your own TikTok Studio — every section below. Charts are generated only from data you actually enter. Anything missing shows as “Not available from this data source” — nothing is invented.</p>

<div class="seg" role="tablist">
  <button type="button" class="<?= $review ? '' : 'on' ?>" data-mode="form">Form</button>
  <button type="button" class="<?= $review ? 'on' : '' ?>" data-mode="link">TikTok link</button>
</div>

<div id="pane-form" <?= $review ? 'hidden' : '' ?>>
  <form method="post" action="/boards" enctype="multipart/form-data">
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
    <div class="card">
      <label class="fl" for="title">Video Title</label>
      <input class="in" id="title" name="title" required placeholder="e.g. Morning routine POV" maxlength="255" value="<?= e($ov('title')) ?>">
      <div class="grid2">
        <div>
          <label class="fl">Thumbnail</label>
          <input class="in" type="file" name="thumbnail" accept="image/*">
          <div class="field-note">Optional. Stored in the workspace, never shared.</div>
        </div>
        <div>
          <label class="fl">Video (optional)</label>
          <input class="in" type="file" name="video" accept="video/*">
          <div class="field-note">Optional preview file for your own records.</div>
        </div>
      </div>
    </div>

    <div class="card">
      <p class="eyebrow" style="margin-top:0">Performance</p>
      <p class="small">Enter only values from your own records. Leave a field blank if you don’t have that value — it will show as Not available, never guessed. You can type values the way TikTok Studio shows them — “5k”, “1.4M”, “21s”, “1d:5h:13m”, “0%”.</p>
      <div class="grid2">
        <div><label class="fl" for="views">Views</label><input class="in" id="views" name="views" type="text" inputmode="decimal" value="<?= e($ov('metrics.views')) ?>"></div>
        <div><label class="fl" for="avg_watch">Avg watch time</label><input class="in" id="avg_watch" name="avg_watch_time_s" type="text" inputmode="decimal" placeholder="e.g. 21s" value="<?= e($ov('metrics.avg_watch_time_s')) ?>"></div>
        <div><label class="fl" for="duration">Video duration (s)</label><input class="in" id="duration" name="video_duration_s" type="text" inputmode="decimal" value="<?= e($ov('metrics.video_duration_s')) ?>"></div>
        <div><label class="fl" for="followers">New followers</label><input class="in" id="followers" name="new_followers" type="text" inputmode="decimal" value="<?= e($ov('metrics.new_followers')) ?>"></div>
        <div><label class="fl" for="likes">Likes</label><input class="in" id="likes" name="likes" type="text" inputmode="decimal" value="<?= e($ov('metrics.likes')) ?>"></div>
        <div><label class="fl" for="comments">Comments</label><input class="in" id="comments" name="comments" type="text" inputmode="decimal" value="<?= e($ov('metrics.comments')) ?>"></div>
        <div><label class="fl" for="shares">Shares</label><input class="in" id="shares" name="shares" type="text" inputmode="decimal" value="<?= e($ov('metrics.shares')) ?>"></div>
        <div><label class="fl" for="saves">Saves</label><input class="in" id="saves" name="saves" type="text" inputmode="decimal" value="<?= e($ov('metrics.saves')) ?>"></div>
        <div><label class="fl" for="total_play">Total play time</label><input class="in" id="total_play" name="total_play_time_s" type="text" inputmode="decimal" placeholder="e.g. 1d:5h:13m" value="<?= e($ov('metrics.total_play_time_s')) ?>"></div>
        <div><label class="fl" for="watched_full">Watched full video (%)</label><input class="in" id="watched_full" name="watched_full_pct" type="text" inputmode="decimal" placeholder="e.g. 0%" value="<?= e($ov('metrics.watched_full_pct')) ?>"></div>
        <div><label class="fl" for="avg_watched">Avg watched (%)</label><input class="in" id="avg_watched" name="avg_watched_pct" type="text" inputmode="decimal" placeholder="e.g. 48%" value="<?= e($ov('metrics.avg_watched_pct')) ?>"></div>
        <div><label class="fl" for="most_stopped">Most stopped at</label><input class="in" id="most_stopped" name="most_stopped_at" type="text" placeholder="e.g. 0:07" value="<?= e($ov('metrics.most_stopped_at')) ?>"></div>
        <div><label class="fl" for="most_liked">Most liked at</label><input class="in" id="most_liked" name="most_liked_at" type="text" placeholder="e.g. 0:26" value="<?= e($ov('metrics.most_liked_at')) ?>"></div>
        <div><label class="fl" for="total_viewers">Total viewers</label><input class="in" id="total_viewers" name="total_viewers" type="text" inputmode="decimal" value="<?= e($ov('metrics.total_viewers')) ?>"></div>
        <div><label class="fl" for="total_viewers_delta">Total viewers change</label><input class="in" id="total_viewers_delta" name="total_viewers_delta" type="text" inputmode="decimal" placeholder="e.g. 928" value="<?= e($ov('metrics.total_viewers_delta')) ?>"></div>
        <div><label class="fl" for="total_viewers_delta_label">Change label</label><input class="in" id="total_viewers_delta_label" name="total_viewers_delta_label" maxlength="40" placeholder="vs 1d ago" value="<?= e($ov('metrics.total_viewers_delta_label')) ?>"></div>
      </div>
      <label class="fl" for="metrics_updated_on">Metrics updated on</label>
      <input class="in" id="metrics_updated_on" name="metrics_updated_on" type="date" value="<?= e($ov('metrics_updated_on')) ?>">
      <label class="fl" for="uploaded_at">Uploaded at</label>
      <input class="in" id="uploaded_at" name="uploaded_at" type="datetime-local" value="<?= e($ov('uploaded_at', gmdate('Y-m-d\TH:i'))) ?>">
      <label class="fl" for="video_url">Video URL</label>
      <input class="in" id="video_url" name="video_url" type="url" placeholder="https://www.tiktok.com/@creator/video/…" value="<?= e($ov('video_url')) ?>">
      <label class="fl" for="description">Description / notes</label>
      <textarea class="in" id="description" name="description" rows="2" placeholder="Optional notes about this board."><?= e($ov('description')) ?></textarea>
    </div>

    <div class="card">
      <p class="eyebrow" style="margin-top:0">Views over time</p>
      <p class="small">One row per point — label (date / hour) and views. Leave the table empty if you don’t have this series.</p>
      <?= $dpTable('series', 'Label (date / hour)', 'Views', 'label', 'value') ?>
      <button type="button" class="btn btn-ghost btn-sm dp-add" data-table="series">+ Add point</button>
    </div>

    <div class="card">
      <p class="eyebrow" style="margin-top:0">Retention rate</p>
      <p class="small">One row per point — time in seconds and % still watching. Or leave empty and use Generate AI below: it builds a starter curve from the avg watched % and duration you entered above, which you can then correct point by point in Editor Mode.</p>
      <?= $dpTable('retention', 'Time (s)', '% watching', 't', 'pct') ?>
      <button type="button" class="btn btn-ghost btn-sm dp-add" data-table="retention">+ Add point</button>
    </div>

    <div class="card">
      <p class="eyebrow" style="margin-top:0">Traffic sources</p>
      <p class="small">Each filled group must total 100%. Leave all rows empty if you don’t have this data.</p>
      <?= $audGroup('traffic', [['label' => 'For You', 'pct' => ''], ['label' => 'Search', 'pct' => ''], ['label' => 'Personal profile', 'pct' => ''], ['label' => 'Following', 'pct' => '']]) ?>
    </div>

    <div class="card">
      <p class="eyebrow" style="margin-top:0">Search queries</p>
      <p class="small">Top search queries that brought viewers, with their share.</p>
      <?= $dpTable('search', 'Query', '%', 'label', 'pct') ?>
      <button type="button" class="btn btn-ghost btn-sm dp-add" data-table="search">+ Add query</button>
    </div>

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
      <input class="in" id="country_limit" name="country_limit" type="number" min="1" max="20" value="<?= e($ov('country_limit', '6')) ?>" style="max-width:180px">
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
      <?= $audGroup('age', [['label' => '18-24', 'pct' => ''], ['label' => '25-34', 'pct' => ''], ['label' => '35-44', 'pct' => ''], ['label' => '45-54', 'pct' => ''], ['label' => '55+', 'pct' => '']]) ?>
      <h3 style="margin-top:18px">Top locations</h3>
      <?= $audGroup('location', []) ?>
      <h3 style="margin-top:18px">City drill-down (country → cities)</h3>
      <div class="table-wrap"><table class="tbl dp-table dp-group" data-kind="children"><thead><tr><th>Country</th><th>City</th><th>%</th><th></th></tr></thead><tbody>
        <?php foreach ($crows as $c): ?><tr>
          <td><input class="in" name="children[parent][]" value="<?= e((string)($c['parent'] ?? '')) ?>"></td>
          <td><input class="in" name="children[label][]" value="<?= e((string)($c['label'] ?? '')) ?>"></td>
          <td><input class="in" name="children[pct][]" type="text" inputmode="decimal" value="<?= e($fmtN($c['pct'] ?? null)) ?>"></td>
          <td><button type="button" class="btn-icon dp-del" title="Delete row">✕</button></td>
        </tr><?php endforeach; ?>
      </tbody></table></div>
      <button type="button" class="btn btn-ghost btn-sm dp-add" data-table="children">+ Add city</button>
    </div>

    <div class="card">
      <p class="eyebrow" style="margin-top:0">Engagement</p>
      <h3>Top words used in comments</h3>
      <?= $dpTable('words', 'Word', 'Count', 'word', 'cnt') ?>
      <button type="button" class="btn btn-ghost btn-sm dp-add" data-table="words">+ Add word</button>
      <h3 style="margin-top:18px">Likes timing</h3>
      <p class="small">When likes happened — time in seconds and % of total likes by then. Leave empty and Generate AI will build a starter curve peaking at the “Most liked at” time above, if you entered one.</p>
      <?= $dpTable('likes_series', 'Time (s)', '% of likes', 't', 'pct') ?>
      <button type="button" class="btn btn-ghost btn-sm dp-add" data-table="likes_series">+ Add point</button>
      <h3 style="margin-top:18px">Shares timing</h3>
      <?= $dpTable('shares_series', 'Time (s)', '% of shares', 't', 'pct') ?>
      <button type="button" class="btn btn-ghost btn-sm dp-add" data-table="shares_series">+ Add point</button>
    </div>

    <div class="card">
      <p class="eyebrow" style="margin-top:0">Notes</p>
      <?php /* No eligibility-notice field: the notice is not analytics
         and must never be entered or shown (user reversal, 2026-12-03). */ ?>
      <label class="fl" for="custom_text">Custom text (optional)</label>
      <input class="in" id="custom_text" name="custom_text" maxlength="500" value="<?= e($ov('custom_text')) ?>" placeholder="Custom text (optional)">
    </div>

    <button class="btn btn-block btn-primary" type="submit" name="generate" value="exact">✦ &nbsp;Generate analytics</button>
    <div style="height:10px"></div>
    <button class="btn btn-block btn-ghost" type="submit" name="generate" value="ai">✦ &nbsp;Generate AI — starter curves from my numbers</button>
    <div style="height:10px"></div>
    <button class="btn btn-block btn-ghost" type="submit" name="generate" value="graphs">✦ &nbsp;Generate Graphs — build only the graphs/curves</button>
    <p class="small" style="text-align:center">Generate analytics saves exactly what you entered — blank stays Not available. Generate AI additionally fills <b>only</b> empty curves (retention, likes/shares timing, views over time) and the derived total play time, using Gemini when a key is set (<?= GeminiClient::configured() ? 'Gemini is configured' : 'no Gemini key set — local starter formulas are used instead' ?>) and the local starter formulas otherwise. Generate Graphs builds <b>only</b> the graphs/curves from what you entered — nothing else is filled. All three never fill traffic, gender, age, locations, search queries or top words, and never invent a views trend from nothing (views over time is only interpolated between points you entered). Every starter point stays editable in Editor Mode — check it against your real record and correct it there.</p>
    <p class="small" style="text-align:center">Saved as: <b>Manual entry — your own record, not verified by TikTok</b>.</p>
  </form>

  <div class="card">
    <h3>CSV import — your own TikTok Studio export</h3>
    <p>Upload a CSV in the documented template. You will preview every row and confirm before anything is saved. <a href="/docs/csv-template.csv">Download the CSV template</a> · <a href="/boards/csv">Import a CSV</a></p>
  </div>

  <div class="card">
    <h3>Demo dataset</h3>
    <p>Loads two clearly labelled sample boards (DEMO DATA) so you can see the layout. Demo data is never presented as real analytics.</p>
    <form method="post" action="/boards/demo"><?= Csrf::field() ?><button class="btn btn-ghost" type="submit">Load demo dataset</button></form>
  </div>
</div>

<div id="pane-link" <?= $review ? '' : 'hidden' ?>>
  <?php if ($review): ?>
  <?php $reviewDesc = ($review['author'] ?? '') !== '' ? 'Fetched from TikTok link. Author: @' . $review['author'] : 'Fetched from TikTok link.'; ?>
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
      <div class="review-video-wrap" id="review-video-wrap"><video id="review-video" class="review-video" playsinline preload="metadata" data-scrub-video src="<?= e($reviewVideo) ?>"></video><?php if ($reviewThumb !== ''): ?><img id="review-video-thumb" class="review-video-thumb" src="<?= e($reviewThumb) ?>" alt="Video thumbnail"><?php endif; ?><button type="button" class="bp-play" id="review-video-play" aria-label="Play video">▶</button></div>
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
      <div class="review-video-wrap" id="review-video-wrap"><video id="review-video" class="review-video" playsinline preload="metadata" referrerpolicy="no-referrer" data-scrub-video src="<?= e($review['video_preview_url']) ?>"></video><?php if ($reviewThumb !== ''): ?><img id="review-video-thumb" class="review-video-thumb" src="<?= e($reviewThumb) ?>" alt="Video thumbnail"><?php endif; ?><button type="button" class="bp-play" id="review-video-play" aria-label="Play video">▶</button></div>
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
      <div><span class="k">Views</span><span class="v"><?= $review['views'] === null ? '—' : e(fmt_headline($review['views'])) ?></span></div>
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
      <label class="fl" for="tiktok_url">TikTok video link</label>
      <input class="in" id="tiktok_url" name="tiktok_url" type="url" required placeholder="https://www.tiktok.com/@creator/video/…">
      <div style="height:14px"></div>
      <button class="btn" type="submit" <?= ApifyClient::configured() ? '' : 'disabled' ?>>Fetch video</button>
      <p class="small" id="fetch-status" hidden>Fetching video… This can take 10–30 seconds… Running both Apify actors and downloading the playable video.</p>
      <p style="margin-top:14px">Each fetch runs both Apify actors and uses your Apify balance. Download links expire after a few hours.</p>
      <?php if (!ApifyClient::configured()): ?>
        <div class="flash err">TikTok link fetch is not configured: set the key in <a href="/admin/apify">Admin Panel → Apify settings</a>, or as <code>APIFY_API_KEY</code> / <code>APIFY_ACTOR_ID</code> environment variables. A link fetch only provides public fields (title, thumbnail, duration, posted date, author, views, likes, comments, shares, saves) — detailed data (retention, traffic, demographics) is not available from a link and will show as Not available.</div>
      <?php else: ?>
        <div class="flash ok">Apify is configured. A fetch provides public fields only; detailed data will show as Not available unless you import your own TikTok Studio export (CSV).</div>
      <?php endif; ?>
      <p class="small">After a fetch, open the board and use Editor Mode (TikTok Studio button) to correct any wrong value or fill in the missing detail from your own TikTok Studio record.</p>
    </div>
  </form>
</div>
