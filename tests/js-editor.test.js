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
    // Round 30: app.js sets the scrubber fill via style.setProperty
    // ('--fill'), so the mock style emulates CSSStyleDeclaration for
    // custom properties (plain assignment cannot set a --var).
    this.style = { setProperty(k, v) { this[k] = String(v); },
      getPropertyValue(k) { return this[k] || ''; },
      removeProperty(k) { delete this[k]; } };
    this.dataset = {};
    this._value = ''; this.hidden = false; this.disabled = false;
    this.textContent = ''; this.viewBox = null;
    // Round 44: tab-ink placement reads link.offsetLeft/offsetWidth
    // (layout geometry); the stub defaults them to 0 and tests set
    // them per fixture link.
    this.offsetLeft = 0; this.offsetWidth = 0;
    // Media-element behaviour (player round 13): a stub <video> needs
    // play()/pause()/paused/currentTime/duration/error like a real one.
    // play() flips paused, fires 'play', and returns a thenable with
    // .catch() (real play() returns a promise); pause() flips paused
    // and fires 'pause'. duration defaults to NaN (not loaded yet).
    this.paused = true; this.currentTime = 0; this.duration = NaN; this.error = null;
  }
  play() {
    // A real browser restarts from 0 when play() follows ended.
    if (isFinite(this.duration) && this.currentTime >= this.duration) this.currentTime = 0;
    this.paused = false;
    this.dispatchEvent(makeEvent('play', { target: this }));
    return { catch() {}, then(fn) { if (fn) fn(); return this; } };
  }
  pause() {
    this.paused = true;
    this.dispatchEvent(makeEvent('pause', { target: this }));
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
  appendChild(c) {
    // Real DOM move semantics: appending a node that already has a
    // parent moves it (no duplicates) — sortTableRows relies on this.
    if (c.parentNode) { const i = c.parentNode.children.indexOf(c); if (i >= 0) c.parentNode.children.splice(i, 1); }
    c.parentNode = this; this.children.push(c); return c;
  }
  insertBefore(c, ref) {
    if (c.parentNode) { const i = c.parentNode.children.indexOf(c); if (i >= 0) c.parentNode.children.splice(i, 1); }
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
    // Round 21: minimal focus model — a real browser moves document
    // focus on pointerdown (a tap into a field focuses it; a tap on
    // blank space moves focus to <body>) and on focusin/focus.
    // flushPendingSorts() reads document.activeElement, and without
    // this the harness cannot tell a tap that landed inside a group
    // from one that landed outside it (loop test 20: the deferred
    // sort never flushed because every tap-commit defers).
    if (globalThis.__doc && (ev.type === 'pointerdown' || ev.type === 'focusin' || ev.type === 'focus')) {
      const t = ev.target;
      if (t && /^(INPUT|BUTTON|SELECT|TEXTAREA)$/.test(t.tagName || '')) globalThis.__doc.activeElement = t;
      else if (ev.type === 'pointerdown') globalThis.__doc.activeElement = globalThis.__doc.body;
    }
    let node = this;
    let docFired = false;
    while (node) {
      const ls = node._listeners[ev.type] || [];
      for (const fn of [...ls]) fn.call(node, ev);
      if (node === globalThis.__doc) docFired = true;
      node = node.parentNode;
    }
    // The parent walk already reaches the document for attached nodes;
    // only fire its listeners here for detached subtrees (real DOM
    // bubbles to document exactly once).
    if (!docFired && globalThis.__doc && globalThis.__doc !== this) {
      const ls = globalThis.__doc._listeners[ev.type] || [];
      for (const fn of [...ls]) fn.call(globalThis.__doc, ev);
    }
    return true;
  }
  querySelectorAll(sel) { return descendants(this).filter((e) => matchesSelector(e, sel)); }
  querySelector(sel) { return this.querySelectorAll(sel)[0] || null; }
  matches(sel) { return matchesSelector(this, sel); }
  get parentElement() { return this.parentNode; }
  get previousElementSibling() {
    if (!this.parentNode) return null;
    const i = this.parentNode.children.indexOf(this);
    return i > 0 ? this.parentNode.children[i - 1] : null;
  }
  get nextElementSibling() {
    if (!this.parentNode) return null;
    const i = this.parentNode.children.indexOf(this);
    return (i >= 0 && i < this.parentNode.children.length - 1) ? this.parentNode.children[i + 1] : null;
  }
  closest(sel) {
    let n = this;
    while (n) { if (matchesSelector(n, sel)) return n; n = n.parentNode; }
    return null;
  }
  click() { this.dispatchEvent(makeEvent('click', { target: this })); }
  // Round 23: a real form.submit() posts WITHOUT firing submit
  // listeners (and without a native confirm) — the harness records
  // the submission so the in-page confirm dialog can be tested.
  submit() { this._submitted = true; }
  getBoundingClientRect() { return { left: 0, top: 0, width: 640, height: 200 }; }
  setPointerCapture() {}
  scrollIntoView() {}
}
function makeDocument() {
  const doc = new El('#document');
  doc.body = new El('body');
  doc.activeElement = null;
  doc.appendChild(doc.body);
  doc.getElementById = function (id) {
    return descendants(this).find((e) => e.id === id) || null;
  };
  doc.createElement = (tag) => new El(tag);
  doc.createElementNS = (ns, tag) => new El(tag);
  doc.createTextNode = (text) => { const n = new El('#text'); n.textContent = String(text); return n; };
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
  svgViews.setAttribute('data-trend', 'views');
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
  // Round 17: pick the dot by data-i (its DOM row), not by position
  // in the list — the chart plots a time-sorted display copy, and an
  // earlier check in this fixture renamed row 1 to "Oct 9", so the
  // dots are appended in date order (Aug 4, Aug 6, Oct 9) and
  // dots[1] is row 2, not row 1.
  const dot = dots.find((c) => c.getAttribute('data-i') === '1');
  dot.dispatchEvent(makeEvent('pointerdown', { target: dot, clientX: 577, clientY: 90, pointerId: 1 }));
  dot.dispatchEvent(makeEvent('pointermove', { target: dot, clientX: 577, clientY: 86, pointerId: 1 }));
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

// ---- Test 3: typing a series time must NOT mangle rows ----
// (BUG 4: the old redrawChart wrote sorted rows back into the inputs
// on every keystroke — "11" became "1", "18" became "35.3258".)
// Round 9: sorting NEVER happens on the keystroke. Round 8 sorted a
// typed time's row live on every 'input' event, and the live re-test
// proved it eats the next keystroke in a real browser: typing "48"
// left "4", typing "11" left "1" (a Playwright fill never sees it,
// which is why the round-8 harness checks passed). The row stays put
// while typing; sorting happens only on commit (blur / change / Enter).
{
  const f = buildEditor();
  loadApp(f.doc);
  const times = f.rRows.map((tr) => tr.querySelectorAll('input')[0]);
  const pcts = f.rRows.map((tr) => tr.querySelectorAll('input')[1]);
  const domOrder = () => f.rRows[0].parentNode.querySelectorAll('tr').map((tr) => tr.querySelectorAll('input')[0].value);
  // Type "48" one keystroke at a time into the middle row's time.
  times[1].value = '4'; fireInput(times[1]);
  check('bug4-js: first keystroke lands, row does not move mid-typing',
    times[1].value === '4' && domOrder().join(',') === '0,4,27',
    'value=' + times[1].value + ' dom=' + domOrder().join(','));
  times[1].value = '48'; fireInput(times[1]);
  check('bug4-js: typing a retention time does not mangle rows',
    times.map((t) => t.value).join(',') === '0,48,27' &&
    pcts.map((p) => p.value).join(',') === '100,18,2',
    'times=' + times.map((t) => t.value).join(',') + ' pcts=' + pcts.map((p) => p.value).join(','));
  check('bug4-js: no mid-typing sort — the 48s row stays 2nd until commit',
    domOrder().join(',') === '0,48,27', 'dom=' + domOrder().join(','));
  // Commit with a blur: the row moves to its sorted place at once.
  times[1].dispatchEvent(makeEvent('focusout', { target: times[1] }));
  check('bug4-js: blur sorts the retention table by time',
    domOrder().join(',') === '0,27,48', 'dom=' + domOrder().join(','));
  // Sorting also happens on blur (for programmatic sets that never
  // fire 'input'): scramble the times, then focusout.
  times[0].value = '27'; times[1].value = '7'; times[2].value = '0';
  times[1].dispatchEvent(makeEvent('focusout', { target: times[1] }));
  const ordered = f.rRows[0].parentNode.querySelectorAll('tr').map((tr) => tr.querySelectorAll('input')[0].value);
  check('bug4-js: blur sorts the retention table by time',
    ordered.join(',') === '0,7,27', 'ordered=' + ordered.join(','));
  // A change event (paste path) also marks the field touched.
  f.avgW.value = '9%';
  f.avgW.dispatchEvent(makeEvent('change', { target: f.avgW }));
  check('bug1-js: change event marks a pasted summary touched',
    (f.touched.value || '').includes('metrics.avg_watched_pct'), 'touched=' + f.touched.value);
}

// ---- Test 4: "+ Add point" buttons exist for retention + likes ----
function buildEditor2() {
  const doc = makeDocument();
  const editor = new El('div');
  editor.setAttribute('class', 'board-page editor-on');
  doc.body.appendChild(editor);
  const form = new El('form');
  form.setAttribute('id', 'editor-form');
  editor.appendChild(form);
  const touched = new El('input');
  touched.setAttribute('type', 'hidden'); touched.setAttribute('name', 'touched'); touched.setAttribute('id', 'editor-touched');
  form.appendChild(touched);
  const mkTable = (kind, rows) => {
    const g = new El('table');
    g.setAttribute('class', 'tbl dp-table dp-group');
    g.setAttribute('data-kind', kind);
    const body = new El('tbody'); g.appendChild(body);
    const out = [];
    rows.forEach(([a, b]) => {
      const tr = new El('tr');
      tr.appendChild(inputEl(kind + '[t][]', a));
      tr.appendChild(inputEl(kind + '[pct][]', b));
      body.appendChild(tr); out.push(tr);
    });
    form.appendChild(g);
    const btn = new El('button');
    btn.setAttribute('class', 'btn btn-ghost btn-sm dp-add');
    btn.setAttribute('data-table', kind);
    btn.setAttribute('type', 'button');
    form.appendChild(btn);
    return { g, body, rows: out, btn };
  };
  const mkPctSvg = (kind) => {
    const svg = new El('svg');
    svg.setAttribute('data-chart', 'pct');
    // Round 47: the likes curve id is 'likes' (Chart::pctCurve id),
    // like the real page — 'likes_series' is the table kind, not the
    // curve id, and redrawChart looks the curve up by curve id.
    svg.setAttribute('data-curve', kind === 'likes_series' ? 'likes' : kind);
    svg.setAttribute('data-duration', '47.97');
    svg.viewBox = { baseVal: { width: 640, height: 200 } };
    const line = new El('polyline'); line.setAttribute('class', 'chart-line'); svg.appendChild(line);
    const area = new El('polygon'); area.setAttribute('class', 'chart-area'); svg.appendChild(area);
    editor.appendChild(svg);
    return svg;
  };
  const ret = mkTable('retention', [['0', '100'], ['7', '18']]);
  mkPctSvg('retention');
  const likes = mkTable('likes_series', [['0', '82'], ['9', '0']]);
  mkPctSvg('likes_series');
  return { doc, editor, form, ret, likes };
}
// Round 47: "+ Add point" used to append a BLANK row, and a blank row
// plots nothing — the user tapped "+ Add point" on the trend charts
// and no dot ever appeared (phone recording 2026-12-05). The new row
// is now prefilled, so a dot appears at once: retention gets the last
// time + 1s + the last % (7 -> "0:08", 18%), likes gets 9 -> "0:10".
{
  const f = buildEditor2();
  loadApp(f.doc);
  // Draw the initial curves first (the fixture svgs start empty).
  fireInput(f.ret.rows[0].querySelectorAll('input')[1]);
  fireInput(f.likes.rows[0].querySelectorAll('input')[1]);
  const retSvg = f.doc.querySelector('svg[data-curve="retention"]');
  const likesSvg = f.doc.querySelector('svg[data-curve="likes"]');
  const retDotsBefore = retSvg.querySelectorAll('circle.chart-point-drag').length;
  const likesDotsBefore = likesSvg.querySelectorAll('circle.chart-point-drag').length;
  f.ret.btn.dispatchEvent(makeEvent('click', { target: f.ret.btn }));
  const retRows = f.ret.body.querySelectorAll('tr');
  const retLast = retRows[retRows.length - 1].querySelectorAll('input');
  const retDots = retSvg.querySelectorAll('circle.chart-point-drag');
  check('r47-js: retention "+ Add point" prefills the next time + last % and a dot appears at once',
    retRows.length === 3 && retLast[0].value === '0:08' && retLast[1].value === '18'
    && retDots.length === retDotsBefore + 1
    && retDots.some((c) => c.getAttribute('data-t') === '8' && c.getAttribute('data-pct') === '18'),
    'rows=' + retRows.length + ' last=' + retLast[0].value + '/' + retLast[1].value + ' dots=' + retDots.length);
  f.likes.btn.dispatchEvent(makeEvent('click', { target: f.likes.btn }));
  const likesRows = f.likes.body.querySelectorAll('tr');
  const likesLast = likesRows[likesRows.length - 1].querySelectorAll('input');
  const likesDots = likesSvg.querySelectorAll('circle.chart-point-drag');
  check('r47-js: likes "+ Add point" prefills the next time + last % and a dot appears at once',
    likesRows.length === 3 && likesLast[0].value === '0:10' && likesLast[1].value === '0'
    && likesDots.length === likesDotsBefore + 1
    && likesDots.some((c) => c.getAttribute('data-t') === '10' && c.getAttribute('data-pct') === '0'),
    'rows=' + likesRows.length + ' last=' + likesLast[0].value + '/' + likesLast[1].value + ' dots=' + likesDots.length);
}

// ---- Test 5: editor previews cover Locations, Total viewers, Top words ----
{
  const doc = makeDocument();
  const editor = new El('div');
  editor.setAttribute('class', 'board-page editor-on');
  doc.body.appendChild(editor);
  const form = new El('form');
  form.setAttribute('id', 'editor-form');
  editor.appendChild(form);
  const touched = new El('input');
  touched.setAttribute('type', 'hidden'); touched.setAttribute('name', 'touched'); touched.setAttribute('id', 'editor-touched');
  form.appendChild(touched);
  // Locations card: view rows (.bp-loc) + editor group data-kind="location".
  const locCard = new El('div'); locCard.setAttribute('class', 'bp-card'); form.appendChild(locCard);
  const locRows = [];
  [['Egypt', '8.6'], ['United States', '5.8']].forEach(([label, pct]) => {
    const row = new El('div'); row.setAttribute('class', 'bp-loc');
    const head = new El('div'); head.setAttribute('class', 'bp-loc-head');
    const sp = new El('span'); sp.textContent = label; head.appendChild(sp);
    const b = new El('b'); b.textContent = pct + '%'; head.appendChild(b);
    row.appendChild(head);
    const track = new El('div'); track.setAttribute('class', 'bar-track');
    const fill = new El('div'); fill.setAttribute('class', 'bar-fill'); fill.style.width = pct + '%';
    track.appendChild(fill); row.appendChild(track);
    locCard.appendChild(row); locRows.push(row);
  });
  const locGroup = new El('div');
  locGroup.setAttribute('class', 'ed-rows dp-group');
  locGroup.setAttribute('data-kind', 'location');
  const locInputs = [];
  [['Egypt', '8.6'], ['United States', '5.8']].forEach(([label, pct]) => {
    const row = new El('div'); row.setAttribute('class', 'ed-row');
    row.appendChild(inputEl('audience[location][label][]', label, 'in ed-label'));
    const val = inputEl('audience[location][pct][]', pct, 'in ed-val'); row.appendChild(val);
    locGroup.appendChild(row); locInputs.push(val);
  });
  locCard.appendChild(locGroup);
  // Total viewers card: view numbers + the summary inputs in the same card.
  const tvCard = new El('div'); tvCard.setAttribute('class', 'bp-card'); form.appendChild(tvCard);
  const big = new El('div'); big.setAttribute('class', 'bp-big'); big.textContent = '1.2M'; tvCard.appendChild(big);
  const delta = new El('div'); delta.setAttribute('class', 'bp-delta');
  const deltaTxt = new El('span'); deltaTxt.setAttribute('class', 'bp-delta-txt'); deltaTxt.textContent = '+1.5K (vs 1d ago)'; delta.appendChild(deltaTxt);
  tvCard.appendChild(delta);
  const tvInput = inputEl('metrics[total_viewers]', '1200000'); tvCard.appendChild(tvInput);
  const tvDelta = inputEl('metrics[total_viewers_delta]', '1500'); tvCard.appendChild(tvDelta);
  const tvLabel = inputEl('metrics[total_viewers_delta_label]', 'vs 1d ago'); tvCard.appendChild(tvLabel);
  // Top words card: view table (1 row) + editor group with 2 rows.
  const wCard = new El('div'); wCard.setAttribute('class', 'bp-card'); form.appendChild(wCard);
  const wView = new El('table'); wView.setAttribute('class', 'bp-words-view');
  const wBody = new El('tbody'); wView.appendChild(wBody);
  const wTr = new El('tr');
  const wTd1 = new El('td'); wTd1.textContent = 'love'; wTr.appendChild(wTd1);
  const wTd2 = new El('td'); wTd2.textContent = '12'; wTr.appendChild(wTd2);
  wBody.appendChild(wTr);
  wCard.appendChild(wView);
  const wGroup = new El('div');
  wGroup.setAttribute('class', 'ed-rows dp-group');
  wGroup.setAttribute('data-kind', 'words');
  const wInputs = [];
  [['love', '12'], ['great', '8']].forEach(([w, c]) => {
    const row = new El('div'); row.setAttribute('class', 'ed-row');
    row.appendChild(inputEl('words[word][]', w, 'in ed-label'));
    const val = inputEl('words[cnt][]', c, 'in ed-val'); row.appendChild(val);
    wGroup.appendChild(row); wInputs.push(val);
  });
  wCard.appendChild(wGroup);
  loadApp(doc);
  locInputs[0].value = '9.6';
  fireInput(locInputs[0]);
  check('bug8-js: locations preview updates from the editor row',
    locRows[0].querySelector('b').textContent === '9.6%' &&
    locRows[0].querySelector('.bar-fill').style.width === '9.6%',
    'b=' + locRows[0].querySelector('b').textContent);
  tvInput.value = '1300000';
  fireInput(tvInput);
  tvDelta.value = '2000';
  fireInput(tvDelta);
  check('bug8-js: total viewers preview mirrors the summary inputs',
    big.textContent === '1.3M' && deltaTxt.textContent === '+2K',
    'big=' + big.textContent + ' delta=' + deltaTxt.textContent);
  tvDelta.value = '';
  fireInput(tvDelta);
  check('fix225-js: delta clear par row remove, height auto (gap nahi)',
    tvCard.querySelector('.bp-delta') === null,
    'delta row still present');
  tvDelta.value = '28';
  fireInput(tvDelta);
  const deltaBack = tvCard.querySelector('.bp-delta');
  check('fix225-js: delta dobara likhne par row wapas create',
    deltaBack !== null && deltaBack.querySelector('.bp-delta-txt').textContent === '+28'
    && deltaBack.querySelector('.bp-delta-lbl').textContent === '(vs 1d ago)',
    'delta=' + (deltaBack ? deltaBack.querySelector('.bp-delta-txt').textContent : 'null'));
  wInputs[1].value = '9';
  fireInput(wInputs[1]);
  const wViewRows = wBody.querySelectorAll('tr');
  check('bug8-js: top words view rebuilds when editor rows outnumber it',
    wViewRows.length === 2 &&
    wViewRows[1].querySelectorAll('td')[0].textContent === 'great' &&
    wViewRows[1].querySelectorAll('td')[1].textContent === '9',
    'rows=' + wViewRows.length);
}

// ---- Test 6: fetch loading state appears on submit ----
{
  const doc = makeDocument();
  const fetchForm = new El('form');
  fetchForm.setAttribute('action', '/boards/fetch');
  const btn = new El('button'); btn.setAttribute('type', 'submit'); btn.textContent = 'Fetch video';
  fetchForm.appendChild(btn);
  const st = new El('p'); st.setAttribute('id', 'fetch-status'); st.hidden = true;
  fetchForm.appendChild(st);
  doc.body.appendChild(fetchForm);
  loadApp(doc);
  fetchForm.dispatchEvent(makeEvent('submit', { target: fetchForm }));
  check('bug6-js: fetch submit shows loading state',
    btn.disabled === true && btn.textContent === 'Fetching video…' && st.hidden === false,
    'disabled=' + btn.disabled + ' text=' + btn.textContent + ' hidden=' + st.hidden);
}

// ---- Test 7 (LEFTOVER 4/7): editor previews mirror every keystroke ----
// Faithful generated-board fixture: views + retention charts, traffic
// bars, top-words view table, total-viewers numbers — all populated.
{
  const f = buildEditor();
  // Total viewers card: view numbers + summary inputs in the same card.
  const tvCard = new El('div'); tvCard.setAttribute('class', 'bp-card'); f.form.appendChild(tvCard);
  const big = new El('div'); big.setAttribute('class', 'bp-big'); big.textContent = '1.2M'; tvCard.appendChild(big);
  const delta = new El('div'); delta.setAttribute('class', 'bp-delta');
  const deltaTxt = new El('span'); deltaTxt.setAttribute('class', 'bp-delta-txt'); deltaTxt.textContent = '+1.5K (vs 1d ago)'; delta.appendChild(deltaTxt);
  tvCard.appendChild(delta);
  const tvInput = inputEl('metrics[total_viewers]', '1200000'); tvCard.appendChild(tvInput);
  const tvDelta = inputEl('metrics[total_viewers_delta]', '1500'); tvCard.appendChild(tvDelta);
  const tvLabel = inputEl('metrics[total_viewers_delta_label]', 'vs 1d ago'); tvCard.appendChild(tvLabel);
  // Top words card: view table (2 rows) + editor group (2 rows).
  const wCard = new El('div'); wCard.setAttribute('class', 'bp-card'); f.form.appendChild(wCard);
  const wView = new El('table'); wView.setAttribute('class', 'bp-words-view');
  const wBody = new El('tbody'); wView.appendChild(wBody);
  [['love', '12'], ['great', '8']].forEach(([w, c]) => {
    const tr = new El('tr');
    const td1 = new El('td'); td1.textContent = w; tr.appendChild(td1);
    const td2 = new El('td'); td2.textContent = c; tr.appendChild(td2);
    wBody.appendChild(tr);
  });
  wCard.appendChild(wView);
  const wGroup = new El('div');
  wGroup.setAttribute('class', 'ed-rows dp-group');
  wGroup.setAttribute('data-kind', 'words');
  const wInputs = [];
  [['love', '12'], ['great', '8']].forEach(([w, c]) => {
    const row = new El('div'); row.setAttribute('class', 'ed-row');
    row.appendChild(inputEl('words[word][]', w, 'in ed-label'));
    const val = inputEl('words[cnt][]', c, 'in ed-val'); row.appendChild(val);
    wGroup.appendChild(row); wInputs.push(val);
  });
  wCard.appendChild(wGroup);
  loadApp(f.doc);
  // (a) Views chart: typing a series value redraws the svg line.
  const vLine = f.svgViews.querySelector('.chart-line');
  const before = vLine.getAttribute('points');
  const sVal = f.sRows[0].querySelectorAll('input')[1];
  sVal.value = '100000';
  fireInput(sVal);
  const after = vLine.getAttribute('points');
  check('leftover4-js: typing a views value redraws the views chart',
    after !== null && after !== '' && after !== before,
    'points before=' + before + ' after=' + after);
  // (b) Retention chart: typing a pct redraws the pct curve.
  const rLine = f.svgRet.querySelector('.chart-line');
  const rBefore = rLine.getAttribute('points');
  const rPct = f.rRows[1].querySelectorAll('input')[1];
  rPct.value = '45';
  fireInput(rPct);
  const rAfter = rLine.getAttribute('points');
  check('leftover4-js: typing a retention pct redraws the retention curve',
    rAfter !== null && rAfter !== '' && rAfter !== rBefore,
    'points before=' + rBefore + ' after=' + rAfter);
  // (c) Traffic: typing a pct updates the view bar + label.
  const tVal = f.tRows[1].querySelectorAll('input')[1];
  tVal.value = '40';
  fireInput(tVal);
  check('leftover4-js: typing a traffic value updates the view bar',
    f.barRows[1].querySelector('.bar-fill').style.width === '40%' &&
    f.barRows[1].querySelector('b').textContent === '40.0%',
    'bar=' + f.barRows[1].querySelector('.bar-fill').style.width);
  // (d) Top words: typing a count updates the view table cell.
  wInputs[0].value = '99';
  fireInput(wInputs[0]);
  const wCell = wBody.querySelectorAll('tr')[0].querySelectorAll('td')[1].textContent;
  check('leftover4-js: typing a top-word count updates the view table',
    wCell === '99', 'cell=' + wCell);
  // (e) Total viewers: typing the total updates the big number.
  tvInput.value = '2500000';
  fireInput(tvInput);
  check('leftover4-js: typing total viewers updates the big number',
    big.textContent === '2.5M', 'big=' + big.textContent);
}
// (f) LEFTOVER 7: editor open must NOT recompute summaries — on a fresh
// load the summary inputs show the stored values, exactly as view mode
// does. (The retention rows would derive ~13.7% / 0:07 / 2% if
// recomputed, so any derive on open would show up here.)
{
  const f = buildEditor();
  loadApp(f.doc);
  check('leftover7-js: editor open leaves stored summaries untouched',
    f.avgW.value === '9%' && f.stopped.value === '0:01' && f.full.value === '1%' && f.liked.value === '0:00',
    'avg=' + f.avgW.value + ' stopped=' + f.stopped.value + ' full=' + f.full.value + ' liked=' + f.liked.value);
}

// ---- Test 8 (LEFTOVER 7): editor derivation matches the server exactly ----
// The server floors seconds (fmt_mmss) and accepts fractional times
// ("0:07.5"); the editor must do the same, or the summaries drift
// (0:06 vs 0:05, 0:27 vs 0:26) the moment a curve is touched.
{
  const f = buildEditor();
  loadApp(f.doc);
  // The fixture summaries are auto-filled placeholders (.ed-temp),
  // not typed values — so a curve edit may still derive them (this
  // test pins the derivation MATH: floor + fractional times). A typed
  // summary is protected instead; see Test 17.
  f.avgW.classList.add('ed-temp');
  f.stopped.classList.add('ed-temp');
  // (a) Fractional plain-seconds time: worst drop at t=5.7 floors to 0:05.
  const t1 = f.rRows[1].querySelectorAll('input')[0];
  t1.value = '5.7';
  fireInput(t1);
  check('leftover7-js: worst-drop time 5.7s formats as 0:05 (floor, not round)',
    f.stopped.value === '0:05', 'stopped=' + f.stopped.value);
  check('leftover7-js: avg watched derives from the same curve as the server',
    f.avgW.value === '12.3%', 'avg=' + f.avgW.value);
  // (b) Fractional M:SS time: "0:07.5" must parse (server accepts it),
  // not drop the row — the worst drop stays at 7.5s -> 0:07.
  t1.value = '0:07.5';
  fireInput(t1);
  check('leftover7-js: fractional time 0:07.5 parses and derives 0:07',
    f.stopped.value === '0:07', 'stopped=' + f.stopped.value);
  check('leftover7-js: avg watched includes the fractional-time row',
    f.avgW.value === '14.2%', 'avg=' + f.avgW.value);
}


// ---- Test 9 (LEFTOVER 5): deleting the last top-words row leaves zero rows ----
// No ghost row, no sixth click: the view shows "not ready yet", and
// the + button rebuilds a blank row from the group's data-names.
{
  const f = buildEditor();
  const wCard = new El('div'); wCard.setAttribute('class', 'bp-card'); f.form.appendChild(wCard);
  const wView = new El('table'); wView.setAttribute('class', 'bp-words-view');
  const wBody = new El('tbody'); wView.appendChild(wBody);
  [['love', '12'], ['great', '8']].forEach(([w, c]) => {
    const tr = new El('tr');
    const td1 = new El('td'); td1.textContent = w; tr.appendChild(td1);
    const td2 = new El('td'); td2.textContent = c; tr.appendChild(td2);
    wBody.appendChild(tr);
  });
  wCard.appendChild(wView);
  const wGroup = new El('div');
  wGroup.setAttribute('class', 'ed-rows dp-group');
  wGroup.setAttribute('data-kind', 'words');
  wGroup.setAttribute('data-names', 'words[word][],words[cnt][]');
  const delBtns = [];
  [['love', '12'], ['great', '8']].forEach(([w, c]) => {
    const row = new El('div'); row.setAttribute('class', 'ed-row');
    const del = new El('button'); del.setAttribute('class', 'ed-del'); row.appendChild(del); delBtns.push(del);
    row.appendChild(inputEl('words[word][]', w, 'in ed-label'));
    row.appendChild(inputEl('words[cnt][]', c, 'in ed-val'));
    wGroup.appendChild(row);
  });
  wCard.appendChild(wGroup);
  const addBtn = new El('button');
  addBtn.setAttribute('class', 'btn btn-addword dp-add');
  addBtn.setAttribute('data-table', 'words');
  wCard.appendChild(addBtn);
  loadApp(f.doc);
  const click = (el) => el.dispatchEvent(makeEvent('click', { target: el }));
  const edRows = () => wGroup.querySelectorAll('.ed-row');
  const viewRows = () => wBody.querySelectorAll('tr');
  click(delBtns[0]);
  check('leftover5-js: deleting one of two words rows removes it',
    edRows().length === 1 && viewRows().length === 1, 'ed=' + edRows().length + ' view=' + viewRows().length);
  click(delBtns[1]);
  check('leftover5-js: deleting the last words row leaves zero rows (no ghost)',
    edRows().length === 0 && viewRows().length === 0, 'ed=' + edRows().length + ' view=' + viewRows().length);
  const emptyP = wCard.querySelector('.bp-words-empty');
  check('leftover5-js: zero words rows shows the "not ready yet" state',
    emptyP !== null && emptyP.textContent.indexOf('not ready yet') !== -1,
    'empty=' + (emptyP ? emptyP.textContent : 'none'));
  click(addBtn);
  check('leftover5-js: + Add rebuilds one blank row after delete-all',
    edRows().length === 1 && edRows()[0].querySelectorAll('input').length === 2,
    'ed=' + edRows().length);
  const ins = edRows()[0].querySelectorAll('input');
  ins[0].value = 'amazing'; fireInput(ins[0]);
  ins[1].value = '5'; fireInput(ins[1]);
  check('leftover5-js: typing in the rebuilt row restores the view table',
    viewRows().length === 1 && viewRows()[0].querySelectorAll('td')[0].textContent === 'amazing'
    && viewRows()[0].querySelectorAll('td')[1].textContent === '5',
    'view=' + viewRows().length);
}

// ---- Test 10 (LEFTOVER 4): an empty chart section still previews ----
// A board whose series/retention start empty renders an empty chart
// frame in Editor Mode; typing the first points must draw the chart
// (line + axis labels) before Save — no Save-and-reload round trip.
{
  const doc = makeDocument();
  const editor = new El('div');
  editor.setAttribute('class', 'board-page editor-on');
  doc.body.appendChild(editor);
  const form = new El('form');
  form.setAttribute('id', 'editor-form');
  editor.appendChild(form);
  form.appendChild(inputEl('metrics[video_duration_s]', '47.97'));
  form.appendChild(inputEl('metrics[avg_watched_pct]', '9%'));
  form.appendChild(inputEl('metrics[most_stopped_at]', '0:01'));
  form.appendChild(inputEl('metrics[watched_full_pct]', '1%'));
  form.appendChild(inputEl('metrics[most_liked_at]', '0:00'));
  const touched = new El('input');
  touched.setAttribute('type', 'hidden'); touched.setAttribute('name', 'touched'); touched.setAttribute('id', 'editor-touched');
  form.appendChild(touched);
  const mkTable = (kind, n) => {
    const g = new El('table');
    g.setAttribute('class', 'tbl dp-table dp-group');
    g.setAttribute('data-kind', kind);
    const body = new El('tbody'); g.appendChild(body);
    const rows = [];
    for (let i = 0; i < n; i++) {
      const tr = new El('tr');
      tr.appendChild(inputEl(kind + '[a][]', ''));
      tr.appendChild(inputEl(kind + '[b][]', ''));
      body.appendChild(tr); rows.push(tr);
    }
    form.appendChild(g);
    return rows;
  };
  const mkFrame = (attrs) => {
    const svg = new El('svg');
    for (const [k, v] of Object.entries(attrs)) svg.setAttribute(k, v);
    svg.viewBox = { baseVal: { width: 640, height: 180 } };
    const line = new El('polyline'); line.setAttribute('class', 'chart-line'); svg.appendChild(line);
    const area = new El('polygon'); area.setAttribute('class', 'chart-area'); svg.appendChild(area);
    return { svg, line, area };
  };
  // Empty views frame: 3 gridlines + 5 blank axis texts + empty line/area.
  const v = mkFrame({ 'data-chart': 'views', 'data-trend': 'views' });
  for (let i = 0; i < 3; i++) { const ln = new El('line'); ln.setAttribute('class', 'chart-grid'); v.svg.appendChild(ln); }
  const vAxes = [];
  for (let i = 0; i < 5; i++) { const t = new El('text'); t.setAttribute('class', 'chart-axis'); t.textContent = ''; v.svg.appendChild(t); vAxes.push(t); }
  editor.appendChild(v.svg);
  const sRows = mkTable('series', 2);
  // Empty retention frame: line/area empty, duration known.
  const r = mkFrame({ 'data-chart': 'pct', 'data-curve': 'retention', 'data-duration': '47.97' });
  editor.appendChild(r.svg);
  const rRows = mkTable('retention', 2);
  loadApp(doc);
  // (a) Typing the first two views points draws the line + axis labels.
  const sIns0 = sRows[0].querySelectorAll('input');
  const sIns1 = sRows[1].querySelectorAll('input');
  sIns0[0].value = 'Aug 4'; fireInput(sIns0[0]);
  sIns0[1].value = '490000'; fireInput(sIns0[1]);
  sIns1[0].value = 'Aug 5'; fireInput(sIns1[0]);
  sIns1[1].value = '350000'; fireInput(sIns1[1]);
  check('leftover4-js: typing into an empty views chart draws the line',
    v.line.getAttribute('points') !== null && v.line.getAttribute('points') !== '',
    'points=' + v.line.getAttribute('points'));
  // Round 45: the views axis carries 1/7 headroom — data max 490,000
  // reads a 560,000 axis (560K / 373.3K / 186.7K), not 490K / 326.7K.
  check('leftover4-js: views axis labels follow the typed max',
    vAxes[0].textContent === '560K' && vAxes[1].textContent === '373.3K'
    && vAxes[3].textContent === 'Aug 4' && vAxes[4].textContent === 'Aug 5',
    'axes=' + vAxes.map(a => a.textContent).join('|'));
  // (b) Typing the first two retention points draws the curve.
  const rIns0 = rRows[0].querySelectorAll('input');
  const rIns1 = rRows[1].querySelectorAll('input');
  rIns0[0].value = '0'; fireInput(rIns0[0]);
  rIns0[1].value = '100'; fireInput(rIns0[1]);
  rIns1[0].value = '7'; fireInput(rIns1[0]);
  rIns1[1].value = '18'; fireInput(rIns1[1]);
  check('leftover4-js: typing into an empty retention chart draws the curve',
    r.line.getAttribute('points') !== null && r.line.getAttribute('points') !== '',
    'points=' + r.line.getAttribute('points'));
}

// ---- Test 11 (LEFTOVER 4): viewer types + gender donut preview from empty ----
// Sections that start empty have editor rows but no view elements;
// typing must BUILD the preview (segments / donut), not silently no-op.
{
  const doc = makeDocument();
  const editor = new El('div');
  editor.setAttribute('class', 'board-page editor-on');
  doc.body.appendChild(editor);
  const form = new El('form');
  form.setAttribute('id', 'editor-form');
  editor.appendChild(form);
  const touched = new El('input');
  touched.setAttribute('type', 'hidden'); touched.setAttribute('name', 'touched'); touched.setAttribute('id', 'editor-touched');
  form.appendChild(touched);
  const mkAud = (kind, labels) => {
    const card = new El('div'); card.setAttribute('class', 'bp-card'); form.appendChild(card);
    const g = new El('div');
    g.setAttribute('class', 'ed-rows dp-group');
    g.setAttribute('data-kind', kind);
    g.setAttribute('data-names', 'audience[' + kind + '][label][],audience[' + kind + '][pct][]');
    const vals = [];
    labels.forEach(l => {
      const row = new El('div'); row.setAttribute('class', 'ed-row');
      row.appendChild(inputEl('audience[' + kind + '][label][]', l, 'in ed-label'));
      const v = inputEl('audience[' + kind + '][pct][]', '', 'in ed-val'); row.appendChild(v);
      g.appendChild(row); vals.push(v);
    });
    card.appendChild(g);
    return { card, g, vals };
  };
  const vt = mkAud('viewer_type', ['New viewers', 'Returning viewers', 'Non-followers', 'Followers']);
  const gd = mkAud('gender', ['Male', 'Female', 'Other']);
  // Gender legend rows mirror the server markup (round 27): a
  // .bp-legend-left group (dot + .bp-legend-name) and a
  // .bp-legend-pct on the right; the Other one is a button.
  const mkLeg = (tag, cls) => {
    const row = new El(tag); row.setAttribute('class', cls);
    const left = new El('span'); left.setAttribute('class', 'bp-legend-left');
    const dot = new El('span'); dot.setAttribute('class', 'dot'); left.appendChild(dot);
    const name = new El('span'); name.setAttribute('class', 'bp-legend-name bp-legend-txt'); left.appendChild(name);
    row.appendChild(left);
    const pct = new El('span'); pct.setAttribute('class', 'bp-legend-pct bp-legend-txt'); row.appendChild(pct);
    return { row, name, pct };
  };
  const legM = mkLeg('div', 'bp-legend-row'); legM.name.textContent = 'Male'; gd.card.insertBefore(legM.row, gd.g);
  const legF = mkLeg('div', 'bp-legend-row'); legF.name.textContent = 'Female'; gd.card.insertBefore(legF.row, gd.g);
  const legO = mkLeg('button', 'bp-legend-btn'); legO.name.textContent = 'Other'; gd.card.insertBefore(legO.row, gd.g);
  loadApp(doc);
  // (a) Typing viewer-type pcts builds the two segments.
  vt.vals[0].value = '83'; fireInput(vt.vals[0]);
  vt.vals[1].value = '17'; fireInput(vt.vals[1]);
  const segs = vt.card.querySelectorAll('.bp-seg');
  check('leftover4-js: typing viewer types builds the segments',
    segs.length === 2, 'segs=' + segs.length);
  check('leftover4-js: segment bars mirror the typed split',
    segs[0].querySelector('.bp-seg-a').style.width === '83%'
    && segs[0].querySelector('.bp-seg-b').style.width === '17%',
    'a=' + segs[0].querySelector('.bp-seg-a').style.width);
  // Round 72: the white cut sits on the second segment wherever the
  // first segment ends (83/17 here) — and only when both segments
  // exist. Typing 100/0 for the second pair must NOT add the cut.
  check('r72-js: 83/17 bar carries the cut class on the second segment',
    segs[0].querySelector('.bp-seg-b').classList.contains('bp-seg-cut'),
    'cls=' + segs[0].querySelector('.bp-seg-b').className);
  vt.vals[2].value = '100'; fireInput(vt.vals[2]);
  vt.vals[3].value = '0'; fireInput(vt.vals[3]);
  const segs2 = vt.card.querySelectorAll('.bp-seg');
  check('r72-js: 100/0 bar has NO cut (first segment fills the whole bar)',
    segs2.length === 2 && !segs2[1].querySelector('.bp-seg-b').classList.contains('bp-seg-cut')
    && segs2[0].querySelector('.bp-seg-b').classList.contains('bp-seg-cut'),
    'cls1=' + segs2[1].querySelector('.bp-seg-b').className);
  // (b) Typing gender pcts builds the donut with correct segments.
  gd.vals[0].value = '37'; fireInput(gd.vals[0]);
  gd.vals[1].value = '61'; fireInput(gd.vals[1]);
  gd.vals[2].value = '2'; fireInput(gd.vals[2]);
  const donut = gd.card.querySelector('svg.donut');
  check('leftover4-js: typing gender pcts builds the donut',
    donut !== null && donut.querySelectorAll('circle').length === 3,
    'donut=' + (donut ? donut.querySelectorAll('circle').length : 'none'));
  const c0 = donut ? donut.querySelectorAll('circle')[0] : null;
  // Round 27: the dash pattern covers the FULL circle (2C = 389.6),
  // so 37% reads '72.1 317.5' — the old '72.1 122.7' (gap = C-len)
  // repeated the segment on the bottom half as ghost "feet".
  // Round 72: each segment is shortened by half the 1.2-unit gap at
  // each internal boundary, so 37% now reads '71.5 318.1' (end inset
  // only), 61% reads '117.6 271.9' (offset -72.7), and the 2% Other
  // keeps '3.3 386.3' (offset -191.5) — still visible.
  check('leftover4-js: donut first segment matches 37% of the half-circle',
    c0 !== null && c0.getAttribute('stroke-dasharray') === '71.5 318.1',
    'dash=' + (c0 ? c0.getAttribute('stroke-dasharray') : 'none'));
  const circles = donut ? donut.querySelectorAll('circle') : [];
  check('r72-js: donut separators — 61% and 2% segments shortened by the gap',
    circles.length === 3
    && circles[1].getAttribute('stroke-dasharray') === '117.6 271.9'
    && circles[1].getAttribute('stroke-dashoffset') === '-72.7'
    && circles[2].getAttribute('stroke-dasharray') === '3.3 386.3'
    && circles[2].getAttribute('stroke-dashoffset') === '-191.5',
    'dash1=' + (circles[1] ? circles[1].getAttribute('stroke-dasharray') : 'none'));
  // (c) The Other legend button (not a .bp-legend-row) updates too.
  check('leftover4-js: Other gender legend button mirrors its pct',
    legO.name.textContent === 'Other' && legO.pct.textContent === '2%',
    'other=' + legO.name.textContent + ' ' + legO.pct.textContent);
  check('leftover4-js: gender legend name + pct mirror separately (round 27 split)',
    legM.name.textContent === 'Male' && legM.pct.textContent === '37%',
    'male=' + legM.name.textContent + ' ' + legM.pct.textContent);
}

// ---- Test 12 (REMAINING 1): the review banner only claims a playable
// preview while the video actually loads. The live build's banner said
// "Playable video ready" over a black "Unable to play media" frame —
// the banner must downgrade to the honest note and the thumbnail still
// the moment the player errors.
// (a) While the video is still loading, the claim stands.
{
  const doc = makeDocument();
  const review = new El('div');
  review.setAttribute('id', 'fetch-review');
  const banner = new El('div');
  banner.setAttribute('id', 'fetch-banner');
  banner.setAttribute('class', 'flash ok');
  banner.textContent = 'Public video details imported. Playable video ready.';
  review.appendChild(banner);
  const video = new El('video');
  video.setAttribute('id', 'review-video');
  video.setAttribute('src', 'https://cdn.example.com/play.mp4');
  video.setAttribute('referrerpolicy', 'no-referrer');
  review.appendChild(video);
  const note = new El('p');
  note.setAttribute('id', 'review-video-note');
  note.textContent = 'Preview plays from the fetched link.';
  review.appendChild(note);
  const fb = new El('div');
  fb.setAttribute('id', 'review-video-fallback');
  fb.hidden = true;
  const fbImg = new El('img'); fbImg.setAttribute('src', 'https://cdn.example.com/c.jpg');
  fb.appendChild(fbImg);
  const fbNote = new El('p');
  fbNote.textContent = 'No playable preview was returned for this link.';
  fb.appendChild(fbNote);
  review.appendChild(fb);
  doc.body.appendChild(review);
  loadApp(doc);
  check('rem1-js: banner keeps the playable claim while the video loads',
    banner.textContent.indexOf('Playable video ready') !== -1 && fb.hidden === true,
    'banner=' + banner.textContent);
  // Round 15: the downgrade pauses the player too — a hidden video
  // must never keep playing audio behind the fallback still.
  video.play();
  check('r15-js: the review preview plays before the error (setup for the pause check)',
    video.paused === false, 'paused=' + video.paused);
  video.dispatchEvent(makeEvent('error', { target: video }));
  check('rem1-js: a video load error downgrades the banner + shows the thumbnail fallback',
    banner.textContent === 'Public video details imported.' && video.hidden === true
    && fb.hidden === false && note.hidden === true,
    'banner=' + banner.textContent + ' video.hidden=' + video.hidden + ' fb.hidden=' + fb.hidden);
  check('r15-js: the review downgrade pauses the hidden player (no audio behind the still)',
    video.paused === true && video.hidden === true && fb.hidden === false,
    'paused=' + video.paused + ' video.hidden=' + video.hidden);
}
// (b) A video that already errored before init shows the fallback at once.
{
  const doc = makeDocument();
  const review = new El('div');
  review.setAttribute('id', 'fetch-review');
  const banner = new El('div');
  banner.setAttribute('id', 'fetch-banner');
  banner.textContent = 'Public video details imported. Playable video ready.';
  review.appendChild(banner);
  const video = new El('video');
  video.setAttribute('id', 'review-video');
  video.error = { code: 4 };
  review.appendChild(video);
  const fb = new El('div');
  fb.setAttribute('id', 'review-video-fallback');
  fb.hidden = true;
  review.appendChild(fb);
  doc.body.appendChild(review);
  loadApp(doc);
  check('rem1-js: a video already errored at init shows the fallback immediately',
    banner.textContent === 'Public video details imported.' && video.hidden === true && fb.hidden === false,
    'banner=' + banner.textContent);
}

// ---- Test 13 (REMAINING 5): the first click on a Likes point's delete
// button deletes the row. Live bug: mousedown on the button blurred the
// time input first, the blur-sort re-appended the rows, and the click
// landed where the button used to be — so the first delete missed.
{
  const f = buildEditor2();
  const delBtns = [];
  f.likes.rows.forEach((tr) => {
    const td = new El('td');
    const del = new El('button');
    del.setAttribute('class', 'btn btn-danger btn-sm dp-del');
    del.setAttribute('type', 'button');
    td.appendChild(del); tr.appendChild(td); delBtns.push(del);
  });
  loadApp(f.doc);
  const domTimes = () => f.likes.g.querySelector('tbody').querySelectorAll('tr')
    .map((tr) => tr.querySelectorAll('input')[0].value);
  // Scramble the times so a sort would visibly move the rows.
  f.likes.rows[0].querySelectorAll('input')[0].value = '40';
  f.likes.rows[1].querySelectorAll('input')[0].value = '0';
  // A real pointer mouses down on the delete button first (blurring
  // the time input), then the click lands. The sort must NOT run under
  // the pointer.
  delBtns[1].dispatchEvent(makeEvent('mousedown', { target: delBtns[1] }));
  f.likes.rows[1].querySelectorAll('input')[0].dispatchEvent(
    makeEvent('focusout', { target: f.likes.rows[1].querySelectorAll('input')[0], relatedTarget: delBtns[1] }));
  check('rem5-js: blurring into a delete button does not re-sort the rows',
    domTimes().join(',') === '40,0', 'times=' + domTimes().join(','));
  delBtns[1].dispatchEvent(makeEvent('click', { target: delBtns[1] }));
  const remaining = f.likes.g.querySelectorAll('tr');
  check('rem5-js: the first click on a Likes delete button deletes the row',
    remaining.length === 1 && remaining[0].querySelectorAll('input')[0].value === '40',
    'rows=' + remaining.length);
}

// ---- Test 14 (REMAINING 5): a time edit must move the row, never
// duplicate it — and after the sort the chart dots must point at the
// rows they now sit on. Live bug: typing 48 into a Likes point left
// the old row in place while the 48 point appeared as an extra row,
// and the dots kept their pre-sort indexes, so the next drag /
// double-tap edited the wrong row. Round 9: the sort lands on COMMIT
// (blur / change / Enter), never on the keystroke — DOM order is typed
// order while typing, sorted order after the blur.
function buildLikesEditor() {
  const doc = makeDocument();
  const editor = new El('div');
  editor.setAttribute('class', 'board-page editor-on');
  doc.body.appendChild(editor);
  const form = new El('form');
  form.setAttribute('id', 'editor-form');
  editor.appendChild(form);
  const touched = new El('input');
  touched.setAttribute('type', 'hidden'); touched.setAttribute('name', 'touched'); touched.setAttribute('id', 'editor-touched');
  form.appendChild(touched);
  form.appendChild(inputEl('metrics[video_duration_s]', '47.97'));
  form.appendChild(inputEl('metrics[most_liked_at]', '0:00'));
  const g = new El('table');
  g.setAttribute('class', 'tbl dp-table dp-group');
  g.setAttribute('data-kind', 'likes_series');
  g.setAttribute('data-names', 'likes_series[t][],likes_series[pct][]');
  const body = new El('tbody'); g.appendChild(body);
  const rows = [];
  [['0', '20'], ['6.8', '40'], ['13.7', '60'], ['20.5', '80'], ['27.4', '100'], ['34.2', '80'], ['41.1', '40'], ['47.9', '0']].forEach(([a, b]) => {
    const tr = new El('tr');
    tr.appendChild(inputEl('likes_series[t][]', a));
    tr.appendChild(inputEl('likes_series[pct][]', b));
    const td = new El('td');
    const del = new El('button');
    del.setAttribute('class', 'btn-icon dp-del'); del.setAttribute('type', 'button');
    td.appendChild(del); tr.appendChild(td);
    body.appendChild(tr); rows.push(tr);
  });
  form.appendChild(g);
  const svg = new El('svg');
  svg.setAttribute('data-chart', 'pct');
  svg.setAttribute('data-curve', 'likes');
  svg.setAttribute('data-duration', '47.97');
  svg.viewBox = { baseVal: { width: 640, height: 200 } };
  const line = new El('polyline'); line.setAttribute('class', 'chart-line'); svg.appendChild(line);
  const area = new El('polygon'); area.setAttribute('class', 'chart-area'); svg.appendChild(area);
  editor.appendChild(svg);
  return { doc, editor, form, g, body, rows, svg };
}
{
  const f = buildLikesEditor();
  loadApp(f.doc);
  const domTimes = () => f.body.querySelectorAll('tr').map((tr) => tr.querySelectorAll('input')[0].value);
  const domPcts = () => f.body.querySelectorAll('tr').map((tr) => tr.querySelectorAll('input')[1].value);
  const dotTimes = () => f.svg.querySelectorAll('circle.chart-point-drag').map((c) => c.getAttribute('data-t'));
  // Force the first redraw so the dots exist (input on row 0, unchanged value).
  const t0 = f.rows[0].querySelectorAll('input')[0];
  fireInput(t0);
  check('rem5-js: dots match the table before any edit',
    dotTimes().join(',') === domTimes().join(','), 'dots=' + dotTimes().join(',') + ' rows=' + domTimes().join(','));
  // Type "48" into the fifth point's time, one keystroke at a time.
  // Round 9: NO sort while typing — the row stays 5th and the value
  // lands whole ("48", not "4"). Round 8 sorted live on the keystroke
  // and the live re-test proved it eats the next keystroke in a real
  // browser; the stub never saw it because it sets .value directly.
  // The invariant that matters is unchanged: the dot addresses the
  // row it sits on, so the next drag / double-tap edits the RIGHT row
  // (a dot stamped with the wrong index was the old live bug: the old
  // row stayed and a "new" point appeared).
  const t4 = f.rows[4].querySelectorAll('input')[0];
  t4.value = '4'; fireInput(t4);
  check('rem5-js: first keystroke lands, row does not move mid-typing',
    t4.value === '4' && domTimes().join(',') === '0,6.8,13.7,20.5,4,34.2,41.1,47.9',
    'value=' + t4.value + ' times=' + domTimes().join(','));
  t4.value = '48'; fireInput(t4);
  check('rem5-js: typing a Likes time never duplicates a row',
    f.body.querySelectorAll('tr').length === 8, 'rows=' + f.body.querySelectorAll('tr').length);
  check('rem5-js: the edited row keeps its own pct while typing',
    domPcts().join(',') === '20,40,60,80,100,80,40,0', 'pcts=' + domPcts().join(','));
  check('rem5-js: no mid-typing sort — the 48s row stays 5th until commit',
    domTimes().join(',') === '0,6.8,13.7,20.5,48,34.2,41.1,47.9', 'times=' + domTimes().join(','));
  // Commit with a blur: the row moves last and the dots re-stamp to
  // the new DOM order — the 48s dot must carry data-i=7, its DOM row.
  t4.dispatchEvent(makeEvent('focusout', { target: t4 }));
  check('rem5-js: blur sorts the table (48 last)',
    domTimes().join(',') === '0,6.8,13.7,20.5,34.2,41.1,47.9,48', 'times=' + domTimes().join(','));
  const dot48 = f.svg.querySelectorAll('circle.chart-point-drag').find((c) => c.getAttribute('data-t') === '48');
  check('rem5-js: after the blur sort the 48s dot points at its DOM row (data-i=7)',
    dot48 && dot48.getAttribute('data-i') === '7',
    'dot48 data-i=' + (dot48 ? dot48.getAttribute('data-i') : 'missing'));
  // Double-tapping that dot must delete the 48s row — not the row
  // that happens to sit at the sorted index (47.9s).
  dot48.dispatchEvent(makeEvent('dblclick', { target: dot48 }));
  check('rem5-js: double-tap on the 48s dot deletes the 48s row, not another row',
    f.body.querySelectorAll('tr').length === 7 && domTimes().join(',') === '0,6.8,13.7,20.5,34.2,41.1,47.9',
    'times=' + domTimes().join(','));
}
{
  // Blur-sort — the row is still in typed order while typing; the
  // blur is what moves it to its sorted place, no copy is left behind,
  // and the dots still line up with the rows afterwards.
  const f = buildLikesEditor();
  loadApp(f.doc);
  const domTimes = () => f.body.querySelectorAll('tr').map((tr) => tr.querySelectorAll('input')[0].value);
  const dotTimes = () => f.svg.querySelectorAll('circle.chart-point-drag').map((c) => c.getAttribute('data-t'));
  const t4 = f.rows[4].querySelectorAll('input')[0];
  t4.value = '48'; fireInput(t4);
  t4.dispatchEvent(makeEvent('focusout', { target: t4 }));
  check('rem5-js: blur-sort moves the edited row to the end (no duplicate)',
    f.body.querySelectorAll('tr').length === 8 && domTimes().join(',') === '0,6.8,13.7,20.5,34.2,41.1,47.9,48',
    'rows=' + f.body.querySelectorAll('tr').length + ' times=' + domTimes().join(','));
  check('rem5-js: after the blur-sort the dots point at the rows they sit on',
    dotTimes().join(',') === domTimes().join(','), 'dots=' + dotTimes().join(',') + ' rows=' + domTimes().join(','));
}

// ---- Zero-bug loop round 3: REMAINING 5 — a Likes row must re-sort
// IMMEDIATELY, not on the next batch of edits. The blur-sort already
// works (Test 14); the gap is the other two paths that change a time:
// double-tap-to-add appends the new point last and never sorts it,
// and a programmatic/automation edit that fires 'change' without a
// focusout never sorts at all.
{
  const f = buildLikesEditor();
  // The real editor has a "+ Add point" button for the likes table;
  // the double-tap handler clicks it to append the new row.
  const addBtn = new El('button');
  addBtn.setAttribute('class', 'btn btn-ghost btn-sm dp-add');
  addBtn.setAttribute('data-table', 'likes_series');
  addBtn.setAttribute('type', 'button');
  f.editor.appendChild(addBtn);
  loadApp(f.doc);
  const domTimes = () => f.body.querySelectorAll('tr').map((tr) => tr.querySelectorAll('input')[0].value);
  // Double-tap the curve at t≈10 (between the 6.8s and 13.7s points):
  // x = 10 + (10/47.97)*552 ≈ 125 (Round 50: the curve's plot width
  // is 552, not 620 — the right margin for the label column), y for
  // 50% = 170-72 = 98.
  f.svg.dispatchEvent(makeEvent('dblclick', { target: f.svg, clientX: 125, clientY: 98 }));
  check('r3-5-js: double-tap-add sorts the new point into place at once',
    f.body.querySelectorAll('tr').length === 9 && domTimes().join(',') === '0,6.8,10,13.7,20.5,27.4,34.2,41.1,47.9',
    'rows=' + f.body.querySelectorAll('tr').length + ' times=' + domTimes().join(','));
}
{
  // A time edit that fires 'change' (automation / paste path) without
  // a focusout must still move the row at once, no duplicate.
  const f = buildLikesEditor();
  loadApp(f.doc);
  const domTimes = () => f.body.querySelectorAll('tr').map((tr) => tr.querySelectorAll('input')[0].value);
  const t4 = f.rows[4].querySelectorAll('input')[0];
  t4.value = '48'; fireInput(t4);
  t4.dispatchEvent(makeEvent('change', { target: t4 }));
  check('r3-5-js: change-event sorts the edited row immediately (no duplicate)',
    f.body.querySelectorAll('tr').length === 8 && domTimes().join(',') === '0,6.8,13.7,20.5,34.2,41.1,47.9,48',
    'rows=' + f.body.querySelectorAll('tr').length + ' times=' + domTimes().join(','));
}

// ---- Zero-bug loop round 3: REMAINING 6 — most-liked-at is directly
// typeable and a typed value wins over the curve derivation; without a
// typed value the curve still derives it live.
{
  const f = buildLikesEditor();
  loadApp(f.doc);
  const liked = f.form.querySelector('[name="metrics[most_liked_at]"]');
  // Type the summary first, then reshape the curve: the typed value
  // must survive the redraw.
  liked.value = '0:10'; fireInput(liked);
  const p1 = f.rows[1].querySelectorAll('input')[1];
  p1.value = '100'; fireInput(p1);
  check('r3-6-js: typed most-liked-at survives a curve edit',
    liked.value === '0:10', 'most_liked_at=' + liked.value);
}
{
  const f = buildLikesEditor();
  loadApp(f.doc);
  const liked = f.form.querySelector('[name="metrics[most_liked_at]"]');
  // No typing: the '0:00' here is the auto-filled placeholder
  // (.ed-temp), so reshaping the curve so the peak moves to 6.8s
  // must derive the summary live (peak 100 at 6.8s → "0:06", floored).
  // A typed value is protected instead; see Test 17.
  liked.classList.add('ed-temp');
  const p1 = f.rows[1].querySelectorAll('input')[1];
  p1.value = '100'; fireInput(p1);
  check('r3-6-js: untouched most-liked-at still derives from the curve peak',
    liked.value === '0:06', 'most_liked_at=' + liked.value);
}

// ---- Zero-bug loop round 3: REMAINING 2 — typing a percentage must
// never touch a label input. The server round-trip is proven correct;
// this pins the browser layer: type every gender pct, the labels and
// the legend must stay Male/Female/Other.
{
  const doc = makeDocument();
  const editor = new El('div');
  editor.setAttribute('class', 'board-page editor-on');
  doc.body.appendChild(editor);
  const form = new El('form');
  form.setAttribute('id', 'editor-form');
  editor.appendChild(form);
  const touched = new El('input');
  touched.setAttribute('type', 'hidden'); touched.setAttribute('name', 'touched'); touched.setAttribute('id', 'editor-touched');
  form.appendChild(touched);
  const card = new El('div');
  card.setAttribute('class', 'bp-card');
  form.appendChild(card);
  const legendRows = [];
  [['Male', '50'], ['Female', '48'], ['Other', '2']].forEach(([lab, pct]) => {
    const row = new El('div');
    row.setAttribute('class', 'bp-legend-row');
    const dot = new El('span'); dot.setAttribute('class', 'dot');
    const txt = new El('span'); txt.setAttribute('class', 'bp-legend-txt'); txt.textContent = lab + ' ' + pct + '%';
    row.appendChild(dot); row.appendChild(txt);
    card.appendChild(row); legendRows.push(row);
  });
  const g = new El('div');
  g.setAttribute('class', 'ed-rows dp-group');
  g.setAttribute('data-kind', 'gender');
  g.setAttribute('data-names', 'audience[gender][label][],audience[gender][pct][]');
  card.appendChild(g);
  const labelIns = [], pctIns = [];
  [['Male', '50'], ['Female', '48'], ['Other', '2']].forEach(([lab, pct]) => {
    const row = new El('div');
    row.setAttribute('class', 'ed-row');
    const li = inputEl('audience[gender][label][]', lab, 'in ed-label');
    const pi = inputEl('audience[gender][pct][]', pct, 'in ed-val');
    const bar = new El('div'); bar.setAttribute('class', 'ed-bar');
    const fill = new El('div'); fill.setAttribute('class', 'ed-bar-fill'); bar.appendChild(fill);
    row.appendChild(li); row.appendChild(pi); row.appendChild(bar);
    g.appendChild(row); labelIns.push(li); pctIns.push(pi);
  });
  const addBtn = new El('button');
  addBtn.setAttribute('class', 'btn btn-addrow dp-add');
  addBtn.setAttribute('data-table', 'gender');
  g.appendChild(addBtn);
  loadApp(doc);
  // Type the live-test values into the pct inputs only.
  pctIns[0].value = '37'; fireInput(pctIns[0]);
  pctIns[1].value = '61'; fireInput(pctIns[1]);
  pctIns[2].value = '2'; fireInput(pctIns[2]);
  check('r3-2-js: typing gender percentages never changes a label input',
    labelIns.map((i) => i.value).join(',') === 'Male,Female,Other',
    'labels=' + labelIns.map((i) => i.value).join(','));
  check('r3-2-js: typing gender percentages mirrors the pcts into the legend, labels intact',
    legendRows.map((r) => r.querySelector('.bp-legend-txt').textContent).join(',') === 'Male 37%,Female 61%,Other 2%',
    'legend=' + legendRows.map((r) => r.querySelector('.bp-legend-txt').textContent).join(','));
}

// ---- Zero-bug loop round 4: REMAINING 2 — a delete-click after a time
// edit must leave the table sorted AT ONCE. Live bug: typing 48 into a
// Likes point's time, then deleting another row, left the 48 row 5th
// (0, 6.8, 13.7, 20.5, 48, 34.2, 41.1) until a further edit. The
// focusout sort is skipped by design when the blur lands on a row
// button (so the button does not move under the pointer) — but nothing
// re-sorted after the delete landed. Round 8: the input handler now
// sorts the row on the keystroke, so the table is already sorted
// before the delete — the blur-skip guard still matters for
// programmatic edits that never fire 'input', and the delete-click
// re-sort still runs.
{
  const f = buildLikesEditor();
  loadApp(f.doc);
  const domTimes = () => f.body.querySelectorAll('tr').map((tr) => tr.querySelectorAll('input')[0].value);
  const delBtns = f.body.querySelectorAll('.dp-del');
  // Type 48 into the 5th point's time (was 27.4). Round 9: the row
  // does NOT sort while typing — it stays 5th until the edit is
  // committed. The blur-skip guard still matters for programmatic
  // edits that never fire 'input', and the delete-click re-sort
  // still runs.
  const t4 = f.rows[4].querySelectorAll('input')[0];
  t4.value = '4'; fireInput(t4);
  t4.value = '48'; fireInput(t4);
  check('r4-2-js: typing 48 leaves the value whole and the row unmoved',
    t4.value === '48' && domTimes().join(',') === '0,6.8,13.7,20.5,48,34.2,41.1,47.9',
    'value=' + t4.value + ' times=' + domTimes().join(','));
  // Blur INTO the 47.9s row's delete button (delBtns[7] — the rows
  // never moved, so it is still the 47.9s button), then the click
  // lands and deletes the 47.9s point. Nothing must move between
  // mousedown and click.
  delBtns[7].dispatchEvent(makeEvent('mousedown', { target: delBtns[7] }));
  t4.dispatchEvent(makeEvent('focusout', { target: t4, relatedTarget: delBtns[7] }));
  check('r4-2-js: blurring into a delete button still skips the sort (button must not move)',
    domTimes().join(',') === '0,6.8,13.7,20.5,48,34.2,41.1,47.9',
    'times=' + domTimes().join(','));
  delBtns[7].dispatchEvent(makeEvent('click', { target: delBtns[7] }));
  check('r4-2-js: after the delete-click lands the table is sorted at once (48 last, no duplicate)',
    f.body.querySelectorAll('tr').length === 7 && domTimes().join(',') === '0,6.8,13.7,20.5,34.2,41.1,48',
    'rows=' + f.body.querySelectorAll('tr').length + ' times=' + domTimes().join(','));
}

// ---- Zero-bug loop round 4: REMAINING 1 — the in-editor preview
// builders join labels and values with a real space text node (the
// server markup does the same), and each viewer-type segment carries a
// visually-hidden label/value pairing ("New viewers 83%").
{
  const doc = makeDocument();
  const editor = new El('div');
  editor.setAttribute('class', 'board-page editor-on');
  doc.body.appendChild(editor);
  const form = new El('form');
  form.setAttribute('id', 'editor-form');
  editor.appendChild(form);
  const touched = new El('input');
  touched.setAttribute('type', 'hidden'); touched.setAttribute('name', 'touched'); touched.setAttribute('id', 'editor-touched');
  form.appendChild(touched);
  const mkAud = (kind, labels, pcts) => {
    const card = new El('div'); card.setAttribute('class', 'bp-card'); form.appendChild(card);
    const g = new El('div');
    g.setAttribute('class', 'ed-rows dp-group');
    g.setAttribute('data-kind', kind);
    g.setAttribute('data-names', 'audience[' + kind + '][label][],audience[' + kind + '][pct][]');
    const vals = [];
    labels.forEach((l, i) => {
      const row = new El('div'); row.setAttribute('class', 'ed-row');
      row.appendChild(inputEl('audience[' + kind + '][label][]', l, 'in ed-label'));
      const v = inputEl('audience[' + kind + '][pct][]', pcts[i], 'in ed-val'); row.appendChild(v);
      const bar = new El('div'); bar.setAttribute('class', 'ed-bar');
      const fill = new El('div'); fill.setAttribute('class', 'ed-bar-fill'); bar.appendChild(fill);
      row.appendChild(bar);
      g.appendChild(row); vals.push(v);
    });
    card.appendChild(g);
    return { card, g, vals };
  };
  const tr = mkAud('traffic', ['Search', 'For You'], ['95.2', '4.4']);
  const vt = mkAud('viewer_type', ['New viewers', 'Returning viewers', 'Non-followers', 'Followers'], ['83', '17', '100', '0']);
  const lc = mkAud('location', ['Egypt', 'United States'], ['8.6', '5.8']);
  loadApp(doc);
  // Typing rebuilds the previews from the editor rows.
  tr.vals[0].value = '95.2'; fireInput(tr.vals[0]);
  vt.vals[0].value = '83'; fireInput(vt.vals[0]);
  vt.vals[2].value = '100'; fireInput(vt.vals[2]);
  lc.vals[0].value = '8.6'; fireInput(lc.vals[0]);
  const hasSpaceNode = (el) => el && el.children.some((c) => c.tagName === '#TEXT' && c.textContent === ' ');
  const kids = (el) => el ? el.children.map((c) => c.tagName + ':' + c.textContent).join('|') : 'none';
  check('r4-1-js: traffic bar preview joins label and value with a space text node',
    hasSpaceNode(tr.card.querySelector('.bar-head')), 'children=' + kids(tr.card.querySelector('.bar-head')));
  check('r4-1-js: viewer-type segment head joins the two pcts with a space text node',
    hasSpaceNode(vt.card.querySelector('.bp-seg-head')), 'children=' + kids(vt.card.querySelector('.bp-seg-head')));
  check('r4-1-js: viewer-type segment labels join with a space text node',
    hasSpaceNode(vt.card.querySelector('.bp-seg-labels')), 'children=' + kids(vt.card.querySelector('.bp-seg-labels')));
  const sr = vt.card.querySelector('.bp-seg .sr-only');
  check('r4-1-js: viewer-type segment pairs each label with its value for text extraction',
    sr !== null && sr.textContent === 'New viewers 83%, Returning viewers 17%',
    'sr=' + (sr ? sr.textContent : 'none'));
  check('r4-1-js: location preview joins label and value with a space text node',
    hasSpaceNode(lc.card.querySelector('.bp-loc-head')), 'children=' + kids(lc.card.querySelector('.bp-loc-head')));
}

// ---- Zero-bug loop round 4: REMAINING 3 — typing a zero into an
// audience percentage keeps "0" / "0.0" in the input through blur and
// the viewer-type auto-complement (no empty box). The server round-trip
// is pinned by the PHP suite; this pins the browser layer, mimicking
// the live edit: Following 3 -> 0.0, + Add row Sound -> 0.0,
// Non-followers -> 100 (complement sets Followers to 0), Followers -> 0.
{
  const doc = makeDocument();
  const editor = new El('div');
  editor.setAttribute('class', 'board-page editor-on');
  doc.body.appendChild(editor);
  const form = new El('form');
  form.setAttribute('id', 'editor-form');
  editor.appendChild(form);
  const touched = new El('input');
  touched.setAttribute('type', 'hidden'); touched.setAttribute('name', 'touched'); touched.setAttribute('id', 'editor-touched');
  form.appendChild(touched);
  const mkAud = (kind, labels, pcts) => {
    const card = new El('div'); card.setAttribute('class', 'bp-card'); form.appendChild(card);
    const g = new El('div');
    g.setAttribute('class', 'ed-rows dp-group');
    g.setAttribute('data-kind', kind);
    g.setAttribute('data-names', 'audience[' + kind + '][label][],audience[' + kind + '][pct][]');
    const vals = [], labs = [];
    labels.forEach((l, i) => {
      const row = new El('div'); row.setAttribute('class', 'ed-row');
      const del = new El('button'); del.setAttribute('class', 'ed-del'); del.setAttribute('type', 'button'); row.appendChild(del);
      const li = inputEl('audience[' + kind + '][label][]', l, 'in ed-label'); row.appendChild(li); labs.push(li);
      const v = inputEl('audience[' + kind + '][pct][]', pcts[i], 'in ed-val'); row.appendChild(v); vals.push(v);
      const bar = new El('div'); bar.setAttribute('class', 'ed-bar');
      const fill = new El('div'); fill.setAttribute('class', 'ed-bar-fill'); bar.appendChild(fill);
      row.appendChild(bar);
      g.appendChild(row);
    });
    const addBtn = new El('button');
    addBtn.setAttribute('class', 'btn btn-addrow dp-add');
    addBtn.setAttribute('data-table', kind);
    addBtn.setAttribute('type', 'button');
    g.appendChild(addBtn);
    card.appendChild(g);
    return { card, g, vals, labs, addBtn };
  };
  const tr = mkAud('traffic', ['For You', 'Search', 'Personal profile', 'Following'], ['4.4', '95.2', '0.1', '3']);
  const vt = mkAud('viewer_type', ['New viewers', 'Returning viewers', 'Non-followers', 'Followers'], ['83', '17', '90', '10']);
  loadApp(doc);
  const typeInto = (el, text) => { el.value = ''; for (const ch of text) { el.value += ch; fireInput(el); } };
  typeInto(tr.vals[3], '0.0');
  // + Add row for Sound, then type its label + 0.0.
  tr.addBtn.click();
  const trRows = tr.g.querySelectorAll('.ed-row');
  const soundRow = trRows[trRows.length - 1];
  typeInto(soundRow.querySelectorAll('input')[0], 'Sound');
  typeInto(soundRow.querySelectorAll('input')[1], '0.0');
  // Viewer types: 100 into Non-followers (auto-complement sets
  // Followers to 0), then 0 into Followers.
  typeInto(vt.vals[2], '100');
  typeInto(vt.vals[3], '0');
  // Blur everything, as a real edit does.
  [...tr.vals, soundRow.querySelectorAll('input')[1], ...vt.vals].forEach((v) => v.dispatchEvent(makeEvent('focusout', { target: v })));
  const pcts = () => tr.g.querySelectorAll('.ed-row').map((r) => r.querySelectorAll('input')[1].value);
  const vtPcts = () => vt.g.querySelectorAll('.ed-row').map((r) => r.querySelectorAll('input')[1].value);
  // Round 19: the blur re-sorts Traffic biggest-first (95.2 moves to
  // the top) — the values themselves are unchanged, no box is empty.
  check('r4-3-js: typing 0.0 into traffic pcts keeps 0.0 in the inputs (no empty box)',
    pcts().join(',') === '95.2,4.4,0.1,0.0,0.0', 'traffic pcts=' + pcts().join(','));
  check('r4-3-js: viewer-type auto-complement + typing 0 keeps Followers at 0',
    vtPcts().join(',') === '83,17,100,0', 'viewer-type pcts=' + vtPcts().join(','));
}

// ---- REMAINING 2: a duration-only change must not move a stored summary ----
// Fail-first repro of the live bug: a fetched 47s video whose stored
// placeholder avg is 8.7% (the area of its starter retention curve /
// 47). Correcting the duration to the real 47.97s must leave the avg
// at 8.7% — the curve did not change, only the divisor did. Before
// the fix the duration handler re-derived the summary live (8.5%)
// and Save stored the recomputed value as if the user had typed it.
{
  const f = buildEditor();
  // Replace the fixture retention rows with the 47s starter curve.
  const rBody = f.rRows[0].parentNode;
  f.rRows.forEach((tr) => tr.remove());
  const phRows = [];
  [['0', '100'], ['5.9', '15.5'], ['11.8', '3.2'], ['17.6', '0.5'], ['23.5', '0.1'],
   ['29.4', '0'], ['35.3', '0'], ['41.1', '0'], ['47', '0']].forEach(([t, p]) => {
    const tr = new El('tr');
    tr.appendChild(inputEl('retention[t][]', t));
    tr.appendChild(inputEl('retention[pct][]', p));
    rBody.appendChild(tr); phRows.push(tr);
  });
  f.dur.value = '47';
  f.avgW.value = '8.7%';
  // The 8.7% is the stored PLACEHOLDER avg (see the test comment
  // above), so a curve edit may still re-derive it — a typed summary
  // is protected instead; see Test 17.
  f.avgW.classList.add('ed-temp');
  f.stopped.value = '0:01';
  f.full.value = '0%';
  f.svgRet.setAttribute('data-duration', '47');
  loadApp(f.doc);
  // Correct the duration to the real 47.97s, the way the live tester did.
  f.dur.value = '47.97';
  fireInput(f.dur);
  check('remaining2-js: duration-only change leaves stored avg watched at 8.7%',
    f.avgW.value === '8.7%', 'avg=' + f.avgW.value);
  check('remaining2-js: duration change still rescales the chart to 47.97s',
    f.svgRet.dataset.duration === '47.97' || f.svgRet.getAttribute('data-duration') === '47.97',
    'data-duration=' + f.svgRet.getAttribute('data-duration'));
  // A real curve edit still re-derives (the gate is on curve change).
  const pct2 = phRows[1].querySelectorAll('input')[1];
  pct2.value = '50';
  fireInput(pct2);
  check('remaining2-js: a curve edit still re-derives the summary',
    f.avgW.value !== '8.7%', 'avg=' + f.avgW.value);
}

// ---- Zero-bug loop round 9: a typed curve time must sort ONLY when
// the edit is COMMITTED (blur / change / Enter) — never on the
// keystroke. Round 8 sorted on every 'input' event and the live
// re-test proved it eats the next keystroke in a real browser:
// typing "48" left "4", typing "11" left "1" (a Playwright fill never
// sees it, which is why the round-8 harness checks passed). Fail-first:
// typing must leave the value whole and the row unmoved; a blur or an
// Enter then moves it to its sorted place at once.
{
  const f = buildLikesEditor();
  loadApp(f.doc);
  const domTimes = () => f.body.querySelectorAll('tr').map((tr) => tr.querySelectorAll('input')[0].value);
  // Type "48" into the fifth point's time, one keystroke at a time,
  // with NO blur and NO change event — the value must land whole and
  // the row must NOT move yet.
  const t4 = f.rows[4].querySelectorAll('input')[0];
  t4.value = '4'; fireInput(t4);
  check('r9-js: first keystroke lands, row does not move mid-typing',
    t4.value === '4' && domTimes().join(',') === '0,6.8,13.7,20.5,4,34.2,41.1,47.9',
    'value=' + t4.value + ' times=' + domTimes().join(','));
  t4.value = '48'; fireInput(t4);
  check('r9-js: typing "48" key-by-key lands exactly, no duplicate row',
    t4.value === '48' && f.body.querySelectorAll('tr').length === 8,
    'value=' + t4.value + ' rows=' + f.body.querySelectorAll('tr').length);
  check('r9-js: no mid-typing sort — the 48s row stays 5th until commit',
    domTimes().join(',') === '0,6.8,13.7,20.5,48,34.2,41.1,47.9',
    'times=' + domTimes().join(','));
  // Commit with a blur: the row moves to the end at once, and the
  // dots re-stamp to the new DOM order (data-i is the DOM row index).
  t4.dispatchEvent(makeEvent('focusout', { target: t4 }));
  check('r9-js: blur sorts the table at once (48 last, no duplicate)',
    f.body.querySelectorAll('tr').length === 8 && domTimes().join(',') === '0,6.8,13.7,20.5,34.2,41.1,47.9,48',
    'rows=' + f.body.querySelectorAll('tr').length + ' times=' + domTimes().join(','));
  const dot48 = f.svg.querySelectorAll('circle.chart-point-drag').find((c) => c.getAttribute('data-t') === '48');
  check('r9-js: after the blur sort the 48s dot points at its new DOM row (data-i=7)',
    dot48 && dot48.getAttribute('data-i') === '7',
    'dot48 data-i=' + (dot48 ? dot48.getAttribute('data-i') : 'missing'));
  dot48.dispatchEvent(makeEvent('dblclick', { target: dot48 }));
  check('r9-js: double-tap on the 48s dot after the blur sort deletes the 48s row',
    f.body.querySelectorAll('tr').length === 7 && domTimes().join(',') === '0,6.8,13.7,20.5,34.2,41.1,47.9',
    'times=' + domTimes().join(','));
  // Enter commits too: type 48 into the 5th row (now 34.2s) and press
  // Enter — the row must sort at once, before any implicit submit.
  const t4b = f.body.querySelectorAll('tr')[4].querySelectorAll('input')[0];
  t4b.value = '4'; fireInput(t4b);
  t4b.value = '48'; fireInput(t4b);
  check('r9-js: Enter path — still unmoved while typing',
    domTimes().join(',') === '0,6.8,13.7,20.5,48,41.1,47.9',
    'times=' + domTimes().join(','));
  t4b.dispatchEvent(makeEvent('keydown', { target: t4b, key: 'Enter' }));
  check('r9-js: Enter sorts the table at once (48 last)',
    domTimes().join(',') === '0,6.8,13.7,20.5,41.1,47.9,48',
    'times=' + domTimes().join(','));
}
{
  // Same for Retention: typing leaves the value whole and the row
  // unmoved; a blur sorts it into place.
  const f = buildEditor();
  loadApp(f.doc);
  const domTimes = () => f.rRows[0].parentNode.querySelectorAll('tr').map((tr) => tr.querySelectorAll('input')[0].value);
  const times = f.rRows.map((tr) => tr.querySelectorAll('input')[0]);
  times[1].value = '4'; fireInput(times[1]);
  times[1].value = '48'; fireInput(times[1]);
  check('r9-js: typing "48" into a Retention time lands exactly, row unmoved',
    times[1].value === '48' && domTimes().join(',') === '0,48,27',
    'value=' + times[1].value + ' times=' + domTimes().join(','));
  times[1].dispatchEvent(makeEvent('focusout', { target: times[1] }));
  check('r9-js: blur sorts the Retention table (48 last)',
    domTimes().join(',') === '0,27,48', 'times=' + domTimes().join(','));
}

// ---- Test 15 (yt-dlp round): any preview with a thumbnail fallback
// hides the dead player when the video errors — a stored download as
// well as a CDN hotlink — but the triangle STAYS visible on the still.
// (User reversal 2026-12-04: the thumbnail + triangle look matters
// even when there is no video, so the round-10 "hide the triangle on
// error" rule is reversed — the still always shows the triangle.)
{
  const doc = makeDocument();
  const wrap = new El('div');
  wrap.setAttribute('class', 'bp-video');
  const video = new El('video');
  video.setAttribute('data-scrub-video', '');
  video.setAttribute('src', '/storage/uploads/video_0-abcdef123456.mp4');
  wrap.appendChild(video);
  const fb = new El('img');
  fb.setAttribute('data-preview-fallback', '');
  fb.hidden = true;
  wrap.appendChild(fb);
  const btn = new El('button');
  btn.setAttribute('class', 'bp-play');
  wrap.appendChild(btn);
  doc.body.appendChild(wrap);
  loadApp(doc);
  check('ytdlp-js: stored-video preview shows the play button while the video loads',
    btn.hidden !== true && video.hidden !== true && fb.hidden === true,
    'btn.hidden=' + btn.hidden + ' video.hidden=' + video.hidden + ' fb.hidden=' + fb.hidden);
  // Round 15: the error fallback pauses the player — a hidden video
  // must never keep playing audio behind the thumbnail still.
  video.play();
  check('r15-js: the preview plays before the error (setup for the pause check)',
    video.paused === false, 'paused=' + video.paused);
  video.dispatchEvent(makeEvent('error', { target: video }));
  check('ytdlp-js: a stored video that errors hides the player but KEEPS the triangle on the still',
    video.hidden === true && btn.hidden !== true && fb.hidden === false,
    'video.hidden=' + video.hidden + ' btn.hidden=' + btn.hidden + ' fb.hidden=' + fb.hidden);
  check('r15-js: the error fallback pauses the hidden player (no audio behind the still)',
    video.paused === true, 'paused=' + video.paused);
  // And tapping the triangle on the failed player is a no-op (it must
  // not try to play a dead video, and the still stays put).
  btn.click();
  check('ytdlp-js: tapping the triangle on a failed player does nothing',
    video.hidden === true && fb.hidden === false && video.paused === true,
    'video.hidden=' + video.hidden + ' paused=' + video.paused);
}

// ---- Test 16 (player round 13): tap-to-play/pause + two-way scrubber
// sync + the always-visible triangle. The video is a clean screen (no
// native controls in the markup — the render test asserts that); the
// white triangle is the only control: tap -> plays + hides, tap again
// -> pauses where it reached + returns, tap again -> resumes; on end
// the triangle returns and tapping replays from the start.
{
  const doc = makeDocument();
  const card = new El('div');
  card.setAttribute('class', 'bp-card');
  doc.body.appendChild(card);
  // Scrubber: retention points 0s/100% -> 48s/1%.
  const slider = new El('input');
  slider.setAttribute('type', 'range');
  slider.setAttribute('data-scrub', 'retention');
  slider.setAttribute('data-points', JSON.stringify([{ t: 0, pct: 100 }, { t: 48, pct: 1 }]));
  slider.value = '0';
  card.appendChild(slider);
  const read = new El('span');
  read.setAttribute('data-scrub-read', 'retention');
  card.appendChild(read);
  // Preview: video + fallback + triangle button.
  const wrap = new El('div');
  wrap.setAttribute('class', 'bp-video');
  card.appendChild(wrap);
  const video = new El('video');
  video.setAttribute('data-scrub-video', '');
  video.setAttribute('src', '/storage/uploads/video_0-abcdef123456.mp4');
  video.duration = 47.97;
  wrap.appendChild(video);
  const fb = new El('img');
  fb.setAttribute('data-preview-fallback', '');
  fb.hidden = true;
  wrap.appendChild(fb);
  const btn = new El('button');
  btn.setAttribute('class', 'bp-play');
  btn.setAttribute('aria-label', 'Play video');
  wrap.appendChild(btn);
  loadApp(doc);
  // (a) Initial state: paused, triangle shown, scrubber at 00:00 (100%).
  check('player-js: initial state is paused with the triangle shown and scrubber at 00:00 (100%)',
    video.paused === true && !wrap.classList.contains('playing') && read.textContent === '00:00 (100%)',
    'paused=' + video.paused + ' playing=' + wrap.classList.contains('playing') + ' read=' + read.textContent);
  // (b) Tap the triangle -> plays, triangle hides (wrap.playing), label flips.
  btn.click();
  check('player-js: tapping the triangle plays the video and hides it (wrap.playing)',
    video.paused === false && wrap.classList.contains('playing') && btn.getAttribute('aria-label') === 'Pause video',
    'paused=' + video.paused + ' playing=' + wrap.classList.contains('playing') + ' label=' + btn.getAttribute('aria-label'));
  // (c) While playing, timeupdate moves the scrubber thumb + readout.
  video.currentTime = 12;
  video.dispatchEvent(makeEvent('timeupdate', { target: video }));
  check('player-js: while playing, timeupdate moves the scrubber thumb + readout',
    slider.value === '12' && read.textContent === '00:12 (75.3%)',
    'slider=' + slider.value + ' read=' + read.textContent);
  // (d) Tap the video again -> pauses exactly where it reached, triangle returns.
  video.click();
  check('player-js: tapping the video while playing pauses exactly where it reached and shows the triangle',
    video.paused === true && video.currentTime === 12 && !wrap.classList.contains('playing') && btn.getAttribute('aria-label') === 'Play video',
    'paused=' + video.paused + ' t=' + video.currentTime + ' playing=' + wrap.classList.contains('playing'));
  // (e) Tap again -> resumes from where it paused (currentTime unchanged).
  btn.click();
  check('player-js: tapping again resumes from where it paused',
    video.paused === false && video.currentTime === 12 && wrap.classList.contains('playing'),
    'paused=' + video.paused + ' t=' + video.currentTime);
  // (f) Dragging the scrubber seeks the video; a timeupdate must not
  // fight the slider mid-drag, but follows it again after release.
  video.pause();
  slider.dispatchEvent(makeEvent('pointerdown', { target: slider }));
  slider.value = '24';
  slider.dispatchEvent(makeEvent('input', { target: slider }));
  check('player-js: dragging the scrubber seeks the video to that time',
    video.currentTime === 24 && read.textContent === '00:24 (50.5%)',
    't=' + video.currentTime + ' read=' + read.textContent);
  video.currentTime = 30;
  video.dispatchEvent(makeEvent('timeupdate', { target: video }));
  check('player-js: a timeupdate mid-drag does not fight the slider',
    slider.value === '24' && read.textContent === '00:24 (50.5%)',
    'slider=' + slider.value + ' read=' + read.textContent);
  slider.dispatchEvent(makeEvent('pointerup', { target: slider }));
  slider.dispatchEvent(makeEvent('change', { target: slider }));
  video.dispatchEvent(makeEvent('timeupdate', { target: video }));
  check('player-js: after the drag ends, timeupdate moves the scrubber again',
    slider.value === '30',
    'slider=' + slider.value);
  // (g) Ended -> triangle returns, scrubber resets to 0; tapping
  // replays from the start.
  video.currentTime = 47.97;
  video.paused = true;
  video.dispatchEvent(makeEvent('ended', { target: video }));
  check('player-js: on ended the triangle returns and the scrubber resets to 0',
    !wrap.classList.contains('playing') && slider.value === '0' && read.textContent === '00:00 (100%)' && btn.getAttribute('aria-label') === 'Play video',
    'playing=' + wrap.classList.contains('playing') + ' slider=' + slider.value + ' read=' + read.textContent);
  // Round 14: the ended handler resets the video clock itself to 0 —
  // the replay must not depend on play() seeking back after ended.
  // Round 17: the reset is 0.01, not exactly 0 (a hair past 0 forces
  // the first frame back on phones where a seek to exactly 0 after
  // ended leaves the last frame painted) — so the pin is < 0.05.
  check('player-js: on ended the video clock itself resets to ~0 (explicit replay reset)',
    video.currentTime < 0.05, 't=' + video.currentTime);
  btn.click();
  check('player-js: tapping after ended replays from the start',
    video.paused === false && video.currentTime < 0.05 && wrap.classList.contains('playing'),
    'paused=' + video.paused + ' t=' + video.currentTime);
  // (h) Round 16: the thumb + label sync the instant playback starts,
  // on the same tick — they must not wait for the first timeupdate
  // (~250ms after play). Fail-first shape of the loop-test-15 glitch:
  // the clock is already past the UI (slider stale at 0, read at
  // 00:00 (100%)) when play fires; the play listener must pull both
  // to currentTime at once, with no timeupdate dispatched.
  video.pause();
  video.currentTime = 12;
  slider.value = '0';
  read.textContent = '00:00 (100%)';
  video.play();
  check('r16-js: on play the thumb + label sync to currentTime immediately (no timeupdate needed)',
    slider.value === '12' && read.textContent === '00:12 (75.3%)',
    'slider=' + slider.value + ' read=' + read.textContent);
  // (i) Round 16: the scrubbing flag must not stick when a drag is
  // released OFF the slider — a stuck flag freezes the thumb + label
  // for the whole playback (timeupdate skips every showAt). A
  // pointerup anywhere (document level) ends the drag.
  video.pause();
  slider.dispatchEvent(makeEvent('pointerdown', { target: slider }));
  slider.value = '24';
  slider.dispatchEvent(makeEvent('input', { target: slider }));
  video.currentTime = 30;
  video.dispatchEvent(makeEvent('timeupdate', { target: video }));
  check('r16-js: a timeupdate mid-drag (no release yet) still does not fight the slider',
    slider.value === '24' && read.textContent === '00:24 (50.5%)',
    'slider=' + slider.value + ' read=' + read.textContent);
  // Release OFF the slider: no slider pointerup/change fires, only
  // the document-level pointerup (the real drag ended elsewhere).
  doc.dispatchEvent(makeEvent('pointerup', { target: doc.body }));
  video.dispatchEvent(makeEvent('timeupdate', { target: video }));
  check('r16-js: a document-level pointerup clears the drag flag, so timeupdate syncs again',
    slider.value === '30' && read.textContent === '00:30 (38.1%)',
    'slider=' + slider.value + ' read=' + read.textContent);
}

// ---- Test 17 (player round 13 + loop test 12b): a typed summary is
// never overwritten by a curve recompute. Fail-first repro of the live
// bug: "Most liked at" was typed as 0:26 in an earlier session (a real
// value, no .ed-temp); deleting the peak Likes point (27.4s/100% —
// the new peak is 20.5s/80%) must leave it at 0:26, not re-derive it
// to 0:20. The same deletion with the summary still a placeholder
// (.ed-temp) DOES re-derive — derive only when empty/placeholder.
{
  const f = buildLikesEditor();
  const liked = f.form.querySelector('[name="metrics[most_liked_at]"]');
  // Stored real value from an earlier session: typed, not touched
  // this session, no placeholder marker.
  liked.value = '0:26';
  loadApp(f.doc);
  const peakRow = f.rows[4];
  const peakDel = peakRow.querySelector('.dp-del');
  peakDel.dispatchEvent(makeEvent('mousedown', { target: peakDel }));
  peakDel.dispatchEvent(makeEvent('click', { target: peakDel }));
  check('player-js: deleting the peak Likes point leaves the typed "Most liked at" at 0:26',
    liked.value === '0:26' && f.body.querySelectorAll('tr').length === 7,
    'liked=' + liked.value + ' rows=' + f.body.querySelectorAll('tr').length);
}
{
  const f = buildLikesEditor();
  const liked = f.form.querySelector('[name="metrics[most_liked_at]"]');
  // Same value, but still a placeholder (.ed-temp): the curve may
  // derive it — deleting the peak moves it to the new peak, 0:20.
  liked.value = '0:26';
  liked.classList.add('ed-temp');
  loadApp(f.doc);
  const peakRow = f.rows[4];
  const peakDel = peakRow.querySelector('.dp-del');
  peakDel.dispatchEvent(makeEvent('mousedown', { target: peakDel }));
  peakDel.dispatchEvent(makeEvent('click', { target: peakDel }));
  check('player-js: deleting the peak Likes point re-derives a placeholder "Most liked at" to 0:20',
    liked.value === '0:20' && f.body.querySelectorAll('tr').length === 7,
    'liked=' + liked.value + ' rows=' + f.body.querySelectorAll('tr').length);
}

// ---- Test 18 (player round 13): the fetch review preview is the same
// tap-to-play player — white triangle on top, tap to play (triangle
// hides), tap again to pause where it reached, tap again to resume;
// a load error hides the whole wrap + shows the thumbnail fallback.
{
  const doc = makeDocument();
  const review = new El('div');
  review.setAttribute('id', 'fetch-review');
  const banner = new El('div');
  banner.setAttribute('id', 'fetch-banner');
  banner.textContent = 'Public video details imported. Playable video ready.';
  review.appendChild(banner);
  const wrap = new El('div');
  wrap.setAttribute('id', 'review-video-wrap');
  wrap.classList.add('review-video-wrap');
  const video = new El('video');
  video.setAttribute('id', 'review-video');
  video.setAttribute('src', 'https://cdn.example.com/play.mp4');
  video.duration = 47.97;
  wrap.appendChild(video);
  const btn = new El('button');
  btn.setAttribute('id', 'review-video-play');
  btn.setAttribute('aria-label', 'Play video');
  btn.textContent = '▶';
  wrap.appendChild(btn);
  review.appendChild(wrap);
  const note = new El('p');
  note.setAttribute('id', 'review-video-note');
  note.textContent = 'Preview plays from the fetched link.';
  review.appendChild(note);
  const fb = new El('div');
  fb.setAttribute('id', 'review-video-fallback');
  fb.hidden = true;
  review.appendChild(fb);
  doc.body.appendChild(review);
  loadApp(doc);
  check('player-js: review initial state is paused with the triangle shown',
    video.paused === true && !wrap.classList.contains('playing') && btn.getAttribute('aria-label') === 'Play video',
    'paused=' + video.paused + ' playing=' + wrap.classList.contains('playing'));
  btn.dispatchEvent(makeEvent('click', { target: btn }));
  check('player-js: tapping the review triangle plays + hides it (wrap .playing)',
    video.paused === false && wrap.classList.contains('playing') && btn.getAttribute('aria-label') === 'Pause video',
    'paused=' + video.paused + ' playing=' + wrap.classList.contains('playing'));
  video.currentTime = 12;
  video.dispatchEvent(makeEvent('click', { target: video }));
  check('player-js: tapping the review video pauses where it reached + shows the triangle',
    video.paused === true && video.currentTime === 12 && !wrap.classList.contains('playing') && btn.getAttribute('aria-label') === 'Play video',
    'paused=' + video.paused + ' t=' + video.currentTime);
  btn.dispatchEvent(makeEvent('click', { target: btn }));
  check('player-js: tapping the review triangle again resumes from where it paused',
    video.paused === false && video.currentTime === 12 && wrap.classList.contains('playing'),
    'paused=' + video.paused + ' t=' + video.currentTime);
  // A real browser sets paused=true when the video ends, then fires 'ended'.
  video.paused = true;
  video.dispatchEvent(makeEvent('ended', { target: video }));
  check('player-js: review video ending removes .playing + resets the label',
    !wrap.classList.contains('playing') && btn.getAttribute('aria-label') === 'Play video',
    'playing=' + wrap.classList.contains('playing') + ' label=' + btn.getAttribute('aria-label'));
  video.dispatchEvent(makeEvent('error', { target: video }));
  check('player-js: a review video load error hides the whole wrap + shows the fallback',
    wrap.hidden === true && video.hidden === true && fb.hidden === false && banner.textContent === 'Public video details imported.',
    'wrap.hidden=' + wrap.hidden + ' fb.hidden=' + fb.hidden);
}

// ---- Test 19 (round 14): the fetch review preview gets the SAME
// scrubber as the board previews (grey track, white thumb, time left /
// duration right) — it follows playback via timeupdate and drag-seeks
// the video; with no curve points the readout is just the time, never
// a made-up %. Ended resets the video clock to 0 explicitly, and a
// load error hides the scrubber with the rest of the player.
// ---- Test 19b (round 14): a typed 0 in a viewer-type input displays
// as "0" — the live test 13 report said the Followers input showed
// blank after typing 0. No code path in the current build blanks it
// (verified in a real browser: keyboard, fill, empty-field, save +
// reload, demo + placeholder boards all show "0"); this pins the
// behaviour so a future regression is caught by the suite instead.
{
  const doc = makeDocument();
  const review = new El('div');
  review.setAttribute('id', 'fetch-review');
  review.setAttribute('class', 'card');
  const banner = new El('div');
  banner.setAttribute('id', 'fetch-banner');
  banner.textContent = 'Public video details imported. Playable video ready.';
  review.appendChild(banner);
  const wrap = new El('div');
  wrap.setAttribute('id', 'review-video-wrap');
  wrap.classList.add('review-video-wrap');
  const video = new El('video');
  video.setAttribute('id', 'review-video');
  video.setAttribute('data-scrub-video', '');
  video.setAttribute('src', '/storage/uploads/test6.webm');
  video.duration = 47.97;
  wrap.appendChild(video);
  const btn = new El('button');
  btn.setAttribute('id', 'review-video-play');
  btn.setAttribute('aria-label', 'Play video');
  btn.textContent = '▶';
  wrap.appendChild(btn);
  review.appendChild(wrap);
  const scrub = new El('div');
  scrub.setAttribute('id', 'review-video-scrub');
  scrub.setAttribute('class', 'bp-scrub');
  const slider = new El('input');
  slider.setAttribute('type', 'range');
  slider.setAttribute('class', 'bp-range');
  slider.setAttribute('data-scrub', 'review');
  slider.setAttribute('max', '47.97');
  slider.value = '0';
  scrub.appendChild(slider);
  const labels = new El('div');
  labels.setAttribute('class', 'bp-scrub-labels');
  const read = new El('span');
  read.setAttribute('data-scrub-read', 'review');
  read.textContent = '00:00';
  labels.appendChild(read);
  const dur = new El('span');
  dur.textContent = '00:48';
  labels.appendChild(dur);
  scrub.appendChild(labels);
  review.appendChild(scrub);
  const note = new El('p');
  note.setAttribute('id', 'review-video-note');
  note.textContent = 'Preview plays from the stored copy.';
  review.appendChild(note);
  const fb = new El('div');
  fb.setAttribute('id', 'review-video-fallback');
  fb.hidden = true;
  review.appendChild(fb);
  doc.body.appendChild(review);
  loadApp(doc);
  check('player-js: review scrubber starts at 00:00 with a time-only readout (no curve, no %)',
    slider.value === '0' && read.textContent === '00:00',
    'slider=' + slider.value + ' read=' + read.textContent);
  btn.dispatchEvent(makeEvent('click', { target: btn }));
  video.currentTime = 12;
  video.dispatchEvent(makeEvent('timeupdate', { target: video }));
  check('player-js: while the review video plays, timeupdate moves the scrubber thumb + time readout',
    slider.value === '12' && read.textContent === '00:12',
    'slider=' + slider.value + ' read=' + read.textContent);
  video.pause();
  slider.dispatchEvent(makeEvent('pointerdown', { target: slider }));
  slider.value = '24';
  slider.dispatchEvent(makeEvent('input', { target: slider }));
  check('player-js: dragging the review scrubber seeks the video to that time',
    video.currentTime === 24 && read.textContent === '00:24',
    't=' + video.currentTime + ' read=' + read.textContent);
  slider.dispatchEvent(makeEvent('pointerup', { target: slider }));
  slider.dispatchEvent(makeEvent('change', { target: slider }));
  video.currentTime = 47.97;
  video.paused = true;
  video.dispatchEvent(makeEvent('ended', { target: video }));
  // Round 17: the ended reset is 0.01, not exactly 0 (see Test 16).
  check('player-js: review video ending resets the clock to ~0 and the scrubber to 00:00',
    video.currentTime < 0.05 && slider.value === '0' && read.textContent === '00:00' && !wrap.classList.contains('playing'),
    't=' + video.currentTime + ' slider=' + slider.value + ' read=' + read.textContent);
  btn.dispatchEvent(makeEvent('click', { target: btn }));
  check('player-js: tapping the review triangle after ended replays from 0',
    video.paused === false && video.currentTime < 0.05 && wrap.classList.contains('playing'),
    'paused=' + video.paused + ' t=' + video.currentTime);
  video.dispatchEvent(makeEvent('error', { target: video }));
  check('player-js: a review video load error hides the scrubber with the rest of the player',
    wrap.hidden === true && scrub.hidden === true && note.hidden === true && fb.hidden === false,
    'wrap.hidden=' + wrap.hidden + ' scrub.hidden=' + scrub.hidden + ' note.hidden=' + note.hidden + ' fb.hidden=' + fb.hidden);
}
{
  const doc = makeDocument();
  const editor = new El('div');
  editor.setAttribute('class', 'board-page editor-on');
  doc.body.appendChild(editor);
  const form = new El('form');
  form.setAttribute('id', 'editor-form');
  editor.appendChild(form);
  const touched = new El('input');
  touched.setAttribute('type', 'hidden'); touched.setAttribute('name', 'touched'); touched.setAttribute('id', 'editor-touched');
  form.appendChild(touched);
  form.appendChild(inputEl('metrics[video_duration_s]', '47.97'));
  const card = new El('div');
  card.setAttribute('class', 'bp-card');
  form.appendChild(card);
  const g = new El('div');
  g.setAttribute('class', 'ed-rows dp-group');
  g.setAttribute('data-kind', 'viewer_type');
  g.setAttribute('data-names', 'audience[viewer_type][label][],audience[viewer_type][pct][]');
  card.appendChild(g);
  const vtRows = [];
  [['New viewers', '80'], ['Returning viewers', '20'], ['Non-followers', '90'], ['Followers', '10']].forEach(([label, pct]) => {
    const row = new El('div');
    row.setAttribute('class', 'ed-row');
    row.appendChild(inputEl('audience[viewer_type][label][]', label, 'in ed-label'));
    row.appendChild(inputEl('audience[viewer_type][pct][]', pct, 'in ed-val'));
    const bar = new El('div');
    bar.setAttribute('class', 'ed-bar');
    const fill = new El('div');
    fill.setAttribute('class', 'ed-bar-fill');
    bar.appendChild(fill);
    row.appendChild(bar);
    g.appendChild(row);
    vtRows.push(row);
  });
  loadApp(doc);
  const fInput = vtRows[3].querySelector('.ed-val');
  const nfInput = vtRows[2].querySelector('.ed-val');
  // Typing "0" over the placeholder 10, key-by-key style: set the
  // value, fire input (the handler runs on the input event).
  fInput.value = '0';
  fireInput(fInput);
  check('editor-js: typing "0" into the Followers input displays "0" (not blank)',
    fInput.value === '0', 'value=' + JSON.stringify(fInput.value));
  check('editor-js: typing "0" into Followers does NOT complement mid-typing (commit-only, round 19)',
    nfInput.value === '90', 'value=' + JSON.stringify(nfInput.value));
  // The complement fires when the edit COMMITS (blur).
  fInput.dispatchEvent(makeEvent('focusout', { target: fInput }));
  check('editor-js: blurring Followers at 0 auto-complements Non-followers to 100',
    nfInput.value === '100', 'value=' + JSON.stringify(nfInput.value));
  const segs = card.querySelectorAll('.bp-seg');
  const seg1Heads = segs[1] ? segs[1].querySelectorAll('.bp-seg-head span') : [];
  check('editor-js: the viewer-type preview mirrors a typed 0 as "0%" for Followers',
    seg1Heads[1] && seg1Heads[1].textContent === '0%',
    'head=' + (seg1Heads[1] ? JSON.stringify(seg1Heads[1].textContent) : 'missing'));
}

// ---- Test 20 (round 15): a blur-sort must never move the row the user
// is still editing. Live bug: typing 48 into a Likes time, then typing
// the pct, landed the 0 on the 33.6s point because the blur-sort had
// re-ordered the rows in between. The sort runs only once focus has
// LEFT the whole row; a blur into the same row's pct input (Tab) or a
// blur while a tap is in flight (pointer down — on a phone the tap
// resolves by position at touchend, so a mid-tap reorder lands the tap
// on the wrong row) defers it.
{
  const f = buildLikesEditor();
  loadApp(f.doc);
  const domTimes = () => f.body.querySelectorAll('tr').map((tr) => tr.querySelectorAll('input')[0].value);
  const t4 = f.rows[4].querySelectorAll('input')[0];
  const p4 = f.rows[4].querySelectorAll('input')[1];
  t4.value = '48'; fireInput(t4);
  // (a) Blur into the SAME row's pct input (Tab from time to pct):
  // the row must NOT move — the user is still editing this row.
  t4.dispatchEvent(makeEvent('focusout', { target: t4, relatedTarget: p4 }));
  check('r15-js: blurring into the same row\'s pct input does not re-sort',
    domTimes().join(',') === '0,6.8,13.7,20.5,48,34.2,41.1,47.9', 'times=' + domTimes().join(','));
  // (b) Blur out of the row (into the next row's time input): sort runs.
  const t5 = f.rows[5].querySelectorAll('input')[0];
  p4.dispatchEvent(makeEvent('focusout', { target: p4, relatedTarget: t5 }));
  check('r15-js: blurring out of the row sorts the table (48 last)',
    domTimes().join(',') === '0,6.8,13.7,20.5,34.2,41.1,47.9,48', 'times=' + domTimes().join(','));
}
{
  // (c) A blur while a pointer is down (tap in flight) skips the sort;
  // it runs on the next blur out of the row — NEVER from a click
  // handler, because re-appending the rows during a click removes
  // the just-focused input from the DOM and drops focus to <body>.
  const f = buildLikesEditor();
  loadApp(f.doc);
  const domTimes = () => f.body.querySelectorAll('tr').map((tr) => tr.querySelectorAll('input')[0].value);
  const t4 = f.rows[4].querySelectorAll('input')[0];
  t4.value = '48'; fireInput(t4);
  const p0 = f.rows[0].querySelectorAll('input')[1];
  p0.dispatchEvent(makeEvent('pointerdown', { target: p0 }));
  t4.dispatchEvent(makeEvent('focusout', { target: t4 }));
  check('r15-js: a blur while a pointer is down does not re-sort (deferred)',
    domTimes().join(',') === '0,6.8,13.7,20.5,48,34.2,41.1,47.9', 'times=' + domTimes().join(','));
  // The click lands (no sort from the click — focus must survive it),
  // then leaving the row sorts the table.
  p0.dispatchEvent(makeEvent('click', { target: p0 }));
  check('r15-js: the click itself never sorts (rows stay put under the pointer)',
    domTimes().join(',') === '0,6.8,13.7,20.5,48,34.2,41.1,47.9', 'times=' + domTimes().join(','));
  const t5 = f.rows[5].querySelectorAll('input')[0];
  p0.dispatchEvent(makeEvent('focusout', { target: p0, relatedTarget: t5 }));
  check('r15-js: the deferred sort runs on the next blur out of the row',
    domTimes().join(',') === '0,6.8,13.7,20.5,34.2,41.1,47.9,48', 'times=' + domTimes().join(','));
}

// ---- Test 21 (round 17): one tap toggles exactly once — the board
// and review players used to have separate click listeners on the
// button AND the video, and one tap on the overlay could toggle twice
// (loop test 16: a button tap appeared not to pause). Now a single
// delegated handler sits on the wrap. The stub cannot reproduce the
// live hit-testing double-fire (a click here targets one element),
// so this pins the observable invariant instead: each tap — on the
// triangle, on the frame, on the thumbnail cover — fires exactly one
// play/pause transition.
{
  const doc = makeDocument();
  const card = new El('div');
  card.setAttribute('class', 'bp-card');
  doc.body.appendChild(card);
  const wrap = new El('div');
  wrap.setAttribute('class', 'bp-video');
  card.appendChild(wrap);
  const video = new El('video');
  video.setAttribute('data-scrub-video', '');
  video.setAttribute('src', '/storage/uploads/video_0-abcdef123456.mp4');
  video.duration = 47.97;
  wrap.appendChild(video);
  const fb = new El('img');
  fb.setAttribute('data-preview-fallback', '');
  fb.hidden = true;
  wrap.appendChild(fb);
  const btn = new El('button');
  btn.setAttribute('class', 'bp-play');
  btn.setAttribute('aria-label', 'Play video');
  wrap.appendChild(btn);
  loadApp(doc);
  let plays = 0, pauses = 0;
  video.addEventListener('play', () => plays++);
  video.addEventListener('pause', () => pauses++);
  btn.click();
  check('r17-js: one tap on the triangle plays exactly once (single delegated toggle)',
    plays === 1 && pauses === 0 && video.paused === false,
    'plays=' + plays + ' pauses=' + pauses);
  video.click();
  check('r17-js: one tap on the frame pauses exactly once',
    plays === 1 && pauses === 1 && video.paused === true,
    'plays=' + plays + ' pauses=' + pauses);
  fb.click();
  check('r17-js: one tap on the thumbnail cover inside the wrap also toggles exactly once',
    plays === 2 && pauses === 1 && video.paused === false,
    'plays=' + plays + ' pauses=' + pauses);
}

// ---- Test 22 (round 17): the review thumbnail cover + duration sync.
// (a) The thumbnail <img> inside the wrap stays visible until the
// video has a frame (loop test 16: black right after Fetch) and is
// hidden on loadeddata / canplay / playing — never on a timer — and
// at once when the video is already loaded (cached).
// (b) The review duration follows the video FILE, not the actor's
// integer: 47 reported for a 47.97s file showed "00:47" while the
// boards showed "00:48" — loadedmetadata (or an already-loaded file)
// syncs the scrubber max + end label + Duration row to 47.97.
{
  const doc = makeDocument();
  const review = new El('div');
  review.setAttribute('id', 'fetch-review');
  review.setAttribute('class', 'card');
  const banner = new El('div');
  banner.setAttribute('id', 'fetch-banner');
  banner.textContent = 'Public video details imported. Playable video ready.';
  review.appendChild(banner);
  const wrap = new El('div');
  wrap.setAttribute('id', 'review-video-wrap');
  wrap.classList.add('review-video-wrap');
  const video = new El('video');
  video.setAttribute('id', 'review-video');
  video.setAttribute('data-scrub-video', '');
  video.setAttribute('src', '/storage/uploads/video_0-abcdef123456.mp4');
  wrap.appendChild(video);
  const thumb = new El('img');
  thumb.setAttribute('id', 'review-video-thumb');
  thumb.setAttribute('class', 'review-video-thumb');
  thumb.setAttribute('src', '/storage/uploads/demo.png');
  wrap.appendChild(thumb);
  const btn = new El('button');
  btn.setAttribute('id', 'review-video-play');
  btn.setAttribute('aria-label', 'Play video');
  btn.textContent = '▶';
  wrap.appendChild(btn);
  review.appendChild(wrap);
  const scrub = new El('div');
  scrub.setAttribute('id', 'review-video-scrub');
  scrub.setAttribute('class', 'bp-scrub');
  const slider = new El('input');
  slider.setAttribute('type', 'range');
  slider.setAttribute('class', 'bp-range');
  slider.setAttribute('data-scrub', 'review');
  slider.setAttribute('max', '47');
  slider.value = '0';
  scrub.appendChild(slider);
  const labels = new El('div');
  labels.setAttribute('class', 'bp-scrub-labels');
  const read = new El('span');
  read.setAttribute('data-scrub-read', 'review');
  read.textContent = '00:00';
  labels.appendChild(read);
  const end = new El('span');
  end.setAttribute('data-scrub-end', 'review');
  end.textContent = '00:47';
  labels.appendChild(end);
  scrub.appendChild(labels);
  review.appendChild(scrub);
  const kv = new El('div');
  kv.setAttribute('class', 'kv');
  const durRow = new El('span');
  durRow.setAttribute('data-review-duration', '');
  durRow.textContent = '47s';
  kv.appendChild(durRow);
  review.appendChild(kv);
  doc.body.appendChild(review);
  loadApp(doc);
  check('r17-js: review thumbnail cover is visible until the video loads (no black first paint)',
    thumb.hidden === false, 'hidden=' + thumb.hidden);
  video.dispatchEvent(makeEvent('loadeddata', { target: video }));
  check('r17-js: loadeddata hides the thumbnail cover',
    thumb.hidden === true, 'hidden=' + thumb.hidden);
  // The cover must also go away on the later frame-ready signals,
  // not only on loadeddata — show it again and fire them.
  thumb.hidden = false;
  video.dispatchEvent(makeEvent('canplay', { target: video }));
  check('r17-js: canplay hides the thumbnail cover',
    thumb.hidden === true, 'hidden=' + thumb.hidden);
  thumb.hidden = false;
  video.dispatchEvent(makeEvent('playing', { target: video }));
  check('r17-js: playing hides the thumbnail cover (never covers the video while it plays)',
    thumb.hidden === true, 'hidden=' + thumb.hidden);
  // Duration sync: the actor said 47, the file is 47.97.
  check('r17-js: before metadata, the review scrubber still shows the actor integer (00:47)',
    slider.getAttribute('max') === '47' && end.textContent === '00:47' && durRow.textContent === '47s',
    'max=' + slider.getAttribute('max') + ' end=' + end.textContent + ' dur=' + durRow.textContent);
  video.duration = 47.97;
  video.dispatchEvent(makeEvent('loadedmetadata', { target: video }));
  check('r17-js: loadedmetadata syncs the review duration to the file (max 47.97, end 00:48, 47.97s)',
    slider.getAttribute('max') === '47.97' && end.textContent === '00:48' && durRow.textContent === '47.97s',
    'max=' + slider.getAttribute('max') + ' end=' + end.textContent + ' dur=' + durRow.textContent);
}
{
  // Already-loaded file (cached metadata before this script ran):
  // the cover hides at once and the duration syncs at once, with no
  // event to wait for.
  const doc = makeDocument();
  const review = new El('div');
  review.setAttribute('id', 'fetch-review');
  review.setAttribute('class', 'card');
  const banner = new El('div');
  banner.setAttribute('id', 'fetch-banner');
  banner.textContent = 'Public video details imported. Playable video ready.';
  review.appendChild(banner);
  const wrap = new El('div');
  wrap.setAttribute('id', 'review-video-wrap');
  const video = new El('video');
  video.setAttribute('id', 'review-video');
  video.duration = 47.97;
  video.readyState = 4;
  wrap.appendChild(video);
  const thumb = new El('img');
  thumb.setAttribute('id', 'review-video-thumb');
  wrap.appendChild(thumb);
  const btn = new El('button');
  btn.setAttribute('id', 'review-video-play');
  btn.textContent = '▶';
  wrap.appendChild(btn);
  review.appendChild(wrap);
  const slider = new El('input');
  slider.setAttribute('data-scrub', 'review');
  slider.setAttribute('max', '47');
  slider.value = '0';
  review.appendChild(slider);
  const end = new El('span');
  end.setAttribute('data-scrub-end', 'review');
  end.textContent = '00:47';
  review.appendChild(end);
  doc.body.appendChild(review);
  loadApp(doc);
  check('r17-js: an already-loaded review video hides the cover + syncs the duration at once',
    thumb.hidden === true && slider.getAttribute('max') === '47.97' && end.textContent === '00:48',
    'hidden=' + thumb.hidden + ' max=' + slider.getAttribute('max') + ' end=' + end.textContent);
}

// ---- Test 23 (round 17): the views chart plots a time-sorted
// DISPLAY copy — a point sitting out of order mid-list drew a
// spike/dip until a delete re-sorted it (loop test 16). The table
// itself is never reordered here; the dots keep their DOM row index
// in data-i, so drag / delete still hit the right row.
{
  const doc = makeDocument();
  const editor = new El('div');
  editor.setAttribute('class', 'board-page editor-on');
  doc.body.appendChild(editor);
  const form = new El('form');
  form.setAttribute('id', 'editor-form');
  editor.appendChild(form);
  const seriesGroup = new El('table');
  seriesGroup.setAttribute('class', 'tbl dp-table dp-group');
  seriesGroup.setAttribute('data-kind', 'series');
  const sBody = new El('tbody'); seriesGroup.appendChild(sBody);
  const sRows = [];
  // Deliberately out of order: Aug 6 first, Aug 4 second, Aug 5 last.
  [['Aug 6', '168000'], ['Aug 4', '490000'], ['Aug 5', '350000']].forEach(([l, v]) => {
    const tr = new El('tr');
    tr.appendChild(inputEl('series[label][]', l));
    tr.appendChild(inputEl('series[value][]', v));
    sBody.appendChild(tr); sRows.push(tr);
  });
  form.appendChild(seriesGroup);
  const svgViews = new El('svg');
  svgViews.setAttribute('data-chart', 'views');
  svgViews.setAttribute('data-trend', 'views');
  svgViews.viewBox = { baseVal: { width: 640, height: 180 } };
  const vLine = new El('polyline'); vLine.setAttribute('class', 'chart-line'); svgViews.appendChild(vLine);
  const vArea = new El('polygon'); vArea.setAttribute('class', 'chart-area'); svgViews.appendChild(vArea);
  editor.appendChild(svgViews);
  loadApp(doc);
  // Any input in the group redraws the chart (no value change needed).
  fireInput(sRows[0].querySelectorAll('input')[1]);
  // Round 45: the views axis carries 1/7 headroom — data max 490,000
  // reads a 560,000 axis, so the peak sits at 7/8 of the chart height
  // (y 33.5 at h=180, not 16.0 on the top gridline) and the other
  // points scale down by 7/8 too.
  check('r17-js: views chart plots points in date order, not list order (no spike from an out-of-order row)',
    vLine.getAttribute('points') === '8.0,33.5 292.5,68.5 577.0,114.0',
    'points=' + vLine.getAttribute('points'));
  const dots = svgViews.querySelectorAll('circle.chart-point-drag');
  const firstDot = dots.find((c) => c.getAttribute('cx') === '8.0');
  check('r17-js: the first plotted dot is the earliest date but keeps its DOM row index in data-i',
    dots.length === 3 && firstDot && firstDot.getAttribute('data-i') === '1' && firstDot.getAttribute('data-label') === 'Aug 4',
    'dots=' + dots.map((c) => c.getAttribute('data-i') + '@' + c.getAttribute('cx')).join(','));
  const domLabels = sRows.map((tr) => tr.querySelectorAll('input')[0].value);
  check('r17-js: the display sort never reorders the table itself',
    domLabels.join(',') === 'Aug 6,Aug 4,Aug 5', 'labels=' + domLabels.join(','));
  // Dragging the first-plotted dot (Aug 4, DOM row 1) changes only
  // its own row, and the dot stays in its sorted (first) position.
  const dragDot = dots.find((c) => c.getAttribute('data-i') === '1');
  dragDot.dispatchEvent(makeEvent('pointerdown', { target: dragDot, clientX: 8, clientY: 18, pointerId: 1 }));
  dragDot.dispatchEvent(makeEvent('pointermove', { target: dragDot, clientX: 8, clientY: 30, pointerId: 1 }));
  dragDot.dispatchEvent(makeEvent('pointerup', { target: dragDot, pointerId: 1 }));
  const afterDrag = sRows.map((tr) => tr.querySelectorAll('input')[1].value);
  // Round 45: the drag scale follows the new axis max — the dragged
  // value at the same finger position is 451,500 × 8/7 = 516,000.
  check('r17-js: dragging an out-of-order views dot changes only its own row',
    afterDrag[0] === '168000' && afterDrag[1] === '516000' && afterDrag[2] === '350000',
    'got ' + afterDrag.join(','));
  const dotsAfter = svgViews.querySelectorAll('circle.chart-point-drag');
  const moved = dotsAfter.find((c) => c.getAttribute('data-i') === '1');
  check('r17-js: the dragged dot stays in its sorted position after the drag',
    moved && moved.getAttribute('cx') === '8.0',
    'cx=' + (moved && moved.getAttribute('cx')));
}

// ---- Test 24 (round 36): a finger taps the invisible hit circle,
// not the 4.5-unit visible dot — the drag must still start on the
// right row (resolveDragDot maps the hit circle to its visible dot).
{
  const doc = makeDocument();
  const editor = new El('div');
  editor.setAttribute('class', 'board-page editor-on');
  doc.body.appendChild(editor);
  const form = new El('form');
  form.setAttribute('id', 'editor-form');
  editor.appendChild(form);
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
  svgViews.setAttribute('data-trend', 'views');
  svgViews.viewBox = { baseVal: { width: 640, height: 180 } };
  const vLine = new El('polyline'); vLine.setAttribute('class', 'chart-line'); svgViews.appendChild(vLine);
  const vArea = new El('polygon'); vArea.setAttribute('class', 'chart-area'); svgViews.appendChild(vArea);
  const hits = [];
  for (let i = 0; i < 3; i++) {
    const c = new El('circle');
    c.setAttribute('class', 'chart-point chart-point-drag');
    c.setAttribute('data-i', String(i));
    svgViews.appendChild(c);
    const h = new El('circle');
    h.setAttribute('class', 'chart-point chart-point-hit');
    h.setAttribute('data-i', String(i));
    svgViews.appendChild(h); hits.push(h);
  }
  editor.appendChild(svgViews);
  loadApp(doc);
  // pointerdown on the HIT circle of row 1 (Aug 5) must drag row 1
  // only — the visible dot itself is never the event target.
  hits[1].dispatchEvent(makeEvent('pointerdown', { target: hits[1], clientX: 320, clientY: 60, pointerId: 1 }));
  hits[1].dispatchEvent(makeEvent('pointermove', { target: hits[1], clientX: 320, clientY: 30, pointerId: 1 }));
  // Mid-drag (before pointerup): the hit circle must have moved WITH
  // its dot — if it stayed behind, the finger would drift off the
  // touch-action:none element onto the svg background and the page
  // would scroll with the drag (live CDP scroll-check, round 36).
  const dotsMid = svgViews.querySelectorAll('circle.chart-point-drag');
  check('r36-js: the hit circle moves with its dot during the drag (no mid-drag page scroll)',
    hits[1].getAttribute('cx') === dotsMid[1].getAttribute('cx')
    && hits[1].getAttribute('cy') === dotsMid[1].getAttribute('cy')
    && hits[1].getAttribute('cx') === '320.0', // fix222 dot follows finger left/right too
    'hit cx/cy=' + hits[1].getAttribute('cx') + '/' + hits[1].getAttribute('cy')
    + ' dot cx/cy=' + dotsMid[1].getAttribute('cx') + '/' + dotsMid[1].getAttribute('cy'));
  hits[1].dispatchEvent(makeEvent('pointerup', { target: hits[1], pointerId: 1 }));
  const afterDrag = sRows.map((tr) => tr.querySelectorAll('input')[1].value);
  // Round 45: the drag scale follows the new axis max — the dragged
  // value at the same finger position is 451,500 × 8/7 = 516,000.
  check('r36-js: pointerdown on a dot hit circle drags its own row (visible dot untouched)',
    afterDrag[0] === '490000' && afterDrag[1] === '516000' && afterDrag[2] === '168000',
    'got ' + afterDrag.join(','));
  // ... and the redraw after the drag re-stamps the hit circles next
  // to the dots, so the next grab works too.
  check('r36-js: redraw after a drag re-stamps one hit circle per dot',
    svgViews.querySelectorAll('circle.chart-point-hit').length === 3
    && svgViews.querySelectorAll('circle.chart-point-drag').length === 3,
    'hits=' + svgViews.querySelectorAll('circle.chart-point-hit').length);
}

// ---- Test 25 (round 43): dragging a small-range trend dot must not
// jump to the axis max/min. Watched-full stores 0.1–0.7 on a 0–1
// scale; the old handler rounded every series to an integer, so a
// 2px drag pinned the dot to the full top (value 1) or bottom (0) —
// the user's phone recording showed exactly that (Aug 7 = 0, Aug 8
// = 1 after dragging). The fix snaps to a per-kind step (0.1 here)
// and the dot follows the finger mid-drag.
{
  const doc = makeDocument();
  const editor = new El('div');
  editor.setAttribute('class', 'board-page editor-on');
  doc.body.appendChild(editor);
  const form = new El('form');
  form.setAttribute('id', 'editor-form');
  editor.appendChild(form);
  const wfGroup = new El('table');
  wfGroup.setAttribute('class', 'tbl dp-table dp-group');
  wfGroup.setAttribute('data-kind', 'trend_watched_full');
  const wfBody = new El('tbody'); wfGroup.appendChild(wfBody);
  const wfRows = [];
  [['Aug 4', '0.7'], ['Aug 5', '0.6'], ['Aug 6', '0.5']].forEach(([l, v]) => {
    const tr = new El('tr');
    tr.appendChild(inputEl('trend_watched_full[label][]', l));
    tr.appendChild(inputEl('trend_watched_full[value][]', v));
    wfBody.appendChild(tr); wfRows.push(tr);
  });
  form.appendChild(wfGroup);
  const svgWf = new El('svg');
  svgWf.setAttribute('data-chart', 'views');
  svgWf.setAttribute('data-trend', 'watched_full');
  svgWf.viewBox = { baseVal: { width: 640, height: 336 } };
  const wfLine = new El('polyline'); wfLine.setAttribute('class', 'chart-line'); svgWf.appendChild(wfLine);
  const wfArea = new El('polygon'); wfArea.setAttribute('class', 'chart-area'); svgWf.appendChild(wfArea);
  for (let i = 0; i < 3; i++) {
    const c = new El('circle');
    c.setAttribute('class', 'chart-point chart-point-drag');
    c.setAttribute('data-i', String(i));
    svgWf.appendChild(c);
  }
  editor.appendChild(svgWf);
  loadApp(doc);
  // The 0.6 dot (row 1) sits at viewBox y = 312 - (0.6/0.7)*296 =
  // 58.3 on the series' own 0.7 scale (Chart::area max = data max);
  // the stub rect is 640x200, so svgPoint y = clientY * 336/200 —
  // clientY 35 lands on the dot. Drag it UP 15 client px (25.2
  // viewBox units, raw value 0.658): the fix snaps to 0.7, the old
  // integer round gave 1 (full top).
  const wfDots = svgWf.querySelectorAll('circle.chart-point-drag');
  const wfDot = wfDots.find((c) => c.getAttribute('data-i') === '1');
  wfDot.dispatchEvent(makeEvent('pointerdown', { target: wfDot, clientX: 320, clientY: 35, pointerId: 1 }));
  wfDot.dispatchEvent(makeEvent('pointermove', { target: wfDot, clientX: 320, clientY: 20, pointerId: 1 }));
  // Mid-drag (before pointerup): the dot follows the FINGER (viewBox
  // y 33.6), not the snapped value — the old code pinned it at 16.0
  // (the 1.0 position) from a 2px move.
  check('r43-js: a watched-full dot follows the finger mid-drag (not the snapped value)',
    wfDot.getAttribute('cy') === '33.6',
    'cy=' + wfDot.getAttribute('cy'));
  wfDot.dispatchEvent(makeEvent('pointerup', { target: wfDot, pointerId: 1 }));
  const wfAfter = wfRows.map((tr) => tr.querySelectorAll('input')[1].value);
  check('r43-js: a small watched-full drag snaps to 0.1, not to the axis max 1',
    wfAfter[0] === '0.7' && wfAfter[1] === '0.7' && wfAfter[2] === '0.5',
    'got ' + wfAfter.join(','));
}

// ---- Test 26 (round 46): the drag scale is TRULY frozen at the
// drag-start max. Round 43's comment said "frozen", but the code
// recomputed max0 on every pointermove from drag.rows — which the
// handler itself mutates — so dragging the UNIQUE-MAX dot down
// shrank the scale step by step and the value dropped faster than
// the finger (live CDP probe: a 28,000 max dragged down 30 CSS px
// read 11,863 where the finger implied 21,719, and the line's other
// vertices climbed off their dots). The fix captures max0 once at
// pointerdown (drag.max0). Fixture mirrors the r17 one (views chart
// 640x180, stub rect 640x200 so vb y = clientY x 0.9): Aug 4
// 490,000 is the unique max, frozen max0 = 490,000 x 8/7 = 560,000.
// Two moves down: move 1 (clientY 50 -> vb 45) reads 444,000 in both
// old and new code (the first move still sees the un-mutated rows);
// move 2 (clientY 70 -> vb 63) must read 372,000 on the frozen
// scale — the old recompute gave 337,029 (444,000 x 8/7 scale).
{
  const doc = makeDocument();
  const editor = new El('div');
  editor.setAttribute('class', 'board-page editor-on');
  doc.body.appendChild(editor);
  const form = new El('form');
  form.setAttribute('id', 'editor-form');
  editor.appendChild(form);
  const seriesGroup = new El('table');
  seriesGroup.setAttribute('class', 'tbl dp-table dp-group');
  seriesGroup.setAttribute('data-kind', 'series');
  const sBody = new El('tbody'); seriesGroup.appendChild(sBody);
  const sRows = [];
  [['Aug 6', '168000'], ['Aug 4', '490000'], ['Aug 5', '350000']].forEach(([l, v]) => {
    const tr = new El('tr');
    tr.appendChild(inputEl('series[label][]', l));
    tr.appendChild(inputEl('series[value][]', v));
    sBody.appendChild(tr); sRows.push(tr);
  });
  form.appendChild(seriesGroup);
  const svgViews = new El('svg');
  svgViews.setAttribute('data-chart', 'views');
  svgViews.setAttribute('data-trend', 'views');
  svgViews.viewBox = { baseVal: { width: 640, height: 180 } };
  const vLine = new El('polyline'); vLine.setAttribute('class', 'chart-line'); svgViews.appendChild(vLine);
  const vArea = new El('polygon'); vArea.setAttribute('class', 'chart-area'); svgViews.appendChild(vArea);
  editor.appendChild(svgViews);
  loadApp(doc);
  fireInput(sRows[0].querySelectorAll('input')[1]);
  const maxDots = svgViews.querySelectorAll('circle.chart-point-drag');
  const maxDot = maxDots.find((c) => c.getAttribute('data-i') === '1');
  maxDot.dispatchEvent(makeEvent('pointerdown', { target: maxDot, clientX: 8, clientY: 37, pointerId: 1 }));
  maxDot.dispatchEvent(makeEvent('pointermove', { target: maxDot, clientX: 8, clientY: 50, pointerId: 1 }));
  maxDot.dispatchEvent(makeEvent('pointermove', { target: maxDot, clientX: 8, clientY: 70, pointerId: 1 }));
  // Mid-drag (before pointerup): the value tracks the FROZEN scale —
  // 372,000 at vb y 63, not the 337,029 the per-move recompute gave.
  const midVals = sRows.map((tr) => tr.querySelectorAll('input')[1].value);
  check('r46-js: a second move on the unique-max dot still uses the drag-start scale (value tracks the finger)',
    midVals[0] === '168000' && midVals[1] === '372000' && midVals[2] === '350000',
    'got ' + midVals.join(','));
  check('r46-js: the dragged max dot follows the finger mid-drag',
    maxDot.getAttribute('cy') === '63.0',
    'cy=' + maxDot.getAttribute('cy'));
  // The line's other vertices never move mid-drag (the old recompute
  // climbed them off their dots: Aug 6 114.0 -> 109.6, Aug 5 68.5 ->
  // 59.4 on the second move). Points are in date order: Aug 4
  // (dragged, at the finger) first, then Aug 5, Aug 6.
  check('r46-js: the line vertices of the untouched dots stay put during a max-dot drag',
    vLine.getAttribute('points') === '8.0,63.0 292.5,68.5 577.0,114.0',
    'points=' + vLine.getAttribute('points'));
  maxDot.dispatchEvent(makeEvent('pointerup', { target: maxDot, pointerId: 1 }));
  const settled = sRows.map((tr) => tr.querySelectorAll('input')[1].value);
  check('r46-js: release settles the max dot onto the frozen-scale value (no rescale)',
    settled[0] === '168000' && settled[1] === '372000' && settled[2] === '350000',
    'got ' + settled.join(','));
}

// ---- Test 27 (round 47): "+ Add point" on a trend table adds a DOT ----
// The user tapped "+ Add point" on the trend charts and no dot ever
// appeared — blank rows accumulated under Aug 10 while the chart
// stayed at 7 dots (phone recording 2026-12-05). The new row is now
// prefilled with the next date after the latest stored date (+1 day)
// + the latest value, so redrawChart plots it at once. A second tap
// chains to the next date.
{
  const doc = makeDocument();
  const editor = new El('div');
  editor.setAttribute('class', 'board-page editor-on');
  doc.body.appendChild(editor);
  const form = new El('form');
  form.setAttribute('id', 'editor-form');
  editor.appendChild(form);
  const seriesGroup = new El('table');
  seriesGroup.setAttribute('class', 'tbl dp-table dp-group');
  seriesGroup.setAttribute('data-kind', 'series');
  const sBody = new El('tbody'); seriesGroup.appendChild(sBody);
  const sRows = [];
  [['Aug 4', '12100'], ['Aug 5', '24300'], ['Aug 7', '10400'], ['Aug 10', '10200']].forEach(([l, v]) => {
    const tr = new El('tr');
    tr.appendChild(inputEl('series[label][]', l));
    tr.appendChild(inputEl('series[value][]', v));
    sBody.appendChild(tr); sRows.push(tr);
  });
  form.appendChild(seriesGroup);
  const addBtn = new El('button');
  addBtn.setAttribute('class', 'btn btn-ghost btn-sm dp-add');
  addBtn.setAttribute('data-table', 'series');
  addBtn.setAttribute('type', 'button');
  form.appendChild(addBtn);
  const svgViews = new El('svg');
  svgViews.setAttribute('data-chart', 'views');
  svgViews.setAttribute('data-trend', 'views');
  svgViews.viewBox = { baseVal: { width: 640, height: 180 } };
  const vLine = new El('polyline'); vLine.setAttribute('class', 'chart-line'); svgViews.appendChild(vLine);
  const vArea = new El('polygon'); vArea.setAttribute('class', 'chart-area'); svgViews.appendChild(vArea);
  editor.appendChild(svgViews);
  loadApp(doc);
  fireInput(sRows[0].querySelectorAll('input')[1]);
  const dotsBefore = svgViews.querySelectorAll('circle.chart-point-drag');
  addBtn.dispatchEvent(makeEvent('click', { target: addBtn }));
  const rowsAfter = sBody.querySelectorAll('tr');
  const last = rowsAfter[rowsAfter.length - 1].querySelectorAll('input');
  const dotsAfter = svgViews.querySelectorAll('circle.chart-point-drag');
  check('r47-js: trend "+ Add point" prefills the next date + last value and a dot appears at once',
    rowsAfter.length === 5 && last[0].value === 'Aug 11' && last[1].value === '10200'
    && dotsAfter.length === dotsBefore.length + 1
    && dotsAfter.some((c) => c.getAttribute('data-label') === 'Aug 11' && c.getAttribute('data-value') === '10200'
      && c.getAttribute('cx') === '577.0'),
    'rows=' + rowsAfter.length + ' last=' + last[0].value + '/' + last[1].value + ' dots=' + dotsAfter.length);
  // A second tap chains to the next date (Aug 12), still one dot each.
  addBtn.dispatchEvent(makeEvent('click', { target: addBtn }));
  const rows2 = sBody.querySelectorAll('tr');
  const last2 = rows2[rows2.length - 1].querySelectorAll('input');
  const dots2 = svgViews.querySelectorAll('circle.chart-point-drag');
  check('r47-js: a second "+ Add point" chains to the next date (Aug 12) with another dot',
    rows2.length === 6 && last2[0].value === 'Aug 12' && last2[1].value === '10200'
    && dots2.length === dotsAfter.length + 1,
    'rows=' + rows2.length + ' last=' + last2[0].value + '/' + last2[1].value + ' dots=' + dots2.length);
}

// ---- Round 19 JS tests ----
// Fixture: editor with a views chart svg + a per-series Total play
// chart svg + trend tables (Round 35: no pills — each series has its
// own chart above its table), traffic/search/location/children groups,
// gender/age/viewer-type groups, inspiration table, age-total readout.
function buildR19Editor() {
  const doc = makeDocument();
  const editor = new El('div');
  editor.setAttribute('class', 'board-page editor-on');
  doc.body.appendChild(editor);
  const form = new El('form');
  form.setAttribute('id', 'editor-form');
  editor.appendChild(form);
  const touched = new El('input');
  touched.setAttribute('type', 'hidden'); touched.setAttribute('name', 'touched'); touched.setAttribute('id', 'editor-touched');
  form.appendChild(touched);
  const svgViews = new El('svg');
  svgViews.setAttribute('data-chart', 'views');
  svgViews.setAttribute('data-trend', 'views');
  svgViews.viewBox = { baseVal: { width: 640, height: 180 } };
  const vLine = new El('polyline'); vLine.setAttribute('class', 'chart-line'); svgViews.appendChild(vLine);
  const vArea = new El('polygon'); vArea.setAttribute('class', 'chart-area'); svgViews.appendChild(vArea);
  const axes = [];
  for (let i = 0; i < 5; i++) { const t = new El('text'); t.setAttribute('class', 'chart-axis'); t.textContent = ''; svgViews.appendChild(t); axes.push(t); }
  for (let i = 0; i < 3; i++) {
    const c = new El('circle');
    c.setAttribute('class', 'chart-point chart-point-drag');
    c.setAttribute('data-i', String(i));
    svgViews.appendChild(c);
  }
  editor.appendChild(svgViews);
  // Round 35: the per-series Total play chart — the fixture mirrors
  // the real editor (one Chart::area per series above its table).
  const svgTp = new El('svg');
  svgTp.setAttribute('data-chart', 'views');
  svgTp.setAttribute('data-trend', 'total_play');
  svgTp.viewBox = { baseVal: { width: 640, height: 180 } };
  const tpLine = new El('polyline'); tpLine.setAttribute('class', 'chart-line'); svgTp.appendChild(tpLine);
  const tpArea = new El('polygon'); tpArea.setAttribute('class', 'chart-area'); svgTp.appendChild(tpArea);
  const tpAxes = [];
  // Round 48: total_play carries a 6th axis text — the 0 baseline
  // label (class chart-axis chart-zero) between the 3 grid labels and
  // the 2 x labels, exactly as Chart::area emits it.
  for (let i = 0; i < 6; i++) { const t = new El('text'); t.setAttribute('class', i === 3 ? 'chart-axis chart-zero' : 'chart-axis'); t.textContent = ''; svgTp.appendChild(t); tpAxes.push(t); }
  const tpZero = tpAxes[3];
  for (let i = 0; i < 3; i++) {
    const c = new El('circle');
    c.setAttribute('class', 'chart-point chart-point-drag');
    c.setAttribute('data-i', String(i));
    svgTp.appendChild(c);
  }
  editor.appendChild(svgTp);
  const mkTable = (kind, rows, n1, n2) => {
    const g = new El('table');
    g.setAttribute('class', 'tbl dp-table dp-group');
    g.setAttribute('data-kind', kind);
    g.setAttribute('data-names', kind + '[' + n1 + '][],' + kind + '[' + n2 + '][]');
    const body = new El('tbody'); g.appendChild(body);
    const trs = [];
    rows.forEach(([a, b]) => {
      const tr = new El('tr');
      tr.appendChild(inputEl(kind + '[' + n1 + '][]', a));
      tr.appendChild(inputEl(kind + '[' + n2 + '][]', b));
      const td = new El('td');
      const up = new El('button'); up.setAttribute('type', 'button'); up.setAttribute('class', 'row-up'); up.textContent = '↑'; td.appendChild(up);
      const dn = new El('button'); dn.setAttribute('type', 'button'); dn.setAttribute('class', 'row-down'); dn.textContent = '↓'; td.appendChild(dn);
      const del = new El('button'); del.setAttribute('type', 'button'); del.setAttribute('class', 'btn-icon dp-del'); del.textContent = '✕'; td.appendChild(del);
      tr.appendChild(td);
      body.appendChild(tr); trs.push(tr);
    });
    form.appendChild(g);
    return { g, trs };
  };
  const mkAud = (kind, rows) => {
    const card = new El('div'); card.setAttribute('class', 'bp-card'); form.appendChild(card);
    const g = new El('div');
    g.setAttribute('class', 'ed-rows dp-group');
    g.setAttribute('data-kind', kind);
    g.setAttribute('data-names', 'audience[' + kind + '][label][],audience[' + kind + '][pct][]');
    const rws = [];
    rows.forEach(([label, pct]) => {
      const row = new El('div'); row.setAttribute('class', 'ed-row');
      const del = new El('button'); del.setAttribute('type', 'button'); del.setAttribute('class', 'ed-del'); del.textContent = '✕'; row.appendChild(del);
      const up = new El('button'); up.setAttribute('type', 'button'); up.setAttribute('class', 'row-up'); up.textContent = '↑'; row.appendChild(up);
      const dn = new El('button'); dn.setAttribute('type', 'button'); dn.setAttribute('class', 'row-down'); dn.textContent = '↓'; row.appendChild(dn);
      row.appendChild(inputEl('audience[' + kind + '][label][]', label, 'in ed-label'));
      row.appendChild(inputEl('audience[' + kind + '][pct][]', pct, 'in ed-val'));
      const bar = new El('div'); bar.setAttribute('class', 'ed-bar');
      const fill = new El('div'); fill.setAttribute('class', 'ed-bar-fill'); bar.appendChild(fill);
      row.appendChild(bar);
      g.appendChild(row); rws.push(row);
    });
    const addBtn = new El('button');
    addBtn.setAttribute('class', 'btn btn-addrow dp-add'); addBtn.setAttribute('data-table', kind); addBtn.setAttribute('type', 'button');
    g.appendChild(addBtn);
    card.appendChild(g);
    return { card, g, rws, addBtn };
  };
  const series = mkTable('series', [['Aug 4', '490000'], ['Aug 5', '350000'], ['Aug 6', '168000']], 'label', 'value');
  const tp = mkTable('trend_total_play', [['Aug 4', '28.68'], ['Aug 5', '19.12'], ['Aug 6', '9.56']], 'label', 'value');
  const traffic = mkAud('traffic', [['For You', '4.4'], ['Search', '95.2'], ['Other', '0.3']]);
  const search = mkTable('search', [['love', '1.1'], ['romantic videos best romance', '6.6']], 'label', 'pct');
  const location = mkAud('location', [['Egypt', '8.6'], ['Other', '51.9'], ['United States', '5.8']]);
  // Children: three inputs per row (parent, label, pct).
  const childrenG = new El('table');
  childrenG.setAttribute('class', 'tbl dp-table dp-group');
  childrenG.setAttribute('data-kind', 'children');
  childrenG.setAttribute('data-names', 'children[parent][],children[label][],children[pct][]');
  const chBody = new El('tbody'); childrenG.appendChild(chBody);
  const chRows = [];
  [['United States', 'New York', '1.4'], ['United States', 'Other', '81.0'], ['United States', 'Austin', '8.0']].forEach(([p, l, v]) => {
    const tr = new El('tr');
    tr.appendChild(inputEl('children[parent][]', p));
    tr.appendChild(inputEl('children[label][]', l));
    tr.appendChild(inputEl('children[pct][]', v));
    chBody.appendChild(tr); chRows.push(tr);
  });
  form.appendChild(childrenG);
  const gender = mkAud('gender', [['Male', '37'], ['Female', '61'], ['Other', '2']]);
  const age = mkAud('age', [['18 - 24', '37'], ['25 - 34', '37'], ['35 - 44', '14'], ['45 - 54', '6'], ['55+', '6']]);
  const ageTotal = new El('div');
  ageTotal.setAttribute('class', 'small');
  ageTotal.setAttribute('data-age-total', '');
  ageTotal.textContent = 'Age total: —';
  form.appendChild(ageTotal);
  const vt = mkAud('viewer_type', [['New viewers', '83'], ['Returning viewers', '17'], ['Non-followers', '100'], ['Followers', '0']]);
  const insp = mkTable('inspiration', [['Post one', 'Lenny'], ['Post two', 'Dean']], 'title', 'author');
  return { doc, editor, form, svgViews, axes, svgTp, tpAxes, tpZero, tpLine, series, tp, traffic, search, location, childrenG, chRows, gender, age, ageTotal, vt, insp };
}
const r19Labels = (rows) => rows.map((r) => r.querySelectorAll('input')[0].value);
const r19Vals = (rows) => rows.map((r) => r.querySelectorAll('input')[1].value);

// Round 35: each series has its OWN chart above its table — typing
// in a trend table redraws THAT chart (per-kind axis format) and
// leaves the views chart untouched; dragging a dot on that chart
// edits the trend row, not the views row. (The pill switcher is gone.)
{
  const f = buildR19Editor();
  loadApp(f.doc);
  const viewsLineBefore = f.svgViews.querySelector('.chart-line').getAttribute('points');
  fireInput(f.tp.trs[0].querySelectorAll('input')[1]);
  check('r35-js: typing in the Total play table redraws its own chart with the 28.68/19.12/9.56 axis',
    f.tpAxes[0].textContent === '28.68' && f.tpAxes[1].textContent === '19.12' && f.tpAxes[2].textContent === '9.56',
    'axes=' + f.tpAxes.slice(0, 3).map((a) => a.textContent).join(','));
  check('r35-js: the Total play chart plots its own series (28.68 first, 9.56 last)',
    f.tpLine.getAttribute('points') === '8.0,16.0 292.5,62.7 577.0,109.3',
    'points=' + f.tpLine.getAttribute('points'));
  check('r48-js: the Total play 0 baseline label reads 0.00 and the views chart has no zero label',
    f.tpZero.textContent === '0.00' && !f.svgViews.querySelector('text.chart-zero'),
    'tpZero=' + f.tpZero.textContent);
  check('r35-js: editing the Total play table leaves the views chart untouched',
    f.svgViews.querySelector('.chart-line').getAttribute('points') === viewsLineBefore,
    'views points=' + f.svgViews.querySelector('.chart-line').getAttribute('points'));
  const dots = f.svgTp.querySelectorAll('circle.chart-point-drag');
  const dot0 = dots.find((c) => c.getAttribute('data-i') === '0');
  dot0.dispatchEvent(makeEvent('pointerdown', { target: dot0, clientX: 8, clientY: 18, pointerId: 1 }));
  dot0.dispatchEvent(makeEvent('pointermove', { target: dot0, clientX: 8, clientY: 30, pointerId: 1 }));
  dot0.dispatchEvent(makeEvent('pointerup', { target: dot0, pointerId: 1 }));
  check('r35-js: dragging a dot on the Total play chart edits the trend row, not the views row',
    // Round 43: the drag snaps to the series' own step — total play
    // is 2-decimal (28.68), so the dragged value is 26.43, not the
    // old integer-rounded 26 (which destroyed the stored precision).
    f.tp.trs[0].querySelectorAll('input')[1].value === '26.43'
    && f.series.trs[0].querySelectorAll('input')[1].value === '490000',
    'trend=' + f.tp.trs[0].querySelectorAll('input')[1].value + ' views=' + f.series.trs[0].querySelectorAll('input')[1].value);
}

// Auto-sort on COMMIT (blur/Enter), never while typing — Traffic,
// Search, Locations (Other pinned last), cities (Other pinned last).
{
  const f = buildR19Editor();
  loadApp(f.doc);
  const typeInto = (el, text) => { el.value = ''; for (const ch of text) { el.value += ch; fireInput(el); } };
  const domRows = (g) => [...g.querySelectorAll('.ed-row')];
  const domTrs = (g) => [...g.querySelectorAll('tbody tr')];
  // Traffic: For You 4.4 -> 99 while typing must NOT move yet.
  const fyVal = f.traffic.rws[0].querySelectorAll('input')[1];
  typeInto(fyVal, '99');
  check('r19-js: Traffic does NOT re-sort while typing',
    r19Labels(domRows(f.traffic.g)).join(',') === 'For You,Search,Other');
  fyVal.dispatchEvent(makeEvent('focusout', { target: fyVal }));
  check('r19-js: Traffic re-sorts biggest-first on blur (For You 99 moves to top)',
    r19Labels(domRows(f.traffic.g)).join(',') === 'For You,Search,Other'
    && r19Vals(domRows(f.traffic.g)).join(',') === '99,95.2,0.3',
    'labels=' + r19Labels(domRows(f.traffic.g)).join(',') + ' vals=' + r19Vals(domRows(f.traffic.g)).join(','));
  // Search: love 1.1 -> 7 moves above "romantic videos best romance".
  const loveVal = f.search.trs[0].querySelectorAll('input')[1];
  typeInto(loveVal, '7');
  loveVal.dispatchEvent(makeEvent('focusout', { target: loveVal }));
  check('r19-js: Search re-sorts biggest-first on blur',
    r19Labels(domTrs(f.search.g)).join(',') === 'love,romantic videos best romance',
    'labels=' + r19Labels(domTrs(f.search.g)).join(','));
  // Locations: United States 5.8 -> 60 moves up, Other 51.9 stays last.
  const usVal = f.location.rws[2].querySelectorAll('input')[1];
  typeInto(usVal, '60');
  usVal.dispatchEvent(makeEvent('focusout', { target: usVal }));
  check('r19-js: Locations re-sort biggest-first on blur with Other pinned last',
    r19Labels(domRows(f.location.g)).join(',') === 'United States,Egypt,Other',
    'labels=' + r19Labels(domRows(f.location.g)).join(','));
  // Cities: New York 1.4 -> 9 moves above Austin, Other 81.0 stays last.
  const nyVal = f.chRows[0].querySelectorAll('input')[2];
  typeInto(nyVal, '9');
  nyVal.dispatchEvent(makeEvent('focusout', { target: nyVal }));
  check('r19-js: cities re-sort within their country on blur with Other pinned last',
    domTrs(f.childrenG).map((r) => r.querySelectorAll('input')[1].value).join(',') === 'New York,Austin,Other',
    'cities=' + domTrs(f.childrenG).map((r) => r.querySelectorAll('input')[1].value).join(','));
}

// Gender + Age NEVER auto-sort (fixed default order, manual only).
{
  const f = buildR19Editor();
  loadApp(f.doc);
  const typeInto = (el, text) => { el.value = ''; for (const ch of text) { el.value += ch; fireInput(el); } };
  const feVal = f.gender.rws[1].querySelectorAll('input')[1];
  typeInto(feVal, '90');
  feVal.dispatchEvent(makeEvent('focusout', { target: feVal }));
  check('r19-js: Gender does NOT auto-sort (Female 90 stays second)',
    f.gender.g.querySelectorAll('.ed-row').map((r) => r.querySelectorAll('input')[0].value).join(',') === 'Male,Female,Other');
  const ageVal = f.age.rws[1].querySelectorAll('input')[1];
  typeInto(ageVal, '50');
  ageVal.dispatchEvent(makeEvent('focusout', { target: ageVal }));
  check('r19-js: Age does NOT auto-sort (25-34 at 50% stays second)',
    f.age.g.querySelectorAll('.ed-row').map((r) => r.querySelectorAll('input')[0].value).join(',') === '18 - 24,25 - 34,35 - 44,45 - 54,55+');
}

// Manual reorder (↑/↓) moves rows and survives in DOM order; Gender
// Other is pinned last even when moved up.
{
  const f = buildR19Editor();
  loadApp(f.doc);
  const upFemale = f.gender.rws[1].querySelector('.row-up');
  upFemale.click();
  check('r19-js: ↑ moves Female above Male',
    f.gender.g.querySelectorAll('.ed-row').map((r) => r.querySelectorAll('input')[0].value).join(',') === 'Female,Male,Other');
  const otherRow = f.gender.g.querySelectorAll('.ed-row')[2];
  otherRow.querySelector('.row-up').click();
  check('r19-js: Gender Other cannot be moved above Male/Female (pinned last)',
    f.gender.g.querySelectorAll('.ed-row').map((r) => r.querySelectorAll('input')[0].value).join(',') === 'Female,Male,Other');
  const inspUp = f.insp.trs[1].querySelector('.row-up');
  inspUp.click();
  check('r19-js: ↑ re-ranks the Inspiration list',
    f.insp.g.querySelectorAll('tbody tr').map((r) => r.querySelectorAll('input')[0].value).join(',') === 'Post two,Post one');
  const sUp = f.series.trs[1].querySelector('.row-up');
  sUp.click();
  check('r19-js: ↑ reorders series points',
    f.series.g.querySelectorAll('tbody tr').map((r) => r.querySelectorAll('input')[0].value).join(',') === 'Aug 5,Aug 4,Aug 6');
}

// Auto-complement on COMMIT (never mid-typing): viewer-type pairs,
// gender 3-way (Other = remainder; editing Other adjusts Female),
// clamp 0–100.
{
  const f = buildR19Editor();
  loadApp(f.doc);
  const typeInto = (el, text) => { el.value = ''; for (const ch of text) { el.value += ch; fireInput(el); } };
  const vtVals = () => f.vt.g.querySelectorAll('.ed-row').map((r) => r.querySelectorAll('input')[1].value);
  const gVals = () => f.gender.g.querySelectorAll('.ed-row').map((r) => r.querySelectorAll('input')[1].value);
  const newVal = f.vt.rws[0].querySelectorAll('input')[1];
  typeInto(newVal, '50');
  check('r19-js: viewer-type complement does NOT fire mid-typing',
    vtVals().join(',') === '50,17,100,0', 'vt=' + vtVals().join(','));
  newVal.dispatchEvent(makeEvent('focusout', { target: newVal }));
  check('r19-js: New 50 sets Returning to 50 on blur',
    vtVals().join(',') === '50,50,100,0', 'vt=' + vtVals().join(','));
  const folVal = f.vt.rws[3].querySelectorAll('input')[1];
  typeInto(folVal, '120');
  folVal.dispatchEvent(makeEvent('focusout', { target: folVal }));
  check('r19-js: Followers 120 clamps to 100 and Non-followers to 0',
    vtVals().join(',') === '50,50,0,100', 'vt=' + vtVals().join(','));
  const maleVal = f.gender.rws[0].querySelectorAll('input')[1];
  const feVal = f.gender.rws[1].querySelectorAll('input')[1];
  typeInto(maleVal, '60');
  maleVal.dispatchEvent(makeEvent('focusout', { target: maleVal }));
  typeInto(feVal, '10');
  feVal.dispatchEvent(makeEvent('focusout', { target: feVal }));
  check('r19-js: Male 60 + Female 10 sets Other to the remainder 30',
    gVals().join(',') === '60,10,30', 'gender=' + gVals().join(','));
  const otherVal = f.gender.rws[2].querySelectorAll('input')[1];
  typeInto(otherVal, '5');
  otherVal.dispatchEvent(makeEvent('focusout', { target: otherVal }));
  check('fix206-js: Other auto remainder — editing Other does not adjust Female (60,10,30)',
    gVals().join(',') === '60,10,30', 'gender=' + gVals().join(','));
}

// Age live running total: 100% at load, hint when off, "—" when empty.
{
  const f = buildR19Editor();
  loadApp(f.doc);
  check('r19-js: Age total reads 100% at load (37+37+14+6+6)',
    f.ageTotal.textContent === 'Age total: 100%', 'got ' + JSON.stringify(f.ageTotal.textContent));

// Round 20 (loop test 19): in a REAL browser a click/tap into the next
// field fires pointerdown BEFORE focusout on the field being left — the
// editor's focusout handler bailed out on `pointerDown` (and on blur
// into a row button) BEFORE the auto-complement, so the partner value
// never moved and the field itself was never clamped. The harness only
// ever dispatched bare focusout events, which is why round 19's own
// tests passed while the live loop test failed (New 60 left Returning
// at 20, Male 60 + Female 10 left Other at 2, Followers 20 left
// Non-followers at 90, New viewers kept 150). A re-added Likes point
// with a smaller time stayed appended last for the same reason: the
// blur-sort was dropped instead of deferred.
{
  const f = buildR19Editor();
  loadApp(f.doc);
  const typeInto = (el, text) => { el.value = ''; for (const ch of text) { el.value += ch; fireInput(el); } };
  const vtVals = () => f.vt.g.querySelectorAll('.ed-row').map((r) => r.querySelectorAll('input')[1].value);
  const gVals = () => f.gender.g.querySelectorAll('.ed-row').map((r) => r.querySelectorAll('input')[1].value);
  // A click-commit, as a real browser delivers it: pointerdown on the
  // next field, then focusout on the edited one, then pointerup.
  const clickCommit = (el, nextEl) => {
    if (nextEl) nextEl.dispatchEvent(makeEvent('pointerdown', { target: nextEl }));
    el.dispatchEvent(makeEvent('focusout', { target: el, relatedTarget: nextEl || null }));
    if (nextEl) nextEl.dispatchEvent(makeEvent('pointerup', { target: nextEl }));
  };
  const newVal = f.vt.rws[0].querySelectorAll('input')[1];
  const retVal = f.vt.rws[1].querySelectorAll('input')[1];
  typeInto(newVal, '60');
  clickCommit(newVal, retVal);
  check('r20-js: click-commit New 60 still sets Returning to 40',
    vtVals().join(',') === '60,40,100,0', 'vt=' + vtVals().join(','));
  const folVal = f.vt.rws[3].querySelectorAll('input')[1];
  const nfVal = f.vt.rws[2].querySelectorAll('input')[1];
  typeInto(folVal, '20');
  clickCommit(folVal, nfVal);
  check('r20-js: click-commit Followers 20 still sets Non-followers to 80',
    vtVals().join(',') === '60,40,80,20', 'vt=' + vtVals().join(','));
  const maleVal = f.gender.rws[0].querySelectorAll('input')[1];
  const feVal = f.gender.rws[1].querySelectorAll('input')[1];
  typeInto(maleVal, '60');
  clickCommit(maleVal, feVal);
  typeInto(feVal, '10');
  clickCommit(feVal, maleVal);
  check('r20-js: click-commit Male 60 + Female 10 still sets Other to 30',
    gVals().join(',') === '60,10,30', 'gender=' + gVals().join(','));
  typeInto(newVal, '150');
  clickCommit(newVal, retVal);
  check('r20-js: click-commit clamps New viewers 150 to 100 (field, not just bar)',
    vtVals().join(',') === '100,0,80,20', 'vt=' + vtVals().join(','));
  // A change-only commit (paste/automation path: value set, change
  // fires, no focusout) must complement too.
  typeInto(newVal, '60');
  newVal.dispatchEvent(makeEvent('change', { target: newVal }));
  check('r20-js: change-only commit New 60 sets Returning to 40',
    vtVals().join(',') === '60,40,80,20', 'vt=' + vtVals().join(','));
  // Clamping applies to every audience % field, not just the pairs.
  const ageVal = f.age.rws[1].querySelectorAll('input')[1];
  typeInto(ageVal, '150');
  clickCommit(ageVal, f.age.rws[0].querySelectorAll('input')[1]);
  check('r20-js: click-commit clamps an Age bucket 150 to 100',
    f.age.g.querySelectorAll('.ed-row').map((r) => r.querySelectorAll('input')[1].value).join(',') === '37,100,14,6,6',
    'age=' + f.age.g.querySelectorAll('.ed-row').map((r) => r.querySelectorAll('input')[1].value).join(','));
}

// Round 20 (loop test 19): a re-added curve point with a smaller time
// must land in time order — the blur-sort was dropped when a pointer
// was down, so the point sat appended last until a manual ↑ fixed it.
// The sort is now DEFERRED, not dropped: it runs on the next blur out
// of the row (round 15 pins that a click itself must never sort —
// re-appending rows during a click drops focus to <body>).
{
  const doc = makeDocument();
  const editor = new El('div');
  editor.setAttribute('class', 'board-page editor-on');
  doc.body.appendChild(editor);
  const form = new El('form');
  form.setAttribute('id', 'editor-form');
  editor.appendChild(form);
  form.appendChild(inputEl('metrics[video_duration_s]', '47.97'));
  const g = new El('table');
  g.setAttribute('class', 'tbl dp-table dp-group');
  g.setAttribute('data-kind', 'likes_series');
  g.setAttribute('data-names', 'likes_series[t][],likes_series[pct][]');
  const body = new El('tbody'); g.appendChild(body);
  const mkRow = (t, p) => {
    const tr = new El('tr');
    tr.appendChild(inputEl('likes_series[t][]', t));
    tr.appendChild(inputEl('likes_series[pct][]', p));
    const td = new El('td');
    const up = new El('button'); up.setAttribute('type', 'button'); up.setAttribute('class', 'row-up'); up.textContent = '↑'; td.appendChild(up);
    const dn = new El('button'); dn.setAttribute('type', 'button'); dn.setAttribute('class', 'row-down'); dn.textContent = '↓'; td.appendChild(dn);
    const del = new El('button'); del.setAttribute('type', 'button'); del.setAttribute('class', 'btn-icon dp-del'); del.textContent = '✕'; td.appendChild(del);
    tr.appendChild(td);
    body.appendChild(tr);
    return tr;
  };
  mkRow('0:00', '82'); mkRow('0:02', '8'); mkRow('0:48', '0');
  form.appendChild(g);
  const addBtn = new El('button');
  addBtn.setAttribute('class', 'btn btn-addrow dp-add');
  addBtn.setAttribute('data-table', 'likes_series');
  addBtn.setAttribute('type', 'button');
  form.appendChild(addBtn);
  loadApp(doc);
  const times = () => [...g.querySelectorAll('tbody tr')].map((r) => r.querySelectorAll('input')[0].value);
  addBtn.click();
  const rows = [...g.querySelectorAll('tbody tr')];
  const newRow = rows[rows.length - 1];
  const tIn = newRow.querySelectorAll('input')[0];
  const pIn = newRow.querySelectorAll('input')[1];
  tIn.value = '0:01'; tIn.dispatchEvent(makeEvent('input', { target: tIn }));
  pIn.value = '50'; pIn.dispatchEvent(makeEvent('input', { target: pIn }));
  // Click-commit into another row's time input: pointerdown first,
  // so the blur-sort is skipped — the sort must be deferred, not lost.
  const firstTime = rows[0].querySelectorAll('input')[0];
  firstTime.dispatchEvent(makeEvent('pointerdown', { target: firstTime }));
  tIn.dispatchEvent(makeEvent('focusout', { target: tIn, relatedTarget: firstTime }));
  firstTime.dispatchEvent(makeEvent('pointerup', { target: firstTime }));
  check('r20-js: a click-committed Likes point waits for the deferred sort (still last before the click lands)',
    times().join(',') === '0:00,0:02,0:48,0:01', 'times=' + times().join(','));
  // The click itself never sorts (round 15: focus must survive it).
  firstTime.dispatchEvent(makeEvent('click', { target: firstTime }));
  check('r20-js: the click itself never sorts (rows stay put under the pointer)',
    times().join(',') === '0:00,0:02,0:48,0:01', 'times=' + times().join(','));
  // The deferred sort runs on the next blur out of the row.
  const secondTime = rows[1].querySelectorAll('input')[0];
  firstTime.dispatchEvent(makeEvent('focusout', { target: firstTime, relatedTarget: secondTime }));
  check('r20-js: the next blur out of the row flushes the deferred sort (0:01 lands second)',
    times().join(',') === '0:00,0:01,0:02,0:48', 'times=' + times().join(','));
}
  const ageVal = f.age.rws[1].querySelectorAll('input')[1];
  ageVal.value = '50';
  fireInput(ageVal);
  check('r19-js: Age total updates live while typing (113% + hint)',
    f.ageTotal.textContent === 'Age total: 113% — should total 100%', 'got ' + JSON.stringify(f.ageTotal.textContent));
  f.age.rws.forEach((r) => { r.querySelectorAll('input')[1].value = ''; fireInput(r.querySelectorAll('input')[1]); });
  check('r19-js: Age total shows — when every bucket is empty',
    f.ageTotal.textContent === 'Age total: —', 'got ' + JSON.stringify(f.ageTotal.textContent));
}

// Create form: complement + reorder + age total work in #pane-form too.
{
  const doc = makeDocument();
  const pane = new El('div');
  pane.setAttribute('id', 'pane-form');
  doc.body.appendChild(pane);
  const mkAud = (kind, rows) => {
    const g = new El('div');
    g.setAttribute('class', 'ed-rows dp-group');
    g.setAttribute('data-kind', kind);
    g.setAttribute('data-names', 'audience[' + kind + '][label][],audience[' + kind + '][pct][]');
    const rws = [];
    rows.forEach(([label, pct]) => {
      const row = new El('div'); row.setAttribute('class', 'ed-row');
      const del = new El('button'); del.setAttribute('type', 'button'); del.setAttribute('class', 'ed-del'); del.textContent = '✕'; row.appendChild(del);
      const up = new El('button'); up.setAttribute('type', 'button'); up.setAttribute('class', 'row-up'); up.textContent = '↑'; row.appendChild(up);
      const dn = new El('button'); dn.setAttribute('type', 'button'); dn.setAttribute('class', 'row-down'); dn.textContent = '↓'; row.appendChild(dn);
      row.appendChild(inputEl('audience[' + kind + '][label][]', label, 'in ed-label'));
      row.appendChild(inputEl('audience[' + kind + '][pct][]', pct, 'in ed-val'));
      const bar = new El('div'); bar.setAttribute('class', 'ed-bar');
      const fill = new El('div'); fill.setAttribute('class', 'ed-bar-fill'); bar.appendChild(fill);
      row.appendChild(bar);
      g.appendChild(row); rws.push(row);
    });
    const addBtn = new El('button');
    addBtn.setAttribute('class', 'btn btn-addrow dp-add'); addBtn.setAttribute('data-table', kind); addBtn.setAttribute('type', 'button');
    g.appendChild(addBtn);
    pane.appendChild(g);
    return { g, rws };
  };
  const vt = mkAud('viewer_type', [['New viewers', '83'], ['Returning viewers', '17'], ['Non-followers', '100'], ['Followers', '0']]);
  const gender = mkAud('gender', [['Male', '37'], ['Female', '61'], ['Other', '2']]);
  const age = mkAud('age', [['18 - 24', '37'], ['25 - 34', '37'], ['35 - 44', '14'], ['45 - 54', '6'], ['55+', '6']]);
  const ageTotal = new El('div');
  ageTotal.setAttribute('class', 'small');
  ageTotal.setAttribute('data-age-total', '');
  ageTotal.textContent = 'Age total: —';
  pane.appendChild(ageTotal);
  loadApp(doc);
  const typeInto = (el, text) => { el.value = ''; for (const ch of text) { el.value += ch; fireInput(el); } };
  const newVal = vt.rws[0].querySelectorAll('input')[1];
  typeInto(newVal, '60');
  newVal.dispatchEvent(makeEvent('focusout', { target: newVal }));
  check('r19-js: create form New 60 sets Returning to 40 on blur',
    vt.g.querySelectorAll('.ed-row').map((r) => r.querySelectorAll('input')[1].value).join(',') === '60,40,100,0');
  const maleVal = gender.rws[0].querySelectorAll('input')[1];
  typeInto(maleVal, '60');
  maleVal.dispatchEvent(makeEvent('focusout', { target: maleVal }));
  check('r19-js: create form Male 60 sets Other to the remainder (100-60-61 clamped to 0)',
    gender.g.querySelectorAll('.ed-row').map((r) => r.querySelectorAll('input')[1].value).join(',') === '60,61,0');
  const upFemale = gender.rws[1].querySelector('.row-up');
  upFemale.click();
  check('r19-js: create form ↑ moves Female above Male',
    gender.g.querySelectorAll('.ed-row').map((r) => r.querySelectorAll('input')[0].value).join(',') === 'Female,Male,Other');
  check('r19-js: create form Age total reads 100% at load',
    ageTotal.textContent === 'Age total: 100%', 'got ' + JSON.stringify(ageTotal.textContent));
}

// Round 19 (loop test 18): the review player ending re-shows the
// thumbnail cover, so the final scene never sits there until replay.
{
  const doc = makeDocument();
  const review = new El('div');
  review.setAttribute('id', 'fetch-review');
  review.setAttribute('class', 'card');
  const banner = new El('div');
  banner.setAttribute('id', 'fetch-banner');
  banner.textContent = 'Public video details imported. Playable video ready.';
  review.appendChild(banner);
  const wrap = new El('div');
  wrap.setAttribute('id', 'review-video-wrap');
  wrap.classList.add('review-video-wrap');
  const video = new El('video');
  video.setAttribute('id', 'review-video');
  video.setAttribute('data-scrub-video', '');
  video.setAttribute('src', '/storage/uploads/video_0-abcdef123456.mp4');
  video.duration = 47.97;
  wrap.appendChild(video);
  const thumb = new El('img');
  thumb.setAttribute('id', 'review-video-thumb');
  thumb.setAttribute('class', 'review-video-thumb');
  thumb.setAttribute('src', '/storage/uploads/demo.png');
  wrap.appendChild(thumb);
  const btn = new El('button');
  btn.setAttribute('id', 'review-video-play');
  btn.setAttribute('aria-label', 'Play video');
  btn.textContent = '▶';
  wrap.appendChild(btn);
  review.appendChild(wrap);
  doc.body.appendChild(review);
  loadApp(doc);
  video.currentTime = 47.97;
  video.paused = true;
  thumb.hidden = true;
  video.dispatchEvent(makeEvent('ended', { target: video }));
  check('r19-js: review video ending resets the clock AND re-shows the thumbnail cover',
    video.currentTime < 0.05 && thumb.hidden === false,
    't=' + video.currentTime + ' thumb.hidden=' + thumb.hidden);
  video.dispatchEvent(makeEvent('playing', { target: video }));
  check('r19-js: replay hides the thumbnail cover again',
    thumb.hidden === true, 'hidden=' + thumb.hidden);
}

// ---- Round 35: no pill switcher — #editor-tile keeps the
// server-rendered ?tile= value through the edit session (nothing in
// JS rewrites it); the post-save view still shows that tile's chart
// via the server redirect.
{
  const f = buildR19Editor();
  const tileInput = new El('input');
  tileInput.setAttribute('type', 'hidden');
  tileInput.setAttribute('id', 'editor-tile');
  tileInput.setAttribute('name', 'tile');
  tileInput.value = 'total_play';
  f.form.appendChild(tileInput);
  loadApp(f.doc);
  check('r35-js: editor tile input keeps the server ?tile= value (no pill handler rewrites it)',
    tileInput.value === 'total_play', 'got ' + tileInput.value);
}

// Grouped city drill-down (.city-group > .city-row): add city under a
// country, rename a country re-parents its cities, add a country
// group, delete a city, commit-sort within each group (Other last).
function buildCityGroupsEditor() {
  const doc = makeDocument();
  const editor = new El('div');
  editor.setAttribute('class', 'board-page editor-on');
  doc.body.appendChild(editor);
  const form = new El('form');
  form.setAttribute('id', 'editor-form');
  editor.appendChild(form);
  const wrap = new El('div');
  wrap.setAttribute('class', 'city-groups dp-group');
  wrap.setAttribute('data-kind', 'children');
  wrap.setAttribute('data-names', 'children[parent][],children[label][],children[pct][]');
  form.appendChild(wrap);
  const mkGroup = (parent, cities) => {
    const grp = new El('div');
    grp.setAttribute('class', 'city-group');
    const head = new El('div');
    head.setAttribute('class', 'city-group-head');
    const p = new El('input');
    p.setAttribute('class', 'in city-parent');
    p.value = parent;
    head.appendChild(p);
    const add = new El('button');
    add.setAttribute('type', 'button');
    add.setAttribute('class', 'btn btn-ghost btn-sm city-add');
    add.textContent = '+ Add city';
    head.appendChild(add);
    grp.appendChild(head);
    const rows = [];
    cities.forEach(([label, pct]) => {
      const row = new El('div');
      row.setAttribute('class', 'city-row');
      const h = inputEl('children[parent][]', parent, 'city-parent-hidden');
      h.setAttribute('type', 'hidden');
      row.appendChild(h);
      row.appendChild(inputEl('children[label][]', label));
      row.appendChild(inputEl('children[pct][]', pct));
      const del = new El('button');
      del.setAttribute('type', 'button');
      del.setAttribute('class', 'city-del');
      del.textContent = '✕';
      row.appendChild(del);
      grp.appendChild(row);
      rows.push(row);
    });
    wrap.appendChild(grp);
    return { grp, head, parentInput: p, addBtn: add, rows };
  };
  const us = mkGroup('United States', [['New York', '1.4'], ['Other', '81.0'], ['Austin', '8.0']]);
  const eg = mkGroup('Egypt', [['Cairo', '8.6']]);
  const addGroupBtn = new El('button');
  addGroupBtn.setAttribute('type', 'button');
  addGroupBtn.setAttribute('class', 'btn btn-ghost btn-sm');
  addGroupBtn.setAttribute('data-city-add-group', '');
  addGroupBtn.textContent = '+ Add country';
  wrap.appendChild(addGroupBtn);
  return { doc, editor, form, wrap, us, eg, addGroupBtn };
}
{
  const f = buildCityGroupsEditor();
  loadApp(f.doc);
  // Rename the country: every hidden parent in the group follows.
  f.us.parentInput.value = 'USA';
  fireInput(f.us.parentInput);
  check('r19-polish-js: renaming a country re-parents its cities',
    f.us.rows.every((r) => r.querySelectorAll('input')[0].value === 'USA')
    && f.eg.rows[0].querySelectorAll('input')[0].value === 'Egypt',
    'us=' + f.us.rows.map((r) => r.querySelectorAll('input')[0].value).join(','));
  // Add a city under the renamed country: hidden parent is the new name.
  f.us.addBtn.click();
  const usRows = f.us.grp.querySelectorAll('.city-row');
  check('r19-polish-js: + Add city appends a blank row under the right country',
    usRows.length === 4 && usRows[3].querySelectorAll('input')[0].value === 'USA'
    && usRows[3].querySelectorAll('input')[1].value === ''
    && usRows[3].querySelectorAll('input')[2].value === '',
    'rows=' + usRows.length + ' parent=' + usRows[3].querySelectorAll('input')[0].value);
  // Delete a city: the row goes away.
  usRows[0].querySelector('.city-del').click();
  check('r19-polish-js: deleting a city removes its row',
    f.us.grp.querySelectorAll('.city-row').length === 3);
  // Add a country group: a fresh group with one blank city row.
  f.addGroupBtn.click();
  const groups = f.wrap.querySelectorAll('.city-group');
  check('r19-polish-js: + Add country adds a group with one blank city row',
    groups.length === 3 && groups[2].querySelectorAll('.city-row').length === 1
    && groups[2].querySelectorAll('input')[0].value === '',
    'groups=' + groups.length);
}
{
  // Commit-sort within a group: biggest first, Other last however big.
  const f = buildCityGroupsEditor();
  loadApp(f.doc);
  const austinPct = f.us.rows[2].querySelectorAll('input')[2];
  austinPct.dispatchEvent(makeEvent('focusout', { target: austinPct }));
  const labels = [...f.us.grp.querySelectorAll('.city-row')]
    .map((r) => r.querySelectorAll('input')[1].value);
  check('r19-polish-js: cities sort biggest-first with Other last inside their country',
    labels.join(',') === 'Austin,New York,Other', 'got ' + labels.join(','));
  // The other country's rows are untouched by the sort.
  check('r19-polish-js: sorting one country leaves the other alone',
    [...f.eg.grp.querySelectorAll('.city-row')]
      .map((r) => r.querySelectorAll('input')[1].value).join(',') === 'Cairo');
}

// Round 35: a chart's dots edit its own series — the svg whose
// data-trend is total_play (the per-series chart above that table)
// drags the trend rows, not the views rows, with no switcher tap.
{
  const f = buildR19Editor();
  f.svgViews.setAttribute('data-trend', 'total_play');
  loadApp(f.doc);
  const dots = f.svgViews.querySelectorAll('circle.chart-point-drag');
  const dot0 = dots.find((c) => c.getAttribute('data-i') === '0');
  dot0.dispatchEvent(makeEvent('pointerdown', { target: dot0, clientX: 8, clientY: 18, pointerId: 1 }));
  dot0.dispatchEvent(makeEvent('pointermove', { target: dot0, clientX: 8, clientY: 30, pointerId: 1 }));
  dot0.dispatchEvent(makeEvent('pointerup', { target: dot0, pointerId: 1 }));
  check('r35-js: a Total play chart drags the trend row, not views, with no switcher tap',
    f.tp.trs[0].querySelectorAll('input')[1].value !== '28.68'
    && f.series.trs[0].querySelectorAll('input')[1].value === '490000',
    'trend=' + f.tp.trs[0].querySelectorAll('input')[1].value + ' views=' + f.series.trs[0].querySelectorAll('input')[1].value);
}

// ---- Zero-bug loop round 21 (loop test 20): the deferred sort never
// flushed on a phone. Every tap-commit fires pointerdown BEFORE the
// focusout, and round 20's blanket pointerDown guard deferred the sort
// on EVERY tap — flushPendingSorts only runs at the end of a
// guard-passing focusout, which never happens on a touch device. A
// re-added Likes point (1s/50%) sat appended last after two
// tap-commits. The sort must run as soon as the tap lands OUTSIDE the
// group being sorted (re-ordering those rows cannot move the tap), and
// a tap that lands on blank space / a focusin must flush it too.
// The round-15 pins still hold: a blur into the same row, a blur
// while the tap target is inside the group, and a click itself must
// never sort.
{
  const mkLikes = () => {
    const doc = makeDocument();
    const editor = new El('div');
    editor.setAttribute('class', 'board-page editor-on');
    doc.body.appendChild(editor);
    const form = new El('form');
    form.setAttribute('id', 'editor-form');
    editor.appendChild(form);
    const durIn = inputEl('metrics[video_duration_s]', '47.97');
    form.appendChild(durIn);
    const g = new El('table');
    g.setAttribute('class', 'tbl dp-table dp-group');
    g.setAttribute('data-kind', 'likes_series');
    g.setAttribute('data-names', 'likes_series[t][],likes_series[pct][]');
    const body = new El('tbody'); g.appendChild(body);
    const mkRow = (t, p) => {
      const tr = new El('tr');
      tr.appendChild(inputEl('likes_series[t][]', t));
      tr.appendChild(inputEl('likes_series[pct][]', p));
      const td = new El('td');
      const up = new El('button'); up.setAttribute('type', 'button'); up.setAttribute('class', 'row-up'); up.textContent = '↑'; td.appendChild(up);
      const dn = new El('button'); dn.setAttribute('type', 'button'); dn.setAttribute('class', 'row-down'); dn.textContent = '↓'; td.appendChild(dn);
      const del = new El('button'); del.setAttribute('type', 'button'); del.setAttribute('class', 'btn-icon dp-del'); del.textContent = '✕'; td.appendChild(del);
      tr.appendChild(td);
      body.appendChild(tr);
      return tr;
    };
    mkRow('0:00', '82'); mkRow('0:02', '8'); mkRow('0:48', '0');
    form.appendChild(g);
    const addBtn = new El('button');
    addBtn.setAttribute('class', 'btn btn-addrow dp-add');
    addBtn.setAttribute('data-table', 'likes_series');
    addBtn.setAttribute('type', 'button');
    form.appendChild(addBtn);
    loadApp(doc);
    return { doc, editor, form, g, body, addBtn, durIn };
  };
  const addPoint = (f) => {
    f.addBtn.click();
    const rows = [...f.g.querySelectorAll('tbody tr')];
    const newRow = rows[rows.length - 1];
    const tIn = newRow.querySelectorAll('input')[0];
    const pIn = newRow.querySelectorAll('input')[1];
    tIn.value = '0:01'; tIn.dispatchEvent(makeEvent('input', { target: tIn }));
    pIn.value = '50'; pIn.dispatchEvent(makeEvent('input', { target: pIn }));
    return { tIn, pIn };
  };
  const times = (f) => [...f.g.querySelectorAll('tbody tr')].map((r) => r.querySelectorAll('input')[0].value).join(',');
  // (a) Tap-commit into a field OUTSIDE the group sorts at once.
  {
    const f = mkLikes();
    const { pIn } = addPoint(f);
    f.durIn.dispatchEvent(makeEvent('pointerdown', { target: f.durIn }));
    pIn.dispatchEvent(makeEvent('focusout', { target: pIn, relatedTarget: f.durIn }));
    f.durIn.dispatchEvent(makeEvent('pointerup', { target: f.durIn }));
    check('r21-js: tap-commit into a field outside the group sorts the Likes table at once (0:01 second)',
      times(f) === '0:00,0:01,0:02,0:48', 'times=' + times(f));
  }
  // (b) A tap on blank space defers (target unknown), then pointerup flushes.
  {
    const f = mkLikes();
    const { pIn } = addPoint(f);
    f.editor.dispatchEvent(makeEvent('pointerdown', { target: f.editor }));
    pIn.dispatchEvent(makeEvent('focusout', { target: pIn }));
    check('r21-js: a blank-space tap-commit defers the sort (still last before pointerup)',
      times(f) === '0:00,0:02,0:48,0:01', 'times=' + times(f));
    f.editor.dispatchEvent(makeEvent('pointerup', { target: f.editor }));
    check('r21-js: pointerup after a blank-space tap flushes the deferred sort (0:01 second)',
      times(f) === '0:00,0:01,0:02,0:48', 'times=' + times(f));
  }
  // (c) A focusin on a field outside the group flushes (old browsers
  // may fire focusout with no relatedTarget even when focus moved).
  {
    const f = mkLikes();
    const { pIn } = addPoint(f);
    f.durIn.dispatchEvent(makeEvent('pointerdown', { target: f.durIn }));
    pIn.dispatchEvent(makeEvent('focusout', { target: pIn }));
    check('r21-js: a focusout with no relatedTarget still defers (still last)',
      times(f) === '0:00,0:02,0:48,0:01', 'times=' + times(f));
    f.durIn.dispatchEvent(makeEvent('focusin', { target: f.durIn }));
    check('r21-js: focusin on a field outside the group flushes the deferred sort (0:01 second)',
      times(f) === '0:00,0:01,0:02,0:48', 'times=' + times(f));
  }
  // (d) The same-row / same-group pins still hold: a tap into another
  // row of the SAME group must not sort (round 15).
  {
    const f = mkLikes();
    const { tIn, pIn } = addPoint(f);
    const firstTime = [...f.g.querySelectorAll('tbody tr')][0].querySelectorAll('input')[0];
    firstTime.dispatchEvent(makeEvent('pointerdown', { target: firstTime }));
    pIn.dispatchEvent(makeEvent('focusout', { target: pIn, relatedTarget: firstTime }));
    firstTime.dispatchEvent(makeEvent('pointerup', { target: firstTime }));
    check('r21-js: a tap into another row of the SAME group still defers the sort (round 15)',
      times(f) === '0:00,0:02,0:48,0:01', 'times=' + times(f));
    void tIn;
  }
}

// ---- Zero-bug loop round 21 (loop test 20, minor): editor preview
// labels lagged one render behind the field values — the focusout
// handler ran commitAudienceVal + refreshBars but never
// refreshPreviews, so a complement/clamp only showed in the preview
// on the NEXT keystroke (Returning label "17%" while the field was
// already 40; Gender Other button "53%" while the field was 2).
{
  const typeInto = (el, text) => { el.value = ''; for (const ch of text) { el.value += ch; fireInput(el); } };
  const clickCommit = (el, nextEl) => {
    if (nextEl) nextEl.dispatchEvent(makeEvent('pointerdown', { target: nextEl }));
    el.dispatchEvent(makeEvent('focusout', { target: el, relatedTarget: nextEl || null }));
    if (nextEl) nextEl.dispatchEvent(makeEvent('pointerup', { target: nextEl }));
  };
  // Gender legend (Other is a button, not a row — the r3-2 fixture).
  {
    const doc = makeDocument();
    const editor = new El('div');
    editor.setAttribute('class', 'board-page editor-on');
    doc.body.appendChild(editor);
    const form = new El('form');
    form.setAttribute('id', 'editor-form');
    editor.appendChild(form);
    const touched = new El('input');
    touched.setAttribute('type', 'hidden'); touched.setAttribute('name', 'touched'); touched.setAttribute('id', 'editor-touched');
    form.appendChild(touched);
    const card = new El('div');
    card.setAttribute('class', 'bp-card');
    form.appendChild(card);
    const legendTxt = [];
    [['Male', '37'], ['Female', '61'], ['Other', '2']].forEach(([lab, pct], i) => {
      const row = i === 2 ? new El('button') : new El('div');
      row.setAttribute('class', i === 2 ? 'bp-legend-btn' : 'bp-legend-row');
      const dot = new El('span'); dot.setAttribute('class', 'dot');
      const txt = new El('span'); txt.setAttribute('class', 'bp-legend-txt'); txt.textContent = lab + ' ' + pct + '%';
      row.appendChild(dot); row.appendChild(txt);
      card.appendChild(row); legendTxt.push(txt);
    });
    const g = new El('div');
    g.setAttribute('class', 'ed-rows dp-group');
    g.setAttribute('data-kind', 'gender');
    g.setAttribute('data-names', 'audience[gender][label][],audience[gender][pct][]');
    card.appendChild(g);
    const pctIns = [];
    [['Male', '37'], ['Female', '61'], ['Other', '2']].forEach(([lab, pct]) => {
      const row = new El('div');
      row.setAttribute('class', 'ed-row');
      row.appendChild(inputEl('audience[gender][label][]', lab, 'in ed-label'));
      const pi = inputEl('audience[gender][pct][]', pct, 'in ed-val');
      row.appendChild(pi);
      const bar = new El('div'); bar.setAttribute('class', 'ed-bar');
      const fill = new El('div'); fill.setAttribute('class', 'ed-bar-fill'); bar.appendChild(fill);
      row.appendChild(bar);
      g.appendChild(row); pctIns.push(pi);
    });
    loadApp(doc);
    typeInto(pctIns[0], '60');
    clickCommit(pctIns[0], pctIns[1]);
    check('r21-js: committing Male 60 refreshes the Other legend to 0% in the same render',
      legendTxt[2].textContent === 'Other 0%', 'legend=' + legendTxt[2].textContent);
    typeInto(pctIns[1], '10');
    clickCommit(pctIns[1], pctIns[0]);
    check('r21-js: committing Female 10 refreshes the Other legend to 30% in the same render',
      legendTxt[2].textContent === 'Other 30%', 'legend=' + legendTxt[2].textContent);
  }
  // Viewer-type segment heads (built on demand by refreshPreviews).
  {
    const f = buildR19Editor();
    loadApp(f.doc);
    const newVal = f.vt.rws[0].querySelectorAll('input')[1];
    const retVal = f.vt.rws[1].querySelectorAll('input')[1];
    typeInto(newVal, '60');
    const head = () => {
      const segs = f.vt.card.querySelectorAll('.bp-seg');
      if (!segs.length) return 'no-seg';
      return segs[0].querySelectorAll('.bp-seg-head span').map((s) => s.textContent).join(',');
    };
    check('r21-js: typing New 60 mirrors 60%/17% into the segment heads (setup)',
      head() === '60%,17%', 'head=' + head());
    clickCommit(newVal, retVal);
    check('r21-js: committing New 60 refreshes the Returning head to 40% in the same render',
      head() === '60%,40%', 'head=' + head());
  }
}

// ---- Test r23: form Generate gate when a fetch review is in session ----
// Loop test 22: after "Review in form" the form's Generate buttons
// were enabled with Average watch time empty, and clicking one made
// a board with Average watch time "Not available". The link-tab
// review already gates Generate; the form must hold the same gate.
// Pure manual entry (no review) is NOT gated.
function buildCreateForm(withReview) {
  const doc = makeDocument();
  const segForm = new El('button'); segForm.setAttribute('data-mode', 'form'); doc.body.appendChild(segForm);
  const segLink = new El('button'); segLink.setAttribute('data-mode', 'link'); doc.body.appendChild(segLink);
  const paneForm = new El('div'); paneForm.setAttribute('id', 'pane-form');
  const form = new El('form');
  if (withReview) form.setAttribute('data-review', '1');
  paneForm.appendChild(form);
  const avg = new El('input'); avg.setAttribute('id', 'avg_watch'); avg.setAttribute('name', 'avg_watch_time_s'); form.appendChild(avg);
  const note = new El('p'); note.setAttribute('id', 'form-generate-note'); form.appendChild(note);
  const btns = [];
  for (const v of ['exact', 'ai', 'graphs']) {
    const b = new El('button'); b.setAttribute('type', 'submit'); b.setAttribute('name', 'generate'); b.setAttribute('value', v); form.appendChild(b); btns.push(b);
  }
  doc.body.appendChild(paneForm);
  const paneLink = new El('div'); paneLink.setAttribute('id', 'pane-link');
  if (withReview) {
    const review = new El('div'); review.setAttribute('id', 'fetch-review'); paneLink.appendChild(review);
  }
  doc.body.appendChild(paneLink);
  return { doc, avg, note, btns };
}
{
  const f = buildCreateForm(true);
  loadApp(f.doc);
  check('r23-js: form Generate buttons start disabled with a review in session and avg watch empty',
    f.btns.every((b) => b.disabled) && f.note.hidden === false,
    'disabled=' + f.btns.map((b) => b.disabled).join(',') + ' note.hidden=' + f.note.hidden);
  f.avg.value = '4.2';
  f.avg.dispatchEvent(makeEvent('input', { target: f.avg }));
  check('r23-js: filling avg watch enables all three form Generate buttons',
    f.btns.every((b) => !b.disabled) && f.note.hidden === true,
    'disabled=' + f.btns.map((b) => b.disabled).join(',') + ' note.hidden=' + f.note.hidden);
  f.avg.value = '';
  f.avg.dispatchEvent(makeEvent('input', { target: f.avg }));
  check('r23-js: clearing avg watch disables the form Generate buttons again',
    f.btns.every((b) => b.disabled), 'disabled=' + f.btns.map((b) => b.disabled).join(','));
}
{
  const f = buildCreateForm(false);
  loadApp(f.doc);
  check('r23-js: pure manual form Generate buttons are NOT gated',
    f.btns.every((b) => !b.disabled), 'disabled=' + f.btns.map((b) => b.disabled).join(','));
}

// ---- Test r23: delete confirmation is an in-page dialog, not confirm() ----
// Loop test 22: archive Delete did nothing — automation browsers
// auto-dismiss a native confirm() as Cancel. The dialog must appear
// in the page; Cancel must not submit; confirming must submit.
{
  const doc = makeDocument();
  const form = new El('form'); form.setAttribute('data-confirm', 'Delete this board? This is audited and cannot be undone.');
  const btn = new El('button'); btn.setAttribute('type', 'submit'); form.appendChild(btn);
  doc.body.appendChild(form);
  loadApp(doc);
  form.dispatchEvent(makeEvent('submit', { target: form }));
  const dlg = doc.querySelector('.bp-sheet');
  check('r23-js: submit on a data-confirm form opens an in-page dialog (no native confirm)',
    dlg !== null, 'dialog=' + (dlg ? 'present' : 'absent'));
  const dlgText = dlg ? dlg.querySelector('.bp-sheet-text') : null;
  check('r23-js: dialog shows the confirm message',
    dlgText !== null && dlgText.textContent === 'Delete this board? This is audited and cannot be undone.',
    'text=' + (dlgText ? dlgText.textContent : 'none'));
  const cancelBtn = dlg ? dlg.querySelectorAll('button').find((b) => b.textContent === 'Cancel') : null;
  check('r23-js: dialog has a Cancel button', cancelBtn !== null && cancelBtn !== undefined);
  if (cancelBtn) cancelBtn.dispatchEvent(makeEvent('click', { target: cancelBtn }));
  check('r23-js: Cancel closes the dialog and does NOT submit the form',
    form._submitted !== true && doc.querySelector('.bp-sheet') === null,
    'submitted=' + form._submitted + ' dialog=' + (doc.querySelector('.bp-sheet') ? 'present' : 'absent'));
  form.dispatchEvent(makeEvent('submit', { target: form }));
  const dlg2 = doc.querySelector('.bp-sheet');
  const okBtn = dlg2 ? dlg2.querySelectorAll('button').find((b) => b.textContent === 'Delete') : null;
  check('r23-js: dialog has a Delete button', okBtn !== null && okBtn !== undefined);
  if (okBtn) okBtn.dispatchEvent(makeEvent('click', { target: okBtn }));
  check('r23-js: confirming in the dialog submits the form',
    form._submitted === true, 'submitted=' + form._submitted);
}

// ---- Test r23: attached fetch media can be removed from the form ----
{
  const doc = makeDocument();
  const review = new El('div'); review.setAttribute('id', 'fetch-review'); doc.body.appendChild(review);
  const hidden = new El('input'); hidden.setAttribute('type', 'hidden');
  hidden.setAttribute('name', 'review_thumbnail_path'); hidden.value = 'storage/uploads/thumb_0_abc.png';
  doc.body.appendChild(hidden);
  const box = new El('div'); box.classList.add('review-media'); doc.body.appendChild(box);
  const rm = new El('button'); rm.setAttribute('type', 'button');
  rm.setAttribute('data-remove-review-media', 'thumbnail'); box.appendChild(rm);
  loadApp(doc);
  rm.dispatchEvent(makeEvent('click', { target: rm }));
  check('r23-js: removing attached thumbnail clears the hidden carry-over field and hides the preview',
    hidden.value === '' && box.hidden === true, 'hidden=' + hidden.value + ' box.hidden=' + box.hidden);
}

// ---- Test r26: instant tab switching (view mode) ----
{
  const doc = makeDocument();
  const page = new El('div'); page.setAttribute('class', 'board-page'); doc.body.appendChild(page);
  // Header — rendered once; the switcher must never touch it.
  const head = new El('div'); head.setAttribute('class', 'bp-head'); page.appendChild(head);
  const hero = new El('div'); hero.setAttribute('class', 'bp-hero'); page.appendChild(hero);
  const thumb = new El('img'); thumb.setAttribute('src', '/storage/uploads/demo.png'); hero.appendChild(thumb);
  const tabs = new El('div'); tabs.setAttribute('class', 'bp-tabs'); page.appendChild(tabs);
  const tabNames = ['inspiration', 'overview', 'viewers', 'engagement'];
  const links = {};
  tabNames.forEach((t) => {
    const a = new El('a');
    a.setAttribute('href', '/boards/4?tab=' + t);
    a.setAttribute('role', 'tab');
    a.setAttribute('data-tab', t);
    a.setAttribute('aria-selected', t === 'overview' ? 'true' : 'false');
    if (t === 'overview') a.classList.add('on');
    tabs.appendChild(a);
    links[t] = a;
  });
  const sections = {};
  tabNames.forEach((t) => {
    const s = new El('section');
    s.setAttribute('id', 'sec-' + t);
    if (t !== 'overview') s.hidden = true;
    page.appendChild(s);
    sections[t] = s;
  });
  // Key metrics tiles + chart containers (inside Overview).
  const tileNames = ['views', 'total_play', 'avg_watch', 'watched_full', 'new_followers'];
  const tiles = {};
  const charts = {};
  tileNames.forEach((k) => {
    const a = new El('a');
    a.setAttribute('class', 'bp-km-cell' + (k === 'views' ? ' first' : ''));
    a.setAttribute('href', '/boards/4?tab=overview&tile=' + k);
    a.setAttribute('data-tile', k);
    sections.overview.appendChild(a);
    tiles[k] = a;
    const c = new El('div');
    c.setAttribute('data-km-chart', k);
    if (k !== 'views') c.hidden = true;
    sections.overview.appendChild(c);
    charts[k] = c;
  });
  loadApp(doc);
  links.viewers.click();
  check('r26-js: tapping Viewers shows only the Viewers section (no navigation)',
    sections.viewers.hidden === false && sections.overview.hidden === true
    && sections.engagement.hidden === true && sections.inspiration.hidden === true,
    'ov=' + sections.overview.hidden + ' vw=' + sections.viewers.hidden);
  check('r26-js: tab classes + aria-selected move to the tapped tab',
    links.viewers.classList.contains('on') && !links.overview.classList.contains('on')
    && links.viewers.getAttribute('aria-selected') === 'true'
    && links.overview.getAttribute('aria-selected') === 'false',
    'on=' + links.viewers.classList.contains('on'));
  // A video playing in the tab being left must pause (no audio behind
  // the new tab) — the stub video flips paused on play()/pause().
  const vid = new El('video'); sections.viewers.appendChild(vid);
  vid.play();
  links.engagement.click();
  check('r26-js: leaving a tab pauses its playing video',
    vid.paused === true, 'paused=' + vid.paused);
  links.overview.click();
  check('r26-js: the header is the same node after the switch (never re-rendered)',
    page.querySelector('.bp-hero') === hero && hero.querySelector('img') === thumb,
    'hero-same=' + (page.querySelector('.bp-hero') === hero));
  tiles.total_play.click();
  check('r26-js: tapping a tile swaps only the chart container (no navigation)',
    charts.total_play.hidden === false && charts.views.hidden === true
    && tiles.total_play.classList.contains('first') && !tiles.views.classList.contains('first'),
    'tp=' + charts.total_play.hidden + ' views=' + charts.views.hidden);
  check('r26-js: a tile tap keeps the tab links carrying the new tile (refresh keeps it)',
    links.viewers.getAttribute('href') === '/boards/4?tab=viewers&tile=total_play'
    && links.engagement.getAttribute('href') === '/boards/4?tab=engagement&tile=total_play',
    'vw-href=' + links.viewers.getAttribute('href'));
  links.overview.click();
  check('r26-js: switching back to Overview keeps the picked tile (chart + highlight)',
    sections.overview.hidden === false && sections.viewers.hidden === true
    && charts.total_play.hidden === false && tiles.total_play.classList.contains('first'),
    'ov=' + sections.overview.hidden + ' tp=' + charts.total_play.hidden);
  links.engagement.click();
  links.viewers.click();
  links.overview.click();
  check('r26-js: repeated switches leave exactly one section visible',
    ['inspiration', 'overview', 'viewers', 'engagement'].filter((t) => !sections[t].hidden).length === 1
    && sections.overview.hidden === false,
    'visible=' + ['inspiration', 'overview', 'viewers', 'engagement'].filter((t) => !sections[t].hidden).join(','));
}

// ---- Round 44: the tab underline slides (separate .bp-tab-ink indicator) ----
{
  const doc = makeDocument();
  const page = new El('div'); page.setAttribute('class', 'board-page'); doc.body.appendChild(page);
  const tabs = new El('div'); tabs.setAttribute('class', 'bp-tabs'); page.appendChild(tabs);
  const tabNames = ['inspiration', 'overview', 'viewers', 'engagement'];
  // Settled 360px link boxes (from the 5fps frame analysis, rounded).
  const boxes = { inspiration: [0, 86], overview: [86, 80], viewers: [166, 68], engagement: [234, 98] };
  const links = {};
  tabNames.forEach((t) => {
    const a = new El('a');
    a.setAttribute('href', '/boards/4?tab=' + t);
    a.setAttribute('role', 'tab');
    a.setAttribute('data-tab', t);
    a.setAttribute('aria-selected', t === 'overview' ? 'true' : 'false');
    if (t === 'overview') a.classList.add('on');
    a.offsetLeft = boxes[t][0]; a.offsetWidth = boxes[t][1];
    tabs.appendChild(a);
    links[t] = a;
  });
  const ink = new El('span');
  ink.setAttribute('class', 'bp-tab-ink');
  ink.setAttribute('aria-hidden', 'true');
  tabs.appendChild(ink);
  const sections = {};
  tabNames.forEach((t) => {
    const s = new El('section');
    s.setAttribute('id', 'sec-' + t);
    if (t !== 'overview') s.hidden = true;
    page.appendChild(s);
    sections[t] = s;
  });
  loadApp(doc);
  check('r44-js: on load the bar gets .has-ink and the indicator sits over the active tab (Overview)',
    tabs.classList.contains('has-ink')
    && ink.style.left === '86px' && ink.style.width === '80px',
    'has-ink=' + tabs.classList.contains('has-ink') + ' left=' + ink.style.left + ' w=' + ink.style.width);
  links.engagement.click();
  check('r44-js: tapping Engagement moves the indicator to Engagement (the .on class moves too)',
    links.engagement.classList.contains('on') && !links.overview.classList.contains('on')
    && ink.style.left === '234px' && ink.style.width === '98px',
    'left=' + ink.style.left + ' w=' + ink.style.width);
  links.overview.click();
  check('r44-js: tapping back moves the indicator to Overview again',
    ink.style.left === '86px' && ink.style.width === '80px',
    'left=' + ink.style.left + ' w=' + ink.style.width);
}

// ---- Round 31: choosing an upload file shows its name + size ----
// (Failure 1: a save that carried no file looked identical to one
// that did — the label never showed what was attached.)
{
  const f = buildEditor();
  // Mirror the real markup: each upload lives in its own parent
  // (thumbnail in .bp-hero, video in its card) with exactly one
  // [data-upload-name] line — the lookup is parent-scoped.
  const hero = new El('div');
  hero.setAttribute('class', 'bp-hero');
  f.editor.appendChild(hero);
  const retCard = new El('div');
  retCard.setAttribute('class', 'bp-card bp-ret-card');
  f.editor.appendChild(retCard);
  const mkUpload = (parent, id, name) => {
    const label = new El('label');
    label.setAttribute('for', id);
    const input = new El('input');
    input.setAttribute('type', 'file');
    input.setAttribute('id', id);
    input.setAttribute('name', name);
    label.appendChild(input);
    parent.appendChild(label);
    const span = new El('span');
    span.setAttribute('class', 'tap-upload-name');
    span.setAttribute('data-upload-name', '');
    parent.appendChild(span);
    return { input, span };
  };
  const vid = mkUpload(retCard, 'ed-video', 'video');
  const th = mkUpload(hero, 'ed-thumb', 'thumbnail');
  loadApp(f.doc);
  check('r31-js: upload name lines start empty (nothing attached yet)',
    vid.span.textContent === '' && th.span.textContent === '',
    'vid=' + JSON.stringify(vid.span.textContent));
  vid.input.files = [{ name: 'vault-clips.mp4', size: 2922619 }];
  vid.input.dispatchEvent(makeEvent('change', { target: vid.input }));
  check('r31-js: picking a video shows its name + size under the label',
    vid.span.textContent === '\u2713 vault-clips.mp4 (2.8 MB)',
    'got=' + JSON.stringify(vid.span.textContent));
  th.input.files = [{ name: 'thumb.png', size: 52341 }];
  th.input.dispatchEvent(makeEvent('change', { target: th.input }));
  check('r31-js: picking a thumbnail shows its name + size (video line untouched)',
    th.span.textContent === '\u2713 thumb.png (51 KB)'
    && vid.span.textContent === '\u2713 vault-clips.mp4 (2.8 MB)',
    'got=' + JSON.stringify(th.span.textContent));
  vid.input.files = [];
  vid.input.dispatchEvent(makeEvent('change', { target: vid.input }));
  check('r31-js: clearing the file clears the name line again',
    vid.span.textContent === '', 'got=' + JSON.stringify(vid.span.textContent));
}

// ---- Round 73: graph playhead — the line + first dot travel with the
// video clock (view mode), and the playhead is ALWAYS visible (user
// correction 2026-12-06 ~11:34 — paused at t=0 the dot sits at the
// first point, top of the graph, with the line below it). Minimal
// view-mode fixture: a retention card with video + curve svg + scrub
// slider. X(t) = 10 + (t/47.97)*552; Y from the rendered polyline.
{
  const doc = makeDocument();
  const page = new El('div'); page.setAttribute('class', 'board-page'); doc.body.appendChild(page);
  const card = new El('div'); card.setAttribute('class', 'bp-card bp-ret-card'); page.appendChild(card);
  const video = new El('video'); video.setAttribute('data-scrub-video', ''); video.duration = 47.97; video.currentTime = 0; card.appendChild(video);
  const svg = new El('svg');
  svg.setAttribute('class', 'chart chart-pct');
  svg.setAttribute('data-chart', 'pct'); svg.setAttribute('data-curve', 'retention'); svg.setAttribute('data-duration', '47.97');
  svg.viewBox = { baseVal: { width: 640, height: 166 } };
  card.appendChild(svg);
  // Straight-segment polyline through the retention points (the
  // server smooths them; the playhead interpolates along whatever the
  // rendered line is, so straight segments are enough to pin it).
  const pts = [[0, 100], [2, 63], [3, 51], [5, 22], [7, 15], [11, 10], [12, 9], [15, 6], [18, 4], [27, 2], [43, 1], [48, 0]];
  const X = (t) => 10 + Math.min(1, Math.max(0, t / 47.97)) * 552;
  const Y = (pc) => 136 - pc * 1.1;
  const line = new El('polyline'); line.setAttribute('class', 'chart-line');
  line.setAttribute('points', pts.map(([t, pc]) => X(t).toFixed(1) + ',' + Y(pc).toFixed(1)).join(' '));
  svg.appendChild(line);
  const ph = new El('line'); ph.setAttribute('class', 'chart-playhead-line');
  ph.setAttribute('x1', '10'); ph.setAttribute('y1', '26'); ph.setAttribute('x2', '10'); ph.setAttribute('y2', '140');
  svg.appendChild(ph);
  pts.forEach(([t, pc], i) => {
    const c = new El('circle');
    c.setAttribute('class', 'chart-point chart-point-drag');
    c.setAttribute('data-kind', 'retention'); c.setAttribute('data-i', String(i));
    c.setAttribute('data-t', String(t)); c.setAttribute('data-pct', String(pc));
    c.setAttribute('cx', X(t).toFixed(1)); c.setAttribute('cy', Y(pc).toFixed(1)); c.setAttribute('r', i === 0 ? '7' : '5');
    svg.appendChild(c);
  });
  const slider = new El('input');
  slider.setAttribute('class', 'bp-range'); slider.setAttribute('type', 'range');
  slider.setAttribute('data-scrub', 'retention'); slider.setAttribute('max', '47.97'); slider.setAttribute('step', '0.1'); slider.setAttribute('value', '0');
  slider.setAttribute('data-points', JSON.stringify(pts.map(([t, pc]) => ({ t, pct: pc }))));
  card.appendChild(slider);
  const read = new El('span'); read.setAttribute('data-scrub-read', 'retention'); card.appendChild(read);
  loadApp(doc);
  const firstDot = svg.querySelectorAll('circle.chart-point-drag')[0];
  // t=0 on load: line at x=10 (pad), dot at the first point (10, 26).
  check('r73-js: playhead sits at t=0 on load (line x=10, dot at first point)',
    ph.getAttribute('x1') === '10.0' && ph.getAttribute('x2') === '10.0'
    && firstDot.getAttribute('cx') === '10.0' && firstDot.getAttribute('cy') === '26.0',
    'line x1=' + ph.getAttribute('x1') + ' dot cx/cy=' + firstDot.getAttribute('cx') + '/' + firstDot.getAttribute('cy'));
  // Playing to t=7: the line + dot travel to X(7)=90.6, Y(15%)=119.5.
  video.currentTime = 7;
  video.dispatchEvent(makeEvent('timeupdate', { target: video }));
  check('r73-js: timeupdate moves the playhead line + first dot along the curve (t=7)',
    ph.getAttribute('x1') === '90.6' && ph.getAttribute('x2') === '90.6'
    && firstDot.getAttribute('cx') === '90.6' && firstDot.getAttribute('cy') === '119.5',
    'line x1=' + ph.getAttribute('x1') + ' dot cx/cy=' + firstDot.getAttribute('cx') + '/' + firstDot.getAttribute('cy'));
  // Paused at t=7 the playhead STAYS where it is (always visible —
  // the correction supersedes the original hide-on-pause design).
  video.pause();
  check('r73-js: pausing does NOT hide the playhead (always visible at the current position)',
    ph.getAttribute('x1') === '90.6' && firstDot.getAttribute('cx') === '90.6',
    'line x1=' + ph.getAttribute('x1') + ' dot cx=' + firstDot.getAttribute('cx'));
  // Scrubbing the slider to t=2 jumps the playhead there at once.
  slider.value = '2';
  slider.dispatchEvent(makeEvent('input', { target: slider }));
  check('r73-js: scrubbing the slider jumps the playhead to the scrubbed position (t=2)',
    ph.getAttribute('x1') === '33.0' && firstDot.getAttribute('cx') === '33.0' && firstDot.getAttribute('cy') === '66.7',
    'line x1=' + ph.getAttribute('x1') + ' dot cx/cy=' + firstDot.getAttribute('cx') + '/' + firstDot.getAttribute('cy'));
}

console.log('\n' + pass + ' passed, ' + fail + ' failed.');
process.exit(fail === 0 ? 0 : 1);
