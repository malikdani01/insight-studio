<?php // Admin Panel — Gemini settings (Generate AI / Generate Graphs). Owner/admin only (route-enforced).
// The full API key is NEVER shown here — only the last 4 characters.
$masked = GeminiClient::maskedKey();
$keySource = GeminiClient::apiKeySource();
?>
<p class="eyebrow">Admin Panel</p>
<h1 class="display">Gemini <span class="grad">settings</span></h1>
<p class="lede">Paste your Gemini API key here so Generate AI and Generate Graphs use Gemini. Gemini only builds starter graphs/curves from the numbers you entered in the form — it never fetches TikTok data and never invents traffic sources, gender, age, locations, search queries or top words.</p>

<p><a href="/admin/keys">← Back to Access keys</a> · <a href="/admin/apify">Apify settings →</a> · <a href="/admin/boards">Boards →</a> · <a href="/admin/backup">Backup →</a></p>

<div class="card">
  <h3>Generate AI / Generate Graphs — <?= GeminiClient::configured() ? 'Configured' : 'Not configured' ?></h3>
  <?php if (!empty($error)): ?><div class="flash err"><?= e($error) ?></div><?php endif; ?>
  <?php if ($masked !== ''): ?>
    <p>Saved API key: <code><?= e($masked) ?></code> <span class="small muted">(from <?= $keySource === 'database' ? 'this form' : 'an environment variable' ?> — the full key is never shown)</span></p>
  <?php else: ?>
    <p>No API key saved yet. Without a key, Generate AI and Generate Graphs use the local starter formulas instead — they still work, they just cannot ask Gemini. Paste a key below, or set <code>GEMINI_API_KEY</code> as an environment variable.</p>
  <?php endif; ?>

  <form method="post" action="/admin/gemini">
    <?= Csrf::field() ?>
    <label class="fl" for="gemini_api_key">GEMINI_API_KEY</label>
    <input class="in" id="gemini_api_key" name="gemini_api_key" type="password" autocomplete="off" maxlength="200" placeholder="<?= $masked !== '' ? 'Leave blank to keep the saved key' : 'Paste your Gemini API key (from Google AI Studio)' ?>">
    <p class="small muted">Leave blank to keep the saved key. A new key typed here replaces it. The key is stored in this app&rsquo;s database and is never shown in full anywhere — not on this page, not in logs, not in the audit trail.</p>
    <div style="height:14px"></div>
    <button class="btn" type="submit">Save Gemini settings &nbsp;→</button>
  </form>

  <?php if ($keySource === 'database'): ?>
  <form method="post" action="/admin/gemini" style="margin-top:14px" data-confirm="Clear the saved Gemini key? Generate AI will fall back to the local starter formulas unless a GEMINI_API_KEY environment variable is set.">
    <?= Csrf::field() ?>
    <input type="hidden" name="clear_key" value="1">
    <button class="btn btn-ghost btn-sm" type="submit">Clear saved API key</button>
  </form>
  <?php endif; ?>
</div>

<div class="card">
  <h3>What Gemini does — and what it never does</h3>
  <p><b>Does:</b> when you fill the Create form partly and click Generate AI, Gemini builds starter curves for the tables you left empty (retention, likes/shares timing, views over time by interpolating between points you entered) and the derived total play time (views × avg watch). Generate Graphs builds only the curves. Every point stays editable in Editor Mode afterwards.</p>
  <p><b>Never:</b> fetch TikTok data (that is Apify&rsquo;s job, public fields only), or invent traffic sources, gender, age, locations, search queries or top words. If you did not enter those, they stay empty and their sections stay hidden.</p>
  <p><b>Where the key lives:</b> keys saved in this form live in this app&rsquo;s database. <b>On Render Free the database is wiped on every redeploy or restart</b>, so a key saved here can disappear without warning. For a permanent key, set <code>GEMINI_API_KEY</code> as an environment variable in Render (Dashboard → your service → Environment) instead.</p>
</div>
