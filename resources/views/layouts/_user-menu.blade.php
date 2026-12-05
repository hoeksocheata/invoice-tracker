@auth
<div class="dropdown no-print">
    <button class="btn btn-outline-secondary btn-sm dropdown-toggle d-flex align-items-center gap-1" data-bs-toggle="dropdown" aria-expanded="false">
        <i class="bi bi-person-circle"></i>
        <span class="d-none d-md-inline">{{ \Illuminate\Support\Str::limit(auth()->user()->name, 14) }}</span>
    </button>
    <ul class="dropdown-menu dropdown-menu-end">
        <li><h6 class="dropdown-header text-truncate" style="max-width:220px">{{ auth()->user()->email }}</h6></li>
        <li><hr class="dropdown-divider"></li>
        <li>
            <form method="POST" action="{{ route('logout') }}">
                @csrf
                <button type="submit" class="dropdown-item text-danger"><i class="bi bi-box-arrow-right me-2"></i>ចាកចេញ (Logout)</button>
            </form>
        </li>
    </ul>
</div>
@endauth
