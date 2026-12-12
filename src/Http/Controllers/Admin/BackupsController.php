<?php

namespace Pcteckserv\CmsCore\Http\Controllers\Admin;

use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Mail;
use Pcteckserv\CmsCore\Http\Requests\Admin\UpdateBackupDestinationRequest;
use Pcteckserv\CmsCore\Http\Requests\Admin\UpdateBackupPlanRequest;
use Pcteckserv\CmsCore\Jobs\CreateBackupJob;
use Pcteckserv\CmsCore\Mail\ThemedMail;
use Pcteckserv\CmsCore\Models\BackupAuditLog;
use Pcteckserv\CmsCore\Models\BackupDestination;
use Pcteckserv\CmsCore\Models\BackupPlan;
use Pcteckserv\CmsCore\Models\BackupRun;
use Pcteckserv\CmsCore\Models\BackupSchedulerHeartbeat;
use Pcteckserv\CmsCore\Services\Backups\BackupRetentionService;
use Pcteckserv\CmsCore\Services\Backups\BackupSchedulerService;
use Pcteckserv\CmsCore\Services\Backups\BackupStorageService;
use Pcteckserv\CmsCore\Services\Backups\BackupVerificationService;
use Throwable;

class BackupsController extends Controller
{
    public function index(BackupSchedulerService $scheduler): View
    {
        Gate::authorize('backups.view');

        $existingPlan = BackupPlan::query()->oldest('id')->first();
        $destination = $existingPlan?->destination ?? BackupDestination::query()->oldest('id')->first() ?? BackupDestination::query()->firstOrCreate(
            ['name' => 'Destino principal'],
            ['disk' => config('cms-backups.local_disk', 'local'), 'protocol' => 'local', 'remote_path' => config('cms-backups.local_path', 'cms-backups')]
        );

        $plan = $existingPlan ?? BackupPlan::query()->firstOrCreate(
            ['name' => 'Backup Completo Diário'],
            [
                'destination_id' => $destination->id,
                'enabled' => false,
                'retention_count' => 7,
                'type' => 'full',
                'frequency' => 'daily',
                'run_at' => '02:00',
                'timezone' => config('cms-backups.default_timezone', config('app.timezone', 'Europe/Lisbon')),
                'included_paths' => config('cms-backups.default_included_paths', []),
                'excluded_paths' => config('cms-backups.default_excluded_paths', []),
                'notification_events' => config('cms-backups.notifications.events', []),
            ]
        );

        if (! $plan->destination_id) {
            $plan->forceFill(['destination_id' => $destination->id])->save();
        }
        if (! $plan->next_run_at) {
            $plan->forceFill(['next_run_at' => $scheduler->nextRunAt($plan)])->save();
        }

        return view('cms-core::admin.backups.index', [
            'destination' => $destination,
            'plan' => $plan->fresh('destination'),
            'runs' => BackupRun::query()->with(['plan', 'destination'])->latest()->paginate(15),
            'lastRun' => BackupRun::query()->latest()->first(),
            'heartbeat' => BackupSchedulerHeartbeat::query()->latest('ran_at')->first(),
        ]);
    }

    public function updateDestination(UpdateBackupDestinationRequest $request, BackupDestination $destination): RedirectResponse
    {
        $destination->fill($request->validated());
        if ($destination->isDirty(['disk', 'protocol', 'host', 'port', 'username', 'remote_path', 'google_folder_id'])) {
            $destination->forceFill(['storage_used_bytes' => null, 'storage_checked_at' => null]);
        }
        if ($destination->isDirty(['google_client_id', 'google_client_secret'])) {
            $destination->google_tokens = null;
            $destination->google_folder_id = null;
        }
        if ($destination->isDirty()) {
            $destination->forceFill(['connection_status' => 'not_tested', 'last_tested_at' => null]);
        }
        $destination->save();
        $this->audit('backups.destination.updated', $request);

        if ($request->boolean('_connect_google')) {
            return app(BackupGoogleController::class)->connect($request, $destination);
        }

        return back()->with('cms_backups_success', 'Destino de backups guardado com sucesso.');
    }

    public function storageQuota(Request $request, BackupDestination $destination, BackupStorageService $storage): RedirectResponse
    {
        Gate::authorize('backups.configure');
        if ($request->has('storage_limit_gb')) {
            if (is_string($request->input('storage_limit_gb'))) {
                $request->merge(['storage_limit_gb' => str_replace(',', '.', $request->input('storage_limit_gb'))]);
            }
            $values = $request->validate(['storage_limit_gb' => ['nullable', 'numeric', 'min:0.001', 'max:1000000']]);
            $destination->forceFill(['storage_limit_bytes' => $values['storage_limit_gb'] === null || $values['storage_limit_gb'] === '' ? null : (int) round((float) $values['storage_limit_gb'] * 1000000000)])->save();
            $this->audit('backups.destination.quota.updated', $request);
        }
        try {
            $storage->refreshUsage($destination);
        } catch (Throwable $exception) {
            report($exception);
            return back()->with('cms_backups_error', 'Configuração conservada, mas não foi possível verificar a ocupação. Os backups com limite ficam bloqueados até ser possível verificar o destino.');
        }

        return back()->with('cms_backups_success', 'Limite e ocupação do destino atualizados.');
    }

    public function testDestination(Request $request, BackupDestination $destination, BackupStorageService $storage): RedirectResponse
    {
        Gate::authorize('backups.configure');

        try {
            $storage->test($destination);
            $destination->forceFill([
                'connection_status' => 'connected',
                'last_tested_at' => now(),
                'last_error' => null,
            ])->save();
            $this->audit('backups.destination.tested', $request);

            return back()->with('cms_backups_success', 'Ligação estabelecida com sucesso.');
        } catch (Throwable $exception) {
            report($exception);
            $destination->forceFill([
                'connection_status' => 'error',
                'last_tested_at' => now(),
                'last_error' => 'Não foi possível validar o destino configurado.',
            ])->save();

            return back()->with('cms_backups_error', 'Não foi possível validar o destino configurado.');
        }
    }

    public function updatePlan(UpdateBackupPlanRequest $request, BackupPlan $plan, BackupSchedulerService $scheduler): RedirectResponse
    {
        $plan->fill($request->validated());
        $plan->next_run_at = $scheduler->nextRunAt($plan);
        $plan->save();
        $this->audit('backups.plan.updated', $request);

        return back()->with('cms_backups_success', 'Plano de backup guardado com sucesso.');
    }

    public function run(Request $request, BackupPlan $plan): RedirectResponse
    {
        Gate::authorize('backups.run');

        $validated = $request->validate([
            'type' => ['required', 'in:database,files,media,images,full'],
            'storage_mode' => ['required', 'in:local,remote,local_and_remote'],
        ]);

        try {
            CreateBackupJob::dispatch($plan->id, $validated['type'], 'manual', $request->user()?->getAuthIdentifier(), $validated['storage_mode']);
        } catch (Throwable $exception) {
            report($exception);
            return back()->with('cms_backups_error', 'Não foi possível colocar o backup na fila. Confirme a configuração da fila e as migrations em Comandos Laravel.');
        }
        $this->audit('backups.manual.queued', $request);

        return back()->with('cms_backups_success', 'Backup colocado em fila de execução.');
    }

    public function verify(Request $request, BackupRun $run, BackupVerificationService $verification): RedirectResponse
    {
        Gate::authorize('backups.verify');

        try {
            $verification->verify($run);
            $this->audit('backups.run.verified', $request, $run);

            return back()->with('cms_backups_success', 'Backup válido.');
        } catch (Throwable $exception) {
            report($exception);

            return back()->with('cms_backups_error', 'Backup corrompido ou inacessível.');
        }
    }

    public function destroy(Request $request, BackupRun $run, BackupRetentionService $retention): RedirectResponse
    {
        Gate::authorize('backups.delete');

        if ($run->protected) {
            return back()->with('cms_backups_error', 'Backups protegidos não podem ser eliminados.');
        }

        try {
            $retention->delete($run);
        } catch (Throwable $exception) {
            report($exception);

            return back()->with('cms_backups_error', 'Não foi possível eliminar todos os ficheiros do backup. O registo foi mantido para nova tentativa.');
        }
        $this->audit('backups.run.deleted', $request, $run);

        return back()->with('cms_backups_success', 'Backup e respetivos ficheiros eliminados.');
    }

    public function testEmail(Request $request, BackupPlan $plan): RedirectResponse
    {
        Gate::authorize('backups.configure');

        $emails = array_values(array_filter($plan->notification_emails ?: [], fn ($email) => filter_var($email, FILTER_VALIDATE_EMAIL)));
        if ($emails === []) {
            return back()->with('cms_backups_error', 'Configure pelo menos um email válido para alertas.');
        }

        try {
            Mail::to($emails)->send(new ThemedMail([
                'subject' => '[CMS PCTECKSERV] Teste de alertas de backup',
                'heading' => 'Teste de alertas de backup',
                'body' => 'Este email confirma que os alertas de backups do CMS PCTECKSERV estão configurados.',
            ]));
            $this->audit('backups.alert.test_sent', $request);

            return back()->with('cms_backups_success', 'Email de teste enviado com sucesso.');
        } catch (Throwable $exception) {
            report($exception);

            return back()->with('cms_backups_error', 'Não foi possível enviar o email de teste.');
        }
    }

    private function audit(string $action, Request $request, ?BackupRun $run = null): void
    {
        BackupAuditLog::query()->create([
            'user_id' => $request->user()?->getAuthIdentifier(),
            'backup_run_id' => $run?->exists ? $run->id : null,
            'context' => $run && ! $run->exists ? ['deleted_run_id' => $run->id] : null,
            'action' => $action,
            'result' => 'success',
        ]);
    }
}
