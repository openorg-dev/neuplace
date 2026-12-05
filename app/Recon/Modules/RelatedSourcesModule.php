<?php

declare(strict_types=1);

namespace App\Recon\Modules;

use App\Models\User;
use App\Recon\Contracts\ReconModule;
use App\Recon\DTO\ReconContext;
use App\Recon\DTO\ReconResult;
use App\Services\RelatedSourcesService;

/**
 * Returns recent updates from the user's other sources on the same topic as the focused source.
 *
 * Operates in the context of a single source (requires ReconContext::$focusSourceId) and is
 * invoked on demand via ReconEngine::runModule(). Includes the empty reason in meta so the UI
 * can distinguish "disabled", "still processing", and "no single topic".
 */
class RelatedSourcesModule implements ReconModule
{
    public function __construct(
        private readonly RelatedSourcesService $service,
    ) {}

    public function name(): string
    {
        return 'related-sources';
    }

    public function version(): string
    {
        return 'v1.0';
    }

    public function isEnabled(): bool
    {
        return (bool) config('recon.modules.related-sources.enabled', false);
    }

    public function run(User $user, ReconContext $context): ReconResult
    {
        if ($context->focusSourceId === null) {
            return $this->result([], ['reason' => 'no_focus_source']);
        }

        try {
            $related = $this->service->updatesFromRelatedSources(
                $user,
                $context->focusSourceId,
                (int) config('recon.modules.related-sources.limit', 5),
            );
        } catch (\Throwable $e) {
            report($e);

            return $this->result([], [
                'reason' => 'error',
                'error' => $e->getMessage(),
                'source_id' => $context->focusSourceId,
            ]);
        }

        return $this->result($related['updates'], [
            'reason' => $related['reason'],
            'topic' => $related['topic'],
            'topic_label' => $related['topic_label'],
            'source_id' => $context->focusSourceId,
        ]);
    }

    /**
     * @param  array<int, array<string, mixed>>  $signals
     * @param  array<string, mixed>  $meta
     */
    private function result(array $signals, array $meta): ReconResult
    {
        return new ReconResult(
            module: $this->name(),
            signals: $signals,
            resolvedAt: now()->toIso8601String(),
            meta: $meta,
        );
    }
}
