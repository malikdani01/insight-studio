<?php
// Step 9 — Inbox chat (spec §4). No bottom nav: the input bar replaces
// it (camera circle left, "Message…" field, gallery, sticker, black +
// circle right — the + submits). Header: back ‹ + avatar + bold name +
// "⋯" (inert — it opens the share sheet, a separate round, like the
// player's ⋯). Messages render by kind: date separators, dashed
// unavailable-post bubbles, the shared-video card (~172×244 CSS px
// with a white ▶ that plays the video inline), grey system lines with
// blue link substrings, the "It's been a while. Say hi! ✕" nudge
// (dismissible), the "Hi~" ghost sticker suggestion, incoming grey
// bubbles, and outgoing bubbles — right-aligned neutral bubbles (a
// builder's choice: no outgoing bubble appears in the recording).
// HONESTY: the thread is DEMO content (InboxService) — never real
// fetched DMs (real TikTok DMs cannot be fetched by any API).
$chat = $chat ?? [];
$messages = $messages ?? [];
$r = $chat;
$systemText = function (string $text, string $link = ''): string {
    if ($link !== '' && strpos($text, $link) !== false) {
        $parts = explode($link, $text, 2);
        return e($parts[0]) . '<span class="tk-sys-link">' . e($link) . '</span>' . e($parts[1]);
    }
    return e($text);
};
?>
<div class="tk-chat">
  <header class="tk-chat-head">
    <a class="tk-chat-back" href="/inbox" aria-label="Back to Inbox">‹</a>
    <span class="tk-chat-avatar"><?php include APP_ROOT . '/views/feed/_avatar.php'; ?></span>
    <b class="tk-chat-name"><?= e((string)($chat['name'] ?? '')) ?></b>
    <button type="button" class="tk-chat-more" aria-label="More options">⋯</button>
  </header>
  <div class="tk-chat-body" id="tk-chat-body">
    <?php foreach ($messages as $m): ?>
      <?php $kind = (string)($m['kind'] ?? ''); ?>
      <?php if ($kind === 'date'): ?>
        <p class="tk-msg-date"><?= e((string)($m['text'] ?? '')) ?></p>
      <?php elseif ($kind === 'system'): ?>
        <p class="tk-msg-system"><?= $systemText((string)($m['text'] ?? ''), (string)($m['link'] ?? '')) ?></p>
      <?php elseif ($kind === 'nudge'): ?>
        <p class="tk-msg-nudge"><span><?= e((string)($m['text'] ?? '')) ?></span><button type="button" class="tk-nudge-x" aria-label="Dismiss">✕</button></p>
      <?php elseif ($kind === 'sticker_suggestion'): ?>
        <p class="tk-msg-sticker-sugg"><span class="tk-sticker-ghost"><svg viewBox="0 0 60 66" aria-hidden="true"><path d="M30 4C15 4 6 15 6 29v24c0 3 3 4.5 5 2.5 1.5-1.5 2.5-3.5 4.5-3.5s3 2 4.5 3.5c2 2 4.5 2 6.5 0 1.5-1.5 2.5-3.5 4.5-3.5s3 2 4.5 3.5c2 2 4.5 2 6.5 0 1.5-1.5 2.5-3.5 4.5-3.5s3 2 4.5 3.5c2 2 5 .5 5-2.5V29C54 15 45 4 30 4z" fill="#fff" stroke="#d9d9d9" stroke-width="1.5"/><circle cx="21" cy="28" r="3" fill="#111"/><circle cx="39" cy="28" r="3" fill="#111"/></svg></span><span class="tk-sticker-hi"><?= e((string)($m['text'] ?? '')) ?></span></p>
      <?php elseif ($kind === 'unavailable_post'): ?>
        <div class="tk-msg-unavail">
          <span class="tk-unavail-icon"><svg viewBox="0 0 24 24" fill="none" stroke="#8a8a8a" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><rect x="2.5" y="6" width="19" height="12" rx="2"/><path d="M2.5 10l7 4-7 4M21.5 10l-7 4 7 4"/><path d="M4 4l16 16"/></svg></span>
          <p>This post by <span class="tk-sys-link"><?= e((string)($m['author'] ?? '')) ?></span> is unavailable.</p>
          <?php if (!empty($m['avatar'])): ?><span class="tk-unavail-avatar"></span><?php endif; ?>
        </div>
      <?php elseif ($kind === 'shared_video'): ?>
        <?php $playUrls = is_array($m['play_urls'] ?? null) ? $m['play_urls'] : []; ?>
        <div class="tk-msg-shared" data-tk-play="<?= e(json_encode($playUrls)) ?>" data-tk-local="<?= e((string)($m['local_path'] ?? '')) ?>">
          <div class="tk-shared-media">
            <?php if (!empty($m['cover'])): ?><img src="<?= e((string)$m['cover']) ?>" alt="" loading="lazy"><?php endif; ?>
            <video class="tk-shared-video" playsinline preload="none"></video>
            <button type="button" class="tk-shared-play" aria-label="Play shared video"><svg viewBox="0 0 28 34" aria-hidden="true"><path d="M2 2 L26 17 L2 32 Z"/></svg></button>
          </div>
          <p class="tk-shared-caption"><?= e((string)($m['caption'] ?? '')) ?></p>
        </div>
      <?php elseif ($kind === 'sticker'): ?>
        <div class="tk-msg-sticker"><span class="tk-sticker-tile"><svg viewBox="0 0 40 40" aria-hidden="true"><circle cx="20" cy="20" r="16" fill="#ffd93b"/><circle cx="14" cy="17" r="2.4" fill="#111"/><circle cx="26" cy="17" r="2.4" fill="#111"/><path d="M13 25c2 3 4.5 4.5 7 4.5s5-1.5 7-4.5" fill="none" stroke="#111" stroke-width="2" stroke-linecap="round"/></svg></span></div>
      <?php elseif ($kind === 'out'): ?>
        <div class="tk-msg-out"><p><?= e((string)($m['text'] ?? '')) ?></p></div>
      <?php else: ?>
        <div class="tk-msg-in"><p><?= e((string)($m['text'] ?? '')) ?></p></div>
      <?php endif; ?>
    <?php endforeach; ?>
  </div>
  <form class="tk-chat-input" method="post" action="/inbox/<?= (int)($chat['id'] ?? 0) ?>/send">
    <input type="hidden" name="csrf" value="<?= e(Csrf::token()) ?>">
    <button type="button" class="tk-input-camera" aria-label="Camera"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M4 8h3l2-2.5h6L17 8h3a1 1 0 0 1 1 1v10a1 1 0 0 1-1 1H4a1 1 0 0 1-1-1V9a1 1 0 0 1 1-1z"/><circle cx="12" cy="13.5" r="3.5"/></svg></button>
    <input type="text" name="message" class="tk-input-field" placeholder="Message…" maxlength="500" autocomplete="off" required>
    <span class="tk-input-gallery" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="4" width="18" height="16" rx="2"/><circle cx="9" cy="10" r="1.6"/><path d="M3 17l5-4.5 4 3.5 4-3.5 5 4.5"/></svg></span>
    <span class="tk-input-sticker" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="9"/><circle cx="9" cy="10" r="1.2" fill="currentColor" stroke="none"/><circle cx="15" cy="10" r="1.2" fill="currentColor" stroke="none"/><path d="M8.5 15c1 1.6 2.2 2.4 3.5 2.4s2.5-.8 3.5-2.4"/></svg></span>
    <button type="submit" class="tk-input-send" aria-label="Send message">+</button>
  </form>
</div>
<script>
/* Step 9 chat: the nudge dismisses; the shared-video card plays its
   video inline (CDN URLs first, then the local path); the input bar
   keeps the newest message in view. */
(function () {
  var body = document.getElementById('tk-chat-body');
  if (body) body.scrollTop = body.scrollHeight;
  document.querySelectorAll('.tk-nudge-x').forEach(function (btn) {
    btn.addEventListener('click', function () {
      var row = btn.closest('.tk-msg-nudge');
      if (row) row.remove();
    });
  });
  document.querySelectorAll('.tk-msg-shared').forEach(function (card) {
    var video = card.querySelector('.tk-shared-video');
    var play = card.querySelector('.tk-shared-play');
    if (!video || !play) return;
    var urls;
    try { urls = JSON.parse(card.getAttribute('data-tk-play') || '[]'); } catch (e) { urls = []; }
    var local = card.getAttribute('data-tk-local') || '';
    if (local !== '') urls.push(local);
    var idx = 0, tried = false;
    video.addEventListener('error', function () {
      if (idx < urls.length) { video.src = urls[idx++]; video.load(); }
    });
    video.addEventListener('playing', function () { play.hidden = true; });
    video.addEventListener('pause', function () { if (!video.ended) play.hidden = false; });
    video.addEventListener('click', function () {
      if (video.paused) { video.play(); } else { video.pause(); }
    });
    play.addEventListener('click', function () {
      if (!tried && idx < urls.length) {
        tried = true;
        video.src = urls[idx++];
        video.load();
      }
      video.play();
    });
  });
})();
</script>
