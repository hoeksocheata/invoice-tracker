<?php

namespace App\Services;

use App\Models\Client;
use App\Models\Expense;
use App\Models\Invoice;
use App\Models\PayrollEntry;
use App\Models\TaxPeriod;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Shared\Date as XlDate;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

/**
 * Reads the company's monthly "Monthly Tax" workbook (Sale / Purchase / TOS / Fringe Benefit sheets)
 * into a preview, and writes the confirmed rows into the system.
 *
 * Sheets are matched by name (case / trailing spaces ignored) and rows by content, not by fixed row numbers,
 * so the workbook can grow or shrink from month to month.
 */
class TaxImporter
{
    private const DIR = 'imports';

    // ------------------------------------------------------------------ parse

    public function parse(string $path, string $originalName, string $month): array
    {
        $reader = IOFactory::createReaderForFile($path);
        $book = $reader->load($path);

        $warnings = [];
        $sheets = [];
        foreach ($book->getWorksheetIterator() as $ws) {
            $sheets[mb_strtolower(trim($ws->getTitle()))] = $ws;
        }

        $out = [
            'file' => $originalName, 'month' => $month, 'rate' => null, 'prate' => null,
            'sales' => [], 'purchases' => [], 'payroll' => [], 'fringe' => [], 'warnings' => [],
        ];

        if (isset($sheets['sale'])) {
            $out['sales'] = $this->sales($sheets['sale'], $warnings);
            $out['rate'] = $this->findRate($sheets['sale']);
        } else {
            $warnings[] = 'រកមិនឃើញសន្លឹក «Sale» ទេ។';
        }

        if (isset($sheets['purchase'])) {
            $out['purchases'] = $this->purchases($sheets['purchase'], $warnings);
            $out['rate'] = $out['rate'] ?: $this->findRate($sheets['purchase']);
        } else {
            $warnings[] = 'រកមិនឃើញសន្លឹក «Purchase» ទេ។';
        }

        if (isset($sheets['tos'])) {
            $out['payroll'] = $this->payroll($sheets['tos']);
        } else {
            $warnings[] = 'រកមិនឃើញសន្លឹក «TOS» ទេ។';
        }

        $fringeSheet = $sheets['fringe benefit'] ?? null;
        if ($fringeSheet) {
            $out['fringe'] = $this->fringe($fringeSheet);
            $out['prate'] = $this->findRate($fringeSheet);
        }
        $out['prate'] = $out['prate'] ?: ($sheets['tos'] ?? null ? $this->findRate($sheets['tos']) : null);

        $out['warnings'] = $this->check($out, $month, $warnings);

        return $out;
    }

    private function sales(Worksheet $ws, array &$warnings): array
    {
        $rows = [];
        foreach ($this->rows($ws) as $n => $r) {
            $date = $this->date($r['A'] ?? null);
            $no   = $this->str($r['B'] ?? null);
            if (! $date || $no === '') {
                continue;
            }

            $v = [];
            foreach (['H', 'I', 'J', 'K', 'L', 'M', 'N', 'O'] as $c) { $v[$c] = $this->num($r[$c] ?? null); }
            $remark = $this->str($r['F'] ?? null);

            $cols = array_filter(['H' => $v['H'], 'I' => $v['I'], 'J' => $v['J'], 'L' => $v['L'], 'M' => $v['M']], fn ($x) => abs($x) > 0.0001);
            if (count($cols) > 1) {
                $warnings[] = "សន្លឹក Sale ជួរ {$n} ({$no}) មានតម្លៃច្រើនជួរ — បានជ្រើសជួរទីមួយ សូមពិនិត្យប្រភេទ។";
            }
            $col = array_key_first($cols) ?? 'J';

            $type = match ($col) {
                'H' => preg_match('/ac+r+u?al|accr|acrr/i', $remark) ? 'accrual' : 'nontaxable',
                'I' => 'export',
                'L' => 'accrued_income',
                'M' => 'consumer',
                default => 'taxable',
            };
            $subtotal = $v[$col] ?? 0.0;
            $vat = $col === 'M' ? $v['N'] : ($col === 'J' ? $v['K'] : 0.0);

            $rows[] = [
                'row' => $n, 'date' => $date->toDateString(), 'number' => $no,
                'client' => $this->str($r['C'] ?? null), 'tin' => $this->str($r['D'] ?? null),
                'description' => $this->str($r['E'] ?? null), 'remark' => $remark,
                'type' => $type, 'subtotal' => round($subtotal, 2), 'vat' => round($vat, 2),
            ];
        }

        return $rows;
    }

    private function purchases(Worksheet $ws, array &$warnings): array
    {
        $rows = [];
        foreach ($this->rows($ws) as $n => $r) {
            $date = $this->date($r['A'] ?? null);
            $supplier = $this->str($r['C'] ?? null);
            $desc = $this->str($r['E'] ?? null);
            if (! $date || ($supplier === '' && $desc === '')) {
                continue;
            }

            $v = [];
            foreach (['G', 'H', 'I', 'J', 'K', 'L', 'M', 'N', 'O'] as $c) { $v[$c] = $this->num($r[$c] ?? null); }

            $cols = array_filter(['G' => $v['G'], 'H' => $v['H'], 'I' => $v['I'], 'K' => $v['K'], 'M' => $v['M']], fn ($x) => abs($x) > 0.0001);
            if (count($cols) > 1) {
                $warnings[] = "សន្លឹក Purchase ជួរ {$n} ({$supplier}) មានតម្លៃច្រើនជួរ — បានជ្រើសជួរទីមួយ សូមពិនិត្យប្រភេទ។";
            }
            $col = array_key_first($cols) ?? 'H';

            [$type, $vat] = match ($col) {
                'G' => ['noncreditable', 0.0],
                'I' => ['ecommerce', $v['J']],
                'K' => ['import', $v['L']],
                'M' => ['local', $v['N']],
                default => ['nontaxable', 0.0],
            };

            // total paid: column O, or rebuilt from the value columns when O is empty
            $amount = abs($v['O']) > 0.0001 ? $v['O'] : ($col === 'I' ? $v['I'] : $v[$col] + $vat);

            $comment = $this->str($r['P'] ?? null);
            $wht = null;
            if (preg_match('/WHT\s*(10|15|14)\s*%?/i', $comment, $m)) {
                $wht = 'WHT ' . $m[1] . '%';
            }

            $rows[] = [
                'row' => $n, 'date' => $date->toDateString(), 'number' => $this->str($r['B'] ?? null),
                'supplier' => $supplier, 'tin' => $this->str($r['D'] ?? null), 'description' => $desc ?: $supplier,
                'type' => $type, 'wht' => $wht, 'amount' => round($amount, 2), 'vat' => round($vat, 2),
                'category' => $this->category($desc . ' ' . $supplier),
            ];
        }

        return $rows;
    }

    private function payroll(Worksheet $ws): array
    {
        $rows = [];
        foreach ($this->rows($ws) as $n => $r) {
            $name = $this->str($r['C'] ?? null);
            if (! is_numeric($r['A'] ?? null) || $name === '' || $this->num($r['E'] ?? null) <= 0) {
                continue;
            }

            $rows[] = [
                'row' => $n, 'code' => $this->str($r['B'] ?? null), 'name' => $name, 'position' => $this->str($r['D'] ?? null),
                'basic' => $this->num($r['E'] ?? null), 'deduction' => $this->num($r['F'] ?? null),
                'bonus' => $this->num($r['H'] ?? null), 'seniority' => $this->num($r['I'] ?? null),
                'spouse' => (int) min(1, $this->num($r['L'] ?? null)), 'children' => (int) $this->num($r['M'] ?? null),
            ];
        }

        return $rows;
    }

    private function fringe(Worksheet $ws): array
    {
        $rows = [];
        foreach ($this->rows($ws) as $n => $r) {
            $name = $this->str($r['B'] ?? null);
            $usd = $this->num($r['D'] ?? null);
            if ($name === '' || $usd <= 0 || ! is_numeric($r['A'] ?? null)) {
                continue;
            }
            $rows[] = ['row' => $n, 'name' => $name, 'description' => $this->str($r['C'] ?? null), 'usd' => round($usd, 2)];
        }

        return $rows;
    }

    /**
     * Rows as [rowNumber => [column letter => value]]. Formula cells give the value Excel last saved
     * (not a re-calculation), so #REF! cells or broken links in the workbook cannot break the import.
     */
    private function rows(Worksheet $ws): array
    {
        $out = [];
        $maxRow = min($ws->getHighestDataRow(), 400);
        $maxCol = min(\PhpOffice\PhpSpreadsheet\Cell\Coordinate::columnIndexFromString($ws->getHighestDataColumn()), 40);

        for ($r = 1; $r <= $maxRow; $r++) {
            $row = [];
            for ($c = 1; $c <= $maxCol; $c++) {
                $cell = $ws->getCell([$c, $r]);
                $val = $cell->isFormula() ? $cell->getOldCalculatedValue() : $cell->getValue();
                if ($val instanceof \PhpOffice\PhpSpreadsheet\RichText\RichText) {
                    $val = $val->getPlainText();      // cells with mixed fonts (e.g. Khmer + English labels)
                }
                if ($val !== null && $val !== '') {
                    $row[\PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex($c)] = $val;
                }
            }
            $out[$r] = $row;
        }

        return $out;
    }

    /** Looks for an "Exchange Rate" label in the first rows and returns the number next to it. */
    private function findRate(Worksheet $ws): ?float
    {
        foreach ($this->rows($ws) as $n => $r) {
            if ($n > 14) { break; }
            foreach ($r as $col => $val) {
                if (is_string($val) && stripos($val, 'exchange') !== false) {
                    $found = false;
                    foreach ($r as $c2 => $v2) {
                        if ($found && is_numeric($v2) && $v2 > 100) { return (float) $v2; }
                        if ($c2 === $col) { $found = true; }
                    }
                }
            }
        }

        return null;
    }

    private function check(array $d, string $month, array $warnings): array
    {
        $start = Carbon::createFromFormat('Y-m-d', $month . '-01')->startOfDay();
        $end = $start->copy()->endOfMonth();

        foreach (['sales' => 'លក់', 'purchases' => 'ទិញ'] as $key => $label) {
            foreach ($d[$key] as $row) {
                if (Carbon::parse($row['date'])->lt($start) || Carbon::parse($row['date'])->gt($end)) {
                    $who = $row['number'] ?: ($row['supplier'] ?? '');
                    $warnings[] = "កំណត់ត្រា{$label} ជួរ {$row['row']} ({$who}): កាលបរិច្ឆេទ " . Carbon::parse($row['date'])->format('d/m/Y') . ' នៅក្រៅខែ ' . $start->format('m/Y') . ' — សូមកែក្នុងតារាងខាងក្រោម។';
                }
            }
        }

        if (! $d['sales'] && ! $d['purchases'] && ! $d['payroll']) {
            $warnings[] = 'មិនឃើញទិន្នន័យណាមួយក្នុងឯកសារទេ។ សូមពិនិត្យថាជាឯកសារ Monthly Tax ត្រឹមត្រូវ។';
        }

        return array_values(array_unique($warnings));
    }

    // ----------------------------------------------------------------- storage

    public function stash(array $data): string
    {
        $token = bin2hex(random_bytes(16));
        File::ensureDirectoryExists(storage_path('app/' . self::DIR));

        // abandoned previews are removed after a day
        foreach (File::files(storage_path('app/' . self::DIR)) as $old) {
            if ($old->getMTime() < time() - 86400) { File::delete($old->getPathname()); }
        }
        File::put($this->file($token), json_encode($data, JSON_UNESCAPED_UNICODE));

        return $token;
    }

    public function load(string $token): ?array
    {
        if (! preg_match('/^[a-f0-9]{32}$/', $token) || ! File::exists($this->file($token))) {
            return null;
        }

        return json_decode(File::get($this->file($token)), true);
    }

    public function forget(string $token): void
    {
        if (preg_match('/^[a-f0-9]{32}$/', $token)) {
            File::delete($this->file($token));
        }
    }

    private function file(string $token): string
    {
        return storage_path('app/' . self::DIR . '/' . $token . '.json');
    }

    // ------------------------------------------------------------------ commit

    /**
     * @param array $data  parsed data (from load())
     * @param array $input confirmed input from the preview form
     */
    public function commit(array $data, array $input, string $month): array
    {
        $count = ['sales' => 0, 'purchases' => 0, 'payroll' => 0, 'skipped' => 0, 'clients' => 0];
        $status = ($input['status'] ?? 'Paid') === 'Unpaid' ? 'Unpaid' : 'Paid';

        DB::transaction(function () use ($data, $input, $month, $status, &$count) {
            // ---- sales -> invoices
            $clients = Client::all()->keyBy(fn ($c) => $this->key($c->name));
            foreach ($data['sales'] as $i => $row) {
                $in = $input['sales'][$i] ?? [];
                if (empty($in['include'])) { continue; }

                if (Invoice::where('invoice_number', $row['number'])->exists()) { $count['skipped']++; continue; }

                $key = $this->key($row['client']);
                $client = $clients[$key] ?? null;
                if (! $client) {
                    $client = Client::create(['name' => $row['client'] ?: 'Unknown', 'vat_tin' => $row['tin'] ?: null]);
                    $clients[$key] = $client;
                    $count['clients']++;
                } elseif (! $client->vat_tin && $row['tin']) {
                    $client->update(['vat_tin' => $row['tin']]);
                }

                $type = array_key_exists($in['type'] ?? '', Invoice::SALE_TYPES) ? $in['type'] : $row['type'];
                $date = $this->inputDate($in['date'] ?? null, $row['date']);
                $vat = in_array($type, ['taxable', 'consumer'], true) ? $row['vat'] : 0.0;

                $invoice = Invoice::create([
                    'invoice_number' => $row['number'], 'client_id' => $client->id,
                    'issue_date' => $date, 'due_date' => $date,
                    'subtotal' => $row['subtotal'], 'vat_amount' => $vat, 'total_amount' => round($row['subtotal'] + $vat, 2),
                    'status' => $status, 'paid_at' => $status === 'Paid' ? $date : null,
                    'sale_type' => $type, 'remark' => $row['remark'] ?: null,
                ]);
                $invoice->items()->create([
                    'description' => $row['description'] ?: 'Imported', 'quantity' => 1,
                    'unit_price' => $row['subtotal'], 'total' => $row['subtotal'],
                ]);
                $count['sales']++;
            }

            // ---- purchases -> expenses
            foreach ($data['purchases'] as $i => $row) {
                $in = $input['purchases'][$i] ?? [];
                if (empty($in['include'])) { continue; }

                $type = array_key_exists($in['type'] ?? '', Expense::PURCHASE_TYPES) ? $in['type'] : $row['type'];
                $date = $this->inputDate($in['date'] ?? null, $row['date']);

                $dup = Expense::whereDate('expense_date', $date)->where('invoice_no', $row['number'] ?: null)
                    ->where('supplier', $row['supplier'])->where('amount', $row['amount'])->exists();
                if ($dup) { $count['skipped']++; continue; }

                Expense::create([
                    'title' => $row['description'], 'supplier' => $row['supplier'], 'supplier_tin' => $row['tin'] ?: null,
                    'invoice_no' => $row['number'] ?: null, 'category' => $row['category'], 'purchase_type' => $type,
                    'wht_tag' => $row['wht'], 'amount' => $row['amount'],
                    'vat_amount' => $type === $row['type'] ? $row['vat'] : Expense::computeVat($type, (float) $row['amount']),
                    'expense_date' => $date,
                ]);
                $count['purchases']++;
            }

            // ---- payroll (+ fringe benefit) for the target month
            if (! empty($input['payroll_include']) && $data['payroll']) {
                $rate = (float) ($input['prate'] ?? $data['prate'] ?: config('invoice.tax.default_payroll_rate'));
                $default = round((float) config('invoice.tax.salary_deduction_khr') / $rate, 2);

                PayrollEntry::where('month', $month)->delete();
                $fringe = collect($data['fringe'])->keyBy(fn ($f) => $this->key($f['name']));

                foreach ($data['payroll'] as $row) {
                    $f = $fringe[$this->key($row['name'])] ?? null;
                    PayrollEntry::create([
                        'month' => $month, 'code' => $row['code'] ?: null, 'name' => $row['name'], 'nationality' => 'Khmer',
                        'position' => $row['position'] ?: null, 'basic_salary' => $row['basic'],
                        'deduction' => abs($row['deduction'] - $default) < 0.015 ? null : $row['deduction'],
                        'bonus' => $row['bonus'], 'seniority' => $row['seniority'], 'spouse' => $row['spouse'], 'children' => $row['children'],
                        'fringe_usd' => $f['usd'] ?? 0, 'fringe_desc' => $f['description'] ?? null,
                    ]);
                    $count['payroll']++;
                }
            }

            // ---- exchange rates
            if (! empty($input['apply_rates']) && ($data['rate'] || $data['prate'])) {
                $period = TaxPeriod::forMonth($month);
                $period->update([
                    'exchange_rate' => $data['rate'] ?: $period->exchange_rate,
                    'payroll_rate' => $data['prate'] ?: $period->payroll_rate,
                    'rates_confirmed' => true,
                ]);
            }
        });

        return $count;
    }

    // ----------------------------------------------------------------- helpers

    private function key(?string $s): string
    {
        return mb_strtolower(preg_replace('/\s+/u', ' ', trim((string) $s)));
    }

    private function str($v): string
    {
        return is_scalar($v) ? trim(preg_replace('/\s+/u', ' ', (string) $v)) : '';
    }

    private function num($v): float
    {
        return is_numeric($v) ? (float) $v : 0.0;
    }

    private function date($v): ?Carbon
    {
        if ($v instanceof \DateTimeInterface) {
            return Carbon::instance($v)->startOfDay();
        }
        if (is_numeric($v) && $v > 30000 && $v < 80000) {
            return Carbon::instance(XlDate::excelToDateTimeObject((float) $v))->startOfDay();
        }
        if (is_string($v) && preg_match('#^\d{1,4}[-/.]\d{1,2}[-/.]\d{1,4}#', trim($v))) {
            try {
                return Carbon::parse(str_replace('/', '-', trim($v)))->startOfDay();
            } catch (\Throwable) {
                return null;
            }
        }

        return null;
    }

    private function inputDate(?string $input, string $fallback): string
    {
        try {
            return $input ? Carbon::parse($input)->toDateString() : $fallback;
        } catch (\Throwable) {
            return $fallback;
        }
    }

    private function category(string $text): string
    {
        $t = mb_strtolower($text);

        return match (true) {
            str_contains($t, 'rent') => 'Rent',
            (bool) preg_match('/electric|water|internet|phone|top up|edc/', $t) => 'Utilities',
            str_contains($t, 'salary') => 'Salary',
            (bool) preg_match('/tax|nssf|social security/', $t) => 'Tax',
            default => 'Others',
        };
    }
}
