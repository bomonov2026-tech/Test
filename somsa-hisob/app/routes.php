<?php
declare(strict_types=1);

use Somsa\Controllers\AuditController;
use Somsa\Controllers\AuthController;
use Somsa\Controllers\DashboardController;
use Somsa\Controllers\ExpenseController;
use Somsa\Controllers\IngredientController;
use Somsa\Controllers\ProductController;
use Somsa\Controllers\ProductionController;
use Somsa\Controllers\ReportController;
use Somsa\Controllers\SaleController;
use Somsa\Controllers\SettingsController;
use Somsa\Controllers\TelegramBotController;
use Somsa\Controllers\TelegramController;
use Somsa\Controllers\UserController;
use Somsa\Core\Router;

/**
 * API marshrutlari.
 *  auth => false : ochiq (faqat login)
 *  role => 'admin': faqat hisobchi (yozish va boshqaruv). Kuzatuvchi faqat GET ko'radi.
 */
return static function (Router $r): void {
    // Autentifikatsiya
    $r->add('POST', '/api/auth/login', [AuthController::class, 'login'], ['auth' => false]);
    $r->add('POST', '/api/auth/logout', [AuthController::class, 'logout']);
    $r->add('GET', '/api/me', [AuthController::class, 'me']);

    // Bosh sahifa va hisobotlar (ko'rish: hamma)
    $r->add('GET', '/api/dashboard', [DashboardController::class, 'show']);
    $r->add('GET', '/api/reports', [ReportController::class, 'show']);
    $r->add('GET', '/api/reports/export', [ReportController::class, 'export']);

    // Masalliqlar ombori
    $r->add('GET', '/api/ingredients', [IngredientController::class, 'index']);
    $r->add('GET', '/api/ingredients/{id}/movements', [IngredientController::class, 'movements']);
    $r->add('POST', '/api/ingredients', [IngredientController::class, 'create'], ['role' => 'admin']);
    $r->add('PATCH', '/api/ingredients/{id}', [IngredientController::class, 'update'], ['role' => 'admin']);
    $r->add('POST', '/api/ingredients/{id}/purchase', [IngredientController::class, 'purchase'], ['role' => 'admin']);
    $r->add('POST', '/api/inventory/adjust', [IngredientController::class, 'adjust'], ['role' => 'admin']);

    // Mahsulot va retseptlar
    $r->add('GET', '/api/products', [ProductController::class, 'index']);
    $r->add('GET', '/api/products/{id}', [ProductController::class, 'show']);
    $r->add('POST', '/api/products/{id}/recipes', [ProductController::class, 'createRecipe'], ['role' => 'admin']);

    // Ishlab chiqarish
    $r->add('GET', '/api/production', [ProductionController::class, 'index']);
    $r->add('POST', '/api/production', [ProductionController::class, 'create'], ['role' => 'admin']);
    $r->add('POST', '/api/production/{id}/void', [ProductionController::class, 'void'], ['role' => 'admin']);

    // Sotuv
    $r->add('GET', '/api/sales', [SaleController::class, 'index']);
    $r->add('POST', '/api/sales', [SaleController::class, 'create'], ['role' => 'admin']);
    $r->add('POST', '/api/sales/{id}/cancel', [SaleController::class, 'cancel'], ['role' => 'admin']);

    // Xarajatlar
    $r->add('GET', '/api/expenses', [ExpenseController::class, 'index']);
    $r->add('POST', '/api/expenses', [ExpenseController::class, 'create'], ['role' => 'admin']);
    $r->add('PATCH', '/api/expenses/{id}', [ExpenseController::class, 'update'], ['role' => 'admin']);
    $r->add('DELETE', '/api/expenses/{id}', [ExpenseController::class, 'delete'], ['role' => 'admin']);

    // Telegram bot webhook (Telegram serveridan; sarlavha orqali tekshiriladi)
    $r->add('POST', '/api/telegram/webhook', [TelegramBotController::class, 'webhook'], ['auth' => false]);

    // Telegram kanal (faqat hisobchi tugmasi bosganda)
    $r->add('POST', '/api/telegram/send-report', [TelegramController::class, 'sendReport'], ['role' => 'admin']);
    $r->add('GET', '/api/telegram/logs', [TelegramController::class, 'logs'], ['role' => 'admin']);

    // Boshqaruv (faqat admin)
    $r->add('GET', '/api/users', [UserController::class, 'index'], ['role' => 'admin']);
    $r->add('POST', '/api/users', [UserController::class, 'create'], ['role' => 'admin']);
    $r->add('POST', '/api/users/{id}/regenerate-code', [UserController::class, 'regenerateCode'], ['role' => 'admin']);
    $r->add('POST', '/api/users/{id}/status', [UserController::class, 'setStatus'], ['role' => 'admin']);
    $r->add('GET', '/api/audit', [AuditController::class, 'index'], ['role' => 'admin']);

    // Sozlamalar
    $r->add('GET', '/api/settings', [SettingsController::class, 'show']);
    $r->add('PUT', '/api/settings', [SettingsController::class, 'update'], ['role' => 'admin']);
};
