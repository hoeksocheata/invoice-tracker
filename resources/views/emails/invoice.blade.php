<!DOCTYPE html>
<html lang="km">
<body style="margin:0;padding:24px;background:#f4f5f7;font-family:'Noto Sans Khmer',Arial,sans-serif;color:#1f2937">
@php $m = fn ($n) => '$' . number_format($n, 2); @endphp
<div style="max-width:600px;margin:0 auto;background:#fff;border-radius:12px;padding:28px">
    <h2 style="margin:0 0 4px">{{ config('invoice.company_name') }}</h2>
    <div style="color:#6b7280;font-size:13px;margin-bottom:20px">{{ config('invoice.company_address') }}</div>

    <p>សួស្តី {{ $invoice->client->name }},</p>
    <p>នេះគឺជាវិក្កយបត្រលេខ <strong>{{ $invoice->invoice_number }}</strong> ចេញថ្ងៃ {{ $invoice->issue_date->format('d/m/Y') }}
       សូមទូទាត់មុនថ្ងៃ <strong>{{ $invoice->due_date->format('d/m/Y') }}</strong>។</p>

    <table width="100%" cellpadding="8" cellspacing="0" style="border-collapse:collapse;font-size:14px;margin:16px 0">
        <tr style="background:#f3f4f6;text-align:left"><th>ការបរិយាយ</th><th align="center">ចំនួន</th><th align="right">តម្លៃរាយ</th><th align="right">សរុប</th></tr>
        @foreach($invoice->items as $item)
            <tr style="border-bottom:1px solid #e5e7eb">
                <td>{{ $item->description }}</td><td align="center">{{ $item->quantity }}</td>
                <td align="right">{{ $m($item->unit_price) }}</td><td align="right">{{ $m($item->total) }}</td>
            </tr>
        @endforeach
        <tr><td colspan="3" align="right">សរុបដើម</td><td align="right">{{ $m($invoice->subtotal) }}</td></tr>
        <tr><td colspan="3" align="right">VAT</td><td align="right">{{ $m($invoice->vat_amount) }}</td></tr>
        <tr><td colspan="3" align="right"><strong>សរុបរួម</strong></td><td align="right"><strong>{{ $m($invoice->total_amount) }}</strong></td></tr>
        @if(config('invoice.khr_rate') > 0)
            <tr><td colspan="3" align="right" style="color:#6b7280">ស្មើនឹង (រៀល)</td>
                <td align="right" style="color:#6b7280">{{ number_format($invoice->total_amount * config('invoice.khr_rate')) }}៛</td></tr>
        @endif
    </table>

    @if($invoice->notes)
        <p style="white-space:pre-line;font-size:13px;color:#4b5563">{{ $invoice->notes }}</p>
    @endif
    <p style="color:#6b7280;font-size:13px">សូមអរគុណសម្រាប់ការជឿទុកចិត្ត!</p>
</div>
</body>
</html>
