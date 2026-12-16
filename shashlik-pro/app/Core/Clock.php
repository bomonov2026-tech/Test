<?php
declare(strict_types=1);

namespace App\Core;

use DateTimeImmutable;
use DateTimeZone;

/**
 * Vaqt manbai. Barcha DATETIME qiymatlari Asia/Tashkent vaqtida.
 * Testlarda Clock::freeze() bilan vaqtni muzlatish mumkin.
 */
final class Clock
{
    private static ?int $frozen = null;

    public static function freeze(?int $timestamp): void
    {
        self::$frozen = $timestamp;
    }

    public static function timestamp(): int
    {
        return self::$frozen ?? time();
    }

    /** "Y-m-d H:i:s" — DB uchun */
    public static function now(): string
    {
        return self::format(self::timestamp());
    }

    public static function format(int $timestamp): string
    {
        return (new DateTimeImmutable('@' . $timestamp))
            ->setTimezone(self::zone())
            ->format('Y-m-d H:i:s');
    }

    /** DB dagi "Y-m-d H:i:s" qiymatini Unix vaqtga. */
    public static function parse(string $dateTime): int
    {
        return (new DateTimeImmutable($dateTime, self::zone()))->getTimestamp();
    }

    public static function addMinutes(int $minutes): string
    {
        return self::format(self::timestamp() + $minutes * 60);
    }

    public static function minutesAgo(int $minutes): string
    {
        return self::format(self::timestamp() - $minutes * 60);
    }

    public static function zone(): DateTimeZone
    {
        return new DateTimeZone((string) Config::get('app.timezone', 'Asia/Tashkent'));
    }
}
