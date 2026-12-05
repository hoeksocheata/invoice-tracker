<?php

namespace App\Http\Controllers;

use App\Mail\InvoiceMail;
use App\Models\Client;
use App\Models\Invoice;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;

class InvoiceController extends Controller
{
    private function rules(?Invoice $invoice = null): array
    {
        return [
            'invoice_number'      => ['nullable', 'string', 'max:50', \Illuminate\Validation\Rule::unique('invoices', 'invoice_number')->ignore($invoice?->id)],
            'sale_type'           => ['required', \Illuminate\Validation\Rule::in(array_keys(Invoice::SALE_TYPES))],
            'remark'              => 'nullable|string|max:100',
            'client_id'           => 'required|exists:clients,id',
            'issue_date'          => 'required|date',
            'due_date'            => 'required|date|after_or_equal:issue_date',
            'notes'               => 'nullable|string|max:1000',
            'items'               => 'required|array|min:1',
            'items.*.description' => 'required|string|max:255',
            'items.*.quantity'    => 'required|integer|min:1',
            'items.*.unit_price'  => 'required|numeric|min:0',
        ];
    }

    /** Totals + line items from validated data. */
    private function totals(array $data, bool $applyVat): array
    {
        // VAT only applies to taxable / consumer sales
        $applyVat = $applyVat && in_array($data['sale_type'], ['taxable', 'consumer'], true);

        $subtotal = collect($data['items'])->sum(fn ($i) => $i['quantity'] * $i['unit_price']);
        $vat      = $applyVat ? round($subtotal * config('invoice.vat_rate'), 2) : 0;

        return [$subtotal, $vat, $subtotal + $vat];
    }

    private function saveItems(Invoice $invoice, array $items): void
    {
        foreach ($items as $item) {
            $invoice->items()->create([
                'description' => $item['description'],
                'quantity'    => $item['quantity'],
                'unit_price'  => $item['unit_price'],
                'total'       => $item['quantity'] * $item['unit_price'],
            ]);
        }
    }

    public function store(Request $request)
    {
        $data = $request->validate($this->rules());
        [$subtotal, $vat, $total] = $this->totals($data, $request->boolean('apply_vat'));

        DB::transaction(function () use ($data, $subtotal, $vat, $total) {
            $invoice = Invoice::create([
                'invoice_number' => ($data['invoice_number'] ?? null) ?: $this->nextNumber(),
                'sale_type'      => $data['sale_type'],
                'remark'         => $data['remark'] ?? null,
                'client_id'      => $data['client_id'],
                'issue_date'     => $data['issue_date'],
                'due_date'       => $data['due_date'],
                'subtotal'       => $subtotal,
                'vat_amount'     => $vat,
                'total_amount'   => $total,
                'status'         => 'Unpaid',
                'notes'          => $data['notes'] ?? null,
            ]);

            $this->saveItems($invoice, $data['items']);
        });

        return redirect()->route('dashboard')->with('success', 'បានចេញវិក្កយបត្រដោយជោគជ័យ!');
    }

    public function show(Invoice $invoice)
    {
        $invoice->load('client', 'items');

        return view('invoices.show', compact('invoice'));
    }

    public function edit(Invoice $invoice)
    {
        $invoice->load('items');

        return view('invoices.edit', [
            'invoice' => $invoice,
            'clients' => Client::orderBy('name')->get(),
        ]);
    }

    public function update(Request $request, Invoice $invoice)
    {
        $data = $request->validate($this->rules($invoice));
        [$subtotal, $vat, $total] = $this->totals($data, $request->boolean('apply_vat'));

        DB::transaction(function () use ($invoice, $data, $subtotal, $vat, $total) {
            $invoice->update([
                'invoice_number' => ($data['invoice_number'] ?? null) ?: $invoice->invoice_number,
                'sale_type'    => $data['sale_type'],
                'remark'       => $data['remark'] ?? null,
                'client_id'    => $data['client_id'],
                'issue_date'   => $data['issue_date'],
                'due_date'     => $data['due_date'],
                'subtotal'     => $subtotal,
                'vat_amount'   => $vat,
                'total_amount' => $total,
                'notes'        => $data['notes'] ?? null,
            ]);

            $invoice->items()->delete();
            $this->saveItems($invoice, $data['items']);
        });

        return redirect()->route('invoices.show', $invoice)->with('success', 'បានកែប្រែវិក្កយបត្រដោយជោគជ័យ!');
    }

    public function updateStatus(Request $request, Invoice $invoice)
    {
        $request->validate(['status' => 'required|in:Paid,Unpaid']);

        $invoice->update([
            'status'  => $request->status,
            'paid_at' => $request->status === 'Paid' ? today() : null,
        ]);

        return redirect()->back()->with('success', $request->status === 'Paid'
            ? "វិក្កយបត្រ {$invoice->invoice_number} ត្រូវបានកត់ត្រាថាបានបង់ប្រាក់រួច។"
            : "វិក្កយបត្រ {$invoice->invoice_number} ត្រូវបានកែជា «មិនទាន់បង់»។");
    }

    public function email(Invoice $invoice)
    {
        $invoice->load('client', 'items');
        $to = $invoice->client?->email;

        if (! $to) {
            return back()->withErrors(['email' => 'អតិថិជននេះមិនទាន់មានអ៊ីមែលទេ។ សូមបន្ថែមអ៊ីមែលជាមុនសិន។']);
        }

        try {
            Mail::to($to)->send(new InvoiceMail($invoice));
        } catch (\Throwable $e) {
            report($e);

            return back()->withErrors(['email' => 'ផ្ញើអ៊ីមែលមិនបានសម្រេច។ សូមពិនិត្យការកំណត់ MAIL_* ក្នុងឯកសារ .env។']);
        }

        return back()->with('success', "បានផ្ញើវិក្កយបត្រទៅ {$to} ហើយ។");
    }

    public function destroy(Invoice $invoice)
    {
        $number = $invoice->invoice_number;
        $invoice->delete(); // items are removed by the cascade foreign key

        return redirect()->route('dashboard')->with('success', "បានលុបវិក្កយបត្រ {$number}។");
    }

    private function nextNumber(): string
    {
        $prefix = 'INV-' . now()->format('Ym') . '-';
        $last   = Invoice::where('invoice_number', 'like', $prefix . '%')->orderByDesc('invoice_number')->value('invoice_number');
        $next   = $last ? ((int) substr($last, -4)) + 1 : 1;

        return $prefix . str_pad($next, 4, '0', STR_PAD_LEFT);
    }

    public function export(): \Symfony\Component\HttpFoundation\StreamedResponse
    {
        $filename = 'invoices-' . now()->format('Ymd') . '.csv';

        return response()->streamDownload(function () {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF"); // UTF-8 BOM so Excel reads Khmer correctly
            fputcsv($out, ['Invoice #', 'Client', 'Sale type', 'Remark', 'Issue date', 'Due date', 'Subtotal', 'VAT', 'Total', 'Status', 'Paid at']);

            Invoice::with('client')->orderBy('id')->chunk(200, function ($rows) use ($out) {
                foreach ($rows as $i) {
                    fputcsv($out, [
                        $i->invoice_number, $i->client?->name, $i->sale_type, $i->remark,
                        $i->issue_date?->format('Y-m-d'), $i->due_date?->format('Y-m-d'),
                        $i->subtotal, $i->vat_amount, $i->total_amount,
                        $i->display_status, $i->paid_at?->format('Y-m-d'),
                    ]);
                }
            });

            fclose($out);
        }, $filename, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }
}
