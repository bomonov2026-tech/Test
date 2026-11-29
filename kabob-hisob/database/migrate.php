<?php
declare(strict_types=1);

/**
 * Migratsiyalarni ishga tushirish (faqat CLI).
 *   php database/migrate.php            — yangi migratsiyalarni qo'llash
 *   php database/migrate.php --status   — holatni ko'rsatish
 *
 * Har bir fayl bir marta ishlaydi (schema_migrations jadvali bo'yicha).
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('Faqat CLI');
}

require dirname(__DIR__) . '/app/bootstrap.php';

use Kh\Core\Database;

$pdo = Database::pdo();
$pdo->exec(
    'CREATE TABLE IF NOT EXISTS schema_migrations (
        version VARCHAR(190) NOT NULL PRIMARY KEY,
        applied_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
     ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci'
);

$applied = array_column(Database::all('SELECT version FROM schema_migrations'), 'version');
$files = glob(__DIR__ . '/migrations/*.sql') ?: [];
sort($files, SORT_STRING);

if (in_array('--status', $argv, true)) {
    foreach ($files as $f) {
        $v = basename($f);
        echo str_pad($v, 40) . (in_array($v, $applied, true) ? 'qo\'llangan' : 'KUTILMOQDA') . PHP_EOL;
    }
    exit(0);
}

$count = 0;
foreach ($files as $file) {
    $version = basename($file);
    if (in_array($version, $applied, true)) {
        continue;
    }
    echo "-> $version ... ";
    $sql = file_get_contents($file);
    if ($sql === false) {
        fwrite(STDERR, "O'qib bo'lmadi: $file" . PHP_EOL);
        exit(1);
    }
    // Migratsiya DDL bo'lgani uchun tranzaksiya MySQL'da implicit commit qiladi;
    // shuning uchun xato bo'lsa, qisman qo'llangan bo'lishi mumkin — xatoni ko'rib, qo'lda tuzating.
    try {
        $pdo->exec($sql);
        $stmt = $pdo->prepare('INSERT INTO schema_migrations (version) VALUES (?)');
        $stmt->execute([$version]);
        echo "OK\n";
        $count++;
    } catch (\Throwable $e) {
        echo "XATO\n";
        fwrite(STDERR, $e->getMessage() . PHP_EOL);
        exit(1);
    }
}

echo $count === 0 ? "Yangi migratsiya yo'q.\n" : "Qo'llandi: $count ta.\n";
