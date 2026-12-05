<?php

namespace App\Contracts;

interface HtmlParserInterface
{
    public function load(string $html): void;

    public function find(string $selector): array;

    public function getText(string $selector): string;
}
