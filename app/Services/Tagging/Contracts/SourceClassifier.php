<?php

declare(strict_types=1);

namespace App\Services\Tagging\Contracts;

use App\Services\Tagging\DTO\ClassificationInput;
use App\Services\Tagging\DTO\ClassificationResult;

/**
 * Contract for classifying a source from closed topic and purpose lists.
 */
interface SourceClassifier
{
    public function classify(ClassificationInput $input): ClassificationResult;

    /**
     * Identifier for the classifier implementation.
     */
    public function identifier(): string;
}
