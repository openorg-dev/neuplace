<?php

use App\Livewire\Settings\McpTokenForm;
use App\Livewire\Settings\McpTokens;
use App\Models\McpToken;
use App\Models\User;
use Livewire\Livewire;

it('builds the 3-layer stack on reload for create and edit', function () {
    $owner = User::factory()->create();
    allowCeUser($owner);

    $token = McpToken::forceCreate([
        'user_id' => $owner->id,
        'name' => 'Layer Stack Token',
        'token_hash' => hash('sha256', 'np_mcp_'.str_repeat('a', 40)),
        'last_four' => 'aaaa',
        'collections' => ['favorites'],
        'expires_at' => now()->addDays(90),
    ]);

    $createResponse = $this->actingAs($owner)
        ->get(route('settings.mcp-tokens.create'))
        ->assertOk()
        ->assertViewIs('updates.index');

    $createStack = $createResponse->viewData('viewerDeepLinkStack');
    expect($createStack)->toHaveCount(3)
        ->and($createStack[0]['context'] ?? null)->toBe('updates')
        ->and($createStack[1]['context'] ?? null)->toBe('settings')
        ->and($createStack[1]['url'] ?? '')->toContain('page=system')
        ->and($createStack[2]['type'] ?? null)->toBe('list')
        ->and($createStack[2]['overlay'] ?? null)->toBeTrue()
        ->and($createStack[2]['title'] ?? null)->toBe('Create MCP token')
        ->and($createStack[2]['url'] ?? null)->toBe(route('settings.mcp-tokens.create'))
        ->and($createStack[2]['historyPath'] ?? null)->toBe('/settings/mcp-tokens/create')
        ->and($createStack[2]['uniqueKey'] ?? '')->toStartWith('layer-mcp-token-');

    $editResponse = $this->actingAs($owner)
        ->get(route('settings.mcp-tokens.edit', $token))
        ->assertOk()
        ->assertViewIs('updates.index');

    $editStack = $editResponse->viewData('viewerDeepLinkStack');
    expect($editStack)->toHaveCount(3)
        ->and($editStack[0]['context'] ?? null)->toBe('updates')
        ->and($editStack[1]['context'] ?? null)->toBe('settings')
        ->and($editStack[1]['url'] ?? '')->toContain('page=system')
        ->and($editStack[2]['type'] ?? null)->toBe('list')
        ->and($editStack[2]['overlay'] ?? null)->toBeTrue()
        ->and($editStack[2]['title'] ?? null)->toBe('Edit MCP token')
        ->and($editStack[2]['url'] ?? null)->toBe(route('settings.mcp-tokens.edit', $token))
        ->and($editStack[2]['historyPath'] ?? null)->toBe("/settings/mcp-tokens/{$token->id}/edit")
        ->and($editStack[2]['uniqueKey'] ?? '')->toStartWith('layer-mcp-token-');
});

it('returns only the settings.mcp-token-panel view for fragment and ajax requests', function () {
    $owner = User::factory()->create();
    allowCeUser($owner);

    $token = McpToken::forceCreate([
        'user_id' => $owner->id,
        'name' => 'Fragment Token',
        'token_hash' => hash('sha256', 'np_mcp_'.str_repeat('b', 40)),
        'last_four' => 'bbbb',
        'collections' => ['favorites'],
        'expires_at' => now()->addDays(90),
    ]);

    $this->actingAs($owner)
        ->get(route('settings.mcp-tokens.create', ['fragment' => 1]))
        ->assertOk()
        ->assertViewIs('settings.mcp-token-panel')
        ->assertSee('Create MCP token')
        ->assertSeeLivewire(McpTokenForm::class);

    $this->actingAs($owner)
        ->get(route('settings.mcp-tokens.create'), ['X-Requested-With' => 'XMLHttpRequest'])
        ->assertOk()
        ->assertViewIs('settings.mcp-token-panel');

    $this->actingAs($owner)
        ->get(route('settings.mcp-tokens.edit', ['token' => $token, 'fragment' => 1]))
        ->assertOk()
        ->assertViewIs('settings.mcp-token-panel')
        ->assertSee('Edit MCP token')
        ->assertSee('Fragment Token')
        ->assertSeeLivewire(McpTokenForm::class);

    $this->actingAs($owner)
        ->get(route('settings.mcp-tokens.edit', $token), ['X-Requested-With' => 'XMLHttpRequest'])
        ->assertOk()
        ->assertViewIs('settings.mcp-token-panel');
});

it('enforces auth, ce-admin gate, mcp config flag, and token ownership/status on layer routes', function () {
    $owner = User::factory()->create();
    $other = User::factory()->create();
    allowCeUser($owner, $other);

    $ownerToken = McpToken::forceCreate([
        'user_id' => $owner->id,
        'name' => 'Owner Active Token',
        'token_hash' => hash('sha256', 'np_mcp_'.str_repeat('c', 40)),
        'last_four' => 'cccc',
        'collections' => ['favorites'],
        'expires_at' => now()->addDays(90),
    ]);

    $otherToken = McpToken::forceCreate([
        'user_id' => $other->id,
        'name' => 'Other Token',
        'token_hash' => hash('sha256', 'np_mcp_'.str_repeat('d', 40)),
        'last_four' => 'dddd',
        'collections' => ['favorites'],
        'expires_at' => now()->addDays(90),
    ]);

    $revokedToken = McpToken::forceCreate([
        'user_id' => $owner->id,
        'name' => 'Revoked Token',
        'token_hash' => hash('sha256', 'np_mcp_'.str_repeat('e', 40)),
        'last_four' => 'eeee',
        'collections' => ['favorites'],
        'expires_at' => now()->addDays(90),
        'revoked_at' => now()->subMinute(),
    ]);

    // Guest redirects to login.
    $this->get(route('settings.mcp-tokens.create'))->assertRedirect(route('login'));
    $this->get(route('settings.mcp-tokens.edit', $ownerToken))->assertRedirect(route('login'));

    // Non-owner gets 403.
    $this->actingAs($other)->get(route('settings.mcp-tokens.create'))->assertForbidden();
    $this->actingAs($other)->get(route('settings.mcp-tokens.edit', $otherToken))->assertForbidden();

    // Owner gets 404 for other user's, revoked, missing, and non-numeric token ids.
    $this->actingAs($owner)->get(route('settings.mcp-tokens.edit', $otherToken))->assertNotFound();
    $this->actingAs($owner)->get(route('settings.mcp-tokens.edit', $revokedToken))->assertNotFound();
    $this->actingAs($owner)->get('/settings/mcp-tokens/999999/edit')->assertNotFound();
    $this->actingAs($owner)->get('/settings/mcp-tokens/not-a-number/edit')->assertNotFound();
    $this->actingAs($owner)->get('/settings/mcp-tokens/99999999999999999999/edit')->assertNotFound();

    // MCP disabled returns 404 even for owner.
    config(['neuplace.mcp' => false]);
    $this->actingAs($owner)->get(route('settings.mcp-tokens.create'))->assertNotFound();
    $this->actingAs($owner)->get(route('settings.mcp-tokens.edit', $ownerToken))->assertNotFound();
});

it('shows the secret once after create, omits it from snapshot/events/refresh, blocks duplicate save, and keeps fresh fragments empty', function () {
    $owner = User::factory()->create();
    allowCeUser($owner);
    $this->actingAs($owner);

    $form = Livewire::test(McpTokenForm::class)
        ->set('name', 'Once Only Token')
        ->set('selectedCollections', ['favorites'])
        ->set('expiry', '90')
        ->call('saveToken')
        ->assertHasNoErrors()
        ->assertSet('created', true);

    $html = $form->html();
    expect($html)->toContain('Token created')
        ->and($html)->toContain('Copy this token now. You will not be able to see it again.')
        ->and($html)->toContain('Done')
        ->and(preg_match('/np_mcp_[A-Za-z0-9]{40}/', $html, $matches))->toBe(1);

    $secret = $matches[0];

    $snapshotJson = json_encode($form->snapshot);
    $dispatchesJson = json_encode($form->effects['dispatches'] ?? []);
    expect($snapshotJson)->not->toContain($secret)
        ->and($dispatchesJson)->not->toContain($secret);

    // Refresh never shows the secret again and does not bring the form back.
    $form->call('$refresh');
    $refreshedHtml = $form->html();
    expect($refreshedHtml)->not->toContain($secret)
        ->and($refreshedHtml)->not->toContain('wire:submit="saveToken"');

    // Calling saveToken again on a created form creates no second token.
    $form->call('saveToken')->assertHasNoErrors();
    expect(McpToken::where('user_id', $owner->id)->count())->toBe(1);

    // A fresh fragment after create shows an empty form and no secret.
    $fragmentHtml = $this->get(route('settings.mcp-tokens.create', ['fragment' => 1]))
        ->assertOk()
        ->getContent();
    expect($fragmentHtml)->not->toContain($secret)
        ->and($fragmentHtml)->not->toContain('Token created')
        ->and($fragmentHtml)->toContain('Create token');
});

it('completes the full layer journey: create, list update, edit, close, reopen, revoke, 404, create again', function () {
    $owner = User::factory()->create();
    allowCeUser($owner);
    $this->actingAs($owner);

    $list = Livewire::test(McpTokens::class)
        ->assertDontSee('Journey Token');

    Livewire::test(McpTokenForm::class)
        ->set('name', 'Journey Token')
        ->set('selectedCollections', ['favorites'])
        ->set('expiry', '30')
        ->call('saveToken')
        ->assertHasNoErrors()
        ->assertDispatched('mcp-tokens-changed')
        ->assertNotDispatched('close-panel');

    $token = McpToken::where('user_id', $owner->id)->where('name', 'Journey Token')->firstOrFail();

    $list->dispatch('mcp-tokens-changed')
        ->assertSee('Journey Token');

    Livewire::test(McpTokenForm::class, ['tokenId' => $token->id])
        ->assertSet('name', 'Journey Token')
        ->assertSet('selectedCollections', ['favorites'])
        ->set('name', 'Journey Token Updated')
        ->set('selectedCollections', ['favorites', 'saved'])
        ->call('saveToken')
        ->assertHasNoErrors()
        ->assertDispatched('close-panel')
        ->assertDispatched('mcp-tokens-changed');

    // Reopen edit shows the new values.
    Livewire::test(McpTokenForm::class, ['tokenId' => $token->id])
        ->assertSet('name', 'Journey Token Updated')
        ->assertSet('selectedCollections', ['favorites', 'saved']);

    // Revoke -> edit route returns 404.
    $list->call('revokeToken', $token->id)->assertHasNoErrors();
    $this->get(route('settings.mcp-tokens.edit', $token))->assertNotFound();

    // Create again works.
    Livewire::test(McpTokenForm::class)
        ->set('name', 'Journey Token Second')
        ->set('selectedCollections', ['watchlist'])
        ->set('expiry', '90')
        ->call('saveToken')
        ->assertHasNoErrors()
        ->assertDispatched('mcp-tokens-changed');

    expect(McpToken::where('user_id', $owner->id)->whereNull('revoked_at')->count())->toBe(1)
        ->and(McpToken::where('user_id', $owner->id)->whereNull('revoked_at')->value('name'))->toBe('Journey Token Second');
});

it('records a new consent when Gmail is turned off, saved, and turned on again', function () {
    $owner = User::factory()->create();
    allowCeUser($owner);
    $this->actingAs($owner);

    $token = McpToken::forceCreate([
        'user_id' => $owner->id,
        'name' => 'Gmail Toggle Token',
        'token_hash' => hash('sha256', 'np_mcp_'.str_repeat('f', 40)),
        'last_four' => 'ffff',
        'collections' => ['favorites'],
        'gmail_consented_at' => now()->subDay(),
        'expires_at' => now()->addDays(90),
    ]);

    $first = $token->gmail_consented_at;
    $save = fn (bool $on) => Livewire::test(McpTokenForm::class, ['tokenId' => $token->id])
        ->set('includeGmail', $on)
        ->call('saveToken')
        ->assertHasNoErrors();

    $save(false);
    expect($token->fresh()->gmail_consented_at)->toBeNull();

    $save(true);
    expect($token->fresh()->gmail_consented_at->greaterThan($first))->toBeTrue();
});

it('removes the modal from the list view and has no inner scroll class on topics', function () {
    $owner = User::factory()->create(['preferences' => ['auto_tagging' => true]]);
    allowCeUser($owner);
    $this->actingAs($owner);

    $listHtml = Livewire::test(McpTokens::class)->html();
    expect($listHtml)->not->toContain('mcp-create-token');

    $formHtml = Livewire::test(McpTokenForm::class)->html();
    expect($formHtml)->not->toContain('max-h-64');
});

it('shows the missing collection error beside the submit button, where it is in view', function () {
    $owner = User::factory()->create(['preferences' => ['auto_tagging' => true]]);
    allowCeUser($owner);
    $this->actingAs($owner);

    $html = Livewire::test(McpTokenForm::class)
        ->set('name', 'No Lists Token')
        ->set('selectedCollections', [])
        ->call('saveToken')
        ->assertHasErrors(['selectedCollections'])
        ->html();

    expect(substr_count($html, 'Select at least one collection.'))->toBe(1)
        ->and(strpos($html, 'Select at least one collection.'))->toBeGreaterThan(strpos($html, 'Include Gmail updates'));
});

it('opens the layer from the Create and Edit buttons with its own address', function () {
    $owner = User::factory()->create();
    allowCeUser($owner);
    $this->actingAs($owner);

    $token = McpToken::forceCreate([
        'user_id' => $owner->id,
        'name' => 'Button Token',
        'token_hash' => hash('sha256', 'np_mcp_'.str_repeat('g', 40)),
        'last_four' => 'gggg',
        'collections' => ['favorites'],
        'expires_at' => now()->addDays(90),
    ]);

    $html = html_entity_decode(Livewire::test(McpTokens::class)->html());
    preg_match_all('/x-on:click="\$store\.stackViewer\.push\(.*?\)"/s', $html, $pushes);
    $clicks = str_replace('\\', '', $pushes[0]);

    expect($clicks)->toHaveCount(2)
        ->and($clicks[0])->toContain('/settings/mcp-tokens/create')->toContain('overlay')
        ->and($clicks[1])->toContain("/settings/mcp-tokens/{$token->id}/edit")->toContain('overlay');
});

it('says the token is gone, instead of a blank layer or an error, when it was revoked elsewhere', function () {
    $owner = User::factory()->create();
    $other = User::factory()->create();
    allowCeUser($owner);
    $this->actingAs($owner);

    $make = fn (User $user, string $letter, string $name): McpToken => McpToken::forceCreate([
        'user_id' => $user->id,
        'name' => $name,
        'token_hash' => hash('sha256', 'np_mcp_'.str_repeat($letter, 40)),
        'last_four' => str_repeat($letter, 4),
        'collections' => ['favorites'],
        'expires_at' => now()->addDays(90),
    ]);
    $token = $make($owner, 'h', 'Revoked Elsewhere');
    $foreign = $make($other, 'i', 'Foreign Token');

    $openForm = Livewire::test(McpTokenForm::class, ['tokenId' => $token->id])->set('name', 'Too Late');
    $token->forceFill(['revoked_at' => now()])->save();

    $openForm->call('saveToken')
        ->assertSee('This token no longer exists')
        ->assertDispatched('mcp-tokens-changed')
        ->assertNotDispatched('close-panel');
    expect($token->fresh()->name)->toBe('Revoked Elsewhere');

    // Revoke on a list that is out of date: no error, and another user's token is left alone.
    $revokedAt = $token->fresh()->revoked_at;
    Livewire::test(McpTokens::class)
        ->call('revokeToken', $token->id)
        ->call('revokeToken', $foreign->id)
        ->assertOk();
    expect($token->fresh()->revoked_at->equalTo($revokedAt))->toBeTrue()
        ->and($foreign->fresh()->revoked_at)->toBeNull();

    foreach ([$token->id, $foreign->id, 999999] as $id) {
        $this->get(route('settings.mcp-tokens.edit', ['token' => $id, 'fragment' => 1]))
            ->assertOk()
            ->assertSee('This token no longer exists')
            ->assertDontSee('Revoked Elsewhere')
            ->assertDontSee('Foreign Token');
    }
});

it('creates nothing and keeps what was entered when the form is empty or wrong, then saves once it is corrected', function () {
    $owner = User::factory()->create();
    allowCeUser($owner);
    $this->actingAs($owner);

    // Everything cleared: both problems are named at once.
    $form = Livewire::test(McpTokenForm::class)
        ->set('selectedCollections', [])
        ->call('saveToken')
        ->assertHasErrors(['name', 'selectedCollections'])
        ->assertSee('The name field is required.')
        ->assertSee('Select at least one collection.');

    // A list is ticked but the name is only spaces, then too long.
    $form->set('selectedCollections', ['saved'])
        ->set('name', '   ')
        ->call('saveToken')
        ->assertHasErrors(['name'])
        ->assertHasNoErrors(['selectedCollections'])
        ->set('name', str_repeat('a', 81))
        ->call('saveToken')
        ->assertHasErrors(['name'])
        ->assertSet('selectedCollections', ['saved'])
        ->assertSet('created', false);

    $form->set('name', 'Corrected')->set('expiry', '12345')
        ->call('saveToken')
        ->assertHasErrors(['expiry']);

    expect(McpToken::count())->toBe(0);

    $form->set('expiry', 'never')
        ->call('saveToken')
        ->assertHasNoErrors()
        ->assertSee('Token created');

    $token = McpToken::sole();
    expect($token->name)->toBe('Corrected')
        ->and($token->collections)->toBe(['saved'])
        ->and($token->expires_at)->toBeNull();

    // Same mistakes while editing leave the token as it was.
    Livewire::test(McpTokenForm::class, ['tokenId' => $token->id])
        ->set('name', '')
        ->set('selectedCollections', [])
        ->call('saveToken')
        ->assertHasErrors(['name', 'selectedCollections'])
        ->assertNotDispatched('close-panel');

    expect($token->fresh()->name)->toBe('Corrected')
        ->and($token->fresh()->collections)->toBe(['saved']);
});

it('keeps the main navigation visible on the token form, as on the settings page', function () {
    $owner = User::factory()->create();
    allowCeUser($owner);

    $mainNavTag = function (string $url) use ($owner): string {
        $html = $this->actingAs($owner)->get($url)->assertOk()->getContent();

        expect(preg_match_all('/<nav\b(?:[^>"]|"[^"]*")*aria-label="Main"(?:[^>"]|"[^"]*")*>/', $html, $matches))->toBe(1);

        return $matches[0][0];
    };

    $settingsNav = $mainNavTag(route('settings.index', ['page' => 'system']));
    $formNav = $mainNavTag(route('settings.mcp-tokens.create'));

    expect($formNav)->toBe($settingsNav)
        ->and($formNav)->not->toContain('x-show')
        ->and($formNav)->not->toContain('isOverlay');
});
