<?php

namespace App\Http\Controllers;

use App\Models\Client;
use App\Models\Expense;
use App\Models\Invoice;
use App\Services\TaxImporter;
use Carbon\Carbon;
use Illuminate\Http\Request;

class TaxImportController extends Controller
{
    public function __construct(private TaxImporter $importer) {}

    private function month(string $m): string
    {
        abort_unless(preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $m), 404);

        return $m;
    }

    public function create(string $month)
    {
        return view('tax.import', [
            'month'     => $this->month($month),
            'canImport' => class_exists(\PhpOffice\PhpSpreadsheet\IOFactory::class),
        ]);
    }

    public function preview(Request $request, string $month)
    {
        $month = $this->month($month);

        if (! class_exists(\PhpOffice\PhpSpreadsheet\IOFactory::class)) {
            return back()->withErrors(['file' => 'ត្រូវដំឡើង library Excel ជាមុន៖ composer require phpoffice/phpspreadsheet']);
        }

        $request->validate(['file' => 'required|file|mimes:xlsx,xlsm|max:10240']);

        $file = $request->file('file');
        try {
            $data = $this->importer->parse($file->getRealPath(), $file->getClientOriginalName(), $month);
        } catch (\Throwable $e) {
            report($e);

            return back()->withErrors(['file' => 'អានឯកសារមិនបាន។ សូមពិនិត្យថាជាឯកសារ Excel (.xlsx) ត្រឹមត្រូវ។']);
        }

        $token = $this->importer->stash($data);

        return redirect()->route('tax.import.show', [$month, $token]);
    }

    public function show(string $month, string $token)
    {
        $month = $this->month($month);
        $data = $this->importer->load($token);

        if (! $data) {
            return redirect()->route('tax.import', $month)->withErrors(['file' => 'ការមើលជាមុនផុតកំណត់ ឬមិនមាន។ សូមផ្ទុកឡើងម្តងទៀត។']);
        }

        $start = Carbon::createFromFormat('Y-m-d', $month . '-01')->startOfDay();
        $end = $start->copy()->endOfMonth();

        $existingInvoices = Invoice::whereIn('invoice_number', collect($data['sales'])->pluck('number'))->pluck('invoice_number')->all();
        $knownClients = Client::all()->map(fn ($c) => mb_strtolower(trim($c->name)))->all();

        $dupPurchases = [];
        foreach ($data['purchases'] as $i => $p) {
            $dupPurchases[$i] = Expense::whereDate('expense_date', $p['date'])->where('invoice_no', $p['number'] ?: null)
                ->where('supplier', $p['supplier'])->where('amount', $p['amount'])->exists();
        }

        return view('tax.import-preview', [
            'month' => $month, 'token' => $token, 'data' => $data,
            'start' => $start, 'end' => $end,
            'existingInvoices' => $existingInvoices, 'knownClients' => $knownClients, 'dupPurchases' => $dupPurchases,
        ]);
    }

    public function commit(Request $request, string $month, string $token)
    {
        $month = $this->month($month);
        $data = $this->importer->load($token);

        if (! $data) {
            return redirect()->route('tax.import', $month)->withErrors(['file' => 'ការមើលជាមុនផុតកំណត់ ឬមិនមាន។ សូមផ្ទុកឡើងម្តងទៀត។']);
        }

        $count = $this->importer->commit($data, $request->input(), $month);
        $this->importer->forget($token);

        $msg = "Import រួចរាល់៖ វិក្កយបត្រ {$count['sales']}, ការចំណាយ {$count['purchases']}, បុគ្គលិក {$count['payroll']}"
            . ($count['clients'] ? ", អតិថិជនថ្មី {$count['clients']}" : '')
            . ($count['skipped'] ? " (រំលងស្ទួន {$count['skipped']})" : '') . '។';

        return redirect()->route('tax.index', ['month' => $month])->with('success', $msg);
    }
}
