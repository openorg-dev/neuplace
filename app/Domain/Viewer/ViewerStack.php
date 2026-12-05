<?php

namespace App\Domain\Viewer;

class ViewerStack
{
    /** @var array<int, array> */
    public array $layers = [];

    public function push(array $layer): self
    {
        $this->layers[] = $layer;

        return $this;
    }

    public function toArray(): array
    {
        return $this->layers;
    }
}
