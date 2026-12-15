<?php

declare(strict_types=1);

namespace App\Services\Ai;

use App\Enums\AiConnectionProblem;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;

/**
 * Fetches the list of installed models from a local Ollama server.
 */
class OllamaModels
{
    private const int CONNECT_TIMEOUT_SECONDS = 3;

    private const int TIMEOUT_SECONDS = 5;

    private const int MAX_MODELS = 200;

    private const int MAX_NAME_LENGTH = 200;

    private const string NAME_PATTERN = '/^[A-Za-z0-9._:\/-]+$/D';

    /**
     * @return array{models: list<string>, problem: ?AiConnectionProblem}
     */
    public function list(string $url): array
    {
        $endpoint = rtrim($url, '/').'/api/tags';

        try {
            $response = Http::connectTimeout(self::CONNECT_TIMEOUT_SECONDS)
                ->timeout(self::TIMEOUT_SECONDS)
                ->withoutRedirecting()
                ->get($endpoint);
        } catch (ConnectionException) {
            return ['models' => [], 'problem' => AiConnectionProblem::Unreachable];
        }

        $status = $response->status();

        if ($status === 404) {
            return ['models' => [], 'problem' => AiConnectionProblem::WrongAddress];
        }

        if ($status >= 400) {
            return ['models' => [], 'problem' => AiConnectionProblem::ProviderError];
        }

        $data = $response->json();

        if (! is_array($data) || ! array_key_exists('models', $data) || ! is_array($data['models'])) {
            return ['models' => [], 'problem' => AiConnectionProblem::WrongAddress];
        }

        if ($status >= 300) {
            return ['models' => [], 'problem' => AiConnectionProblem::ProviderError];
        }

        $models = [];
        $seen = [];

        foreach ($data['models'] as $entry) {
            if (! is_array($entry)) {
                continue;
            }

            $name = $entry['name'] ?? null;

            if (! is_string($name)
                || strlen($name) > self::MAX_NAME_LENGTH
                || preg_match(self::NAME_PATTERN, $name) !== 1) {
                continue;
            }

            if (isset($seen[$name])) {
                continue;
            }

            $seen[$name] = true;
            $models[] = $name;

            if (count($models) >= self::MAX_MODELS) {
                break;
            }
        }

        return ['models' => $models, 'problem' => null];
    }
}
