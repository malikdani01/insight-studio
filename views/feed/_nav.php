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
// fix252: Profile hamesha /profile resolver — render-time baked id
// stale ho sakta tha (cached Home copy / profile row us waqt missing)
// aur tap Studio Panel fetch form par chala jata tha. Resolver
// tap-time par own fetched profile resolve karta hai.
$profileHref = '/profile';
$navItem = function (string $key, string $href, string $label, string $icon) use ($navActive): string {
    $on = $navActive === $key ? ' on' : '';
    return '<a class="tk-nav-item' . $on . '" href="' . e($href) . '">' . $icon . '<span>' . e($label) . '</span></a>';
};
$icHomeOff = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 1.8 23.2 11.6a1 1 0 0 1-.7 1.8h-2.6v7.2a1.8 1.8 0 0 1-1.8 1.8H5.9a1.8 1.8 0 0 1-1.8-1.8v-7.2H1.5a1 1 0 0 1-.7-1.8Z"/><path d="M12 14.6v7.8"/></svg>';
$icHomeOn = '<svg viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><path fill-rule="evenodd" d="M12 1.8 23.8 11.6a1 1 0 0 1-.7 1.8H21v7.2a1.8 1.8 0 0 1-1.8 1.8H4.8A1.8 1.8 0 0 1 3 20.6v-7.2H.9a1 1 0 0 1-.7-1.8ZM11.1 14.6a.9.9 0 0 1 1.8 0v7.8h-1.8Z"/></svg>';
$icFriendsOff = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" aria-hidden="true"><circle cx="8.2" cy="5.7" r="4"/><circle cx="16" cy="7.4" r="2.7"/><path d="M1.3 18.8C2.6 14 5.2 12 8.2 12s5.6 2 6.9 6.8"/><path d="M15.7 13.4c3.1 0 5.8 2 7.1 5.4"/></svg>';
$icFriendsOn = '<svg viewBox="0 0 24 24" fill="currentColor" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" aria-hidden="true"><circle cx="8.2" cy="5.7" r="4.9" stroke="none"/><circle cx="16" cy="7.4" r="3.6" stroke="none"/><path d="M1.3 18.8C2.6 14 5.2 12 8.2 12s5.6 2 6.9 6.8" fill="none"/><path d="M15.7 13.4c3.1 0 5.8 2 7.1 5.4" fill="none"/></svg>';
$icInboxOff = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M4.6 3.2h14.8a2.1 2.1 0 0 1 2.1 2.1v9.6a2.1 2.1 0 0 1-2.1 2.1h-4.9L12 20.4 9.5 17H4.6a2.1 2.1 0 0 1-2.1-2.1V5.3a2.1 2.1 0 0 1 2.1-2.1Z"/><path d="M7.6 10.1h6.8"/></svg>';
$icInboxOn = '<svg viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><path fill-rule="evenodd" d="M4.6 3.2h14.8a2.1 2.1 0 0 1 2.1 2.1v9.6a2.1 2.1 0 0 1-2.1 2.1h-4.9L12 20.4 9.5 17H4.6a2.1 2.1 0 0 1-2.1-2.1V5.3a2.1 2.1 0 0 1 2.1-2.1ZM7.6 9.15h6.8a.95.95 0 0 1 0 1.9H7.6a.95.95 0 0 1 0-1.9Z"/></svg>';
$icProfileOff = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" aria-hidden="true"><circle cx="12" cy="6.1" r="4.7"/><path d="M3.5 20.9C5.1 15.7 8.3 13.5 12 13.5s6.9 2.2 8.5 7.4"/></svg>';
$icProfileOn = '<svg viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><circle cx="12" cy="6.1" r="5.6"/><path d="M2.7 20.9C4.4 15.7 7.9 13.5 12 13.5s7.6 2.2 9.3 7.4Z"/></svg>';
$icPlus = '<svg viewBox="0 0 12.7 12.7" width="13.5" height="13.5" aria-hidden="true"><rect x="5.5" y="0" width="1.7" height="12.7" rx="0.4" fill="currentColor"/><rect x="0" y="5.5" width="12.7" height="1.7" rx="0.4" fill="currentColor"/></svg>';
$badge = $unreadBadge !== '' ? '<span class="tk-nav-badge">' . e($unreadBadge) . '</span>' : '';
?>
<nav class="tk-bottomnav<?= $navDark ? ' tk-bottomnav-dark' : '' ?><?= $navStatic ? ' tk-bottomnav-static' : '' ?>" aria-label="TikTok navigation">
  <?= $navItem('home', '/home?tab=foryou', 'Home', $navActive === 'home' ? $icHomeOn : $icHomeOff) ?>
  <?= $navItem('friends', '/friends', 'Friends', $navActive === 'friends' ? $icFriendsOn : $icFriendsOff) ?>
  <span class="tk-nav-item tk-nav-create" aria-hidden="true"><?php if ($navDark): ?><span class="pf-create"><span class="pf-create-edge pf-create-cyan"></span><span class="pf-create-edge pf-create-pink"></span><span class="pf-create-main"><?= $icPlus ?></span></span><?php else: ?><span class="tk-create-dark"><span class="tk-create-dark-edge tk-create-dark-cyan"></span><span class="tk-create-dark-edge tk-create-dark-pink"></span><span class="tk-create-dark-main"><?= $icPlus ?></span></span><?php endif; ?></span>
  <a class="tk-nav-item<?= $navActive === 'inbox' ? ' on' : '' ?>" href="/inbox"><span class="tk-nav-ic-wrap"><?= $navActive === 'inbox' ? $icInboxOn : $icInboxOff ?><?= $badge ?></span><span>Inbox</span></a>
  <?= $navItem('profile', $profileHref, 'Profile', $navActive === 'profile' ? $icProfileOn : $icProfileOff) ?>
</nav>
