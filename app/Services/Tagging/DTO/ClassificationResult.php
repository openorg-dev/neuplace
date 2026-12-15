<?php

declare(strict_types=1);

namespace App\Services\Tagging\DTO;

use App\Enums\AiConnectionProblem;

/**
 * Classification outcome; null topic or purpose is valid when evidence is insufficient.
 */
class ClassificationResult
{
    public function __construct(
        public readonly ?string $topic,
        public readonly ?string $purpose,
        public readonly int $latencyMs = 0,
        public readonly ?int $promptTokens = null,
        public readonly ?int $completionTokens = null,
        public readonly ?string $error = null,
        public readonly ?AiConnectionProblem $problem = null,
        public readonly bool $providerAnswered = false,
    ) {}

    public static function failed(string $error, int $latencyMs = 0, ?AiConnectionProblem $problem = null): self
    {
        return new self(topic: null, purpose: null, latencyMs: $latencyMs, error: $error, problem: $problem);
    }

    public function isFailure(): bool
    {
        return $this->error !== null;
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'topic' => $this->topic,
            'purpose' => $this->purpose,
            'latency_ms' => $this->latencyMs,
            'prompt_tokens' => $this->promptTokens,
            'completion_tokens' => $this->completionTokens,
            'error' => $this->error,
        ];
    }
}
