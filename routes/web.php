<?php

use Illuminate\Support\Facades\Route;
use App\Http\Controllers\InvoiceController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\ExpenseController;

Route::get('/', [DashboardController::class, 'index'])->name('dashboard');
Route::post('/invoices/store', [InvoiceController::class, 'store'])->name('invoices.store');
Route::post('/expenses/store', [ExpenseController::class, 'store'])->name('expenses.store');