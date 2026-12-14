<?php // fix198: maintenance / section-off page (user panel). ?>
<p class="eyebrow">Insight Studio</p>
<h1 class="display">Under <span class="grad">maintenance</span></h1>
<div class="card">
  <p><?= e($message ?? 'Insight Studio is under maintenance. Please try again shortly.') ?></p>
  <p class="small muted">Admin ne user panel abhi band rakha hai. Thodi der baad dobara try karein.</p>
  <p><a class="btn btn-sm btn-ghost" href="/dashboard">Studio Panel</a>
     <a class="btn btn-sm btn-ghost" href="/logout">Sign out</a></p>
</div>
