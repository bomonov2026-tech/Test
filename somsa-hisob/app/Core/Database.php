<?php
declare(strict_types=1);

namespace Somsa\Core;

use PDO;
use PDOException;
use PDOStatement;
use Throwable;

/**
 * PDO qatlami. Barcha so'rovlar prepared statement orqali.
 * Pul va ombor amallari tx() ichida (InnoDB tranzaksiya) bajariladi.
 */
final class Database
{
    private static ?PDO $pdo = null;

    public static function pdo(): PDO
    {
        if (self::$pdo !== null) {
            return self::$pdo;
        }

        $db = (array) Config::get('db', []);
        $dsn = sprintf(
            'mysql:host=%s;port=%d;dbname=%s;charset=%s',
            $db['host'] ?? 'localhost',
            (int) ($db['port'] ?? 3306),
            $db['name'] ?? '',
            $db['charset'] ?? 'utf8mb4'
        );

        $pdo = new PDO($dsn, (string) ($db['user'] ?? ''), (string) ($db['pass'] ?? ''), [
            PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES   => false,
            PDO::ATTR_STRINGIFY_FETCHES  => false,
        ]);

        // MySQL vaqti PHP vaqti bilan bir xil bo'lsin (NOW() va PHP sanalari mos kelishi uchun)
        $offset = (new \DateTimeImmutable('now', new \DateTimeZone(date_default_timezone_get())))->format('P');
        $pdo->exec("SET time_zone = '" . $offset . "'");
        $pdo->exec("SET SESSION sql_mode = 'STRICT_ALL_TABLES,NO_ENGINE_SUBSTITUTION'");

        self::$pdo = $pdo;
        return $pdo;
    }

    public static function all(string $sql, array $params = []): array
    {
        return self::prepare($sql, $params)->fetchAll();
    }

    public static function one(string $sql, array $params = []): ?array
    {
        $row = self::prepare($sql, $params)->fetch();
        return $row === false ? null : $row;
    }

    public static function value(string $sql, array $params = []): mixed
    {
        $value = self::prepare($sql, $params)->fetchColumn();
        return $value === false ? null : $value;
    }

    public static function run(string $sql, array $params = []): int
    {
        return self::prepare($sql, $params)->rowCount();
    }

    public static function insert(string $sql, array $params = []): int
    {
        self::prepare($sql, $params);
        return (int) self::pdo()->lastInsertId();
    }

    /** Tranzaksiya. Ichki chaqiruvda mavjud tranzaksiyadan foydalanadi. */
    public static function tx(callable $fn): mixed
    {
        $pdo = self::pdo();
        if ($pdo->inTransaction()) {
            return $fn();
        }
        $pdo->beginTransaction();
        try {
            $result = $fn();
            $pdo->commit();
            return $result;
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        }
    }

    /** UNIQUE kalit to'qnashuvi (SQLSTATE 23000) ni aniqlaydi. */
    public static function isDuplicate(Throwable $e): bool
    {
        return $e instanceof PDOException && ($e->errorInfo[0] ?? '') === '23000';
    }

    private static function prepare(string $sql, array $params): PDOStatement
    {
        $stmt = self::pdo()->prepare($sql);
        $stmt->execute($params);
        return $stmt;
    }
}
