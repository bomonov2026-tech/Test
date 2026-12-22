<?php
declare(strict_types=1);

namespace Somsa\Controllers;

use Somsa\Core\Context;
use Somsa\Core\Request;
use Somsa\Core\Response;
use Somsa\Core\Validator;
use Somsa\Services\ExportService;
use Somsa\Services\InventoryService;
use Somsa\Services\ReportService;

final class ReportController
{
    public function show(Request $req, Context $ctx, array $p): Response
    {
        $period = ReportService::period(
            (string) $req->query('period', 'day'),
            (string) $req->query('date', date('Y-m-d'))
        );
        $summary = ReportService::summary($period['from'], $period['to']);
        return Response::ok(['period_type' => $period['type']] + $summary);
    }

    public function export(Request $req, Context $ctx, array $p): Response
    {
        $period = ReportService::period(
            (string) $req->query('period', 'day'),
            (string) $req->query('date', date('Y-m-d'))
        );
        $format = Validator::enum($req->query('format', 'xlsx'), 'format', ['xlsx', 'csv', 'pdf']);
        $summary = ReportService::summary($period['from'], $period['to']);
        $base = 'somsa-hisobot-' . $period['from'] . '_' . $period['to'];

        return match ($format) {
            'xlsx' => Response::file(
                ExportService::xlsx(self::sheets($summary)),
                'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
                $base . '.xlsx'
            ),
            'csv' => Response::file(
                ExportService::csv(self::csvRows($summary)),
                'text/csv; charset=utf-8',
                $base . '.csv'
            ),
            'pdf' => Response::file(
                ExportService::pdf('SOMSA HISOB — hisobot ' . $period['from'] . ' / ' . $period['to'], self::pdfLines($summary)),
                'application/pdf',
                $base . '.pdf'
            ),
        };
    }

    /** @return array<string,array<int,array<int,mixed>>> */
    private static function sheets(array $s): array
    {
        $t = $s['totals'];
        $summary = [
            ['Ko‘rsatkich', 'Qiymat'],
            ['Ishlab chiqarildi (dona)', $t['produced']],
            ['Brak (dona)', $t['defect']],
            ['Sotildi (dona)', $t['sold']],
            ['Tushum', $t['revenue']],
            ['Tannarx (sotilgan)', $t['cogs']],
            ['Yalpi foyda', $t['gross_profit']],
            ['Masalliq qiymati', $t['ingredient_cost']],
            ['Brak qiymati', $t['defect_value']],
            ['Xarajatlar', $t['expenses']],
            ['Sof foyda', $t['net_profit']],
        ];
        $products = [['Mahsulot', 'Ishlab chiqarildi', 'Brak', 'Yaroqli', 'Sotildi', 'Qoldiq (davr oxiri)', 'Tushum', 'Tannarx']];
        foreach ($s['products'] as $r) {
            $products[] = [$r['name'], $r['produced'], $r['defect'], $r['good'], $r['sold'], $r['unsold_end'], $r['revenue'], $r['cogs']];
        }
        $ingredients = [['Masalliq', 'Birlik', 'Sarflangan', 'Qiymati']];
        foreach ($s['ingredients'] as $r) {
            $ingredients[] = [$r['name'], $r['unit'], $r['qty'], $r['amount']];
        }
        $stock = [['Masalliq', 'Birlik', 'Qoldiq', 'Minimal', 'Xarid narxi', 'Qiymati']];
        foreach (InventoryService::list() as $r) {
            $stock[] = [$r['name'], $r['unit'], $r['stock_qty'], $r['min_qty'], $r['avg_price'], $r['stock_value']];
        }
        $expenses = [['Kategoriya', 'Summa']];
        foreach ($s['expenses_by_category'] as $cat => $amount) {
            $expenses[] = [$cat, $amount];
        }
        return [
            'Hisobot' => $summary,
            'Mahsulotlar' => $products,
            'Masalliq sarfi' => $ingredients,
            'Masalliq qoldig‘i' => $stock,
            'Xarajatlar' => $expenses,
        ];
    }

    private static function csvRows(array $s): array
    {
        $rows = [];
        foreach (self::sheets($s) as $title => $sheet) {
            $rows[] = [$title];
            foreach ($sheet as $row) {
                $rows[] = $row;
            }
            $rows[] = [];
        }
        return $rows;
    }

    private static function pdfLines(array $s): array
    {
        $t = $s['totals'];
        $lines = [
            'Davr: ' . $s['period']['from'] . ' — ' . $s['period']['to'],
            '',
            'Ishlab chiqarildi: ' . $t['produced'] . ' dona   Brak: ' . $t['defect'] . ' dona   Sotildi: ' . $t['sold'] . ' dona',
            'Tushum: ' . number_format($t['revenue'], 2, '.', ' ') . '   Tannarx: ' . number_format($t['cogs'], 2, '.', ' '),
            'Xarajatlar: ' . number_format($t['expenses'], 2, '.', ' ') . '   SOF FOYDA: ' . number_format($t['net_profit'], 2, '.', ' '),
            '',
            'MAHSULOTLAR',
        ];
        foreach ($s['products'] as $r) {
            $lines[] = sprintf('%-30s ishl:%5d  brak:%4d  sotildi:%5d  qoldiq:%5d  tushum:%12s',
                mb_substr($r['name'], 0, 30, 'UTF-8'), $r['produced'], $r['defect'], $r['sold'], $r['unsold_end'],
                number_format($r['revenue'], 0, '.', ' '));
        }
        $lines[] = '';
        $lines[] = 'MASALLIQ SARFI';
        foreach ($s['ingredients'] as $r) {
            $lines[] = sprintf('%-30s %12s %s   qiymati: %s', mb_substr($r['name'], 0, 30, 'UTF-8'), (string) $r['qty'], $r['unit'], number_format($r['amount'], 2, '.', ' '));
        }
        return $lines;
    }
}
