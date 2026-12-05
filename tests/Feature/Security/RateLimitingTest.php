<?php

use App\Models\Source;
use App\Models\User;

// Source icons are intentionally served without throttling (static-like assets).
// This test documents that design decision.
it('source icons endpoint is publicly accessible without rate limiting (static asset design)', function () {
    $source = Source::factory()->create();

    // Should not return 429 - no throttle on this route by design
    $response = $this->getJson("/source-icons/{$source->id}");
    expect($response->status())->not->toBe(429);
});

// Gmail sync endpoint must enforce throttle (security boundary)
it('gmail sync endpoint throttles after 5 requests per minute', function () {
    $user = User::factory()->create();

    // Make 5 requests (throttle:5,1,gmail_sync)
    for ($i = 0; $i < 5; $i++) {
        $this->actingAs($user)->post('/integrations/gmail/sync');
    }

    // 6th request must be rate limited
    $response = $this->actingAs($user)->post('/integrations/gmail/sync');
    $response->assertStatus(429);
});
