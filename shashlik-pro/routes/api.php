<?php
declare(strict_types=1);

/*
 * REST API marshrutlari (/api/...). Standart: auth=true, CSRF tekshiriladi.
 * perm — ruxsat kodi (config/rbac.php). allow_must_change — parolni almashtirish talab qilinsa ham ruxsat.
 */

use App\Controllers\AuditController;
use App\Controllers\AuthController;
use App\Controllers\DashboardController;
use App\Controllers\RoleController;
use App\Controllers\SettingsController;
use App\Controllers\UserController;
use App\Core\Router;

return static function (Router $r): void {
    // Ochiq (autentifikatsiyasiz) — faqat kirish va tiklash
    $r->post('/api/auth/login', [AuthController::class, 'login'], ['auth' => false]);
    $r->post('/api/auth/telegram', [AuthController::class, 'telegram'], ['auth' => false]);
    $r->post('/api/auth/password/forgot', [AuthController::class, 'forgot'], ['auth' => false]);
    $r->post('/api/auth/password/reset', [AuthController::class, 'resetPassword'], ['auth' => false]);

    // Sessiya
    $r->post('/api/auth/logout', [AuthController::class, 'logout'], ['allow_must_change' => true]);
    $r->get('/api/auth/me', [AuthController::class, 'me'], ['allow_must_change' => true]);
    $r->post('/api/me/password', [AuthController::class, 'changePassword'], ['allow_must_change' => true]);

    // Dashboard
    $r->get('/api/dashboard', [DashboardController::class, 'index'], ['perm' => 'dashboard.view']);

    // Foydalanuvchilar
    $r->get('/api/role-options', [UserController::class, 'roleOptions'], ['perm' => 'users.view']);
    $r->get('/api/users', [UserController::class, 'index'], ['perm' => 'users.view']);
    $r->post('/api/users', [UserController::class, 'store'], ['perm' => 'users.manage']);
    $r->get('/api/users/{id}', [UserController::class, 'show'], ['perm' => 'users.view']);
    $r->patch('/api/users/{id}', [UserController::class, 'update'], ['perm' => 'users.manage']);
    $r->post('/api/users/{id}/password-reset', [UserController::class, 'resetLink'], ['perm' => 'users.manage']);

    // Rollar va ruxsatlar
    $r->get('/api/permissions', [RoleController::class, 'catalog'], ['perm' => 'roles.view']);
    $r->get('/api/roles', [RoleController::class, 'index'], ['perm' => 'roles.view']);
    $r->post('/api/roles', [RoleController::class, 'store'], ['perm' => 'roles.manage']);
    $r->get('/api/roles/{id}', [RoleController::class, 'show'], ['perm' => 'roles.view']);
    $r->patch('/api/roles/{id}', [RoleController::class, 'update'], ['perm' => 'roles.manage']);
    $r->put('/api/roles/{id}/permissions', [RoleController::class, 'setPermissions'], ['perm' => 'roles.manage']);
    $r->delete('/api/roles/{id}', [RoleController::class, 'destroy'], ['perm' => 'roles.manage']);

    // Audit va kirish tarixi
    $r->get('/api/audit-logs', [AuditController::class, 'audit'], ['perm' => 'audit.view']);
    $r->get('/api/login-logs', [AuditController::class, 'logins'], ['perm' => 'audit.view']);

    // Sozlamalar
    $r->get('/api/settings', [SettingsController::class, 'show'], ['perm' => 'settings.manage']);
    $r->put('/api/settings', [SettingsController::class, 'update'], ['perm' => 'settings.manage']);
};
