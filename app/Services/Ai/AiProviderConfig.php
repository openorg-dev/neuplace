<?php

declare(strict_types=1);

namespace App\Services\Ai;

use App\Enums\AiProvider;

/**
 * Resolved configuration for a single AI provider.
 *
 * Must never be logged or stored in Livewire component state.
 */
final readonly class AiProviderConfig
{
    /**
     * @param  'settings'|'env'|null  $origin
     */
    public function __construct(
        public AiProvider $provider,
        public ?string $apiKey,
        public ?string $url,
        public ?string $model,
        public ?string $origin,
        public bool $undecryptable,
    ) {}

    public function isConfigured(): bool
    {
        if ($this->provider->requiresKey() && ($this->apiKey === null || $this->apiKey === '')) {
            return false;
        }

        if ($this->provider->requiresUrl() && ($this->url === null || $this->url === '')) {
            return false;
        }

        if ($this->provider->requiresModel() && ($this->model === null || $this->model === '')) {
            return false;
        }

        return $this->model !== null && $this->model !== '';
    }
}
