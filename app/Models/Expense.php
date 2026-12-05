<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Expense extends Model
{
    public const CATEGORIES = [
        'Rent'      => 'ថ្លៃជួល',
        'Utilities' => 'ទឹកភ្លើង',
        'Salary'    => 'ប្រាក់ខែ',
        'Transport' => 'ដឹកជញ្ជូន',
        'Marketing' => 'ទីផ្សារ',
        'Supplies'  => 'សម្ភារៈ',
        'Tax'       => 'ពន្ធ',
        'Others'    => 'ផ្សេងៗ',
    ];

    /** How a purchase is reported in the monthly Purchase journal (Excel columns in brackets). */
    public const PURCHASE_TYPES = [
        'local'         => 'ទិញក្នុងស្រុក មាន VAT 10% (M/N)',
        'ecommerce'     => 'សេវាអេឡិចត្រូនិច (I/J)',
        'import'        => 'នាំចូល (K/L)',
        'noncreditable' => 'បុគ្គលជាប់អាករ គ្មានឥណទាន (G)',
        'nontaxable'    => 'បុគ្គលមិនជាប់អាករ (H)',
    ];

    public const WHT_TAGS = [
        'WHT 10%' => 'WHT 10% · ជួលអគារ (បុគ្គល)',
        'WHT 15%' => 'WHT 15% · សេវាក្នុងស្រុក',
        'WHT 14%' => 'WHT 14% · អនិវាសនជន',
    ];

    protected $fillable = [
        'title', 'supplier', 'supplier_tin', 'invoice_no', 'category', 'purchase_type', 'wht_tag',
        'amount', 'vat_amount', 'expense_date', 'notes',
    ];

    /** VAT part of an expense: included in the price for local/import, self-assessed on top for e-commerce. */
    public static function computeVat(string $type, float $amount): float
    {
        $rate = (float) config('invoice.vat_rate');

        return match ($type) {
            'local', 'import' => round($amount - round($amount / (1 + $rate), 2), 2),
            'ecommerce'       => round($amount * $rate, 2),
            default           => 0.0,
        };
    }

    protected function casts(): array
    {
        return [
            'expense_date' => 'date',
            'amount'       => 'float',
            'vat_amount'   => 'float',
        ];
    }
}
