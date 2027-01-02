<?php

use App\Models\ExtractedEmail;
use App\Models\McpToken;
use App\Models\Source;
use App\Models\User;
use App\Models\UserSourceSetting;
use App\Services\UserSourceSettingService;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

function createTokenFor(User $user, array $collections = ['ai_data_science'], array $overrides = []): array
{
    $plainText = 'np_mcp_'.Str::random(40);

    $token = McpToken::forceCreate(array_merge([
        'user_id' => $user->id,
        'name' => 'Tools Token',
        'token_hash' => hash('sha256', $plainText),
        'last_four' => substr($plainText, -4),
        'collections' => $collections,
        'expires_at' => now()->addDays(90),
    ], $overrides));

    return [$plainText, $token];
}

function mcpRpc(string $plainToken, string $method, array $params = [], int $id = 1)
{
    return test()->withToken($plainToken)->postJson('/mcp', [
        'jsonrpc' => '2.0',
        'id' => $id,
        'method' => $method,
        'params' => $params === [] ? (object) [] : $params,
    ]);
}

function mcpToolText($response): string
{
    $content = $response->json('result.content');
    expect($content)->toBeArray()->not->toBeEmpty();

    return collect($content)->pluck('text')->implode("\n");
}

it('exposes exactly the four read-only tools and rejects write tool calls', function () {
    $user = User::factory()->create();
    allowCeUser($user);
    [$plain] = createTokenFor($user, ['ai_data_science']);

    mcpRpc($plain, 'initialize', [
        'protocolVersion' => '2025-11-25',
        'capabilities' => (object) [],
        'clientInfo' => ['name' => 'pest', 'version' => '1.0'],
    ])->assertOk()
        ->assertJsonStructure(['result' => ['protocolVersion', 'capabilities', 'serverInfo']]);

    $listResponse = mcpRpc($plain, 'tools/list')->assertOk();
    $tools = $listResponse->json('result.tools');

    $names = collect($tools)->pluck('name')->sort()->values()->all();
    expect($names)->toBe(['get_item', 'latest_items', 'list_collections', 'search']);

    foreach ($tools as $tool) {
        expect($tool['annotations']['readOnlyHint'] ?? false)->toBeTrue();
    }

    mcpRpc($plain, 'tools/call', [
        'name' => 'delete_item',
        'arguments' => ['id' => 'anything'],
    ])->assertStatus(400)
        ->assertJsonPath('error.code', -32602);
});

it('completes the full token lifecycle journey: create, call, revoke, call 401, create again', function () {
    $user = User::factory()->create(['preferences' => ['auto_tagging' => true]]);
    allowCeUser($user);

    $source = Source::factory()->create(['topic' => 'ai_data_science', 'source_name' => 'AI Weekly', 'source_type' => 'rss']);
    UserSourceSetting::factory()->create(['user_id' => $user->id, 'source_id' => $source->id, 'status' => 'active']);
    $item = ExtractedEmail::factory()->create([
        'user_id' => $user->id,
        'source_id' => $source->id,
        'subject' => 'Transformers in 2027',
        'source_type' => 'rss',
        'summary' => 'A concise summary of transformer advances.',
        'sent_at' => now()->subHour(),
        'original_url' => 'https://example.com/transformers',
    ]);

    [$tokenAPlain, $tokenA] = createTokenFor($user, ['ai_data_science']);

    $collectionsRes = mcpRpc($tokenAPlain, 'tools/call', ['name' => 'list_collections', 'arguments' => (object) []])
        ->assertOk()
        ->assertJsonPath('result.isError', false);
    expect(mcpToolText($collectionsRes))->toContain('ai_data_science')->toContain('AI & Data Science');
    expect($tokenA->fresh()->last_used_at)->not->toBeNull();

    $latestRes = mcpRpc($tokenAPlain, 'tools/call', [
        'name' => 'latest_items',
        'arguments' => ['collection' => 'ai_data_science'],
    ])->assertOk()->assertJsonPath('result.isError', false);
    expect(mcpToolText($latestRes))->toContain($item->public_id)->toContain('Transformers in 2027');

    $getRes = mcpRpc($tokenAPlain, 'tools/call', [
        'name' => 'get_item',
        'arguments' => ['id' => $item->public_id],
    ])->assertOk()->assertJsonPath('result.isError', false);
    expect(mcpToolText($getRes))->toContain('Transformers in 2027')
        ->toContain('A concise summary of transformer advances.')
        ->toContain('https://example.com/transformers');

    $searchRes = mcpRpc($tokenAPlain, 'tools/call', [
        'name' => 'search',
        'arguments' => ['query' => 'transformer'],
    ])->assertOk()->assertJsonPath('result.isError', false);
    expect(mcpToolText($searchRes))->toContain($item->public_id);

    // Revoke token A -> next call must return 401.
    $tokenA->forceFill(['revoked_at' => now()])->save();
    mcpRpc($tokenAPlain, 'tools/call', ['name' => 'list_collections', 'arguments' => (object) []])
        ->assertStatus(401);

    // Create token B -> works again.
    [$tokenBPlain] = createTokenFor($user, ['ai_data_science']);
    mcpRpc($tokenBPlain, 'tools/call', ['name' => 'list_collections', 'arguments' => (object) []])
        ->assertOk()
        ->assertJsonPath('result.isError', false);
});

it('scopes list_collections, latest_items, get_item, and search strictly to allowed collections', function () {
    $user = User::factory()->create(['preferences' => ['auto_tagging' => true]]);
    allowCeUser($user);

    $sourceA = Source::factory()->create(['topic' => 'ai_data_science', 'source_type' => 'rss']);
    $sourceB = Source::factory()->create(['topic' => 'software_development', 'source_type' => 'rss']);
    UserSourceSetting::factory()->create(['user_id' => $user->id, 'source_id' => $sourceA->id, 'status' => 'active']);
    UserSourceSetting::factory()->create(['user_id' => $user->id, 'source_id' => $sourceB->id, 'status' => 'active']);

    $itemA = ExtractedEmail::factory()->create([
        'user_id' => $user->id,
        'source_id' => $sourceA->id,
        'source_type' => 'rss',
        'subject' => 'Quantum AI',
        'sent_at' => now()->subDay(),
    ]);
    $itemB = ExtractedEmail::factory()->create([
        'user_id' => $user->id,
        'source_id' => $sourceB->id,
        'source_type' => 'rss',
        'subject' => 'Quantum Compilers',
        'sent_at' => now()->subDay(),
    ]);

    [$plain] = createTokenFor($user, ['ai_data_science']);

    $collectionsText = mcpToolText(mcpRpc($plain, 'tools/call', ['name' => 'list_collections', 'arguments' => (object) []])->assertOk());
    expect($collectionsText)->toContain('ai_data_science')
        ->and($collectionsText)->not->toContain('software_development');

    $outOfScopeLatest = mcpRpc($plain, 'tools/call', ['name' => 'latest_items', 'arguments' => ['collection' => 'software_development']])
        ->assertOk()
        ->assertJsonPath('result.isError', true);
    $nonExistentLatest = mcpRpc($plain, 'tools/call', ['name' => 'latest_items', 'arguments' => ['collection' => 'nonexistent_topic']])
        ->assertOk()
        ->assertJsonPath('result.isError', true);
    expect(mcpToolText($outOfScopeLatest))->toBe('Unknown collection.')
        ->and(mcpToolText($nonExistentLatest))->toBe('Unknown collection.');

    $outOfScopeGet = mcpRpc($plain, 'tools/call', ['name' => 'get_item', 'arguments' => ['id' => $itemB->public_id]])
        ->assertOk()
        ->assertJsonPath('result.isError', true);
    $randomGet = mcpRpc($plain, 'tools/call', ['name' => 'get_item', 'arguments' => ['id' => 'random-missing-id']])
        ->assertOk()
        ->assertJsonPath('result.isError', true);
    expect(mcpToolText($outOfScopeGet))->toBe(mcpToolText($randomGet));

    $searchText = mcpToolText(mcpRpc($plain, 'tools/call', ['name' => 'search', 'arguments' => ['query' => 'Quantum']])->assertOk());
    expect($searchText)->toContain($itemA->public_id)
        ->and($searchText)->not->toContain($itemB->public_id);

    $outOfScopeSearch = mcpRpc($plain, 'tools/call', [
        'name' => 'search',
        'arguments' => ['query' => 'Quantum', 'collection' => 'software_development'],
    ])->assertOk()->assertJsonPath('result.isError', true);
    $nonExistentSearch = mcpRpc($plain, 'tools/call', [
        'name' => 'search',
        'arguments' => ['query' => 'Quantum', 'collection' => 'nonexistent_topic'],
    ])->assertOk()->assertJsonPath('result.isError', true);
    expect(mcpToolText($outOfScopeSearch))->toBe('Unknown collection.')
        ->and(mcpToolText($nonExistentSearch))->toBe('Unknown collection.');
});

it('rejects purpose keys and uncategorized as collection arguments and drops invalid collections', function () {
    $user = User::factory()->create(['preferences' => ['auto_tagging' => true]]);
    allowCeUser($user);

    $purposeSource = Source::factory()->create(['topic' => null, 'purpose' => 'publication', 'source_type' => 'rss']);
    UserSourceSetting::factory()->create(['user_id' => $user->id, 'source_id' => $purposeSource->id, 'status' => 'active']);
    ExtractedEmail::factory()->create(['user_id' => $user->id, 'source_id' => $purposeSource->id, 'source_type' => 'rss', 'subject' => 'Purpose Item']);

    [$plain] = createTokenFor($user, ['ai_data_science', 'publication', 'uncategorized', 'retired_topic_key']);

    $collectionsText = mcpToolText(mcpRpc($plain, 'tools/call', ['name' => 'list_collections', 'arguments' => (object) []])->assertOk());
    expect($collectionsText)->toContain('ai_data_science')
        ->and($collectionsText)->not->toContain('publication')
        ->and($collectionsText)->not->toContain('uncategorized')
        ->and($collectionsText)->not->toContain('retired_topic_key');

    $pubRes = mcpRpc($plain, 'tools/call', ['name' => 'latest_items', 'arguments' => ['collection' => 'publication']])
        ->assertOk()
        ->assertJsonPath('result.isError', true);
    expect(mcpToolText($pubRes))->toBe('Unknown collection.');

    $uncatRes = mcpRpc($plain, 'tools/call', ['name' => 'latest_items', 'arguments' => ['collection' => 'uncategorized']])
        ->assertOk()
        ->assertJsonPath('result.isError', true);
    expect(mcpToolText($uncatRes))->toBe('Unknown collection.');
});

it('isolates items between two users sharing the same source', function () {
    $user1 = User::factory()->create(['preferences' => ['auto_tagging' => true]]);
    $user2 = User::factory()->create(['preferences' => ['auto_tagging' => true]]);
    allowCeUser($user1, $user2);

    $sharedSource = Source::factory()->create(['topic' => 'ai_data_science', 'source_type' => 'rss']);
    UserSourceSetting::factory()->create(['user_id' => $user1->id, 'source_id' => $sharedSource->id, 'status' => 'active']);
    UserSourceSetting::factory()->create(['user_id' => $user2->id, 'source_id' => $sharedSource->id, 'status' => 'active']);

    $item1 = ExtractedEmail::factory()->create([
        'user_id' => $user1->id,
        'source_id' => $sharedSource->id,
        'source_type' => 'rss',
        'subject' => 'SharedTopic Item One',
        'sent_at' => now()->subHour(),
    ]);
    $item2 = ExtractedEmail::factory()->create([
        'user_id' => $user2->id,
        'source_id' => $sharedSource->id,
        'source_type' => 'rss',
        'subject' => 'SharedTopic Item Two',
        'sent_at' => now()->subHour(),
    ]);

    [$plain1] = createTokenFor($user1, ['ai_data_science']);

    $latestText = mcpToolText(mcpRpc($plain1, 'tools/call', ['name' => 'latest_items', 'arguments' => ['collection' => 'ai_data_science']])->assertOk());
    expect($latestText)->toContain($item1->public_id)
        ->and($latestText)->not->toContain($item2->public_id);

    $searchText = mcpToolText(mcpRpc($plain1, 'tools/call', ['name' => 'search', 'arguments' => ['query' => 'SharedTopic']])->assertOk());
    expect($searchText)->toContain($item1->public_id)
        ->and($searchText)->not->toContain($item2->public_id);

    $otherUserGet = mcpRpc($plain1, 'tools/call', ['name' => 'get_item', 'arguments' => ['id' => $item2->public_id]])
        ->assertOk()
        ->assertJsonPath('result.isError', true);
    $randomGet = mcpRpc($plain1, 'tools/call', ['name' => 'get_item', 'arguments' => ['id' => 'nonexistent-id-999']])
        ->assertOk()
        ->assertJsonPath('result.isError', true);
    expect(mcpToolText($otherUserGet))->toBe(mcpToolText($randomGet));
});

it('hides items for inactive, disabled, deleted, soft-deleted, or missing source settings and soft-deleted emails', function () {
    $user = User::factory()->create(['preferences' => ['auto_tagging' => true]]);
    allowCeUser($user);

    $activeSource = Source::factory()->create(['topic' => 'ai_data_science', 'source_type' => 'rss']);
    UserSourceSetting::factory()->create(['user_id' => $user->id, 'source_id' => $activeSource->id, 'status' => 'active']);
    $visibleItem = ExtractedEmail::factory()->create(['user_id' => $user->id, 'source_id' => $activeSource->id, 'source_type' => 'rss', 'subject' => 'Visible Item', 'sent_at' => now()->subHour()]);
    $deletedItem = ExtractedEmail::factory()->create(['user_id' => $user->id, 'source_id' => $activeSource->id, 'source_type' => 'rss', 'subject' => 'Deleted Item', 'deleted_at' => now()]);

    foreach (['inactive', 'disabled'] as $status) {
        $src = Source::factory()->create(['topic' => 'ai_data_science', 'source_type' => 'rss']);
        UserSourceSetting::factory()->create(['user_id' => $user->id, 'source_id' => $src->id, 'status' => $status]);
        ExtractedEmail::factory()->create(['user_id' => $user->id, 'source_id' => $src->id, 'source_type' => 'rss', 'subject' => "Status {$status} Item"]);
    }

    $softDeletedSettingSource = Source::factory()->create(['topic' => 'ai_data_science', 'source_type' => 'rss']);
    UserSourceSetting::factory()->create(['user_id' => $user->id, 'source_id' => $softDeletedSettingSource->id, 'status' => 'active', 'deleted_at' => now()]);
    ExtractedEmail::factory()->create(['user_id' => $user->id, 'source_id' => $softDeletedSettingSource->id, 'source_type' => 'rss', 'subject' => 'SoftDeletedSetting Item']);

    $noSettingSource = Source::factory()->create(['topic' => 'ai_data_science', 'source_type' => 'rss']);
    ExtractedEmail::factory()->create(['user_id' => $user->id, 'source_id' => $noSettingSource->id, 'source_type' => 'rss', 'subject' => 'NoSetting Item']);

    [$plain] = createTokenFor($user, ['ai_data_science']);

    $latestText = mcpToolText(mcpRpc($plain, 'tools/call', ['name' => 'latest_items', 'arguments' => ['collection' => 'ai_data_science']])->assertOk());

    expect($latestText)->toContain($visibleItem->public_id)
        ->and($latestText)->not->toContain($deletedItem->public_id)
        ->and($latestText)->not->toContain('Status inactive Item')
        ->and($latestText)->not->toContain('Status disabled Item')
        ->and($latestText)->not->toContain('SoftDeletedSetting Item')
        ->and($latestText)->not->toContain('NoSetting Item');
});

it('names each item\'s source as its user sees it, never with another user\'s custom name', function () {
    $user = User::factory()->create(['preferences' => ['auto_tagging' => true]]);
    $other = User::factory()->create();
    allowCeUser($user, $other);

    $plain = Source::factory()->create(['topic' => 'ai_data_science', 'source_name' => 'Channel Original', 'source_type' => 'rss']);
    $renamed = Source::factory()->create(['topic' => 'ai_data_science', 'source_name' => 'Long Original Name', 'source_type' => 'rss']);
    UserSourceSetting::factory()->create(['user_id' => $user->id, 'source_id' => $plain->id, 'status' => 'active']);
    UserSourceSetting::factory()->create(['user_id' => $other->id, 'source_id' => $plain->id, 'status' => 'active', 'custom_name' => 'Other Users Label']);
    UserSourceSetting::factory()->create(['user_id' => $user->id, 'source_id' => $renamed->id, 'status' => 'active', 'custom_name' => 'My Label']);

    $a = ExtractedEmail::factory()->create(['user_id' => $user->id, 'source_id' => $plain->id, 'source_type' => 'rss', 'subject' => 'Plain item', 'sent_at' => now()->subHours(2)]);
    ExtractedEmail::factory()->create(['user_id' => $user->id, 'source_id' => $renamed->id, 'source_type' => 'rss', 'subject' => 'Renamed item', 'sent_at' => now()->subHour()]);

    [$token] = createTokenFor($user, ['ai_data_science']);

    foreach ([
        ['name' => 'latest_items', 'arguments' => ['collection' => 'ai_data_science']],
        ['name' => 'search', 'arguments' => ['query' => 'item']],
    ] as $call) {
        $items = json_decode(mcpToolText(mcpRpc($token, 'tools/call', $call)->assertOk()), true)['items'];
        expect(collect($items)->pluck('source', 'title')->all())
            ->toBe(['Renamed item' => 'My Label', 'Plain item' => 'Channel Original']);
    }

    $one = json_decode(mcpToolText(mcpRpc($token, 'tools/call', ['name' => 'get_item', 'arguments' => ['id' => $a->public_id]])->assertOk()), true);
    expect($one['source'])->toBe('Channel Original');
    expect(json_encode($one))->not->toContain('Other Users Label');
});

it('returns the item body as clean text when there is no summary, and searches it', function () {
    $user = User::factory()->create(['preferences' => ['auto_tagging' => true]]);
    allowCeUser($user);

    $source = Source::factory()->create(['topic' => 'ai_data_science', 'source_name' => 'Video Channel', 'source_type' => 'rss']);
    UserSourceSetting::factory()->create(['user_id' => $user->id, 'source_id' => $source->id, 'status' => 'active']);
    $item = ExtractedEmail::factory()->create([
        'user_id' => $user->id,
        'source_id' => $source->id,
        'subject' => 'Agents in production',
        'source_type' => 'rss',
        'summary' => null,
        'body' => '<html><head><style>.x{color:red}</style><script>steal()</script></head><body><p>First line about <b>agent frameworks</b>.</p><p>Second line.'."\x07".'</p>'.str_repeat('<p>filler words</p>', 600).'</body></html>',
        'sent_at' => now()->subHour(),
    ]);
    $empty = ExtractedEmail::factory()->create([
        'user_id' => $user->id, 'source_id' => $source->id, 'subject' => 'No text', 'source_type' => 'rss', 'summary' => null, 'body' => '<div> </div>', 'sent_at' => now()->subHours(2),
    ]);

    [$token] = createTokenFor($user, ['ai_data_science']);

    $one = json_decode(mcpToolText(mcpRpc($token, 'tools/call', ['name' => 'get_item', 'arguments' => ['id' => $item->public_id]])->assertOk()), true);
    expect($one['content'])->toStartWith("First line about agent frameworks.\nSecond line.")
        ->not->toContain('<')
        ->not->toContain('color:red')
        ->not->toContain('steal()')
        ->not->toContain("\x07")
        ->and(mb_strlen($one['content']))->toBeLessThanOrEqual(4001);

    $none = json_decode(mcpToolText(mcpRpc($token, 'tools/call', ['name' => 'get_item', 'arguments' => ['id' => $empty->public_id]])->assertOk()), true);
    expect($none['content'])->toBeNull();

    $latest = json_decode(mcpToolText(mcpRpc($token, 'tools/call', ['name' => 'latest_items', 'arguments' => ['collection' => 'ai_data_science']])->assertOk()), true)['items'];
    expect(collect($latest)->pluck('has_content', 'title')->all())->toBe(['Agents in production' => true, 'No text' => false]);

    $found = json_decode(mcpToolText(mcpRpc($token, 'tools/call', ['name' => 'search', 'arguments' => ['query' => 'agent frameworks']])->assertOk()), true)['items'];
    expect(collect($found)->pluck('title')->all())->toBe(['Agents in production']);
});

it('hides Gmail items when the option is off and shares only title and sender when on', function () {
    $user = User::factory()->create(['preferences' => ['auto_tagging' => true]]);
    allowCeUser($user);

    $source = Source::factory()->create(['topic' => 'ai_data_science', 'source_type' => 'rss']);
    UserSourceSetting::factory()->create(['user_id' => $user->id, 'source_id' => $source->id, 'status' => 'active']);
    $mail = ExtractedEmail::factory()->create([
        'user_id' => $user->id, 'source_id' => $source->id, 'source_type' => 'email',
        'subject' => 'Weekly letter', 'summary' => null,
        'body' => '<p>Private unsubscribe link and newsletter text</p>', 'sent_at' => now()->subHour(),
    ]);

    [$off] = createTokenFor($user, ['ai_data_science']);
    [$on] = createTokenFor($user, ['ai_data_science'], ['gmail_consented_at' => now()]);

    $call = fn (string $token, string $tool, array $args) => json_decode(mcpToolText(mcpRpc($token, 'tools/call', ['name' => $tool, 'arguments' => $args])->assertOk()), true);

    // Off (the default): Gmail item is completely hidden.
    mcpRpc($off, 'tools/call', ['name' => 'get_item', 'arguments' => ['id' => $mail->public_id]])
        ->assertOk()->assertJsonPath('result.isError', true);
    expect($call($off, 'latest_items', ['collection' => 'ai_data_science'])['items'])->toBe([])
        ->and($call($off, 'search', ['query' => 'unsubscribe'])['items'])->toBe([])
        ->and($call($off, 'search', ['query' => 'Weekly letter'])['items'])->toBe([]);

    // On: title appears, content is always null, body is never searched.
    expect($call($on, 'get_item', ['id' => $mail->public_id])['content'])->toBeNull()
        ->and($call($on, 'latest_items', ['collection' => 'ai_data_science'])['items'][0]['has_content'])->toBeFalse()
        ->and($call($on, 'search', ['query' => 'unsubscribe'])['items'])->toBe([])
        ->and($call($on, 'search', ['query' => 'Weekly letter'])['items'])->toHaveCount(1);
});

it('never returns or searches an email\'s summary even when Gmail is on', function () {
    $user = User::factory()->create(['preferences' => ['auto_tagging' => true]]);
    allowCeUser($user);

    $source = Source::factory()->create(['topic' => 'ai_data_science', 'source_type' => 'rss']);
    UserSourceSetting::factory()->create(['user_id' => $user->id, 'source_id' => $source->id, 'status' => 'active']);
    $mail = ExtractedEmail::factory()->create([
        'user_id' => $user->id, 'source_id' => $source->id, 'source_type' => 'email',
        'subject' => 'Letter', 'summary' => 'Confidential summary words', 'body' => null, 'sent_at' => now()->subHour(),
    ]);
    $video = ExtractedEmail::factory()->create([
        'user_id' => $user->id, 'source_id' => $source->id, 'source_type' => 'rss',
        'subject' => 'Video', 'summary' => 'Public summary words', 'body' => null, 'sent_at' => now()->subHours(2),
    ]);

    [$off] = createTokenFor($user, ['ai_data_science']);
    [$on] = createTokenFor($user, ['ai_data_science'], ['gmail_consented_at' => now()]);
    $call = fn (string $token, string $tool, array $args) => json_decode(mcpToolText(mcpRpc($token, 'tools/call', ['name' => $tool, 'arguments' => $args])->assertOk()), true);

    mcpRpc($off, 'tools/call', ['name' => 'get_item', 'arguments' => ['id' => $mail->public_id]])
        ->assertOk()->assertJsonPath('result.isError', true);
    expect($call($off, 'search', ['query' => 'Confidential'])['items'])->toBe([])
        ->and($call($off, 'get_item', ['id' => $video->public_id])['content'])->toBe('Public summary words')
        ->and($call($off, 'search', ['query' => 'Public summary'])['items'])->toHaveCount(1)
        ->and($call($on, 'get_item', ['id' => $mail->public_id])['content'])->toBeNull()
        ->and($call($on, 'search', ['query' => 'Confidential'])['items'])->toBe([]);
});

it('returns only each fixed collection\'s items and excludes other users\' favorites, watchlist, and saved items', function () {
    $user = User::factory()->create();
    $other = User::factory()->create();
    allowCeUser($user, $other);

    $favSource = Source::factory()->create(['topic' => 'ai_data_science', 'source_name' => 'Fav Source', 'source_type' => 'rss']);
    $watchSource = Source::factory()->create(['topic' => 'ai_data_science', 'source_name' => 'Watch Source', 'source_type' => 'rss']);
    $savedSource = Source::factory()->create(['topic' => 'ai_data_science', 'source_name' => 'Saved Source', 'source_type' => 'rss']);
    $plainSource = Source::factory()->create(['topic' => 'ai_data_science', 'source_name' => 'Plain Source', 'source_type' => 'rss']);
    $otherFavSource = Source::factory()->create(['topic' => 'ai_data_science', 'source_name' => 'Other Fav Source', 'source_type' => 'rss']);

    UserSourceSetting::factory()->create(['user_id' => $user->id, 'source_id' => $favSource->id, 'status' => 'active']);
    UserSourceSetting::factory()->create(['user_id' => $user->id, 'source_id' => $watchSource->id, 'status' => 'active', 'watchlist_type' => 'priority']);
    UserSourceSetting::factory()->create(['user_id' => $user->id, 'source_id' => $savedSource->id, 'status' => 'active']);
    UserSourceSetting::factory()->create(['user_id' => $user->id, 'source_id' => $plainSource->id, 'status' => 'active']);
    UserSourceSetting::factory()->create(['user_id' => $user->id, 'source_id' => $otherFavSource->id, 'status' => 'active']);

    // Other user's favorite on $otherFavSource, plus other user's own watchlist and saved items.
    app(UserSourceSettingService::class)->toggleFavorite($user->id, $favSource->id);
    app(UserSourceSettingService::class)->toggleFavorite($other->id, $otherFavSource->id);

    $otherWatchSource = Source::factory()->create(['topic' => 'ai_data_science', 'source_type' => 'rss']);
    UserSourceSetting::factory()->create(['user_id' => $other->id, 'source_id' => $otherWatchSource->id, 'status' => 'active', 'watchlist_type' => 'priority']);

    $favItem = ExtractedEmail::factory()->create(['user_id' => $user->id, 'source_id' => $favSource->id, 'source_type' => 'rss', 'subject' => 'CollectionProbe Fav', 'sent_at' => now()->subMinutes(10)]);
    $watchItem = ExtractedEmail::factory()->create(['user_id' => $user->id, 'source_id' => $watchSource->id, 'source_type' => 'rss', 'subject' => 'CollectionProbe Watch', 'sent_at' => now()->subMinutes(20)]);
    $savedItem = ExtractedEmail::factory()->create(['user_id' => $user->id, 'source_id' => $savedSource->id, 'source_type' => 'rss', 'subject' => 'CollectionProbe Saved', 'saved_at' => now()->subMinutes(5), 'sent_at' => now()->subMinutes(30)]);
    $plainItem = ExtractedEmail::factory()->create(['user_id' => $user->id, 'source_id' => $plainSource->id, 'source_type' => 'rss', 'subject' => 'CollectionProbe Plain', 'sent_at' => now()->subMinutes(40)]);
    $otherFavItem = ExtractedEmail::factory()->create(['user_id' => $user->id, 'source_id' => $otherFavSource->id, 'source_type' => 'rss', 'subject' => 'CollectionProbe UserActiveOtherFav', 'sent_at' => now()->subMinutes(50)]);
    $otherUserSavedItem = ExtractedEmail::factory()->create(['user_id' => $other->id, 'source_id' => $savedSource->id, 'source_type' => 'rss', 'subject' => 'CollectionProbe OtherUserSaved', 'saved_at' => now()->subMinutes(5), 'sent_at' => now()->subMinutes(15)]);
    $otherUserWatchItem = ExtractedEmail::factory()->create(['user_id' => $other->id, 'source_id' => $otherWatchSource->id, 'source_type' => 'rss', 'subject' => 'CollectionProbe OtherUserWatch', 'sent_at' => now()->subMinutes(15)]);

    $call = fn (string $token, string $tool, array $args = []) => json_decode(
        mcpToolText(mcpRpc($token, 'tools/call', ['name' => $tool, 'arguments' => $args === [] ? (object) [] : $args])->assertOk()->assertJsonPath('result.isError', false)),
        true
    );

    // 1. Favorites token
    [$favToken] = createTokenFor($user, ['favorites']);
    $favCollections = collect($call($favToken, 'list_collections')['collections'])->keyBy('key');
    expect($favCollections->keys()->all())->toBe(['favorites'])
        ->and($favCollections['favorites']['kind'])->toBe('fixed')
        ->and($favCollections['favorites']['item_count_30d'])->toBe(1);

    expect(collect($call($favToken, 'latest_items', ['collection' => 'favorites'])['items'])->pluck('id')->all())
        ->toBe([$favItem->public_id]);
    expect(collect($call($favToken, 'search', ['query' => 'CollectionProbe'])['items'])->pluck('id')->all())
        ->toBe([$favItem->public_id]);
    $call($favToken, 'get_item', ['id' => $favItem->public_id]);
    mcpRpc($favToken, 'tools/call', ['name' => 'get_item', 'arguments' => ['id' => $watchItem->public_id]])->assertOk()->assertJsonPath('result.isError', true);
    mcpRpc($favToken, 'tools/call', ['name' => 'get_item', 'arguments' => ['id' => $otherFavItem->public_id]])->assertOk()->assertJsonPath('result.isError', true);

    // 2. Watchlist token
    [$watchToken] = createTokenFor($user, ['watchlist']);
    $watchCollections = collect($call($watchToken, 'list_collections')['collections'])->keyBy('key');
    expect($watchCollections->keys()->all())->toBe(['watchlist'])
        ->and($watchCollections['watchlist']['kind'])->toBe('fixed')
        ->and($watchCollections['watchlist']['item_count_30d'])->toBe(1);

    expect(collect($call($watchToken, 'latest_items', ['collection' => 'watchlist'])['items'])->pluck('id')->all())
        ->toBe([$watchItem->public_id]);
    expect(collect($call($watchToken, 'search', ['query' => 'CollectionProbe'])['items'])->pluck('id')->all())
        ->toBe([$watchItem->public_id]);
    mcpRpc($watchToken, 'tools/call', ['name' => 'get_item', 'arguments' => ['id' => $otherUserWatchItem->public_id]])->assertOk()->assertJsonPath('result.isError', true);

    // 3. Saved token
    [$savedToken] = createTokenFor($user, ['saved']);
    $savedCollections = collect($call($savedToken, 'list_collections')['collections'])->keyBy('key');
    expect($savedCollections->keys()->all())->toBe(['saved'])
        ->and($savedCollections['saved']['kind'])->toBe('fixed')
        ->and($savedCollections['saved']['item_count_30d'])->toBe(1);

    expect(collect($call($savedToken, 'latest_items', ['collection' => 'saved'])['items'])->pluck('id')->all())
        ->toBe([$savedItem->public_id]);
    expect(collect($call($savedToken, 'search', ['query' => 'CollectionProbe'])['items'])->pluck('id')->all())
        ->toBe([$savedItem->public_id]);
    mcpRpc($savedToken, 'tools/call', ['name' => 'get_item', 'arguments' => ['id' => $otherUserSavedItem->public_id]])->assertOk()->assertJsonPath('result.isError', true);

    // 4. All token
    [$allToken] = createTokenFor($user, ['all']);
    $allCollections = collect($call($allToken, 'list_collections')['collections'])->keyBy('key');
    expect($allCollections->keys()->all())->toBe(['all'])
        ->and($allCollections['all']['kind'])->toBe('fixed')
        ->and($allCollections['all']['item_count_30d'])->toBe(5);

    $allIds = collect($call($allToken, 'latest_items', ['collection' => 'all'])['items'])->pluck('id')->all();
    expect($allIds)->toBe([$favItem->public_id, $watchItem->public_id, $savedItem->public_id, $plainItem->public_id, $otherFavItem->public_id]);
    expect(collect($call($allToken, 'search', ['query' => 'CollectionProbe'])['items'])->pluck('id')->all())
        ->toBe([$favItem->public_id, $watchItem->public_id, $savedItem->public_id, $plainItem->public_id, $otherFavItem->public_id]);
});

it('returns a disabled source\'s saved item in saved, but not in all or watchlist', function () {
    $user = User::factory()->create();
    allowCeUser($user);

    $disabledSource = Source::factory()->create(['topic' => 'ai_data_science', 'source_type' => 'rss']);
    UserSourceSetting::factory()->create([
        'user_id' => $user->id,
        'source_id' => $disabledSource->id,
        'status' => 'disabled',
        'watchlist_type' => 'priority',
    ]);

    $savedDisabled = ExtractedEmail::factory()->create([
        'user_id' => $user->id,
        'source_id' => $disabledSource->id,
        'source_type' => 'rss',
        'subject' => 'DisabledSource Saved Item',
        'saved_at' => now()->subMinute(),
        'sent_at' => now()->subHour(),
    ]);
    $unsavedDisabled = ExtractedEmail::factory()->create([
        'user_id' => $user->id,
        'source_id' => $disabledSource->id,
        'source_type' => 'rss',
        'subject' => 'DisabledSource Unsaved Item',
        'saved_at' => null,
        'sent_at' => now()->subHour(),
    ]);

    [$combinedToken] = createTokenFor($user, ['saved', 'all', 'watchlist']);
    $call = fn (string $token, string $tool, array $args) => json_decode(
        mcpToolText(mcpRpc($token, 'tools/call', ['name' => $tool, 'arguments' => $args])->assertOk()->assertJsonPath('result.isError', false)),
        true
    );

    expect(collect($call($combinedToken, 'latest_items', ['collection' => 'saved'])['items'])->pluck('id')->all())
        ->toBe([$savedDisabled->public_id]);
    expect($call($combinedToken, 'latest_items', ['collection' => 'all'])['items'])->toBe([]);
    expect($call($combinedToken, 'latest_items', ['collection' => 'watchlist'])['items'])->toBe([]);
    expect(collect($call($combinedToken, 'search', ['query' => 'DisabledSource'])['items'])->pluck('id')->all())
        ->toBe([$savedDisabled->public_id]);
    expect($call($combinedToken, 'get_item', ['id' => $savedDisabled->public_id])['title'])->toBe('DisabledSource Saved Item');
    mcpRpc($combinedToken, 'tools/call', ['name' => 'get_item', 'arguments' => ['id' => $unsavedDisabled->public_id]])
        ->assertOk()->assertJsonPath('result.isError', true);

    // Without 'saved' in scope, the disabled source's saved item is not accessible.
    [$withoutSavedToken] = createTokenFor($user, ['all', 'watchlist']);
    mcpRpc($withoutSavedToken, 'tools/call', ['name' => 'get_item', 'arguments' => ['id' => $savedDisabled->public_id]])
        ->assertOk()->assertJsonPath('result.isError', true);
    expect($call($withoutSavedToken, 'search', ['query' => 'DisabledSource'])['items'])->toBe([]);
});

it('hides Gmail items in saved and all while Gmail is off, and shares only titles when on', function () {
    $user = User::factory()->create();
    allowCeUser($user);

    $source = Source::factory()->create(['topic' => 'ai_data_science', 'source_type' => 'rss']);
    UserSourceSetting::factory()->create(['user_id' => $user->id, 'source_id' => $source->id, 'status' => 'active']);

    $savedMail = ExtractedEmail::factory()->create([
        'user_id' => $user->id,
        'source_id' => $source->id,
        'source_type' => 'email',
        'subject' => 'Saved Newsletter',
        'summary' => 'Secret saved summary',
        'body' => '<p>Secret saved body</p>',
        'saved_at' => now()->subMinute(),
        'sent_at' => now()->subHour(),
    ]);
    $regularMail = ExtractedEmail::factory()->create([
        'user_id' => $user->id,
        'source_id' => $source->id,
        'source_type' => 'email',
        'subject' => 'All Newsletter',
        'summary' => 'Secret regular summary',
        'body' => '<p>Secret regular body</p>',
        'saved_at' => null,
        'sent_at' => now()->subHours(2),
    ]);

    [$off] = createTokenFor($user, ['saved', 'all']);
    [$on] = createTokenFor($user, ['saved', 'all'], ['gmail_consented_at' => now()]);
    $call = fn (string $token, string $tool, array $args) => json_decode(
        mcpToolText(mcpRpc($token, 'tools/call', ['name' => $tool, 'arguments' => $args])->assertOk()->assertJsonPath('result.isError', false)),
        true
    );

    expect($call($off, 'latest_items', ['collection' => 'saved'])['items'])->toBe([])
        ->and($call($off, 'latest_items', ['collection' => 'all'])['items'])->toBe([])
        ->and($call($off, 'search', ['query' => 'Secret'])['items'])->toBe([])
        ->and($call($off, 'search', ['query' => 'Newsletter'])['items'])->toBe([]);
    mcpRpc($off, 'tools/call', ['name' => 'get_item', 'arguments' => ['id' => $savedMail->public_id]])
        ->assertOk()->assertJsonPath('result.isError', true);
    mcpRpc($off, 'tools/call', ['name' => 'get_item', 'arguments' => ['id' => $regularMail->public_id]])
        ->assertOk()->assertJsonPath('result.isError', true);

    expect($call($on, 'latest_items', ['collection' => 'saved'])['items'][0]['has_content'])->toBeFalse()
        ->and($call($on, 'get_item', ['id' => $savedMail->public_id])['content'])->toBeNull()
        ->and($call($on, 'get_item', ['id' => $regularMail->public_id])['content'])->toBeNull()
        ->and($call($on, 'search', ['query' => 'Secret'])['items'])->toBe([])
        ->and($call($on, 'search', ['query' => 'Newsletter'])['items'])->toHaveCount(2);
});

it('ignores topic keys while auto-tagging is off, keeps fixed lists working, and restores topics when turned back on', function () {
    $user = User::factory()->create(['preferences' => ['auto_tagging' => false]]);
    allowCeUser($user);

    $favSource = Source::factory()->create(['topic' => 'software_development', 'source_type' => 'rss']);
    $topicSource = Source::factory()->create(['topic' => 'ai_data_science', 'source_type' => 'rss']);
    UserSourceSetting::factory()->create(['user_id' => $user->id, 'source_id' => $favSource->id, 'status' => 'active']);
    UserSourceSetting::factory()->create(['user_id' => $user->id, 'source_id' => $topicSource->id, 'status' => 'active']);
    app(UserSourceSettingService::class)->toggleFavorite($user->id, $favSource->id);

    $favItem = ExtractedEmail::factory()->create([
        'user_id' => $user->id,
        'source_id' => $favSource->id,
        'source_type' => 'rss',
        'subject' => 'ToggleProbe Fixed Fav',
        'sent_at' => now()->subHour(),
    ]);
    $topicItem = ExtractedEmail::factory()->create([
        'user_id' => $user->id,
        'source_id' => $topicSource->id,
        'source_type' => 'rss',
        'subject' => 'ToggleProbe Topic AI',
        'sent_at' => now()->subHour(),
    ]);

    [$token] = createTokenFor($user, ['favorites', 'ai_data_science']);
    $call = fn (string $tool, array $args = []) => json_decode(
        mcpToolText(mcpRpc($token, 'tools/call', ['name' => $tool, 'arguments' => $args === [] ? (object) [] : $args])->assertOk()->assertJsonPath('result.isError', false)),
        true
    );

    // Step 1: auto-tagging OFF -> list_collections omits topics, fixed list works, topic calls fail.
    expect(collect($call('list_collections')['collections'])->pluck('key')->all())->toBe(['favorites']);
    expect(collect($call('latest_items', ['collection' => 'favorites'])['items'])->pluck('id')->all())->toBe([$favItem->public_id]);
    expect(collect($call('search', ['query' => 'ToggleProbe'])['items'])->pluck('id')->all())->toBe([$favItem->public_id]);

    $topicErr = mcpRpc($token, 'tools/call', ['name' => 'latest_items', 'arguments' => ['collection' => 'ai_data_science']])
        ->assertOk()->assertJsonPath('result.isError', true);
    expect(mcpToolText($topicErr))->toBe('This collection is paused: auto-tagging is off in Neuplace settings.');
    mcpRpc($token, 'tools/call', ['name' => 'get_item', 'arguments' => ['id' => $topicItem->public_id]])
        ->assertOk()->assertJsonPath('result.isError', true);

    // Step 2: turn auto-tagging ON -> topic returns in list_collections, latest_items, get_item, search.
    $user->forceFill(['preferences' => ['auto_tagging' => true]])->save();

    expect(collect($call('list_collections')['collections'])->pluck('key')->all())->toBe(['favorites', 'ai_data_science']);
    expect(collect($call('latest_items', ['collection' => 'ai_data_science'])['items'])->pluck('id')->all())->toBe([$topicItem->public_id]);
    expect($call('get_item', ['id' => $topicItem->public_id])['title'])->toBe('ToggleProbe Topic AI');
    expect(collect($call('search', ['query' => 'ToggleProbe'])['items'])->pluck('id')->sort()->values()->all())
        ->toEqualCanonicalizing([$favItem->public_id, $topicItem->public_id]);

    // Step 3: turn auto-tagging OFF again -> topic disappears again, favorites stays.
    $user->forceFill(['preferences' => ['auto_tagging' => false]])->save();

    expect(collect($call('list_collections')['collections'])->pluck('key')->all())->toBe(['favorites']);
    mcpRpc($token, 'tools/call', ['name' => 'latest_items', 'arguments' => ['collection' => 'ai_data_science']])
        ->assertOk()->assertJsonPath('result.isError', true);
});

it('keeps old topic-only tokens working after the collections column migration', function () {
    expect(Schema::hasColumn('mcp_tokens', 'collections'))->toBeTrue()
        ->and(Schema::hasColumn('mcp_tokens', 'topics'))->toBeFalse();

    $user = User::factory()->create(['preferences' => ['auto_tagging' => true]]);
    allowCeUser($user);

    $source = Source::factory()->create(['topic' => 'ai_data_science', 'source_type' => 'rss']);
    UserSourceSetting::factory()->create(['user_id' => $user->id, 'source_id' => $source->id, 'status' => 'active']);
    $item = ExtractedEmail::factory()->create([
        'user_id' => $user->id,
        'source_id' => $source->id,
        'source_type' => 'rss',
        'subject' => 'Migrated Topic Item',
        'sent_at' => now()->subHour(),
    ]);

    [$token] = createTokenFor($user, ['ai_data_science']);

    $collections = collect(json_decode(mcpToolText(mcpRpc($token, 'tools/call', ['name' => 'list_collections', 'arguments' => (object) []])->assertOk()), true)['collections']);
    expect($collections->pluck('key')->all())->toBe(['ai_data_science'])
        ->and($collections->first()['kind'])->toBe('topic');

    $latest = json_decode(mcpToolText(mcpRpc($token, 'tools/call', ['name' => 'latest_items', 'arguments' => ['collection' => 'ai_data_science']])->assertOk()), true)['items'];
    expect(collect($latest)->pluck('id')->all())->toBe([$item->public_id]);
});

it('returns identical Unknown collection. error text for unknown and out-of-scope collections', function () {
    $user = User::factory()->create(['preferences' => ['auto_tagging' => true]]);
    allowCeUser($user);

    [$token] = createTokenFor($user, ['favorites']);

    $cases = [
        ['name' => 'latest_items', 'arguments' => ['collection' => 'all']],
        ['name' => 'latest_items', 'arguments' => ['collection' => 'ai_data_science']],
        ['name' => 'latest_items', 'arguments' => ['collection' => 'totally_unknown_collection']],
        ['name' => 'search', 'arguments' => ['query' => 'anything', 'collection' => 'saved']],
        ['name' => 'search', 'arguments' => ['query' => 'anything', 'collection' => 'totally_unknown_collection']],
    ];

    foreach ($cases as $call) {
        $res = mcpRpc($token, 'tools/call', $call)->assertOk()->assertJsonPath('result.isError', true);
        expect(mcpToolText($res))->toBe('Unknown collection.');
    }
});
