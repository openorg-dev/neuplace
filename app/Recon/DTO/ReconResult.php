<?php

namespace App\Recon\DTO;

/**
 * Standardized result returned by every ReconModule::run() call.
 *
 * $signals is intentionally an untyped array because each module's output
 * format differs (UpdateDTO[], Insight[], etc.) and Recon does not normalize them.
 */
readonly class ReconResult
{
    public function __construct(
        // Module name matching the key in config/recon.php
        public string $module,
        // Raw signals produced by the module (unnormalized)
        public array $signals,
        // ISO 8601 timestamp of computation
        public string $resolvedAt,
        // Whether served from cache or freshly computed
        public bool $fromCache = false,
        // Extra info on error or for debugging
        public array $meta = [],
    ) {}
}
