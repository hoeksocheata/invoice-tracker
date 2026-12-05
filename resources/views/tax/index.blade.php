@extends('layouts.app')

@section('title', 'ពន្ធប្រចាំខែ ' . $month)

@php
    $s = $report['summary'];
    $v = $report['vat'];
    $sales = $report['sales'];
    $pur = $report['purchase'];
    $pay = $report['payroll'];
    $usd = fn ($n) => '$' . number_format($n, 2);
    $khr = fn ($n) => number_format($n) . '៛';
    $monthLabel = \Carbon\Carbon::createFromFormat('Y-m', $month)->translatedFormat('F Y');
    $levelClass = ['danger' => 'danger', 'warning' => 'warning', 'info' => 'info'];
    $levelIcon = ['danger' => 'bi-exclamation-octagon-fill', 'warning' => 'bi-exclamation-triangle-fill', 'info' => 'bi-info-circle-fill'];
    $initialRows = $pay['rows'];
@endphp

@section('content')
<nav class="app-nav no-print">
    <div class="container-xxl d-flex align-items-center gap-3 py-2 flex-wrap">
        <a href="{{ route('dashboard') }}" class="btn btn-light btn-sm"><i class="bi bi-arrow-left me-1"></i>Dashboard</a>
        <div class="fw-bold me-auto"><i class="bi bi-calendar-check text-primary me-1"></i>ការប្រកាសពន្ធប្រចាំខែ</div>

        <form method="GET" action="{{ route('tax.index') }}" class="d-flex align-items-center gap-2">
            <select name="month" class="form-select form-select-sm" style="width:auto" onchange="this.form.submit()">
                @foreach($months as $m)
                    <option value="{{ $m }}" @selected($m === $month)>{{ \Carbon\Carbon::createFromFormat('Y-m', $m)->format('F Y') }}</option>
                @endforeach
            </select>
        </form>
        <button class="btn btn-outline-secondary btn-sm" onclick="toggleTheme()"><i class="bi bi-circle-half"></i></button>
        <a href="{{ route('tax.import', $month) }}" class="btn btn-outline-primary btn-sm"><i class="bi bi-file-earmark-arrow-up me-1"></i>Import Excel</a>
        <a href="{{ route('tax.export', $month) }}" class="btn btn-success btn-sm"><i class="bi bi-file-earmark-excel me-1"></i>ទាញយក Excel</a>
        @include('layouts._user-menu')
    </div>
</nav>

<main class="container-xxl py-4">
    @if(session('success'))
        <div class="alert alert-success alert-dismissible fade show no-print"><i class="bi bi-check-circle-fill me-1"></i>{{ session('success') }}<button type="button" class="btn-close" data-bs-dismiss="alert"></button></div>
    @endif
    @if($errors->any())
        <div class="alert alert-danger no-print">@foreach($errors->all() as $e)<div>{{ $e }}</div>@endforeach</div>
    @endif
    @unless($canExport)
        <div class="alert alert-warning">
            <i class="bi bi-box-seam me-1"></i>ដើម្បីទាញយក Excel សូមរត់ក្នុង terminal៖ <code>composer require phpoffice/phpspreadsheet</code>
        </div>
    @endunless

    {{-- ===== Checks ===== --}}
    @if($report['warnings'])
        <div class="card mb-4"><div class="card-body">
            <h6 class="fw-bold mb-3"><i class="bi bi-shield-check me-1"></i>ពិនិត្យមុនប្រកាស <span class="badge text-bg-secondary">{{ count($report['warnings']) }}</span></h6>
            @foreach($report['warnings'] as $w)
                <div class="d-flex gap-2 py-1 small text-{{ $levelClass[$w['level']] }}-emphasis">
                    <i class="bi {{ $levelIcon[$w['level']] }} text-{{ $levelClass[$w['level']] }} mt-1"></i><div>{{ $w['text'] }}</div>
                </div>
            @endforeach
        </div></div>
    @else
        <div class="alert alert-success"><i class="bi bi-patch-check-fill me-1"></i>ពិនិត្យរួច គ្មានបញ្ហាទេ។</div>
    @endif

    {{-- ===== Totals ===== --}}
    <div class="row g-3 mb-4">
        <div class="col-lg-4">
            <div class="card h-100" style="background:linear-gradient(135deg,#4f46e5,#4338ca);color:#fff">
                <div class="card-body">
                    <div class="small opacity-75">ពន្ធត្រូវបង់សរុប · {{ $monthLabel }}</div>
                    <div class="display-6 fw-bold my-2">{{ $khr($s['total']['khr']) }}</div>
                    <div class="opacity-75">≈ {{ $usd($s['total']['usd']) }}</div>
                </div>
            </div>
        </div>
        <div class="col-lg-8">
            <div class="row row-cols-2 row-cols-md-3 g-3 h-100">
                @foreach([
                    ['VAT', $s['vatRow'], 'bi-bank', 'primary'], ['PPT 1%', $s['pptRow'], 'bi-percent', 'info'],
                    ['TOS', $s['tos'], 'bi-people', 'success'], ['Fringe (FOB)', $s['fob'], 'bi-gift', 'warning'],
                    ['WHT សរុប', $s['sub3'], 'bi-scissors', 'danger'],
                ] as [$label, $row, $icon, $color])
                    <div class="col"><div class="card stat-card h-100"><div class="card-body">
                        <div class="stat-icon bg-{{ $color }}-subtle text-{{ $color }} mb-2"><i class="bi {{ $icon }}"></i></div>
                        <div class="stat-value fs-5">{{ $khr($row['khr']) }}</div>
                        <div class="stat-label">{{ $label }} · {{ $usd($row['usd']) }}</div>
                    </div></div></div>
                @endforeach
            </div>
        </div>
    </div>

    {{-- ===== Settings ===== --}}
    <div class="card mb-4 no-print"><div class="card-body">
        <h6 class="fw-bold mb-3"><i class="bi bi-sliders me-1"></i>អត្រាប្តូរប្រាក់ និងការកំណត់ប្រចាំខែ</h6>
        <form method="POST" action="{{ route('tax.settings', $month) }}" class="row g-3 align-items-end">
            @csrf @method('PUT')
            <div class="col-md-3"><label class="form-label small">អត្រា VAT / លក់ / ទិញ / WHT (៛ ក្នុង $1)</label>
                <input type="number" step="0.01" min="1" name="exchange_rate" class="form-control" value="{{ $report['rate'] }}" required></div>
            <div class="col-md-3"><label class="form-label small">អត្រា TOS / Fringe (៛ ក្នុង $1)</label>
                <input type="number" step="0.01" min="1" name="payroll_rate" class="form-control" value="{{ $report['prate'] }}" required></div>
            <div class="col-md-3"><label class="form-label small">ឥណទាន VAT ពីខែមុន (៛) · ប្រអប់ ០៥</label>
                <input type="number" step="1" min="0" name="input_credit_prev" class="form-control" value="{{ (int) $report['period']->input_credit_prev }}"></div>
            <div class="col-md-3"><button class="btn btn-brand w-100"><i class="bi bi-check2 me-1"></i>រក្សាទុក / បញ្ជាក់</button></div>
        </form>
    </div></div>

    <div class="row g-3 mb-4">
        {{-- ===== Summary ===== --}}
        <div class="col-lg-6"><div class="card h-100"><div class="card-body">
            <h6 class="fw-bold mb-3">សង្ខេបការបង់ពន្ធ</h6>
            <table class="table table-sm align-middle mb-0">
                <thead><tr><th>ប្រភេទ</th><th class="text-end">រៀល</th><th class="text-end">US$</th></tr></thead>
                <tbody>
                @foreach([
                    ['TOS · ប្រាក់បៀវត្ស', $s['tos'], false], ['FOB · Fringe Benefit', $s['fob'], false], ['សរុបរង', $s['sub1'], true],
                    ['VAT', $s['vatRow'], false], ['PPT', $s['pptRow'], false], ['សរុបរង', $s['sub2'], true],
                    ['WHT 10%', $s['w10'], false], ['WHT 15%', $s['w15'], false], ['WHT 14%', $s['w14'], false], ['សរុបរង', $s['sub3'], true],
                    ['សរុបទាំងអស់', $s['total'], true],
                ] as [$label, $row, $bold])
                    <tr class="{{ $bold ? 'fw-bold table-light' : '' }}"><td>{{ $label }}</td><td class="text-end">{{ number_format($row['khr']) }}</td><td class="text-end">{{ number_format($row['usd'], 2) }}</td></tr>
                @endforeach
                </tbody>
            </table>
        </div></div></div>

        {{-- ===== VAT boxes ===== --}}
        <div class="col-lg-6"><div class="card h-100"><div class="card-body">
            <h6 class="fw-bold mb-3">ប្រអប់ប្រកាស VAT (រៀល)</h6>
            <table class="table table-sm align-middle mb-0">
                <tbody>
                @foreach([
                    ['05 · ឥណទានពីខែមុន', $v['05']], ['06 · ទិញមិនមានឥណទាន', $v['06']], ['07 · ទិញក្នុងស្រុក (តម្លៃ)', $v['07']], ['08 · VAT ទិញក្នុងស្រុក', $v['08']],
                    ['09/10 · សេវាអេឡិចត្រូនិច (តម្លៃ / VAT)', $v['09'] . ' / ' . $v['10']], ['11/12 · នាំចូល (តម្លៃ / VAT)', $v['11'] . ' / ' . $v['12']],
                    ['13 · សរុបអាករលើធាតុចូល', $v['13']], ['14 · លក់មិនជាប់អាករ', $v['14']], ['15 · នាំចេញ ០%', $v['15']],
                    ['16 · លក់ជាប់អាករ ១០%', $v['16']], ['17 · អាករលើធាតុចេញ', $v['17']],
                    ['18 · អាករត្រូវបង់', $v['18']], ['20 · ឥណទានយកទៅមុខ', $v['20']],
                ] as [$label, $val])
                    <tr><td>{{ $label }}</td><td class="text-end {{ str_starts_with($label, '18') ? 'fw-bold' : '' }}">{{ is_numeric($val) ? number_format($val) : $val }}</td></tr>
                @endforeach
                </tbody>
            </table>
            @if(abs($v['check']) > 1)<div class="small text-danger mt-2">ផ្ទៀងផ្ទាត់ ១៧ ≠ ១០% × ១៦ ខុសគ្នា {{ number_format($v['check']) }}៛</div>@endif
        </div></div></div>
    </div>

    {{-- ===== Sale / Purchase preview ===== --}}
    <div class="row g-3 mb-4">
        <div class="col-xl-6"><div class="card h-100"><div class="card-body">
            <h6 class="fw-bold mb-3">កំណត់ត្រាលក់ <span class="badge text-bg-secondary">{{ count($sales['rows']) }}</span></h6>
            <div class="table-responsive"><table class="table table-sm align-middle mb-0">
                <thead><tr><th>លេខ</th><th>អតិថិជន</th><th>ប្រភេទ</th><th class="text-end">សរុប $</th><th></th></tr></thead>
                <tbody>
                @forelse($sales['rows'] as $x)
                    <tr><td>{{ $x['number'] }}</td><td>{{ $x['client'] }}</td><td><span class="badge text-bg-light border">{{ $x['type'] }}</span></td><td class="text-end">{{ number_format($x['O'], 2) }}</td>
                        <td class="text-end"><a href="{{ route('invoices.edit', $x['id']) }}" class="btn btn-sm btn-light"><i class="bi bi-pencil"></i></a></td></tr>
                @empty
                    <tr><td colspan="5" class="text-secondary text-center py-3">គ្មានវិក្កយបត្រ</td></tr>
                @endforelse
                </tbody>
                <tfoot><tr class="fw-bold"><td colspan="3">សរុប</td><td class="text-end">{{ number_format($sales['usd']['O'], 2) }}</td><td></td></tr></tfoot>
            </table></div>
        </div></div></div>

        <div class="col-xl-6"><div class="card h-100"><div class="card-body">
            <h6 class="fw-bold mb-3">កំណត់ត្រាទិញ <span class="badge text-bg-secondary">{{ count($pur['rows']) }}</span></h6>
            <div class="table-responsive"><table class="table table-sm align-middle mb-0">
                <thead><tr><th>ថ្ងៃ</th><th>អ្នកផ្គត់ផ្គង់</th><th>ប្រភេទ</th><th class="text-end">សរុប $</th><th></th></tr></thead>
                <tbody>
                @forelse($pur['rows'] as $x)
                    <tr><td>{{ $x['date']->format('d/m') }}</td><td>{{ $x['supplier'] }} @if($x['wht'])<span class="badge text-bg-warning">{{ $x['wht'] }}</span>@endif</td>
                        <td><span class="badge text-bg-light border">{{ $x['type'] }}</span></td><td class="text-end">{{ number_format($x['O'], 2) }}</td>
                        <td class="text-end"><a href="{{ route('expenses.edit', $x['id']) }}" class="btn btn-sm btn-light"><i class="bi bi-pencil"></i></a></td></tr>
                @empty
                    <tr><td colspan="5" class="text-secondary text-center py-3">គ្មានការចំណាយ</td></tr>
                @endforelse
                </tbody>
                <tfoot><tr class="fw-bold"><td colspan="3">សរុប</td><td class="text-end">{{ number_format($pur['usd']['O'], 2) }}</td><td></td></tr></tfoot>
            </table></div>
        </div></div></div>
    </div>

    {{-- ===== Payroll ===== --}}
    <div class="card" id="payroll"><div class="card-body">
        <div class="d-flex flex-wrap align-items-center gap-2 mb-3">
            <h6 class="fw-bold mb-0 me-auto"><i class="bi bi-people me-1"></i>ប្រាក់បៀវត្ស (TOS) និង Fringe Benefit</h6>
            @if(! count($pay['rows']))
                <form method="POST" action="{{ route('tax.payroll.copy', $month) }}">@csrf
                    <button class="btn btn-outline-primary btn-sm"><i class="bi bi-files me-1"></i>ចម្លងបុគ្គលិកពីខែមុន</button></form>
            @endif
            <button type="button" class="btn btn-outline-primary btn-sm" id="addEmp"><i class="bi bi-person-plus me-1"></i>បន្ថែមបុគ្គលិក</button>
        </div>

        <form method="POST" action="{{ route('tax.payroll', $month) }}">
            @csrf
            <div class="table-responsive">
                <table class="table table-sm align-middle" style="min-width:1250px">
                    <thead><tr>
                        <th>Code</th><th>ឈ្មោះ</th><th>សញ្ញាតិ</th><th>មុខងារ</th><th>ប្រាក់ខែ $</th><th title="ទុកទទេ = {{ number_format(config('invoice.tax.salary_deduction_khr')) }}៛ ÷ អត្រា">កាត់ $</th>
                        <th>Bonus $</th><th>អតីតភាព $</th><th>ប្រពន្ធ/ប្ដី</th><th>កូន</th><th>Fringe $</th><th>Fringe ពិពណ៌នា</th><th class="text-end">ពន្ធ ៛</th><th></th>
                    </tr></thead>
                    <tbody id="empBody"></tbody>
                    <tfoot><tr class="fw-bold"><td colspan="12">សរុប TOS</td><td class="text-end">{{ number_format($pay['totals']['tax_khr']) }}</td><td></td></tr></tfoot>
                </table>
            </div>
            <div class="text-end"><button class="btn btn-brand"><i class="bi bi-check2 me-1"></i>រក្សាទុកប្រាក់បៀវត្ស</button></div>
        </form>
    </div></div>
</main>
@endsection

@push('scripts')
<script>
(function () {
    const rows = @json($initialRows);
    const body = document.getElementById('empBody');
    let idx = 0;
    function esc(s) { return String(s == null ? '' : s).replace(/&/g, '&amp;').replace(/"/g, '&quot;').replace(/</g, '&lt;'); }
    function inp(i, name, val, type, extra) {
        return '<input name="rows[' + i + '][' + name + ']" type="' + (type || 'text') + '" value="' + esc(val) + '" class="form-control form-control-sm" ' + (extra || '') + '>';
    }
    function addRow(r) {
        const i = idx++;
        const tr = document.createElement('tr');
        tr.innerHTML =
            '<td style="width:80px"><input type="hidden" name="rows[' + i + '][id]" value="' + esc(r.id) + '">' + inp(i, 'code', r.code) + '</td>' +
            '<td style="min-width:150px">' + inp(i, 'name', r.name, 'text', 'required') + '</td>' +
            '<td style="width:90px">' + inp(i, 'nationality', r.nationality || 'Khmer') + '</td>' +
            '<td style="min-width:150px">' + inp(i, 'position', r.position) + '</td>' +
            '<td style="width:90px">' + inp(i, 'basic_salary', r.basic, 'number', 'step="0.01" min="0" required') + '</td>' +
            '<td style="width:80px">' + inp(i, 'deduction', r.custom_deduction, 'number', 'step="0.01" min="0" placeholder="' + esc(r.deduction == null ? '' : r.deduction) + '"') + '</td>' +
            '<td style="width:80px">' + inp(i, 'bonus', r.bonus || 0, 'number', 'step="0.01" min="0"') + '</td>' +
            '<td style="width:80px">' + inp(i, 'seniority', r.seniority || 0, 'number', 'step="0.01" min="0"') + '</td>' +
            '<td style="width:70px">' + inp(i, 'spouse', r.spouse || 0, 'number', 'min="0" max="1"') + '</td>' +
            '<td style="width:70px">' + inp(i, 'children', r.children || 0, 'number', 'min="0" max="20"') + '</td>' +
            '<td style="width:80px">' + inp(i, 'fringe_usd', r.fringe_usd || 0, 'number', 'step="0.01" min="0"') + '</td>' +
            '<td style="min-width:130px">' + inp(i, 'fringe_desc', r.fringe_desc) + '</td>' +
            '<td class="text-end text-nowrap">' + (r.tax_khr != null ? Number(r.tax_khr).toLocaleString('en-US') : '—') + '</td>' +
            '<td><button type="button" class="btn btn-sm btn-light text-danger js-del"><i class="bi bi-x-lg"></i></button></td>';
        body.appendChild(tr);
    }
    rows.forEach(addRow);
    document.getElementById('addEmp').addEventListener('click', function () { addRow({ nationality: 'Khmer' }); });
    body.addEventListener('click', function (e) {
        const b = e.target.closest('.js-del');
        if (b && confirm('លុបបុគ្គលិកនេះចេញពីខែនេះមែនទេ?')) { b.closest('tr').remove(); }
    });
})();
</script>
@endpush
