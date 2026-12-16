<?php
/** Ilova qobig‘i. Sidebar, pastki menyu va sahifalar core/app/pages JS orqali chiziladi. */
?>
<div id="app" class="app-root" data-mode="<?= h($mode) ?>">
  <div class="boot" role="status">
    <div class="boot-mark" aria-hidden="true">SP</div>
    <div class="spinner" aria-hidden="true"></div>
    <p class="muted">Yuklanmoqda…</p>
  </div>
</div>
<div id="toasts" class="toasts" aria-live="polite"></div>
<noscript><p class="noscript">Ilovani ishlatish uchun JavaScript yoqilishi kerak.</p></noscript>
