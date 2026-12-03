<?php
// Shared app shell. $body, $title, $user, $role, $active are provided by View::render.
?><!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= e(($title ? $title . ' | ' : '') . 'Insight Studio') ?></title>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link href="https://fonts.googleapis.com/css2?family=Instrument+Serif:ital@0;1&family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">
<link rel="stylesheet" href="/assets/css/app.css">
<link rel="manifest" href="/manifest.webmanifest">
<meta name="theme-color" content="#04060c">
<meta name="mobile-web-app-capable" content="yes">
<meta name="apple-mobile-web-app-capable" content="yes">
<meta name="apple-mobile-web-app-status-bar-style" content="black-translucent">
<link rel="apple-touch-icon" href="/icons/icon-192.png">
</head>
<body>
<div class="app<?= !empty($hideChrome) ? ' no-chrome' : '' ?>">
  <?php if (!empty($user)): ?>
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

  <?php foreach (flashes() as $f): ?>
    <div class="flash <?= $f['type'] === 'err' ? 'err' : 'ok' ?>"><?= e($f['msg']) ?></div>
  <?php endforeach; ?>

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
<script src="/assets/js/app.js"></script>
</body>
</html>
