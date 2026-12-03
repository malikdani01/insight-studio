// Insight Studio — Phase 1 client behaviour. No external dependencies.
document.addEventListener('DOMContentLoaded', () => {
  // Create form: Form / TikTok link toggle.
  const segBtns = document.querySelectorAll('[data-mode]');
  const panes = { form: document.getElementById('pane-form'), link: document.getElementById('pane-link') };
  segBtns.forEach(btn => btn.addEventListener('click', () => {
    segBtns.forEach(b => b.classList.toggle('on', b === btn));
    const mode = btn.dataset.mode;
    if (panes.form) panes.form.hidden = mode !== 'form';
    if (panes.link) panes.link.hidden = mode !== 'link';
  }));

  // Post-fetch review screen (Create → TikTok link): Generate stays
  // disabled until average watch time is filled; "Review in form"
  // pre-fills the full form with the fetched values (only Average watch
  // time and New followers stay blank, as on the reference).
  const review = document.getElementById('fetch-review');
  if (review) {
    const avg = document.getElementById('review-avg-watch');
    const gen = document.getElementById('review-generate');
    const note = document.getElementById('review-generate-note');
    const toggleGen = () => {
      const v = avg ? parseFloat(avg.value) : NaN;
      const ok = !!(avg && avg.value.trim() !== '' && !isNaN(v) && v > 0);
      if (gen) gen.disabled = !ok;
      if (note) note.hidden = ok;
    };
    if (avg) { avg.addEventListener('input', toggleGen); toggleGen(); }
    const inForm = document.getElementById('review-in-form');
    if (inForm) inForm.addEventListener('click', () => {
      const d = review.dataset;
      const setVal = (name, val) => {
        const el = document.querySelector('#pane-form [name="' + name + '"]');
        if (el && val !== undefined && val !== null && val !== '') el.value = val;
      };
      setVal('title', d.title);
      setVal('video_url', d.videoUrl);
      setVal('description', d.description);
      setVal('views', d.views);
      setVal('likes', d.likes);
      setVal('comments', d.comments);
      setVal('shares', d.shares);
      setVal('saves', d.saves);
      setVal('video_duration_s', d.duration);
      if (d.postedAt) setVal('uploaded_at', d.postedAt.replace(' ', 'T').slice(0, 16));
      setVal('country_preset', 'Tier 1 mostly');
      setVal('country_limit', '6');
      segBtns.forEach(b => b.classList.toggle('on', b.dataset.mode === 'form'));
      if (panes.form) panes.form.hidden = false;
      if (panes.link) panes.link.hidden = true;
      if (panes.form) panes.form.scrollIntoView();
    });
  }

  // Delete confirmation (server also requires POST + CSRF + permission).
  document.querySelectorAll('[data-confirm]').forEach(el => {
    el.addEventListener('submit', (ev) => {
      if (!confirm(el.dataset.confirm)) ev.preventDefault();
    });
  });

  // PWA: register the service worker.
  if ('serviceWorker' in navigator) {
    navigator.serviceWorker.register('/sw.js').catch(() => { /* offline/PWA unavailable; app still works */ });
  }

  // PWA install prompt (dashboard "Install Insight Studio" card).
  const installBtn = document.getElementById('install-btn');
  const installState = document.getElementById('install-state');
  let deferredPrompt = null;
  const setInstalled = () => {
    if (installState) installState.textContent = 'Installed — Insight Studio is on your home screen and opens standalone.';
    if (installBtn) installBtn.hidden = true;
  };
  if (window.matchMedia && window.matchMedia('(display-mode: standalone)').matches) setInstalled();
  window.addEventListener('appinstalled', setInstalled);
  window.addEventListener('beforeinstallprompt', (ev) => {
    ev.preventDefault();
    deferredPrompt = ev;
    if (installBtn) installBtn.hidden = false;
    if (installState) installState.textContent = 'Ready to install — tap Install to add Insight Studio to your home screen.';
  });
  if (installBtn) installBtn.addEventListener('click', async () => {
    if (!deferredPrompt) return;
    deferredPrompt.prompt();
    const choice = await deferredPrompt.userChoice;
    if (choice && choice.outcome === 'accepted') setInstalled();
    deferredPrompt = null;
  });
  if (installState && !installBtn) installState.textContent = '';

  // Passkey visibility toggle on login/settings.
  document.querySelectorAll('[data-toggle-pass]').forEach(btn => {
    btn.addEventListener('click', () => {
      const input = document.getElementById(btn.dataset.togglePass);
      if (!input) return;
      input.type = input.type === 'password' ? 'text' : 'password';
      btn.textContent = input.type === 'password' ? 'Show' : 'Hide';
    });
  });

  // ---------- Create form: add/delete rows in the full manual-entry sections.
  // (Editor Mode has its own handler inside the editor block below; this
  // one covers #pane-form, which has no charts to redraw.)
  const createPane = document.getElementById('pane-form');
  if (createPane) {
    createPane.addEventListener('click', (ev) => {
      const addBtn = ev.target.closest('.dp-add');
      if (addBtn) {
        const kind = addBtn.dataset.table;
        const g = addBtn.closest('.dp-group') || document.querySelector('.dp-group[data-kind="' + kind + '"]');
        if (!g) return;
        const isTable = g.tagName === 'TABLE';
        const rows = g.querySelectorAll(isTable ? 'tbody tr' : '.ed-row');
        const last = rows[rows.length - 1];
        if (!last) return;
        const clone = last.cloneNode(true);
        clone.querySelectorAll('input').forEach(i => i.value = '');
        const fill = clone.querySelector('.ed-bar-fill');
        if (fill) fill.style.width = '0%';
        if (isTable) g.querySelector('tbody').appendChild(clone);
        else g.insertBefore(clone, addBtn);
        return;
      }
      const delBtn = ev.target.closest('.dp-del, .ed-del');
      if (delBtn) {
        const row = delBtn.closest('tr, .ed-row');
        const g = delBtn.closest('.dp-group');
        if (!row || !g) return;
        const isTable = g.tagName === 'TABLE';
        const rows = g.querySelectorAll(isTable ? 'tbody tr' : '.ed-row');
        if (rows.length <= 1) {
          row.querySelectorAll('input').forEach(i => i.value = '');
          const fill = row.querySelector('.ed-bar-fill');
          if (fill) fill.style.width = '0%';
        } else row.remove();
      }
    });
    // Live % bars on the create form's audience rows.
    createPane.addEventListener('input', (ev) => {
      if (!ev.target.classList.contains('ed-val')) return;
      const row = ev.target.closest('.ed-row');
      const fill = row && row.querySelector('.ed-bar-fill');
      if (fill) fill.style.width = Math.max(0, Math.min(100, parseFloat(ev.target.value) || 0)) + '%';
    });
  }

  // ---------- Phase 2: board detail ----------
  const fmtMmss = (s) => {
    s = Math.round(Math.max(0, s || 0));
    const m = Math.floor(s / 60), sec = s % 60;
    return String(m).padStart(2, '0') + ':' + String(sec).padStart(2, '0');
  };
  const parseMmss = (v) => {
    if (v == null || v === '') return null;
    if (!isNaN(parseFloat(v)) && !String(v).includes(':')) return parseFloat(v);
    const mm = String(v).match(/^(\d+):(\d{1,2})$/);
    return mm ? parseInt(mm[1], 10) * 60 + parseInt(mm[2], 10) : null;
  };

  // Scrub sliders (view mode): interpolate % from stored points, update
  // the readout, and move the video preview to that timestamp.
  document.querySelectorAll('[data-scrub]').forEach((slider) => {
    const kind = slider.dataset.scrub;
    const read = document.querySelector('[data-scrub-read="' + kind + '"]');
    let points = [];
    try { points = JSON.parse(slider.dataset.points || '[]'); } catch (e) { points = []; }
    points = points.map(p => ({ t: parseFloat(p.t), pct: parseFloat(p.pct) })).sort((a, b) => a.t - b.t);
    const update = () => {
      const t = parseFloat(slider.value) || 0;
      let pct = points.length ? points[points.length - 1].pct : 0;
      for (let i = 0; i < points.length; i++) {
        if (t <= points[i].t) {
          if (i === 0) pct = points[0].pct;
          else {
            const a = points[i - 1], b = points[i];
            pct = b.t === a.t ? b.pct : a.pct + (b.pct - a.pct) * ((t - a.t) / (b.t - a.t));
          }
          break;
        }
      }
      if (read) read.textContent = fmtMmss(t) + ' (' + (Math.round(pct * 10) / 10) + '%)';
      const card = slider.closest('.bp-card, .card');
      const video = card ? card.querySelector('video[data-scrub-video]') : null;
      if (video && isFinite(video.duration)) {
        try { video.currentTime = Math.min(t, video.duration); } catch (e) { /* not ready */ }
      }
    };
    slider.addEventListener('input', update);
    update();
  });

  // Location / Other bottom sheets (dark, like the reference).
  const sheet = document.getElementById('bp-sheet');
  if (sheet) {
    const title = document.getElementById('bp-sheet-title');
    const open = (panel, panelTitle) => {
      sheet.querySelectorAll('.bp-sheet-panel').forEach((p) => { p.hidden = p.dataset.panel !== panel; });
      if (title) title.textContent = panelTitle || '';
      sheet.hidden = false;
      document.body.style.overflow = 'hidden';
    };
    const close = () => { sheet.hidden = true; document.body.style.overflow = ''; };
    document.querySelectorAll('[data-sheet-open]').forEach((btn) => {
      btn.addEventListener('click', () => open(btn.dataset.sheetOpen, btn.dataset.sheetTitle || ''));
    });
    sheet.querySelectorAll('[data-sheet-close]').forEach((el) => el.addEventListener('click', close));
    document.addEventListener('keydown', (ev) => { if (ev.key === 'Escape' && !sheet.hidden) close(); });
  }

  // Video preview play overlay: tap the triangle to play/pause the
  // uploaded video; the scrub slider seeks it.
  document.querySelectorAll('.bp-video').forEach((wrap) => {
    const video = wrap.querySelector('video[data-scrub-video]');
    const btn = wrap.querySelector('button.bp-play');
    if (!video || !btn) return;
    btn.addEventListener('click', () => { video.play().catch(() => {}); });
    video.addEventListener('click', () => { if (video.paused) video.play().catch(() => {}); else video.pause(); });
    video.addEventListener('play', () => wrap.classList.add('playing'));
    video.addEventListener('pause', () => wrap.classList.remove('playing'));
    video.addEventListener('ended', () => wrap.classList.remove('playing'));
  });

  // ---------- Editor Mode (only when .editor-on is present) ----------
  const editor = document.querySelector('.board-page.editor-on');
  if (editor) {
    const form = document.getElementById('editor-form');

    // Same field shown twice (headline counts + key metrics): keep them in sync.
    if (form) {
      form.addEventListener('input', (ev) => {
        const el = ev.target;
        if (!el.name) return;
        form.querySelectorAll('[name="' + CSS.escape(el.name) + '"]').forEach((other) => {
          if (other !== el) other.value = el.value;
        });
        // Posted-on and Updated-on are DIFFERENT values on a fetched
        // board (Updated-on = when the analytics were last refreshed).
        // In Editor Mode only, changing the posted date by hand also
        // updates the Updated-on field (the reference editor's
        // convenience) — but editing Updated-on never rewrites the
        // posted date. (Programmatic .value sets don't fire input
        // events, so this cannot loop.)
        if (el.name === 'posted_date') {
          const u = form.querySelector('[name="metrics_updated_on"]');
          if (u && el.value) u.value = el.value;
        }
      });
    }

    // Tap-to-upload labels show the chosen file name.
    editor.querySelectorAll('.tap-upload input[type="file"]').forEach((input) => {
      input.addEventListener('change', () => {
        const label = input.closest('.tap-upload');
        if (label && input.files && input.files[0]) {
          label.firstChild.textContent = input.files[0].name + ' ';
        }
      });
    });

    // --- Chart geometry (must match Chart.php) ---
    const NS = 'http://www.w3.org/2000/svg';
    const svgPoint = (svg, ev) => {
      const rect = svg.getBoundingClientRect();
      const vb = svg.viewBox.baseVal;
      return {
        x: (ev.clientX - rect.left) / rect.width * vb.width,
        y: (ev.clientY - rect.top) / rect.height * vb.height,
      };
    };
    const groupFor = (kind) => document.querySelector('.dp-group[data-kind="' + kind + '"]');
    // Read rows from a data-points group (table or .ed-rows).
    const readRows = (kind) => {
      const g = groupFor(kind);
      if (!g) return [];
      const rows = [];
      g.querySelectorAll('tr, .ed-row').forEach((row) => {
        const ins = row.querySelectorAll('input');
        if (ins.length >= 2) rows.push({ a: ins[0].value, b: ins[1].value });
      });
      return rows;
    };
    // Write rows back into a group (used by Auto graph).
    const writeRows = (kind, rows, keys) => {
      const g = groupFor(kind);
      if (!g) return;
      const isTable = g.tagName === 'TABLE';
      const body = g.querySelector('tbody') || g;
      const template = body.querySelector(isTable ? 'tr' : '.ed-row');
      if (!template) return;
      body.querySelectorAll(isTable ? 'tr' : '.ed-row').forEach((r) => r.remove());
      rows.forEach((r) => {
        const clone = template.cloneNode(true);
        clone.querySelectorAll('input').forEach((i) => { i.value = ''; });
        const ins = clone.querySelectorAll('input');
        if (ins[0]) ins[0].value = r[keys[0]];
        if (ins[1]) ins[1].value = r[keys[1]];
        const fill = clone.querySelector('.ed-bar-fill');
        if (fill) fill.style.width = '0%';
        if (isTable) body.appendChild(clone);
        else {
          const addBtn = g.querySelector('.dp-add');
          if (addBtn) g.insertBefore(clone, addBtn); else g.appendChild(clone);
        }
      });
      refreshBars();
    };
    const refreshBars = () => {
      editor.querySelectorAll('.ed-row').forEach((row) => {
        const val = row.querySelector('.ed-val');
        const fill = row.querySelector('.ed-bar-fill');
        if (val && fill) {
          const pct = Math.max(0, Math.min(100, parseFloat(val.value) || 0));
          fill.style.width = pct + '%';
        }
      });
    };
    editor.addEventListener('input', (ev) => {
      if (ev.target.classList.contains('ed-val')) refreshBars();
      // Live chart redraw when a data-points input changes.
      const group = ev.target.closest('.dp-group');
      if (group && group.dataset.kind) redrawChart(group.dataset.kind);
      // Viewer types auto-complement to 100% (last-edited wins):
      // New ↔ Returning, Followers ↔ Non-followers.
      if (group && group.dataset.kind === 'viewer_type' && ev.target.classList.contains('ed-val')) {
        const row = ev.target.closest('.ed-row');
        const labelEl = row && row.querySelector('.ed-label');
        const label = labelEl ? labelEl.value.trim() : '';
        const pair = { 'New viewers': 'Returning viewers', 'Returning viewers': 'New viewers',
          'Followers': 'Non-followers', 'Non-followers': 'Followers' }[label];
        const v = parseFloat(ev.target.value);
        if (pair && !isNaN(v)) {
          group.querySelectorAll('.ed-row').forEach(r => {
            const l = r.querySelector('.ed-label');
            if (r !== row && l && l.value.trim() === pair) {
              const inp = r.querySelector('.ed-val');
              if (inp) inp.value = String(Math.max(0, Math.min(100, Math.round((100 - v) * 10) / 10)));
            }
          });
          refreshBars();
        }
      }
    });

    // --- Redraw a chart from its table rows ---
    const redrawChart = (kind) => {
      if (kind === 'views' || kind === 'series') {
        const svg = document.querySelector('svg[data-chart="views"]');
        if (!svg) return;
        const rows = readRows('series').filter(r => r.a !== '' && r.b !== '' && !isNaN(parseFloat(r.b)));
        if (rows.length < 2) return;
        const vals = rows.map(r => parseFloat(r.b));
        // 0-based scale, matching Chart::area (gridlines at max, 2/3, 1/3).
        const max = Math.max(...vals, 1);
        const W = 640, H = 180, pad = 8;
        const xs = rows.map((_, i) => pad + (i / (rows.length - 1)) * (W - 2 * pad));
        const ys = vals.map(v => H - 24 - (v / max) * (H - 40));
        const line = xs.map((x, i) => x.toFixed(1) + ',' + ys[i].toFixed(1)).join(' ');
        const poly = svg.querySelector('.chart-line');
        if (poly) poly.setAttribute('points', line);
        const area = svg.querySelector('.chart-area');
        if (area) area.setAttribute('points', xs[0].toFixed(1) + ',' + (H - 20) + ' ' + line + ' ' + xs[xs.length - 1].toFixed(1) + ',' + (H - 20));
        svg.querySelectorAll('circle.chart-point').forEach(c => c.remove());
        rows.forEach((r, i) => {
          const c = document.createElementNS(NS, 'circle');
          c.setAttribute('class', 'chart-point chart-point-drag');
          c.setAttribute('data-i', i);
          c.setAttribute('data-label', r.a);
          c.setAttribute('data-value', r.b);
          c.setAttribute('cx', xs[i].toFixed(1));
          c.setAttribute('cy', ys[i].toFixed(1));
          c.setAttribute('r', 4.5);
          svg.appendChild(c);
        });
        return;
      }
      // Percentage curves: retention / likes / shares.
      const curveId = kind === 'retention' ? 'retention' : (kind === 'likes_series' ? 'likes' : (kind === 'shares_series' ? 'shares' : null));
      if (!curveId) return;
      const svg = document.querySelector('svg[data-curve="' + curveId + '"]');
      if (!svg) return;
      const duration = parseFloat(svg.dataset.duration) || 0;
      if (duration <= 0) return;
      let rows = readRows(kind)
        .map(r => ({ t: parseMmss(r.a), pct: parseFloat(r.b) }))
        .filter(r => r.t !== null && !isNaN(r.t) && !isNaN(r.pct));
      rows.sort((a, b) => a.t - b.t);
      if (!rows.length) return;
      // Keep the table in the same (time) order as the curve.
      const g = groupFor(kind);
      if (g) {
        const inputs = g.querySelectorAll('tbody tr, .ed-row');
        rows.forEach((r, i) => {
          const row = inputs[i];
          if (row) {
            const ins = row.querySelectorAll('input');
            if (ins[0]) ins[0].value = r.t;
            if (ins[1]) ins[1].value = r.pct;
          }
        });
      }
      const W = 640, H = 200, pad = 10;
      const X = (t) => pad + Math.min(1, Math.max(0, t / duration)) * (W - 2 * pad);
      const Y = (p) => H - 30 - (Math.min(100, Math.max(0, p)) / 100) * (H - 56);
      const line = rows.map(r => X(r.t).toFixed(1) + ',' + Y(r.pct).toFixed(1)).join(' ');
      const poly = svg.querySelector('.chart-line');
      if (poly) poly.setAttribute('points', line);
      const area = svg.querySelector('.chart-area');
      if (area) area.setAttribute('points', X(rows[0].t).toFixed(1) + ',' + (H - 26) + ' ' + line + ' ' + X(rows[rows.length - 1].t).toFixed(1) + ',' + (H - 26));
      svg.querySelectorAll('circle.chart-point').forEach(c => c.remove());
      rows.forEach((r, i) => {
        const c = document.createElementNS(NS, 'circle');
        c.setAttribute('class', 'chart-point chart-point-drag');
        c.setAttribute('data-kind', curveId);
        c.setAttribute('data-i', i);
        c.setAttribute('data-t', r.t);
        c.setAttribute('data-pct', r.pct);
        c.setAttribute('cx', X(r.t).toFixed(1));
        c.setAttribute('cy', Y(r.pct).toFixed(1));
        c.setAttribute('r', 5);
        svg.appendChild(c);
      });
      // Derived values (reference editor): the curve is the source of
      // truth — reshaping it recomputes its summary numbers live, so a
      // dragged curve never contradicts its own summary. The server does
      // the same on Save when the submitted curve differs from the
      // stored one (BoardService::deriveFromCurves).
      if (form) {
        const setMetric = (name, val) => {
          const el = form.querySelector('[name="metrics[' + name + ']"]');
          if (el) el.value = val;
        };
        if (curveId === 'retention') {
          let area = 0, prevT = 0, prevP = rows[0].pct;
          rows.forEach(r => { area += (r.t - prevT) * (prevP + r.pct) / 2; prevT = r.t; prevP = r.pct; });
          if (prevT < duration) area += (duration - prevT) * prevP;
          setMetric('avg_watched_pct', String(Math.round(area / duration * 10) / 10) + '%');
          let worst = 0, worstT = null;
          for (let i = 1; i < rows.length; i++) {
            const drop = rows[i - 1].pct - rows[i].pct;
            if (drop > worst) { worst = drop; worstT = rows[i].t; }
          }
          if (worstT !== null) setMetric('most_stopped_at', fmtMmss(worstT));
          setMetric('watched_full_pct', String(Math.round(rows[rows.length - 1].pct * 10) / 10) + '%');
        }
        if (curveId === 'likes') {
          let peak = rows[0];
          rows.forEach(r => { if (r.pct > peak.pct) peak = r; });
          setMetric('most_liked_at', fmtMmss(peak.t));
        }
      }
    };

    // --- Drag dots ---
    // During a drag we move the dot + line in place (no full redraw, which
    // would destroy the dot under the pointer); on release we redraw fully
    // so the table and the chart are in the same (time) order again.
    let drag = null;
    editor.addEventListener('pointerdown', (ev) => {
      const dot = ev.target.closest('circle.chart-point-drag');
      if (!dot) return;
      const svg = dot.closest('svg');
      if (!svg) return;
      ev.preventDefault();
      const kind = svg.dataset.chart === 'views' ? 'series' : (svg.dataset.curve === 'retention' ? 'retention' : (svg.dataset.curve === 'likes' ? 'likes_series' : 'shares_series'));
      const idx = parseInt(dot.dataset.i, 10);
      const rows = readRows(kind).map(r => ({ a: r.a, b: r.b }));
      drag = { dot, svg, kind, idx, rows };
      dot.setPointerCapture(ev.pointerId);
    });
    const moveDotLine = (svg, pts, bottomY) => {
      const line = pts.map(p => p.x.toFixed(1) + ',' + p.y.toFixed(1)).join(' ');
      const poly = svg.querySelector('.chart-line');
      if (poly) poly.setAttribute('points', line);
      const area = svg.querySelector('.chart-area');
      if (area) area.setAttribute('points', pts[0].x.toFixed(1) + ',' + bottomY + ' ' + line + ' ' + pts[pts.length - 1].x.toFixed(1) + ',' + bottomY);
    };
    editor.addEventListener('pointermove', (ev) => {
      if (!drag) return;
      const { x, y } = svgPoint(drag.svg, ev);
      const g = groupFor(drag.kind);
      if (!g) return;
      const row = g.querySelectorAll('tbody tr, .ed-row')[drag.idx];
      if (!row) return;
      const ins = row.querySelectorAll('input');
      if (drag.svg.dataset.chart === 'views') {
        // Vertical drag only: label is edited in the table. 0-based
        // scale, matching Chart::area.
        const vals0 = drag.rows.map(r => parseFloat(r.b) || 0);
        const max0 = Math.max(...vals0, 1);
        const v = Math.max(0, Math.round(((156 - y) / 140) * max0));
        drag.rows[drag.idx].b = String(v);
        const vals = drag.rows.map(r => parseFloat(r.b) || 0);
        const max = Math.max(...vals, 1);
        const pts = drag.rows.map((r, i) => ({
          x: 8 + (i / (drag.rows.length - 1)) * 624,
          y: 156 - (parseFloat(r.b) || 0) / max * 140,
        }));
        moveDotLine(drag.svg, pts, 160);
        drag.dot.setAttribute('cx', pts[drag.idx].x.toFixed(1));
        drag.dot.setAttribute('cy', pts[drag.idx].y.toFixed(1));
        if (ins[1]) ins[1].value = drag.rows[drag.idx].b;
      } else {
        const duration = parseFloat(drag.svg.dataset.duration) || 0;
        const t = Math.round(Math.max(0, Math.min(duration, ((x - 10) / 620) * duration)) * 10) / 10;
        const pct = Math.round(Math.max(0, Math.min(100, ((170 - y) / 144) * 100)) * 10) / 10;
        drag.rows[drag.idx].a = String(t);
        drag.rows[drag.idx].b = String(pct);
        const sorted = drag.rows
          .map((r, i) => ({ t: parseMmss(r.a), pct: parseFloat(r.b), i }))
          .filter(r => r.t !== null && !isNaN(r.t) && !isNaN(r.pct))
          .sort((a, b) => a.t - b.t);
        const X = (tt) => 10 + Math.min(1, Math.max(0, tt / duration)) * 620;
        const Y = (pp) => 170 - (Math.min(100, Math.max(0, pp)) / 100) * 144;
        const pts = sorted.map(r => ({ x: X(r.t), y: Y(r.pct) }));
        moveDotLine(drag.svg, pts, 174);
        const pos = sorted.findIndex(r => r.i === drag.idx);
        if (pos >= 0) {
          drag.dot.setAttribute('cx', pts[pos].x.toFixed(1));
          drag.dot.setAttribute('cy', pts[pos].y.toFixed(1));
        }
        if (ins[0]) ins[0].value = String(t);
        if (ins[1]) ins[1].value = String(pct);
      }
    });
    const endDrag = () => {
      if (!drag) return;
      const kind = drag.kind;
      drag = null;
      redrawChart(kind);
    };
    editor.addEventListener('pointerup', endDrag);
    editor.addEventListener('pointercancel', endDrag);

    // --- Double-tap chart to add a point, double-tap a dot to delete ---
    editor.querySelectorAll('svg[data-chart="pct"]').forEach((svg) => {
      svg.addEventListener('dblclick', (ev) => {
        const kind = svg.dataset.curve === 'retention' ? 'retention' : (svg.dataset.curve === 'likes' ? 'likes_series' : 'shares_series');
        const dot = ev.target.closest('circle.chart-point-drag');
        const g = groupFor(kind);
        if (!g) return;
        if (dot) {
          const idx = parseInt(dot.dataset.i, 10);
          const row = g.querySelectorAll('tbody tr')[idx];
          if (row) {
            if (g.querySelectorAll('tbody tr').length <= 1) {
              row.querySelectorAll('input').forEach(i => i.value = '');
            } else row.remove();
          }
        } else {
          const { x, y } = svgPoint(svg, ev);
          const duration = parseFloat(svg.dataset.duration) || 0;
          const t = Math.max(0, Math.min(duration, ((x - 10) / 620) * duration));
          const pct = Math.max(0, Math.min(100, ((170 - y) / 144) * 100));
          const addBtn = document.querySelector('.dp-add[data-table="' + kind + '"]');
          if (addBtn) {
            addBtn.click();
            const rows = g.querySelectorAll('tbody tr');
            const row = rows[rows.length - 1];
            if (row) {
              const ins = row.querySelectorAll('input');
              if (ins[0]) ins[0].value = Math.round(t * 10) / 10;
              if (ins[1]) ins[1].value = Math.round(pct * 10) / 10;
            }
          }
        }
        redrawChart(kind);
      });
    });

    // --- Add / delete data-point rows ---
    document.addEventListener('click', (ev) => {
      const addBtn = ev.target.closest('.dp-add');
      if (addBtn) {
        const kind = addBtn.dataset.table;
        const g = addBtn.closest('.dp-group') || groupFor(kind);
        if (!g) return;
        const isTable = g.tagName === 'TABLE';
        const rows = g.querySelectorAll(isTable ? 'tbody tr' : '.ed-row');
        const last = rows[rows.length - 1];
        if (!last) return;
        const clone = last.cloneNode(true);
        clone.querySelectorAll('input').forEach(i => i.value = '');
        const fill = clone.querySelector('.ed-bar-fill');
        if (fill) fill.style.width = '0%';
        if (isTable) g.querySelector('tbody').appendChild(clone);
        else g.insertBefore(clone, addBtn);
        if (kind) redrawChart(kind);
        return;
      }
      const delBtn = ev.target.closest('.dp-del, .ed-del');
      if (delBtn) {
        const row = delBtn.closest('tr, .ed-row');
        const g = delBtn.closest('.dp-group');
        if (!row || !g) return;
        const isTable = g.tagName === 'TABLE';
        const rows = g.querySelectorAll(isTable ? 'tbody tr' : '.ed-row');
        if (rows.length <= 1) {
          row.querySelectorAll('input').forEach(i => i.value = '');
          const fill = row.querySelector('.ed-bar-fill');
          if (fill) fill.style.width = '0%';
        } else row.remove();
        if (g.dataset.kind) redrawChart(g.dataset.kind);
      }
    });

    // --- Auto graph: starter curve from the user's own entered values ---
    document.querySelectorAll('[data-autograph]').forEach((btn) => {
      btn.addEventListener('click', () => {
        const which = btn.dataset.autograph;
        const durInput = form.querySelector('[name="metrics[video_duration_s]"]');
        const duration = durInput ? (parseFloat(durInput.value) || 30) : 30;
        if (!confirm('Replace the current points with a starter curve built from the values you entered? You can drag every point after.')) return;
        if (which === 'retention') {
          const avgInput = form.querySelector('[name="metrics[avg_watched_pct]"]');
          const avg = avgInput ? (parseFloat(String(avgInput.value).replace('%', '')) || 50) : 50;
          const stopInput = form.querySelector('[name="metrics[most_stopped_at]"]');
          const stopped = stopInput ? parseMmss(stopInput.value) : null;
          const p = (avg > 0 && avg < 100) ? (100 / avg - 1) : 1;
          const rows = [];
          for (let i = 0; i <= 8; i++) {
            const t = Math.round((duration * i / 8) * 10) / 10;
            let pct = 100 * Math.pow(1 - t / duration, p);
            if (stopped !== null && t > stopped) pct *= 0.6;
            rows.push({ t, pct: Math.max(0, Math.round(pct * 10) / 10) });
          }
          writeRows('retention', rows, ['t', 'pct']);
          redrawChart('retention');
        } else {
          const likeInput = form.querySelector('[name="metrics[most_liked_at]"]');
          const peak = likeInput ? (parseMmss(likeInput.value) ?? duration) : duration;
          const rows = [];
          for (let i = 0; i <= 7; i++) {
            const t = Math.round((duration * i / 7) * 10) / 10;
            let pct;
            if (t <= peak) pct = peak > 0 ? 20 + 80 * (t / peak) : 100;
            else pct = duration > peak ? 100 * (1 - (t - peak) / (duration - peak)) : 0;
            rows.push({ t, pct: Math.max(0, Math.round(pct * 10) / 10) });
          }
          writeRows('likes_series', rows, ['t', 'pct']);
          redrawChart('likes_series');
        }
      });
    });

    refreshBars();
  }
});
