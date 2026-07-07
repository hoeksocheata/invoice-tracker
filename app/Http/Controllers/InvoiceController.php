<?php

namespace App\Http\Controllers;
use App\Models\Invoice;
use App\Models\InvoiceItem;
use Illuminate\Http\Request;

class InvoiceController extends Controller {
    public function store(Request $request) {
        // ១. គណនាលុយកាក់សរុប (Logic គណនេយ្យ)
        $subtotal = 0;
        foreach($request->items as $item) {
            $subtotal += $item['quantity'] * $item['unit_price'];
        }
        $vat_amount = $subtotal * 0.10; // គិតពន្ធដារ VAT 10% តាមជំនាញប្អូន
        $total_amount = $subtotal + $vat_amount;

        // ២. រក្សាទុកក្បាល Invoice
        $invoice = Invoice::create([
            'invoice_number' => 'INV-' . time(),
            'client_id' => $request->client_id,
            'issue_date' => $request->issue_date,
            'due_date' => $request->due_date,
            'subtotal' => $subtotal,
            'vat_amount' => $vat_amount,
            'total_amount' => $total_amount,
            'status' => 'Unpaid'
        ]);

        // ៣. រក្សាទុកមុខទំនិញលម្អិត
        foreach($request->items as $item) {
            InvoiceItem::create([
                'invoice_id' => $invoice->id,
                'description' => $item['description'],
                'quantity' => $item['quantity'],
                'unit_price' => $item['unit_price'],
                'total' => $item['quantity'] * $item['unit_price'],
            ]);
        }
        return redirect()->back()->with('success', 'Invoice Created Successfully!');
    }
}
