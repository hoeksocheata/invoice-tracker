<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Invoice extends Model
{
    protected $fillable = ['invoice_number', 'client_id', 'issue_date', 'due_date', 'subtotal', 'vat_amount', 'total_amount', 'status'];
    
    public function client() {
        return $this->belongsTo(Client::class);
    }
    public function items() {
        return $this->hasMany(InvoiceItem::class);
    }
}
