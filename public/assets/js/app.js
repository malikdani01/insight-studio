// Insight Studio — Phase 1 client behaviour. No external dependencies.
// Round 31: SHELL_VERSION — the running shell's version, matching the
window.addEventListener('pageshow',function(e){if(e.persisted&&/[?&]mode=edit/.test(location.search)){var u=new URL(location.href);u.searchParams.delete('mode');var go=function(){if(window.__fxGo&&window.__fxGo(u.pathname+u.search))return;setTimeout(go,300);};go();}}); // fix325 BFCache stale editor: reload/loading line kabhi nahi, clean page soft-go (stale editor save fix275 guard barqarar)
// service worker CACHE name (insight-studio-vN) and the ?v=N on the
// asset URLs in layout.php. A stale service-worker-cached app.js
// reports its OLD version here (window.InsightStudioShell), so a live
// staleness is provable in one read instead of guessed. Bump together
// with CACHE (the PHP suite asserts all three agree).
// Round 32: v14 (app.css only — global tap-highlight suppression).
// Round 33: v15 (app.js only — Shares curve removed: real TikTok
// Studio has no Shares graph, so every Shares-curve handler goes).
// Round 34: v16 (app.css only — editor-only tab headings; app.js
// only the SHELL_VERSION bump).
// Round 35: v17 (app.js only — per-series inline charts in Editor
// Mode; the shared chart + pill switcher is gone, redrawChart/drag
// read the kind + geometry from each chart's own svg).
// Round 36: v18 (invisible hit circles around chart dots).
// Round 37: v19 (Creation Inspiration fixed list + pill switcher).
// Round 38: v20 (app.css only — metrics bar colours/gap/separators;
// app.js only the SHELL_VERSION bump).
// Round 39: v21 (app.css only — header title 17.3px + top 1px; pill
// icon 17px + bigger star, gap 1px, padding 5px 7px;
// app.js only the SHELL_VERSION bump).
// Round 40: v22 (app.css only — nav tabs fit: link padding 11px -> 8px,
// container padding 3px -> 1px; app.js only the SHELL_VERSION bump).
// Round 41: v23 (app.css only — posted date #565656, hero margin-top
// 8px -> 12px, tabs margin-top 13px -> 15px; app.js only the
// SHELL_VERSION bump).
// Round 42: v24 (app.css only — Key metrics ⓘ gap 8px -> 3px, icon
// translateY(-1px); app.js only the SHELL_VERSION bump).
// Round 43: v25 (app.js only — editor trend drag: per-kind step,
// frozen drag-start max; app.css unchanged).
// Round 44: v26 (sliding tab underline + tab-bar fitting: the
// underline is a separate .bp-tab-ink indicator that slides left +
// width over .3s while text weight + content switch immediately;
// link padding 8px -> 9px so the row widens ~8px toward real's and
// the bar scrolls ~6-8px at 360px like real's; app.css inactive-tab
// colour via scoped --bp-tab-dim).
// Round 45: v27 (app.js only — trendMax takes the kind: the views
// chart's axis max is the data max × 8/7 (real TikTok: 27.8K axis for
// a 24,300 data max, peak at 7/8 of the axis), per-series charts keep
// the data max; Chart::area does the same on the server; app.css
// unchanged).
// Round 47: v29 (app.js only — "+ Add point" prefills the new chart
// row (next date + last value / next time + last %) so a dot appears
// on tap; app.css unchanged).
// s9corr: v67 (app.css only — two-zone feed item, 5 tabs, inverting
// + button, vertical Inbox Create + Chat with contacts, row pitch 72,
// avatar 56; app.js only the SHELL_VERSION bump).
// fix51: v86 (app.css only — Home lined comparison; app.js only the
// SHELL_VERSION bump).
// fix60+fix61: v90 (app.css only — player header: region flag removed,
// search pill removed, magnifier icon only; app.js only the SHELL_VERSION bump).
// fix69: v91 (app.css only — profile tab row margin 16 -> 11.5, the tab row
// + grid sat 4.5 CSS too low vs real; app.js only the SHELL_VERSION bump).
// fix71: v92 (app.css only — .board-page a excludes .btn, the hint's blue
// button keeps white text; app.js only the SHELL_VERSION bump).
// fix70: v93 (app.css only — .pf-player-stat-play SVG 13×15 for the stats
// ▶; app.js only the SHELL_VERSION bump).
// fix73: v94 (app.css only — Studio header grey, tabs, card, cols,
// dummy crop rule; app.js only the SHELL_VERSION bump).
// fix74: v95 (app.css only — Analytics labels underline removed, real
// has none; app.js only the SHELL_VERSION bump).
// fix75: v96 (app.css only — Analytics values 22px/700, chevron #111;
// app.js only the SHELL_VERSION bump).
// fix76: v97 (app.css only — board tabs scoped to .board-page so the
// fix71 broad rule no longer turns the grey unselected tabs blue;
// app.js only the SHELL_VERSION bump).
// fix79: v99 (app.css only — Profile Analytics Overview rebuild;
// app.js only the SHELL_VERSION bump).
// fix81: v101 (app.css only — Overview headings + font audit;
// app.js only the SHELL_VERSION bump).
// fix83: v102 (app.css only — headings a little bolder: title/h2s 650,
// Want h3 700; app.js only the SHELL_VERSION bump).
// fix84: v102 in-tree (analytics.php + app.css — Profile Analytics delta
// icon is now the real shafted arrow SVG + parenthetical grey; app.js
// only the SHELL_VERSION bump). Merged as v103 — v102 already live
// from fix83.
// fix82: v102 in-tree (Home page fonts — off-tabs 14.5/600, who 16/700,
// caption 15/400 lh 19, new .tk-cap-tag 14/600; app.js only the
// SHELL_VERSION bump). Merged as v104 — v102 already live from fix83,
// v103 from fix84.
// fix85: v104 in-tree (app.css only — chart gridlines #eee -> #cccccc
// (measured real), dash gap 2.5 -> 2.1, traffic track #ededed -> #e1e1e1;
// app.js only the SHELL_VERSION bump). Merged as v105 — v104 already
// live from fix82.
// fix87: v106 (app.css only — Profile page fonts: counts 17/600,
// badge ls 0, plus 27px, sticky name 700; app.js only the
// SHELL_VERSION bump).
// fix86: v106 in-tree (app.css only — heading boldness 650 -> 700, Want
// 700 -> 750, user-approved preview; app.js only the SHELL_VERSION
// bump). Merged as v107 — v106 already taken by fix87.
// fix91: v108 (app.css only — Profile exact-match micro-adjustments;
// app.js only the SHELL_VERSION bump).
// fix90: v108 in-tree (app.css only — Profile plus disc/glyph centred +
// three-lines icon 21.5 -> 17.5px, user-approved preview; app.js only
// the SHELL_VERSION bump). Merged as v109 — v108 already taken by fix91.
// fix89: v110 (app.css + _item.php + rail-share-real.png — cropped
// real share icon on Home/Friends, user-approved preview; app.js
// only the SHELL_VERSION bump).
// fix93+fix94: v110 in-tree/v111 merged (Profile Video Player fonts
// + exact same-to-same icons/layout/crop stats share; app.js only
// the SHELL_VERSION bump). Merged as v111 — v110 taken by fix89.
// fix95: v112 (app.css only — player row positions vs real;
// app.js only the SHELL_VERSION bump).
// fix96: v112 in-tree (no loading indicator anywhere + instant
// playback; app.js only the SHELL_VERSION bump). Merged as v113 —
// v112 already taken by fix95.
// fix97: v114 (app.css only — More insights pill exact real
// 127x44.6; app.js only the SHELL_VERSION bump).
// fix98: v115 (app.css only — TikTok Studio exact same-to-same;
// app.js only the SHELL_VERSION bump).
// fix99: v116 (app.css only — Studio residuals closed;
// app.js only the SHELL_VERSION bump).
// fix100: v117 (app.css only — Overview full exact same-to-same;
// app.js only the SHELL_VERSION bump).
// fix103: v120 (app.css — pill real 134.5x35.8, rail icons real sizes; app.js bump).
// fix150: Home tabs narrow overlap fix - v166 (app.css only; bump).
// fix153: PTR scope - Profile sync ek dafa/app-open, Home/Friends shuffle, baqi nahi - v169.
// fix154: TikTok Studio loading real exact (95ca) - v170.
// fix155: Locations sheet/cities names+% main Locations jaisay - v171 (app.css only; bump).
// fix156: progress bars shape/size real exact - v172 (app.css only; bump).
// fix157: info icon real crop sab jagah - v173 (app.css only; bump).
// fix158: Gender/Age/Locations chips real exact - v174 (app.css only; bump).
// fix159: Gender section original revert - v175 (app.css only; bump).
// fix160: progress bar height 11 - v176 (app.css only; bump).
// fix161: Followers skeleton real - v177.
// fix162: Viewers skeleton real, Content instant - v178.
// fix163: range pills instant - v179 (app.css same; bump).
// fix164: Gender donut 15.5px upar green lines - v180 (app.css only; bump).
// fix165: Locations green lines alignment rows See more - v181 (app.css only; bump).
// fix166: range change loading pills clean + Age rows align - v182.
// fix168: Locations sheet modal top neeche divider rows - v183 (app.css only; bump).
// fix169: Cities sheet top neeche divider rows align - v184 (app.css only; bump).
// fix170: info icon har jagah same size dummy - v185 (app.css only; bump).
// fix171: Locations X + sheet top white khatam - v186 (app.css only; bump).
// fix172: sheet bottom gap real barabar - v187 (app.css only; bump).
// fix175: splash Home loading dots Studio jaisay - v190.
// fix176: exact nayi splash purani khatam fit har screen - v191.
// fix177: loading line full hide sab pages splash - v192.
// fix178: nayi splash khatam purani wapas - v193.
// fix183: Studio slide khatam seedha open loading - v197.
// fix185: Inbox dummy crop exact fit avatar working - v198.
// fix190: app icon logo mamuli minimum chota splash lock - v201.
// fix193: info icon i centre dot har jagah - v203 (app.css only; bump).
// fix194: editor save permanent - POST par SPA cache clear - v204.
// fix197: background audio band back navigation + thumbnail instant
// play pause button show na ho - v207.
// fix200: Studio editor Analytics click redirect band - v210.
// fix201: key metrics date save permanent - v212 (SHELL bump).
// fix205: Most active times exact real viewers followers - v215.
// fix206: most active hours days lined comparison exact - v216.
// fix208: days right gap axis numbers exact - v218.
// fix212: graph editor reference screenshot overlay auto-trace exact - v222.
// fix213: profile pull refresh preserve studio analytics edits - v223.
// fix214: profile sync preserve actually profile73 reset bug - v224.
// fix215: navigation pause par play overlay show na ho - v225.
// fix218: comments sheet slide up video shrink top tap video slide down - v228.
// fix217: max Apify public scraping + free-cap budget guard - v227.
// fix216: loading line root khatam + instant navigation - v227.
// fix228: delta full keyboard plus minus - v238.
// fix229: delta circle minimum up align - v239.
// fix230: delta text/heading/number + skeleton slide 1s - v240.
// fix231: back slide + loading line root (insights resolver SPA) - v241.
// fix232: profile editor auto-reopen root - v242.
// fix233: More insights 404 root - resolver hamesha, stale self-heal - v243.
// fix234: skeleton overlap + delta minimum - v244.
// fix237: likes progress line left equal - v247.
// fix239: home friends inbox always ready - v249 (app.js SHELL_VERSION bump only).
// fix240: instant stored + loading line har route se khatam - v250.
// fix241: loading mein Key metrics/Updated lines hide, white blank - v251.
// fix243: tabs exact same loading/loaded (real tabs show, crop-fit boxes) - v253.
// fix244: empty Home/Friends cache poison khatam, SW syntax root - v254.
// fix245: For You default cold-open/session-restore par bhi, STEM kabhi default nahi - v255.
// fix246: thumbnail/poster instant medium variant, broken alt kabhi nahi - v256.
// fix250: pool worker VideoDims require root - Home videos load - v259.
// fix252: Profile nav resolver /profile - fetch form redirect root khatam - v261.
// fix253: verified badge blue circle + white tick exact 12px - v262.
// fix254: database locked fatal root, read-path writes best-effort - v263.
// fix255: board header/tabs full width + Save par Temporary clear - v264.
// fix256: backup restore shallow clone + anti-clobber, deploy par videos/profile safe - v265.
// fix257: restored 1-unplayable set first-open playable heal - v266.
// fix259: blank music disc replace heal - v268.
// fix261: splash device variants, app icon locked - v271.
// fix262: Followers loading exact crop-fit 1s - v271.
// fix263: Viewers loading crop-fit dono sections 1s - v271.
// fix325: top loading line bilkul khatam - editor prerender fresh,
// form/location fallbacks soft, SW POST-purge ke baad Home re-warm - v330.
// fix343: instant nav - Profile-first 2-lane prefetch, hover prime,
// background refresh delay - v348.
// fix344: gehra instant - /profile alias (duplicate fetch khatam),
// secondary prefetch 3s delay - v349.
// fix346: tap-to-load button khatam, permanent videos sync retry - v351.
const SHELL_VERSION = 'insight-studio-v363';
/* fix278 Auto Fill Graph shared caller: Gemini server-side, local
   fallback server-side. Fills editor rows only, never auto-saves. */
window.__fxAutoFill = function (kind, points, context, btn) {
  var csrfEl = document.querySelector('input[name="csrf"]');
  var old = btn ? btn.textContent : '';
  if (btn) { btn.disabled = true; btn.textContent = 'Auto filling…'; }
  return fetch('/api/auto-fill-graph', { method: 'POST', credentials: 'same-origin',
    headers: { 'Content-Type': 'application/json' },
    body: JSON.stringify({ csrf: csrfEl ? csrfEl.value : '', kind: kind, points: points, context: context || {} }) })
    .then(function (r) { return r.json(); })
    .then(function (d) { if (!d || !d.ok || !d.points || !d.points.length) throw new Error('autofill'); return d; })
    .finally(function () { if (btn) { btn.disabled = false; btn.textContent = old; } });
};
/* fix278: Create-form graph editors (board editor has own handler) */
document.addEventListener('click', function (ev) {
  var btn = ev.target.closest && ev.target.closest('[data-autofill]');
  if (!btn || btn.closest('.board-page.editor-on')) return;
  var kind = btn.dataset.autofill;
  var g = document.querySelector('.dp-group[data-kind="' + kind + '"]');
  if (!g) return;
  var pts = [...g.querySelectorAll('tbody tr')].map(function (r) {
    var ins = r.querySelectorAll('input'); return { label: ins[0] ? ins[0].value : '', value: ins[1] ? ins[1].value : '' };
  });
  window.__fxAutoFill(kind, pts, {}, btn).then(function (d) {
    var body = g.querySelector('tbody'); var tpl = body.querySelector('tr');
    if (!tpl) return;
    body.innerHTML = '';
    d.points.forEach(function (p) {
      var row = tpl.cloneNode(true); var ins = row.querySelectorAll('input');
      if (ins[0]) ins[0].value = p.label; if (ins[1]) ins[1].value = p.value;
      body.appendChild(row);
    });
  }).catch(function () { btn.textContent = 'Auto Fill Graph (try again)'; });
});
document.addEventListener('DOMContentLoaded', () => {
  if (typeof window !== 'undefined' && window) window.InsightStudioShell = SHELL_VERSION;
  // fix222: trend-note tick/untick live preview; hidden note leaves
  // flow so card height auto-adjusts.
  document.addEventListener('change', (ev) => {
    const t = ev.target.closest && ev.target.closest('[data-trend-note-toggle]');
    if (!t) return;
    const note = document.querySelector('[data-trend-note-preview]');
    if (note) note.hidden = !t.checked;
  });
  // Round 59: the "Saved." toast (show.php renders it after ?saved=1)
  // used to stay forever — ?saved=1 stayed in the URL so every reload
  // re-showed it, and there was no auto-hide. Now: (a) strip ?saved=1
  // from the URL via replaceState (every other param — ?tile=, ?tab= —
  // is kept), so a reload never brings it back; (b) fade the toast out
  // after ~1.2s and remove it. Look unchanged (green pill #16a34a).
  // fix195: saved token har page se strip (sirf cache-bust tha).
  try { const fx195u = new URL(window.location.href);
    if (fx195u.searchParams.has('saved')) { fx195u.searchParams.delete('saved');
      window.history.replaceState(null, '', fx195u.pathname + fx195u.search + fx195u.hash); } } catch (e) {}
  // fix223: Saved popup 1s me disappear, kabhi stuck nahi — SPA soft
  // submit swap par DOMContentLoaded dobara nahi chalta, is liye fx:page
  // par bhi arm karo; CSS animation fallback bhi hai.
  const fx223Toast = () => {
    const toast = document.querySelector('.bp-toast');
    if (!toast || toast.dataset.fx223) return;
    toast.dataset.fx223 = '1';
    try { const toastUrl = new URL(window.location.href);
      if (toastUrl.searchParams.has('saved')) {
        toastUrl.searchParams.delete('saved');
        window.history.replaceState(null, '', toastUrl.pathname + toastUrl.search + toastUrl.hash);
      } } catch (e) {}
    toast.style.transition = 'opacity .3s ease';
    window.setTimeout(() => {
      toast.style.opacity = '0';
      window.setTimeout(() => { toast.remove(); }, 350);
    }, 1000);
  };
  fx223Toast();
  document.addEventListener('fx:page', fx223Toast);
  // fix204: Locations editor — country/city add/remove (Viewers +
  // Followers, har range ka apna editor form). Delegated hai, SPA
  // swap ke baad bhi chalta hai; har change par input names dobara
  // 0..n index ho jate hain taaki Save exact rows store kare.
  const fx204Names = (block) => block.dataset.paLocEditor === 'followers'
    ? { loc: 'flocations', city: 'fcities' } : { loc: 'locations', city: 'cities' };
  const fx204Reindex = (block) => {
    const names = fx204Names(block);
    block.querySelectorAll('[data-pa-loc-group]').forEach((group, i) => {
      const row = group.querySelector(':scope > .pa-viewers-edit-row, :scope > .pa-followers-edit-row');
      if (row) {
        const inputs = row.querySelectorAll('input');
        if (inputs[0]) inputs[0].name = names.loc + '[' + i + '][label]';
        if (inputs[1]) inputs[1].name = names.loc + '[' + i + '][pct]';
        const label = inputs[0] ? inputs[0].value.trim() : '';
        const head = group.querySelector('.pa-viewers-edit-cities-head, .pa-followers-edit-cities-head');
        if (head) head.textContent = 'Cities in ' + (label || 'this country');
      }
      const cityRows = group.querySelectorAll('[data-pa-city-row]');
      const namedCities = Array.from(cityRows).filter((r) => {
        const input = r.querySelector('input');
        return input && input.value.trim() !== '' && input.value.trim().toLowerCase() !== 'other';
      }).length;
      const addCityBtn = group.querySelector('[data-pa-loc-add-city]');
      if (addCityBtn) {
        const atLimit = cityRows.length >= 6 || namedCities >= 5;
        addCityBtn.disabled = atLimit;
        addCityBtn.textContent = atLimit ? 'Maximum 5 cities + Other' : '+ Add city';
      }
      cityRows.forEach((cityRow, j) => {
        const inputs = cityRow.querySelectorAll('input');
        if (inputs[0]) inputs[0].name = names.city + '[' + i + '][' + j + '][label]';
        if (inputs[1]) inputs[1].name = names.city + '[' + i + '][' + j + '][pct]';
      });
    });
    fx206Remainder(block);
  };

  // fix206: Locations Other auto remainder to 100 — editor mein live,
  // country Other + har country ke city Other dono. Other pct readonly.
  const fx206Remainder = (block) => {
    const fmt = (v) => String(Math.round(Math.max(0, v) * 10) / 10);
    const groups = Array.from(block.querySelectorAll('[data-pa-loc-group]'));
    let namedSum = 0; let otherPct = null;
    groups.forEach((group) => {
      const row = group.querySelector(':scope > .pa-viewers-edit-row, :scope > .pa-followers-edit-row');
      if (row) {
        const inputs = row.querySelectorAll('input');
        const label = inputs[0] ? inputs[0].value.trim().toLowerCase() : '';
        if (label === 'other') otherPct = inputs[1];
        else if (label !== '') namedSum += parseFloat(inputs[1] && inputs[1].value) || 0;
      }
      let citySum = 0; let cityOther = null;
      group.querySelectorAll('[data-pa-city-row]').forEach((cityRow) => {
        const inputs = cityRow.querySelectorAll('input');
        const label = inputs[0] ? inputs[0].value.trim().toLowerCase() : '';
        if (label === 'other') cityOther = inputs[1];
        else if (label !== '') citySum += parseFloat(inputs[1] && inputs[1].value) || 0;
      });
      if (cityOther) { cityOther.readOnly = true; cityOther.title = 'Auto remainder to 100'; cityOther.value = fmt(100 - citySum); }
    });
    if (otherPct) { otherPct.readOnly = true; otherPct.title = 'Auto remainder to 100'; otherPct.value = fmt(100 - namedSum); }
  };
  const fx204CityRow = (block) => {
    const followers = block.dataset.paLocEditor === 'followers';
    const row = document.createElement('div');
    row.className = (followers ? 'pa-followers-edit-row pa-followers-edit-city-row' : 'pa-viewers-edit-row pa-viewers-edit-city-row');
    row.setAttribute('data-pa-city-row', '');
    row.innerHTML = '<input class="pa-in ' + (followers ? 'pa-followers-edit-label' : 'pa-viewers-edit-label') + '" type="text" placeholder="City" aria-label="City name">'
      + '<span class="' + (followers ? 'pa-followers-edit-pct-wrap' : 'pa-viewers-edit-pct-wrap') + '"><input class="pa-in ' + (followers ? 'pa-followers-edit-pct' : 'pa-viewers-edit-pct') + '" type="text" inputmode="decimal" placeholder="0" aria-label="City percent"> %</span>'
      + '<button type="button" class="pa-loc-remove" data-pa-loc-remove-city aria-label="Remove city">×</button>';
    return row;
  };
  document.addEventListener('click', (ev) => {
    const btn = ev.target.closest('[data-pa-loc-add-country],[data-pa-loc-add-city],[data-pa-loc-remove-country],[data-pa-loc-remove-city]');
    if (!btn) return;
    const block = btn.closest('[data-pa-loc-editor]');
    if (!block) return;
    ev.preventDefault();
    if (btn.hasAttribute('data-pa-loc-remove-city')) {
      const row = btn.closest('[data-pa-city-row]');
      if (row) row.remove();
    } else if (btn.hasAttribute('data-pa-loc-add-city')) {
      const group = btn.closest('[data-pa-loc-group]');
      if (!group || btn.disabled) return;
      const existing = group.querySelectorAll('[data-pa-city-row]');
      const named = Array.from(existing).filter((r) => { const input = r.querySelector('input'); return input && input.value.trim() !== '' && input.value.trim().toLowerCase() !== 'other'; }).length;
      if (existing.length >= 6 || named >= 5) { fx204Reindex(block); return; }
      const row = fx204CityRow(block);
      btn.before(row);
      fx204Reindex(block);
      const input = row.querySelector('input');
      if (input) input.focus();
      return;
    } else if (btn.hasAttribute('data-pa-loc-remove-country')) {
      const groups = block.querySelectorAll('[data-pa-loc-group]');
      const group = btn.closest('[data-pa-loc-group]');
      if (!group) return;
      if (groups.length <= 1) {
        group.querySelectorAll('[data-pa-city-row]').forEach((r) => r.remove());
        group.querySelectorAll('input').forEach((input) => { input.value = ''; });
      } else group.remove();
    } else if (btn.hasAttribute('data-pa-loc-add-country')) {
      const groups = Array.from(block.querySelectorAll('[data-pa-loc-group]'));
      if (!groups.length) return;
      const source = groups.find((g) => {
        const input = g.querySelector('input');
        return !input || input.value.trim().toLowerCase() !== 'other';
      }) || groups[0];
      const group = source.cloneNode(true);
      group.querySelectorAll('[data-pa-city-row]').forEach((r) => r.remove());
      group.querySelectorAll('input').forEach((input) => { input.value = ''; });
      const other = groups.find((g) => {
        const input = g.querySelector('input');
        return input && input.value.trim().toLowerCase() === 'other';
      });
      if (other) other.before(group); else btn.before(group);
      fx204Reindex(block);
      const input = group.querySelector('input');
      if (input) input.focus();
      return;
    }
    fx204Reindex(block);
  });
  document.addEventListener('input', (ev) => {
    const block = ev.target.closest && ev.target.closest('[data-pa-loc-editor]');
    if (block) fx206Remainder(block);
  });
  document.querySelectorAll('[data-pa-loc-editor]').forEach((block) => fx204Reindex(block));
  // fix206: Gender/Locations/Cities Other auto remainder — profile
  // Viewers/Followers gender + video analytics board gender/location/
  // city groups, editor mein live. Other pct readonly.
  const fx206SetOther = (pairs) => {
    let sum = 0; let other = null;
    pairs.forEach(([label, pct]) => {
      if (!label || !pct) return;
      if (label.value.trim().toLowerCase() === 'other') other = pct;
      else if (label.value.trim() !== '') sum += parseFloat(pct.value) || 0;
    });
    if (other) {
      other.readOnly = true; other.title = 'Auto remainder to 100';
      other.value = String(Math.round(Math.max(0, 100 - sum) * 10) / 10);
    }
  };
  const fx206AllRemainders = () => {
    ['gender', 'fgender'].forEach((pre) => {
      const pairs = [];
      document.querySelectorAll('input[name^="' + pre + '["][name$="[label]"]').forEach((label) => {
        const pct = document.querySelector('input[name="' + label.name.replace('[label]', '[pct]') + '"]');
        pairs.push([label, pct]);
      });
      if (pairs.length) fx206SetOther(pairs);
    });
    document.querySelectorAll('.dp-group[data-kind="location"], .dp-group[data-kind="gender"]').forEach((group) => {
      const pairs = Array.from(group.querySelectorAll('.ed-row')).map((row) => [row.querySelector('.ed-label'), row.querySelector('.ed-val')]);
      fx206SetOther(pairs);
    });
    document.querySelectorAll('.city-group').forEach((group) => {
      const pairs = Array.from(group.querySelectorAll('.city-row')).map((row) => {
        const inputs = row.querySelectorAll('input:not([type="hidden"])');
        return [inputs[0], inputs[1]];
      });
      fx206SetOther(pairs);
    });
  };
  document.addEventListener('input', (ev) => {
    if (ev.target.closest && (ev.target.closest('.dp-group') || ev.target.closest('.city-group')
      || /^(f?gender)\[/.test(ev.target.name || ''))) fx206AllRemainders();
  });
  fx206AllRemainders();

  document.addEventListener('input', (ev) => {
    const block = ev.target.closest && ev.target.closest('[data-pa-loc-editor]');
    if (block && ev.target.matches('input')) fx204Reindex(block);
  });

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
      setVal('country_limit', '10');
      segBtns.forEach(b => b.classList.toggle('on', b.dataset.mode === 'form'));
      if (panes.form) panes.form.hidden = false;
      if (panes.link) panes.link.hidden = true;
      if (panes.form) panes.form.scrollIntoView();
    });

    // The banner claims "Playable video ready" only while the preview
    // actually loads: the <video> now sends no Referer (TikTok's CDN
    // rejects the hotlink otherwise), but if the player still errors,
    // the banner must not lie about it — it downgrades to the honest
    // note and the thumbnail still takes over.
    const rVideo = document.getElementById('review-video');
    const rBanner = document.getElementById('fetch-banner');
    const rNote = document.getElementById('review-video-note');
    const rFallback = document.getElementById('review-video-fallback');
    const rWrap = document.getElementById('review-video-wrap');
    const rScrub = document.getElementById('review-video-scrub');
    const rBtn = document.getElementById('review-video-play');
    const rThumb = document.getElementById('review-video-thumb');
    if (rVideo && rBanner) {
      const downgrade = () => {
        // Pause first: a hidden video must never keep playing audio
        // behind the fallback still (same rule as the board player).
        try { rVideo.pause(); } catch (e) { /* not ready */ }
        rVideo.hidden = true;
        if (rWrap) rWrap.hidden = true;
        if (rScrub) rScrub.hidden = true;
        if (rNote) rNote.hidden = true;
        if (rFallback) rFallback.hidden = false;
        rBanner.textContent = 'Public video details imported.';
      };
      // Round 17: the thumbnail cover (new.php) stays visible until
      // the video has a frame to show — hidden on the event, never on
      // a timer, so the preview never first-paints black (loop test
      // 16: black right after Fetch, self-healing after ~60s) and the
      // img never covers the video while it plays. No poster is
      // re-added (round 16 proved the poster crops the frame).
      const hideThumb = () => { if (rThumb) rThumb.hidden = true; };
      rVideo.addEventListener('error', downgrade);
      rVideo.addEventListener('loadeddata', () => { rVideo.dataset.playable = '1'; hideThumb(); });
      rVideo.addEventListener('canplay', hideThumb);
      rVideo.addEventListener('playing', hideThumb);
      // Already loaded (cached) before this script ran: the first
      // frame is there, so the cover has nothing to wait for.
      if (rVideo.readyState >= 2) hideThumb();
      if (rVideo.error) downgrade();
    }
    // Same tap-to-play behaviour as the board previews (player round
    // 13): no native controls inside the frame, white triangle on top,
    // tap to play (triangle hides), tap again to pause where it
    // reached, tap again to resume.
    if (rVideo && rBtn && rWrap) {
      const rToggle = () => {
        if (rVideo.hidden || rVideo.error) return;
        if (rVideo.paused) rVideo.play().catch(() => {}); else rVideo.pause();
      };
      const rSyncLabel = () => rBtn.setAttribute('aria-label', rVideo.paused ? 'Play video' : 'Pause video');
      // Round 17: ONE delegated handler on the wrap — the button and
      // the video used to have separate click listeners, and one tap
      // on the overlay could toggle twice (loop test 16: a button tap
      // appeared not to pause). A tap anywhere on the player — the
      // triangle, the frame, the thumbnail cover — bubbles to the
      // wrap a single time and toggles exactly once.
      rWrap.addEventListener('click', rToggle);
      rVideo.addEventListener('play', () => { rWrap.classList.add('playing'); rSyncLabel(); });
      rVideo.addEventListener('pause', () => { rWrap.classList.remove('playing'); rSyncLabel(); });
      // Replay from the start: reset the clock explicitly instead of
      // relying on play() seeking back after ended (round 14 — verified
      // in a real browser with a playable video; the scrubber's own
      // ended handler resets its readout to 0 the same way).
      // Round 17: the reset seeks to 0.01, not exactly 0 — on some
      // phones a seek to exactly 0 after ended leaves the LAST frame
      // painted until replay starts (loop test 16); a hair past 0
      // forces the first frame back. The readout still shows 00:00.
      // Round 19 (loop test 18): the clock reset alone was not
      // enough — the final scene still showed until replay — so the
      // thumbnail cover comes back too, returning the player to its
      // initial first-frame look until the triangle is tapped again
      // (hideThumb runs on 'playing'). No thumb: nothing changes.
      rVideo.addEventListener('ended', () => { try { rVideo.currentTime = 0.01; } catch (e) { /* not ready */ } rWrap.classList.remove('playing'); rSyncLabel(); if (rThumb) rThumb.hidden = false; });
    }
  }

  // Round 23: the full form inherits the Generate gate when a fetch
  // review is in session ("Review in form", marked data-review on
  // the form) — the link-tab review already refuses Generate without
  // average watch time, but the form buttons had no gate at all, so
  // a board was created with Average watch time "Not available"
  // (loop test 22). Pure manual entry (no review) is NOT gated —
  // blank stays Not available there. The server enforces the same
  // gate (validateFormGenerateGate); this is only the button state.
  const createForm = document.querySelector('#pane-form form');
  if (createForm && createForm.dataset.review) {
    const formAvg = document.getElementById('avg_watch');
    const formGenBtns = createForm.querySelectorAll('button[name="generate"]');
    const formGenNote = document.getElementById('form-generate-note');
    const toggleFormGen = () => {
      const v = formAvg ? parseFloat(formAvg.value) : NaN;
      const ok = !!(formAvg && formAvg.value.trim() !== '' && !isNaN(v) && v > 0);
      formGenBtns.forEach((b) => { b.disabled = !ok; });
      if (formGenNote) formGenNote.hidden = ok;
    };
    if (formAvg) { formAvg.addEventListener('input', toggleFormGen); toggleFormGen(); }
  }

  // Round 23: an attached fetch thumbnail/video can be removed from
  // the form — clearing the hidden carry-over field so the board is
  // created without it. (A file input's value can never be set by
  // script, so the carried-over media is shown as a preview instead;
  // uploading a new file replaces it, per the server rule.)
  document.querySelectorAll('[data-remove-review-media]').forEach((btn) => {
    btn.addEventListener('click', () => {
      const kind = btn.dataset.removeReviewMedia;
      const hidden = document.querySelector('[name="review_' + kind + '_path"]');
      if (hidden) hidden.value = '';
      const box = btn.closest('.review-media');
      if (box) box.hidden = true;
    });
  });

  // Fetch loading state (the fetch is a normal POST, so the button shows
  // progress until the review screen loads): "Fetching video… This can
  // take 10–30 seconds… Running both Apify actors and downloading the
  // playable video." — the friend-site wording pattern.
  const fetchForm = document.querySelector('form[action="/boards/fetch"]');
  if (fetchForm) {
    fetchForm.addEventListener('submit', () => {
      const btn = fetchForm.querySelector('button[type="submit"]');
      if (btn) { btn.disabled = true; btn.textContent = 'Fetching video…'; }
      const st = document.getElementById('fetch-status');
      if (st) st.hidden = false;
    });
  }

  // Delete confirmation — an IN-PAGE dialog, not window.confirm():
  // automation browsers auto-dismiss a native confirm() as Cancel,
  // so archive Delete did nothing at all in loop test 22 (and a phone
  // user gets a jarring system popup instead of the app's own sheet).
  // The dialog reuses the bottom-sheet styles; Confirm submits the
  // form for real (form.submit() does not re-fire submit listeners).
  const showConfirmDialog = (message, onConfirm) => {
    const sheet = document.createElement('div');
    sheet.classList.add('bp-sheet');
    sheet.setAttribute('role', 'dialog');
    sheet.setAttribute('aria-modal', 'true');
    const backdrop = document.createElement('div');
    backdrop.classList.add('bp-sheet-backdrop');
    const card = document.createElement('div');
    card.classList.add('bp-sheet-card');
    const text = document.createElement('p');
    text.classList.add('bp-sheet-text');
    text.textContent = message;
    const actions = document.createElement('div');
    actions.style.display = 'flex';
    actions.style.gap = '10px';
    actions.style.justifyContent = 'flex-end';
    actions.style.marginTop = '14px';
    const cancel = document.createElement('button');
    cancel.type = 'button';
    cancel.classList.add('btn');
    cancel.classList.add('btn-ghost');
    cancel.textContent = 'Cancel';
    const ok = document.createElement('button');
    ok.type = 'button';
    ok.classList.add('btn');
    ok.classList.add('btn-primary');
    ok.textContent = 'Delete';
    const close = () => sheet.remove();
    cancel.addEventListener('click', close);
    backdrop.addEventListener('click', close);
    sheet.addEventListener('keydown', (ev) => { if (ev.key === 'Escape') close(); });
    ok.addEventListener('click', () => { close(); onConfirm(); });
    actions.appendChild(cancel);
    actions.appendChild(ok);
    card.appendChild(text);
    card.appendChild(actions);
    sheet.appendChild(backdrop);
    sheet.appendChild(card);
    document.body.appendChild(sheet);
    if (typeof ok.focus === 'function') ok.focus();
  };
  document.querySelectorAll('[data-confirm]').forEach((el) => {
    el.addEventListener('submit', (ev) => {
      if (el.dataset.fxConfirmed) { delete el.dataset.fxConfirmed; return; } // fix216: confirmed submit soft-nav handler ko jaye, dobara dialog nahi
      ev.preventDefault();
      showConfirmDialog(el.dataset.confirm, () => {
        el.dataset.fxConfirmed = '1';
        if (el.requestSubmit) el.requestSubmit(); else el.dispatchEvent(new Event('submit', { bubbles: true, cancelable: true })); // fix325 native submit/loading line nahi, soft handler pakrega
      });
    });
  });

  // PWA: register the service worker. Round 22: call update()
  // explicitly — Chrome's own soft-update check runs at most once
  // every 24h, so without this a deploy's new worker (and its fresh
  // app.js/app.css shell) can sit undiscovered for a day while the
  // phone keeps running the cached old code. update() bypasses that
  // throttle; the new worker then takes over on the next navigation
  // (skipWaiting + clients.claim in sw.js) — no forced reload here,
  // which would lose unsaved Editor Mode work.
  if ('serviceWorker' in navigator) {
    navigator.serviceWorker.register('/sw.js').then((reg) => {
      try { reg.update(); } catch (e) { /* update check failed; cached shell still works */ }
      // fix128/fix346: Home set + profile SAARI videos phone par
      // permanent cache - har video har time loaded, instant play.
      // Server list authoritative hai: new profile Generate ke baad
      // purani URLs prune, nayi sequential download/cache. First
      // video ko compete na kare is liye short delay.
      let fx346SyncTries = 0;
      const syncPermanentVideos = () => {
        if (navigator.storage && navigator.storage.persist) navigator.storage.persist().catch(() => {});
        fetch('/api/permanent-videos', { credentials: 'same-origin' })
          .then((res) => res.ok && (res.headers.get('content-type') || '').includes('application/json') ? res.json() : null)
          .then((data) => {
            if (!data || !Array.isArray(data.urls)) return;
            const worker = navigator.serviceWorker.controller || reg.active || reg.waiting || reg.installing;
            if (worker) worker.postMessage({ type: 'SYNC_PERMANENT_VIDEOS', urls: data.urls, complete: data.missing === 0 }); // fix257 complete bundle par hi prune
            // fix346: server warm-up abhi videos la raha ho to sync
            // dobara try hoti rahe (20s, bounded) - nayi ready files
            // phone cache mein khud aa jayen, reopen ka wait nahi.
            if (data.missing > 0 && fx346SyncTries < 45) {
              fx346SyncTries++;
              setTimeout(syncPermanentVideos, 20000);
            } else if (data.missing === 0) fx346SyncTries = 0;
          }).catch(() => {});
      };
      setTimeout(syncPermanentVideos, 1500); // fix257: first paint ke baad background warm, block nahi
      // fix240: soft login/fetch/generate ke baad bhi weekly bundle
      // phone cache mein sync ho (pehle sirf full page load par hota
      // tha - soft login par Home videos stored nahi hoti theen).
      // Throttle 60s: har page swap par server hammer nahi, cache
      // hit wali urls SW khud skip kar deta hai (haftay mein ek dafa
      // download, phir stored).
      let fx240SyncAt = Date.now();
      document.addEventListener('fx:page', () => {
        if (Date.now() - fx240SyncAt < 60000) return;
        fx240SyncAt = Date.now();
        setTimeout(syncPermanentVideos, 1500);
      });
      // fix148: naya shell (CSS/JS) phone par foran dikhe - controller
      // badle to ek dafa reload (per version guard), Editor Mode mein
      // kabhi nahi taake unsaved kaam na jaye. fix147 phone par cache
      // ki wajah se nahi dikha tha.
      // fix177 (user 2026-12-12 14:39): loading line FULL hide, sab
      // pages, splash par bhi. location.reload kabhi nahi - wahi
      // Chrome ki upar wali line lata tha. Naya shell mile to soft
      // refresh (CSS + page swap, bina navigation) - line ka mauqa
      // hi nahi. Editor Mode mein kabhi nahi.
      let fx177HadController = !!navigator.serviceWorker.controller;
      const fx177Soft = () => {
        try {
          if (location.search.includes('mode=edit')) return;
          const k = 'fx177-shell-' + SHELL_VERSION;
          if (sessionStorage.getItem(k)) return;
          sessionStorage.setItem(k, '1');
          if (window.__fxSoftRefresh) window.__fxSoftRefresh();
        } catch (e) { /* soft fail - wahi page, line kabhi nahi */ }
      };
      navigator.serviceWorker.addEventListener('controllerchange', () => {
        setTimeout(syncPermanentVideos, 4000);
        if (!fx177HadController) { fx177HadController = true; return; }
        fx177Soft();
      });
      // fix177: naya worker open page ko takeover nahi karta (sw.js
      // skipWaiting/claim nahi), is liye foreground par shell version
      // check - naya ho to soft refresh, reload/line kabhi nahi.
      let fx177CheckedAt = 0;
      const fx177CheckShell = () => {
        const now = Date.now();
        if (now - fx177CheckedAt < 60000) return;
        fx177CheckedAt = now;
        fetch('/sw.js', { credentials: 'same-origin', cache: 'no-store' })
          .then((r) => r.ok ? r.text() : '')
          .then((t) => {
            const m = /insight-studio-v\d+/.exec(t || '');
            if (m && m[0] !== SHELL_VERSION) fx177Soft();
          }).catch(() => {});
      };
      document.addEventListener('visibilitychange', () => {
        if (!document.hidden) { try { reg.update(); } catch (e) {} fx177CheckShell(); }
      });
    }).catch(() => { /* offline/PWA unavailable; app still works */ });
  }

  // PWA install prompt (dashboard "Install Insights Editor" card).
  const installBtn = document.getElementById('install-btn');
  const installState = document.getElementById('install-state');
  let deferredPrompt = null;
  const setInstalled = () => {
    if (installState) installState.textContent = 'Installed — Insights Editor is on your home screen and opens standalone.';
    if (installBtn) installBtn.hidden = true;
  };
  if (window.matchMedia && window.matchMedia('(display-mode: standalone)').matches) setInstalled();
  window.addEventListener('appinstalled', setInstalled);
  window.addEventListener('beforeinstallprompt', (ev) => {
    ev.preventDefault();
    deferredPrompt = ev;
    if (installBtn) installBtn.hidden = false;
    if (installState) installState.textContent = 'Ready to install — tap Install to add Insights Editor to your home screen.';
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
        updateAgeTotals();
        return;
      }
      // Round 19: manual row reorder (↑/↓). Traffic / Search /
      // Locations have no move buttons (value-desc auto-sort wins
      // there, enforced server-side on save); Gender pins Other last.
      const moveBtn = ev.target.closest('.row-up, .row-down');
      if (moveBtn) {
        const row = moveBtn.closest('tr, .ed-row');
        const g = moveBtn.closest('.dp-group');
        if (!row || !g) return;
        if (moveRow(row, moveBtn.classList.contains('row-up')) && g.dataset.kind === 'gender') pinGenderOtherLast(g);
        updateAgeTotals();
      }
    });
    // Live % bars on the create form's audience rows.
    createPane.addEventListener('input', (ev) => {
      if (ev.target.classList.contains('ed-val')) {
        const row = ev.target.closest('.ed-row');
        const fill = row && row.querySelector('.ed-bar-fill');
        if (fill) fill.style.width = Math.max(0, Math.min(100, parseFloat(ev.target.value) || 0)) + '%';
      }
      updateAgeTotals();
    });
    // Round 19: viewer-type + gender auto-complement on COMMIT
    // (blur/Enter — never mid-typing). Last-edited side wins.
    // Round 20: every audience % field also clamps to 0–100 here.
    createPane.addEventListener('focusout', (ev) => {
      const g = ev.target.closest ? ev.target.closest('.dp-group') : null;
      if (!g || !g.dataset.kind || !ev.target.classList.contains('ed-val')) return;
      commitAudienceVal(g, ev.target);
    });
    createPane.addEventListener('keydown', (ev) => {
      if (ev.key !== 'Enter') return;
      const g = ev.target && ev.target.closest ? ev.target.closest('.dp-group') : null;
      if (!g || !g.dataset.kind || !ev.target.classList.contains('ed-val')) return;
      commitAudienceVal(g, ev.target);
    });
  }

  // ---------- Round 19 (GAP 15): grouped city drill-down ----------
  // Cities live grouped UNDER their country (.city-group) — in the
  // Create form and in Editor Mode alike, so one delegated handler
  // covers both (the two pages never coexist). The group heading
  // input (.city-parent) is un-named; each city row carries its
  // parent in a hidden input, so the posted shape
  // (children[parent/label/pct][]) is unchanged.
  const blankCityRow = (grp) => {
    const row = document.createElement('div');
    row.setAttribute('class', 'city-row');
    const hidden = document.createElement('input');
    hidden.setAttribute('type', 'hidden');
    hidden.setAttribute('class', 'city-parent-hidden');
    hidden.setAttribute('name', 'children[parent][]');
    const head = grp.querySelector('.city-parent');
    hidden.value = head ? head.value : '';
    row.appendChild(hidden);
    const label = document.createElement('input');
    label.setAttribute('class', 'in');
    label.setAttribute('name', 'children[label][]');
    label.setAttribute('placeholder', 'City');
    label.setAttribute('aria-label', 'City');
    row.appendChild(label);
    const pct = document.createElement('input');
    pct.setAttribute('class', 'in');
    pct.setAttribute('name', 'children[pct][]');
    pct.setAttribute('type', 'text');
    pct.setAttribute('inputmode', 'decimal');
    pct.setAttribute('placeholder', '%');
    pct.setAttribute('aria-label', 'City share %');
    row.appendChild(pct);
    const del = document.createElement('button');
    del.setAttribute('type', 'button');
    del.setAttribute('class', 'city-del');
    del.setAttribute('title', 'Delete city');
    del.textContent = '✕';
    row.appendChild(del);
    return row;
  };
  document.addEventListener('click', (ev) => {
    const addCity = ev.target.closest ? ev.target.closest('.city-add') : null;
    if (addCity) {
      const grp = addCity.closest('.city-group');
      if (!grp) return;
      grp.appendChild(blankCityRow(grp));
      return;
    }
    const addGroup = ev.target.closest ? ev.target.closest('[data-city-add-group]') : null;
    if (addGroup) {
      const wrap = addGroup.closest('.city-groups');
      if (!wrap) return;
      const grp = document.createElement('div');
      grp.setAttribute('class', 'city-group');
      const head = document.createElement('div');
      head.setAttribute('class', 'city-group-head');
      const parent = document.createElement('input');
      parent.setAttribute('class', 'in city-parent');
      parent.setAttribute('placeholder', 'Country');
      parent.setAttribute('aria-label', 'Country');
      head.appendChild(parent);
      const btn = document.createElement('button');
      btn.setAttribute('type', 'button');
      btn.setAttribute('class', 'btn btn-ghost btn-sm city-add');
      btn.textContent = '+ Add city';
      head.appendChild(btn);
      grp.appendChild(head);
      wrap.insertBefore(grp, addGroup);
      // A new group starts with one blank city row (same as the old
      // flat table's one blank row).
      grp.appendChild(blankCityRow(grp));
      return;
    }
    const delBtn = ev.target.closest ? ev.target.closest('.city-del') : null;
    if (delBtn) {
      const row = delBtn.closest('.city-row');
      const grp = delBtn.closest('.city-group');
      if (!row || !grp) return;
      const rows = grp.querySelectorAll('.city-row');
      if (rows.length <= 1) {
        row.querySelectorAll('input').forEach(i => { if (i.type !== 'hidden') i.value = ''; });
      } else row.remove();
    }
  });
  // Renaming a country re-parents its whole group: the heading input
  // syncs every hidden parent input under it on every keystroke (a
  // rename is a label edit, never a sort — no reorder happens here).
  document.addEventListener('input', (ev) => {
    if (!ev.target.classList || !ev.target.classList.contains('city-parent')) return;
    const grp = ev.target.closest ? ev.target.closest('.city-group') : null;
    if (!grp) return;
    grp.querySelectorAll('.city-parent-hidden').forEach(h => { h.value = ev.target.value; });
  });

  // ---------- Phase 2: board detail ----------
  const fmtMmss = (s) => {
    s = Math.round(Math.max(0, s || 0));
    const m = Math.floor(s / 60), sec = s % 60;
    return String(m).padStart(2, '0') + ':' + String(sec).padStart(2, '0');
  };
  // Server-matching format for summary times ("0:07", not "00:07") —
  // the same value must read the same in view mode and in the editor.
  // FLOOR, like the server's fmt_mmss: 5.7s is "0:05", not "0:06".
  const fmtMss = (s) => {
    s = Math.floor(Math.max(0, s || 0));
    return Math.floor(s / 60) + ':' + String(s % 60).padStart(2, '0');
  };
  const parseMmss = (v) => {
    if (v == null || v === '') return null;
    if (!isNaN(parseFloat(v)) && !String(v).includes(':')) return parseFloat(v);
    // Fractional seconds too ("0:07.5"), like the server's parse_mmss —
    // a row whose time does not parse is dropped from the curve, so
    // dropping it here silently reshapes the derivation.
    const mm = String(v).match(/^(\d+):(\d{1,2})(\.(\d+))?$/);
    return mm ? parseInt(mm[1], 10) * 60 + parseInt(mm[2], 10) + (mm[4] ? parseFloat('0.' + mm[4]) : 0) : null;
  };

  // ---- Round 19 shared helpers (editor + create form) ----
  // Per-kind axis labels for the Key metrics trend chart — the JS twin
  // of PHP fmt_axis_for(): views 27.8K, total play 28.68, avg watch 9,
  // watched-full 0.7%, new followers 3.
  const fmtTrendAxis = (kind, v) => {
    if (kind === 'total_play' || kind === 'trend_total_play') return (Math.round(v * 100) / 100).toFixed(2);
    if (kind === 'avg_watch' || kind === 'trend_avg_watch') return String(Math.round(v));
    if (kind === 'watched_full' || kind === 'trend_watched_full') return (v === 0 ? '0' : String(Math.round(v * 10) / 10)) + '%';
    if (kind === 'new_followers' || kind === 'trend_new_followers') return String(Math.round(v));
    // Views: compact K/M, same as the editor's fmtAxis (which lives in
    // the editor scope — this helper is shared, so it inlines it).
    v = parseFloat(v);
    const trimNum = (x) => { let s = x.toFixed(1); if (s.indexOf('.') !== -1) s = s.replace(/0+$/, '').replace(/\.$/, ''); return s; };
    if (v >= 1e6) return trimNum(v / 1e6) + 'M';
    if (v >= 1e3) return trimNum(v / 1e3) + 'K';
    return String(Math.round(v));
  };
  // Move one row up/down inside its group (tr or .ed-row). Skips
  // non-row siblings (e.g. the "+ Add row" button in .ed-rows).
  const moveRow = (row, up) => {
    if (!row || !row.parentElement) return false;
    const isRow = (el) => el && el.matches && el.matches('tr, .ed-row');
    let sib = up ? row.previousElementSibling : row.nextElementSibling;
    while (sib && !isRow(sib)) sib = up ? sib.previousElementSibling : sib.nextElementSibling;
    if (!sib) return false;
    if (up) row.parentElement.insertBefore(row, sib);
    else row.parentElement.insertBefore(sib, row);
    return true;
  };
  // Gender "Other" is ALWAYS last (round 19 follow-up): after any
  // manual reorder in a gender group, the row labelled 'Other'
  // (case-insensitive) moves back to the bottom, before the + Add
  // button. Gender is never value-sorted.
  const pinGenderOtherLast = (g) => {
    if (!g) return;
    const rows = [...g.querySelectorAll('.ed-row')];
    const other = rows.find(r => {
      const l = r.querySelector('.ed-label');
      return l && l.value.trim().toLowerCase() === 'other';
    });
    if (!other || rows[rows.length - 1] === other) return;
    const addBtn = g.querySelector('.dp-add');
    if (addBtn) g.insertBefore(other, addBtn); else g.appendChild(other);
  };
  // Viewer-type auto-complement on COMMIT (blur/Enter — never on
  // input, per the round-8/9 lesson): editing one side of a pair sets
  // the other to 100 − value, clamped 0–100. Last-edited side wins.
  // Labels are matched by name; a renamed label skips complement for
  // that pair (the server warning still guards the total).
  const complementViewerTypePair = (group, editedInput) => {
    if (!group || !editedInput) return;
    const row = editedInput.closest('.ed-row');
    const labelEl = row && row.querySelector('.ed-label');
    const label = labelEl ? labelEl.value.trim() : '';
    const pair = { 'New viewers': 'Returning viewers', 'Returning viewers': 'New viewers',
      'Followers': 'Non-followers', 'Non-followers': 'Followers' }[label];
    let v = parseFloat(editedInput.value);
    if (!pair || isNaN(v)) return;
    v = Math.max(0, Math.min(100, v));
    editedInput.value = String(Math.round(v * 10) / 10);
    group.querySelectorAll('.ed-row').forEach(r => {
      const l = r.querySelector('.ed-label');
      if (r !== row && l && l.value.trim() === pair) {
        const inp = r.querySelector('.ed-val');
        if (inp) inp.value = String(Math.round((100 - v) * 10) / 10);
      }
    });
  };
  // Gender 3-way complement on COMMIT: Male + Female + Other = 100.
  // Other is the remainder bucket — a Male/Female edit recomputes
  // Other = 100 − Male − Female (clamped 0–100; M+F over 100 leaves
  // Other 0 and the group-total warning fires on Save). Editing Other
  // directly adjusts Female instead (last-edited wins).
  const complementGender = (group, editedInput) => {
    if (!group || !editedInput) return;
    const row = editedInput.closest('.ed-row');
    const labelEl = row && row.querySelector('.ed-label');
    const edited = labelEl ? labelEl.value.trim() : '';
    if (!['Male', 'Female', 'Other'].includes(edited)) return;
    const val = (lab) => {
      const r = [...group.querySelectorAll('.ed-row')].find(x => {
        const l = x.querySelector('.ed-label');
        return l && l.value.trim() === lab;
      });
      const inp = r && r.querySelector('.ed-val');
      return inp ? parseFloat(inp.value) : NaN;
    };
    const set = (lab, v) => {
      const r = [...group.querySelectorAll('.ed-row')].find(x => {
        const l = x.querySelector('.ed-label');
        return l && l.value.trim() === lab;
      });
      const inp = r && r.querySelector('.ed-val');
      if (inp) inp.value = String(Math.round(Math.max(0, Math.min(100, v)) * 10) / 10);
    };
    let ev = parseFloat(editedInput.value);
    if (isNaN(ev)) return;
    ev = Math.max(0, Math.min(100, ev));
    editedInput.value = String(Math.round(ev * 10) / 10);
    if (edited === 'Other') {
      const m = val('Male');
      if (!isNaN(m)) set('Female', 100 - m - ev);
    } else {
      const m = val('Male'), f = val('Female');
      if (!isNaN(m) && !isNaN(f)) set('Other', 100 - m - f);
    }
  };
  // Round 20: clamp ONE audience % field to 0–100 on COMMIT (the
  // field itself, not just its bar). Loop test 19: a typed 150 stayed
  // in the field while only the bar capped at 100%. Every .ed-val is
  // a percentage, so the clamp is safe for every audience kind. Only
  // an out-of-range value is rewritten — an in-range typed value
  // ("0.0") stays exactly as typed (round 4 pins that).
  const clampPctInput = (inp) => {
    if (!inp) return;
    const v = parseFloat(inp.value);
    if (isNaN(v)) return;
    if (v < 0) inp.value = '0';
    else if (v > 100) inp.value = '100';
  };
  // Round 20: the per-input commit for an audience % field — clamp
  // the field, then run the kind's auto-complement. Complement only
  // writes input VALUES (never reorders rows), so it must run on EVERY
  // commit even when the sort below is skipped (pointer down, blur
  // into a row button, focus still in the row) — loop test 19 proved
  // the old order (sort guards first, complement last) swallowed the
  // complement whenever the user clicked/tapped into the next field.
  const commitAudienceVal = (group, editedInput) => {
    if (!group || !editedInput) return;
    clampPctInput(editedInput);
    if (group.dataset.kind === 'viewer_type') complementViewerTypePair(group, editedInput);
    if (group.dataset.kind === 'gender') complementGender(group, editedInput);
  };
  // Round 19 Age total: live running total of the five age buckets.
  // Display only — no bucket is ever auto-adjusted. Empty form shows
  // "—"; a total outside 99–101 gets the "should total 100%" hint
  // (the same range the server warning uses on Save).
  const updateAgeTotals = () => {
    document.querySelectorAll('[data-age-total]').forEach(el => {
      const scope = el.closest('form') || document;
      const inputs = [...scope.querySelectorAll('.dp-group[data-kind="age"] .ed-val')];
      const filled = inputs.filter(i => i.value.trim() !== '');
      if (!filled.length) { el.textContent = 'Age total: —'; return; }
      const sum = inputs.reduce((a, i) => a + (parseFloat(i.value) || 0), 0);
      const s = String(Math.round(sum * 10) / 10);
      el.textContent = (sum >= 99 && sum <= 101) ? ('Age total: ' + s + '%') : ('Age total: ' + s + '% — should total 100%');
    });
  };

  // Round 73: graph playhead — the thin vertical line through the curve
  // point at the current playback time, with the dot on the curve (real
  // TikTok). The playhead is ALWAYS visible, at the current position,
  // paused or playing (user correction 2026-12-06 ~11:34: paused at
  // t=0 the dot sits at the first point, top of the graph, with the
  // line below it; while playing it travels along the curve in sync
  // with the scrubber below). The dot IS the first data dot (earliest
  // t, r=7) — no second dot is added on top of it. The curve y comes
  // from the RENDERED .chart-line polyline (the visible Catmull-Rom
  // curve), so the dot sits exactly on the line it follows; the x
  // uses the same plot math as Chart::pctCurve (pad 10, rm 68) and the
  // editor's drag code — if these drift, the playhead drifts off the
  // scrubber. In Editor Mode the dots are drag handles and must NOT
  // move, so moveDot=false there (only the line tracks).
  const CURVE_PLOT_RM = 68;
  const playheadX = (svg, t) => {
    if (!svg || !svg.viewBox || !svg.viewBox.baseVal) return 10;
    const W = svg.viewBox.baseVal.width || 640;
    const dur = parseFloat(svg.dataset.duration) || 0;
    return 10 + Math.min(1, Math.max(0, dur > 0 ? t / dur : 0)) * (W - 20 - CURVE_PLOT_RM);
  };
  const playheadY = (svg, x) => {
    const poly = svg ? svg.querySelector('.chart-line') : null;
    const pts = poly ? poly.getAttribute('points') : '';
    if (!pts) return null;
    const pairs = pts.trim().split(/\s+/).map(s => s.split(',').map(Number))
      .filter(p => p.length === 2 && isFinite(p[0]) && isFinite(p[1]));
    if (pairs.length < 2) return null;
    if (x <= pairs[0][0]) return pairs[0][1];
    for (let i = 1; i < pairs.length; i++) {
      if (x <= pairs[i][0]) {
        const x0 = pairs[i - 1][0], y0 = pairs[i - 1][1], x1 = pairs[i][0], y1 = pairs[i][1];
        return x1 === x0 ? y1 : y0 + (y1 - y0) * ((x - x0) / (x1 - x0));
      }
    }
    return pairs[pairs.length - 1][1];
  };
  const positionPlayhead = (svg, t, moveDot) => {
    if (!svg) return;
    const line = svg.querySelector('.chart-playhead-line');
    const x = playheadX(svg, t);
    if (line) { line.setAttribute('x1', x.toFixed(1)); line.setAttribute('x2', x.toFixed(1)); }
    if (!moveDot) return;
    const y = playheadY(svg, x);
    if (y === null) return;
    // The playhead dot is the first data dot (earliest t) — the one
    // real TikTok shows prominent at the curve start. The stored rows
    // are time-sorted on blur/drag (and the fetch/seed data is sorted),
    // so the earliest dot is the prominent r=7 one.
    let first = null, firstT = Infinity;
    svg.querySelectorAll('circle.chart-point-drag').forEach(c => {
      const ct = parseFloat(c.getAttribute('data-t'));
      if (isFinite(ct) && ct < firstT) { firstT = ct; first = c; }
    });
    if (first) { first.setAttribute('cx', x.toFixed(1)); first.setAttribute('cy', y.toFixed(1)); }
  };

  // Scrub sliders (view mode): interpolate % from stored points, update
  // the readout, and move the video preview to that timestamp. The sync
  // runs both ways (player round 13): dragging the slider seeks the
  // video, and while the video plays its timeupdate moves the slider +
  // readout; on end the scrubber returns to 0 with the replay. No
  // video: the slider still updates the label.
  document.querySelectorAll('[data-scrub]').forEach((slider) => {
    const kind = slider.dataset.scrub;
    const read = document.querySelector('[data-scrub-read="' + kind + '"]');
    let points = [];
    try { points = JSON.parse(slider.dataset.points || '[]'); } catch (e) { points = []; }
    points = points.map(p => ({ t: parseFloat(p.t), pct: parseFloat(p.pct) })).sort((a, b) => a.t - b.t);
    const card = slider.closest('.bp-card, .card');
    const video = card ? card.querySelector('video[data-scrub-video]') : null;
    // Round 73: the graph above this scrubber carries the playhead.
    const svg = card ? card.querySelector('svg[data-curve]') : null;
    let scrubbing = false;
    // Readout + thumb for a time t, without seeking (shared by the
    // slider's own input and the video's timeupdate).
    const showAt = (t) => {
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
      // No curve points (the fetch review preview): the readout is
      // just the time — there is no retention % to show.
      if (read) read.textContent = points.length ? fmtMmss(t) + ' (' + (Math.round(pct * 10) / 10) + '%)' : fmtMmss(t);
      slider.value = String(t);
      // Round 30: the played part of the track fills BLACK behind the
      // thumb (real TikTok — sampled pure #000 from the reference
      // recording). --fill drives the track gradient in app.css
      // (WebKit) / ::-moz-range-progress (Firefox). frac*100% ends
      // at the thumb's centre: the half-thumb overhangs cancel at
      // both ends, so the fill meets the thumb exactly at 0 and 100%.
      const dur = parseFloat(slider.max) || 0;
      slider.style.setProperty('--fill', (dur > 0 ? (Math.min(1, Math.max(0, t / dur)) * 100).toFixed(2) : '0') + '%');
      // Round 73: the graph playhead travels with the clock (and with
      // a scrub) — the line + the first dot follow the video time.
      positionPlayhead(svg, t, true);
    };
    const update = () => {
      const t = parseFloat(slider.value) || 0;
      showAt(t);
      if (video && isFinite(video.duration)) {
        try { video.currentTime = Math.min(t, video.duration); } catch (e) { /* not ready */ }
      }
    };
    slider.addEventListener('input', () => { scrubbing = true; update(); });
    slider.addEventListener('change', () => { scrubbing = false; });
    slider.addEventListener('pointerdown', () => { scrubbing = true; });
    slider.addEventListener('pointerup', () => { scrubbing = false; });
    slider.addEventListener('pointercancel', () => { scrubbing = false; });
    // Round 16: a drag released OFF the slider never fires the
    // slider's own pointerup, so the flag sticks and every later
    // timeupdate is skipped — the thumb + label freeze for the whole
    // playback. A pointerup anywhere ends the drag.
    document.addEventListener('pointerup', () => { scrubbing = false; });
    update();
    if (video) {
      // While the video plays, the thumb + label follow its clock —
      // but never fight the user mid-drag.
      video.addEventListener('timeupdate', () => { if (!scrubbing) showAt(video.currentTime || 0); });
      // Round 16: sync the thumb + label the instant playback starts,
      // on the same tick as the label. The first timeupdate arrives
      // ~250ms after play(), and until then the thumb sat at its old
      // position while the video clock had already moved (loop test
      // 15: the label jumped to 00:00 (92.6%) while the thumb briefly
      // stayed). Guarded by the same mid-drag rule as timeupdate.
      video.addEventListener('play', () => { if (!scrubbing) showAt(video.currentTime || 0); });
      // The video replays from the start, so the scrubber does too.
      video.addEventListener('ended', () => showAt(0));
    }
  });

  // Round 17: the review player's duration follows the VIDEO FILE,
  // not the actor's integer. The actor reports duration as an
  // integer (47 for a 47.97s video), so the fetch player showed
  // "00:47" while the board players (corrected duration 47.97)
  // showed "00:48" (loop test 16). On loadedmetadata the scrubber
  // max + end label + Duration row follow the file's real duration
  // (47.97 -> "00:48", matching the "47.97s" badge); the same sync
  // runs at once if the metadata is already loaded. The board
  // scrubbers are NOT synced — their duration is the user's
  // corrected value, which stays authoritative. preload="metadata"
  // is enough: it yields loadedmetadata (and the first frame) — no
  // need for preload="auto" and its extra download on every fetch
  // review; the thumbnail cover above hides any wait in any case.
  const reviewVideo = document.getElementById('review-video');
  if (reviewVideo) {
    const syncReviewDuration = () => {
      const d = reviewVideo.duration;
      if (!isFinite(d) || d <= 0) return;
      const slider = document.querySelector('[data-scrub="review"]');
      if (slider) slider.setAttribute('max', String(d));
      const end = document.querySelector('[data-scrub-end="review"]');
      if (end) end.textContent = fmtMmss(d);
      const durRow = document.querySelector('[data-review-duration]');
      if (durRow) durRow.textContent = (Math.round(d * 100) / 100).toString() + 's';
    };
    reviewVideo.addEventListener('loadedmetadata', syncReviewDuration);
    if (isFinite(reviewVideo.duration) && reviewVideo.duration > 0) syncReviewDuration();
  }

  // fix142: Location/Other/Gender sheets ka handler ab delegated hai
  // (neeche board-tabs IIFE ke baad) - DOMContentLoaded par direct
  // binding SPA swap ke baad dead ho jati thi, arrows kaam nahi karte thay.

  // Video preview play overlay (player round 13): a clean screen — no
  // native controls, no progress/time inside the frame. Tap the white
  // triangle or the video to play (the triangle hides while playing);
  // tap again to pause exactly where it reached (the triangle returns);
  // tap again to resume; on end the triangle returns and tapping
  // replays from the start. The overlay state follows the video's real
  // play/pause/ended events, not just the click.
  // The triangle ALWAYS shows on a still (user reversal 2026-12-04:
  // he shows the board in screen recordings, so the thumbnail +
  // triangle look matters even when there is no video) — the round-10
  // "no dead play button on a still" rule is reversed for this case.
  // fix142: delegated (SPA swap ke baad bhi play/poster kaam kare -
  // direct binding naye DOM par dead thi). Poster thumbnail instant
  // dikhta hai, video peeche load hota hai; ready/play par poster
  // hat jata hai, error par poster still ban jata hai, black kabhi nahi.
  document.addEventListener('click', (ev) => {
    const wrap = ev.target.closest && ev.target.closest('.bp-video');
    if (!wrap) return;
    const video = wrap.querySelector('video[data-scrub-video]');
    const btn = wrap.querySelector('button.bp-play');
    if (!video || !btn || video.hidden || video.error) return;
    if (video.paused) video.play().catch(() => {}); else video.pause();
  });
  const bpReady = (ev) => {
    const v = ev.target;
    if (!v.matches || !v.matches('video[data-scrub-video]')) return;
    const wrap = v.closest('.bp-video');
    if (wrap) wrap.classList.add('ready');
  };
  document.addEventListener('loadeddata', bpReady, true);
  document.addEventListener('canplay', bpReady, true);
  const bpPlaying = (ev) => {
    const v = ev.target;
    if (!v.matches || !v.matches('video[data-scrub-video]')) return;
    const wrap = v.closest('.bp-video');
    if (wrap) { wrap.classList.add('ready'); wrap.classList.add('playing'); }
    const btn = wrap && wrap.querySelector('button.bp-play');
    if (btn) btn.setAttribute('aria-label', 'Pause video');
  };
  document.addEventListener('play', bpPlaying, true);
  document.addEventListener('playing', bpPlaying, true);
  document.addEventListener('pause', (ev) => {
    const v = ev.target;
    if (!v.matches || !v.matches('video[data-scrub-video]')) return;
    const wrap = v.closest('.bp-video');
    if (wrap) wrap.classList.remove('playing');
    const btn = wrap && wrap.querySelector('button.bp-play');
    if (btn) btn.setAttribute('aria-label', 'Play video');
  }, true);
  document.addEventListener('ended', (ev) => {
    const v = ev.target;
    if (!v.matches || !v.matches('video[data-scrub-video]')) return;
    try { v.currentTime = 0.01; } catch (e) { /* not ready */ }
    const wrap = v.closest('.bp-video');
    if (wrap) wrap.classList.remove('playing');
  }, true);
  document.addEventListener('error', (ev) => {
    const v = ev.target;
    if (!v.matches || !v.matches('video[data-scrub-video]')) return;
    const wrap = v.closest('.bp-video');
    if (!wrap) return;
    const fb = wrap.querySelector('[data-preview-fallback]');
    if (!fb) return;
    try { v.pause(); } catch (e) { /* not ready */ }
    v.hidden = true; fb.hidden = false; wrap.classList.remove('ready'); wrap.classList.remove('playing');
  }, true);
  // fix246: hero/poster img fail ho jaye (file wipe/slow link) to
  // broken icon/alt kabhi na dikhe - img hide, placeholder/triangle
  // rehta hai. Delegated capture: SPA swap ke baad bhi kaam kare.
  document.addEventListener('error', (ev) => {
    const t = ev.target;
    if (!t || t.tagName !== 'IMG' || !t.closest) return;
    if (t.closest('.bp-thumb') || t.classList.contains('bp-poster') || t.closest('.bp-video')) t.style.display = 'none';
  }, true);
  // fix246: preview video preload=metadata hai taake poster/hero
  // bandwidth na khaye; play area par pointerdown aate hi video
  // warm (preload auto + load) taake click par play instant ho.
  const fx246Warm = (wrap) => {
    const v = wrap && wrap.querySelector('video[data-scrub-video]');
    if (!v || v.error || v.dataset.fx246Warm) return;
    v.dataset.fx246Warm = '1';
    try { v.preload = 'auto'; if (v.readyState < 2) v.load(); } catch (e) {}
  };
  document.addEventListener('pointerdown', (ev) => {
    const wrap = ev.target.closest && ev.target.closest('.bp-video');
    if (wrap) fx246Warm(wrap);
  }, true);
  // Poster paint ke baad idle mein pehla preview khud warm - play
  // click par wait nahi, aur poster se pehle bandwidth bhi nahi.
  const fx246IdleWarm = () => {
    const first = document.querySelector('.bp-video');
    if (first && typeof setTimeout === 'function') setTimeout(() => fx246Warm(first), 1200);
  };
  document.addEventListener('fx:page', fx246IdleWarm);
  fx246IdleWarm();

  // Round 26: INSTANT tab + tile switching (view mode only — Editor
  // Mode keeps its anchor-jump tabs, which have no data-tab). Real
  // TikTok swaps tabs instantly with the header untouched; the old
  // plain-link tabs were full page loads (header re-rendered, the
  // thumbnail reloaded, the browser showed its loading line, and the
  // tapped tab flashed light blue from the default tap highlight).
  // All four sections are server-rendered in the page; switching only
  // toggles `hidden` + the tab classes — no navigation, no fetch, no
  // spinner, and the header (.bp-head/.bp-hero/.bp-tabs) is never
  // touched. The URL still updates (pushState) so refresh / deep link
  // / back-button land on the right tab, and each tab remembers its
  // own scroll position (real TikTok keeps per-tab scroll). A video
  // playing in the tab being left is paused first, so no audio keeps
  // playing behind the new tab. Guards: history/location/scrollTo are
  // only used when they exist (the node test harness has none of
  // them); without JS the links still navigate the old way.
  const tabLinks = Array.from(document.querySelectorAll('.bp-tabs a[data-tab]'));
  if (tabLinks.length) {
    const tabSections = {};
    ['inspiration', 'overview', 'viewers', 'engagement'].forEach((t) => { tabSections[t] = document.getElementById('sec-' + t); });
    const tabScroll = {};
    let currentTab = 'overview';
    tabLinks.forEach((a) => { if (a.classList.contains('on')) currentTab = a.dataset.tab; });
    // Round 44: the sliding underline. The underline is a separate
    // .bp-tab-ink indicator inside the bar (not the links'
    // border-bottom, which teleports). placeInk positions it over the
    // given tab's link (offsetLeft/offsetWidth — layout-relative, so
    // it scrolls with the bar's content); with animate it slides
    // left + width over .3s (CSS transition), matching real TikTok's
    // ~200-400ms slide, while the text weight + content switch
    // immediately in showTab. Without animation (initial placement,
    // resize, webfont load) the transition is suppressed for one
    // frame. .has-ink on the bar hides the links' border-bottom so
    // only the indicator draws; without JS the border stays as the
    // fallback underline.
    const tabBar = tabLinks[0].closest('.bp-tabs');
    const tabInk = tabBar ? tabBar.querySelector('.bp-tab-ink') : null;
    const placeInk = (tab, animate) => {
      if (!tabInk) return;
      const link = tabLinks.filter((a) => a.dataset.tab === tab)[0];
      if (!link || typeof link.offsetLeft !== 'number' || typeof link.offsetWidth !== 'number') return;
      if (!animate) tabInk.style.transition = 'none';
      tabInk.style.left = link.offsetLeft + 'px';
      tabInk.style.width = link.offsetWidth + 'px';
      if (!animate) { void tabInk.offsetWidth; tabInk.style.transition = ''; }
    };
    if (tabInk && tabBar) {
      tabBar.classList.add('has-ink');
      placeInk(currentTab, false);
      // Link widths change when the webfont loads (fallback -> Inter)
      // and on viewport resize — re-place without animating.
      if (typeof document !== 'undefined' && document.fonts && document.fonts.ready && typeof document.fonts.ready.then === 'function') {
        document.fonts.ready.then(() => placeInk(currentTab, false)).catch(() => {});
      }
      if (typeof window !== 'undefined' && window && typeof window.addEventListener === 'function') {
        window.addEventListener('resize', () => placeInk(currentTab, false));
      }
    }
    const queryParam = (q, name) => {
      const parts = String(q || '').replace(/^\?/, '').split('&');
      for (let i = 0; i < parts.length; i++) {
        const kv = parts[i].split('=');
        if (decodeURIComponent(kv[0] || '') === name) return decodeURIComponent(kv[1] || '');
      }
      return '';
    };
    const swapParam = (href, name, value) => {
      const q = href.indexOf('?');
      const base = q >= 0 ? href.slice(0, q) : href;
      const pairs = q >= 0 && href.slice(q + 1) ? href.slice(q + 1).split('&') : [];
      let found = false;
      const out = pairs.map((p) => {
        const kv = p.split('=');
        if (decodeURIComponent(kv[0] || '') === name) { found = true; return name + '=' + encodeURIComponent(value); }
        return p;
      });
      if (!found) out.push(name + '=' + encodeURIComponent(value));
      return base + '?' + out.join('&');
    };
    const pushUrl = (href) => {
      try {
        if (typeof history !== 'undefined' && history && typeof history.pushState === 'function') history.pushState(null, '', href);
      } catch (e) { /* file:// or sandboxed: the page still switched */ }
    };
    const getScrollY = () => (typeof window !== 'undefined' && typeof window.scrollY === 'number') ? window.scrollY : 0;
    const scrollToY = (y) => {
      try {
        if (typeof window !== 'undefined' && typeof window.scrollTo === 'function') window.scrollTo(0, y);
      } catch (e) { /* no-op */ }
    };
    const showTab = (tab, push) => {
      if (!tabSections[tab] || tab === currentTab) return;
      tabScroll[currentTab] = getScrollY();
      if (tabSections[currentTab]) {
        tabSections[currentTab].querySelectorAll('video').forEach((v) => { try { v.pause(); } catch (e) { /* not ready */ } });
      }
      Object.keys(tabSections).forEach((t) => { if (tabSections[t]) tabSections[t].hidden = t !== tab; });
      tabLinks.forEach((a) => {
        const on = a.dataset.tab === tab;
        a.classList.toggle('on', on);
        a.setAttribute('aria-selected', on ? 'true' : 'false');
      });
      currentTab = tab;
      placeInk(tab, true);
      scrollToY(tabScroll[tab] || 0);
      if (push) {
        const link = tabLinks.filter((a) => a.dataset.tab === tab)[0];
        if (link) pushUrl(link.getAttribute('href') || '');
      }
    };
    tabLinks.forEach((a) => a.addEventListener('click', (ev) => { ev.preventDefault(); showTab(a.dataset.tab, true); }));
    // Key metrics tiles: same instant swap for the chart below them.
    // The five trend charts are all server-rendered (one container
    // per tile); tapping a tile only toggles which container shows.
    // The tab links' hrefs are kept in sync (they carry ?tile=), so
    // a later tab switch + refresh keeps the tile the user picked.
    const tileLinks = Array.from(document.querySelectorAll('.bp-km-cell[data-tile]'));
    let showTileFn = null;
    if (tileLinks.length) {
      const tileCharts = {};
      tileLinks.forEach((a) => { tileCharts[a.dataset.tile] = document.querySelector('[data-km-chart="' + a.dataset.tile + '"]'); });
      let currentTile = 'views';
      tileLinks.forEach((a) => { if (a.classList.contains('first')) currentTile = a.dataset.tile; });
      showTileFn = (kind, push) => {
        if (!tileCharts[kind] || kind === currentTile) return;
        Object.keys(tileCharts).forEach((k) => { if (tileCharts[k]) tileCharts[k].hidden = k !== kind; });
        tileLinks.forEach((a) => a.classList.toggle('first', a.dataset.tile === kind));
        currentTile = kind;
        tabLinks.forEach((a) => a.setAttribute('href', swapParam(a.getAttribute('href') || '', 'tile', kind)));
        if (push) {
          const link = tileLinks.filter((a) => a.dataset.tile === kind)[0];
          if (link) pushUrl(link.getAttribute('href') || '');
        }
      };
      tileLinks.forEach((a) => a.addEventListener('click', (ev) => { ev.preventDefault(); showTileFn(a.dataset.tile, true); }));
    }
    // Back/forward: the URL already says which tab + tile — show
    // them without pushing a new entry. (No-op in the node harness:
    // its window.addEventListener is a stub.)
    if (typeof window !== 'undefined' && window && typeof window.addEventListener === 'function') {
      window.addEventListener('popstate', () => {
        const search = (typeof location !== 'undefined' && location && location.search) ? location.search : '';
        const tab = queryParam(search, 'tab') || 'overview';
        const tile = queryParam(search, 'tile') || 'views';
        if (showTileFn) showTileFn(tile, false);
        showTab(tab, false);
      });
    }
  }

  // Round 37: Creation Inspiration pills (view mode only). Tapping a
  // pill switches the active state + the panel below it. Trending
  // shows the fixed six-post list; Similar / Followers have no data
  // source, so they show honest empty states. No navigation, no
  // fetch — the three panels are server-rendered, only `hidden` +
  // the pill classes toggle. (The old pills had no handler at all:
  // tapping them did nothing.)
  const inspPills = Array.from(document.querySelectorAll('[data-insp-pill]'));
  if (inspPills.length) {
    const inspPanels = {};
    ['trending', 'similar', 'followers'].forEach((k) => { inspPanels[k] = document.querySelector('[data-insp-panel="' + k + '"]'); });
    inspPills.forEach((b) => b.addEventListener('click', () => {
      const kind = b.dataset.inspPill;
      inspPills.forEach((x) => {
        const on = x === b;
        x.classList.toggle('on', on);
        x.setAttribute('aria-selected', on ? 'true' : 'false');
      });
      Object.keys(inspPanels).forEach((k) => { if (inspPanels[k]) inspPanels[k].hidden = k !== kind; });
    }));
  }

  // ---------- Editor Mode (only when .editor-on is present) ----------
  const editor = document.querySelector('.board-page.editor-on');
  if (editor) {
    const form = document.getElementById('editor-form');

    // Round 73: graph playhead in Editor Mode — the line follows the
    // video clock (timeupdate / play / ended), but the dots are drag
    // handles and must NOT move (moveDot=false). The line has
    // pointer-events:none (app.css), so it can never block a drag.
    // Cards with a scrub slider are view mode (wired above); only
    // slider-less cards need this wiring.
    document.querySelectorAll('svg[data-curve]').forEach((svg) => {
      const card = svg.closest('.bp-card, .card');
      if (!card || card.querySelector('[data-scrub]')) return;
      const video = card.querySelector('video[data-scrub-video]');
      if (!video) return;
      video.addEventListener('timeupdate', () => positionPlayhead(svg, video.currentTime || 0, false));
      video.addEventListener('play', () => positionPlayhead(svg, video.currentTime || 0, false));
      video.addEventListener('ended', () => positionPlayhead(svg, 0, false));
      positionPlayhead(svg, video.currentTime || 0, false);
    });

    // Round 31 (Failure 1): show the attached file. A chosen video /
    // thumbnail previously gave NO visible feedback — the label just
    // kept saying "Tap to upload", so a save that carried no file
    // looked identical to one that did (the live board lost its video
    // exactly this way: the file never reached the server, yet the
    // save still said "Saved."). The chosen file's name + size now
    // show under the label the moment it is picked, so an empty input
    // is visible before Save — and if the input is ever cleared
    // (reload, stale node), the name disappears with it.
    const fmtSize = (n) => {
      const s = Number(n) || 0;
      if (s >= 1048576) return (Math.round(s / 104857.6) / 10) + ' MB';
      if (s >= 1024) return Math.round(s / 1024) + ' KB';
      return s + ' B';
    };
    [['ed-video'], ['ed-thumb']].forEach(([id]) => {
      const input = document.getElementById(id);
      if (!input) return;
      input.addEventListener('change', () => {
        const label = input.closest('label');
        const nameEl = label && label.parentNode ? label.parentNode.querySelector('[data-upload-name]') : null;
        if (!nameEl) return;
        const f = input.files && input.files[0];
        nameEl.textContent = f ? ('\u2713 ' + f.name + ' (' + fmtSize(f.size) + ')') : '';
      });
    });

    // --- Touched tracking (Bug 2 / Bug 8c): which fields the user
    // actually typed in. A placeholder value the user reviews and saves
    // unchanged is still a correction (its Draft marker must clear), and
    // a summary the user typed must never be overwritten by a curve
    // recompute. Only real typing marks a field touched — programmatic
    // .value sets (mirroring, auto-complement, redraws) don't fire input
    // events, so they never mark anything.
    const touchedInput = document.getElementById('editor-touched');
    const touchedSet = new Set();
    const sectionKeyFor = (el) => {
      const m = el.name.match(/^metrics\[([^\]]+)\]/);
      if (m) return 'metrics.' + m[1];
      const a = el.name.match(/^audience\[([^\]]+)\]/);
      if (a) return 'audience.' + a[1];
      const g = el.closest ? el.closest('.dp-group') : null;
      if (g && g.dataset.kind) return g.dataset.kind;
      return el.name || '';
    };
    const markTouched = (el) => {
      const key = sectionKeyFor(el);
      if (!key) return;
      touchedSet.add(key);
      if (touchedInput) touchedInput.value = [...touchedSet].sort().join(',');
    };

    // Duplicated scalar fields only (headline counts <-> key-metrics
    // tiles share names like metrics[views]). List rows share ONE name
    // per column (series[value][], retention[pct][]...) — syncing those
    // overwrote the WHOLE list with a single row's value (Bug 1).
    // Never sync [] names.
    if (form) {
      form.addEventListener('input', (ev) => {
        const el = ev.target;
        if (!el.name) return;
        if (!el.name.endsWith('[]')) {
          form.querySelectorAll('[name="' + CSS.escape(el.name) + '"]').forEach((other) => {
            if (other !== el) other.value = el.value;
          });
        }
        markTouched(el);
        const dpG = el.closest ? el.closest('.dp-group') : null;
        if (dpG && dpG.dataset.kind) syncTyped(dpG.dataset.kind); // fix220
        // Posted-on and Updated-on are fully independent values: editing
        // one must never move the other (the old code copied posted_date
        // into metrics_updated_on on every keystroke).
        // A duration change rescales every time-based chart (retention,
        // likes) to the new length — the old code read only the
        // static svg dataset duration, so likes kept ending at the old time.
        if (el.name === 'metrics[video_duration_s]') {
          ['retention', 'likes_series'].forEach(redrawChart);
        }
      });
      // Paste-path backup: some automation sets .value without firing
      // 'input' — a 'change' (blur after an edit) still marks the
      // field touched, so a pasted summary still wins over a curve
      // recompute. The server-side diff check is the final safety net.
      form.addEventListener('change', (ev) => {
        if (ev.target && ev.target.name) markTouched(ev.target);
        const g = ev.target && ev.target.closest ? ev.target.closest('.dp-group') : null;
        if (!g || !g.dataset.kind) return;
        // Round 20: complement + clamp run here too — the
        // paste/automation path may fire change without focusout, and
        // they only write input values, so no sort guard applies.
        // Round 21: refresh the preview labels in the same render.
        if (ev.target.classList && ev.target.classList.contains('ed-val')) {
          commitAudienceVal(g, ev.target);
          refreshBars();
          refreshPreviews();
          updateAgeTotals();
        }
        // REMAINING 5: a time edit that fires 'change' (automation /
        // paste path) without a focusout must still re-sort at once.
        // Same guard as the focusout sort: never sort under a
        // row-button pointer (the mousedown flag is still armed then),
        // never sort while focus is still inside the edited row, and
        // never sort while a tap/click is in flight. A skipped sort is
        // deferred (round 20), not dropped.
        if (rowBtnArmed) { deferSort(g.dataset.kind); return; }
        const ae = (typeof document !== 'undefined' && document.activeElement) || null;
        const row = rowOf(ev.target);
        if (row && ae && ae.closest && ae.closest('tr, .ed-row, .city-row') === row) { deferSort(g.dataset.kind); return; }
        // Round 21: same refinement as the focusout sort — a tap in
        // flight defers only when focus is unknown or still inside
        // this group; a change whose focus already moved outside the
        // group sorts now.
        if (pointerDown && (!ae || !ae.closest || ae.closest('.dp-group') === g)) { deferSort(g.dataset.kind); return; }
        sortTableRows(g.dataset.kind);
        redrawChart(g.dataset.kind);
        flushPendingSorts();
      });
    }

    // Date fields are plain text inputs (typeable on a phone) with a
    // small calendar button that opens the native picker and copies the
    // chosen date back into the text field.
    editor.querySelectorAll('.date-pick-btn').forEach((btn) => {
      btn.addEventListener('click', () => {
        const native = editor.querySelector('[data-date-source="' + btn.dataset.dateTarget + '"]');
        if (!native) return;
        if (native.showPicker) { try { native.showPicker(); return; } catch (e) { /* fall through */ } }
        native.click();
      });
    });
    editor.querySelectorAll('.date-native').forEach((native) => {
      native.addEventListener('change', () => {
        const target = form ? form.querySelector('[name="' + native.dataset.dateSource + '"]') : null;
        if (target && native.value) { target.value = native.value; markTouched(target); }
      });
    });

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
    // fix220: keep the prefilled typed-values textarea in sync with
    // its data-point table. Untouched, it held the OLD placeholder
    // values and overwrote table/drag edits on Save (graph decay
    // regeneration). Server also guards this; sync keeps UI honest.
    const syncTyped = (kind) => {
      const map = { series: 'views', retention: 'retention', likes_series: 'likes' };
      const tk = map[kind] || (kind && kind.indexOf('trend_') === 0 ? kind.slice(6) : null);
      if (!tk) return;
      const ta = document.getElementById('typed-' + tk);
      if (ta) ta.value = readRows(kind).map((r) => r.b).filter((v) => v !== '').join(', ');
    };
    // REMAINING 2 (drift): a derived summary must be recomputed ONLY
    // when its curve rows change. A duration change rescales the chart
    // geometry but must not rewrite a stored summary — the same curve
    // divided by a longer duration silently moves the value (live bug:
    // a fetched 47s video corrected to 47.97s moved avg watched
    // 8.7% -> 8.5% before the user touched it, and Save then stored
    // the recomputed value as if the user had typed it).
    // lastDerived[kind] is the row signature the summaries were last
    // derived from; it is seeded from the stored rows at editor open
    // (see the seeding block before refreshBars() below). A kind whose
    // summaries are all blank keeps no signature, so the first redraw
    // still fills the missing values once from its curve.
    const lastDerived = {};
    const curveSigFor = (kind) => {
      const rs = readRows(kind)
        .map((r) => ({ t: parseMmss(r.a), pct: parseFloat(r.b) }))
        .filter((r) => r.t !== null && !isNaN(r.t) && !isNaN(r.pct));
      rs.sort((a, b) => a.t - b.t);
      return JSON.stringify(rs.map((r) => [r.t, r.pct]));
    };
    const summariesBlank = (kind) => {
      if (!form) return false;
      const names = kind === 'retention'
        ? ['avg_watched_pct', 'most_stopped_at', 'watched_full_pct']
        : (kind === 'likes_series' ? ['most_liked_at'] : []);
      if (!names.length) return false;
      return names.every((n) => {
        const el = form.querySelector('[name="metrics[' + n + ']"]');
        return !el || el.value.trim() === '';
      });
    };
    // Write rows back into a group (used by Auto graph).
    const writeRows = (kind, rows, keys) => {
      const g = groupFor(kind);
      if (!g) return;
      const isTable = g.tagName === 'TABLE';
      const body = g.querySelector('tbody') || g;
      let template = body.querySelector(isTable ? 'tr' : '.ed-row');
      if (!template) {
        // REMAINING 3: an empty group has no row to clone (the
        // ghost-row fix removed the blank row) — build one from
        // data-names instead of silently doing nothing.
        template = blankRow(g, isTable);
        if (!template) return;
      }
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
    // Live previews: mirror the editor rows into the card's view
    // rendering (traffic/age/search/location bars, viewer-type segments,
    // gender legend + donut, top-words table) as the user types.
    const clampPct = (v) => Math.max(0, Math.min(100, parseFloat(v) || 0));
    const trimPct = (v) => (Math.round(clampPct(v) * 10) / 10) + '%';
    // Compact counts for the Total viewers mirror (1.2M / 1.5K), like
    // the server's fmt_num / fmt_axis.
    const fmtCompact = (v) => {
      const n = parseFloat(v);
      if (isNaN(n)) return v;
      if (n >= 1e6) return (Math.round(n / 1e5) / 10) + 'M';
      if (n >= 1e3) return (Math.round(n / 100) / 10) + 'K';
      return String(Math.round(n));
    };
    // Chart gridline labels, exactly like the server's fmt_axis
    // (trim_num: one decimal, trailing zeros stripped).
    const trimNum = (v) => {
      let s = v.toFixed(1);
      if (s.indexOf('.') !== -1) s = s.replace(/0+$/, '').replace(/\.$/, '');
      return s;
    };
    const fmtAxis = (v) => {
      v = parseFloat(v);
      if (v >= 1e6) return trimNum(v / 1e6) + 'M';
      if (v >= 1e3) return trimNum(v / 1e3) + 'K';
      return String(Math.round(v));
    };
    const refreshPreviews = () => {
      // Total viewers: the summary inputs are NOT in a dp-group, so
      // the loop below never sees them — mirror them into the card's
      // view numbers directly.
      const tvInput = editor.querySelector('[name="metrics[total_viewers]"]');
      if (tvInput) {
        const tvCard = tvInput.closest('.bp-card');
        if (tvCard) {
          const big = tvCard.querySelector('.bp-big');
          if (big) big.textContent = fmtCompact(tvInput.value);
          const deltaInput = editor.querySelector('[name="metrics[total_viewers_delta]"]');
          const labelInput = editor.querySelector('[name="metrics[total_viewers_delta_label]"]');
          // fix225: delta khaali = poori row remove (arrow + text +
          // margin sab gayab, card height auto choti, khaali gap nahi).
          // Delta dobara likho to row wapas create, height auto bari.
          // Pehle clear karne par "+0" grey reh jata tha.
          if (deltaInput && labelInput) {
            const rawDelta = String(deltaInput.value || '').trim();
            let deltaP = tvCard.querySelector('.bp-delta');
            if (rawDelta === '' || rawDelta === '-' || rawDelta === '-%') {
              if (deltaP) deltaP.remove();
            } else {
              if (!deltaP) {
                deltaP = document.createElement('p');
                deltaP.setAttribute('class', 'bp-delta');
                const ic0 = document.createElement('span');
                ic0.setAttribute('class', 'bp-delta-ic'); ic0.setAttribute('aria-hidden', 'true');
                const txt0 = document.createElement('span');
                txt0.setAttribute('class', 'bp-delta-txt');
                const lbl0 = document.createElement('span');
                lbl0.setAttribute('class', 'bp-delta-lbl');
                deltaP.appendChild(ic0);
                deltaP.appendChild(document.createTextNode(' '));
                deltaP.appendChild(txt0);
                deltaP.appendChild(document.createTextNode(' '));
                deltaP.appendChild(lbl0);
                const grid = tvCard.querySelector('.grid2');
                if (grid) tvCard.insertBefore(deltaP, grid);
                else if (big && big.parentNode === tvCard) tvCard.insertBefore(deltaP, big.nextSibling || null);
                else tvCard.appendChild(deltaP);
              }
              const dv = parseFloat(rawDelta) || 0;
              const lbl = (labelInput.value === 'vs 1 day ago' ? 'vs 1d ago' : labelInput.value).trim();
              let deltaTxt = deltaP.querySelector('.bp-delta-txt');
              if (!deltaTxt) { deltaTxt = document.createElement('span'); deltaTxt.setAttribute('class', 'bp-delta-txt'); deltaP.appendChild(deltaTxt); }
              deltaTxt.textContent = (dv > 0 ? '+' : (dv < 0 ? '-' : '+')) + fmtCompact(Math.abs(dv));
              let deltaLbl = deltaP.querySelector('.bp-delta-lbl');
              if (lbl === '') { if (deltaLbl) deltaLbl.remove(); }
              else {
                if (!deltaLbl) { deltaLbl = document.createElement('span'); deltaLbl.setAttribute('class', 'bp-delta-lbl'); deltaP.appendChild(document.createTextNode(' ')); deltaP.appendChild(deltaLbl); }
                deltaLbl.textContent = '(' + lbl + ')';
              }
              deltaP.classList.toggle('bp-delta-zero', dv === 0);
              deltaP.classList.toggle('bp-delta-neg', dv < 0);
              let ic = deltaP.querySelector('.bp-delta-ic');
              if (dv === 0) { if (ic) ic.remove(); }
              else {
                if (!ic) { ic = document.createElement('span'); ic.setAttribute('class', 'bp-delta-ic'); ic.setAttribute('aria-hidden', 'true'); deltaP.insertBefore(ic, deltaP.children[0] || null); }
                ic.style.display = ''; ic.textContent = dv < 0 ? '↓' : '↑';
              }
            }
          }
        }
      }
      editor.querySelectorAll('.dp-group').forEach((g) => {
        const kind = g.dataset.kind;
        const card = g.closest('.bp-card');
        if (!card || !kind) return;
        const rows = [...g.querySelectorAll('tr, .ed-row')].map((r) => {
          const ins = r.querySelectorAll('input');
          return ins.length >= 2 ? { label: ins[0].value, pct: clampPct(ins[1].value), raw: ins[1].value } : null;
        }).filter(Boolean);
        // The preview mirrors view mode (REMAINING 3): Traffic/Search
        // sort by share, descending; Locations keep the top 10 with
        // Other last, the rest folded into Other. Age and gender never
        // sort — their order is fixed. Only this display copy is
        // sorted; the editor rows themselves stay where the user put
        // them.
        if (kind === 'traffic' || kind === 'search') {
          rows.sort((a, b) => b.pct - a.pct);
        } else if (kind === 'location' || kind === 'locations') {
          let other = null;
          const top = rows.filter(r => {
            if (r.label.trim().toLowerCase() === 'other') { other = r; return false; }
            return true;
          });
          top.sort((a, b) => b.pct - a.pct);
          const rest = top.splice(10);
          if (rest.length) {
            const sum = rest.reduce((s, r) => s + r.pct, 0);
            other = other
              ? { label: 'Other', pct: other.pct + sum, raw: String(other.pct + sum) }
              : { label: 'Other', pct: sum, raw: String(sum) };
          }
          rows.length = 0;
          rows.push(...top);
          if (other) rows.push(other);
        }
        if (kind === 'viewer_type') {
          const anchor = g.closest('.table-wrap') || g;
          const segs = [...card.querySelectorAll('.bp-seg')];
          while (segs.length < Math.ceil(rows.length / 2)) {
            const seg = document.createElement('div');
            seg.setAttribute('class', 'bp-seg');
            const head = document.createElement('div');
            head.setAttribute('class', 'bp-seg-head');
            head.appendChild(document.createElement('span'));
            head.appendChild(document.createTextNode(' '));
            head.appendChild(document.createElement('span'));
            const bar = document.createElement('div');
            bar.setAttribute('class', 'bp-seg-bar');
            const segA = document.createElement('span'); segA.setAttribute('class', 'bp-seg-a');
            const segB = document.createElement('span'); segB.setAttribute('class', 'bp-seg-b');
            bar.appendChild(segA); bar.appendChild(segB);
            const labs = document.createElement('div');
            labs.setAttribute('class', 'bp-seg-labels');
            labs.appendChild(document.createElement('span'));
            labs.appendChild(document.createTextNode(' '));
            labs.appendChild(document.createElement('span'));
            seg.appendChild(head); seg.appendChild(bar); seg.appendChild(labs);
            // Visually-hidden label/value pairing, mirroring the
            // server markup: the pcts live in the head row above their
            // labels, so the page text needs the pairing here too.
            const sr = document.createElement('span');
            sr.setAttribute('class', 'sr-only');
            seg.appendChild(sr);
            card.insertBefore(seg, anchor);
            segs.push(seg);
          }
          segs.forEach((seg, i) => {
            const a = rows[i * 2], b = rows[i * 2 + 1];
            if (!a) return;
            const head = seg.querySelectorAll('.bp-seg-head span');
            if (head[0]) head[0].textContent = trimPct(a.pct);
            if (head[1] && b) head[1].textContent = trimPct(b.pct);
            const barA = seg.querySelector('.bp-seg-a'); if (barA) barA.style.width = a.pct + '%';
            const barB = seg.querySelector('.bp-seg-b'); if (barB) barB.style.width = (b ? b.pct : 0) + '%';
            // Round 72: the white cut follows the first segment's end
            // for ANY split — only when both segments exist (both
            // pcts > 0), so a 100/0 bar stays all dark with no cut.
            if (barB) barB.classList.toggle('bp-seg-cut', !!(a && b && +a.pct > 0 && +b.pct > 0));
            const labs = seg.querySelectorAll('.bp-seg-labels span');
            if (labs[0]) labs[0].textContent = a.label;
            if (labs[1] && b) labs[1].textContent = b.label;
            const sr = seg.querySelector('.sr-only');
            if (sr) sr.textContent = a.label + ' ' + trimPct(a.pct) + (b ? ', ' + b.label + ' ' + trimPct(b.pct) : '');
          });
          return;
        }
        if (kind === 'gender') {
          const anchor = g.closest('.table-wrap') || g;
          // Donut: build it when the section starts empty (the editor
          // has default rows but the card has no svg to update).
          let svg = card.querySelector('svg.donut');
          if (!svg && rows.length) {
            const wrap = document.createElement('div');
            wrap.setAttribute('class', 'bp-donut-wrap');
            svg = document.createElementNS('http://www.w3.org/2000/svg', 'svg');
            svg.setAttribute('class', 'donut');
            svg.setAttribute('viewBox', '0 0 180 92');
            // Round 27: #0374d8 is real TikTok blue (the server
            // palette) — the old #0d6efd was too violet; viewBox 92
            // keeps the arc's bottom edge flat at the diameter.
            const colors = ['#0374d8', '#8db8f5', '#c3d9f9', '#93c5fd'];
            rows.forEach((r, i) => {
              const c = document.createElementNS('http://www.w3.org/2000/svg', 'circle');
              c.setAttribute('cx', '90'); c.setAttribute('cy', '92'); c.setAttribute('r', '62');
              c.setAttribute('fill', 'none'); c.setAttribute('stroke', colors[i % colors.length]);
              c.setAttribute('stroke-width', '26');
              c.setAttribute('stroke-dasharray', '0 194.8'); c.setAttribute('stroke-dashoffset', '0');
              c.setAttribute('transform', 'rotate(180 90 92)');
              svg.appendChild(c);
            });
            wrap.appendChild(svg);
            card.insertBefore(wrap, anchor);
          }
          // Legend rows AND the Other button (a .bp-legend-btn, not a
          // .bp-legend-row) — the old selector never updated Other.
          card.querySelectorAll('.bp-legend-row, .bp-legend-btn').forEach((row, i) => {
            const r = rows[i]; if (!r) return;
            // Round 27: the legend is split — name on the left, pct on
            // the right (.bp-legend-name / .bp-legend-pct). Fall back
            // to the old single .bp-legend-txt node if a stale render
            // still has one.
            const name = row.querySelector('.bp-legend-name');
            const pct = row.querySelector('.bp-legend-pct');
            if (name) name.textContent = r.label;
            if (pct) pct.textContent = trimPct(r.pct);
            if (!name && !pct) {
              const txt = row.querySelector('.bp-legend-txt');
              if (txt) txt.textContent = r.label + ' ' + trimPct(r.pct);
            }
          });
          if (svg) {
            // Round 27: the dash pattern covers the FULL circle (2C)
            // — [len, C-len] repeated and drew ghost segments on the
            // bottom half (same fix as Chart::donut).
            // Round 72: thin white radial separators between segments
            // — the same 1.2-unit gap as Chart::donut, at internal
            // boundaries only (first segment: end only, last: start
            // only), so the editor preview matches the server render.
            const C = Math.PI * 62, GAP = 1.2, n = rows.length;
            let off = 0;
            svg.querySelectorAll('circle').forEach((c, i) => {
              const r = rows[i]; if (!r) return;
              const len = Math.max(0, Math.min(100, r.pct)) / 100 * C;
              const inStart = i > 0 ? GAP / 2 : 0;
              const inEnd = i < n - 1 ? GAP / 2 : 0;
              const vis = Math.max(0, len - inStart - inEnd);
              c.setAttribute('stroke-dasharray', vis.toFixed(1) + ' ' + (2 * C - vis).toFixed(1));
              c.setAttribute('stroke-dashoffset', (-(off + inStart)).toFixed(1));
              off += len;
            });
          }
          return;
        }
        if (kind === 'words') {
          // Zero rows -> the "not ready yet" state; rows present -> the
          // table. Either element is built on demand when the server
          // did not render it (words were empty / non-empty at first
          // paint), so typing or deleting in the editor always has a
          // preview to mirror into.
          const anchor = g.closest('.table-wrap') || g;
          let table = card.querySelector('.bp-words-view');
          let empty = card.querySelector('.bp-words-empty');
          if (rows.length === 0) {
            if (table) table.hidden = true;
            if (!empty) {
              empty = document.createElement('p');
              empty.setAttribute('class', 'bp-sub bp-words-empty');
              empty.textContent = 'Top word insights are not ready yet. Please check back later.';
              card.insertBefore(empty, anchor);
            }
            empty.hidden = false;
            const tbody0 = table ? table.querySelector('tbody') : null;
            if (tbody0) tbody0.querySelectorAll('tr').forEach(r => r.remove());
            return;
          }
          if (empty) empty.hidden = true;
          if (!table) {
            const wrap = document.createElement('div');
            wrap.setAttribute('class', 'table-wrap');
            table = document.createElement('table');
            table.setAttribute('class', 'tbl bp-words-view');
            const thead = document.createElement('thead');
            const htr = document.createElement('tr');
            ['Word', 'Count'].forEach(h => {
              const th = document.createElement('th'); th.textContent = h; htr.appendChild(th);
            });
            thead.appendChild(htr);
            table.appendChild(thead);
            table.appendChild(document.createElement('tbody'));
            wrap.appendChild(table);
            card.insertBefore(wrap, anchor);
          }
          table.hidden = false;
          const tbody = table.querySelector('tbody');
          if (tbody) {
            const viewRows = tbody.querySelectorAll('tr');
            if (viewRows.length !== rows.length) {
              // Added/deleted editor rows have no view row to mirror
              // into — rebuild the view table from the editor rows.
              viewRows.forEach(r => r.remove());
              rows.forEach((r) => {
                const tr = document.createElement('tr');
                const tdW = document.createElement('td'); tdW.textContent = r.label;
                const tdC = document.createElement('td'); tdC.textContent = r.raw;
                tr.appendChild(tdW); tr.appendChild(tdC);
                tbody.appendChild(tr);
              });
            } else {
              rows.forEach((r, i) => {
                const vr = viewRows[i]; if (!vr) return;
                const cells = vr.querySelectorAll('td');
                if (cells[0]) cells[0].textContent = r.label;
                if (cells[1]) cells[1].textContent = r.raw;
              });
            }
          }
          return;
        }
        // The locations editor group is data-kind="location" (not
        // "locations") — the old check never matched, so the Locations
        // summary kept showing placeholder values while the inputs
        // were correct.
        if (kind === 'location' || kind === 'locations') {
          const anchor = g.closest('.table-wrap') || g;
          const locs = [...card.querySelectorAll('.bp-loc')];
          while (locs.length < rows.length) {
            const loc = document.createElement('div');
            loc.setAttribute('class', 'bp-loc');
            const head = document.createElement('div');
            head.setAttribute('class', 'bp-loc-head');
            head.appendChild(document.createElement('span'));
            head.appendChild(document.createTextNode(' '));
            head.appendChild(document.createElement('b'));
            const track = document.createElement('div');
            track.setAttribute('class', 'bar-track');
            const fill = document.createElement('div');
            fill.setAttribute('class', 'bar-fill');
            track.appendChild(fill);
            loc.appendChild(head); loc.appendChild(track);
            card.insertBefore(loc, anchor);
            locs.push(loc);
          }
          locs.forEach((loc, i) => {
            const r = rows[i];
            if (!r) { loc.remove(); return; }
            const head = loc.querySelector('.bp-loc-head');
            const span = head ? head.querySelector('span') : null;
            const b = head ? head.querySelector('b') : null;
            if (span) span.textContent = r.label;
            if (b) b.textContent = r.pct.toFixed(1) + '%';
            const fill = loc.querySelector('.bar-fill');
            if (fill) fill.style.width = r.pct + '%';
          });
          return;
        }
        if (kind === 'traffic' || kind === 'age' || kind === 'search') {
          const anchor = g.closest('.table-wrap') || g;
          const bars = [...card.querySelectorAll('.bar-row')];
          while (bars.length < rows.length) {
            const br = document.createElement('div');
            br.setAttribute('class', 'bar-row');
            const head = document.createElement('div');
            head.setAttribute('class', 'bar-head');
            head.appendChild(document.createElement('span'));
            head.appendChild(document.createTextNode(' '));
            head.appendChild(document.createElement('b'));
            const track = document.createElement('div');
            track.setAttribute('class', 'bar-track');
            const fill = document.createElement('div');
            fill.setAttribute('class', 'bar-fill');
            track.appendChild(fill);
            br.appendChild(head); br.appendChild(track);
            card.insertBefore(br, anchor);
            bars.push(br);
          }
          bars.forEach((br, i) => {
            const r = rows[i];
            if (!r) { br.remove(); return; }
            const span = br.querySelector('.bar-head span');
            const b = br.querySelector('.bar-head b');
            if (span) span.textContent = r.label;
            if (b) b.textContent = r.pct.toFixed(1) + '%';
            const fill = br.querySelector('.bar-fill');
            if (fill) fill.style.width = r.pct + '%';
          });
        }
      });
    };
    editor.addEventListener('input', (ev) => {
      if (ev.target.classList.contains('ed-val')) refreshBars();
      // Live chart redraw when a data-points input changes.
      const group = ev.target.closest('.dp-group');
      if (group && group.dataset.kind) {
        // Zero-bug loop round 9: NEVER sort on the keystroke. Round 8
        // sorted a curve time's row on every 'input' event, and the
        // live re-test proved it eats the next keystroke in a real
        // browser: typing "48" left "4", typing "11" left "1" — the
        // DOM reorder under the focused input drops the following
        // keypress (a Playwright fill never sees it, which is why the
        // round-8 harness checks passed). Sorting happens only when
        // the edit is COMMITTED — focusout / change / Enter (see the
        // handlers below) — so multi-digit times always land whole.
        redrawChart(group.dataset.kind);
      }
      // In-editor previews mirror the typed values live (bars, viewer
      // types, top words) — the old editor never updated them.
      refreshPreviews();
      updateAgeTotals();
      // Round 19: viewer-type / gender auto-complement runs on COMMIT
      // only (focusout / Enter handlers below) — the old live-on-input
      // complement fought the user's typing (round-8/9 lesson).
    });

    // --- Redraw a chart from its table rows ---
    // Views chart: plot a time-sorted DISPLAY copy — the table keeps
    // typed order until blur, so a point sitting out of order
    // mid-list drew a spike/dip until a delete re-sorted it (round
    // 17). Display-only: dots keep their DOM row index in data-i, so
    // drag / delete still hit the right row. Date labels that do not
    // all parse as dates fall back to DOM order (never scramble).
    const sortViewsDisplay = (rows) => {
      const withIdx = rows.map((r, i) => ({ a: r.a, b: r.b, dom: i }));
      if (withIdx.some((r) => isNaN(Date.parse(r.a)))) return withIdx;
      return withIdx.sort((x, y) => Date.parse(x.a) - Date.parse(y.a));
    };
    // Round 35: every trend series has its OWN chart in Editor Mode
    // (one svg per series, data-trend="<kind>", rendered by
    // Chart::area in show.php) — the old shared chart + pill
    // switcher is gone. The chart above a table always edits that
    // table's rows: the kind comes from the svg's own data-trend
    // (data-trend="views" -> 'series', data-trend="<kind>" ->
    // 'trend_<kind>'), never from a shared active kind.
    // Round 50: right margins reserved for the y-axis label column —
    // the plot must end LEFT of the labels (real TikTok: the last dot
    // sits clear of the bottom label with a visible gap). Round 48
    // set them to 78/70 (last dot 554/640, labels at W-25), which
    // fixed the overlap but pulled the plot + labels too far left.
    // Now the area charts' labels end at W-2, so the plot ends at
    // W-pad-55 (last dot 577/640, ~85% of the card, as in real); the
    // percentage curves' labels end at W-18, so the plot ends at
    // W-pad-68 (last point 562/640 — the Editor-Mode dot, r=5, must
    // stay left of the "100%" label's left edge at 567.9).
    // Chart::area and pctCurve use the SAME numbers — if these drift
    // from the PHP, editor drag mismatches view render (R43/R46
    // lesson).
    const CHART_RM = 55;
    const CURVE_RM = 68;
    const trendTableKind = (svg) => {
      if (!svg || svg.dataset.chart !== 'views') return null;
      const t = svg.dataset.trend || 'views';
      return t === 'views' ? 'series' : 'trend_' + t;
    };
    // Section matching 1 (Retention): Catmull-Rom smoothing for the
    // percentage curves — the same spline Chart::smoothCurve draws on
    // the server, so an editor redraw matches the view render. The
    // stored points are unchanged; only the rendered line/area is
    // densely sampled (8 per segment). During a drag moveDotLine
    // still draws straight segments (transient); the release redraw
    // re-smooths.
    const smoothCurvePts = (pts, h) => {
      const n = pts.length;
      if (n < 3) return pts;
      const sub = 8;
      const out = [];
      for (let i = 0; i < n - 1; i++) {
        const p0 = pts[Math.max(0, i - 1)];
        const p1 = pts[i];
        const p2 = pts[i + 1];
        const p3 = pts[Math.min(n - 1, i + 2)];
        for (let j = 0; j < sub; j++) {
          const t = j / sub;
          const t2 = t * t;
          const t3 = t2 * t;
          const x = 0.5 * ((2 * p1[0]) + (-p0[0] + p2[0]) * t + (2 * p0[0] - 5 * p1[0] + 4 * p2[0] - p3[0]) * t2 + (-p0[0] + 3 * p1[0] - 3 * p2[0] + p3[0]) * t3);
          const y = 0.5 * ((2 * p1[1]) + (-p0[1] + p2[1]) * t + (2 * p0[1] - 5 * p1[1] + 4 * p2[1] - p3[1]) * t2 + (-p0[1] + 3 * p1[1] - 3 * p2[1] + p3[1]) * t3);
          out.push([x, Math.max(26, Math.min(h - 26, y))]);
        }
      }
      out.push(pts[n - 1]);
      return out;
    };
    // Round 36: invisible hit-circle radius for one dot — half the
    // distance to its nearest neighbour in viewBox units, clamped
    // 8..30, so a finger can grab a dot (a 4.5-unit dot is 2.6 CSS px
    // on a phone) while adjacent dots never swallow each other's
    // centres. A lone dot gets the full 30.
    const hitRadius = (xs, ys, i) => {
      if (xs.length < 2) return 30;
      let d = Infinity;
      for (let j = 0; j < xs.length; j++) {
        if (j === i) continue;
        d = Math.min(d, Math.hypot(xs[i] - xs[j], ys[i] - ys[j]));
      }
      return Math.min(30, Math.max(8, d / 2));
    };
    // fix104: Chart labels editor inputs mirror live onto their
    // graph (dataset overrides + visible axis texts), so correcting
    // a label shows on the graph before Save.
    document.querySelectorAll('[data-cl-y], [data-cl-x-start], [data-cl-x-end]').forEach((inp) => {
      inp.addEventListener('input', () => {
        const kind = inp.dataset.clY || inp.dataset.clXStart || inp.dataset.clXEnd;
        const svg = document.querySelector('svg[data-trend="' + kind + '"]')
          || document.querySelector('svg[data-curve="' + kind + '"]');
        if (!svg) return;
        const axes = svg.querySelectorAll('.chart-axis');
        if (inp.dataset.clY) {
          const inputs = [...document.querySelectorAll('[data-cl-y="' + kind + '"]')];
          // Only the edited label becomes an override; the rest
          // keep following the graph scale on drag.
          let over = [];
          try { over = JSON.parse(svg.dataset.yLabels || '[]'); } catch (e) { over = []; }
          over[inputs.indexOf(inp)] = inp.value.trim();
          svg.dataset.yLabels = JSON.stringify(over);
          if (axes[inputs.indexOf(inp)]) axes[inputs.indexOf(inp)].textContent = inp.value;
          const zero = svg.querySelector('text.chart-zero');
          if (zero && inputs[3]) zero.textContent = inputs[3].value;
        } else if (inp.dataset.clXStart) {
          svg.dataset.xStart = inp.value.trim();
          if (axes[axes.length - 2]) axes[axes.length - 2].textContent = inp.value;
        } else {
          svg.dataset.xEnd = inp.value.trim();
          if (axes[axes.length - 1]) axes[axes.length - 1].textContent = inp.value;
        }
      });
    });
    const redrawChart = (kind) => {
      if (kind === 'views' || kind === 'series' || (typeof kind === 'string' && kind.indexOf('trend_') === 0)) {
        const tableKind = kind === 'views' ? 'series' : kind;
        // Round 35: one chart per series — redraw the svg that
        // belongs to this table (data-trend on the svg), never a
        // shared chart. Geometry comes from the svg's own viewBox
        // (like the percentage curves below): the server renders
        // 640x336, and the old hardcoded H=180 compressed the line
        // into the top half on the first keystroke.
        const trendName = tableKind === 'series' ? 'views' : tableKind.slice(6);
        const svg = document.querySelector('svg[data-chart="views"][data-trend="' + trendName + '"]');
        if (!svg) return;
        // fix275: label/date optional — a row with a numeric value
        // plots (dot + shape) even with an empty label.
        const rows = readRows(tableKind).filter(r => r.b !== '' && !isNaN(parseFloat(r.b)));
        if (rows.length < 2) {
          // Fewer than 2 points: no line to draw — clear the old one
          // instead of leaving a stale chart behind (e.g. after the
          // user deletes every point).
          const line0 = svg.querySelector('.chart-line');
          if (line0) line0.setAttribute('points', '');
          const area0 = svg.querySelector('.chart-area');
          if (area0) area0.setAttribute('points', '');
          svg.querySelectorAll('circle.chart-point').forEach(c => c.remove());
          return;
        }
        // Time-sorted display copy (round 17 — see sortViewsDisplay):
        // the line + dots follow date order even while a point sits
        // out of order in the table; the table itself is untouched.
        const sorted = sortViewsDisplay(rows);
        const vals = sorted.map(r => parseFloat(r.b));
        // 0-based scale, matching Chart::area (gridlines at max, 2/3, 1/3).
        // Round 45: trendMax takes the kind — the views chart's axis
        // carries 1/7 headroom (27.8K for a 24,300 data max), the
        // per-series charts use the data max.
        let yOver0 = []; try { yOver0 = JSON.parse(svg.dataset.yLabels || '[]'); } catch (e) {}
        const axisTop = parseFloat(String(yOver0[0] || '').replace(/[^0-9.]/g, ''));
        const max = axisTop > 0 ? axisTop : trendMax(vals, trendName); // fix219 exact axis scale
        const vb = svg.viewBox.baseVal;
        const W = vb.width || 640, H = vb.height || 180, pad = 8;
        const xs = sorted.map((_, i) => pad + (i / (sorted.length - 1)) * (W - 2 * pad - CHART_RM));
        const ys = vals.map(v => H - 24 - (v / max) * (H - 40));
        const line = xs.map((x, i) => x.toFixed(1) + ',' + ys[i].toFixed(1)).join(' ');
        const poly = svg.querySelector('.chart-line');
        if (poly) poly.setAttribute('points', line);
        const area = svg.querySelector('.chart-area');
        if (area) area.setAttribute('points', xs[0].toFixed(1) + ',' + (H - 20) + ' ' + line + ' ' + xs[xs.length - 1].toFixed(1) + ',' + (H - 20));
        // Axis labels follow the new max (the empty frame's labels are
        // blank until the first points arrive). Gridline positions
        // never move — the max cancels out of Chart::area's grid math —
        // so only the label texts need updating, plus the first/last
        // point labels. Round 19: per-kind formatting (28.68 / 0.7% /
        // 3) via fmtTrendAxis, not the views-only fmtAxis.
        const axes = svg.querySelectorAll('.chart-axis');
        // fix104: user-corrected axis labels (data-y-labels /
        // data-x-start / data-x-end from the Chart labels editor
        // section) survive drags/rescales — only uncorrected
        // labels follow the new max.
        let yOver = [];
        try { yOver = JSON.parse(svg.dataset.yLabels || '[]'); } catch (e) { yOver = []; }
        [1, 2 / 3, 1 / 3].forEach((f, i) => { if (axes[i]) axes[i].textContent = yOver[i] ? yOver[i] : fmtTrendAxis(tableKind, max * f); });
        // Round 48: the x labels are the LAST TWO .chart-axis texts,
        // not fixed indices 3/4 — total_play and watched_full now
        // carry a 4th grid label (the 0 baseline, class chart-zero,
        // see Chart::area) between the grid labels and the x labels.
        // The zero label itself is refreshed by class, when present.
        const nA = axes.length;
        // fix275: axis dates = first/last LABELLED point (skip empties).
        const filledLabs = sorted.map(r => (r.a || '').trim()).filter(a => a !== '');
        // fix276: last/first LABELLED point always wins over stale
        // data-x-start/data-x-end overrides; axis inputs sync too so
        // Save cannot re-store the old end date.
        if (axes[nA - 2]) axes[nA - 2].textContent = filledLabs[0] || svg.dataset.xStart || '';
        if (axes[nA - 1]) axes[nA - 1].textContent = filledLabs[filledLabs.length - 1] || svg.dataset.xEnd || '';
        if (filledLabs.length) {
          const xsIn = document.querySelector('[data-cl-x-start="' + trendName + '"]');
          const xeIn = document.querySelector('[data-cl-x-end="' + trendName + '"]');
          if (xsIn) xsIn.value = filledLabs[0];
          if (xeIn) xeIn.value = filledLabs[filledLabs.length - 1];
          svg.dataset.xStart = filledLabs[0];
          svg.dataset.xEnd = filledLabs[filledLabs.length - 1];
        }
        const zero = svg.querySelector('text.chart-zero');
        if (zero) zero.textContent = yOver[3] ? yOver[3] : fmtTrendAxis(tableKind, 0);
        svg.querySelectorAll('circle.chart-point').forEach(c => c.remove());
        sorted.forEach((r, i) => {
          const c = document.createElementNS(NS, 'circle');
          c.setAttribute('class', 'chart-point chart-point-drag');
          // data-i is the DOM row index, NOT the sorted position (same
          // rule as the percentage curves below): the table keeps typed
          // order until blur, so a dot stamped with its sorted
          // position would drag / delete the WRONG row.
          c.setAttribute('data-i', r.dom);
          c.setAttribute('data-label', r.a);
          c.setAttribute('data-value', r.b);
          c.setAttribute('cx', xs[i].toFixed(1));
          c.setAttribute('cy', ys[i].toFixed(1));
          c.setAttribute('r', 4.5);
          svg.appendChild(c);
          // Round 36: invisible hit circle over the dot (same
          // data-i) — the grab target a finger can actually hit.
          const h = document.createElementNS(NS, 'circle');
          h.setAttribute('class', 'chart-point chart-point-hit');
          h.setAttribute('data-i', r.dom);
          h.setAttribute('cx', xs[i].toFixed(1));
          h.setAttribute('cy', ys[i].toFixed(1));
          h.setAttribute('r', hitRadius(xs, ys, i).toFixed(1));
          svg.appendChild(h);
        });
        return;
      }
      // Percentage curves: retention / likes.
      const curveId = kind === 'retention' ? 'retention' : (kind === 'likes_series' ? 'likes' : null);
      if (!curveId) return;
      const svg = document.querySelector('svg[data-curve="' + curveId + '"]');
      if (!svg) return;
      // Duration comes from the duration input (live), not the static
      // svg dataset — a duration edit rescales every curve to the new
      // length. The dataset is kept in step for drag/dblclick handlers.
      const durInput = form ? form.querySelector('[name="metrics[video_duration_s]"]') : null;
      const duration = (durInput && parseFloat(durInput.value) > 0)
        ? parseFloat(durInput.value) : (parseFloat(svg.dataset.duration) || 0);
      svg.dataset.duration = String(duration);
      if (duration <= 0) return;
      let rows = readRows(kind)
        .map((r, i) => ({ t: parseMmss(r.a), pct: parseFloat(r.b), dom: i }))
        .filter(r => r.t !== null && !isNaN(r.t) && !isNaN(r.pct));
      rows.sort((a, b) => a.t - b.t);
      if (!rows.length) {
        // No points left: clear the old curve instead of leaving a
        // stale one behind (e.g. after the user deletes every point).
        const line0 = svg.querySelector('.chart-line');
        if (line0) line0.setAttribute('points', '');
        const area0 = svg.querySelector('.chart-area');
        if (area0) area0.setAttribute('points', '');
        svg.querySelectorAll('circle.chart-point').forEach(c => c.remove());
        // Round 73: no curve, no playhead — hide the line with it.
        const ph0 = svg.querySelector('.chart-playhead-line');
        if (ph0) ph0.style.display = 'none';
        return;
      }
      // The table is NOT rewritten here: sorting the DOM rows back
      // into the inputs on every keystroke mangled multi-digit values
      // ("11" -> "1", "18" -> "35.3258") because the sorted order
      // maps to different rows than the user is editing. The curve
      // sorts its own copy above; the table is sorted on blur and on
      // drag end only (sortTableRows).
      // Section matching 1: the percentage curves render at 640x166
      // (gridline spacing 29.3 CSS px, like real TikTok) — read H from
      // the svg's own viewBox instead of hardcoding 200.
      const vb = svg.viewBox.baseVal;
      const W = vb.width || 640, H = vb.height || 200, pad = 10;
      const X = (t) => pad + Math.min(1, Math.max(0, t / duration)) * (W - 2 * pad - CURVE_RM);
      const Y = (p) => H - 30 - (Math.min(100, Math.max(0, p)) / 100) * (H - 56);
      const smooth = curveId === 'likes' ? rows.map(r => [X(r.t), Y(r.pct)]) : smoothCurvePts(rows.map(r => [X(r.t), Y(r.pct)]), H); // fix223 Likes sharp spikes
      const line = smooth.map(p => p[0].toFixed(1) + ',' + p[1].toFixed(1)).join(' ');
      const poly = svg.querySelector('.chart-line');
      if (poly) poly.setAttribute('points', line);
      const area = svg.querySelector('.chart-area');
      if (area) area.setAttribute('points', X(rows[0].t).toFixed(1) + ',' + (H - 26) + ' ' + line + ' ' + X(rows[rows.length - 1].t).toFixed(1) + ',' + (H - 26));
      svg.querySelectorAll('circle.chart-point').forEach(c => c.remove());
      // Round 36: dot positions first — the hit-circle radius adapts
      // to each dot's nearest neighbour (see hitRadius above).
      const dotXs = rows.map(r => X(r.t));
      const dotYs = rows.map(r => Y(r.pct));
      rows.forEach((r, i) => {
        const c = document.createElementNS(NS, 'circle');
        c.setAttribute('class', 'chart-point chart-point-drag');
        c.setAttribute('data-kind', curveId);
        // data-i is the DOM row index, NOT the sorted position: the
        // table keeps typed order until blur, so a dot stamped with
        // its sorted position would drag / delete the WRONG row
        // (REMAINING 5 — typing 48 into a Likes point, then
        // double-tapping its dot, deleted a different row while the
        // 48s row stayed put, looking like a duplicate).
        c.setAttribute('data-i', r.dom);
        c.setAttribute('data-t', r.t);
        c.setAttribute('data-pct', r.pct);
        c.setAttribute('cx', X(r.t).toFixed(1));
        c.setAttribute('cy', Y(r.pct).toFixed(1));
        // The earliest point is the prominent one real TikTok shows.
        c.setAttribute('r', i === 0 ? 7 : 5);
        svg.appendChild(c);
        // Round 36: invisible hit circle over the dot (same data-i).
        const h = document.createElementNS(NS, 'circle');
        h.setAttribute('class', 'chart-point chart-point-hit');
        h.setAttribute('data-i', r.dom);
        h.setAttribute('cx', X(r.t).toFixed(1));
        h.setAttribute('cy', Y(r.pct).toFixed(1));
        h.setAttribute('r', hitRadius(dotXs, dotYs, i).toFixed(1));
        svg.appendChild(h);
      });
      // Round 73: keep the playhead line on the reshaped curve (and
      // visible again after the empty branch hid it). Dots stay put —
      // they are the drag handles; only the line tracks the clock.
      const ph = svg.querySelector('.chart-playhead-line');
      if (ph) ph.style.display = '';
      const cardV = svg.closest('.bp-card, .card');
      const cardVideo = cardV ? cardV.querySelector('video[data-scrub-video]') : null;
      positionPlayhead(svg, cardVideo ? (cardVideo.currentTime || 0) : 0, false);
      // Derived values (reference editor): the curve is the source of
      // truth — reshaping it recomputes its summary numbers live, so a
      // dragged curve never contradicts its own summary. The server does
      // the same on Save when the submitted curve differs from the
      // stored one (BoardService::deriveFromCurves). A summary the user
      // TYPED is never overwritten by a recompute (Bug 8c).
      // REMAINING 2: derive ONLY when the curve rows changed since the
      // last derivation (lastDerived, seeded at editor open). A
      // duration-only redraw rescales the chart geometry above but
      // leaves the stored summaries alone; an unseeded kind (all its
      // summaries blank) derives once to fill the missing values.
      const sig = JSON.stringify(rows.map((r) => [r.t, r.pct]));
      if (lastDerived[kind] === undefined || lastDerived[kind] !== sig) {
        lastDerived[kind] = sig;
        if (form) {
        const setMetric = (name, val) => {
          if (touchedSet.has('metrics.' + name)) return;
          const el = form.querySelector('[name="metrics[' + name + ']"]');
          if (!el) return;
          // A summary the user typed (or that was set from a real
          // value) is never overwritten by a curve recompute — derive
          // only when the field is still empty or a placeholder
          // (.ed-temp). Deleting a curve point must not silently
          // change a typed summary (loop test 12: deleting the peak
          // Likes point moved "Most liked at" 0:26 -> 0:20 on its own,
          // because only touched-this-session was protected).
          if (el.value !== '' && !el.classList.contains('ed-temp')) return;
          el.value = val;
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
          if (worstT !== null) setMetric('most_stopped_at', fmtMss(worstT));
          setMetric('watched_full_pct', String(Math.round(rows[rows.length - 1].pct * 10) / 10) + '%');
        }
        if (curveId === 'likes') {
          let peak = rows[0];
          rows.forEach(r => { if (r.pct > peak.pct) peak = r; });
          setMetric('most_liked_at', fmtMss(peak.t));
        }
      }
      }
    };

    // Sort a curve's data-points table by time — on blur only, never
    // while typing (see the redrawChart note above). Keeps the DOM rows
    // in time order so drag-dot data-i indexes stay aligned with the
    // rows they edit. Blank times sort last.
    // Round 19: the same commit-time hook auto-sorts by PERCENTAGE
    // (biggest first) for Traffic / Search / Locations / cities —
    // the order is derived from the values, so no manual reorder
    // controls exist for those groups. Locations/cities pin "Other"
    // LAST however big it is. Gender + Age are NEVER sorted here
    // (fixed default order, user-reorderable only).
    const sortTableRows = (kind) => {
      const g = groupFor(kind);
      if (!g) return;
      if (kind === 'traffic' || kind === 'location' || kind === 'search' || kind === 'children') {
        const pctOf = (row) => {
          const ins = row.querySelectorAll('input');
          const v = ins.length ? parseFloat(ins[ins.length - 1].value) : NaN;
          return isNaN(v) ? -Infinity : v;
        };
        const labelOf = (row) => {
          const ins = row.querySelectorAll('input');
          return ins.length ? ins[0].value.trim().toLowerCase() : '';
        };
        const byPctDesc = (a, b) => pctOf(b) - pctOf(a);
        const byPctDescOtherLast = (a, b) => {
          const ao = labelOf(a) === 'other', bo = labelOf(b) === 'other';
          if (ao !== bo) return ao ? 1 : -1;
          return pctOf(b) - pctOf(a);
        };
        if (kind === 'traffic' || kind === 'location') {
          // Traffic: plain biggest-first. Locations: same, but
          // "Other" is pinned last however big it is.
          const rows = [...g.querySelectorAll('.ed-row')].sort(kind === 'location' ? byPctDescOtherLast : byPctDesc);
          const addBtn = g.querySelector('.dp-add');
          rows.forEach(r => { if (addBtn) g.insertBefore(r, addBtn); else g.appendChild(r); });
          return;
        }
        // Round 19 (GAP 15): cities are grouped divs (.city-group >
        // .city-row) now — sort WITHIN each country group, Other last
        // inside its group, countries keep their first-seen order.
        // The city label is the SECOND input (hidden parent, label,
        // pct). The flat <table> rows below are the fallback for older
        // fixtures that still render children as a table.
        if (kind === 'children') {
          const cityOther = (r) => {
            const ins = r.querySelectorAll('input');
            return ins.length > 1 && ins[1].value.trim().toLowerCase() === 'other';
          };
          const cityGroups = [...g.querySelectorAll('.city-group')];
          if (cityGroups.length) {
            cityGroups.forEach(grp => {
              [...grp.querySelectorAll('.city-row')].sort((a, b) => {
                const ao = cityOther(a), bo = cityOther(b);
                if (ao !== bo) return ao ? 1 : -1;
                return pctOf(b) - pctOf(a);
              }).forEach(r => grp.appendChild(r));
            });
            return;
          }
        }
        const body = g.querySelector('tbody') || g;
        const rows = [...body.querySelectorAll('tr')];
        if (rows.length < 2) return;
        if (kind === 'search') {
          rows.sort(byPctDesc).forEach(r => body.appendChild(r));
          return;
        }
        // Children (flat-table fallback): sort WITHIN each parent
        // group (parents keep their first-seen order), Other last
        // inside its group. The city label is the SECOND input
        // (parent, label, pct) — not the first, which is the parent
        // country.
        const groups = [];
        rows.forEach(r => {
          const ins = r.querySelectorAll('input');
          const parent = ins.length ? ins[0].value : '';
          let grp = groups.find(x => x.parent === parent);
          if (!grp) { grp = { parent, rows: [] }; groups.push(grp); }
          grp.rows.push(r);
        });
        const cityOther = (r) => {
          const ins = r.querySelectorAll('input');
          return ins.length > 1 && ins[1].value.trim().toLowerCase() === 'other';
        };
        groups.forEach(grp => grp.rows.sort((a, b) => {
          const ao = cityOther(a), bo = cityOther(b);
          if (ao !== bo) return ao ? 1 : -1;
          return pctOf(b) - pctOf(a);
        }));
        groups.forEach(grp => grp.rows.forEach(r => body.appendChild(r)));
        return;
      }
      if (kind !== 'retention' && kind !== 'likes_series') return;
      const body = g.querySelector('tbody') || g;
      const rows = [...body.querySelectorAll('tr')];
      if (rows.length < 2) return;
      const tOf = (row) => {
        const ins = row.querySelectorAll('input');
        const t = ins[0] ? parseMmss(ins[0].value) : null;
        return t === null || isNaN(t) ? Infinity : t;
      };
      rows.sort((a, b) => tOf(a) - tOf(b)).forEach(r => body.appendChild(r));
    };
    // A mousedown on a row button (delete / + Add) blurs the input
    // FIRST, and re-sorting the rows under the pointer moves the button
    // away — the click then lands where the button used to be, so the
    // first delete misses (live bug: a Likes point needed two clicks).
    // Remember the mousedown and skip the sort until the click lands;
    // relatedTarget covers the same case when the button takes focus.
    // The flag is consumed by the next focusout or click, so it never
    // stays armed and swallows a later sort.
    let rowBtnArmed = false;
    // Round 20: a commit-time sort that a guard skips is DEFERRED,
    // not dropped — the old code returned without sorting, so a curve
    // point typed then click-committed sat out of order until a manual
    // ↑ (loop test 19). Pending kinds flush on the next click (the tap
    // has landed by then) or the next guard-passing blur/change —
    // never while focus sits inside the group being sorted.
    const sortableKinds = new Set(['traffic', 'location', 'search', 'children', 'retention', 'likes_series']);
    const pendingSorts = new Set();
    const deferSort = (kind) => { if (sortableKinds.has(kind)) pendingSorts.add(kind); };
    const flushPendingSorts = () => {
      if (!pendingSorts.size) return;
      const ae = (typeof document !== 'undefined' && document.activeElement) || null;
      [...pendingSorts].forEach((kind) => {
        const g = groupFor(kind);
        // Focus inside the group: leave it pending — sorting now
        // would move the row under the user's keystrokes.
        if (g && ae && ae.closest && ae.closest('.dp-group') === g) return;
        pendingSorts.delete(kind);
        sortTableRows(kind);
        redrawChart(kind);
      });
    };
    // A sort must never move the row the user is still editing under
    // their focus (round 15, live bug: typing 48 into a Likes time,
    // then typing the pct, landed the 0 on the 33.6s point because
    // the blur-sort had re-ordered the rows in between). Two guards:
    // (a) a blur into another input of the SAME row skips the sort —
    // it runs on the next blur out of the row; (b) a blur while a
    // pointer is down (a tap/click in flight — on a phone the tap
    // resolves by POSITION at touchend, so a mid-tap reorder lands
    // the tap on the wrong row) skips the sort — it runs on the next
    // blur out of the row instead. The sort is NEVER run from a
    // click handler: re-appending the rows during a click removes
    // the just-focused input from the DOM and drops focus to <body>,
    // so the user's next keystrokes go nowhere (regression caught
    // by the real-browser repro while writing this fix).
    let pointerDown = false;
    const rowOf = (el) => (el && el.closest ? el.closest('tr, .ed-row, .city-row') : null);
    editor.addEventListener('pointerdown', () => { pointerDown = true; });
    // Round 21: a tap that landed flushes a deferred sort — the tap's
    // target is settled now (focus has moved), so re-ordering a group
    // the user is no longer editing cannot move the tap. The guard in
    // flushPendingSorts still skips any group containing focus, and a
    // drag in flight (drag !== null) skips entirely — its rows are
    // re-sorted by endDrag instead.
    editor.addEventListener('pointerup', () => {
      pointerDown = false;
      if (!drag) flushPendingSorts();
    });
    editor.addEventListener('pointercancel', () => { pointerDown = false; });
    editor.addEventListener('mousedown', (ev) => {
      if (ev.target && ev.target.closest && ev.target.closest('.dp-del, .ed-del, .dp-add, .city-del, .city-add, [data-city-add-group]')) rowBtnArmed = true;
    });
    editor.addEventListener('focusout', (ev) => {
      const g = ev.target.closest ? ev.target.closest('.dp-group') : null;
      if (!g || !g.dataset.kind) return;
      // Round 20: complement + clamp run on EVERY commit — they only
      // write input values, never move rows, so the sort guards below
      // must not swallow them (loop test 19: a click/tap into the
      // next field fires pointerdown before this focusout, and the old
      // code returned before the complement ever ran).
      if (ev.target.classList.contains('ed-val')) {
        commitAudienceVal(g, ev.target);
        refreshBars();
        // Round 21: the preview labels must refresh in the SAME
        // render as the commit — the old code never called
        // refreshPreviews here, so a complement/clamp only showed in
        // the preview on the NEXT keystroke (loop test 20: Returning
        // label "17%" while the field was already 40).
        refreshPreviews();
        updateAgeTotals();
      }
      const rt = ev.relatedTarget;
      const toBtn = rowBtnArmed || (rt && rt.closest && rt.closest('.dp-del, .ed-del, .dp-add, .city-del, .city-add, [data-city-add-group]'));
      rowBtnArmed = false;
      if (toBtn) { deferSort(g.dataset.kind); return; }
      // Focus is still inside the row the user is editing (e.g. Tab
      // from the time input into the same row's pct input): do not
      // move the row under them. The sort runs on the next blur out
      // of the row.
      const row = rowOf(ev.target);
      if (row && rt && rt.closest && rt.closest('tr, .ed-row, .city-row') === row) { deferSort(g.dataset.kind); return; }
      // Round 21: a pointer-down blur defers ONLY when the tap target
      // is unknown (relatedTarget null — a tap on blank space, or a
      // button that takes no focus) or inside THIS group — a mid-tap
      // reorder could move the tap. When the tap lands OUTSIDE this
      // group, sorting these rows cannot move the tap target or the
      // focused input, so sort now: on a phone every commit is a tap,
      // and the old blanket defer meant the sort NEVER flushed at all
      // (loop test 20: a 1s Likes point sat appended last after two
      // tap-commits).
      if (pointerDown && (!rt || !rt.closest || rt.closest('.dp-group') === g)) { deferSort(g.dataset.kind); return; }
      sortTableRows(g.dataset.kind);
      // Redraw after the sort: the dots' data-i is the DOM row index,
      // and the sort just changed which row sits at each index — a
      // redraw re-stamps them so the next drag / double-tap still
      // addresses the row under its dot (REMAINING 5).
      redrawChart(g.dataset.kind);
      flushPendingSorts();
    });

    // Round 21: focus landing on a field flushes a deferred sort for
    // any group it is not inside — covers browsers that fire focusout
    // with no relatedTarget even when focus moved (the focusout guard
    // above then defers, and this is the flush). Focus inside the
    // group is skipped by the guard in flushPendingSorts.
    editor.addEventListener('focusin', () => flushPendingSorts());

    // Enter in a curve time input commits the edit: sort now, before
    // the implicit form submit serializes the rows (the server sorts
    // timed rows too, but the DOM order is what the drag dots index).
    // Only the time input (first input of its row) sorts; a pct edit
    // leaves the order alone.
    editor.addEventListener('keydown', (ev) => {
      if (ev.key !== 'Enter') return;
      const g = ev.target && ev.target.closest ? ev.target.closest('.dp-group') : null;
      if (!g || !g.dataset.kind) return;
      const row = ev.target.closest('tr, .ed-row');
      const ins = row ? row.querySelectorAll('input') : [];
      if (ins.length && ins[0] === ev.target) {
        sortTableRows(g.dataset.kind);
        redrawChart(g.dataset.kind);
      }
      // Round 19: Enter commits a viewer-type / gender value edit —
      // complement the partner the same way a blur does.
      // Round 20: every audience % field also clamps here.
      // Round 21: refresh the preview labels in the same render.
      if (ev.target.classList.contains('ed-val')) {
        commitAudienceVal(g, ev.target);
        refreshBars();
        refreshPreviews();
        updateAgeTotals();
      }
    });

    // Round 35: the trend-chart pill switcher is gone (each series
    // has its own chart now — see the Round 35 note in show.php),
    // so there is no pill handler here anymore. #editor-tile keeps
    // the server-rendered ?tile= value through Save; the post-save
    // view still shows that tile's chart.

    // Round 43: the value step a trend-series drag snaps to. The old
    // handler rounded every series to an integer — watched_full
    // (0.1–0.7 on a 0–1 scale) could only ever be 0 or 1, so a 2px
    // drag pinned its dot to the full top or bottom; new followers
    // (max 3) snapped in 1/3-chart jumps; avg watch (max 9) sat dead
    // for 8px then jumped a full step. Steps match the values each
    // series stores: views / avg watch / new followers are integers,
    // total play is 2-decimal hours, watched full is 1-decimal %.
    const dragStep = (kind) => {
      if (kind === 'trend_total_play') return 0.01;
      if (kind === 'trend_watched_full') return 0.1;
      return 1;
    };
    // Round 43: the trend scale, matching Chart::area exactly — the
    // data max, floored to 1 ONLY when the max is <= 0. The old JS
    // floored at 1 always, so watched_full (max 0.7) was rendered by
    // the server on a 0.7 scale but every JS redraw + drag computed
    // on a 1.0 scale: the first drag's value ran 1.43x too fast AND
    // the chart rescaled (0.7 -> 1.0) on release, dropping the whole
    // line. Only watched_full is affected — every other series has
    // max >= 1.
    // Round 45: the views chart's axis max carries 1/7 headroom on
    // top of that (real TikTok: 27.8K axis for a 24,300 data max —
    // the peak sits at 7/8 of the axis), matching Chart::area. The
    // kind is 'views' from redrawChart (trendName) or 'series' from
    // the drag (trendTableKind); every other series uses the data max.
    // If this drifts from Chart::area again, the drag breaks (Round 43
    // fixed that class of mismatch).
    const trendMax = (vals, kind) => {
      const m = Math.max(...vals);
      const base = m > 0 ? m : 1;
      return (kind === 'views' || kind === 'series') ? base * 8 / 7 : base;
    };

    // Round 36: resolve a pointer target to the visible dot it grabs —
    // a tap may land on the dot's invisible hit circle
    // (chart-point-hit), which carries the same data-i as its visible
    // dot. The drag (and the double-tap delete below) still operate
    // on the visible dot itself.
    const resolveDragDot = (target) => {
      if (!target || typeof target.closest !== 'function') return null;
      const hit = target.closest('circle.chart-point-hit');
      if (hit) {
        const svg = hit.closest('svg');
        return svg ? svg.querySelector('circle.chart-point-drag[data-i="' + hit.dataset.i + '"]') : null;
      }
      return target.closest('circle.chart-point-drag');
    };

    // --- Drag dots ---    // During a drag we move the dot + line in place (no full redraw, which
    // would destroy the dot under the pointer); on release we redraw fully
    // so the table and the chart are in the same (time) order again.
    let drag = null;
    editor.addEventListener('pointerdown', (ev) => {
      const dot = resolveDragDot(ev.target);
      if (!dot) return;
      const svg = dot.closest('svg');
      if (!svg) return;
      ev.preventDefault();
      // Round 35: the chart above a table edits that table's rows —
      // the kind comes from the svg's own data-trend, not a shared
      // active kind (the pill switcher is gone).
      const kind = svg.dataset.chart === 'views' ? trendTableKind(svg) : (svg.dataset.curve === 'retention' ? 'retention' : (svg.dataset.curve === 'likes' ? 'likes_series' : null));
      if (!kind) return;
      const idx = parseInt(dot.dataset.i, 10);
      const rows = readRows(kind).map(r => ({ a: r.a, b: r.b }));
      drag = { dot, svg, kind, idx, rows };
      // Round 46: the drag scale is FROZEN at the drag-start max —
      // captured here, once, from the rows as they are at pointerdown.
      // The pointermove handler mutates drag.rows[drag.idx].b, so
      // recomputing the max there (Round 43's code) shrank it step
      // by step whenever the dragged dot was the unique max and was
      // dragged down — the value dropped faster than the finger and
      // the line's other vertices jumped with it. trendMax takes
      // the kind, so the frozen scale carries the views 8/7 headroom
      // (Round 45); the retention/likes branch never reads it.
      let yOverD = []; try { yOverD = JSON.parse(svg.dataset.yLabels || '[]'); } catch (e) {}
      const axisTopD = parseFloat(String(yOverD[0] || '').replace(/[^0-9.]/g, ''));
      drag.max0 = axisTopD > 0 ? axisTopD : trendMax(rows.map(r => parseFloat(r.b) || 0), kind); // fix219
      // Round 36: the hit circle stays under the finger for the whole
      // drag — it is moved with its dot below, so the touch never
      // leaves the touch-action:none element and the page never
      // scrolls mid-drag (a stationary hit circle let the finger
      // drift onto the svg background after ~15px and the page
      // scrolled +15px with the drag).
      drag.hit = svg.querySelector('circle.chart-point-hit[data-i="' + idx + '"]');
      // Capture on the element that actually received the event (the
      // hit circle when the tap landed on it) so the pointer stays
      // with the drag; the visible dot is what moves.
      const grabEl = ev.target.closest('circle.chart-point-hit, circle.chart-point-drag');
      if (grabEl) grabEl.setPointerCapture(ev.pointerId);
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
        // fix222: drag all directions — up/down value, left/right
        // moves the value to another slot (labels stay). 0-based
        // scale, matching Chart::area. Geometry comes from the svg's
        // own viewBox (Round 35): the server renders 640x336, so the
        // old hardcoded 156/140/160 (H=180) dragged the wrong values
        // on the lower half of the chart.
        const vb = drag.svg.viewBox.baseVal;
        const cW = vb.width || 640, cH = vb.height || 180;
        // Round 46: the drag scale is the max frozen at pointerdown
        // (drag.max0) — never recomputed here, so the value tracks
        // the finger 1:1 for the whole drag and the line's other
        // vertices never move.
        const max0 = drag.max0;
        // Round 43: per-kind drag step (see dragStep above) + the
        // pointer clamped to the chart's drawable band, so the dot
        // never leaves the frame; the value is computed from the
        // clamped y so dot and value always agree.
        const step = dragStep(drag.kind);
        const yC = Math.max(8, Math.min(cH - 20, y));
        const raw = (((cH - 24) - yC) / (cH - 40)) * max0;
        // The value in whole steps (never negative); formatting via
        // the step count keeps the string exact — 0.7, 1, 28.68 —
        // never 0.7000000000000001 from q * step float dust.
        const q = Math.max(0, Math.round(raw / step));
        const per = step === 0.1 ? 10 : (step === 0.01 ? 100 : 1);
        drag.rows[drag.idx].b = String(q / per);
        // fix222 left/right: target slot from finger x; reorder value.
        const xC = Math.max(8, Math.min(cW - 8 - CHART_RM, x));
        const sorted0 = sortViewsDisplay(drag.rows);
        const pos0 = sorted0.findIndex((r) => r.dom === drag.idx);
        if (sorted0.length > 1 && pos0 >= 0) {
          const target = Math.max(0, Math.min(sorted0.length - 1,
            Math.round((xC - 8) / (cW - 16 - CHART_RM) * (sorted0.length - 1))));
          if (target !== pos0) {
            const vals = sorted0.map((r) => drag.rows[r.dom].b);
            const moved = vals.splice(pos0, 1)[0];
            vals.splice(target, 0, moved);
            sorted0.forEach((r, i) => { drag.rows[r.dom].b = vals[i]; });
            drag.idx = sorted0[target].dom;
          }
        }
        g.querySelectorAll('tbody tr, .ed-row').forEach((rEl, i) => {
          const inp = rEl.querySelectorAll('input')[1];
          if (inp && drag.rows[i]) inp.value = drag.rows[i].b;
        });
        // Same time-sorted display order as redrawChart (round 17):
        // the line must not jump when the drag starts on an
        // out-of-order table. The dragged dot is found by its DOM
        // index inside the sorted copy.
        const sorted = sortViewsDisplay(drag.rows);
        const pts = sorted.map((r, i) => ({
          x: 8 + (i / (sorted.length - 1)) * (cW - 16 - CHART_RM),
          y: (cH - 24) - (parseFloat(r.b) || 0) / max0 * (cH - 40),
        }));
        // Round 43: the dragged dot + its line vertex follow the
        // FINGER (the clamped pointer y), not the snapped value —
        // with a 0.1 or 1-unit step the snapped position sits up to
        // half a step from the finger, which read as a dead zone
        // then a jump. On release, endDrag → redrawChart settles
        // the dot onto the snapped value.
        const pos = sorted.findIndex((r) => r.dom === drag.idx);
        if (pos >= 0) { pts[pos].x = xC; pts[pos].y = yC; }
        moveDotLine(drag.svg, pts, cH - 20);
        if (pos >= 0) {
          drag.dot.setAttribute('cx', pts[pos].x.toFixed(1));
          drag.dot.setAttribute('cy', pts[pos].y.toFixed(1));
          if (drag.hit) { drag.hit.setAttribute('cx', pts[pos].x.toFixed(1)); drag.hit.setAttribute('cy', pts[pos].y.toFixed(1)); }
        }
      } else {
        const duration = parseFloat(drag.svg.dataset.duration) || 0;
        // Section matching 1: curve height comes from the svg's own
        // viewBox (640x166 now), not the old hardcoded 200.
        const cH = (drag.svg.viewBox.baseVal.height || 200);
        // Round 48: the curve's plot width is cW-20-CURVE_RM (the
        // right margin for the label column) — the pointer-x to time
        // conversion must use it, or the dot lags/leads the finger.
        const cW = (drag.svg.viewBox.baseVal.width || 640);
        const t = Math.round(Math.max(0, Math.min(duration, ((x - 10) / (cW - 20 - CURVE_RM)) * duration)) * 10) / 10;
        const pct = Math.round(Math.max(0, Math.min(100, (((cH - 30) - y) / (cH - 56)) * 100)) * 10) / 10;
        drag.rows[drag.idx].a = String(t);
        drag.rows[drag.idx].b = String(pct);
        const sorted = drag.rows
          .map((r, i) => ({ t: parseMmss(r.a), pct: parseFloat(r.b), i }))
          .filter(r => r.t !== null && !isNaN(r.t) && !isNaN(r.pct))
          .sort((a, b) => a.t - b.t);
        const X = (tt) => 10 + Math.min(1, Math.max(0, tt / duration)) * (cW - 20 - CURVE_RM);
        const Y = (pp) => (cH - 30) - (Math.min(100, Math.max(0, pp)) / 100) * (cH - 56);
        const pts = sorted.map(r => ({ x: X(r.t), y: Y(r.pct) }));
        moveDotLine(drag.svg, pts, cH - 26);
        const pos = sorted.findIndex(r => r.i === drag.idx);
        if (pos >= 0) {
          drag.dot.setAttribute('cx', pts[pos].x.toFixed(1));
          drag.dot.setAttribute('cy', pts[pos].y.toFixed(1));
          if (drag.hit) { drag.hit.setAttribute('cx', pts[pos].x.toFixed(1)); drag.hit.setAttribute('cy', pts[pos].y.toFixed(1)); }
        }
        if (ins[0]) ins[0].value = String(t);
        if (ins[1]) ins[1].value = String(pct);
      }
    });
    const endDrag = () => {
      if (!drag) return;
      const kind = drag.kind;
      drag = null;
      // Re-sort the table now that the drag is over, so the DOM rows
      // are back in time order and the drag-dot data-i indexes match
      // their rows again.
      sortTableRows(kind);
      syncTyped(kind); // fix220 drag shape must survive Save
      redrawChart(kind);
    };
    editor.addEventListener('pointerup', endDrag);
    editor.addEventListener('pointercancel', endDrag);

    // --- Double-tap chart to add a point, double-tap a dot to delete ---
    editor.querySelectorAll('svg[data-chart="pct"]').forEach((svg) => {
      svg.addEventListener('dblclick', (ev) => {
        const kind = svg.dataset.curve === 'retention' ? 'retention' : (svg.dataset.curve === 'likes' ? 'likes_series' : null);
        const dot = resolveDragDot(ev.target);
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
          // Round 48: the curve's plot width is cW-20-CURVE_RM (the
          // right margin for the label column), not the old 620.
          const cW = (svg.viewBox.baseVal.width || 640);
          const t = Math.max(0, Math.min(duration, ((x - 10) / (cW - 20 - CURVE_RM)) * duration));
          // Section matching 1: curve height from the svg's viewBox.
          const cH = (svg.viewBox.baseVal.height || 200);
          const pct = Math.max(0, Math.min(100, (((cH - 30) - y) / (cH - 56)) * 100));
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
        // REMAINING 5: the new point lands in its SORTED position at
        // once — the old code left it appended last until the next
        // blur, so a mid-curve point sat out of order.
        sortTableRows(kind);
        redrawChart(kind);
      });
    });

    // --- Add / delete data-point rows ---
    // Build one blank data-point row from the group's data-names list
    // (e.g. "words[word][],words[cnt][]") — used when the group has no
    // rows left to clone (all deleted).
    const blankRow = (g, isTable) => {
      const names = (g.dataset.names || '').split(',').map(s => s.trim()).filter(Boolean);
      if (!names.length) return null;
      const mkInput = (n, cls) => {
        const inp = document.createElement('input');
        inp.setAttribute('class', cls);
        inp.setAttribute('name', n);
        return inp;
      };
      if (isTable) {
        const tr = document.createElement('tr');
        names.forEach(n => {
          const td = document.createElement('td');
          td.appendChild(mkInput(n, 'in'));
          tr.appendChild(td);
        });
        const td = document.createElement('td');
        // Round 19: ↑/↓ move buttons on blank rows too — except the
        // groups whose order is value-derived (Search, children).
        if (g.dataset.kind !== 'search' && g.dataset.kind !== 'children') {
          ['row-up', 'row-down'].forEach((cls, i) => {
            const m = document.createElement('button');
            m.setAttribute('type', 'button');
            m.setAttribute('class', cls);
            m.textContent = i === 0 ? '↑' : '↓';
            td.appendChild(m);
          });
        }
        const b = document.createElement('button');
        b.setAttribute('type', 'button');
        b.setAttribute('class', 'btn-icon dp-del');
        b.textContent = '✕';
        td.appendChild(b);
        tr.appendChild(td);
        return tr;
      }
      const row = document.createElement('div');
      row.setAttribute('class', 'ed-row');
      const b = document.createElement('button');
      b.setAttribute('type', 'button');
      b.setAttribute('class', 'ed-del');
      b.textContent = '✕';
      row.appendChild(b);
      // Round 19: ↑/↓ move buttons on blank rows too — except the
      // groups whose order is value-derived (Traffic, Locations).
      if (g.dataset.kind !== 'traffic' && g.dataset.kind !== 'location') {
        row.style.gridTemplateColumns = '28px 24px 24px minmax(0,1fr) 88px';
        ['row-up', 'row-down'].forEach((cls, i) => {
          const m = document.createElement('button');
          m.setAttribute('type', 'button');
          m.setAttribute('class', cls);
          m.textContent = i === 0 ? '↑' : '↓';
          row.appendChild(m);
        });
      }
      names.forEach((n, i) => row.appendChild(mkInput(n, i === 0 ? 'in ed-label' : 'in ed-val')));
      const bar = document.createElement('div');
      bar.setAttribute('class', 'ed-bar');
      const fill = document.createElement('div');
      fill.setAttribute('class', 'ed-bar-fill');
      fill.style.width = '0%';
      bar.appendChild(fill);
      row.appendChild(bar);
      return row;
    };
    // Round 47: defaults for a chart's "+ Add point" — the new row
    // is prefilled with a value so a dot appears on tap.
    // fix275: trend tables (series / trend_*) prefill ONLY the
    // latest point's value (line continues flat) — the label/date
    // stays EMPTY, never auto-filled; the user types a date only
    // if they want one shown. Empty-label points plot normally.
    // Curves (retention / likes_series): the last time + 1s and the
    // last %, unless that runs past the video duration — then the
    // midpoint of the last segment, which is always inside the chart
    // and distinct from every stored time. Any other group keeps the
    // blank row (a new traffic source or location has no "next"
    // value to continue).
    const fmtCurveTime = (s) => {
      // "0:45" for whole seconds, "0:45.5" for fractions — both parse
      // (parseMmss handles "m:ss.d" like the server's parse_mmss).
      if (Math.abs(s - Math.round(s)) < 1e-9) return fmtMss(s);
      const whole = Math.floor(s);
      return Math.floor(whole / 60) + ':' + String(whole % 60).padStart(2, '0') + '.' + Math.round((s - whole) * 10);
    };
    const nextChartPoint = (kind) => {
      const isTrend = kind === 'series' || (typeof kind === 'string' && kind.indexOf('trend_') === 0);
      const isCurve = kind === 'retention' || kind === 'likes_series';
      if (!isTrend && !isCurve) return null;
      const rows = readRows(kind);
      if (!rows.length) return null;
      if (isTrend) {
        // fix275: value only, label empty (no auto date).
        let lastVal = '';
        rows.forEach((r) => {
          const v = (r.b ?? '').trim();
          if (v !== '' && !isNaN(parseFloat(v))) lastVal = v;
        });
        return lastVal === '' ? null : { a: '', b: lastVal };
      }
      // Curves: times are "m:ss" (parseMmss), values are %.
      let best = null;
      let lastPct = '';
      rows.forEach((r) => {
        const p = (r.b ?? '').trim();
        if (p !== '' && !isNaN(parseFloat(p))) lastPct = p;
        const t = parseMmss((r.a ?? '').trim());
        if (t !== null && !isNaN(t) && (best === null || t > best.t)) best = { t, pct: p };
      });
      if (best === null) return lastPct === '' ? null : { a: '', b: lastPct };
      const pct = (best.pct !== '' && !isNaN(parseFloat(best.pct))) ? best.pct : lastPct;
      const durInput = form ? form.querySelector('[name="metrics[video_duration_s]"]') : null;
      const duration = (durInput && parseFloat(durInput.value) > 0) ? parseFloat(durInput.value) : 0;
      if (duration <= 0 || best.t + 1 <= duration) return { a: fmtCurveTime(best.t + 1), b: pct };
      // Past the end: midpoint of the last segment — always inside
      // the chart and distinct from every stored time (it lies
      // strictly between the two largest times).
      let prev = null;
      rows.forEach((r) => {
        const t = parseMmss((r.a ?? '').trim());
        if (t !== null && !isNaN(t) && t < best.t && (prev === null || t > prev)) prev = t;
      });
      if (prev === null) return { a: fmtCurveTime(best.t), b: pct };
      return { a: fmtCurveTime((best.t + prev) / 2), b: pct };
    };
    document.addEventListener('click', (ev) => {
      // Consume the row-button mousedown flag (see the focusout guard):
      // the click has landed, so a later blur must sort again.
      rowBtnArmed = false;
      // The pointer is up by the time a click fires (pointerup always
      // precedes it) — clear the flag here too so a missed pointerup
      // can never swallow a later sort.
      pointerDown = false;
      const addBtn = ev.target.closest('.dp-add');
      if (addBtn) {
        const kind = addBtn.dataset.table;
        const g = addBtn.closest('.dp-group') || groupFor(kind);
        if (!g) return;
        const isTable = g.tagName === 'TABLE';
        // Round 47: derive the new chart point BEFORE appending — the
        // row is prefilled (next date + last value / next time + last
        // %) so redrawChart below plots a dot for it immediately. A
        // blank row plots nothing, which is the reported defect.
        const defaults = nextChartPoint(kind);
        const rows = g.querySelectorAll(isTable ? 'tbody tr' : '.ed-row');
        const last = rows[rows.length - 1];
        let row;
        if (last) {
          const clone = last.cloneNode(true);
          clone.querySelectorAll('input').forEach(i => i.value = '');
          const fill = clone.querySelector('.ed-bar-fill');
          if (fill) fill.style.width = '0%';
          row = clone;
        } else {
          row = blankRow(g, isTable);
          if (!row) return;
        }
        if (kind) {
          // Round 47: sort the EXISTING rows BEFORE appending the
          // new one — so the new row stays last (append order). The
          // chart double-tap handler and the commit-sort flows both
          // find the just-added row as the last row; sorting after
          // the append moved the prefilled row into time order (e.g.
          // retention "0:45" between 0:43 and 0:48) and the
          // double-tap handler then overwrote the wrong row. The new
          // row sorts into its place on the next commit, and the
          // chart's display copy is sorted anyway, so the dot lands
          // in the right place. This also keeps the table ordered if
          // an earlier edit left it unsorted (e.g. typed then + Add
          // before blur).
          sortTableRows(kind);
        }
        if (isTable) g.querySelector('tbody').appendChild(row);
        else g.insertBefore(row, addBtn);
        if (defaults) {
          const ins = row.querySelectorAll('input');
          if (ins[0]) ins[0].value = defaults.a;
          if (ins[1]) ins[1].value = defaults.b;
        }
        if (kind) redrawChart(kind);
        refreshPreviews();
        updateAgeTotals();
        return;
      }
      const delBtn = ev.target.closest('.dp-del, .ed-del');
      if (delBtn) {
        const row = delBtn.closest('tr, .ed-row');
        const g = delBtn.closest('.dp-group');
        if (!row || !g) return;
        // Deleting the last row leaves zero rows — no ghost row that
        // needs a second delete. The section's empty state ("not ready
        // yet") shows via refreshPreviews; + Add rebuilds a blank row
        // from the group's data-names.
        row.remove();
        if (g.dataset.kind) {
          // The blur into this button skipped the sort by design (so
          // the button would not move under the pointer) — re-sort
          // NOW that the click has landed, or a time edit made just
          // before the delete stays out of order until a further edit
          // (live bug: 48 stayed 5th after deleting 47.9).
          sortTableRows(g.dataset.kind);
          redrawChart(g.dataset.kind);
        }
        refreshPreviews();
        updateAgeTotals();
        return;
      }
      // Round 19: manual row reorder (↑/↓) — the DOM order is what
      // the form submits, so the move survives Save via sort_order.
      // Gender pins Other last after any move; Age/Gender are never
      // value-sorted, so a manual move is the only way they reorder.
      const moveBtn = ev.target.closest('.row-up, .row-down');
      if (moveBtn) {
        const row = moveBtn.closest('tr, .ed-row');
        const g = moveBtn.closest('.dp-group');
        if (!row || !g) return;
        if (moveRow(row, moveBtn.classList.contains('row-up'))) {
          if (g.dataset.kind === 'gender') pinGenderOtherLast(g);
          if (g.dataset.kind) redrawChart(g.dataset.kind);
          refreshPreviews();
          updateAgeTotals();
        }
      }
      // Round 20: NO sort flushes from a click handler — re-appending
      // the rows during a click removes the just-focused input from
      // the DOM and drops focus to <body> (round 15, pinned by its
      // test). A deferred sort flushes on the next guard-passing
      // blur/change instead (see the focusout / change handlers).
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
          // No most-liked time given: peak mid-video (a curve peaking
          // at 0:00 looks suspicious — the reference peaks mid-video).
          const peak = likeInput ? (parseMmss(likeInput.value) ?? duration * 4 / 7) : duration * 4 / 7;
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

    // fix278 Auto Fill Graph (board): entered dates/quantities se
    // Gemini organic graph, rows fill + instant redraw, Save user ka.
    document.querySelectorAll('[data-autofill]').forEach((btn) => {
      btn.addEventListener('click', () => {
        const kind = btn.dataset.autofill;
        const pts = readRows(kind).map((r) => ({ label: r.a, value: r.b }));
        const ctx = {};
        ['views','likes','comments','shares','saves','video_duration_s','avg_watched_pct','most_stopped_at','most_liked_at'].forEach((n) => {
          const el = form && form.querySelector('[name="metrics[' + n + ']"]');
          if (el && el.value.trim() !== '') ctx[n] = el.value.trim();
        });
        ctx.total = ctx.views || ''; ctx.duration = ctx.video_duration_s || '';
        window.__fxAutoFill(kind, pts, ctx, btn).then((d) => {
          const timed = kind === 'retention' || kind === 'likes_series';
          writeRows(kind, d.points.map((p) => timed ? { t: p.label, pct: p.value } : { label: p.label, value: p.value }),
            timed ? ['t', 'pct'] : ['label', 'value']);
          redrawChart(kind); syncTyped(kind); refreshPreviews();
        }).catch(() => { btn.textContent = 'Auto Fill Graph (try again)'; });
      });
    });

    // REMAINING 2: seed the derivation signatures from the stored rows
    // so opening the editor (or a duration-only change) never rewrites
    // a stored summary. A kind whose summaries are all blank keeps no
    // signature, so its first redraw still fills the missing values
    // once from the curve.
    ['retention', 'likes_series'].forEach((kind) => {
      if (groupFor(kind) && !summariesBlank(kind)) lastDerived[kind] = curveSigFor(kind);
    });

    refreshBars();
  }

  // Round 19: paint the Age running total on load (editor + create).
  updateAgeTotals();
});

/* fix124 page loading/opening system (recording f4b8ea29).
   fix135: callable taake SPA soft-nav ke baad naye page par bhi chale. */
/* fix145: Profile Analytics loading screen real copy - har open,
   har tab, har range par hamesha (user 10:09: is page par ek-dafa
   wala rule NAHI, bar-bar loading screen aayegi). */
window.__fxAnalyticsSkel = function (ms, kind) {
  if (typeof document === 'undefined') return;
  document.querySelectorAll('.fx145-skel').forEach(function (el) { el.remove(); });
  var s = document.createElement('div');
  s.className = 'fx145-skel'; s.setAttribute('aria-hidden', 'true');
  if (kind === 'viewers') {
    // fix263 (97704 measured 702x1600): Viewers loading sirf dono
    // asal sections par crop-fit. Cards/headings ke live rects use
    // hote hain, is liye date/text/position jump nahi; grey boxes
    // screenshot ratios par hain (KM tiles 298x168 + chart 616x325,
    // insights thin 644x56 + big, card width 674 shot px). Ek hi
    // overlay hai, 1000ms par fade ke baghair ek saath remove.
    var panel = document.querySelector('.pa-panel[data-pa-panel="viewers"]:not([hidden])');
    var km = panel && panel.querySelector('.pa-viewers-km-card');
    var ins = panel && panel.querySelector('.pa-viewers-insights-card');
    var pills = panel && panel.querySelector('.pa-pills');
    if (km && ins && pills) {
      var pr = pills.getBoundingClientRect(), kr = km.getBoundingClientRect(), ir = ins.getBoundingClientRect();
      if (kr.width > 0 && ir.width > 0 && pr.bottom > 0) {
        var top = Math.round(pr.bottom);
        s.className = 'fx145-skel fx263-viewers-skel';
        s.style.top = top + 'px';
        var px = function (n) { return Math.round(n * 10) / 10 + 'px'; };
        var box = function (cls, l, t, w, h) {
          return '<div class="' + cls + '" style="left:' + px(l) + ';top:' + px(t) + ';width:' + px(w) + ';height:' + px(h) + '"></div>';
        };
        var head = function (card) {
          var h = card.querySelector('.pa-card-head'), hr = h && h.getBoundingClientRect();
          if (!hr || hr.width <= 0) return '';
          var title = h.querySelector('h2');
          return '<div class="fx263-head" style="left:' + px(hr.left) + ';top:' + px(hr.top - top) + ';width:' + px(hr.width) + ';height:' + px(hr.height) + '">' +
            '<h2>' + (title ? title.textContent : '') + '</h2><span class="pa-info">i</span></div>';
        };
        var ks = kr.width / 674, is = ir.width / 674;
        var kRadius = window.getComputedStyle ? window.getComputedStyle(km).borderRadius : '12px';
        var iRadius = window.getComputedStyle ? window.getComputedStyle(ins).borderRadius : '12px';
        s.innerHTML =
          '<div class="fx263-card" style="left:' + px(kr.left) + ';top:' + px(kr.top - top) + ';width:' + px(kr.width) + ';height:' + px(kr.height) + ';border-radius:' + kRadius + '"></div>' +
          '<div class="fx263-card" style="left:' + px(ir.left) + ';top:' + px(ir.top - top) + ';width:' + px(ir.width) + ';height:' + px(Math.max(ir.height, window.innerHeight - ir.top)) + ';border-radius:' + iRadius + '"></div>' +
          head(km) + head(ins) +
          box('fx263-b', kr.left + 29 * ks, kr.top - top + 143 * ks, 298 * ks, 168 * ks) +
          box('fx263-b', kr.left + 344 * ks, kr.top - top + 143 * ks, 298 * ks, 168 * ks) +
          box('fx263-b', kr.left + 29 * ks, kr.top - top + 347 * ks, 616 * ks, 325 * ks) +
          box('fx263-b', ir.left + 15 * is, ir.top - top + 100 * is, 644 * is, 56 * is) +
          box('fx263-b', ir.left + 15 * is, ir.top - top + 176 * is, 644 * is, Math.max(366 * is, window.innerHeight - (ir.top + 176 * is)));
        document.body.appendChild(s);
        setTimeout(function () { s.remove(); }, 1000);
        return;
      }
    }
  }
  if (kind === 'followers') {
    // fix262 (user screenshot 97576, 899x2048 / 2.288): Followers
    // loading exact crop-fit asal Key metrics + Follower insights
    // cards ke measured rects par. Tabs/pills/selected range aur
    // dono headings asal DOM wali jagah par clear rehte hain (heading
    // clone exact rect par), date/data white card panels ke peeche.
    // KM: inset 15.7, tiles 167x94.4 gap 9.6, chart 345x182.7
    // gap 20.1. Insights: inset 7.4, thin bar 361x32.3, big box
    // gap 10 neeche screen tak. Sirf ~1s, phir instant remove -
    // koi fade/jump nahi, page peeche already loaded hai.
    ms = 1000;
    var panel = document.querySelector('.pa-panel[data-pa-panel="followers"]:not([hidden])');
    var km = panel && panel.querySelector('.pa-followers-km-card');
    var ins = panel && panel.querySelector('.pa-followers-insights-card');
    var kmR = km && km.getBoundingClientRect();
    var insR = ins && ins.getBoundingClientRect();
    if (kmR && insR && kmR.width > 0 && insR.width > 0) {
      s.className = 'fx145-skel fx262-followers-skel';
      var px = function (n) { return Math.round(n * 10) / 10 + 'px'; };
      var box = function (cls, l, t, w, h) {
        return '<div class="' + cls + '" style="left:' + px(l) + ';top:' + px(t) + ';width:' + px(w) + ';height:' + px(h) + '"></div>';
      };
      var k = kmR.width / 375.7;
      var kmHead = km.querySelector('.pa-card-head');
      var insHead = ins.querySelector('.pa-card-head');
      var kmHeadR = kmHead && kmHead.getBoundingClientRect();
      var insHeadR = insHead && insHead.getBoundingClientRect();
      var tilesTop = (kmHeadR ? kmHeadR.top : kmR.top + 20 * k) + 41 * k;
      var chartTop = tilesTop + (94.4 + 20.1) * k;
      var kmBottom = Math.max(kmR.bottom, chartTop + (182.7 + 16) * k);
      var insTop = kmR.top + 395.5 * k; // fix262 correction: insights section REAL opposite (KM top + 905 shot px), loaded card height se neeche nahi
      var insHeadTop = insTop + (insHeadR ? insHeadR.top - insR.top : 20 * k);
      var thinTop = insHeadTop + 28.8 * k;
      var bigTop = thinTop + (32.3 + 10) * k;
      var html = box('fx262-card', kmR.left, kmR.top, kmR.width, kmBottom - kmR.top);
      html += box('fx262-b', kmR.left + 15.7 * k, tilesTop, 167 * k, 94.4 * k);
      html += box('fx262-b', kmR.left + (15.7 + 167 + 9.6) * k, tilesTop, 167 * k, 94.4 * k);
      html += box('fx262-b', kmR.left + 15.7 * k, chartTop, 345 * k, 182.7 * k);
      html += box('fx262-card', insR.left, insTop, insR.width, Math.max(insR.height, window.innerHeight - insTop));
      html += box('fx262-b', insR.left + 7.4 * k, thinTop, 361 * k, 32.3 * k);
      html += box('fx262-b', insR.left + 7.4 * k, bigTop, 361 * k, Math.max(0, window.innerHeight - bigTop));
      s.innerHTML = html;
      [[kmHead, kmHeadR], [insHead, insHeadR]].forEach(function (pair) {
        if (!pair[0] || !pair[1]) return;
        var clone = pair[0].cloneNode(true);
        clone.classList.add('fx262-head');
        // fix262 proof correction: REAL headings ke saath info icon
        // bhi lazmi visible ho - clone mein icon na ho to add karo,
        // aur overlay ke andar usay explicit real icon image do.
        var info = clone.querySelector('.pa-info');
        if (!info) {
          info = document.createElement('span');
          info.className = 'pa-info';
          info.textContent = 'i';
          clone.appendChild(info);
        }
        info.style.backgroundImage = "url('/assets/img/pa-info-real-v3.png')";
        clone.style.left = px(pair[1].left); clone.style.top = px(pair[0] === insHead ? insHeadTop : pair[1].top);
        clone.style.width = px(pair[1].width); clone.style.height = px(pair[1].height);
        s.appendChild(clone);
      });
      document.body.appendChild(s);
      setTimeout(function () { s.remove(); }, ms);
      return;
    }
    s.className = 'fx145-skel fx161-followers-skel';
    s.innerHTML = '<div class="fx145-strip"></div><div class="fx145-card fx161-card">' +
      '<div class="fx161-head">Key metrics</div>' +
      '<div class="fx145-row fx161-tiles"><div class="b"></div><div class="b"></div></div>' +
      '<div class="b fx161-chart"></div></div>' +
      '<div class="fx145-card fx161-big"><div class="b"></div></div>';
  } else if (kind === 'viewers') { // fix162 Viewers fallback, header locked
    // fix161: Followers skeleton real jaisa (fix118 recording):
    // heading rehta hai, date gayab, 2 tiles + chart + big grey.
    s.className = 'fx145-skel fx161-followers-skel';
    s.innerHTML = '<div class="fx145-strip"></div><div class="fx145-card fx161-card">' +
      '<div class="fx161-head">Key metrics</div>' +
      '<div class="fx145-row fx161-tiles"><div class="b"></div><div class="b"></div></div>' +
      '<div class="b fx161-chart"></div></div>' +
      '<div class="fx145-card fx161-big"><div class="b"></div></div>';
  } else s.innerHTML = '<div class="fx145-strip"></div><div class="fx145-card">' +
    '<div class="b fx145-small"></div>' +
    '<div class="fx145-row"><div class="b"></div><div class="b"></div></div>' +
    '<div class="fx145-row"><div class="b"></div><div class="b"></div></div>' +
    '<div class="fx145-row"><div class="b"></div><div class="b"></div></div>' +
    '<div class="b fx145-wide"></div></div>';
  // fix166 (user 01:01): range change par loading, pills par nahi -
  // skeleton pills ke neeche se shuru, pills saaf dikhen (strip gayab).
  var pillsRow = document.querySelector('.pa-panel:not([hidden]) .pa-pills');
  if (pillsRow) {
    var pr = pillsRow.getBoundingClientRect();
    if (pr.bottom > 0) {
      s.style.top = Math.round(pr.bottom) + 'px';
      s.classList.add('fx166-below-pills');
      var strip = s.querySelector('.fx145-strip'); if (strip) strip.remove();
    }
  }
  document.body.appendChild(s);
  setTimeout(function () { s.classList.add('out'); setTimeout(function () { s.remove(); }, 270); }, ms || 1400);
};
window.__fxPageInit = function (isBack) {
  // fix138: har page init par scroll lock saaf (player band ho to).
  try { if (!document.querySelector('.pf-player:not([hidden])')) { document.body.style.overflow = ''; document.documentElement.style.overflow = ''; } } catch (e) {}
  // fix136: back par koi skeleton/dots/dark/staged nahi - seedha
  // pichla page, white screen bilkul nahi. Full-page back-forward
  // navigation bhi back hai.
  try {
    var nav = performance.getEntriesByType && performance.getEntriesByType('navigation')[0];
    if (nav && nav.type === 'back_forward') isBack = true;
  } catch (e) {}
  if (isBack) return;
  if (typeof document === 'undefined' || typeof location === 'undefined') return;
  var path = location.pathname, edit = /[?&]mode=edit/.test(location.search);
  if (typeof sessionStorage !== 'undefined' && sessionStorage.getItem('fx134-ptr')) { sessionStorage.removeItem('fx134-ptr'); document.documentElement.classList.add('fx134-nofade'); return; }
  function once(key) { try { if (sessionStorage.getItem(key)) return false; sessionStorage.setItem(key, '1'); } catch (e) {} return true; }
  function dots(ms) {
    var d = document.createElement('div');
    d.className = 'fx124-dots'; d.innerHTML = '<i></i><i></i><i></i>';
    document.body.appendChild(d);
    setTimeout(function () { d.remove(); }, ms);
  }
  function skeleton(hero, ms) {
    var s = document.createElement('div');
    // fix138: board skeleton header ke bilkul neeche se pura cover -
    // pehle top:104px thumbnail ke beech se shuru hota tha, aadhi
    // thumbnail upar aadhi loading screen neeche dikhti thi.
    s.className = 'fx124-skel' + (hero ? ' fx138-board-skel' : '');
    // fix138: skeleton boxes sections/columns ke upar exact fit -
    // hero thumb, posted line, stats row, tabs bar, tiles 2-col, chart.
    // fix227 (real 97488 vs ours 97489, 899x2048/2.288): hero
    // 80x107.1, posted 187.9x17, 5 stat circles 20x20 + labels
    // 33.7x16.6, tabs + Key metrics heading/updated real text
    // visible, white card tiles 167x93.5 (2+2+1) + chart box.
    // fix234: tabs skeleton ke ANDAR clear text (DOM se clone,
    // selected tab exact) - peeche wale page ke tabs se
    // overlap/merge kabhi nahi.
    // fix241 (user 2026-12-16): loading ke dauran Key metrics +
    // Updated in real time. lines NA show hon - card mein sirf
    // white blank jagah, heading load khatam hone par data ke
    // saath aaye. Khali h2/p sirf exact spacing ke liye hain taake
    // tiles apni jagah se na hilen.
    var fxTabs = '';
    if (hero) {
      var tEl = document.querySelector('.board-page .bp-tabs');
      if (tEl) fxTabs = tEl.innerHTML;
    }
    if (!fxTabs) fxTabs = '<a>Inspiration</a><a class="on">Overview</a><a>Viewers</a><a>Engagement</a>';
    // fix243 (user 2026-12-16 crop-fit): duplicate tabs clone loaded
    // tabs se alag dikhta tha (board padding na hone se ~37 shot px
    // left, ~10px neeche, underline moti) - loading ke baad screen
    // cut/swap lagta tha. Ab skeleton tabs ko chhoota hi nahi: tabs
    // strip transparent hai, peeche wale ASAL tabs (wahi DOM, wahi
    // underline) exact same dikhte hain, koi animation/loading nahi.
    // Grey boxes user ke crop ki tarah measured rects par fit hain:
    // upar crop = thumbnail + posted date + 5 icons/quantities,
    // neeche crop = Key metrics card ke andar 5 tiles + graph slot
    // (card ke exact rect ke andar, sides se bahar nahi). Key
    // metrics/Updated white card panel ke peeche hide (fix241).
    var fxCrop = '';
    if (hero) {
      try {
        var R = function (el) { return el ? el.getBoundingClientRect() : null; };
        var tabsR = R(document.querySelector('.board-page .bp-tabs'));
        var thumbR = R(document.querySelector('.board-page .bp-thumb'));
        var cardR = R(document.querySelector('.board-page .bp-km-card'));
        var headR = R(document.querySelector('.board-page .bp-head'));
        if (tabsR && thumbR && cardR && tabsR.width > 0 && thumbR.width > 0 && cardR.width > 0) {
          var px = function (n) { return Math.round(n * 10) / 10 + 'px'; };
          var box = function (cls, l, t, w, h) {
            return '<div class="' + cls + '" style="left:' + px(l) + ';top:' + px(t) + ';width:' + px(w) + ';height:' + px(h) + '"></div>';
          };
          var headB = headR ? headR.bottom : 54;
          fxCrop += box('fx243-panel', 0, headB, window.innerWidth, Math.max(0, tabsR.top - headB));
          fxCrop += box('fx243-b', thumbR.left, thumbR.top, thumbR.width, thumbR.height);
          var postedR = R(document.querySelector('.board-page .bp-posted'));
          if (postedR && postedR.width > 0) {
            fxCrop += box('fx243-b', postedR.left + postedR.width / 2 - 93.95, postedR.top + postedR.height / 2 - 8.5, 187.9, 17);
          }
          var counts = document.querySelectorAll('.board-page .bp-count');
          var centres = [];
          counts.forEach(function (c) {
            var ic = R(c.querySelector('.bp-count-ic')), num = R(c.querySelector('.bp-count-num'));
            if (ic && ic.width > 0) {
              centres.push(ic.left + ic.width / 2);
              fxCrop += box('fx243-b fx243-circle', ic.left + ic.width / 2 - 10, ic.top + ic.height / 2 - 10.05, 20, 20.1);
              if (num && num.width > 0) fxCrop += box('fx243-b', ic.left + ic.width / 2 - 16.85, num.top + num.height / 2 - 8.3, 33.7, 16.6);
            }
          });
          for (var di = 0; di + 1 < centres.length; di++) {
            var ic0 = R(counts[di].querySelector('.bp-count-ic'));
            fxCrop += box('fx243-div', (centres[di] + centres[di + 1]) / 2, ic0.top + ic0.height / 2 - 16, 1, 32);
          }
          // tabs strip (tabsR.top..bottom) bilkul transparent - asal tabs.
          fxCrop += box('fx243-panel', 0, tabsR.bottom, window.innerWidth, Math.max(0, cardR.top - tabsR.bottom));
          fxCrop += box('fx243-card', cardR.left, cardR.top, cardR.width, cardR.height);
          document.querySelectorAll('.board-page .bp-km-cell').forEach(function (cell) {
            var cr = R(cell);
            if (cr && cr.width > 0) fxCrop += box('fx243-b fx243-tile', cr.left, cr.top, cr.width, cr.height);
          });
          var chartR = R(document.querySelector('.board-page [data-km-chart]:not([hidden])'));
          if (chartR && chartR.width > 0) fxCrop += box('fx243-b fx243-tile', chartR.left, chartR.top, chartR.width, chartR.height);
          fxCrop += '<div class="fx243-panel" style="left:0;right:0;top:' + px(cardR.bottom) + ';bottom:0"></div>';
        }
      } catch (e) { fxCrop = ''; }
    }
    if (fxCrop) s.className += ' fx243-crop';
    s.innerHTML = fxCrop ? fxCrop : hero
      ? '<div class="fx227-top"><div class="b hero"></div><div class="b posted"></div>' +
        '<div class="fx227-stats">' +
        '<div><i></i><span></span></div><div><i></i><span></span></div><div><i></i><span></span></div><div><i></i><span></span></div><div><i></i><span></span></div>' +
        '</div><nav class="fx234-tabs" aria-hidden="true">' + fxTabs + '</nav></div><div class="fx227-card">' +
        '<h2 class="fx234-km">&nbsp;</h2><p class="fx234-upd">&nbsp;</p>' +
        '<div class="row fx234-tiles"><div class="b"></div><div class="b"></div></div>' +
        '<div class="row"><div class="b"></div><div class="b"></div></div>' +
        '<div class="row fx227-one"><div class="b"></div></div><div class="b wide"></div></div>'
      : '<div class="row"><div class="b"></div><div class="b"></div></div>' +
        '<div class="b wide"></div><div class="row"><div class="b"></div><div class="b"></div></div>';
    if (hero) document.documentElement.classList.add('fx227-board-loading');
    document.body.appendChild(s);
    setTimeout(function () {
      s.classList.add('out');
      setTimeout(function () { s.remove(); document.documentElement.classList.remove('fx227-board-loading'); }, hero ? 0 : 320); // fix230 instant data
    }, ms);
  }
  // fix135: splash layout.php mein inline single hai - yahan dusri nahi.
  // fix143 real recording 66882: profile staged load - header/name/
  // counts/tabs foran, bio+Studio phir grid rows, avatar aakhir mein
  // fade. Sirf forward entry; back par __fxPageInit pehle hi return.
  if (/^\/profiles\/\d+$/.test(path) && !edit && !/[?&]video=/.test(location.search)) {
    var pp = document.querySelector('.pf-page'), seenP = false;
    seenP = !once('fx143-profile');
    if (pp && !seenP) { pp.classList.add('fx143-staged'); setTimeout(function () { pp.classList.remove('fx143-staged'); }, 1400); }
  }
  if (path === '/inbox' && once('fx143-inbox')) dots(750);
  if (path === '/friends' && once('fx143-friends')) { var dk = document.createElement('div'); dk.className = 'fx128-dark'; document.body.appendChild(dk); setTimeout(function () { dk.remove(); }, 680); }
  // fix154 (recording 95ca frame-by-frame): TikTok Studio loading
  // real exact - fix183 slide khatam seedha open, header (back/TikTok Studio/
  // gear) foran, blank #f2f2f2 body par centre red/cyan dots swap,
  // phir Posts/LIVE tabs, dots chalte rahen, phir white section
  // cards dots ke saath, phir content. fix175 (user 14:14): har
  // click par loading - load-once gate hata diya, back/Editor nahi.
  if (/\/studio$/.test(path) && !edit) {
    var sp = document.querySelector('.pf-studio-page');
    if (sp && !sp.querySelector('.fx154-studio-ov')) {
      sp.classList.add('fx154-studio-load', 'fx154-tabs'); // fix191: header + Posts/LIVE tabs foran, loading sirf neeche
      var ov = document.createElement('div');
      ov.className = 'fx154-studio-ov'; ov.setAttribute('aria-hidden', 'true');
      ov.innerHTML = '<span class="fx154-dots"><i></i><i></i></span>' +
        '<div class="fx154-cards"><div><span class="fx154-dots sm"><i></i><i></i></span></div>' +
        '<div><span class="fx154-dots sm"><i></i><i></i></span></div>' +
        '<div><span class="fx154-dots sm"><i></i><i></i></span></div></div>';
      sp.appendChild(ov);
      setTimeout(function () { sp.classList.add('fx154-cards-on'); }, 600); // fix174 cards dots screen
      setTimeout(function () {
        sp.classList.add('fx154-done');
        setTimeout(function () { ov.remove(); sp.classList.remove('fx154-studio-load', 'fx154-tabs', 'fx154-cards-on', 'fx154-done'); }, 300);
      }, 1000); // fix174 1s baad page open
    }
  }
  if (/\/analytics$/.test(path) && !edit && !/[?&]tab=content/.test(location.search)) window.__fxAnalyticsSkel(/[?&]tab=(followers|viewers)/.test(location.search) ? 1000 : 1600, /[?&]tab=(followers|viewers)/.test(location.search) ? (location.search.match(/[?&]tab=(followers|viewers)/)||[])[1] : null); // fix262+263 Followers/Viewers open 1s
  // fix227 (user 2026-12-16): Video analysis loading HAR More
  // insights click par - back karke dobara click ho to dobara
  // real skeleton. fix138 ka per-video once gate khatam. Board
  // ke andar tabs par skeleton nahi (tab swap page init nahi
  // chalata); Editor Mode par bhi nahi.
  var bm = path.match(/^\/boards\/(\d+)$/);
  if (bm && !edit) skeleton(true, 1000); // fix230 takreeban 1s
};
try { window.__fxPageInit(); } catch (e) {}

// fix135: idle prefetch hata diya - images se bandwidth compete karta tha.

/* fix153 pull-to-refresh scope (user 2026-12-11):
   - Profile page: real latest sync, sirf EK dafa per app open.
     Dobara pull par spinner/transform/reload bilkul nahi; app band
     karke dobara kholne (nayi session) par phir ek dafa.
   - Home/Friends: pull par sirf videos shuffle (neeche wali upar),
     page reload/sensing nahi.
   - Player, Profile Analytics, Video Analytics, TikTok Studio,
     Inbox aur baqi har page: pull-refresh bilkul nahi - spinner
     icon bhi nahi, reload bhi nahi.
   Ek hi delegated handler hai jo har touch par CURRENT path/DOM
   dekhta hai; SPA swap ke purane listeners stale page par refresh
   nahi chala sakte (player/analytics par refresh ki asal wajah). */
window.__fxPtrInit = function () {
  if (typeof document === 'undefined' || typeof location === 'undefined') return;
  document.querySelectorAll('.fx134-ptr').forEach(function (el) { el.remove(); });
  if (window.__fx153PtrBound) return;
  window.__fx153PtrBound = true;
  var startY = 0, startX = 0, dy = 0, pulling = false, busy = false, ctx = null, spin = null;
  function profileSynced() {
    try { return !!sessionStorage.getItem('fx153-profile-sync'); } catch (e) { return false; }
  }
  function context() {
    var path = location.pathname;
    if (/[?&]mode=edit/.test(location.search)) return null;
    if (document.querySelector('.pf-player:not([hidden])')) return null;
    if (path === '/home' || path === '/' || path === '/friends') { // fix357 root par bhi Home
      var list = document.querySelector('.tk-feed-list');
      return list ? { kind: 'feed', content: list, scroller: list, light: false } : null;
    }
    if (/^\/profiles\/\d+$/.test(path) && !/[?&]video=/.test(location.search) && !profileSynced()) {
      var page = document.querySelector('.pf-page');
      return page ? { kind: 'profile', content: page, scroller: null, light: true } : null;
    }
    return null;
  }
  function atTop() { return ctx && ctx.scroller ? ctx.scroller.scrollTop <= 0 : window.scrollY <= 0; }
  function setPull(v) {
    if (!ctx || !spin) return;
    var t = Math.min(90, Math.max(0, v * 0.45));
    ctx.content.style.transform = t ? 'translateY(' + t + 'px)' : '';
    spin.style.opacity = Math.min(1, t / 56);
    spin.style.transform = 'rotate(' + (t * 4) + 'deg)';
  }
  function clearSpin() { if (spin) { spin.remove(); spin = null; } }
  document.addEventListener('touchstart', function (e) {
    pulling = false; dy = 0; ctx = null;
    if (busy || e.touches.length !== 1) return;
    ctx = context();
    if (!ctx || !atTop()) { ctx = null; return; }
    startY = e.touches[0].clientY; startX = e.touches[0].clientX; pulling = true;
    ctx.content.style.transition = 'none';
    spin = document.createElement('div');
    spin.className = 'fx134-ptr' + (ctx.light ? ' light' : '');
    spin.setAttribute('aria-hidden', 'true');
    document.body.appendChild(spin);
  }, { passive: true });
  document.addEventListener('touchmove', function (e) {
    if (!pulling || busy || !ctx || !ctx.content.isConnected) return;
    dy = e.touches[0].clientY - startY;
    var dx = Math.abs(e.touches[0].clientX - startX);
    if (dy > 8 && dy > dx && atTop()) { e.preventDefault(); setPull(dy); }
    else if (dy < 0) { pulling = false; setPull(0); clearSpin(); ctx = null; }
  }, { passive: false });
  function end() {
    if (!pulling || busy || !ctx) return;
    pulling = false;
    var c = ctx; ctx = null;
    c.content.style.transition = 'transform .25s ease-out';
    if (dy < 64) { if (spin) { var t = Math.min(90, Math.max(0, dy * 0.45)); c.content.style.transform = ''; spin.style.opacity = 0; } clearSpin(); dy = 0; return; }
    dy = 0;
    busy = true;
    c.content.style.transform = 'translateY(56px)';
    if (spin) { spin.style.transform = ''; spin.style.opacity = 1; spin.classList.add('spin'); }
    if (c.kind === 'feed') {
      /* fix153: Home/Friends pull = sirf shuffle, reload nahi. */
      setTimeout(function () {
        try { if (window.__fxFeedShuffle) window.__fxFeedShuffle(); } catch (e) {}
        c.content.style.transform = '';
        clearSpin(); busy = false;
      }, 650);
      return;
    }
    /* fix153: Profile sync is app-open mein ek hi dafa - trigger
       hote hi mark, taake fetch/reload ke baad dobara pull par
       spinner/reload na aaye. App dobara khulne par nayi session. */
    try { sessionStorage.setItem('fx153-profile-sync', '1'); sessionStorage.setItem('fx134-ptr', '1'); } catch (e) {}
    /* fix213: pull-refresh = sync=1 — sirf profile page sensing
       (videos/header latest); Studio/Analytics/board edits server
       preserve karta hai. Pencil fetch sync nahi bhejta = full fresh.
       fix151: Profile pull-refresh = real latest re-fetch. Sirf
       reload se purana data hi aata tha; ab wahi username dobara
       fetch (nayi video top, quantities, avatar, captions,
       thumbnails sab latest), complete par generate +
       replace_profile_id se purani profile replace, phir nayi
       profile khul jati hai. Fetch fail ho to purani profile
       reload - data kabhi fake update nahi dikhta. */
    var pfPage = document.querySelector('.pf-page[data-pf-username]');
    var pfUser = pfPage ? (pfPage.getAttribute('data-pf-username') || '') : '';
    var pfCsrfEl = document.getElementById('pf-fetch-csrf');
    if (pfPage && pfUser && pfCsrfEl && window.fetch) {
      var pfCsrf = pfCsrfEl.value, pfId = pfPage.getAttribute('data-pf-id') || '';
      var pfPost = function (url, body) {
        return fetch(url, { method: 'POST', headers: { 'Content-Type': 'application/x-www-form-urlencoded' }, credentials: 'same-origin', body: body })
          .then(function (r) { return r.json().then(function (d) { return { ok: r.ok, data: d }; }); });
      };
      var pfFail = function () { if (window.__fxSoftRefresh) window.__fxSoftRefresh(); }; // fix177: reload/loading line kabhi nahi
      pfPost('/profiles/fetch', 'csrf=' + encodeURIComponent(pfCsrf) + '&ajax=1&replace_profile_id=' + encodeURIComponent(pfId) + '&profile_username=' + encodeURIComponent(pfUser)).then(function (r) {
        if (!r.ok || !r.data.ok || !r.data.job_id) { pfFail(); return; }
        var jobId = r.data.job_id;
        var poll = setInterval(function () {
          fetch('/profiles/fetch/status?job=' + jobId, { credentials: 'same-origin' }).then(function (x) { return x.json(); }).then(function (d) {
            if (d.status === 'complete') {
              clearInterval(poll);
              pfPost('/profiles/generate', 'csrf=' + encodeURIComponent(pfCsrf) + '&ajax=1&sync=1&job=' + jobId + '&replace_profile_id=' + encodeURIComponent(pfId)).then(function (g) {
                if (g.ok && g.data.ok && g.data.redirect) { if (!(window.__fxGo && window.__fxGo(g.data.redirect)) && window.__fxSoftRefresh) window.__fxSoftRefresh(); } else pfFail(); // fix325: full navigation/loading line kabhi nahi
              }).catch(pfFail);
            } else if (d.status === 'failed' || d.ok === false) { clearInterval(poll); pfFail(); }
          }).catch(function () {});
        }, 3000);
      }).catch(pfFail);
    } else {
      setTimeout(function () { if (window.__fxSoftRefresh) window.__fxSoftRefresh(); }, 900); // fix177: reload/loading line kabhi nahi
    }
  }
  document.addEventListener('touchend', end, { passive: true });
  document.addEventListener('touchcancel', end, { passive: true });
};
try { window.__fxPtrInit(); } catch (e) {}



/* fix138: board tabs hamesha instant in-page swap - SPA se board par
   aane ke baad purane tab handlers naye DOM par nahi hote thay, tab
   tap SPA fetch + dobara skeleton lata tha. Delegated handler har
   haal mein chalta hai: koi fetch, koi load, sirf section swap. */
(function () {
  if (typeof document === 'undefined') return;
  var scrolls = {};
  function showBoardTab(tab, push, href) {
    var sec = document.getElementById('sec-' + tab);
    if (!sec) return false;
    var cur = document.querySelector('.bp-tabs a[data-tab].on');
    if (cur) scrolls[cur.dataset.tab] = window.scrollY || 0;
    ['inspiration', 'overview', 'viewers', 'engagement'].forEach(function (t) {
      var el = document.getElementById('sec-' + t);
      if (el) el.hidden = t !== tab;
    });
    document.querySelectorAll('.bp-tabs a[data-tab]').forEach(function (a) {
      var on = a.dataset.tab === tab;
      a.classList.toggle('on', on);
      a.setAttribute('aria-selected', on ? 'true' : 'false');
      if (on) {
        var ink = a.closest('.bp-tabs') && a.closest('.bp-tabs').querySelector('.bp-tab-ink');
        if (ink && typeof a.offsetLeft === 'number') { ink.style.left = a.offsetLeft + 'px'; ink.style.width = a.offsetWidth + 'px'; }
      }
    });
    try { if (typeof window.scrollTo === 'function') window.scrollTo(0, scrolls[tab] || 0); } catch (e) {}
    if (push && href) { try { history.pushState(null, '', href); } catch (e) {} }
    return true;
  }
  window.__fxBoardTab = showBoardTab;
  document.addEventListener('click', function (e) {
    if (e.defaultPrevented) return; // purana handler pehle hi kar chuka
    var a = e.target.closest && e.target.closest('.bp-tabs a[data-tab]');
    if (!a) return;
    if (showBoardTab(a.dataset.tab, true, a.getAttribute('href'))) e.preventDefault();
  });
  window.addEventListener('popstate', function () {
    if (!/^\/boards\/\d+$/.test(location.pathname)) return;
    if (!document.querySelector('.bp-tabs a[data-tab]')) return;
    var m = location.search.match(/[?&]tab=(\w+)/);
    showBoardTab(m ? m[1] : 'overview', false);
  });
})();

/* fix142 board sheet arrows: Locations country -> cities sheet,
   Other -> Others, Gender Other -> Others, cities Other -> Others.
   Pehle handler DOMContentLoaded par usi waqt ke buttons par bandha
   tha; SPA soft-nav .app swap kar deta hai aur app.js dobara nahi
   chalta, is liye board SPA se khule to saare arrows dead thay.
   Ab ek delegated document handler hai jo har click par current
   #bp-sheet fresh dhoondhta hai - full load, SPA, back, sab par
   kaam karega. Stack per-sheet element par rehta hai. */
(function () {
  if (typeof document === 'undefined') return;
  var stacks = new WeakMap();
  function stackFor(sheet) {
    if (!stacks.has(sheet)) stacks.set(sheet, []);
    return stacks.get(sheet);
  }
  function blockScroll(ev) { ev.preventDefault(); }
  function closeTop(sheet) {
    var stack = stackFor(sheet);
    var top = stack.pop();
    if (!top) return;
    var store = sheet.querySelector('.bp-sheet-store');
    if (store) { top.panel.hidden = true; store.appendChild(top.panel); }
    top.layer.remove();
    if (!stack.length) sheet.hidden = true;
  }
  function open(sheet, panelId, panelTitle) {
    var store = sheet.querySelector('.bp-sheet-store');
    var panel = store ? store.querySelector('[data-panel="' + panelId + '"]') : null;
    if (!panel) return; // already open in stack: no duplicate
    var layer = document.createElement('div');
    layer.className = 'bp-sheet-layer';
    var backdrop = document.createElement('div');
    backdrop.className = 'bp-sheet-backdrop';
    backdrop.setAttribute('data-sheet-close', '');
    backdrop.addEventListener('click', function () { closeTop(sheet); });
    backdrop.addEventListener('wheel', blockScroll, { passive: false });
    backdrop.addEventListener('touchmove', blockScroll, { passive: false });
    var card = document.createElement('div');
    card.className = 'bp-sheet-card';
    card.setAttribute('role', 'dialog');
    card.setAttribute('aria-modal', 'true');
    var head = document.createElement('div');
    head.className = 'bp-sheet-head';
    var h2 = document.createElement('h2');
    h2.textContent = panelTitle || '';
    var x = document.createElement('button');
    x.type = 'button';
    x.className = 'bp-sheet-x';
    x.setAttribute('data-sheet-close', '');
    x.setAttribute('aria-label', 'Close');
    x.textContent = '✕';
    x.addEventListener('click', function () { closeTop(sheet); });
    head.append(h2, x);
    var body = document.createElement('div');
    body.className = 'bp-sheet-body';
    panel.hidden = false;
    body.appendChild(panel);
    card.append(head, body);
    layer.append(backdrop, card);
    sheet.appendChild(layer);
    sheet.hidden = false;
    stackFor(sheet).push({ panel: panel, layer: layer });
  }
  document.addEventListener('click', function (e) {
    var btn = e.target.closest && e.target.closest('[data-sheet-open]');
    if (!btn) return;
    var sheet = document.getElementById('bp-sheet');
    if (!sheet) return;
    open(sheet, btn.dataset.sheetOpen, btn.dataset.sheetTitle || '');
  });
  document.addEventListener('keydown', function (ev) {
    var sheet = document.getElementById('bp-sheet');
    if (!sheet || !stackFor(sheet).length) return;
    if (ev.key === 'Escape') { closeTop(sheet); return; }
    if ([' ', 'ArrowUp', 'ArrowDown', 'PageUp', 'PageDown', 'Home', 'End'].indexOf(ev.key) !== -1
      && !sheet.contains(ev.target)) blockScroll(ev);
  });
})();

/* fix135 SPA soft navigation: full-page reload hi Chrome ki white/
   orange loading line lata tha (installed app mein bhi). Main pages
   ab bina reload ke swap hotay hain - line ka mauqa hi nahi, page
   instant. Fallback: koi bhi error = normal navigation. */
(function () {
  if (typeof document === 'undefined' || !window.fetch || !window.DOMParser || !window.history) return;
  // fix136 audit: sab main routes SPA - koi full reload/loading line nahi.
  // Sirf editor (mode=edit, app.js DOMContentLoaded init), logout/login/
  // setup/docs/assets/storage/api full navigation rahenge.
  // fix231: More insights resolver (/profiles/{id}/videos/{i}/insights)
  // OK list mein nahi tha - click full navigation, Chrome blue loading
  // line har dafa. Ab SPA fetch redirect follow karke board swap.
  // fix240: settings subpages + admin gehray routes bhi SPA - pehle
  // /settings/profile, /settings/theme, /admin/backup/restore jaisay
  // links full navigation thay (Chrome loading line). Logout bhi
  // soft (neeche click handler), editor entry prerender (neeche).
  // fix252: /profile resolver bhi SPA (redirect follow, final
  // /profiles/{id} pushState — finals mechanism) warna tap full
  // navigation + loading line.
  var OK = /^\/(home|friends|profile|inbox(\/\d+)?|search|dashboard|login|setup|settings(\/(profile|theme))?|team|boards(\/new|\/csv|\/\d+)?|profiles\/\d+(\/studio|\/analytics|\/videos\/\d+\/insights)?|admin(\/[a-z0-9-]+)*)$/;
  var cache = {}, busy = false, refreshedAt = {}, bg = {}, bgGen = 0, navSeq = 0, finals = {}, fx265SaveGen = 0; // fix265 save race guard // fix216 latest tap wins; fix231 redirect final URL
  var fx344ProfileAlias = ''; // fix344: /profile resolver ka direct /profiles/{id} (idlePrefetch set karta hai)
  // fix194: editor save permanent har jagah - koi bhi successful POST
  // (player-edit AJAX, like/save, sync) ya form Save SPA ke prefetched
  // purane pages clear kar de, warna save ke baad purane numbers wapas
  // dikhte thay. SW apni cached pages khud purge karta hai (sw.js).
  window.__fxClearSpaCache = function () { fx265SaveGen++; cache = {}; refreshedAt = {}; Object.keys(bg).forEach(function (k) { try { bg[k].abort(); } catch (e) {} }); bg = {}; bgGen++; };
  var fx194Fetch = window.fetch.bind(window);
  window.fetch = function (input, init) {
    var method = ((init && init.method) || (input && input.method) || 'GET').toUpperCase();
    var out = fx194Fetch(input, init);
    if (method !== 'GET') out.then(function (r) { if (r && r.ok) window.__fxClearSpaCache(); }).catch(function () {});
    return out;
  };
  document.addEventListener('submit', function (e) {
    var f = e.target;
    if (f && ((f.getAttribute('method') || 'get').toLowerCase() === 'post')) window.__fxClearSpaCache();
  });
  function eligible(a) {
    if (!a || a.target === '_blank' || a.hasAttribute('download')) return null;
    var u;
    try { u = new URL(a.href, location.href); } catch (e) { return null; }
    if (u.origin !== location.origin || !OK.test(u.pathname)) return null;
    if (/[?&]mode=edit/.test(u.search)) return null;
    // fix138: board tab link in-page swap hai, SPA fetch nahi.
    if (/^\/boards\/\d+$/.test(u.pathname) && /[?&]tab=/.test(u.search) && u.pathname === location.pathname) return null;
    return u;
  }
  // fix216: background prefetch/refresh user ki tap wali request se
  // compete kar ke page slow karte thay (server + bandwidth dono).
  // Background fetch abortable + low priority; user tap par sab
  // background foran abort, sirf tap wala page high priority par.
  function abortBackground(exceptKey) {
    bgGen++;
    Object.keys(bg).forEach(function (k) {
      if (k === exceptKey) return;
      try { bg[k].abort(); } catch (e) {}
      delete bg[k];
      if (k.indexOf('#') === -1) delete cache[k];
    });
  }
  // fix232: editor HTML sirf mode=edit URL par - clean URL ke liye
  // editor HTML aaye to woh stale/poisoned cache hai (Save ke baad
  // Profile tap par editor khud khul jata tha, app reopen par bhi).
  // Aisi copy kabhi swap/cache nahi - fresh no-store copy lo.
  function isEditorHtml(html) {
    return html.indexOf('pf-page pf-edit') !== -1 || html.indexOf('pf-analytics-card-edit') !== -1 ||
      html.indexOf('pa-chart-edit') !== -1 || html.indexOf('id="editor-form"') !== -1 ||
      html.indexOf('aria-label="Cancel editing"') !== -1;
  }
  // fix244: empty Home/Friends HTML SPA cache mein poison hai -
  // idle prefetch pool ready honay se pehle empty page cache kar
  // deta tha, tap par wahi empty swap hota tha. Empty feed par
  // fresh no-store copy, aur empty copy cache mein kabhi nahi.
  function isEmptyFeedHtml(key, html) {
    var path = key.split('?')[0];
    if (path !== '/home' && path !== '/friends') return false;
    return html.indexOf('No videos in your feed yet.') !== -1 ||
      html.indexOf('No videos from your friends yet.') !== -1;
  }
  function load(u, force, isBg) {
    var key = u.pathname + u.search;
    // fix344 instant: /profile tap par resolver round-trip (redirect +
    // poora Profile page dobara) wait nahi - page par maujood direct
    // /profiles/{id} copy pehle se prefetched hai, wahi swap. Alias
    // sirf tab jab woh copy cache mein asal mein hai; warna purana
    // resolver raasta (new key / profile missing) bilkul waisa hi.
    if (key === '/profile' && !force && fx344ProfileAlias && cache[fx344ProfileAlias]) {
      finals[key] = fx344ProfileAlias;
      return cache[fx344ProfileAlias];
    }
    if (!isBg && bg[key]) delete bg[key]; // user intent: promote, abort nahi
    if (force) delete cache[key];
    if (!cache[key]) {
      var ctl = (isBg && window.AbortController) ? new AbortController() : null;
      if (ctl) bg[key] = ctl;
      var init = { credentials: 'same-origin', headers: { 'X-SPA': '1' }, priority: isBg ? 'low' : 'high' };
      if (ctl) init.signal = ctl.signal;
      // fix233: retry (force) hamesha fresh network - SW/SPA stale
      // copy (purana board/profile) dobara 404 na de.
      var fx265Gen = fx265SaveGen;
      var fetchKey = force ? key + (key.indexOf('?') === -1 ? '?' : '&') + '__fxfresh=' + Date.now() : key;
      if (force) init.cache = 'no-store';
      cache[key] = fetch(fetchKey, init)
        .then(function (r) {
          if (bg[key] === ctl) delete bg[key];
          var fin = new URL(r.url);
          fin.searchParams.delete('__fxfresh'); // fix233 cache-bust URL/history mein nahi
          if (/\/login/.test(fin.pathname)) throw new Error('spa-login');
          // fix231: resolver redirect ka final board URL yaad rakho,
          // swap/pushState wahi ho (skeleton/slide board path dekhe).
          if (fin.pathname + fin.search !== key) finals[key] = fin.pathname + fin.search;
          if (!r.ok) throw new Error('spa');
          return r.text();
        }).then(function (html) {
          if (isEmptyFeedHtml(key, html)) {
            delete cache[key];
            if (force) return html;
            return fetch(key + (key.indexOf('?') === -1 ? '?' : '&') + '__fxfresh=' + Date.now(),
              { credentials: 'same-origin', cache: 'no-store', headers: { 'X-SPA': '1' } })
              .then(function (r2) { return r2.ok ? r2.text() : html; })
              .then(function (fresh) { if (fx265Gen === fx265SaveGen && !isEmptyFeedHtml(key, fresh)) cache[key] = Promise.resolve(fresh); return fresh; })
              .catch(function () { return html; });
          }
          if (!/[?&]mode=edit/.test(key) && isEditorHtml(html)) {
            return fetch(key + (key.indexOf('?') === -1 ? '?' : '&') + '__fxfresh=' + Date.now(),
              { credentials: 'same-origin', cache: 'no-store', headers: { 'X-SPA': '1' } })
              .then(function (r2) { return r2.ok ? r2.text() : html; })
              .catch(function () { return html; });
          }
          if (fx265Gen !== fx265SaveGen) { delete cache[key]; return load(u, true, isBg); } // fix275 pre-save copy swap bhi nahi, fresh lo
          return html;
        });
      cache[key].catch(function () { if (bg[key] === ctl) delete bg[key]; delete cache[key]; });
    }
    return cache[key];
  }
  // fix197: background audio band - navigation shuru hote hi har
  // video pause+mute, swap par hard stop (fxDead mark + src/source
  // hata kar load). Pehle sirf pause+src-remove tha: usi se player ka
  // error handler tryUrl chala kar detached video dobara play kar
  // deta tha, Insights/back ke baad awaaz background mein chalti
  // rehti thi. fxDead/isConnected guards purane inline handlers
  // (error/loop/resume) ko dobara play karne se rokte hain.
  function stopVideos(hard) {
    document.querySelectorAll('video').forEach(function (v) {
      try {
        if (hard) v.dataset.fxDead = '1';
        // fix215: navigation pause user-pause nahi hai - triangle hide.
        delete v.dataset.fxUserPaused;
        var wrap = v.closest('.tk-item, .pf-player-slide');
        if (wrap) wrap.querySelectorAll('.tk-play, .pf-player-play').forEach(function (b) { b.hidden = true; });
        v.muted = true; v.removeAttribute('autoplay'); v.pause();
        if (hard) {
          v.removeAttribute('src');
          v.querySelectorAll('source').forEach(function (s) { s.remove(); });
          v.load();
        }
      } catch (e) {}
    });
  }
  window.__fxStopVideos = stopVideos;
  var fx268ThemeSeq = 0; // fix268: deferred theme-color ka stale guard
  var fx268ThemeHoldUntil = 0; // fix268: slide-back overlay ke dauran hold
  function swap(html, u, push, isBack) {
    var doc = new DOMParser().parseFromString(html, 'text/html');
    var next = doc.querySelector('.app'), cur = document.querySelector('.app');
    if (!next || !cur) throw new Error('spa-shell');
    stopVideos(true); // purane page ke videos band - awaaz peeche na rahe
    document.title = doc.title;
    // fix268: status-bar (theme-color) purane page ke saath rehta hai
    // jab tak destination page actually open/paint na ho jaye.
    // fix267 double-rAF swap ke START mein schedule karta tha -
    // recording mein phir bhi color ~1s pehle flip hua, page baad
    // mein khula. Ab scheduling swap ke bilkul END mein hai: inline
    // scripts + pageInit + ptrInit sab complete honay ke BAAD
    // double-rAF + setTimeout(0). Pehla rAF destination paint se
    // pehle, doosra us paint ke baad wali frame mein, aur timeout
    // us frame ke present honay ke baad - yani meta tabhi badalta
    // hai jab destination screen par aa chuka ho. Dono taraf
    // (dark->light, light->dark). Seq + isConnected guard: tez
    // double-tap par purani navigation ka color nayi par nahi lagta.
    var tm = doc.querySelector('meta[name="theme-color"]'), cm = document.querySelector('meta[name="theme-color"]');
    var fx268Theme = tm ? (tm.getAttribute('content') || '#000000') : null;
    var fx269DataTheme = doc.documentElement.getAttribute('data-theme') || 'light';
    var fx268Seq = ++fx268ThemeSeq;
    cur.replaceWith(next);
    // fix269: data-theme bhi yahan NAHI badalna. Phone par status/
    // safe-area color html/body background se derive hota hai -
    // data-theme flip karte hi body background badal jata tha aur
    // status bar icon click par hi flip ho jata tha, jabke
    // destination paint inline scripts/pageInit ke peeche blocked
    // tha (purana page screen par). data-theme swap END mein,
    // init complete honay ke baad, usi task mein lagta hai jis
    // ke baad destination ka pehla paint hota hai - first paint
    // sahi theme mein, koi wrong-theme flash nahi, aur status
    // color page ke saath hi badalta hai, pehle nahi.
    // fix138: player overflow lock restore - player se back/SPA par
    // body overflow hidden reh jata tha, profile scroll stuck.
    document.body.style.overflow = '';
    document.documentElement.style.overflow = '';
    if (push === 'replace') history.replaceState({ spa: 1 }, '', u.pathname + u.search + u.hash);
    else if (push) history.pushState({ spa: 1 }, '', u.pathname + u.search + u.hash);
    window.scrollTo(0, 0);
    // inline scripts dobara chalao (feed/profile/inbox/analytics);
    // app.js external skip - woh pehle se loaded hai.
    next.querySelectorAll('script').forEach(function (old) {
      if (old.src) return;
      try {
        var sc = document.createElement('script');
        sc.textContent = '(function(){\n' + old.textContent + '\n})();';
        old.replaceWith(sc);
      } catch (e) {}
    });
    // fix152: page-init error SPA ko full navigation (loading line)
    // par kabhi na giraye - swap ho chuka hai, wahi page dikhega.
    try { if (window.__fxPageInit) window.__fxPageInit(isBack); } catch (e) {}
    try { if (window.__fxPtrInit) window.__fxPtrInit(); } catch (e) {}
    document.dispatchEvent(new CustomEvent('fx:page', { detail: { path: u.pathname } }));
    // fix269: init complete - AB data-theme lagao (isi task ke
    // baad destination paint hoga, sahi theme mein).
    document.documentElement.setAttribute('data-theme', fx269DataTheme);
    // fix268: init complete - AB theme-color schedule karo, taake
    // destination ka pehla paint present honay ke baad hi flip ho.
    if (cm && fx268Theme && cm.getAttribute('content') !== fx268Theme) {
      var fx268Hold = Math.max(0, fx268ThemeHoldUntil - Date.now());
      requestAnimationFrame(function () {
        requestAnimationFrame(function () {
          setTimeout(function () {
            if (fx268Seq === fx268ThemeSeq && next.isConnected) cm.setAttribute('content', fx268Theme);
          }, fx268Hold);
        });
      });
    }
  }
  // fix183: Studio OPEN seedha (koi slide nahi, sirf loading), lekin
  // BACK par Studio page right slide ho kar jaye aur peeche Profile
  // dikhe (real recording user 16:07). Current page ka clone overlay
  // bana kar Profile neeche swap, overlay right slide + remove.
  // fix231: wahi slide-out Video analysis back par bhi - page right
  // slide ho kar hide, peeche wahi video player page.
  function goSlideBack(u, push) {
    // fix216: queue nahi - latest tap foran, purani navigation stale.
    var seq = ++navSeq;
    abortBackground(u.pathname + u.search);
    busy = true;
    load(u).then(function (html) {
      if (seq !== navSeq) return;
      var cur = document.querySelector('.app');
      var ov = document.createElement('div');
      ov.className = 'fx183-studio-back-ov fx231-back-ov'; ov.setAttribute('aria-hidden', 'true');
      if (cur) {
        var clone = cur.cloneNode(true);
        clone.querySelectorAll('script,video').forEach(function (n) { n.remove(); });
        clone.style.transform = 'translateY(' + (-window.scrollY) + 'px)';
        ov.appendChild(clone);
      }
      // fix268: purana page overlay slide-out (330ms) ke dauran
      // screen par rehta hai - status color overlay hatne par hi
      // destination ke saath badle, slide ke beech mein nahi.
      fx268ThemeHoldUntil = Date.now() + 330;
      swap(html, u, push, true);
      document.body.appendChild(ov);
      requestAnimationFrame(function () { requestAnimationFrame(function () { ov.classList.add('out'); }); });
      setTimeout(function () { ov.remove(); if (seq === navSeq) busy = false; }, 330);
    }).catch(function () { if (seq === navSeq) { busy = false; go(u, push, true); } });
  }
  function go(u, push, isBack) {
    // fix216: busy queue khatam - user ki latest tap hamesha foran
    // chalti hai, purani slow navigation ka result stale ho kar
    // swap nahi hota. Background prefetch/refresh tap par abort,
    // taake server + bandwidth sirf tap walay page ko mile.
    var seq = ++navSeq;
    var key = u.pathname + u.search;
    abortBackground(key);
    busy = true;
    load(u, !!u.__fxRetry).then(function (html) {
      if (seq !== navSeq) return;
      // fix231: insights resolver -> final /boards/{id} URL par swap,
      // resolver URL history mein nahi rehta.
      if (finals[key]) { u = new URL(finals[key], location.href); key = u.pathname + u.search; cache[key] = Promise.resolve(html); }
      swap(html, u, push, isBack); busy = false;
      // fix135/139: fresh copy background mein, 60s throttle.
      // fix216: refresh low-priority + abortable - agli tap par
      // foran band, tap wala page kabhi is ka wait nahi karta.
      var now = Date.now();
      if (!refreshedAt[key] || now - refreshedAt[key] > 60000) {
        refreshedAt[key] = now;
        // fix343: fresh-copy refresh swap ke foran baad destination ke
        // videos/images se bandwidth/server compete karta tha. 1.8s
        // baad, jab page settle ho chuka ho; tab hidden ho to skip
        // (refreshedAt reset, agli visit par dobara try).
        setTimeout(function () {
          if (document.hidden) { refreshedAt[key] = 0; return; }
          var ctl = window.AbortController ? new AbortController() : null;
          if (ctl) bg[key + '#refresh'] = ctl;
          var init = { credentials: 'same-origin', headers: { 'X-SPA': '1' }, priority: 'low' };
          if (ctl) init.signal = ctl.signal;
          var fx265RefreshGen = fx265SaveGen;
          fetch(key, init)
            .then(function (r) { return r.ok ? r.text() : null; })
            .then(function (fresh) { if (fx265RefreshGen === fx265SaveGen && fresh && !isEmptyFeedHtml(key, fresh) && !(!/[?&]mode=edit/.test(key) && isEditorHtml(fresh))) cache[key] = Promise.resolve(fresh); })
            .catch(function () {})
            .then(function () { if (bg[key + '#refresh'] === ctl) delete bg[key + '#refresh']; });
        }, 1800);
      }
    }).catch(function (err) {
      if (seq !== navSeq) return;
      // fix152: full navigation fallback kabhi nahi (loading line);
      // ek fresh retry, phir wahi page. Sirf login expiry full nav.
      if (err && err.message === 'spa-login') {
        // fix240: session expiry par bhi full navigation/loading line
        // nahi - login page fetch karke soft swap.
        busy = false;
        fetch('/login', { credentials: 'same-origin', cache: 'no-store', headers: { 'X-SPA': '1' } })
          .then(function (r) { return r.ok ? r.text() : null; })
          .then(function (html) { if (html) { window.__fxClearSpaCache(); swap(html, new URL('/login', location.href), true, false); } })
          .catch(function () {});
        return;
      }
      if (!u.__fxRetry) {
        u.__fxRetry = 1; busy = false;
        setTimeout(function () { if (seq === navSeq) go(u, push, isBack); }, 350);
        return;
      }
      busy = false;
    });
  }
  // fix177: soft refresh/go - reload/full navigation (Chrome loading
  // line) ke baghair naya page/CSS. Sab pages par line full hide.
  window.__fxGo = function (path) {
    try {
      var u = new URL(path, location.href);
      if (u.origin !== location.origin || !OK.test(u.pathname) || /[?&]mode=edit/.test(u.search)) return false;
      go(u, true, false);
      return true;
    } catch (e) { return false; }
  };
  window.__fxSoftRefresh = function () {
    try {
      if (/[?&]mode=edit/.test(location.search) || busy) return false;
      var path = location.pathname === '/' ? '/home' : location.pathname;
      if (!OK.test(path)) return false;
      var u = new URL(path + location.search, location.href);
      // cache-bust query: SWR cached purana HTML nahi, fresh shell/CSS
      fetch(path + location.search + (location.search ? '&' : '?') + '__fxshell=' + Date.now(),
        { credentials: 'same-origin', headers: { 'X-SPA': '1' } })
        .then(function (r) { return r.ok ? r.text() : null; })
        .then(function (html) {
          if (!html) return;
          var doc = new DOMParser().parseFromString(html, 'text/html');
          var nl = doc.querySelector('link[href*="app.css"]'), cl = document.querySelector('link[href*="app.css"]');
          if (nl && cl && nl.getAttribute('href') !== cl.getAttribute('href')) cl.setAttribute('href', nl.getAttribute('href'));
          swap(html, u, false, false);
        }).catch(function () {});
      return true;
    } catch (e) { return false; }
  };
  // fix216: main pages pehle se cache - tap par instant, line
  // nahi. Pehle idle callback (6s tak) + 400ms stagger tha, tap
  // aksar cache-miss par network wait karti thi. Ab page settle
  // hote hi sequential (ek ek karke, server hammer nahi) low
  // priority prefetch; user tap par background abort ho jata hai.
  // Slow/save-data connection par nahi.
  function idlePrefetch() {
    try {
      var c = navigator.connection;
      if (c && (c.saveData || /2g/.test(c.effectiveType || ''))) return;
    } catch (e) {}
    // fix343: bottom-nav order mein prefetch, Profile SAB SE PEHLE -
    // pehle Home/Friends/Inbox/Dashboard sequential chain ke baad
    // Profile chauthay/chhatay number par ready hota tha, user ki
    // Home->Profile tap aksar cache-miss par network wait karti thi.
    // Dashboard essential head se bahar (bottom-nav mein hai hi nahi).
    var urls = ['/profile', '/friends', '/inbox', '/home?tab=foryou']; // fix245 Home sirf For You key par; fix252 Profile resolver pehle se ready (tap instant)
    // fix240: Profile + Studio + Analytics sab se pehle prefetch
    // (bottom-nav profile link se id milta hai) - pehle ye anchor
    // scan ke aakhir mein aate thay aur 12-cap par cut ho jate thay,
    // Profile/Studio/Analytics tap network wait karti thi.
    document.querySelectorAll('a[href^="/profiles/"]').forEach(function (a) {
      var u = eligible(a);
      if (u && /^\/profiles\/\d+$/.test(u.pathname)) {
        fx344ProfileAlias = u.pathname; // fix344 /profile tap isi copy par
        [u.pathname, u.pathname + '/studio', u.pathname + '/analytics'].forEach(function (x) {
          if (urls.indexOf(x) === -1 && x !== location.pathname + location.search) urls.push(x);
        });
      }
    });
    document.querySelectorAll('a[href^="/"]').forEach(function (a) {
      var u = eligible(a);
      if (u && /\/videos\/\d+\/insights$/.test(u.pathname)) u = null; // fix231 resolver background prefetch nahi
      if (u && u.pathname === '/profile') u = null; // fix252 profile resolver background prefetch nahi (clone write ho sakta hai), pointerdown prime tap par
      // fix245: top tabs (STEM/Community/Nearby/Following) idle
      // prefetch nahi - un ki cached copies hi STEM-default wali
      // ghalti ko zinda rakhti theen. Sirf For You ready rehta hai;
      // doosra tab user tap kare to usi waqt load hota hai.
      if (u && u.pathname === '/home' && u.search !== '?tab=foryou') u = null;
      if (u) {
        var k = u.pathname + u.search;
        if (urls.indexOf(k) === -1 && k !== location.pathname + location.search) urls.push(k);
      }
    });
    var gen = bgGen;
    // fix343: sequential chain ki jagah 2 lanes - session lock GET par
    // pehle hi jaldi release ho jata hai (fix248), do low-priority
    // prefetch parallel chal sakte hain, essential pages aadhe time
    // mein ready. User tap par abortBackground dono lanes rok deta
    // hai, tap wala page hamesha pehle. Current page dobara prefetch
    // nahi (wahi page network se phir lana sirf competition tha).
    // fix344 instant: /profile resolver AUR /profiles/{id} dono
    // prefetch hotay thay - ek hi bhari Profile page do dafa network
    // se, dono lanes wahi kha jati theen aur Friends/Inbox/Home
    // peeche reh jate thay. Direct id maloom ho to resolver prefetch
    // nahi (tap alias se wahi copy legi); id na ho to resolver hi.
    if (fx344ProfileAlias) urls = urls.filter(function (p) { return p !== '/profile'; });
    var all = urls.slice(0, 8) /* fix248: sirf essential pages pehle, baaki tap/pointerdown par - lambi prefetch chain server ko busy rakh kar tap slow karti thi */.filter(function (path) {
      if (path === location.pathname + location.search) return false;
      if (path === '/profile' && /^\/profiles\/\d+$/.test(location.pathname)) return false;
      return true;
    });
    // fix344: essential (bottom-nav 4) foran 2 lanes par; secondary
    // (Studio/Analytics/anchors) 3s baad - pehle woh bhi essential ke
    // saath server/bandwidth ke liye larte thay aur pehli tap slow
    // hoti thi. Studio tap Profile se hota hai, wahan woh essential
    // ke baad bhi waqt par ready ho jata hai.
    var essential = all.filter(function (p) {
      return p === '/profile' || p === '/friends' || p === '/inbox' ||
        p === '/home?tab=foryou' || p === fx344ProfileAlias;
    }).sort(function (a, b) { // Profile direct sab se pehle lane par
      var rank = function (p) { return (p === fx344ProfileAlias || p === '/profile') ? 0 : 1; };
      return rank(a) - rank(b);
    });
    var secondary = all.filter(function (p) { return essential.indexOf(p) === -1; });
    function runQueue(queue) {
      function lane() {
        if (gen !== bgGen || document.hidden) return;
        var path = queue.shift();
        if (!path) return;
        if (cache[path]) { lane(); return; }
        load(new URL(path, location.href), false, true).catch(function () {}).then(lane);
      }
      lane(); lane();
    }
    runQueue(essential.slice());
    if (secondary.length) setTimeout(function () {
      if (gen === bgGen && !document.hidden) runQueue(secondary.slice());
    }, 3000);
  }
  // fix343: 350ms wait bhi tap se pehle ka waqt kha jata tha - page
  // settle hote hi (80ms) prefetch shuru, low priority par.
  setTimeout(idlePrefetch, 80);
  document.addEventListener('fx:page', function () { setTimeout(idlePrefetch, 80); });
  // fix216: GET/POST forms bhi soft - form submit full navigation
  // hi Chrome loading line lata tha (Editor Save, search, chat,
  // settings, admin). Fetch se submit, redirect wala fresh page
  // swap, URL push - line ka mauqa hi nahi. Fetch/generate/login/
  // setup/backup jaisay khaas flows full navigation rehte hain;
  // un ke apne handlers pehle preventDefault karte hain.
  // fix325: soft submit fail ho to native f.submit() (full
  // navigation = Chrome top loading line) kabhi nahi - wahi page
  // par chota toast, user dobara try kar sakta hai.
  function fx325Toast(msg) {
    try {
      var t = document.createElement('div');
      t.textContent = msg;
      t.style.cssText = 'position:fixed;left:50%;bottom:96px;transform:translateX(-50%);z-index:9999;background:rgba(20,20,20,.92);color:#fff;font-size:13px;font-weight:600;padding:9px 14px;border-radius:999px;box-shadow:0 4px 16px rgba(0,0,0,.25);pointer-events:none';
      document.body.appendChild(t);
      setTimeout(function () { t.remove(); }, 2600);
    } catch (err) {}
  }
  document.addEventListener('submit', function (e) {
    if (e.defaultPrevented) return;
    var f = e.target;
    if (!f || f.tagName !== 'FORM' || f.target === '_blank') return;
    var method = (f.getAttribute('method') || 'get').toLowerCase();
    var action;
    try { action = new URL(f.getAttribute('action') || location.href, location.href); } catch (err) { return; }
    if (action.origin !== location.origin) return;
    // fix240: login/setup/admin-login/fetch/generate/backup forms
    // bhi soft submit - pehle ye full navigation thay, har click par
    // Chrome loading line. Fetch/generate ka apna loading UI button
    // par rehta hai, redirect wala page swap ho jata hai. Profile
    // fetch ka ajax handler pehle preventDefault kar deta hai (upar
    // defaultPrevented check), woh waisa hi rehta hai.
    if (/^\/logout$/.test(action.pathname)) return;
    if (method === 'get') {
      var gu = new URL(action.pathname, location.href);
      try { new FormData(f).forEach(function (v, k) { if (typeof v === 'string') gu.searchParams.append(k, v); }); } catch (err) { return; }
      if (!OK.test(gu.pathname)) return;
      e.preventDefault();
      stopVideos(false);
      go(gu, true, false);
      return;
    }
    if (method !== 'post') return;
    e.preventDefault();
    stopVideos(false);
    var seq = ++navSeq;
    abortBackground(null);
    busy = true;
    // fix235: stale cached editor (Samsung A32 purana shell) ka CSRF
    // token expire ho to server 419 plain text deta tha aur soft
    // submit chup chaap kuch nahi karta tha - Save dabane par kuch
    // hota hi nahi tha. Ab fresh token le kar ek dafa retry, phir
    // bhi fail ho to native submit (error dikhe, silent kabhi nahi).
    var fx235Post = function () {
      return fetch(action.pathname + action.search, {
        method: 'POST', credentials: 'same-origin',
        headers: { 'X-SPA': '1' }, body: new FormData(f), priority: 'high'
      }).then(function (r) {
        var finalU = new URL(r.url || action.href, location.href);
        // fix240: login par land hona (ghalat key / session expiry)
        // bhi soft swap - full navigation/loading line kabhi nahi.
        return r.text().then(function (html) { return { html: html, finalU: finalU, ok: r.ok, status: r.status }; });
      });
    };
    fx235Post().then(function (res) {
      if (res && (res.status === 419 || !res.html || res.html.indexOf('class="app') === -1)) {
        return fetch(location.href, { credentials: 'same-origin', cache: 'no-store' })
          .then(function (r) { return r.text(); })
          .then(function (html) {
            var m = /name="csrf" value="([^"]+)"/.exec(html || '');
            var inp = f.querySelector('input[name="csrf"]');
            if (m && inp) inp.value = m[1];
            return fx235Post();
          }).catch(function () { return res; });
      }
      return res;
    }).then(function (res) {
      if (!res || seq !== navSeq) return;
      busy = false;
      if (!res.html || res.html.indexOf('class="app') === -1) { fx325Toast('Network issue — dobara try karo'); return; } // fix325 native submit/loading line nahi
      var u = res.finalU;
      // fix232: saved token = Save SUCCESS - editor URL kabhi restore
      // nahi. Pehle same-pathname heuristic (Studio/Analytics POST
      // action = page path) success ko validation error samajh kar
      // ?mode=edit URL wapas laga deta tha - clean page dikhta tha
      // lekin URL/history editor ki thi, page change/app reopen par
      // editor khud khul jata tha. Editor URL sirf asal validation
      // error par (final URL mode=edit ya editor HTML, saved nahi).
      var fx232Saved = u.searchParams.has('saved');
      u.searchParams.delete('saved'); // fix195 token URL mein nahi rehta
      if (!fx232Saved && /[?&]mode=edit/.test(location.search) &&
          (/[?&]mode=edit/.test(u.search) || (u.pathname === action.pathname && isEditorHtml(res.html)))) {
        u = new URL(location.pathname + location.search, location.href);
      }
      // fix232: editor se Save = history entry REPLACE - ?mode=edit
      // entry history mein rehti hi nahi, Back/app-restore editor
      // par kabhi nahi land karta. Editor sirf explicit tap par.
      var fx232FromEditor = /[?&]mode=edit/.test(location.search);
      swap(res.html, u, fx232FromEditor ? 'replace' : true, false);
      if (!isEmptyFeedHtml(u.pathname + u.search, res.html) &&
          !(!/[?&]mode=edit/.test(u.search) && isEditorHtml(res.html))) {
        cache[u.pathname + u.search] = Promise.resolve(res.html);
      }
    }).catch(function () { if (seq === navSeq) { busy = false; fx325Toast('Network issue — dobara try karo'); } }); // fix325 native submit/loading line nahi
  });
  // fix240: Editor Mode entry full navigation hai (editor init
  // DOMContentLoaded par direct bind hota hai, SPA swap par drag/
  // preview dead ho jata) - lekin loading line wahan bhi nahi
  // chahiye. Pointerdown par speculation-rules prerender: editor
  // page peeche fresh load + init ho jata hai, click par instant
  // activate - Chrome progress line ka mauqa hi nahi. Prerender na
  // ho sakay to normal navigation fallback waisa hi hai. Har URL
  // ek dafa hi prerender (numbers fresh, stale editor kabhi nahi).
  // fix325: editor entry full navigation hai (init DOMContentLoaded
  // bind) - wahi Chrome top loading line lata tha. Pointerdown
  // (tap shuru) par FRESH prerender: editor page peeche network se
  // load+init, click par instant activate, line ka mauqa nahi.
  // fix275 stale risk: prerender sirf tap ke lamhay mein banta hai
  // (mouseover/hover par kabhi nahi, purana rules element har dafa
  // replace), SW editor ko network-first deta hai, aur Save par
  // edit_version stale guard latest data protect karta hai.
  function fx240PrerenderEditor(a) {
    try {
      if (!a || !HTMLScriptElement.supports || !HTMLScriptElement.supports('speculationrules')) return;
      var u = new URL(a.href, location.href);
      if (u.origin !== location.origin || !/[?&]mode=edit/.test(u.search)) return;
      var key = u.pathname + u.search;
      var old = document.getElementById('fx325-editor-prerender');
      if (old) old.remove();
      var sc = document.createElement('script');
      sc.type = 'speculationrules';
      sc.id = 'fx325-editor-prerender';
      sc.textContent = JSON.stringify({ prerender: [{ source: 'list', urls: [key], eagerness: 'immediate' }] });
      document.head.appendChild(sc);
    } catch (e) {}
  }
  document.addEventListener('pointerdown', function (e) {
    if (e.target.closest && e.target.closest('input,textarea,select,[contenteditable]')) return; // fix200: editor input tap kabhi navigate/prefetch nahi
    var a = e.target.closest && e.target.closest('a[href]');
    fx240PrerenderEditor(a);
    var u = eligible(a);
    if (u) load(u).catch(function () {});
  }, { passive: true });
  // fix325: mouseover prerender nahi (stale editor risk) - sirf
  // pointerdown fresh prerender upar hai.
  // fix343: mouseover par sirf SPA cache prime (prerender nahi, editor
  // kabhi nahi - eligible() mode=edit rokta hai), woh bhi sirf
  // bottom-nav/profile links par, background low-priority. Hover se
  // click tak page ready, click instant swap.
  document.addEventListener('mouseover', function (e) {
    var a = e.target.closest && e.target.closest('.tk-bottomnav a[href], a[href^="/profiles/"], a[href="/profile"]');
    var u = eligible(a);
    // fix231: insights resolver hover par bhi nahi (lazy board create).
    if (u && /\/videos\/\d+\/insights$/.test(u.pathname)) u = null;
    if (u && u.pathname + u.search !== location.pathname + location.search) load(u, false, true).catch(function () {});
  }, { passive: true });
  document.addEventListener('click', function (e) {
    if (e.defaultPrevented || e.button !== 0 || e.metaKey || e.ctrlKey || e.shiftKey || e.altKey) return;
    if (e.target.closest && e.target.closest('input,textarea,select,[contenteditable]')) return; // fix200: quantity edit tap redirect nahi
    var a = e.target.closest && e.target.closest('a[href]');
    // fix240: logout bhi soft - fetch karke login page swap, full
    // navigation/loading line nahi. SPA cache clear taake purani
    // signed-in pages wapas na aayen.
    if (a && a.getAttribute('href') === '/logout') {
      e.preventDefault();
      stopVideos(false);
      window.__fxClearSpaCache();
      fetch('/logout', { credentials: 'same-origin', cache: 'no-store', headers: { 'X-SPA': '1' } })
        .then(function (r) { return r.text(); })
        .then(function (html) {
          if (html && html.indexOf('class="app') !== -1) swap(html, new URL('/login', location.href), true, false);
        }).catch(function () {});
      return;
    }
    var u = eligible(a);
    if (!u) return;
    if (u.pathname === location.pathname && u.search === location.search) { e.preventDefault(); window.scrollTo({ top: 0, behavior: 'smooth' }); return; }
    e.preventDefault();
    stopVideos(false); // fix197: click par hi awaaz band, fetch ka wait nahi
    var isBack = /back/i.test(a.getAttribute('aria-label') || '') || /back/.test(a.className || '');
    // fix183: Studio se Profile back par right slide.
    if (/\/studio$/.test(location.pathname) && a.closest && a.closest('.pf-studio-page') && /back to profile/i.test(a.getAttribute('aria-label') || '')) { goSlideBack(u, true); return; }
    // fix231: Video analysis back arrow - page right slide out,
    // peeche wahi video player (bp-back ka playerUrl).
    if (/^\/boards\/\d+$/.test(location.pathname) && a.classList && a.classList.contains('bp-back')) { goSlideBack(u, true); return; }
    go(u, true, isBack);
  });
  window.addEventListener('popstate', function () {
    // fix139: player band karne wala back in-page hai — profile
    // dobara load/swap na ho, scroll wahin rahe.
    if (window.__fxPlayerPop && Date.now() - window.__fxPlayerPop < 500) return;
    if (document.querySelector('.pf-player:not([hidden])')) return;
    stopVideos(false); // fix197: system back/gesture par hi awaaz band
    var u = new URL(location.href);
    // fix138: board ke andar tab back/forward in-page hai, SPA swap nahi.
    if (/^\/boards\/\d+$/.test(u.pathname) && document.querySelector('.bp-tabs a[data-tab]')) return;
    if (OK.test(u.pathname) && !/[?&]mode=edit/.test(u.search)) {
      // fix183: gesture/browser back Studio se Profile - right slide.
      if (document.querySelector('.pf-studio-page') && /^\/profiles\/\d+$/.test(u.pathname)) goSlideBack(u, false);
      // fix231: gesture/browser back Video analysis se bahar - right slide.
      else if (document.querySelector('.board-page') && !/^\/boards\/\d+$/.test(u.pathname)) goSlideBack(u, false);
      else go(u, false, true);
    }
  });
  // fix232 self-heal: URL clean lekin DOM editor (BFCache/session
  // restore ya poisoned cache se editor resurrect) - fresh clean
  // page soft-refresh, editor sirf explicit tap par khulega.
  function fx232Heal() {
    try {
      if (/[?&]mode=edit/.test(location.search)) return;
      if (document.querySelector('.pf-edit, .pf-analytics-card-edit, .pa-chart-edit, #editor-form, [aria-label="Cancel editing"]')) {
        if (window.__fxSoftRefresh) window.__fxSoftRefresh();
      }
    } catch (e) {}
  }
  window.addEventListener('pageshow', function (e) { if (e.persisted) fx232Heal(); });
  setTimeout(fx232Heal, 60);
  // fix235+fix245: DEFAULT hamesha For You. fix235 sirf plain /home
  // heal karta tha - app band karke dobara kholne par Chrome/PWA
  // purana ?tab=stem URL session-restore kar deta tha aur STEM
  // selected khul jata tha (user bar bar yehi dekh raha tha).
  // Ab: is session ki PEHLI page agar /home kisi bhi tab par ho
  // (stem/community/nearby/following) to For You par normalize -
  // stem/community/nearby ka content wahi Home videos hai, sirf
  // URL+underline theek; following ka content alag hai, soft swap.
  // Session ke andar user khud STEM tap kare to wohi rehta hai.
  // Plain /home ya ?tab=foryou par stale cached DOM STEM dikhaye
  // to underline For You par wapas (fix235 barqarar).
  function fx235ForYou() {
    try {
      var cold = false;
      try {
        cold = !sessionStorage.getItem('fx245-session');
        sessionStorage.setItem('fx245-session', '1');
      } catch (e) {}
      if (location.pathname !== '/home') return;
      var m = /[?&]tab=([a-z]+)/.exec(location.search);
      var tab = m ? m[1] : '';
      var tabs = document.querySelectorAll('.tk-top-tabs a');
      if (cold && tab && tab !== 'foryou') {
        if (tab === 'following') { go(new URL('/home?tab=foryou', location.href), 'replace', false); return; }
        var u = new URL(location.href);
        u.searchParams.set('tab', 'foryou');
        history.replaceState({ spa: 1 }, '', u.pathname + u.search + u.hash);
        tab = 'foryou';
      }
      if (!tab || tab === 'foryou') {
        tabs.forEach(function (a) { a.classList.toggle('on', /tab=foryou/.test(a.getAttribute('href') || '')); });
      }
    } catch (e) {}
  }
  window.addEventListener('pageshow', fx235ForYou);
  document.addEventListener('fx:page', fx235ForYou);
  setTimeout(fx235ForYou, 60);
})();

/* fix146 three-lines drawer: delegated (SPA swap ke baad bhi),
   right se slide in, left dim profile click / Esc par right slide out. */
(function () {
  if (typeof document === 'undefined') return;
  function setOpen(open) {
    var wrap = document.querySelector('.pf-drawer-wrap');
    if (!wrap) { document.documentElement.classList.remove('pf-drawer-open'); return; }
    wrap.classList.toggle('open', open);
    wrap.setAttribute('aria-hidden', open ? 'false' : 'true');
    document.documentElement.classList.toggle('pf-drawer-open', open);
    var btn = document.querySelector('.pf-menu-open');
    if (btn) btn.setAttribute('aria-expanded', open ? 'true' : 'false');
    var scrim = wrap.querySelector('.pf-drawer-scrim');
    if (scrim) scrim.tabIndex = open ? 0 : -1;
  }
  document.addEventListener('click', function (e) {
    if (e.target.closest && e.target.closest('.pf-menu-open')) { setOpen(true); return; }
    if (e.target.closest && e.target.closest('.pf-drawer-scrim')) setOpen(false);
  });
  document.addEventListener('keydown', function (e) {
    if (e.key === 'Escape') setOpen(false);
  });
  window.addEventListener('popstate', function () { setOpen(false); });
  document.addEventListener('fx:page', function () { setOpen(false); });
})();

/* fix295 player share Send to sheet (fix146 three-dots wala): slide up, video/scrim/X
   click slide down, Analytics icon current slide ki video analytics. */
(function () {
  if (typeof document === 'undefined') return;
  function setOpen(open, slide) {
    var wrap = document.querySelector('.pf-sendto-wrap');
    if (!wrap) return;
    if (open && slide) {
      var ins = slide.querySelector('.pf-player-insights');
      var a = wrap.querySelector('.pf-sendto-analytics');
      if (a) a.href = ins && !ins.hidden ? ins.href : '#';
    }
    wrap.classList.toggle('open', open);
    wrap.setAttribute('aria-hidden', open ? 'false' : 'true');
    var scrim = wrap.querySelector('.pf-sendto-scrim');
    if (scrim) scrim.tabIndex = open ? 0 : -1;
  }
  document.addEventListener('click', function (e) {
    var more = e.target.closest && e.target.closest('.pf-player-share');
    if (more) { setOpen(true, more.closest('.pf-player-slide')); return; }
    if (e.target.closest && (e.target.closest('.pf-sendto-scrim') || e.target.closest('.pf-sendto-x'))) setOpen(false);
  });
  document.addEventListener('keydown', function (e) { if (e.key === 'Escape') setOpen(false); });
})();

/* fix151 TikTok Video Link tab/fetch SPA ke baad bhi kaam kare:
   Form/Video Link toggle, fetch loading state, review Generate
   enable aur Review-in-form pehle sirf DOMContentLoaded par usi
   waqt ke DOM par bandhay thay. SPA soft-nav .app swap kar deta
   hai aur app.js dobara nahi chalta, is liye Studio Panel se
   Analytics -> New Board aane par "TikTok Video Link" click par
   kuch nahi hota tha (pane-link hidden hi rehta tha) aur fetch
   option dead lagta tha. Ab delegated document handlers hain jo
   har event par current DOM fresh dhoondhte hain - full load,
   SPA, back, sab par kaam karega. Full load par purana handler
   bhi chalta hai; dono same state set karte hain (idempotent). */
(function () {
  if (typeof document === 'undefined') return;
  function showMode(mode) {
    document.querySelectorAll('[data-mode]').forEach(function (b) {
      b.classList.toggle('on', b.dataset.mode === mode);
    });
    var pf = document.getElementById('pane-form');
    var pl = document.getElementById('pane-link');
    var pp = document.getElementById('pane-profile');
    if (pf) pf.hidden = mode !== 'form';
    if (pl) pl.hidden = mode !== 'link';
    if (pp) pp.hidden = true;
    var pt = document.querySelector('[data-profile-tab]');
    if (pt) pt.classList.remove('on');
  }
  document.addEventListener('click', function (e) {
    var btn = e.target.closest && e.target.closest('[data-mode]');
    if (btn) { showMode(btn.dataset.mode); return; }
    if (e.target.closest && e.target.closest('#review-in-form')) {
      var review = document.getElementById('fetch-review');
      if (!review) return;
      var d = review.dataset;
      var setVal = function (name, val) {
        var el = document.querySelector('#pane-form [name="' + name + '"]');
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
      setVal('country_limit', '10');
      showMode('form');
      var pf = document.getElementById('pane-form');
      if (pf) pf.scrollIntoView();
    }
  });
  document.addEventListener('input', function (e) {
    if (!e.target || e.target.id !== 'review-avg-watch') return;
    var v = parseFloat(e.target.value);
    var ok = e.target.value.trim() !== '' && !isNaN(v) && v > 0;
    var gen = document.getElementById('review-generate');
    var note = document.getElementById('review-generate-note');
    if (gen) gen.disabled = !ok;
    if (note) note.hidden = ok;
  });
  document.addEventListener('submit', function (e) {
    var form = e.target;
    if (!form || !form.getAttribute || form.getAttribute('action') !== '/boards/fetch') return;
    var btn = form.querySelector('button[type="submit"]');
    if (btn) { btn.disabled = true; btn.textContent = 'Fetching video…'; }
    var st = document.getElementById('fetch-status');
    if (st) st.hidden = false;
  });
})();

/* fix218 comments sheet Home/Friends/Player: slide up + video shrink top; tap video = slide down. */
(function(){
  var wrap=null,currentKey='',currentCount=0,currentBtn=null;
  function esc(s){return String(s==null?'':s).replace(/[&<>"']/g,function(c){return {'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c];});}
  function fmt(n){n=+n||0;if(n>=1e6)return (n/1e6).toFixed(1).replace(/\.0$/,'')+'M';if(n>=1e3)return (n/1e3).toFixed(1).replace(/\.0$/,'')+'K';return String(n);}
  function ensure(){
    if(wrap&&document.body.contains(wrap))return wrap;
    wrap=document.createElement('div');wrap.className='fx-comments-wrap';wrap.setAttribute('aria-hidden','true');
    wrap.innerHTML='<button type="button" class="fx-comments-video-tap" aria-label="Close comments"></button>'
      +'<section class="fx-comments-sheet" role="dialog" aria-modal="true" aria-label="Comments">'
      +'<div class="fx-comments-head"><span class="fx-comments-title">Comments</span><button type="button" class="fx-comments-x" aria-label="Close">×</button></div>'
      +'<div class="fx-comments-list"></div>'
      +'<div class="fx-comments-input"><span class="fx-comment-av">?</span><div class="fx-comments-field"><input type="text" placeholder="Add comment..." aria-label="Add comment"><button type="button" class="fx-comments-send">Post</button></div></div></section>';
    document.body.appendChild(wrap);
    wrap.addEventListener('click',function(e){if(!e.target.closest('.fx-comments-sheet')){e.preventDefault();e.stopPropagation();close();}},true);
    wrap.querySelector('.fx-comments-video-tap').addEventListener('click',function(e){e.preventDefault();e.stopPropagation();close();});
    wrap.querySelector('.fx-comments-x').addEventListener('click',close);
    wrap.querySelector('.fx-comments-send').addEventListener('click',post);
    wrap.querySelector('input').addEventListener('keydown',function(e){if(e.key==='Enter'){e.preventDefault();post();}});
    wrap.querySelector('.fx-comments-list').addEventListener('click',function(e){
      var b=e.target.closest('.fx-comment-like');if(!b)return;b.classList.toggle('on');
      var c=b.querySelector('span'),n=parseInt(b.dataset.likes||'0',10)+(b.classList.contains('on')?1:-1);c.textContent=fmt(Math.max(0,n));
    });
    return wrap;
  }
  function localComments(){try{return JSON.parse(localStorage.getItem('fx-comments:'+currentKey)||'[]');}catch(e){return[];}}
  function row(c){
    var name=c.author||'user',initial=esc(name.replace(/^@/,'').charAt(0).toUpperCase()||'?');
    var av=c.avatar?'<img src="'+esc(c.avatar)+'" alt="" onerror="this.remove()">':initial;
    return '<div class="fx-comment"><span class="fx-comment-av">'+av+'</span><div class="fx-comment-main">'
      +'<div class="fx-comment-name">'+esc(name)+'</div><div class="fx-comment-text">'+esc(c.text)+'</div>'
      +'<div class="fx-comment-meta"><span>'+esc(c.date?String(c.date).slice(0,10):'now')+'</span><span>Reply</span></div></div>'
      +'<button type="button" class="fx-comment-like" data-likes="'+(+c.likes||0)+'" aria-label="Like comment"><svg viewBox="0 0 24 24"><path d="M12 20.5C6.5 16.8 3 13.8 3 9.9 3 7 5.2 5 7.8 5c1.7 0 3.2.9 4.2 2.3C13 5.9 14.5 5 16.2 5 18.8 5 21 7 21 9.9c0 3.9-3.5 6.9-9 10.6z"/></svg><span>'+fmt(c.likes)+'</span></button></div>';
  }
  function render(rows){
    ensure();
    wrap.querySelector('.fx-comments-title').textContent=fmt(currentCount)+' comments';
    wrap.querySelector('.fx-comments-list').innerHTML=rows.length?rows.map(row).join(''):'<div class="fx-comments-empty">Be the first to comment</div>';
  }
  function open(btn){
    currentBtn=btn;currentKey=btn.dataset.videoKey||'video';currentCount=parseInt(btn.dataset.commentsCount||'0',10)||0;
    var rows=[];try{rows=JSON.parse(btn.dataset.comments||'[]');}catch(e){}
    render(rows.concat(localComments()));
    requestAnimationFrame(function(){document.body.classList.add('fx-comments-open');wrap.setAttribute('aria-hidden','false');});
  }
  function close(){document.body.classList.remove('fx-comments-open');if(wrap)wrap.setAttribute('aria-hidden','true');}
  function post(){
    var inp=wrap.querySelector('input'),text=inp.value.trim();if(!text)return;
    var mine=localComments();mine.push({author:'you',text:text,likes:0,date:'now'});
    try{localStorage.setItem('fx-comments:'+currentKey,JSON.stringify(mine));}catch(e){}
    inp.value='';currentCount++;
    var list=wrap.querySelector('.fx-comments-list'),empty=list.querySelector('.fx-comments-empty');if(empty)empty.remove();
    list.insertAdjacentHTML('beforeend',row(mine[mine.length-1]));list.scrollTop=list.scrollHeight;
    wrap.querySelector('.fx-comments-title').textContent=fmt(currentCount)+' comments';
    if(currentBtn){var lab=currentBtn.querySelector('.tk-rail-count,.pf-player-rail-comments');if(lab){lab.textContent=fmt(currentCount);lab.classList.remove('fx-add-first');}currentBtn.dataset.commentsCount=String(currentCount);}
  }
  document.addEventListener('click',function(e){
    var btn=e.target.closest&&e.target.closest('button.fx-comments-open');
    if(btn&&btn.closest('.fx131-editing')){var inp=btn.querySelector('.fx131-input');if(inp&&e.target!==inp)inp.focus();return;} /* fix264 editor: quantity edit only, no sheet */
    if(btn){e.preventDefault();e.stopPropagation();open(btn);}
  },true);
  document.addEventListener('keydown',function(e){if(e.key==='Escape')close();});
})();

/* fix316: avatar bubble prompt — har 24 ghante randomly change.
   Server (show.php) wahi text render karta hai; ye JS sirf cached
   page / boundary cross par text fresh rakhta hai. Bucket hash
   dono taraf ek jaisa: sab devices same waqt same text. */
(function(){
  var TEXTS=["Spill the tea","What's up?","What's good?",'On your mind...','Hot take?','Tea time','Say less','Vibe check','Thoughts?','Your turn'];
  function apply(){
    var el=document.querySelector('.pf-thought-bubble');if(!el)return;
    var bucket=Math.floor(Date.now()/1000/86400);
    var idx=Math.floor(((bucket*2654435761)%4294967296)/4294967296*TEXTS.length);
    if(el.textContent!==TEXTS[idx])el.textContent=TEXTS[idx];
  }
  document.addEventListener('DOMContentLoaded',apply);
  document.addEventListener('fx:page',apply);
  setInterval(apply,30000);
})();
