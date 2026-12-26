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
$icFriendsOff = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.15" stroke-linecap="round" aria-hidden="true"><circle cx="7.73" cy="7.21" r="3.94"/><circle cx="17.79" cy="9.83" r="2.64"/><path d="M1.38 19.24C2.2 16.2 4.6 15.28 7.73 15.28s5.53.92 6.35 3.96"/><path d="M12.9 19.24c.9-2.44 2.7-3.52 4.89-3.52s3.99 1.08 5.03 3.52"/></svg>';
$icFriendsOn = '<svg viewBox="0 0 24 24" fill="currentColor" stroke="currentColor" stroke-width="2.15" stroke-linecap="round" aria-hidden="true"><circle cx="7.73" cy="7.21" r="5.02" stroke="none"/><circle cx="17.79" cy="9.83" r="3.71" stroke="none"/><path d="M1.38 19.24C2.2 16.2 4.6 15.28 7.73 15.28s5.53.92 6.35 3.96" fill="none"/><path d="M12.9 19.24c.9-2.44 2.7-3.52 4.89-3.52s3.99 1.08 5.03 3.52" fill="none"/></svg>';
$icInboxOff = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.1" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M4.1 3.02h15a1.3 1.3 0 0 1 1.3 1.3v12.34a1.3 1.3 0 0 1-1.3 1.3h-5.33L11.8 21l-2.4-3.04H4.1a1.3 1.3 0 0 1-1.3-1.3V4.32a1.3 1.3 0 0 1 1.3-1.3Z"/><path d="M8.92 10.93h5.33"/></svg>';
$icInboxOn = '<svg viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><path fill-rule="evenodd" d="M4.1 1.97h15.27a1.3 1.3 0 0 1 1.3 1.3v14.44a1.3 1.3 0 0 1-1.3 1.3h-5.6L11.8 22.07l-2.97-3.06H4.1a1.3 1.3 0 0 1-1.3-1.3V3.27a1.3 1.3 0 0 1 1.3-1.3ZM8.75 10.05h6.43a.88.88 0 0 1 0 1.76H8.75a.88.88 0 0 1 0-1.76Z"/></svg>';
$icProfileOff = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.15" stroke-linecap="round" aria-hidden="true"><circle cx="11.89" cy="7.21" r="4.82"/><path d="M4.23 21.42c.27-3.52 3.17-6.14 7.62-6.14s7.35 2.62 7.62 6.14"/></svg>';
$icProfileOn = '<svg viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><circle cx="11.89" cy="7.21" r="5.9"/><path d="M3.25 22.5c.25-4.7 3.75-8.3 8.6-8.3s8.35 3.6 8.6 8.3Z"/></svg>';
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
