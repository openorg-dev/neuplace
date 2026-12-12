<?php

declare(strict_types=1);

namespace App\Services\Ai;

use App\Enums\AiProvider;
use App\Services\Tagging\DTO\ClassificationInput;
use App\Services\Tagging\PrismSourceClassifier;
use App\Services\Tagging\TaggingVocabulary;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\RequestException;
use Prism\Prism\Exceptions\PrismException;
use Prism\Prism\Exceptions\PrismProviderOverloadedException;
use Prism\Prism\Exceptions\PrismRateLimitedException;
use Throwable;
use TypeError;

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
    ) {}

    /**
     * @return array{ok: bool, message: string}
     */
    public function test(AiProviderConfig $config): array
    {
        $input = new ClassificationInput(
            kind: 'rss',
            name: 'Example Engineering Blog',
            domain: 'example.com',
            description: 'Articles on software engineering and distributed systems.',
        );

        $label = $config->provider->label();

        try {
            $response = $this->classifier
                ->requestFor($input, $config)
                ->asStructured();

            $structured = $response->structured ?? [];
            $topic = $structured['topic'] ?? null;
            $purpose = $structured['purpose'] ?? null;

            if (! is_string($topic) || $this->vocabulary->normalizeTopic($topic) === null
                || ! is_string($purpose) || $this->vocabulary->normalizePurpose($purpose) === null) {
                return [
                    'ok' => false,
                    'message' => "{$label} returned an unexpected response.",
                ];
            }

            return [
                'ok' => true,
                'message' => 'Connection succeeded.',
            ];
        } catch (PrismRateLimitedException) {
            return [
                'ok' => false,
                'message' => 'Quota or rate limit exceeded.',
            ];
        } catch (PrismProviderOverloadedException) {
            return [
                'ok' => false,
                'message' => "{$label} is temporarily unavailable.",
            ];
        } catch (ConnectionException) {
            return [
                'ok' => false,
                'message' => "Could not reach {$label}.",
            ];
        } catch (PrismException $e) {
            return [
                'ok' => false,
                'message' => $this->mapPrismException($e, $config->provider),
            ];
        } catch (TypeError) {
            if ($config->provider === AiProvider::Ollama) {
                return [
                    'ok' => false,
                    'message' => 'Wrong Ollama address.',
                ];
            }

            return [
                'ok' => false,
                'message' => "Connection test with {$label} failed.",
            ];
        } catch (Throwable $e) {
            if ($e->getPrevious() instanceof ConnectionException) {
                return [
                    'ok' => false,
                    'message' => "Could not reach {$label}.",
                ];
            }

            return [
                'ok' => false,
                'message' => "Connection test with {$label} failed.",
            ];
        }
    }

    private function mapPrismException(PrismException $e, AiProvider $provider): string
    {
        $label = $provider->label();
        $previous = $e->getPrevious();

        if ($previous instanceof ConnectionException) {
            return "Could not reach {$label}.";
        }

        if ($previous instanceof RequestException && $previous->response !== null) {
            $status = $previous->response->getStatusCode();

            if ($status === 400) {
                // Gemini answers an invalid key with 400 instead of 401.
                $invalidKey = $provider === AiProvider::Gemini
                    && in_array('API_KEY_INVALID', (array) $previous->response->json('error.details.*.reason'), true);

                return $invalidKey
                    ? 'API key was rejected.'
                    : 'The provider rejected the request.';
            }

            return match ($status) {
                401, 403 => 'API key was rejected.',
                404 => 'Model was not found.',
                429 => 'Quota or rate limit exceeded.',
                default => "{$label} returned an error.",
            };
        }

        return "Connection test with {$label} failed.";
    }
}
