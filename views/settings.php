<?php // Screen F — Settings. Sign-in is by access key only; there is no passkey to rotate here. ?>
<p class="eyebrow">Workspace</p>
<h1 class="display"><span class="grad">Settings</span></h1>

<?php if (!empty($announcement)): ?><div class="flash warn"><?= e($announcement) ?></div><?php endif; ?>
<?php if (Auth::isAdmin()): ?>
<div class="card">
  <h3>Admin Panel — Full Control</h3>
  <p>Pura user panel yahan se control karein — sections, Editor Mode locks, profiles, users, keys, feed, inbox, backup.</p>
  <p><a class="btn btn-sm" href="/admin">Open Admin Panel →</a></p>
</div>
<?php endif; ?>

<div class="card">
  <div class="row"><span class="logo" style="width:44px;height:44px">⚿</span>
    <div><h3 style="font-family:'Instrument Serif',Georgia,serif;font-size:26px;font-weight:400">My access keys</h3>
    <p>Sign-in is by access key only. Your keys are listed by their first 8 characters — a full key is shown once, at creation, and never again. Lost a key? Ask an admin to revoke it and create a new one.</p></div>
  </div>
  <?php if (empty($myKeys)): ?>
    <p>No access keys on your account.</p>
  <?php else: ?>
  <table style="width:100%;border-collapse:collapse">
    <thead><tr style="text-align:left"><th>Key prefix</th><th>Role</th><th>Status</th><th>Created</th><th>Last used</th></tr></thead>
    <tbody>
    <?php foreach ($myKeys as $k): ?>
      <tr style="border-top:1px solid #ddd">
        <td><code><?= e($k['key_prefix']) ?>…</code></td>
        <td><?= e($k['role']) ?></td>
        <td><?= e($k['status']) ?></td>
        <td class="small"><?= e($k['created_at']) ?></td>
        <td class="small"><?= e($k['last_used_at'] ?? '—') ?></td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table>
  <?php endif; ?>
  <?php if (Auth::isAdmin()): ?><p><a href="/admin/keys">Manage all access keys (Admin Panel) →</a></p><?php endif; ?>
</div>

<div class="card">
  <h3>Appearance</h3>
  <p>Light or Dark — applies to the whole site, including the analytics board pages. Light is the default (white cards, black text, blue bars). Dark is the black-page board (black page, #1c1c1e cards, #5aa9ff bars). The choice is saved for the workspace and remembered on every device you sign in on — tap once and the page re-renders in the new theme right away.</p>
  <form method="post" action="/settings/theme">
    <?= Csrf::field() ?>
    <div class="seg" role="group" aria-label="Appearance">
      <button type="submit" name="theme" value="light" class="<?= ($theme ?? 'light') === 'light' ? 'on' : '' ?>">☀ Light</button>
      <button type="submit" name="theme" value="dark" class="<?= ($theme ?? 'light') === 'dark' ? 'on' : '' ?>">☾ Dark</button>
    </div>
  </form>
  <p class="small">Current: <b><?= ($theme ?? 'light') === 'dark' ? 'Dark' : 'Light' ?></b></p>
</div>

<div class="card">
  <h3>Profile</h3>
  <form method="post" action="/settings/profile">
    <?= Csrf::field() ?>
    <label class="fl" for="display_name">Display name</label>
    <input class="in" id="display_name" name="display_name" required maxlength="120" value="<?= e($user['display_name']) ?>">
    <label class="fl">Email (record only — not used to sign in)</label>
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
  <p>TikTok link fetch (Apify): <b><?= ApifyClient::configured() ? 'Configured' : 'Not configured' ?></b> — <?php if (Auth::isAdmin()): ?>set the key in <a href="/admin/apify">Admin Panel → Apify settings</a><?php else: ?>ask an admin to set it in Admin Panel → Apify settings<?php endif; ?>, or as <code>APIFY_API_KEY</code> / <code>APIFY_ACTOR_ID</code> environment variables. No key is ever shown here.<br>
  Generate AI / Generate Graphs (Gemini): <b><?= GeminiClient::configured() ? 'Configured' : 'Not configured' ?></b> — <?php if (Auth::isAdmin()): ?>set the key in <a href="/admin/gemini">Admin Panel → Gemini settings</a><?php else: ?>ask an admin to set it in Admin Panel → Gemini settings<?php endif; ?>, or as a <code>GEMINI_API_KEY</code> environment variable. Without a key the local starter formulas are used instead. Gemini never fetches TikTok data and never invents demographics or traffic.<br>
  Official TikTok API: <b>not configured</b> — placeholder only, see docs/api-integration.md. No official endpoints are claimed.</p>
</div>

<div class="card">
  <h3>Sign out</h3>
  <p>End this session on this device.</p>
  <a class="btn btn-danger" href="/logout">Sign out</a>
</div>

<div class="card">
  <h3>About</h3>
  <p>Insight Studio — an independent analytics workspace. Not affiliated with, or endorsed by, TikTok.</p>
</div>
