<?php

namespace App\Services;

use App\Models\Expense;
use App\Models\Invoice;
use App\Models\PayrollEntry;
use App\Models\TaxPeriod;
use Carbon\Carbon;

/**
 * Builds the monthly tax filing (Sale / Purchase / VAT / WHT / TOS / Fringe / Summary).
 *
 * The calculation rules follow the company's existing "Monthly Tax" Excel workbook:
 *  - USD amounts are rounded to 2 decimals, KHR totals are converted from the USD column totals
 *    and rounded to whole riel.
 *  - VAT in KHR is computed on the KHR taxable total (round(value x 10%)), not row by row.
 */
class TaxReport
{
    public TaxPeriod $period;
    public Carbon $start;
    public Carbon $end;
    public float $rate;      // exchange rate for VAT / sales / purchases / WHT / PPT
    public float $prate;     // payroll rate for TOS / fringe benefit
    public float $vat;       // VAT rate (0.10)

    public function __construct(public string $month)
    {
        $this->period = TaxPeriod::forMonth($month);
        $this->start  = Carbon::createFromFormat('Y-m-d', $month . '-01')->startOfDay();
        $this->end    = $this->start->copy()->endOfMonth();
        $this->rate   = (float) $this->period->exchange_rate;
        $this->prate  = (float) $this->period->payroll_rate;
        $this->vat    = (float) config('invoice.vat_rate');
    }

    public static function make(string $month): self
    {
        return new self($month);
    }

    public function build(): array
    {
        $sales    = $this->sales();
        $purchase = $this->purchases();
        $vat      = $this->vatForm($sales, $purchase);
        $wht      = $this->wht();
        $payroll  = $this->payroll();
        $summary  = $this->summary($vat, $sales, $wht, $payroll);

        return [
            'period'   => $this->period,
            'month'    => $this->month,
            'rate'     => $this->rate,
            'prate'    => $this->prate,
            'sales'    => $sales,
            'purchase' => $purchase,
            'vat'      => $vat,
            'wht'      => $wht,
            'payroll'  => $payroll,
            'summary'  => $summary,
            'warnings' => $this->warnings($sales, $purchase),
        ];
    }

    // ------------------------------------------------------------------ Sales

    private function sales(): array
    {
        $cols = ['H', 'I', 'J', 'K', 'L', 'M', 'N'];
        $rows = [];

        $invoices = Invoice::with(['client', 'items'])
            ->whereDate('issue_date', '>=', $this->start->toDateString())->whereDate('issue_date', '<=', $this->end->toDateString())
            ->orderBy('issue_date')->orderBy('id')->get();

        foreach ($invoices as $inv) {
            $c = array_fill_keys($cols, 0.0);
            $sub = (float) $inv->subtotal;
            $vat = (float) $inv->vat_amount;

            switch ($inv->sale_type) {
                case 'consumer':       $c['M'] = $sub; $c['N'] = $vat; break;
                case 'nontaxable':
                case 'accrual':        $c['H'] = $sub; break;
                case 'export':         $c['I'] = $sub; break;
                case 'accrued_income': $c['L'] = $sub; break;
                default:               $c['J'] = $sub; $c['K'] = $vat; // taxable
            }

            $total = round(array_sum($c), 2);

            $rows[] = $c + [
                'id'          => $inv->id,
                'date'        => $inv->issue_date,
                'number'      => $inv->invoice_number,
                'client'      => $inv->client?->name,
                'tin'         => $inv->client?->vat_tin,
                'description' => $inv->items->pluck('description')->implode(' / '),
                'remark'      => $inv->remark,
                'type'        => $inv->sale_type,
                'O'           => $total,
                'khr'         => round($total * $this->rate, 0),
            ];
        }

        $usd = [];
        foreach (array_merge($cols, ['O']) as $col) {
            $usd[$col] = round(array_sum(array_column($rows, $col)), 2);
        }

        $khr = [
            'H' => round($usd['H'] * $this->rate, 0),
            'I' => round($usd['I'] * $this->rate, 0),
            'J' => round($usd['J'] * $this->rate, 0),
            'L' => round($usd['L'] * $this->rate, 0),
            'M' => round($usd['M'] * $this->rate, 0),
        ];
        $khr['K'] = round($khr['J'] * $this->vat, 0);
        $khr['N'] = round($khr['M'] * $this->vat, 0);
        $khr['O'] = round($khr['H'] + $khr['I'] + $khr['J'] + $khr['K'] + $khr['L'] + $khr['M'] + $khr['N'], 0);

        // Prepayment on profit tax (PPT, 1%): turnover without VAT, excluding accrual journal entries
        $accrualUsd = round(collect($rows)->where('type', 'accrual')->sum('H'), 2);
        $ppt = [
            'incl_usd'  => round($usd['O'] - $accrualUsd, 2),
            'vat_usd'   => round($usd['K'] + $usd['N'], 2),
            'accrual_usd' => $accrualUsd,
        ];
        $ppt['excl_usd'] = round($ppt['incl_usd'] - $ppt['vat_usd'], 2);
        $ppt['incl_khr'] = $khr['O'] - round($accrualUsd * $this->rate, 0);
        $ppt['vat_khr']  = $khr['K'] + $khr['N'];
        $ppt['excl_khr'] = $ppt['incl_khr'] - $ppt['vat_khr'];
        $ppt['rate']     = 0.01;
        $ppt['tax_usd']  = round($ppt['excl_usd'] * 0.01, 2);
        $ppt['tax_khr']  = $ppt['excl_khr'] * 0.01;

        return compact('rows', 'usd', 'khr', 'ppt');
    }

    // --------------------------------------------------------------- Purchases

    private function purchases(): array
    {
        $cols = ['G', 'H', 'I', 'J', 'K', 'L', 'M', 'N'];
        $rows = [];

        $expenses = Expense::whereDate('expense_date', '>=', $this->start->toDateString())->whereDate('expense_date', '<=', $this->end->toDateString())
            ->orderBy('expense_date')->orderBy('id')->get();

        foreach ($expenses as $ex) {
            $c = array_fill_keys($cols, 0.0);
            $amount = (float) $ex->amount;
            $vat    = (float) $ex->vat_amount;

            switch ($ex->purchase_type) {
                case 'local':         $c['M'] = round($amount - $vat, 2); $c['N'] = $vat; break;
                case 'ecommerce':     $c['I'] = $amount; $c['J'] = $vat; break;       // self-assessed VAT, not paid to supplier
                case 'import':        $c['K'] = round($amount - $vat, 2); $c['L'] = $vat; break;
                case 'noncreditable': $c['G'] = $amount; break;
                default:              $c['H'] = $amount;
            }

            $rows[] = $c + [
                'id'          => $ex->id,
                'date'        => $ex->expense_date,
                'number'      => $ex->invoice_no,
                'supplier'    => $ex->supplier ?: $ex->title,
                'tin'         => $ex->supplier_tin,
                'description' => $ex->title,
                'notes'       => $ex->notes,
                'type'        => $ex->purchase_type,
                'wht'         => $ex->wht_tag,
                'O'           => round($amount, 2),
                'khr'         => round($amount * $this->rate, 0),
            ];
        }

        $usd = [];
        foreach (array_merge($cols, ['O']) as $col) {
            $usd[$col] = round(array_sum(array_column($rows, $col)), 2);
        }

        $khr = [];
        foreach (['G', 'H', 'I', 'K', 'L', 'M', 'O'] as $col) {
            $khr[$col] = round($usd[$col] * $this->rate, 0);
        }
        $khr['J'] = round($khr['I'] * $this->vat, 0);
        $khr['N'] = round($khr['M'] * $this->vat, 0);

        return compact('rows', 'usd', 'khr');
    }

    // ---------------------------------------------------------------- VAT form

    private function vatForm(array $s, array $p): array
    {
        $b = [];
        $b['05'] = (float) $this->period->input_credit_prev;
        $b['06'] = $p['khr']['G'] + $p['khr']['H'];
        $b['07'] = $p['khr']['M'];
        $b['08'] = $p['khr']['N'];
        $b['09'] = $p['khr']['I'];
        $b['10'] = $p['khr']['J'];
        $b['11'] = $p['khr']['K'];
        $b['12'] = $p['khr']['L'];
        $b['13'] = $b['05'] + $b['08'] + $b['10'] + $b['12'];          // total input tax

        $b['14'] = $s['khr']['H'];                                     // non-taxable sales
        $b['15'] = $s['khr']['I'];                                     // 0% exports
        $b['16'] = $s['khr']['J'] + $s['khr']['L'] + $s['khr']['M'];   // 10% standard rated sales
        $b['17'] = $s['khr']['K'] + $s['khr']['N'];                    // output VAT

        $diff = $b['17'] - $b['13'];
        $b['18'] = max($diff, 0);                                      // VAT payable
        $b['20'] = max(-$diff, 0);                                     // credit carried forward
        $b['check'] = $b['17'] - round($b['16'] * $this->vat, 0);      // output VAT vs 10% of base
        $b['payable_usd'] = round($b['18'] / $this->rate, 2);
        $b['claim_usd']   = round($b['20'] / $this->rate, 2);

        return $b;
    }

    // --------------------------------------------------------------------- WHT

    private function wht(): array
    {
        $sections = [
            'rental'       => ['tag' => 'WHT 10%', 'rate' => 0.10],
            'services'     => ['tag' => 'WHT 15%', 'rate' => 0.15],
            'nonresident'  => ['tag' => 'WHT 14%', 'rate' => 0.14],
        ];

        $expenses = Expense::whereDate('expense_date', '>=', $this->start->toDateString())->whereDate('expense_date', '<=', $this->end->toDateString())
            ->whereNotNull('wht_tag')->orderBy('expense_date')->orderBy('id')->get();

        $out = [];
        foreach ($sections as $key => $def) {
            $rows = [];
            foreach ($expenses->where('wht_tag', $def['tag']) as $ex) {
                $amount = (float) $ex->amount;
                $base = config('invoice.tax.wht_base') === 'total' ? $amount : round($amount - (float) $ex->vat_amount, 2);
                $khr  = round($base * $this->rate, 0);
                $rows[] = [
                    'name'      => $ex->supplier ?: $ex->title,
                    'objective' => $ex->title,
                    'invoice'   => $ex->invoice_no,
                    'usd'       => $base,
                    'khr'       => $khr,
                    'rate'      => $def['rate'],
                    'tax_usd'   => round($base * $def['rate'], 2),
                    'tax_khr'   => round($khr * $def['rate'], 0),
                ];
            }

            $usd = round(array_sum(array_column($rows, 'usd')), 2);
            $khr = round(array_sum(array_column($rows, 'khr')), 0);

            $out[$key] = [
                'rows'    => $rows,
                'rate'    => $def['rate'],
                'usd'     => $usd,
                'khr'     => $khr,
                'tax_usd' => round($usd * $def['rate'], 2),
                'tax_khr' => round($khr * $def['rate'], 0),
            ];
        }

        $out['total_usd'] = round(array_sum(array_column($out, 'tax_usd')), 2);
        $out['total_khr'] = round(array_sum(array_column($out, 'tax_khr')), 0);

        return $out;
    }

    // ----------------------------------------------------------------- Payroll

    public static function salaryTax(float $base): array
    {
        if ($base < 1500000)       return [0.0, 0.0];
        if ($base < 2000000)       return [0.05, $base * 0.05 - 75000];
        if ($base < 8500000)       return [0.10, $base * 0.10 - 175000];
        if ($base < 12500000)      return [0.15, $base * 0.15 - 600000];
        return [0.20, $base * 0.20 - 1225000];
    }

    private function payroll(): array
    {
        $allowance = (float) config('invoice.tax.dependant_allowance');
        $defaultDeduction = round((float) config('invoice.tax.salary_deduction_khr') / $this->prate, 2);

        $rows = [];
        foreach (PayrollEntry::where('month', $this->month)->orderBy('code')->orderBy('id')->get() as $e) {
            $deduction = $e->deduction ?? $defaultDeduction;
            $net   = round($e->basic_salary - $deduction, 2);
            $total = round($net + $e->bonus + $e->seniority, 2);
            $khr   = round($total * $this->prate, 0);
            $allow = ($e->spouse + $e->children) * $allowance;
            $base  = $khr - $allow;
            [$taxRate, $tax] = self::salaryTax($base);
            $tax = round($tax, 0);

            $fringeKhr = $e->fringe_usd * $this->prate;
            $fringeTax = $fringeKhr * 0.20;

            $rows[] = [
                'id' => $e->id, 'code' => $e->code, 'name' => $e->name, 'nationality' => $e->nationality,
                'position' => $e->position, 'basic' => $e->basic_salary, 'deduction' => $deduction, 'custom_deduction' => $e->deduction,
                'net' => $net, 'bonus' => $e->bonus, 'seniority' => $e->seniority, 'total' => $total,
                'khr' => $khr, 'spouse' => $e->spouse, 'children' => $e->children, 'allowance' => $allow,
                'base' => $base, 'tax_rate' => $taxRate, 'tax_khr' => $tax,
                'tax_usd' => round($tax / $this->prate, 2),
                'fringe_usd' => $e->fringe_usd, 'fringe_desc' => $e->fringe_desc,
                'fringe_khr' => $fringeKhr, 'fringe_tax_khr' => $fringeTax,
                'fringe_tax_usd' => $fringeTax / $this->prate,
            ];
        }

        $brackets = [];
        foreach ([0.0, 0.05, 0.10, 0.15, 0.20] as $r) {
            $g = collect($rows)->filter(fn ($x) => abs($x['tax_rate'] - $r) < 0.00001);
            $khr = round($g->sum('khr'), 0);
            $spouse = $g->sum('spouse');
            $kids = $g->sum('children');
            $allow = ($spouse + $kids) * $allowance;
            $brackets[] = [
                'rate' => $r, 'count' => $g->count(), 'khr' => $khr, 'spouse' => $spouse, 'children' => $kids,
                'allowance' => $allow, 'base' => round($khr - $allow, 0), 'tax' => round($g->sum('tax_khr'), 0),
            ];
        }

        $totals = [
            'basic' => round(collect($rows)->sum('net'), 2),
            'total' => round(collect($rows)->sum('total'), 2),
            'khr'   => round(collect($rows)->sum('khr'), 0),
            'allowance' => collect($rows)->sum('allowance'),
            'base'  => round(collect($rows)->sum('base'), 0),
            'tax_khr' => round(collect($rows)->sum('tax_khr'), 0),
            'tax_usd' => round(collect($rows)->sum('tax_usd'), 2),
            'fringe_usd' => collect($rows)->sum('fringe_usd'),
            'fringe_khr' => collect($rows)->sum('fringe_khr'),
            'fringe_tax_khr' => collect($rows)->sum('fringe_tax_khr'),
            'fringe_tax_usd' => collect($rows)->sum('fringe_tax_usd'),
        ];

        return compact('rows', 'brackets', 'totals');
    }

    // ----------------------------------------------------------------- Summary

    private function summary(array $vat, array $sales, array $wht, array $payroll): array
    {
        $tos = ['khr' => $payroll['totals']['tax_khr'], 'rate' => $this->prate, 'usd' => $payroll['totals']['tax_usd']];
        $fob = ['khr' => $payroll['totals']['fringe_tax_khr'], 'rate' => $this->prate, 'usd' => $payroll['totals']['fringe_tax_usd']];
        $sub1 = ['khr' => round($tos['khr'] + $fob['khr'], 0), 'usd' => round($tos['usd'] + $fob['usd'], 2)];

        $vatRow = ['khr' => $vat['18'], 'rate' => $this->rate, 'usd' => $vat['payable_usd']];
        $pptRow = ['khr' => $sales['ppt']['tax_khr'], 'rate' => $this->rate, 'usd' => $sales['ppt']['tax_usd']];
        $sub2 = ['khr' => round($vatRow['khr'] + $pptRow['khr'], 0), 'usd' => round($vatRow['usd'] + $pptRow['usd'], 2)];

        $w10 = ['khr' => $wht['rental']['tax_khr'], 'rate' => $this->rate, 'usd' => $wht['rental']['tax_usd']];
        $w15 = ['khr' => $wht['services']['tax_khr'], 'rate' => $this->rate, 'usd' => $wht['services']['tax_usd']];
        $w14 = ['khr' => $wht['nonresident']['tax_khr'], 'rate' => $this->rate, 'usd' => $wht['nonresident']['tax_usd']];
        $sub3 = ['khr' => round($w10['khr'] + $w15['khr'] + $w14['khr'], 0), 'usd' => round($w10['usd'] + $w15['usd'] + $w14['usd'], 2)];

        $total = [
            'khr' => $sub1['khr'] + $sub2['khr'] + $sub3['khr'],
            'usd' => round($sub1['usd'] + $sub2['usd'] + $sub3['usd'], 2),
        ];

        return compact('tos', 'fob', 'sub1', 'vatRow', 'pptRow', 'sub2', 'w10', 'w15', 'w14', 'sub3', 'total');
    }

    // ---------------------------------------------------------------- Warnings

    private function warnings(array $sales, array $purchase): array
    {
        $w = [];

        if (! $this->period->rates_confirmed) {
            $w[] = ['level' => 'warning', 'text' => "អត្រាប្តូរប្រាក់ខែនេះ ({$this->rate} / {$this->prate}) ជាតម្លៃស្វ័យប្រវត្តិ។ សូមពិនិត្យ ហើយបញ្ជាក់។"];
        }
        if (! $sales['rows'] && ! $purchase['rows']) {
            $w[] = ['level' => 'info', 'text' => 'ខែនេះមិនទាន់មានវិក្កយបត្រ ឬការចំណាយទេ (សូមសរសេរ "NIL" ក្នុងប្រអប់លេខ ០៤ ប្រសិនបើគ្មានសកម្មភាព)។'];
        }

        foreach ($sales['rows'] as $r) {
            if (in_array($r['type'], ['taxable', 'consumer'], true) && $r['K'] + $r['N'] <= 0) {
                $w[] = ['level' => 'warning', 'text' => "វិក្កយបត្រ {$r['number']} ជាប្រភេទជាប់អាករ ប៉ុន្តែគ្មាន VAT។"];
            }
            if ($r['type'] === 'taxable' && ! $r['tin']) {
                $w[] = ['level' => 'warning', 'text' => "អតិថិជន «{$r['client']}» (វិក្កយបត្រ {$r['number']}) មិនមាន VAT TIN។"];
            }
        }

        foreach ($purchase['rows'] as $r) {
            if (in_array($r['type'], ['local', 'ecommerce', 'import'], true)) {
                if (! $r['tin'] && $r['type'] === 'local') {
                    $w[] = ['level' => 'warning', 'text' => "ការចំណាយ «{$r['description']}» (VAT) មិនមាន TIN អ្នកផ្គត់ផ្គង់។"];
                }
                if (! $r['number']) {
                    $w[] = ['level' => 'warning', 'text' => "ការចំណាយ «{$r['description']}» មិនមានលេខវិក្កយបត្រ។"];
                }
            }
        }

        // Entries typed during this month whose date is far from the day they were typed (e.g. a wrong year).
        // Late entries for last month, or importing a past month, are normal and are not flagged.
        $monthCreated = [$this->start->toDateTimeString(), $this->end->copy()->endOfDay()->toDateTimeString()];
        $far = fn ($created, $date) => $created->copy()->startOfDay()->diffInDays($date->copy()->startOfDay(), true) > 120;

        foreach (Expense::whereBetween('created_at', $monthCreated)->get() as $ex) {
            if ($far($ex->created_at, $ex->expense_date)) {
                $w[] = ['level' => 'danger', 'text' => "ការចំណាយ «{$ex->title}» កាលបរិច្ឆេទ {$ex->expense_date->format('d/m/Y')} ឆ្ងាយពីថ្ងៃបញ្ចូលខ្លាំង — ពិនិត្យថាវាយខុសឆ្នាំឬទេ?"];
            }
        }
        foreach (Invoice::whereBetween('created_at', $monthCreated)->get() as $inv) {
            if ($far($inv->created_at, $inv->issue_date)) {
                $w[] = ['level' => 'danger', 'text' => "វិក្កយបត្រ {$inv->invoice_number} កាលបរិច្ឆេទ {$inv->issue_date->format('d/m/Y')} ឆ្ងាយពីថ្ងៃបញ្ចូលខ្លាំង — ពិនិត្យថាវាយខុសឆ្នាំឬទេ?"];
            }
        }

        // clients billed last month but not this month
        $prevStart = $this->start->copy()->subMonthNoOverflow()->startOfMonth();
        $prevEnd   = $prevStart->copy()->endOfMonth();
        $thisIds = collect($sales['rows'])->pluck('id');
        $prevClients = Invoice::with('client')->whereDate('issue_date', '>=', $prevStart->toDateString())->whereDate('issue_date', '<=', $prevEnd->toDateString())
            ->get()->pluck('client_id')->unique();
        $thisClients = Invoice::whereIn('id', $thisIds)->pluck('client_id')->unique();
        $missing = $prevClients->diff($thisClients);
        if ($missing->isNotEmpty()) {
            $names = \App\Models\Client::whereIn('id', $missing)->pluck('name')->implode(', ');
            $w[] = ['level' => 'info', 'text' => "អតិថិជនដែលមានវិក្កយបត្រខែមុន ប៉ុន្តែមិនទាន់មានខែនេះ៖ {$names}"];
        }

        if (! PayrollEntry::where('month', $this->month)->exists()) {
            $w[] = ['level' => 'info', 'text' => 'មិនទាន់មានទិន្នន័យប្រាក់បៀវត្សខែនេះ (TOS / Fringe)។'];
        }

        return $w;
    }
}
