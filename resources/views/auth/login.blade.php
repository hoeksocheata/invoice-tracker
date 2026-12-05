@extends('layouts.app')

@section('title', 'ចូលប្រើប្រាស់ · ' . config('invoice.company_name'))

@section('content')
<div class="min-vh-100 d-flex align-items-center justify-content-center p-3">
    <div class="card" style="width:100%;max-width:400px">
        <div class="card-body p-4 p-md-5">
            <div class="text-center mb-4">
                <div class="brand-badge mx-auto mb-3" style="width:52px;height:52px;font-size:1.5rem"><i class="bi bi-graph-up-arrow"></i></div>
                <h4 class="fw-bold mb-1">{{ config('invoice.company_name') }}</h4>
                <div class="text-secondary small">សូមចូលដើម្បីបន្ត</div>
            </div>

            <form method="POST" action="{{ route('login.post') }}">
                @csrf
                <div class="mb-3">
                    <label class="form-label">អ៊ីមែល</label>
                    <input type="email" name="email" value="{{ old('email') }}" class="form-control @error('email') is-invalid @enderror" required autofocus>
                    @error('email')<div class="invalid-feedback">{{ $message }}</div>@enderror
                </div>
                <div class="mb-3">
                    <label class="form-label">ពាក្យសម្ងាត់</label>
                    <input type="password" name="password" class="form-control" required>
                </div>
                <div class="form-check mb-4">
                    <input class="form-check-input" type="checkbox" name="remember" id="remember">
                    <label class="form-check-label" for="remember">ចងចាំខ្ញុំ</label>
                </div>
                <button class="btn btn-brand w-100 py-2">ចូលប្រើប្រាស់</button>
            </form>
        </div>
    </div>
</div>
@endsection
