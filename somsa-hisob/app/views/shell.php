<?php
declare(strict_types=1);

use Somsa\Core\Config;

$base = rtrim((string) Config::get('app.base_path', ''), '/');
$name = htmlspecialchars((string) Config::get('app.name', 'SOMSA HISOB'), ENT_QUOTES, 'UTF-8');
$v = '20261222';
?>
<!doctype html>
<html lang="uz">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
  <meta name="color-scheme" content="light">
  <meta name="robots" content="noindex,nofollow">
  <title><?= $name ?></title>
  <link rel="icon" href="<?= $base ?>/assets/img/icon.svg" type="image/svg+xml">
  <link rel="stylesheet" href="<?= $base ?>/assets/css/app.css?v=<?= $v ?>">
  <script src="https://telegram.org/js/telegram-web-app.js"></script>
</head>
<body data-base="<?= htmlspecialchars($base, ENT_QUOTES, 'UTF-8') ?>" data-name="<?= $name ?>">
  <header class="topbar" id="topbar" hidden>
    <div class="topbar-left">
      <button class="icon-btn" id="menuBtn" type="button" aria-label="Menyu" title="Menyu">
        <svg viewBox="0 0 24 24"><path d="M4 7h16M4 12h16M4 17h16"/></svg>
      </button>
      <div class="brand">
      <span class="logo">S</span>
      <div>
        <div class="brand-title"><?= $name ?></div>
        <div class="brand-sub" id="brandSub"></div>
      </div>
      </div>
    </div>
    <div class="topbar-actions">
      <button class="icon-btn admin-only" id="adminBtn" type="button" aria-label="Boshqaruv" title="Boshqaruv">
        <svg viewBox="0 0 24 24"><circle cx="12" cy="12" r="3"/><path d="M19.4 15a1.7 1.7 0 0 0 .3 1.8l.1.1a2 2 0 1 1-2.8 2.8l-.1-.1a1.7 1.7 0 0 0-1.8-.3 1.7 1.7 0 0 0-1 1.5V21a2 2 0 1 1-4 0v-.1a1.7 1.7 0 0 0-1.1-1.5 1.7 1.7 0 0 0-1.8.3l-.1.1a2 2 0 1 1-2.8-2.8l.1-.1a1.7 1.7 0 0 0 .3-1.8 1.7 1.7 0 0 0-1.5-1H3a2 2 0 1 1 0-4h.1a1.7 1.7 0 0 0 1.5-1.1 1.7 1.7 0 0 0-.3-1.8l-.1-.1a2 2 0 1 1 2.8-2.8l.1.1a1.7 1.7 0 0 0 1.8.3H9a1.7 1.7 0 0 0 1-1.5V3a2 2 0 1 1 4 0v.1a1.7 1.7 0 0 0 1 1.5 1.7 1.7 0 0 0 1.8-.3l.1-.1a2 2 0 1 1 2.8 2.8l-.1.1a1.7 1.7 0 0 0-.3 1.8V9a1.7 1.7 0 0 0 1.5 1H21a2 2 0 1 1 0 4h-.1a1.7 1.7 0 0 0-1.5 1z"/></svg>
      </button>
      <button class="icon-btn" id="logoutBtn" type="button" aria-label="Chiqish" title="Chiqish">
        <svg viewBox="0 0 24 24"><path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4"/><path d="M16 17l5-5-5-5"/><path d="M21 12H9"/></svg>
      </button>
    </div>
  </header>

  <main id="app" class="app" aria-live="polite">
    <div class="boot"><div class="spinner"></div><p>Yuklanmoqda…</p></div>
  </main>

  <div class="toast-wrap" id="toasts" aria-live="assertive"></div>
  <div class="sheet-wrap" id="sheetWrap" hidden></div>

  <script src="<?= $base ?>/assets/js/app.js?v=<?= $v ?>" defer></script>
  <script src="<?= $base ?>/assets/js/pages.js?v=<?= $v ?>" defer></script>
</body>
</html>
