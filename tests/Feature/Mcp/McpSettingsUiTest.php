<?php

use App\Livewire\Settings\McpTokenForm;
use App\Livewire\Settings\McpTokens;
use App\Models\ExtractedEmail;
use App\Models\McpToken;
use App\Models\Source;
use App\Models\User;
use App\Models\UserSourceSetting;
use App\Services\UserSourceSettingService;
use Livewire\Features\SupportLockedProperties\CannotUpdateLockedPropertyException;
use Livewire\Livewire;

it('completes the settings UI journey: create token, show secret once, hide on second render, revoke, and create again', function () {
    $user = User::factory()->create(['preferences' => ['auto_tagging' => true]]);
    allowCeUser($user);
    $this->actingAs($user);

    $this->get(route('settings.viewer', ['page' => 'system']))
        ->assertOk()
        ->assertSee('MCP');

    $component = Livewire::test(McpTokenForm::class)
        ->set('name', 'Weekly AI Script')
        ->set('selectedCollections', ['favorites', 'ai_data_science'])
        ->set('expiry', '90')
        ->call('saveToken')
        ->assertHasNoErrors();

    $html = $component->html();
    expect($html)->toContain('claude mcp add')
        ->and(preg_match('/np_mcp_[A-Za-z0-9]{40}/', $html, $matches))->toBe(1);

    $secret = $matches[0];
    $lastFour = substr($secret, -4);

    // Second render must NOT contain the secret again, while the list shows the last 4 chars.
    $component->call('$refresh');
    $secondHtml = $component->html();
    expect($secondHtml)->not->toContain($secret);

    $listHtml = Livewire::test(McpTokens::class)->html();
    expect($listHtml)->toContain($lastFour)
        ->and($listHtml)->toContain('Weekly AI Script');

    // Token works over HTTP.
    $this->withToken($secret)->postJson('/mcp', [
        'jsonrpc' => '2.0',
        'id' => 1,
        'method' => 'tools/list',
        'params' => (object) [],
    ])->assertOk();

    // Revoke immediately invalidates the token.
    $token = McpToken::where('user_id', $user->id)->firstOrFail();
    Livewire::test(McpTokens::class)->call('revokeToken', $token->id)->assertHasNoErrors();

    $this->withToken($secret)->postJson('/mcp', [
        'jsonrpc' => '2.0',
        'id' => 2,
        'method' => 'tools/list',
        'params' => (object) [],
    ])->assertStatus(401);

    // Create again works and produces a new working secret.
    $secondForm = Livewire::test(McpTokenForm::class)
        ->set('name', 'Second Script')
        ->set('selectedCollections', ['saved'])
        ->set('expiry', '30')
        ->call('saveToken')
        ->assertHasNoErrors();

    expect(preg_match('/np_mcp_[A-Za-z0-9]{40}/', $secondForm->html(), $secondMatches))->toBe(1);
    $secondSecret = $secondMatches[0];
    expect($secondSecret)->not->toBe($secret);

    $this->withToken($secondSecret)->postJson('/mcp', [
        'jsonrpc' => '2.0',
        'id' => 3,
        'method' => 'tools/list',
        'params' => (object) [],
    ])->assertOk();
});

it('hides the MCP tokens section on system settings when NEUPLACE_MCP is false', function () {
    config(['neuplace.mcp' => false]);

    $user = User::factory()->create();
    allowCeUser($user);
    $this->actingAs($user);

    $this->get(route('settings.viewer', ['page' => 'system']))
        ->assertOk()
        ->assertDontSeeLivewire(McpTokens::class)
        ->assertDontSee('Read-only MCP tokens')
        ->assertDontSee('MCP access');
});

it('shows the MCP tokens section on system settings when NEUPLACE_MCP is true', function () {
    config(['neuplace.mcp' => true]);

    $user = User::factory()->create();
    allowCeUser($user);
    $this->actingAs($user);

    $this->get(route('settings.viewer', ['page' => 'system']))
        ->assertOk()
        ->assertSeeLivewire(McpTokens::class)
        ->assertSee('Read-only MCP tokens')
        ->assertSee('MCP access');
});

it('shows the MCP tokens section only to the install owner, under AI on the System page', function () {
    $owner = User::factory()->create();
    $other = User::factory()->create();
    allowCeUser($owner, $other);

    $html = $this->actingAs($owner)->get(route('settings.viewer', ['page' => 'system']))
        ->assertOk()
        ->assertSeeLivewire(McpTokens::class)
        ->getContent();
    expect(strpos($html, 'id="system"'))->toBeLessThan(strpos($html, '>MCP access<'))
        ->and(strpos($html, 'id="integrations"'))->toBeLessThan(strpos($html, 'id="system"'));

    $this->actingAs($other)->get(route('settings.viewer', ['page' => 'system']))
        ->assertOk()
        ->assertDontSeeLivewire(McpTokens::class)
        ->assertDontSee('MCP access');
});

it('renders working copy buttons for the new token and the claude command', function () {
    $user = User::factory()->create();
    allowCeUser($user);
    $this->actingAs($user);

    $html = Livewire::test(McpTokenForm::class)
        ->set('name', 'Copy check')
        ->set('selectedCollections', ['favorites'])
        ->set('expiry', '90')
        ->call('saveToken')
        ->html();

    expect($html)->not->toContain('@js(')
        ->and($html)->toContain('navigator.clipboard?.writeText(token)')
        ->and($html)->toContain('navigator.clipboard?.writeText(cmd)')
        ->and($html)->toMatch("/x-data=\"\{ copiedToken: false, copiedCmd: false, token: 'np_mcp_[A-Za-z0-9]{40}', cmd: 'claude mcp add /");
});

it('creates tokens with Gmail off by default and on when ticked with consent, and shows which', function () {
    $user = User::factory()->create();
    allowCeUser($user);
    $this->actingAs($user);

    Livewire::test(McpTokenForm::class)
        ->set('name', 'Titles only')
        ->set('selectedCollections', ['favorites'])
        ->call('saveToken')
        ->assertHasNoErrors();
    expect(Livewire::test(McpTokens::class)->html())->not->toMatch('/<[^>]*>\s*Gmail\s*<\//');

    Livewire::test(McpTokenForm::class)
        ->set('name', 'With mail')
        ->set('selectedCollections', ['favorites'])
        ->set('includeGmail', true)
        ->set('gmailConsent', true)
        ->call('saveToken')
        ->assertHasNoErrors();
    expect(Livewire::test(McpTokens::class)->html())->toMatch('/<[^>]*>\s*Gmail\s*<\//');

    expect(McpToken::where('name', 'Titles only')->value('gmail_consented_at'))->toBeNull()
        ->and(McpToken::where('name', 'With mail')->value('gmail_consented_at'))->not->toBeNull();
});

it('lets only the install owner open, create and revoke MCP tokens', function () {
    $owner = User::factory()->create();
    $other = User::factory()->create();
    allowCeUser($owner, $other);

    $this->actingAs($owner);
    Livewire::test(McpTokenForm::class)
        ->set('name', 'Owner token')->set('selectedCollections', ['favorites'])->call('saveToken')
        ->assertHasNoErrors();
    $ownerToken = McpToken::where('user_id', $owner->id)->firstOrFail();

    $this->actingAs($other);
    Livewire::test(McpTokens::class)->assertForbidden();
    Livewire::test(McpTokenForm::class)->assertForbidden();
    expect(McpToken::where('user_id', $other->id)->count())->toBe(0)
        ->and($ownerToken->fresh()->revoked_at)->toBeNull();
});

it('checks favorites, watchlist, and saved by default with all unchecked, and requires at least one collection', function () {
    $user = User::factory()->create();
    allowCeUser($user);
    $this->actingAs($user);

    Livewire::test(McpTokenForm::class)
        ->assertSet('selectedCollections', ['favorites', 'watchlist', 'saved'])
        ->assertSee('All updates')
        ->set('name', 'Default Lists Token')
        ->call('saveToken')
        ->assertHasNoErrors();

    $token = McpToken::where('name', 'Default Lists Token')->firstOrFail();
    expect($token->collections)->toBe(['favorites', 'watchlist', 'saved'])
        ->and($token->collections)->not->toContain('all');

    // Clearing all collections fails validation; fresh form starts with defaults.
    Livewire::test(McpTokenForm::class)
        ->assertSet('selectedCollections', ['favorites', 'watchlist', 'saved'])
        ->set('name', 'Empty Token')
        ->set('selectedCollections', [])
        ->call('saveToken')
        ->assertHasErrors(['selectedCollections']);
});

it('shows topic checkboxes only when auto-tagging is on and rejects topic keys when off', function () {
    $user = User::factory()->create(['preferences' => ['auto_tagging' => false]]);
    allowCeUser($user);
    $this->actingAs($user);

    Livewire::test(McpTokenForm::class)
        ->assertSee('Turn on auto-tagging in AI settings to share topics.')
        ->assertDontSee('AI & Data Science')
        ->set('name', 'Sneaky Topic')
        ->set('selectedCollections', ['ai_data_science'])
        ->call('saveToken')
        ->assertHasErrors(['selectedCollections.*']);

    expect(McpToken::where('name', 'Sneaky Topic')->exists())->toBeFalse();

    // Turn auto-tagging on -> topic checkboxes appear and can be selected.
    $user->forceFill(['preferences' => ['auto_tagging' => true]])->save();

    Livewire::test(McpTokenForm::class)
        ->assertDontSee('Turn on auto-tagging in AI settings to share topics.')
        ->assertSee('AI & Data Science')
        ->set('name', 'Topic Enabled Token')
        ->set('selectedCollections', ['favorites', 'ai_data_science'])
        ->call('saveToken')
        ->assertHasNoErrors();

    Livewire::test(McpTokens::class)
        ->assertSee('Favorites')
        ->assertSee('AI & Data Science');

    $token = McpToken::where('name', 'Topic Enabled Token')->firstOrFail();
    expect($token->collections)->toBe(['favorites', 'ai_data_science']);
});

it('completes the edit token journey: create, narrow, widen, toggle Gmail, keeping secret and expiry unchanged', function () {
    $user = User::factory()->create(['preferences' => ['auto_tagging' => true]]);
    allowCeUser($user);
    $this->actingAs($user);

    $favSource = Source::factory()->create(['topic' => 'ai_data_science', 'source_type' => 'rss']);
    $watchSource = Source::factory()->create(['topic' => 'ai_data_science', 'source_type' => 'rss']);
    $savedSource = Source::factory()->create(['topic' => 'ai_data_science', 'source_type' => 'rss']);
    UserSourceSetting::factory()->create(['user_id' => $user->id, 'source_id' => $favSource->id, 'status' => 'active']);
    UserSourceSetting::factory()->create(['user_id' => $user->id, 'source_id' => $watchSource->id, 'status' => 'active', 'watchlist_type' => 'priority']);
    UserSourceSetting::factory()->create(['user_id' => $user->id, 'source_id' => $savedSource->id, 'status' => 'active']);
    app(UserSourceSettingService::class)->toggleFavorite($user->id, $favSource->id);

    ExtractedEmail::factory()->create([
        'user_id' => $user->id,
        'source_id' => $favSource->id,
        'source_type' => 'rss',
        'subject' => 'EditJourney Fav',
        'sent_at' => now()->subHour(),
    ]);
    ExtractedEmail::factory()->create([
        'user_id' => $user->id,
        'source_id' => $watchSource->id,
        'source_type' => 'rss',
        'subject' => 'EditJourney Watch',
        'sent_at' => now()->subHour(),
    ]);
    $savedMail = ExtractedEmail::factory()->create([
        'user_id' => $user->id,
        'source_id' => $savedSource->id,
        'source_type' => 'email',
        'subject' => 'EditJourney Saved Mail',
        'summary' => 'Saved mail secret summary',
        'saved_at' => now()->subMinute(),
        'sent_at' => now()->subHour(),
    ]);

    $component = Livewire::test(McpTokenForm::class)
        ->set('name', 'Editable Token')
        ->set('selectedCollections', ['favorites', 'watchlist'])
        ->set('includeGmail', false)
        ->set('expiry', '90')
        ->call('saveToken')
        ->assertHasNoErrors();

    expect(preg_match('/np_mcp_[A-Za-z0-9]{40}/', $component->html(), $matches))->toBe(1);
    $secret = $matches[0];

    $token = McpToken::where('user_id', $user->id)->firstOrFail();
    $originalHash = $token->token_hash;
    $originalExpiry = $token->expires_at?->toIso8601String();

    $callTool = fn (string $tool, array $args = []) => $this->withToken($secret)->postJson('/mcp', [
        'jsonrpc' => '2.0',
        'id' => 1,
        'method' => 'tools/call',
        'params' => [
            'name' => $tool,
            'arguments' => $args === [] ? (object) [] : $args,
        ],
    ])->assertOk();

    $collectionKeys = fn () => collect(
        json_decode(collect($callTool('list_collections')->json('result.content'))->pluck('text')->implode("\n"), true)['collections']
    )->pluck('key')->all();

    expect($collectionKeys())->toBe(['favorites', 'watchlist']);

    // Edit to narrow: remove watchlist, keep favorites.
    $narrowForm = Livewire::test(McpTokenForm::class, ['tokenId' => $token->id])
        ->assertSet('name', 'Editable Token')
        ->assertSet('selectedCollections', ['favorites', 'watchlist'])
        ->assertSet('includeGmail', false)
        ->set('name', 'Narrowed Token')
        ->set('selectedCollections', ['favorites'])
        ->call('saveToken')
        ->assertHasNoErrors();

    expect(preg_match('/np_mcp_[A-Za-z0-9]{40}/', $narrowForm->html()))->toBe(0)
        ->and($token->fresh()->token_hash)->toBe($originalHash)
        ->and($token->fresh()->expires_at?->toIso8601String())->toBe($originalExpiry);

    expect($collectionKeys())->toBe(['favorites']);
    $callTool('latest_items', ['collection' => 'watchlist'])->assertJsonPath('result.isError', true);

    // Edit to widen: add saved.
    Livewire::test(McpTokenForm::class, ['tokenId' => $token->id])
        ->assertSet('name', 'Narrowed Token')
        ->assertSet('selectedCollections', ['favorites'])
        ->set('selectedCollections', ['favorites', 'saved'])
        ->call('saveToken')
        ->assertHasNoErrors();

    expect($collectionKeys())->toBe(['favorites', 'saved']);
    $savedList = json_decode(collect($callTool('latest_items', ['collection' => 'saved'])->json('result.content'))->pluck('text')->implode("\n"), true)['items'];
    expect($savedList)->toBe([]);
    $callTool('get_item', ['id' => $savedMail->public_id])->assertJsonPath('result.isError', true);

    // Toggle Gmail on -> next MCP call sees Gmail item title, never its text.
    Livewire::test(McpTokenForm::class, ['tokenId' => $token->id])
        ->set('includeGmail', true)
        ->set('gmailConsent', true)
        ->call('saveToken')
        ->assertHasNoErrors();

    $savedListAfterOn = json_decode(collect($callTool('latest_items', ['collection' => 'saved'])->json('result.content'))->pluck('text')->implode("\n"), true)['items'];
    expect($savedListAfterOn)->toHaveCount(1)
        ->and($savedListAfterOn[0]['id'])->toBe($savedMail->public_id)
        ->and($savedListAfterOn[0]['has_content'])->toBeFalse();

    $itemAfterOn = json_decode(collect($callTool('get_item', ['id' => $savedMail->public_id])->json('result.content'))->pluck('text')->implode("\n"), true);
    expect($itemAfterOn['content'])->toBeNull();

    // Toggle Gmail back off -> next MCP call hides it again.
    Livewire::test(McpTokenForm::class, ['tokenId' => $token->id])
        ->set('includeGmail', false)
        ->call('saveToken')
        ->assertHasNoErrors();

    $savedListAfterOff = json_decode(collect($callTool('latest_items', ['collection' => 'saved'])->json('result.content'))->pluck('text')->implode("\n"), true)['items'];
    expect($savedListAfterOff)->toBe([]);
    $callTool('get_item', ['id' => $savedMail->public_id])->assertJsonPath('result.isError', true);
});

it('says the token is gone when editing another user\'s, a revoked, or a missing token and changes nothing', function () {
    $owner = User::factory()->create();
    $other = User::factory()->create();
    allowCeUser($owner, $other);

    $otherToken = McpToken::forceCreate([
        'user_id' => $other->id,
        'name' => 'Other Token',
        'token_hash' => hash('sha256', 'np_mcp_'.str_repeat('a', 40)),
        'last_four' => 'aaaa',
        'collections' => ['favorites'],
        'expires_at' => now()->addDays(90),
    ]);

    $revokedToken = McpToken::forceCreate([
        'user_id' => $owner->id,
        'name' => 'Revoked Token',
        'token_hash' => hash('sha256', 'np_mcp_'.str_repeat('b', 40)),
        'last_four' => 'bbbb',
        'collections' => ['saved'],
        'expires_at' => now()->addDays(90),
        'revoked_at' => now()->subMinute(),
    ]);

    $this->actingAs($owner);

    Livewire::test(McpTokenForm::class, ['tokenId' => $otherToken->id])
        ->assertSee('This token no longer exists')
        ->assertSet('name', '')
        ->assertDontSeeHtml('wire:submit="saveToken"')
        ->call('saveToken');

    Livewire::test(McpTokenForm::class, ['tokenId' => $revokedToken->id])
        ->assertSee('This token no longer exists')
        ->assertSet('name', '')
        ->assertDontSeeHtml('wire:submit="saveToken"')
        ->call('saveToken');

    Livewire::test(McpTokenForm::class, ['tokenId' => 999999])
        ->assertSee('This token no longer exists')
        ->assertSet('name', '')
        ->assertDontSeeHtml('wire:submit="saveToken"')
        ->call('saveToken');

    expect($otherToken->fresh()->name)->toBe('Other Token')
        ->and($otherToken->fresh()->collections)->toBe(['favorites'])
        ->and($revokedToken->fresh()->name)->toBe('Revoked Token')
        ->and($revokedToken->fresh()->collections)->toBe(['saved']);
});

it('does not let the browser point an edit at another token', function () {
    $owner = User::factory()->create();
    $other = User::factory()->create();
    allowCeUser($owner, $other);

    $otherToken = McpToken::forceCreate([
        'user_id' => $other->id, 'name' => 'Other', 'token_hash' => hash('sha256', 'np_mcp_'.str_repeat('b', 40)),
        'last_four' => 'bbbb', 'collections' => ['saved'], 'expires_at' => now()->addDays(30),
    ]);

    $this->actingAs($owner);
    expect(fn () => Livewire::test(McpTokenForm::class)->set('editingTokenId', $otherToken->id))
        ->toThrow(CannotUpdateLockedPropertyException::class);
    expect($otherToken->fresh()->collections)->toBe(['saved']);
});

it('keeps a token\'s topics when it is edited while auto-tagging is off, and they return when it is on', function () {
    $user = User::factory()->create(['preferences' => ['auto_tagging' => true]]);
    allowCeUser($user);
    $this->actingAs($user);

    $token = McpToken::forceCreate([
        'user_id' => $user->id, 'name' => 'Radar', 'token_hash' => hash('sha256', 'np_mcp_'.str_repeat('c', 40)),
        'last_four' => 'cccc', 'collections' => ['favorites', 'ai_data_science'], 'expires_at' => now()->addDays(30),
    ]);

    $user->forceFill(['preferences' => ['auto_tagging' => false]])->save();
    Livewire::test(McpTokenForm::class, ['tokenId' => $token->id])
        ->assertSet('selectedCollections', ['favorites'])
        ->set('name', 'Radar renamed')
        ->set('selectedCollections', ['favorites', 'saved'])
        ->call('saveToken')
        ->assertHasNoErrors();

    expect($token->fresh()->name)->toBe('Radar renamed')
        ->and($token->fresh()->collections)->toEqualCanonicalizing(['favorites', 'saved', 'ai_data_science']);

    $user->forceFill(['preferences' => ['auto_tagging' => true]])->save();
    Livewire::test(McpTokenForm::class, ['tokenId' => $token->id])
        ->assertSet('selectedCollections', fn ($c) => collect($c)->sort()->values()->all() === ['ai_data_science', 'favorites', 'saved']);
});
