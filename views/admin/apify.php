<?php // Admin Panel — Apify settings (TikTok link fetch). Owner/admin only (route-enforced).
// The full API key is NEVER shown here — only the last 4 characters.
$masked = ApifyClient::maskedKey();
$keySource = ApifyClient::apiKeySource();
$actorDb = Settings::get('apify_actor_id');
$actorValue = $actorDb !== '' ? $actorDb : APIFY_ACTOR_ID;
$actorSource = ApifyClient::actorSource();
$actor2Db = Settings::get('apify_actor2_id');
$actor2Value = $actor2Db !== '' ? $actor2Db : APIFY_ACTOR2_ID;
$actor2Source = ApifyClient::actor2Source();
$budget = ScrapeAnalytics::ledger(); $cap = ScrapeAnalytics::monthlyCapUsd();
?>
<?php include __DIR__ . '/_nav.php'; ?>
<p class="eyebrow">Admin Panel</p>
<h1 class="display">Apify <span class="grad">settings</span></h1>
<p class="lede">Paste your Apify API key and Actor ID here to enable TikTok link fetch. A fetch only ever returns public fields (title, thumbnail, duration, posted date, author, views, likes, comments, shares, saves) — detailed data is never available from a link.</p>


<div class="card">
  <h3>TikTok link fetch — <?= ApifyClient::configured() ? 'Configured' : 'Not configured' ?></h3>
  <?php if (!empty($error)): ?><div class="flash err"><?= e($error) ?></div><?php endif; ?>
  <?php if ($masked !== ''): ?>
    <p>Saved API key: <code><?= e($masked) ?></code> <span class="small muted">(from <?= $keySource === 'database' ? 'this form' : ($keySource === 'user' ? 'your own added key' : 'an environment variable') ?> — the full key is never shown)</span></p>
  <?php else: ?>
    <p>No API key saved yet. Paste one below, or set <code>APIFY_API_KEY</code> as an environment variable.</p>
  <?php endif; ?>
  <p>Actor ID in use: <code><?= e(ApifyClient::actorId()) ?></code> <span class="small muted">(<?= $actorSource === 'database' ? 'from this form' : ($actorSource === 'env' ? 'from an environment variable' : 'default') ?>)</span></p>
  <p>Second Actor ID in use: <code><?= e(ApifyClient::actor2Id()) ?></code> <span class="small muted">(<?= $actor2Source === 'database' ? 'from this form' : ($actor2Source === 'env' ? 'from an environment variable' : 'default') ?> — runs on every video fetch for playable-video fallback)</span></p>

  <p>Maximum public scraping (fix217): <code>socialscrapers/tiktok-scraper</code> + <code>clockworks/tiktok-profile-scraper</code> + <code>clockworks/tiktok-comments-scraper</code> + <code>novi/tiktok-user-info-api</code> + TikWM. Profile fetch top 25 videos, top 10 videos ke comments, hashtags/music/subtitles/top words auto-fill. Owner-only retention/traffic/demographics public scrape se nahi milte — Temporary/Editor Mode.</p>
  <p>Free-cap budget guard: <b>$<?= number_format($budget['spent_usd'],4) ?> / $<?= number_format($cap,2) ?></b> this month (<?= (int)$budget['runs'] ?> runs reserved). Har actor run par <code>maxTotalChargeUsd</code> cap lagta hai; monthly cap hit ho to extra Apify runs skip ho jate hain, charge nahi lagta.</p>
  <form method="post" action="/admin/apify">
    <?= Csrf::field() ?>
    <label class="fl" for="apify_api_key">APIFY_API_KEY</label>
    <input class="in" id="apify_api_key" name="apify_api_key" type="password" autocomplete="off" maxlength="200" placeholder="<?= $masked !== '' ? 'Leave blank to keep the saved key' : 'Paste your Apify API key (apify_api_…)' ?>">
    <p class="small muted">Leave blank to keep the saved key. A new key typed here replaces it. The key is stored in this app&rsquo;s database and is never shown in full anywhere — not on this page, not in logs, not in the audit trail.</p>
    <label class="fl" for="apify_actor_id">APIFY_ACTOR_ID</label>
    <input class="in" id="apify_actor_id" name="apify_actor_id" type="text" maxlength="120" placeholder="socialscrapers/tiktok-scraper" value="<?= e($actorValue) ?>">
    <p class="small muted">Leave as the default <code>socialscrapers/tiktok-scraper</code> unless you use a different Apify TikTok actor. Clearing this field goes back to the environment variable, or the default.</p>
    <label class="fl" for="apify_actor2_id">APIFY_ACTOR2_ID (second actor — playable video fallback)</label>
    <input class="in" id="apify_actor2_id" name="apify_actor2_id" type="text" maxlength="120" placeholder="clockworks/tiktok-scraper" value="<?= e($actor2Value) ?>">
    <p class="small muted">Runs ONLY when the first actor returns no playable video URL — it supplies the video link (counts always stay the first actor&rsquo;s). Leave as the default <code>clockworks/tiktok-scraper</code>. Clearing this field goes back to the environment variable, or the default.</p>
    <div style="height:14px"></div>
    <button class="btn" type="submit">Save Apify settings &nbsp;→</button>
  </form>

  <?php if ($keySource === 'database'): ?>
  <form method="post" action="/admin/apify" style="margin-top:14px" data-confirm="Clear the saved API key? Link fetch will stop working unless an APIFY_API_KEY environment variable is set.">
    <?= Csrf::field() ?>
    <input type="hidden" name="clear_key" value="1">
    <button class="btn btn-ghost btn-sm" type="submit">Clear saved API key</button>
  </form>
  <?php endif; ?>
</div>

<div class="card">
  <h3>Where the key lives — please read</h3>
  <p>Keys saved in this form live in this app&rsquo;s database. <b>On Render Free the database is wiped on every redeploy or restart</b>, so a key saved here can disappear without warning. For a permanent key, set <code>APIFY_API_KEY</code>, <code>APIFY_ACTOR_ID</code> and <code>APIFY_ACTOR2_ID</code> as environment variables in Render (Dashboard → your service → Environment) instead — a key set that way always wins over an empty form, and the form key wins over the environment key when both are set.</p>
  <p>Only public TikTok data is ever fetched from a link. Retention, traffic sources, gender/age/locations, search queries and likes-timing are private owner-only TikTok Studio data — they come from your own CSV export or manual entry in Editor Mode, never from Apify.</p>
</div>
