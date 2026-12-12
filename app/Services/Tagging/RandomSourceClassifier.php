<?php

declare(strict_types=1);

namespace App\Services\Tagging;

use App\Services\Ai\AiProviderConfig;
use App\Services\Tagging\Contracts\SourceClassifier;
use App\Services\Tagging\DTO\ClassificationInput;
use App\Services\Tagging\DTO\ClassificationResult;
use Illuminate\Support\Arr;

/**
 * Random classifier for local development and tests when no AI provider is available.
 */
class RandomSourceClassifier implements SourceClassifier
{
    public function __construct(
        private readonly TaggingVocabulary $vocabulary,
    ) {}

    public function identifier(AiProviderConfig $config): string
    {
        return 'random';
    }

    public function classify(ClassificationInput $input, AiProviderConfig $config): ClassificationResult
    {
        $topics = $this->vocabulary->topicKeys();
        $purposes = $this->vocabulary->purposeKeys();

        return new ClassificationResult(
            topic: $topics !== [] ? Arr::random($topics) : null,
            purpose: $purposes !== [] ? Arr::random($purposes) : null,
        );
    }
}
