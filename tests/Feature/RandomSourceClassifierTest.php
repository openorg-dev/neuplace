<?php

declare(strict_types=1);

use App\Enums\AiProvider;
use App\Services\Ai\AiProviderConfig;
use App\Services\Tagging\Contracts\SourceClassifier;
use App\Services\Tagging\DTO\ClassificationInput;
use App\Services\Tagging\PrismSourceClassifier;
use App\Services\Tagging\RandomSourceClassifier;
use App\Services\Tagging\TaggingVocabulary;

it('returns a valid topic and purpose from the vocabulary', function () {
    $vocabulary = app(TaggingVocabulary::class);
    $classifier = app(RandomSourceClassifier::class);
    $config = new AiProviderConfig(
        provider: AiProvider::Gemini,
        apiKey: 'fake-key-random-1234',
        url: null,
        model: 'gemini-test',
        origin: 'settings',
        undecryptable: false,
    );

    $result = $classifier->classify(new ClassificationInput(
        kind: 'newsletter',
        name: 'Acme Digest',
        domain: 'acme.example.com',
        description: 'Weekly engineering notes',
    ), $config);

    expect($classifier->identifier($config))->toBe('random')
        ->and($result->isFailure())->toBeFalse()
        ->and($vocabulary->isValidTopic($result->topic))->toBeTrue()
        ->and($vocabulary->isValidPurpose($result->purpose))->toBeTrue();
});

it('resolves PrismSourceClassifier outside local even when source_classifier is random', function () {
    config(['services.source_classifier' => 'random']);

    expect(app()->environment('local'))->toBeFalse()
        ->and(app(SourceClassifier::class))->toBeInstanceOf(PrismSourceClassifier::class);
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
