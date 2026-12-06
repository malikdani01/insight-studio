<?php
// Step 9 — Inbox list (spec §3). White page, vertically scrolling list.
// Header: add-friends icon left, "Inbox" title + grey dropdown pill
// (dot + ▾), search right. "Create" story row (own avatar + cyan +;
// the "Whisper, whisper" bubble is a transient TikTok tip — NOT built).
// Rows: avatar Ø ~59 CSS px, name semibold, grey preview ending in
// " · {time}"; right side is a red count pill (caps "99+"), a grey
// camera icon, a red dot, or a chevron. Unread follow rows have a
// light-grey background; red-pill rows do not. Opening a chat clears
// its badge; back returns to the exact same scroll position
// (sessionStorage). HONESTY: this roster is DEMO content that
// re-randomizes on every profile fetch (InboxService) — never real
// fetched DMs (real TikTok DMs cannot be fetched by any API).
$rows = $rows ?? [];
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
    <button type="button" class="tk-top-search tk-top-search-dark" aria-label="Search"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><circle cx="10.5" cy="10.5" r="6.5"/><path d="M15.5 15.5L21 21"/></svg></button>
  </header>
  <div class="tk-create-row">
    <span class="tk-create-avatar"><?php if ($ownAvatar !== ''): ?><img src="<?= e($ownAvatar) ?>" alt="" loading="lazy"><?php else: ?><svg viewBox="0 0 24 24" fill="#fff" aria-hidden="true"><circle cx="12" cy="8" r="3.6"/><path d="M5 20c.7-3.6 3.6-5.5 7-5.5s6.3 1.9 7 5.5v.5H5v-.5z"/></svg><?php endif; ?><span class="tk-create-plus">+</span></span>
    <span class="tk-create-label">Create</span>
  </div>
  <div class="tk-inbox-list" id="tk-inbox-list">
    <?php if ($rows === []): ?>
      <p class="tk-inbox-empty">No chats yet — fetch a profile and the Inbox roster will be built.</p>
    <?php else: ?>
      <?php foreach ($rows as $r): ?>
        <?php
        $isChat = in_array($r['row_kind'] ?? '', ['chat', 'group'], true);
        $grey = ($r['row_kind'] ?? '') === 'follow' && (int)($r['unread'] ?? 0) > 0;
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
          <a class="tk-row<?= $grey ? ' tk-row-grey' : '' ?>" href="/inbox/<?= (int)$r['id'] ?>"><?= $inner ?></a>
        <?php else: ?>
          <span class="tk-row<?= $grey ? ' tk-row-grey' : '' ?>"><?= $inner ?></span>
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
})();
</script>
