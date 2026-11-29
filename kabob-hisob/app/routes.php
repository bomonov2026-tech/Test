<?php
declare(strict_types=1);

/**
 * API marshrutlari. Format: $r->method(path, [Controller::class, 'metod'], 'permission', public?)
 * permission = null bo'lsa faqat login talab qilinadi.
 */

use Kh\Controllers\AdminController;
use Kh\Controllers\AuthController;
use Kh\Controllers\FinanceController;
use Kh\Controllers\InventoryController;
use Kh\Controllers\ProductionController;
use Kh\Controllers\RecipeController;
use Kh\Controllers\ReportController;
use Kh\Controllers\SalesController;
use Kh\Core\Router;

/** @var Router $r */

// ---- Auth ----
$r->post('/auth/telegram', [AuthController::class, 'telegram'], null, true);
$r->post('/auth/dev-login', [AuthController::class, 'devLogin'], null, true);
$r->get('/auth/me', [AuthController::class, 'me'], null, true);
$r->post('/auth/logout', [AuthController::class, 'logout']);

// ---- Dashboard ----
$r->get('/dashboard', [FinanceController::class, 'dashboard'], 'dashboard.view');

// ---- Ombor ----
$r->get('/inventory', [InventoryController::class, 'overview'], 'inventory.view');
$r->get('/inventory/batches', [InventoryController::class, 'batches'], 'inventory.view');
$r->get('/ingredients', [InventoryController::class, 'ingredients']);
$r->post('/ingredients', [InventoryController::class, 'createIngredient'], 'inventory.manage');
$r->put('/ingredients/{id}', [InventoryController::class, 'updateIngredient'], 'inventory.manage');
$r->get('/suppliers', [InventoryController::class, 'suppliers'], 'inventory.view');
$r->post('/suppliers', [InventoryController::class, 'createSupplier'], 'inventory.manage');
$r->get('/purchases', [InventoryController::class, 'purchases'], 'inventory.view');
$r->post('/purchases', [InventoryController::class, 'createPurchase'], 'inventory.manage');
$r->post('/batches/{id}/trim', [InventoryController::class, 'trim'], 'inventory.manage');
$r->post('/stocktakes', [InventoryController::class, 'stocktake'], 'inventory.manage');

// ---- Mahsulot va retseptlar ----
$r->get('/products', [RecipeController::class, 'products']);
$r->post('/products', [RecipeController::class, 'createProduct'], 'recipes.manage');
$r->put('/products/{id}', [RecipeController::class, 'updateProduct'], 'recipes.manage');
$r->get('/products/{id}/recipe', [RecipeController::class, 'recipe'], 'recipes.view');
$r->get('/products/{id}/versions', [RecipeController::class, 'versions'], 'recipes.view');
$r->post('/products/{id}/recipe', [RecipeController::class, 'newVersion'], 'recipes.manage');

// ---- Ishlab chiqarish ----
$r->get('/production', [ProductionController::class, 'list'], 'production.view');
$r->get('/production/plan', [ProductionController::class, 'plan'], 'production.view');
$r->post('/production', [ProductionController::class, 'create'], 'production.manage');

// ---- Savdo ----
$r->get('/sales', [SalesController::class, 'list'], 'sales.view');
$r->get('/sales/stock', [SalesController::class, 'stock'], 'sales.view');
$r->get('/sales/{id}', [SalesController::class, 'show'], 'sales.view');
$r->post('/sales', [SalesController::class, 'create'], 'sales.manage');
$r->post('/sales/{id}/returns', [SalesController::class, 'returnItem'], 'sales.refund');
$r->post('/sales/{id}/cancel', [SalesController::class, 'cancel'], 'sales.refund');

// ---- Xarajatlar ----
$r->get('/expenses', [FinanceController::class, 'expenses'], 'expenses.view');
$r->post('/expenses', [FinanceController::class, 'createExpense'], 'expenses.manage');
$r->delete('/expenses/{id}', [FinanceController::class, 'deleteExpense'], 'expenses.manage');
$r->get('/expense-categories', [FinanceController::class, 'categories'], 'expenses.view');
$r->post('/expense-categories', [FinanceController::class, 'saveCategory'], 'expenses.manage');
$r->put('/expense-categories/{id}', [FinanceController::class, 'updateCategory'], 'expenses.manage');

// ---- Hisobot ----
$r->get('/reports', [ReportController::class, 'summary'], 'reports.view');
$r->get('/reports/export', [ReportController::class, 'export'], 'reports.view');
$r->get('/reports/print', [ReportController::class, 'print'], 'reports.view');

// ---- Admin (faqat owner) ----
$r->get('/admin/users', [AdminController::class, 'users'], 'users.manage');
$r->post('/admin/users', [AdminController::class, 'createUser'], 'users.manage');
$r->put('/admin/users/{id}', [AdminController::class, 'updateUser'], 'users.manage');
$r->get('/admin/roles', [AdminController::class, 'roles'], 'users.manage');
$r->get('/admin/audit', [AdminController::class, 'audit'], 'users.manage');
$r->get('/admin/settings', [AdminController::class, 'settings'], 'settings.manage');
$r->put('/admin/settings', [AdminController::class, 'saveSettings'], 'settings.manage');
