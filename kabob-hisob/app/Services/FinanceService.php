<?php
declare(strict_types=1);

namespace Kh\Services;

use Kh\Core\Audit;
use Kh\Core\Auth;
use Kh\Core\Database;
use Kh\Core\HttpException;
use Kh\Core\ValidationException;

/** Xarajat kategoriyalari va xarajatlar. */
final class FinanceService
{
    public static function categories(): array
    {
        $rows = Database::all(
            'SELECT c.id, c.name, c.is_active, COUNT(e.id) AS expense_count
               FROM expense_categories c LEFT JOIN expenses e ON e.category_id = c.id
              GROUP BY c.id, c.name, c.is_active ORDER BY c.name'
        );
        return array_map(static fn($r) => [...$r, 'id' => (int) $r['id'], 'is_active' => (bool) $r['is_active'], 'expense_count' => (int) $r['expense_count']], $rows);
    }

    public static function saveCategory(?int $id, string $name): int
    {
        $dup = Database::value('SELECT id FROM expense_categories WHERE name = ?', [$name]);
        if ($dup && (int) $dup !== (int) $id) {
            throw new ValidationException(['name' => 'Bunday kategoriya mavjud']);
        }
        if ($id === null) {
            $newId = Database::insert('INSERT INTO expense_categories (name, is_active) VALUES (?, 1)', [$name]);
            Audit::log('expense_category.create', 'expense_category', $newId, ['name' => $name]);
            return $newId;
        }
        Database::exec('UPDATE expense_categories SET name = ? WHERE id = ?', [$name, $id]);
        Audit::log('expense_category.update', 'expense_category', $id, ['name' => $name]);
        return $id;
    }

    public static function list(string $from, string $to): array
    {
        $rows = Database::all(
            'SELECT e.id, e.expense_date, e.amount, e.description, e.category_id, c.name AS category_name,
                    u.full_name AS created_by_name
               FROM expenses e
               JOIN expense_categories c ON c.id = e.category_id
          LEFT JOIN users u ON u.id = e.created_by
              WHERE e.expense_date BETWEEN ? AND ?
              ORDER BY e.expense_date DESC, e.id DESC LIMIT 500',
            [$from, $to]
        );
        $total = 0.0;
        foreach ($rows as &$r) {
            $r['id'] = (int) $r['id'];
            $r['category_id'] = (int) $r['category_id'];
            $r['amount'] = (float) $r['amount'];
            $total += $r['amount'];
        }
        return ['items' => $rows, 'total' => round($total, 2)];
    }

    public static function create(array $d): int
    {
        $cat = Database::value('SELECT is_active FROM expense_categories WHERE id = ?', [$d['category_id']]);
        if ($cat === null || !(bool) $cat) {
            throw new ValidationException(['category_id' => 'Kategoriya topilmadi yoki faol emas']);
        }
        $id = Database::insert(
            'INSERT INTO expenses (category_id, expense_date, amount, description, created_by, created_at)
             VALUES (?, ?, ?, ?, ?, NOW())',
            [$d['category_id'], $d['expense_date'], round($d['amount'], 2), $d['description'] ?? null, Auth::id()]
        );
        Audit::log('expense.create', 'expense', $id, ['amount' => $d['amount'], 'category_id' => $d['category_id']]);
        return $id;
    }

    public static function delete(int $id): void
    {
        $row = Database::one('SELECT id, amount FROM expenses WHERE id = ?', [$id]);
        if ($row === null) {
            throw new HttpException(404, 'Xarajat topilmadi');
        }
        Database::exec('DELETE FROM expenses WHERE id = ?', [$id]);
        Audit::log('expense.delete', 'expense', $id, ['amount' => (float) $row['amount']]);
    }
}
