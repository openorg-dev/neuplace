<?php

declare(strict_types=1);

use App\Models\Source;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

/*
 * Legacy descriptions stored before sanitization must be cleaned by the migration without touching already-clean rows.
 */
function runStripContactDetailsMigration(): void
{
    (require database_path('migrations/2026_09_26_051216_strip_contact_details_from_source_descriptions.php'))->up();
}

it('removes contact details from descriptions stored before the rule', function () {
    $source = Source::factory()->create([
        'description' => 'Fishing and outdoors. Business: aqua.city@example.com, +90 532 123 45 67',
    ]);

    runStripContactDetailsMigration();

    expect($source->fresh()->description)->toBe('Fishing and outdoors. Business: ,');
});

it('leaves a clean description exactly as it was', function () {
    $source = Source::factory()->create(['description' => 'Covering tech since 1990.']);
    $before = $source->fresh()->updated_at;

    runStripContactDetailsMigration();

    expect($source->fresh()->description)->toBe('Covering tech since 1990.')
        ->and($source->fresh()->updated_at->equalTo($before))->toBeTrue();
});

it('empties a description that was only a contact address', function () {
    $source = Source::factory()->create(['description' => 'contact@example.com']);

    runStripContactDetailsMigration();

    expect($source->fresh()->description)->toBeNull();
});
