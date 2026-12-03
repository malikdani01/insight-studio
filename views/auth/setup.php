<?php // First-run owner setup. Only available when no users exist yet. ?>
<div class="login-wrap">
  <div class="login-mark"><span class="logo">✦</span><span class="ls">STUDIO&nbsp;·&nbsp;PANEL</span></div>
  <div class="card login-card">
    <h1 class="display">Set up the <span class="grad">studio</span></h1>
    <p class="lede">Create the workspace owner account. This runs once — there is no default passkey.</p>
    <?php if (!empty($error)): ?><div class="flash err"><?= e($error) ?></div><?php endif; ?>
    <form method="post" action="/setup">
      <?= Csrf::field() ?>
      <label class="fl" for="name">Display name</label>
      <input class="in" id="name" name="name" required placeholder="e.g. Swati" value="<?= e($_POST['name'] ?? '') ?>">
      <label class="fl" for="email">Email</label>
      <input class="in" id="email" name="email" type="email" required placeholder="you@example.com" value="<?= e($_POST['email'] ?? '') ?>">
      <label class="fl" for="password">Passkey (password, min 8 characters)</label>
      <input class="in" id="password" name="password" type="password" required minlength="8" autocomplete="new-password" placeholder="••••••••">
      <div style="height:18px"></div>
      <button class="btn btn-block" type="submit">Create owner account &nbsp;→</button>
    </form>
  </div>
  <p class="login-foot">The owner can invite the team afterwards from Team access.</p>
</div>
