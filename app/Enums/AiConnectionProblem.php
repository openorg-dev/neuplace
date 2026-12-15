<?php

declare(strict_types=1);

namespace App\Enums;

enum AiConnectionProblem: string
{
    case KeyRejected = 'key_rejected';
    case ModelNotFound = 'model_not_found';
    case OutOfCredit = 'out_of_credit';
    case RequestRejected = 'request_rejected';
    case Unreachable = 'unreachable';
    case TimedOut = 'timed_out';
    case WrongAddress = 'wrong_address';
    case UnexpectedResponse = 'unexpected_response';
    case ProviderError = 'provider_error';
    case RateLimited = 'rate_limited';
    case Overloaded = 'overloaded';
    case Unknown = 'unknown';

    public function message(AiProvider $provider): string
    {
        $label = $provider->label();

        return match ($this) {
            self::KeyRejected => 'API key was rejected.',
            self::ModelNotFound => 'Model was not found.',
            self::OutOfCredit => "Your {$label} credit has run out. Add credit, then test again.",
            self::RequestRejected => 'The provider rejected the request.',
            self::Unreachable => "Could not reach {$label}.",
            self::TimedOut => $provider === AiProvider::Ollama
                ? 'Ollama did not answer in time. The model may still be loading; try again.'
                : "{$label} did not answer in time.",
            self::WrongAddress => 'Wrong Ollama address.',
            self::UnexpectedResponse => "{$label} returned an unexpected response.",
            self::ProviderError => "{$label} returned an error.",
            self::RateLimited => 'Quota or rate limit exceeded.',
            self::Overloaded => "{$label} is temporarily unavailable.",
            self::Unknown => "Connection test with {$label} failed.",
        };
    }

    public function isRejection(): bool
    {
        return match ($this) {
            self::KeyRejected, self::ModelNotFound, self::OutOfCredit => true,
            default => false,
        };
    }

    public function isTemporary(): bool
    {
        return match ($this) {
            self::RateLimited, self::Overloaded => true,
            default => false,
        };
    }

    public function isConnectionWide(): bool
    {
        return match ($this) {
            self::KeyRejected, self::ModelNotFound, self::OutOfCredit, self::Unreachable, self::WrongAddress => true,
            default => false,
        };
    }
}
