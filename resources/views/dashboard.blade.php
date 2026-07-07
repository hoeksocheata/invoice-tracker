<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Invoice & Expense Dashboard</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
</head>
<body class="bg-light">
    <div class="container py-5">
        <h2 class="fw-bold mb-4">📊 Beta & Partners - Financial Tracker</h2>
        
        @if(session('success'))
            <div class="alert alert-success alert-dismissible fade show" role="alert">
                ✨ {{ session('success') }}
            </div>
        @endif

        <div class="row g-3 mb-5">
            <div class="col-md-4">
                <div class="card bg-primary text-white p-4 border-0 shadow-sm">
                    <h6>Total Invoiced (ចំណូលសរុប)</h6>
                    <h3>${{ number_format($totalInvoiced, 2) }}</h3>
                </div>
            </div>
            <div class="col-md-4">
                <div class="card bg-danger text-white p-4 border-0 shadow-sm">
                    <h6>Total Expenses (ចំណាយសរុប)</h6>
                    <h3>${{ number_format($totalExpenses, 2) }}</h3>
                </div>
            </div>
            <div class="col-md-4">
                <div class="card bg-warning text-dark p-4 border-0 shadow-sm">
                    <h6>Estimated VAT 10% (ត្រូវប្រកាសពន្ធ)</h6>
                    <h3>${{ number_format($totalVat, 2) }}</h3>
                </div>
            </div>
        </div>

        <div class="row g-4 mt-2">
            <div class="col-md-6">
                <div class="card p-4 shadow-sm border-0">
                    <h5 class="fw-bold text-danger mb-3">➕ បញ្ចូលការចំណាយថ្មី (Expenses)</h5>
                    <form action="{{ route('expenses.store') }}" method="POST">
                        @csrf
                        <div class="mb-3">
                            <label class="form-label">ចំណងជើងការចំណាយ</label>
                            <input type="text" name="title" class="form-control" placeholder="ឧ. ថ្លៃជួលការិយាល័យ Beta" required>
                        </div>
                        <div class="row">
                            <div class="col-md-6 mb-3">
                                <label class="form-label">ប្រភេទ</label>
                                <select name="category" class="form-select">
                                    <option value="Rent">Rent (ថ្លៃជួល)</option>
                                    <option value="Utilities">Utilities (ទឹកភ្លើង)</option>
                                    <option value="Salary">Salary (ប្រាក់ខែ)</option>
                                    <option value="Others">Others</option>
                                </select>
                            </div>
                            <div class="col-md-6 mb-3">
                                <label class="form-label">ទឹកប្រាក់ ($)</label>
                                <input type="number" name="amount" step="0.01" class="form-control" required>
                            </div>
                        </div>
                        <button type="submit" class="btn btn-danger w-100 fw-bold">កត់ត្រាការចំណាយ</button>
                    </form>
                </div>
            </div>

            <div class="col-md-6">
                <div class="card p-4 shadow-sm border-0">
                    <h5 class="fw-bold text-primary mb-3">➕ ចេញវិក្កយបត្រថ្មី (Invoices)</h5>
                    <form action="{{ route('invoices.store') }}" method="POST">
                        @csrf
                        <div class="mb-3">
                            <label class="form-label">ជ្រើសរើសក្រុមហ៊ុន Client</label>
                            <select name="client_id" class="form-select" required>
                                <option value="">-- ជ្រើសរើសក្រុមហ៊ុន --</option>
                                @foreach($clients ?? [] as $client)
                                    <option value="{{ $client->id }}">{{ $client->name }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="row">
                            <div class="col-6 mb-3">
                                <label class="form-label">ថ្ងៃចេញ</label>
                                <input type="date" name="issue_date" class="form-control" required>
                            </div>
                            <div class="col-6 mb-3">
                                <label class="form-label">ថ្ងៃកំណត់បង់</label>
                                <input type="date" name="due_date" class="form-control" required>
                            </div>
                        </div>
                        
                        <div class="border p-2 rounded mb-3 bg-light">
                            <label class="form-label fw-bold text-secondary">សេវាកម្ម/ទំនិញ</label>
                            <input type="text" name="items[0][description]" class="form-control mb-2" placeholder="ឧ. សេវាកម្មរៀបចំ Monthly Tax" required>
                            <div class="row">
                                <div class="col-6">
                                    <input type="number" name="items[0][quantity]" class="form-control" placeholder="ចំនួន" required>
                                </div>
                                <div class="col-6">
                                    <input type="number" name="items[0][unit_price]" step="0.01" class="form-control" placeholder="តម្លៃរាយ ($)" required>
                                </div>
                            </div>
                        </div>

                        <button type="submit" class="btn btn-primary w-100 fw-bold">ចេញវិក្កយបត្រ (គិតពន្ធ 10% ស្វ័យប្រវត្តិ)</button>
                    </form>
                </div>
            </div>
        </div>

        <div class="row mt-5">
            <div class="col-12">
                <div class="card p-4 shadow-sm border-0">
                    <h5 class="fw-bold text-dark mb-3">📄 វិក្កយបត្រដែលបានចេញរួច (Recent Invoices)</h5>
                    <div class="table-responsive">
                        <table class="table table-hover">
                            <thead class="table-dark">
                                <tr>
                                    <th>លេខវិក្កយបត្រ</th>
                                    <th>ក្រុមហ៊ុនអតិថិជន</th>
                                    <th>ថ្ងៃចេញ</th>
                                    <th>ទឹកប្រាក់ដើម</th>
                                    <th>ប្រាក់ពន្ធ (10%)</th>
                                    <th>សរុបរួម</th>
                                </tr>
                            </thead>
                            <tbody>
                                @forelse($invoices ?? [] as $inv)
                                    <tr>
                                        <td class="fw-bold text-primary">{{ $inv->invoice_number }}</td>
                                        <td>{{ $inv->client->name }}</td>
                                        <td>{{ $inv->issue_date }}</td>
                                        <td>${{ number_format($inv->subtotal, 2) }}</td>
                                        <td class="text-warning">${{ number_format($inv->vat_amount, 2) }}</td>
                                        <td class="fw-bold text-success">${{ number_format($inv->total_amount, 2) }}</td>
                                    </tr>
                                @empty
                                    <tr>
                                        <td colspan="6" class="text-center text-muted">មិនទាន់មានទិន្នន័យវិក្កយបត្រនៅឡើយទេ។</td>
                                    </tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>

    </div>
</body>
</html>