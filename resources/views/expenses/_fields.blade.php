@php $e = $expense ?? null; @endphp
<div class="row g-3">
    <div class="col-12">
        <label class="form-label">ចំណងជើងការចំណាយ</label>
        <input type="text" name="title" class="form-control" value="{{ old('title', $e?->title) }}" placeholder="ឧ. ថ្លៃជួលការិយាល័យ" required>
    </div>
    <div class="col-md-7">
        <label class="form-label">អ្នកផ្គត់ផ្គង់</label>
        <input type="text" name="supplier" class="form-control" value="{{ old('supplier', $e?->supplier) }}">
    </div>
    <div class="col-md-5">
        <label class="form-label">VAT TIN អ្នកផ្គត់ផ្គង់</label>
        <input type="text" name="supplier_tin" class="form-control" value="{{ old('supplier_tin', $e?->supplier_tin) }}">
    </div>
    <div class="col-md-6">
        <label class="form-label">លេខវិក្កយបត្រ</label>
        <input type="text" name="invoice_no" class="form-control" value="{{ old('invoice_no', $e?->invoice_no) }}">
    </div>
    <div class="col-md-6">
        <label class="form-label">កាលបរិច្ឆេទ</label>
        <input type="date" name="expense_date" class="form-control" value="{{ old('expense_date', $e?->expense_date?->toDateString() ?? now()->toDateString()) }}">
    </div>
    <div class="col-md-6">
        <label class="form-label">ប្រភេទទិញ (សម្រាប់ VAT)</label>
        <select name="purchase_type" class="form-select">
            @foreach(\App\Models\Expense::PURCHASE_TYPES as $k => $l)
                <option value="{{ $k }}" @selected(old('purchase_type', $e?->purchase_type ?? 'nontaxable') === $k)>{{ $l }}</option>
            @endforeach
        </select>
    </div>
    <div class="col-md-6">
        <label class="form-label">ពន្ធកាត់ទុក (WHT)</label>
        <select name="wht_tag" class="form-select">
            <option value="">— គ្មាន —</option>
            @foreach(\App\Models\Expense::WHT_TAGS as $k => $l)
                <option value="{{ $k }}" @selected(old('wht_tag', $e?->wht_tag) === $k)>{{ $l }}</option>
            @endforeach
        </select>
    </div>
    <div class="col-md-6">
        <label class="form-label">ទឹកប្រាក់សរុបដែលបានបង់ ($)</label>
        <input type="number" name="amount" step="0.01" min="0.01" class="form-control" value="{{ old('amount', $e?->amount) }}" required>
        <div class="form-text">រួមទាំង VAT សម្រាប់ «ទិញក្នុងស្រុក/នាំចូល»។ VAT គណនាដោយស្វ័យប្រវត្តិ។</div>
    </div>
    <div class="col-md-6">
        <label class="form-label">ប្រភេទចំណាយ (រាយការណ៍)</label>
        <select name="category" class="form-select">
            @foreach($categories as $k => $l)
                <option value="{{ $k }}" @selected(old('category', $e?->category ?? 'Others') === $k)>{{ $k }} ({{ $l }})</option>
            @endforeach
        </select>
    </div>
    <div class="col-12">
        <label class="form-label">កំណត់ចំណាំ</label>
        <textarea name="notes" rows="2" class="form-control">{{ old('notes', $e?->notes) }}</textarea>
    </div>
</div>
