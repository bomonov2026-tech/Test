<?php
declare(strict_types=1);

/* Somsa xona — kirish nuqtasi. Barcha so‘rovlar shu fayl orqali o‘tadi. */

require __DIR__ . '/app/bootstrap.php';
require __DIR__ . '/app/api.php';

start_session();

if (isset($_GET['api'])) {
    run_api((string)$_GET['api']);
}

header('Content-Type: text/html; charset=utf-8');
header('X-Robots-Tag: noindex, nofollow');
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: same-origin');
?>
<!doctype html>
<html lang="uz">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1,maximum-scale=1,user-scalable=no">
<meta name="robots" content="noindex,nofollow">
<meta name="theme-color" content="#1c1917">
<title>Somsa xona</title>
<link rel="stylesheet" href="assets/app.css?v=1">
</head>
<body>

<section id="auth" class="auth hidden">
  <form id="authForm" class="acard">
    <div class="logo">🥟</div>
    <h1 id="authTitle">Kirish</h1>
    <p id="authHint" class="hint"></p>
    <input id="pw1" class="pin" type="password" inputmode="numeric" pattern="[0-9]*" data-digits placeholder="Parol (raqamlar)" autocomplete="current-password" required>
    <input id="pw2" class="pin hidden" type="password" inputmode="numeric" pattern="[0-9]*" data-digits placeholder="Parolni takrorlang" autocomplete="new-password">
    <button class="btn primary block" type="submit" id="authBtn">Kirish</button>
    <p id="authErr" class="err"></p>
  </form>
</section>

<div id="app" class="hidden">
  <header class="top">
    <div class="brand"><span>🥟</span><b>Somsa xona</b><em id="roleBadge"></em></div>
    <button class="btn ghost sm" data-act="logout">Chiqish</button>
  </header>

  <main id="view"></main>

  <nav class="tabs">
    <button data-tab="tandir"><i>🔥</i>Tandirlar</button>
    <button data-tab="ombor"><i>📦</i>Ombor</button>
    <button data-tab="retsept"><i>📝</i>Retsept</button>
    <button data-tab="hisobot"><i>📊</i>Hisobot</button>
    <button data-tab="sozlama" class="admin-only"><i>⚙️</i>Sozlama</button>
  </nav>
</div>

<div id="overlay" class="overlay hidden"><div id="sheet" class="sheet"></div></div>
<div id="toast" class="toast"></div>

<script src="assets/app.js?v=1"></script>
</body>
</html>
