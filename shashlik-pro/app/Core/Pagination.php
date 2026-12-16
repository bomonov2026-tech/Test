<?php
declare(strict_types=1);

namespace App\Core;

/**
 * Sahifalash: ?page=1&per_page=20 (per_page ≤ 100).
 */
final class Pagination
{
    public const MAX_PER_PAGE = 100;

    /** @return array{page: int, per_page: int} */
    public static function fromRequest(Request $request, int $defaultPerPage = 20): array
    {
        $page = max(1, (int) ($request->query['page'] ?? 1));
        $perPage = (int) ($request->query['per_page'] ?? $defaultPerPage);
        $perPage = min(self::MAX_PER_PAGE, max(1, $perPage));
        return ['page' => $page, 'per_page' => $perPage];
    }

    public static function offset(int $page, int $perPage): int
    {
        return max(0, ($page - 1) * $perPage);
    }

    /** @return array{page: int, per_page: int, total: int, pages: int} */
    public static function meta(int $total, int $page, int $perPage): array
    {
        return [
            'page'     => $page,
            'per_page' => $perPage,
            'total'    => $total,
            'pages'    => max(1, (int) ceil($total / max(1, $perPage))),
        ];
    }
}
