<?php

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->actingAs(User::factory()->create());
});

it('renders every configured shortcut label in the settings viewer with shortcuts as initial section', function () {
    $response = $this->get(route('settings.viewer', ['page' => 'shortcuts']))->assertOk();
    $html = $response->getContent();

    preg_match('/active: \'([a-z-]+)\'/', $html, $match);

    expect($match[1] ?? '')->toBe('shortcuts')
        ->and($html)->toContain('<section id="shortcuts" x-show="active === \'shortcuts\'" >')
        ->and($html)->toContain('<section id="profile" x-show="active === \'profile\'"  style="display: none" >');

    foreach (config('shortcuts') as $shortcut) {
        $response->assertSee($shortcut['label']);
    }
});

it('accepts shortcuts on the /settings/shortcuts route and renders the viewer stack', function () {
    $response = $this->get('/settings/shortcuts')->assertOk();

    expect(route('settings.index', ['page' => 'shortcuts'], false))->toBe('/settings/shortcuts');
    $response->assertSee('window.__neuplaceShortcuts', false);
    $response->assertSee('settings\/viewer?page=shortcuts', false);

    foreach (config('shortcuts') as $shortcut) {
        $response->assertSee($shortcut['label'], false);
    }
});
