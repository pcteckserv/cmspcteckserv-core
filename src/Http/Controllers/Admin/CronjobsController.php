<?php

namespace Pcteckserv\CmsCore\Http\Controllers\Admin;

use Carbon\CarbonImmutable;
use Cron\CronExpression;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Pcteckserv\CmsCore\ActivityLog\Contracts\ActivityLoggerContract;
use Pcteckserv\CmsCore\Services\Cron\CronRegistry;

class CronjobsController
{
    public function index(CronRegistry $registry)
    {
        Gate::authorize('core.cronjobs.view');
        $registry->adopt(app(\Illuminate\Console\Scheduling\Schedule::class));
        $ready = $registry->ready();
        $settings = $ready ? DB::table('cms_cron_settings')->get()->keyBy('task_key') : collect();
        $latest = $ready ? DB::table('cms_cron_runs')->whereIn('id', DB::table('cms_cron_runs')->selectRaw('MAX(id)')->groupBy('task_key'))->get()->keyBy('task_key') : collect();
        $tasks = collect($registry->tasks())->map(function (array $task) use ($registry, $settings, $latest, $ready): array {
            $setting = $settings->get($task['key']);
            $task['enabled'] = (bool) ($setting?->enabled ?? true);
            $task['expression'] = $setting?->expression ?: $task['default_expression'];
            $task['timezone'] = $setting?->timezone ?: $task['default_timezone'];
            $task['available_now'] = $ready && $registry->available($task);
            $task['group'] = $task['plugin'] ? config('cms-plugins.plugins.'.$task['plugin'].'.label', $task['plugin']) : 'Core / instalação';
            $task['last'] = $latest->get($task['key']);
            $task['next'] = $task['available_now'] && $task['enabled']
                ? (new CronExpression($task['expression']))->getNextRunDate('now', 0, false, $task['timezone'])->format('d/m/Y H:i T') : null;
            return $task;
        });
        $seen = $ready ? DB::table('cms_cron_heartbeats')->where('id', 1)->value('seen_at') : null;
        $heartbeat = $seen ? CarbonImmutable::parse($seen, config('app.timezone', 'UTC')) : null;
        $quote = fn (string $value): string => "'".str_replace("'", "'\\''", $value)."'";
        $command = 'cd '.$quote(base_path()).' && '.$quote(config('cms-cron.php_binary', '/usr/local/bin/php')).' artisan schedule:run >> /dev/null 2>&1';

        return view('cms-core::admin.cronjobs.index', [
            'groups' => $tasks->groupBy('group'), 'ready' => $ready, 'command' => $command,
            'heartbeat' => $heartbeat?->setTimezone(config('cms-core.admin_timezone', 'Europe/Lisbon'))->format('d/m/Y H:i:s T'),
            'recent' => $heartbeat && $heartbeat->greaterThanOrEqualTo(now()->subMinutes(5)),
            'history' => $ready ? DB::table('cms_cron_runs')->latest('id')->paginate(30) : null,
            'labels' => $tasks->pluck('label', 'key'),
        ]);
    }

    public function update(Request $request, string $key, CronRegistry $registry, ActivityLoggerContract $logger)
    {
        Gate::authorize('core.cronjobs.manage');
        abort_unless($registry->ready(), 503, 'Execute as migrations do Core antes de configurar cronjobs.');
        $task = $registry->find($key);
        abort_unless($task, 404);
        $values = $request->validate([
            'enabled' => ['required', 'boolean'],
            'expression' => ['nullable', 'string', 'max:100', function ($attribute, $value, $fail): void {
                if (count(preg_split('/\s+/', trim($value))) !== 5 || ! CronExpression::isValidExpression($value)) {
                    $fail('Indique uma expressão cron válida com cinco campos.');
                }
            }],
            'timezone' => ['nullable', 'string', Rule::in(timezone_identifiers_list())],
        ]);
        DB::table('cms_cron_settings')->updateOrInsert(['task_key' => $key], [
            'enabled' => $values['enabled'], 'expression' => $values['expression'] ?? null,
            'timezone' => $values['timezone'] ?? null, 'updated_at' => now(), 'created_at' => now(),
        ]);
        $logger->log('cronjobs.configure', 'Cronjobs', 'Agendamento atualizado.', properties: ['task' => $task['identity'], 'settings' => $values]);

        return back()->with('cron_success', 'Agendamento guardado. Aplica-se no próximo ciclo do cron; não interrompe uma tarefa já iniciada.');
    }
}
