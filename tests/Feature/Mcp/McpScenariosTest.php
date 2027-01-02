<?php

use App\Livewire\Settings\McpTokenForm;
use App\Livewire\Settings\McpTokens;
use App\Mcp\McpItemQuery;
use App\Models\ExtractedEmail;
use App\Models\McpToken;
use App\Models\Source;
use App\Models\User;
use App\Models\UserSourceSetting;
use App\Services\UpdateService;
use App\Services\UserSourceSettingService;
use Illuminate\Support\Str;
use Livewire\Livewire;

function scenarioIssueToken(User $user, array $collections = ['ai_data_science'], array $overrides = []): array
{
    $plainText = 'np_mcp_'.Str::random(40);

    $token = McpToken::forceCreate(array_merge([
        'user_id' => $user->id,
        'name' => 'Scenario Token',
        'token_hash' => hash('sha256', $plainText),
        'last_four' => substr($plainText, -4),
        'collections' => $collections,
        'expires_at' => now()->addDays(90),
    ], $overrides));

    return [$plainText, $token];
}

function scenarioRpc(string $plainToken, string $method, array $params = [], int $id = 1)
{
    return test()->withToken($plainToken)->postJson('/mcp', [
        'jsonrpc' => '2.0',
        'id' => $id,
        'method' => $method,
        'params' => $params === [] ? (object) [] : $params,
    ]);
}

function scenarioToolText($response): string
{
    $content = $response->json('result.content');
    expect($content)->toBeArray()->not->toBeEmpty();

    return collect($content)->pluck('text')->implode("\n");
}

function scenarioCallTool(string $plainToken, string $name, array $arguments = []): array
{
    $response = scenarioRpc($plainToken, 'tools/call', [
        'name' => $name,
        'arguments' => $arguments === [] ? (object) [] : $arguments,
    ])->assertOk()->assertJsonPath('result.isError', false);

    return json_decode(scenarioToolText($response), true);
}

function scenarioCallToolError(string $plainToken, string $name, array $arguments = []): string
{
    $response = scenarioRpc($plainToken, 'tools/call', [
        'name' => $name,
        'arguments' => $arguments === [] ? (object) [] : $arguments,
    ])->assertOk()->assertJsonPath('result.isError', true);

    return scenarioToolText($response);
}

it('pauses topic collections when auto-tagging is off, shows the amber badge, and restores everything when turned back on', function () {
    $user = User::factory()->create(['preferences' => ['auto_tagging' => true]]);
    allowCeUser($user);

    $aiSource = Source::factory()->create(['topic' => 'ai_data_science', 'source_type' => 'rss']);
    $otherSource = Source::factory()->create(['topic' => 'software_development', 'source_type' => 'rss']);
    UserSourceSetting::factory()->create(['user_id' => $user->id, 'source_id' => $aiSource->id, 'status' => 'active']);
    UserSourceSetting::factory()->create(['user_id' => $user->id, 'source_id' => $otherSource->id, 'status' => 'active']);

    $aiItem = ExtractedEmail::factory()->create([
        'user_id' => $user->id,
        'source_id' => $aiSource->id,
        'source_type' => 'rss',
        'subject' => 'PausedProbe AI Article',
        'sent_at' => now()->subHour(),
    ]);
    ExtractedEmail::factory()->create([
        'user_id' => $user->id,
        'source_id' => $otherSource->id,
        'source_type' => 'rss',
        'subject' => 'PausedProbe Software Article',
        'sent_at' => now()->subHour(),
    ]);

    [$plain] = scenarioIssueToken($user, ['ai_data_science']);

    // Step 1: auto-tagging ON -> readable, paused empty, no amber badge.
    $collectionsOn = scenarioCallTool($plain, 'list_collections');
    expect(collect($collectionsOn['collections'])->pluck('key')->all())->toBe(['ai_data_science'])
        ->and($collectionsOn['paused'])->toBe([]);

    expect(collect(scenarioCallTool($plain, 'latest_items', ['collection' => 'ai_data_science'])['items'])->pluck('id')->all())
        ->toBe([$aiItem->public_id]);
    expect(collect(scenarioCallTool($plain, 'search', ['query' => 'PausedProbe'])['items'])->pluck('id')->all())
        ->toBe([$aiItem->public_id]);
    expect(scenarioCallTool($plain, 'get_item', ['id' => $aiItem->public_id])['title'])
        ->toBe('PausedProbe AI Article');

    $this->actingAs($user);
    $htmlOn = Livewire::test(McpTokens::class)->html();
    expect($htmlOn)->not->toContain('Topics paused: auto-tagging is off');

    // Step 2: auto-tagging OFF -> paused lists it with reason, paused error on latest_items/search, no leak, amber badge.
    $user->forceFill(['preferences' => ['auto_tagging' => false]])->save();

    $collectionsOff = scenarioCallTool($plain, 'list_collections');
    expect($collectionsOff['collections'])->toBe([])
        ->and($collectionsOff['paused'])->toBe([
            [
                'key' => 'ai_data_science',
                'label' => 'AI & Data Science',
                'reason' => 'Auto-tagging is off in Neuplace settings.',
            ],
        ]);

    expect(scenarioCallToolError($plain, 'latest_items', ['collection' => 'ai_data_science']))
        ->toBe('This collection is paused: auto-tagging is off in Neuplace settings.');
    expect(scenarioCallToolError($plain, 'search', ['query' => 'PausedProbe', 'collection' => 'ai_data_science']))
        ->toBe('This collection is paused: auto-tagging is off in Neuplace settings.');

    // A key the token does not hold stays "Unknown collection." while off.
    expect(scenarioCallToolError($plain, 'latest_items', ['collection' => 'software_development']))
        ->toBe('Unknown collection.');
    expect(scenarioCallToolError($plain, 'search', ['query' => 'PausedProbe', 'collection' => 'software_development']))
        ->toBe('Unknown collection.');

    // No item leaks through get_item or an unfiltered search.
    scenarioCallToolError($plain, 'get_item', ['id' => $aiItem->public_id]);
    expect(scenarioCallTool($plain, 'search', ['query' => 'PausedProbe'])['items'])->toBe([]);

    $htmlOff = Livewire::test(McpTokens::class)->html();
    expect($htmlOff)->toContain('Topics paused: auto-tagging is off')
        ->toContain('amber');

    // Step 3: auto-tagging ON again -> all back, paused empty, badge gone.
    $user->forceFill(['preferences' => ['auto_tagging' => true]])->save();

    $collectionsRestored = scenarioCallTool($plain, 'list_collections');
    expect(collect($collectionsRestored['collections'])->pluck('key')->all())->toBe(['ai_data_science'])
        ->and($collectionsRestored['paused'])->toBe([]);

    expect(collect(scenarioCallTool($plain, 'latest_items', ['collection' => 'ai_data_science'])['items'])->pluck('id')->all())
        ->toBe([$aiItem->public_id]);
    expect(collect(scenarioCallTool($plain, 'search', ['query' => 'PausedProbe'])['items'])->pluck('id')->all())
        ->toBe([$aiItem->public_id]);
    expect(scenarioCallTool($plain, 'get_item', ['id' => $aiItem->public_id])['title'])
        ->toBe('PausedProbe AI Article');

    $htmlRestored = Livewire::test(McpTokens::class)->html();
    expect($htmlRestored)->not->toContain('Topics paused: auto-tagging is off');
});

it('allows renaming a topic-only token with auto-tagging off while keeping topics, and still refuses an empty lists-only token', function () {
    $user = User::factory()->create(['preferences' => ['auto_tagging' => false]]);
    allowCeUser($user);
    $this->actingAs($user);

    $aiSource = Source::factory()->create(['topic' => 'ai_data_science', 'source_type' => 'rss']);
    UserSourceSetting::factory()->create(['user_id' => $user->id, 'source_id' => $aiSource->id, 'status' => 'active']);
    $aiItem = ExtractedEmail::factory()->create([
        'user_id' => $user->id,
        'source_id' => $aiSource->id,
        'source_type' => 'rss',
        'subject' => 'TopicOnlyRenameItem',
        'sent_at' => now()->subHour(),
    ]);

    [$topicPlain, $topicToken] = scenarioIssueToken($user, ['ai_data_science'], ['name' => 'Original Topic Token']);
    [, $listsOnlyToken] = scenarioIssueToken($user, ['favorites'], ['name' => 'Lists Only Token']);

    // Topic-only token with auto-tagging off: rename saves with nothing ticked, topics kept.
    Livewire::test(McpTokenForm::class, ['tokenId' => $topicToken->id])
        ->assertSet('selectedCollections', [])
        ->set('name', 'Renamed Topic Token')
        ->set('selectedCollections', [])
        ->call('saveToken')
        ->assertHasNoErrors();

    expect($topicToken->fresh()->name)->toBe('Renamed Topic Token')
        ->and($topicToken->fresh()->collections)->toBe(['ai_data_science']);

    // Lists-only token with everything unticked is still refused.
    Livewire::test(McpTokenForm::class, ['tokenId' => $listsOnlyToken->id])
        ->set('name', 'Empty Lists Token')
        ->set('selectedCollections', [])
        ->call('saveToken')
        ->assertHasErrors(['selectedCollections'])
        ->assertSee('Select at least one collection.');

    expect($listsOnlyToken->fresh()->name)->toBe('Lists Only Token')
        ->and($listsOnlyToken->fresh()->collections)->toBe(['favorites']);

    // Creating a new token with nothing ticked is still refused.
    Livewire::test(McpTokenForm::class)
        ->set('name', 'Brand New Empty')
        ->set('selectedCollections', [])
        ->call('saveToken')
        ->assertHasErrors(['selectedCollections'])
        ->assertSee('Select at least one collection.');

    // Turn auto-tagging ON: topic-only token is readable again.
    $user->forceFill(['preferences' => ['auto_tagging' => true]])->save();

    $collections = scenarioCallTool($topicPlain, 'list_collections');
    expect(collect($collections['collections'])->pluck('key')->all())->toBe(['ai_data_science'])
        ->and($collections['paused'])->toBe([]);
    expect(collect(scenarioCallTool($topicPlain, 'latest_items', ['collection' => 'ai_data_science'])['items'])->pluck('id')->all())
        ->toBe([$aiItem->public_id]);
});

it('shows one Removed topic badge for obsolete keys, excludes them from paused, and drops them on save', function () {
    $user = User::factory()->create(['preferences' => ['auto_tagging' => true]]);
    allowCeUser($user);
    $this->actingAs($user);

    [$plain, $token] = scenarioIssueToken($user, ['favorites', 'obsolete_topic_one', 'obsolete_topic_two'], [
        'name' => 'Legacy Token',
    ]);

    // Never readable and never listed in paused.
    $collections = scenarioCallTool($plain, 'list_collections');
    expect(collect($collections['collections'])->pluck('key')->all())->toBe(['favorites'])
        ->and($collections['paused'])->toBe([]);
    expect(scenarioCallToolError($plain, 'latest_items', ['collection' => 'obsolete_topic_one']))
        ->toBe('Unknown collection.');

    // Badge shown once regardless of how many removed keys exist.
    $listComponent = Livewire::test(McpTokens::class);
    expect(substr_count($listComponent->html(), 'Removed topic'))->toBe(1);

    // Edit prefills only valid keys; rename + save drops removed keys and removes badge.
    Livewire::test(McpTokenForm::class, ['tokenId' => $token->id])
        ->assertSet('selectedCollections', ['favorites'])
        ->set('name', 'Cleaned Legacy Token')
        ->call('saveToken')
        ->assertHasNoErrors();

    expect($token->fresh()->name)->toBe('Cleaned Legacy Token')
        ->and($token->fresh()->collections)->toBe(['favorites'])
        ->and($listComponent->call('$refresh')->html())->not->toContain('Removed topic');
});

it('converts since timestamps with +03:00, -05:00, Z, and bare dates accurately to UTC', function () {
    $user = User::factory()->create(['preferences' => ['auto_tagging' => true]]);
    allowCeUser($user);

    $source = Source::factory()->create(['topic' => 'ai_data_science', 'source_type' => 'rss']);
    UserSourceSetting::factory()->create(['user_id' => $user->id, 'source_id' => $source->id, 'status' => 'active']);

    $beforeBare = ExtractedEmail::factory()->create([
        'user_id' => $user->id,
        'source_id' => $source->id,
        'source_type' => 'rss',
        'subject' => 'Before Bare Date',
        'sent_at' => '2026-12-31 23:59:59',
    ]);
    $afterBare = ExtractedEmail::factory()->create([
        'user_id' => $user->id,
        'source_id' => $source->id,
        'source_type' => 'rss',
        'subject' => 'After Bare Date',
        'sent_at' => '2027-01-01 00:00:01',
    ]);
    $beforeBoundary = ExtractedEmail::factory()->create([
        'user_id' => $user->id,
        'source_id' => $source->id,
        'source_type' => 'rss',
        'subject' => 'Before 08:00Z',
        'sent_at' => '2027-01-01 07:59:59',
    ]);
    $afterBoundary = ExtractedEmail::factory()->create([
        'user_id' => $user->id,
        'source_id' => $source->id,
        'source_type' => 'rss',
        'subject' => 'After 08:00Z',
        'sent_at' => '2027-01-01 08:00:01',
    ]);

    [$plain] = scenarioIssueToken($user, ['ai_data_science']);

    // +03:00: 11:00+03:00 == 08:00Z
    $plusThreeIds = collect(scenarioCallTool($plain, 'latest_items', [
        'collection' => 'ai_data_science',
        'since' => '2027-01-01T11:00:00+03:00',
    ])['items'])->pluck('id')->all();
    expect($plusThreeIds)->toBe([$afterBoundary->public_id]);

    // -05:00: 03:00-05:00 == 08:00Z
    $minusFiveIds = collect(scenarioCallTool($plain, 'latest_items', [
        'collection' => 'ai_data_science',
        'since' => '2027-01-01T03:00:00-05:00',
    ])['items'])->pluck('id')->all();
    expect($minusFiveIds)->toBe([$afterBoundary->public_id]);

    // Z: 08:00Z
    $zuluIds = collect(scenarioCallTool($plain, 'latest_items', [
        'collection' => 'ai_data_science',
        'since' => '2027-01-01T08:00:00Z',
    ])['items'])->pluck('id')->all();
    expect($zuluIds)->toBe([$afterBoundary->public_id]);

    // Bare date: 2027-01-01 == 2027-01-01 00:00:00Z
    $bareIds = collect(scenarioCallTool($plain, 'latest_items', [
        'collection' => 'ai_data_science',
        'since' => '2027-01-01',
    ])['items'])->pluck('id')->all();
    expect($bareIds)->toBe([
        $afterBoundary->public_id,
        $beforeBoundary->public_id,
        $afterBare->public_id,
    ])->not->toContain($beforeBare->public_id);
});

it('searches visible body text only, handles case, accents, entities, deep text, email gating, candidate overflow, ordering, limit, and scope', function () {
    $user = User::factory()->create(['preferences' => ['auto_tagging' => true]]);
    $otherUser = User::factory()->create(['preferences' => ['auto_tagging' => true]]);
    allowCeUser($user, $otherUser);

    $inScopeSource = Source::factory()->create(['topic' => 'ai_data_science', 'source_type' => 'rss']);
    $outOfScopeSource = Source::factory()->create(['topic' => 'software_development', 'source_type' => 'rss']);
    UserSourceSetting::factory()->create(['user_id' => $user->id, 'source_id' => $inScopeSource->id, 'status' => 'active']);
    UserSourceSetting::factory()->create(['user_id' => $user->id, 'source_id' => $outOfScopeSource->id, 'status' => 'active']);
    UserSourceSetting::factory()->create(['user_id' => $otherUser->id, 'source_id' => $inScopeSource->id, 'status' => 'active']);

    // 1. Markup, attributes, URLs in tags, style, and script must NOT match.
    ExtractedEmail::factory()->create([
        'user_id' => $user->id,
        'source_id' => $inScopeSource->id,
        'source_type' => 'rss',
        'subject' => 'Clean Subject',
        'summary' => 'Clean Summary',
        'body' => '<style>.StyleOnlyNeedle { color: red; }</style>'
            .'<script>const secret = "ScriptOnlyNeedle";</script>'
            .'<a href="https://example.com/AttrUrlNeedle" data-tag="AttrOnlyNeedle">Visible Link</a>'
            .'<customtagonlyneedle>Plain</customtagonlyneedle>',
        'sent_at' => now()->subMinute(),
    ]);

    // 2. Visible text: case-insensitive, accented, R&D vs R&amp;D, beyond 4000 chars.
    $visibleMatch = ExtractedEmail::factory()->create([
        'user_id' => $user->id,
        'source_id' => $inScopeSource->id,
        'source_type' => 'rss',
        'subject' => 'Visible Match Item',
        'summary' => 'Short summary',
        'body' => '<p>CaseCheckVisibleNeedle and Café Résumé and our R&amp;D department.</p>'
            .str_repeat('<p>Filler text for length padding.</p>', 150)
            .'<p>DeepTailNeedleBeyond4000</p>',
        'sent_at' => now()->subMinutes(5),
    ]);

    // 3. Email body gating.
    $emailItem = ExtractedEmail::factory()->create([
        'user_id' => $user->id,
        'source_id' => $inScopeSource->id,
        'source_type' => 'email',
        'subject' => 'Newsletter Issue',
        'summary' => 'Newsletter summary',
        'body' => '<p>EmailOnlyBodyNeedle</p>',
        'sent_at' => now()->subMinutes(6),
    ]);

    // 4. Out-of-scope and other-user items must never appear.
    ExtractedEmail::factory()->create([
        'user_id' => $user->id,
        'source_id' => $outOfScopeSource->id,
        'source_type' => 'rss',
        'subject' => 'CaseCheckVisibleNeedle OutOfScope',
        'body' => '<p>CaseCheckVisibleNeedle</p>',
        'sent_at' => now()->subMinutes(2),
    ]);
    ExtractedEmail::factory()->create([
        'user_id' => $otherUser->id,
        'source_id' => $inScopeSource->id,
        'source_type' => 'rss',
        'subject' => 'CaseCheckVisibleNeedle OtherUser',
        'body' => '<p>CaseCheckVisibleNeedle</p>',
        'sent_at' => now()->subMinutes(2),
    ]);

    // 5. Over 20 newer markup-only candidates do not hide an older real match.
    for ($i = 0; $i < 25; $i++) {
        ExtractedEmail::factory()->create([
            'user_id' => $user->id,
            'source_id' => $inScopeSource->id,
            'source_type' => 'rss',
            'subject' => 'Decoy '.$i,
            'summary' => 'Decoy summary',
            'body' => '<div data-marker="OverflowProbe">No visible match</div>',
            'sent_at' => now()->subMinutes(10 + $i),
        ]);
    }
    $olderRealMatch = ExtractedEmail::factory()->create([
        'user_id' => $user->id,
        'source_id' => $inScopeSource->id,
        'source_type' => 'rss',
        'subject' => 'Older Real Overflow Match',
        'summary' => 'Summary',
        'body' => '<p>Real visible OverflowProbe text</p>',
        'sent_at' => now()->subHours(2),
    ]);

    // 6. Ordering newest first across title and body matches, and limit holds.
    $orderBody1 = ExtractedEmail::factory()->create([
        'user_id' => $user->id,
        'source_id' => $inScopeSource->id,
        'source_type' => 'rss',
        'subject' => 'First Body',
        'body' => '<p>OrderProbe</p>',
        'sent_at' => now()->subHours(3),
    ]);
    $orderTitle2 = ExtractedEmail::factory()->create([
        'user_id' => $user->id,
        'source_id' => $inScopeSource->id,
        'source_type' => 'rss',
        'subject' => 'OrderProbe Second Title',
        'body' => '<p>Nothing here</p>',
        'sent_at' => now()->subHours(4),
    ]);
    $orderBody3 = ExtractedEmail::factory()->create([
        'user_id' => $user->id,
        'source_id' => $inScopeSource->id,
        'source_type' => 'rss',
        'subject' => 'Third Body',
        'body' => '<p>OrderProbe</p>',
        'sent_at' => now()->subHours(5),
    ]);
    ExtractedEmail::factory()->create([
        'user_id' => $user->id,
        'source_id' => $inScopeSource->id,
        'source_type' => 'rss',
        'subject' => 'OrderProbe Fourth Title',
        'body' => '<p>Nothing here</p>',
        'sent_at' => now()->subHours(6),
    ]);

    [$tokenOff] = scenarioIssueToken($user, ['ai_data_science'], ['gmail_consented_at' => null]);
    [$tokenOn] = scenarioIssueToken($user, ['ai_data_science'], ['gmail_consented_at' => now()]);

    // Markup/style/script/tag-only needles do not match.
    foreach (['StyleOnlyNeedle', 'ScriptOnlyNeedle', 'AttrUrlNeedle', 'AttrOnlyNeedle', 'customtagonlyneedle'] as $needle) {
        expect(scenarioCallTool($tokenOff, 'search', ['query' => $needle])['items'])->toBe([]);
    }

    // Visible text: case-insensitive, accented, R&D vs R&amp;D, beyond 4000 chars, out-of-scope excluded.
    // Accent-insensitive matching comes from MySQL's collation, which SQLite does not have.
    foreach (['casecheckvisibleneedle', 'café résumé', 'R&D', 'DeepTailNeedleBeyond4000'] as $needle) {
        $ids = collect(scenarioCallTool($tokenOff, 'search', ['query' => $needle])['items'])->pluck('id')->all();
        expect($ids)->toBe([$visibleMatch->public_id]);
    }

    // Email item only appears when Gmail is on, and its body is never searched.
    expect(scenarioCallTool($tokenOff, 'search', ['query' => 'Newsletter Issue'])['items'])->toBe([])
        ->and(scenarioCallTool($tokenOff, 'search', ['query' => 'EmailOnlyBodyNeedle'])['items'])->toBe([])
        ->and(collect(scenarioCallTool($tokenOn, 'search', ['query' => 'Newsletter Issue'])['items'])->pluck('id')->all())
        ->toBe([$emailItem->public_id])
        ->and(scenarioCallTool($tokenOn, 'search', ['query' => 'EmailOnlyBodyNeedle'])['items'])->toBe([]);

    // Over 20 newer markup-only candidates do not hide the older real match.
    expect(collect(scenarioCallTool($tokenOff, 'search', ['query' => 'OverflowProbe'])['items'])->pluck('id')->all())
        ->toBe([$olderRealMatch->public_id]);

    // Order is newest first across title and body matches; limit holds.
    $orderedIds = collect(scenarioCallTool($tokenOff, 'search', ['query' => 'OrderProbe', 'limit' => 3])['items'])->pluck('id')->all();
    expect($orderedIds)->toBe([
        $orderBody1->public_id,
        $orderTitle2->public_id,
        $orderBody3->public_id,
    ]);
});

it('reports item_count_30d and item_count_total accurately for old and recent saved items', function () {
    $user = User::factory()->create();
    allowCeUser($user);

    $source = Source::factory()->create(['topic' => 'ai_data_science', 'source_type' => 'rss']);
    UserSourceSetting::factory()->create(['user_id' => $user->id, 'source_id' => $source->id, 'status' => 'active']);

    ExtractedEmail::factory()->create([
        'user_id' => $user->id,
        'source_id' => $source->id,
        'source_type' => 'rss',
        'subject' => 'Old Saved Item',
        'saved_at' => now()->subMinute(),
        'sent_at' => now()->subDays(100),
    ]);

    [$plain] = scenarioIssueToken($user, ['saved']);

    $step1 = collect(scenarioCallTool($plain, 'list_collections')['collections'])->keyBy('key')['saved'];
    expect($step1['item_count_30d'])->toBe(0)
        ->and($step1['item_count_total'])->toBe(1);

    ExtractedEmail::factory()->create([
        'user_id' => $user->id,
        'source_id' => $source->id,
        'source_type' => 'rss',
        'subject' => 'Recent Saved Item',
        'saved_at' => now()->subMinute(),
        'sent_at' => now()->subDays(5),
    ]);

    $step2 = collect(scenarioCallTool($plain, 'list_collections')['collections'])->keyBy('key')['saved'];
    expect($step2['item_count_30d'])->toBe(1)
        ->and($step2['item_count_total'])->toBe(2);
});

it('still returns content when a body has a 1.2 MB style block after visible text', function () {
    $user = User::factory()->create(['preferences' => ['auto_tagging' => true]]);
    allowCeUser($user);

    $source = Source::factory()->create(['topic' => 'ai_data_science', 'source_type' => 'rss']);
    UserSourceSetting::factory()->create(['user_id' => $user->id, 'source_id' => $source->id, 'status' => 'active']);

    $stylePayload = str_repeat('a{color:red}', 105000); // ~1.26 MB
    $item = ExtractedEmail::factory()->create([
        'user_id' => $user->id,
        'source_id' => $source->id,
        'source_type' => 'rss',
        'subject' => 'Large Style Body',
        'body' => '<p>Visible opening sentence before huge style block.</p><style>'.$stylePayload.'</style>',
        'sent_at' => now()->subHour(),
    ]);

    [$plain] = scenarioIssueToken($user, ['ai_data_science']);

    $result = scenarioCallTool($plain, 'get_item', ['id' => $item->public_id]);
    expect($result['content'])->not->toBeNull()
        ->toContain('Visible opening sentence before huge style block.')
        ->not->toContain('color:red');
});

it('keeps the text of a body whose head tag is never closed', function () {
    expect(McpItemQuery::cleanBody('<html><head><title>Issue 12</title><body><p>Visible paragraph.</p></body></html>'))
        ->toContain('Visible paragraph.');
});

it('includes a positive Retry-After header on both 429 rate-limit responses', function () {
    $user = User::factory()->create();
    allowCeUser($user);

    [$plain] = scenarioIssueToken($user, ['favorites']);

    $initParams = [
        'protocolVersion' => '2025-11-25',
        'capabilities' => (object) [],
        'clientInfo' => ['name' => 'pest', 'version' => '1.0'],
    ];

    // 1. Valid token rate limit (60/min).
    for ($i = 0; $i < 60; $i++) {
        scenarioRpc($plain, 'initialize', $initParams)->assertOk();
    }

    $validLimitRes = scenarioRpc($plain, 'initialize', $initParams)->assertStatus(429);
    expect((int) $validLimitRes->headers->get('Retry-After'))->toBeGreaterThan(0);

    // 2. Failed auth rate limit (10/min per IP + presented token hash).
    $badToken = 'np_mcp_'.Str::random(40);
    for ($i = 0; $i < 10; $i++) {
        scenarioRpc($badToken, 'initialize', $initParams)->assertStatus(401);
    }

    $failedLimitRes = scenarioRpc($badToken, 'initialize', $initParams)->assertStatus(429);
    expect((int) $failedLimitRes->headers->get('Retry-After'))->toBeGreaterThan(0);
});

it('shows the same favorites and watchlist items as the app while a source is starred, paused, disabled, and unstarred', function () {
    $user = User::factory()->create();
    allowCeUser($user);

    $source = Source::factory()->create(['source_type' => 'rss']);
    $setting = UserSourceSetting::factory()->create([
        'user_id' => $user->id,
        'source_id' => $source->id,
        'status' => 'active',
        'is_favorite' => false,
        'watchlist_type' => null,
    ]);
    $item = ExtractedEmail::factory()->create(['user_id' => $user->id, 'source_id' => $source->id, 'source_type' => 'rss', 'sent_at' => now()->subHour()]);

    [$plain] = scenarioIssueToken($user, ['favorites', 'watchlist']);
    $settings = app(UserSourceSettingService::class);

    $check = function (bool $inFavorites, bool $inWatchlist) use ($plain, $user, $item): void {
        $updates = app(UpdateService::class);
        $app = [
            'favorites' => $updates->queryForFavorites($user->id)->pluck('public_id')->all(),
            'watchlist' => $updates->queryForWatchlist($user->id)->pluck('public_id')->all(),
        ];

        expect($app['favorites'])->toBe($inFavorites ? [$item->public_id] : [])
            ->and($app['watchlist'])->toBe($inWatchlist ? [$item->public_id] : []);

        foreach ($app as $collection => $ids) {
            expect(collect(scenarioCallTool($plain, 'latest_items', ['collection' => $collection])['items'])->pluck('id')->all())->toBe($ids);
        }
    };
    $change = function (array $values) use ($setting, $settings, $user, $source): void {
        $setting->fresh()->update($values);
        $settings->clearUserCache($user->id, $source->id);
    };

    $check(false, false);

    $settings->toggleFavorite($user->id, $source->id);
    $check(true, false);

    $change(['watchlist_type' => 'priority']);
    $check(true, true);

    $change(['status' => 'inactive']);
    $check(true, true);

    $change(['status' => null]);
    $check(true, true);

    $change(['status' => 'disabled']);
    $check(true, false);

    $change(['status' => 'active']);
    $check(true, true);

    $settings->toggleFavorite($user->id, $source->id);
    $check(false, true);
});

it('keeps text after a "<" that is not an HTML tag in titles', function (string $raw, string $expected) {
    expect(McpItemQuery::sanitizeText($raw, 300, true))->toBe($expected);
})->with([
    ['Why I <3 SQLite, and you should too', 'Why I <3 SQLite, and you should too'],
    ['Why I &lt;3 SQLite', 'Why I <3 SQLite'],
    ['When a<b and b>c', 'When a<b and b>c'],
    ['Understanding List<String> and Option<T>', 'Understanding List<String> and Option<T>'],
    ['5 < 6', '5 < 6'],
    ['A <b>bold</b> <a href="https://example.com">link</a><br/>', 'A bold link'],
    ['Learn &lt;b&gt; in HTML', 'Learn <b> in HTML'],
]);

it('keeps text after a "<" that is not an HTML tag in bodies', function (string $raw, string $expected) {
    expect(McpItemQuery::cleanBody($raw))->toBe($expected);
})->with([
    ['<p>I <3 SQL</p><p>Second</p>', "I <3 SQL\nSecond"],
    ['<p>I &lt;3 SQL and List&lt;String&gt; too</p>', 'I <3 SQL and List<String> too'],
    ['Plain text, x <= 3, more text', 'Plain text, x <= 3, more text'],
    ['<p title="1 <3">Kept</p><!-- a <3 --> end', "Kept\nend"],
]);

it('cleans a broken 500 KB body in a moment', function (string $piece) {
    $body = '<p>Visible start.</p>'.str_repeat($piece, intdiv(McpItemQuery::MAX_RAW_BODY_BYTES, strlen($piece)));
    $start = microtime(true);

    expect(McpItemQuery::cleanBody($body, 4000))->toStartWith('Visible start.')
        ->and(microtime(true) - $start)->toBeLessThan(2.0);
})->with([['<head x> '], ['<style></style>'], ['<noscript>'], ['<head '], ['<script>'], ['<style '], ['<br '], ["\r"], ['&nbsp;'], ["\n "], ['<']]);

it('drops hidden blocks and keeps the text around them', function (string $raw, string $expected) {
    expect(McpItemQuery::cleanBody($raw))->toBe($expected);
})->with([
    ['One <STYLE type="a">x{}</STYLE > two <script>if (a<b) {}</script>three', 'One two three'],
    ['<head><style>x{}</style><title>T</title></head><p>Body</p>', 'Body'],
    ['<head><title>T</title><header><p>Top</p></header><p>Body</p>', "TTop\nBody"],
    ['Start <script>never closed', 'Start'],
]);
