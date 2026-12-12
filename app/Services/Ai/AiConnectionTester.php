<?php

declare(strict_types=1);

namespace App\Services\Ai;

use App\Services\Tagging\DTO\ClassificationInput;
use App\Services\Tagging\GeminiSourceClassifier;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\RequestException;
use Prism\Prism\Exceptions\PrismException;
use Prism\Prism\Exceptions\PrismProviderOverloadedException;
use Prism\Prism\Exceptions\PrismRateLimitedException;
use Throwable;

/**
 * Verifies a Gemini API key and model against a fixed synthetic source.
 *
 * Returns short fixed error messages instead of raw provider payloads.
 */
class AiConnectionTester
{
    public function __construct(
        private readonly GeminiSourceClassifier $classifier,
    ) {}

    /**
     * @return array{ok: bool, message: string}
     */
    public function test(string $apiKey, string $model): array
    {
        $input = new ClassificationInput(
            kind: 'rss',
            name: 'Example Engineering Blog',
            domain: 'example.com',
            description: 'Articles on software engineering and distributed systems.',
        );

        try {
            $this->classifier
                ->requestFor($input, $apiKey, $model)
                ->asStructured();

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
                'message' => 'Provider is temporarily unavailable.',
            ];
        } catch (ConnectionException) {
            return [
                'ok' => false,
                'message' => 'Could not reach Google Gemini.',
            ];
        } catch (PrismException $e) {
            return [
                'ok' => false,
                'message' => $this->mapPrismException($e),
            ];
        } catch (Throwable $e) {
            if ($e->getPrevious() instanceof ConnectionException) {
                return [
                    'ok' => false,
                    'message' => 'Could not reach Google Gemini.',
                ];
            }

            return [
                'ok' => false,
                'message' => 'Connection test failed.',
            ];
        }
    }

    private function mapPrismException(PrismException $e): string
    {
        $previous = $e->getPrevious();

        if ($previous instanceof ConnectionException) {
            return 'Could not reach Google Gemini.';
        }

        if ($previous instanceof RequestException && $previous->response !== null) {
            return match ($previous->response->getStatusCode()) {
                400, 401, 403 => 'API key was rejected.',
                404 => 'Model was not found.',
                429 => 'Quota or rate limit exceeded.',
                default => 'Provider returned an error.',
            };
        }

        return 'Connection test failed.';
    }
}
