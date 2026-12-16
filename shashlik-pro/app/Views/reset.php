<?php
/**
 * Parolni tiklash. $token bo‘lsa — yangi parol formasi; bo‘lmasa — havola so‘rash formasi.
 * @var string $token
 */
?>
<main class="auth-page">
  <section class="auth-card" aria-labelledby="reset-title">
    <div class="brand">
      <span class="brand-mark" aria-hidden="true">SP</span>
      <div>
        <h1 id="reset-title" class="brand-title">Parolni tiklash</h1>
        <p class="muted">SHASHLIK PRO</p>
      </div>
    </div>

    <?php if ($token === ''): ?>
      <form id="forgot-form" class="form" novalidate>
        <label class="field">
          <span class="field-label">Login yoki email</span>
          <input name="identifier" type="text" autocomplete="username" required maxlength="190" autofocus>
        </label>
        <div class="form-alert" role="status" hidden></div>
        <button class="btn btn-primary btn-block" type="submit">Tiklash havolasini yuborish</button>
      </form>
      <p class="auth-links"><a href="<?= h($base) ?>/login">Kirish sahifasiga qaytish</a></p>
    <?php else: ?>
      <form id="reset-form" class="form" novalidate data-token="<?= h($token) ?>">
        <label class="field">
          <span class="field-label">Yangi parol</span>
          <input name="password" type="password" autocomplete="new-password" required minlength="10" maxlength="72">
          <span class="field-error" data-error-for="password"></span>
          <span class="field-hint">Kamida 10 belgi, harf va raqam. 72 belgidan oshmasin.</span>
        </label>
        <label class="field">
          <span class="field-label">Parolni takrorlang</span>
          <input name="password_confirm" type="password" autocomplete="new-password" required maxlength="72">
          <span class="field-error" data-error-for="password_confirm"></span>
        </label>
        <div class="form-alert" role="alert" hidden></div>
        <button class="btn btn-primary btn-block" type="submit">Parolni saqlash</button>
      </form>
      <p class="auth-links"><a href="<?= h($base) ?>/login">Kirish sahifasiga qaytish</a></p>
    <?php endif; ?>
  </section>
</main>
