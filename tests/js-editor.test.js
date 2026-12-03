// Node test for public/assets/js/app.js — editor/review behaviour.
// Minimal DOM stub, zero external deps. Run: node tests/js-editor.test.js
// Fail-first for the live-test bugs: one list-row edit must NOT overwrite
// the whole list (the editor's same-name input sync), Review in form must
// switch panes + pre-fill, chart dots must drag per-row, duration changes
// must rescale the curves, and in-editor previews must live-update.
'use strict';
const fs = require('fs');
const path = require('path');
const vm = require('vm');

let pass = 0, fail = 0;
function check(name, ok, detail = '') {
  if (ok) { pass++; console.log('PASS ' + name); }
  else { fail++; console.log('FAIL ' + name + (detail ? ' — ' + detail : '')); }
}

// ---------------- minimal DOM stub ----------------
function unescapeSel(s) { return s.replace(/\\(.)/g, '$1'); }
function parseSimple(tok) {
  tok = unescapeSel(tok);
  let tag = null, id = null; const classes = []; const attrs = [];
  let i = 0;
  const m = tok.match(/^[a-zA-Z][a-zA-Z0-9]*/);
  if (m) { tag = m[0].toLowerCase(); i = m[0].length; }
  while (i < tok.length) {
    const ch = tok[i];
    if (ch === '#') { const mm = tok.slice(i + 1).match(/^[A-Za-z0-9_-]+/); id = mm[0]; i += 1 + mm[0].length; }
    else if (ch === '.') { const mm = tok.slice(i + 1).match(/^[A-Za-z0-9_-]+/); classes.push(mm[0]); i += 1 + mm[0].length; }
    else if (ch === '[') {
      // Find the matching ']' — attribute values are quoted and may
      // themselves contain brackets (e.g. [name="series[value][]"]).
      let j = i + 1, quote = null, end = -1;
      while (j < tok.length) {
        const c = tok[j];
        if (quote) { if (c === quote) quote = null; }
        else if (c === '"' || c === "'") quote = c;
        else if (c === ']') { end = j; break; }
        j++;
      }
      const inner = tok.slice(i + 1, end);
      const eq = inner.indexOf('=');
      if (eq === -1) attrs.push({ name: inner.trim(), value: null });
      else {
        let v = inner.slice(eq + 1).trim();
        if ((v.startsWith('"') && v.endsWith('"')) || (v.startsWith("'") && v.endsWith("'"))) v = v.slice(1, -1);
        attrs.push({ name: inner.slice(0, eq).trim(), value: v });
      }
      i = end + 1;
    } else i++;
  }
  return { tag, id, classes, attrs };
}
function matchSimple(el, s) {
  if (s.tag && el.tagName.toLowerCase() !== s.tag) return false;
  if (s.id && el.id !== s.id) return false;
  for (const c of s.classes) if (!el.classList.contains(c)) return false;
  for (const a of s.attrs) {
    const v = el.getAttribute(a.name);
    if (v === null || v === undefined) return false;
    if (a.value !== null && String(v) !== a.value) return false;
  }
  return true;
}
function matchesSelector(el, selector) {
  for (const group of selector.split(',')) {
    const parts = group.trim().split(/\s+/).filter(Boolean).map(parseSimple);
    if (!parts.length) continue;
    let cur = el; let ok = true;
    for (let i = parts.length - 1; i >= 0; i--) {
      if (!cur) { ok = false; break; }
      if (i === parts.length - 1) {
        if (!matchSimple(cur, parts[i])) { ok = false; break; }
      } else {
        let a = cur.parentNode; let found = false;
        while (a) { if (matchSimple(a, parts[i])) { found = true; cur = a; break; } a = a.parentNode; }
        if (!found) { ok = false; break; }
      }
    }
    if (ok) return true;
  }
  return false;
}
function descendants(el, out = []) {
  for (const c of el.children) { out.push(c); descendants(c, out); }
  return out;
}
class ClassList {
  constructor() { this._s = new Set(); }
  add(...c) { c.forEach((x) => this._s.add(x)); }
  remove(...c) { c.forEach((x) => this._s.delete(x)); }
  toggle(c, force) {
    if (force === undefined) { if (this._s.has(c)) this._s.delete(c); else this._s.add(c); return this._s.has(c); }
    if (force) this._s.add(c); else this._s.delete(c);
    return force;
  }
  contains(c) { return this._s.has(c); }
}
class El {
  constructor(tag) {
    this.tagName = tag.toUpperCase();
    this.children = []; this.parentNode = null;
    this.attributes = {}; this._listeners = {};
    this.classList = new ClassList();
    this.style = {}; this.dataset = {};
    this._value = ''; this.hidden = false; this.disabled = false;
    this.textContent = ''; this.viewBox = null;
  }
  get id() { return this.attributes.id || ''; }
  set id(v) { this.attributes.id = v; }
  get name() { return this.attributes.name || ''; }
  set name(v) { this.attributes.name = v; }
  get value() { return this._value; }
  set value(v) { this._value = v === null || v === undefined ? '' : String(v); }
  getAttribute(n) { const v = this.attributes[n]; return v === undefined ? null : v; }
  setAttribute(n, v) {
    this.attributes[n] = String(v);
    if (n.startsWith('data-')) {
      const key = n.slice(5).replace(/-([a-z])/g, (_, c) => c.toUpperCase());
      this.dataset[key] = String(v);
    }
    if (n === 'class') String(v).split(/\s+/).filter(Boolean).forEach((c) => this.classList.add(c));
    if (n === 'id') this.attributes.id = String(v);
  }
  appendChild(c) { c.parentNode = this; this.children.push(c); return c; }
  insertBefore(c, ref) {
    c.parentNode = this;
    const i = ref ? this.children.indexOf(ref) : -1;
    if (i >= 0) this.children.splice(i, 0, c); else this.children.push(c);
    return c;
  }
  remove() {
    if (!this.parentNode) return;
    const i = this.parentNode.children.indexOf(this);
    if (i >= 0) this.parentNode.children.splice(i, 1);
    this.parentNode = null;
  }
  cloneNode(deep) {
    const c = new El(this.tagName);
    c.attributes = { ...this.attributes };
    c.dataset = { ...this.dataset };
    c.classList = new ClassList();
    this.classList._s.forEach((x) => c.classList.add(x));
    c.style = { ...this.style };
    c._value = this._value; c.hidden = this.hidden; c.disabled = this.disabled;
    c.textContent = this.textContent; c.viewBox = this.viewBox;
    if (deep) for (const ch of this.children) c.appendChild(ch.cloneNode(true));
    return c;
  }
  addEventListener(type, fn) { (this._listeners[type] = this._listeners[type] || []).push(fn); }
  dispatchEvent(ev) {
    ev.target = ev.target || this;
    let node = this;
    while (node) {
      const ls = node._listeners[ev.type] || [];
      for (const fn of [...ls]) fn.call(node, ev);
      node = node.parentNode;
    }
    if (globalThis.__doc && globalThis.__doc !== this) {
      const ls = globalThis.__doc._listeners[ev.type] || [];
      for (const fn of [...ls]) fn.call(globalThis.__doc, ev);
    }
    return true;
  }
  querySelectorAll(sel) { return descendants(this).filter((e) => matchesSelector(e, sel)); }
  querySelector(sel) { return this.querySelectorAll(sel)[0] || null; }
  closest(sel) {
    let n = this;
    while (n) { if (matchesSelector(n, sel)) return n; n = n.parentNode; }
    return null;
  }
  getBoundingClientRect() { return { left: 0, top: 0, width: 640, height: 200 }; }
  setPointerCapture() {}
  scrollIntoView() {}
}
function makeDocument() {
  const doc = new El('#document');
  doc.body = new El('body');
  doc.appendChild(doc.body);
  doc.getElementById = function (id) {
    return descendants(this).find((e) => e.id === id) || null;
  };
  doc.createElement = (tag) => new El(tag);
  doc.createElementNS = (ns, tag) => new El(tag);
  globalThis.__doc = doc;
  return doc;
}
function makeEvent(type, props = {}) {
  return { type, target: null, bubbles: true, ...props, preventDefault() {} };
}
function loadApp(doc) {
  const code = fs.readFileSync(path.join(__dirname, '..', 'public', 'assets', 'js', 'app.js'), 'utf8');
  const sandbox = {
    document: doc,
    window: {
      matchMedia: () => ({ matches: false, addEventListener() {} }),
      addEventListener() {},
    },
    navigator: {},
    CSS: { escape: (s) => String(s).replace(/([\\!"#$%&'()*+,.\/:;<=>?@\[\\\]^`{|}~])/g, '\\$1') },
    console,
  };
  sandbox.window.window = sandbox.window;
  vm.createContext(sandbox);
  vm.runInContext(code, sandbox);
  // Fire DOMContentLoaded.
  const ev = makeEvent('DOMContentLoaded');
  (doc._listeners.DOMContentLoaded || []).forEach((fn) => fn.call(doc, ev));
}
function inputEl(name, value, cls = 'in') {
  const i = new El('input');
  i.setAttribute('name', name);
  i.setAttribute('class', cls);
  i.value = value;
  return i;
}
function fireInput(el) {
  el.dispatchEvent(makeEvent('input', { target: el }));
}

// ---------------- editor fixture ----------------
function buildEditor() {
  const doc = makeDocument();
  const editor = new El('div');
  editor.setAttribute('class', 'board-page editor-on');
  doc.body.appendChild(editor);
  const form = new El('form');
  form.setAttribute('id', 'editor-form');
  editor.appendChild(form);
  // Headline counts + key-metrics twins (same name, MUST stay in sync).
  form.appendChild(inputEl('metrics[views]', '1400000'));
  form.appendChild(inputEl('metrics[views]', '1400000'));
  form.appendChild(inputEl('metrics[likes]', '11600'));
  form.appendChild(inputEl('metrics[likes]', '11600'));
  // Duration + summary inputs.
  const dur = inputEl('metrics[video_duration_s]', '47.97'); form.appendChild(dur);
  const avgW = inputEl('metrics[avg_watched_pct]', '9%'); form.appendChild(avgW);
  const stopped = inputEl('metrics[most_stopped_at]', '0:01'); form.appendChild(stopped);
  const full = inputEl('metrics[watched_full_pct]', '1%'); form.appendChild(full);
  const liked = inputEl('metrics[most_liked_at]', '0:00'); form.appendChild(liked);
  const touched = new El('input');
  touched.setAttribute('type', 'hidden'); touched.setAttribute('name', 'touched'); touched.setAttribute('id', 'editor-touched');
  form.appendChild(touched);

  // Views chart table (3 rows) + svg.
  const seriesGroup = new El('table');
  seriesGroup.setAttribute('class', 'tbl dp-table dp-group');
  seriesGroup.setAttribute('data-kind', 'series');
  const sBody = new El('tbody'); seriesGroup.appendChild(sBody);
  const sRows = [];
  [['Aug 4', '490000'], ['Aug 5', '350000'], ['Aug 6', '168000']].forEach(([l, v]) => {
    const tr = new El('tr');
    tr.appendChild(inputEl('series[label][]', l));
    tr.appendChild(inputEl('series[value][]', v));
    sBody.appendChild(tr); sRows.push(tr);
  });
  form.appendChild(seriesGroup);
  const svgViews = new El('svg');
  svgViews.setAttribute('data-chart', 'views');
  svgViews.viewBox = { baseVal: { width: 640, height: 180 } };
  const vLine = new El('polyline'); vLine.setAttribute('class', 'chart-line'); svgViews.appendChild(vLine);
  const vArea = new El('polygon'); vArea.setAttribute('class', 'chart-area'); svgViews.appendChild(vArea);
  sRows.forEach((tr, i) => {
    const c = new El('circle');
    c.setAttribute('class', 'chart-point chart-point-drag');
    c.setAttribute('data-i', String(i));
    svgViews.appendChild(c);
  });
  editor.appendChild(svgViews);

  // Retention table (3 rows) + svg.
  const retGroup = new El('table');
  retGroup.setAttribute('class', 'tbl dp-table dp-group');
  retGroup.setAttribute('data-kind', 'retention');
  const rBody = new El('tbody'); retGroup.appendChild(rBody);
  const rRows = [];
  [['0', '100'], ['7', '18'], ['27', '2']].forEach(([t, p]) => {
    const tr = new El('tr');
    tr.appendChild(inputEl('retention[t][]', t));
    tr.appendChild(inputEl('retention[pct][]', p));
    rBody.appendChild(tr); rRows.push(tr);
  });
  form.appendChild(retGroup);
  const svgRet = new El('svg');
  svgRet.setAttribute('data-chart', 'pct');
  svgRet.setAttribute('data-curve', 'retention');
  svgRet.setAttribute('data-duration', '47.97');
  svgRet.viewBox = { baseVal: { width: 640, height: 200 } };
  const rLine = new El('polyline'); rLine.setAttribute('class', 'chart-line'); svgRet.appendChild(rLine);
  const rArea = new El('polygon'); rArea.setAttribute('class', 'chart-area'); svgRet.appendChild(rArea);
  rRows.forEach((tr, i) => {
    const c = new El('circle');
    c.setAttribute('class', 'chart-point chart-point-drag');
    c.setAttribute('data-kind', 'retention'); c.setAttribute('data-i', String(i));
    svgRet.appendChild(c);
  });
  editor.appendChild(svgRet);

  // Traffic card: view bars + editor rows (for live-preview test).
  const card = new El('div'); card.setAttribute('class', 'bp-card'); form.appendChild(card);
  const barRows = [];
  [['For You', 85], ['Search', 5]].forEach(([label, pct]) => {
    const row = new El('div'); row.setAttribute('class', 'bar-row');
    const head = new El('div'); head.setAttribute('class', 'bar-head');
    const sp = new El('span'); sp.textContent = label; head.appendChild(sp);
    const b = new El('b'); b.textContent = pct.toFixed(1) + '%'; head.appendChild(b);
    row.appendChild(head);
    const track = new El('div'); track.setAttribute('class', 'bar-track');
    const fill = new El('div'); fill.setAttribute('class', 'bar-fill'); fill.style.width = pct + '%';
    track.appendChild(fill); row.appendChild(track);
    card.appendChild(row); barRows.push(row);
  });
  const tGroup = new El('div');
  tGroup.setAttribute('class', 'ed-rows dp-group');
  tGroup.setAttribute('data-kind', 'traffic');
  const tRows = [];
  [['For You', '85'], ['Search', '5']].forEach(([label, pct]) => {
    const row = new El('div'); row.setAttribute('class', 'ed-row');
    const lab = inputEl('audience[traffic][label][]', label, 'in ed-label'); row.appendChild(lab);
    const val = inputEl('audience[traffic][pct][]', pct, 'in ed-val'); row.appendChild(val);
    const bar = new El('div'); bar.setAttribute('class', 'ed-bar');
    const fill = new El('div'); fill.setAttribute('class', 'ed-bar-fill'); fill.style.width = pct + '%';
    bar.appendChild(fill); row.appendChild(bar);
    tGroup.appendChild(row); tRows.push(row);
  });
  card.appendChild(tGroup);
  return { doc, editor, form, sRows, rRows, tRows, barRows, svgViews, svgRet, dur, avgW, stopped, full, liked, touched };
}

// ---- Test 1: one list-row edit must not overwrite the whole list ----
{
  const f = buildEditor();
  loadApp(f.doc);
  const vals = f.sRows.map((tr) => tr.querySelectorAll('input')[1]);
  vals[0].value = '111111';
  fireInput(vals[0]);
  check('bug1-js: editing one views value leaves the other rows alone',
    vals[0].value === '111111' && vals[1].value === '350000' && vals[2].value === '168000',
    'got ' + vals.map((v) => v.value).join(','));
  const labels = f.sRows.map((tr) => tr.querySelectorAll('input')[0]);
  labels[1].value = 'Oct 9';
  fireInput(labels[1]);
  check('bug1-js: editing one views label leaves the other labels alone',
    labels[0].value === 'Aug 4' && labels[1].value === 'Oct 9' && labels[2].value === 'Aug 6',
    'got ' + labels.map((v) => v.value).join(','));
  const pcts = f.rRows.map((tr) => tr.querySelectorAll('input')[1]);
  pcts[0].value = '80';
  fireInput(pcts[0]);
  check('bug1-js: editing one retention pct leaves the other rows alone',
    pcts[0].value === '80' && pcts[1].value === '18' && pcts[2].value === '2',
    'got ' + pcts.map((v) => v.value).join(','));
  const tvals = f.tRows.map((tr) => tr.querySelectorAll('input')[1]);
  tvals[0].value = '70';
  fireInput(tvals[0]);
  check('bug1-js: editing one traffic pct leaves the other rows alone',
    tvals[0].value === '70' && tvals[1].value === '5',
    'got ' + tvals.map((v) => v.value).join(','));
  // The intended sync (headline counts <-> key metrics twins) still works.
  const viewsTwins = f.form.querySelectorAll('[name="metrics[views]"]');
  viewsTwins[0].value = '1500000';
  fireInput(viewsTwins[0]);
  check('bug1-js: duplicated scalar fields (headline views) still sync',
    viewsTwins[1].value === '1500000', 'twin got ' + viewsTwins[1].value);
  // Touched tracking: typing a summary marks it touched.
  f.avgW.value = '25.5%';
  fireInput(f.avgW);
  check('bug8c-js: typing a summary marks it touched',
    (f.touched.value || '').includes('metrics.avg_watched_pct'), 'touched=' + f.touched.value);
  // ...and a later curve redraw must NOT overwrite the typed summary.
  const rp = f.rRows[1].querySelectorAll('input')[1];
  rp.value = '30';
  fireInput(rp);
  check('bug8c-js: live curve redraw does not overwrite a typed summary',
    f.avgW.value === '25.5%', 'avg-watched got ' + f.avgW.value);
  // Live preview: editing a traffic row updates the view bar above it.
  check('bug8f-js: traffic bar live-updates from the editor row',
    f.barRows[0].querySelector('.bar-fill').style.width === '70%' &&
    f.barRows[0].querySelector('b').textContent === '70.0%',
    'bar=' + f.barRows[0].querySelector('.bar-fill').style.width);
  // Duration change rescales the curves (comparison e).
  f.dur.value = '60';
  fireInput(f.dur);
  check('bug-duration-js: changing duration rescales the retention chart',
    f.svgRet.dataset.duration === '60' || f.svgRet.getAttribute('data-duration') === '60',
    'data-duration=' + f.svgRet.getAttribute('data-duration'));
  // Drag: views dot 1 moves only its own row. (Reset rows first —
  // earlier checks in this fixture mutated them.)
  ['490000', '350000', '168000'].forEach((v, i) => {
    const ins = f.sRows[i].querySelectorAll('input'); if (ins[1]) ins[1].value = v;
  });
  const dots = f.svgViews.querySelectorAll('circle.chart-point-drag');
  const dot = dots[1];
  dot.dispatchEvent(makeEvent('pointerdown', { target: dot, clientX: 320, clientY: 90, pointerId: 1 }));
  dot.dispatchEvent(makeEvent('pointermove', { target: dot, clientX: 320, clientY: 86, pointerId: 1 }));
  dot.dispatchEvent(makeEvent('pointerup', { target: dot, pointerId: 1 }));
  const afterDrag = f.sRows.map((tr) => tr.querySelectorAll('input')[1].value);
  check('bug6-drag-js: dragging a views dot changes only its own row',
    afterDrag[0] === '490000' && afterDrag[2] === '168000' && afterDrag[1] !== '350000',
    'got ' + afterDrag.join(','));
  // Drag: retention dot 1 moves only its own row. (Reset rows first —
  // earlier checks in this fixture mutated them.)
  ['100', '18', '2'].forEach((v, i) => {
    const ins = f.rRows[i].querySelectorAll('input'); if (ins[1]) ins[1].value = v;
  });
  const rdots = f.svgRet.querySelectorAll('circle.chart-point-drag');
  const rdot = rdots[1];
  rdot.dispatchEvent(makeEvent('pointerdown', { target: rdot, clientX: 100, clientY: 100, pointerId: 2 }));
  rdot.dispatchEvent(makeEvent('pointermove', { target: rdot, clientX: 100, clientY: 60, pointerId: 2 }));
  rdot.dispatchEvent(makeEvent('pointerup', { target: rdot, pointerId: 2 }));
  const rAfter = f.rRows.map((tr) => tr.querySelectorAll('input')[1].value);
  check('bug6-drag-js: dragging a retention dot changes only its own row',
    rAfter[0] === '100' && rAfter[2] === '2' && rAfter[1] !== '18',
    'got ' + rAfter.join(','));
}

// ---- Test 2: Review in form switches panes + pre-fills ----
{
  const doc = makeDocument();
  const segForm = new El('button'); segForm.setAttribute('data-mode', 'form');
  const segLink = new El('button'); segLink.setAttribute('data-mode', 'link'); segLink.classList.add('on');
  doc.body.appendChild(segForm); doc.body.appendChild(segLink);
  const paneForm = new El('div'); paneForm.setAttribute('id', 'pane-form'); paneForm.hidden = true;
  const form = new El('form'); paneForm.appendChild(form);
  const mk = (name, type = 'text') => {
    const i = new El('input'); i.setAttribute('name', name); i.setAttribute('type', type);
    form.appendChild(i); return i;
  };
  const titleI = mk('title'); const viewsI = mk('views'); const likesI = mk('likes');
  const durI = mk('video_duration_s'); const upI = mk('uploaded_at', 'datetime-local');
  const presetI = new El('select'); presetI.setAttribute('name', 'country_preset'); form.appendChild(presetI);
  const limitI = mk('country_limit', 'number');
  doc.body.appendChild(paneForm);
  const paneLink = new El('div'); paneLink.setAttribute('id', 'pane-link');
  const review = new El('div');
  review.setAttribute('id', 'fetch-review');
  review.setAttribute('data-title', 'In a sea of people');
  review.setAttribute('data-video-url', 'https://vm.tiktok.com/x');
  review.setAttribute('data-description', 'Fetched from TikTok link. Author: @creator1');
  review.setAttribute('data-views', '1400000');
  review.setAttribute('data-likes', '11600');
  review.setAttribute('data-comments', '66');
  review.setAttribute('data-shares', '1233');
  review.setAttribute('data-saves', '738');
  review.setAttribute('data-duration', '47.97');
  review.setAttribute('data-posted-at', '2026-08-04 05:55:00');
  const avg = new El('input'); avg.setAttribute('id', 'review-avg-watch'); review.appendChild(avg);
  const gen = new El('button'); gen.setAttribute('id', 'review-generate'); gen.disabled = true; review.appendChild(gen);
  const note = new El('p'); note.setAttribute('id', 'review-generate-note'); review.appendChild(note);
  const inForm = new El('button'); inForm.setAttribute('id', 'review-in-form'); review.appendChild(inForm);
  paneLink.appendChild(review);
  doc.body.appendChild(paneLink);
  loadApp(doc);
  inForm.dispatchEvent(makeEvent('click', { target: inForm }));
  check('bug4b-js: Review in form shows the form pane and hides the link pane',
    paneForm.hidden === false && paneLink.hidden === true,
    'form.hidden=' + paneForm.hidden + ' link.hidden=' + paneLink.hidden);
  check('bug4b-js: Review in form pre-fills fetched values',
    titleI.value === 'In a sea of people' && viewsI.value === '1400000' && likesI.value === '11600' &&
    durI.value === '47.97' && upI.value === '2026-08-04T05:55',
    'title=' + titleI.value + ' views=' + viewsI.value + ' uploaded_at=' + upI.value);
  // Generate gating: disabled until avg watch is filled.
  avg.value = '';
  avg.dispatchEvent(makeEvent('input', { target: avg }));
  const disabledEmpty = gen.disabled === true;
  avg.value = '4.2';
  avg.dispatchEvent(makeEvent('input', { target: avg }));
  check('bug4e-js: Generate stays disabled until avg watch, then enables',
    disabledEmpty && gen.disabled === false, 'disabledEmpty=' + disabledEmpty + ' disabledAfter=' + gen.disabled);
}

console.log('\n' + pass + ' passed, ' + fail + ' failed.');
process.exit(fail === 0 ? 0 : 1);
