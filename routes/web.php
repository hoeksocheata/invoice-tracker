<?php

use App\Http\Controllers\AuthController;
use App\Http\Controllers\ClientController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\ExpenseController;
use App\Http\Controllers\InvoiceController;
use App\Http\Controllers\TaxController;
use App\Http\Controllers\TaxImportController;
use Illuminate\Support\Facades\Route;

// ---- Auth ----
Route::middleware('guest')->group(function () {
    Route::get('/login', [AuthController::class, 'showLogin'])->name('login');
    Route::post('/login', [AuthController::class, 'login'])->middleware('throttle:6,1')->name('login.post');
});

Route::middleware('auth')->group(function () {
    Route::post('/logout', [AuthController::class, 'logout'])->name('logout');

    Route::get('/', [DashboardController::class, 'index'])->name('dashboard');

    // Invoices
    Route::get('/invoices/export', [InvoiceController::class, 'export'])->name('invoices.export');
    Route::post('/invoices/store', [InvoiceController::class, 'store'])->name('invoices.store');
    Route::get('/invoices/{invoice}', [InvoiceController::class, 'show'])->name('invoices.show');
    Route::get('/invoices/{invoice}/edit', [InvoiceController::class, 'edit'])->name('invoices.edit');
    Route::put('/invoices/{invoice}', [InvoiceController::class, 'update'])->name('invoices.update');
    Route::patch('/invoices/{invoice}/status', [InvoiceController::class, 'updateStatus'])->name('invoices.status');
    Route::post('/invoices/{invoice}/email', [InvoiceController::class, 'email'])->middleware('throttle:10,1')->name('invoices.email');
    Route::delete('/invoices/{invoice}', [InvoiceController::class, 'destroy'])->name('invoices.destroy');

    // Expenses
    Route::get('/expenses/export', [ExpenseController::class, 'export'])->name('expenses.export');
    Route::post('/expenses/store', [ExpenseController::class, 'store'])->name('expenses.store');
    Route::get('/expenses/{expense}/edit', [ExpenseController::class, 'edit'])->name('expenses.edit');
    Route::put('/expenses/{expense}', [ExpenseController::class, 'update'])->name('expenses.update');
    Route::delete('/expenses/{expense}', [ExpenseController::class, 'destroy'])->name('expenses.destroy');

    // Clients
    Route::post('/clients/store', [ClientController::class, 'store'])->name('clients.store');
    Route::delete('/clients/{client}', [ClientController::class, 'destroy'])->name('clients.destroy');

    // Monthly tax filing
    Route::get('/tax', [TaxController::class, 'index'])->name('tax.index');
    Route::put('/tax/{month}/settings', [TaxController::class, 'settings'])->where('month', '\d{4}-\d{2}')->name('tax.settings');
    Route::post('/tax/{month}/payroll', [TaxController::class, 'payroll'])->where('month', '\d{4}-\d{2}')->name('tax.payroll');
    Route::post('/tax/{month}/payroll/copy', [TaxController::class, 'copyPayroll'])->where('month', '\d{4}-\d{2}')->name('tax.payroll.copy');
    Route::get('/tax/{month}/export', [TaxController::class, 'export'])->where('month', '\d{4}-\d{2}')->name('tax.export');

    // Import the monthly Excel workbook
    Route::get('/tax/{month}/import', [TaxImportController::class, 'create'])->where('month', '\d{4}-\d{2}')->name('tax.import');
    Route::post('/tax/{month}/import', [TaxImportController::class, 'preview'])->where('month', '\d{4}-\d{2}')->name('tax.import.preview');
    Route::get('/tax/{month}/import/{token}', [TaxImportController::class, 'show'])->where('month', '\d{4}-\d{2}')->name('tax.import.show');
    Route::post('/tax/{month}/import/{token}', [TaxImportController::class, 'commit'])->where('month', '\d{4}-\d{2}')->name('tax.import.commit');
});
