<?php
declare(strict_types=1);

namespace Somsa\Services;

use Somsa\Core\Database;
use Somsa\Core\HttpException;
use Somsa\Core\Validator;

/**
 * Hisobotlar. Barcha raqamlar MySQL dagi haqiqiy yozuvlardan hisoblanadi.
 *
 *  Tushum         = faol sotuvlar summasi
 *  Tannarx (COGS) = sotilgan mahsulotlarning fiksatsiya qilingan tannarxi
 *  Masalliq qiymati = davrdagi faol partiyalarning masalliq tannarxi
 *  Brak           = brak mahsulotlarning tannarxi
 *  Sof foyda      = Tushum - Tannarx - Xarajatlar
 */
final class ReportService
{
    public static function period(string $period, string $date): array
    {
        $period = Validator::enum($period, 'period', ['day', 'week', 'month']);
        $date = Validator::date($date, 'date');
        $dt = new \DateTimeImmutable($date);

        return match ($period) {
            'day' => ['type' => 'day', 'from' => $date, 'to' => $date],
            'week' => [
                'type' => 'week',
                'from' => $dt->modify('monday this week')->format('Y-m-d'),
                'to' => $dt->modify('sunday this week')->format('Y-m-d'),
            ],
            'month' => [
                'type' => 'month',
                'from' => $dt->modify('first day of this month')->format('Y-m-d'),
                'to' => $dt->modify('last day of this month')->format('Y-m-d'),
            ],
        };
    }

    public static function summary(string $from, string $to): array
    {
        if ($from > $to) {
            throw new HttpException(422, 'Boshlanish sanasi tugash sanasidan katta.', 'validation_error', ['field' => 'date']);
        }

        $products = Database::all(
            "SELECT p.id, p.name, p.category, p.filling, p.stock_qty, p.stock_value, p.sort_order,
                    COALESCE(SUM(CASE WHEN b.status = 'active' THEN b.produced_qty END), 0) AS produced,
                    COALESCE(SUM(CASE WHEN b.status = 'active' THEN b.defect_qty END), 0) AS defect,
                    COALESCE(SUM(CASE WHEN b.status = 'active' THEN b.good_qty END), 0) AS good,
                    COALESCE(SUM(CASE WHEN b.status = 'active' THEN b.defect_value END), 0) AS defect_value
               FROM products p
          LEFT JOIN production_batches b ON b.product_id = p.id AND b.production_date BETWEEN ? AND ?
              GROUP BY p.id, p.name, p.category, p.filling, p.stock_qty, p.stock_value, p.sort_order
              ORDER BY p.sort_order, p.id",
            [$from, $to]
        );

        $sales = Database::all(
            "SELECT si.product_id, SUM(si.qty) AS qty, SUM(si.amount) AS revenue, SUM(si.cost_amount) AS cogs
               FROM sale_items si JOIN sales s ON s.id = si.sale_id AND s.status = 'active'
              WHERE s.sale_date BETWEEN ? AND ?
              GROUP BY si.product_id",
            [$from, $to]
        );
        $salesByProduct = [];
        foreach ($sales as $s) {
            $salesByProduct[(int) $s['product_id']] = $s;
        }

        $productRows = [];
        $totals = ['produced' => 0, 'defect' => 0, 'good' => 0, 'sold' => 0, 'revenue' => 0.0, 'cogs' => 0.0, 'defect_value' => 0.0];
        foreach ($products as $p) {
            $pid = (int) $p['id'];
            $sold = (int) ($salesByProduct[$pid]['qty'] ?? 0);
            $revenue = round((float) ($salesByProduct[$pid]['revenue'] ?? 0), 2);
            $cogs = round((float) ($salesByProduct[$pid]['cogs'] ?? 0), 2);
            $stockEnd = self::stockAtEnd($pid, (int) $p['stock_qty'], $to);
            $row = [
                'product_id' => $pid,
                'name' => $p['name'],
                'category' => $p['category'],
                'filling' => $p['filling'],
                'produced' => (int) $p['produced'],
                'defect' => (int) $p['defect'],
                'good' => (int) $p['good'],
                'sold' => $sold,
                'unsold_end' => $stockEnd,
                'revenue' => $revenue,
                'cogs' => $cogs,
                'defect_value' => round((float) $p['defect_value'], 2),
            ];
            $productRows[] = $row;
            $totals['produced'] += $row['produced'];
            $totals['defect'] += $row['defect'];
            $totals['good'] += $row['good'];
            $totals['sold'] += $sold;
            $totals['revenue'] += $revenue;
            $totals['cogs'] += $cogs;
            $totals['defect_value'] += $row['defect_value'];
        }

        $ingredientUsage = Database::all(
            "SELECT i.id, i.name, i.unit, SUM(pi.qty_used) AS qty, SUM(pi.amount) AS amount
               FROM production_items pi
               JOIN production_batches b ON b.id = pi.batch_id AND b.status = 'active'
               JOIN ingredients i ON i.id = pi.ingredient_id
              WHERE b.production_date BETWEEN ? AND ?
              GROUP BY i.id, i.name, i.unit, i.sort_order
              ORDER BY i.sort_order, i.id",
            [$from, $to]
        );
        $ingredientRows = array_map(static fn(array $r): array => [
            'id' => (int) $r['id'],
            'name' => $r['name'],
            'unit' => $r['unit'],
            'qty' => round((float) $r['qty'], 4),
            'amount' => round((float) $r['amount'], 2),
        ], $ingredientUsage);

        $ingredientCost = (float) Database::value(
            "SELECT COALESCE(SUM(ingredient_cost), 0) FROM production_batches WHERE status = 'active' AND production_date BETWEEN ? AND ?",
            [$from, $to]
        );

        $expenseRows = Database::all(
            'SELECT category, SUM(amount) AS amount FROM expenses WHERE expense_date BETWEEN ? AND ? GROUP BY category',
            [$from, $to]
        );
        $expensesByCategory = ['salary' => 0.0, 'gas' => 0.0, 'electricity' => 0.0, 'transport' => 0.0, 'other' => 0.0];
        foreach ($expenseRows as $e) {
            $expensesByCategory[$e['category']] = round((float) $e['amount'], 2);
        }
        $expenses = round(array_sum($expensesByCategory), 2);

        $revenue = round($totals['revenue'], 2);
        $cogs = round($totals['cogs'], 2);
        $gross = round($revenue - $cogs, 2);
        $net = round($gross - $expenses, 2);

        $lowStock = Database::all(
            'SELECT id, name, unit, stock_qty, min_qty FROM ingredients WHERE is_active = 1 AND min_qty > 0 AND stock_qty <= min_qty ORDER BY sort_order'
        );

        return [
            'period' => ['from' => $from, 'to' => $to],
            'products' => $productRows,
            'ingredients' => $ingredientRows,
            'expenses_by_category' => $expensesByCategory,
            'totals' => [
                'produced' => $totals['produced'],
                'defect' => $totals['defect'],
                'good' => $totals['good'],
                'sold' => $totals['sold'],
                'remaining_now' => (int) Database::value('SELECT COALESCE(SUM(stock_qty), 0) FROM products WHERE is_active = 1'),
                'remaining_value_now' => round((float) Database::value('SELECT COALESCE(SUM(stock_value), 0) FROM products WHERE is_active = 1'), 2),
                'revenue' => $revenue,
                'cogs' => $cogs,
                'gross_profit' => $gross,
                'ingredient_cost' => round($ingredientCost, 2),
                'defect_value' => round($totals['defect_value'], 2),
                'expenses' => $expenses,
                'net_profit' => $net,
            ],
            'low_stock' => array_map(static fn(array $r): array => [
                'id' => (int) $r['id'], 'name' => $r['name'], 'unit' => $r['unit'],
                'stock_qty' => (float) $r['stock_qty'], 'min_qty' => (float) $r['min_qty'],
            ], $lowStock),
        ];
    }

    /** Ayni sana oxiridagi tayyor mahsulot qoldig'i (joriy qoldiqdan orqaga hisoblanadi). */
    private static function stockAtEnd(int $productId, int $currentStock, string $to): int
    {
        $producedAfter = (int) Database::value(
            "SELECT COALESCE(SUM(good_qty), 0) FROM production_batches WHERE product_id = ? AND status = 'active' AND production_date > ?",
            [$productId, $to]
        );
        $soldAfter = (int) Database::value(
            "SELECT COALESCE(SUM(si.qty), 0) FROM sale_items si JOIN sales s ON s.id = si.sale_id AND s.status = 'active'
              WHERE si.product_id = ? AND s.sale_date > ?",
            [$productId, $to]
        );
        $adjustedAfter = (int) round((float) Database::value(
            "SELECT COALESCE(SUM(diff_qty), 0) FROM inventory_adjustments WHERE item_type = 'product' AND item_id = ? AND adjustment_date > ?",
            [$productId, $to]
        ));
        return max(0, $currentStock - $producedAfter + $soldAfter - $adjustedAfter);
    }

    /** Kunlik hisobot snapshotini daily_reports jadvaliga yozadi (upsert). */
    public static function saveDaily(string $date, array $summary): void
    {
        $t = $summary['totals'];
        Database::run(
            'INSERT INTO daily_reports (report_date, produced_qty, sold_qty, defect_qty, ingredient_cost, cogs, revenue, expenses, net_profit, snapshot, generated_at)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NOW())
             ON DUPLICATE KEY UPDATE produced_qty = VALUES(produced_qty), sold_qty = VALUES(sold_qty), defect_qty = VALUES(defect_qty),
                 ingredient_cost = VALUES(ingredient_cost), cogs = VALUES(cogs), revenue = VALUES(revenue),
                 expenses = VALUES(expenses), net_profit = VALUES(net_profit), snapshot = VALUES(snapshot), generated_at = NOW()',
            [
                $date, $t['produced'], $t['sold'], $t['defect'], $t['ingredient_cost'], $t['cogs'], $t['revenue'],
                $t['expenses'], $t['net_profit'], json_encode($summary, JSON_UNESCAPED_UNICODE),
            ]
        );
    }

    /** Bosh sahifa: bugungi ko'rsatkichlar. */
    public static function dashboard(string $today): array
    {
        $s = self::summary($today, $today);
        $stockRows = Database::all('SELECT COUNT(*) AS n FROM ingredients WHERE is_active = 1 AND min_qty > 0 AND stock_qty <= min_qty');
        return [
            'date' => $today,
            'produced_today' => $s['totals']['produced'],
            'sold_today' => $s['totals']['sold'],
            'remaining' => $s['totals']['remaining_now'],
            'remaining_value' => $s['totals']['remaining_value_now'],
            'revenue_today' => $s['totals']['revenue'],
            'cogs_today' => $s['totals']['cogs'],
            'expenses_today' => $s['totals']['expenses'],
            'net_profit_today' => $s['totals']['net_profit'],
            'low_stock' => $s['low_stock'],
            'low_stock_count' => (int) ($stockRows[0]['n'] ?? 0),
            'products' => array_map(static fn (array $p): array => [
                'id' => $p['product_id'],
                'name' => $p['name'],
                'category' => $p['category'],
                'sold' => $p['sold'],
            ], $s['products']),
        ];
    }
}
