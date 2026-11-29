<?php
declare(strict_types=1);

namespace Kh\Services;

use Kh\Core\Database;
use Kh\Core\HttpException;
use Kh\Core\ValidationException;

/**
 * Dashboard va hisobotlar.
 *
 *  Savdo (sof)     = sotuv qatorlari - qaytarishlar
 *  Sotilgan tannarx = FIFO bo'yicha sotilgan tayyor mahsulot tannarxi - qaytarilgan tannarx
 *  Yalpi foyda     = Sof savdo - sotilgan tannarx
 *  Sof foyda       = Yalpi foyda - davr xarajatlari
 *
 * Tayyorlangan, lekin sotilmagan mahsulot tannarxi foydaga ta'sir qilmaydi;
 * u "product_batches" orqali tayyor qoldiq sifatida ko'rsatiladi.
 */
final class ReportService
{
    /** @return array{from:string, to:string} */
    public static function range(string $period, ?string $anchor = null): array
    {
        $day = $anchor ? new \DateTimeImmutable($anchor) : new \DateTimeImmutable('today');
        return match ($period) {
            'day' => ['from' => $day->format('Y-m-d'), 'to' => $day->format('Y-m-d')],
            'week' => [
                'from' => $day->modify('monday this week')->format('Y-m-d'),
                'to' => $day->modify('sunday this week')->format('Y-m-d'),
            ],
            'month' => [
                'from' => $day->modify('first day of this month')->format('Y-m-d'),
                'to' => $day->modify('last day of this month')->format('Y-m-d'),
            ],
            default => throw new ValidationException(['period' => 'day, week yoki month bo\'lishi kerak']),
        };
    }

    public static function checkRange(string $from, string $to): void
    {
        if ($from > $to) {
            throw new ValidationException(['to' => 'Tugash sanasi boshlanish sanasidan oldin bo\'lmasin']);
        }
        if ((new \DateTime($to))->diff(new \DateTime($from))->days > 370) {
            throw new ValidationException(['to' => 'Maksimal oraliq: 370 kun']);
        }
    }

    /**
     * Hisobot: mahsulotlar kesimida va umumiy.
     * $finance=false bo'lsa, tannarx va foyda maydonlari chiqarilmaydi.
     */
    public static function summary(string $from, string $to, bool $finance): array
    {
        self::checkRange($from, $to);
        $dtFrom = $from . ' 00:00:00';
        $dtTo = $to . ' 23:59:59';

        $products = Database::all(
            'SELECT p.id, p.name, p.product_type,
                    COALESCE(pr.produced, 0) AS produced, COALESCE(pr.defect, 0) AS defect,
                    COALESCE(pr.waste, 0) AS waste, COALESCE(pr.finished, 0) AS finished,
                    COALESCE(pr.planned, 0) AS planned, COALESCE(pr.input_cost, 0) AS input_cost,
                    COALESCE(sl.sold, 0) AS sold, COALESCE(sl.revenue, 0) AS revenue,
                    COALESCE(sl.cogs, 0) AS cogs
               FROM products p
          LEFT JOIN (
                SELECT product_id, SUM(planned_qty) planned, SUM(produced_qty) produced, SUM(defect_qty) defect,
                       SUM(waste_qty) waste, SUM(finished_qty) finished, SUM(input_cost) input_cost
                  FROM production_batches WHERE production_date BETWEEN ? AND ? GROUP BY product_id
               ) pr ON pr.product_id = p.id
          LEFT JOIN (
                SELECT si.product_id, SUM(si.quantity - si.returned_qty) sold,
                       SUM(si.line_total - si.refunded_amount) revenue,
                       SUM(si.cost_amount - si.returned_cost) cogs
                  FROM sale_items si JOIN sales s ON s.id = si.sale_id
                 WHERE s.sold_at BETWEEN ? AND ?
                 GROUP BY si.product_id
               ) sl ON sl.product_id = p.id
              ORDER BY p.product_type, p.name',
            [$from, $to, $dtFrom, $dtTo]
        );

        $stockRows = Database::all(
            'SELECT product_id, SUM(remaining_qty) qty, SUM(remaining_cost) value
               FROM product_batches GROUP BY product_id'
        );
        $stock = [];
        foreach ($stockRows as $s) {
            $stock[(int) $s['product_id']] = ['qty' => (int) $s['qty'], 'value' => (float) $s['value']];
        }

        $totals = ['produced' => 0, 'sold' => 0, 'revenue' => 0.0, 'cogs' => 0.0, 'input_cost' => 0.0];
        foreach ($products as &$p) {
            $p['id'] = (int) $p['id'];
            foreach (['produced', 'defect', 'waste', 'finished', 'planned', 'sold'] as $k) {
                $p[$k] = (int) $p[$k];
            }
            $p['revenue'] = round((float) $p['revenue'], 2);
            $p['cogs'] = round((float) $p['cogs'], 2);
            $p['input_cost'] = round((float) $p['input_cost'], 2);
            $p['gross_profit'] = round($p['revenue'] - $p['cogs'], 2);
            $p['stock_qty'] = $stock[$p['id']]['qty'] ?? 0;
            $p['stock_value'] = round($stock[$p['id']]['value'] ?? 0.0, 2);

            $totals['produced'] += $p['produced'];
            $totals['sold'] += $p['sold'];
            $totals['revenue'] += $p['revenue'];
            $totals['cogs'] += $p['cogs'];
            $totals['input_cost'] += $p['input_cost'];
        }
        unset($p);

        $expenses = Database::all(
            'SELECT c.id, c.name, COALESCE(SUM(e.amount), 0) AS amount
               FROM expense_categories c
          LEFT JOIN expenses e ON e.category_id = c.id AND e.expense_date BETWEEN ? AND ?
              GROUP BY c.id, c.name HAVING amount > 0 ORDER BY amount DESC',
            [$from, $to]
        );
        $expenses = array_map(static fn($e) => ['id' => (int) $e['id'], 'name' => $e['name'], 'amount' => round((float) $e['amount'], 2)], $expenses);
        $expenseTotal = round(array_sum(array_column($expenses, 'amount')), 2);

        $meat = self::meatSummary($from, $to, $dtFrom, $dtTo);

        $salesCount = (int) Database::value(
            "SELECT COUNT(*) FROM sales WHERE sold_at BETWEEN ? AND ? AND status = 'completed'",
            [$dtFrom, $dtTo]
        );

        $daily = Database::all(
            'SELECT DATE(s.sold_at) AS day, SUM(si.line_total - si.refunded_amount) AS revenue,
                    SUM(si.cost_amount - si.returned_cost) AS cogs
               FROM sale_items si JOIN sales s ON s.id = si.sale_id
              WHERE s.sold_at BETWEEN ? AND ?
              GROUP BY DATE(s.sold_at) ORDER BY day',
            [$dtFrom, $dtTo]
        );

        $revenue = round($totals['revenue'], 2);
        $cogs = round($totals['cogs'], 2);
        $gross = round($revenue - $cogs, 2);

        $result = [
            'period' => ['from' => $from, 'to' => $to],
            'totals' => [
                'revenue' => $revenue,
                'expenses' => $expenseTotal,
                'produced' => $totals['produced'],
                'sold' => $totals['sold'],
                'sales_count' => $salesCount,
                'average_check' => $salesCount > 0 ? round($revenue / $salesCount, 2) : 0.0,
            ],
            'products' => $products,
            'expenses' => $expenses,
            'meat' => $meat,
            'daily' => array_map(static fn($d) => [
                'day' => $d['day'],
                'revenue' => round((float) $d['revenue'], 2),
            ] + ($finance ? ['gross_profit' => round((float) $d['revenue'] - (float) $d['cogs'], 2)] : []), $daily),
        ];

        if ($finance) {
            $result['totals']['cogs'] = $cogs;
            $result['totals']['gross_profit'] = $gross;
            $result['totals']['net_profit'] = round($gross - $expenseTotal, 2);
            $result['totals']['input_cost'] = round($totals['input_cost'], 2);
            $result['totals']['finished_stock_value'] = round(array_sum(array_column($products, 'stock_value')), 2);
        } else {
            foreach ($result['products'] as &$p) {
                unset($p['cogs'], $p['gross_profit'], $p['input_cost'], $p['stock_value']);
            }
            unset($p);
        }

        return $result;
    }

    /** Dashboard: tanlangan davr (kun/hafta/oy) + joriy qoldiqlar. */
    public static function dashboard(string $period, bool $finance, ?string $anchor = null): array
    {
        $range = self::range($period, $anchor);
        $summary = self::summary($range['from'], $range['to'], $finance);
        $summary['period_name'] = $period;
        $summary['stock'] = [
            'finished' => SalesService::finishedStock(),
            'ingredients_low' => InventoryService::lowStock(),
            'ingredients_value' => round(array_sum(array_column(InventoryService::overview(), 'stock_value')), 2),
        ];
        if (!$finance) {
            unset($summary['stock']['ingredients_value']);
        }
        return $summary;
    }

    /** Excel uchun CSV (UTF-8 BOM, ';' ajratgich). */
    public static function csv(string $from, string $to, bool $finance): string
    {
        $s = self::summary($from, $to, $finance);
        $out = fopen('php://temp', 'w+');
        fwrite($out, "\xEF\xBB\xBF");
        $line = static function (array $row) use ($out) {
            fputcsv($out, $row, ';');
        };

        $line(['KABOB HISOB — hisobot', $from . ' — ' . $to]);
        $line([]);
        $line(['Mahsulot', 'Turi', 'Ishlab chiqarilgan', 'Brak', 'Chiqindi', 'Tayyor', 'Sotilgan', 'Savdo (UZS)']
            + ($finance ? ['Tannarx (UZS)', 'Yalpi foyda (UZS)'] : []));
        foreach ($s['products'] as $p) {
            $line([$p['name'], $p['product_type'], $p['produced'], $p['defect'], $p['waste'], $p['finished'], $p['sold'], $p['revenue']]
                + ($finance ? [$p['cogs'], $p['gross_profit']] : []));
        }
        $line([]);
        $line(['Xarajat kategoriyasi', 'Summa (UZS)']);
        foreach ($s['expenses'] as $e) {
            $line([$e['name'], $e['amount']]);
        }
        $line(['Jami xarajat', $s['totals']['expenses']]);
        $line([]);
        $line(['Go\'sht: sotib olingan (kg)', $s['meat']['purchased_kg']]);
        $line(['Go\'sht: tozalashda yo\'qolgan (kg)', $s['meat']['trim_loss_kg']]);
        $line(['Go\'sht: sof sarflangan (kg)', $s['meat']['used_kg']]);
        $line([]);
        $line(['Jami savdo (UZS)', $s['totals']['revenue']]);
        if ($finance) {
            $line(['Sotilgan tannarx (UZS)', $s['totals']['cogs']]);
            $line(['Yalpi foyda (UZS)', $s['totals']['gross_profit']]);
            $line(['Sof foyda (UZS)', $s['totals']['net_profit']]);
        }

        rewind($out);
        $csv = stream_get_contents($out);
        fclose($out);
        return $csv;
    }

    /** Go'sht: kirim, tozalash yo'qotishi va sof sarf (kg). */
    private static function meatSummary(string $from, string $to, string $dtFrom, string $dtTo): array
    {
        $purchased = Database::one(
            "SELECT COALESCE(SUM(pi.quantity), 0) AS kg, COALESCE(SUM(pi.line_total), 0) AS amount
               FROM purchase_items pi
               JOIN purchases p ON p.id = pi.purchase_id
               JOIN ingredients i ON i.id = pi.ingredient_id
              WHERE i.category = 'meat' AND p.purchase_date BETWEEN ? AND ?",
            [$from, $to]
        );
        $trim = (float) Database::value(
            "SELECT COALESCE(SUM(-m.qty), 0) FROM inventory_movements m
               JOIN ingredients i ON i.id = m.ingredient_id
              WHERE i.category = 'meat' AND m.movement_type = 'trim_loss' AND m.created_at BETWEEN ? AND ?",
            [$dtFrom, $dtTo]
        );
        $used = (float) Database::value(
            "SELECT COALESCE(SUM(-m.qty), 0) FROM inventory_movements m
               JOIN ingredients i ON i.id = m.ingredient_id
              WHERE i.category = 'meat' AND m.movement_type = 'consumption' AND m.created_at BETWEEN ? AND ?",
            [$dtFrom, $dtTo]
        );
        $stockKg = (float) Database::value(
            "SELECT COALESCE(SUM(b.remaining_qty), 0) FROM inventory_batches b
               JOIN ingredients i ON i.id = b.ingredient_id WHERE i.category = 'meat'"
        );
        return [
            'purchased_kg' => round((float) $purchased['kg'], 3),
            'purchase_amount' => round((float) $purchased['amount'], 2),
            'trim_loss_kg' => round($trim, 3),
            'used_kg' => round($used, 3),
            'stock_kg' => round($stockKg, 3),
        ];
    }
}
