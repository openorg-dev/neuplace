<?php

namespace App\Contracts;

use App\Models\Source;
use Illuminate\Support\Collection;

interface FeedProvider
{
    /**
     * Fetches items from the source and returns a collection of pre-formatted
     * FeedItem array structures ready to be saved into extracted_emails table.
     */
    public function fetch(Source $source): Collection;
}
