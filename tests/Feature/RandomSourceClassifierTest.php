<?php

declare(strict_types=1);

use App\Services\Tagging\Contracts\SourceClassifier;
use App\Services\Tagging\DTO\ClassificationInput;
use App\Services\Tagging\GeminiSourceClassifier;
use App\Services\Tagging\RandomSourceClassifier;
use App\Services\Tagging\TaggingVocabulary;

it('returns a valid topic and purpose from the vocabulary', function () {
    $vocabulary = app(TaggingVocabulary::class);
    $classifier = app(RandomSourceClassifier::class);

    $result = $classifier->classify(new ClassificationInput(
        kind: 'newsletter',
        name: 'Acme Digest',
        domain: 'acme.example.com',
        description: 'Weekly engineering notes',
    ));

    expect($classifier->identifier())->toBe('random')
        ->and($result->isFailure())->toBeFalse()
        ->and($vocabulary->isValidTopic($result->topic))->toBeTrue()
        ->and($vocabulary->isValidPurpose($result->purpose))->toBeTrue();
});

it('resolves GeminiSourceClassifier outside local even when source_classifier is random', function () {
    config(['services.source_classifier' => 'random']);

    expect(app()->environment('local'))->toBeFalse()
        ->and(app(SourceClassifier::class))->toBeInstanceOf(GeminiSourceClassifier::class);
});

it('resolves RandomSourceClassifier in local when source_classifier is random', function () {
    config(['services.source_classifier' => 'random']);
    app()->detectEnvironment(fn () => 'local');

    try {
        expect(app(SourceClassifier::class))->toBeInstanceOf(RandomSourceClassifier::class);
    } finally {
        app()->detectEnvironment(fn () => 'testing');
    }
});
