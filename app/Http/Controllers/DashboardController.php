<?php

namespace App\Http\Controllers;

use App\Models\Client;
use App\Models\Expense;
use App\Models\Invoice;
use Illuminate\Http\Request;

class DashboardController extends Controller
{
    public const PERIODS = [
        'all'        => 'គ្រប់ពេល',
        'month'      => 'ខែនេះ',
        'last_month' => 'ខែមុន',
        'year'       => 'ឆ្នាំនេះ',
    ];

    public function index(Request $request)
    {
        $period = array_key_exists((string) $request->query('period'), self::PERIODS) ? $request->query('period') : 'all';
        [$from, $to] = $this->range($period);

        $invoiceScope = fn ($q) => $from ? $q->whereDate('issue_date', '>=', $from)->whereDate('issue_date', '<=', $to) : $q;
        $expenseScope = fn ($q) => $from ? $q->whereDate('expense_date', '>=', $from)->whereDate('expense_date', '<=', $to) : $q;

        // ---- Summary cards ----
        $totalInvoiced = $invoiceScope(Invoice::query())->sum('total_amount');
        $totalSubtotal = $invoiceScope(Invoice::query())->sum('subtotal');
        $totalVat      = $invoiceScope(Invoice::query())->sum('vat_amount');
        $totalPaid     = $invoiceScope(Invoice::query())->where('status', 'Paid')->sum('total_amount');
        $totalUnpaid   = $invoiceScope(Invoice::query())->where('status', '!=', 'Paid')->sum('total_amount');
        $totalExpenses = $expenseScope(Expense::query())->sum('amount');
        $netProfit     = $totalSubtotal - $totalExpenses; // ចំណូលមុនពន្ធ − ចំណាយ
        $overdueCount  = $invoiceScope(Invoice::query())->where('status', 'Unpaid')->whereDate('due_date', '<', today())->count();

        // ---- Expense breakdown by category ----
        $byCategory = $expenseScope(Expense::query())
            ->selectRaw('category, SUM(amount) as total')
            ->groupBy('category')
            ->orderByDesc('total')
            ->pluck('total', 'category');

        // ---- Chart: last 6 months (independent of the period filter) ----
        $months = collect(range(5, 0))->map(fn ($i) => now()->startOfMonth()->subMonths($i));
        $start  = $months->first();

        $incomeByMonth = Invoice::where('issue_date', '>=', $start)->get()
            ->groupBy(fn ($i) => $i->issue_date->format('Y-m'))
            ->map(fn ($g) => round($g->sum('subtotal'), 2));
        $expenseByMonth = Expense::where('expense_date', '>=', $start)->get()
            ->groupBy(fn ($e) => $e->expense_date->format('Y-m'))
            ->map(fn ($g) => round($g->sum('amount'), 2));

        $chart = [
            'labels'   => $months->map(fn ($m) => $m->format('M Y'))->all(),
            'income'   => $months->map(fn ($m) => $incomeByMonth[$m->format('Y-m')] ?? 0)->all(),
            'expenses' => $months->map(fn ($m) => $expenseByMonth[$m->format('Y-m')] ?? 0)->all(),
        ];

        // ---- Invoice list (search + status filter + pagination) ----
        $status = $request->query('status');
        $search = trim((string) $request->query('q'));

        $invoices = $invoiceScope(Invoice::with('client'))
            ->when($status, function ($q) use ($status) {
                if ($status === 'Overdue') {
                    $q->where('status', 'Unpaid')->whereDate('due_date', '<', today());
                } elseif ($status === 'Unpaid') {
                    $q->where('status', 'Unpaid')->whereDate('due_date', '>=', today());
                } elseif ($status === 'Paid') {
                    $q->where('status', 'Paid');
                }
            })
            ->when($search !== '', function ($q) use ($search) {
                $q->where(function ($w) use ($search) {
                    $w->where('invoice_number', 'like', "%{$search}%")
                      ->orWhereHas('client', fn ($c) => $c->where('name', 'like', "%{$search}%"));
                });
            })
            ->latest('id')
            ->paginate(10)
            ->withQueryString();

        $expenses = $expenseScope(Expense::query())->orderByDesc('expense_date')->orderByDesc('id')->limit(15)->get();

        $clients = Client::withCount('invoices')
            ->withSum('invoices', 'total_amount')
            ->orderBy('name')
            ->get();

        return view('dashboard', [
            'period'        => $period,
            'periods'       => self::PERIODS,
            'status'        => $status,
            'search'        => $search,
            'totalInvoiced' => $totalInvoiced,
            'totalVat'      => $totalVat,
            'totalPaid'     => $totalPaid,
            'totalUnpaid'   => $totalUnpaid,
            'totalExpenses' => $totalExpenses,
            'netProfit'     => $netProfit,
            'overdueCount'  => $overdueCount,
            'byCategory'    => $byCategory,
            'chart'         => $chart,
            'invoices'      => $invoices,
            'expenses'      => $expenses,
            'clients'       => $clients,
            'categories'    => Expense::CATEGORIES,
        ]);
    }

    private function range(string $period): array
    {
        return match ($period) {
            'month'      => [now()->startOfMonth()->toDateString(), now()->endOfMonth()->toDateString()],
            'last_month' => [now()->subMonthNoOverflow()->startOfMonth()->toDateString(), now()->subMonthNoOverflow()->endOfMonth()->toDateString()],
            'year'       => [now()->startOfYear()->toDateString(), now()->endOfYear()->toDateString()],
            default      => [null, null],
        };
    }
}
