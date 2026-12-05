<?php

namespace App\Services\Pulse\DTO;

use App\Services\Pulse\Enums\RationaleType;

readonly class Insight
{
    /**
     * @param  string  $key  Unique identifier (e.g. 'burst_activity')
     * @param  int  $score  Sorting score for ranking (0-100)
     * @param  string  $title  The display category (e.g. 'Activity Spike')
     * @param  string  $description_key  Translation template key (e.g. 'pulse.activity.burst')
     * @param  string  $rationale_key  Translation rationale template key (e.g. 'pulse.activity.rationale.growth.high')
     * @param  array  $description_meta  Numerical/text data for description hydration
     * @param  array  $rationale_meta  Data for rationale hydration (e.g. ['ratio' => 2.3])
     * @param  RationaleType  $rationale_type  Categorization of the explainability logic
     * @param  string  $subjectType  Grammatical subject context (source, user, system)
     * @param  bool  $hasSource  Whether this insight is tied to a specific source
     */
    public function __construct(
        public string $key,
        public int $score,
        public string $title,
        public string $description_key,
        public string $rationale_key,
        public array $description_meta = [],
        public array $rationale_meta = [],
        public RationaleType $rationale_type = RationaleType::GENERIC,
        public string $subjectType = 'source',
        public bool $hasSource = true,
        public ?string $sourceName = null,
        public ?array $prefix = null,
        public ?string $icon = null,
        public ?string $highlight = null,
        public array $actions = [],
        public ?int $sourceId = null,
        public ?string $sourceSlug = null,
        public array $payload = [],
    ) {
        $this->validate();
    }

    /**
     * Enforces self-protecting architectural standards for every insight.
     * Fails-fast in development to prevent low-signal noise from reaching the UI.
     *
     * @throws \Exception
     */
    protected function validate(): void
    {
        // 1. Mandatory Presence
        if (empty($this->rationale_key)) {
            throw new \Exception("Insight '{$this->key}' MUST provide a rationale_key.");
        }

        // 2. Mathematical Signal Verification
        if ($this->rationale_type === RationaleType::GROWTH) {
            if (! isset($this->rationale_meta['ratio'])) {
                throw new \Exception("Growth-type insights MUST provide a 'ratio' in rationale_meta.");
            }

            $ratio = (float) $this->rationale_meta['ratio'];
            if ($ratio < 1.1) {
                throw new \Exception("Growth ratios MUST be >= 1.1x. Current ratio for '{$this->key}': {$ratio}x.");
            }
        }
    }
}
