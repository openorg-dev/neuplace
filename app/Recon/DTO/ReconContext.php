<?php

namespace App\Recon\DTO;

use App\Models\User;
use App\Services\Pulse\DTO\PulseDataset;

/**
 * Input context passed to the Recon Engine and shared with all active modules.
 *
 * Each module reads the fields it needs and ignores the rest.
 */
readonly class ReconContext
{
    public function __construct(
        public User $user,
        // For PulseModule; builds its own dataset when null
        public ?PulseDataset $pulseDataset = null,
        // For SpotlightModule; unread queue size
        public ?int $unreadCount = null,
        // For all modules; muted source IDs
        public array $mutedSourceIds = [],
        // For RelatedSourcesModule; operates in a single source's context and returns empty when null.
        public ?int $focusSourceId = null,
        // Extension point for module-specific key/value data
        public array $meta = [],
    ) {}
}
