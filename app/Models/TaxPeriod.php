<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class TaxPeriod extends Model
{
    protected $fillable = ['month', 'exchange_rate', 'payroll_rate', 'input_credit_prev', 'rates_confirmed', 'notes'];

    protected function casts(): array
    {
        return [
            'exchange_rate'     => 'float',
            'payroll_rate'      => 'float',
            'input_credit_prev' => 'float',
            'rates_confirmed'   => 'boolean',
        ];
    }

    /** Fetch the period for "YYYY-MM", creating it (with last month's rates) when missing. */
    public static function forMonth(string $month): self
    {
        $existing = static::where('month', $month)->first();
        if ($existing) {
            return $existing;
        }

        $prev = static::where('month', '<', $month)->orderByDesc('month')->first();

        return static::create([
            'month'             => $month,
            'exchange_rate'     => $prev->exchange_rate ?? config('invoice.tax.default_rate'),
            'payroll_rate'      => $prev->payroll_rate ?? config('invoice.tax.default_payroll_rate'),
            'input_credit_prev' => 0,
            'rates_confirmed'   => false,
        ]);
    }
}
