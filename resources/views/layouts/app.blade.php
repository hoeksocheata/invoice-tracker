<!DOCTYPE html>
<html lang="km" data-bs-theme="light">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>@yield('title', config('invoice.company_name') . ' · Financial Tracker')</title>

    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&family=Noto+Sans+Khmer:wght@400;500;600;700&display=swap" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">

    <script>
        document.documentElement.setAttribute('data-bs-theme', localStorage.getItem('theme') || 'light');
    </script>

    <style>
        :root { --radius: 16px; --brand: #4f46e5; }
        body { font-family: 'Inter', 'Noto Sans Khmer', system-ui, sans-serif; background: var(--bs-tertiary-bg); }
        .app-nav { background: var(--bs-body-bg); border-bottom: 1px solid var(--bs-border-color); position: sticky; top: 0; z-index: 1030; }
        .brand-badge { width: 38px; height: 38px; border-radius: 11px; display: grid; place-items: center; color: #fff;
                       background: linear-gradient(135deg, #6366f1, #4338ca); font-size: 1.15rem; }
        .card { border: 0; border-radius: var(--radius); box-shadow: 0 1px 2px rgba(16,24,40,.05), 0 6px 20px rgba(16,24,40,.04); }
        [data-bs-theme=dark] .card { box-shadow: none; border: 1px solid var(--bs-border-color); }
        .stat-card .stat-icon { width: 42px; height: 42px; border-radius: 12px; display: grid; place-items: center; font-size: 1.2rem; }
        .stat-card .stat-value { font-size: 1.45rem; font-weight: 700; letter-spacing: -.02em; }
        .stat-card .stat-label { font-size: .8rem; color: var(--bs-secondary-color); }
        .nav-pills .nav-link { border-radius: 10px; color: var(--bs-body-color); font-weight: 500; }
        .nav-pills .nav-link.active { background: var(--brand); color: #fff; }
        .table > :not(caption) > * > * { padding: .85rem .9rem; }
        .table thead th { font-size: .75rem; text-transform: uppercase; letter-spacing: .04em; color: var(--bs-secondary-color); font-weight: 600; border-bottom-width: 1px; }
        .badge-soft { font-weight: 600; padding: .4em .7em; border-radius: 999px; }
        .badge-soft.paid    { background: rgba(25,135,84,.14);  color: #198754; }
        .badge-soft.unpaid  { background: rgba(255,193,7,.20);  color: #b58100; }
        .badge-soft.overdue { background: rgba(220,53,69,.14);  color: #dc3545; }
        .form-control, .form-select { border-radius: 10px; }
        .btn { border-radius: 10px; font-weight: 500; }
        .btn-brand { background: var(--brand); color: #fff; border: 0; }
        .btn-brand:hover { background: #4338ca; color: #fff; }
        .modal-content { border-radius: var(--radius); border: 0; }
        .item-row { background: var(--bs-tertiary-bg); border-radius: 12px; padding: .75rem; }
        .empty-state { padding: 2.5rem 1rem; text-align: center; color: var(--bs-secondary-color); }
        .empty-state i { font-size: 2.2rem; opacity: .5; }
        @media print {
            .no-print { display: none !important; }
            body { background: #fff; }
            .card { box-shadow: none !important; border: 0 !important; }
        }
    </style>
    @stack('head')
</head>
<body>
    @yield('content')

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        function toggleTheme() {
            const next = document.documentElement.getAttribute('data-bs-theme') === 'dark' ? 'light' : 'dark';
            document.documentElement.setAttribute('data-bs-theme', next);
            localStorage.setItem('theme', next);
            document.dispatchEvent(new Event('themechange'));
        }
    </script>
    @stack('scripts')
</body>
</html>
