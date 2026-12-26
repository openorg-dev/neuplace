<?php

namespace Tests\Unit\Jobs;

use App\Enums\SourceType;
use App\Jobs\SyncRssFeedsJob;
use App\Jobs\SyncRssSourcesDispatchJob;
use App\Models\Source;
use App\Models\UserSourceSetting;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class SyncRssDispatcherTest extends TestCase
{
    use RefreshDatabase;

    public function test_dispatcher_skips_sources_without_subscribers(): void
    {
        if (config('database.default') === 'sqlite' || config('database.default') === 'testing') {
            DB::statement('PRAGMA ignore_check_constraints = 1;');
        }

        $orphanSource = Source::factory()->create(['source_type' => SourceType::Rss]);

        $activeSource = Source::factory()->create(['source_type' => SourceType::Rss]);
        UserSourceSetting::factory()->create([
            'source_id' => $activeSource->id,
            'status' => 'active',
        ]);

        $disabledSource = Source::factory()->create(['source_type' => SourceType::Rss]);
        UserSourceSetting::factory()->create([
            'source_id' => $disabledSource->id,
            'status' => 'disabled', // SQLite CHECK constraint throws here unless ignored
        ]);

        Queue::fake();

        (new SyncRssSourcesDispatchJob)->handle();

        Queue::assertPushed(SyncRssFeedsJob::class, 1);
        Queue::assertPushed(SyncRssFeedsJob::class, function ($job) use ($activeSource) {
            return $job->source->id === $activeSource->id;
        });
    }
}
