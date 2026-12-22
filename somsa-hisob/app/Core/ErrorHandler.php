<?php
declare(strict_types=1);

namespace Somsa\Core;

use Throwable;

final class ErrorHandler
{
    public static function register(): void
    {
        error_reporting(E_ALL);
        ini_set('display_errors', Config::isProduction() ? '0' : '1');
        ini_set('log_errors', '1');

        set_exception_handler([self::class, 'handleException']);
        set_error_handler(static function (int $severity, string $message, string $file, int $line): bool {
            if (!(error_reporting() & $severity)) {
                return false;
            }
            throw new \ErrorException($message, 0, $severity, $file, $line);
        });
    }

    public static function handleException(Throwable $e): void
    {
        if ($e instanceof HttpException) {
            Response::error($e)->send();
            return;
        }

        Logger::error('Ichki xatolik', [
            'class' => $e::class,
            'message' => $e->getMessage(),
            'file' => $e->getFile() . ':' . $e->getLine(),
        ]);

        $isApi = str_starts_with((string) ($_SERVER['REQUEST_URI'] ?? ''), '/api/')
            || str_contains((string) ($_SERVER['REQUEST_URI'] ?? ''), '/api/');

        if (!Config::isProduction()) {
            $details = $e->getMessage() . ' @ ' . $e->getFile() . ':' . $e->getLine();
        } else {
            $details = null;
        }

        if ($isApi) {
            Response::json(['error' => ['code' => 'server_error', 'message' => 'Ichki server xatosi.', 'details' => $details]], 500)->send();
        } else {
            http_response_code(500);
            header('Content-Type: text/html; charset=utf-8');
            echo '<!doctype html><meta charset="utf-8"><title>Xatolik</title><p>Ichki server xatosi. Keyinroq urinib ko‘ring.</p>';
        }
    }
}
