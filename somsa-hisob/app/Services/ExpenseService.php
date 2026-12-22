<?php
declare(strict_types=1);

namespace Somsa\Services;

use Somsa\Core\Database;
use Somsa\Core\HttpException;
use Somsa\Core\Request;
use Somsa\Core\Validator;

final class ExpenseService
{
    public const CATEGORIES = ['salary', 'gas', 'electricity', 'transport', 'other'];

    public static function list(string $from, string $to): array
    {
        $rows = Database::all(
            'SELECT e.*, u.full_name AS created_by_name FROM expenses e LEFT JOIN users u ON u.id = e.created_by
              WHERE e.expense_date BETWEEN ? AND ? ORDER BY e.expense_date DESC, e.id DESC LIMIT 500',
            [$from, $to]
        );
        return array_map([self::class, 'cast'], $rows);
    }

    public static function create(array $data, Request $request, ?int $userId): array
    {
        $clean = self::validate($data);
        $id = Database::insert(
            'INSERT INTO expenses (expense_date, category, amount, note, created_by) VALUES (?, ?, ?, ?, ?)',
            [$clean['expense_date'], $clean['category'], $clean['amount'], $clean['note'], $userId]
        );
        AuditService::log($userId, 'expense.create', 'expense', (string) $id, null, $clean, $request);
        return self::find($id);
    }

    public static function update(int $id, array $data, Request $request, ?int $userId): array
    {
        $old = self::find($id);
        $clean = self::validate($data + $old);
        Database::run(
            'UPDATE expenses SET expense_date = ?, category = ?, amount = ?, note = ?, updated_at = NOW() WHERE id = ?',
            [$clean['expense_date'], $clean['category'], $clean['amount'], $clean['note'], $id]
        );
        AuditService::log($userId, 'expense.update', 'expense', (string) $id,
            ['amount' => $old['amount'], 'category' => $old['category'], 'expense_date' => $old['expense_date']], $clean, $request);
        return self::find($id);
    }

    public static function delete(int $id, Request $request, ?int $userId): void
    {
        $old = self::find($id);
        Database::run('DELETE FROM expenses WHERE id = ?', [$id]);
        AuditService::log($userId, 'expense.delete', 'expense', (string) $id, $old, null, $request);
    }

    public static function find(int $id): array
    {
        $row = Database::one('SELECT e.*, u.full_name AS created_by_name FROM expenses e LEFT JOIN users u ON u.id = e.created_by WHERE e.id = ?', [$id]);
        if ($row === null) {
            throw new HttpException(404, 'Xarajat topilmadi.', 'not_found');
        }
        return self::cast($row);
    }

    private static function validate(array $data): array
    {
        return [
            'expense_date' => Validator::date($data['expense_date'] ?? date('Y-m-d'), 'expense_date'),
            'category' => Validator::enum($data['category'] ?? null, 'category', self::CATEGORIES),
            'amount' => round(Validator::decimal($data['amount'] ?? null, 'amount', 0.01, 1e12), 2),
            'note' => Validator::string($data['note'] ?? null, 'note', 0, 255, false),
        ];
    }

    private static function cast(array $r): array
    {
        return [
            'id' => (int) $r['id'],
            'expense_date' => $r['expense_date'],
            'category' => $r['category'],
            'amount' => (float) $r['amount'],
            'note' => $r['note'],
            'created_by_name' => $r['created_by_name'] ?? null,
            'created_at' => $r['created_at'],
        ];
    }
}
