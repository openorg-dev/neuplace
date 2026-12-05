<?php

// fallback parser

namespace App\Services\Parsers;

use App\Contracts\HtmlParserInterface;

class DummyParser implements HtmlParserInterface
{
    public function load(string $html): void {}

    public function find(string $selector): array
    {
        return [];
    }

    public function getText(string $selector): string
    {
        return '';
    }
}
