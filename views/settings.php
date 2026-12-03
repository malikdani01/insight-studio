<?php // Screen F — Settings (reference "Settings / My passkey" screenshot). ?>
<p class="eyebrow">Workspace</p>
<h1 class="display"><span class="grad">Settings</span></h1>

<div class="card">
  <div class="row"><span class="logo" style="width:44px;height:44px">⚿</span>
    <div><h3 style="font-family:'Instrument Serif',Georgia,serif;font-size:26px;font-weight:400">My passkey</h3>
    <p>Rotate the key you use to sign in.</p></div>
  </div>
  <form method="post" action="/settings/passkey">
    <?= Csrf::field() ?>
    <label class="fl" for="current">Current passkey</label>
    <input class="in" id="current" name="current" type="password" required autocomplete="current-password">
    <label class="fl" for="newpass">New passkey</label>
    <input class="in" id="newpass" name="newpass" type="password" required minlength="8" autocomplete="new-password">
    <div style="height:14px"></div>
    <button class="btn" type="submit">Update</button>
  </form>
</div>

<div class="card">
  <h3>Profile</h3>
  <form method="post" action="/settings/profile">
    <?= Csrf::field() ?>
    <label class="fl" for="display_name">Display name</label>
    <input class="in" id="display_name" name="display_name" required maxlength="120" value="<?= e($user['display_name']) ?>">
    <label class="fl">Email</label>
    <input class="in" type="email" value="<?= e($user['email']) ?>" disabled>
    <div style="height:14px"></div>
    <button class="btn btn-ghost" type="submit">Save profile</button>
  </form>
</div>

<div class="card">
  <h3>Workspace &amp; team</h3>
  <p>Role: <b><?= e($role ?? '') ?></b> · Workspace: <b><?= e($workspace['name'] ?? '') ?></b> (<?= e($workspace['timezone'] ?? '') ?>)</p>
  <p><a href="/team">Team access →</a><?php if (Auth::isAdmin()): ?> · <a href="/admin">Admin area →</a><?php endif; ?></p>
  <h3 style="margin-top:18px">Integrations</h3>
  <p>TikTok link fetch (Apify): <b><?= ApifyClient::configured() ? 'Configured' : 'Not configured' ?></b> — set <code>APIFY_API_KEY</code> / <code>APIFY_ACTOR_ID</code> in <code>.env</code>. No key is ever shown here.<br>
  Official TikTok API: <b>not configured</b> — placeholder only, see docs/api-integration.md. No official endpoints are claimed.</p>
</div>

<div class="card">
  <h3>Sign out</h3>
  <p>End this session on this device.</p>
  <a class="btn btn-danger" href="/logout">Sign out</a>
</div>
