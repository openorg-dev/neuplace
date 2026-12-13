<?php

declare(strict_types=1);

namespace App\Services\Ai;

use App\Enums\AiConnectionProblem;
use App\Services\Tagging\DTO\ClassificationInput;
use App\Services\Tagging\PrismSourceClassifier;
use App\Services\Tagging\TaggingVocabulary;
use Throwable;

/**
 * Verifies an AI provider configuration against a fixed synthetic source.
 *
 * Returns short fixed error messages instead of raw provider payloads.
 */
class AiConnectionTester
{
    public function __construct(
        private readonly PrismSourceClassifier $classifier,
        private readonly TaggingVocabulary $vocabulary,
        private readonly AiErrorMapper $errorMapper = new AiErrorMapper,
    ) {}

    /**
     * @return array{ok: bool, message: string, problem: ?AiConnectionProblem}
     */
    public function test(AiProviderConfig $config): array
    {
        $input = new ClassificationInput(
            kind: 'rss',
            name: 'Example Engineering Blog',
            domain: 'example.com',
            description: 'Articles on software engineering and distributed systems.',
        );

        try {
            $response = $this->classifier
                ->requestFor($input, $config)
                ->asStructured();

            $structured = $response->structured ?? [];
            $topic = $structured['topic'] ?? null;
            $purpose = $structured['purpose'] ?? null;

            if (! is_string($topic) || $this->vocabulary->normalizeTopic($topic) === null
                || ! is_string($purpose) || $this->vocabulary->normalizePurpose($purpose) === null) {
                $problem = AiConnectionProblem::UnexpectedResponse;

                return [
                    'ok' => false,
                    'message' => $problem->message($config->provider),
                    'problem' => $problem,
                ];
            }

            return [
                'ok' => true,
                'message' => 'Connection succeeded.',
                'problem' => null,
            ];
        } catch (Throwable $e) {
            $problem = $this->errorMapper->map($e, $config->provider);

            return [
                'ok' => false,
                'message' => $problem->message($config->provider),
                'problem' => $problem,
            ];
        }
    }
}
