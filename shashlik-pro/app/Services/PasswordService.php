<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Config;
use App\Core\HttpException;

/**
 * Parol xeshlash va siyosat. Xeshlash: password_hash (PASSWORD_DEFAULT).
 */
final class PasswordService
{
    private static ?string $dummy = null;

    public static function hash(string $password): string
    {
        return password_hash($password, PASSWORD_DEFAULT);
    }

    public static function verify(string $password, string $hash): bool
    {
        return password_verify($password, $hash);
    }

    public static function needsRehash(string $hash): bool
    {
        return password_needs_rehash($hash, PASSWORD_DEFAULT);
    }

    /** Foydalanuvchi topilmaganda ham bir xil vaqt sarflash uchun. */
    public static function dummyHash(): string
    {
        return self::$dummy ??= password_hash(bin2hex(random_bytes(16)), PASSWORD_DEFAULT);
    }

    /**
     * Parol siyosati: uzunlik, harf+raqam, 72 bayt (bcrypt chegarasi), login nomini o‘z ichiga olmasin.
     *
     * @throws HttpException 422
     */
    public static function assertPolicy(string $password, string $username = ''): void
    {
        $min = (int) Config::get('security.min_password_length', 10);
        $problems = [];

        if (mb_strlen($password) < $min) {
            $problems[] = "Kamida {$min} belgi bo‘lishi kerak.";
        }
        if (strlen($password) > 72) {
            $problems[] = 'Parol 72 bayt (taxminan 72 belgi)dan oshmasligi kerak.';
        }
        if (preg_match('/\pL/u', $password) !== 1 || preg_match('/\d/', $password) !== 1) {
            $problems[] = 'Kamida bitta harf va bitta raqam bo‘lishi kerak.';
        }
        if ($username !== '' && mb_stripos($password, $username) !== false) {
            $problems[] = 'Parol login nomini o‘z ichiga olmasin.';
        }

        if ($problems !== []) {
            throw HttpException::unprocessable(['password' => implode(' ', $problems)]);
        }
    }
}
