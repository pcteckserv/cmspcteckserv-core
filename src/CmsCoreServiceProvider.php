<?php

namespace Pcteckserv\CmsCore;

use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Contracts\Http\Kernel;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;
use Pcteckserv\CmsCore\ActivityLog\ActivityLogger;
use Pcteckserv\CmsCore\ActivityLog\Contracts\ActivityLoggerContract;
use Pcteckserv\CmsCore\Consent\ConsentManager;
use Pcteckserv\CmsCore\Consent\Contracts\ConsentManagerContract;
use Pcteckserv\CmsCore\Console\BackupStatusCommand;
use Pcteckserv\CmsCore\Console\CheckUpdatesCommand;
use Pcteckserv\CmsCore\Console\CleanupBackupsCommand;
use Pcteckserv\CmsCore\Console\ConsentKnowledgeCommand;
use Pcteckserv\CmsCore\Console\ConsentScanCommand;
use Pcteckserv\CmsCore\Console\ConsentStatusCommand;
use Pcteckserv\CmsCore\Console\CreateBackupCommand;
use Pcteckserv\CmsCore\Console\DisablePluginCommand;
use Pcteckserv\CmsCore\Console\EnablePluginCommand;
use Pcteckserv\CmsCore\Console\MaintenanceOffCommand;
use Pcteckserv\CmsCore\Console\MaintenanceOnCommand;
use Pcteckserv\CmsCore\Console\MaintenanceStatusCommand;
use Pcteckserv\CmsCore\Console\OptimizeMediaCommand;
use Pcteckserv\CmsCore\Console\PruneActivityLogsCommand;
use Pcteckserv\CmsCore\Console\PruneTechnicalLogsCommand;
use Pcteckserv\CmsCore\Console\RunDueBackupsCommand;
use Pcteckserv\CmsCore\Console\SyncPermissionsCommand;
use Pcteckserv\CmsCore\Console\SyncPluginsCommand;
use Pcteckserv\CmsCore\Console\SyncVersionsCommand;
use Pcteckserv\CmsCore\Contracts\CmsAccessUser;
use Pcteckserv\CmsCore\Contracts\MediaUrlGenerator;
use Pcteckserv\CmsCore\Geography\CountryCatalog;
use Pcteckserv\CmsCore\Http\Middleware\EnsureAdminTwoFactorVerified;
use Pcteckserv\CmsCore\Http\Middleware\HandleCmsMaintenanceMode;
use Pcteckserv\CmsCore\Http\Middleware\InjectAdminShortcut;
use Pcteckserv\CmsCore\Http\Middleware\InjectConsentManager;
use Pcteckserv\CmsCore\Plugins\PluginCatalog;
use Pcteckserv\CmsCore\Plugins\PluginManager;
use Pcteckserv\CmsCore\Seo\Http\Middleware\HandleSeoRedirects;
use Pcteckserv\CmsCore\Seo\Http\Middleware\TrackSeoNotFound;
use Pcteckserv\CmsCore\Seo\Rules\MissingAltRule;
use Pcteckserv\CmsCore\Seo\Rules\MissingCanonicalRule;
use Pcteckserv\CmsCore\Seo\Rules\MissingDescriptionRule;
use Pcteckserv\CmsCore\Seo\Rules\MissingTitleRule;
use Pcteckserv\CmsCore\Seo\Rules\MultipleH1Rule;
use Pcteckserv\CmsCore\Seo\Schema\OrganizationSchemaProvider;
use Pcteckserv\CmsCore\Seo\Schema\WebPageSchemaProvider;
use Pcteckserv\CmsCore\Seo\Schema\WebSiteSchemaProvider;
use Pcteckserv\CmsCore\Seo\Support\SeoRegistry;
use Pcteckserv\CmsCore\Services\Auth\PendingTwoFactorLogin;
use Pcteckserv\CmsCore\Services\Maintenance\MaintenanceModeManager;
use Pcteckserv\CmsCore\Services\Maintenance\MaintenanceTemplateRegistry;
use Pcteckserv\CmsCore\Services\Media\StorageMediaUrlGenerator;
use Pcteckserv\CmsCore\Services\UserModelResolver;
use Pcteckserv\CmsCore\Support\Navigation\AdminMenuRegistry;
use Pcteckserv\CmsCore\Support\Permissions\PermissionRegistry;
use Pcteckserv\CmsCore\Support\SiteOptions;
use Pcteckserv\CmsCore\View\Components\CmsFooter;
use Pcteckserv\CmsCore\View\Components\CmsIconPicker;
use Pcteckserv\CmsCore\View\Components\CmsMediaPicker;
use Pcteckserv\CmsCore\View\Components\CmsSeo;
use Pcteckserv\CmsCore\View\Components\CmsSeoEditor;

class CmsCoreServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__.'/../config/cms-core.php', 'cms-core');
        $this->mergeConfigFrom(__DIR__.'/../config/cms-backups.php', 'cms-backups');
        $this->mergeConfigFrom(__DIR__.'/../config/cms-plugins.php', 'cms-plugins');
        $this->mergeConfigFrom(__DIR__.'/../config/cms-cron.php', 'cms-cron');
        $this->app->singleton(\Pcteckserv\CmsCore\Services\Cron\CronRegistry::class);
        $this->app->scoped(CountryCatalog::class);
        $this->app->singleton(PermissionRegistry::class);
        $this->app->singleton(AdminMenuRegistry::class);
        $this->app->singleton(SeoRegistry::class);
        $this->app->singleton(PluginCatalog::class);
        $this->app->singleton(PluginManager::class);
        $this->app->alias(SeoRegistry::class, 'cms.seo.registry');
        $this->app->singleton(ConsentManagerContract::class, ConsentManager::class);
        $this->app->singleton(MaintenanceTemplateRegistry::class);
        $this->app->singleton(ActivityLoggerContract::class, ActivityLogger::class);
        $this->app->bind(MediaUrlGenerator::class, StorageMediaUrlGenerator::class);
    }

    public function boot(): void
    {
        $this->registerAuthenticationRateLimiters();
        RateLimiter::for('cms-email-theme-test', fn (Request $request) => Limit::perMinute(5)
            ->by('email-theme-test:'.$request->user()?->getAuthIdentifier())
            ->response(fn ($request, $headers) => response('Aguarde um minuto antes de enviar outro email de teste.', 429, $headers)->header('Content-Type', 'text/plain; charset=UTF-8')));
        $this->loadRoutesFrom(__DIR__.'/../routes/web.php');
        $this->loadViewsFrom(__DIR__.'/../resources/views', 'cms-core');
        $this->loadMigrationsFrom(__DIR__.'/../database/migrations');
        Blade::anonymousComponentPath(__DIR__.'/../resources/views/components', 'cms');
        Blade::component(CmsFooter::class, 'cms-footer');
        Blade::component(CmsMediaPicker::class, 'cms-media-picker');
        Blade::component(CmsIconPicker::class, 'cms-icon-picker');
        Blade::component(CmsSeo::class, 'cms-seo');
        Blade::component(CmsSeoEditor::class, 'cms-seo-editor');
        $this->callAfterResolving(Kernel::class, function (Kernel $kernel): void {
            $kernel->appendMiddlewareToGroup('web', EnsureAdminTwoFactorVerified::class);
            $kernel->appendMiddlewareToGroup('web', HandleCmsMaintenanceMode::class);
            $kernel->appendMiddlewareToGroup('web', InjectConsentManager::class);
            $kernel->appendMiddlewareToGroup('web', InjectAdminShortcut::class);
            $kernel->appendMiddlewareToGroup('web', HandleSeoRedirects::class);
            $kernel->appendMiddlewareToGroup('web', TrackSeoNotFound::class);
        });

        $this->publishes([
            __DIR__.'/../config/cms-core.php' => config_path('cms-core.php'),
        ], 'cms-core-config');

        $this->publishes([
            __DIR__.'/../config/cms-backups.php' => config_path('cms-backups.php'),
        ], 'cms-backups-config');

        $this->publishes([
            __DIR__.'/../config/cms-plugins.php' => config_path('cms-plugins.php'),
        ], 'cms-plugins-config');

        $this->publishes([
            __DIR__.'/../resources/views' => resource_path('views/vendor/cms-core'),
        ], 'cms-core-views');
        $this->publishes([
            __DIR__.'/../resources/views/emails' => resource_path('views/vendor/cms-core/emails'),
        ], 'cms-core-email-theme');

        $this->publishes([
            __DIR__.'/../resources/images' => public_path('vendor/cms-core/images'),
        ], 'cms-core-assets');

        $this->app->make(SiteOptions::class)->applyMailConfig();
        Route::bind('user', fn ($value) => app(UserModelResolver::class)->className()::query()->findOrFail($value));
        $this->registerCorePermissions();
        $this->registerGates();
        $this->registerBackupRateLimiters();
        $this->registerMediaRateLimiters();
        $this->registerMaintenanceRateLimiters();
        $this->registerSeoExtensions();

        if ($this->app->runningInConsole()) {
            $this->commands([
                BackupStatusCommand::class,
                CheckUpdatesCommand::class,
                CleanupBackupsCommand::class,
                ConsentKnowledgeCommand::class,
                ConsentScanCommand::class,
                ConsentStatusCommand::class,
                CreateBackupCommand::class,
                DisablePluginCommand::class,
                EnablePluginCommand::class,
                MaintenanceOffCommand::class,
                MaintenanceOnCommand::class,
                MaintenanceStatusCommand::class,
                OptimizeMediaCommand::class,
                PruneActivityLogsCommand::class,
                PruneTechnicalLogsCommand::class,
                RunDueBackupsCommand::class,
                \Pcteckserv\CmsCore\Console\ProcessCronQueueCommand::class,
                SyncPluginsCommand::class,
                SyncPermissionsCommand::class,
                SyncVersionsCommand::class,
            ]);

        }

        $this->callAfterResolving(\Illuminate\Console\Scheduling\Schedule::class, function ($schedule): void {
            $schedule->command('cms:backup:run-due')->everyMinute()->withoutOverlapping();
            $schedule->command('cms:backup:cleanup')->dailyAt('03:30')->withoutOverlapping();
            $schedule->command('cms:logs:prune')->hourly()->withoutOverlapping(60);
            $schedule->command('cms-core:activity-logs:prune')->dailyAt('03:45')
                ->timezone(config('cms-core.admin_timezone', 'Europe/Lisbon'))->withoutOverlapping();
            $schedule->call(fn () => app(MaintenanceModeManager::class)->applySchedule())
                ->name('cms-maintenance-schedule')
                ->everyMinute()
                ->withoutOverlapping();
        });
        $this->app->booted(function (): void {
            $schedule = $this->app->make(\Illuminate\Console\Scheduling\Schedule::class);
            $schedule->command('cms:queue:process')->everyMinute()->withoutOverlapping(120)->runInBackground();
            $registry = $this->app->make(\Pcteckserv\CmsCore\Services\Cron\CronRegistry::class);
            $registry->adopt($schedule);
        });
        \Illuminate\Support\Facades\Event::listen(\Illuminate\Console\Events\CommandStarting::class, function ($event): void {
            if (in_array($event->command, ['schedule:run', 'schedule:finish'], true)) {
                $registry = app(\Pcteckserv\CmsCore\Services\Cron\CronRegistry::class);
                $registry->adopt(app(\Illuminate\Console\Scheduling\Schedule::class));
                if ($event->command === 'schedule:run') {
                    $registry->heartbeat();
                }
            }
        });
        \Illuminate\Support\Facades\Event::listen(\Illuminate\Console\Events\ScheduledTaskFailed::class, function ($event): void {
            app(\Pcteckserv\CmsCore\Services\Cron\CronRegistry::class)->failed($event->task);
        });
    }

    private function registerCorePermissions(): void
    {
        $this->app->make(PermissionRegistry::class)->register([
            'core.users.view' => ['label' => 'Ver utilizadores', 'group' => 'Utilizadores'],
            'core.users.create' => ['label' => 'Criar utilizadores', 'group' => 'Utilizadores'],
            'core.users.update' => ['label' => 'Editar utilizadores', 'group' => 'Utilizadores'],
            'core.users.delete' => ['label' => 'Desativar utilizadores', 'group' => 'Utilizadores'],
            'core.users.manage_roles' => ['label' => 'Gerir roles de utilizadores', 'group' => 'Utilizadores'],
            'core.roles.view' => ['label' => 'Ver roles', 'group' => 'Roles'],
            'core.roles.create' => ['label' => 'Criar roles', 'group' => 'Roles'],
            'core.roles.update' => ['label' => 'Editar roles', 'group' => 'Roles'],
            'core.roles.delete' => ['label' => 'Eliminar roles', 'group' => 'Roles'],
            'core.geography.view' => ['label' => 'Consultar países e regiões', 'group' => 'Países e regiões'],
            'core.geography.update' => ['label' => 'Importar e editar países e regiões', 'group' => 'Países e regiões'],
            'core.site-options.view' => ['label' => 'Ver opções gerais', 'group' => 'Opções gerais'],
            'core.site-options.update' => ['label' => 'Editar opções gerais', 'group' => 'Opções gerais'],
            'core.smtp.view' => ['label' => 'Ver configuração SMTP', 'group' => 'SMTP'],
            'core.smtp.update' => ['label' => 'Editar configuração SMTP', 'group' => 'SMTP'],
            'core.smtp.test' => ['label' => 'Enviar teste SMTP', 'group' => 'SMTP'],
            'core.email-theme.view' => ['label' => 'Consultar tema de email', 'group' => 'Tema de email'],
            'core.email-theme.test' => ['label' => 'Enviar teste do tema de email', 'group' => 'Tema de email'],
            'core.laravel-commands.view' => ['label' => 'Ver comandos Laravel', 'group' => 'Comandos Laravel'],
            'core.laravel-commands.run' => ['label' => 'Executar comandos Laravel', 'group' => 'Comandos Laravel'],
            'footer.view-settings' => ['label' => 'Ver configuração do footer', 'group' => 'Footer'],
            'footer.update-settings' => ['label' => 'Editar configuração do footer', 'group' => 'Footer'],
            'backups.view' => ['label' => 'Ver backups', 'group' => 'Backups'],
            'backups.configure' => ['label' => 'Configurar backups', 'group' => 'Backups'],
            'backups.run' => ['label' => 'Executar backups', 'group' => 'Backups'],
            'backups.download' => ['label' => 'Descarregar backups', 'group' => 'Backups'],
            'backups.delete' => ['label' => 'Eliminar backups', 'group' => 'Backups'],
            'backups.restore' => ['label' => 'Restaurar backups', 'group' => 'Backups'],
            'backups.verify' => ['label' => 'Verificar backups', 'group' => 'Backups'],
            'backups.manage-notifications' => ['label' => 'Gerir alertas de backup', 'group' => 'Backups'],
            'media.view' => ['label' => 'Ver media', 'group' => 'Media'],
            'media.upload' => ['label' => 'Enviar media', 'group' => 'Media'],
            'media.upload-svg' => ['label' => 'Enviar SVG', 'group' => 'Media'],
            'media.edit' => ['label' => 'Editar media', 'group' => 'Media'],
            'media.delete' => ['label' => 'Eliminar media', 'group' => 'Media'],
            'media.restore' => ['label' => 'Restaurar media', 'group' => 'Media'],
            'media.force-delete' => ['label' => 'Eliminar media definitivamente', 'group' => 'Media'],
            'media.optimize' => ['label' => 'Optimizar media', 'group' => 'Media'],
            'core.activity-logs.view' => ['label' => 'Ver logs de atividade', 'group' => 'Auditoria'],
            'core.activity-logs.export' => ['label' => 'Exportar logs de atividade', 'group' => 'Auditoria'],
            'maintenance.view' => ['label' => 'Ver modo de manutenção', 'group' => 'Manutenção'],
            'maintenance.configure' => ['label' => 'Configurar modo de manutenção', 'group' => 'Manutenção'],
            'maintenance.toggle' => ['label' => 'Ativar ou desativar manutenção', 'group' => 'Manutenção'],
            'maintenance.preview' => ['label' => 'Pré-visualizar manutenção', 'group' => 'Manutenção'],
            'maintenance.manage-access' => ['label' => 'Gerir acesso privado', 'group' => 'Manutenção'],
            'consent.view' => ['label' => 'Ver consentimentos', 'group' => 'Consentimentos'],
            'consent.manage' => ['label' => 'Gerir consentimentos', 'group' => 'Consentimentos'],
            'consent.scan' => ['label' => 'Executar análises de consentimento', 'group' => 'Consentimentos'],
            'consent.review' => ['label' => 'Rever classificações de consentimento', 'group' => 'Consentimentos'],
            'consent.publish' => ['label' => 'Publicar configuração de consentimentos', 'group' => 'Consentimentos'],
            'queues.view' => ['label' => 'Ver tarefas em segundo plano', 'group' => 'Tarefas'],
            'queues.manage' => ['label' => 'Gerir tarefas em segundo plano', 'group' => 'Tarefas'],
            'core.cronjobs.view' => ['label' => 'Consultar cronjobs', 'group' => 'Cronjobs'],
            'core.cronjobs.manage' => ['label' => 'Configurar horários e pausar cronjobs', 'group' => 'Cronjobs'],
            'updates.view' => ['label' => 'Ver atualizações', 'group' => 'Atualizações'],
            'updates.manage' => ['label' => 'Executar atualizações', 'group' => 'Atualizações'],
            'plugins.view' => ['label' => 'Ver plugins', 'group' => 'Plugins'],
            'plugins.install' => ['label' => 'Instalar plugins', 'group' => 'Plugins'],
            'plugins.manage' => ['label' => 'Ativar ou desativar plugins', 'group' => 'Plugins'],
            'seo.view' => ['label' => 'Ver SEO', 'group' => 'SEO'],
            'seo.settings.manage' => ['label' => 'Gerir configuração SEO', 'group' => 'SEO'],
            'seo.audit.run' => ['label' => 'Executar auditoria SEO', 'group' => 'SEO'],
            'seo.redirects.manage' => ['label' => 'Gerir redirecionamentos SEO', 'group' => 'SEO'],
            'seo.404.view' => ['label' => 'Ver erros 404', 'group' => 'SEO'],
            'seo.404.manage' => ['label' => 'Gerir erros 404', 'group' => 'SEO'],
            'seo.sitemap.manage' => ['label' => 'Gerir sitemap', 'group' => 'SEO'],
            'seo.robots.manage' => ['label' => 'Gerir robots.txt', 'group' => 'SEO'],
        ]);
    }

    private function registerSeoExtensions(): void
    {
        $registry = $this->app->make(SeoRegistry::class);

        $registry->registerSchemaProvider(OrganizationSchemaProvider::class);
        $registry->registerSchemaProvider(WebSiteSchemaProvider::class);
        $registry->registerSchemaProvider(WebPageSchemaProvider::class);
        $registry->registerAuditRule(MissingTitleRule::class);
        $registry->registerAuditRule(MissingDescriptionRule::class);
        $registry->registerAuditRule(MultipleH1Rule::class);
        $registry->registerAuditRule(MissingCanonicalRule::class);
        $registry->registerAuditRule(MissingAltRule::class);
    }

    private function registerGates(): void
    {
        Gate::before(function ($user, string $ability): ?bool {
            if ($user instanceof CmsAccessUser && $user->isCmsSuperAdmin()) {
                return true;
            }

            if ($ability === 'core.users.force-delete') {
                return false;
            }

            if ($user instanceof CmsAccessUser && $this->app->make(PermissionRegistry::class)->has($ability)) {
                return $user->hasCmsPermission($ability);
            }

            return null;
        });

        foreach ($this->app->make(PermissionRegistry::class)->all() as $permission) {
            Gate::define(
                $permission->key,
                fn ($user): bool => $user instanceof CmsAccessUser && $user->hasCmsPermission($permission->key),
            );
        }
    }

    private function registerBackupRateLimiters(): void
    {
        RateLimiter::for('backups', function (Request $request) {
            return Limit::perMinute(10)->by((string) ($request->user()?->getAuthIdentifier() ?: $request->ip()));
        });
    }

    private function registerAuthenticationRateLimiters(): void
    {
        $response = fn (Request $request, array $headers) => response(
            'Demasiadas tentativas. Aguarde um minuto e tente novamente.', 429, $headers,
        );

        RateLimiter::for('cms-login', fn (Request $request) => Limit::perMinute(10)
            ->by((string) $request->ip())->response($response));
        RateLimiter::for('cms-two-factor-settings', fn (Request $request) => Limit::perMinute(5)
            ->by((string) $request->user()?->getAuthIdentifier())->response($response));
        RateLimiter::for('cms-two-factor', function (Request $request) use ($response): array {
            return [
                Limit::perMinute(5)->by('ip:'.$request->ip())->response($response),
                Limit::perMinute(5)->by('account:'.$request->session()->get(PendingTwoFactorLogin::KEY.'.id', 'guest'))->response($response),
            ];
        });
    }

    private function registerMediaRateLimiters(): void
    {
        RateLimiter::for('media-upload', function (Request $request) {
            return Limit::perMinute(30)->by((string) ($request->user()?->getAuthIdentifier() ?: $request->ip()));
        });
    }

    private function registerMaintenanceRateLimiters(): void
    {
        RateLimiter::for('maintenance-access', function (Request $request) {
            return Limit::perMinute(5)->by('maintenance-access:'.$request->ip());
        });
    }
}
