<?php
declare(strict_types=1);

namespace App\Database;

use App\Core\Database;
use RuntimeException;

/**
 * SQL migratsiyalar: database/migrations/NNN_nom.sql, tartib bo‘yicha, har biri bir marta.
 * Qayd: schema_migrations (name, checksum). Bajarilgan fayl o‘zgarsa — xato (qayta yozilmaydi).
 * Izoh: DDL MySQL’da avtomatik commit bo‘ladi, shuning uchun bitta fayl xato bersa, qisman
 * qo‘llanishi mumkin — shu sababli migratsiyalar kichik va idempotent bo‘lishi kerak.
 */
final class Migrator
{
    public function __construct(private readonly string $directory)
    {
    }

    /** @return list<string> ishga tushirilgan migratsiya nomlari */
    public function migrate(): array
    {
        $this->ensureTable();
        $applied = $this->applied();
        $ran = [];

        foreach ($this->files() as $name => $path) {
            $sql = (string) file_get_contents($path);
            $checksum = hash('sha256', $sql);

            if (isset($applied[$name])) {
                if ($applied[$name] !== $checksum) {
                    throw new RuntimeException("Migratsiya o‘zgargan: {$name}. Yangi fayl yarating, eskisini tahrirlamang.");
                }
                continue;
            }

            foreach (self::statements($sql) as $statement) {
                Database::pdo()->exec($statement);
            }
            Database::execute(
                'INSERT INTO schema_migrations (name, checksum, applied_at) VALUES (?, ?, ?)',
                [$name, $checksum, \App\Core\Clock::now()]
            );
            $ran[] = $name;
        }
        return $ran;
    }

    /** @return array<string, string> name => checksum */
    public function applied(): array
    {
        $this->ensureTable();
        $rows = Database::fetchAll('SELECT name, checksum FROM schema_migrations ORDER BY name');
        return array_column($rows, 'checksum', 'name');
    }

    /** @return array<string, string> name => path (tartib bo‘yicha) */
    public function files(): array
    {
        $files = glob(rtrim($this->directory, '/') . '/*.sql') ?: [];
        sort($files, SORT_STRING);
        $out = [];
        foreach ($files as $path) {
            $out[basename($path)] = $path;
        }
        return $out;
    }

    /** SQL faylni bayonnomalarga bo‘ladi (izohlar olib tashlanadi). @return list<string> */
    public static function statements(string $sql): array
    {
        $lines = array_filter(
            preg_split('/\R/', $sql) ?: [],
            static fn (string $line): bool => !str_starts_with(ltrim($line), '--')
        );
        $body = implode("\n", $lines);
        $parts = preg_split('/;\s*(?=\R|$)/', $body) ?: [];
        return array_values(array_filter(array_map('trim', $parts), static fn (string $s): bool => $s !== ''));
    }

    private function ensureTable(): void
    {
        Database::pdo()->exec(
            'CREATE TABLE IF NOT EXISTS schema_migrations (
                id INT UNSIGNED NOT NULL AUTO_INCREMENT,
                name VARCHAR(190) NOT NULL,
                checksum CHAR(64) NOT NULL,
                applied_at DATETIME NOT NULL,
                PRIMARY KEY (id),
                UNIQUE KEY uq_schema_migrations_name (name)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci'
        );
    }
}
