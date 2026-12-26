<?php // Screen A — "Enter the studio". Key-only sign-in: no email, just the access key. ?>
<div class="login-wrap">
  <div class="login-mark"><img class="logo" src="/app-icons/logo.png" alt="Insights Editor"><span class="ls">STUDIO&nbsp;·&nbsp;PANEL</span></div>
  <div class="card login-card">
    <h1 class="display">Enter the <span class="grad">studio</span></h1>
    <p class="lede">Restricted workspace. Enter your access key to continue.</p>
    <?php if (!empty($error)): ?><div class="flash err"><?= e($error) ?></div><?php endif; ?>
    <form method="post" action="/login">
      <?= Csrf::field() ?>
      <label class="fl" for="access_key">Access Key</label>
      <div style="display:flex;gap:8px">
        <input class="in" id="access_key" name="key" type="password" required autocomplete="current-password"
               placeholder="IS-XXXX-XXXX-XXXX-XXXX" style="flex:1">
        <button type="button" class="btn btn-ghost btn-sm" data-toggle-pass="access_key">Show</button>
      </div>
      <div style="height:18px"></div>
      <button class="btn btn-block" type="submit">Continue &nbsp;→</button>
    </form>
    <a class="btn btn-ghost btn-block adm-login-btn" href="/admin/login">Admin login &nbsp;→</a>
    <div class="shield">🛡 End-to-end encrypted session</div>
  </div>
  <p class="login-foot">Don&rsquo;t have a key? Contact your workspace admin.</p>
  <p class="login-foot small">First run? <a href="/setup">Set up the workspace owner account</a>.</p>
</div>
