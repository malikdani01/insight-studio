<?php // First-run owner setup. Only available when no active access keys exist yet. ?>
<div class="login-wrap">
  <div class="login-mark"><img class="logo" src="/app-icons/icon-192.png" alt="Insights Editor"><span class="ls">STUDIO&nbsp;·&nbsp;PANEL</span></div>
  <div class="card login-card">
    <h1 class="display">Set up the <span class="grad">studio</span></h1>
    <p class="lede">Create the workspace owner and their access key. This runs once — there is no default key. Sign-in is by access key only; email is optional and only kept as a record.</p>
    <?php if (!empty($error)): ?><div class="flash err"><?= e($error) ?></div><?php endif; ?>
    <form method="post" action="/setup">
      <?= Csrf::field() ?>
      <label class="fl" for="name">Display name</label>
      <input class="in" id="name" name="name" required placeholder="e.g. Swati" value="<?= e($_POST['name'] ?? '') ?>">
      <label class="fl" for="email">Email (optional — record only, never used to sign in)</label>
      <input class="in" id="email" name="email" type="email" placeholder="you@example.com" value="<?= e($_POST['email'] ?? '') ?>">
      <label class="fl">Owner access key</label>
      <div style="display:flex;gap:16px;margin-bottom:8px">
        <label><input type="radio" name="key_mode" value="random" <?= (($_POST['key_mode'] ?? 'random') === 'random') ? 'checked' : '' ?>> Random — generate for me</label>
        <label><input type="radio" name="key_mode" value="manual" <?= (($_POST['key_mode'] ?? '') === 'manual') ? 'checked' : '' ?>> Manual — I choose the key</label>
      </div>
      <input class="in" id="manual_key" name="manual_key" type="text" placeholder="Only for Manual: 8–64 chars, letters, numbers, - _"
             value="<?= e($_POST['manual_key'] ?? '') ?>">
      <p class="small muted">Your key is shown once after creation. Save it somewhere safe — it will never be shown again.</p>
      <div style="height:18px"></div>
      <button class="btn btn-block" type="submit">Create owner &amp; access key &nbsp;→</button>
    </form>
  </div>
  <p class="login-foot">The owner can create keys for the team afterwards from the Admin Panel.</p>
</div>
<script>
document.querySelectorAll('input[name="key_mode"]').forEach(function (r) {
  r.addEventListener('change', function () {
    document.getElementById('manual_key').disabled = document.querySelector('input[name="key_mode"]:checked').value !== 'manual';
  });
});
document.getElementById('manual_key').disabled = (document.querySelector('input[name="key_mode"]:checked') || {}).value !== 'manual';
</script>
