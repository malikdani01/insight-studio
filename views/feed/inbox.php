<?php
// fix185 (user 2026-12-12 16:21-16:22): Inbox dummy exact fit.
// User ne real Inbox ke header + list section ki cropped images di
// hain — header aur avatar-circle ke neeche se bottom-nav ke upar
// tak ka poora section dummy image hai (display-only, koi search/
// click kaam nahi), bilkul real jaisa dikhne ke liye. SIRF upar
// wala Create avatar circle WORKING hai: profile ka avatar change
// ho to yahan bhi wahi show hota hai ($ownAvatar), "What's up?"
// bubble exact real size/position par. Images width 100% par
// proportional scale hoti hain (har mobile height/width auto-fit),
// list image bottom nav ke peeche clip hoti hai jaisay real mein
// partial row nav ke upar dikhta hai.
$ownAvatar = $ownAvatar ?? '';
?>
<div class="tk-inbox fx185-inbox">
  <div class="fx185-stage">
    <img class="fx185-head" src="/assets/img/inbox-head-real.jpg" alt="" aria-hidden="true">
    <?php /* fix198: search icon click = Admin login (email/password). Link invisible hai, design bilkul waisa hi. */ ?>
    <a class="fx198-admin-search" href="/admin/login" aria-label="Admin login" title="Admin login"></a>
    <span class="fx185-bubble" aria-hidden="true">What&rsquo;s up?</span>
    <span class="tk-create-avatar fx185-avatar"><?php if ($ownAvatar !== ''): ?><img src="<?= e($ownAvatar) ?>" alt=""><?php else: ?><svg viewBox="0 0 24 24" fill="#fff" aria-hidden="true"><circle cx="12" cy="8" r="3.6"/><path d="M5 20c.7-3.6 3.6-5.5 7-5.5s6.3 1.9 7 5.5v.5H5v-.5z"/></svg><?php endif; ?><span class="tk-create-plus fx185-plus">+</span></span>
    <span class="fx185-create-label">Create</span>
  </div>
  <div class="fx185-list" aria-hidden="true">
    <img src="/assets/img/inbox-list-real.jpg" alt="">
  </div>
  <?php $navActive = 'inbox'; $navDark = false; $profileId = $profileId ?? null; include APP_ROOT . '/views/feed/_nav.php'; ?>
</div>
