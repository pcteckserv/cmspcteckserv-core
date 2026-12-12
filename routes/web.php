<?php

use Illuminate\Support\Facades\Route;
use Pcteckserv\CmsCore\Http\Controllers\Admin\ActivityLogController;
use Pcteckserv\CmsCore\Http\Controllers\Admin\ArtisanCommandsController;
use Pcteckserv\CmsCore\Http\Controllers\Admin\BackupGoogleController;
use Pcteckserv\CmsCore\Http\Controllers\Admin\BackupsController;
use Pcteckserv\CmsCore\Http\Controllers\Admin\Consent\ConsentCategoriesController;
use Pcteckserv\CmsCore\Http\Controllers\Admin\Consent\ConsentDashboardController;
use Pcteckserv\CmsCore\Http\Controllers\Admin\Consent\ConsentScansController;
use Pcteckserv\CmsCore\Http\Controllers\Admin\Consent\ConsentServicesController;
use Pcteckserv\CmsCore\Http\Controllers\Admin\Consent\ConsentSettingsController;
use Pcteckserv\CmsCore\Http\Controllers\Admin\DashboardController;
use Pcteckserv\CmsCore\Http\Controllers\Admin\EmailThemeController;
use Pcteckserv\CmsCore\Http\Controllers\Admin\FooterSettingsController;
use Pcteckserv\CmsCore\Http\Controllers\Admin\GeographyController;
use Pcteckserv\CmsCore\Http\Controllers\Admin\MaintenanceSettingsController;
use Pcteckserv\CmsCore\Http\Controllers\Admin\MediaController;
use Pcteckserv\CmsCore\Http\Controllers\Admin\PluginsController;
use Pcteckserv\CmsCore\Http\Controllers\Admin\ProfileController;
use Pcteckserv\CmsCore\Http\Controllers\Admin\Queues\QueueDashboardController;
use Pcteckserv\CmsCore\Http\Controllers\Admin\RolesController;
use Pcteckserv\CmsCore\Http\Controllers\Admin\SiteOptionsController;
use Pcteckserv\CmsCore\Http\Controllers\Admin\SmtpSettingsController;
use Pcteckserv\CmsCore\Http\Controllers\Admin\TwoFactorSettingsController;
use Pcteckserv\CmsCore\Http\Controllers\Admin\UpdatesController;
use Pcteckserv\CmsCore\Http\Controllers\Admin\UsersController;
use Pcteckserv\CmsCore\Http\Controllers\Auth\AuthenticatedSessionController;
use Pcteckserv\CmsCore\Http\Controllers\Auth\TwoFactorChallengeController;
use Pcteckserv\CmsCore\Http\Controllers\Consent\ConsentRecordController;
use Pcteckserv\CmsCore\Http\Controllers\MaintenanceAccessController;
use Pcteckserv\CmsCore\Http\Controllers\PublicStaffAvatarController;
use Pcteckserv\CmsCore\Seo\Http\Controllers\RobotsTxtController;
use Pcteckserv\CmsCore\Seo\Http\Controllers\SeoAuditController;
use Pcteckserv\CmsCore\Seo\Http\Controllers\SeoDashboardController;
use Pcteckserv\CmsCore\Seo\Http\Controllers\SeoNotFoundController;
use Pcteckserv\CmsCore\Seo\Http\Controllers\SeoRedirectsController;
use Pcteckserv\CmsCore\Seo\Http\Controllers\SeoSettingsController;
use Pcteckserv\CmsCore\Seo\Http\Controllers\SitemapController;

Route::get('/storage/staff-avatars/{filename}', PublicStaffAvatarController::class)->name('cms-core.staff-avatar.public');

Route::middleware('web')->group(function (): void {
    Route::get('/vendor/cms-core/geography.js', function () {
        return response(file_get_contents(__DIR__.'/../resources/js/geography.js'), 200, [
            'Content-Type' => 'text/javascript; charset=UTF-8',
            'Cache-Control' => 'public, max-age=3600',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    })->defaults('sitemap', false)->name('cms-core.geography.script');

    Route::get('/favicon.ico', function () {
        $path = __DIR__.'/../resources/images/favicon.png';

        abort_unless(is_file($path), 404);

        return response()
            ->file($path, ['Content-Type' => 'image/png'])
            ->setMaxAge(604800)
            ->setPublic();
    })->name('cms-core.favicon');

    Route::get('/vendor/cms-core/images/{file}', function (string $file) {
        abort_unless(in_array($file, [
            'favicon.png',
            'logotipos-pcteckserv-texto.svg',
            'placeholder.webp',
        ], true), 404);

        $path = __DIR__.'/../resources/images/'.$file;

        abort_unless(is_file($path), 404);

        $contentType = match ($file) {
            'favicon.png' => 'image/png',
            'logotipos-pcteckserv-texto.svg' => 'image/svg+xml',
            'placeholder.webp' => 'image/webp',
        };

        return response()
            ->file($path, ['Content-Type' => $contentType])
            ->setMaxAge(604800)
            ->setPublic();
    })->where('file', '[A-Za-z0-9._-]+')->name('cms-core.images.show');

    Route::get('/login', [AuthenticatedSessionController::class, 'create'])->name('login');

    Route::middleware('guest')->group(function (): void {
        Route::post('/login', [AuthenticatedSessionController::class, 'store'])->middleware('throttle:cms-login')->name('login.store');
    });

    Route::get('/two-factor-challenge', [TwoFactorChallengeController::class, 'create'])->name('two-factor.challenge');
    Route::post('/two-factor-challenge', [TwoFactorChallengeController::class, 'store'])->middleware('throttle:cms-two-factor')->name('two-factor.verify');
    Route::delete('/two-factor-challenge', [TwoFactorChallengeController::class, 'cancel'])->name('two-factor.cancel');

    Route::post('/logout', [AuthenticatedSessionController::class, 'destroy'])
        ->middleware('auth')
        ->name('logout');

    Route::post('/maintenance/access', [MaintenanceAccessController::class, 'store'])
        ->middleware('throttle:maintenance-access')
        ->name('maintenance.access');

    Route::post('/consent/records', [ConsentRecordController::class, 'store'])
        ->middleware('throttle:60,1')
        ->name('consent.records.store');

    Route::get('/sitemap.xml', SitemapController::class)->name('seo.sitemap');
    Route::get('/robots.txt', RobotsTxtController::class)->name('seo.robots');

    Route::middleware('auth')
        ->prefix('admin')
        ->name('admin.')
        ->group(function (): void {
            Route::get('/', DashboardController::class)->name('dashboard');
            Route::prefix('geography')->name('geography.')->middleware('can:core.geography.view')->group(function (): void {
                Route::get('/', [GeographyController::class, 'index'])->name('index');
                Route::post('/', [GeographyController::class, 'store'])->middleware('throttle:10,1')->name('store');
                Route::get('/{country}', [GeographyController::class, 'edit'])->where('country', '[A-Z]{2}')->name('edit');
                Route::put('/{country}', [GeographyController::class, 'update'])->where('country', '[A-Z]{2}')->middleware('throttle:30,1')->name('update');
            });
            Route::get('/profile', [ProfileController::class, 'edit'])->name('profile.edit');
            Route::put('/profile', [ProfileController::class, 'update'])->middleware('throttle:10,1')->name('profile.update');
            Route::prefix('profile/two-factor')->name('profile.two-factor.')->middleware('throttle:cms-two-factor-settings')->group(function (): void {
                Route::post('/', [TwoFactorSettingsController::class, 'begin'])->name('begin');
                Route::post('/confirm', [TwoFactorSettingsController::class, 'confirm'])->name('confirm');
                Route::delete('/', [TwoFactorSettingsController::class, 'disable'])->name('disable');
                Route::post('/recovery-codes', [TwoFactorSettingsController::class, 'regenerate'])->name('regenerate');
            });
            Route::get('/site-options', [SiteOptionsController::class, 'edit'])->name('site-options.edit');
            Route::put('/site-options', [SiteOptionsController::class, 'update'])->name('site-options.update');
            Route::get('/footer', [FooterSettingsController::class, 'edit'])->name('footer.edit');
            Route::put('/footer', [FooterSettingsController::class, 'update'])->name('footer.update');
            Route::get('/maintenance', [MaintenanceSettingsController::class, 'edit'])->name('maintenance.edit');
            Route::put('/maintenance', [MaintenanceSettingsController::class, 'update'])->name('maintenance.update');
            Route::get('/maintenance/preview', [MaintenanceSettingsController::class, 'preview'])->name('maintenance.preview');
            Route::put('/maintenance/revoke-access', [MaintenanceSettingsController::class, 'revoke'])->name('maintenance.revoke-access');
            Route::post('/maintenance/disable', [MaintenanceSettingsController::class, 'disable'])->name('maintenance.disable');
            Route::get('/smtp-settings', [SmtpSettingsController::class, 'edit'])->name('smtp-settings.edit');
            Route::put('/smtp-settings', [SmtpSettingsController::class, 'update'])->name('smtp-settings.update');
            Route::post('/smtp-settings/test', [SmtpSettingsController::class, 'test'])->name('smtp-settings.test');
            Route::prefix('email-theme')->name('email-theme.')->middleware('can:core.email-theme.view')->group(function (): void {
                Route::get('/', [EmailThemeController::class, 'index'])->name('index');
                Route::get('/preview', [EmailThemeController::class, 'preview'])->name('preview');
                Route::post('/test', [EmailThemeController::class, 'test'])->middleware(['can:core.email-theme.test', 'throttle:cms-email-theme-test'])->name('test');
            });
            Route::get('/laravel-commands', [ArtisanCommandsController::class, 'index'])->name('laravel-commands.index');
            Route::post('/laravel-commands/{command}/run', [ArtisanCommandsController::class, 'run'])->name('laravel-commands.run');
            Route::get('/queues', QueueDashboardController::class)->name('queues.dashboard');
            Route::get('/cronjobs', [\Pcteckserv\CmsCore\Http\Controllers\Admin\CronjobsController::class, 'index'])->name('cronjobs.index');
            Route::put('/cronjobs/{key}', [\Pcteckserv\CmsCore\Http\Controllers\Admin\CronjobsController::class, 'update'])->where('key', '[a-f0-9]{64}')->name('cronjobs.update');
            Route::post('/queues/work-once', [QueueDashboardController::class, 'workOnce'])->name('queues.work-once');
            Route::post('/queues/restart', [QueueDashboardController::class, 'restart'])->name('queues.restart');
            Route::post('/queues/failed/retry-all', [QueueDashboardController::class, 'retryAll'])->name('queues.failed.retry-all');
            Route::post('/queues/failed/{id}/retry', [QueueDashboardController::class, 'retry'])->name('queues.failed.retry');
            Route::delete('/queues/failed/{id}', [QueueDashboardController::class, 'forget'])->name('queues.failed.forget');
            Route::get('/activity-logs', [ActivityLogController::class, 'index'])->name('activity-logs.index');
            Route::get('/activity-logs/export', [ActivityLogController::class, 'export'])->name('activity-logs.export');
            Route::get('/activity-logs/{activityLog}', [ActivityLogController::class, 'show'])->name('activity-logs.show');
            Route::prefix('seo')->name('seo.')->group(function (): void {
                Route::get('/', SeoDashboardController::class)->name('dashboard');
                Route::get('/settings', [SeoSettingsController::class, 'edit'])->name('settings.edit');
                Route::put('/settings', [SeoSettingsController::class, 'update'])->name('settings.update');
                Route::get('/redirects', [SeoRedirectsController::class, 'index'])->name('redirects.index');
                Route::post('/redirects', [SeoRedirectsController::class, 'store'])->name('redirects.store');
                Route::put('/redirects/{redirect}', [SeoRedirectsController::class, 'update'])->name('redirects.update');
                Route::delete('/redirects/{redirect}', [SeoRedirectsController::class, 'destroy'])->name('redirects.destroy');
                Route::get('/404', [SeoNotFoundController::class, 'index'])->name('not-found.index');
                Route::put('/404/{notFound}', [SeoNotFoundController::class, 'update'])->name('not-found.update');
                Route::get('/audit', [SeoAuditController::class, 'index'])->name('audit.index');
            });
            Route::prefix('consent')->name('consent.')->group(function (): void {
                Route::get('/', ConsentDashboardController::class)->name('dashboard');
                Route::get('/settings', [ConsentSettingsController::class, 'edit'])->name('settings.edit');
                Route::put('/settings', [ConsentSettingsController::class, 'update'])->name('settings.update');
                Route::post('/settings/publish', [ConsentSettingsController::class, 'publish'])->name('settings.publish');
                Route::get('/categories', [ConsentCategoriesController::class, 'index'])->name('categories.index');
                Route::put('/categories/{category}', [ConsentCategoriesController::class, 'update'])->name('categories.update');
                Route::get('/services', [ConsentServicesController::class, 'index'])->name('services.index');
                Route::get('/services/{service}', [ConsentServicesController::class, 'show'])->name('services.show');
                Route::put('/services/{service}', [ConsentServicesController::class, 'update'])->name('services.update');
                Route::get('/scans', [ConsentScansController::class, 'index'])->name('scans.index');
                Route::post('/scans', [ConsentScansController::class, 'store'])->name('scans.store');
            });
            Route::get('/backups', [BackupsController::class, 'index'])->name('backups.index');
            Route::post('/backups/destinations/{destination}/google/connect', [BackupGoogleController::class, 'connect'])->middleware('throttle:backups')->name('backups.google.connect');
            Route::get('/backups/google/callback', [BackupGoogleController::class, 'returnFromGoogle'])->name('backups.google.return');
            Route::get('/backups/destinations/{destination}/google/callback', [BackupGoogleController::class, 'callback'])->name('backups.google.callback');
            Route::delete('/backups/destinations/{destination}/google', [BackupGoogleController::class, 'disconnect'])->name('backups.google.disconnect');
            Route::put('/backups/destinations/{destination}', [BackupsController::class, 'updateDestination'])->name('backups.destinations.update');
            Route::post('/backups/destinations/{destination}/storage', [BackupsController::class, 'storageQuota'])->middleware('throttle:backups')->name('backups.destinations.storage');
            Route::post('/backups/destinations/{destination}/test', [BackupsController::class, 'testDestination'])->middleware('throttle:backups')->name('backups.destinations.test');
            Route::put('/backups/plans/{plan}', [BackupsController::class, 'updatePlan'])->name('backups.plans.update');
            Route::post('/backups/plans/{plan}/run', [BackupsController::class, 'run'])->middleware('throttle:backups')->name('backups.plans.run');
            Route::post('/backups/plans/{plan}/test-email', [BackupsController::class, 'testEmail'])->middleware('throttle:backups')->name('backups.plans.test-email');
            Route::post('/backups/runs/{run}/verify', [BackupsController::class, 'verify'])->middleware('throttle:backups')->name('backups.runs.verify');
            Route::delete('/backups/runs/{run}', [BackupsController::class, 'destroy'])->name('backups.runs.destroy');
            Route::get('/media', [MediaController::class, 'index'])->name('media.index');
            Route::post('/media', [MediaController::class, 'store'])->middleware('throttle:media-upload')->name('media.store');
            Route::get('/media-library', [MediaController::class, 'library'])->name('media.library');
            Route::get('/media/{media}', [MediaController::class, 'show'])->name('media.show');
            Route::put('/media/{media}', [MediaController::class, 'update'])->name('media.update');
            Route::delete('/media/{media}', [MediaController::class, 'destroy'])->name('media.destroy');
            Route::post('/media/{media}/optimize', [MediaController::class, 'optimize'])->middleware('throttle:media-upload')->name('media.optimize');
            Route::post('/media/{media}/restore', [MediaController::class, 'restore'])->name('media.restore');
            Route::delete('/media/{media}/force', [MediaController::class, 'forceDelete'])->name('media.force-delete');
            Route::get('/updates', [UpdatesController::class, 'index'])->name('updates.index');
            Route::post('/updates/{package}/run', [UpdatesController::class, 'update'])
                ->where('package', '.*')
                ->name('updates.run');
            Route::get('/plugins', [PluginsController::class, 'index'])->name('plugins.index');
            Route::post('/plugins/install', [PluginsController::class, 'install'])->name('plugins.install');
            Route::put('/plugins/{plugin}/enable', [PluginsController::class, 'enable'])->name('plugins.enable');
            Route::put('/plugins/{plugin}/disable', [PluginsController::class, 'disable'])->name('plugins.disable');
            Route::delete('/plugins/{plugin}', [PluginsController::class, 'destroy'])->name('plugins.destroy');
            Route::delete('/users/{user}/permanent', [UsersController::class, 'forceDelete'])->name('users.force-delete');
            Route::resource('users', UsersController::class)->except(['show']);
            Route::resource('roles', RolesController::class)->except(['show']);
        });
});
