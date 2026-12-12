<?php

declare(strict_types=1);

namespace App\Services\Tagging\Contracts;

use App\Services\Ai\AiProviderConfig;
use App\Services\Tagging\DTO\ClassificationInput;
use App\Services\Tagging\DTO\ClassificationResult;

/**
 * Contract for classifying a source from closed topic and purpose lists.
 */
interface SourceClassifier
{
    public function classify(ClassificationInput $input, AiProviderConfig $config): ClassificationResult;

    /**
     * Identifier for the classifier implementation and provider configuration.
     */
    public function identifier(AiProviderConfig $config): string;
}
