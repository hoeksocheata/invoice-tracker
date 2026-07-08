<?php

namespace App\Http\Controllers;

use App\Models\Expense;
use Illuminate\Http\Request;

class ExpenseController extends Controller 
{
    public function store(Request $request) 
    {
        Expense::create([
            'title' => $request->title,
            'category' => $request->category,
            'amount' => $request->amount,
            'expense_date' => now(),
        ]);

        return redirect()->back()->with('success', 'បានកត់ត្រាការចំណាយដោយជោគជ័យ!');
    }
}