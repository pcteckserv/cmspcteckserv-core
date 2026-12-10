<!doctype html>
<html lang="pt-PT">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <meta name="cms-upload-max-bytes" content="{{ (int)config('cms-core.media.max_size',24576)*1024 }}">
    <meta name="cms-upload-batch-bytes" content="{{ (int)config('cms-core.media.batch_max_size',245760)*1024 }}">
    <title>{{ $title ?? 'Administração' }}</title>
    @include('cms-core::admin.partials.theme-init')
    <link rel="icon" type="image/png" href="{{ app(\Pcteckserv\CmsCore\Support\SiteOptions::class)->siteIconUrl() }}">
    @vite([
        'vendor/pcteckserv/cms-core/resources/css/admin.scss',
        'vendor/pcteckserv/cms-core/resources/js/admin.js',
    ])
</head>
<body>
    <div class="admin-shell d-md-flex bg-light">
        <aside class="admin-sidebar text-white">
            <a class="cms-admin-brand" href="{{ route('admin.dashboard') }}" aria-label="PCTECKSERV">
                <img src="{{ asset('vendor/cms-core/images/logotipos-pcteckserv-texto.svg') }}" alt="PCTECKSERV">
            </a>
            <button class="btn btn-outline-light d-md-none w-100 my-3" type="button" data-admin-mobile-menu aria-controls="cms-admin-navigation" aria-expanded="false">Menu de administração ☰</button>
            <nav id="cms-admin-navigation" class="nav nav-pills flex-column" aria-label="Menu principal">
                <a @class(['nav-link', 'active' => request()->routeIs('admin.dashboard')]) aria-current="{{ request()->routeIs('admin.dashboard') ? 'page' : 'false' }}" href="{{ route('admin.dashboard') }}">Dashboard</a>
                @canany(['core.users.view', 'core.roles.view'])
                    @php($accessMenuOpen = request()->routeIs('admin.users.*') || request()->routeIs('admin.roles.*'))
                    <button
                        @class(['nav-link cms-sidebar-menu-toggle text-start', 'active' => $accessMenuOpen])
                        type="button"
                        data-bs-toggle="collapse"
                        data-bs-target="#cms-access-submenu"
                        aria-expanded="{{ $accessMenuOpen ? 'true' : 'false' }}"
                        aria-controls="cms-access-submenu"
                    >
                        Utilizadores
                    </button>
                    <div @class(['collapse cms-sidebar-submenu', 'show' => $accessMenuOpen]) id="cms-access-submenu">
                        @can('core.users.view')
                            <a @class(['nav-link', 'active' => request()->routeIs('admin.users.*')]) aria-current="{{ request()->routeIs('admin.users.*') ? 'page' : 'false' }}" href="{{ route('admin.users.index') }}">Lista</a>
                        @endcan
                        @can('core.roles.view')
                            <a @class(['nav-link', 'active' => request()->routeIs('admin.roles.*')]) aria-current="{{ request()->routeIs('admin.roles.*') ? 'page' : 'false' }}" href="{{ route('admin.roles.index') }}">Regras de acesso</a>
                        @endcan
                    </div>
                @endcanany
                @can('media.view')
                    <a @class(['nav-link', 'active' => request()->routeIs('admin.media.*')]) aria-current="{{ request()->routeIs('admin.media.*') ? 'page' : 'false' }}" href="{{ route('admin.media.index') }}">Media</a>
                @endcan
                @foreach (app(\Pcteckserv\CmsCore\Support\Navigation\AdminMenuRegistry::class)->visible() as $menuItem)
                    @if(!empty($menuItem['children']))
                    @php($pluginMenuOpen = request()->routeIs($menuItem['active']) || collect($menuItem['children'])->contains(fn($child) => request()->routeIs($child['active'])))
                    <button class="nav-link cms-sidebar-menu-toggle text-start {{ $pluginMenuOpen ? 'active' : '' }}" type="button" data-bs-toggle="collapse" data-bs-target="#plugin-menu-{{ $menuItem['key'] }}" aria-controls="plugin-menu-{{ $menuItem['key'] }}" aria-expanded="{{ $pluginMenuOpen ? 'true' : 'false' }}">{{ $menuItem['label'] }}</button>
                    <div id="plugin-menu-{{ $menuItem['key'] }}" class="collapse cms-sidebar-submenu {{ $pluginMenuOpen ? 'show' : '' }}">
                        @foreach($menuItem['children'] as $child)<a @class(['nav-link','active'=>request()->routeIs($child['active'])]) aria-current="{{ request()->routeIs($child['active']) ? 'page' : 'false' }}" href="{{ route($child['route']) }}">{{ $child['label'] }}</a>@endforeach
                    </div>
                    @else
                    <a @class(['nav-link', 'active' => request()->routeIs($menuItem['active'])]) aria-current="{{ request()->routeIs($menuItem['active']) ? 'page' : 'false' }}" href="{{ route($menuItem['route']) }}">{{ $menuItem['label'] }}</a>
                    @endif
                @endforeach
                @canany(['core.geography.view', 'core.site-options.view', 'footer.view-settings', 'seo.view', 'maintenance.view', 'core.smtp.view', 'core.email-theme.view', 'consent.view'])
                    @php($configMenuOpen = request()->routeIs('admin.geography.*') || request()->routeIs('admin.site-options.*') || request()->routeIs('admin.footer.*') || request()->routeIs('admin.seo.*') || request()->routeIs('admin.maintenance.*') || request()->routeIs('admin.smtp-settings.*') || request()->routeIs('admin.email-theme.*') || request()->routeIs('admin.consent.*'))
                    <button
                        @class(['nav-link cms-sidebar-menu-toggle text-start', 'active' => $configMenuOpen])
                        type="button"
                        data-bs-toggle="collapse"
                        data-bs-target="#cms-config-submenu"
                        aria-expanded="{{ $configMenuOpen ? 'true' : 'false' }}"
                        aria-controls="cms-config-submenu"
                    >
                        Configurações
                    </button>
                    <div @class(['collapse cms-sidebar-submenu', 'show' => $configMenuOpen]) id="cms-config-submenu">
                        @can('core.geography.view')
                            <a @class(['nav-link', 'active' => request()->routeIs('admin.geography.*')]) aria-current="{{ request()->routeIs('admin.geography.*') ? 'page' : 'false' }}" href="{{ route('admin.geography.index') }}">Países e regiões</a>
                        @endcan
                        @can('core.site-options.view')
                            <a @class(['nav-link', 'active' => request()->routeIs('admin.site-options.*')]) aria-current="{{ request()->routeIs('admin.site-options.*') ? 'page' : 'false' }}" href="{{ route('admin.site-options.edit') }}">Opções gerais</a>
                        @endcan
                        @can('footer.view-settings')
                            <a @class(['nav-link', 'active' => request()->routeIs('admin.footer.*')]) aria-current="{{ request()->routeIs('admin.footer.*') ? 'page' : 'false' }}" href="{{ route('admin.footer.edit') }}">Footer</a>
                        @endcan
                        @can('seo.view')
                            <a @class(['nav-link', 'active' => request()->routeIs('admin.seo.*')]) aria-current="{{ request()->routeIs('admin.seo.*') ? 'page' : 'false' }}" href="{{ route('admin.seo.dashboard') }}">SEO</a>
                        @endcan
                        @can('consent.view')
                            <a @class(['nav-link', 'active' => request()->routeIs('admin.consent.*')]) aria-current="{{ request()->routeIs('admin.consent.*') ? 'page' : 'false' }}" href="{{ route('admin.consent.dashboard') }}">Consentimentos</a>
                        @endcan
                        @can('maintenance.view')
                            @php($cmsMaintenanceActive = app(\Pcteckserv\CmsCore\Services\Maintenance\MaintenanceModeManager::class)->isActive())
                            <a @class(['nav-link d-flex align-items-center justify-content-between gap-2', 'active' => request()->routeIs('admin.maintenance.*')]) aria-current="{{ request()->routeIs('admin.maintenance.*') ? 'page' : 'false' }}" href="{{ route('admin.maintenance.edit') }}">
                                <span>Modo de Manutenção</span>
                                @if ($cmsMaintenanceActive)
                                    <span class="badge text-bg-warning">ATIVO</span>
                                @endif
                            </a>
                        @endcan
                        @can('core.smtp.view')
                            <a @class(['nav-link', 'active' => request()->routeIs('admin.smtp-settings.*')]) aria-current="{{ request()->routeIs('admin.smtp-settings.*') ? 'page' : 'false' }}" href="{{ route('admin.smtp-settings.edit') }}">SMTP</a>
                        @endcan
                        @can('core.email-theme.view')
                            <a @class(['nav-link', 'active' => request()->routeIs('admin.email-theme.*')]) aria-current="{{ request()->routeIs('admin.email-theme.*') ? 'page' : 'false' }}" href="{{ route('admin.email-theme.index') }}">Tema de email</a>
                        @endcan
                    </div>
                @endcanany
                @canany(['core.activity-logs.view', 'backups.view', 'queues.view', 'core.cronjobs.view', 'core.laravel-commands.view', 'updates.view', 'plugins.view'])
                    @php($systemMenuOpen = request()->routeIs('admin.activity-logs.*') || request()->routeIs('admin.backups.*') || request()->routeIs('admin.queues.*') || request()->routeIs('admin.cronjobs.*') || request()->routeIs('admin.laravel-commands.*') || request()->routeIs('admin.updates.*') || request()->routeIs('admin.plugins.*'))
                    <button
                        @class(['nav-link cms-sidebar-menu-toggle text-start', 'active' => $systemMenuOpen])
                        type="button"
                        data-bs-toggle="collapse"
                        data-bs-target="#cms-system-submenu"
                        aria-expanded="{{ $systemMenuOpen ? 'true' : 'false' }}"
                        aria-controls="cms-system-submenu"
                    >
                        Sistema
                    </button>
                    <div @class(['collapse cms-sidebar-submenu', 'show' => $systemMenuOpen]) id="cms-system-submenu">
                        @can('core.activity-logs.view')
                            <a @class(['nav-link', 'active' => request()->routeIs('admin.activity-logs.*')]) aria-current="{{ request()->routeIs('admin.activity-logs.*') ? 'page' : 'false' }}" href="{{ route('admin.activity-logs.index') }}">Logs de Atividade</a>
                        @endcan
                        @can('backups.view')
                            <a @class(['nav-link', 'active' => request()->routeIs('admin.backups.*')]) aria-current="{{ request()->routeIs('admin.backups.*') ? 'page' : 'false' }}" href="{{ route('admin.backups.index') }}">Backups</a>
                        @endcan
                        @can('queues.view')
                            <a @class(['nav-link', 'active' => request()->routeIs('admin.queues.*')]) aria-current="{{ request()->routeIs('admin.queues.*') ? 'page' : 'false' }}" href="{{ route('admin.queues.dashboard') }}">Tarefas</a>
                        @endcan
                        @can('core.cronjobs.view')
                            <a @class(['nav-link', 'active' => request()->routeIs('admin.cronjobs.*')]) href="{{ route('admin.cronjobs.index') }}">Cronjobs</a>
                        @endcan
                        @can('core.laravel-commands.view')
                            <a @class(['nav-link', 'active' => request()->routeIs('admin.laravel-commands.*')]) aria-current="{{ request()->routeIs('admin.laravel-commands.*') ? 'page' : 'false' }}" href="{{ route('admin.laravel-commands.index') }}">Comandos Laravel</a>
                        @endcan
                        @can('updates.view')
                            <a @class(['nav-link', 'active' => request()->routeIs('admin.updates.*')]) aria-current="{{ request()->routeIs('admin.updates.*') ? 'page' : 'false' }}" href="{{ route('admin.updates.index') }}">Atualizações</a>
                        @endcan
                        @can('plugins.view')
                            <a @class(['nav-link', 'active' => request()->routeIs('admin.plugins.*')]) aria-current="{{ request()->routeIs('admin.plugins.*') ? 'page' : 'false' }}" href="{{ route('admin.plugins.index') }}">Plugins</a>
                        @endcan
                        @if (auth()->user()?->isCmsSuperAdmin() && \Illuminate\Support\Facades\Route::has('deploy.compile'))
                            <a class="nav-link d-flex align-items-center gap-2" href="{{ route('deploy.compile') }}" title="Compilar o site">
                                @include('cms-core::components.icons.compile')
                                <span>Compilar</span>
                            </a>
                        @endif
                    </div>
                @endcanany
            </nav>
        </aside>

        <div class="admin-content flex-grow-1">
            <header class="bg-white border-bottom">
                <div class="container-fluid py-3 d-flex justify-content-between align-items-center gap-3">
                    <div class="cms-admin-user">
                        <span class="text-secondary small">Utilizador</span>
                        <div class="fw-semibold">{{ auth()->user()->name }}</div>
                    </div>

                    <div class="cms-admin-tools d-flex align-items-center gap-2">
                        @php($publicSiteUrl = app(\Pcteckserv\CmsCore\Support\SiteOptions::class)->get('site_url', config('app.url')))
                        @if (is_string($publicSiteUrl) && in_array(strtolower((string) parse_url($publicSiteUrl, PHP_URL_SCHEME)), ['http', 'https'], true))
                            <a class="btn btn-outline-secondary btn-sm" href="{{ $publicSiteUrl }}" target="_blank" rel="noopener noreferrer" title="Abrir o site público num novo separador">
                                Ver site
                            </a>
                        @endif

                        @include('cms-core::admin.partials.help-widget')
                        @include('cms-core::admin.partials.theme-menu')

                        <div class="dropdown">
                            <button class="btn btn-outline-secondary btn-sm d-inline-flex align-items-center justify-content-center" type="button" id="cms-profile-menu" data-bs-toggle="dropdown" aria-expanded="false" aria-label="Menu de perfil" title="Menu de perfil">
                                <svg aria-hidden="true" width="20" height="20" fill="none" viewBox="0 0 24 24" xmlns="http://www.w3.org/2000/svg">
                                    <circle cx="12" cy="8" r="4" stroke="currentColor" stroke-width="1.5"/>
                                    <path d="M4 21v-2a8 8 0 0 1 16 0v2" stroke="currentColor" stroke-width="1.5" stroke-linecap="round"/>
                                </svg>
                            </button>
                            <ul class="dropdown-menu dropdown-menu-end" aria-labelledby="cms-profile-menu">
                                <li><a class="dropdown-item" href="{{ route('admin.profile.edit') }}">Os meus dados</a></li>
                                <li><hr class="dropdown-divider"></li>
                                <li>
                                    <form method="POST" action="{{ route('logout') }}">
                                        @csrf
                                        <button class="dropdown-item" type="submit">Terminar sessão</button>
                                    </form>
                                </li>
                            </ul>
                        </div>
                    </div>
                </div>
            </header>

            <main class="container-fluid py-4">
                @yield('content')
            </main>
        </div>
    </div>
    @include('cms-core::admin.partials.media-preview-modal')
    @include('cms-core::admin.partials.media-picker-modal')
    @stack('cms-icon-picker-modal')
</body>
</html>
