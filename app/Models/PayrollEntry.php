<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class PayrollEntry extends Model
{
    protected $fillable = [
        'month', 'code', 'name', 'nationality', 'position', 'basic_salary', 'deduction',
        'bonus', 'seniority', 'spouse', 'children', 'fringe_usd', 'fringe_desc',
    ];

    protected function casts(): array
    {
        return [
            'basic_salary' => 'float',
            'deduction'    => 'float',
            'bonus'        => 'float',
            'seniority'    => 'float',
            'fringe_usd'   => 'float',
            'spouse'       => 'integer',
            'children'     => 'integer',
        ];
    }
}
