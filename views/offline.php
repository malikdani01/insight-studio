<?php // Offline fallback page (served by the service worker when offline). ?>
<div class="login-wrap">
  <div class="login-mark"><img class="logo" src="/app-icons/icon-192.png" alt="Insights Editor"><span class="ls">STUDIO&nbsp;·&nbsp;PANEL</span></div>
  <div class="card login-card">
    <h1 class="display">You&rsquo;re <span class="grad">offline</span></h1>
    <p class="lede">Insight Studio needs a connection to load your workspace. Check your connection and try again.</p>
    <button class="btn btn-block" type="button" onclick="location.reload()">Try again</button>
  </div>
</div>
