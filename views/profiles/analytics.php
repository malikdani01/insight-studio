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
// ledger (src/content_seed.php). NO editing on this tab (user brief);
// rows the recording does not show are omitted, never invented.
$p = $profile;
$ov = $overview;
$range = $range ?? '7d';
$baseRange = $baseRange ?? $range;
$tab = $tab ?? 'overview';
$custom = $custom ?? null;
$edit = ($mode ?? 'view') === 'edit' && Auth::canEdit();
$errors = $editErrors ?? [];
$old = $editOld ?? null;
$keys = ProfileService::OVERVIEW_KEYS;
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
    return implode(', ', array_map(fn($v) => (string)(int)$v, $ov['series'][$key] ?? []));
};
$dates = ProfileService::overviewDates($ov);
$fmtDateShort = function (string $d): string {
    $ts = strtotime($d);
    return $ts === false ? $d : date('M j', $ts);
};
?>
<div class="pa-page">
  <?php if ($edit): ?><form method="post" action="/profiles/<?= (int)$p['id'] ?>/analytics"><?php endif; ?>
  <?php if ($edit): ?><?= Csrf::field() ?><input type="hidden" name="range" value="<?= e($baseRange) ?>"><?php endif; ?>
  <header class="pa-head">
    <?php if ($edit): ?>
      <a class="pf-ic-btn" href="/profiles/<?= (int)$p['id'] ?>/analytics?range=<?= e($range) ?>&tab=<?= e($tab) ?>" aria-label="Cancel editing" title="Cancel"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><path d="M5 5l14 14M19 5L5 19"/></svg></a>
    <?php else: ?>
      <a class="pf-ic-btn" href="/profiles/<?= (int)$p['id'] ?>/studio" aria-label="Back to TikTok Studio" title="Back to TikTok Studio"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="M15 5l-7 7 7 7"/></svg></a>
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
  <?php if (($ov['is_temp'] ?? true) && !$edit): ?>
    <div class="pa-temp-row"><span class="pa-temp-pill">Temporary</span><span class="pa-temp-note">Overview numbers are placeholders — tap “Analytics” above to correct them in Editor Mode.</span></div>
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
        <h2>Key metrics</h2>
        <span class="pa-info" title="Key metrics for the selected date range">i</span>
      </div>
      <p class="pa-date-label" data-pa-date-label><?= e($ov['date_label']) ?></p>
      <div class="pa-tiles">
        <?php foreach ($ov['tiles'] as $i => $t): ?>
          <?php $key = $keys[$i]; ?>
          <div class="pa-tile<?= $i === 0 ? ' on' : '' ?>" data-pa-tile="<?= e($key) ?>"<?= $edit ? '' : ' role="button" tabindex="0" aria-label="Show ' . e($t['label']) . ' chart"' ?>>
            <?php if ($edit): ?>
              <label class="pa-tile-label" for="tile-<?= $i ?>-raw"><?= e($t['label']) ?></label>
              <input class="pa-in pa-tile-input" id="tile-<?= $i ?>-raw" type="text" inputmode="decimal" name="tiles[<?= $i ?>][raw]" value="<?= e($tileVal($i, 'raw')) ?>" aria-label="<?= e($t['label']) ?> value" placeholder="<?= $key === 'rewards' ? '0.00 (empty = –)' : '0' ?>">
              <span class="pa-tile-delta-edit">
                <input class="pa-in pa-delta-input" type="text" name="tiles[<?= $i ?>][delta_abs]" value="<?= e($tileVal($i, 'delta_abs')) ?>" aria-label="<?= e($t['label']) ?> change" placeholder="+0">
                <input class="pa-in pa-delta-input" type="text" name="tiles[<?= $i ?>][delta_pct]" value="<?= e($tileVal($i, 'delta_pct')) ?>" aria-label="<?= e($t['label']) ?> change percent" placeholder="+0%">
              </span>
            <?php else: ?>
              <span class="pa-tile-label"><?= e($t['label']) ?></span>
              <span class="pa-tile-val" data-pa-tile-val><?= e(ProfileService::overviewTileDisplay($key, $t['raw'])) ?></span>
              <?php if ($t['delta_abs'] !== null): ?>
                <span class="pa-delta <?= ($t['dir'] ?? 'up') === 'down' ? 'down' : 'up' ?>" data-pa-tile-delta><span class="pa-tri"><?= ($t['dir'] ?? 'up') === 'down' ? '▼' : '▲' ?></span> <?= e($t['delta_abs']) ?><?php if ($t['delta_pct'] !== null): ?> (<?= e($t['delta_pct']) ?>)<?php endif; ?></span>
              <?php endif; ?>
            <?php endif; ?>
          </div>
        <?php endforeach; ?>
      </div>
      <?php if (!$edit): ?>
        <div class="pa-chart" id="pa-chart" aria-label="Per-day chart">
          <svg id="pa-chart-svg" viewBox="0 0 560 210" role="img" aria-label="Per-day chart"></svg>
          <div class="pa-tooltip" id="pa-tooltip" hidden></div>
        </div>
        <div class="pa-rewards-btn" id="pa-rewards-btn" hidden>View rewards analytics</div>
      <?php else: ?>
        <div class="pa-series-edit">
          <h3>Chart data — one value per day (<?= (int)$ov['days'] ?> values, comma-separated)</h3>
          <p class="pa-series-hint">Dates run <?= e($fmtDateShort($dates[0] ?? '')) ?> → <?= e($fmtDateShort($dates[count($dates) - 1] ?? '')) ?>. Leave a series empty to keep its current values.</p>
          <?php foreach ($ov['tiles'] as $i => $t): ?>
            <?php $key = $keys[$i]; ?>
            <label class="pa-series-label" for="series-<?= e($key) ?>"><?= e($t['label']) ?> (per day)</label>
            <textarea class="pa-in pa-series-input" id="series-<?= e($key) ?>" name="series[<?= e($key) ?>]" rows="2"><?= e($seriesVal($key)) ?></textarea>
          <?php endforeach; ?>
        </div>
      <?php endif; ?>
    </section>

    <section class="pa-card">
      <div class="pa-card-head">
        <h2>Traffic source</h2>
        <span class="pa-info" title="Where your profile views came from">i</span>
      </div>
      <div class="pa-traffic">
        <?php foreach ($ov['traffic'] as $i => $row): ?>
          <div class="pa-traffic-row">
            <?php if ($edit): ?>
              <input class="pa-in pa-traffic-label-in" type="text" name="traffic[<?= $i ?>][label]" value="<?= e($trafficVal($i, 'label')) ?>" aria-label="Traffic source <?= $i + 1 ?> name">
              <span class="pa-traffic-pct-wrap"><input class="pa-in pa-traffic-pct-in" type="text" inputmode="decimal" name="traffic[<?= $i ?>][pct]" value="<?= e($trafficVal($i, 'pct')) ?>" aria-label="Traffic source <?= $i + 1 ?> percent"> %</span>
            <?php else: ?>
              <span class="pa-traffic-label" data-pa-traffic-label><?= e($row['label']) ?></span>
              <span class="pa-traffic-pct" data-pa-traffic-pct><?= e(trim_num((float)$row['pct'])) ?>%</span>
            <?php endif; ?>
            <div class="pa-traffic-track"><div class="pa-traffic-bar" data-pa-traffic-bar style="width:<?= e((string)max(0, min(100, (float)$row['pct']))) ?>%"></div></div>
          </div>
        <?php endforeach; ?>
      </div>
    </section>

    <section class="pa-card">
      <div class="pa-card-head">
        <h2>Search queries</h2>
        <span class="pa-info" title="Search queries that led viewers to your profile">i</span>
      </div>
      <p class="pa-empty">Each search query has low traffic at the moment. Information will be available once at least 1 query has enough traffic.</p>
    </section>

    <div class="pa-want-card">
      <div>
        <h3>Want more traffic?</h3>
        <p>Use Promote to grow your audience.</p>
      </div>
      <span class="pa-chev" aria-hidden="true">›</span>
    </div>
    <?php if (($ov['is_temp'] ?? true)): ?>
      <p class="pa-note">Temporary — these Overview numbers are placeholders from the recording's values ledger. Correct them in Editor Mode (tap “Analytics” above) from your own TikTok Studio record; the Temporary pill clears once a range is saved.</p>
    <?php endif; ?>
  </div>

  <?php /* ---- Content panel (Step 3) — "Your top posts", no editing ---- */ ?>
  <div class="pa-panel" data-pa-panel="content"<?= $tab === 'content' ? '' : ' hidden' ?>>
    <section class="pa-card">
      <div class="pa-content-head">
        <h2>Your top posts</h2>
        <span class="pa-info" title="Your top posts for the selected date range">i</span>
      </div>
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
        <?php endif; ?>
      </div>
    </section>
    <p class="pa-note">Temporary — these top posts are placeholders from the recording's values ledger (Dec 4, 2026). Per-range values are TikTok Studio data the profile fetch does not return, so rows the recording didn't show are left out rather than guessed.</p>
  </div>

  <?php /* ---- Later-step tabs: honest placeholders, never faked ---- */ ?>
  <?php foreach ([['inspiration', 'Inspiration', 'Step 6'], ['viewers', 'Viewers', 'Step 4'], ['followers', 'Followers', 'Step 5']] as [$key, $label, $step]): ?>
    <div class="pa-panel" data-pa-panel="<?= e($key) ?>"<?= $tab === $key ? '' : ' hidden' ?>>
      <p class="pa-coming"><?= e($label) ?> tab — coming in <?= e($step) ?>. Nothing is shown here yet rather than a guessed version.</p>
    </div>
  <?php endforeach; ?>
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
</div>

<script>
(function () {
  'use strict';
  var DATA = <?= json_encode($allRanges, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;
  var KEYS = <?= json_encode($keys) ?>;
  var TILE_LABELS = <?= json_encode(array_column($ov['tiles'], 'label')) ?>;
  // Step 3 — Content lists per range and sort (seed ledger; always Temporary).
  var CONTENT = <?= json_encode($contentRanges, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;
  var currentSort = 'views';
  var currentRange = <?= json_encode($range === 'custom' ? $baseRange : $range) ?>;
  var currentMetric = 'post_views';
  var customLabel = <?= json_encode($range === 'custom' ? $ov['date_label'] : null) ?>;
  var isCustom = <?= json_encode($range === 'custom') ?>;
  var $ = function (s, r) { return (r || document).querySelector(s); };
  var $$ = function (s, r) { return Array.prototype.slice.call((r || document).querySelectorAll(s)); };

  function fmtCount(v) {
    if (v === null || v === undefined || v === '') return '—';
    v = Number(v);
    if (v >= 1000000) return trimNum(v / 1000000) + 'M';
    if (v >= 10000) return trimNum(v / 1000) + 'K';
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
  function fmtShortDate(iso) {
    var d = new Date(iso + 'T00:00:00');
    if (isNaN(d)) return iso;
    return d.toLocaleDateString('en-US', { month: 'short', day: 'numeric' });
  }

  /* ---- Tab bar (5 tabs, sliding underline) ---- */
  var tabsNav = $('.pa-tabs');
  var underline = $('.pa-tab-underline');
  function moveUnderline(btn) {
    if (!btn || !underline) return;
    underline.style.width = btn.offsetWidth + 'px';
    underline.style.left = btn.offsetLeft + 'px';
  }
  $$('.pa-tab').forEach(function (btn) {
    btn.addEventListener('click', function () {
      $$('.pa-tab').forEach(function (b) { b.classList.remove('on'); b.setAttribute('aria-selected', 'false'); });
      btn.classList.add('on');
      btn.setAttribute('aria-selected', 'true');
      moveUnderline(btn);
      var key = btn.getAttribute('data-pa-tab');
      $$('.pa-panel').forEach(function (p) { p.hidden = p.getAttribute('data-pa-panel') !== key; });
      if (key === 'content') renderContent();
    });
  });
  window.addEventListener('resize', function () { moveUnderline($('.pa-tab.on')); });
  moveUnderline($('.pa-tab.on'));

  /* ---- Content tab ("Your top posts", Step 3) ---- */
  // Server-side initial render (default range + Most views) matches
  // this markup exactly; sort/range switches re-render from CONTENT.
  // No editing here (user brief) — rows are the seed ledger's ranked
  // lists, and an empty list renders the honest empty state.
  var contentList = $('#pa-content-list');
  function renderContent() {
    if (!contentList) return;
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
  $$('.pa-sort-pill').forEach(function (btn) {
    btn.addEventListener('click', function () {
      $$('.pa-sort-pill').forEach(function (b) { b.classList.remove('on'); });
      btn.classList.add('on');
      currentSort = btn.getAttribute('data-pa-sort');
      renderContent();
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
    if (dateLabel) dateLabel.textContent = d.date_label;
    // Tiles
    $$('.pa-tile').forEach(function (tile, i) {
      var t = d.tiles[i];
      if (!t) return;
      var val = $('.pa-tile-val', tile);
      if (val) val.textContent = tileDisplay(KEYS[i], t.raw);
      var delta = $('.pa-delta', tile);
      if (t.delta_abs === null || t.delta_abs === undefined) {
        if (delta) delta.remove();
      } else {
        var html = '<span class="pa-tri">' + (t.dir === 'down' ? '▼' : '▲') + '</span> ' + escapeHtml(t.delta_abs);
        if (t.delta_pct !== null && t.delta_pct !== undefined) html += ' (' + escapeHtml(t.delta_pct) + ')';
        if (delta) {
          delta.className = 'pa-delta ' + (t.dir === 'down' ? 'down' : 'up');
          delta.innerHTML = html;
        } else {
          var span = document.createElement('span');
          span.className = 'pa-delta ' + (t.dir === 'down' ? 'down' : 'up');
          span.setAttribute('data-pa-tile-delta', '');
          span.innerHTML = html;
          tile.appendChild(span);
        }
      }
    });
    // Traffic
    $$('.pa-traffic-row').forEach(function (row, i) {
      var r = d.traffic[i];
      if (!r) return;
      var lb = $('.pa-traffic-label', row);
      if (lb) lb.textContent = r.label;
      var pc = $('.pa-traffic-pct', row);
      if (pc) pc.textContent = trimNum(Number(r.pct)) + '%';
      var bar = $('.pa-traffic-bar', row);
      if (bar) bar.style.width = Math.max(0, Math.min(100, Number(r.pct))) + '%';
    });
    // Temporary pill follows the range's provenance
    var tempRow = $('.pa-temp-row');
    var tempNote = $('.pa-note');
    if (tempRow) tempRow.style.display = d.is_temp ? '' : 'none';
    if (tempNote) tempNote.style.display = d.is_temp ? '' : 'none';
    renderChart();
    renderContent();
  }
  function tileDisplay(key, raw) {
    if (raw === null || raw === undefined || raw === '') return '—';
    if (key === 'rewards') return '$' + Number(raw).toFixed(2);
    return fmtCount(raw);
  }
  function escapeHtml(s) {
    return String(s).replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;');
  }
  pills.forEach(function (p) {
    p.addEventListener('click', function () {
      var key = p.getAttribute('data-pa-range');
      if (key === 'custom') { openSheet(); return; }
      renderRange(key);
    });
  });

  /* ---- Tile selection + chart metric ---- */
  $$('.pa-tile[data-pa-tile]').forEach(function (tile) {
    function select() {
      $$('.pa-tile').forEach(function (t) { t.classList.remove('on'); });
      tile.classList.add('on');
      currentMetric = tile.getAttribute('data-pa-tile');
      var btn = $('#pa-rewards-btn');
      if (btn) btn.hidden = currentMetric !== 'rewards';
      renderChart();
    }
    tile.addEventListener('click', select);
    tile.addEventListener('keydown', function (e) { if (e.key === 'Enter' || e.key === ' ') { e.preventDefault(); select(); } });
  });

  /* ---- Chart (SVG polyline + area, dots, tooltip) ---- */
  var svg = $('#pa-chart-svg');
  var tooltip = $('#pa-tooltip');
  var chartBox = $('#pa-chart');
  var NS = 'http://www.w3.org/2000/svg';
  function seriesDates(d) {
    var out = [];
    var start = new Date(d.chart_start + 'T00:00:00');
    for (var i = 0; i < d.days; i++) {
      var t = new Date(start.getTime() + i * 86400000);
      out.push(t.toISOString().slice(0, 10));
    }
    return out;
  }
  function renderChart() {
    if (!svg) return;
    var d = DATA[currentRange];
    if (!d) return;
    var series = d.series[currentMetric] || [];
    var n = series.length;
    var max = parseAxis(d.y_axis[0]) || 1;
    var W = 560, H = 210, L = 8, R = 492, T = 10, B = 168;
    var X = function (i) { return n <= 1 ? L : L + (R - L) * i / (n - 1); };
    var Y = function (v) { return T + (1 - Math.max(0, v) / max) * (B - T); };
    while (svg.firstChild) svg.removeChild(svg.firstChild);
    // Area fill gradient (blue .20 at the line fading to 0 at the
    // baseline — same shape as the video board's area fill).
    var defs = document.createElementNS(NS, 'defs');
    var grad = document.createElementNS(NS, 'linearGradient');
    grad.setAttribute('id', 'pa-fill-grad');
    grad.setAttribute('x1', '0'); grad.setAttribute('y1', '0');
    grad.setAttribute('x2', '0'); grad.setAttribute('y2', '1');
    var s1 = document.createElementNS(NS, 'stop');
    s1.setAttribute('offset', '0%'); s1.setAttribute('stop-color', '#0374d8'); s1.setAttribute('stop-opacity', '0.20');
    var s2 = document.createElementNS(NS, 'stop');
    s2.setAttribute('offset', '100%'); s2.setAttribute('stop-color', '#0374d8'); s2.setAttribute('stop-opacity', '0');
    grad.appendChild(s1); grad.appendChild(s2); defs.appendChild(grad); svg.appendChild(defs);
    // gridlines + Y labels (right)
    var yVals = [parseAxis(d.y_axis[0]), parseAxis(d.y_axis[1]), parseAxis(d.y_axis[2])];
    yVals.forEach(function (yv, gi) {
      var y = Y(yv);
      var line = document.createElementNS(NS, 'line');
      line.setAttribute('x1', L); line.setAttribute('x2', R);
      line.setAttribute('y1', y); line.setAttribute('y2', y);
      line.setAttribute('class', 'pa-gridline');
      svg.appendChild(line);
      var tx = document.createElementNS(NS, 'text');
      tx.setAttribute('x', 552); tx.setAttribute('y', y + 4);
      tx.setAttribute('class', 'pa-axis-label');
      tx.setAttribute('text-anchor', 'end');
      tx.textContent = d.y_axis[gi];
      svg.appendChild(tx);
    });
    // X labels
    [['start', L, 'start'], ['end', R, 'end']].forEach(function (pair) {
      var tx = document.createElementNS(NS, 'text');
      tx.setAttribute('x', pair[1]);
      tx.setAttribute('y', 196);
      tx.setAttribute('class', 'pa-axis-label pa-x-label');
      tx.setAttribute('text-anchor', pair[2]);
      tx.textContent = pair[0] === 'start' ? d.x_start : d.x_end;
      svg.appendChild(tx);
    });
    // area + line
    var pts = series.map(function (v, i) { return [X(i), Y(v)]; });
    if (pts.length) {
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
      if (n <= 28) {
        pts.forEach(function (p, i) {
          var c = document.createElementNS(NS, 'circle');
          c.setAttribute('cx', p[0]); c.setAttribute('cy', p[1]);
          c.setAttribute('r', 7);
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
      var dates = seriesDates(d);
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
