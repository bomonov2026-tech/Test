<?php
/** @var int $status @var string $message @var string $base */
?>
<main class="auth-page">
  <section class="auth-card">
    <p class="error-code"><?= (int) $status ?></p>
    <h1 class="brand-title"><?= $status === 404 ? 'Sahifa topilmadi' : 'Xatolik yuz berdi' ?></h1>
    <p class="muted"><?= h($message) ?></p>
    <p class="auth-links"><a href="<?= h($base) ?>/">Bosh sahifa</a></p>
  </section>
</main>
