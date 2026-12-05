@extends('layouts.app')

@section('title', 'កែប្រែការចំណាយ')

@section('content')
<div class="container py-4" style="max-width: 760px">
    <div class="d-flex mb-3 gap-2">
        <a href="{{ route('tax.index', ['month' => $expense->expense_date->format('Y-m')]) }}" class="btn btn-light me-auto"><i class="bi bi-arrow-left me-1"></i>បោះបង់</a>
        <button class="btn btn-outline-secondary" onclick="toggleTheme()"><i class="bi bi-circle-half"></i></button>
        @include('layouts._user-menu')
    </div>
    <form method="POST" action="{{ route('expenses.update', $expense) }}" class="card">
        @csrf @method('PUT')
        <div class="card-body p-4">
            <h5 class="fw-bold mb-4"><i class="bi bi-pencil me-2 text-danger"></i>កែប្រែការចំណាយ</h5>
            @if($errors->any())<div class="alert alert-danger py-2">@foreach($errors->all() as $e)<div>{{ $e }}</div>@endforeach</div>@endif
            @include('expenses._fields', ['expense' => $expense, 'categories' => $categories])
        </div>
        <div class="card-footer bg-transparent border-0 text-end pb-4 px-4">
            <button class="btn btn-danger px-4">រក្សាទុកការកែប្រែ</button>
        </div>
    </form>
</div>
@endsection
