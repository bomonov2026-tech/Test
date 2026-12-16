<?php
declare(strict_types=1);

/*
 * Birinchi administratorni yaratish (faqat serverda, SSH orqali).
 *   php bin/create-admin.php --username=owner --name="Ism Familiya" [--email=...] [--role=super_admin]
 * Parol so‘raladi (ekranda ko‘rinmaydi). Argument sifatida berish tavsiya etilmaydi (shell tarixida qoladi).
 * Yaratilgan hisob birinchi kirishda parolni almashtirishi shart.
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit("Faqat CLI.\n");
}

require dirname(__DIR__) . '/app/bootstrap.php';
shp_boot((string) (getenv('SHP_CONFIG') ?: SHP_ROOT . '/config/config.php'));

use App\Core\Database;
use App\Services\UserService;

$options = getopt('', ['username:', 'name:', 'email::', 'role::', 'password::']);
$username = (string) ($options['username'] ?? '');
$name = (string) ($options['name'] ?? '');
$email = isset($options['email']) ? (string) $options['email'] : null;
$roleCode = (string) ($options['role'] ?? 'super_admin');
$password = isset($options['password']) ? (string) $options['password'] : null;

if ($username === '' || $name === '') {
    fwrite(STDERR, "Foydalanish: php bin/create-admin.php --username=login --name=\"Ism\" [--email=a@b.c] [--role=super_admin]\n");
    exit(1);
}

$role = Database::fetchOne('SELECT id FROM roles WHERE code = ?', [$roleCode]);
if ($role === null) {
    fwrite(STDERR, "Rol topilmadi: {$roleCode}. Avval: php bin/migrate.php\n");
    exit(1);
}

if ($password === null) {
    echo 'Parol: ';
    $password = readHidden();
    echo "\nTakrorlang: ";
    $again = readHidden();
    echo "\n";
    if ($password !== $again) {
        fwrite(STDERR, "Parollar mos kelmadi.\n");
        exit(1);
    }
}

try {
    $user = UserService::create([
        'username'             => $username,
        'full_name'            => $name,
        'email'                => $email,
        'role_id'              => (int) $role['id'],
        'is_active'            => true,
        'must_change_password' => true,
        'password'             => $password,
    ]);
} catch (Throwable $e) {
    fwrite(STDERR, 'XATO: ' . $e->getMessage() . PHP_EOL);
    exit(1);
}

echo "Yaratildi: #{$user['id']} {$user['username']} ({$user['role']['name']})\n";
exit(0);

function readHidden(): string
{
    if (defined('PHP_WINDOWS_VERSION_BUILD')) {
        return rtrim((string) fgets(STDIN), "\r\n");
    }
    shell_exec('stty -echo 2>/dev/null');
    $value = rtrim((string) fgets(STDIN), "\r\n");
    shell_exec('stty echo 2>/dev/null');
    return $value;
}
