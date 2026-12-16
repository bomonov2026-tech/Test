<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\HttpException;
use App\Core\Request;
use App\Core\Response;
use App\Core\Validator;
use App\Services\RoleService;

final class RoleController
{
    public function index(Request $request): Response
    {
        return Response::json(RoleService::list());
    }

    public function catalog(Request $request): Response
    {
        return Response::json(RoleService::catalog());
    }

    public function show(Request $request, array $params): Response
    {
        return Response::json(RoleService::find($this->id($params)));
    }

    public function store(Request $request): Response
    {
        $input = $request->json();
        $data = Validator::validate($input, [
            'code'        => 'required|string|min:3|max:40',
            'name'        => 'required|string|min:2|max:100',
            'description' => 'nullable|string|max:255',
            'permissions' => 'nullable|array',
        ]);
        if (preg_match('/^[a-z][a-z0-9_]{2,39}$/', (string) $data['code']) !== 1) {
            throw HttpException::unprocessable(['code' => 'Kod: kichik lotin harf, raqam va pastki chiziq (3–40 belgi).']);
        }
        if ($data['code'] === 'super_admin') {
            throw HttpException::unprocessable(['code' => 'Bu kod band.']);
        }
        $data['permissions'] = array_values(array_map('strval', $data['permissions'] ?? []));

        return Response::json(RoleService::create($data), 201);
    }

    public function update(Request $request, array $params): Response
    {
        $data = Validator::validatePresent($request->json(), [
            'name'        => 'required|string|min:2|max:100',
            'description' => 'nullable|string|max:255',
        ]);
        return Response::json(RoleService::updateMeta($this->id($params), $data));
    }

    public function setPermissions(Request $request, array $params): Response
    {
        $data = Validator::validate($request->json(), ['permissions' => 'required|array']);
        $codes = array_values(array_map('strval', $data['permissions']));
        return Response::json(RoleService::setPermissions($this->id($params), $codes));
    }

    public function destroy(Request $request, array $params): Response
    {
        RoleService::delete($this->id($params));
        return Response::json(['message' => 'Rol o‘chirildi.']);
    }

    private function id(array $params): int
    {
        $id = $params['id'] ?? '';
        if (!ctype_digit((string) $id) || (int) $id <= 0) {
            throw HttpException::notFound('Rol topilmadi.', 'ROLE_NOT_FOUND');
        }
        return (int) $id;
    }
}
