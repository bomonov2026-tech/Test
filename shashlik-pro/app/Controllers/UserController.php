<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Database;
use App\Core\HttpException;
use App\Core\Pagination;
use App\Core\Request;
use App\Core\Response;
use App\Services\UserService;

final class UserController
{
    public function index(Request $request): Response
    {
        ['page' => $page, 'per_page' => $perPage] = Pagination::fromRequest($request);
        $q = $request->query;
        $sort = (string) ($q['sort'] ?? 'full_name');
        $dir = (string) ($q['dir'] ?? 'asc');
        $result = UserService::list(
            ['q' => $q['q'] ?? '', 'role_id' => $q['role_id'] ?? '', 'active' => $q['active'] ?? ''],
            $page,
            $perPage,
            $sort,
            $dir
        );
        return Response::json($result['rows'], 200, Pagination::meta($result['total'], $page, $perPage));
    }

    /** Dropdown uchun rollar ro‘yxati (users.view yetarli). */
    public function roleOptions(Request $request): Response
    {
        $rows = Database::fetchAll('SELECT id, code, name FROM roles ORDER BY id');
        return Response::json(array_map(
            static fn (array $r): array => ['id' => (int) $r['id'], 'code' => $r['code'], 'name' => $r['name']],
            $rows
        ));
    }

    public function show(Request $request, array $params): Response
    {
        return Response::json(UserService::find($this->id($params)));
    }

    public function store(Request $request): Response
    {
        return Response::json(UserService::create($request->json()), 201);
    }

    public function update(Request $request, array $params): Response
    {
        return Response::json(UserService::update($this->id($params), $request->json()));
    }

    public function resetLink(Request $request, array $params): Response
    {
        return Response::json(UserService::issueResetLink($this->id($params)));
    }

    private function id(array $params): int
    {
        $id = $params['id'] ?? '';
        if (!ctype_digit((string) $id) || (int) $id <= 0) {
            throw HttpException::notFound('Foydalanuvchi topilmadi.', 'USER_NOT_FOUND');
        }
        return (int) $id;
    }
}
