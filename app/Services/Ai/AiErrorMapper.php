<?php

declare(strict_types=1);

namespace App\Services\Ai;

use App\Enums\AiConnectionProblem;
use App\Enums\AiProvider;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\RequestException;
use Prism\Prism\Exceptions\PrismException;
use Prism\Prism\Exceptions\PrismProviderOverloadedException;
use Prism\Prism\Exceptions\PrismRateLimitedException;
use Throwable;
use TypeError;

/**
 * Maps provider exceptions into fixed AiConnectionProblem codes.
 */
class AiErrorMapper
{
    public function map(Throwable $e, AiProvider $provider): AiConnectionProblem
    {
        if ($e instanceof PrismRateLimitedException) {
            return AiConnectionProblem::RateLimited;
        }

        if ($e instanceof PrismProviderOverloadedException) {
            return AiConnectionProblem::Overloaded;
        }

        if ($e instanceof ConnectionException) {
            return $this->mapConnectionException($e);
        }

        if ($e instanceof PrismException) {
            return $this->mapPrismException($e, $provider);
        }

        if ($e instanceof TypeError) {
            return $provider === AiProvider::Ollama
                ? AiConnectionProblem::WrongAddress
                : AiConnectionProblem::Unknown;
        }

        if ($e->getPrevious() instanceof ConnectionException) {
            return $this->mapConnectionException($e->getPrevious());
        }

        return AiConnectionProblem::Unknown;
    }

    private function mapConnectionException(ConnectionException $e): AiConnectionProblem
    {
        // cURL says "Operation timed out" once connected, "Connection timed out" when it never was.
        if (! str_contains($e->getMessage(), 'Operation timed out')) {
            return AiConnectionProblem::Unreachable;
        }

        return AiConnectionProblem::TimedOut;
    }

    private function mapPrismException(PrismException $e, AiProvider $provider): AiConnectionProblem
    {
        $previous = $e->getPrevious();

        if ($previous instanceof ConnectionException) {
            return $this->mapConnectionException($previous);
        }

        if ($previous instanceof RequestException && $previous->response !== null) {
            $status = $previous->response->getStatusCode();

            if ($status === 400) {
                // Gemini answers an invalid key with 400 instead of 401.
                $invalidKey = $provider === AiProvider::Gemini
                    && in_array('API_KEY_INVALID', (array) $previous->response->json('error.details.*.reason'), true);

                return $invalidKey
                    ? AiConnectionProblem::KeyRejected
                    : AiConnectionProblem::RequestRejected;
            }

            return match ($status) {
                401, 403 => AiConnectionProblem::KeyRejected,
                402 => AiConnectionProblem::OutOfCredit,
                404 => AiConnectionProblem::ModelNotFound,
                429 => AiConnectionProblem::RateLimited,
                default => AiConnectionProblem::ProviderError,
            };
        }

        return AiConnectionProblem::Unknown;
    }
}
