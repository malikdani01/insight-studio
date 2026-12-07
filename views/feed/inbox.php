<?php
// Step 9 — Inbox list (spec §3). White page, vertically scrolling list.
// Header: add-friends icon left, "Inbox" title CENTRED + grey dropdown
// pill (dot + ▾), search right. "Create" story row is VERTICAL (own
// avatar Ø 78 + cyan + above, "Create" label below) with a ROTATING
// transient tip bubble above it (TikTok tips, never a fixed label).
// "Chat with contacts" row follows Create: green phone-in-chat circle
// + label + pink Find button opening a sheet of the system's REAL
// fetched profiles (never invented contacts); tapping one opens that
// profile's chat. Rows: avatar Ø 56, name semibold, grey preview
// ending in " · {time}"; right side is a red count pill (caps "99+"),
// a grey camera icon, a red dot, or a chevron. Rows are WHITE — the
// old grey unread-follow background is gone (real is white at every
// measured point). Opening a chat clears its badge; back returns to
// the exact same scroll position (sessionStorage). HONESTY: this
// roster is DEMO content that re-randomizes on every profile fetch
// (InboxService) — never real fetched DMs (real TikTok DMs cannot be
// fetched by any API).
$rows = $rows ?? [];
$contacts = $contacts ?? [];
$ownAvatar = $ownAvatar ?? '';
$renderAvatar = function (array $r): string {
    ob_start();
    include APP_ROOT . '/views/feed/_avatar.php';
    return (string)ob_get_clean();
};
?>
<div class="tk-inbox">
  <header class="tk-inbox-head">
    <span class="tk-add-friends" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><circle cx="10" cy="8" r="3.4"/><path d="M3.5 19.5c.6-3.2 3.2-5 6.5-5s5.9 1.8 6.5 5"/><path d="M18.5 8.5v5M16 11h5"/></svg></span>
    <h1>Inbox <span class="tk-inbox-filter" aria-hidden="true"><span class="tk-inbox-dot"></span>▾</span></h1>
    <button type="button" class="tk-top-search tk-top-search-dark" aria-label="Search"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><circle cx="10.5" cy="10.5" r="6.7"/><path d="M15.5 15.5L20.4 20.4"/></svg></button>
  </header>
  <div class="tk-create-row">
    <span class="tk-create-tip" id="tk-create-tip" aria-hidden="true">Coffee or tea?</span>
    <span class="tk-create-avatar"><?php if ($ownAvatar !== ''): ?><img src="<?= e($ownAvatar) ?>" alt="" loading="lazy"><?php else: ?><svg viewBox="0 0 24 24" fill="#fff" aria-hidden="true"><circle cx="12" cy="8" r="3.6"/><path d="M5 20c.7-3.6 3.6-5.5 7-5.5s6.3 1.9 7 5.5v.5H5v-.5z"/></svg><?php endif; ?><span class="tk-create-plus">+</span></span>
    <span class="tk-create-label">Create</span>
  </div>
  <div class="tk-inbox-banner" id="tk-inbox-banner">
    <span class="tk-inbox-banner-icon" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none" stroke="#fff" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><circle cx="9" cy="8" r="3.2"/><path d="M3.5 19c.6-3 3-4.8 5.5-4.8s4.9 1.8 5.5 4.8"/><circle cx="17" cy="9" r="2.6"/><path d="M15.5 14.6c2.3.3 4.2 1.9 4.7 4.4"/></svg></span>
    <span class="tk-inbox-banner-text">New followers has moved.<br>Find it in Activity</span>
    <button type="button" class="tk-inbox-banner-x" id="tk-inbox-banner-x" aria-label="Dismiss">✕</button>
  </div>
  <div class="tk-chat-contacts-row">
    <span class="tk-chat-contacts-icon" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none" stroke="#fff" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M21 11.5a8.5 8.5 0 0 1-12.4 7.5L3 21l2-5.6A8.5 8.5 0 1 1 21 11.5z"/><path d="M8.5 10.5h.01M12 10.5h.01M15.5 10.5h.01"/></svg></span>
    <span class="tk-chat-contacts-label">Chat with contacts</span>
    <button type="button" class="tk-chat-contacts-find" id="tk-contacts-find">Find</button>
  </div>
  <div class="tk-contacts-sheet" id="tk-contacts-sheet" hidden>
    <div class="tk-contacts-backdrop" id="tk-contacts-backdrop"></div>
    <div class="tk-contacts-panel" role="dialog" aria-label="Chat with contacts">
      <div class="tk-contacts-head"><span>Chat with contacts</span><button type="button" class="tk-contacts-close" id="tk-contacts-close" aria-label="Close">✕</button></div>
      <?php if ($contacts === []): ?>
        <p class="tk-contacts-empty">No contacts yet — fetch a profile first.</p>
      <?php else: ?>
        <?php foreach ($contacts as $c): ?>
          <a class="tk-contacts-item" href="<?= $c['chat_id'] !== null ? '/inbox/' . (int)$c['chat_id'] : '/profiles/' . (int)$c['id'] ?>">
            <span class="tk-contacts-av"><?php if (($c['avatar'] ?? '') !== ''): ?><img src="<?= e((string)$c['avatar']) ?>" alt="" loading="lazy"><?php else: ?><svg viewBox="0 0 24 24" fill="#fff" aria-hidden="true"><circle cx="12" cy="8" r="3.6"/><path d="M5 20c.7-3.6 3.6-5.5 7-5.5s6.3 1.9 7 5.5v.5H5v-.5z"/></svg><?php endif; ?></span>
            <span class="tk-contacts-text"><span class="tk-contacts-name"><?= e((string)$c['name']) ?></span><span class="tk-contacts-user">@<?= e((string)$c['username']) ?></span></span>
          </a>
        <?php endforeach; ?>
      <?php endif; ?>
    </div>
  </div>
  <div class="tk-inbox-list" id="tk-inbox-list">
    <?php if ($rows === []): ?>
      <p class="tk-inbox-empty">No chats yet — fetch a profile and the Inbox roster will be built.</p>
    <?php else: ?>
      <?php foreach ($rows as $r): ?>
        <?php
        $isChat = in_array($r['row_kind'] ?? '', ['chat', 'group'], true);
        // s9corr: rows are WHITE — the old grey unread-follow
        // background is gone (real Inbox is white at every measured
        // point); the "16" pill alone marks the follow row unread.
        $preview = (string)($r['preview'] ?? '');
        if (($r['time'] ?? '') !== '') $preview .= ' · ' . (string)$r['time'];
        if (!empty($r['muted'])) $preview .= ' 🔕';
        $right = '';
        switch ($r['right_kind'] ?? 'none') {
            case 'pill':
                $label = InboxService::unreadLabel((int)($r['unread'] ?? 0));
                if ($label !== '') $right = '<span class="tk-unread-pill">' . e($label) . '</span>';
                break;
            case 'camera':
                $right = '<svg class="tk-row-camera" viewBox="0 0 24 24" fill="none" stroke="#8a8a8a" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M4 8h3l2-2.5h6L17 8h3a1 1 0 0 1 1 1v10a1 1 0 0 1-1 1H4a1 1 0 0 1-1-1V9a1 1 0 0 1 1-1z"/><circle cx="12" cy="13.5" r="3.5"/></svg>';
                break;
            case 'dot':
                $right = '<span class="tk-unread-dot"></span>';
                break;
            case 'chevron':
                $right = '<span class="tk-row-chevron">›</span>';
                break;
        }
        $inner = '<span class="tk-row-av">' . $renderAvatar($r) . '</span>'
            . '<span class="tk-row-text"><span class="tk-row-name">' . e((string)($r['name'] ?? '')) . (!empty($r['pinned']) ? ' <span class="tk-pin" title="Pinned">📌</span>' : '') . '</span>'
            . '<span class="tk-row-preview">' . e($preview) . '</span></span>'
            . '<span class="tk-row-right">' . $right . '</span>';
        ?>
        <?php if ($isChat): ?>
          <a class="tk-row" href="/inbox/<?= (int)$r['id'] ?>"><?= $inner ?></a>
        <?php else: ?>
          <span class="tk-row"><?= $inner ?></span>
        <?php endif; ?>
      <?php endforeach; ?>
    <?php endif; ?>
  </div>
  <?php $navActive = 'inbox'; $navDark = false; $profileId = $profileId ?? null; /* navfix: Profile link target — /profiles/{id} when set, fetch form when no profile exists yet */ include APP_ROOT . '/views/feed/_nav.php'; ?>
</div>
<script>
/* Step 9 Inbox — back from a chat restores the exact list scroll
   position (spec §3.3): the position is saved before leaving and
   restored on load. */
(function () {
  var list = document.getElementById('tk-inbox-list');
  var saved = null;
  try { saved = sessionStorage.getItem('tk-inbox-scroll'); } catch (e) {}
  if (saved !== null) {
    var y = parseInt(saved, 10);
    if (!isNaN(y)) window.scrollTo(0, y);
    try { sessionStorage.removeItem('tk-inbox-scroll'); } catch (e) {}
  }
  if (list) list.addEventListener('click', function (ev) {
    var a = ev.target.closest ? ev.target.closest('a.tk-row') : null;
    if (!a) return;
    try { sessionStorage.setItem('tk-inbox-scroll', String(window.scrollY)); } catch (e) {}
  });
  // s9corr: the Create tip bubble ROTATES through TikTok's transient
  // tips (never a fixed label) — a new tip every 4 seconds.
  var tips = ['Coffee or tea?', 'Whisper, whisper', "What's good?", 'On your mind...'];
  var tipEl = document.getElementById('tk-create-tip');
  if (tipEl) {
    var tipIdx = 0;
    setInterval(function () {
      tipIdx = (tipIdx + 1) % tips.length;
      tipEl.textContent = tips[tipIdx];
    }, 4000);
  }
  // fivepage: the "New followers has moved" banner is dismissible and
  // stays dismissed (localStorage) once the user closes it.
  var banner = document.getElementById('tk-inbox-banner');
  var bannerX = document.getElementById('tk-inbox-banner-x');
  try { if (localStorage.getItem('tk-inbox-banner-dismissed') === '1' && banner) banner.style.display = 'none'; } catch (e) {}
  if (bannerX && banner) bannerX.addEventListener('click', function () {
    banner.style.display = 'none';
    try { localStorage.setItem('tk-inbox-banner-dismissed', '1'); } catch (e) {}
  });
  // s9corr: the Find sheet (real fetched profiles only).
  var sheet = document.getElementById('tk-contacts-sheet');
  var findBtn = document.getElementById('tk-contacts-find');
  var closeBtn = document.getElementById('tk-contacts-close');
  var backdrop = document.getElementById('tk-contacts-backdrop');
  function closeSheet() { if (sheet) sheet.hidden = true; }
  if (findBtn && sheet) findBtn.addEventListener('click', function () { sheet.hidden = false; });
  if (closeBtn) closeBtn.addEventListener('click', closeSheet);
  if (backdrop) backdrop.addEventListener('click', closeSheet);
})();
</script>
