<?php
/** @var string $title @var string $mode @var string $base @var string $content @var bool $telegram @var list<string> $scripts */
?><!DOCTYPE html>
<html lang="uz">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
  <meta name="robots" content="noindex, nofollow">
  <meta name="theme-color" content="#0e1a33">
  <title><?= h($title) ?></title>
  <link rel="icon" href="<?= h($base) ?>/assets/images/favicon.svg" type="image/svg+xml">
  <link rel="stylesheet" href="<?= h($base) ?>/assets/css/app.css">
</head>
<body data-mode="<?= h($mode) ?>" data-base="<?= h($base) ?>" class="<?= $telegram ? 'is-tg' : 'is-web' ?>">
<?= $content ?>
<?php if ($telegram): ?>
  <script src="https://telegram.org/js/telegram-web-app.js"></script>
<?php endif; ?>
<?php foreach ($scripts as $script): ?>
  <script src="<?= h($base) ?>/assets/js/<?= h($script) ?>?v=1" defer></script>
<?php endforeach; ?>
</body>
</html>
