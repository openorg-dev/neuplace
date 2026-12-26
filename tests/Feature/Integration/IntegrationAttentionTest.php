<?php

use App\Enums\SourceOrigin;
use App\Models\GoogleToken;
use App\Models\Integration;
use App\Models\Source;
use App\Models\User;
use App\Models\UserSourceSetting;
use App\Services\IntegrationHealthService;
use Illuminate\Support\Facades\Blade;
use Livewire\Volt\Volt;

beforeEach(function () {
    $this->user = User::factory()->create();
    $this->actingAs($this->user);
    $this->gmail = Integration::forceCreate(['user_id' => $this->user->id, 'provider' => 'gmail', 'phase' => Integration::PHASE_DONE]);
    $this->youtube = Integration::forceCreate(['user_id' => $this->user->id, 'provider' => 'youtube', 'phase' => Integration::PHASE_DONE]);
    $this->token = GoogleToken::factory()->create([
        'user_id' => $this->user->id,
        'valid' => true,
        'granted_scopes' => [...config('google.basic_scopes'), ...config('google.youtube_scopes')],
    ]);

    // The menu mark and the page must always tell the same story.
    $this->check = function (bool $marked, array $sees = [], array $doesNotSee = []) {
        expect(app(IntegrationHealthService::class)->needsAttention($this->user))->toBe($marked);

        foreach (['settings.viewer', 'components.viewer.partials._settings-aside'] as $menu) {
            $html = $menu === 'settings.viewer'
                ? view($menu, ['page' => 'integrations'])->render()
                : Blade::render('<x-ui.aside>@include("components.viewer.partials._settings-aside")</x-ui.aside>');
            expect(substr_count($html, 'aria-label="Needs attention"'))->toBe($marked ? 1 : 0, $menu);
        }

        $page = Volt::test('integrations.google-viewer', ['embedded' => true]);
        foreach ($sees as $text) {
            $page->assertSee($text);
        }
        foreach ($doesNotSee as $text) {
            $page->assertDontSee($text);
        }
    };
});

it('marks the menu while Google has ended the connection and clears it after reconnecting', function () {
    ($this->check)(false, ['Connected'], ['Reconnect']);

    $this->token->update(['valid' => false, 'reconnect_required' => true]);
    ($this->check)(true, ['Connection lost', 'Reconnect', 'keep receiving new emails'], ['Connected']);

    $this->token->update(['valid' => true, 'reconnect_required' => false]);
    ($this->check)(false, ['Connected'], ['Reconnect']);
});

it('marks the menu for a missing YouTube permission', function () {
    $this->token->update(['granted_scopes' => config('google.basic_scopes')]);
    ($this->check)(true, ['Permission needed', 'Reconnect']);
});

it('marks the menu while YouTube is paused, until it is resumed or its channels are removed', function () {
    $channel = Source::factory()->create(['origin' => SourceOrigin::YouTube, 'youtube_refreshed_at' => now()]);
    UserSourceSetting::factory()->create(['user_id' => $this->user->id, 'source_id' => $channel->id]);
    ($this->check)(false);

    $this->post(route('integration.pause', ['provider' => 'youtube']), ['mode' => 'pause']);
    ($this->check)(true, ['Paused', 'Resume']);

    $this->post(route('integration.resume', ['provider' => 'youtube']));
    $this->youtube->refresh()->update(['phase' => Integration::PHASE_DONE]);
    ($this->check)(false, ['Connected']);

    $this->post(route('integration.pause', ['provider' => 'youtube']), ['mode' => 'pause']);
    ($this->check)(true);

    $this->post(route('integration.pause', ['provider' => 'youtube']), ['mode' => 'remove']);
    ($this->check)(false, ['Paused', 'Resume']);
});

it('marks the menu for a failed integration and clears it once it runs again', function (string $provider) {
    $this->{$provider}->update(['phase' => Integration::PHASE_FAILED]);
    ($this->check)(true, ['Connection failed', 'Reconnect'], ['Not connected']);

    $this->{$provider}->update(['phase' => Integration::PHASE_PENDING]);
    ($this->check)(false, ['Setup Incomplete', 'Complete Setup'], ['Reconnect']);
})->with(['gmail', 'youtube']);

it('does not mark what the user gave up or never connected', function () {
    Integration::where('user_id', $this->user->id)->update(['phase' => Integration::PHASE_PAUSED]);
    ($this->check)(false);

    Integration::where('user_id', $this->user->id)->update(['phase' => Integration::PHASE_REVOKED]);
    $this->token->delete();
    ($this->check)(false, ['Not connected'], ['Reconnect']);

    Integration::where('user_id', $this->user->id)->delete();
    ($this->check)(false, ['Not connected']);
});
