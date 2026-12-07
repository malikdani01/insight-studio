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
// s9corr (2026-12-07): TWO-ZONE item, measured from the user's real
// TikTok screenshots (1080×2400, DPR 2.62): a 9:16 video zone on top
// (732 CSS at 412w) + a 104 CSS black caption band below it (y 762–
// 866) holding the username/caption/music row/disc/progress bar. The
// old layout cover-filled the whole item with the caption overlaid.
// The item is a flex column (video zone + band); the right rail stays
// absolute over the item (bottom:26px) so its disc lands in the band,
// exactly like real TikTok.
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
if (!empty($item['author_verified'])) $who .= ' <span class="tk-verified">✓</span>';
if (!empty($item['posted_ago'])) $who .= ' <span class="tk-who-dim">· ' . e((string)$item['posted_ago']) . '</span>';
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
<section class="tk-item" data-tk-index="<?= (int)($item['video_index'] ?? 0) ?>" data-tk-profile="<?= (int)($item['profile_id'] ?? 0) ?>"
  data-tk-play="<?= e(json_encode($playUrls)) ?>" data-tk-local="<?= e((string)($item['local_path'] ?? '')) ?>"
  data-tk-liked="<?= !empty($item['liked']) ? '1' : '0' ?>" data-tk-saved="<?= !empty($item['saved']) ? '1' : '0' ?>"
  data-tk-likes-raw="<?= $likesRaw ?>" data-tk-saves-raw="<?= $savesRaw ?>">
  <div class="tk-item-media">
    <?php if (!empty($item['cover'])): ?><img class="tk-cover-blur" src="<?= e((string)$item['cover']) ?>" alt="" loading="lazy"><?php endif; ?>
    <video class="tk-video" playsinline muted preload="none"<?php if (!empty($item['cover'])): ?> poster="<?= e((string)$item['cover']) ?>"<?php endif; ?>></video>
    <button type="button" class="tk-play" aria-label="Play video" hidden><svg viewBox="0 0 32 38" aria-hidden="true"><path d="M3 2 L29 19 L3 36 Z"/></svg></button>
    <span class="tk-spinner" hidden></span>
    <button type="button" class="tk-load" hidden>Tap to load video</button>
    <p class="tk-status" hidden></p>
    <button type="button" class="tk-sound" aria-label="Unmute video" title="Sound off — tap to unmute"><svg class="tk-sound-off" viewBox="0 0 24 24" fill="none" aria-hidden="true"><path d="M3 9.5v5h3.5L12 19.5v-15L6.5 9.5H3z" fill="#fff" stroke="none"/><path d="M16 9.5l5 5M21 9.5l-5 5" stroke="#fff" stroke-width="1.8" stroke-linecap="round"/></svg><svg class="tk-sound-on" viewBox="0 0 24 24" fill="none" aria-hidden="true"><path d="M3 9.5v5h3.5L12 19.5v-15L6.5 9.5H3z" fill="#fff" stroke="none"/><path d="M15.5 9a4.5 4.5 0 0 1 0 6M18 6.5a8 8 0 0 1 0 11" stroke="#fff" stroke-width="1.8" stroke-linecap="round"/></svg></button>
  </div>
  <div class="tk-caption-band">
    <div class="tk-caption">
      <?php if (!empty($item['is_photo']) && (int)($item['photo_count'] ?? 0) > 1): ?>
        <span class="tk-photo-dots" aria-hidden="true"><?php for ($di = 1; $di <= (int)$item['photo_count']; $di++): ?><span class="<?= $di === (int)($item['photo_index'] ?? 1) ? 'on' : '' ?>">●</span><?php endfor; ?></span>
      <?php endif; ?>
      <?php if (!empty($item['filter_label'])): ?><span class="tk-filter-pill">✿ <?= e((string)$item['filter_label']) ?></span><?php endif; ?>
      <p class="tk-who"><?= $who ?></p>
      <p class="tk-cap"><?= e((string)($item['title'] ?? '')) ?></p>
      <?php if (!empty($item['ai_generated'])): ?><p class="tk-ai">Contains AI-generated media</p><?php endif; ?>
      <?php if (!empty($item['music'])): ?><p class="tk-music"><span class="tk-music-note">♫</span><span class="tk-music-title"><?= e((string)$item['music']) ?></span></p><?php endif; ?>
    </div>
    <?php if ($feedKind === 'friends' && empty($item['is_followed'])): ?>
      <div class="tk-follow-row">
        <button type="button" class="tk-not-interested">Not interested</button>
        <button type="button" class="tk-follow">Follow</button>
      </div>
    <?php endif; ?>
  </div>
  <?php if (!empty($item['is_photo']) && (int)($item['photo_count'] ?? 0) > 1): ?>
    <span class="tk-photo-pill"><?= (int)($item['photo_index'] ?? 1) ?> / <?= (int)$item['photo_count'] ?></span>
  <?php endif; ?>
  <div class="tk-rail">
    <span class="tk-rail-avatar"><?php if (!empty($item['author_avatar'])): ?><img src="<?= e((string)$item['author_avatar']) ?>" alt="" loading="lazy"><?php else: ?><svg viewBox="0 0 24 24" fill="#fff" aria-hidden="true"><circle cx="12" cy="8" r="3.6"/><path d="M5 20c.7-3.6 3.6-5.5 7-5.5s6.3 1.9 7 5.5v.5H5v-.5z"/></svg><?php endif; ?><?php if (empty($item['is_followed'])): ?><span class="tk-rail-plus">+</span><?php endif; ?></span>
    <button type="button" class="tk-rail-item tk-heart<?= !empty($item['liked']) ? ' tk-liked' : '' ?>" aria-label="Like video"><span class="tk-rail-ico tk-ico-heart" aria-hidden="true"></span><span class="tk-rail-count tk-likes-count"><?= e((string)($item['likes'] ?? '')) ?></span></button>
    <span class="tk-rail-item"><span class="tk-rail-ico tk-ico-comment" aria-hidden="true"></span><span class="tk-rail-count"><?= e($commentsLabel) ?></span></span>
    <button type="button" class="tk-rail-item tk-bookmark<?= !empty($item['saved']) ? ' tk-saved' : '' ?>" aria-label="Save video"><span class="tk-rail-ico tk-ico-bookmark" aria-hidden="true"></span><span class="tk-rail-count tk-saves-count"><?= e($savesLabel) ?></span></button>
    <span class="tk-rail-item"><span class="tk-rail-ico tk-ico-share" aria-hidden="true"></span><span class="tk-rail-count"><?= e($sharesLabel) ?></span></span>
    <span class="tk-disc"<?php if (!empty($item['music_cover'])): ?> style="background-image:url(&quot;<?= e((string)$item['music_cover']) ?>&quot;)"<?php endif; ?> aria-hidden="true"></span>
  </div>
  <?php if (empty($item['is_photo'])): ?><div class="tk-progress"><div class="tk-progress-fill"></div><span class="tk-progress-knob"></span></div><?php endif; ?>
</section>
