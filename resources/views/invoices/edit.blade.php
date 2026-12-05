@extends('layouts.app')

@section('title', 'កែប្រែ ' . $invoice->invoice_number)

@section('content')
<div class="container py-4" style="max-width: 860px">
    <div class="d-flex mb-3 gap-2">
        <a href="{{ route('invoices.show', $invoice) }}" class="btn btn-light me-auto"><i class="bi bi-arrow-left me-1"></i>បោះបង់</a>
        <button class="btn btn-outline-secondary" onclick="toggleTheme()"><i class="bi bi-circle-half"></i></button>
        @include('layouts._user-menu')
    </div>

    <form method="POST" action="{{ route('invoices.update', $invoice) }}" class="card">
        @csrf @method('PUT')
        <div class="card-body p-4">
            <h5 class="fw-bold mb-4"><i class="bi bi-pencil me-2 text-primary"></i>កែប្រែវិក្កយបត្រ {{ $invoice->invoice_number }}</h5>

            @if($errors->any())
                <div class="alert alert-danger py-2">@foreach($errors->all() as $e)<div>{{ $e }}</div>@endforeach</div>
            @endif

            <div class="row g-3 mb-3">
                <div class="col-12">
                    <label class="form-label">អតិថិជន</label>
                    <select name="client_id" class="form-select" required>
                        @foreach($clients as $c)
                            <option value="{{ $c->id }}" @selected(old('client_id', $invoice->client_id) == $c->id)>{{ $c->name }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-6">
                    <label class="form-label">ថ្ងៃចេញ</label>
                    <input type="date" name="issue_date" id="issueDate" class="form-control" value="{{ old('issue_date', $invoice->issue_date->toDateString()) }}" required>
                </div>
                <div class="col-6">
                    <label class="form-label">ថ្ងៃកំណត់បង់</label>
                    <input type="date" name="due_date" id="dueDate" class="form-control" value="{{ old('due_date', $invoice->due_date->toDateString()) }}" required>
                </div>
            </div>

            <div class="row g-3 mb-3">
                <div class="col-md-4">
                    <label class="form-label">លេខវិក្កយបត្រ</label>
                    <input type="text" name="invoice_number" class="form-control" value="{{ old('invoice_number', $invoice->invoice_number) }}">
                </div>
                <div class="col-md-5">
                    <label class="form-label">ប្រភេទលក់ (សម្រាប់ VAT)</label>
                    <select name="sale_type" class="form-select">
                        @foreach(\App\Models\Invoice::SALE_TYPES as $k => $l)
                            <option value="{{ $k }}" @selected(old('sale_type', $invoice->sale_type) === $k)>{{ $l }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-md-3">
                    <label class="form-label">Remark</label>
                    <input type="text" name="remark" class="form-control" value="{{ old('remark', $invoice->remark) }}">
                </div>
            </div>

            <div class="d-flex justify-content-between align-items-center mb-2">
                <label class="form-label fw-semibold mb-0">សេវាកម្ម / ទំនិញ</label>
                <button type="button" class="btn btn-sm btn-outline-primary" id="addItem"><i class="bi bi-plus-lg me-1"></i>បន្ថែមមុខទំនិញ</button>
            </div>
            <div id="itemsWrap" class="d-grid gap-2 mb-3"></div>

            <div class="row g-3">
                <div class="col-md-7">
                    <label class="form-label">កំណត់ចំណាំ</label>
                    <textarea name="notes" rows="3" class="form-control">{{ old('notes', $invoice->notes) }}</textarea>
                </div>
                <div class="col-md-5">
                    <div class="border rounded-3 p-3">
                        <div class="form-check form-switch mb-2">
                            <input class="form-check-input" type="checkbox" name="apply_vat" value="1" id="applyVat" @checked(old('_token') ? old('apply_vat') : $invoice->vat_amount > 0)>
                            <label class="form-check-label" for="applyVat">គិតពន្ធ VAT</label>
                        </div>
                        <div class="d-flex justify-content-between small"><span class="text-secondary">សរុបដើម</span><span id="sumSubtotal">$0.00</span></div>
                        <div class="d-flex justify-content-between small"><span class="text-secondary">VAT</span><span id="sumVat">$0.00</span></div>
                        <hr class="my-2">
                        <div class="d-flex justify-content-between fw-bold fs-5"><span>សរុបរួម</span><span id="sumTotal" class="text-primary">$0.00</span></div>
                    </div>
                </div>
            </div>
        </div>
        <div class="card-footer bg-transparent border-0 text-end pb-4 px-4">
            <button class="btn btn-brand px-4">រក្សាទុកការកែប្រែ</button>
        </div>
    </form>
</div>
@endsection

@push('scripts')
@php
    $initialItems = old('items', $invoice->items->map(fn ($i) => ['description' => $i->description, 'quantity' => $i->quantity, 'unit_price' => $i->unit_price])->values()->all());
@endphp
<script>
(function () {
    const VAT_RATE = @json(config('invoice.vat_rate'));
    const wrap = document.getElementById('itemsWrap');
    const fmt = function (n) { return '$' + n.toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 }); };
    const initial = @json($initialItems);
    let idx = 0;

    function esc(s) { return String(s == null ? '' : s).replace(/&/g, '&amp;').replace(/"/g, '&quot;').replace(/</g, '&lt;'); }

    function addRow(it) {
        const i = idx++;
        const div = document.createElement('div');
        div.className = 'item-row';
        div.innerHTML =
            '<div class="row g-2 align-items-center">' +
              '<div class="col-12 col-md-5"><input type="text" name="items[' + i + '][description]" class="form-control" value="' + esc(it.description) + '" required></div>' +
              '<div class="col-4 col-md-2"><input type="number" min="1" name="items[' + i + '][quantity]" class="form-control js-qty" value="' + esc(it.quantity) + '" required></div>' +
              '<div class="col-5 col-md-3"><input type="number" min="0" step="0.01" name="items[' + i + '][unit_price]" class="form-control js-price" value="' + esc(it.unit_price) + '" required></div>' +
              '<div class="col-3 col-md-2 d-flex align-items-center justify-content-between"><span class="small fw-semibold js-line">$0.00</span>' +
              '<button type="button" class="btn btn-sm btn-light text-danger js-remove"><i class="bi bi-x-lg"></i></button></div>' +
            '</div>';
        wrap.appendChild(div);
        recalc();
    }

    function recalc() {
        let sub = 0;
        wrap.querySelectorAll('.item-row').forEach(function (row) {
            const q = parseFloat(row.querySelector('.js-qty').value) || 0;
            const p = parseFloat(row.querySelector('.js-price').value) || 0;
            row.querySelector('.js-line').textContent = fmt(q * p);
            sub += q * p;
        });
        const vat = document.getElementById('applyVat').checked ? Math.round(sub * VAT_RATE * 100) / 100 : 0;
        document.getElementById('sumSubtotal').textContent = fmt(sub);
        document.getElementById('sumVat').textContent = fmt(vat);
        document.getElementById('sumTotal').textContent = fmt(sub + vat);
        wrap.querySelectorAll('.js-remove').forEach(function (b) { b.disabled = wrap.children.length === 1; });
    }

    (Array.isArray(initial) ? initial : Object.values(initial)).forEach(addRow);
    document.getElementById('addItem').addEventListener('click', function () { addRow({ description: '', quantity: 1, unit_price: '' }); });
    wrap.addEventListener('input', recalc);
    wrap.addEventListener('click', function (e) {
        const btn = e.target.closest('.js-remove');
        if (btn && wrap.children.length > 1) { btn.closest('.item-row').remove(); recalc(); }
    });
    document.getElementById('applyVat').addEventListener('change', recalc);

    const issue = document.getElementById('issueDate'), due = document.getElementById('dueDate');
    function syncDue() { due.min = issue.value; if (due.value && due.value < issue.value) due.value = issue.value; }
    issue.addEventListener('change', syncDue); syncDue();
})();
</script>
@endpush
