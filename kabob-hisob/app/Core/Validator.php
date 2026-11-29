<?php
declare(strict_types=1);

namespace Kh\Core;

/**
 * Server-side validatsiya.
 *
 * Qoidalar: required, nullable, string, int, number, min:N, max:N, in:a,b,
 *           date (Y-m-d), datetime (Y-m-d H:i[:s]), array, id, email-siz.
 * Misol: Validator::validate($data, ['qty' => 'required|number|min:0.001']);
 */
final class Validator
{
    public static function validate(array $data, array $rules): array
    {
        $errors = [];
        $clean = [];

        foreach ($rules as $field => $ruleString) {
            $ruleList = explode('|', $ruleString);
            $value = $data[$field] ?? null;
            $isEmpty = $value === null || $value === '';

            if ($isEmpty) {
                if (in_array('required', $ruleList, true)) {
                    $errors[$field] = 'Majburiy maydon';
                } else {
                    $clean[$field] = null;
                }
                continue;
            }

            $fieldError = null;
            $typed = $value;
            foreach ($ruleList as $rule) {
                [$name, $arg] = array_pad(explode(':', $rule, 2), 2, null);
                $result = self::applyRule($name, $arg, $value);
                if ($result === false) {
                    $fieldError = self::message($name, $arg);
                    break;
                }
                if ($result !== true) {
                    $typed = $result;
                }
            }

            if ($fieldError !== null) {
                $errors[$field] = $fieldError;
            } else {
                $clean[$field] = $typed;
            }
        }

        if ($errors) {
            throw new ValidationException($errors);
        }
        return $clean;
    }

    /** @return true|false|mixed  true = o'tdi, false = xato, boshqa = normallashtirilgan qiymat */
    private static function applyRule(string $name, ?string $arg, mixed $value): mixed
    {
        return match ($name) {
            'required', 'nullable' => true,
            'string' => is_string($value) || is_numeric($value) ? trim((string) $value) : false,
            'int', 'id' => self::toInt($value, $name === 'id'),
            'number' => self::toNumber($value),
            'min' => is_numeric($value) && (float) $value >= (float) $arg ? true : false,
            'max' => self::checkMax($value, (string) $arg),
            'in' => in_array((string) $value, explode(',', (string) $arg), true),
            'date' => self::isDate((string) $value, 'Y-m-d'),
            'datetime' => self::isDate((string) $value, 'Y-m-d H:i:s') || self::isDate((string) $value, 'Y-m-d H:i'),
            'array' => is_array($value),
            default => true,
        };
    }

    /** Matn uchun uzunlik, raqam uchun qiymat chegarasi. */
    private static function checkMax(mixed $value, string $arg): bool
    {
        if (is_numeric($value) && !is_string($value)) {
            return (float) $value <= (float) $arg;
        }
        if (is_string($value)) {
            return mb_strlen($value) <= (int) $arg;
        }
        return false;
    }

    private static function toInt(mixed $value, bool $positive): int|false
    {
        if (!is_numeric($value) || (float) $value != (int) $value) {
            return false;
        }
        $i = (int) $value;
        return $positive && $i <= 0 ? false : $i;
    }

    private static function toNumber(mixed $value): float|false
    {
        if (is_string($value)) {
            $value = str_replace(',', '.', trim($value));
        }
        return is_numeric($value) ? (float) $value : false;
    }

    private static function isDate(string $value, string $format): bool
    {
        $d = \DateTime::createFromFormat($format, $value);
        return $d !== false && $d->format($format) === $value;
    }

    private static function message(string $rule, ?string $arg): string
    {
        return match ($rule) {
            'string' => 'Matn bo\'lishi kerak',
            'int', 'id' => 'Butun son bo\'lishi kerak',
            'number' => 'Son bo\'lishi kerak',
            'min' => "Minimal qiymat: $arg",
            'max' => "Maksimal qiymat/uzunlik: $arg",
            'in' => 'Ruxsat etilmagan qiymat',
            'date' => 'Sana formati: YYYY-MM-DD',
            'datetime' => 'Sana-vaqt formati: YYYY-MM-DD HH:MM',
            'array' => 'Ro\'yxat bo\'lishi kerak',
            default => 'Noto\'g\'ri qiymat',
        };
    }
}
