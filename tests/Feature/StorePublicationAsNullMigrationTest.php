<?php

declare(strict_types=1);

use App\Models\Source;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

it('clears stored publication and leaves other purposes and the status alone', function () {
    $publication = Source::factory()->create(['topic' => 'design', 'purpose' => 'publication', 'status_tagging' => Source::STATUS_SUCCESS]);
    $store = Source::factory()->create(['purpose' => 'store', 'status_tagging' => Source::STATUS_SUCCESS]);

    (require database_path('migrations/2026_09_27_041549_store_publication_purpose_as_null.php'))->up();

    expect($publication->fresh())
        ->purpose->toBeNull()
        ->topic->toBe('design')
        ->status_tagging->toBe(Source::STATUS_SUCCESS)
        ->and($store->fresh()->purpose)->toBe('store');
});
