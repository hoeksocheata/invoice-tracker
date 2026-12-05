@extends('layouts.app')

@section('title', config('invoice.company_name') . ' · Financial Tracker')

@php
    $money = fn ($n) => '$' . number_format($n, 2);
    $khrRate = (float) config('invoice.khr_rate');
    $khr = fn ($n) => number_format($n * $khrRate) . '៛';
    $openForm = old('_form');
    $statusLabels = ['Paid' => 'បានបង់', 'Unpaid' => 'មិនទាន់បង់', 'Overdue' => 'ហួសកំណត់'];
    $catColors = ['#6366f1', '#ef4444', '#f59e0b', '#10b981', '#06b6d4', '#8b5cf6', '#ec4899', '#94a3b8'];
@endphp

@section('content')
{{-- ============ Top bar ============ --}}
<nav class="app-nav no-print">
    <div class="container-xxl d-flex align-items-center gap-3 py-2 flex-wrap">
        <div class="d-flex align-items-center gap-2 me-auto">
            <div class="brand-badge"><i class="bi bi-graph-up-arrow"></i></div>
            <div class="lh-sm">
                <div class="fw-bold">{{ config('invoice.company_name') }}</div>
                <div class="small text-secondary">Financial Tracker</div>
            </div>
        </div>

        <form method="GET" action="{{ route('dashboard') }}" class="d-flex align-items-center gap-2">
            <i class="bi bi-calendar3 text-secondary"></i>
            <select name="period" class="form-select form-select-sm" style="width:auto" onchange="this.form.submit()">
                @foreach($periods as $key => $label)
                    <option value="{{ $key }}" @selected($period === $key)>{{ $label }}</option>
                @endforeach
            </select>
        </form>

        <a href="{{ route('tax.index') }}" class="btn btn-outline-primary btn-sm"><i class="bi bi-calendar-check me-1"></i>ពន្ធប្រចាំខែ</a>

        <div class="dropdown">
            <button class="btn btn-outline-secondary btn-sm dropdown-toggle" data-bs-toggle="dropdown">
                <i class="bi bi-download me-1"></i> Export CSV
            </button>
            <ul class="dropdown-menu dropdown-menu-end">
                <li><a class="dropdown-item" href="{{ route('invoices.export') }}">វិក្កយបត្រ (Invoices)</a></li>
                <li><a class="dropdown-item" href="{{ route('expenses.export') }}">ការចំណាយ (Expenses)</a></li>
            </ul>
        </div>

        <button class="btn btn-outline-secondary btn-sm" onclick="toggleTheme()" title="Dark / Light">
            <i class="bi bi-circle-half"></i>
        </button>
        @include('layouts._user-menu')
        <button class="btn btn-brand btn-sm" data-bs-toggle="modal" data-bs-target="#invoiceModal">
            <i class="bi bi-plus-lg me-1"></i> វិក្កយបត្រថ្មី
        </button>
    </div>
</nav>

<main class="container-xxl py-4">

    {{-- ============ Flash / errors ============ --}}
    @if(session('success'))
        <div class="alert alert-success alert-dismissible fade show d-flex align-items-center gap-2 no-print">
            <i class="bi bi-check-circle-fill"></i> <div>{{ session('success') }}</div>
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
    @endif
    @if($errors->any() && !$openForm)
        <div class="alert alert-danger alert-dismissible fade show no-print">
            @foreach($errors->all() as $e) <div><i class="bi bi-exclamation-triangle-fill me-1"></i>{{ $e }}</div> @endforeach
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
    @endif

    {{-- ============ Stat cards ============ --}}
    @php
        $stats = [
            ['ចំណូលសរុប (Invoiced)',     $totalInvoiced, 'bi-receipt',            'primary', null],
            ['បានទទួលប្រាក់ (Paid)',     $totalPaid,     'bi-check2-circle',      'success', null],
            ['មិនទាន់ទទួល (Outstanding)', $totalUnpaid,   'bi-hourglass-split',    'warning', $overdueCount ? "{$overdueCount} ហួសកំណត់" : null],
            ['ចំណាយសរុប (Expenses)',     $totalExpenses, 'bi-wallet2',            'danger',  null],
            ['ពន្ធ VAT ត្រូវប្រកាស',     $totalVat,      'bi-bank',               'info',    null],
            ['ប្រាក់ចំណេញ (មុនពន្ធ)',     $netProfit,     'bi-piggy-bank',         $netProfit >= 0 ? 'success' : 'danger', null],
        ];
    @endphp
    <div class="row row-cols-2 row-cols-lg-3 row-cols-xl-6 g-3 mb-4">
        @foreach($stats as [$label, $value, $icon, $color, $badge])
            <div class="col">
                <div class="card stat-card h-100">
                    <div class="card-body">
                        <div class="d-flex justify-content-between align-items-start mb-3">
                            <div class="stat-icon bg-{{ $color }}-subtle text-{{ $color }}"><i class="bi {{ $icon }}"></i></div>
                            @if($badge)<span class="badge text-bg-danger">{{ $badge }}</span>@endif
                        </div>
                        <div class="stat-value {{ $label === 'ប្រាក់ចំណេញ (មុនពន្ធ)' && $value < 0 ? 'text-danger' : '' }}">{{ $money($value) }}</div>
                        <div class="stat-label">{{ $label }}</div>
                        @if($khrRate > 0)<div class="small text-secondary mt-1">≈ {{ $khr($value) }}</div>@endif
                    </div>
                </div>
            </div>
        @endforeach
    </div>

    {{-- ============ Charts ============ --}}
    <div class="row g-3 mb-4">
        <div class="col-lg-8">
            <div class="card h-100">
                <div class="card-body">
                    <div class="d-flex justify-content-between align-items-center mb-3">
                        <h6 class="fw-bold mb-0">ចំណូល vs ចំណាយ · ៦ខែចុងក្រោយ</h6>
                        <span class="small text-secondary">ចំណូលមុនពន្ធ</span>
                    </div>
                    <div style="height:280px"><canvas id="monthlyChart"></canvas></div>
                </div>
            </div>
        </div>
        <div class="col-lg-4">
            <div class="card h-100">
                <div class="card-body">
                    <h6 class="fw-bold mb-3">ការចំណាយតាមប្រភេទ</h6>
                    @if($byCategory->isEmpty())
                        <div class="empty-state"><i class="bi bi-pie-chart"></i><div class="mt-2">មិនទាន់មានទិន្នន័យចំណាយ</div></div>
                    @else
                        <div style="height:180px"><canvas id="categoryChart"></canvas></div>
                        <ul class="list-unstyled small mt-3 mb-0">
                            @foreach($byCategory as $cat => $total)
                                <li class="d-flex justify-content-between py-1">
                                    <span><span class="d-inline-block rounded-circle me-2" style="width:9px;height:9px;background:{{ $catColors[$loop->index % count($catColors)] }}"></span>{{ $categories[$cat] ?? $cat }}</span>
                                    <span class="fw-semibold">{{ $money($total) }}</span>
                                </li>
                            @endforeach
                        </ul>
                    @endif
                </div>
            </div>
        </div>
    </div>

    {{-- ============ Tabs ============ --}}
    <div class="card">
        <div class="card-header bg-transparent border-0 pt-3 px-3 no-print">
            <div class="d-flex flex-wrap align-items-center gap-2">
                <ul class="nav nav-pills me-auto" id="mainTabs">
                    <li class="nav-item"><button class="nav-link active" data-bs-toggle="pill" data-bs-target="#tab-invoices"><i class="bi bi-receipt me-1"></i>វិក្កយបត្រ <span class="badge text-bg-secondary ms-1">{{ $invoices->total() }}</span></button></li>
                    <li class="nav-item"><button class="nav-link" data-bs-toggle="pill" data-bs-target="#tab-expenses"><i class="bi bi-wallet2 me-1"></i>ការចំណាយ</button></li>
                    <li class="nav-item"><button class="nav-link" data-bs-toggle="pill" data-bs-target="#tab-clients"><i class="bi bi-people me-1"></i>អតិថិជន <span class="badge text-bg-secondary ms-1">{{ $clients->count() }}</span></button></li>
                </ul>
                <button class="btn btn-outline-danger btn-sm" data-bs-toggle="modal" data-bs-target="#expenseModal"><i class="bi bi-plus-lg me-1"></i>ចំណាយថ្មី</button>
                <button class="btn btn-outline-primary btn-sm" data-bs-toggle="modal" data-bs-target="#clientModal"><i class="bi bi-person-plus me-1"></i>អតិថិជនថ្មី</button>
            </div>
        </div>

        <div class="card-body tab-content">

            {{-- ---------- Invoices ---------- --}}
            <div class="tab-pane fade show active" id="tab-invoices">
                <form method="GET" action="{{ route('dashboard') }}" class="row g-2 mb-3 no-print">
                    <input type="hidden" name="period" value="{{ $period }}">
                    <div class="col-md-6 col-lg-5">
                        <div class="input-group">
                            <span class="input-group-text bg-transparent"><i class="bi bi-search"></i></span>
                            <input type="search" name="q" value="{{ $search }}" class="form-control" placeholder="ស្វែងរកលេខវិក្កយបត្រ ឬឈ្មោះអតិថិជន...">
                        </div>
                    </div>
                    <div class="col-6 col-md-3 col-lg-2">
                        <select name="status" class="form-select" onchange="this.form.submit()">
                            <option value="">ស្ថានភាពទាំងអស់</option>
                            @foreach($statusLabels as $k => $l)
                                <option value="{{ $k }}" @selected($status === $k)>{{ $l }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="col-auto">
                        <button class="btn btn-outline-secondary">ស្វែងរក</button>
                        @if($search || $status)
                            <a href="{{ route('dashboard', ['period' => $period]) }}" class="btn btn-link text-secondary">សម្អាត</a>
                        @endif
                    </div>
                </form>

                <div class="table-responsive">
                    <table class="table table-hover align-middle mb-0">
                        <thead>
                            <tr>
                                <th>លេខវិក្កយបត្រ</th><th>អតិថិជន</th><th>ថ្ងៃចេញ</th><th>ថ្ងៃកំណត់</th>
                                <th class="text-end">ទឹកប្រាក់ដើម</th><th class="text-end">VAT</th><th class="text-end">សរុប</th>
                                <th>ស្ថានភាព</th><th class="text-end no-print"></th>
                            </tr>
                        </thead>
                        <tbody>
                        @forelse($invoices as $inv)
                            @php $st = $inv->display_status; @endphp
                            <tr>
                                <td><a href="{{ route('invoices.show', $inv) }}" class="fw-semibold text-decoration-none">{{ $inv->invoice_number }}</a></td>
                                <td>{{ $inv->client?->name ?? '—' }}</td>
                                <td>{{ $inv->issue_date->format('d/m/Y') }}</td>
                                <td class="{{ $st === 'Overdue' ? 'text-danger fw-semibold' : '' }}">{{ $inv->due_date->format('d/m/Y') }}</td>
                                <td class="text-end">{{ $money($inv->subtotal) }}</td>
                                <td class="text-end text-secondary">{{ $money($inv->vat_amount) }}</td>
                                <td class="text-end fw-bold">{{ $money($inv->total_amount) }}</td>
                                <td><span class="badge-soft {{ strtolower($st) }}">{{ $statusLabels[$st] }}</span></td>
                                <td class="text-end text-nowrap no-print">
                                    <a href="{{ route('invoices.show', $inv) }}" class="btn btn-sm btn-light" title="មើល / បោះពុម្ព"><i class="bi bi-eye"></i></a>
                                    <a href="{{ route('invoices.edit', $inv) }}" class="btn btn-sm btn-light" title="កែប្រែ"><i class="bi bi-pencil"></i></a>
                                    <form method="POST" action="{{ route('invoices.status', $inv) }}" class="d-inline">
                                        @csrf @method('PATCH')
                                        <input type="hidden" name="status" value="{{ $inv->status === 'Paid' ? 'Unpaid' : 'Paid' }}">
                                        <button class="btn btn-sm {{ $inv->status === 'Paid' ? 'btn-light' : 'btn-success' }}" title="{{ $inv->status === 'Paid' ? 'កែជាមិនទាន់បង់' : 'កត់ត្រាថាបានបង់' }}">
                                            <i class="bi {{ $inv->status === 'Paid' ? 'bi-arrow-counterclockwise' : 'bi-check-lg' }}"></i>
                                        </button>
                                    </form>
                                    <form method="POST" action="{{ route('invoices.destroy', $inv) }}" class="d-inline" onsubmit="return confirm('លុបវិក្កយបត្រ {{ $inv->invoice_number }} មែនទេ?')">
                                        @csrf @method('DELETE')
                                        <button class="btn btn-sm btn-light text-danger" title="លុប"><i class="bi bi-trash"></i></button>
                                    </form>
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="9"><div class="empty-state"><i class="bi bi-receipt"></i><div class="mt-2">មិនទាន់មានវិក្កយបត្រនៅឡើយទេ។</div></div></td></tr>
                        @endforelse
                        </tbody>
                    </table>
                </div>
                <div class="mt-3 no-print">{{ $invoices->fragment('invoices')->links('pagination::bootstrap-5') }}</div>
            </div>

            {{-- ---------- Expenses ---------- --}}
            <div class="tab-pane fade" id="tab-expenses">
                <div class="table-responsive">
                    <table class="table table-hover align-middle mb-0">
                        <thead><tr><th>កាលបរិច្ឆេទ</th><th>ចំណងជើង</th><th>ប្រភេទ</th><th class="text-end">ទឹកប្រាក់</th><th></th></tr></thead>
                        <tbody>
                        @forelse($expenses as $ex)
                            <tr>
                                <td>{{ $ex->expense_date->format('d/m/Y') }}</td>
                                <td>{{ $ex->title }} @if($ex->supplier)<div class="small text-secondary">{{ $ex->supplier }}</div>@endif @if($ex->wht_tag)<span class="badge text-bg-warning">{{ $ex->wht_tag }}</span>@endif</td>
                                <td><span class="badge text-bg-light border">{{ $categories[$ex->category] ?? $ex->category }}</span></td>
                                <td class="text-end fw-bold text-danger">−{{ $money($ex->amount) }}</td>
                                <td class="text-end text-nowrap">
                                    <a href="{{ route('expenses.edit', $ex) }}" class="btn btn-sm btn-light"><i class="bi bi-pencil"></i></a>
                                    <form method="POST" action="{{ route('expenses.destroy', $ex) }}" class="d-inline" onsubmit="return confirm('លុបការចំណាយនេះមែនទេ?')">
                                        @csrf @method('DELETE')
                                        <button class="btn btn-sm btn-light text-danger"><i class="bi bi-trash"></i></button>
                                    </form>
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="5"><div class="empty-state"><i class="bi bi-wallet2"></i><div class="mt-2">មិនទាន់មានការចំណាយនៅឡើយទេ។</div></div></td></tr>
                        @endforelse
                        </tbody>
                    </table>
                </div>
                <div class="small text-secondary mt-2">បង្ហាញ ១៥ ចុងក្រោយ · ទាញយកទាំងអស់តាម Export CSV</div>
            </div>

            {{-- ---------- Clients ---------- --}}
            <div class="tab-pane fade" id="tab-clients">
                <div class="table-responsive">
                    <table class="table table-hover align-middle mb-0">
                        <thead><tr><th>ឈ្មោះ</th><th>VAT TIN</th><th>ទំនាក់ទំនង</th><th class="text-center">វិក្កយបត្រ</th><th class="text-end">សរុប</th><th></th></tr></thead>
                        <tbody>
                        @forelse($clients as $c)
                            <tr>
                                <td class="fw-semibold">{{ $c->name }} @if($c->address)<div class="small text-secondary fw-normal">{{ $c->address }}</div>@endif</td>
                                <td>{{ $c->vat_tin ?: '—' }}</td>
                                <td class="small">{{ $c->phone }} @if($c->email)<div class="text-secondary">{{ $c->email }}</div>@endif</td>
                                <td class="text-center">{{ $c->invoices_count }}</td>
                                <td class="text-end fw-bold">{{ $money($c->invoices_sum_total_amount ?? 0) }}</td>
                                <td class="text-end">
                                    <form method="POST" action="{{ route('clients.destroy', $c) }}" onsubmit="return confirm('លុបអតិថិជន {{ $c->name }} មែនទេ?')">
                                        @csrf @method('DELETE')
                                        <button class="btn btn-sm btn-light text-danger" @disabled($c->invoices_count > 0) title="{{ $c->invoices_count > 0 ? 'មានវិក្កយបត្រ មិនអាចលុបបាន' : 'លុប' }}"><i class="bi bi-trash"></i></button>
                                    </form>
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="6"><div class="empty-state"><i class="bi bi-people"></i><div class="mt-2">សូមបន្ថែមអតិថិជនដំបូងរបស់អ្នក ដើម្បីចេញវិក្កយបត្រ។</div></div></td></tr>
                        @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>
</main>

{{-- ============ Modal: New invoice ============ --}}
<div class="modal fade" id="invoiceModal" tabindex="-1">
    <div class="modal-dialog modal-lg modal-dialog-scrollable">
        <form method="POST" action="{{ route('invoices.store') }}" class="modal-content">
            @csrf
            <input type="hidden" name="_form" value="invoice">
            <div class="modal-header border-0">
                <h5 class="modal-title fw-bold"><i class="bi bi-receipt me-2 text-primary"></i>ចេញវិក្កយបត្រថ្មី</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                @if($openForm === 'invoice' && $errors->any())
                    <div class="alert alert-danger py-2">@foreach($errors->all() as $e)<div>{{ $e }}</div>@endforeach</div>
                @endif

                <div class="row g-3 mb-3">
                    <div class="col-12">
                        <label class="form-label">អតិថិជន</label>
                        <select name="client_id" class="form-select" required>
                            <option value="">-- ជ្រើសរើសក្រុមហ៊ុន --</option>
                            @foreach($clients as $c)
                                <option value="{{ $c->id }}" @selected(old('client_id') == $c->id)>{{ $c->name }}</option>
                            @endforeach
                        </select>
                        @if($clients->isEmpty())
                            <div class="form-text text-danger">មិនទាន់មានអតិថិជន — សូមបន្ថែមអតិថិជនជាមុនសិន។</div>
                        @endif
                    </div>
                    <div class="col-6">
                        <label class="form-label">ថ្ងៃចេញ</label>
                        <input type="date" name="issue_date" id="issueDate" class="form-control" value="{{ old('issue_date', now()->toDateString()) }}" required>
                    </div>
                    <div class="col-6">
                        <label class="form-label">ថ្ងៃកំណត់បង់</label>
                        <input type="date" name="due_date" id="dueDate" class="form-control" value="{{ old('due_date', now()->addDays(30)->toDateString()) }}" required>
                    </div>
                </div>

                <div class="row g-3 mb-3">
                    <div class="col-md-4">
                        <label class="form-label">លេខវិក្កយបត្រ <span class="text-secondary small">(ទទេ = អូតូ)</span></label>
                        <input type="text" name="invoice_number" class="form-control" value="{{ old('invoice_number') }}">
                    </div>
                    <div class="col-md-5">
                        <label class="form-label">ប្រភេទលក់ (សម្រាប់ VAT)</label>
                        <select name="sale_type" class="form-select">
                            @foreach(\App\Models\Invoice::SALE_TYPES as $k => $l)
                                <option value="{{ $k }}" @selected(old('sale_type', 'taxable') === $k)>{{ $l }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="col-md-3">
                        <label class="form-label">Remark</label>
                        <input type="text" name="remark" class="form-control" value="{{ old('remark') }}" placeholder="Offset…">
                    </div>
                </div>

                <div class="d-flex justify-content-between align-items-center mb-2">
                    <label class="form-label fw-semibold mb-0">សេវាកម្ម / ទំនិញ</label>
                    <button type="button" class="btn btn-sm btn-outline-primary" id="addItem"><i class="bi bi-plus-lg me-1"></i>បន្ថែមមុខទំនិញ</button>
                </div>
                <div id="itemsWrap" class="d-grid gap-2 mb-3"></div>

                <div class="row g-3">
                    <div class="col-md-7">
                        <label class="form-label">កំណត់ចំណាំ (មិនបង្ហាញក៏បាន)</label>
                        <textarea name="notes" rows="3" class="form-control" placeholder="ឧ. គណនីធនាគារសម្រាប់ទូទាត់...">{{ old('notes') }}</textarea>
                    </div>
                    <div class="col-md-5">
                        <div class="border rounded-3 p-3">
                            <div class="form-check form-switch mb-2">
                                <input class="form-check-input" type="checkbox" name="apply_vat" value="1" id="applyVat" @checked(old('_form') ? old('apply_vat') : true)>
                                <label class="form-check-label" for="applyVat">គិតពន្ធ VAT {{ rtrim(rtrim(number_format(config('invoice.vat_rate') * 100, 2), '0'), '.') }}%</label>
                            </div>
                            <div class="d-flex justify-content-between small"><span class="text-secondary">សរុបដើម</span><span id="sumSubtotal">$0.00</span></div>
                            <div class="d-flex justify-content-between small"><span class="text-secondary">VAT</span><span id="sumVat">$0.00</span></div>
                            <hr class="my-2">
                            <div class="d-flex justify-content-between fw-bold fs-5"><span>សរុបរួម</span><span id="sumTotal" class="text-primary">$0.00</span></div>
                        </div>
                    </div>
                </div>
            </div>
            <div class="modal-footer border-0">
                <button type="button" class="btn btn-light" data-bs-dismiss="modal">បោះបង់</button>
                <button class="btn btn-brand px-4" @disabled($clients->isEmpty())>ចេញវិក្កយបត្រ</button>
            </div>
        </form>
    </div>
</div>

{{-- ============ Modal: New expense ============ --}}
<div class="modal fade" id="expenseModal" tabindex="-1">
    <div class="modal-dialog modal-lg modal-dialog-scrollable">
        <form method="POST" action="{{ route('expenses.store') }}" class="modal-content">
            @csrf
            <input type="hidden" name="_form" value="expense">
            <div class="modal-header border-0">
                <h5 class="modal-title fw-bold"><i class="bi bi-wallet2 me-2 text-danger"></i>បញ្ចូលការចំណាយថ្មី</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                @if($openForm === 'expense' && $errors->any())
                    <div class="alert alert-danger py-2">@foreach($errors->all() as $e)<div>{{ $e }}</div>@endforeach</div>
                @endif
                @include('expenses._fields', ['expense' => null, 'categories' => $categories])
            </div>
            <div class="modal-footer border-0">
                <button type="button" class="btn btn-light" data-bs-dismiss="modal">បោះបង់</button>
                <button class="btn btn-danger px-4">កត់ត្រាការចំណាយ</button>
            </div>
        </form>
    </div>
</div>

{{-- ============ Modal: New client ============ --}}
<div class="modal fade" id="clientModal" tabindex="-1">
    <div class="modal-dialog">
        <form method="POST" action="{{ route('clients.store') }}" class="modal-content">
            @csrf
            <input type="hidden" name="_form" value="client">
            <div class="modal-header border-0">
                <h5 class="modal-title fw-bold"><i class="bi bi-person-plus me-2 text-primary"></i>បន្ថែមអតិថិជនថ្មី</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                @if($openForm === 'client' && $errors->any())
                    <div class="alert alert-danger py-2">@foreach($errors->all() as $e)<div>{{ $e }}</div>@endforeach</div>
                @endif
                <div class="mb-3">
                    <label class="form-label">ឈ្មោះក្រុមហ៊ុន</label>
                    <input type="text" name="name" class="form-control" value="{{ old('name') }}" required>
                </div>
                <div class="row g-3 mb-3">
                    <div class="col-6"><label class="form-label">VAT TIN</label><input type="text" name="vat_tin" class="form-control" value="{{ old('vat_tin') }}" placeholder="K001-123456789"></div>
                    <div class="col-6"><label class="form-label">ទូរស័ព្ទ</label><input type="text" name="phone" class="form-control" value="{{ old('phone') }}"></div>
                </div>
                <div class="mb-3"><label class="form-label">អ៊ីមែល</label><input type="email" name="email" class="form-control" value="{{ old('email') }}"></div>
                <div><label class="form-label">អាសយដ្ឋាន</label><textarea name="address" rows="2" class="form-control">{{ old('address') }}</textarea></div>
            </div>
            <div class="modal-footer border-0">
                <button type="button" class="btn btn-light" data-bs-dismiss="modal">បោះបង់</button>
                <button class="btn btn-brand px-4">រក្សាទុក</button>
            </div>
        </form>
    </div>
</div>
@endsection

@push('scripts')
@php
    $initialItems = old('items', [['description' => '', 'quantity' => 1, 'unit_price' => '']]);
    $catLabels = $byCategory->keys()->map(fn ($k) => $categories[$k] ?? $k)->values()->all();
@endphp
<script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.3/dist/chart.umd.min.js"></script>
<script>
(function () {
    // ---------- Keep active tab in the URL hash ----------
    const hash = location.hash || (new URLSearchParams(location.search).has('page') ? '#invoices' : '');
    const tabMap = { '#invoices': '#tab-invoices', '#expenses': '#tab-expenses', '#clients': '#tab-clients' };
    if (tabMap[hash]) {
        const btn = document.querySelector('[data-bs-target="' + tabMap[hash] + '"]');
        if (btn) bootstrap.Tab.getOrCreateInstance(btn).show();
    }
    document.querySelectorAll('#mainTabs [data-bs-toggle="pill"]').forEach(function (b) {
        b.addEventListener('shown.bs.tab', function () {
            history.replaceState(null, '', b.dataset.bsTarget.replace('#tab-', '#'));
        });
    });

    // ---------- Re-open the modal that had validation errors ----------
    @if($openForm)
        const modalId = { invoice: 'invoiceModal', expense: 'expenseModal', client: 'clientModal' }[@json($openForm)];
        if (modalId) bootstrap.Modal.getOrCreateInstance(document.getElementById(modalId)).show();
    @endif

    // ---------- Invoice items (dynamic rows + live totals) ----------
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
              '<div class="col-12 col-md-5"><input type="text" name="items[' + i + '][description]" class="form-control" placeholder="ឧ. សេវាកម្មរៀបចំ Monthly Tax" value="' + esc(it.description) + '" required></div>' +
              '<div class="col-4 col-md-2"><input type="number" min="1" name="items[' + i + '][quantity]" class="form-control js-qty" placeholder="ចំនួន" value="' + esc(it.quantity) + '" required></div>' +
              '<div class="col-5 col-md-3"><input type="number" min="0" step="0.01" name="items[' + i + '][unit_price]" class="form-control js-price" placeholder="តម្លៃរាយ ($)" value="' + esc(it.unit_price) + '" required></div>' +
              '<div class="col-3 col-md-2 d-flex align-items-center justify-content-between"><span class="small fw-semibold js-line">$0.00</span>' +
              '<button type="button" class="btn btn-sm btn-light text-danger js-remove" title="លុប"><i class="bi bi-x-lg"></i></button></div>' +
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

    // due date can't be before issue date
    const issue = document.getElementById('issueDate'), due = document.getElementById('dueDate');
    function syncDue() { due.min = issue.value; if (due.value && due.value < issue.value) due.value = issue.value; }
    issue.addEventListener('change', syncDue); syncDue();

    // ---------- Charts ----------
    const chartData = @json($chart);
    const catLabels = @json($catLabels);
    const catValues = @json($byCategory->values());
    const palette = @json($catColors);
    let charts = [];

    function drawCharts() {
        charts.forEach(function (c) { c.destroy(); }); charts = [];
        const dark = document.documentElement.getAttribute('data-bs-theme') === 'dark';
        const text = dark ? '#adb5bd' : '#6c757d', grid = dark ? 'rgba(255,255,255,.08)' : 'rgba(0,0,0,.06)';
        Chart.defaults.font.family = "'Inter','Noto Sans Khmer',sans-serif";
        Chart.defaults.color = text;

        charts.push(new Chart(document.getElementById('monthlyChart'), {
            type: 'bar',
            data: { labels: chartData.labels, datasets: [
                { label: 'ចំណូល', data: chartData.income,   backgroundColor: '#6366f1', borderRadius: 6, maxBarThickness: 28 },
                { label: 'ចំណាយ', data: chartData.expenses, backgroundColor: '#f87171', borderRadius: 6, maxBarThickness: 28 }
            ]},
            options: { responsive: true, maintainAspectRatio: false,
                plugins: { legend: { position: 'bottom', labels: { usePointStyle: true, boxWidth: 8 } },
                           tooltip: { callbacks: { label: function (c) { return ' ' + c.dataset.label + ': ' + fmt(c.parsed.y); } } } },
                scales: { x: { grid: { display: false } }, y: { beginAtZero: true, grid: { color: grid }, ticks: { callback: function (v) { return '$' + v; } } } } }
        }));

        const catEl = document.getElementById('categoryChart');
        if (catEl) charts.push(new Chart(catEl, {
            type: 'doughnut',
            data: { labels: catLabels, datasets: [{ data: catValues, backgroundColor: palette, borderWidth: 0 }] },
            options: { responsive: true, maintainAspectRatio: false, cutout: '68%',
                plugins: { legend: { display: false }, tooltip: { callbacks: { label: function (c) { return ' ' + c.label + ': ' + fmt(c.parsed); } } } } }
        }));
    }
    drawCharts();
    document.addEventListener('themechange', drawCharts);
})();
</script>
@endpush
