<?php

use App\Models\McpToken;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;

function issueMcpToken(User $user, array $collections = ['ai_data_science'], array $overrides = []): array
{
    $plainText = 'np_mcp_'.Str::random(40);

    $token = McpToken::forceCreate(array_merge([
        'user_id' => $user->id,
        'name' => 'Test Token',
        'token_hash' => hash('sha256', $plainText),
        'last_four' => substr($plainText, -4),
        'collections' => $collections,
        'expires_at' => now()->addDays(90),
    ], $overrides));

    return [$plainText, $token];
}

function mcpInitPayload(): array
{
    return [
        'jsonrpc' => '2.0',
        'id' => 1,
        'method' => 'initialize',
        'params' => [
            'protocolVersion' => '2025-11-25',
            'capabilities' => (object) [],
            'clientInfo' => [
                'name' => 'pest-test',
                'version' => '1.0.0',
            ],
        ],
    ];
}

it('returns 401 with an identical body and WWW-Authenticate header for all invalid auth cases', function () {
    $user = User::factory()->create();
    allowCeUser($user);

    [$revokedPlain] = issueMcpToken($user, ['ai_data_science'], [
        'revoked_at' => now()->subMinute(),
    ]);

    [$expiredPlain] = issueMcpToken($user, ['ai_data_science'], [
        'expires_at' => now()->subMinute(),
    ]);

    $now = now()->startOfSecond();
    Carbon::setTestNow($now);

    [$exactExpiryPlain] = issueMcpToken($user, ['ai_data_science'], [
        'expires_at' => $now,
    ]);

    $unknownPlain = 'np_mcp_'.Str::random(40);

    $responses = [
        'no_header' => $this->postJson('/mcp', mcpInitPayload()),
        'wrong_scheme' => $this->withHeaders(['Authorization' => 'Basic dXNlcjpwYXNz'])->postJson('/mcp', mcpInitPayload()),
        'unknown' => $this->withToken($unknownPlain)->postJson('/mcp', mcpInitPayload()),
        'revoked' => $this->withToken($revokedPlain)->postJson('/mcp', mcpInitPayload()),
        'expired' => $this->withToken($expiredPlain)->postJson('/mcp', mcpInitPayload()),
        'exact_expiry' => $this->withToken($exactExpiryPlain)->postJson('/mcp', mcpInitPayload()),
        'session_only' => $this->actingAs($user)->postJson('/mcp', mcpInitPayload()),
    ];

    $bodies = [];
    foreach ($responses as $label => $response) {
        $response->assertStatus(401);
        expect($response->headers->get('WWW-Authenticate'))
            ->toStartWith('Bearer realm="mcp"', "Expected WWW-Authenticate header on {$label}");
        $bodies[$label] = $response->getContent();
    }

    expect(array_unique(array_values($bodies)))->toHaveCount(1);

    Carbon::setTestNow();
});

it('blocks foreign Origin with 403 and allows localhost Origin', function () {
    $user = User::factory()->create();
    allowCeUser($user);
    [$plain] = issueMcpToken($user);

    $this->withHeaders([
        'Origin' => 'https://evil.example.com',
        'Authorization' => 'Bearer '.$plain,
    ])->postJson('/mcp', mcpInitPayload())->assertStatus(403);

    $this->withHeaders([
        'Origin' => 'http://localhost:8282',
        'Authorization' => 'Bearer '.$plain,
    ])->postJson('/mcp', mcpInitPayload())->assertOk();
});

it('cascades token deletion and returns 401 when user is deleted', function () {
    $user = User::factory()->create();
    allowCeUser($user);
    [$plain, $token] = issueMcpToken($user);

    $this->withToken($plain)->postJson('/mcp', mcpInitPayload())->assertOk();

    $user->delete();

    expect(McpToken::where('id', $token->id)->exists())->toBeFalse();

    $this->withToken($plain)->postJson('/mcp', mcpInitPayload())->assertStatus(401);
});

it('stops working when user is removed from CE allow-list and works again when restored', function () {
    $user = User::factory()->create();
    $other = User::factory()->create();
    allowCeUser($user);

    [$plain] = issueMcpToken($user);

    $this->withToken($plain)->postJson('/mcp', mcpInitPayload())->assertOk();

    allowCeUser($other);

    $this->withToken($plain)->postJson('/mcp', mcpInitPayload())->assertStatus(401);

    allowCeUser($user);

    $this->withToken($plain)->postJson('/mcp', mcpInitPayload())->assertOk();
});

it('rate limits valid requests per token at 60 per minute', function () {
    RateLimiter::clear('mcp-token');
    $user = User::factory()->create();
    allowCeUser($user);
    [$plain] = issueMcpToken($user);

    for ($i = 0; $i < 60; $i++) {
        $this->withToken($plain)->postJson('/mcp', mcpInitPayload())->assertOk();
    }

    $this->withToken($plain)->postJson('/mcp', mcpInitPayload())->assertStatus(429);
});

it('rate limits failed auth at 10 per minute keyed on IP and presented token hash', function () {
    $badTokenA = 'np_mcp_'.Str::random(40);
    $badTokenB = 'np_mcp_'.Str::random(40);

    for ($i = 0; $i < 10; $i++) {
        $this->withToken($badTokenA)->postJson('/mcp', mcpInitPayload())->assertStatus(401);
    }

    $this->withToken($badTokenA)->postJson('/mcp', mcpInitPayload())->assertStatus(429);

    // Different presented token from the same IP is not blocked by token A's bucket.
    $this->withToken($badTokenB)->postJson('/mcp', mcpInitPayload())->assertStatus(401);
});

it('never stores the plaintext secret in the database or writes it to logs', function () {
    $user = User::factory()->create();
    allowCeUser($user);
    [$plain, $token] = issueMcpToken($user);

    expect($token->token_hash)->toBe(hash('sha256', $plain))
        ->and(json_encode($token->toArray()))->not->toContain($plain);

    $logPath = storage_path('logs/laravel.log');
    $offset = file_exists($logPath) ? filesize($logPath) : 0;

    $unknownSecret = 'np_mcp_'.Str::random(40);
    $this->withToken($unknownSecret)->postJson('/mcp', mcpInitPayload())->assertStatus(401);
    $this->withToken($plain)->postJson('/mcp', mcpInitPayload())->assertOk();

    Log::warning('MCP probe Authorization: Bearer '.$plain, [
        'headers' => ['authorization' => 'Bearer '.$plain],
    ]);

    expect(file_exists($logPath))->toBeTrue();

    $newLogs = file_get_contents($logPath, false, null, $offset);
    expect($newLogs)->toBeString()
        ->toContain('[REDACTED]')
        ->not->toContain($plain)
        ->not->toContain($unknownSecret);
});

it('returns 404 when NEUPLACE_MCP is disabled', function () {
    config(['neuplace.mcp' => false]);

    $user = User::factory()->create();
    allowCeUser($user);
    [$plain] = issueMcpToken($user);

    $this->withToken($plain)->postJson('/mcp', mcpInitPayload())->assertNotFound();
});

it('refuses tokens of users who are not the install owner, even old ones', function () {
    $owner = User::factory()->create();
    $other = User::factory()->create();
    allowCeUser($owner, $other);

    [$ownerToken] = issueMcpToken($owner);
    [$otherToken] = issueMcpToken($other);

    $this->withToken($ownerToken)->postJson('/mcp', mcpInitPayload())->assertOk();
    $this->withToken($otherToken)->postJson('/mcp', mcpInitPayload())->assertStatus(401);

    // The owner changes: the old owner's token stops, the new owner's starts.
    config(['neuplace.ce.owner_email' => $other->email]);
    $this->withToken($ownerToken)->postJson('/mcp', mcpInitPayload())->assertStatus(401);
    $this->withToken($otherToken)->postJson('/mcp', mcpInitPayload())->assertOk();
});
