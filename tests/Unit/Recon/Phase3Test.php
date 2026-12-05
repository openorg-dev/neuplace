<?php

namespace Tests\Unit\Recon;

use App\Models\User;
use App\Recon\DTO\ReconContext;
use App\Recon\DTO\ReconResult;
use App\Recon\ReconEngine;
use App\Services\Presenters\SourceSpotlightPresenter;
use App\Services\SourceSpotlightService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class Phase3Test extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function source_spotlight_module_is_enabled_and_registered()
    {
        $registry = app(ReconEngine::class)->registry();
        $module = collect($registry)->firstWhere('name', 'source-spotlight');

        $this->assertNotNull($module);
        $this->assertTrue($module['enabled']);
        $this->assertEquals('v1.0', $module['version']);
    }

    #[Test]
    public function source_spotlight_module_returns_recon_result()
    {
        $user = User::factory()->create();
        $context = new ReconContext(user: $user);

        $result = app(ReconEngine::class)->runModule('source-spotlight', $user, $context);

        $this->assertInstanceOf(ReconResult::class, $result);
        $this->assertEquals('source-spotlight', $result->module);
        $this->assertIsArray($result->signals);
    }

    #[Test]
    public function source_spotlight_signals_match_direct_service_call()
    {
        $user = User::factory()->create();

        $this->mock(SourceSpotlightService::class, function ($mock) {
            $mock->shouldReceive('getForUser')->andReturn([
                'sources' => collect([(object) ['id' => 1]]),
                'overflowCount' => 0,
            ]);
        });

        $this->mock(SourceSpotlightPresenter::class, function ($mock) {
            $mock->shouldReceive('present')->andReturn([['id' => 1, 'name' => 'Test Source']]);
        });

        $context = new ReconContext(user: $user);
        $result = app(ReconEngine::class)->runModule('source-spotlight', $user, $context);

        $direct = app(SourceSpotlightService::class)->getForUser($user->id, 12);
        $directPresented = app(SourceSpotlightPresenter::class)->present($direct['sources'] ?? collect(), $user);

        $this->assertEquals(count($directPresented), count($result->signals));
    }

    #[Test]
    public function source_spotlight_livewire_component_renders_without_exception()
    {
        $user = User::factory()->create();
        $this->actingAs($user);

        $this->mock(\App\Recon\ReconEngine::class, function ($mock) {
            $mock->shouldReceive('runModule')->andReturn(new ReconResult('source-spotlight', [], now()->toIso8601String()));
        });

        Livewire::test(\App\Livewire\Sources\SourceSpotlight::class)->assertOk();
    }

    #[Test]
    public function recon_engine_runs_all_three_modules_together()
    {
        $this->mock(\App\Domain\Updates\SpotlightEngine::class, function ($mock) {
            $mock->shouldReceive('spotlight')->andReturn(['items' => []]);
        });
        $this->mock(\App\Services\Pulse\PulseEngine::class, function ($mock) {
            $mock->shouldReceive('run')->andReturn(collect([]));
        });
        $this->mock(\App\Services\Pulse\PulseDatasetBuilder::class, function ($mock) {
            $mock->shouldReceive('build')->andReturn(new \App\Services\Pulse\DTO\PulseDataset(collect(), new \App\Services\Pulse\DTO\GlobalMetrics(0, 0, 0, 0, 0, 0), collect(), collect()));
        });
        $this->mock(SourceSpotlightService::class, function ($mock) {
            $mock->shouldReceive('getForUser')->andReturn(['sources' => collect(), 'overflowCount' => 0]);
        });
        $this->mock(SourceSpotlightPresenter::class, function ($mock) {
            $mock->shouldReceive('present')->andReturn([]);
        });

        $user = User::factory()->create();
        $context = new ReconContext(user: $user);

        $results = app(ReconEngine::class)->run($user, $context);

        $this->assertArrayHasKey('spotlight', $results);
        $this->assertArrayHasKey('pulse', $results);
        $this->assertArrayHasKey('source-spotlight', $results);
    }

    #[Test]
    public function remove_item_from_cache_removes_single_item_from_snapshot()
    {
        $userId = 1;
        $engine = app(\App\Domain\Updates\SpotlightEngine::class);

        \App\Cache\SpotlightSnapshotCache::put($userId, [
            'items' => [
                ['id' => 10, 'type' => 'update', 'subject' => 'Test'],
                ['id' => 20, 'type' => 'update', 'subject' => 'Test 2'],
            ],
            'ids' => [10, 20],
            'generated_at' => now()->toIso8601String(),
        ]);

        $engine->removeItemFromCache($userId, 10);

        $snap = \App\Cache\SpotlightSnapshotCache::get($userId);
        $this->assertCount(1, $snap['items']);
        $this->assertEquals(20, $snap['items'][0]['id']);
        $this->assertNotContains(10, $snap['ids']);
    }

    #[Test]
    public function remove_item_from_cache_handles_burst_cards_correctly()
    {
        $userId = 1;
        $engine = app(\App\Domain\Updates\SpotlightEngine::class);
        \App\Cache\SpotlightSnapshotCache::put($userId, [
            'items' => [
                [
                    'type' => 'burst',
                    'count' => 2,
                    'items' => [
                        ['id' => 30, 'type' => 'update'],
                        ['id' => 40, 'type' => 'update'],
                    ],
                ],
            ],
            'ids' => [30, 40],
            'generated_at' => now()->toIso8601String(),
        ]);

        $engine->removeItemFromCache($userId, 30);

        $snap = \App\Cache\SpotlightSnapshotCache::get($userId);
        $this->assertCount(1, $snap['items']);
        $this->assertCount(1, $snap['items'][0]['items']);
        $this->assertEquals(40, $snap['items'][0]['items'][0]['id']);
        $this->assertNotContains(30, $snap['ids']);

        $engine->removeItemFromCache($userId, 40);
        $snap2 = \App\Cache\SpotlightSnapshotCache::get($userId);
        $this->assertCount(0, $snap2['items']);
        $this->assertEmpty($snap2['ids']);
    }
}
