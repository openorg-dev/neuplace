<?php

declare(strict_types=1);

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

/**
 * Fake classifier that records call counts and last input to verify no provider requests are sent when disabled.
 */
class RecordingClassifier implements SourceClassifier
{
    public int $calls = 0;

    public ?ClassificationInput $lastInput = null;

    public ?AiProviderConfig $lastConfig = null;

    public function __construct(private readonly ?ClassificationResult $result = null) {}

    public function classify(ClassificationInput $input, AiProviderConfig $config): ClassificationResult
    {
        $this->calls++;
        $this->lastInput = $input;
        $this->lastConfig = $config;

        return $this->result ?? new ClassificationResult(topic: 'design', purpose: 'publication');
    }

    public function identifier(AiProviderConfig $config): string
    {
        return 'recording:'.$config->provider->value;
    }
}

function optedInUser(bool $optedIn = true): User
{
    return User::factory()->create(['preferences' => ['auto_tagging' => $optedIn]]);
}

/**
 * Offline fake for NewsletterPlatformPage (real class resolves DNS via SsrfGuard); records requested senders.
 */
class FakePlatformPage extends NewsletterPlatformPage
{
    /** @var array<int, string> */
    public array $requestedFor = [];

    public function __construct(private readonly ?string $description = null) {}

    public function fetchDescription(string $senderEmail): ?string
    {
        $this->requestedFor[] = $senderEmail;

        return $this->description;
    }
}

function runJob(Source $source, User $user, RecordingClassifier $classifier, bool $force = false, ?NewsletterPlatformPage $platformPage = null): void
{
    (new ClassifySourceJob($source->id, $user->id, $force))->handle($classifier, $platformPage ?? new FakePlatformPage, app(AiSettings::class));
}

it('writes the topic and purpose onto the shared source', function () {
    $source = Source::factory()->create(['description' => 'Design systems weekly']);
    $classifier = new RecordingClassifier(new ClassificationResult(topic: 'design', purpose: 'company_updates'));

    runJob($source, optedInUser(), $classifier);

    expect($source->fresh())
        ->topic->toBe('design')
        ->purpose->toBe('company_updates')
        ->status_tagging->toBe(Source::STATUS_SUCCESS)
        ->and($classifier->calls)->toBe(1);
});

it('sends nothing to the provider when the user turned the feature off after queueing', function () {
    $source = Source::factory()->create();
    $classifier = new RecordingClassifier;

    runJob($source, optedInUser(false), $classifier);

    expect($classifier->calls)->toBe(0)
        ->and($source->fresh()->topic)->toBeNull()
        ->and($source->fresh()->status_tagging)->toBe(Source::STATUS_PENDING);
});

it('sends nothing to the provider when the triggering user no longer exists', function () {
    $source = Source::factory()->create();
    $user = optedInUser();
    $userId = $user->id;
    $user->delete();

    (new ClassifySourceJob($source->id, $userId))->handle($classifier = new RecordingClassifier, new FakePlatformPage, app(AiSettings::class));

    expect($classifier->calls)->toBe(0);
});

it('stores publication as no purpose', function () {
    $source = Source::factory()->create(['description' => 'Design systems weekly']);

    runJob($source, optedInUser(), new RecordingClassifier);

    expect($source->fresh())
        ->topic->toBe('design')
        ->purpose->toBeNull()
        ->status_tagging->toBe(Source::STATUS_SUCCESS);
});

/*
 * Since publication is stored as null, a publication with no topic has both
 * fields empty; status_tagging indicates it was classified.
 */
it('leaves a classified source with no labels alone', function () {
    $source = Source::factory()->create(['status_tagging' => Source::STATUS_SUCCESS]);
    $classifier = new RecordingClassifier;

    runJob($source, optedInUser(), $classifier);

    expect($classifier->calls)->toBe(0);
});

it('leaves an already classified source alone', function () {
    $source = Source::factory()->create([
        'topic' => 'science',
        'purpose' => 'institution',
        'status_tagging' => Source::STATUS_SUCCESS,
    ]);
    $classifier = new RecordingClassifier;

    runJob($source, optedInUser(), $classifier);

    expect($classifier->calls)->toBe(0)
        ->and($source->fresh()->topic)->toBe('science');
});

it('reclassifies an already classified source when forced', function () {
    $source = Source::factory()->create([
        'topic' => 'science',
        'purpose' => 'institution',
        'status_tagging' => Source::STATUS_SUCCESS,
    ]);

    runJob($source, optedInUser(), new RecordingClassifier, force: true);

    expect($source->fresh()->topic)->toBe('design');
});

it('accepts an empty answer as a result rather than an error', function () {
    $source = Source::factory()->create();
    $classifier = new RecordingClassifier(new ClassificationResult(topic: null, purpose: null));

    runJob($source, optedInUser(), $classifier);

    expect($source->fresh())
        ->topic->toBeNull()
        ->purpose->toBeNull()
        ->status_tagging->toBe(Source::STATUS_SUCCESS);
});

it('fails loudly when the provider errors, instead of swallowing it', function () {
    $source = Source::factory()->create();
    $classifier = new RecordingClassifier(ClassificationResult::failed('429 rate limited'));

    expect(fn () => runJob($source, optedInUser(), $classifier))
        ->toThrow(RuntimeException::class, '429 rate limited');

    expect($source->fresh()->status_tagging)->toBe(Source::STATUS_FAILED);
});

it('keys its uniqueness on the source, since one source is shared by many users', function () {
    expect((new ClassifySourceJob(42, 1))->uniqueId())
        ->toBe((new ClassifySourceJob(42, 2))->uniqueId());
});

it('gives its uniqueness lock an expiry, so a lost job cannot silence a source for good', function () {
    $job = new ClassifySourceJob(1, 1);

    expect($job->uniqueFor)->toBeGreaterThan($job->timeout * $job->tries);
});

/*
 * Newsletter platform source: stored description is the platform boilerplate;
 * the publication's own page is resolved from the opted-in user's sender address.
 */
function platformSource(User $user, string $senderEmail, string $domain = 'substack.com'): Source
{
    $source = Source::factory()->create([
        'source_name' => 'Proof of Concept',
        'primary_domain' => $domain,
        'description' => 'The app for independent voices',
    ]);

    ExtractedEmail::factory()->create([
        'user_id' => $user->id,
        'source_id' => $source->id,
        'sender_email' => $senderEmail,
    ]);

    return $source;
}

it('replaces a platform source\'s description with its own page before classifying', function () {
    $user = optedInUser();
    $source = platformSource($user, 'newsletter@substack.com');
    $page = new FakePlatformPage('A publication about creativity for designers and builders.');
    $classifier = new RecordingClassifier;

    runJob($source, $user, $classifier, platformPage: $page);

    expect($page->requestedFor)->toBe(['newsletter@substack.com'])
        ->and($source->fresh()->description)->toBe('A publication about creativity for designers and builders.')
        ->and($classifier->lastInput->description)->toBe('A publication about creativity for designers and builders.')
        // Sender address must not be sent to the classifier.
        ->and(implode(' ', array_filter($classifier->lastInput->toArray())))->not->toContain('newsletter');
});

it('leaves a platform source unclassified when its page has no description', function () {
    $user = optedInUser();
    $source = platformSource($user, 'nobody-here@substack.com');
    $classifier = new RecordingClassifier;

    runJob($source, $user, $classifier, platformPage: new FakePlatformPage(null));

    expect($classifier->calls)->toBe(0)
        // Platform boilerplate description is not restored.
        ->and($source->fresh()->description)->toBeNull()
        ->and($source->fresh()->topic)->toBeNull();
});

it('does not look up a platform page for a source that is not on a platform', function () {
    $user = optedInUser();
    $source = platformSource($user, 'news@example.com', domain: 'example.com');
    $page = new FakePlatformPage('should not be used');

    runJob($source, $user, new RecordingClassifier, platformPage: $page);

    expect($page->requestedFor)->toBe([])
        ->and($source->fresh()->description)->toBe('The app for independent voices');
});

it('reads only the triggering user\'s own mail to find the sender', function () {
    $user = optedInUser();
    $stranger = User::factory()->create();
    $source = platformSource($stranger, 'someoneelse@substack.com');
    $page = new FakePlatformPage('anything');

    runJob($source, $user, new RecordingClassifier, platformPage: $page);

    expect($page->requestedFor)->toBe([]);
});

it('sends nothing to the platform when the user has not opted in', function () {
    $user = optedInUser(false);
    $source = platformSource($user, 'newsletter@substack.com');
    $page = new FakePlatformPage('anything');

    runJob($source, $user, new RecordingClassifier, platformPage: $page);

    expect($page->requestedFor)->toBe([]);
});
