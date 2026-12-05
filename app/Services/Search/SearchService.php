<?php

namespace App\Services\Search;

class SearchService
{
    public function sources(): SourceSearchService
    {
        return app(SourceSearchService::class);
    }

    public function updates(): UpdateSearchService
    {
        return app(UpdateSearchService::class);
    }

    // public function recently-read(): RecentlyReadSearchService
    // {
    //   return app(RecentlyReadSearchService::class);
    // }

    // public function reminder(): ReminderSearchService
    // {
    //   return app(ReminderSearchService::class);
    // }
}
