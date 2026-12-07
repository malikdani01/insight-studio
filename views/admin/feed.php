<?php // Admin Panel — Home / Friends feed settings (Step 9). Owner/admin only (route-enforced). ?>
<p class="eyebrow">Admin Panel</p>
<h1 class="display">Feed <span class="grad">settings</span></h1>
<p class="lede">Which fetched profiles feed the Home and Friends feeds, and whether each counts as followed or suggested in Friends. Both feeds pick 25 reels a day from the system's own fetched videos, shuffled fresh each morning — a different shuffle in each feed.</p>

<p><a href="/admin/keys">← Back to Access keys</a> · <a href="/admin/backup">Backup →</a> · <a href="/dashboard">← Back to Dashboard</a></p>

<div class="card">
  <h3>Today's picks (<?= e(date('Y-m-d')) ?>)</h3>
  <p>Home: <b><?= (int)(($home ?? [])['count'] ?? 0) ?> reels</b> · Friends: <b><?= (int)(($friends ?? [])['count'] ?? 0) ?> reels</b></p>
  <form method="post" action="/admin/feed" style="display:flex;gap:10px;flex-wrap:wrap">
    <input type="hidden" name="csrf" value="<?= e(Csrf::token()) ?>">
    <button type="submit" name="action" value="regen_home">Re-shuffle today's Home feed</button>
    <button type="submit" name="action" value="regen_friends">Re-shuffle today's Friends feed</button>
  </form>
  <p class="small">Re-shuffling picks a new random set for today. The feeds re-shuffle on their own every morning.</p>
</div>

<div class="card">
  <h3>Profiles in the feeds (<?= count($profiles ?? []) ?>)</h3>
  <?php if (empty($profiles)): ?>
    <p>No profiles fetched yet. Fetch a profile from <a href="/boards/new?tab=profile">Create → TikTok Profile Link</a> and it will appear here.</p>
  <?php else: ?>
  <form method="post" action="/admin/feed">
    <input type="hidden" name="csrf" value="<?= e(Csrf::token()) ?>">
    <div style="overflow-x:auto">
    <table style="width:100%;border-collapse:collapse">
      <thead><tr style="text-align:left"><th>Profile</th><th>Videos</th><th>In Home</th><th>In Friends</th><th>Friends status</th><th>Backfill</th></tr></thead>
      <tbody>
      <?php foreach ($profiles as $p): ?>
        <?php $pid = (int)$p['id']; $s = ($settings ?? [])[$pid] ?? ['include_home' => true, 'include_friends' => true, 'friends_status' => 'suggested']; ?>
        <tr style="border-top:1px solid var(--hatch-widget-border, #ddd)">
          <td><a href="/profiles/<?= $pid ?>"><?= e((string)($p['display_name'] ?: '@' . $p['username'])) ?></a><br><span class="small">@<?= e((string)$p['username']) ?></span></td>
          <td><?= count(is_array($p['videos'] ?? null) ? $p['videos'] : []) ?></td>
          <td><input type="checkbox" name="home_<?= $pid ?>" value="1"<?= !empty($s['include_home']) ? ' checked' : '' ?>></td>
          <td><input type="checkbox" name="friends_<?= $pid ?>" value="1"<?= !empty($s['include_friends']) ? ' checked' : '' ?>></td>
          <td><select name="status_<?= $pid ?>">
            <option value="suggested"<?= ($s['friends_status'] ?? '') === 'suggested' ? ' selected' : '' ?>>Suggested (shows Follow row)</option>
            <option value="followed"<?= ($s['friends_status'] ?? '') === 'followed' ? ' selected' : '' ?>>Followed (no Follow row)</option>
          </select></td>
          <td><button type="submit" name="action" value="backfill_profile" formaction="/admin/feed" formmethod="post" onclick="this.form.profile_id.value=<?= $pid ?>;return true;">Backfill from freshest</button></td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
    </div>
    <input type="hidden" name="profile_id" value="">
    <p style="margin-top:12px"><button type="submit" name="action" value="save">Save feed settings</button></p>
  </form>
  <?php endif; ?>
</div>

<div class="card">
  <h3>What these feeds are</h3>
  <p class="small">Home (For You) and Friends show the system's own fetched videos — the videos already stored for the profiles above — shuffled fresh every day. They are <b>not</b> a live TikTok feed, and the Inbox chats are demo content that re-randomizes on every profile fetch: real TikTok DMs can never be fetched by any API, so no chat is ever presented as a real fetched DM.</p>
</div>
