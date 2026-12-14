<?php

declare(strict_types=1);

namespace App\Enums;

use Prism\Prism\Enums\Provider;

enum AiProvider: string
{
    // Settings lists the providers in this order: the free, local one comes first.
    case Ollama = 'ollama';
    case Gemini = 'gemini';

    public function label(): string
    {
        return match ($this) {
            self::Gemini => 'Google Gemini',
            self::Ollama => 'Ollama',
        };
    }

    public function prismProvider(): Provider
    {
        return match ($this) {
            self::Gemini => Provider::Gemini,
            self::Ollama => Provider::Ollama,
        };
    }

    public function defaultModel(): ?string
    {
        return match ($this) {
            self::Gemini => (string) (config('tagging.model') ?: 'gemini-3.5-flash-lite'),
            self::Ollama => null,
        };
    }

    public function requiresKey(): bool
    {
        return $this !== self::Ollama;
    }

    public function requiresUrl(): bool
    {
        return $this === self::Ollama;
    }

    public function requiresModel(): bool
    {
        return $this === self::Ollama;
    }

    public function recipient(): string
    {
        return match ($this) {
            self::Gemini => "Google's Gemini",
            self::Ollama => 'the Ollama server your instance owner set up',
        };
    }
}
