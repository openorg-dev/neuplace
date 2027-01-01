<?php

use App\Livewire\Settings\McpTokens;
use App\Models\McpToken;
use App\Models\User;
use Livewire\Livewire;

it('completes the settings UI journey: create token, show secret once, hide on second render, revoke, and create again', function () {
    $user = User::factory()->create();
    allowCeUser($user);
    $this->actingAs($user);

    $this->get(route('settings.viewer', ['page' => 'system']))
        ->assertOk()
        ->assertSee('MCP');

    $component = Livewire::test(McpTokens::class)
        ->set('name', 'Weekly AI Script')
        ->set('selectedTopics', ['ai_data_science'])
        ->set('expiry', '90')
        ->call('createToken')
        ->assertHasNoErrors();

    $html = $component->html();
    expect($html)->toContain('claude mcp add')
        ->and(preg_match('/np_mcp_[A-Za-z0-9]{40}/', $html, $matches))->toBe(1);

    $secret = $matches[0];
    $lastFour = substr($secret, -4);

    // Second render must NOT contain the secret again, only the last 4 chars.
    $component->call('$refresh');
    $secondHtml = $component->html();
    expect($secondHtml)->not->toContain($secret)
        ->and($secondHtml)->toContain($lastFour)
        ->and($secondHtml)->toContain('Weekly AI Script');

    // Token works over HTTP.
    $this->withToken($secret)->postJson('/mcp', [
        'jsonrpc' => '2.0',
        'id' => 1,
        'method' => 'tools/list',
        'params' => (object) [],
    ])->assertOk();

    // Revoke immediately invalidates the token.
    $token = McpToken::where('user_id', $user->id)->firstOrFail();
    $component->call('revokeToken', $token->id)->assertHasNoErrors();

    $this->withToken($secret)->postJson('/mcp', [
        'jsonrpc' => '2.0',
        'id' => 2,
        'method' => 'tools/list',
        'params' => (object) [],
    ])->assertStatus(401);

    // Create again works and produces a new working secret.
    $component->set('name', 'Second Script')
        ->set('selectedTopics', ['ai_data_science'])
        ->set('expiry', '30')
        ->call('createToken')
        ->assertHasNoErrors();

    expect(preg_match('/np_mcp_[A-Za-z0-9]{40}/', $component->html(), $secondMatches))->toBe(1);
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

    $html = Livewire::test(McpTokens::class)
        ->set('name', 'Copy check')
        ->set('selectedTopics', ['ai_data_science'])
        ->set('expiry', '90')
        ->call('createToken')
        ->html();

    expect($html)->not->toContain('@js(')
        ->and($html)->toContain('navigator.clipboard?.writeText(token)')
        ->and($html)->toContain('navigator.clipboard?.writeText(cmd)')
        ->and($html)->toMatch("/x-data=\"\{ copiedToken: false, copiedCmd: false, token: 'np_mcp_[A-Za-z0-9]{40}', cmd: 'claude mcp add /");
});

it('creates tokens with email text off by default and on when ticked, and shows which', function () {
    $user = User::factory()->create();
    allowCeUser($user);
    $this->actingAs($user);

    Livewire::test(McpTokens::class)
        ->set('name', 'Titles only')->set('selectedTopics', ['ai_data_science'])->call('createToken')
        ->assertDontSee('Email text')
        ->set('name', 'With mail')->set('selectedTopics', ['ai_data_science'])->set('includeEmailText', true)->call('createToken')
        ->assertSee('Email text')
        ->assertSet('includeEmailText', false);

    expect(McpToken::where('name', 'Titles only')->value('include_email_text'))->toBeFalse()
        ->and(McpToken::where('name', 'With mail')->value('include_email_text'))->toBeTrue();
});

it('lets only the install owner open, create and revoke MCP tokens', function () {
    $owner = User::factory()->create();
    $other = User::factory()->create();
    allowCeUser($owner, $other);

    $this->actingAs($owner);
    Livewire::test(McpTokens::class)
        ->set('name', 'Owner token')->set('selectedTopics', ['ai_data_science'])->call('createToken')
        ->assertHasNoErrors();
    $ownerToken = McpToken::where('user_id', $owner->id)->firstOrFail();

    $this->actingAs($other);
    Livewire::test(McpTokens::class)->assertForbidden();
    expect(McpToken::where('user_id', $other->id)->count())->toBe(0)
        ->and($ownerToken->fresh()->revoked_at)->toBeNull();
});
