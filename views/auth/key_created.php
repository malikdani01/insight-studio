<?php // Show-once page: the plaintext key is rendered here and nowhere else. ?>
<div class="login-wrap">
  <div class="login-mark"><img class="logo" src="/app-icons/icon-192.png" alt="Insights Editor"><span class="ls">STUDIO&nbsp;·&nbsp;PANEL</span></div>
  <div class="card login-card">
    <h1 class="display">Your access key</h1>
    <p class="lede">For <b><?= e($holder_name ?? '') ?></b><?= !empty($holder_email) ? ' (' . e($holder_email) . ')' : '' ?> — role <b><?= e($role ?? '') ?></b>.</p>
    <div class="flash err" style="text-align:left">⚠ Save this key now. It is shown <b>once only</b> and will never be shown again. Only its hash is stored — not even the admin can see it later. If it is lost, revoke this key and create a new one.</div>
    <p style="text-align:center">
      <code id="show-once-key" style="font-size:20px;letter-spacing:1px;word-break:break-all"><?= e($key ?? '') ?></code>
    </p>
    <p style="text-align:center">
      <button type="button" class="btn" id="copy-key-btn">Copy key</button>
      <span id="copy-key-done" class="small muted" style="margin-left:8px"></span>
    </p>
    <p style="text-align:center"><a class="btn btn-block" href="<?= e($continue_url ?? '/dashboard') ?>"><?= e($continue_label ?? 'Continue to Dashboard') ?> &nbsp;→</a></p>
  </div>
</div>
<script>
document.getElementById('copy-key-btn').addEventListener('click', function () {
  var k = document.getElementById('show-once-key').textContent;
  var done = document.getElementById('copy-key-done');
  var finish = function () { done.textContent = 'Copied — save it somewhere safe.'; };
  if (navigator.clipboard && navigator.clipboard.writeText) { navigator.clipboard.writeText(k).then(finish); }
  else {
    var ta = document.createElement('textarea'); ta.value = k; document.body.appendChild(ta);
    ta.select(); try { document.execCommand('copy'); finish(); } catch (e) {}
    document.body.removeChild(ta);
  }
});
</script>
