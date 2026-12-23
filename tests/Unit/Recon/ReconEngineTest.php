<?php

namespace Tests\Unit\Recon;

use App\Models\User;
use App\Recon\Contracts\ReconModule;
use App\Recon\DTO\ReconContext;
use App\Recon\DTO\ReconResult;
use App\Recon\Modules\PulseModule;
use App\Recon\ReconEngine;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class ReconEngineTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function it_runs_all_enabled_modules()
    {
        // Arrange
        config(['recon.modules.pulse.enabled' => true]);

        // Mock dependencies for modules to avoid hitting DB or heavy logic
        $this->mock(\App\Services\Pulse\PulseEngine::class, function ($mock) {
            $mock->shouldReceive('run')->andReturn(collect([]));
        });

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

        $engine = app(ReconEngine::class);
        $user = User::factory()->create();
        $context = new ReconContext(user: $user);

        // Act
        $results = $engine->run($user, $context);

        // Assert
        $this->assertArrayNotHasKey('spotlight', $results);
        $this->assertArrayHasKey('pulse', $results);
        $this->assertInstanceOf(ReconResult::class, $results['pulse']);
    }

    #[Test]
    public function it_skips_disabled_modules()
    {
        config(['recon.modules.pulse.enabled' => false]);

        $this->mock(\App\Services\Pulse\PulseEngine::class, function ($mock) {
            $mock->shouldReceive('run')->andReturn(collect([]));
        });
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

        $engine = app(ReconEngine::class);
        $user = User::factory()->create();
        $results = $engine->run($user, new ReconContext($user));

        $this->assertArrayNotHasKey('pulse', $results);
    }

    #[Test]
    public function it_does_not_crash_when_a_module_throws()
    {
        $this->expectNotToPerformAssertions();

        $this->app->bind(PulseModule::class, function () {
            return new class implements ReconModule
            {
                public function name(): string
                {
                    return 'pulse';
                }

                public function version(): string
                {
                    return 'v0';
                }

                public function isEnabled(): bool
                {
                    return true;
                }

                public function run(User $user, ReconContext $context): ReconResult
                {
                    throw new \RuntimeException('Simulated failure');
                }
            };
        });

        $user = User::factory()->create();
        app(ReconEngine::class)->run($user, new ReconContext($user));
    }

    #[Test]
    public function registry_returns_all_registered_modules()
    {
        $registry = app(ReconEngine::class)->registry();
        $names = array_column($registry, 'name');

        $this->assertNotContains('spotlight', $names);
        $this->assertContains('pulse', $names);
        $this->assertContains('source-spotlight', $names);
    }
}
