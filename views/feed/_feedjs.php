<?php // Step 9 — feed player JS (shared by Home + Friends). ?>
<script>
/* Step 9 feed player: vertical swipe feed, autoplay the visible item.
   - IntersectionObserver (60% visible) picks the active item: the
     previous video pauses + its src is cleared, the new one plays.
   - Sources: stored CDN play URLs first (they expire — on error the
     next candidate is tried), then the on-demand download
     (/profiles/{id}/videos/{i}/download, the p9corr route) via the
     "Tap to load video" button. A blurred cover shows until the video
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
   - Keyboard: ArrowUp/ArrowDown = previous/next video. */
(function () {
  var list = document.getElementById('tk-feed-list');
  if (!list) return;
  var csrf = document.getElementById('tk-csrf');
  var items = Array.prototype.slice.call(list.querySelectorAll('.tk-item'));
  if (items.length === 0) return;

  // navfix (2026-12-07): anchor the feed to the VISIBLE viewport.
  // Chrome Android's dynamic toolbar makes 100dvh unreliable — on the
  // user's phone the 100dvh column resolved taller than the visible
  // viewport, so the (then static) nav sat below the fold and the feed
  // filled the whole screen, while the fixed nav on Inbox/profile
  // showed. The nav is now position:fixed (CSS); this sizes the
  // column + list from visualViewport.height — the toolbar-aware
  // ground truth — minus the nav's measured height, so each item is
  // exactly visible-height − nav and the caption, progress bar and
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
  }
  syncFeedHeight();
  window.addEventListener('resize', syncFeedHeight);
  window.addEventListener('orientationchange', syncFeedHeight);
  if (window.visualViewport) window.visualViewport.addEventListener('resize', syncFeedHeight);
  var active = null, loopTimer = null, looping = false;

  function fmtCount(v) {
    v = Math.round(Number(v) || 0);
    if (v >= 1000000) { var m = v / 1000000; return (m % 1 === 0 ? String(m) : String(Math.round(m * 10) / 10)) + 'M'; }
    if (v >= 10000) { var k = v / 1000; return (k % 1 === 0 ? String(k) : String(Math.round(k * 10) / 10)) + 'K'; }
    return String(v).replace(/\B(?=(?:\d{3})+(?!\d))/g, ',');
  }
  function videoOf(item) { return item.querySelector('.tk-video'); }
  function playBtnOf(item) { return item.querySelector('.tk-play'); }
  function spinnerOf(item) { return item.querySelector('.tk-spinner'); }
  function loadBtnOf(item) { return item.querySelector('.tk-load'); }
  function statusOf(item) { return item.querySelector('.tk-status'); }
  function coverOf(item) { return item.querySelector('.tk-cover-blur'); }
  function showStatus(item, msg) { var s = statusOf(item); if (s) { s.textContent = msg; s.hidden = false; } }
  function hideStatus(item) { var s = statusOf(item); if (s) s.hidden = true; }
  function safePlay(video) { try { var pr = video.play(); if (pr && pr.catch) pr.catch(function () {}); } catch (e) {} }

  function tryDownload(item, done) {
    // s9corr: the on-demand download as a named function so the
    // player can trigger it automatically (once, active item only)
    // when every CDN candidate fails — the "Tap to load video" pill
    // is then only the fallback when even the download fails. The
    // active-guard stops a late response from touching an item the
    // user already swiped away from.
    var video = videoOf(item);
    showStatus(item, 'Loading video…');
    var body = 'csrf=' + encodeURIComponent(csrf ? csrf.value : '');
    fetch('/profiles/' + item.getAttribute('data-tk-profile') + '/videos/' + item.getAttribute('data-tk-index') + '/download', {
      method: 'POST', headers: { 'Content-Type': 'application/x-www-form-urlencoded' }, body: body
    }).then(function (res) { return res.json(); }).then(function (data) {
      if (active !== item) { if (done) done(true); return; }
      if (data && data.ok && data.url) { video.src = data.url; video.load(); safePlay(video); hideStatus(item); if (done) done(true); }
      else { showStatus(item, 'Could not load this video.'); if (done) done(false); }
    }).catch(function () {
      if (active !== item) { if (done) done(true); return; }
      showStatus(item, 'Could not load this video.'); if (done) done(false);
    });
  }
  function showLoadFallback(item) {
    var loadBtn = loadBtnOf(item);
    if (loadBtn) loadBtn.hidden = false;
    showStatus(item, 'This video needs a moment to load.');
  }

  function tryUrls(item) {
    var urls;
    try { urls = JSON.parse(item.getAttribute('data-tk-play') || '[]'); } catch (e) { urls = []; }
    if (!Array.isArray(urls)) urls = [];
    var local = item.getAttribute('data-tk-local') || '';
    if (local !== '') urls.push(local);
    var video = videoOf(item);
    var idx = 0;
    var loadBtn = loadBtnOf(item);
    function next() {
      if (idx >= urls.length) {
        // s9corr: CDN exhausted — try the on-demand download ONCE
        // (tryUrls runs from activate(), so only the visible item
        // can trigger it — never all 25), and show the pill only if
        // that fails too.
        if (!item.dataset.tkAutoDl) {
          item.dataset.tkAutoDl = '1';
          if (loadBtn) loadBtn.hidden = true;
          tryDownload(item, function (ok) { if (!ok) showLoadFallback(item); });
        } else {
          showLoadFallback(item);
        }
        return;
      }
      video.src = urls[idx++];
      video.load();
    }
    video.onerror = function () { next(); };
    if (urls.length > 0) { next(); safePlay(video); }
    else {
      video.pause(); video.removeAttribute('src'); video.load();
      // s9corr: no CDN URLs at all — same secondary path as above.
      if (!item.dataset.tkAutoDl) {
        item.dataset.tkAutoDl = '1';
        tryDownload(item, function (ok) { if (!ok) showLoadFallback(item); });
      } else {
        showLoadFallback(item);
      }
    }
  }

  function activate(item) {
    if (active === item) return;
    if (active) {
      var av = videoOf(active);
      av.pause(); av.removeAttribute('src'); av.load();
      var ab = playBtnOf(active); if (ab) ab.hidden = true;
      var as = spinnerOf(active); if (as) as.hidden = true;
      var al = loadBtnOf(active); if (al) al.hidden = true;
      hideStatus(active);
    }
    if (loopTimer) { clearTimeout(loopTimer); loopTimer = null; }
    looping = false;
    active = item;
    var video = videoOf(item);
    video.style.opacity = '';
    var loadBtn = loadBtnOf(item);
    if (loadBtn) loadBtn.hidden = true;
    hideStatus(item);
    tryUrls(item);
  }

  items.forEach(function (item) {
    var video = videoOf(item);
    var playBtn = playBtnOf(item);
    var spinner = spinnerOf(item);
    var cover = coverOf(item);
    video.addEventListener('waiting', function () { if (!looping) spinner.hidden = false; });
    video.addEventListener('playing', function () { spinner.hidden = true; looping = false; if (cover) cover.classList.add('tk-cover-hidden'); });
    video.addEventListener('canplay', function () { spinner.hidden = true; if (cover) cover.classList.add('tk-cover-hidden'); });
    video.addEventListener('timeupdate', function () {
      if (!video.duration) return;
      var pct = Math.max(0, Math.min(100, video.currentTime / video.duration * 100));
      var fill = item.querySelector('.tk-progress-fill');
      var knob = item.querySelector('.tk-progress-knob');
      if (fill) fill.style.width = pct + '%';
      if (knob) knob.style.left = pct + '%';
    });
    video.addEventListener('play', function () { playBtn.hidden = true; });
    video.addEventListener('pause', function () { if (!video.ended) playBtn.hidden = false; });
    video.addEventListener('ended', function () {
      if (looping) return;
      looping = true; playBtn.hidden = true; spinner.hidden = true;
      video.style.opacity = '0';
      loopTimer = setTimeout(function () {
        loopTimer = null;
        video.currentTime = 0;
        video.style.opacity = '';
        safePlay(video);
      }, 700);
    });
    video.addEventListener('click', function () {
      if (video.paused) { safePlay(video); } else { video.pause(); }
    });
    if (playBtn) playBtn.addEventListener('click', function (ev) {
      ev.stopPropagation();
      if (video.paused) { safePlay(video); } else { video.pause(); }
    });
    var loadBtn = loadBtnOf(item);
    if (loadBtn) loadBtn.addEventListener('click', function () {
      // s9corr: manual tap reuses the same download (the pill is the
      // retry affordance when the automatic attempt failed).
      loadBtn.hidden = true;
      tryDownload(item, function (ok) { if (!ok && loadBtn) loadBtn.hidden = false; });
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
