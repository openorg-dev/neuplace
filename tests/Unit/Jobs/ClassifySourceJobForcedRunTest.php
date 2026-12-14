<?php

declare(strict_types=1);

use App\Enums\AiProvider;
use App\Jobs\ClassifySourceJob;
use App\Models\ExtractedEmail;
use App\Models\Source;
use App\Models\User;
use App\Services\Ai\AiProviderConfig;
use App\Services\Ai\AiSettings;
use App\Services\Tagging\Contracts\SourceClassifier;
use App\Services\Tagging\DTO\ClassificationInput;
use App\Services\Tagging\DTO\ClassificationResult;
use App\Services\Tagging\NewsletterPlatformPage;

function forcedRunClassifier(ClassificationResult $result, ?Closure $onClassify = null): SourceClassifier
{
    return new class($result, $onClassify) implements SourceClassifier
    {
        public int $calls = 0;

        public ?ClassificationInput $lastInput = null;

        public function __construct(
            private readonly ClassificationResult $result,
            private readonly ?Closure $onClassify = null,
        ) {}

        public function classify(ClassificationInput $input, AiProviderConfig $config): ClassificationResult
        {
            $this->calls++;
            $this->lastInput = $input;

            if ($this->onClassify !== null) {
                ($this->onClassify)($input, $config);
            }

            return $this->result;
        }

        public function identifier(AiProviderConfig $config): string
        {
            return 'forced-test:'.$config->provider->value;
        }
    };
}

function forcedRunPlatformPage(?string $description = null): NewsletterPlatformPage
{
    return new class($description) extends NewsletterPlatformPage
    {
        /** @var array<int, string> */
        public array $requestedFor = [];

        public function __construct(private readonly ?string $description = null) {}

        public function fetchDescription(string $senderEmail): ?string
        {
            $this->requestedFor[] = $senderEmail;

            return $this->description;
        }
    };
}

function forcedRunUser(string $acceptedProvider = 'gemini'): User
{
    return User::factory()->create([
        'preferences' => [
            'auto_tagging' => true,
            'auto_tagging_provider' => $acceptedProvider,
        ],
    ]);
}

function runForcedJob(
    Source $source,
    User $user,
    SourceClassifier $classifier,
    bool $force = true,
    ?NewsletterPlatformPage $platformPage = null,
): void {
    (new ClassifySourceJob($source->id, $user->id, $force))
        ->handle($classifier, $platformPage ?? forcedRunPlatformPage(), app(AiSettings::class));
}

it('keeps old topic, purpose, and success status when a forced run fails on a described source', function () {
    $source = Source::factory()->create([
        'description' => 'Weekly design systems essays.',
        'topic' => 'design',
        'purpose' => 'company_updates',
        'status_tagging' => Source::STATUS_SUCCESS,
    ]);

    $statusDuringClassification = null;
    $classifier = forcedRunClassifier(
        ClassificationResult::failed('provider 500 error'),
        function () use ($source, &$statusDuringClassification): void {
            $statusDuringClassification = $source->fresh()->status_tagging;
        },
    );

    expect(fn () => runForcedJob($source, forcedRunUser(), $classifier, force: true))
        ->toThrow(RuntimeException::class, 'provider 500 error');

    expect($statusDuringClassification)->toBe(Source::STATUS_SUCCESS)
        ->and($source->fresh())
        ->topic->toBe('design')
        ->purpose->toBe('company_updates')
        ->status_tagging->toBe(Source::STATUS_SUCCESS);
});

it('still marks a pending source as failed when a non-forced run fails', function () {
    $source = Source::factory()->create([
        'description' => 'Weekly design systems essays.',
        'topic' => null,
        'purpose' => null,
        'status_tagging' => Source::STATUS_PENDING,
    ]);

    $classifier = forcedRunClassifier(ClassificationResult::failed('provider 500 error'));

    expect(fn () => runForcedJob($source, forcedRunUser(), $classifier, force: false))
        ->toThrow(RuntimeException::class, 'provider 500 error');

    expect($source->fresh()->status_tagging)->toBe(Source::STATUS_FAILED);
});

it('keeps the stored description when a newsletter platform page is unreadable during a forced run', function () {
    $user = forcedRunUser();
    $source = Source::factory()->create([
        'source_name' => 'Distributed Dispatch',
        'primary_domain' => 'substack.com',
        'description' => 'A curated newsletter about distributed systems.',
        'topic' => 'software_development',
        'purpose' => 'company_updates',
        'status_tagging' => Source::STATUS_SUCCESS,
    ]);

    ExtractedEmail::factory()->create([
        'user_id' => $user->id,
        'source_id' => $source->id,
        'sender_email' => 'dispatch@substack.com',
    ]);

    $page = forcedRunPlatformPage(null);
    $classifier = forcedRunClassifier(new ClassificationResult(topic: 'technology', purpose: 'publication'));

    runForcedJob($source, $user, $classifier, force: true, platformPage: $page);

    expect($source->fresh())
        ->description->toBe('A curated newsletter about distributed systems.')
        ->status_tagging->toBe(Source::STATUS_SUCCESS);
});

it('still clears boilerplate description when a newsletter platform page is unreadable during a non-forced run', function () {
    $user = forcedRunUser();
    $source = Source::factory()->create([
        'source_name' => 'New Substack',
        'primary_domain' => 'substack.com',
        'description' => 'The app for independent voices',
        'topic' => null,
        'purpose' => null,
        'status_tagging' => Source::STATUS_PENDING,
    ]);

    ExtractedEmail::factory()->create([
        'user_id' => $user->id,
        'source_id' => $source->id,
        'sender_email' => 'newpub@substack.com',
    ]);

    $classifier = forcedRunClassifier(new ClassificationResult(topic: 'technology', purpose: 'publication'));

    runForcedJob($source, $user, $classifier, force: false, platformPage: forcedRunPlatformPage(null));

    expect($classifier->calls)->toBe(0)
        ->and($source->fresh()->description)->toBeNull()
        ->and($source->fresh()->topic)->toBeNull();
});

it('replaces the old topic when a forced run returns an answer without a topic', function () {
    $source = Source::factory()->create([
        'description' => 'General personal updates.',
        'topic' => 'science',
        'purpose' => 'institution',
        'status_tagging' => Source::STATUS_SUCCESS,
    ]);

    $classifier = forcedRunClassifier(new ClassificationResult(topic: null, purpose: 'publication'));

    runForcedJob($source, forcedRunUser(), $classifier, force: true);

    expect($classifier->calls)->toBe(1)
        ->and($source->fresh())
        ->topic->toBeNull()
        ->purpose->toBeNull()
        ->status_tagging->toBe(Source::STATUS_SUCCESS);
});

it('updates topic and purpose when a forced run returns a new answer', function () {
    $source = Source::factory()->create([
        'description' => 'Product engineering news.',
        'topic' => 'science',
        'purpose' => 'institution',
        'status_tagging' => Source::STATUS_SUCCESS,
    ]);

    $classifier = forcedRunClassifier(new ClassificationResult(topic: 'software_development', purpose: 'company_updates'));

    runForcedJob($source, forcedRunUser(), $classifier, force: true);

    expect($classifier->calls)->toBe(1)
        ->and($source->fresh())
        ->topic->toBe('software_development')
        ->purpose->toBe('company_updates')
        ->status_tagging->toBe(Source::STATUS_SUCCESS);
});

it('sends nothing and keeps old topic, purpose, and status when the provider was switched mid-run', function () {
    $aiSettings = app(AiSettings::class);
    $aiSettings->save(AiProvider::Ollama, null, 'http://ollama.local:11434', 'llama3.2:3b');

    $user = forcedRunUser('gemini');
    $source = Source::factory()->create([
        'description' => 'Design systems weekly.',
        'topic' => 'design',
        'purpose' => 'company_updates',
        'status_tagging' => Source::STATUS_SUCCESS,
    ]);

    $classifier = forcedRunClassifier(new ClassificationResult(topic: 'technology', purpose: 'publication'));

    runForcedJob($source, $user, $classifier, force: true);

    expect($classifier->calls)->toBe(0)
        ->and($source->fresh())
        ->topic->toBe('design')
        ->purpose->toBe('company_updates')
        ->status_tagging->toBe(Source::STATUS_SUCCESS);
});
