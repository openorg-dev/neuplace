<?php

namespace App\Services\Parsers;

use App\Contracts\HtmlParserInterface;
use Toxageek\LaravelHtmlDom\LaravelHtmlDom;

class ToxageekParser implements HtmlParserInterface
{
    protected $dom;

    public function load(string $html): void
    {
        $this->dom = LaravelHtmlDom::str_get_html($html);
    }

    public function find(string $selector): array
    {
        if (! $this->dom) {
            return [];
        }
        $elements = $this->dom->find($selector);

        return iterator_to_array($elements);
    }

    public function getText(string $selector): string
    {
        $elements = $this->find($selector);

        return $elements[0]->plaintext ?? '';
    }
}
