@extends('layouts.app')

@section('title', 'Invoice ' . $invoice->invoice_number)

@php
    $money = fn ($n) => '$' . number_format($n, 2);
    $khrRate = (float) config('invoice.khr_rate');
    $st = $invoice->display_status;
    $labels = ['Paid' => 'បានបង់', 'Unpaid' => 'មិនទាន់បង់', 'Overdue' => 'ហួសកំណត់'];
@endphp

@section('content')
<div class="container py-4" style="max-width: 860px">

    <div class="d-flex flex-wrap gap-2 mb-3 no-print">
        <a href="{{ route('dashboard') }}" class="btn btn-light me-auto"><i class="bi bi-arrow-left me-1"></i>ត្រឡប់ក្រោយ</a>
        <a href="{{ route('invoices.edit', $invoice) }}" class="btn btn-outline-secondary"><i class="bi bi-pencil me-1"></i>កែប្រែ</a>
        <form method="POST" action="{{ route('invoices.email', $invoice) }}" onsubmit="return confirm('ផ្ញើវិក្កយបត្រនេះទៅ {{ $invoice->client?->email ?: 'អតិថិជន' }} មែនទេ?')">
            @csrf
            <button class="btn btn-outline-primary" @disabled(! $invoice->client?->email) title="{{ $invoice->client?->email ?: 'អតិថិជនមិនមានអ៊ីមែល' }}"><i class="bi bi-envelope me-1"></i>ផ្ញើអ៊ីមែល</button>
        </form>
        <button class="btn btn-outline-secondary" onclick="toggleTheme()"><i class="bi bi-circle-half"></i></button>
        @include('layouts._user-menu')
        <form method="POST" action="{{ route('invoices.status', $invoice) }}">
            @csrf @method('PATCH')
            <input type="hidden" name="status" value="{{ $invoice->status === 'Paid' ? 'Unpaid' : 'Paid' }}">
            <button class="btn {{ $invoice->status === 'Paid' ? 'btn-outline-secondary' : 'btn-success' }}">
                <i class="bi {{ $invoice->status === 'Paid' ? 'bi-arrow-counterclockwise' : 'bi-check-lg' }} me-1"></i>
                {{ $invoice->status === 'Paid' ? 'កែជាមិនទាន់បង់' : 'កត់ត្រាថាបានបង់' }}
            </button>
        </form>
        <button class="btn btn-brand" onclick="window.print()"><i class="bi bi-printer me-1"></i>បោះពុម្ព / PDF</button>
    </div>

    @if(session('success'))
        <div class="alert alert-success no-print">{{ session('success') }}</div>
    @endif
    @if($errors->any())
        <div class="alert alert-danger no-print">@foreach($errors->all() as $e)<div>{{ $e }}</div>@endforeach</div>
    @endif

    <div class="card">
        <div class="card-body p-4 p-md-5">
            <div class="d-flex justify-content-between align-items-start mb-4">
                <div>
                    <div class="d-flex align-items-center gap-2 mb-1">
                        <div class="brand-badge"><i class="bi bi-graph-up-arrow"></i></div>
                        <h4 class="fw-bold mb-0">{{ config('invoice.company_name') }}</h4>
                    </div>
                    <div class="text-secondary small">{{ config('invoice.company_address') }}</div>
                </div>
                <div class="text-end">
                    <div class="text-uppercase text-secondary small fw-semibold">វិក្កយបត្រ / Invoice</div>
                    <h4 class="fw-bold mb-1">{{ $invoice->invoice_number }}</h4>
                    <span class="badge-soft {{ strtolower($st) }}">{{ $labels[$st] }}</span>
                </div>
            </div>

            <div class="row g-4 mb-4">
                <div class="col-sm-6">
                    <div class="text-uppercase text-secondary small fw-semibold mb-1">ចេញជូន / Bill to</div>
                    <div class="fw-bold">{{ $invoice->client?->name }}</div>
                    @if($invoice->client?->vat_tin)<div class="small">VAT TIN: {{ $invoice->client->vat_tin }}</div>@endif
                    @if($invoice->client?->address)<div class="small text-secondary">{{ $invoice->client->address }}</div>@endif
                    @if($invoice->client?->phone)<div class="small text-secondary">{{ $invoice->client->phone }}</div>@endif
                    @if($invoice->client?->email)<div class="small text-secondary">{{ $invoice->client->email }}</div>@endif
                </div>
                <div class="col-sm-6 text-sm-end">
                    <div class="small"><span class="text-secondary">ថ្ងៃចេញ:</span> <strong>{{ $invoice->issue_date->format('d/m/Y') }}</strong></div>
                    <div class="small"><span class="text-secondary">ថ្ងៃកំណត់បង់:</span> <strong class="{{ $st === 'Overdue' ? 'text-danger' : '' }}">{{ $invoice->due_date->format('d/m/Y') }}</strong></div>
                    @if($invoice->paid_at)<div class="small"><span class="text-secondary">ថ្ងៃបានបង់:</span> <strong class="text-success">{{ $invoice->paid_at->format('d/m/Y') }}</strong></div>@endif
                </div>
            </div>

            <div class="table-responsive">
                <table class="table align-middle">
                    <thead><tr><th>ការបរិយាយ</th><th class="text-center">ចំនួន</th><th class="text-end">តម្លៃរាយ</th><th class="text-end">សរុប</th></tr></thead>
                    <tbody>
                    @foreach($invoice->items as $item)
                        <tr>
                            <td>{{ $item->description }}</td>
                            <td class="text-center">{{ $item->quantity }}</td>
                            <td class="text-end">{{ $money($item->unit_price) }}</td>
                            <td class="text-end fw-semibold">{{ $money($item->total) }}</td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            </div>

            <div class="row justify-content-end">
                <div class="col-sm-6 col-md-5">
                    <div class="d-flex justify-content-between py-1"><span class="text-secondary">សរុបដើម</span><span>{{ $money($invoice->subtotal) }}</span></div>
                    <div class="d-flex justify-content-between py-1"><span class="text-secondary">VAT</span><span>{{ $money($invoice->vat_amount) }}</span></div>
                    <hr class="my-2">
                    <div class="d-flex justify-content-between fs-5 fw-bold"><span>សរុបរួម</span><span>{{ $money($invoice->total_amount) }}</span></div>
                    @if($khrRate > 0)
                        <div class="d-flex justify-content-between small text-secondary mt-1"><span>ស្មើនឹង (៛ @ {{ number_format($khrRate) }})</span><span>{{ number_format($invoice->total_amount * $khrRate) }}៛</span></div>
                    @endif
                </div>
            </div>

            @if($invoice->notes)
                <div class="mt-4 pt-3 border-top">
                    <div class="text-uppercase text-secondary small fw-semibold mb-1">កំណត់ចំណាំ</div>
                    <div class="small" style="white-space: pre-line">{{ $invoice->notes }}</div>
                </div>
            @endif

            <div class="text-center text-secondary small mt-5">សូមអរគុណសម្រាប់ការជឿទុកចិត្ត!</div>
        </div>
    </div>
</div>
@endsection
