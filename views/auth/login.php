<?php // Screen A — "Enter the studio" (reference login screenshot). ?>
<div class="login-wrap">
  <div class="login-mark"><span class="logo">✦</span><span class="ls">STUDIO&nbsp;·&nbsp;PANEL</span></div>
  <div class="card login-card">
    <h1 class="display">Enter the <span class="grad">studio</span></h1>
    <p class="lede">Restricted workspace. Provide your passkey to continue.</p>
    <?php if (!empty($error)): ?><div class="flash err"><?= e($error) ?></div><?php endif; ?>
    <form method="post" action="/login">
      <?= Csrf::field() ?>
      <label class="fl" for="email">Email</label>
      <input class="in" id="email" name="email" type="email" required autocomplete="username"
             placeholder="you@example.com" value="<?= e($_POST['email'] ?? '') ?>">
      <label class="fl" for="password">Passkey</label>
      <div style="display:flex;gap:8px">
        <input class="in" id="password" name="password" type="password" required autocomplete="current-password"
               placeholder="••••••••" style="flex:1">
        <button type="button" class="btn btn-ghost btn-sm" data-toggle-pass="password">Show</button>
      </div>
      <div style="height:18px"></div>
      <button class="btn btn-block" type="submit">Continue &nbsp;→</button>
    </form>
    <div class="shield">🛡 End-to-end encrypted session</div>
  </div>
  <p class="login-foot">Don&rsquo;t have a passkey? Contact your workspace admin.</p>
  <p class="login-foot small">First run? <a href="/setup">Set up the workspace owner account</a>.</p>
</div>
