<?php
declare(strict_types=1);

/**
 * Faqat TEST bazasi uchun: barcha jadvallarni o'chirib, migratsiyalarni qayta bajaradi va yangi admin kodini chiqaradi.
 * Xavfsizlik: DB nomi "_test" bilan tugamasa, ishlamaydi.
 *   SOMSA_CONFIG=... php tests/reset_db.php
 */
if (PHP_SAPI !== 'cli') {
    exit("Faqat CLI.\n");
}
define('SOMSA_ROOT', dirname(__DIR__));
require SOMSA_ROOT . '/app/bootstrap.php';

use Somsa\Core\Config;
use Somsa\Core\Database;

$dbName = (string) Config::get('db.name', '');
if (!str_ends_with($dbName, '_test')) {
    fwrite(STDERR, "Rad etildi: '{$dbName}' test bazasi emas (nomi _test bilan tugashi kerak).\n");
    exit(1);
}

$pdo = Database::pdo();
// To'liq tozalash: barcha jadvallarni o'chirib, migratsiyalarni qayta bajaramiz (katalog ham qayta yaratiladi).
$tables = array_map(static fn(array $r): string => (string) array_values($r)[0], Database::all('SHOW TABLES'));
$pdo->exec('SET FOREIGN_KEY_CHECKS = 0');
foreach ($tables as $t) {
    $pdo->exec("DROP TABLE IF EXISTS `{$t}`");
}
$pdo->exec('SET FOREIGN_KEY_CHECKS = 1');

passthru(PHP_BINARY . ' ' . escapeshellarg(SOMSA_ROOT . '/bin/migrate.php'), $migrateRc);
if ($migrateRc !== 0) {
    exit($migrateRc);
}

passthru(PHP_BINARY . ' ' . escapeshellarg(SOMSA_ROOT . '/bin/create_admin.php') . ' --name=' . escapeshellarg('Test Hisobchi') . ' --username=hisobchi_test', $rc);
exit($rc);
