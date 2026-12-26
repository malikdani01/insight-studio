<?php // fix326: admin sidebar + hamburger drawer — har section apna page.
$admPath = parse_url($_SERVER['REQUEST_URI'] ?? '/admin', PHP_URL_PATH) ?: '/admin';
$admGroups = [
  'Main' => [
    ['/admin', '⌂', 'Dashboard'],
    ['/admin/workspaces', '🗂', 'Workspaces / User Panels'],
    ['/admin/profiles', '◎', 'Profiles'],
    ['/admin/boards', '▤', 'Videos / Boards'],
  ],
  'Content' => [
    ['/admin/feed', '▦', 'Feed &amp; Pool'],
    ['/admin/daily', '🎬', 'Daily-15'],
    ['/admin/analytics', '📊', 'Analytics'],
    ['/admin/inbox', '✉', 'Inbox'],
  ],
  'Access' => [
    ['/admin/users', '⚿', 'Users / Roles'],
    ['/admin/keys', '🔑', 'Access Keys'],
  ],
  'System' => [
    ['/admin/settings', '⚙', 'Settings / Control'],
    ['/admin/backup', '⛁', 'Backup'],
    ['/admin/audit', '☰', 'Logs / Audit'],
    ['/admin/diagnostics', '🩺', 'Diagnostics'],
    ['/admin/apify', '⚡', 'Apify'],
    ['/admin/gemini', '✦', 'Gemini'],
  ],
];
$admTitle = 'Admin Panel';
foreach ($admGroups as $admItems) foreach ($admItems as $admIt)
  if ($admIt[0] === $admPath) $admTitle = html_entity_decode(strip_tags($admIt[2]));
?>
<header class="adm-topbar">
  <button type="button" class="adm-burger" id="admBurger" aria-label="Open admin menu" aria-expanded="false" aria-controls="admSide">
    <span></span><span></span><span></span>
  </button>
  <b class="adm-topbar-title"><?= e($admTitle) ?></b>
  <a class="adm-topbar-user" href="/home?tab=foryou">▶ User Panel</a>
</header>
<div class="adm-scrim" id="admScrim" hidden></div>
<aside class="adm-side" id="admSide" aria-label="Admin navigation">
  <div class="adm-side-head">
    <a class="adm-brand" href="/admin"><span class="adm-brand-ic">♛</span>
      <span><b>Admin Panel</b><small>♛ ROYAL CONTROL</small></span></a>
    <button type="button" class="adm-close" id="admClose" aria-label="Close admin menu">✕</button>
  </div>
  <input class="adm-side-search" id="admSearch" type="search" placeholder="🔍 Section search karein…" aria-label="Search admin sections">
  <nav class="adm-menu" id="admMenu">
  <?php foreach ($admGroups as $admGroup => $admItems): ?>
    <p class="adm-group"><?= e($admGroup) ?></p>
    <?php foreach ($admItems as [$admHref, $admIc, $admLabel]): ?>
    <a href="<?= e($admHref) ?>" class="<?= $admPath === $admHref ? 'on' : '' ?>">
      <span class="adm-ic"><?= $admIc ?></span><span><?= $admLabel ?></span></a>
    <?php endforeach; ?>
  <?php endforeach; ?>
    <p class="adm-group">Panels</p>
    <a href="/dashboard"><span class="adm-ic">▦</span><span>Studio Panel</span></a>
    <a href="/home?tab=foryou"><span class="adm-ic">▶</span><span>User Panel</span></a>
    <a href="/logout"><span class="adm-ic">↪</span><span>Sign out</span></a>
  </nav>
  <div class="adm-side-foot"><i></i><b>System online</b><br>
  <span class="small muted">Pura user panel yahin se control hota hai.</span></div>
</aside>

<nav class="adm-bottomnav" aria-label="Admin main sections">
  <?php foreach ([['/admin','⌂','Home'],['/admin/workspaces','🗂','Panels'],
      ['/admin/daily','🎬','Daily-15'],['/admin/analytics','📊','Analytics'],
      ['/admin/settings','⚙','Settings']] as [$admBHref,$admBIc,$admBLabel]): ?>
  <a href="<?= e($admBHref) ?>" class="<?= $admPath === $admBHref ? 'on' : '' ?>">
    <span class="adm-bic"><?= $admBIc ?></span><span><?= $admBLabel ?></span></a>
  <?php endforeach; ?>
</nav>
<script>
/* fix332: sidebar sirf three-lines (burger) click par open, page
   select / cross (X) / bahir click / Escape par close. Document
   delegation + guard: SPA soft-nav ke baad naya _nav DOM aaye to
   bhi burger/cross kaam karein (inline script dobara nahi chalta). */
(function(){if(window.__admNavBound)return;window.__admNavBound=true;
function side(){return document.getElementById('admSide');}
function open(){var s=side(),sc=document.getElementById('admScrim'),
b=document.getElementById('admBurger');if(!s)return;
s.classList.add('open');if(sc){sc.hidden=false;sc.classList.add('show');}
if(b)b.setAttribute('aria-expanded','true');document.body.style.overflow='hidden';}
function close(){var s=side(),sc=document.getElementById('admScrim'),
b=document.getElementById('admBurger');if(s)s.classList.remove('open');
if(sc){sc.classList.remove('show');sc.hidden=true;}
if(b)b.setAttribute('aria-expanded','false');document.body.style.overflow='';}
document.addEventListener('click',function(e){
if(e.target.closest('#admBurger')){open();return;}
if(e.target.closest('#admClose')||e.target.closest('#admScrim')){close();return;}
var s=side();if(s&&s.classList.contains('open')&&e.target.closest('#admSide a'))close();});
document.addEventListener('keydown',function(e){if(e.key==='Escape')close();});
document.addEventListener('input',function(e){
if(!e.target.closest||!e.target.closest('#admSearch'))return;
var s=side();if(!s)return;var v=e.target.value.trim().toLowerCase();
s.querySelectorAll('.adm-menu a').forEach(function(a){
a.style.display=(!v||a.textContent.toLowerCase().indexOf(v)>-1)?'':'none';});
s.querySelectorAll('.adm-group').forEach(function(g){g.style.display=v?'none':'';});});
/* fix331: count-up animation khatam (user order). */
})();
</script>
