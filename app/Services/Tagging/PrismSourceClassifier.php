<?php

declare(strict_types=1);

namespace App\Services\Tagging;

use App\Enums\AiConnectionProblem;
use App\Enums\AiProvider;
use App\Services\Ai\AiErrorMapper;
use App\Services\Ai\AiProviderConfig;
use App\Services\Tagging\Contracts\SourceClassifier;
use App\Services\Tagging\DTO\ClassificationInput;
use App\Services\Tagging\DTO\ClassificationResult;
use Prism\Prism\Prism;
use Prism\Prism\Schema\EnumSchema;
use Prism\Prism\Schema\ObjectSchema;
use Prism\Prism\Structured\PendingRequest;

/**
 * Classifies sources using Prism structured output against closed
 * config/tagging.php enums.
 */
class PrismSourceClassifier implements SourceClassifier
{
    /**
     * Ollama loads the model into memory on the first request, which can take
     * longer than the 30-second default. Must stay below ClassifySourceJob::$timeout.
     */
    private const OLLAMA_TIMEOUT_SECONDS = 55;

    public function __construct(
        private readonly TaggingVocabulary $vocabulary,
        private readonly AiErrorMapper $errorMapper = new AiErrorMapper,
    ) {}

    public function identifier(AiProviderConfig $config): string
    {
        return $config->provider->value.':'.($config->model ?? '');
    }

    public function classify(ClassificationInput $input, AiProviderConfig $config): ClassificationResult
    {
        if ($input->isEmpty()) {
            return new ClassificationResult(topic: null, purpose: null);
        }

        $startedAt = hrtime(true);

        if (! $config->isConfigured()) {
            return ClassificationResult::failed('AI is not configured', $this->elapsedMs($startedAt));
        }

        try {
            $response = $this->requestFor($input, $config)->asStructured();
        } catch (\Throwable $e) {
            return ClassificationResult::failed(
                $e->getMessage(),
                $this->elapsedMs($startedAt),
                $this->errorMapper->map($e, $config->provider),
            );
        }

        $structured = $response->structured ?? [];

        if (! is_array($structured) || (! array_key_exists('topic', $structured) && ! array_key_exists('purpose', $structured))) {
            return ClassificationResult::failed(
                'Invalid structured response',
                $this->elapsedMs($startedAt),
                AiConnectionProblem::UnexpectedResponse,
            );
        }

        return new ClassificationResult(
            topic: $this->vocabulary->normalizeTopic($this->stringOrNull($structured['topic'] ?? null)),
            purpose: $this->vocabulary->normalizePurpose($this->stringOrNull($structured['purpose'] ?? null)),
            latencyMs: $this->elapsedMs($startedAt),
            promptTokens: $response->usage->promptTokens ?? null,
            completionTokens: $response->usage->completionTokens ?? null,
            providerAnswered: true,
        );
    }

    public function requestFor(ClassificationInput $input, AiProviderConfig $config): PendingRequest
    {
        $providerConfig = $config->provider->requiresUrl()
            ? ['url' => $config->url ?? '']
            : ['api_key' => $config->apiKey ?? ''];

        $request = Prism::structured()
            ->using($config->provider->prismProvider(), $config->model ?? '', $providerConfig)
            // Temperature 0 keeps classification deterministic.
            ->usingTemperature(0);

        // A redirect could carry the API key header to another host.
        $clientOptions = ['allow_redirects' => false];

        if ($config->provider === AiProvider::Ollama) {
            $clientOptions['timeout'] = self::OLLAMA_TIMEOUT_SECONDS;
            // Reasoning models can think past the timeout before picking from a closed list.
            // Prism cannot turn this off on structured requests, so it is merged into the body.
            $clientOptions['json'] = ['think' => false];
        }

        return $request
            ->withClientOptions($clientOptions)
            ->withSchema($this->schema())
            ->withSystemPrompt($this->systemPrompt())
            ->withPrompt($this->userPrompt($input));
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

    /**
     * Providers without strict schema support can return any JSON type.
     */
    private function stringOrNull(mixed $value): ?string
    {
        return is_string($value) ? $value : null;
    }

    private function elapsedMs(int|float $startedAt): int
    {
        return (int) round((hrtime(true) - $startedAt) / 1_000_000);
    }
}
