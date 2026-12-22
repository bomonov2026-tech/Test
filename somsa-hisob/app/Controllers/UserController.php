<?php
declare(strict_types=1);

namespace Somsa\Controllers;

use Somsa\Auth\AuthService;
use Somsa\Core\Context;
use Somsa\Core\Database;
use Somsa\Core\HttpException;
use Somsa\Core\Request;
use Somsa\Core\Response;
use Somsa\Core\Security;
use Somsa\Core\Validator;
use Somsa\Services\AuditService;

/** Faqat admin. Kuzatuvchilar (viewer) yaratiladi; yangi admin API orqali yaratilmaydi. */
final class UserController
{
    public function index(Request $req, Context $ctx, array $p): Response
    {
        $rows = Database::all(
            'SELECT id, full_name, username, role, status, telegram_id IS NOT NULL AS telegram_bound, last_login_at, created_at
               FROM users ORDER BY role, id'
        );
        return Response::ok(['items' => array_map(static fn(array $r): array => [
            'id' => (int) $r['id'],
            'full_name' => $r['full_name'],
            'username' => $r['username'],
            'role' => $r['role'],
            'status' => $r['status'],
            'telegram_bound' => (bool) $r['telegram_bound'],
            'last_login_at' => $r['last_login_at'],
            'created_at' => $r['created_at'],
        ], $rows)]);
    }

    /** Yangi kuzatuvchi. Kirish kodi BIR MARTA ko'rsatiladi. */
    public function create(Request $req, Context $ctx, array $p): Response
    {
        $fullName = Validator::string($req->input('full_name'), 'full_name', 2, 120);
        $username = Validator::string($req->input('username'), 'username', 0, 64, false);
        $username = $username !== null ? ltrim($username, '@') : null;

        $code = Security::generateAccessCode();
        $normalized = Security::normalizeCode($code);

        $userId = Database::tx(function () use ($fullName, $username, $normalized, $ctx): int {
            $id = Database::insert(
                "INSERT INTO users (full_name, username, role, status, created_by) VALUES (?, ?, 'viewer', 'active', ?)",
                [$fullName, $username, $ctx->userId()]
            );
            Database::insert(
                'INSERT INTO access_codes (user_id, code_index, code_hash) VALUES (?, ?, ?)',
                [$id, Security::codeIndex($normalized), Security::hashAccessCode($normalized)]
            );
            return $id;
        });

        AuditService::log($ctx->userId(), 'user.create', 'user', (string) $userId, null, ['full_name' => $fullName, 'role' => 'viewer'], $req);
        return Response::created(['id' => $userId, 'access_code' => $code, 'note' => 'Kodni foydalanuvchiga xavfsiz yetkazing. U faqat bir marta ko‘rsatiladi.']);
    }

    /** Kodni yangilash: yangi kod, eski kod bekor, sessiyalar yopiladi, Telegram bog'lanishi bo'shatiladi. */
    public function regenerateCode(Request $req, Context $ctx, array $p): Response
    {
        $id = $this->targetId($p);
        $user = $this->findUser($id);

        $code = Security::generateAccessCode();
        $normalized = Security::normalizeCode($code);

        Database::tx(function () use ($id, $normalized): void {
            Database::run(
                'INSERT INTO access_codes (user_id, code_index, code_hash, consumed_at) VALUES (?, ?, ?, NULL)
                 ON DUPLICATE KEY UPDATE code_index = VALUES(code_index), code_hash = VALUES(code_hash), consumed_at = NULL',
                [$id, Security::codeIndex($normalized), Security::hashAccessCode($normalized)]
            );
            Database::run('UPDATE users SET telegram_id = NULL WHERE id = ?', [$id]);
        });
        AuthService::revokeAllForUser($id);

        AuditService::log($ctx->userId(), 'user.regenerate_code', 'user', (string) $id, ['telegram_bound' => $user['telegram_id'] !== null], ['telegram_bound' => false], $req);
        return Response::ok(['id' => $id, 'access_code' => $code, 'note' => 'Yangi kod bilan foydalanuvchi qayta kiradi. Eski sessiyalar yopildi.']);
    }

    public function setStatus(Request $req, Context $ctx, array $p): Response
    {
        $id = $this->targetId($p);
        $user = $this->findUser($id);
        $status = Validator::enum($req->input('status'), 'status', ['active', 'blocked']);

        if ($id === $ctx->userId() && $status === 'blocked') {
            throw new HttpException(422, 'O‘zingizni bloklay olmaysiz.', 'validation_error', ['field' => 'status']);
        }

        Database::run('UPDATE users SET status = ? WHERE id = ?', [$status, $id]);
        if ($status === 'blocked') {
            AuthService::revokeAllForUser($id);
        }

        AuditService::log($ctx->userId(), 'user.status', 'user', (string) $id, ['status' => $user['status']], ['status' => $status], $req);
        return Response::ok(['id' => $id, 'status' => $status]);
    }

    private function targetId(array $p): int
    {
        return Validator::int($p['id'], 'id', 1);
    }

    private function findUser(int $id): array
    {
        $user = Database::one('SELECT * FROM users WHERE id = ?', [$id]);
        if ($user === null) {
            throw new HttpException(404, 'Foydalanuvchi topilmadi.', 'not_found');
        }
        return $user;
    }
}
