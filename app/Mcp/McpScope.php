<?php

declare(strict_types=1);

namespace App\Mcp;

use App\Services\Tagging\TaggingVocabulary;

readonly class McpScope
{
    /**
     * @var list<string>
     */
    public array $topics;

    /**
     * @param  array<int, mixed>  $topics
     */
    public function __construct(
        public int $userId,
        array $topics,
        public bool $includeEmailText = false,
    ) {
        $vocabulary = app(TaggingVocabulary::class);

        $this->topics = array_values(array_unique(array_filter(
            $topics,
            static fn (mixed $topic): bool => is_string($topic) && $vocabulary->isValidTopic($topic),
        )));
    }

    public function allowsTopic(?string $topic): bool
    {
        return is_string($topic) && in_array($topic, $this->topics, true);
    }
}
