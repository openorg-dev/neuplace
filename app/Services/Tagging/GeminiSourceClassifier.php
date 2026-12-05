<?php

declare(strict_types=1);

namespace App\Services\Tagging;

use App\Services\Tagging\Contracts\SourceClassifier;
use App\Services\Tagging\DTO\ClassificationInput;
use App\Services\Tagging\DTO\ClassificationResult;
use Prism\Prism\Enums\Provider;
use Prism\Prism\Prism;
use Prism\Prism\Schema\EnumSchema;
use Prism\Prism\Schema\ObjectSchema;

/**
 * Classifies sources using Gemini structured output against closed
 * config/tagging.php enums.
 */
class GeminiSourceClassifier implements SourceClassifier
{
    private readonly string $model;

    public function __construct(
        private readonly TaggingVocabulary $vocabulary,
        ?string $model = null,
    ) {
        $this->model = $model ?? (string) config('tagging.model');
    }

    public function identifier(): string
    {
        return 'gemini:'.$this->model;
    }

    public function classify(ClassificationInput $input): ClassificationResult
    {
        if ($input->isEmpty()) {
            return new ClassificationResult(topic: null, purpose: null);
        }

        $startedAt = hrtime(true);

        try {
            $response = Prism::structured()
                ->using(Provider::Gemini, $this->model)
                // Use temperature 0 for deterministic classification.
                ->usingTemperature(0)
                ->withSchema($this->schema())
                ->withSystemPrompt($this->systemPrompt())
                ->withPrompt($this->userPrompt($input))
                ->asStructured();
        } catch (\Throwable $e) {
            return ClassificationResult::failed($e->getMessage(), $this->elapsedMs($startedAt));
        }

        $structured = $response->structured ?? [];

        return new ClassificationResult(
            topic: $this->vocabulary->normalizeTopic($structured['topic'] ?? null),
            purpose: $this->vocabulary->normalizePurpose($structured['purpose'] ?? null),
            latencyMs: $this->elapsedMs($startedAt),
            promptTokens: $response->usage->promptTokens ?? null,
            completionTokens: $response->usage->completionTokens ?? null,
        );
    }

    private function schema(): ObjectSchema
    {
        $unknown = [TaggingVocabulary::UNKNOWN];

        return new ObjectSchema(
            name: 'source_classification',
            description: 'One topic and one purpose for the source, or unknown.',
            properties: [
                new EnumSchema(
                    name: 'topic',
                    description: 'What the source is about.',
                    options: [...$this->vocabulary->topicKeys(), ...$unknown],
                ),
                new EnumSchema(
                    name: 'purpose',
                    description: 'What kind of thing the source is.',
                    options: [...$this->vocabulary->purposeKeys(), ...$unknown],
                ),
            ],
            requiredFields: ['topic', 'purpose'],
        );
    }

    private function systemPrompt(): string
    {
        $unknown = TaggingVocabulary::UNKNOWN;

        return <<<PROMPT
        You classify content sources for a feed reader. You are given only public
        publisher information: a display name, a domain, and a description.

        Assign at most one topic and at most one purpose, each chosen from the
        closed lists below. You may not invent values.

        Answer "{$unknown}" whenever the evidence is genuinely insufficient. A wrong
        label is worse than no label, so prefer "{$unknown}" over a guess.

        Two traps are common in this data and both call for judgement rather than
        "{$unknown}":

        1. The description often belongs to the hosting platform, not to the source.
           A newsletter on Ghost, Substack or beehiiv is described by that platform's
           marketing copy. Classify the source, not the platform, using the name.
        2. Large providers collapse to a single description. Many sources resolve to
           google.com with the description "Google". The name is then the only signal
           and is usually enough: "Google Search Console Team" is about SEO.

        TOPICS:
        {$this->vocabulary->topicBlock()}

        PURPOSES:
        {$this->vocabulary->purposeBlock()}
        PROMPT;
    }

    private function userPrompt(ClassificationInput $input): string
    {
        $lines = ['Source kind: '.$input->kind];

        if (filled($input->name)) {
            $lines[] = 'Name: '.$input->name;
        }

        if (filled($input->domain)) {
            $lines[] = 'Domain: '.$input->domain;
        }

        if (filled($input->description)) {
            $lines[] = 'Description: '.$input->description;
        } else {
            $lines[] = 'Description: (none available)';
        }

        return implode("\n", $lines);
    }

    private function elapsedMs(int|float $startedAt): int
    {
        return (int) round((hrtime(true) - $startedAt) / 1_000_000);
    }
}
