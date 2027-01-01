<?php

use App\Models\ExtractedEmail;
use App\Models\McpToken;
use App\Models\Source;
use App\Models\User;
use App\Models\UserSourceSetting;
use Illuminate\Support\Str;

function createTokenFor(User $user, array $topics = ['ai_data_science'], array $overrides = []): array
{
    $plainText = 'np_mcp_'.Str::random(40);

    $token = McpToken::forceCreate(array_merge([
        'user_id' => $user->id,
        'name' => 'Tools Token',
        'token_hash' => hash('sha256', $plainText),
        'last_four' => substr($plainText, -4),
        'topics' => $topics,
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
    expect($names)->toBe(['get_item', 'latest_items', 'list_topics', 'search']);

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
    $user = User::factory()->create();
    allowCeUser($user);

    $source = Source::factory()->create(['topic' => 'ai_data_science', 'source_name' => 'AI Weekly']);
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

    $topicsRes = mcpRpc($tokenAPlain, 'tools/call', ['name' => 'list_topics', 'arguments' => (object) []])
        ->assertOk()
        ->assertJsonPath('result.isError', false);
    expect(mcpToolText($topicsRes))->toContain('ai_data_science')->toContain('AI & Data Science');
    expect($tokenA->fresh()->last_used_at)->not->toBeNull();

    $latestRes = mcpRpc($tokenAPlain, 'tools/call', [
        'name' => 'latest_items',
        'arguments' => ['topic' => 'ai_data_science'],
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
    mcpRpc($tokenAPlain, 'tools/call', ['name' => 'list_topics', 'arguments' => (object) []])
        ->assertStatus(401);

    // Create token B -> works again.
    [$tokenBPlain] = createTokenFor($user, ['ai_data_science']);
    mcpRpc($tokenBPlain, 'tools/call', ['name' => 'list_topics', 'arguments' => (object) []])
        ->assertOk()
        ->assertJsonPath('result.isError', false);
});

it('scopes list_topics, latest_items, get_item, and search strictly to allowed topics', function () {
    $user = User::factory()->create();
    allowCeUser($user);

    $sourceA = Source::factory()->create(['topic' => 'ai_data_science']);
    $sourceB = Source::factory()->create(['topic' => 'software_development']);
    UserSourceSetting::factory()->create(['user_id' => $user->id, 'source_id' => $sourceA->id, 'status' => 'active']);
    UserSourceSetting::factory()->create(['user_id' => $user->id, 'source_id' => $sourceB->id, 'status' => 'active']);

    $itemA = ExtractedEmail::factory()->create([
        'user_id' => $user->id,
        'source_id' => $sourceA->id,
        'subject' => 'Quantum AI',
        'sent_at' => now()->subDay(),
    ]);
    $itemB = ExtractedEmail::factory()->create([
        'user_id' => $user->id,
        'source_id' => $sourceB->id,
        'subject' => 'Quantum Compilers',
        'sent_at' => now()->subDay(),
    ]);

    [$plain] = createTokenFor($user, ['ai_data_science']);

    $topicsText = mcpToolText(mcpRpc($plain, 'tools/call', ['name' => 'list_topics', 'arguments' => (object) []])->assertOk());
    expect($topicsText)->toContain('ai_data_science')
        ->and($topicsText)->not->toContain('software_development');

    $outOfScopeLatest = mcpRpc($plain, 'tools/call', ['name' => 'latest_items', 'arguments' => ['topic' => 'software_development']])
        ->assertOk()
        ->assertJsonPath('result.isError', true);
    $nonExistentLatest = mcpRpc($plain, 'tools/call', ['name' => 'latest_items', 'arguments' => ['topic' => 'nonexistent_topic']])
        ->assertOk()
        ->assertJsonPath('result.isError', true);
    expect(mcpToolText($outOfScopeLatest))->toBe(mcpToolText($nonExistentLatest));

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
        'arguments' => ['query' => 'Quantum', 'topic' => 'software_development'],
    ])->assertOk()->assertJsonPath('result.isError', true);
    $nonExistentSearch = mcpRpc($plain, 'tools/call', [
        'name' => 'search',
        'arguments' => ['query' => 'Quantum', 'topic' => 'nonexistent_topic'],
    ])->assertOk()->assertJsonPath('result.isError', true);
    expect(mcpToolText($outOfScopeSearch))->toBe(mcpToolText($nonExistentSearch));
});

it('rejects purpose keys and uncategorized as topic arguments and drops invalid topics', function () {
    $user = User::factory()->create();
    allowCeUser($user);

    $purposeSource = Source::factory()->create(['topic' => null, 'purpose' => 'publication']);
    UserSourceSetting::factory()->create(['user_id' => $user->id, 'source_id' => $purposeSource->id, 'status' => 'active']);
    ExtractedEmail::factory()->create(['user_id' => $user->id, 'source_id' => $purposeSource->id, 'subject' => 'Purpose Item']);

    [$plain] = createTokenFor($user, ['ai_data_science', 'publication', 'uncategorized', 'retired_topic_key']);

    $topicsText = mcpToolText(mcpRpc($plain, 'tools/call', ['name' => 'list_topics', 'arguments' => (object) []])->assertOk());
    expect($topicsText)->toContain('ai_data_science')
        ->and($topicsText)->not->toContain('publication')
        ->and($topicsText)->not->toContain('uncategorized')
        ->and($topicsText)->not->toContain('retired_topic_key');

    mcpRpc($plain, 'tools/call', ['name' => 'latest_items', 'arguments' => ['topic' => 'publication']])
        ->assertOk()
        ->assertJsonPath('result.isError', true);

    mcpRpc($plain, 'tools/call', ['name' => 'latest_items', 'arguments' => ['topic' => 'uncategorized']])
        ->assertOk()
        ->assertJsonPath('result.isError', true);
});

it('isolates items between two users sharing the same source', function () {
    $user1 = User::factory()->create();
    $user2 = User::factory()->create();
    allowCeUser($user1, $user2);

    $sharedSource = Source::factory()->create(['topic' => 'ai_data_science']);
    UserSourceSetting::factory()->create(['user_id' => $user1->id, 'source_id' => $sharedSource->id, 'status' => 'active']);
    UserSourceSetting::factory()->create(['user_id' => $user2->id, 'source_id' => $sharedSource->id, 'status' => 'active']);

    $item1 = ExtractedEmail::factory()->create([
        'user_id' => $user1->id,
        'source_id' => $sharedSource->id,
        'subject' => 'SharedTopic Item One',
        'sent_at' => now()->subHour(),
    ]);
    $item2 = ExtractedEmail::factory()->create([
        'user_id' => $user2->id,
        'source_id' => $sharedSource->id,
        'subject' => 'SharedTopic Item Two',
        'sent_at' => now()->subHour(),
    ]);

    [$plain1] = createTokenFor($user1, ['ai_data_science']);

    $latestText = mcpToolText(mcpRpc($plain1, 'tools/call', ['name' => 'latest_items', 'arguments' => ['topic' => 'ai_data_science']])->assertOk());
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
    $user = User::factory()->create();
    allowCeUser($user);

    $activeSource = Source::factory()->create(['topic' => 'ai_data_science']);
    UserSourceSetting::factory()->create(['user_id' => $user->id, 'source_id' => $activeSource->id, 'status' => 'active']);
    $visibleItem = ExtractedEmail::factory()->create(['user_id' => $user->id, 'source_id' => $activeSource->id, 'subject' => 'Visible Item', 'sent_at' => now()->subHour()]);
    $deletedItem = ExtractedEmail::factory()->create(['user_id' => $user->id, 'source_id' => $activeSource->id, 'subject' => 'Deleted Item', 'deleted_at' => now()]);

    foreach (['inactive', 'disabled'] as $status) {
        $src = Source::factory()->create(['topic' => 'ai_data_science']);
        UserSourceSetting::factory()->create(['user_id' => $user->id, 'source_id' => $src->id, 'status' => $status]);
        ExtractedEmail::factory()->create(['user_id' => $user->id, 'source_id' => $src->id, 'subject' => "Status {$status} Item"]);
    }

    $softDeletedSettingSource = Source::factory()->create(['topic' => 'ai_data_science']);
    UserSourceSetting::factory()->create(['user_id' => $user->id, 'source_id' => $softDeletedSettingSource->id, 'status' => 'active', 'deleted_at' => now()]);
    ExtractedEmail::factory()->create(['user_id' => $user->id, 'source_id' => $softDeletedSettingSource->id, 'subject' => 'SoftDeletedSetting Item']);

    $noSettingSource = Source::factory()->create(['topic' => 'ai_data_science']);
    ExtractedEmail::factory()->create(['user_id' => $user->id, 'source_id' => $noSettingSource->id, 'subject' => 'NoSetting Item']);

    [$plain] = createTokenFor($user, ['ai_data_science']);

    $latestText = mcpToolText(mcpRpc($plain, 'tools/call', ['name' => 'latest_items', 'arguments' => ['topic' => 'ai_data_science']])->assertOk());

    expect($latestText)->toContain($visibleItem->public_id)
        ->and($latestText)->not->toContain($deletedItem->public_id)
        ->and($latestText)->not->toContain('Status inactive Item')
        ->and($latestText)->not->toContain('Status disabled Item')
        ->and($latestText)->not->toContain('SoftDeletedSetting Item')
        ->and($latestText)->not->toContain('NoSetting Item');
});

it('names each item\'s source as its user sees it, never with another user\'s custom name', function () {
    $user = User::factory()->create();
    $other = User::factory()->create();
    allowCeUser($user, $other);

    $plain = Source::factory()->create(['topic' => 'ai_data_science', 'source_name' => 'Channel Original']);
    $renamed = Source::factory()->create(['topic' => 'ai_data_science', 'source_name' => 'Long Original Name']);
    UserSourceSetting::factory()->create(['user_id' => $user->id, 'source_id' => $plain->id, 'status' => 'active']);
    UserSourceSetting::factory()->create(['user_id' => $other->id, 'source_id' => $plain->id, 'status' => 'active', 'custom_name' => 'Other Users Label']);
    UserSourceSetting::factory()->create(['user_id' => $user->id, 'source_id' => $renamed->id, 'status' => 'active', 'custom_name' => 'My Label']);

    $a = ExtractedEmail::factory()->create(['user_id' => $user->id, 'source_id' => $plain->id, 'subject' => 'Plain item', 'sent_at' => now()->subHours(2)]);
    ExtractedEmail::factory()->create(['user_id' => $user->id, 'source_id' => $renamed->id, 'subject' => 'Renamed item', 'sent_at' => now()->subHour()]);

    [$token] = createTokenFor($user, ['ai_data_science']);

    foreach ([
        ['name' => 'latest_items', 'arguments' => ['topic' => 'ai_data_science']],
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
    $user = User::factory()->create();
    allowCeUser($user);

    $source = Source::factory()->create(['topic' => 'ai_data_science', 'source_name' => 'Video Channel']);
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

    $latest = json_decode(mcpToolText(mcpRpc($token, 'tools/call', ['name' => 'latest_items', 'arguments' => ['topic' => 'ai_data_science']])->assertOk()), true)['items'];
    expect(collect($latest)->pluck('has_content', 'title')->all())->toBe(['Agents in production' => true, 'No text' => false]);

    $found = json_decode(mcpToolText(mcpRpc($token, 'tools/call', ['name' => 'search', 'arguments' => ['query' => 'agent frameworks']])->assertOk()), true)['items'];
    expect(collect($found)->pluck('title')->all())->toBe(['Agents in production']);
});

it('returns email text only when the token allows it, in get_item, has_content and search', function () {
    $user = User::factory()->create();
    allowCeUser($user);

    $source = Source::factory()->create(['topic' => 'ai_data_science']);
    UserSourceSetting::factory()->create(['user_id' => $user->id, 'source_id' => $source->id, 'status' => 'active']);
    $mail = ExtractedEmail::factory()->create([
        'user_id' => $user->id, 'source_id' => $source->id, 'source_type' => 'email',
        'subject' => 'Weekly letter', 'summary' => null,
        'body' => '<p>Private unsubscribe link and newsletter text</p>', 'sent_at' => now()->subHour(),
    ]);

    [$titlesOnly] = createTokenFor($user, ['ai_data_science']);
    [$withText] = createTokenFor($user, ['ai_data_science'], ['include_email_text' => true]);

    $call = fn (string $token, string $tool, array $args) => json_decode(mcpToolText(mcpRpc($token, 'tools/call', ['name' => $tool, 'arguments' => $args])->assertOk()), true);

    // Off (the default): title only.
    expect($call($titlesOnly, 'get_item', ['id' => $mail->public_id])['content'])->toBeNull()
        ->and($call($titlesOnly, 'latest_items', ['topic' => 'ai_data_science'])['items'][0]['has_content'])->toBeFalse()
        ->and($call($titlesOnly, 'search', ['query' => 'unsubscribe'])['items'])->toBe([])
        ->and($call($titlesOnly, 'search', ['query' => 'Weekly letter'])['items'])->toHaveCount(1);

    // On: the email's text.
    expect($call($withText, 'get_item', ['id' => $mail->public_id])['content'])->toBe('Private unsubscribe link and newsletter text')
        ->and($call($withText, 'latest_items', ['topic' => 'ai_data_science'])['items'][0]['has_content'])->toBeTrue()
        ->and($call($withText, 'search', ['query' => 'unsubscribe'])['items'])->toHaveCount(1);
});

it('hides an email\'s summary too while email text is off', function () {
    $user = User::factory()->create();
    allowCeUser($user);

    $source = Source::factory()->create(['topic' => 'ai_data_science']);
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
    [$on] = createTokenFor($user, ['ai_data_science'], ['include_email_text' => true]);
    $call = fn (string $token, string $tool, array $args) => json_decode(mcpToolText(mcpRpc($token, 'tools/call', ['name' => $tool, 'arguments' => $args])->assertOk()), true);

    expect($call($off, 'get_item', ['id' => $mail->public_id])['content'])->toBeNull()
        ->and($call($off, 'search', ['query' => 'Confidential'])['items'])->toBe([])
        ->and($call($off, 'get_item', ['id' => $video->public_id])['content'])->toBe('Public summary words')
        ->and($call($off, 'search', ['query' => 'Public summary'])['items'])->toHaveCount(1)
        ->and($call($on, 'get_item', ['id' => $mail->public_id])['content'])->toBe('Confidential summary words')
        ->and($call($on, 'search', ['query' => 'Confidential'])['items'])->toHaveCount(1);
});
