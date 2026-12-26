<?php

namespace Tests\Unit\Recon;

use App\Livewire\Sources\SourceSpotlight;
use App\Models\User;
use App\Recon\DTO\ReconContext;
use App\Recon\DTO\ReconResult;
use App\Recon\ReconEngine;
use App\Services\Presenters\SourceSpotlightPresenter;
use App\Services\Pulse\DTO\GlobalMetrics;
use App\Services\Pulse\DTO\PulseDataset;
use App\Services\Pulse\PulseDatasetBuilder;
use App\Services\Pulse\PulseEngine;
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

        $this->mock(ReconEngine::class, function ($mock) {
            $mock->shouldReceive('runModule')->andReturn(new ReconResult('source-spotlight', [], now()->toIso8601String()));
        });

        Livewire::test(SourceSpotlight::class)->assertOk();
    }

    #[Test]
    public function recon_engine_runs_all_three_modules_together()
    {
        $this->mock(PulseEngine::class, function ($mock) {
            $mock->shouldReceive('run')->andReturn(collect([]));
        });
        $this->mock(PulseDatasetBuilder::class, function ($mock) {
            $mock->shouldReceive('build')->andReturn(new PulseDataset(collect(), new GlobalMetrics(0, 0, 0, 0, 0, 0), collect(), collect()));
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

        $this->assertArrayNotHasKey('spotlight', $results);
        $this->assertArrayHasKey('pulse', $results);
        $this->assertArrayHasKey('source-spotlight', $results);
    }
}
