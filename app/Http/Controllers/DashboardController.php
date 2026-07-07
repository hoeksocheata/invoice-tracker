<?php

namespace App\Http\Controllers;

use App\Models\Invoice;
use App\Models\Expense;
use App\Models\Client;
use Illuminate\Http\Request;

class DashboardController extends Controller {
    public function index() {
        // បូកសរុបទឹកប្រាក់ពីតារាង Invoices និង Expenses ដោយប្រើមុខងារ sum() របស់ Laravel
        $totalInvoiced = Invoice::sum('total_amount');
        $totalExpenses = Expense::sum('amount');
        $totalVat = Invoice::sum('vat_amount'); // ទឹកប្រាក់ពន្ធដារសរុបដែលត្រូវប្រកាស

        // ទាញទិន្នន័យ Clients យកទៅបង្ហាញក្នុងប្រអប់ជ្រើសរើស (Dropdown Select)
        $clients = Client::all();
        $invoices = Invoice::with('client')->orderBy('created_at', 'desc')->get();

        return view('dashboard', compact('totalInvoiced', 'totalExpenses', 'totalVat', 'clients', 'invoices'));
    }
}