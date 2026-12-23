<?php
declare(strict_types=1);
// Charts are drawn as inline SVG from stored time-series rows only.
// No chart is ever rendered from invented data; with no series the
// caller must show "Not available from this data source" instead.
final class Chart {
    /** Area chart. $points = [['label'=>..,'value'=>..], ...]
     * 0-based scale like the reference: three dashed gridlines at max,
     * 2/3 max and 1/3 max, right-side compact labels (27.8K / 18.5K /
     * 9.3K style), x labels first/last point only. Round 45: the views
     * chart's axis max is the data max × 8/7 (the peak sits at 7/8 of
     * the axis, as real TikTok shows); every other format uses the data
     * max. The line/area use the reference royal blue in Light theme,
     * the bright blue in Dark theme. */
    /** fix104: default Y-axis labels for an area chart (top/middle/
     * bottom [+ zero baseline for total_play/watched_full]) — the
     * exact strings area() renders when no user-corrected label is
     * stored. Editor Mode prefills these; only edits that differ
     * are stored, so untouched graphs keep rescaling. */
    /** fix275: x-axis dates = first LABELLED point (left) and last
     * LABELLED point (right). Empty-label points still plot (dot +
     * shape) but never show a date; empties before/between/after are
     * skipped. All-empty labels -> both axis dates blank. */
    public static function firstLastLabels(array $points): array {
        $first = ''; $last = '';
        foreach ($points as $p) {
            $lab = trim((string)($p['label'] ?? ''));
            if ($lab === '') continue;
            if ($first === '') $first = $lab;
            $last = $lab;
        }
        return [$first, $last];
    }

    public static function areaYLabels(array $points, string $fmt = 'views'): array {
        if (count($points) < 2) return ['', '', ''];
        $max = max(array_column($points, 'value'));
        $max = $max > 0 ? $max : 1;
        if ($fmt === 'views') $max = $max * 8 / 7;
        $out = [fmt_axis_for($fmt, $max), fmt_axis_for($fmt, $max * 2 / 3), fmt_axis_for($fmt, $max / 3)];
        if ($fmt === 'total_play' || $fmt === 'watched_full') $out[] = fmt_axis_for($fmt, 0);
        return $out;
    }

    /** fix104: default Y-axis labels for a pct curve (top..bottom). */
    public static function pctYLabels(array $points, float $duration): array {
        $has = count($points) >= 1 && $duration > 0;
        $maxPct = 0.0;
        foreach ($points as $pt) $maxPct = max($maxPct, (float)$pt['pct']);
        if (!$has) $lines = [100, 50];
        elseif ($maxPct <= 30) $lines = [30, 20, 10];
        elseif ($maxPct <= 50) $lines = [50, 25];
        else $lines = [100, 50];
        return array_map(fn($v) => $v . '%', $lines);
    }

    public static function area(array $points, int $w = 640, int $h = 180, bool $dark = false, string $fmt = 'views', ?array $labels = null): string {
        $accent = $dark ? '#5aa9ff' : '#0374d8';
        // Fewer than 2 points: render the empty frame (gridlines +
        // empty line/area, no dots, no labels) instead of nothing, so
        // Editor Mode always has a chart to draw into as the user
        // types the first points. Gridline positions never depend on
        // the max (it cancels out of the grid math); only the labels do.
        $has = count($points) >= 2;
        $vals = $has ? array_column($points, 'value') : [1];
        $max = max($vals);
        $max = $max > 0 ? $max : 1;
        // Round 45: the views chart's axis carries 1/7 headroom — real
        // TikTok's axis reads 27.8K/18.5K/9.3K for a 24,300 data max
        // (the peak sits at 7/8 of the axis), while the per-series
        // charts sit at data max exactly (28.68/9/0.7/3). So only the
        // views chart scales its max by 8/7; every other format keeps
        // the data max. The gridline positions never depend on the max
        // (it cancels out of the grid math); only the labels and the
        // dots' heights do.
        if ($fmt === 'views') $max = $max * 8 / 7;
        // fix219: corrected top axis (30/20/10, 21/14/7) is the scale,
        // so exact saved points keep exact shape after reload.
        $axisTop = isset($labels['y'][0]) ? parse_human((string)$labels['y'][0]) : null;
        if ($axisTop !== null && $axisTop > 0) $max = (float)$axisTop;
        $pad = 8;
        // Round 50: the right margin for the y-axis label column —
        // Round 48 set it to 78 (last dot 554/640, labels at W-25),
        // which fixed the overlap but pulled the whole plot + labels
        // too far left: real TikTok's last dot ends at ~577/640
        // (85.2% of the card width) with the labels ending at ~638
        // (94.0%), a ~14-unit gap to the bottom label. So the plot
        // ends at W-pad-55 (last dot 577/640) and the labels sit at
        // W-2 (ending 638/640) — the gap stays ~14 units (~7 CSS px,
        // positive, no overlap), and the first dot stays at pad=8
        // (real's first dot is at the same place). app.js redrawChart
        // + the drag handler use the SAME numbers (CHART_RM) — if
        // they drift, editor drag mismatches view.
        // Round 58: the y-axis labels end at W-1 (639) now — the
        // 21:56 phone pair showed ours ending at 93.6% of the card
        // vs real 94.0% (a ~0.4% / ~1.6 CSS px gap); the R50 labelX
        // (W-2 = 638) left them a hair short. 639 stays inside the
        // viewBox (no clipping) and lands the labels at ~94.0%.
        // The plot itself (pad/rm) is unchanged — the first-dot gap
        // is fixed by the -5px chart margin in app.css, not here.
        $rm = 55;
        $labelX = $w - 1;
        $plotR = $w - $pad - $rm;
        $y = fn($v) => $h - 24 - ($v / $max) * ($h - 40);
        $xs = []; $ys = [];
        if ($has) {
            foreach ($points as $i => $p) {
                $xs[] = $pad + ($i / (count($points) - 1)) * ($plotR - $pad);
                $ys[] = $y((float)$p['value']);
            }
        }
        $line = $has ? implode(' ', array_map(fn($x, $y) => sprintf('%.1f,%.1f', $x, $y), $xs, $ys)) : '';
        $area = $has ? sprintf('%.1f,%.1f ', $xs[0], $h - 20) . $line . sprintf(' %.1f,%.1f', end($xs), $h - 20) : '';
        $dots = '';
        if ($has) {
            // Round 36: invisible hit circles — a finger cannot grab a
            // 4.5-unit dot (2.6 CSS px on a phone), so each dot gets a
            // transparent circle with a much larger radius. The radius
            // adapts to the nearest neighbour (half the distance,
            // clamped 8..30 viewBox units) so adjacent dots never
            // swallow each other's centres; the visible dot is
            // unchanged (r=4.5).
            $hitR = [];
            $n = count($points);
            for ($i = 0; $i < $n; $i++) {
                $d = INF;
                for ($j = 0; $j < $n; $j++) {
                    if ($j === $i) continue;
                    $dd = hypot($xs[$i] - $xs[$j], $ys[$i] - $ys[$j]);
                    if ($dd < $d) $d = $dd;
                }
                $hitR[$i] = $n > 1 ? min(30, max(8, $d / 2)) : 30;
            }
            foreach ($points as $i => $p) {
                $dots .= sprintf('<circle class="chart-point chart-point-drag" data-i="%d" data-label="%s" data-value="%s" cx="%.1f" cy="%.1f" r="4.5"/>',
                    $i, e((string)$p['label']), e((string)$p['value']), $xs[$i], $ys[$i]);
                $dots .= sprintf('<circle class="chart-point chart-point-hit" data-i="%d" cx="%.1f" cy="%.1f" r="%.1f"/>',
                    $i, $xs[$i], $ys[$i], $hitR[$i]);
            }
        }
        $grid = '';
        foreach ([1.0, 2 / 3, 1 / 3] as $f) {
            $gy = $y($max * $f);
            $grid .= sprintf('<line x1="%d" y1="%.1f" x2="%d" y2="%.1f" class="chart-grid"/>', $pad, $gy, $plotR, $gy);
            $yi = $f === 1.0 ? 0 : ($f === 2 / 3 ? 1 : 2);
            $yTxt = ($labels['y'][$yi] ?? '') !== '' ? (string)$labels['y'][$yi] : ($has ? fmt_axis_for($fmt, $max * $f) : '');
            $grid .= sprintf('<text x="%d" y="%.1f" class="chart-axis" text-anchor="end">%s</text>', $labelX, $gy + 4, e($yTxt));
        }
        // Round 48: total_play and watched_full carry a 0 baseline
        // label (real TikTok: 28.68/19.12/9.56/0.00 and
        // 0.7%/0.5%/0.2%/0%); views / avg_watch / new_followers have
        // no 0 label in real. The label sits on the baseline (the
        // solid axis line IS the 0 gridline — no extra dashed line).
        // Class chart-zero so app.js redrawChart can find it (the
        // x-labels are the LAST TWO .chart-axis texts, with or without
        // this 4th label — see the redrawChart note).
        if ($fmt === 'total_play' || $fmt === 'watched_full') {
            $zTxt = ($labels['y'][3] ?? '') !== '' ? (string)$labels['y'][3] : ($has ? fmt_axis_for($fmt, 0) : '');
            $grid .= sprintf('<text x="%d" y="%d" class="chart-axis chart-zero" text-anchor="end">%s</text>', $labelX, $h - 20, e($zTxt));
        }
        // Round 19 (GAP 13): a SOLID bottom axis line under the chart,
        // above the x labels — real TikTok has one; the dashed gridlines
        // alone left the chart floating. Solid (no dasharray), at the
        // area baseline (h-20), present on the empty frame too.
        $grid .= sprintf('<line x1="%d" y1="%d" x2="%d" y2="%d" class="chart-axis-line"/>', $pad, $h - 20, $plotR, $h - 20);
        // fix275: default axis dates skip empty-label points.
        [$firstLab, $lastLab] = $has ? self::firstLastLabels($points) : ['', ''];
        // fix276: labelled points ALWAYS win — a stale stored x_end
        // override (old Dec 20) must not hide the last labelled date.
        $xStart = $firstLab !== '' ? $firstLab : (string)($labels['x_start'] ?? '');
        $xEnd = $lastLab !== '' ? $lastLab : (string)($labels['x_end'] ?? '');
        $xLabels = $has
            ? sprintf('<text x="%.1f" y="%d" class="chart-axis">%s</text>', $xs[0], $h - 4, e($xStart))
                . sprintf('<text x="%.1f" y="%d" class="chart-axis" text-anchor="end">%s</text>', end($xs), $h - 4, e($xEnd))
            : sprintf('<text x="%.1f" y="%d" class="chart-axis"></text>', (float)$pad, $h - 4)
                . sprintf('<text x="%.1f" y="%d" class="chart-axis" text-anchor="end"></text>', (float)($w - $pad), $h - 4);
        // Round 26: the gradient id is per-trend (ag-views,
        // ag-total_play, ...) — the board page now renders ALL FIVE
        // trend charts in one page so a tile tap swaps instantly, and
        // a shared id="ag" would be five duplicate ids (every fill
        // would resolve to the first def). pctCurve already ids its
        // gradients per curve (ag-retention, ag-likes).
        // Round 58: the area fill's top opacity is .20, not .35 —
        // the 21:56 phone pair proved real TikTok's fill is lighter
        // than ours at the same depth under the line (peak column
        // +50px: real R212 vs ours R185; +100px: real R220 vs ours
        // R199; x=600 +30px: real R226 vs ours R201). Fitting the
        // gradient model (opacity = top * (1 - f)) to both depths
        // gives real's top opacity ~0.20 in every sample, while
        // ours rendered 0.35 exactly as coded. The LINE hex is
        // unchanged (#0374d8 — the most-saturated line-core pixels
        // are identical in real and ours, ~(22,118,194), and the
        // retention line reads exactly (3,116,216) in both).
        $gid = preg_replace('/[^a-z0-9_-]+/i', '-', (string)$fmt);
        $labAttrs = '';
        if (!empty($labels['y'])) $labAttrs .= ' data-y-labels="' . e(json_encode(array_values((array)$labels['y']))) . '"';
        if (($labels['x_start'] ?? '') !== '') $labAttrs .= ' data-x-start="' . e((string)$labels['x_start']) . '"';
        if (($labels['x_end'] ?? '') !== '') $labAttrs .= ' data-x-end="' . e((string)$labels['x_end']) . '"';
        return "<svg class=\"chart\" viewBox=\"0 0 {$w} {$h}\" role=\"img\" aria-label=\"Views over time chart\" data-chart=\"views\" data-trend=\"" . e($fmt) . "\"{$labAttrs}>"
            . "<defs><linearGradient id=\"ag-{$gid}\" x1=\"0\" y1=\"0\" x2=\"0\" y2=\"1\">"
            . "<stop offset=\"0\" stop-color=\"{$accent}\" stop-opacity=\".28\"/>"
            . "<stop offset=\"1\" stop-color=\"{$accent}\" stop-opacity=\"0\"/></linearGradient></defs>"
            . "<polygon class=\"chart-area\" points=\"{$area}\" fill=\"url(#ag-{$gid})\"/>"
            . $grid
            . "<polyline class=\"chart-line\" points=\"{$line}\" fill=\"none\" stroke=\"{$accent}\" stroke-width=\"2\"/>"
            . $dots . $xLabels . '</svg>';
    }

    /**
     * Percentage-over-time curve (retention / likes).
     * $points = [['t'=>seconds,'pct'=>0-100], ...], $duration = video length in seconds.
     * Dots carry data-t / data-pct so Editor Mode can drag them; the scrub
     * slider in the view reads the same points from a data attribute.
     */
    public static function pctCurve(array $points, float $duration, string $id, int $w = 640, int $h = 200, bool $dark = false, ?array $labels = null): string {
        $accent = $dark ? '#5aa9ff' : '#0374d8';
        // No points (or no duration yet): render the empty frame
        // (gridlines + 100%/50% scale labels, empty line/area, no dots)
        // instead of nothing, so Editor Mode always has a curve to draw
        // into as the user types the first points. The 100%/50% labels
        // are scale-fixed, so they stay correct on an empty frame.
        $has = count($points) >= 1 && $duration > 0;
        $pad = 10;
        // Round 50: the right margin for the y-axis label column —
        // Round 48 set it to 70 (last point 560/640), which left a
        // ~10 CSS px gap on the demo data (last point t=47, not at
        // duration) while real TikTok's line ends ~2-3 CSS px left of
        // the labels. The labels (x=622) stay; fix222 gridlines stop at
        // plotR=562 before labels (labels' left 85.3%
        // vs real 85.7% of the card, right 93.0% vs 92.9%). The line
        // can only move right by 2: the Editor-Mode dot (r=5) must
        // stay left of the "100%" label's left edge (567.9), so a
        // point at t=duration lands at 562/640 (line gap ~3.2 CSS px,
        // dot clear by 0.9 units). app.js redrawChart + drag +
        // dblclick use the SAME number (CURVE_RM) — if they drift,
        // editor drag mismatches.
        $rm = 68;
        // Round 30: the y-axis adapts to the data (real TikTok: a
        // max of 28% draws 30/20/10 gridlines; a max of 82% draws
        // 100/50). The top is the smallest "nice" ceiling with 2-3
        // gridlines; the empty frame keeps the old 100/50 scale.
        $maxPct = 0.0;
        foreach ($points as $p) $maxPct = max($maxPct, (float)$p['pct']);
        if (!$has) { $top = 100.0; $lines = [100, 50]; }
        elseif ($maxPct <= 30) { $top = 30.0; $lines = [30, 20, 10]; }
        elseif ($id === 'likes' && $maxPct <= 80) { $top = max(40.0, ceil($maxPct / 20) * 20); $lines = []; for ($v = (int)$top; $v >= 20; $v -= 20) $lines[] = $v; } // fix221 Likes 20% steps: 40/20, 80/60/40/20; >80 falls to 100/50
        elseif ($maxPct <= 50) { $top = 50.0; $lines = [50, 25]; }
        else { $top = 100.0; $lines = [100, 50]; }
        $x = fn(float $t) => $pad + min(1, max(0, $t / ($duration > 0 ? $duration : 1))) * ($w - 2 * $pad - $rm);
        $y = fn(float $pct) => $h - 30 - (min($top, max(0, $pct)) / $top) * ($h - 56);
        // Section matching 1 (Retention): the line + area follow a
        // Catmull-Rom spline through the stored points, densely
        // sampled — real TikTok's curves are smooth, not angular
        // segments with a visible corner at every data point. The
        // stored points are unchanged; the dots sit on them.
        $xy = [];
        if ($has) {
            $sorted = $points;
            usort($sorted, fn($a, $b) => (float)$a['t'] <=> (float)$b['t']);
            foreach ($sorted as $p) $xy[] = [$x((float)$p['t']), $y((float)$p['pct'])];
            if ($id !== 'likes') $xy = self::smoothCurve($xy, $h); // fix223 Likes sharp spikes, no curve (real)
        }
        $line = $xy ? implode(' ', array_map(fn($pt) => sprintf('%.1f,%.1f', $pt[0], $pt[1]), $xy)) : '';
        $area = $xy ? sprintf('%.1f,%.1f ', $xy[0][0], $h - 26) . $line . sprintf(' %.1f,%.1f', $xy[count($xy) - 1][0], $h - 26) : '';
        $dots = '';
        if ($has) {
            // The earliest point is the prominent one real TikTok
            // shows (r=7); the rest are drag handles in the editor
            // and hidden in view mode (see app.css).
            $firstIdx = 0;
            foreach ($points as $i => $p) {
                if ((float)$p['t'] < (float)$points[$firstIdx]['t']) $firstIdx = $i;
            }
            // Round 36: invisible hit circles (same adaptive radius
            // rule as area() — half the nearest-neighbour distance,
            // clamped 8..30 viewBox units) so a finger can grab a
            // dot; the visible dot is unchanged (r=7 first, r=5 rest).
            $px = []; $py = [];
            foreach ($points as $p) { $px[] = $x((float)$p['t']); $py[] = $y((float)$p['pct']); }
            $hitR = [];
            $n = count($points);
            for ($i = 0; $i < $n; $i++) {
                $d = INF;
                for ($j = 0; $j < $n; $j++) {
                    if ($j === $i) continue;
                    $dd = hypot($px[$i] - $px[$j], $py[$i] - $py[$j]);
                    if ($dd < $d) $d = $dd;
                }
                $hitR[$i] = $n > 1 ? min(30, max(8, $d / 2)) : 30;
            }
            foreach ($points as $i => $p) {
                $dots .= sprintf('<circle class="chart-point chart-point-drag" data-kind="%s" data-i="%d" data-t="%s" data-pct="%s" cx="%.1f" cy="%.1f" r="%d"/>',
                    e($id), $i, e((string)$p['t']), e((string)$p['pct']), $x((float)$p['t']), $y((float)$p['pct']), $i === $firstIdx ? 7 : 5);
                $dots .= sprintf('<circle class="chart-point chart-point-hit" data-i="%d" cx="%.1f" cy="%.1f" r="%.1f"/>',
                    $i, $px[$i], $py[$i], $hitR[$i]);
            }
        }
        $grid = '';
        // fix222: gridlines stop at plot right edge (562/640), before
        // pct labels (end 622, left ~568) — real gap ~8 shot px.
        $plotR = $w - $pad - $rm;
        $yOver = $labels['y'] ?? [];
        $yLabels = '';
        foreach ($lines as $li => $v) {
            $gy = $y((float)$v);
            $grid .= sprintf('<line x1="10" y1="%.1f" x2="%d" y2="%.1f" class="chart-grid"/>', $gy, $plotR, $gy);
            // Axis labels sit ~4 units inside the plot's right edge, like
            // real TikTok (measured: label right edge ~4px left of the
            // last data point's x), not flush with the svg edge.
            // fix104: user-corrected Y label by position (top..bottom;
            // a stored bottom label stays at the bottom even when the
            // gridline count changes with the data).
            // Stored labels are positional with '' holes (only
            // corrected fields kept, trailing holes trimmed), so a
            // single corrected top label must NOT repeat at the
            // bottom. Bottom anchoring applies only when a bottom
            // label was actually stored (>=2 entries) and the
            // gridline count has since changed.
            $storedY = array_values((array)$yOver);
            $yTxt = $v . '%';
            if ($li === 0 && ($storedY[0] ?? '') !== '') $yTxt = (string)$storedY[0];
            elseif ($li === count($lines) - 1 && count($storedY) >= 2 && (string)end($storedY) !== '') $yTxt = (string)end($storedY);
            elseif (count($storedY) >= count($lines) && ($storedY[$li] ?? '') !== '') $yTxt = (string)$storedY[$li];
            $yLabels .= sprintf('<text x="%d" y="%d" class="chart-axis" text-anchor="end">%s</text>', $w - 18, (int)round($gy) + 4, e($yTxt));
        }
        // No bottom time labels inside the SVG: the scrubber row under the
        // curve shows "00:00 (100%)" / duration, as in the reference.
        // Round 58: the fill's top opacity is .20, not .35 — the same
        // fill treatment as Chart::area (proven lighter in real on the
        // views chart, top opacity ~0.20 in every sample). The R48
        // retention pair images are cut off at the curve so the
        // retention fill itself could not be sampled directly, but
        // the gradient code is shared with area() and TikTok uses one
        // chart style; the LINE hex is unchanged (#0374d8 — the
        // retention line core reads exactly (3,116,216) in both).
        // Round 73: the playhead line — real TikTok shows a thin
        // vertical line through the curve point at the current playback
        // time, from the top gridline down to the baseline. The dot on
        // the curve is the EXISTING first data dot (r=7, white fill +
        // royal ring) — no second dot is ever added. Server-rendered
        // at t=0 (x=pad); app.js moves the line (and, in view mode
        // only, the first dot) with the video clock. It is NOT a
        // chart-point (no drag, no hit circle), and the empty frame
        // has no line. y1=26 is y(top) for any top (H-30-(H-56)=26);
        // y2 is the area baseline (h-26).
        // fix221/222: dashed pct lines + solid baseline (retention
        // 100/50 and Likes auto steps), all stopping at plotR.
        $grid .= sprintf('<line x1="10" y1="%.1f" x2="%d" y2="%.1f" class="chart-axis-line"/>', $y(0), $plotR, $y(0));
        $playhead = $has
            ? sprintf('<line class="chart-playhead-line" x1="%d" y1="26" x2="%d" y2="%d"/>', $pad, $pad, $h - 26)
            : '';
        $labAttrs = !empty($yOver) ? ' data-y-labels="' . e(json_encode(array_values((array)$yOver))) . '"' : '';
        return "<svg class=\"chart chart-pct\" viewBox=\"0 0 {$w} {$h}\" role=\"img\" aria-label=\"Percentage over time chart\" data-chart=\"pct\" data-curve=\"{$id}\" data-duration=\"{$duration}\"{$labAttrs}>"
            . "<defs><linearGradient id=\"ag-{$id}\" x1=\"0\" y1=\"0\" x2=\"0\" y2=\"1\">"
            . "<stop offset=\"0\" stop-color=\"{$accent}\" stop-opacity=\".28\"/>"
            . "<stop offset=\"1\" stop-color=\"{$accent}\" stop-opacity=\"0\"/></linearGradient></defs>"
            . "<polygon class=\"chart-area\" points=\"{$area}\" fill=\"url(#ag-{$id})\"/>" . $grid
            . "<polyline class=\"chart-line\" points=\"{$line}\" fill=\"none\" stroke=\"{$accent}\" stroke-width=\"2\"/>"
            . $playhead
            . $dots . $yLabels . '</svg>';
    }

    /** Catmull-Rom spline through [$x,$y] points, densely sampled
     * (8 samples per segment) so a polyline through the samples reads
     * as a smooth curve. Used by pctCurve only — the views area chart
     * keeps its straight segments (verified against its own reference).
     * Samples are clamped to the plot (100% gridline .. baseline) so
     * the spline never overshoots past the chart's top or bottom. */
    private static function smoothCurve(array $pts, int $h): array {
        $n = count($pts);
        if ($n < 3) return $pts;
        $sub = 8;
        $out = [];
        for ($i = 0; $i < $n - 1; $i++) {
            $p0 = $pts[max(0, $i - 1)];
            $p1 = $pts[$i];
            $p2 = $pts[$i + 1];
            $p3 = $pts[min($n - 1, $i + 2)];
            for ($j = 0; $j < $sub; $j++) {
                $t = $j / $sub;
                $t2 = $t * $t;
                $t3 = $t2 * $t;
                $x = 0.5 * ((2 * $p1[0]) + (-$p0[0] + $p2[0]) * $t + (2 * $p0[0] - 5 * $p1[0] + 4 * $p2[0] - $p3[0]) * $t2 + (-$p0[0] + 3 * $p1[0] - 3 * $p2[0] + $p3[0]) * $t3);
                $y = 0.5 * ((2 * $p1[1]) + (-$p0[1] + $p2[1]) * $t + (2 * $p0[1] - 5 * $p1[1] + 4 * $p2[1] - $p3[1]) * $t2 + (-$p0[1] + 3 * $p1[1] - 3 * $p2[1] + $p3[1]) * $t3);
                $out[] = [$x, max(26.0, min($h - 26.0, $y))];
            }
        }
        $out[] = $pts[$n - 1];
        return $out;
    }

    /**
     * Half-donut for gender. $rows = [['label'=>..,'pct'=>..], ...]
     * Reference palette — exactly two blues plus a pale third: royal
     * blue, light blue, pale blue. No slate, no grey-blue, no black.
     * The legend dots in views/boards/show.php use the same constants.
     */
    public const GENDER_LIGHT = ['#0374d8', '#7ebaec', '#c3d9f9', '#93c5fd'];
    public const GENDER_DARK = ['#5aa9ff', '#7ebaec', '#c3d9f9', '#93c5fd'];
    public static function donut(array $rows, bool $dark = false): string {
        $colors = $dark ? self::GENDER_DARK : self::GENDER_LIGHT;
        $r = 62; $cx = 90; $cy = 92; $c = M_PI * $r; // half circumference
        // Round 27: the dash pattern must cover the FULL circle (2c),
        // not the half circumference (c) — with [len, c-len] the pattern
        // REPEATED and drew a ghost copy of each segment on the bottom
        // half, peeking out below the diameter as "feet" (visible in
        // the pair screenshots). The viewBox is exactly cy tall (92)
        // so the arc's bottom edge is flat at the diameter like real
        // TikTok — with height 100 the stroke ends were clipped.
        $offset = 0; $segs = '';
        // Round 72: thin white radial separators between segments —
        // real TikTok's Gender donut has a ~1.3 CSS px white cut after
        // each segment (measured from real 95751: ~3.5 shot px at
        // mid-radius, ~1.1 viewBox units of arc). Each segment is
        // shortened by half the gap at each INTERNAL boundary only
        // (first segment: end only, last segment: start only) so no
        // gap appears at the diameter ends. The gap is the card
        // showing through the transparent SVG, so it follows the
        // theme. Percentages stay exact; the 2% Other segment keeps
        // 3.3 units of visible arc.
        $gap = 1.2; $n = count($rows);
        foreach ($rows as $i => $row) {
            $len = max(0, min(100, (float)$row['pct'])) / 100 * $c;
            $inStart = $i > 0 ? $gap / 2 : 0;
            $inEnd = $i < $n - 1 ? $gap / 2 : 0;
            $vis = max(0, $len - $inStart - $inEnd);
            $segs .= sprintf('<circle cx="%d" cy="%d" r="%d" fill="none" stroke="%s" stroke-width="26" stroke-dasharray="%.1f %.1f" stroke-dashoffset="%.1f" transform="rotate(180 %d %d)"/>',
                $cx, $cy, $r, $colors[$i % count($colors)], $vis, 2 * $c - $vis, -($offset + $inStart), $cx, $cy);
            $offset += $len;
        }
        return '<svg class="donut" viewBox="0 0 180 92" role="img" aria-label="Gender split chart">' . $segs . '</svg>';
    }

    /** Horizontal percentage bars. $rows = [['label'=>..,'pct'=>..], ...]
     * $whole = true renders whole numbers ("6%", not "6.0%") — the
     * reference shows Age percentages whole, while Locations keep one
     * decimal. A non-whole value (33.7%) keeps its decimal.
     * $sort = true lists the rows by share, descending (Traffic /
     * Search — real TikTok sorts those; Age never sorts, its order is
     * fixed 18-24 … 55+). */
    public static function bars(array $rows, bool $whole = false, bool $sort = false): string {
        if ($sort) $rows = sort_rows_desc($rows);
        $out = '';
        foreach ($rows as $r) {
            $pct = max(0, min(100, (float)$r['pct']));
            $txt = $whole
                ? rtrim(rtrim(number_format($pct, 1), '0'), '.')
                : number_format($pct, 1);
            $out .= '<div class="bar-row"><div class="bar-head"><span>' . e($r['label']) . '</span> <b>' . e($txt) . '%</b></div>'
                . '<div class="bar-track"><div class="bar-fill" style="width:' . $pct . '%"></div></div></div>';
        }
        return $out;
    }
}
