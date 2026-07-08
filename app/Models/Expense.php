<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Expense extends Model
{
    // បន្ថែមបន្ទាត់នេះ ដើម្បីបើកសិទ្ធិឱ្យបញ្ចូលទិន្នន័យបាន
    protected $fillable = ['title', 'category', 'amount', 'expense_date'];
}