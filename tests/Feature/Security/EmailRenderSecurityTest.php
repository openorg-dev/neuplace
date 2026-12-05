<?php

namespace Tests\Feature\Security;

use App\Models\ExtractedEmail;
use App\Models\Source;
use App\Models\User;
use App\Support\EmailRenderUrl;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\URL;
use Tests\TestCase;

class EmailRenderSecurityTest extends TestCase
{
    use RefreshDatabase;

    protected $user;

    protected $email;

    protected $renderDomain;

    protected function setUp(): void
    {
        parent::setUp();

        $this->user = User::factory()->create();
        $source = Source::factory()->create();

        $this->email = ExtractedEmail::factory()->create([
            'user_id' => $this->user->id,
            'source_id' => $source->id,
            'body' => '<h1>Hello</h1><script>alert("XSS")</script><p onload="bad()">Safe</p>',
        ]);

        $this->renderDomain = config('services.render_domain_host', 'localhost');
    }

    private function getRenderUrl($emailParam = null, $uidParam = null, $expiration = null)
    {
        $emailParam = $emailParam ?? $this->email->public_id;
        $uidParam = $uidParam ?? $this->user->id;
        $expiration = $expiration ?? now()->addMinutes(30);

        return URL::temporarySignedRoute(
            'emails.render',
            $expiration,
            [
                'email' => $emailParam,
                'uid' => $uidParam,
            ],
            absolute: true
        );
    }

    public function test_rejects_email_render_without_valid_signature()
    {
        $url = route('emails.render', ['email' => $this->email->public_id]);
        $response = $this->get($url);
        $response->assertStatus(403);
    }

    public function test_rejects_email_render_with_expired_signature()
    {
        $url = $this->getRenderUrl(expiration: now()->subMinutes(1));
        $response = $this->get($url);
        $response->assertStatus(403);
    }

    public function test_rejects_email_render_with_wrong_user_id()
    {
        $wrongUser = User::factory()->create();
        $url = $this->getRenderUrl(uidParam: $wrongUser->id);

        $response = $this->get($url);
        $response->assertStatus(403);
    }

    public function test_email_render_response_contains_security_headers()
    {
        $url = $this->getRenderUrl();
        $response = $this->get($url);

        $response->assertStatus(200);
        $csp = $response->headers->get('Content-Security-Policy');

        $this->assertStringContainsString('frame-ancestors '.config('app.url'), $csp);
        $this->assertStringContainsString("form-action 'none'", $csp);
        $this->assertStringContainsString("base-uri 'none'", $csp);
    }

    public function test_email_render_response_does_not_contain_session_cookie()
    {
        $url = $this->getRenderUrl();
        $response = $this->get($url);

        $response->assertStatus(200);
        // We will remove session middleware in routes, checking this works
        $this->assertFalse($response->headers->has('Set-Cookie'));
    }

    public function test_email_body_sanitization()
    {
        $url = $this->getRenderUrl();
        $response = $this->get($url);

        $response->assertStatus(200);
        $content = $response->getContent();

        $this->assertStringNotContainsString('<script>alert("XSS")</script>', $content);
        $this->assertStringNotContainsString('onload="bad()"', $content);
        $this->assertStringContainsString('<h1>Hello', $content);
        $this->assertStringContainsString('<p>Safe</p>', $content);
    }

    public function test_valid_signed_url_returns_200_with_correct_content()
    {
        $url = EmailRenderUrl::generate($this->email, $this->user->id);
        $response = $this->get($url);

        $response->assertStatus(200);
        $this->assertStringContainsString('<h1>Hello', $response->getContent());
    }

    public function test_strips_javascript_protocol_in_href()
    {
        $email = ExtractedEmail::factory()->create([
            'user_id' => $this->user->id,
            'source_id' => $this->email->source_id,
            'body' => '<a href="javascript:alert(1)">Click</a>',
        ]);
        $response = $this->get(EmailRenderUrl::generate($email, $this->user->id));
        $this->assertStringNotContainsString('javascript:', $response->getContent());
    }

    public function test_strips_data_uri_in_src()
    {
        $email = ExtractedEmail::factory()->create([
            'user_id' => $this->user->id,
            'source_id' => $this->email->source_id,
            'body' => '<img src="data:text/html,<script>alert(1)</script>">',
        ]);
        $response = $this->get(EmailRenderUrl::generate($email, $this->user->id));
        $this->assertStringNotContainsString('data:text/html', $response->getContent());
    }

    public function test_strips_all_inline_event_handlers()
    {
        $handlers = ['onclick', 'onerror', 'onmouseover', 'onfocus',
            'onblur', 'onsubmit', 'onchange', 'onkeydown'];
        $body = implode(' ', array_map(
            fn ($h) => "<div {$h}=\"evil()\">x</div>", $handlers
        ));
        $email = ExtractedEmail::factory()->create([
            'user_id' => $this->user->id,
            'source_id' => $this->email->source_id,
            'body' => $body,
        ]);
        $content = $this->get(EmailRenderUrl::generate($email, $this->user->id))->getContent();
        foreach ($handlers as $h) {
            $this->assertStringNotContainsString("{$h}=", $content, "Handler {$h} should be stripped");
        }
    }

    public function test_rejects_tampered_uid_in_signed_url()
    {
        $url = $this->getRenderUrl();
        $tampered = preg_replace('/uid=\d+/', 'uid=99999', $url);
        $this->get($tampered)->assertStatus(403);
    }

    public function test_rejects_tampered_email_id_in_signed_url()
    {
        $otherEmail = ExtractedEmail::factory()->create([
            'user_id' => $this->user->id,
            'source_id' => $this->email->source_id,
        ]);
        $url = $this->getRenderUrl();
        $tampered = str_replace(
            '/emails/'.$this->email->public_id.'/render',
            '/emails/'.$otherEmail->public_id.'/render',
            $url
        );
        $this->get($tampered)->assertStatus(403);
    }

    public function test_viewer_stack_builder_generates_signed_url()
    {
        $url = \App\Support\EmailRenderUrl::generate($this->email, $this->user->id);
        $this->assertStringContainsString('signature=', $url);
        $this->assertStringContainsString('expires=', $url);
        $this->assertStringContainsString('uid='.$this->user->id, $url);
    }

    public function test_strips_base_tag()
    {
        $email = ExtractedEmail::factory()->create([
            'user_id' => $this->user->id,
            'source_id' => $this->email->source_id,
            'body' => '<base href="https://attacker.com"><p>Content</p>',
        ]);
        $content = $this->get(EmailRenderUrl::generate($email, $this->user->id))->getContent();
        $this->assertStringNotContainsString('<base', $content);
    }

    public function test_all_links_have_noopener_noreferrer()
    {
        $email = ExtractedEmail::factory()->create([
            'user_id' => $this->user->id,
            'source_id' => $this->email->source_id,
            'body' => '<a href="https://example.com">Link</a>',
        ]);
        $content = $this->get(EmailRenderUrl::generate($email, $this->user->id))->getContent();
        $this->assertStringContainsString('rel="noopener noreferrer"', $content);
        $this->assertStringContainsString('target="_blank"', $content);
    }

    public function test_csp_blocks_default_and_frames()
    {
        $url = $this->getRenderUrl();
        $csp = $this->get($url)->headers->get('Content-Security-Policy');
        $this->assertStringContainsString("default-src 'none'", $csp);
        $this->assertStringContainsString("frame-src 'none'", $csp);
        $this->assertStringContainsString("script-src 'nonce-", $csp);
    }

    public function test_renders_empty_body_without_error()
    {
        $email = ExtractedEmail::factory()->create([
            'user_id' => $this->user->id,
            'source_id' => $this->email->source_id,
            'body' => null,
            'message_id' => 'test-id-123', // privacy mode tetiklenmesin
        ]);
        $response = $this->get(EmailRenderUrl::generate($email, $this->user->id));
        $response->assertStatus(200);
    }
}
