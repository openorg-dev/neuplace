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
     * @param  array<int, mixed>  $collections
     */
    public function __construct(
        public int $userId,
        array $collections,
        public bool $includeEmailText = false,
        public bool $autoTaggingEnabled = true,
    ) {
        $vocabulary = app(TaggingVocabulary::class);

        $this->collections = array_values(array_unique(array_filter(
            $collections,
            function (mixed $collection) use ($vocabulary): bool {
                if (! is_string($collection)) {
                    return false;
                }

                if (in_array($collection, McpToken::FIXED_COLLECTIONS, true)) {
                    return true;
                }

                return $this->autoTaggingEnabled && $vocabulary->isValidTopic($collection);
            },
        )));
    }

    public function allowsCollection(?string $collection): bool
    {
        return is_string($collection) && in_array($collection, $this->collections, true);
    }

    public function isFixedCollection(string $collection): bool
    {
        return in_array($collection, McpToken::FIXED_COLLECTIONS, true);
    }
}
