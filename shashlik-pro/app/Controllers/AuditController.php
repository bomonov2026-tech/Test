<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Pagination;
use App\Core\Request;
use App\Core\Response;
use App\Core\Validator;
use App\Services\AuditService;
use App\Services\LoginLogService;

final class AuditController
{
    public function audit(Request $request): Response
    {
        $filters = $this->filters($request);
        ['page' => $page, 'per_page' => $perPage] = Pagination::fromRequest($request, 30);
        $result = AuditService::search([
            'entity_type'   => $filters['entity_type'] ?? null,
            'action_prefix' => $filters['action_prefix'] ?? null,
            'user_id'       => $filters['user_id'] ?? null,
            'from'          => $filters['from'] ?? null,
            'to'            => $filters['to'] ?? null,
        ], $page, $perPage);

        return Response::json($result['rows'], 200, Pagination::meta($result['total'], $page, $perPage));
    }

    public function logins(Request $request): Response
    {
        $filters = $this->filters($request);
        ['page' => $page, 'per_page' => $perPage] = Pagination::fromRequest($request, 30);
        $result = LoginLogService::search([
            'user_id' => $filters['user_id'] ?? null,
            'event'   => $filters['event'] ?? null,
            'from'    => $filters['from'] ?? null,
            'to'      => $filters['to'] ?? null,
        ], $page, $perPage);

        return Response::json($result['rows'], 200, Pagination::meta($result['total'], $page, $perPage));
    }

    /** @return array<string, mixed> */
    private function filters(Request $request): array
    {
        $raw = array_filter([
            'entity_type'   => $request->query['entity_type'] ?? null,
            'action_prefix' => $request->query['action'] ?? null,
            'user_id'       => $request->query['user_id'] ?? null,
            'event'         => $request->query['event'] ?? null,
            'from'          => $request->query['from'] ?? null,
            'to'            => $request->query['to'] ?? null,
        ], static fn ($v) => $v !== null && $v !== '');

        return Validator::validate($raw, [
            'entity_type'   => 'nullable|string|max:60',
            'action_prefix' => 'nullable|string|max:80',
            'user_id'       => 'nullable|int',
            'event'         => 'nullable|string|max:40',
            'from'          => 'nullable|date',
            'to'            => 'nullable|date',
        ]);
    }
}
