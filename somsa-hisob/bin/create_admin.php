<?php
declare(strict_types=1);

/**
 * Birinchi hisobchi (admin) yaratish — FAQAT SERVER (SSH / cPanel Terminal) orqali.
 *
 *   php bin/create_admin.php --name="Ism Familiya" [--username=kanal_username]
 *
 * - Tizimda admin allaqachon bo'lsa, rad etadi (faqat bitta hisobchi).
 * - Kirish kodi FAQAT BIR MARTA ko'rsatiladi. Uni xavfsiz saqlang.
 * - Hisobchi birinchi kirishda shu kodni Telegram Web App ichida kiritadi.
 */
if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('Faqat CLI.');
}

define('SOMSA_ROOT', dirname(__DIR__));
require SOMSA_ROOT . '/app/bootstrap.php';

use Somsa\Core\Database;
use Somsa\Core\Security;

$options = getopt('', ['name:', 'username::']);
$name = trim((string) ($options['name'] ?? ''));
$username = isset($options['username']) ? ltrim(trim((string) $options['username']), '@') : null;

if (mb_strlen($name, 'UTF-8') < 2) {
    fwrite(STDERR, "Xato: --name=\"Ism Familiya\" majburiy.\n");
    exit(1);
}

$existing = (int) Database::value("SELECT COUNT(*) FROM users WHERE role = 'admin'");
if ($existing > 0) {
    fwrite(STDERR, "Xato: hisobchi (admin) allaqachon mavjud. Tizimda faqat bitta hisobchi bo'ladi.\n");
    exit(1);
}

$code = Security::generateAccessCode();
$normalized = Security::normalizeCode($code);

Database::tx(function () use ($name, $username, $normalized): void {
    $userId = Database::insert(
        "INSERT INTO users (full_name, username, role, status) VALUES (?, ?, 'admin', 'active')",
        [$name, $username]
    );
    Database::insert(
        'INSERT INTO access_codes (user_id, code_index, code_hash) VALUES (?, ?, ?)',
        [$userId, Security::codeIndex($normalized), Security::hashAccessCode($normalized)]
    );
});

echo "\n";
echo "Hisobchi (admin) yaratildi: {$name}\n";
echo "KIRISH KODI: {$code}\n";
echo "\n";
echo "Bu kod faqat bir marta ko'rsatiladi. Telegram Web App ichida birinchi kirishda kiriting.\n";
