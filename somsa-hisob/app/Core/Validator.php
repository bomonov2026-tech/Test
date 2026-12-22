<?php
declare(strict_types=1);

namespace Somsa\Core;

/**
 * Kiruvchi ma'lumotlarni tekshirish. Xato bo'lsa HttpException(422) tashlanadi.
 */
final class Validator
{
    public static function string(mixed $value, string $field, int $min = 1, int $max = 255, bool $required = true): ?string
    {
        if ($value === null || $value === '') {
            if ($required) {
                self::fail($field, 'Majburiy maydon.');
            }
            return null;
        }
        if (!is_scalar($value)) {
            self::fail($field, 'Matn bo‘lishi kerak.');
        }
        $text = trim((string) $value);
        $length = mb_strlen($text, 'UTF-8');
        if ($length < $min && ($required || $length > 0)) {
            self::fail($field, "Kamida {$min} belgi kiriting.");
        }
        if ($length > $max) {
            self::fail($field, "Ko‘pi bilan {$max} belgi bo‘lishi mumkin.");
        }
        return $text === '' ? null : $text;
    }

    public static function int(mixed $value, string $field, int $min = 0, int $max = PHP_INT_MAX, bool $required = true): ?int
    {
        if ($value === null || $value === '') {
            if ($required) {
                self::fail($field, 'Majburiy maydon.');
            }
            return null;
        }
        if (!is_numeric($value) || (float) $value != (int) $value) {
            self::fail($field, 'Butun son bo‘lishi kerak.');
        }
        $int = (int) $value;
        if ($int < $min || $int > $max) {
            self::fail($field, "Qiymat {$min} dan {$max} gacha bo‘lishi kerak.");
        }
        return $int;
    }

    /** Pul va miqdor uchun. Natija float, DECIMAL saqlash uchun yaxlitlanadi. */
    public static function decimal(mixed $value, string $field, float $min = 0.0, float $max = 1e12, bool $required = true): ?float
    {
        if ($value === null || $value === '') {
            if ($required) {
                self::fail($field, 'Majburiy maydon.');
            }
            return null;
        }
        if (is_string($value)) {
            $value = str_replace([' ', ','], ['', '.'], $value);
        }
        if (!is_numeric($value) || !is_finite((float) $value)) {
            self::fail($field, 'Son kiriting.');
        }
        $number = (float) $value;
        if ($number < $min || $number > $max) {
            self::fail($field, "Qiymat {$min} dan {$max} gacha bo‘lishi kerak.");
        }
        return $number;
    }

    public static function date(mixed $value, string $field, bool $required = true): ?string
    {
        if ($value === null || $value === '') {
            if ($required) {
                self::fail($field, 'Sanani kiriting.');
            }
            return null;
        }
        $text = (string) $value;
        $dt = \DateTimeImmutable::createFromFormat('!Y-m-d', $text);
        if (!$dt || $dt->format('Y-m-d') !== $text) {
            self::fail($field, 'Sana formati: YYYY-MM-DD.');
        }
        return $text;
    }

    /** @param list<string> $allowed */
    public static function enum(mixed $value, string $field, array $allowed, bool $required = true): ?string
    {
        if ($value === null || $value === '') {
            if ($required) {
                self::fail($field, 'Majburiy maydon.');
            }
            return null;
        }
        if (!in_array((string) $value, $allowed, true)) {
            self::fail($field, 'Noto‘g‘ri tanlov.');
        }
        return (string) $value;
    }

    public static function fail(string $field, string $message): never
    {
        throw new HttpException(422, $message, 'validation_error', ['field' => $field]);
    }
}
