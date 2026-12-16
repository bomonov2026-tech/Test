<?php
declare(strict_types=1);

namespace App\Core;

use RuntimeException;

/**
 * Oddiy PHP shablon renderi. Sahifa: app/Views/<name>.php, umumiy qobiq: app/Views/layout.php.
 * Qiymatlar chiqarishda e() bilan escape qilinadi (shablon ichida).
 */
final class View
{
    public static function render(string $template, array $data = []): string
    {
        $file = SHP_ROOT . '/app/Views/' . $template . '.php';
        if (!is_file($file)) {
            throw new RuntimeException("Shablon topilmadi: {$template}");
        }
        extract($data, EXTR_SKIP);
        ob_start();
        require $file;
        return (string) ob_get_clean();
    }

    /**
     * To‘liq HTML sahifa. $mode: 'web' (admin panel) yoki 'tg' (Telegram Mini App).
     * $template ichidagi HTML oldindan tayyor, shuning uchun qobiqqa xom qo‘shiladi.
     */
    public static function page(string $template, string $mode, string $title, array $data = []): string
    {
        $content = self::render($template, $data + ['mode' => $mode, 'base' => self::basePath()]);
        return self::render('layout', [
            'mode'     => $mode,
            'title'    => $title,
            'base'     => self::basePath(),
            'content'  => $content,
            'appName'  => (string) Config::get('app.name', 'SHASHLIK PRO'),
            'telegram' => $mode === 'tg',
            'scripts'  => $data['scripts'] ?? [],
        ]);
    }

    /** Hujjat ildizi bo‘yicha ilova base path (kichik papkada joylashganda). */
    public static function basePath(): string
    {
        return Request::basePath();
    }

    public static function e(mixed $value): string
    {
        return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }
}
