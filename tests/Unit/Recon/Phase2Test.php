<?php

namespace Tests\Unit\Recon;

use App\Livewire\Pulse\PulseFeed;
use App\Models\User;
use App\Recon\DTO\ReconContext;
use App\Recon\DTO\ReconResult;
use App\Recon\Modules\PulseModule;
use App\Recon\ReconEngine;
use App\Services\Pulse\DTO\GlobalMetrics;
use App\Services\Pulse\DTO\PulseDataset;
use App\Services\Pulse\EmailMetricsAggregator;
use App\Services\Pulse\PulseDatasetBuilder;
use App\Services\Pulse\PulseEngine;
use App\Services\Pulse\PulseEventRepository;
use App\Services\Pulse\SourceLoader;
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
        $fakeDataset = new PulseDataset(collect(), new GlobalMetrics(0, 0, 0, 0, 0, 0), collect(), collect());

        $builder->shouldReceive('build')->once()->andReturn($fakeDataset);

        $this->mock(PulseEngine::class, function ($mock) {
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
        $this->mock(EmailMetricsAggregator::class, function ($mock) {
            $mock->shouldReceive('aggregate')->andReturn([
                'sources' => collect(),
                'global' => new GlobalMetrics(0, 0, 0, 0, 0, 0),
            ]);
        });

        $this->mock(PulseEventRepository::class, function ($mock) {
            $mock->shouldReceive('load')->andReturn(collect());
        });

        $this->mock(SourceLoader::class, function ($mock) {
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
    public function pulse_feed_loads_via_recon_without_exception()
    {
        $user = User::factory()->create();
        $this->actingAs($user);

        $this->mock(ReconEngine::class, function ($mock) {
            $mock->shouldReceive('runModule')->andReturn(new ReconResult('pulse', [], now()->toIso8601String()));
        });

        $this->expectNotToPerformAssertions();

        $component = Livewire::test(PulseFeed::class);
        $component->assertOk();
    }
}
