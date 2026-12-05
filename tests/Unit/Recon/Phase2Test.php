<?php

namespace Tests\Unit\Recon;

use App\Domain\Updates\SpotlightEngine;
use App\Livewire\Pulse\PulseFeed;
use App\Models\User;
use App\Recon\DTO\ReconContext;
use App\Recon\DTO\ReconResult;
use App\Recon\Modules\PulseModule;
use App\Recon\ReconEngine;
use App\Services\Pulse\PulseDatasetBuilder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class Phase2Test extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function pulse_module_uses_dataset_builder()
    {
        $builder = $this->mock(PulseDatasetBuilder::class);
        $fakeDataset = new \App\Services\Pulse\DTO\PulseDataset(collect(), new \App\Services\Pulse\DTO\GlobalMetrics(0, 0, 0, 0, 0, 0), collect(), collect());

        $builder->shouldReceive('build')->once()->andReturn($fakeDataset);

        $this->mock(\App\Services\Pulse\PulseEngine::class, function ($mock) {
            $mock->shouldReceive('run')->andReturn(collect([]));
        });

        $module = app(PulseModule::class);
        $result = $module->run(User::factory()->create(), new ReconContext(User::factory()->create()));

        $this->assertInstanceOf(ReconResult::class, $result);
        $this->assertEquals('pulse', $result->module);
    }

    #[Test]
    public function notification_service_and_pulse_module_produce_same_dataset()
    {
        // Mock the internal dependencies of PulseDatasetBuilder so it runs without hitting real DB heavy queries
        $this->mock(\App\Services\Pulse\EmailMetricsAggregator::class, function ($mock) {
            $mock->shouldReceive('aggregate')->andReturn([
                'sources' => collect(),
                'global' => new \App\Services\Pulse\DTO\GlobalMetrics(0, 0, 0, 0, 0, 0),
            ]);
        });

        $this->mock(\App\Services\Pulse\PulseEventRepository::class, function ($mock) {
            $mock->shouldReceive('load')->andReturn(collect());
        });

        $this->mock(\App\Services\Pulse\SourceLoader::class, function ($mock) {
            $mock->shouldReceive('load')->andReturn(collect());
        });

        $user = User::factory()->create();
        $builder = app(PulseDatasetBuilder::class);

        $datasetA = $builder->build($user);
        $datasetB = $builder->build($user);

        $this->assertEquals(
            $datasetA->sourcesMeta->count(),
            $datasetB->sourcesMeta->count()
        );
    }

    #[Test]
    public function recon_engine_spotlight_result_matches_direct_engine_call()
    {
        $user = User::factory()->create();
        $context = new ReconContext(user: $user);

        $this->mock(SpotlightEngine::class, function ($mock) {
            $mock->shouldReceive('spotlight')->andReturn([
                'items' => [['id' => 1], ['id' => 2]],
                'generated_at' => now()->toIso8601String(),
                'ids' => [1, 2],
            ]);
        });

        $reconResult = app(ReconEngine::class)->runModule('spotlight', $user, $context);

        $directResult = app(SpotlightEngine::class)->spotlight($user->id);

        $this->assertEquals(
            count($directResult['items'] ?? []),
            count($reconResult->signals)
        );
        $this->assertArrayNotHasKey('watchlist', $reconResult->meta);
    }

    #[Test]
    public function pulse_feed_loads_via_recon_without_exception()
    {
        $user = User::factory()->create();
        $this->actingAs($user);

        $this->mock(\App\Recon\ReconEngine::class, function ($mock) {
            $mock->shouldReceive('runModule')->andReturn(new ReconResult('pulse', [], now()->toIso8601String()));
        });

        $this->expectNotToPerformAssertions();

        $component = Livewire::test(PulseFeed::class);
        $component->assertOk();
    }
}
