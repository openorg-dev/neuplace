<?php

namespace Tests\Feature\Infrastructure;

use App\Models\ExtractedEmail;
use App\Models\Source;
use App\Models\User;
use App\Support\EmailRenderUrl;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

class EnvironmentParityTest extends TestCase
{
    use RefreshDatabase;

    /**
     * TEST-ENV-03: EmailRenderUrl must generate a signed URL for the configured domain
     */
    public function test_email_render_url_uses_correct_domain()
    {
        $user = User::factory()->create();
        $source = Source::factory()->create();
        $email = ExtractedEmail::factory()->create([
            'user_id' => $user->id,
            'source_id' => $source->id,
        ]);

        $url = EmailRenderUrl::generate($email, $user->id);
        $expectedHost = config('services.render_domain_host');
        $parsedHost = parse_url($url, PHP_URL_HOST);

        $this->assertEquals($expectedHost, $parsedHost,
            "Render URL must point to {$expectedHost}, got {$parsedHost}");
    }

    /**
     * TEST-ENV-04: CSP frame-src must include the render domain with scheme
     */
    public function test_csp_includes_render_domain_in_frame_src()
    {
        $user = User::factory()->create();
        $this->actingAs($user);

        $response = $this->get('/updates');

        if ($response->headers->has('Content-Security-Policy')) {
            $csp = $response->headers->get('Content-Security-Policy');
            $renderDomain = config('services.render_domain');

            $this->assertStringContainsString($renderDomain, $csp,
                "CSP frame-src must include render domain with scheme: {$renderDomain}");
        }
    }

    /**
     * TEST-ENV-05: emails.render route must exist
     */
    public function test_render_route_exists()
    {
        $this->assertTrue(
            Route::has('emails.render'),
            'emails.render named route must exist'
        );
    }

    /**
     * TEST-ENV-06: /up health endpoint must be accessible
     */
    public function test_health_endpoint_accessible()
    {
        $this->get('/up')->assertStatus(200);
    }
}
