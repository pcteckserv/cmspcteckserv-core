<div class="dropdown">
    <button class="btn btn-outline-secondary btn-sm d-inline-flex align-items-center justify-content-center" type="button" id="cms-theme-menu" data-bs-toggle="dropdown" aria-expanded="false" aria-label="Tema da administração" title="Escolher tema">
        <svg aria-hidden="true" width="20" height="20" fill="none" viewBox="0 0 24 24"><rect x="3" y="4" width="18" height="13" rx="2" stroke="currentColor" stroke-width="1.5"/><path d="M12 17v4m-4 0h8" stroke="currentColor" stroke-width="1.5" stroke-linecap="round"/></svg>
    </button>
    <ul class="cms-theme-menu dropdown-menu dropdown-menu-end" aria-labelledby="cms-theme-menu">
        @foreach(['light'=>'Claro','dark'=>'Escuro','system'=>'Sistema'] as $value=>$label)
            <li><button class="dropdown-item" type="button" data-cms-theme-choice="{{ $value }}" aria-pressed="false">{{ $label }}</button></li>
        @endforeach
    </ul>
</div>
