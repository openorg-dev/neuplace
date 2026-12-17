<?php

namespace App\Recon\Modules;

use App\Domain\Updates\SpotlightEngine;
use App\Models\User;
use App\Recon\Contracts\ReconModule;
use App\Recon\DTO\ReconContext;
use App\Recon\DTO\ReconResult;

class SpotlightModule implements ReconModule
{
    public function __construct(
        private SpotlightEngine $engine,
    ) {}

    public function name(): string
    {
        return 'spotlight';
    }

    public function version(): string
    {
        return 'v4.0';
    }

    public function isEnabled(): bool
    {
        return (bool) config('recon.modules.spotlight.enabled', true);
    }

    public function run(User $user, ReconContext $context): ReconResult
    {
        $result = $this->engine->spotlight($user->id, pruneRead: (bool) ($context->meta['prune_read'] ?? false));

        $dynamicLimit = ($context->unreadCount !== null)
            ? $this->engine->getDynamicLimit($context->unreadCount)
            : config('spotlight.limits.default', 4);

        return new ReconResult(
            module: $this->name(),
            signals: $result['items'] ?? [],
            resolvedAt: $result['generated_at'] ?? now()->toIso8601String(),
            fromCache: isset($result['generated_at']),
            meta: [
                'ids' => $result['ids'] ?? [],
                'dynamic_limit' => $dynamicLimit,
                'pending_count' => $result['pending_count'] ?? 0,
                'initial_count' => $result['initial_count'] ?? 0,
            ],
        );
    }
}
