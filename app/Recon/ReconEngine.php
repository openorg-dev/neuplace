<?php

namespace App\Recon;

use App\Models\User;
use App\Recon\Contracts\ReconModule;
use App\Recon\DTO\ReconContext;
use App\Recon\DTO\ReconResult;
use Illuminate\Support\Facades\Log;

class ReconEngine
{
    /** @var array<ReconModule> */
    protected array $modules;

    public function __construct()
    {
        $this->modules = collect(config('recon.modules', []))
            ->map(fn (array $cfg) => app($cfg['class']))
            ->values()
            ->all();
    }

    /**
     * Run all registered active modules.
     *
     * @param  array<string>  $only  Runs all modules when empty; e.g. ['spotlight'] runs only SpotlightModule.
     * @return array<string, ReconResult> Module name to result map.
     */
    public function run(User $user, ReconContext $context, array $only = []): array
    {
        return collect($this->modules)
            ->when(
                ! empty($only),
                fn ($c) => $c->filter(fn (ReconModule $m) => in_array($m->name(), $only))
            )
            ->filter(fn (ReconModule $module) => $module->isEnabled())
            ->mapWithKeys(function (ReconModule $module) use ($user, $context) {
                try {
                    $result = $module->run($user, $context);

                    Log::debug('[Recon] Module ran', [
                        'module' => $module->name(),
                        'version' => $module->version(),
                        'signals' => count($result->signals),
                    ]);

                    return [$module->name() => $result];
                } catch (\Throwable $e) {
                    report($e);

                    Log::error('[Recon] Module failed', [
                        'module' => $module->name(),
                        'error' => $e->getMessage(),
                    ]);

                    return [$module->name() => null];
                }
            })
            ->filter()
            ->all();
    }

    /**
     * Run a single module by name (e.g. $engine->runModule('pulse', $user, $context)).
     */
    public function runModule(string $name, User $user, ReconContext $context): ?ReconResult
    {
        return $this->run($user, $context, [$name])[$name] ?? null;
    }

    /**
     * Return metadata for all registered modules (for debugging and admin panels).
     *
     * @return array<array{name: string, version: string, enabled: bool}>
     */
    public function registry(): array
    {
        return collect($this->modules)
            ->map(fn (ReconModule $m) => [
                'name' => $m->name(),
                'version' => $m->version(),
                'enabled' => $m->isEnabled(),
            ])
            ->all();
    }
}
