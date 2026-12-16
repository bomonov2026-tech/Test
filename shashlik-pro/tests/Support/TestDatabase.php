<?php
declare(strict_types=1);

namespace Tests\Support;

use App\Core\Config;
use App\Core\Database;
use App\Database\Migrator;
use App\Database\Seeders\DatabaseSeeder;
use PDO;
use RuntimeException;

final class TestDatabase
{
    public static function rebuild(): void
    {
        $name = (string) Config::get('db.name', '');
        if (!str_contains($name, 'test')) {
            throw new RuntimeException("Testlar faqat test bazasida ishlaydi (hozir: '{$name}').");
        }
        $pdo = Database::pdo();
        $pdo->exec('SET FOREIGN_KEY_CHECKS = 0');
        foreach ($pdo->query('SHOW TABLES')->fetchAll(PDO::FETCH_COLUMN) as $table) {
            $pdo->exec('DROP TABLE IF EXISTS `' . str_replace('`', '', (string) $table) . '`');
        }
        $pdo->exec('SET FOREIGN_KEY_CHECKS = 1');

        (new Migrator(SHP_ROOT . '/database/migrations'))->migrate();
        DatabaseSeeder::run();
    }
}
