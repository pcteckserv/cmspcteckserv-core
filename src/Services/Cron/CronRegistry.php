<?php

namespace Pcteckserv\CmsCore\Services\Cron;

use Closure;
use Cron\CronExpression;
use Illuminate\Console\Scheduling\Event;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Pcteckserv\CmsCore\Plugins\PluginManager;
use ReflectionClass;

/** Adopts existing Laravel schedules without duplicating plugin jobs or commands. */
class CronRegistry
{
    private array $descriptions = [];
    private array $tasks = [];
    private array $runIds = [];

    public function describe(Event $event, string $key, string $label, ?string $plugin = null, ?Closure $available = null): void
    {
        if (! preg_match('/^[a-zA-Z0-9._:-]{1,160}$/D', $key)) {
            throw new \InvalidArgumentException('Invalid cron task identity.');
        }
        $this->descriptions[spl_object_id($event)] = compact('key', 'label', 'plugin', 'available');
    }

    public function ready(): bool
    {
        try {
            return Schema::hasTable('cms_cron_settings') && Schema::hasTable('cms_cron_runs') && Schema::hasTable('cms_cron_heartbeats');
        } catch (\Illuminate\Database\QueryException) {
            // Package discovery and installer commands must boot before the database exists.
            return false;
        }
    }

    public function adopt(Schedule $schedule): void
    {
        $settings = $this->ready() ? DB::table('cms_cron_settings')->get()->keyBy('task_key') : collect();
        foreach ($schedule->events() as $event) {
            $objectId = spl_object_id($event);
            if (isset($this->tasks[$objectId])) {
                continue;
            }
            $identity = $this->identity($event);
            // Unnamed callbacks and arbitrary shell commands require explicit describe().
            if ($identity === null && ! isset($this->descriptions[$objectId])) {
                continue;
            }
            $description = $this->descriptions[$objectId] ?? [
                'key' => $identity,
                'label' => $this->label($identity),
                'plugin' => $this->plugin($identity),
                'available' => null,
            ];
            $key = hash('sha256', $description['key']);
            if (collect($this->tasks)->contains('key', $key)) {
                // Ambiguous schedules must be explicitly named, never silently share settings.
                continue;
            }
            $setting = $settings->get($key);
            $task = $description + ['event' => $event];
            $task['identity'] = $description['key'];
            $task['key'] = $key;
            $task['default_expression'] = $event->expression;
            $task['default_timezone'] = (string) ($event->timezone ?: config('app.timezone', 'UTC'));
            $task['enabled'] = $setting?->enabled ?? true;
            if ($setting?->expression && CronExpression::isValidExpression($setting->expression)) {
                $event->cron($setting->expression);
            }
            if ($setting?->timezone && in_array($setting->timezone, timezone_identifiers_list(), true)) {
                $event->timezone($setting->timezone);
            }
            // A stable mutex survives a change of frequency and works in schedule:finish.
            if ($event instanceof \Illuminate\Console\Scheduling\CallbackEvent && ! $event->description) {
                $event->name($description['key']);
            }
            $event->createMutexNameUsing('cms-cron-'.$key);
            if (! $event->withoutOverlapping) {
                $event->withoutOverlapping(120);
            }
            $this->tasks[$objectId] = $task;
            $event->when(fn () => $this->enabled($key) && $this->available($task));
            $event->before(fn () => $this->started($event));
            $event->after(fn () => $this->finished($event));
        }
    }

    public function tasks(): array
    {
        return array_values($this->tasks);
    }

    public function find(string $key): ?array
    {
        return collect($this->tasks)->firstWhere('key', $key);
    }

    public function available(array $task): bool
    {
        if ($task['plugin'] !== null) {
            $slug = $task['plugin'];
            if (! Schema::hasTable('cms_plugins') || ! app(PluginManager::class)->isEnabled($slug)) {
                return false;
            }
            foreach (config('cms-plugins.plugins.'.$slug.'.requires', []) as $dependency) {
                if (! app(PluginManager::class)->isEnabled($dependency)) {
                    return false;
                }
            }
            $provider = config('cms-plugins.plugins.'.$slug.'.provider');
            if (is_string($provider) && class_exists($provider)) {
                $root = dirname((new ReflectionClass($provider))->getFileName(), 2);
                $migrations = glob($root.'/database/migrations/*.php') ?: [];
                if ($migrations !== []) {
                    if (! Schema::hasTable('migrations')) {
                        return false;
                    }
                    $applied = DB::table('migrations')->pluck('migration')->all();
                    foreach ($migrations as $migration) {
                        if (! in_array(basename($migration, '.php'), $applied, true)) {
                            return false;
                        }
                    }
                }
            }
        }

        return $task['available'] === null || (bool) ($task['available'])();
    }

    public function heartbeat(): void
    {
        if ($this->ready()) {
            DB::table('cms_cron_heartbeats')->updateOrInsert(['id' => 1], ['seen_at' => now()]);
            DB::table('cms_cron_runs')->where('started_at', '<', now()->subDays(30))->delete();
        }
    }

    public function failed(Event $event): void
    {
        if (isset($this->runIds[spl_object_id($event)])) {
            $this->finished($event, true);
        }
    }

    private function enabled(string $key): bool
    {
        return ! $this->ready() || (bool) (DB::table('cms_cron_settings')->where('task_key', $key)->value('enabled') ?? true);
    }

    private function started(Event $event): void
    {
        if (! $this->ready()) {
            return;
        }
        $id = spl_object_id($event);
        $this->runIds[$id] = DB::table('cms_cron_runs')->insertGetId([
            'task_key' => $this->tasks[$id]['key'], 'status' => 'running', 'started_at' => now(),
        ]);
    }

    private function finished(Event $event, bool $failed = false): void
    {
        if (! $this->ready()) {
            return;
        }
        $id = spl_object_id($event);
        $run = $this->runIds[$id] ?? DB::table('cms_cron_runs')->where('task_key', $this->tasks[$id]['key'])->where('status', 'running')->latest('id')->value('id');
        if ($run !== null) {
            DB::table('cms_cron_runs')->where('id', $run)->where('status', 'running')->update([
                'status' => $failed || $event->exitCode !== 0 ? 'failed' : 'success',
                'exit_code' => $failed ? ($event->exitCode ?: 1) : $event->exitCode,
                'finished_at' => now(),
            ]);
        }
        unset($this->runIds[$id]);
    }

    private function identity(Event $event): ?string
    {
        if ($event->description) {
            return (string) $event->description;
        }
        if ($event->command && preg_match('~(?:\x27[^\x27]*artisan\x27|"[^"]*artisan"|[^\s]*artisan)\s+([a-zA-Z0-9:_-]+)(.*)$~', $event->command, $match)) {
            return $match[1].(trim($match[2]) !== '' ? ':'.substr(hash('sha256', trim($match[2])), 0, 12) : '');
        }

        return null;
    }

    private function plugin(string $identity): ?string
    {
        foreach (array_keys(config('cms-plugins.plugins', [])) as $slug) {
            if (str_starts_with($identity, $slug.':') || str_starts_with($identity, 'cms-'.$slug.':') || str_starts_with($identity, 'cms:'.$slug.':')) {
                return $slug;
            }
        }

        return null;
    }

    private function label(string $identity): string
    {
        $command = preg_replace('/:[a-f0-9]{12}$/D', '', $identity);
        return config('cms-cron.labels.'.$command, $command === 'cms:languages:translate' ? 'Preparar traduções pendentes' : $identity);
    }
}
