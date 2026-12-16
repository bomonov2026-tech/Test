<?php
declare(strict_types=1);

namespace App\Database\Seeders;

/** Barcha seederlar tartib bilan. Idempotent — istalgancha qayta ishga tushirish mumkin. */
final class DatabaseSeeder
{
    public static function run(): void
    {
        RbacSeeder::run();
        SettingsSeeder::run();
    }
}
