@extends('layouts.app')

@section('title', 'Import Excel')

@section('content')
<div class="container py-4" style="max-width: 720px">
    <div class="d-flex mb-3 gap-2">
        <a href="{{ route('tax.index', ['month' => $month]) }}" class="btn btn-light me-auto"><i class="bi bi-arrow-left me-1"></i>ត្រឡប់ក្រោយ</a>
        <button class="btn btn-outline-secondary" onclick="toggleTheme()"><i class="bi bi-circle-half"></i></button>
        @include('layouts._user-menu')
    </div>

    <div class="card"><div class="card-body p-4">
        <h5 class="fw-bold mb-1"><i class="bi bi-file-earmark-arrow-up me-2 text-primary"></i>Import Excel ប្រចាំខែ</h5>
        <div class="text-secondary mb-4">ខែគោលដៅ៖ <strong>{{ \Carbon\Carbon::createFromFormat('Y-m', $month)->format('F Y') }}</strong></div>

        @if($errors->any())<div class="alert alert-danger py-2">@foreach($errors->all() as $e)<div>{{ $e }}</div>@endforeach</div>@endif
        @unless($canImport)
            <div class="alert alert-warning">ត្រូវដំឡើង library ជាមុន៖ <code>composer require phpoffice/phpspreadsheet</code></div>
        @endunless

        <form method="POST" action="{{ route('tax.import.preview', $month) }}" enctype="multipart/form-data">
            @csrf
            <label class="form-label">ឯកសារ Monthly Tax (.xlsx)</label>
            <input type="file" name="file" accept=".xlsx,.xlsm" class="form-control mb-3" required>
            <button class="btn btn-brand w-100" @disabled(! $canImport)><i class="bi bi-eye me-1"></i>អាន និងមើលជាមុន</button>
        </form>

        <hr class="my-4">
        <div class="small text-secondary">
            <div class="fw-semibold mb-1">អ្វីដែលនឹងត្រូវអាន</div>
            <ul class="mb-2">
                <li>សន្លឹក <b>Sale</b> → វិក្កយបត្រ (ប្រភេទលក់ទាយពីជួរ H / I / J / L / M)</li>
                <li>សន្លឹក <b>Purchase</b> → ការចំណាយ (ប្រភេទទិញទាយពីជួរ G / H / I / K / M, WHT ពីជួរ Comment)</li>
                <li>សន្លឹក <b>TOS</b> និង <b>Fringe Benefit</b> → បុគ្គលិក និងអត្ថប្រយោជន៍បន្ថែម</li>
                <li>អត្រាប្តូរប្រាក់ពីក្បាលសន្លឹក</li>
            </ul>
            ទិន្នន័យ <b>មិនទាន់ត្រូវរក្សាទុក</b> រហូតដល់អ្នកពិនិត្យ ហើយចុចបញ្ជាក់នៅទំព័របន្ទាប់។
        </div>
    </div></div>
</div>
@endsection
