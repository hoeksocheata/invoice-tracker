<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Invoice extends Model
{
    /** How a sale is reported in the monthly Sale journal (Excel column in brackets). */
    public const SALE_TYPES = [
        'taxable'        => 'លក់ឱ្យបុគ្គលជាប់អាករ (J/K)',
        'consumer'       => 'លក់ឱ្យអ្នកប្រើប្រាស់ (M/N)',
        'nontaxable'     => 'មិនជាប់អាករ (H)',
        'accrual'        => 'Accrual · មិនជាប់អាករ (H, មិនគិត PPT)',
        'export'         => 'នាំចេញ (I)',
        'accrued_income' => 'ចំណូលបង្គរ (L)',
    ];

    protected $fillable = [
        'invoice_number', 'client_id', 'issue_date', 'due_date',
        'subtotal', 'vat_amount', 'total_amount', 'status', 'sale_type', 'remark', 'paid_at', 'notes',
    ];

    protected function casts(): array
    {
        return [
            'issue_date'   => 'date',
            'due_date'     => 'date',
            'paid_at'      => 'date',
            'subtotal'     => 'float',
            'vat_amount'   => 'float',
            'total_amount' => 'float',
        ];
    }

    public function client()
    {
        return $this->belongsTo(Client::class);
    }

    public function items()
    {
        return $this->hasMany(InvoiceItem::class);
    }

    /** Paid / Unpaid / Overdue (Overdue is computed from the due date). */
    public function getDisplayStatusAttribute(): string
    {
        if ($this->status === 'Unpaid' && $this->due_date && $this->due_date->lt(today())) {
            return 'Overdue';
        }

        return $this->status;
    }
}
