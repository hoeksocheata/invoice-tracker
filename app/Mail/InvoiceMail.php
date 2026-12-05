<?php

namespace App\Mail;

use App\Models\Invoice;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

class InvoiceMail extends Mailable
{
    public function __construct(public Invoice $invoice) {}

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: 'វិក្កយបត្រ ' . $this->invoice->invoice_number . ' ពី ' . config('invoice.company_name'),
        );
    }

    public function content(): Content
    {
        return new Content(view: 'emails.invoice');
    }
}
