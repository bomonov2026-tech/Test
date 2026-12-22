<?php
declare(strict_types=1);

namespace Somsa\Core;

final class Security
{
    /** Alfavit: o'xshash belgilar (0/O, 1/I) chiqarib tashlangan. */
    private const CODE_ALPHABET = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';

    public static function randomToken(int $bytes = 32): string
    {
        return bin2hex(random_bytes($bytes));
    }

    /** Sessiya tokenini bazada saqlash uchun SHA-256 xesh. */
    public static function hash(string $value): string
    {
        return hash('sha256', $value);
    }

    /** Kirish kodi: XXXX-XXXX-XXXX (12 ta belgi). */
    public static function generateAccessCode(): string
    {
        $alphabetLength = strlen(self::CODE_ALPHABET);
        $raw = '';
        for ($i = 0; $i < 12; $i++) {
            $raw .= self::CODE_ALPHABET[random_int(0, $alphabetLength - 1)];
        }
        return substr($raw, 0, 4) . '-' . substr($raw, 4, 4) . '-' . substr($raw, 8, 4);
    }

    public static function normalizeCode(string $code): string
    {
        return strtoupper((string) preg_replace('/[^A-Za-z0-9]/', '', $code));
    }

    public static function isValidCodeFormat(string $normalized): bool
    {
        return strlen($normalized) === 12 && (bool) preg_match('/^[A-Z2-9]{12}$/', $normalized);
    }

    /** Kod bo'yicha qidirish uchun HMAC indeks (kodning o'zi bazada yo'q). */
    public static function codeIndex(string $normalizedCode): string
    {
        $key = (string) Config::get('app.key', '');
        if (strlen($key) < 32) {
            throw new \RuntimeException('app.key sozlanmagan yoki juda qisqa.');
        }
        return hash_hmac('sha256', $normalizedCode, $key);
    }

    public static function hashAccessCode(string $normalizedCode): string
    {
        return password_hash($normalizedCode, PASSWORD_DEFAULT);
    }

    public static function sanitizeText(string $value): string
    {
        return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }
}
