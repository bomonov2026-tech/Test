<?php
declare(strict_types=1);

namespace Kh\Services;

use Kh\Core\Audit;
use Kh\Core\Auth;
use Kh\Core\Database;
use Kh\Core\HttpException;
use Kh\Core\ValidationException;

/**
 * Savdo: tayyor mahsulotni FIFO bo'yicha sotish, qaytarish va bekor qilish.
 *
 * Eslatma: to'lov (naqd/karta) qabul qilinmaydi — faqat ichki sotuv qiymati saqlanadi.
 * Qaytarilgan mahsulot xuddi o'sha partiyaga (tannarxi bilan) qaytariladi.
 */
final class SalesService
{
    public static function list(array $f): array
    {
        $params = [$f['from'] . ' 00:00:00', $f['to'] . ' 23:59:59'];
        $rows = Database::all(
            'SELECT s.id, s.sold_at, s.status, s.total_amount, s.cost_amount, s.note,
                    s.cancel_reason, s.cancelled_at, u.full_name AS created_by_name,
                    COUNT(si.id) AS line_count, COALESCE(SUM(si.quantity - si.returned_qty), 0) AS qty,
                    COALESCE(SUM(si.line_total - si.refunded_amount), 0) AS net_amount
               FROM sales s
          LEFT JOIN sale_items si ON si.sale_id = s.id
          LEFT JOIN users u ON u.id = s.created_by
              WHERE s.sold_at BETWEEN ? AND ?
              GROUP BY s.id, s.sold_at, s.status, s.total_amount, s.cost_amount, s.note, s.cancel_reason, s.cancelled_at, u.full_name
              ORDER BY s.sold_at DESC, s.id DESC
              LIMIT 300',
            $params
        );
        return array_map(static function ($r) {
            $r['id'] = (int) $r['id'];
            $r['total_amount'] = (float) $r['total_amount'];
            $r['cost_amount'] = (float) $r['cost_amount'];
            $r['net_amount'] = (float) $r['net_amount'];
            $r['qty'] = (int) $r['qty'];
            $r['lines'] = (int) $r['line_count'];
            unset($r['line_count']);
            return $r;
        }, $rows);
    }

    public static function get(int $id): array
    {
        $sale = Database::one('SELECT * FROM sales WHERE id = ?', [$id]);
        if ($sale === null) {
            throw new HttpException(404, 'Savdo topilmadi');
        }
        $sale['id'] = (int) $sale['id'];
        $sale['items'] = Database::all(
            'SELECT si.*, p.name AS product_name
               FROM sale_items si JOIN products p ON p.id = si.product_id
              WHERE si.sale_id = ? ORDER BY si.id',
            [$id]
        );
        foreach ($sale['items'] as &$it) {
            $it['id'] = (int) $it['id'];
            $it['remaining_qty'] = (int) $it['quantity'] - (int) $it['returned_qty'];
            foreach (['unit_price', 'discount_amount', 'line_total', 'cost_amount', 'refunded_amount', 'returned_cost'] as $k) {
                $it[$k] = (float) $it[$k];
            }
        }
        $sale['returns'] = Database::all(
            'SELECT sr.id, sr.sale_item_id, sr.quantity, sr.refund_amount, sr.reason, sr.created_at, u.full_name AS by_name
               FROM sale_returns sr LEFT JOIN users u ON u.id = sr.created_by
              WHERE sr.sale_id = ? ORDER BY sr.id DESC',
            [$id]
        );
        return $sale;
    }

    /**
     * Tayyor mahsulot qoldig'i (mahsulot bo'yicha).
     */
    public static function finishedStock(): array
    {
        return Database::all(
            'SELECT p.id, p.name, p.product_type, p.sale_price,
                    COALESCE(SUM(pb.remaining_qty), 0) AS qty,
                    COALESCE(SUM(pb.remaining_cost), 0) AS value
               FROM products p LEFT JOIN product_batches pb ON pb.product_id = p.id
              WHERE p.is_active = 1
              GROUP BY p.id, p.name, p.product_type, p.sale_price ORDER BY p.product_type, p.name'
        );
    }

    /**
     * @param array{sold_at?:?string, note?:?string, items:array<int,array{product_id:int, quantity:int, unit_price?:?float, discount_amount?:?float}>} $d
     */
    public static function create(array $d): array
    {
        $userId = Auth::id();
        return Database::transaction(function () use ($d, $userId) {
            $soldAt = $d['sold_at'] ?? date('Y-m-d H:i:s');
            $saleId = Database::insert(
                'INSERT INTO sales (sold_at, status, total_amount, cost_amount, note, created_by, created_at)
                 VALUES (?, \'completed\', 0, 0, ?, ?, NOW())',
                [$soldAt, $d['note'] ?? null, $userId]
            );

            $total = 0.0;
            $cost = 0.0;
            $discountTotal = 0.0;
            foreach ($d['items'] as $i => $item) {
                $product = RecipeService::findProduct((int) $item['product_id']);
                if (!(bool) $product['is_active']) {
                    throw new ValidationException(["items.$i.product_id" => 'Mahsulot faol emas']);
                }
                $qty = (int) $item['quantity'];
                $price = isset($item['unit_price']) && $item['unit_price'] !== null
                    ? round((float) $item['unit_price'], 2)
                    : (float) $product['sale_price'];
                $discount = round((float) ($item['discount_amount'] ?? 0), 2);
                $gross = round($qty * $price, 2);
                if ($discount < 0 || $discount > $gross) {
                    throw new ValidationException(["items.$i.discount_amount" => 'Chegirma noto\'g\'ri']);
                }
                $lineTotal = round($gross - $discount, 2);

                $itemId = Database::insert(
                    'INSERT INTO sale_items (sale_id, product_id, quantity, unit_price, discount_amount, line_total, cost_amount, returned_qty, refunded_amount, returned_cost)
                     VALUES (?, ?, ?, ?, ?, ?, 0, 0, 0, 0)',
                    [$saleId, $product['id'], $qty, $price, $discount, $lineTotal]
                );
                $lineCost = self::consumeFinished((int) $product['id'], $qty, $itemId, $product['name']);
                Database::exec('UPDATE sale_items SET cost_amount = ? WHERE id = ?', [$lineCost, $itemId]);

                $total += $lineTotal;
                $cost += $lineCost;
                $discountTotal += $discount;
                if ($discount > 0) {
                    Audit::log('sale.discount', 'sale', $saleId, ['product' => $product['name'], 'discount' => $discount]);
                }
            }

            Database::exec(
                'UPDATE sales SET total_amount = ?, cost_amount = ? WHERE id = ?',
                [round($total, 2), round($cost, 2), $saleId]
            );
            Audit::log('sale.create', 'sale', $saleId, ['total' => round($total, 2), 'discount' => round($discountTotal, 2)]);
            return self::get($saleId);
        });
    }

    /** Qisman qaytarish (qty dona). Tannarx va summa FIFO iziga qarab qaytariladi. */
    public static function returnItem(int $saleId, int $saleItemId, int $qty, ?string $reason): array
    {
        $userId = Auth::id();
        return Database::transaction(function () use ($saleId, $saleItemId, $qty, $reason, $userId) {
            $sale = Database::one('SELECT id, status FROM sales WHERE id = ? FOR UPDATE', [$saleId]);
            if ($sale === null) {
                throw new HttpException(404, 'Savdo topilmadi');
            }
            if ($sale['status'] !== 'completed') {
                throw new ValidationException(['sale' => 'Bekor qilingan savdodan qaytarish mumkin emas']);
            }
            $it = Database::one(
                'SELECT * FROM sale_items WHERE id = ? AND sale_id = ? FOR UPDATE',
                [$saleItemId, $saleId]
            );
            if ($it === null) {
                throw new HttpException(404, 'Savdo qatori topilmadi');
            }
            $remaining = (int) $it['quantity'] - (int) $it['returned_qty'];
            if ($qty <= 0 || $qty > $remaining) {
                throw new ValidationException(['quantity' => "Qaytarish miqdori 1 dan $remaining gacha bo'lishi kerak"]);
            }

            $restored = self::restoreFinished($saleItemId, $qty);
            $netRevenue = round((float) $it['line_total'] - (float) $it['refunded_amount'], 2);
            $refund = $qty === $remaining ? $netRevenue : round($netRevenue * $qty / $remaining, 2);

            Database::exec(
                'UPDATE sale_items SET returned_qty = returned_qty + ?, refunded_amount = refunded_amount + ?,
                        returned_cost = returned_cost + ? WHERE id = ?',
                [$qty, $refund, $restored, $saleItemId]
            );
            $srId = Database::insert(
                'INSERT INTO sale_returns (sale_id, sale_item_id, quantity, refund_amount, cost_restored, reason, created_by, created_at)
                 VALUES (?, ?, ?, ?, ?, ?, ?, NOW())',
                [$saleId, $saleItemId, $qty, $refund, $restored, $reason, $userId]
            );
            Audit::log('sale.return', 'sale', $saleId, ['item' => $saleItemId, 'qty' => $qty, 'refund' => $refund, 'return_id' => $srId]);
            return self::get($saleId);
        });
    }

    /** Savdoni bekor qilish: barcha qatorlar qaytariladi, savdo "cancelled" bo'ladi. */
    public static function cancel(int $saleId, string $reason): array
    {
        $userId = Auth::id();
        return Database::transaction(function () use ($saleId, $reason, $userId) {
            $sale = Database::one('SELECT id, status FROM sales WHERE id = ? FOR UPDATE', [$saleId]);
            if ($sale === null) {
                throw new HttpException(404, 'Savdo topilmadi');
            }
            if ($sale['status'] !== 'completed') {
                throw new ValidationException(['sale' => 'Savdo allaqachon bekor qilingan']);
            }
            $items = Database::all('SELECT id, quantity, returned_qty FROM sale_items WHERE sale_id = ?', [$saleId]);
            foreach ($items as $it) {
                $rem = (int) $it['quantity'] - (int) $it['returned_qty'];
                if ($rem > 0) {
                    self::returnItemInternal($saleId, (int) $it['id'], $rem, 'Bekor qilish: ' . $reason, $userId);
                }
            }
            Database::exec(
                'UPDATE sales SET status = \'cancelled\', cancelled_by = ?, cancelled_at = NOW(), cancel_reason = ? WHERE id = ?',
                [$userId, $reason, $saleId]
            );
            Audit::log('sale.cancel', 'sale', $saleId, ['reason' => $reason]);
            return self::get($saleId);
        });
    }

    private static function returnItemInternal(int $saleId, int $saleItemId, int $qty, ?string $reason, ?int $userId): void
    {
        $it = Database::one('SELECT * FROM sale_items WHERE id = ? FOR UPDATE', [$saleItemId]);
        $remaining = (int) $it['quantity'] - (int) $it['returned_qty'];
        $restored = self::restoreFinished($saleItemId, $qty);
        $netRevenue = round((float) $it['line_total'] - (float) $it['refunded_amount'], 2);
        $refund = $qty === $remaining ? $netRevenue : round($netRevenue * $qty / $remaining, 2);
        Database::exec(
            'UPDATE sale_items SET returned_qty = returned_qty + ?, refunded_amount = refunded_amount + ?,
                    returned_cost = returned_cost + ? WHERE id = ?',
            [$qty, $refund, $restored, $saleItemId]
        );
        Database::insert(
            'INSERT INTO sale_returns (sale_id, sale_item_id, quantity, refund_amount, cost_restored, reason, created_by, created_at)
             VALUES (?, ?, ?, ?, ?, ?, ?, NOW())',
            [$saleId, $saleItemId, $qty, $refund, $restored, $reason, $userId]
        );
    }

    /**
     * Tayyor mahsulotni FIFO bo'yicha chiqarish. Iz sale_item_costs ga yoziladi.
     * Tranzaksiya ichida chaqirilishi kerak. Qaytaradi: tannarx.
     */
    private static function consumeFinished(int $productId, int $qty, int $saleItemId, string $productName): float
    {
        $batches = Database::all(
            'SELECT id, remaining_qty, remaining_cost FROM product_batches
              WHERE product_id = ? AND remaining_qty > 0
              ORDER BY produced_at ASC, id ASC FOR UPDATE',
            [$productId]
        );
        $available = array_sum(array_map(static fn($b) => (int) $b['remaining_qty'], $batches));
        if ($available < $qty) {
            throw new ValidationException(
                ['quantity' => "Omborda yetarli tayyor mahsulot yo'q: $productName (mavjud: $available)"],
                "Omborda yetarli tayyor mahsulot yo'q: $productName"
            );
        }

        $need = $qty;
        $total = 0.0;
        foreach ($batches as $b) {
            if ($need <= 0) {
                break;
            }
            $rq = (int) $b['remaining_qty'];
            $rc = (float) $b['remaining_cost'];
            $take = min($rq, $need);
            $amount = $take === $rq ? $rc : round($rc * $take / $rq, 2);

            Database::exec(
                'UPDATE product_batches SET remaining_qty = remaining_qty - ?, remaining_cost = remaining_cost - ? WHERE id = ?',
                [$take, $amount, $b['id']]
            );
            Database::insert(
                'INSERT INTO sale_item_costs (sale_item_id, product_batch_id, quantity, amount, returned_qty, returned_amount)
                 VALUES (?, ?, ?, ?, 0, 0)',
                [$saleItemId, $b['id'], $take, $amount]
            );
            $total += $amount;
            $need -= $take;
        }
        return round($total, 2);
    }

    /**
     * Qaytarilgan donalarni xuddi shu partiyalarga, tannarxi bilan qaytarish.
     * Qaytaradi: tiklangan tannarx.
     */
    private static function restoreFinished(int $saleItemId, int $qty): float
    {
        $rows = Database::all(
            'SELECT id, product_batch_id, quantity, amount, returned_qty, returned_amount
               FROM sale_item_costs
              WHERE sale_item_id = ? AND returned_qty < quantity
              ORDER BY id ASC FOR UPDATE',
            [$saleItemId]
        );
        $need = $qty;
        $restored = 0.0;
        foreach ($rows as $r) {
            if ($need <= 0) {
                break;
            }
            $avail = (int) $r['quantity'] - (int) $r['returned_qty'];
            $take = min($avail, $need);
            $leftAmount = (float) $r['amount'] - (float) $r['returned_amount'];
            $part = $take === $avail ? $leftAmount : round($leftAmount * $take / $avail, 2);

            Database::exec(
                'UPDATE sale_item_costs SET returned_qty = returned_qty + ?, returned_amount = returned_amount + ? WHERE id = ?',
                [$take, $part, $r['id']]
            );
            Database::exec(
                'UPDATE product_batches SET remaining_qty = remaining_qty + ?, remaining_cost = remaining_cost + ? WHERE id = ?',
                [$take, $part, $r['product_batch_id']]
            );
            $restored += $part;
            $need -= $take;
        }
        if ($need > 0) {
            throw new HttpException(500, 'Qaytarish izi topilmadi');
        }
        return round($restored, 2);
    }
}
