<?php

declare(strict_types=1);

namespace App\Services\Tagging\DTO;

use App\Helpers\SourceDescription;
use App\Models\Source;

/**
 * Public publisher metadata sent to the AI classifier.
 * Never includes user IDs, follow relationships, sender emails, subjects, or bodies.
 */
class ClassificationInput
{
    public function __construct(
        public readonly string $kind,
        public readonly ?string $name,
        public readonly ?string $domain = null,
        public readonly ?string $description = null,
    ) {}

    public static function fromSource(Source $source): self
    {
        return new self(
            kind: $source->origin?->value === 'youtube' ? 'youtube' : ($source->source_type?->value ?? 'email'),
            name: $source->source_name,
            domain: $source->primary_domain,
            // Strip contact details for rows saved before write-time stripping existed.
            description: filled($source->description)
                ? SourceDescription::withoutContactDetails($source->description)
                : $source->description,
        );
    }

    /**
     * Skip the provider call when there is no signal to classify.
     */
    public function isEmpty(): bool
    {
        return blank($this->name) && blank($this->domain) && blank($this->description);
    }

    /**
     * @return array<string, string|null>
     */
    public function toArray(): array
    {
        return [
            'kind' => $this->kind,
            'name' => $this->name,
            'domain' => $this->domain,
            'description' => $this->description,
        ];
    }
}
