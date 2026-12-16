<?php
/** Kirish sahifasi. Forma auth.js orqali /api/auth/login ga yuboriladi. */
?>
<main class="auth-page">
  <section class="auth-card" aria-labelledby="login-title">
    <div class="brand">
      <span class="brand-mark" aria-hidden="true">SP</span>
      <div>
        <h1 id="login-title" class="brand-title">SHASHLIK PRO</h1>
        <p class="muted">Boshqaruv paneli</p>
      </div>
    </div>

    <form id="login-form" class="form" novalidate>
      <label class="field">
        <span class="field-label">Login yoki email</span>
        <input name="identifier" type="text" autocomplete="username" required maxlength="190" autofocus>
        <span class="field-error" data-error-for="identifier"></span>
      </label>
      <label class="field">
        <span class="field-label">Parol</span>
        <input name="password" type="password" autocomplete="current-password" required maxlength="1024">
        <span class="field-error" data-error-for="password"></span>
      </label>
      <div class="form-alert" role="alert" hidden></div>
      <button class="btn btn-primary btn-block" type="submit">Kirish</button>
    </form>

    <p class="auth-links">
      <a href="<?= h($base) ?>/reset">Parolni unutdingizmi?</a>
    </p>
    <p class="auth-foot muted">Telegram orqali: botdagi “Mini App” tugmasidan kiring.</p>
  </section>
</main>
