<?php
// Shared app shell. $body, $title, $user, $role, $active are provided by View::render.
?><!DOCTYPE html>
<html lang="en" translate="no" class="notranslate" data-theme="<?= e($theme ?? 'light') ?>">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1, maximum-scale=1, user-scalable=no, viewport-fit=cover">
<?php /* fix113 (2026-12-10): Chrome's "Translate page?" popup appeared
   on every page (foreign-language captions made it detect German).
   English hi rakhna hai, translate nahi — notranslate everywhere. */ ?>
<meta name="google" content="notranslate">
<title><?= e(($title ? $title . ' | ' : '') . 'TikTok') ?></title>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<?php /* instant (2026-12-07): the font files come from
   fonts.gstatic.com, not googleapis.com — without this preconnect the
   browser pays a full DNS+TLS round-trip before the first glyph, which
   delayed first paint on the user's phone. */ ?>
<link href="https://fonts.googleapis.com/css2?family=Instrument+Serif:ital@0;1&family=Inter:wght@300;400;500;600;700;800&family=TikTok+Sans:wght@400;500;600;650;700;750;800&display=swap" rel="stylesheet">
<link rel="stylesheet" href="/assets/css/app.css?v=150">
<?php /* fix129: rail icons + splash preload - splash ke baad Home
   video/icons instant, load wait nahi. */ ?>
<link rel="preload" as="image" href="/assets/img/rail-heart.png">
<link rel="preload" as="image" href="/assets/img/rail-comment.png">
<link rel="preload" as="image" href="/assets/img/rail-bookmark.png">
<link rel="preload" as="image" href="/assets/img/rail-share-real.png">
<link rel="preload" as="image" href="/app-icons/splash.jpg">
<link rel="manifest" href="/manifest.webmanifest">
<?php /* fix132: instant nav prerender/prefetch main pages */ ?>
<script type="speculationrules">{"prerender":[{"urls":["/home","/friends","/inbox"],"eagerness":"moderate"}],"prefetch":[{"urls":["/home","/friends","/inbox"],"eagerness":"eager"}]}</script>
<link rel="icon" type="image/x-icon" href="/favicon.ico">
<link rel="icon" type="image/png" sizes="48x48" href="/app-icons/favicon.png">
<?php /* Section matching 1: on chrome-free board pages the status-bar
   band must match the board page background (#f5f5f5 light / #000
   dark) — with #ffffff it painted a white strip above the header
   that real TikTok does not have. Other pages keep #ffffff/#0a0a0a.
   Step 9: feed pages force black (#000000) via $themeColor — the
   feed is black even when the user's theme is light. */ ?>
<meta name="theme-color" content="<?= !empty($themeColor) ? e((string)$themeColor) : (!empty($hideChrome) ? (($theme ?? 'light') === 'dark' ? '#000000' : '#f5f5f5') : (($theme ?? 'light') === 'dark' ? '#0a0a0a' : '#ffffff')) ?>">
<meta name="mobile-web-app-capable" content="yes">
<meta name="apple-mobile-web-app-capable" content="yes">
<meta name="apple-mobile-web-app-title" content="TikTok">
<meta name="apple-mobile-web-app-status-bar-style" content="black-translucent">
<link rel="apple-touch-icon" href="/app-icons/apple-touch-icon.png">
</head>
<body>
<div class="app<?= !empty($hideChrome) ? ' no-chrome' : '' ?>">
  <?php if (!empty($user) && empty($hideChrome)): ?>
  <header class="topbar">
    <a href="/dashboard" style="text-decoration:none">
      <span class="brand"><span class="logo">✦</span>
        <span><span class="brand-name">Studio Panel</span><br><span class="brand-sub">INSIGHT OS</span></span>
      </span>
    </a>
    <span style="display:flex;gap:8px;align-items:center">
      <span class="small" style="text-align:right"><?= e($user['display_name']) ?><br><span class="muted"><?= e($role ?? '') ?></span></span>
      <a class="icon-btn" href="/logout" title="Sign out">↪</a>
    </span>
  </header>
  <?php endif; ?>

  <?php $flashList = flashes(); // Drain always: on chrome-free board pages
        // the messages are NOT rendered (a screen recording of the board
        // must show only the analytics), so they must not leak onto the
        // next page the user opens. ?>
  <?php if (empty($hideChrome)): ?>
  <?php foreach ($flashList as $f): ?>
    <div class="flash <?= $f['type'] === 'err' ? 'err' : ($f['type'] === 'warn' ? 'warn' : 'ok') ?>"><?= e($f['msg']) ?></div>
  <?php endforeach; ?>
  <?php endif; ?>

  <?= $body ?>

  <?php if (!empty($user) && empty($hideChrome)): ?>
  <nav class="bottomnav" aria-label="Main navigation">
    <a href="/dashboard" class="<?= ($active ?? '') === 'overview' ? 'on' : '' ?>"><span class="ic">▦</span> Overview</a>
    <a href="/boards" class="<?= ($active ?? '') === 'analytics' ? 'on' : '' ?>"><span class="ic">◷</span> Analytics</a>
    <a href="/settings" class="<?= ($active ?? '') === 'settings' ? 'on' : '' ?>"><span class="ic">⚙</span> Settings</a>
  </nav>
  <?php endif; ?>
  <?php if (empty($hideChrome)): ?>
  <footer class="foot">Insight Studio — an independent analytics workspace. Not affiliated with, or endorsed by, TikTok.</footer>
  <?php endif; ?>
</div>
<script src="/assets/js/app.js?v=150"></script>
</body>
</html>
