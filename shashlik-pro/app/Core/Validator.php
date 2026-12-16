<?php
declare(strict_types=1);

namespace App\Core;

/**
 * Kiritishni tekshirish. Qoidalar pipe bilan: 'required|string|max:50'.
 *
 * Qoidalar: required, nullable, string, int, bool, array, email, date (Y-m-d),
 *           username, phone, min:N, max:N, in:a,b,c
 * Qaytaradi: tozalangan massiv. Xato bo‘lsa 422 (HttpException::unprocessable).
 */
final class Validator
{
    private const USERNAME = '/^[A-Za-z0-9_.\-]{3,40}$/';
    private const PHONE = '/^\+?[0-9][0-9 \-]{6,28}$/';

    /**
     * PATCH uchun: faqat yuborilgan maydonlar tekshiriladi va qaytariladi.
     * Yuborilmagan maydonlar natijada umuman bo‘lmaydi (null bilan almashtirilmaydi).
     */
    public static function validatePresent(array $data, array $rules): array
    {
        return self::validate($data, array_intersect_key($rules, $data));
    }

    public static function validate(array $data, array $rules): array
    {
        $clean = [];
        $errors = [];

        foreach ($rules as $field => $ruleString) {
            $rules2 = explode('|', $ruleString);
            $required = in_array('required', $rules2, true);
            $value = $data[$field] ?? null;

            if (is_string($value)) {
                $value = trim($value);
            }
            $empty = $value === null || $value === '';

            if ($empty) {
                if ($required) {
                    $errors[$field] = 'Majburiy maydon.';
                } else {
                    $clean[$field] = null;
                }
                continue;
            }

            $error = null;
            foreach ($rules2 as $rule) {
                if ($rule === 'required' || $rule === 'nullable') {
                    continue;
                }
                [$name, $arg] = array_pad(explode(':', $rule, 2), 2, null);
                $error = self::check($name, $arg, $value, $field);
                if ($error !== null) {
                    break;
                }
                $value = self::cast($name, $value);
            }

            if ($error !== null) {
                $errors[$field] = $error;
            } else {
                $clean[$field] = $value;
            }
        }

        if ($errors !== []) {
            throw HttpException::unprocessable($errors);
        }
        return $clean;
    }

    private static function check(string $rule, ?string $arg, mixed $value, string $field): ?string
    {
        return match ($rule) {
            'string'   => is_string($value) ? null : 'Matn bo‘lishi kerak.',
            'int'      => self::isInt($value) ? null : 'Butun son bo‘lishi kerak.',
            'bool'     => self::isBool($value) ? null : 'Ha/yo‘q qiymati bo‘lishi kerak.',
            'array'    => is_array($value) ? null : 'Ro‘yxat bo‘lishi kerak.',
            'email'    => (is_string($value) && filter_var($value, FILTER_VALIDATE_EMAIL) !== false) ? null : 'Email noto‘g‘ri.',
            'date'     => self::isDate($value) ? null : 'Sana formati: YYYY-MM-DD.',
            'username' => (is_string($value) && preg_match(self::USERNAME, $value) === 1)
                ? null : 'Login 3–40 belgi: harf, raqam, nuqta, chiziqcha yoki pastki chiziq.',
            'phone'    => (is_string($value) && preg_match(self::PHONE, $value) === 1) ? null : 'Telefon raqami noto‘g‘ri.',
            'min'      => self::size($value) >= (int) $arg ? null : "Kamida {$arg} belgi/qiymat bo‘lishi kerak.",
            'max'      => self::size($value) <= (int) $arg ? null : "Ko‘pi bilan {$arg} belgi/qiymat bo‘lishi mumkin.",
            'in'       => in_array((string) $value, explode(',', (string) $arg), true) ? null : 'Ruxsat etilmagan qiymat.',
            default    => throw new \LogicException("Noma’lum validatsiya qoidasi: {$rule} ({$field})"),
        };
    }

    private static function cast(string $rule, mixed $value): mixed
    {
        return match ($rule) {
            'int'  => (int) $value,
            'bool' => self::toBool($value),
            default => $value,
        };
    }

    private static function size(mixed $value): int
    {
        if (is_string($value)) {
            return mb_strlen($value);
        }
        if (is_array($value)) {
            return count($value);
        }
        if (is_int($value) || is_float($value)) {
            return (int) $value;
        }
        return 0;
    }

    private static function isInt(mixed $value): bool
    {
        if (is_int($value)) {
            return true;
        }
        return is_string($value) && preg_match('/^-?\d{1,18}$/', $value) === 1;
    }

    private static function isBool(mixed $value): bool
    {
        return is_bool($value) || in_array($value, [0, 1, '0', '1', 'true', 'false'], true);
    }

    private static function toBool(mixed $value): bool
    {
        return $value === true || $value === 1 || $value === '1' || $value === 'true';
    }

    private static function isDate(mixed $value): bool
    {
        if (!is_string($value)) {
            return false;
        }
        $d = \DateTimeImmutable::createFromFormat('!Y-m-d', $value);
        return $d !== false && $d->format('Y-m-d') === $value;
    }
}
