<?php

namespace App\Http\Controllers;

use App\Models\PayrollEntry;
use App\Models\TaxPeriod;
use App\Services\TaxReport;
use App\Services\TaxWorkbook;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class TaxController extends Controller
{
    private function month(?string $m): string
    {
        return preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', (string) $m) ? $m : now()->format('Y-m');
    }

    public function index(Request $request)
    {
        $month  = $this->month($request->query('month'));
        $report = TaxReport::make($month)->build();

        $months = collect(range(0, 17))->map(fn ($i) => now()->startOfMonth()->subMonths($i)->format('Y-m'));
        if (! $months->contains($month)) {
            $months->push($month)->sort()->reverse()->values();
        }

        return view('tax.index', [
            'month'   => $month,
            'report'  => $report,
            'months'  => $months,
            'canExport' => class_exists(\PhpOffice\PhpSpreadsheet\Spreadsheet::class),
        ]);
    }

    public function settings(Request $request, string $month)
    {
        $month = $this->month($month);
        $data = $request->validate([
            'exchange_rate'     => 'required|numeric|min:1',
            'payroll_rate'      => 'required|numeric|min:1',
            'input_credit_prev' => 'nullable|numeric|min:0',
        ]);

        TaxPeriod::forMonth($month)->update([
            'exchange_rate'     => $data['exchange_rate'],
            'payroll_rate'      => $data['payroll_rate'],
            'input_credit_prev' => $data['input_credit_prev'] ?? 0,
            'rates_confirmed'   => true,
        ]);

        return redirect()->route('tax.index', ['month' => $month])->with('success', 'បានរក្សាទុកអត្រាប្តូរប្រាក់ និងការកំណត់។');
    }

    public function payroll(Request $request, string $month)
    {
        $month = $this->month($month);
        $request->validate([
            'rows'               => 'nullable|array',
            'rows.*.name'        => 'required|string|max:255',
            'rows.*.code'        => 'nullable|string|max:50',
            'rows.*.nationality' => 'nullable|string|max:100',
            'rows.*.position'    => 'nullable|string|max:255',
            'rows.*.basic_salary' => 'required|numeric|min:0',
            'rows.*.deduction'   => 'nullable|numeric|min:0',
            'rows.*.bonus'       => 'nullable|numeric|min:0',
            'rows.*.seniority'   => 'nullable|numeric|min:0',
            'rows.*.spouse'      => 'nullable|integer|min:0|max:1',
            'rows.*.children'    => 'nullable|integer|min:0|max:20',
            'rows.*.fringe_usd'  => 'nullable|numeric|min:0',
            'rows.*.fringe_desc' => 'nullable|string|max:255',
        ]);

        DB::transaction(function () use ($request, $month) {
            $keep = [];
            foreach ($request->input('rows', []) as $row) {
                $attrs = [
                    'month'        => $month,
                    'code'         => $row['code'] ?? null,
                    'name'         => $row['name'],
                    'nationality'  => $row['nationality'] ?? null,
                    'position'     => $row['position'] ?? null,
                    'basic_salary' => $row['basic_salary'],
                    'deduction'    => ($row['deduction'] ?? '') === '' ? null : $row['deduction'],
                    'bonus'        => $row['bonus'] ?? 0,
                    'seniority'    => $row['seniority'] ?? 0,
                    'spouse'       => $row['spouse'] ?? 0,
                    'children'     => $row['children'] ?? 0,
                    'fringe_usd'   => $row['fringe_usd'] ?? 0,
                    'fringe_desc'  => $row['fringe_desc'] ?? null,
                ];

                $entry = ! empty($row['id']) ? PayrollEntry::where('month', $month)->find($row['id']) : null;
                if ($entry) {
                    $entry->update($attrs);
                } else {
                    $entry = PayrollEntry::create($attrs);
                }
                $keep[] = $entry->id;
            }

            PayrollEntry::where('month', $month)->whereNotIn('id', $keep)->delete();
        });

        return redirect()->route('tax.index', ['month' => $month])->withFragment('payroll')->with('success', 'បានរក្សាទុកប្រាក់បៀវត្ស។');
    }

    /** Start a new month from the latest earlier month (bonus and fringe benefits are not copied). */
    public function copyPayroll(string $month)
    {
        $month = $this->month($month);

        if (PayrollEntry::where('month', $month)->exists()) {
            return back()->withErrors(['payroll' => 'ខែនេះមានទិន្នន័យប្រាក់បៀវត្សរួចហើយ។']);
        }

        $source = PayrollEntry::where('month', '<', $month)->orderByDesc('month')->value('month');
        if (! $source) {
            return back()->withErrors(['payroll' => 'មិនមានខែមុនដើម្បីចម្លងទេ។']);
        }

        foreach (PayrollEntry::where('month', $source)->get() as $e) {
            PayrollEntry::create([
                'month' => $month, 'code' => $e->code, 'name' => $e->name, 'nationality' => $e->nationality,
                'position' => $e->position, 'basic_salary' => $e->basic_salary, 'deduction' => $e->deduction,
                'bonus' => 0, 'seniority' => 0, 'spouse' => $e->spouse, 'children' => $e->children,
                'fringe_usd' => 0, 'fringe_desc' => null,
            ]);
        }

        return redirect()->route('tax.index', ['month' => $month])->withFragment('payroll')->with('success', "បានចម្លងបុគ្គលិកពីខែ {$source}។");
    }

    public function export(string $month)
    {
        $month = $this->month($month);

        if (! class_exists(\PhpOffice\PhpSpreadsheet\Spreadsheet::class)) {
            return back()->withErrors(['export' => 'ត្រូវដំឡើង library Excel ជាមុន៖ composer require phpoffice/phpspreadsheet']);
        }

        $report = TaxReport::make($month)->build();
        $path = storage_path('app/tax-' . $month . '-' . uniqid() . '.xlsx');
        (new TaxWorkbook($report))->save($path);

        return response()->download($path, "Monthly_Tax_{$month}.xlsx")->deleteFileAfterSend(true);
    }
}
