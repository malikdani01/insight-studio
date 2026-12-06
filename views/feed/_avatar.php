<?php
// Step 9 — one Inbox avatar (shared by the list and the chat header).
// Variable: $r (an inbox_chats row). Kinds: generic (grey person +
// green online dot), initials (colored circle + letter), photo
// (fetched avatar), activity (pink + lightning), system (dark navy +
// inbox), requests (dark blue-grey + speech), gaming (black + pad),
// stacked (double circles + blue badge for the follow row).
// live_ring adds the pink ring + red LIVE badge.
$kind = (string)($r['avatar_kind'] ?? 'generic');
$online = !empty($r['online']) ? '<span class="tk-av-online"></span>' : '';
$ring = !empty($r['live_ring']) ? ' tk-av-live' : '';
$liveBadge = !empty($r['live_ring']) ? '<span class="tk-av-live-badge">LIVE</span>' : '';
$person = '<svg viewBox="0 0 24 24" fill="#fff" aria-hidden="true"><circle cx="12" cy="8" r="3.6"/><path d="M5 20c.7-3.6 3.6-5.5 7-5.5s6.3 1.9 7 5.5v.5H5v-.5z"/></svg>';
switch ($kind) {
    case 'photo':
        if (!empty($r['avatar_url'])) {
            echo '<span class="tk-av tk-av-photo' . $ring . '"><img src="' . e((string)$r['avatar_url']) . '" alt="" loading="lazy">' . $online . '</span>' . $liveBadge;
            break;
        }
        echo '<span class="tk-av tk-av-generic">' . $person . $online . '</span>';
        break;
    case 'initials':
        $hue = abs(crc32((string)($r['name'] ?? ''))) % 360;
        echo '<span class="tk-av tk-av-initials' . $ring . '" style="background:hsl(' . $hue . ' 55% 55%)">' . e((string)($r['avatar_text'] ?? '')) . $online . '</span>' . $liveBadge;
        break;
    case 'activity':
        echo '<span class="tk-av tk-av-activity"><svg viewBox="0 0 24 24" fill="#fff" aria-hidden="true"><path d="M13 2 4.5 13.5H11L9.5 22 19 10h-6.5L13 2z"/></svg></span>';
        break;
    case 'system':
        echo '<span class="tk-av tk-av-system"><svg viewBox="0 0 24 24" fill="none" stroke="#fff" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M3.5 13.5 5.5 5h13l2 8.5v5a1.5 1.5 0 0 1-1.5 1.5H5A1.5 1.5 0 0 1 3.5 18.5v-5z"/><path d="M3.5 13.5h18"/></svg></span>';
        break;
    case 'requests':
        echo '<span class="tk-av tk-av-requests"><svg viewBox="0 0 24 24" fill="none" stroke="#fff" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M21 11.5a8.5 8.5 0 0 1-12.4 7.5L3 21l2-5.6A8.5 8.5 0 1 1 21 11.5z"/></svg></span>';
        break;
    case 'gaming':
        echo '<span class="tk-av tk-av-gaming"><svg viewBox="0 0 24 24" fill="#fff" aria-hidden="true"><path d="M7 7.5h10a5 5 0 0 1 4.9 6 4.8 4.8 0 0 1-4.9 4.5c-1.4 0-2.6-.6-3.4-1.6h-3.2C9.6 17.4 8.4 18 7 18a4.8 4.8 0 0 1-4.9-4.5 5 5 0 0 1 4.9-6z"/><circle cx="8.5" cy="13" r="1.1" fill="#000"/><circle cx="15.5" cy="12" r="1.1" fill="#000"/></svg></span>';
        break;
    case 'stacked':
        echo '<span class="tk-av tk-av-stacked"><span class="tk-av-stack-a"></span><span class="tk-av-stack-b"></span><span class="tk-av-stack-badge"><svg viewBox="0 0 24 24" fill="#fff" aria-hidden="true"><circle cx="9" cy="8.5" r="3"/><path d="M3.5 19.5c.5-3 2.8-4.8 5.5-4.8s5 1.8 5.5 4.8"/></svg></span></span>';
        break;
    default:
        echo '<span class="tk-av tk-av-generic">' . $person . $online . '</span>';
}
