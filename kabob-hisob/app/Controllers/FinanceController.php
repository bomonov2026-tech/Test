<?php
declare(strict_types=1);

namespace Kh\Controllers;

use Kh\Core\Auth;
use Kh\Core\Request;
use Kh\Core\Validator;
use Kh\Services\FinanceService;
use Kh\Services\ReportService;

/** Xarajatlar va dashboard. */
final class FinanceController
{
    /** GET /expenses?from=&to= */
    public function expenses(): array
    {
        $from = Request::query('from', date('Y-m-01'));
        $to = Request::query('to', date('Y-m-d'));
        Validator::validate(['from' => $from, 'to' => $to], ['from' => 'required|date', 'to' => 'required|date']);
        return FinanceService::list($from, $to);
    }

    /** POST /expenses */
    public function createExpense(): array
    {
        $d = Validator::validate(Request::json(), [
            'category_id' => 'required|id',
            'expense_date' => 'required|date',
            'amount' => 'required|number|min:0.01',
            'description' => 'nullable|string|max:255',
        ]);
        return ['id' => FinanceService::create($d)];
    }

    /** DELETE /expenses/{id} */
    public function deleteExpense(array $p): array
    {
        FinanceService::delete((int) $p['id']);
        return ['deleted' => true];
    }

    /** GET /expense-categories */
    public function categories(): array
    {
        return FinanceService::categories();
    }

    /** POST /expense-categories */
    public function saveCategory(): array
    {
        $d = Validator::validate(Request::json(), ['name' => 'required|string|max:120']);
        return ['id' => FinanceService::saveCategory(null, $d['name'])];
    }

    /** PUT /expense-categories/{id} */
    public function updateCategory(array $p): array
    {
        $d = Validator::validate(Request::json(), ['name' => 'required|string|max:120']);
        return ['id' => FinanceService::saveCategory((int) $p['id'], $d['name'])];
    }

    /** GET /dashboard?period=day|week|month&date=YYYY-MM-DD */
    public function dashboard(): array
    {
        $period = (string) Request::query('period', 'day');
        $date = Request::query('date');
        if ($date !== null) {
            Validator::validate(['date' => $date], ['date' => 'date']);
        }
        return ReportService::dashboard($period, Auth::can('dashboard.finance'), $date);
    }
}
