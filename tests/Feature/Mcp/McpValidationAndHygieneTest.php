<?php

use App\Models\ExtractedEmail;
use App\Models\McpToken;
use App\Models\Source;
use App\Models\User;
use App\Models\UserSourceSetting;
use Illuminate\Support\Str;

function issueHygieneToken(User $user, array $collections = ['ai_data_science']): string
{
    $plainText = 'np_mcp_'.Str::random(40);

    McpToken::forceCreate([
        'user_id' => $user->id,
        'name' => 'Hygiene Token',
        'token_hash' => hash('sha256', $plainText),
        'last_four' => substr($plainText, -4),
        'collections' => $collections,
        'expires_at' => now()->addDays(90),
    ]);

    return $plainText;
}

function callTool(string $plainToken, string $name, array $arguments)
{
    return test()->withToken($plainToken)->postJson('/mcp', [
        'jsonrpc' => '2.0',
        'id' => 1,
        'method' => 'tools/call',
        'params' => [
            'name' => $name,
            'arguments' => $arguments === [] ? (object) [] : $arguments,
        ],
    ]);
}

it('validates since and limit arguments and never echoes user input in errors', function () {
    $user = User::factory()->create(['preferences' => ['auto_tagging' => true]]);
    allowCeUser($user);
    $plain = issueHygieneToken($user);

    $badSince = callTool($plain, 'latest_items', [
        'collection' => 'ai_data_science',
        'since' => 'malformed-date-marker-xyz',
    ])->assertOk()->assertJsonPath('result.isError', true);

    expect(collect($badSince->json('result.content'))->pluck('text')->implode("\n"))
        ->not->toContain('malformed-date-marker-xyz');

    callTool($plain, 'latest_items', ['collection' => 'ai_data_science', 'limit' => 51])
        ->assertOk()->assertJsonPath('result.isError', true);

    callTool($plain, 'latest_items', ['collection' => 'ai_data_science', 'limit' => 0])
        ->assertOk()->assertJsonPath('result.isError', true);

    callTool($plain, 'search', ['query' => 'ai', 'limit' => 21])
        ->assertOk()->assertJsonPath('result.isError', true);

    callTool($plain, 'search', ['query' => 'ai', 'limit' => 0])
        ->assertOk()->assertJsonPath('result.isError', true);

    callTool($plain, 'search', ['query' => ''])
        ->assertOk()->assertJsonPath('result.isError', true);
});

it('escapes LIKE wildcards in search queries', function () {
    $user = User::factory()->create(['preferences' => ['auto_tagging' => true]]);
    allowCeUser($user);

    $source = Source::factory()->create(['topic' => 'ai_data_science', 'source_type' => 'rss']);
    UserSourceSetting::factory()->create(['user_id' => $user->id, 'source_id' => $source->id, 'status' => 'active']);

    $percentItem = ExtractedEmail::factory()->create([
        'user_id' => $user->id,
        'source_id' => $source->id,
        'source_type' => 'rss',
        'subject' => '100% Real Benchmark',
        'sent_at' => now()->subHour(),
    ]);
    $normalItem = ExtractedEmail::factory()->create([
        'user_id' => $user->id,
        'source_id' => $source->id,
        'source_type' => 'rss',
        'subject' => 'Totally Normal Article',
        'sent_at' => now()->subHour(),
    ]);
    $underscoreItem = ExtractedEmail::factory()->create([
        'user_id' => $user->id,
        'source_id' => $source->id,
        'source_type' => 'rss',
        'subject' => 'model_v2 release',
        'sent_at' => now()->subHour(),
    ]);
    $nonUnderscoreItem = ExtractedEmail::factory()->create([
        'user_id' => $user->id,
        'source_id' => $source->id,
        'source_type' => 'rss',
        'subject' => 'modelXv2 release',
        'sent_at' => now()->subHour(),
    ]);

    $plain = issueHygieneToken($user);

    $percentRes = callTool($plain, 'search', ['query' => '%'])->assertOk();
    $percentText = collect($percentRes->json('result.content'))->pluck('text')->implode("\n");
    expect($percentText)->toContain($percentItem->public_id)
        ->and($percentText)->not->toContain($normalItem->public_id);

    $underscoreRes = callTool($plain, 'search', ['query' => 'model_v2'])->assertOk();
    $underscoreText = collect($underscoreRes->json('result.content'))->pluck('text')->implode("\n");
    expect($underscoreText)->toContain($underscoreItem->public_id)
        ->and($underscoreText)->not->toContain($nonUnderscoreItem->public_id);
});

it('sanitizes HTML and control characters, caps lengths, filters unsafe URLs, and omits private fields', function () {
    $user = User::factory()->create(['preferences' => ['auto_tagging' => true]]);
    allowCeUser($user);

    $source = Source::factory()->create(['topic' => 'ai_data_science', 'source_type' => 'rss']);
    UserSourceSetting::factory()->create(['user_id' => $user->id, 'source_id' => $source->id, 'status' => 'active']);

    $unsafeItem = ExtractedEmail::factory()->create([
        'user_id' => $user->id,
        'source_id' => $source->id,
        'source_type' => 'rss',
        'subject' => "<b>Breaking</b>\x00 ".str_repeat('T', 400),
        'summary' => "<script>alert(1)</script>Summary\x07 ".str_repeat('S', 4500),
        'body' => '<p>SECRET_RAW_HTML_BODY</p>',
        'raw_message' => 'SECRET_RAW_MIME_MESSAGE',
        'sender_email' => 'secret-sender@example.com',
        'original_url' => 'javascript:alert(1)',
        'sent_at' => now()->subHour(),
    ]);

    $safeItem = ExtractedEmail::factory()->create([
        'user_id' => $user->id,
        'source_id' => $source->id,
        'source_type' => 'rss',
        'subject' => 'Safe URL Item',
        'summary' => 'Clean summary.',
        'original_url' => 'https://example.com/safe-article',
        'sent_at' => now()->subHour(),
    ]);

    $plain = issueHygieneToken($user);

    $res = callTool($plain, 'get_item', ['id' => $unsafeItem->public_id])
        ->assertOk()
        ->assertJsonPath('result.isError', false);
    $text = collect($res->json('result.content'))->pluck('text')->implode("\n");

    expect($text)->not->toContain('<b>')
        ->and($text)->not->toContain('<script>')
        ->and($text)->not->toContain("\x00")
        ->and($text)->not->toContain("\x07")
        ->and($text)->not->toContain('javascript:')
        ->and($text)->not->toContain('SECRET_RAW_HTML_BODY')
        ->and($text)->not->toContain('SECRET_RAW_MIME_MESSAGE')
        ->and($text)->not->toContain('secret-sender@example.com')
        ->and($text)->not->toContain(str_repeat('T', 301))
        ->and($text)->not->toContain(str_repeat('S', 4001));

    $safeRes = callTool($plain, 'get_item', ['id' => $safeItem->public_id])
        ->assertOk()
        ->assertJsonPath('result.isError', false);
    $safeText = collect($safeRes->json('result.content'))->pluck('text')->implode("\n");
    expect($safeText)->toContain('https://example.com/safe-article');
});
