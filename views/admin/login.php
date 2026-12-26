<?php // fix198: Admin login — Inbox search icon yahan lata hai. ?>
<div class="adm-hero"><div class="adm-crest">♛</div><p class="eyebrow">✦ Royal Admin Panel</p>
<h1 class="display">Admin <span class="grad">login</span></h1>
<p class="lede">Email aur password se Admin Panel kholein — pura user panel yahin se control hota hai.</p>

</div>
<div class="card adm-card">
  <?php if (!empty($error)): ?><div class="flash err"><?= e($error) ?></div><?php endif; ?>
  <?php if (empty($configured)): ?>
    <p><b>Admin setup pending hai.</b> Admin email/password abhi set nahi hai. Pehle access key se login karein, phir Admin Panel → Control Centre mein admin email aur password set karein (ya server env ADMIN_EMAIL_HASH + ADMIN_PASSWORD_HASH set karein). Us ke baad yahi page email/password se khulega.</p>
    <p><a class="btn" href="/login">Access key se login →</a></p>
  <?php else: ?>
  <form method="post" action="/admin/login">
    <?= Csrf::field() ?>
    <label class="fl" for="email">Email</label>
    <input class="in" id="email" name="email" type="email" required autocomplete="username"
           value="<?= e($_POST['email'] ?? '') ?>" placeholder="admin@example.com">
    <label class="fl" for="password">Password</label>
    <input class="in" id="password" name="password" type="password" required autocomplete="current-password"
           placeholder="Admin password">
    <div style="height:14px"></div>
    <button class="btn btn-block" type="submit">Open Admin Panel &nbsp;→</button>
  </form>
  <p class="small muted" style="margin-top:12px">Access key se login karna hai? <a href="/login">Yahan click karein</a>.</p>
  <?php endif; ?>
</div>
