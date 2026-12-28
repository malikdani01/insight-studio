<?php // Step 9 — feed player JS (shared by Home + Friends). ?>
<script>
/* Step 9 feed player: vertical swipe feed, autoplay the visible item.
   - IntersectionObserver (60% visible) picks the active item: the
     previous video pauses + its src is cleared, the new one plays.
   - Sources: stored CDN play URLs first (they expire — on error the
     next candidate is tried), then the on-demand download
     (/profiles/{id}/videos/{i}/download, the p9corr route) via the
     silent auto-download/retry (fix149: NO tap pill ever). A cover shows until the video
     can play (spec §1.4: never a blank black feed).
   - Tap the video = pause + white triangle; tap again resumes.
     At the end the video LOOPS with the same ~0.7 s black gap as the
     profile player (spec 2 §2) — no spinner, no replay button.
   - Rail heart/bookmark toggle and persist via the profile endpoints
     (fire-and-forget, like the profile player). Comment/share are
     display-only: their sheets are a separate round.
   - Friends: Follow marks the creator followed (in place, no reload);
     Not interested hides the creator's videos from tomorrow's feed
     and scrolls to the next item.
   - h10: muted autoplay by default (Chrome Android rejects unmuted
     autoplay on real TikTok videos, which have audio). There is NO
     visible sound button (real TikTok Home has none — overlay round,
     2026-12-07): after the user's FIRST tap anywhere on the page,
     sound turns ON globally (the closest the web gets to real
     TikTok's sound-on behaviour); pause when the page hides
     (visibilitychange); the music disc spins only while its video
     plays (.tk-playing on the item). Real TikTok Home has NO progress
     bar either — the progress element and its JS updates are removed.
   - Caption "…more": when the caption overflows its 2 lines, an
     inline "…more" span is appended at the truncation point; tap
     expands the full caption.
   - Keyboard: ArrowUp/ArrowDown = previous/next video. */
(function () {
  var list = document.getElementById('tk-feed-list');
  if (!list) return;
  // fix258: initial order server par final hai (actual hero head
  // preload + HTML src/poster). JS shuffle first paint ke baad
  // lazy-cover video ko first bana kar black frame deta tha.
  // Pull-to-refresh shuffle neeche waisa hi hai.
  list.scrollTop = 0;
  var csrf = document.getElementById('tk-csrf');
  var items = Array.prototype.slice.call(list.querySelectorAll('.tk-item'));
  if (items.length === 0) return;
  // fix357: asal wajah — root '/' par bhi Home serve hota hai
  // (index.php path '/' ko '/home' bana deta hai, URL '/' hi rehta
  // hai), magar fix356 isHome sirf pathname '/home' par true tha.
  // '/' par Home Friends samajh kar session order restore ho jata
  // tha: pehli Europe 1, reload par phir Europe 1, list order same.
  // Ab pehchan DOM marker data-tk-feed se hai, pathname sirf purani
  // cached HTML ke liye fallback ('/' ya '/home' dono Home).
  // fix356: Home HAR load par fresh shuffle — full load, reload,
  // SPA swap, SW cached HTML, app restart, sab par pehli video
  // pichli Home wali se lazmi alag. fix355 fail wajah: sessionStorage
  // reload/reopen par zinda rehta tha aur session order restore karke
  // wahi pehli video (Europe 1) wapas le aata tha; SW cached Home par
  // server shuffle chalta hi nahi tha. Ab Home session order kabhi
  // restore nahi karta; Friends Home ke latest order ko follow karta
  // hai (wahi set/order rule). Pin share par shuffle nahi.
  (function () {
    if (items.length < 2) return;
    var feedMark = (document.querySelector('.tk-feed') || {}).dataset || {};
    var isHome = feedMark.tkFeed ? feedMark.tkFeed === 'home'
      : (location.pathname === '/home' || location.pathname === '/');
    window.__fx357IsHome = isHome;
    var isPin = /[?&]pin=\d+:\d+/.test(location.search || '');
    if (isPin) return;
    var keyOf = function (el) { return el.dataset.tkVid ? 'v:' + el.dataset.tkVid : el.dataset.tkProfile + ':' + el.dataset.tkIndex; };
    var sessionOrder = null, prevFirst = [];
    try { sessionOrder = JSON.parse(sessionStorage.getItem('fx355-open-order') || 'null'); } catch (e) {}
    try { prevFirst = JSON.parse(localStorage.getItem('fx355-prev-first') || '[]'); } catch (e) {}
    if (!Array.isArray(prevFirst)) prevFirst = [];
    // fix357: prev sirf localStorage par nahi — sessionStorage, server
    // embed (cookie/session wali pichli first) sab merge, taake ek
    // storage clear/block ho tab bhi pehli repeat na ho.
    try { var pfS = JSON.parse(sessionStorage.getItem('fx355-prev-first') || '[]'); if (Array.isArray(pfS)) prevFirst = prevFirst.concat(pfS); } catch (e) {}
    try { var pfD = JSON.parse(feedMark.prevFirst || '[]'); if (Array.isArray(pfD)) prevFirst = prevFirst.concat(pfD); } catch (e) {}
    prevFirst = prevFirst.filter(function (k, i) { return k && prevFirst.indexOf(k) === i; });
    var altOf = function (el) { return el.dataset.tkProfile + ':' + el.dataset.tkIndex; };
    var isPrev = function (el) { return prevFirst.indexOf(keyOf(el)) !== -1 || prevFirst.indexOf(altOf(el)) !== -1; };
    var keysOf = function (els3) { var out = []; els3.forEach(function (el) { out.push(keyOf(el)); if (altOf(el) !== keyOf(el)) out.push(altOf(el)); }); return out; };
    var els = items.slice();
    var restored = false;
    if (!isHome && Array.isArray(sessionOrder) && sessionOrder.length === els.length) {
      var by = {}; els.forEach(function (el) { by[keyOf(el)] = el; });
      var sorted = sessionOrder.map(function (k) { return by[k]; }).filter(Boolean);
      if (sorted.length === els.length) { els = sorted; restored = true; }
    }
    if (!restored) {
      var ready = els.filter(function (el) { return (el.getAttribute('data-tk-local') || '') !== ''; });
      var rest = els.filter(function (el) { return (el.getAttribute('data-tk-local') || '') === ''; });
      [ready, rest].forEach(function (a) { for (var i = a.length - 1; i > 0; i--) { var j = Math.floor(Math.random() * (i + 1)); var t = a[i]; a[i] = a[j]; a[j] = t; } });
      var first = [], poolRest = [];
      ready.forEach(function (el) { if (first.length < 2 && !isPrev(el)) first.push(el); else poolRest.push(el); });
      while (first.length < Math.min(2, els.length) && poolRest.length) first.push(poolRest.shift());
      var tail = poolRest.concat(rest);
      for (var i2 = tail.length - 1; i2 > 0; i2--) { var j2 = Math.floor(Math.random() * (i2 + 1)); var t2 = tail[i2]; tail[i2] = tail[j2]; tail[j2] = t2; }
      els = first.concat(tail);
      // Lazmi guarantee: pehli video pichli pehli se alag, ready pool
      // chhota ho tab bhi. Ready+non-prev pehle, phir koi non-prev,
      // phir koi bhi alag video swap.
      if (prevFirst.length && isPrev(els[0])) {
        var swapAt = -1;
        for (var q = 1; q < els.length; q++) {
          if (isPrev(els[q])) continue;
          if ((els[q].getAttribute('data-tk-local') || '') !== '') { swapAt = q; break; }
          if (swapAt < 0) swapAt = q;
        }
        if (swapAt < 0) { for (var q2 = 1; q2 < els.length; q2++) { if (!isPrev(els[q2])) { swapAt = q2; break; } } }
        if (swapAt > 0) { var tmp = els[0]; els[0] = els[swapAt]; els[swapAt] = tmp; }
      }
      try { sessionStorage.setItem('fx355-open-order', JSON.stringify(els.map(keyOf))); } catch (e) {}
      // fix357: asal dikhai first 3 har jagah save — local, session aur
      // JS cookie (server agle load par embed karega). Dono key forms.
      try { var pfNew = JSON.stringify(keysOf(els.slice(0, 3))); localStorage.setItem('fx355-prev-first', pfNew); sessionStorage.setItem('fx355-prev-first', pfNew); document.cookie = 'fx357_prev_first=' + encodeURIComponent(pfNew) + '; path=/; max-age=2592000; samesite=Lax'; } catch (e) {}
    }
    els.forEach(function (el, i) {
      list.appendChild(el);
      var cover = el.querySelector('.tk-cover-blur');
      if (cover && i < 2) { cover.loading = 'eager'; cover.fetchPriority = 'high'; }
    });
    items = els;
  })();

  // fix34 (2026-12-08): the sibling prefetch is REMOVED (it was the
  // "instant" 2026-12-07 prefetch-sibling IIFE). CDP proof on the test
  // server (proof/cdp-fix34-friends.json + cdp-debug4/5/7/9): when a
  // feed page is navigated to from its prefetched copy (transferSize
  // 0), this inline script NEVER RUNS — no syncFeedHeight, no
  // IntersectionObserver, no activation, so NO video ever plays and
  // the page renders as a 15000px+ stack of all 25 items with the nav
  // below the fold. A fresh fetch (transferSize > 0, e.g. /home?x=1)
  // runs the script and activates normally — clean A/B, reproduced
  // 4x. The prefetch therefore breaks the very playback it was meant
  // to speed up. Navigation Home<->Friends is a full round-trip
  // again (the "orange line" may flash) — a slow CORRECT navigation
  // beats an instant DEAD page. The 30s private cache in index.php
  // (which existed only to make the prefetch reusable) is removed
  // with it, restoring the session default no-store.

  // navfix (2026-12-07): anchor the feed to the VISIBLE viewport.
  // Chrome Android's dynamic toolbar makes 100dvh unreliable — on the
  // user's phone the 100dvh column resolved taller than the visible
  // viewport, so the (then static) nav sat below the fold and the feed
  // filled the whole screen, while the fixed nav on Inbox/profile
  // showed. The nav is now position:fixed (CSS); this sizes the
  // column + list from visualViewport.height — the toolbar-aware
  // ground truth — minus the nav's measured height, so each item is
  // exactly visible-height − nav and the caption overlay and
  // Follow/Not-interested row never hide behind the nav. Re-runs on
  // every viewport change (toolbar show/hide, rotation). No-JS
  // fallback is the 100dvh column (nav still fixed + visible).
  var feedEl = document.querySelector('.tk-feed');
  var navEl = document.querySelector('.tk-bottomnav');
  function syncFeedHeight() {
    var vv = window.visualViewport;
    var h = vv ? vv.height : window.innerHeight;
    var navH = navEl ? Math.round(navEl.getBoundingClientRect().height) : 49;
    if (navH <= 0) navH = 49;
    if (feedEl) feedEl.style.height = h + 'px';
    // flex:none: the list is flex:1 in the column, and flex-grow would
    // stretch it back to the full column height, ignoring this height.
    list.style.flex = 'none';
    list.style.height = Math.max(0, h - navH) + 'px';
    // fix53: the item height just changed, so re-evaluate each item's
    // taller-than-item decision against its TRUE aspect (a no-op
    // before setup — no item carries tkW/tkH yet).
    reapplyStoredAspects();
  }
  syncFeedHeight();
  window.addEventListener('resize', syncFeedHeight);
  window.addEventListener('orientationchange', syncFeedHeight);
  if (window.visualViewport) window.visualViewport.addEventListener('resize', syncFeedHeight);
  var active = null, loopTimer = null, looping = false;
  // h10: sound is OFF by default for the whole feed (muted autoplay);
  // the <video> tags carry the muted attribute and safePlay() also
  // sets it in JS.
  // overlay (2026-12-07): NO sound button (real TikTok Home has
  // none). After the user's FIRST tap anywhere on the page, sound
  // turns ON globally — the current video unmutes if playing, and
  // every later video plays with sound (safePlay follows soundOn).
  // A tap is a real user gesture, so unmuted playback is allowed.
  var soundOn = false;
  function unmuteOnFirstTap() {
    if (soundOn) return;
    soundOn = true;
    if (active) { var v = videoOf(active); if (v) v.muted = false; }
  }
  document.addEventListener('pointerdown', unmuteOnFirstTap);

  function fmtCount(v) {
    v = Math.round(Number(v) || 0);
    if (v >= 1000000) { var m = v / 1000000; return (m % 1 === 0 ? String(m) : String(Math.round(m * 10) / 10)) + 'M'; }
    if (v >= 10000) { var k = v / 1000; return (k % 1 === 0 ? String(k) : String(Math.round(k * 10) / 10)) + 'K'; }
    return String(v).replace(/\B(?=(?:\d{3})+(?!\d))/g, ',');
  }
  function videoOf(item) { return item.querySelector('.tk-video'); }
  function playBtnOf(item) { return item.querySelector('.tk-play'); }
  function coverOf(item) { return item.querySelector('.tk-cover-blur'); }
  // fix149: feed par koi Tap-to-load pill / loading status NAHI -
  // poster dikhta hai, download/retry khamoshi se peeche chalta hai.
  function hideStatus(item) {}
  // fix38: a late download failure must not paint "Could not load
  // this video." over a video that has STARTED playing from a CDN
  // URL meanwhile (the stall fires while the video is stuck; the CDN
  // can un-stick mid-download). Only show the error when the video
  // genuinely is not playing.
  function isPlaying(video) {
    return !!video && video.readyState >= 2 && !video.paused && (video.currentTime || 0) > 0;
  }
  // fix30 (2026-12-08): muted fallback. Deploy #28 LIVE proved Home #1
  // never autoplays after a slow download: the user taps while waiting
  // ("Loading video…" 20–30s), the first tap turns sound ON globally,
  // so the download-complete play() is UNMUTED — and an unmuted play()
  // from an async callback (outside a user gesture) is rejected by
  // Chrome's autoplay policy on the phone (low MEI for this site),
  // leaving the video paused with data. The VM cannot reproduce the
  // phone's policy (headless grants sticky activation from the tap),
  // but the failure mode is certain: a rejected unmuted play must fall
  // back to MUTED play so the video still starts; the user's next tap
  // unmutes the playing video (pointerdown unmute + the click handler).
  function safePlay(video) {
    if (!video.isConnected || video.dataset.fxDead) return; // fix197: detached feed video background mein na chale
    video.muted = !soundOn;
    try {
      var pr = video.play();
      if (pr && pr.catch) pr.catch(function () {
        if (!video.muted) {
          video.muted = true;
          try { var pr2 = video.play(); if (pr2 && pr2.catch) pr2.catch(function () {}); } catch (e2) {}
        }
      });
    } catch (e) {}
  }

  function tryDownload(item, done) {
    // cmpdec7 (2026-12-07): robust auto-download. The live download
    // route WORKS (200, real MP4) but fails INTERMITTENTLY (TikTok
    // IP-blocks Render's IP for yt-dlp), and the old code turned one
    // failure into a stuck black video:
    //  - res.json() threw on the 500 TEXT response ("Invalid or
    //    expired form token") → .catch → pill, no retry, no token
    //    refresh. Now the body is read as TEXT first and parsed as
    //    JSON only on success; on a 500 a FRESH csrf is fetched from
    //    the page itself and the download is retried once.
    //  - Any other failure is retried ONCE after a short delay
    //    (the block is often transient).
    //  - On success the URL is stored as the item's data-tk-local, so
    //    a later re-activation plays the cached file without a new
    //    download POST, and the NEXT item is pre-warmed (1 ahead
    //    only) when this item needed the download (its CDN is dead,
    //    so the next one's almost certainly is too).
    //  - The pill stays ONLY as the last resort (both attempts failed)
    //    and as the manual retry affordance.
    var video = videoOf(item);
    hideStatus(item); // fix96: no loading text — poster shows while it loads
    item.dataset.tkDlBusy = '1';
    function finish(ok) {
      delete item.dataset.tkDlBusy;
      if (ok) hideStatus(item);
      if (done) done(ok);
    }
    var DL_MAX_ATTEMPT = 1; // fix27: 1 retry after the first try (2
    // attempts total) + a 45s abort. fix26's 3 retries x 75s could spin
    // "Loading video…" for ~5 min before failing; with prewarm (below)
    // the activation-time download is the exception, so a dead video
    // must surface the thumbnail-only state fast instead. A 422
    // (no_video_url) or 404 (not_found) is permanent — the row will
    // never gain a URL — so it fails at once, no retry (see below).
    // fix28 (2026-12-08): abort 45s -> 90s. Deploy #27 LIVE proved
    // the 45s abort is SHORTER than a working download from Render:
    // Home #1 took 15s+ (Render's CPU is ~2x slower than the VM for
    // yt-dlp) and a lock-wait (up to 30s, another request downloading
    // this video) + a 60s yt-dlp run can reach ~90s — so a slow-but-
    // working download was aborted at 45s, treated as a failure, and
    // retried as a DUPLICATE yt-dlp, which competed for Render Free's
    // tiny CPU and made everything slower (death spiral). A dead video
    // fails FAST (502 in seconds, TikTok challenge), so a 90s abort
    // does NOT delay the failure state — it only lets slow-but-working
    // downloads finish instead of being killed and duplicated.
    // fix35 (2026-12-08): abort 90s -> 150s. Deploy #31 LIVE proved
    // the 90s abort is SHORTER than a working download after fix34
    // raised yt-dlp TIMEOUT_S 60 -> 90: a lock-wait (up to 30s) + a
    // fast-fail retry (first attempt <15s, 3s sleep) + a 90s yt-dlp
    // run can reach ~133s, so a slow-but-working download was aborted
    // at 90s and retried as a DUPLICATE. A dead video still fails
    // FAST (502/422 in seconds), so 150s does NOT delay the failure
    // state — it only lets slow-but-working downloads finish. The
    // server set_time_limit(180) still bounds the POST above the abort.
    var DL_BACKOFF = [1500]; // ms between attempt 0 and the single retry
    function postDownload(attempt) {
      var body = 'csrf=' + encodeURIComponent(csrf ? csrf.value : '');
      // fix35: 150 s abort timeout (was 90s — see above).
      var ctrl = null, dlTimer = null;
      try {
        ctrl = new AbortController();
        dlTimer = setTimeout(function () { try { ctrl.abort(); } catch (e) {} }, 150000);
      } catch (e) { ctrl = null; }
      var opts = { method: 'POST', headers: { 'Content-Type': 'application/x-www-form-urlencoded' }, body: body };
      if (ctrl) opts.signal = ctrl.signal;
      fetch('/profiles/' + item.getAttribute('data-tk-profile') + '/videos/' + item.getAttribute('data-tk-index') + '/download', opts).then(function (res) {
        if (dlTimer) clearTimeout(dlTimer);
        return res.text().then(function (txt) {
          var data = null;
          if (res.ok) { try { data = JSON.parse(txt); } catch (e) { data = null; } }
          return { status: res.status, ok: res.ok, data: data };
        });
      }).then(function (r) {
        if (active !== item) { finish(true); return; }
        if (r.ok && r.data && r.data.ok && r.data.url) {
          item.setAttribute('data-tk-local', r.data.url);
          // fix149: CDN se video chal raha ho to beech mein src badal
          // kar restart nahi - local loop/re-activation ke liye ready hai.
          if (!isPlaying(video)) { video.src = r.data.url; video.load(); safePlay(video); }
          finish(true);
          return;
        }
        // fix27: permanent failures fail at once — no retry can help
        // (a 422 means the video row has no URL to download; a 404
        // means the row is gone). Retrying them only spun the
        // spinner for ~9s on videos that can never load.
        if (r.status === 422 || r.status === 404) {
          finish(false);
          return;
        }
        // Failure: retry once (DL_MAX_ATTEMPT). A 500 means the
        // form token went stale — re-fetch a fresh csrf from this
        // page and retry at once; anything else (incl. TikTok's
        // intermittent IP block) waits the backoff delay.
        // fix28: a 503 means another request is downloading this
        // video (per-video lock busy) — wait 3s (not 1.5s) so the
        // other download can finish and the retry hits the cache.
        if (attempt < DL_MAX_ATTEMPT) {
          if (r.status === 500) {
            refreshCsrf(function () { if (active === item) postDownload(attempt + 1); else finish(true); });
          } else if (r.status === 503) {
            setTimeout(function () { if (active === item) postDownload(attempt + 1); else finish(true); }, 3000);
          } else {
            setTimeout(function () { if (active === item) postDownload(attempt + 1); else finish(true); }, DL_BACKOFF[attempt] || 5000);
          }
          return;
        }
        finish(false);
      }).catch(function () {
        if (dlTimer) clearTimeout(dlTimer);
        if (active !== item) { finish(true); return; }
        if (attempt < DL_MAX_ATTEMPT) {
          setTimeout(function () { if (active === item) postDownload(attempt + 1); else finish(true); }, DL_BACKOFF[attempt] || 5000);
          return;
        }
        finish(false);
      });
    }
    postDownload(0);
  }
  // cmpdec7: re-fetch a fresh csrf token from this page's own hidden
  // input (the login-page token goes stale → 500 "Invalid or expired
  // form token"). Calls back with true when a fresh token was found.
  function refreshCsrf(cb) {
    fetch(window.location.pathname + window.location.search, { credentials: 'same-origin' })
      .then(function (res) { return res.text(); })
      .then(function (html) {
        var m = html.match(/id="tk-csrf" value="([^"]+)"/);
        if (m && m[1]) { if (csrf) csrf.value = m[1]; if (cb) cb(true); }
        else if (cb) cb(false);
      }).catch(function () { if (cb) cb(false); });
  }
  // fix27: prewarm queue — the NEXT 2 items, one at a time, in the
  // background (no UI, no status text). The live failure was that
  // videos #2/#3 started cold: their CDN URLs are dead (403,
  // session-bound) and the on-demand download takes ~7s when it works
  // and up to 60s when TikTok tarpits the server IP — so the user
  // watched a spinner for 90s+. While the user watches one video
  // (~48s), the next two are downloaded server-side (inbound to
  // Render is free; the phone only fetches the local files it plays),
  // so swiping lands on a ready local file. Sequential (one yt-dlp at
  // a time) + a 60s abort per item, so a hung prewarm never blocks the
  // queue. A failed prewarm is just skipped — activation retries it.
  // fix28 (2026-12-08): 3 -> 2 ahead, abort 30s -> 60s. Deploy #27
  // LIVE proved a prewarm download takes 15–30s+ from Render (vs 7s
  // on the VM), so a 3-ahead queue is 45–90s behind the user and its
  // 30s abort killed slow-but-working prewarm downloads before they
  // finished; 2 ahead (30–60s) matches how long a video is watched,
  // and 60s lets a slow prewarm complete.
  // fix35 (2026-12-08): abort 60s -> 90s. Fix34 raised yt-dlp
  // TIMEOUT_S 60 -> 90, and a stalled download needs 65–87s (VM
  // stalled run 43.7s, Render ~1.5–2x slower) — a 60s abort
  // guarantees the prewarm is killed for exactly the slow videos it
  // exists to warm. 90s matches the yt-dlp timeout.
  // (Replaces the cmpdec7 prewarmNext: 1 ahead, only after a
  // successful download — too little, too late.)
  var prewarmQueue = [], prewarmBusy = false;
  function queuePrewarm(item) {
    if (!item || item.dataset.tkPrewarm) return;
    if ((item.getAttribute('data-tk-local') || '') !== '') return;
    item.dataset.tkPrewarm = '1';
    prewarmQueue.push(item);
    pumpPrewarm();
  }
  function queuePrewarmNext(item, n) {
    var i = items.indexOf(item);
    for (var k = 1; k <= (n || 3); k++) queuePrewarm(items[i + k]);
  }
  // fix54: prewarm the PREVIOUS item too — scrolling BACK was always
  // cold (the queue only ever ran forward), so a swipe back to a
  // video whose file had been wiped showed "Loading video…" again.
  // Same sequential queue, no new concurrency: one yt-dlp at a time.
  function queuePrewarmPrev(item, n) {
    var i = items.indexOf(item);
    for (var k = 1; k <= (n || 1); k++) queuePrewarm(items[i - k]);
  }
  // fix54: element-level preload. When a neighbour's local file is
  // known, point its <video> at it with preload=auto so the browser
  // buffers the first frames BEFORE the user scrolls to it — the
  // file route sends Cache-Control: immutable + Range support, so
  // the bytes are really there when activation plays them. Never
  // disturbs the currently playing item. Only the immediate
  // neighbours hold a src (trimSources clears the rest), so at most
  // 3 video elements buffer at once.
  function primeItem(item) {
    if (!item) return;
    var video = videoOf(item);
    if (!video) return;
    var local = item.getAttribute('data-tk-local') || '';
    if (local === '') return;
    if ((video.getAttribute('src') || '') === local) { if (video.preload !== 'auto') video.preload = 'auto'; return; }
    if (active && video === videoOf(active)) return;
    video.preload = 'auto';
    video.src = local;
    video.load();
  }
  function primeNeighbours(item) {
    var i = items.indexOf(item);
    // fix344 instant: pehle +-2 (active mila kar 5 videos preload=auto
    // buffer karte thay) - slow mobile par neighbours active video ki
    // bandwidth kha jate thay, play late hota tha. Ab sirf +-1: agli
    // swipe wali hamesha primed, +2 wali +1 bante hi prime ho jayegi.
    primeItem(items[i - 1]);
    primeItem(items[i + 1]);
  }
  function trimSources(item) {
    var i = items.indexOf(item);
    items.forEach(function (it, j) {
      if (Math.abs(j - i) > 2) {
        var v = videoOf(it);
        if (v && (v.getAttribute('src') || '') !== '') { v.pause(); v.removeAttribute('src'); v.load(); }
      }
    });
  }
  function pumpPrewarm() {
    if (prewarmBusy || prewarmQueue.length === 0 || document.hidden) return;
    prewarmBusy = true;
    var next = prewarmQueue.shift();
    prewarmOne(next, 0);
  }
  function prewarmOne(item, attempt) {
    var body = 'csrf=' + encodeURIComponent(csrf ? csrf.value : '');
    var ctrl = null, timer = null;
    try {
      ctrl = new AbortController();
      timer = setTimeout(function () { try { ctrl.abort(); } catch (e) {} }, 90000);
    } catch (e) { ctrl = null; }
    var opts = { method: 'POST', headers: { 'Content-Type': 'application/x-www-form-urlencoded' }, body: body };
    if (ctrl) opts.signal = ctrl.signal;
    fetch('/profiles/' + item.getAttribute('data-tk-profile') + '/videos/' + item.getAttribute('data-tk-index') + '/download', opts).then(function (res) {
      if (timer) clearTimeout(timer);
      return res.text().then(function (txt) {
        var data = null;
        if (res.ok) { try { data = JSON.parse(txt); } catch (e) { data = null; } }
        return { status: res.status, ok: res.ok, data: data };
      });
    }).then(function (r) {
      if (r.ok && r.data && r.data.ok && r.data.url) {
        item.setAttribute('data-tk-local', r.data.url);
        // fix54: the file just landed — prime this item's <video> so
        // its first frames buffer NOW, while the user still watches
        // the current reel, instead of waiting for its activation.
        primeItem(item);
      } else if (r.status === 500 && attempt === 0) {
        refreshCsrf(function () { prewarmOne(item, 1); });
        return;
      }
      prewarmBusy = false;
      pumpPrewarm();
    }).catch(function () {
      if (timer) clearTimeout(timer);
      prewarmBusy = false;
      pumpPrewarm();
    });
  }

  // fix27: background-download the ACTIVE video while it plays from a
  // CDN URL, so the LOOP (and any re-activation) has a local file.
  // The loop's seek re-fetches the media; on a dead CDN URL that
  // re-fetch 403s and the error cascade + download take 6–14s of
  // black (the live loop tail). A local file seeks instantly. Silent:
  // no status text, no spinner, one attempt, 60s abort — it never
  // disturbs playback. Runs once per item, and never for an item the
  // prewarm queue already owns (tkPrewarm set) — the prewarm's
  // download is the same file, so a second yt-dlp would be wasted.
  // fix28: abort 45s -> 60s (a slow-but-working download from Render
  // takes 15–30s+; 45s could kill it and the loop would re-fetch a
  // dead CDN URL instead).
  // fix35 (2026-12-08): abort 60s -> 90s (fix34 raised yt-dlp
  // TIMEOUT_S to 90; a stalled download needs 65–87s, so 60s killed
  // it and the loop re-fetched a dead CDN URL).
  function bgDownloadActive(item) {
    if (!item || item.dataset.tkBgDl) return;
    if (item.dataset.tkPrewarm) return;
    var video = videoOf(item);
    var src = video ? (video.currentSrc || '') : '';
    if (src === '' || src.indexOf('/storage/profile-videos/') !== -1) return;
    if ((item.getAttribute('data-tk-local') || '') !== '') return;
    item.dataset.tkBgDl = '1';
    var body = 'csrf=' + encodeURIComponent(csrf ? csrf.value : '');
    var ctrl = null, timer = null;
    try {
      ctrl = new AbortController();
      timer = setTimeout(function () { try { ctrl.abort(); } catch (e) {} }, 90000);
    } catch (e) { ctrl = null; }
    var opts = { method: 'POST', headers: { 'Content-Type': 'application/x-www-form-urlencoded' }, body: body };
    if (ctrl) opts.signal = ctrl.signal;
    fetch('/profiles/' + item.getAttribute('data-tk-profile') + '/videos/' + item.getAttribute('data-tk-index') + '/download', opts).then(function (res) {
      if (timer) clearTimeout(timer);
      return res.text().then(function (txt) {
        var data = null;
        if (res.ok) { try { data = JSON.parse(txt); } catch (e) { data = null; } }
        return { ok: res.ok, data: data };
      });
    }).then(function (r) {
      if (r.ok && r.data && r.data.ok && r.data.url) item.setAttribute('data-tk-local', r.data.url);
    }).catch(function () { if (timer) clearTimeout(timer); });
  }
  var retryTimer = null;
  function showLoadFallback(item) {
    // fix149: pill KABHI nahi. Poster rehta hai aur active video ke
    // liye download khamoshi se dobara try hota hai (backoff ke saath),
    // taake recording mein koi fake UI na aaye aur video khud chal pare.
    hideStatus(item);
    if (active !== item || isPlaying(videoOf(item))) return;
    var n = Number(item.dataset.tkRetry || 0) + 1;
    if (n > 8) return; // bounded silent retries; poster tap dobara shuru karta hai
    item.dataset.tkRetry = String(n);
    if (retryTimer) clearTimeout(retryTimer);
    retryTimer = setTimeout(function () {
      retryTimer = null;
      if (active !== item || isPlaying(videoOf(item))) return;
      delete item.dataset.tkAutoDl;
      goDownload(item);
    }, Math.min(15000, 3000 * n));
  }
  // cmpdec7: the download path, shared by CDN exhaustion (tryUrls)
  // and the stall timeout — guarded so at most one auto-download runs
  // per activation.
  function goDownload(item) {
    if (item.dataset.tkDlBusy) return;
    if (item.dataset.tkAutoDl) { showLoadFallback(item); return; }
    item.dataset.tkAutoDl = '1';
    tryDownload(item, function (ok) { if (!ok) showLoadFallback(item); });
  }

  function tryUrls(item) {
    var urls;
    try { urls = JSON.parse(item.getAttribute('data-tk-play') || '[]'); } catch (e) { urls = []; }
    if (!Array.isArray(urls)) urls = [];
    var local = item.getAttribute('data-tk-local') || '';
    // instant (2026-12-07): the LOCAL file plays immediately (no CDN
    // round-trips, no 15 s download), so try it FIRST — the player
    // already does this (show.php open()), the feed had it LAST
    // (pushed after every CDN candidate), so even a downloaded video
    // waited for each CDN URL to fail first. A stale local_path (file
    // wiped by a redeploy) just errors fast and falls through to the
    // CDN candidates, same as before.
    if (local !== '') urls.unshift(local);
    var video = videoOf(item);
    var idx = 0;
    function next() {
      if (idx >= urls.length) {
        // cmpdec7: CDN exhausted — the on-demand download (tryUrls
        // runs from activate(), so only the visible item can trigger
        // it — never all 25), and the pill only if that fails too.
        goDownload(item);
        return;
      }
      var u = urls[idx++];
      // fix54: the item may already be PRIMED (primeItem set this
      // exact local file as src + preload=auto, so the first frames
      // are buffered) — re-assigning src + load() would throw the
      // buffer away and start cold again. When the element already
      // holds this URL with data, just play it.
      if (u !== '' && (video.currentSrc || '').indexOf(u) !== -1) { safePlay(video); return; } // fix137: HTML-src buffer dobara load nahi
      video.src = u;
      video.load();
      // cmpdec7: re-call play after EVERY src change — the old code
      // called safePlay() once after the first next(), so a rejected
      // play promise after an onerror advance left the element paused
      // on a good source.
      safePlay(video);
    }
    video.onerror = function () { next(); };
    if (urls.length > 0) { next(); }
    else {
      video.pause(); video.removeAttribute('src'); video.load();
      // cmpdec7: no CDN URLs at all — same secondary path as above.
      goDownload(item);
    }
  }
  // cmpdec7: stall timeout — a hanging CDN (no error, no progress)
  // used to stall forever on "Loading video…". 8s without playing /
  // canplay jumps to the download path (unless a download is already
  // in flight, which takes ~15s of its own).
  // fix38 (2026-12-08): the guard is PLAYBACK PROGRESS, not
  // readyState. The old guard returned early when readyState >= 2 —
  // but a video can load ONE frame (readyState 2) and then never
  // play (a CDN chunk 403s mid-stream): the live Friends #1 froze
  // on one still frame for 40s with NO "Loading video…" text,
  // because canplay had ALSO cleared this timer (below) and the
  // guard assumed "has data = playing". Stuck is now: the video is
  // NOT paused (it should be playing) and currentTime has not
  // advanced since arming. A user-paused video is left alone (the
  // play triangle is the affordance there). The timer is cleared
  // on 'playing' only — never on canplay (one buffered frame is not
  // playback). The old cmpdec7 warning still holds — paused alone
  // would never fire, because paused is already false while play()
  // awaits data — so paused is only the "user paused" half of the
  // check, never the whole guard.
  var stallTimer = null, stallAtTime = 0;
  function armStall(item) {
    clearStall();
    var v0 = videoOf(item);
    stallAtTime = v0 ? (v0.currentTime || 0) : 0;
    stallTimer = setTimeout(function () {
      stallTimer = null;
      if (active !== item) return;
      var v = videoOf(item);
      if (!v) return;
      if (v.paused) return; // the user paused it — leave it paused
      if ((v.currentTime || 0) > stallAtTime + 0.25) return; // actually playing
      if (item.dataset.tkDlBusy) return;
      goDownload(item);
    }, 3000); // fix137: dead CDN par 8s wait khatam
  }
  function clearStall() { if (stallTimer) { clearTimeout(stallTimer); stallTimer = null; } }
  // fix27: loop restart + loop-stall recovery. The live loop tail
  // (6–14s black) was the seek re-fetching from a dead CDN URL: the
  // re-fetch 403s, the error cascade runs, and the download takes
  // seconds. If a local file is ready by loop time (prewarm, or the
  // background download of the active video), switch to it first — a
  // local seek is instant. The 700ms timer keeps the ~0.7s gap from
  // the profile player. A loop-stall timer (4s) bounds any remaining
  // stall: if the video still has not resumed, it re-runs the
  // download path instead of sitting black.
  var loopStallTimer = null;
  function clearLoopStall() { if (loopStallTimer) { clearTimeout(loopStallTimer); loopStallTimer = null; } }
  function restartLoop(item) {
    var video = videoOf(item);
    var local = item.getAttribute('data-tk-local') || '';
    if (local !== '' && (video.currentSrc || '').indexOf(local) === -1) {
      video.src = local; video.load();
    }
    video.currentTime = 0;
    video.style.opacity = '';
    safePlay(video);
    clearLoopStall();
    loopStallTimer = setTimeout(function () {
      loopStallTimer = null;
      if (active !== item) return;
      var v = videoOf(item);
      if (!v) return;
      // fix38: same progress guard as armStall (above) — a loop that
      // loaded one frame but never resumed (readyState >= 2, frozen
      // currentTime) must re-run the download path, not sit black.
      if (v.paused) return;
      if ((v.currentTime || 0) > 0.25) return; // the loop is playing (restart resets currentTime to 0)
      if (item.dataset.tkDlBusy) { return; }
      var loc = item.getAttribute('data-tk-local') || '';
      if (loc !== '' && (v.currentSrc || '').indexOf(loc) === -1) {
        v.src = loc; v.load(); safePlay(v);
        return;
      }
      delete item.dataset.tkAutoDl;
      goDownload(item);
    }, 4000);
  }

  function activate(item) {
    if (active === item) return;
    if (active) {
      // fix54: pause only — the old code also cleared the src, so a
      // swipe BACK always re-loaded the video from scratch (fast when
      // the file is local, cold when it is not). The src is kept for
      // the just-left item and primed by primeNeighbours below;
      // trimSources bounds how many elements hold a buffer.
      var av = videoOf(active);
      av.pause();
      var ab = playBtnOf(active); if (ab) ab.hidden = true;
      hideStatus(active);
    }
    if (loopTimer) { clearTimeout(loopTimer); loopTimer = null; }
    looping = false;
    clearStall();
    clearLoopStall();
    active = item;
    var video = videoOf(item);
    video.style.opacity = '';
    hideStatus(item);
    // cmpdec7: a fresh activation may retry the download (the cached
    // file lands in data-tk-local on success, so a retry only happens
    // when the previous attempt genuinely failed).
    delete item.dataset.tkAutoDl;
    delete item.dataset.tkRetry;
    if (retryTimer) { clearTimeout(retryTimer); retryTimer = null; }
    tryUrls(item);
    // fix149: local file nahi to CDN ke fail/stall ka wait nahi -
    // download foran peeche shuru; CDN chal pare to download success
    // playback ko interrupt nahi karega (tryDownload guard).
    if ((item.getAttribute('data-tk-local') || '') === '') goDownload(item);
    armStall(item);
    // fix27: fill the prewarm queue (next 2) on every activation so
    // the queue refills as the user advances.
    // fix137: prewarm downloads pehli video ki bandwidth/CPU se
    // compete na karein - thoda ruk kar queue bharo.
    setTimeout(function () { if (active === item) { queuePrewarmNext(item, 3); queuePrewarmPrev(item, 2); } }, 2500);
    // fix54: prewarm the previous item too (back-scroll was always
    // cold), prime both neighbours' <video> elements so their first
    // frames are buffered before the swipe, and drop sources more
    // than one item away so at most 3 elements buffer at once.
    primeNeighbours(item);
    trimSources(item);
  }

  items.forEach(function (item) {
    var video = videoOf(item);
    var playBtn = playBtnOf(item);
    var cover = coverOf(item);
    // instant (2026-12-07): the spinner only appears if the video is
    // STILL waiting after 500 ms — an instant local start (playing
    // within ~200 ms) never flashes a spinner, which is what made the
    // first video look like it was "loading" on the user's phone.
    // Real TikTok never shows a spinner on a fast start. The timer is
    // guarded on the item still being active, so a swipe-away cannot
    // show a spinner on a dead item.
    // fix96 (2026-12-10): NO loading indicator anywhere (user
    // standing rule) — buffering shows the poster/cover cleanly,
    // never a spinner circle. 'waiting' is deliberately unhandled.
    video.addEventListener('playing', function () { looping = false; clearStall(); clearLoopStall(); bgDownloadActive(item); if (cover) cover.classList.add('tk-cover-hidden'); });
    video.addEventListener('canplay', function () { if (cover) cover.classList.add('tk-cover-hidden'); });
    // overlay (2026-12-07): NO progress bar in real TikTok Home —
    // the timeupdate progress-fill/knob updates are deleted with it.
    video.addEventListener('play', function () { delete video.dataset.fxUserPaused; playBtn.hidden = true; item.classList.add('tk-playing'); });
    // fix215: triangle sirf user ke khud tap-pause par. Navigation,
    // scroll-away, minimize ya system pause peeche se pause karega,
    // lekin play button show nahi hoga (Home -> Profile par bhi nahi).
    video.addEventListener('pause', function () { playBtn.hidden = !(!video.ended && video.readyState >= 2 && video.dataset.fxUserPaused); item.classList.remove('tk-playing'); });
    video.addEventListener('ended', function () { item.classList.remove('tk-playing'); });
    video.addEventListener('ended', function () {
      if (looping) return;
      looping = true; playBtn.hidden = true;
      video.style.opacity = '0';
      loopTimer = setTimeout(function () {
        loopTimer = null;
        if (!video.isConnected || video.dataset.fxDead) return; // fix197
        restartLoop(item);
      }, 700);
    });
    video.addEventListener('click', function () {
      if (video.readyState < 2 && !isPlaying(video)) {
        // fix149: pill nahi hai - poster/video tap hi silent retry hai.
        if ((item.getAttribute('data-tk-local') || '') !== '') { tryUrls(item); }
        else { delete item.dataset.tkAutoDl; goDownload(item); }
        safePlay(video);
      } else if (video.paused) { delete video.dataset.fxUserPaused; playBtn.hidden = true; safePlay(video); } else { video.dataset.fxUserPaused = '1'; video.pause(); }
    });
    if (playBtn) playBtn.addEventListener('click', function (ev) {
      ev.stopPropagation();
      if (video.paused) { delete video.dataset.fxUserPaused; playBtn.hidden = true; safePlay(video); } else { video.dataset.fxUserPaused = '1'; video.pause(); }
    });
    // cmpdec7 (P0-4): the blurred cover is the local thumbnail — if
    // it fails to load (a stale remote cover URL), retry once, then
    // hide it so no broken-image icon sits over the video area. The
    // <video> poster carries the same local thumbnail as the primary
    // cover, so the item is never pure black while loading.
    if (cover) cover.addEventListener('error', function () {
      if (!cover.dataset.tkCoverRetry) {
        cover.dataset.tkCoverRetry = '1';
        var src = cover.getAttribute('src') || '';
        setTimeout(function () {
          cover.setAttribute('src', src + (src.indexOf('?') === -1 ? '?r=1' : '&r=1'));
        }, 800);
      } else {
        cover.style.display = 'none';
      }
    });
    // fix53 (2026-12-08): the media is sized from the video's TRUE
    // aspect, in priority order — (1) STORED dims (data-tk-width /
    // data-tk-height, from the fetch/ffprobe/backfill), applied at
    // setup so the FIRST paint already has the true aspect; (2) the
    // video's own metadata (authoritative for the loaded file), on
    // activation; (3) the COVER, only as a last resort when neither
    // is known. The cover must NEVER override stored dims or metadata:
    // TikTok covers are NOT the video's aspect (proven live: 486x648
    // 3:4 covers for 1080x1920 9:16 videos), so sizing from the cover
    // is what produced the wild bands (524 CSS for a 9:16 video at
    // 393). dataset.tkW/tkH remember the dims that sized the item
    // (for the resize re-apply); dataset.tkArSrc records the source.
    var storedW = parseInt(item.getAttribute('data-tk-width') || '0', 10) || 0;
    var storedH = parseInt(item.getAttribute('data-tk-height') || '0', 10) || 0;
    if (storedW > 0 && storedH > 0) {
      item.dataset.tkW = String(storedW);
      item.dataset.tkH = String(storedH);
      applyAspect(item, storedW, storedH);
      item.dataset.tkArSrc = 'stored';
    }
    function aspectFromCover() {
      // Last resort only: a stored aspect or metadata already sized
      // this item — the cover's aspect must not override either.
      if (item.dataset.tkArSrc) return;
      if (cover && cover.naturalWidth > 0 && cover.naturalHeight > 0) {
        item.dataset.tkW = String(cover.naturalWidth);
        item.dataset.tkH = String(cover.naturalHeight);
        applyAspect(item, cover.naturalWidth, cover.naturalHeight);
        item.dataset.tkArSrc = 'cover';
      }
    }
    if (cover) {
      if (cover.complete) aspectFromCover();
      else cover.addEventListener('load', aspectFromCover);
    }
    video.addEventListener('loadedmetadata', function () {
      if (video.videoWidth > 0 && video.videoHeight > 0) {
        // Authoritative for the loaded file: always re-apply, even
        // over stored dims (they should agree; the file wins if not).
        item.dataset.tkW = String(video.videoWidth);
        item.dataset.tkH = String(video.videoHeight);
        applyAspect(item, video.videoWidth, video.videoHeight);
        item.dataset.tkArSrc = 'meta';
      }
    });
    // h10: caption "…more" — when the caption overflows its 2 lines,
    // append an inline "…more" span at the truncation point; tap
    // expands the full caption (clamp removed) and hides the span.
    var cap = item.querySelector('.tk-cap');
    if (cap) requestAnimationFrame(function () {
      if (cap.scrollHeight > cap.clientHeight + 2) {
        var more = document.createElement('span');
        more.className = 'tk-cap-more';
        more.textContent = '…more';
        more.addEventListener('click', function (ev) {
          ev.stopPropagation();
          cap.classList.add('tk-cap-full');
          more.remove();
        });
        cap.appendChild(more);
      }
    });
  });

  // Heart / bookmark toggles (persist via the profile endpoints).
  function persistToggle(item, path, body) {
    fetch('/profiles/' + item.getAttribute('data-tk-profile') + path, {
      method: 'POST', headers: { 'Content-Type': 'application/x-www-form-urlencoded' }, body: body
    }).catch(function () {});
  }
  function csrfBody(extra) {
    return 'csrf=' + encodeURIComponent(csrf ? csrf.value : '') + extra;
  }
  items.forEach(function (item) {
    var shareBtn = item.querySelector('.tk-share');
    if (shareBtn && !shareBtn.dataset.fx210) {
      shareBtn.dataset.fx210 = '1';
      shareBtn.addEventListener('click', function (ev) {
        ev.stopPropagation();
        var url = location.origin + shareBtn.getAttribute('data-tk-share');
        var done = function () {
          var t = document.createElement('div');
          t.className = 'tk-share-toast'; t.textContent = 'Link copied';
          document.body.appendChild(t);
          setTimeout(function () { t.remove(); }, 1800);
        };
        if (navigator.share) {
          navigator.share({ title: 'TikTok', url: url }).catch(function () {});
        } else if (navigator.clipboard && navigator.clipboard.writeText) {
          navigator.clipboard.writeText(url).then(done).catch(done);
        } else {
          var ta = document.createElement('textarea');
          ta.value = url; document.body.appendChild(ta); ta.select();
          try { document.execCommand('copy'); } catch (e) {}
          ta.remove(); done();
        }
      });
    }
    var heart = item.querySelector('.tk-heart');
    if (heart) heart.addEventListener('click', function () {
      var liked = item.getAttribute('data-tk-liked') === '1';
      liked = !liked;
      item.setAttribute('data-tk-liked', liked ? '1' : '0');
      heart.classList.toggle('tk-liked', liked);
      var base = parseInt(item.getAttribute('data-tk-likes-raw') || '0', 10) || 0;
      var count = item.querySelector('.tk-likes-count');
      if (count) count.textContent = fmtCount(base + (liked ? 1 : 0));
      persistToggle(item, '/videos/' + item.getAttribute('data-tk-index') + '/liked',
        csrfBody('&liked=' + (liked ? '1' : '0') + '&repost=0'));
    });
    var bookmark = item.querySelector('.tk-bookmark');
    if (bookmark) bookmark.addEventListener('click', function () {
      var saved = item.getAttribute('data-tk-saved') === '1';
      saved = !saved;
      item.setAttribute('data-tk-saved', saved ? '1' : '0');
      bookmark.classList.toggle('tk-saved', saved);
      var base = parseInt(item.getAttribute('data-tk-saves-raw') || '0', 10) || 0;
      var count = item.querySelector('.tk-saves-count');
      if (count) count.textContent = fmtCount(base + (saved ? 1 : 0));
      persistToggle(item, '/videos/' + item.getAttribute('data-tk-index') + '/saved',
        csrfBody('&saved=' + (saved ? '1' : '0')));
    });
    var followBtn = item.querySelector('.tk-follow');
    if (followBtn) followBtn.addEventListener('click', function () {
      fetch('/friends/follow', {
        method: 'POST', headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
        body: csrfBody('&profile_id=' + item.getAttribute('data-tk-profile'))
      }).then(function (res) { return res.json(); }).then(function (data) {
        if (data && data.ok) {
          var row = item.querySelector('.tk-follow-row');
          if (row) row.remove();
          var plus = item.querySelector('.tk-rail-plus');
          if (plus) plus.remove();
          item.setAttribute('data-tk-followed', '1');
        }
      }).catch(function () {});
    });
    var notBtn = item.querySelector('.tk-not-interested');
    if (notBtn) notBtn.addEventListener('click', function () {
      fetch('/friends/not-interested', {
        method: 'POST', headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
        body: csrfBody('&profile_id=' + item.getAttribute('data-tk-profile'))
      }).then(function (res) { return res.json(); }).then(function (data) {
        if (data && data.ok) {
          var next = item.nextElementSibling;
          item.remove();
          items = items.filter(function (it) { return it !== item; });
          if (next && next.scrollIntoView) next.scrollIntoView();
        }
      }).catch(function () {});
    });
  });

  // fix26 (Steer 9): native aspect ratio. Real TikTok shows each
  // video/photo at its NATIVE aspect, full width; the leftover
  // vertical space is BLACK and the caption sits at the bottom of
  // the feed area. The media container is sized by aspect-ratio
  // (width / aspect) so a short video leaves a black band below it;
  // a video TALLER than the feed item is capped at full height by
  // max-height and cover-fills exactly like now. Photos centre
  // (black above and below) via the tk-item-photo class on the item.
  // fix51 (2026-12-08): "taller than the item" is judged against the
  // item's own aspect, not 9/16 — a 9:16 video on a 9:20.5 phone
  // leaves a ~110 CSS black band (two same-phone real shots prove
  // it), so only videos taller than the item cover-fill.
  // Fallback when the aspect is unknown: no aspect set, flex:1 fills
  // (the current 9:16 cover behaviour). The cover thumbnail is a
  // proportional resize (ThumbnailStore preserves aspect), so its
  // natural size is the video's aspect; the video's loadedmetadata
  // is authoritative and corrects it once the video loads.
  function applyAspect(item, w, h) {
    if (!w || !h || w <= 0 || h <= 0) return;
    var ar = w / h;
    // fix51 (2026-12-08): the video fills the screen ONLY when it is
    // TALLER than the feed item itself. A 9:16 video on the user's
    // 9:20.5 phone (item 393x812.5 CSS, aspect 0.484) is WIDER than the
    // item, so it leaves a black band below it — exactly like real
    // TikTok (two same-phone real shots: Noordin + jet-ski, both 9:16,
    // video ends ~736 CSS, band ~110 CSS, caption in the band). The
    // old ar <= 9/16 threshold treated 9:16 as "fills the screen"
    // (deploy #23, 15:21 shot) — true only on a 9:16 screen. Compare
    // against the item's own aspect, so any screen size is correct:
    // taller videos still cover-fill, 9:16 and wider get the band.
    var itemAr = item.clientWidth / item.clientHeight;
    var media = item.querySelector('.tk-item-media');
    if (!media) return;
    // fix113: landscape centres vertically (black above + below);
    // portrait keeps the established top + band-below behaviour.
    item.classList.toggle('tk-item-landscape', ar > 1);
    if (itemAr > 0 && ar <= itemAr) {
      // fix53 (2026-12-08): the video is TALLER than the item, so it
      // cover-fills (no band). The old code returned here WITHOUT
      // clearing a previously set aspectRatio — a 3:4 cover that sized
      // the media first left its band behind even after the video's
      // own metadata proved it taller (proven in the tree: a 720x1560
      // video kept its 486x648 cover's 524 CSS band at 393/412). Clear
      // the aspect so the media returns to flex:1 fill.
      media.style.aspectRatio = '';
      media.style.flex = '';
      media.style.maxHeight = '';
      media.style.width = '';
      delete item.dataset.tkAr;
      return;
    }
    media.style.aspectRatio = w + ' / ' + h;
    media.style.flex = 'none';
    media.style.maxHeight = '100%';
    media.style.width = '100%';
    item.dataset.tkAr = ar.toFixed(3);
  }

  // fix53 (2026-12-08): re-apply each item's sizing aspect after the
  // item height changes (Chrome URL-bar show/hide changes
  // visualViewport.height, so the taller-than-item decision in
  // applyAspect can flip). Reads the item aspect ONCE (all feed items
  // share one size) and only WRITES styles per item — no per-item
  // layout reads, so a URL-bar resize storm cannot jank the scroll.
  // dataset.tkW/tkH hold the dims that currently size the item
  // (stored dims, video metadata, or — last resort — the cover).
  function reapplyStoredAspects() {
    if (!items.length) return;
    var first = items[0];
    var iw = first.clientWidth, ih = first.clientHeight;
    if (!iw || !ih) return;
    var itemAr = iw / ih;
    for (var i = 0; i < items.length; i++) {
      var it = items[i];
      var rw = parseInt(it.dataset.tkW || '0', 10) || 0;
      var rh = parseInt(it.dataset.tkH || '0', 10) || 0;
      if (rw <= 0 || rh <= 0) continue;
      var media = it.querySelector('.tk-item-media');
      if (!media) continue;
      it.classList.toggle('tk-item-landscape', rw / rh > 1);
      if (rw / rh <= itemAr) {
        media.style.aspectRatio = '';
        media.style.flex = '';
        media.style.maxHeight = '';
        media.style.width = '';
        delete it.dataset.tkAr;
      } else {
        media.style.aspectRatio = rw + ' / ' + rh;
        media.style.flex = 'none';
        media.style.maxHeight = '100%';
        media.style.width = '100%';
        it.dataset.tkAr = (rw / rh).toFixed(3);
      }
    }
  }

  // Music marquee: scroll the title only when it overflows its line.
  items.forEach(function (item) {
    var title = item.querySelector('.tk-music-title');
    if (title && title.scrollWidth > title.clientWidth + 4) {
      title.textContent = title.textContent + '   •   ' + title.textContent;
      title.classList.add('tk-marquee');
    }
  });

  // The visible item autoplays; the rest stay paused.
  var observer = new IntersectionObserver(function (entries) {
    entries.forEach(function (entry) {
      if (entry.isIntersecting && entry.intersectionRatio >= 0.6) activate(entry.target);
    });
  }, { root: list, threshold: [0.6] });
  items.forEach(function (item) { observer.observe(item); });

  // fix54: prime the first two items at startup when their local
  // files are already known — the first frames buffer before the
  // observer even fires, so the first reel plays instantly.
  primeItem(items[0]);
  primeItem(items[1]);
  // fix137: observer callback ka wait nahi - pehli video foran active
  // (splash ke neeche hi muted play/buffer shuru ho jata hai).
  activate(items[0]);

  /* fix153: Home/Friends pull-to-refresh = sirf shuffle (neeche
     wali videos upar, upar wali beech/neeche), page reload nahi.
     Wahi 10 videos, order lazmi badle, local-ready pehli taake
     instant play; naya order session mein taake Friends wahi
     order dikhaye jo Home ne banaya. */
  window.__fxFeedShuffle = function () {
    if (!list.isConnected || items.length < 2) return false;
    var els = Array.prototype.slice.call(list.querySelectorAll('.tk-item'));
    if (els.length < 2) return false;
    var before = els.map(function (el) { return el.dataset.tkProfile + ':' + el.dataset.tkIndex; }).join(',');
    for (var tries = 0; tries < 12; tries++) {
      for (var i = els.length - 1; i > 0; i--) { var j = Math.floor(Math.random() * (i + 1)); var t = els[i]; els[i] = els[j]; els[j] = t; }
      if (els.map(function (el) { return el.dataset.tkProfile + ':' + el.dataset.tkIndex; }).join(',') !== before) break;
    }
    var readyAt = -1;
    for (var r = 0; r < els.length; r++) { if ((els[r].getAttribute('data-tk-local') || '') !== '') { readyAt = r; break; } }
    if (readyAt > 0) els = els.slice(readyAt).concat(els.slice(0, readyAt));
    // fix356: PTR/BFCache par bhi pehli video pichli pehli se alag.
    var prevFirst356 = [];
    try { prevFirst356 = JSON.parse(localStorage.getItem('fx355-prev-first') || '[]'); } catch (e) {}
    try { var pf356s = JSON.parse(sessionStorage.getItem('fx355-prev-first') || '[]'); if (Array.isArray(pf356s)) prevFirst356 = (Array.isArray(prevFirst356) ? prevFirst356 : []).concat(pf356s); } catch (e) {}
    if (!Array.isArray(prevFirst356)) prevFirst356 = [];
    var key356 = function (el) { return el.dataset.tkVid ? 'v:' + el.dataset.tkVid : el.dataset.tkProfile + ':' + el.dataset.tkIndex; };
    var alt356 = function (el) { return el.dataset.tkProfile + ':' + el.dataset.tkIndex; };
    var isPrev356 = function (el) { return prevFirst356.indexOf(key356(el)) !== -1 || prevFirst356.indexOf(alt356(el)) !== -1; };
    if (prevFirst356.length && isPrev356(els[0])) {
      var sw356 = -1;
      for (var q3 = 1; q3 < els.length; q3++) {
        if (isPrev356(els[q3])) continue;
        if ((els[q3].getAttribute('data-tk-local') || '') !== '') { sw356 = q3; break; }
        if (sw356 < 0) sw356 = q3;
      }
      if (sw356 < 0) { for (var q4 = 1; q4 < els.length; q4++) { if (!isPrev356(els[q4])) { sw356 = q4; break; } } }
      if (sw356 > 0) { var tmp356 = els[0]; els[0] = els[sw356]; els[sw356] = tmp356; }
    }
    els.forEach(function (el) { list.appendChild(el); });
    items = els;
    try { sessionStorage.setItem('fx142-feed-order', JSON.stringify(els.map(function (el) { return el.dataset.tkProfile + ':' + el.dataset.tkIndex; }))); sessionStorage.setItem('fx355-open-order', JSON.stringify(els.map(function (el) { return el.dataset.tkVid ? 'v:' + el.dataset.tkVid : el.dataset.tkProfile + ':' + el.dataset.tkIndex; }))); (function () { var out = []; els.slice(0, 3).forEach(function (el) { var k = el.dataset.tkVid ? 'v:' + el.dataset.tkVid : el.dataset.tkProfile + ':' + el.dataset.tkIndex; out.push(k); var a = el.dataset.tkProfile + ':' + el.dataset.tkIndex; if (a !== k) out.push(a); }); var pf = JSON.stringify(out); localStorage.setItem('fx355-prev-first', pf); sessionStorage.setItem('fx355-prev-first', pf); document.cookie = 'fx357_prev_first=' + encodeURIComponent(pf) + '; path=/; max-age=2592000; samesite=Lax'; })(); } catch (e) {}
    list.scrollTop = 0;
    if (active && active !== els[0]) { var av = videoOf(active); if (av) av.pause(); active = null; }
    primeItem(els[0]); primeItem(els[1]);
    activate(els[0]);
    return true;
  };

  // fix356: BFCache se Home wapas (app reopen/back) — feed script
  // dobara nahi chalta, is liye pageshow persisted par reshuffle,
  // pehli video lazmi change. Friends/pin par nahi.
  window.addEventListener('pageshow', function (e) {
    if (!e.persisted || !list.isConnected) return;
    if (!window.__fx357IsHome || /[?&]pin=\d+:\d+/.test(location.search || '')) return; // fix357 root '/' bhi Home
    window.__fxFeedShuffle();
  });

  // h10: pause the active video when the page hides (tab switch /
  // lock screen); the observer resumes it on return.
  // fix130: minimize/reopen — video wahin se auto-play, black
  // screen/pause button na aaye. Hide par was-playing yaad rakho
  // (user-paused video paused hi rahe), show/pageshow/focus par
  // same currentTime se resume, triangle chhupao, opacity restore.
  var fx130WasPlaying = false;
  function fx130Resume() {
    if (!fx130WasPlaying || !active || !active.isConnected || document.hidden) return; // fix197
    var v = videoOf(active); if (!v) return;
    var b = playBtnOf(active); if (b) b.hidden = true;
    v.style.opacity = '';
    if (v.paused && !v.ended) safePlay(v);
  }
  document.addEventListener('visibilitychange', function () {
    if (document.hidden && active && active.isConnected) { // fix197
      var v = videoOf(active);
      fx130WasPlaying = !!(v && !v.paused && !v.ended);
      if (v) v.pause();
      var b = playBtnOf(active); if (b && fx130WasPlaying) b.hidden = true;
    } else if (!document.hidden) fx130Resume();
  });
  window.addEventListener('pageshow', fx130Resume);
  window.addEventListener('focus', fx130Resume);

  document.addEventListener('keydown', function (ev) {
    if (ev.key !== 'ArrowUp' && ev.key !== 'ArrowDown') return;
    if (!active) return;
    ev.preventDefault();
    var i = items.indexOf(active);
    var next = ev.key === 'ArrowUp' ? items[i + 1] : items[i - 1];
    if (next) next.scrollIntoView({ behavior: 'smooth', block: 'start' });
  });
})();
</script>
