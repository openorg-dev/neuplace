<?php

namespace Tests\Feature;

use App\Services\RssExtractionService;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class RssExtractionServiceTest extends TestCase
{
    protected RssExtractionService $service;

    protected function setUp(): void
    {
        parent::setUp();
        $this->service = new RssExtractionService;
    }

    public function test_blocks_private_ips_ssrf()
    {
        $this->expectException(\Exception::class);
        $this->expectExceptionMessage('Access to private or reserved IP ranges is prohibited.');

        // localhost resolves to 127.0.0.1 which is private
        $this->service->getMetadataByUrl('http://localhost/feed.xml');
    }

    public function test_blocks_non_http_schemes(): void
    {
        $schemes = ['file:///etc/passwd', 'ftp://evil.com/feed', 'gopher://evil.com:70/_', 'dict://evil.com'];
        foreach ($schemes as $url) {
            try {
                $this->service->getMetadataByUrl($url);
                $this->fail("Should have thrown for: {$url}");
            } catch (\Exception $e) {
                $this->assertStringContainsString('Blocked URL scheme', $e->getMessage());
            }
        }
    }

    public function test_validates_dns_records(): void
    {
        // Localhost resolves to ::1 or 127.0.0.1, both should be caught by IPv4 or IPv6 validation
        $this->expectException(\Exception::class);
        $this->expectExceptionMessage('Access to private or reserved IP ranges is prohibited.');
        $this->service->getMetadataByUrl('http://localhost/feed.xml');
    }

    public function test_response_size_limit()
    {
        config(['integrations.rss.limits.max_response_bytes' => 1024]); // 1KB limit

        Http::fake([
            'example.com/*' => Http::response(str_repeat('a', 2048), 200, ['Content-Type' => 'application/xml']),
        ]);

        $this->expectException(\Exception::class);
        $this->expectExceptionMessage('Response exceeded maximum allowed size of 1024 bytes.');

        $this->service->getMetadataByUrl('http://example.com/large.xml');
    }

    public function test_xml_bomb_billion_laughs_protection()
    {
        // A typical billion laughs payload
        $xmlPayload = <<<'XML'
<?xml version="1.0"?>
<!DOCTYPE lolz [
 <!ENTITY lol "lol">
 <!ELEMENT lolz (#PCDATA)>
 <!ENTITY lol1 "&lol;&lol;&lol;&lol;&lol;&lol;&lol;&lol;&lol;&lol;">
 <!ENTITY lol2 "&lol1;&lol1;&lol1;&lol1;&lol1;&lol1;&lol1;&lol1;&lol1;&lol1;">
]>
<rss version="2.0">
    <channel>
        <title>Safe &lol2;</title>
        <link>http://example.com</link>
    </channel>
</rss>
XML;

        Http::fake([
            'example.com/*' => Http::response($xmlPayload, 200, ['Content-Type' => 'application/xml']),
        ]);

        $this->expectException(\Exception::class);
        $this->expectExceptionMessage('Failed to parse RSS XML from');

        $this->service->getMetadataByUrl('http://example.com/feed.xml');
    }

    public function test_normal_feed_parses_successfully()
    {
        $xmlPayload = <<<'XML'
<?xml version="1.0"?>
<rss version="2.0">
    <channel>
        <title>Normal Feed</title>
        <link>http://example.com</link>
    </channel>
</rss>
XML;

        Http::fake([
            'example.com/*' => Http::response($xmlPayload, 200, ['Content-Type' => 'application/xml']),
        ]);

        $result = $this->service->getMetadataByUrl('http://example.com/normal.xml');
        $this->assertEquals('Normal Feed', $result['title']);
        $this->assertEquals('http://example.com', $result['site_url']);
    }

    public function test_feed_that_blocks_browser_user_agent_is_fetched_with_feed_reader_identity(): void
    {
        // WordPress VIP (e.g. alistapart.com) returns 403 to spoofed Chrome User-Agent
        Http::fake(fn (Request $request) => str_contains($request->header('User-Agent')[0], 'Chrome')
            ? Http::response('Forbidden', 403)
            : Http::response($this->minimalFeed('Browser Blocked'), 200, ['Content-Type' => 'application/xml']));

        $result = $this->service->getMetadataByUrl('http://example.com/feed.xml');

        $this->assertEquals('Browser Blocked', $result['title']);
        Http::assertSentCount(1);
    }

    public function test_falls_back_to_browser_user_agent_when_feed_reader_identity_is_forbidden(): void
    {
        // Fallback identity for sites that block non-browser clients (e.g. FastCompany)
        Http::fake(fn (Request $request) => str_contains($request->header('User-Agent')[0], 'Chrome')
            ? Http::response($this->minimalFeed('Bot Blocked'), 200, ['Content-Type' => 'application/xml'])
            : Http::response('Forbidden', 403));

        $result = $this->service->getMetadataByUrl('http://example.com/feed.xml');

        $this->assertEquals('Bot Blocked', $result['title']);
        Http::assertSentCount(2);
    }

    public function test_forbidden_for_both_user_agents_still_fails(): void
    {
        Http::fake(['example.com/*' => Http::response('Forbidden', 403)]);

        $this->expectException(\Exception::class);
        $this->expectExceptionMessage('Status: 403');

        $this->service->getMetadataByUrl('http://example.com/feed.xml');
    }

    private function minimalFeed(string $title): string
    {
        return "<?xml version=\"1.0\"?><rss version=\"2.0\"><channel><title>{$title}</title><link>http://example.com</link></channel></rss>";
    }
}
