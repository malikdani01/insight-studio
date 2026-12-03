<?php // Screen D — Create: "Auto-generate TikTok analytics" (reference create screenshots). ?>
<p><a href="/boards">← Back to archive</a></p>
<p class="eyebrow">New Board</p>
<h1 class="display">Auto-generate <span class="grad">TikTok analytics</span></h1>
<p class="lede">Charts are generated only from data your source actually provides. Anything missing shows as “Not available from this data source” — nothing is invented.</p>

<div class="seg" role="tablist">
  <button type="button" class="on" data-mode="form">Form</button>
  <button type="button" data-mode="link">TikTok link</button>
</div>

<div id="pane-form">
  <form method="post" action="/boards" enctype="multipart/form-data">
    <?= Csrf::field() ?>
    <input type="hidden" name="mode" value="form">
    <div class="card">
      <label class="fl" for="title">Video Title</label>
      <input class="in" id="title" name="title" required placeholder="e.g. Morning routine POV" maxlength="255">
      <div class="grid2">
        <div>
          <label class="fl">Thumbnail</label>
          <input class="in" type="file" name="thumbnail" accept="image/*">
          <div class="field-note">Optional. Stored in the workspace, never shared.</div>
        </div>
        <div>
          <label class="fl">Video (optional)</label>
          <input class="in" type="file" name="video" accept="video/*">
          <div class="field-note">Optional preview file for your own records.</div>
        </div>
      </div>
    </div>

    <div class="card">
      <p class="eyebrow" style="margin-top:0">Performance</p>
      <p class="small">Enter only values from your own records. Leave a field blank if you don’t have that value — it will show as Not available, never guessed.</p>
      <div class="grid2">
        <div><label class="fl" for="views">Views</label><input class="in" id="views" name="views" type="number" min="0" step="1"></div>
        <div><label class="fl" for="avg_watch">Avg watch time (s)</label><input class="in" id="avg_watch" name="avg_watch_time_s" type="number" min="0" step="0.01"></div>
        <div><label class="fl" for="duration">Video duration (s)</label><input class="in" id="duration" name="video_duration_s" type="number" min="0" step="0.01"></div>
        <div><label class="fl" for="followers">New followers</label><input class="in" id="followers" name="new_followers" type="number" min="0" step="1"></div>
        <div><label class="fl" for="likes">Likes</label><input class="in" id="likes" name="likes" type="number" min="0" step="1"></div>
        <div><label class="fl" for="comments">Comments</label><input class="in" id="comments" name="comments" type="number" min="0" step="1"></div>
        <div><label class="fl" for="shares">Shares</label><input class="in" id="shares" name="shares" type="number" min="0" step="1"></div>
        <div><label class="fl" for="saves">Saves</label><input class="in" id="saves" name="saves" type="number" min="0" step="1"></div>
      </div>
      <label class="fl" for="uploaded_at">Uploaded at</label>
      <input class="in" id="uploaded_at" name="uploaded_at" type="datetime-local" value="<?= e(gmdate('Y-m-d\TH:i')) ?>">
      <label class="fl" for="video_url">Video URL</label>
      <input class="in" id="video_url" name="video_url" type="url" placeholder="https://www.tiktok.com/@creator/video/…">
      <label class="fl" for="description">Description / notes</label>
      <textarea class="in" id="description" name="description" rows="2" placeholder="Optional notes about this board."></textarea>
    </div>

    <div class="card">
      <p class="eyebrow" style="margin-top:0">Audience</p>
      <label class="fl" for="country_preset">Country Preset</label>
      <select class="in" id="country_preset" name="country_preset">
        <option>Tier 1 mostly</option>
        <option>Pakistan</option>
        <option>Tier 1 + Pakistan</option>
        <option>Global mix</option>
      </select>
      <div class="field-note">This preset only labels how you describe your own audience data below. It never generates demographics, traffic or locations.</div>
      <label class="fl" for="country_limit">Country Limit</label>
      <input class="in" id="country_limit" name="country_limit" type="number" min="1" max="20" value="6" style="max-width:180px">
      <div class="field-note">Maximum location rows stored from your own data (CSV import or the fields below).</div>
    </div>

    <div class="card">
      <p class="eyebrow" style="margin-top:0">Viewer Split Overrides</p>
      <p class="small">Optional — enter only values from your own records. Leave blank if you don’t have this data.</p>
      <div class="grid2">
        <div><label class="fl" for="ov_new">New viewers %</label><input class="in" id="ov_new" name="ov_new_viewers" type="number" min="0" max="100" step="0.1"></div>
        <div><label class="fl" for="ov_fol">Followers %</label><input class="in" id="ov_fol" name="ov_followers" type="number" min="0" max="100" step="0.1"></div>
        <div><label class="fl" for="ov_male">Male %</label><input class="in" id="ov_male" name="ov_male" type="number" min="0" max="100" step="0.1"></div>
      </div>
      <label class="fl" for="ov_locations">Locations (your own data, one per line: Country: pct)</label>
      <textarea class="in" id="ov_locations" name="ov_locations" rows="3" placeholder="Pakistan: 100"></textarea>
    </div>

    <button class="btn btn-block" type="submit">✦ &nbsp;Generate analytics</button>
    <p class="small" style="text-align:center">Saved as: <b>Manual entry — your own record, not verified by TikTok</b>.</p>
  </form>

  <div class="card">
    <h3>CSV import — your own TikTok Studio export</h3>
    <p>Upload a CSV in the documented template. You will preview every row and confirm before anything is saved. <a href="/docs/csv-template.csv">Download the CSV template</a> · <a href="/boards/csv">Import a CSV</a></p>
  </div>

  <div class="card">
    <h3>Demo dataset</h3>
    <p>Loads two clearly labelled sample boards (DEMO DATA) so you can see the layout. Demo data is never presented as real analytics.</p>
    <form method="post" action="/boards/demo"><?= Csrf::field() ?><button class="btn btn-ghost" type="submit">Load demo dataset</button></form>
  </div>
</div>

<div id="pane-link" hidden>
  <form method="post" action="/boards/fetch">
    <?= Csrf::field() ?>
    <div class="card">
      <label class="fl" for="tiktok_url">TikTok video link</label>
      <input class="in" id="tiktok_url" name="tiktok_url" type="url" required placeholder="https://www.tiktok.com/@creator/video/…">
      <div style="height:14px"></div>
      <button class="btn" type="submit" <?= ApifyClient::configured() ? '' : 'disabled' ?>>Fetch video</button>
      <p style="margin-top:14px">Each fetch runs both Apify actors and uses your Apify balance. Download links expire after a few hours.</p>
      <?php if (!ApifyClient::configured()): ?>
        <div class="flash err">TikTok link fetch is not configured: set <code>APIFY_API_KEY</code> and <code>APIFY_ACTOR_ID</code> in <code>.env</code>. A link fetch only provides public fields (title, thumbnail, duration, posted date, author, views, likes, comments, shares, saves) — detailed data (retention, traffic, demographics) is not available from a link and will show as Not available.</div>
      <?php else: ?>
        <div class="flash ok">Apify is configured. A fetch provides public fields only; detailed data will show as Not available unless you import your own TikTok Studio export (CSV).</div>
      <?php endif; ?>
    </div>
  </form>
</div>
