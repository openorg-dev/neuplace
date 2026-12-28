<?php

use App\Livewire\NotificationCenter;
use App\Livewire\Settings\SystemUpdate;
use App\Models\User;
use App\Services\Ce\CeUpdateService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

uses(RefreshDatabase::class);

function seedCachedRelease(string $version = 'v0.7.0'): void
{
    Cache::put(CeUpdateService::CACHE_KEY, [
        'version' => $version,
        'digest' => 'sha256:'.str_repeat('a', 64),
        'notes_url' => "https://neuplace.app/changelog/{$version}",
        'checked_at' => now()->toIso8601ZuluString(),
    ], now()->addHours(24));
}

it('shows update banner and Settings Updates section only to ce-admin with zero outbound HTTP calls', function () {
    Http::preventStrayRequests();
    Storage::fake('updater_requests');
    config(['app.version' => 'v0.6.3']);
    seedCachedRelease('v0.7.0');

    $owner = User::factory()->create(['email' => 'owner@example.com', 'email_verified_at' => now()]);
    $member = User::factory()->create(['email' => 'member@example.com', 'email_verified_at' => now()]);
    allowCeUser($owner, $member);

    // Owner (ce-admin) sees NotificationCenter alert and System nav section without outbound HTTP
    $this->actingAs($owner);
    Livewire::test(NotificationCenter::class)
        ->assertSee('Neuplace CE v0.7.0 is available.')
        ->assertSee('Running v0.6.3.');

    $ownerGroups = require resource_path('views/settings/partials/_nav-groups.php');
    $ownerSectionIds = collect($ownerGroups)->pluck('items')->flatten(1)->pluck('id')->all();
    expect($ownerGroups[0]['items'][0])->toBe(['id' => 'profile', 'label' => 'Profile'])
        ->and($ownerSectionIds)->toContain('system');

    $viewerHtml = $this->get(route('settings.viewer', ['page' => 'system']))->assertOk()->getContent();
    expect($viewerHtml)->toContain('id="system"');

    // Second allowed user (non-admin) sees neither the alert nor the Settings section and gets 403
    $this->actingAs($member);
    Livewire::test(NotificationCenter::class)
        ->assertDontSee('Neuplace CE v0.7.0 is available.');

    $memberGroups = require resource_path('views/settings/partials/_nav-groups.php');
    $memberSectionIds = collect($memberGroups)->pluck('items')->flatten(1)->pluck('id')->all();
    expect($memberSectionIds)->not->toContain('system');

    Livewire::test(SystemUpdate::class)->assertStatus(403);

    Http::assertNothingSent();
});

it('exposes /settings/system deep link only in CE build and checks VALID_SETTINGS_SECTIONS', function () {
    $js = file_get_contents(resource_path('js/app.js'));
    expect($js)->toContain("'system'")->toContain('VALID_SETTINGS_SECTIONS');

    $owner = User::factory()->create(['email' => 'owner@example.com']);
    allowCeUser($owner);

    $this->actingAs($owner)
        ->get('/settings/system')
        ->assertOk();
});

it('writes single-line version atomically to updater_requests and rejects invalid or duplicate requests', function () {
    $disk = Storage::fake('updater_requests');
    config(['app.version' => 'v0.6.3']);
    seedCachedRelease('v0.7.0');

    $owner = User::factory()->create(['email' => 'owner@example.com']);
    $member = User::factory()->create(['email' => 'member@example.com']);
    allowCeUser($owner, $member);

    // Stale terminal status from a previous version does not block or appear under v0.7.0
    $disk->put('status.json', json_encode([
        'state' => 'succeeded',
        'target_version' => 'v0.6.2',
        'message' => 'Old v0.6.2 update message',
    ]));

    $this->actingAs($owner);
    $component = Livewire::test(SystemUpdate::class)
        ->assertDontSee('Old v0.6.2 update message')
        ->assertDontSee('wire:poll')
        ->assertSee('Refresh')
        ->call('triggerUpdate');

    expect($disk->exists('request'))->toBeTrue()
        ->and($disk->get('request'))->toBe("v0.7.0\n")
        ->and(collect($disk->allFiles())->filter(fn ($f) => str_starts_with($f, '.request.tmp.')))->toBeEmpty();

    // Once request is queued, wire:poll.2s.visible activates
    $component->assertSee('wire:poll.2s.visible', false);

    // A duplicate click (or second tab) is rejected quietly: the status area already shows the queued request
    $component->assertSee('Starting…');
    $component->call('triggerUpdate')
        ->assertSee('Starting…')
        ->assertDontSee('Could not start the update');
    expect($disk->get('request'))->toBe("v0.7.0\n");

    // Direct service validation rejects malformed strings, downgrades, and non-admins
    $disk->delete('request');
    $service = app(CeUpdateService::class);

    expect(fn () => $service->requestUpdate('v0.7.0; rm -rf /'))->toThrow(InvalidArgumentException::class)
        ->and(fn () => $service->requestUpdate('../evil'))->toThrow(InvalidArgumentException::class)
        ->and(fn () => $service->requestUpdate('v0.6.2'))->toThrow(InvalidArgumentException::class)
        ->and(fn () => $service->requestUpdate('v0.9.9'))->toThrow(InvalidArgumentException::class);

    $this->actingAs($member);
    expect(fn () => $service->requestUpdate('v0.7.0'))->toThrow(AuthorizationException::class);
    expect($disk->exists('request'))->toBeFalse();
});

it('handles missing or corrupt status.json safely and renders rollback guidance when relevant', function () {
    $disk = Storage::fake('updater_requests');
    config(['app.version' => 'v0.6.3']);
    seedCachedRelease('v0.7.0');

    $owner = User::factory()->create(['email' => 'owner@example.com']);
    allowCeUser($owner);
    $this->actingAs($owner);

    $disk->put('status.json', '{corrupt json');
    Livewire::test(SystemUpdate::class)
        ->assertOk()
        ->assertDontSee('wire:poll');

    $disk->put('status.json', json_encode([
        'state' => 'rolled_back',
        'target_version' => 'v0.7.0',
        'message' => 'Healthcheck failed.',
        'backup_file' => 'pre-update-v0.6.3-to-v0.7.0.sql.gz',
    ]));

    Livewire::test(SystemUpdate::class)
        ->assertSee('The update was undone')
        ->assertSee('went back to v0.6.3')
        ->assertSee('Details: Healthcheck failed.')
        ->assertSee('Try again')
        ->assertSee('migrations are never rolled back automatically')
        ->assertDontSee('wire:poll');
});

it('uses ghcr.io/openorg-dev/neuplace-ce by default and no other registry owner on SystemUpdate', function () {
    Storage::fake('updater_requests');
    config(['app.version' => 'v0.7.2']);

    expect(config('neuplace.ce.image'))->toBe('ghcr.io/openorg-dev/neuplace-ce');

    $owner = User::factory()->create(['email' => 'owner@example.com']);
    allowCeUser($owner);
    $this->actingAs($owner);

    $html = Livewire::test(SystemUpdate::class)
        ->assertSee('ghcr.io/openorg-dev/neuplace-ce')
        ->html();

    preg_match_all('#ghcr\.io/([A-Za-z0-9_.-]+)/#', $html, $owners);
    expect(array_values(array_unique($owners[1])))->toBe(['openorg-dev']);
});

it('marks the page as updating and shows the step list only while an update is active, with Refresh hidden then', function () {
    $disk = Storage::fake('updater_requests');
    config(['app.version' => 'v0.7.1']);
    seedCachedRelease('v0.7.2');

    $owner = User::factory()->create(['email' => 'owner@example.com']);
    allowCeUser($owner);
    $this->actingAs($owner);

    // Idle state: not updating, no step list, Refresh button has no data-flux-loading
    $idle = Livewire::test(SystemUpdate::class)
        ->assertSee('data-updating="false"', false)
        ->assertDontSee('data-updating="true"', false)
        ->assertDontSee('Neuplace is restarting')
        ->assertDontSee('aria-current="step"', false);

    $idleHtml = $idle->html();
    expect($idleHtml)->toMatch('/<button[^>]*wire:click="refreshStatus"[^>]*>/')
        ->and($idleHtml)->not->toMatch('/<button[^>]*wire:click="refreshStatus"[^>]*data-flux-loading/');

    // Active state (e.g., pulling): updating flag is true, the step list marks the current step, the restart screen is rendered
    $disk->put('status.json', json_encode([
        'state' => 'pulling',
        'target_version' => 'v0.7.2',
        'message' => 'Pulling verified image...',
    ]));

    $active = Livewire::test(SystemUpdate::class)
        ->assertSee('data-updating="true"', false)
        ->assertDontSee('data-updating="false"', false)
        ->assertSee('Updating to v0.7.2')
        ->assertSee('Step 3 of 6')
        ->assertSee('Neuplace is restarting');

    // Exactly one step is current, and Refresh is gone while the update runs.
    expect(substr_count($active->html(), 'aria-current="step"'))->toBe(1)
        ->and($active->html())->not->toMatch('/<button[^>]*wire:click="refreshStatus"[^>]*>/');

    // Terminal state again: flag clears back to false and restarting markup disappears
    $disk->put('status.json', json_encode([
        'state' => 'succeeded',
        'target_version' => 'v0.7.2',
        'message' => 'Update succeeded.',
    ]));

    Livewire::test(SystemUpdate::class)
        ->assertSee('data-updating="false"', false)
        ->assertDontSee('data-updating="true"', false)
        ->assertDontSee('Neuplace is restarting')
        ->assertDontSee('aria-current="step"', false);
});
