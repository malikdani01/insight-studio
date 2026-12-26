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
$icHomeOff = '<svg viewBox="3.22 2.94 17.56 18.12" preserveAspectRatio="xMidYMid meet" fill="none" stroke="currentColor" stroke-width="2.05" stroke-linecap="round" stroke-linejoin="round"><g transform="translate(12 12) scale(0.886 0.89) translate(-12 -12)"><path d="M10.57 4.02Q12 1.86 13.43 4.02L20.21 9.72Q20.78 10.2 20.78 12v5.67C20.78 19.55 19.26 21.06 17.38 21.06H6.62C4.74 21.06 3.22 19.55 3.22 17.67V12Q3.22 10.2 3.79 9.72L10.57 4.02Z"/></g><path d="M12 12.66v4.44" stroke-width="1.8"/></svg>';
$icHomeOn = '<svg viewBox="3.22 2.94 17.56 18.12" preserveAspectRatio="xMidYMid meet" fill="currentColor" aria-hidden="true"><path fill-rule="evenodd" d="M10.57 4.02Q12 1.86 13.43 4.02L20.21 9.72Q20.78 10.2 20.78 12v5.67C20.78 19.55 19.26 21.06 17.38 21.06H6.62C4.74 21.06 3.22 19.55 3.22 17.67V12Q3.22 10.2 3.79 9.72L10.57 4.02ZM11.09 12.57v4.62a.91.91 0 0 0 1.82 0v-4.62a.91.91 0 0 0-1.82 0Z"/></svg>';
$icFriendsOff = '<svg viewBox="3.37 4.88 17.26 14.33" preserveAspectRatio="xMidYMid meet" fill="none" stroke="currentColor" stroke-width="1.65" stroke-linecap="round" stroke-linejoin="round"><g transform="translate(12 12) scale(0.904 0.879) translate(-12 -12)"><circle cx="9.52" cy="8.15" r="2.62"/><path d="M3.85 14.84C4.3 13 6.6 12.38 9.47 12.38C12.34 12.38 14.64 13 15.25 14.84L15.58 17.24C15.58 19.87 3.37 19.87 3.37 17.24Z"/><circle cx="16.4" cy="9.16" r="2.07"/><path d="M15.87 13.39C16.5 12.6 17.8 12.6 18.6 13.6C19.4 14.6 20.63 15.5 20.63 16.28L20.63 17.24C20.63 18.2 19.91 18.45 17.03 18.45"/></g></svg>';
$icFriendsOn = '<svg viewBox="3.37 4.88 17.26 14.33" preserveAspectRatio="xMidYMid meet" fill="currentColor" aria-hidden="true"><circle cx="9.52" cy="8.15" r="3.27"/><path d="M3.85 14.84C4.3 13 6.6 12.38 9.47 12.38C12.34 12.38 14.64 13 15.25 14.84L15.58 17.24C15.58 19.87 3.37 19.87 3.37 17.24Z"/><circle cx="16.4" cy="9.16" r="2.69"/><path d="M15.87 13.39C16.5 12.6 17.8 12.6 18.6 13.6C19.4 14.6 20.63 15.5 20.63 16.28L20.63 17.24C20.63 18.2 19.91 18.45 17.03 18.45Z"/></svg>';
$icInboxOff = '<svg viewBox="2.5 1.5 18.96 20.98" preserveAspectRatio="xMidYMid meet" fill="none" stroke="currentColor" stroke-width="2.0" stroke-linecap="round" stroke-linejoin="round"><g transform="translate(12 12) scale(0.895 0.905) translate(-12 -12)"><path d="M8.03 1.5H15.93A5.53 5.53 0 0 1 21.46 7.03V13.32A5.53 5.53 0 0 1 15.93 18.85H11.53L6.95 22.48L6.32 18.85H8.03A5.53 5.53 0 0 1 2.5 13.32V7.03A5.53 5.53 0 0 1 8.03 1.5Z"/></g><path d="M9.52 10.38H14.46" stroke-width="1.8"/></svg>';
$icInboxOn = '<svg viewBox="2.5 1.5 18.96 20.98" preserveAspectRatio="xMidYMid meet" fill="currentColor" aria-hidden="true"><path fill-rule="evenodd" d="M8.03 1.5H15.93A5.53 5.53 0 0 1 21.46 7.03V13.32A5.53 5.53 0 0 1 15.93 18.85H11.53L6.95 22.48L6.32 18.85H8.03A5.53 5.53 0 0 1 2.5 13.32V7.03A5.53 5.53 0 0 1 8.03 1.5ZM9.17 9.75H14.8A0.63 0.63 0 0 1 14.8 11.01H9.17A0.63 0.63 0 0 1 9.17 9.75Z"/></svg>';
$icProfileOff = '<svg viewBox="2.6 4.1 13.8 16.6" preserveAspectRatio="xMidYMid meet" fill="none" stroke="currentColor" stroke-width="1.45" stroke-linecap="round" stroke-linejoin="round"><circle cx="9.52" cy="8.15" r="2.62"/><path d="M3.85 14.84C4.3 13 6.6 12.38 9.47 12.38C12.34 12.38 14.64 13 15.25 14.84L15.58 17.24C15.58 19.87 3.37 19.87 3.37 17.24Z"/></svg>';
$icProfileOn = '<svg viewBox="2.6 4.1 13.8 16.6" preserveAspectRatio="xMidYMid meet" fill="currentColor" aria-hidden="true"><circle cx="9.52" cy="8.15" r="3.27"/><path d="M3.85 14.84C4.3 13 6.6 12.38 9.47 12.38C12.34 12.38 14.64 13 15.25 14.84L15.58 17.24C15.58 19.87 3.37 19.87 3.37 17.24Z"/></svg>';
$icPlus = '<svg viewBox="0 0 12.7 12.7" width="13.5" height="13.5" aria-hidden="true"><rect x="5" y="0" width="2.7" height="12.7" rx="1.35" fill="currentColor"/><rect x="0" y="5" width="12.7" height="2.7" rx="1.35" fill="currentColor"/></svg>';
$badge = $unreadBadge !== '' ? '<span class="tk-nav-badge">' . e($unreadBadge) . '</span>' : '';
?>
<nav class="tk-bottomnav<?= $navDark ? ' tk-bottomnav-dark' : '' ?><?= $navStatic ? ' tk-bottomnav-static' : '' ?>" aria-label="TikTok navigation">
  <?= $navItem('home', '/home?tab=foryou', 'Home', $navActive === 'home' ? $icHomeOn : $icHomeOff) ?>
  <?php if (!empty($navFriendsAvatar)): ?><a class="tk-nav-item" href="/friends"><span class="tk-nav-friends-av"><img src="<?= e($navFriendsAvatar) ?>" alt=""><span class="tk-nav-dot"></span></span><span>Friends</span></a><?php else: ?><?= $navItem('friends', '/friends', 'Friends', $navActive === 'friends' ? $icFriendsOn : $icFriendsOff) ?><?php endif; ?>
  <span class="tk-nav-item tk-nav-create" aria-hidden="true"><?php if ($navDark): ?><span class="pf-create"><span class="pf-create-edge pf-create-cyan"></span><span class="pf-create-edge pf-create-pink"></span><span class="pf-create-main"><?= $icPlus ?></span></span><?php else: ?><span class="tk-create-dark"><span class="tk-create-dark-edge tk-create-dark-cyan"></span><span class="tk-create-dark-edge tk-create-dark-pink"></span><span class="tk-create-dark-main"><?= $icPlus ?></span></span><?php endif; ?></span>
  <a class="tk-nav-item<?= $navActive === 'inbox' ? ' on' : '' ?>" href="/inbox"><span class="tk-nav-ic-wrap"><?= $navActive === 'inbox' ? $icInboxOn : $icInboxOff ?><?= $badge ?></span><span>Inbox</span></a>
  <?= $navItem('profile', $profileHref, 'Profile', $navActive === 'profile' ? $icProfileOn : $icProfileOff) ?>
</nav>
