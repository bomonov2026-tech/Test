<?php
declare(strict_types=1);

namespace Kh\Controllers;

use Kh\Core\Auth;
use Kh\Core\Config;
use Kh\Core\RawResponse;
use Kh\Core\Request;
use Kh\Core\Validator;
use Kh\Services\ReportService;

/** Hisobotlar: JSON, Excel (CSV) va chop etish/PDF uchun HTML. */
final class ReportController
{
    /** GET /reports?from=&to= */
    public function summary(): array
    {
        [$from, $to] = $this->range();
        return ReportService::summary($from, $to, Auth::can('reports.finance'));
    }

    /** GET /reports/export?from=&to= — Excel ochadigan CSV */
    public function export(): RawResponse
    {
        [$from, $to] = $this->range();
        $csv = ReportService::csv($from, $to, Auth::can('reports.finance'));
        return new RawResponse($csv, 'text/csv; charset=utf-8', "kabob-hisob_{$from}_{$to}.csv");
    }

    /** GET /reports/print?from=&to= — brauzerda ochiladi, "Chop etish → PDF" bilan saqlanadi */
    public function print(): RawResponse
    {
        [$from, $to] = $this->range();
        $finance = Auth::can('reports.finance');
        $s = ReportService::summary($from, $to, $finance);
        $e = static fn($v) => htmlspecialchars((string) $v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        $money = static fn($v) => number_format((float) $v, 0, '.', ' ') . ' UZS';
        $name = $e(Config::get('app.name', 'KABOB HISOB'));

        $rows = '';
        foreach ($s['products'] as $p) {
            $rows .= '<tr><td>' . $e($p['name']) . '</td><td class="n">' . (int) $p['produced'] . '</td>'
                . '<td class="n">' . (int) $p['defect'] . '</td><td class="n">' . (int) $p['waste'] . '</td>'
                . '<td class="n">' . (int) $p['sold'] . '</td><td class="n">' . $money($p['revenue']) . '</td>'
                . ($finance ? '<td class="n">' . $money($p['cogs']) . '</td><td class="n">' . $money($p['gross_profit']) . '</td>' : '')
                . '</tr>';
        }
        $exp = '';
        foreach ($s['expenses'] as $x) {
            $exp .= '<tr><td>' . $e($x['name']) . '</td><td class="n">' . $money($x['amount']) . '</td></tr>';
        }
        $profit = $finance
            ? '<div class="kpi"><span>Yalpi foyda</span><b>' . $money($s['totals']['gross_profit']) . '</b></div>'
              . '<div class="kpi"><span>Sof foyda</span><b>' . $money($s['totals']['net_profit']) . '</b></div>'
            : '';

        $html = <<<HTML
<!doctype html><html lang="uz"><head><meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<title>{$name} — hisobot {$e($from)} / {$e($to)}</title>
<style>
body{font-family:-apple-system,Segoe UI,Roboto,Arial,sans-serif;color:#111;margin:24px;font-size:13px}
h1{font-size:20px;margin:0 0 4px} h2{font-size:15px;margin:22px 0 8px}
.sub{color:#666;margin-bottom:14px}
.kpis{display:flex;gap:10px;flex-wrap:wrap}
.kpi{border:1px solid #ddd;border-radius:10px;padding:10px 14px;min-width:150px}
.kpi span{display:block;color:#666;font-size:11px}.kpi b{font-size:16px}
table{width:100%;border-collapse:collapse;margin-top:6px}
th,td{border-bottom:1px solid #e5e5e5;padding:6px 8px;text-align:left}
th{background:#f5f6f8;font-size:12px}td.n,th.n{text-align:right}
.btn{position:fixed;right:16px;top:16px;background:#2AABEE;color:#fff;border:0;border-radius:10px;padding:10px 16px;font-size:14px}
@media print{.btn{display:none}body{margin:10mm}}
</style></head><body>
<button class="btn" onclick="window.print()">PDF / Chop etish</button>
<h1>{$name}</h1>
<div class="sub">Davr: {$e($from)} — {$e($to)}</div>
<div class="kpis">
  <div class="kpi"><span>Jami savdo</span><b>{$money($s['totals']['revenue'])}</b></div>
  <div class="kpi"><span>Xarajatlar</span><b>{$money($s['totals']['expenses'])}</b></div>
  <div class="kpi"><span>Sotilgan mahsulot</span><b>{$e($s['totals']['sold'])} dona</b></div>
  <div class="kpi"><span>Cheklar soni</span><b>{$e($s['totals']['sales_count'])}</b></div>
  {$profit}
</div>
<h2>Mahsulotlar kesimida</h2>
<table><thead><tr><th>Mahsulot</th><th class="n">Ishlab chiqarildi</th><th class="n">Brak</th><th class="n">Chiqindi</th><th class="n">Sotildi</th><th class="n">Savdo</th>
{$this->financeHead($finance)}</tr></thead><tbody>{$rows}</tbody></table>
<h2>Xarajatlar</h2>
<table><thead><tr><th>Kategoriya</th><th class="n">Summa</th></tr></thead><tbody>{$exp}</tbody></table>
<h2>Go'sht</h2>
<table><tbody>
<tr><td>Sotib olingan (kg)</td><td class="n">{$e($s['meat']['purchased_kg'])}</td></tr>
<tr><td>Tozalashda yo'qolgan (kg)</td><td class="n">{$e($s['meat']['trim_loss_kg'])}</td></tr>
<tr><td>Sof sarflangan (kg)</td><td class="n">{$e($s['meat']['used_kg'])}</td></tr>
<tr><td>Omborda qoldiq (kg)</td><td class="n">{$e($s['meat']['stock_kg'])}</td></tr>
</tbody></table>
<p class="sub">Yaratilgan: {$e(date('Y-m-d H:i'))}</p>
</body></html>
HTML;
        return new RawResponse($html, 'text/html; charset=utf-8');
    }

    private function financeHead(bool $finance): string
    {
        return $finance ? '<th class="n">Tannarx</th><th class="n">Yalpi foyda</th>' : '';
    }

    private function range(): array
    {
        $from = Request::query('from', date('Y-m-01'));
        $to = Request::query('to', date('Y-m-d'));
        Validator::validate(['from' => $from, 'to' => $to], ['from' => 'required|date', 'to' => 'required|date']);
        return [$from, $to];
    }
}
