<?php

declare(strict_types=1);

use App\Domain\Sources\DTO\SourceDTO;
use App\Models\Source;

it('carries the topic and purpose keys through to the list payload', function () {
    $source = Source::factory()->create(['topic' => 'design', 'purpose' => 'publication']);

    $payload = SourceDTO::fromModel($source)->toArray();

    expect($payload['topic'])->toBe('design')
        ->and($payload['purpose'])->toBe('publication');
});

it('resolves display labels from the configured list rather than the row', function () {
    $source = Source::factory()->create(['topic' => 'design', 'purpose' => 'publication']);

    $payload = SourceDTO::fromModel($source)->toArray();

    expect($payload['topic_label'])->toBe(config('tagging.topics.design.label'))
        ->and($payload['purpose_label'])->toBe(config('tagging.purposes.publication.label'));
});

it('leaves the labels empty for a source nothing could be worked out about', function () {
    $source = Source::factory()->create(['topic' => null, 'purpose' => null]);

    $payload = SourceDTO::fromModel($source)->toArray();

    expect($payload['topic'])->toBeNull()
        ->and($payload['topic_label'])->toBeNull()
        ->and($payload['purpose_label'])->toBeNull();
});

it('does not invent a label for a key that has left the list', function () {
    $source = Source::factory()->create(['topic' => 'typography']);

    $payload = SourceDTO::fromModel($source)->toArray();

    expect($payload['topic'])->toBe('typography')
        ->and($payload['topic_label'])->toBeNull();
});
