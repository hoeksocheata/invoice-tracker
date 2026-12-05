<?php

namespace App\Http\Controllers;

use App\Models\Expense;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class ExpenseController extends Controller
{
    private function rules(): array
    {
        return [
            'title'         => 'required|string|max:255',
            'supplier'      => 'nullable|string|max:255',
            'supplier_tin'  => 'nullable|string|max:50',
            'invoice_no'    => 'nullable|string|max:100',
            'category'      => ['required', Rule::in(array_keys(Expense::CATEGORIES))],
            'purchase_type' => ['required', Rule::in(array_keys(Expense::PURCHASE_TYPES))],
            'wht_tag'       => ['nullable', Rule::in(array_keys(Expense::WHT_TAGS))],
            'amount'        => 'required|numeric|min:0.01',
            'expense_date'  => 'nullable|date',
            'notes'         => 'nullable|string|max:1000',
        ];
    }

    private function prepare(array $data): array
    {
        $data['expense_date'] = $data['expense_date'] ?? now()->toDateString();
        $data['vat_amount']   = Expense::computeVat($data['purchase_type'], (float) $data['amount']);

        return $data;
    }

    public function store(Request $request)
    {
        Expense::create($this->prepare($request->validate($this->rules())));

        return redirect()->route('dashboard')->with('success', 'បានកត់ត្រាការចំណាយដោយជោគជ័យ!');
    }

    public function edit(Expense $expense)
    {
        return view('expenses.edit', ['expense' => $expense, 'categories' => Expense::CATEGORIES]);
    }

    public function update(Request $request, Expense $expense)
    {
        $expense->update($this->prepare($request->validate($this->rules())));

        return redirect()->route('tax.index', ['month' => $expense->expense_date->format('Y-m')])
            ->with('success', 'បានកែប្រែការចំណាយដោយជោគជ័យ!');
    }

    public function destroy(Expense $expense)
    {
        $expense->delete();

        return redirect()->back()->with('success', 'បានលុបការចំណាយ។');
    }

    public function export(): \Symfony\Component\HttpFoundation\StreamedResponse
    {
        $filename = 'expenses-' . now()->format('Ymd') . '.csv';

        return response()->streamDownload(function () {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, ['Date', 'Title', 'Supplier', 'Supplier TIN', 'Invoice No', 'Category', 'Purchase type', 'WHT', 'Amount', 'VAT', 'Notes']);

            Expense::orderBy('expense_date')->chunk(200, function ($rows) use ($out) {
                foreach ($rows as $e) {
                    fputcsv($out, [$e->expense_date?->format('Y-m-d'), $e->title, $e->supplier, $e->supplier_tin, $e->invoice_no,
                        $e->category, $e->purchase_type, $e->wht_tag, $e->amount, $e->vat_amount, $e->notes]);
                }
            });

            fclose($out);
        }, $filename, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }
}
