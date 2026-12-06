<?php
// Step 9 — shared TikTok bottom nav (Home / Friends / + / Inbox / Profile).
// One component on every Step 9 page + the profile page; only the active
// item and the centre-button style change with the page background
// (spec §0): outline arcs (cyan/pink) on DARK feed pages, black rounded
// square on LIGHT pages (Inbox/profile). Inbox badge is the real unread
// total ("99+" when the Activity hub is 99+), never hardcoded.
// Variables (all optional): $navActive ('home'|'friends'|'inbox'|'profile'),
// $navDark (bool), $profileId (int|null — Profile link target; null =
// the profile-fetch form), $unreadBadge (string, '' = none),
// $navStatic (bool — feed pages: the nav is a flex child of the 100dvh
// column instead of fixed to the viewport bottom).
$navActive = $navActive ?? 'home';
$navDark = !empty($navDark);
$profileId = $profileId ?? null;
$unreadBadge = (string)($unreadBadge ?? '');
$navStatic = !empty($navStatic);
$profileHref = $profileId !== null ? '/profiles/' . (int)$profileId : '/boards/new?tab=profile';
$navItem = function (string $key, string $href, string $label, string $icon) use ($navActive): string {
    $on = $navActive === $key ? ' on' : '';
    return '<a class="tk-nav-item' . $on . '" href="' . e($href) . '">' . $icon . '<span>' . e($label) . '</span></a>';
};
$icHomeOff = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M4 11.5L12 4l8 7.5"/><path d="M6 10.5V20h12v-9.5"/><path d="M12 14v4"/></svg>';
$icHomeOn = '<svg viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><path d="M12 3l9 7.5h-2.5v9a1.5 1.5 0 0 1-1.5 1.5H6.5A1.5 1.5 0 0 1 5 19.5v-9H3L12 3z"/></svg>';
$icFriendsOff = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><circle cx="9" cy="8.5" r="3"/><path d="M3.5 19.5c.5-3 2.8-4.8 5.5-4.8s5 1.8 5.5 4.8"/><circle cx="17" cy="9.5" r="2.4"/><path d="M15.5 14.6c2.3.2 4.2 1.7 4.7 4.1"/></svg>';
$icFriendsOn = '<svg viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><circle cx="9" cy="8" r="3.2"/><path d="M2.8 19.5c.6-3.4 3.1-5.3 6.2-5.3s5.6 1.9 6.2 5.3v.5H2.8v-.5z"/><circle cx="17" cy="9" r="2.5"/><path d="M15.6 14.7c2.4.3 4.2 1.9 4.6 4.3v.5h-4.9v-.5c0-1.7.3-3 .3-4.3z"/></svg>';
$icInboxOff = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M4 5.5h16a1.5 1.5 0 0 1 1.5 1.5v9a1.5 1.5 0 0 1-1.5 1.5H9l-4.5 3.5v-3.5H4A1.5 1.5 0 0 1 2.5 16V7A1.5 1.5 0 0 1 4 5.5z"/></svg>';
$icInboxOn = '<svg viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><path d="M4 5.5h16a1.5 1.5 0 0 1 1.5 1.5v9a1.5 1.5 0 0 1-1.5 1.5H9l-4.5 3.5v-3.5H4A1.5 1.5 0 0 1 2.5 16V7A1.5 1.5 0 0 1 4 5.5z"/></svg>';
$icProfileOn = '<svg viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><circle cx="12" cy="8" r="3.6"/><path d="M5 20c.7-3.6 3.6-5.5 7-5.5s6.3 1.9 7 5.5v.5H5v-.5z"/></svg>';
$badge = $unreadBadge !== '' ? '<span class="tk-nav-badge">' . e($unreadBadge) . '</span>' : '';
?>
<nav class="tk-bottomnav<?= $navDark ? ' tk-bottomnav-dark' : '' ?><?= $navStatic ? ' tk-bottomnav-static' : '' ?>" aria-label="TikTok navigation">
  <?= $navItem('home', '/home', 'Home', $navActive === 'home' ? $icHomeOn : $icHomeOff) ?>
  <?= $navItem('friends', '/friends', 'Friends', $navActive === 'friends' ? $icFriendsOn : $icFriendsOff) ?>
  <span class="tk-nav-item tk-nav-create" aria-hidden="true"><?php if ($navDark): ?><span class="pf-create"><span class="pf-create-edge pf-create-cyan"></span><span class="pf-create-edge pf-create-pink"></span><span class="pf-create-main">+</span></span><?php else: ?><span class="tk-create-dark"><span class="tk-create-dark-edge tk-create-dark-cyan"></span><span class="tk-create-dark-edge tk-create-dark-pink"></span><span class="tk-create-dark-main">+</span></span><?php endif; ?></span>
  <a class="tk-nav-item<?= $navActive === 'inbox' ? ' on' : '' ?>" href="/inbox"><span class="tk-nav-ic-wrap"><?= $navActive === 'inbox' ? $icInboxOn : $icInboxOff ?><?= $badge ?></span><span>Inbox</span></a>
  <?= $navItem('profile', $profileHref, 'Profile', $icProfileOn) ?>
</nav>
