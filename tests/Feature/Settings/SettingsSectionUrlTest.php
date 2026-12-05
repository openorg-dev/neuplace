<?php

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->actingAs(User::factory()->create());
});

/**
 * The section shown first is decided on the server: the others render with
 * display:none, so the page never flashes every section before Alpine starts.
 */
function initialSection(string $html): string
{
    preg_match('/active: \'([a-z-]+)\'/', $html, $match);

    return $match[1] ?? '';
}

it('opens the section named in the url', function () {
    $html = $this->get(route('settings.viewer', ['page' => 'retention']))->assertOk()->getContent();

    expect(initialSection($html))->toBe('retention')
        ->and($html)->toContain('<section id="retention" x-show="active === \'retention\'" >')
        ->and($html)->toContain('<section id="profile" x-show="active === \'profile\'"  style="display: none" >');
});

it('falls back to profile for an unknown or missing section', function () {
    expect(initialSection($this->get(route('settings.viewer', ['page' => 'nope']))->getContent()))->toBe('profile')
        ->and(initialSection($this->get(route('settings.viewer'))->getContent()))->toBe('profile');
});

it('serves the deep-link address of every core section', function (string $slug) {
    $this->get('/settings/'.$slug)->assertOk();
})->with(['profile', 'integrations', 'retention', 'appearance', 'content', 'shortcuts']);

it('renders all three content settings in order inside the content section', function () {
    $html = $this->get(route('settings.viewer', ['page' => 'content']))
        ->assertOk()
        ->getContent();

    $posDescribe = strpos($html, 'Describe my sources');
    $posClean = strpos($html, 'Clean subjects');
    $posCleanup = strpos($html, 'Automatic inbox cleanup');

    expect($posDescribe)->not->toBeFalse()
        ->and($posClean)->not->toBeFalse()
        ->and($posCleanup)->not->toBeFalse()
        ->and($posDescribe)->toBeLessThan($posClean)
        ->and($posClean)->toBeLessThan($posCleanup);
});
