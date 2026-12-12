<?php

declare(strict_types=1);

namespace App\Enums;

use Prism\Prism\Enums\Provider;

enum AiProvider: string
{
    case Gemini = 'gemini';
    case OpenAI = 'openai';
    case Anthropic = 'anthropic';
    case Ollama = 'ollama';

    public function label(): string
    {
        return match ($this) {
            self::Gemini => 'Google Gemini',
            self::OpenAI => 'OpenAI',
            self::Anthropic => 'Anthropic',
            self::Ollama => 'Ollama',
        };
    }

    public function prismProvider(): Provider
    {
        return match ($this) {
            self::Gemini => Provider::Gemini,
            self::OpenAI => Provider::OpenAI,
            self::Anthropic => Provider::Anthropic,
            self::Ollama => Provider::Ollama,
        };
    }

    public function defaultModel(): ?string
    {
        return match ($this) {
            self::Gemini => (string) (config('tagging.model') ?: 'gemini-4-hydrogen'),
            self::OpenAI => 'gpt-6-luna',
            self::Anthropic => 'claude-haiku-5-5',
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

    public function sendsTemperature(): bool
    {
        return match ($this) {
            self::Gemini, self::Ollama => true,
            self::OpenAI, self::Anthropic => false,
        };
    }

    public function recipient(): string
    {
        return match ($this) {
            self::Gemini => "Google's Gemini",
            self::OpenAI => 'OpenAI',
            self::Anthropic => 'Anthropic',
            self::Ollama => 'the Ollama server your instance owner set up',
        };
    }
}
