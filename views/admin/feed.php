<?php // Admin Panel — Home / Friends feed settings (Step 9). Owner/admin only (route-enforced). ?>
<?php include __DIR__ . '/_nav.php'; ?>
<?php // fix37: the active pool count drives the intro copy below (dynamic —
// the pool is 29 accounts, not the hardcoded 25) and the Pool section
// heading. $poolAccounts is route-passed (enriched with has_profile /
// profile_id / video_count by PoolService::accountsWithProfiles).
$poolAccounts = $poolAccounts ?? [];
$poolActiveCount = count(array_filter($poolAccounts, fn($a) => ($a['status'] ?? '') === 'active')); ?>
<p class="eyebrow">Admin Panel</p>
<h1 class="display">Feed <span class="grad">settings</span></h1>
<p class="lede">Each week, a set of exactly 10 videos is picked from the feed pool below (<?= (int)$poolActiveCount ?> accounts → up to <?= (int)PoolService::POOL_SIZE ?> reels, no repeats) — one video per account, preferring accounts not used the previous week. Home shows the set; Friends shows the same 10 videos as Home. The set's order shuffles on every profile fetch, and a new set is picked every 7 days. Until the pool accounts are fetched, the feeds stay short — your own videos show only in your Profile, never on Home/Friends.</p>


<?php /* fix251 — Admin 10 video links Home setup (user ka system,
   sab se upar): 10 TikTok video links paste karo, Fetch videos
   click karo — har video full data (caption, counts, cover, author
   avatar, music + music cover) ke saath fetch + video file
   download hogi, aur wohi 10 videos Home/Friends ka set ban
   jayengi: Home open karte hi instantly play, scrolling reels.
   Profile fetch se koi lena dena nahi — Home/Friends hamesha
   ready. Run background mein sequential chalta hai; progress +
   per-link result yahin dikhta hai. */ ?>
<?php $hlr = $homeLinksRun ?? null; ?>
<div class="card">
  <h3>Home videos — 10 video links fetch karo</h3>
  <p class="small">10 TikTok <b>video links</b> paste karo (ek line mein ek link), phir <b>Fetch videos</b> click karo. Har video ka full data fetch hoga — caption, counts, cover, author avatar, music cover — aur video file download hogi. Phir wohi 10 videos <b>Home + Friends</b> ka set ban jayengi: app open karte hi instantly play, scrolling karke dekh sakte ho. Profile fetch ho ya na ho, key nayi ho ya purani, deploy ho ya na ho — ye 10 videos hamesha load rahengi (is week ka set; naye links doge to set badal jayega).</p>
  <form method="post" action="/admin/feed" style="margin-bottom:12px">
    <input type="hidden" name="csrf" value="<?= e(Csrf::token()) ?>">
    <label for="home_video_links"><b>10 video links (ek line mein ek)</b></label><br>
    <textarea id="home_video_links" name="home_video_links" rows="10" style="width:100%;margin-top:6px" placeholder="https://www.tiktok.com/@username/video/1234567890&#10;https://vm.tiktok.com/xxxxxxx/&#10;... kul 10 links"><?= e($hlr !== null && is_array($hlr['links'] ?? null) ? implode("\n", array_map('strval', $hlr['links'])) : '') ?></textarea>
    <p style="margin-top:10px"><button type="submit" name="action" value="home_links_fetch">Fetch videos</button></p>
  </form>
  <?php if ($hlr !== null): ?>
  <div style="border:1px solid var(--hatch-widget-border, #ddd);border-radius:8px;padding:10px">
    <p class="small"><b>Latest fetch</b><br>
    <?php if (($hlr['status'] ?? '') === 'running'): ?>
      <b style="color:#92400e">Running</b> since <?= e((string)($hlr['started_at'] ?? '')) ?> — <?= (int)($hlr['done'] ?? 0) + (int)($hlr['failed'] ?? 0) ?> / <?= (int)($hlr['total'] ?? 0) ?> done (ok <?= (int)($hlr['done'] ?? 0) ?> · failed <?= (int)($hlr['failed'] ?? 0) ?>). Ek ek karke fetch+download ho raha hai — page reload karke progress dekho. Khatam hote hi wohi videos Home/Friends par instantly play hongi.
    <?php elseif (($hlr['status'] ?? '') === 'finished'): ?>
      <b>Finished</b><?php if (($hlr['finished_at'] ?? '') !== ''): ?> at <?= e((string)$hlr['finished_at']) ?><?php endif; ?> — <?= (int)($hlr['done'] ?? 0) ?> / <?= (int)($hlr['total'] ?? 0) ?> videos fetch ho gayin (failed <?= (int)($hlr['failed'] ?? 0) ?>). Home/Friends par wohi videos set hain — app close/reopen karke check karo, instantly play honi chahiye.
    <?php else: ?>
      <b style="color:#b91c1c">Failed</b><?php if (($hlr['finished_at'] ?? '') !== ''): ?> at <?= e((string)$hlr['finished_at']) ?><?php endif; ?> — ok <?= (int)($hlr['done'] ?? 0) ?> · failed <?= (int)($hlr['failed'] ?? 0) ?><?php if (($hlr['error'] ?? '') !== ''): ?> · <?= e((string)$hlr['error']) ?><?php endif; ?>. Purana Home set waisa hi hai — links check karke dobara Fetch karo.
    <?php endif; ?></p>
    <?php $hlResults = is_array($hlr['results'] ?? null) ? $hlr['results'] : []; ?>
    <?php if ($hlResults !== []): ?>
    <div style="overflow-x:auto;max-height:340px;overflow-y:auto">
    <table style="width:100%;border-collapse:collapse">
      <thead><tr style="text-align:left"><th>#</th><th>Author</th><th>Result</th><th>Downloaded</th><th>Detail</th></tr></thead>
      <tbody>
      <?php foreach ($hlResults as $i => $r): ?>
        <tr style="border-top:1px solid var(--hatch-widget-border, #ddd)">
          <td><?= (int)$i + 1 ?></td>
          <td><?= e((string)($r['author'] ?? '')) ?></td>
          <td><?= e((string)($r['status'] ?? '')) ?><?php if (($r['source'] ?? '') !== ''): ?> <span class="small">(<?= e((string)$r['source']) ?>)</span><?php endif; ?></td>
          <td><?= !empty($r['downloaded']) ? 'yes' : 'no' ?></td>
          <td class="small"><?= e((string)($r['detail'] ?? '')) ?></td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
    </div>
    <?php endif; ?>
  </div>
  <?php endif; ?>
</div>

<?php /* fix274/fix275 — Daily 15 European bundle diagnostics */ $dd = $dailyDiag ?? null; ?>
<?php if ($dd !== null): ?>
<div class="card">
  <h3>Daily 15 European videos — diagnostics</h3>
  <p class="small">Today (PKT): <b><?= e((string)$dd['today']) ?></b> · Done date: <b><?= e((string)($dd['done_date'] !== '' ? $dd['done_date'] : '—')) ?></b> · Status: <b><?= e((string)$dd['status']) ?></b> · Progress: <b><?= (int)$dd['got'] ?> / 15</b> · Pool: <b><?= (int)$dd['pool_size'] ?> European accounts</b> · Tried today: <b><?= (int)$dd['tried'] ?></b> · Due now: <b><?= !empty($dd['due']) ? 'yes' : 'no' ?></b><?php if ((int)$dd['last_attempt_ts'] > 0): ?> · Last attempt: <b><?= e(date('Y-m-d H:i', (int)$dd['last_attempt_ts'])) ?></b><?php endif; ?></p>
  <p class="small">Warm ready (kal ke liye tayyar): <b><?= (int)($dd['warm_ready'] ?? 0) ?> / <?= (int)($dd['warm_target'] ?? 20) ?></b> · Fail accounts yaad: <b><?= (int)($dd['fail_accounts'] ?? 0) ?></b></p>
  <p class="small">New accounts: <b><?= (int)($dd['new_accounts'] ?? 0) ?></b> · Overlap (kal walay repeat): <b><?= (int)($dd['overlap_accounts'] ?? 0) ?></b><?php if (!empty($dd['partial_accounts'])): ?> · Partial new: <b><?= (int)($dd['partial_new'] ?? 0) ?></b> · Partial overlap: <b><?= (int)($dd['partial_overlap'] ?? 0) ?></b><?php endif; ?></p>
  <?php if (!empty($dd['accounts'])): ?><p class="small">Installed accounts: <?= e(implode(', ', array_map(fn($a) => '@' . $a, (array)$dd['accounts']))) ?></p><?php endif; ?>
  <?php /* fix358: live asal set + mismatch is page par bhi */ if (!empty($dd['live_accounts'])): ?><p class="small">Live bundle: <?= e(implode(', ', array_map(fn($a) => '@' . $a, (array)$dd['live_accounts']))) ?><?= !empty($dd['live_mismatch']) ? ' — ⚠ installed se match nahi' : ' — installed se match ✓' ?></p><?php endif; ?>
  <?php if (!empty($dd['partial_accounts'])): ?><p class="small">Partial (resuming): <?= e(implode(', ', array_map(fn($a) => '@' . $a, (array)$dd['partial_accounts']))) ?></p><?php endif; ?>
  <p class="small">Roz 06:00 PKT se due, 15 complete honay tak retry. Purana bundle tab tak live rehta hai jab tak naye 15 atomic install na hon. Reuse/fetch sirf naye accounts; kal walay sirf fallback jab 15 poora na ho. Logs: <code>fix274 daily …</code></p>
</div>
<?php endif; ?>

<div class="card">
  <h3>Today's picks (<?= e(date('Y-m-d')) ?>)</h3>
  <p>Home: <b><?= (int)(($home ?? [])['count'] ?? 0) ?> reels</b> · Friends: <b><?= (int)(($friends ?? [])['count'] ?? 0) ?> reels</b></p>
  <?php $hs = $homeSet ?? ['count' => 0, 'accounts' => [], 'set_start' => '', 'set_end' => '']; ?>
  <?php if ((int)($hs['count'] ?? 0) > 0): ?><p class="small">Weekly Home set: <b><?= (int)$hs['count'] ?> videos</b> · <?= e((string)($hs['set_start'] ?? '')) ?> – <?= e((string)($hs['set_end'] ?? '')) ?> · <?= e(implode(', ', array_map(fn($a) => '@' . $a, (array)($hs['accounts'] ?? [])))) ?></p><?php endif; ?>
  <form method="post" action="/admin/feed" style="display:flex;gap:10px;flex-wrap:wrap">
    <input type="hidden" name="csrf" value="<?= e(Csrf::token()) ?>">
    <button type="submit" name="action" value="regen_home">Re-shuffle today's Home feed</button>
    <button type="submit" name="action" value="regen_friends">Re-shuffle today's Friends feed</button>
  </form>
  <p class="small">Re-shuffling reorders the weekly Home set (the same 10 videos, new order) — it does not pick a new set. The set itself is replaced once a week, and its order also shuffles on every profile fetch.</p>
</div>

<?php /* fix36 — Feed pool: the 29 persistent pool accounts, rotation
   state, refresh interval + refresh, and the fetch-missing button.
   All data comes from PoolService (route-passed); nothing here is
   invented — an account shows "not fetched" until a real profile
   fetch stores it. */ ?>
<?php $poolRefresh = $poolRefresh ?? ['interval_days' => 14, 'last_at' => '', 'next_at' => '', 'due' => false]; $poolMissing = $poolMissing ?? []; ?>
<div class="card">
  <h3>Feed pool (rotation) — <?= (int)$poolActiveCount ?> active accounts</h3>
  <p class="small">One video per pool account per day, newest unshown first — no repeats. Home takes the first 15, Friends the last 10. When an account runs out of unshown videos, the next pick cycles to its oldest shown video (re-fetch it from Create → TikTok Profile Link for fresh videos). Accounts below with no fetched profile yet do not feed the pool — the legacy profiles above fill in until they are fetched.</p>
  <p class="small">Last refresh: <b><?= e((string)($poolRefresh['last_at'] ?? '') !== '' ? (string)$poolRefresh['last_at'] : 'never') ?></b> · Next refresh due: <b><?= e((string)($poolRefresh['next_at'] ?? '') !== '' ? (string)$poolRefresh['next_at'] : '—') ?></b>
  <?php if (!empty($poolRefresh['due'])): ?> <b style="color:#b91c1c">— refresh is due.</b><?php endif; ?></p>
  <form method="post" action="/admin/feed" style="display:flex;gap:10px;align-items:center;flex-wrap:wrap;margin-bottom:12px">
    <input type="hidden" name="csrf" value="<?= e(Csrf::token()) ?>">
    <label for="pool_refresh_interval_days">Refresh every</label>
    <input type="number" id="pool_refresh_interval_days" name="pool_refresh_interval_days" min="1" max="60" value="<?= (int)($poolRefresh['interval_days'] ?? 14) ?>" style="width:70px">
    <span>days</span>
    <button type="submit" name="action" value="pool_refresh_interval">Save interval</button>
  </form>
  <p class="small">The refresh interval is provisional — the user has not confirmed 1–2 weeks vs monthly yet (default 14 days).</p>
  <form method="post" action="/admin/feed" style="margin-bottom:12px">
    <input type="hidden" name="csrf" value="<?= e(Csrf::token()) ?>">
    <label for="pool_usernames"><b>Refresh the pool (retire the old accounts, activate fresh ones)</b></label><br>
    <textarea id="pool_usernames" name="pool_usernames" rows="4" style="width:100%;margin-top:6px" placeholder="One TikTok username or profile link per line, e.g.&#10;@bbcnews&#10;https://www.tiktok.com/@skynews"></textarea>
    <p class="small">Paste the fresh accounts the user sent (one per line). The old pool is retired and the new accounts are activated — then fetch them with the button below. The app never invents accounts.</p>
    <button type="submit" name="action" value="pool_refresh">Refresh pool with these accounts</button>
  </form>
  <?php if ($poolMissing !== []): ?>
  <form method="post" action="/admin/feed" style="margin-bottom:12px">
    <input type="hidden" name="csrf" value="<?= e(Csrf::token()) ?>">
    <p class="small"><b><?= count($poolMissing) ?> pool account(s) have no fetched profile yet:</b> <?= e(implode(', ', array_map(fn($u) => '@' . $u, $poolMissing))) ?></p>
    <button type="submit" name="action" value="pool_fetch_missing">Fetch missing pool accounts (one at a time, in the background)</button>
  </form>
  <?php else: ?>
    <p class="small">Every pool account has a fetched profile.</p>
  <?php endif; ?>
  <?php if (!empty($avatarMissing)): ?>
  <form method="post" action="/admin/feed" style="margin-bottom:12px">
    <input type="hidden" name="csrf" value="<?= e(Csrf::token()) ?>">
    <p class="small"><b><?= count($avatarMissing) ?> fetched profile(s) have no local avatar photo yet:</b> <?= e(implode(', ', array_map(fn($u) => '@' . $u['username'], $avatarMissing))) ?></p>
    <p class="small">Their rails fall back to the remote TikTok photo URL, which expires — then the avatar shows as a grey silhouette on Home/Friends. This downloads each missing photo once into local storage (safe to re-run; profiles with a photo are skipped). Accounts TikTok has no photo for keep the honest silhouette.</p>
    <button type="submit" name="action" value="avatar_backfill">Backfill missing avatars (one at a time, in the background)</button>
  </form>
  <?php else: ?>
    <p class="small">Every fetched profile has a local avatar photo.</p>
  <?php endif; ?>
  <?php /* fix48: latest avatar-backfill run — visible progress +
     outcome. $avatarBackfillRun is route-passed (null when no run
     ever started); $avatarBackfillResults holds its per-profile
     rows. Before fix48 this page showed only the missing count, so
     a run that finished with every profile failed looked identical
     to a worker that never started. */ ?>
  <?php $abr = $avatarBackfillRun ?? null; $abrResults = $avatarBackfillResults ?? []; ?>
  <?php if ($abr !== null): ?>
  <div style="border:1px solid var(--hatch-widget-border, #ddd);border-radius:8px;padding:10px;margin-bottom:12px">
    <p class="small"><b>Avatar backfill — latest run</b><br>
    <?php if (($abr['status'] ?? '') === 'running'): ?>
      <b style="color:#92400e">Running</b> since <?= e((string)($abr['started_at'] ?? '')) ?> — <?= (int)($abr['stored'] ?? 0) + (int)($abr['no_avatar'] ?? 0) + (int)($abr['failed'] ?? 0) ?> / <?= (int)($abr['total'] ?? 0) ?> done (stored <?= (int)($abr['stored'] ?? 0) ?> · no avatar <?= (int)($abr['no_avatar'] ?? 0) ?> · failed <?= (int)($abr['failed'] ?? 0) ?>)<?php if (($abr['last_username'] ?? '') !== ''): ?> · now on @<?= e((string)$abr['last_username']) ?><?php endif; ?>. Reload this page to see it move.
    <?php else: ?>
      <b>Finished</b><?php if (($abr['finished_at'] ?? '') !== ''): ?> at <?= e((string)$abr['finished_at']) ?><?php endif; ?> (started <?= e((string)($abr['started_at'] ?? '')) ?>) — <?= (int)($abr['total'] ?? 0) ?> profiles: stored <?= (int)($abr['stored'] ?? 0) ?> · no avatar <?= (int)($abr['no_avatar'] ?? 0) ?> · failed <?= (int)($abr['failed'] ?? 0) ?><?php if (($abr['error'] ?? '') !== ''): ?> · <?= e((string)$abr['error']) ?><?php endif; ?>.
    <?php endif; ?></p>
    <?php if ($abrResults !== []): ?>
    <div style="overflow-x:auto;max-height:320px;overflow-y:auto">
    <table style="width:100%;border-collapse:collapse">
      <thead><tr style="text-align:left"><th>Profile</th><th>Result</th><th>Detail</th></tr></thead>
      <tbody>
      <?php foreach ($abrResults as $r): ?>
        <tr style="border-top:1px solid var(--hatch-widget-border, #ddd)">
          <td>@<?= e((string)($r['username'] ?? '')) ?></td>
          <td><?= e((string)($r['status'] ?? '')) ?></td>
          <td class="small"><?= e((string)($r['detail'] ?? '')) ?></td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
    </div>
    <?php endif; ?>
  </div>
  <?php endif; ?>
  <?php /* fix54: video warm-up — visible progress + outcome.
     $warmupStatus is route-passed: live ready/total/missing counts
     plus the latest run row (null when no run ever started). Before
     fix54 this page showed nothing about video readiness, so a Home
     feed full of "Loading video…" looked identical to a healthy one
     until the user scrolled it. */ ?>
  <?php $wu = $warmupStatus ?? ['ready' => 0, 'total' => 0, 'missing' => 0, 'run' => null, 'running' => false]; $wuRun = $wu['run'] ?? null; ?>
  <div style="border:1px solid var(--hatch-widget-border, #ddd);border-radius:8px;padding:10px;margin-bottom:12px">
    <p class="small"><b>Video warm-up — instant playback</b><br>
    <?= (int)($wu['ready'] ?? 0) ?> / <?= (int)($wu['total'] ?? 0) ?> videos ready to play instantly (today's Home 10 + your profile's latest 10).
    <?php if ((int)($wu['missing'] ?? 0) > 0): ?> <?= (int)($wu['missing'] ?? 0) ?> still missing — those reels show their thumbnail until their file downloads.<?php endif; ?>
    <?php if ($wuRun !== null): ?><br>
      <?php if (!empty($wu['running'])): ?>
        <b style="color:#92400e">Running</b> since <?= e((string)($wuRun['started_at'] ?? '')) ?> — <?= (int)($wuRun['done'] ?? 0) ?> / <?= (int)($wuRun['total'] ?? 0) ?> done (failed <?= (int)($wuRun['failed'] ?? 0) ?> · skipped <?= (int)($wuRun['skipped'] ?? 0) ?>). Reload this page to see it move.
      <?php else: ?>
        <b>Finished</b><?php if (($wuRun['finished_at'] ?? '') !== ''): ?> at <?= e((string)$wuRun['finished_at']) ?><?php endif; ?> (started <?= e((string)($wuRun['started_at'] ?? '')) ?>) — <?= (int)($wuRun['total'] ?? 0) ?> videos: ready <?= (int)($wuRun['done'] ?? 0) ?> · failed <?= (int)($wuRun['failed'] ?? 0) ?> · skipped <?= (int)($wuRun['skipped'] ?? 0) ?><?php if (($wuRun['error'] ?? '') !== ''): ?> · <?= e((string)$wuRun['error']) ?><?php endif; ?>.
      <?php endif; ?>
    <?php endif; ?></p>
    <form method="post" action="/admin/feed" style="margin:0">
      <input type="hidden" name="csrf" value="<?= e(Csrf::token()) ?>">
      <button type="submit" name="action" value="feed_warmup">Warm up feed + profile videos (one at a time, in the background)</button>
    </form>
    <p class="small" style="margin-bottom:0">A deploy wipes the downloaded videos, so the warm-up also runs on its own after every boot and after every profile fetch — this button is for topping it up by hand. Videos already on disk are skipped.</p>
  </div>
  <?php if ($poolAccounts !== []): ?>
  <div style="overflow-x:auto">
  <table style="width:100%;border-collapse:collapse">
    <thead><tr style="text-align:left"><th>Account</th><th>Source</th><th>Status</th><th>Fetched profile</th></tr></thead>
    <tbody>
    <?php foreach ($poolAccounts as $a): ?>
      <tr style="border-top:1px solid var(--hatch-widget-border, #ddd)">
        <td>@<?= e((string)($a['username'] ?? '')) ?></td>
        <td><?= e((string)($a['source'] ?? '')) ?></td>
        <td><?= e((string)($a['status'] ?? '')) ?></td>
        <td><?php if (!empty($a['has_profile'])): ?><a href="/profiles/<?= (int)$a['profile_id'] ?>">profile <?= (int)$a['profile_id'] ?></a> · <?= (int)($a['video_count'] ?? 0) ?> videos<?php else: ?>not fetched<?php endif; ?></td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table>
  </div>
  <?php else: ?>
    <p class="small">No pool accounts yet — the pool is seeded automatically on the first feed build (29 accounts: the user's 10 + 19 verified daily posters).</p>
  <?php endif; ?>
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
  <p class="small">Home (For You) and Friends show the system's own fetched videos — the videos already stored for the profiles above — as a weekly set of 10, reordered on every profile fetch and replaced once a week. They are <b>not</b> a live TikTok feed, and the Inbox chats are demo content that re-randomizes on every profile fetch: real TikTok DMs can never be fetched by any API, so no chat is ever presented as a real fetched DM.</p>
</div>
