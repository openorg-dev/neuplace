<?php

declare(strict_types=1);

namespace App\Mcp;

use App\Models\McpToken;
use App\Services\Tagging\TaggingVocabulary;

readonly class McpScope
{
    /**
     * @var list<string>
     */
    public array $collections;

    /**
     * @var list<string>
     */
    public array $pausedCollections;

    /**
     * @param  array<int, mixed>  $collections
     */
    public function __construct(
        public int $userId,
        array $collections,
        public bool $includeEmailText = false,
        public bool $autoTaggingEnabled = true,
    ) {
        $vocabulary = app(TaggingVocabulary::class);
        $active = [];
        $paused = [];

        foreach ($collections as $collection) {
            if (! is_string($collection)) {
                continue;
            }

            if (in_array($collection, McpToken::FIXED_COLLECTIONS, true)) {
                $active[] = $collection;

                continue;
            }

            if ($vocabulary->isValidTopic($collection)) {
                if ($this->autoTaggingEnabled) {
                    $active[] = $collection;
                } else {
                    $paused[] = $collection;
                }
            }
        }

        $this->collections = array_values(array_unique($active));
        $this->pausedCollections = array_values(array_unique($paused));
    }

    public function allowsCollection(?string $collection): bool
    {
        return is_string($collection) && in_array($collection, $this->collections, true);
    }

    public function isPausedCollection(?string $collection): bool
    {
        return is_string($collection) && in_array($collection, $this->pausedCollections, true);
    }

    public function isFixedCollection(string $collection): bool
    {
        return in_array($collection, McpToken::FIXED_COLLECTIONS, true);
    }
}
