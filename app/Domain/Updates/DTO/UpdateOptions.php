<?php

namespace App\Domain\Updates\DTO;

class UpdateOptions
{
    public function __construct(
        public int $limit = 0,
        public bool $includeRead = false,
        public ?string $cursor = null,
        public ?string $sourceType = null,
    ) {}
}
