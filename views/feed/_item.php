<?php
// Step 9 — one full-screen feed item (Home For You + Friends share this
// markup; spec §1.1/§1.2/§2.2). Variables: $item (FeedService item),
// $feedKind ('home'|'friends'). The video plays via the page JS
// (IntersectionObserver picks the visible item); CDN play URLs are
// tried first and the on-demand download route is the fallback — the
// same pattern as the profile player. Rail heart/bookmark toggle via
// the existing /profiles/{id}/videos/{i}/liked + /saved endpoints;
// comment/share stay display-only (their sheets are a separate round).
// Photo posts (spec §1.3) render in the same item when is_photo.
// overlay (2026-12-07, user decision ~15:32 PKT on the 15:21 real
// screenshot): the video COVER-FILLS the whole item above the bottom
// nav (object-fit cover) and the caption (who-line + caption + music)
// is OVERLAID at the bottom of the video, above the nav — exactly
// like real TikTok. This SUPERSEDES the s9corr two-zone layout
// (9:16 video zone + 104px black caption band, measured from the
// 01:46 real shots): the user compared the 15:21 real Home shot and
// chose the overlay ("exact same to same real home page"). The item
// is a flex column whose media zone fills it entirely; the caption
// is an absolute overlay, not a flex child. The right rail stays
// absolute over the item (bottom:8px) so its disc lands just above
// the nav, exactly like real TikTok.
$item = $item ?? [];
$feedKind = $feedKind ?? 'home';
$playUrls = is_array($item['play_urls'] ?? null) ? $item['play_urls'] : [];
$flag = '';
if (!empty($item['region'])) {
    $code = strtoupper((string)$item['region']);
    if (preg_match('/^[A-Z]{2}$/', $code)) {
        $flag = ProfileService::flagEmoji($code) . ' ' . $code;
    }
}
$who = e((string)($item['author_name'] ?? ''));
// fix253: verified badge = blue circle + white tick inside (real
// 2026-12-16 player shot: badge 27x26 shot px = ~12 CSS px, gap
// ~5 CSS px after the name, tick white centred) — pehle sirf cyan
// "✓" character tha, circle tha hi nahi.
if (!empty($item['author_verified'])) $who .= ' <svg class="tk-verified" viewBox="0 0 24 24" aria-label="Verified account" role="img"><circle cx="12" cy="12" r="12" fill="#20d5ec"/><path d="M5.6 11.6l4.4 4.3 7.6-7.8" fill="none" stroke="#fff" stroke-width="2.7" stroke-linecap="round" stroke-linejoin="round"/></svg>';
// fivepage (2026-12-07): WHO-LINE DATE RULE — Home = name only, Friends =
// name · date (real Friends shot: "biya's kitchen Tamman · 11-26"; real
// Home shot: "SoTa Brand", no date). The date comes from the feed
// payload's posted_date (M-D, e.g. "11-26"), never invented.
if ($feedKind === 'friends' && !empty($item['posted_date'])) $who .= ' <span class="tk-who-dim">· ' . e((string)$item['posted_date']) . '</span>';
// overlay (2026-12-07): who-line is the NAME ONLY — real TikTok shows
// just "SoTa Brand", no "· date" (the date suffix is removed;
// the flag logic below is kept — real shows no flag here and the flag
// is intermittent in real TikTok, so no flag is correct).
if ($flag !== '') $who .= ' <span class="tk-who-dim">· ' . $flag . '</span>';
if (!empty($item['is_photo'])) $who .= ' <span class="tk-photo-mark" title="Photo set">▣</span>';
$likesRaw = (int)($item['likes_raw'] ?? 0);
$savesRaw = isset($item['saves_raw']) ? (int)$item['saves_raw'] : (int)preg_replace('/[^0-9]/', '', (string)($item['saves'] ?? ''));
// cmpdec7: comments_raw is new (this round) — stored feed-day
// payloads built before it (and the live payloads until the next
// regen) carry only the formatted 'comments' string, so fall back
// to parsing that ("26" → 26, "1.2K" → 12 > 0, "—"/"" → 0). The
// parsed value only decides zero vs non-zero; the label itself is
// always the formatted string.
$commentsRaw = isset($item['comments_raw']) ? (int)$item['comments_raw'] : (int)preg_replace('/[^0-9]/', '', (string)($item['comments'] ?? ''));
// s9corr: share rule (proven on 4 examples — real Home "6",
// recording 1 "329" vs real Friends "Share", recording 1 f_0060):
// a count when shares > 0, the word "Share" when 0/absent.
// cmpdec7: the other two zero rules (Dec 7 14:06 recording, all three
// now frame-proven): comments 0 → "Add 1st", saves 0 → "0".
$sharesLabel = (string)($item['shares'] ?? '');
if ($sharesLabel === '' || $sharesLabel === '—' || $sharesLabel === '0') $sharesLabel = 'Share';
$commentsLabel = $commentsRaw <= 0 ? 'Add 1st' : (string)($item['comments'] ?? '');
$savesLabel = $savesRaw <= 0 ? '0' : (string)($item['saves'] ?? '');
?>
<section class="tk-item<?= !empty($item['is_photo']) ? ' tk-item-photo' : '' ?>" data-tk-index="<?= (int)($item['video_index'] ?? 0) ?>" data-tk-profile="<?= (int)($item['profile_id'] ?? 0) ?>" data-tk-vid="<?= e((string)($item['video_id'] ?? '')) ?>" data-tk-own="<?= !empty($item['is_own']) ? '1' : '0' ?>"
  data-tk-play="<?= e(json_encode($playUrls)) ?>" data-tk-local="<?= e((string)($item['local_path'] ?? '')) ?>"
  data-tk-width="<?= (int)($item['video_width'] ?? 0) ?>" data-tk-height="<?= (int)($item['video_height'] ?? 0) ?>"
  data-tk-liked="<?= !empty($item['liked']) ? '1' : '0' ?>" data-tk-saved="<?= !empty($item['saved']) ? '1' : '0' ?>"
  data-tk-likes-raw="<?= $likesRaw ?>" data-tk-saves-raw="<?= $savesRaw ?>">
  <div class="tk-item-media">
    <?php if (!empty($item['cover'])): ?><img class="tk-cover-blur" src="<?= e((string)$item['cover']) ?>" alt=""<?php if (!empty($itemFirst)): ?> fetchpriority="high" decoding="sync"<?php else: ?> loading="lazy"<?php endif; ?>><?php endif; ?>
    <?php // instant (2026-12-07): the FIRST item's cover loads eager
    // with high priority (the rest stay lazy) — it is the poster the
    // user sees at first paint, so it must never arrive after the
    // video element paints black. ?>
    <?php /* fix137: pehli video ka src HTML mein hi (local file, warna
       pehla CDN candidate) + autoplay muted - splash ke dauran hi
       buffer/play shuru, JS ka wait nahi. Dusri local bhi prime. */
    $fx137Src = '';
    if (($itemIndex ?? 99) === 0) $fx137Src = (string)($item['local_path'] ?? '') !== '' ? (string)$item['local_path'] : (string)($playUrls[0] ?? '');
    elseif (($itemIndex ?? 99) === 1) $fx137Src = (string)($item['local_path'] ?? ''); ?>
    <video class="tk-video" playsinline muted preload="auto"<?php if (($itemIndex ?? 99) === 0): ?> autoplay fetchpriority="high"<?php endif; ?><?php if ($fx137Src !== ''): ?> src="<?= e($fx137Src) ?>"<?php endif; ?><?php if (!empty($item['cover'])): ?> poster="<?= e((string)$item['cover']) ?>"<?php endif; ?>></video>
    <button type="button" class="tk-play" aria-label="Play video" hidden><svg viewBox="0 0 32 38" aria-hidden="true"><path d="M3 2 L29 19 L3 36 Z"/></svg></button>
    <?php /* fix149: Home/Friends par Tap-to-load pill KABHI nahi (real TikTok mein nahi hota) - poster + silent auto-download/retry. */ ?>
  </div>
  <?php // overlay (2026-12-07): the caption is an ABSOLUTE overlay at
  // the bottom of the video, above the nav — no black band. The
  // Friends Follow / Not-interested row sits just above the who-line
  // (inside the overlay, still functional). ?>
  <div class="tk-caption">
    <?php if ($feedKind === 'friends' && empty($item['is_followed'])): ?>
      <div class="tk-follow-row">
        <button type="button" class="tk-not-interested">Not interested</button>
        <button type="button" class="tk-follow">Follow</button>
      </div>
    <?php endif; ?>
    <?php if (!empty($item['is_photo']) && (int)($item['photo_count'] ?? 0) > 1): ?>
      <span class="tk-photo-dots" aria-hidden="true"><?php for ($di = 1; $di <= (int)$item['photo_count']; $di++): ?><span class="<?= $di === (int)($item['photo_index'] ?? 1) ? 'on' : '' ?>">●</span><?php endfor; ?></span>
    <?php endif; ?>
    <?php if (!empty($item['filter_label'])): ?><span class="tk-filter-pill">✿ <?= e((string)$item['filter_label']) ?></span><?php endif; ?>
    <p class="tk-who"><?= $who ?></p>
    <?php // fix82 (2026-12-10): @mentions and #hashtags are bold in
    // real TikTok (real mention "@Tyoabdifrmnsy...more" = 14/600, real
    // hashtags bold in the Dec 7 Home bottom crop) — wrap them in a
    // .tk-cap-tag span (14/600) after escaping. @/# never occur inside
    // an HTML entity, so the regex cannot split an entity. ?>
    <?php $capHtml = e((string)($item['title'] ?? '')); $capHtml = preg_replace('/@([A-Za-z0-9_]+(?:\.[A-Za-z0-9_]+)*)/', '<span class="tk-cap-tag">@$1</span>', $capHtml); $capHtml = preg_replace('/(?<!&)#([A-Za-z0-9_]+)/', '<span class="tk-cap-tag">#$1</span>', $capHtml); ?>
    <p class="tk-cap"><?= $capHtml ?></p>
    <?php if (!empty($item['ai_generated'])): ?><p class="tk-ai">Contains AI-generated media</p><?php endif; ?>
    <?php if (!empty($item['music'])): ?><p class="tk-music"><span class="tk-music-note">♫</span><span class="tk-music-title"><?= e((string)$item['music']) ?></span></p><?php endif; ?>
  </div>
  <?php if (!empty($item['is_photo']) && (int)($item['photo_count'] ?? 0) > 1): ?>
    <span class="tk-photo-pill"><?= (int)($item['photo_index'] ?? 1) ?> / <?= (int)$item['photo_count'] ?></span>
  <?php endif; ?>
  <div class="tk-rail">
    <span class="tk-rail-avatar"><svg viewBox="0 0 24 24" fill="#fff" aria-hidden="true"><circle cx="12" cy="8" r="3.6"/><path d="M5 20c.7-3.6 3.6-5.5 7-5.5s6.3 1.9 7 5.5v.5H5v-.5z"/></svg><?php if (!empty($item['author_avatar'])): ?><img src="<?= e((string)$item['author_avatar']) ?>" alt="" <?php if (!empty($itemFirst)): ?>loading="eager" fetchpriority="high" decoding="sync"<?php else: ?>loading="lazy"<?php endif; ?> onerror="this.remove()"><?php endif; ?><?php if (empty($item['is_followed']) && empty($item['is_own']) && ($feedKind ?? '') !== 'friends'): ?><span class="tk-rail-plus">+</span><?php endif; ?></span>
    <button type="button" class="tk-rail-item tk-heart<?= !empty($item['liked']) ? ' tk-liked' : '' ?>" aria-label="Like video"><span class="tk-rail-ico tk-ico-heart" aria-hidden="true"></span><span class="tk-rail-count tk-likes-count"><?= e((string)($item['likes'] ?? '')) ?></span></button>
    <button type="button" class="tk-rail-item fx-comments-open" aria-label="View comments" data-comments="<?= e(json_encode($item['comments_sample'] ?? [])) ?>" data-comments-count="<?= $commentsRaw ?>" data-video-key="<?= e((string)($item['video_id'] ?? (($item['profile_id'] ?? 0) . ':' . ($item['video_index'] ?? 0)))) ?>"><span class="tk-rail-ico tk-ico-comment" aria-hidden="true"></span><span class="tk-rail-count<?= $commentsRaw <= 0 ? ' fx-add-first' : '' ?>"><?= e($commentsLabel) ?></span></button>
    <button type="button" class="tk-rail-item tk-bookmark<?= !empty($item['saved']) ? ' tk-saved' : '' ?>" aria-label="Save video"><span class="tk-rail-ico tk-ico-bookmark" aria-hidden="true"></span><span class="tk-rail-count tk-saves-count"><?= e($savesLabel) ?></span></button>
    <button type="button" class="tk-rail-item tk-share" aria-label="Share video" data-tk-share="/v/<?= (int)($item['profile_id'] ?? 0) ?>/<?= (int)($item['video_index'] ?? 0) ?>"><span class="tk-rail-ico tk-ico-share" aria-hidden="true"><img src="/assets/img/rail-share-real.png" alt=""></span><span class="tk-rail-count"><?= e($sharesLabel) ?></span></button>
    <?php /* fix67: the spinning disc shows the REAL music cover
       stored as a local file (music_cover_path) when the fetch saved
       one; else the remote music_cover URL; else the empty disc. */ ?>
    <?php $discCover = thumb_src((string)($item['music_cover_path'] ?? '')); if ($discCover === '') $discCover = (string)($item['music_cover'] ?? ''); ?>
    <span class="tk-disc"<?php if ($discCover !== ''): ?> style="background-image:url(&quot;<?= e($discCover) ?>&quot;)"<?php endif; ?> aria-hidden="true"></span>
  </div>
</section>
