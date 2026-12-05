@extends('layouts.app')

@section('title', 'មើលជាមុន · Import')

@php
    $usd = fn ($n) => number_format($n, 2);
    $outside = fn ($d) => \Carbon\Carbon::parse($d)->lt($start) || \Carbon\Carbon::parse($d)->gt($end);
    $newSales = collect($data['sales'])->filter(fn ($r) => ! in_array(mb_strtolower(trim($r['client'])), $knownClients, true))->pluck('client')->unique()->values();
@endphp

@section('content')
<div class="container-xxl py-4">
    <div class="d-flex mb-3 gap-2 flex-wrap align-items-center">
        <a href="{{ route('tax.import', $month) }}" class="btn btn-light"><i class="bi bi-arrow-left me-1"></i>ផ្ទុកឯកសារផ្សេង</a>
        <h5 class="fw-bold mb-0 me-auto">មើលជាមុន · {{ $data['file'] }} → {{ \Carbon\Carbon::createFromFormat('Y-m', $month)->format('F Y') }}</h5>
        <button class="btn btn-outline-secondary" onclick="toggleTheme()"><i class="bi bi-circle-half"></i></button>
        @include('layouts._user-menu')
    </div>

    @if($data['warnings'])
        <div class="alert alert-warning">
            <div class="fw-semibold mb-1"><i class="bi bi-exclamation-triangle-fill me-1"></i>សូមពិនិត្យ ({{ count($data['warnings']) }})</div>
            @foreach($data['warnings'] as $w)<div class="small">{{ $w }}</div>@endforeach
        </div>
    @endif
    @if($newSales->isNotEmpty())
        <div class="alert alert-info small"><i class="bi bi-person-plus me-1"></i>អតិថិជនថ្មីដែលនឹងត្រូវបង្កើត៖ {{ $newSales->implode(', ') }}</div>
    @endif

    <form method="POST" action="{{ route('tax.import.commit', [$month, $token]) }}">
        @csrf

        {{-- ===== Sales ===== --}}
        <div class="card mb-3"><div class="card-body">
            <h6 class="fw-bold mb-3">វិក្កយបត្រលក់ <span class="badge text-bg-secondary">{{ count($data['sales']) }}</span></h6>
            <div class="table-responsive"><table class="table table-sm align-middle mb-0">
                <thead><tr><th></th><th>លេខ</th><th>កាលបរិច្ឆេទ</th><th>អតិថិជន</th><th>ប្រភេទលក់</th><th class="text-end">ទឹកប្រាក់</th><th class="text-end">VAT</th><th>Remark</th></tr></thead>
                <tbody>
                @forelse($data['sales'] as $i => $r)
                    @php $dup = in_array($r['number'], $existingInvoices, true); @endphp
                    <tr class="{{ $dup ? 'text-secondary' : '' }}">
                        <td><input type="checkbox" class="form-check-input" name="sales[{{ $i }}][include]" value="1" @checked(! $dup) @disabled($dup)></td>
                        <td>{{ $r['number'] }} @if($dup)<span class="badge text-bg-secondary">មានរួច</span>@endif</td>
                        <td style="width:150px"><input type="date" name="sales[{{ $i }}][date]" value="{{ $r['date'] }}" class="form-control form-control-sm {{ $outside($r['date']) ? 'is-invalid' : '' }}"></td>
                        <td>{{ $r['client'] }}</td>
                        <td style="min-width:230px"><select name="sales[{{ $i }}][type]" class="form-select form-select-sm">
                            @foreach(\App\Models\Invoice::SALE_TYPES as $k => $l)<option value="{{ $k }}" @selected($r['type'] === $k)>{{ $l }}</option>@endforeach
                        </select></td>
                        <td class="text-end">{{ $usd($r['subtotal']) }}</td><td class="text-end">{{ $usd($r['vat']) }}</td><td>{{ $r['remark'] }}</td>
                    </tr>
                @empty
                    <tr><td colspan="8" class="text-center text-secondary py-3">មិនមានទិន្នន័យ</td></tr>
                @endforelse
                </tbody>
            </table></div>
        </div></div>

        {{-- ===== Purchases ===== --}}
        <div class="card mb-3"><div class="card-body">
            <h6 class="fw-bold mb-3">ការចំណាយ / កំណត់ត្រាទិញ <span class="badge text-bg-secondary">{{ count($data['purchases']) }}</span></h6>
            <div class="table-responsive"><table class="table table-sm align-middle mb-0">
                <thead><tr><th></th><th>លេខ</th><th>កាលបរិច្ឆេទ</th><th>អ្នកផ្គត់ផ្គង់ / ការបរិយាយ</th><th>ប្រភេទទិញ</th><th>WHT</th><th class="text-end">សរុប</th><th class="text-end">VAT</th></tr></thead>
                <tbody>
                @forelse($data['purchases'] as $i => $r)
                    @php $dup = $dupPurchases[$i] ?? false; @endphp
                    <tr class="{{ $dup ? 'text-secondary' : '' }}">
                        <td><input type="checkbox" class="form-check-input" name="purchases[{{ $i }}][include]" value="1" @checked(! $dup) @disabled($dup)></td>
                        <td>{{ $r['number'] }} @if($dup)<span class="badge text-bg-secondary">មានរួច</span>@endif</td>
                        <td style="width:150px"><input type="date" name="purchases[{{ $i }}][date]" value="{{ $r['date'] }}" class="form-control form-control-sm {{ $outside($r['date']) ? 'is-invalid' : '' }}"></td>
                        <td>{{ $r['supplier'] }}<div class="small text-secondary">{{ $r['description'] }}</div></td>
                        <td style="min-width:230px"><select name="purchases[{{ $i }}][type]" class="form-select form-select-sm">
                            @foreach(\App\Models\Expense::PURCHASE_TYPES as $k => $l)<option value="{{ $k }}" @selected($r['type'] === $k)>{{ $l }}</option>@endforeach
                        </select></td>
                        <td>{{ $r['wht'] }}</td>
                        <td class="text-end">{{ $usd($r['amount']) }}</td><td class="text-end">{{ $usd($r['vat']) }}</td>
                    </tr>
                @empty
                    <tr><td colspan="8" class="text-center text-secondary py-3">មិនមានទិន្នន័យ</td></tr>
                @endforelse
                </tbody>
            </table></div>
        </div></div>

        {{-- ===== Payroll ===== --}}
        <div class="card mb-3"><div class="card-body">
            <h6 class="fw-bold mb-3">បុគ្គលិក (TOS) <span class="badge text-bg-secondary">{{ count($data['payroll']) }}</span>
                @if($data['fringe'])<span class="badge text-bg-info">Fringe {{ count($data['fringe']) }}</span>@endif</h6>
            @if($data['payroll'])
                <div class="table-responsive"><table class="table table-sm align-middle mb-3">
                    <thead><tr><th>Code</th><th>ឈ្មោះ</th><th>មុខងារ</th><th class="text-end">ប្រាក់ខែ $</th><th class="text-end">កាត់ $</th><th class="text-end">Bonus</th><th>ប្រពន្ធ/កូន</th></tr></thead>
                    <tbody>@foreach($data['payroll'] as $r)
                        <tr><td>{{ $r['code'] }}</td><td>{{ $r['name'] }}</td><td>{{ $r['position'] }}</td><td class="text-end">{{ $usd($r['basic']) }}</td>
                            <td class="text-end">{{ $usd($r['deduction']) }}</td><td class="text-end">{{ $usd($r['bonus']) }}</td><td>{{ $r['spouse'] }} / {{ $r['children'] }}</td></tr>
                    @endforeach</tbody>
                </table></div>
                <div class="form-check">
                    <input class="form-check-input" type="checkbox" name="payroll_include" value="1" id="pi" checked>
                    <label class="form-check-label" for="pi">នាំចូលបុគ្គលិកទៅខែនេះ <span class="text-danger small">(ជំនួសបុគ្គលិកដែលមានស្រាប់ក្នុងខែនេះ)</span></label>
                </div>
            @else
                <div class="text-secondary">មិនមានទិន្នន័យ</div>
            @endif
        </div></div>

        {{-- ===== Options ===== --}}
        <div class="card mb-4"><div class="card-body">
            <h6 class="fw-bold mb-3">ជម្រើស</h6>
            <div class="row g-3">
                <div class="col-md-6">
                    <div class="fw-semibold small mb-1">ស្ថានភាពវិក្កយបត្រដែលនាំចូល</div>
                    <div class="form-check form-check-inline"><input class="form-check-input" type="radio" name="status" value="Paid" id="sp" checked><label class="form-check-label" for="sp">បានបង់រួច</label></div>
                    <div class="form-check form-check-inline"><input class="form-check-input" type="radio" name="status" value="Unpaid" id="su"><label class="form-check-label" for="su">មិនទាន់បង់</label></div>
                    <div class="form-text">Excel ប្រចាំខែមិនមានព័ត៌មានទូទាត់ទេ។ «បានបង់រួច» ការពារកុំឱ្យ Dashboard បង្ហាញជាប្រាក់មិនទាន់ទទួល។</div>
                </div>
                <div class="col-md-6">
                    @if($data['rate'] || $data['prate'])
                        <div class="form-check"><input class="form-check-input" type="checkbox" name="apply_rates" value="1" id="ar" checked>
                            <label class="form-check-label" for="ar">ប្រើអត្រាប្តូរប្រាក់ពី Excel (VAT {{ $data['rate'] ?? '—' }} · TOS {{ $data['prate'] ?? '—' }})</label></div>
                        <input type="hidden" name="prate" value="{{ $data['prate'] }}">
                    @endif
                </div>
            </div>
        </div></div>

        <div class="text-end">
            <a href="{{ route('tax.index', ['month' => $month]) }}" class="btn btn-light me-2">បោះបង់</a>
            <button class="btn btn-brand px-4"><i class="bi bi-check2-circle me-1"></i>បញ្ជាក់ និងនាំចូល</button>
        </div>
    </form>
</div>
@endsection
