<?php
declare(strict_types=1);

/**
 * Sxemani yangilash: php bin/migrate.php
 * database/migrations/*.sql fayllari nomi bo'yicha tartibda, faqat bir marta bajariladi.
 */
if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('Faqat CLI.');
}

define('SOMSA_ROOT', dirname(__DIR__));
require SOMSA_ROOT . '/app/bootstrap.php';

use Somsa\Core\Database;

Database::pdo()->exec(
    'CREATE TABLE IF NOT EXISTS schema_migrations (
        id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        migration VARCHAR(190) NOT NULL,
        applied_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        UNIQUE KEY uq_schema_migrations (migration)
     ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4'
);

$applied = array_column(Database::all('SELECT migration FROM schema_migrations'), 'migration');
$files = glob(SOMSA_ROOT . '/database/migrations/*.sql') ?: [];
sort($files, SORT_STRING);

$count = 0;
foreach ($files as $file) {
    $name = basename($file);
    if (in_array($name, $applied, true)) {
        echo "  = {$name} (allaqachon bajarilgan)\n";
        continue;
    }
    echo "  + {$name} ... ";
    Database::pdo()->exec((string) file_get_contents($file));
    Database::run('INSERT INTO schema_migrations (migration) VALUES (?)', [$name]);
    echo "OK\n";
    $count++;
}

echo $count === 0 ? "Yangi migratsiya yo'q.\n" : "Jami {$count} ta migratsiya bajarildi.\n";
