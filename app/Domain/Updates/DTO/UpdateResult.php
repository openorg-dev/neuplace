<?php

namespace App\Domain\Updates\DTO;

use Illuminate\Support\Collection;

class UpdateResult
{
    public function __construct(
        public Collection $rawItems,
        public array $groups = [],
        public array $summary = [],
    ) {}
}
