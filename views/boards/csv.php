<?php // CSV import: upload → validate → preview → confirm. Nothing is saved until confirmed. ?>
<p><a href="/boards/new">← Back to create</a></p>
<p class="eyebrow">Import</p>
<h1 class="display">CSV <span class="grad">import</span></h1>
<p class="lede">Import your own TikTok Studio export. Preview every row first — nothing is saved until you confirm.</p>

<?php if (empty($preview)): ?>
<div class="card">
  <form method="post" action="/boards/csv" enctype="multipart/form-data">
    <?= Csrf::field() ?>
    <label class="fl" for="csvfile">CSV file</label>
    <input class="in" id="csvfile" name="csvfile" type="file" accept=".csv,text/csv" required>
    <p class="small">Template: <a href="/docs/csv-template.csv" download>csv-template.csv</a> — columns are documented in <a href="/docs/csv.md" download>docs/csv.md</a>. Audience and time-series columns are optional and are only stored when your export contains them.</p>
    <div style="height:12px"></div>
    <button class="btn" type="submit">Validate &amp; preview</button>
  </form>
</div>
<?php if (!empty($errors)): ?>
  <div class="flash err"><b>Validation errors:</b><br><?= implode('<br>', array_map('e', $errors)) ?></div>
<?php endif; ?>
<?php else: ?>
  <?php if (!empty($errors)): ?>
    <div class="flash err"><b>Rows with errors were skipped:</b><br><?= implode('<br>', array_map('e', $errors)) ?></div>
  <?php endif; ?>
  <div class="card">
    <h3>Preview — <?= count($preview) ?> valid row(s)</h3>
    <p class="small">Source label on import: <b>CSV import — your own TikTok Studio export</b>.</p>
    <table class="tbl">
      <tr><th>Title</th><th>Views</th><th>Likes</th><th>Comments</th><th>Shares</th><th>Saves</th></tr>
      <?php foreach ($preview as $r): ?>
        <tr><td><?= e($r['title']) ?></td><td><?= e($r['views'] ?? '—') ?></td><td><?= e($r['likes'] ?? '—') ?></td><td><?= e($r['comments'] ?? '—') ?></td><td><?= e($r['shares'] ?? '—') ?></td><td><?= e($r['saves'] ?? '—') ?></td></tr>
      <?php endforeach; ?>
    </table>
    <div style="height:14px"></div>
    <form method="post" action="/boards/csv/confirm">
      <?= Csrf::field() ?>
      <button class="btn" type="submit">Confirm import — save <?= count($preview) ?> board(s)</button>
      <a class="btn btn-ghost" href="/boards/new">Cancel</a>
    </form>
  </div>
<?php endif; ?>
