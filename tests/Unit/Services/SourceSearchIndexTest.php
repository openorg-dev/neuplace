<?php

declare(strict_types=1);

use App\Models\Source;

/*
 * Search relies on the model and config staying in sync; with SCOUT_DRIVER=null
 * in tests, only this contract can be verified.
 */

it('sends the fields that make a source findable to the index', function () {
    $source = Source::factory()->create([
        'description' => 'Build production-grade applications with a Postgres database',
        'topic' => 'software_development',
        'purpose' => 'company_updates',
    ]);

    $document = $source->toSearchableArray();

    expect($document)
        ->toHaveKey('source_name')
        ->toHaveKey('description')
        ->toHaveKey('topic')
        ->toHaveKey('purpose')
        ->and($document['description'])->toContain('Postgres')
        ->and($document['topic'])->toBe('software_development');
});

it('asks the index about every field it sends', function () {
    $queryBy = config('scout.typesense.model-settings.'.Source::class.'.search-parameters.query_by');

    expect($queryBy)
        ->toContain('source_name')
        ->toContain('description')
        ->toContain('topic')
        ->toContain('purpose');
});

it('weights a name match above a description match', function () {
    $settings = config('scout.typesense.model-settings.'.Source::class.'.search-parameters');
    $fields = explode(',', $settings['query_by']);
    $weights = array_map('intval', explode(',', $settings['query_by_weights']));

    expect($weights)->toHaveCount(count($fields));

    $byField = array_combine($fields, $weights);

    expect($byField['source_name'])->toBeGreaterThan($byField['description']);
});

/*
 * These three fields must be optional so Typesense still indexes sources that lack a description.
 */
it('declares the fields a source may not have as optional', function (string $field) {
    $fields = collect(config('scout.typesense.model-settings.'.Source::class.'.collection-schema.fields'));

    expect($fields->firstWhere('name', $field))
        ->not->toBeNull()
        ->and($fields->firstWhere('name', $field)['optional'] ?? false)->toBeTrue();
})->with(['description', 'topic', 'purpose']);
