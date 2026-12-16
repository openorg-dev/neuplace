<?php

declare(strict_types=1);

use App\Enums\SourceOrigin;
use App\Enums\SourceType;
use App\Events\BusinessEmailReceived;
use App\Events\Cache\SourcesChanged;
use App\Events\Cache\UpdatesIngested;
use App\Events\SourceUpdated;
use App\Events\YouTubeImportCompleted;
use App\Events\YouTubeImportProgress;
use App\Jobs\FetchFeedMetadataJob;
use App\Jobs\ProcessSourceMetaJob;
use App\Jobs\ProcessYouTubeImport;
use App\Jobs\StoreSourceIconFromUrlJob;
use App\Jobs\SyncRssFeedsJob;
use App\Jobs\SyncUserYouTubeSubscriptionsJob;
use App\Livewire\Sources\Modals\Add;
use App\Models\ExtractedEmail;
use App\Models\Source;
use App\Models\User;
use App\Models\UserSourceSetting;
use App\Services\AuthorizationService;
use App\Services\EmailExtractionService;
use App\Services\NotificationService;
use App\Services\RssExtractionService;
use App\Services\YouTubeService;
use Carbon\Carbon;
use Illuminate\Database\QueryException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Livewire\Livewire;

beforeEach(function () {
    Storage::fake('public');

    // Fake only domain/broadcast events so Eloquent model events stay active.
    Event::fake([
        SourceUpdated::class,
        BusinessEmailReceived::class,
        SourcesChanged::class,
        UpdatesIngested::class,
        YouTubeImportProgress::class,
        YouTubeImportCompleted::class,
    ]);

    Queue::fake([
        ProcessSourceMetaJob::class,
        StoreSourceIconFromUrlJob::class,
        FetchFeedMetadataJob::class,
    ]);

    // Route RssExtractionService HTTP fetches through Laravel's Http facade without live DNS lookups.
    app()->bind(RssExtractionService::class, fn () => new class extends RssExtractionService
    {
        protected function safeFetch(string $url): Response
        {
            return Http::get($url);
        }
    });
});

/**
 * Run EmailExtractionService::extractEmailsForUser with faked Gmail payloads.
 *
 * @param  array<int, array<string, mixed>>  $messages
 * @return array<string, mixed>
 */
function runFakeGmailExtraction(User $user, array $messages, string $context = 'sync'): array
{
    $auth = Mockery::mock(AuthorizationService::class);
    $notifications = app(NotificationService::class);

    $service = new class($auth, $notifications, $messages) extends EmailExtractionService
    {
        /** @param array<int, array<string, mixed>> $fakeMessages */
        public function __construct(
            AuthorizationService $authService,
            NotificationService $notificationService,
            private array $fakeMessages,
        ) {
            parent::__construct($authService, $notificationService);
        }

        public function getClientForUser(int $userId): \Google\Client
        {
            return new \Google\Client;
        }

        protected function extractFromGmail(
            int $userId,
            \Google\Client $client,
            Carbon $start,
            Carbon $end,
            string $context = 'sync',
            bool $cleanSubjects = false,
        ): array {
            return $this->fakeMessages;
        }
    };

    return $service->extractEmailsForUser($user->id, now()->subDay(), now(), $context);
}

/**
 * @param  array<int, array{channel_id: string, title: string, description?: ?string, thumbnail_url?: ?string}>  $channels
 */
function runYouTubeImport(User $user, array $channels): void
{
    $youtube = Mockery::mock(YouTubeService::class);
    $youtube->shouldReceive('fetchSubscriptions')->with($user->id)->andReturn(collect($channels));

    (new ProcessYouTubeImport($user->id))->handle($youtube);
}

/**
 * @param  array<int, array{channel_id: string, title: string, description?: ?string, thumbnail_url?: ?string}>  $channels
 */
function runYouTubeSubscriptionSync(User $user, array $channels): void
{
    $youtube = Mockery::mock(YouTubeService::class);
    $youtube->shouldReceive('fetchSubscriptions')->with($user->id)->andReturn(collect($channels));

    (new SyncUserYouTubeSubscriptionsJob($user->id))->handle($youtube);
}

function fakeYouTubeAtomFeed(string $channelTitle, string $videoId, string $videoTitle): string
{
    $published = now()->addMinute()->toIso8601String();

    return <<<XML
<?xml version="1.0" encoding="UTF-8"?>
<feed xmlns:yt="http://www.youtube.com/xml/schemas/2015" xmlns="http://www.w3.org/2005/Atom">
    <title>{$channelTitle}</title>
    <entry>
        <id>yt:video:{$videoId}</id>
        <yt:videoId>{$videoId}</yt:videoId>
        <title>{$videoTitle}</title>
        <link rel="alternate" href="https://www.youtube.com/watch?v={$videoId}"/>
        <author><name>{$channelTitle}</name></author>
        <published>{$published}</published>
    </entry>
</feed>
XML;
}

it('keeps a newsletter separate when a YouTube channel with the same name already exists', function () {
    $user = User::factory()->create();

    runYouTubeSubscriptionSync($user, [[
        'channel_id' => 'UCTechDaily000001',
        'title' => 'Tech Daily',
        'description' => 'Daily tech videos',
        'thumbnail_url' => null,
    ]]);

    $channel = Source::where('source_name', 'Tech Daily')->where('source_type', SourceType::Rss)->first();
    expect($channel)->not->toBeNull()
        ->and(Source::where('source_name', 'Tech Daily')->count())->toBe(1);

    Http::fake([
        $channel->feed_url => Http::response(
            fakeYouTubeAtomFeed('Tech Daily', 'vid001', 'Morning Tech Video'),
            200,
            ['Content-Type' => 'application/xml']
        ),
    ]);

    (new SyncRssFeedsJob($channel))->handle(app(RssExtractionService::class));

    expect(ExtractedEmail::where('source_id', $channel->id)->count())->toBe(1);

    $result = runFakeGmailExtraction($user, [[
        'message_id' => 'gmail:tech-daily-1',
        'labelIds' => ['UNREAD'],
        'sender_name' => 'Tech Daily',
        'sender_email' => 'newsletter@techdaily.example',
        'sent_at' => now(),
        'subject' => 'Tech Daily Issue 1',
    ]]);

    expect($result['success'])->toBeTrue()
        ->and($result['processed'])->toBe(1)
        ->and($result['errors'])->toBeEmpty();

    $emailSource = Source::where('source_name', 'Tech Daily')->where('source_type', SourceType::Email)->first();

    expect(Source::where('source_name', 'Tech Daily')->count())->toBe(2)
        ->and($emailSource)->not->toBeNull()
        ->and($emailSource->id)->not->toBe($channel->id)
        ->and(ExtractedEmail::where('source_id', $channel->id)->pluck('source_type')->map->value->all())->toBe(['rss'])
        ->and(ExtractedEmail::where('source_id', $emailSource->id)->pluck('message_id')->all())->toBe(['gmail:tech-daily-1'])
        ->and(UserSourceSetting::where('user_id', $user->id)->where('source_id', $channel->id)->exists())->toBeTrue()
        ->and(UserSourceSetting::where('user_id', $user->id)->where('source_id', $emailSource->id)->exists())->toBeTrue();
});

it('handles the ordinary sequence of email, channel, second email, and channel sync again', function () {
    $user = User::factory()->create();

    // Step 1: First email arrives and creates the email source.
    $firstRun = runFakeGmailExtraction($user, [[
        'message_id' => 'gmail:framer-1',
        'labelIds' => ['UNREAD'],
        'sender_name' => 'Framer',
        'sender_email' => 'news@framer.example',
        'sent_at' => now()->subHours(2),
        'subject' => 'Framer Release 1',
    ]]);

    $emailSource = Source::where('source_name', 'Framer')->where('source_type', SourceType::Email)->first();

    expect($firstRun['processed'])->toBe(1)
        ->and($firstRun['errors'])->toBeEmpty()
        ->and($emailSource)->not->toBeNull()
        ->and(Source::where('source_name', 'Framer')->count())->toBe(1)
        ->and(ExtractedEmail::where('source_id', $emailSource->id)->count())->toBe(1);

    // Step 2: YouTube import adds a channel with the same name.
    runYouTubeImport($user, [[
        'channel_id' => 'UCFramerChan00001',
        'title' => 'Framer',
        'description' => 'Initial channel description',
        'thumbnail_url' => null,
    ]]);

    $channelSource = Source::where('source_name', 'Framer')->where('source_type', SourceType::Rss)->first();

    expect(Source::where('source_name', 'Framer')->count())->toBe(2)
        ->and($channelSource)->not->toBeNull()
        ->and($channelSource->origin)->toBe(SourceOrigin::YouTube)
        ->and(ExtractedEmail::where('source_id', $emailSource->id)->count())->toBe(1)
        ->and(ExtractedEmail::where('source_id', $channelSource->id)->count())->toBe(0)
        ->and(UserSourceSetting::where('user_id', $user->id)->whereIn('source_id', [$emailSource->id, $channelSource->id])->count())->toBe(2);

    // Step 3: Second email from the same sender reuses the email source.
    $secondRun = runFakeGmailExtraction($user, [[
        'message_id' => 'gmail:framer-2',
        'labelIds' => ['UNREAD'],
        'sender_name' => 'Framer',
        'sender_email' => 'news@framer.example',
        'sent_at' => now()->subHour(),
        'subject' => 'Framer Release 2',
    ]]);

    expect($secondRun['processed'])->toBe(1)
        ->and($secondRun['errors'])->toBeEmpty()
        ->and(Source::where('source_name', 'Framer')->count())->toBe(2)
        ->and(ExtractedEmail::where('source_id', $emailSource->id)->pluck('message_id')->all())
        ->toEqualCanonicalizing(['gmail:framer-1', 'gmail:framer-2'])
        ->and(ExtractedEmail::where('source_id', $channelSource->id)->count())->toBe(0);

    // Step 4: Daily channel sync runs again and updates only the channel.
    runYouTubeSubscriptionSync($user, [[
        'channel_id' => 'UCFramerChan00001',
        'title' => 'Framer',
        'description' => 'Updated channel description',
        'thumbnail_url' => null,
    ]]);

    expect(Source::where('source_name', 'Framer')->count())->toBe(2)
        ->and($channelSource->fresh()->description)->toBe('Updated channel description')
        ->and($emailSource->fresh()->description)->toBeNull()
        ->and(ExtractedEmail::where('source_id', $emailSource->id)->count())->toBe(2)
        ->and(ExtractedEmail::where('source_id', $channelSource->id)->count())->toBe(0);
});

it('adds a YouTube channel via daily sync when an email source with the same name already exists', function () {
    $user = User::factory()->create();

    runFakeGmailExtraction($user, [[
        'message_id' => 'gmail:creator-1',
        'labelIds' => ['UNREAD'],
        'sender_name' => 'Creator Studio',
        'sender_email' => 'hello@creatorstudio.example',
        'sent_at' => now(),
        'subject' => 'Weekly Note',
    ]]);

    runYouTubeSubscriptionSync($user, [[
        'channel_id' => 'UCCreatorStd00001',
        'title' => 'Creator Studio',
        'description' => 'Creator videos',
        'thumbnail_url' => null,
    ]]);

    expect(Source::where('source_name', 'Creator Studio')->where('source_type', SourceType::Email)->count())->toBe(1)
        ->and(Source::where('source_name', 'Creator Studio')->where('source_type', SourceType::Rss)->count())->toBe(1);
});

it('does not subscribe user B to user A channel when user B receives a same-named email', function () {
    $userA = User::factory()->create();
    $userB = User::factory()->create();

    runYouTubeSubscriptionSync($userA, [[
        'channel_id' => 'UCCrowdSec0000001',
        'title' => 'CrowdSec',
        'description' => 'Security videos',
        'thumbnail_url' => null,
    ]]);

    $channel = Source::where('source_name', 'CrowdSec')->where('source_type', SourceType::Rss)->first();
    expect($channel)->not->toBeNull();

    $result = runFakeGmailExtraction($userB, [[
        'message_id' => 'gmail:crowdsec-alert-1',
        'labelIds' => ['UNREAD'],
        'sender_name' => 'CrowdSec',
        'sender_email' => 'alerts@crowdsec.example',
        'sent_at' => now(),
        'subject' => 'Weekly Security Digest',
    ]]);

    expect($result['processed'])->toBe(1)
        ->and($result['errors'])->toBeEmpty();

    $emailSource = Source::where('source_name', 'CrowdSec')->where('source_type', SourceType::Email)->first();

    expect($emailSource)->not->toBeNull()
        ->and(UserSourceSetting::where('user_id', $userB->id)->where('source_id', $channel->id)->exists())->toBeFalse()
        ->and(UserSourceSetting::where('user_id', $userB->id)->where('source_id', $emailSource->id)->exists())->toBeTrue()
        ->and(UserSourceSetting::where('user_id', $userA->id)->where('source_id', $emailSource->id)->exists())->toBeFalse();

    // Sync the channel's RSS feed and confirm only user A receives the video.
    Http::fake([
        $channel->feed_url => Http::response(
            fakeYouTubeAtomFeed('CrowdSec', 'csVid01', 'CrowdSec Release Walkthrough'),
            200,
            ['Content-Type' => 'application/xml']
        ),
    ]);

    (new SyncRssFeedsJob($channel))->handle(app(RssExtractionService::class));

    expect(ExtractedEmail::where('user_id', $userA->id)->pluck('source_id')->all())->toBe([$channel->id])
        ->and(ExtractedEmail::where('user_id', $userA->id)->pluck('source_type')->map->value->all())->toBe(['rss'])
        ->and(ExtractedEmail::where('user_id', $userB->id)->pluck('source_id')->all())->toBe([$emailSource->id])
        ->and(ExtractedEmail::where('user_id', $userB->id)->pluck('source_type')->map->value->all())->toBe(['email']);
});

it('allows two YouTube channels with the same name', function () {
    $user = User::factory()->create();

    runYouTubeSubscriptionSync($user, [
        [
            'channel_id' => 'UCIndieDev000001',
            'title' => 'Indie Dev',
            'description' => 'First channel',
            'thumbnail_url' => null,
        ],
        [
            'channel_id' => 'UCIndieDev000002',
            'title' => 'Indie Dev',
            'description' => 'Second channel',
            'thumbnail_url' => null,
        ],
    ]);

    $channels = Source::where('source_name', 'Indie Dev')
        ->where('source_type', SourceType::Rss)
        ->get();

    expect($channels)->toHaveCount(2)
        ->and($channels->pluck('feed_url')->unique())->toHaveCount(2)
        ->and($channels->pluck('slug')->unique())->toHaveCount(2)
        ->and(UserSourceSetting::where('user_id', $user->id)->whereIn('source_id', $channels->pluck('id'))->count())->toBe(2);
});

it('allows a YouTube channel to be renamed to an already taken name', function () {
    $user = User::factory()->create();

    Source::factory()->create([
        'source_type' => SourceType::Email,
        'source_name' => 'New Brand',
        'slug' => 'new-brand',
    ]);

    runYouTubeSubscriptionSync($user, [[
        'channel_id' => 'UCRenameCh000001',
        'title' => 'Old Brand',
        'description' => 'Before rename',
        'thumbnail_url' => null,
    ]]);

    $channel = Source::where('feed_url', 'https://www.youtube.com/feeds/videos.xml?channel_id=UCRenameCh000001')->first();
    expect($channel->source_name)->toBe('Old Brand');

    runYouTubeSubscriptionSync($user, [[
        'channel_id' => 'UCRenameCh000001',
        'title' => 'New Brand',
        'description' => 'After rename',
        'thumbnail_url' => null,
    ]]);

    expect($channel->fresh()->source_name)->toBe('New Brand')
        ->and(Source::where('source_name', 'New Brand')->count())->toBe(2);
});

it('allows adding an RSS feed through the Add modal when the name is already taken', function () {
    $user = User::factory()->create();
    $this->actingAs($user);

    $existingEmail = Source::factory()->create([
        'source_type' => SourceType::Email,
        'source_name' => 'TechCrunch',
        'slug' => 'techcrunch',
    ]);

    Http::fake([
        'https://techcrunch.example/feed.xml' => Http::response(
            '<rss version="2.0"><channel><title>TechCrunch</title><link>https://techcrunch.example</link></channel></rss>',
            200,
            ['Content-Type' => 'application/xml']
        ),
    ]);

    Livewire::test(Add::class)
        ->set('newRssUrl', 'https://techcrunch.example/feed.xml')
        ->set('newRssName', 'TechCrunch')
        ->call('addRssSource')
        ->assertHasNoErrors();

    $rssSource = Source::where('feed_url', 'https://techcrunch.example/feed.xml')->first();

    expect($rssSource)->not->toBeNull()
        ->and($rssSource->source_type)->toBe(SourceType::Rss)
        ->and($rssSource->source_name)->toBe('TechCrunch')
        ->and($rssSource->id)->not->toBe($existingEmail->id)
        ->and(UserSourceSetting::where('user_id', $user->id)->where('source_id', $rssSource->id)->where('status', 'active')->exists())->toBeTrue();
});

it('allows FetchFeedMetadataJob to rename a feed to a name already taken by another source', function () {
    $user = User::factory()->create();

    Source::factory()->create([
        'source_type' => SourceType::Email,
        'source_name' => 'Stratechery',
        'slug' => 'stratechery',
    ]);

    $rssSource = Source::factory()->create([
        'source_type' => SourceType::Rss,
        'source_name' => 'stratechery.example',
        'slug' => 'stratechery-example-abcd',
        'feed_url' => 'https://stratechery.example/feed.xml',
        'primary_domain' => 'stratechery.example',
        'status_meta' => Source::STATUS_PENDING,
    ]);

    UserSourceSetting::factory()->create([
        'user_id' => $user->id,
        'source_id' => $rssSource->id,
        'status' => 'active',
        'custom_name' => null,
    ]);

    Http::fake([
        'https://stratechery.example/feed.xml' => Http::response(
            '<rss version="2.0"><channel><title>Stratechery</title><link>https://stratechery.example</link><description>Analysis</description></channel></rss>',
            200,
            ['Content-Type' => 'application/xml']
        ),
    ]);

    (new FetchFeedMetadataJob($rssSource))->handle(
        app(RssExtractionService::class),
        app(NotificationService::class)
    );

    expect($rssSource->fresh()->source_name)->toBe('Stratechery')
        ->and($rssSource->fresh()->status_meta)->toBe(Source::STATUS_SUCCESS)
        ->and(Source::where('source_name', 'Stratechery')->count())->toBe(2);
});

it('reuses the same email source across multiple emails and users and enforces email-name uniqueness', function () {
    $userA = User::factory()->create();
    $userB = User::factory()->create();

    $run1 = runFakeGmailExtraction($userA, [[
        'message_id' => 'gmail:mb-1',
        'labelIds' => ['UNREAD'],
        'sender_name' => 'Morning Brew',
        'sender_email' => 'crew@morningbrew.example',
        'sent_at' => now()->subHours(3),
        'subject' => 'Edition 1',
    ]]);

    $run2 = runFakeGmailExtraction($userA, [[
        'message_id' => 'gmail:mb-2',
        'labelIds' => ['UNREAD'],
        'sender_name' => 'Morning Brew',
        'sender_email' => 'crew@morningbrew.example',
        'sent_at' => now()->subHours(2),
        'subject' => 'Edition 2',
    ]]);

    $run3 = runFakeGmailExtraction($userB, [[
        'message_id' => 'gmail:mb-3',
        'labelIds' => ['UNREAD'],
        'sender_name' => 'Morning Brew',
        'sender_email' => 'crew@morningbrew.example',
        'sent_at' => now()->subHour(),
        'subject' => 'Edition 3',
    ]]);

    $emailSource = Source::where('source_name', 'Morning Brew')->where('source_type', SourceType::Email)->first();

    expect($run1['processed'])->toBe(1)
        ->and($run2['processed'])->toBe(1)
        ->and($run3['processed'])->toBe(1)
        ->and(Source::where('source_name', 'Morning Brew')->where('source_type', SourceType::Email)->count())->toBe(1)
        ->and(ExtractedEmail::where('source_id', $emailSource->id)->count())->toBe(3)
        ->and(UserSourceSetting::where('source_id', $emailSource->id)->pluck('user_id')->all())
        ->toEqualCanonicalizing([$userA->id, $userB->id])
        ->and(array_key_exists('email_name', $emailSource->toArray()))->toBeFalse();

    // Database still blocks inserting a second email source with the same name.
    expect(fn () => DB::table('sources')->insert([
        'source_type' => SourceType::Email->value,
        'source_name' => 'Morning Brew',
        'slug' => 'morning-brew-dup',
        'created_at' => now(),
        'updated_at' => now(),
    ]))->toThrow(QueryException::class);
});

it('recovers and attaches the email when a concurrent sync wins the email source insert race', function () {
    $user = User::factory()->create();

    $raceInjected = false;
    $winningSourceId = null;

    Source::creating(function (Source $source) use (&$raceInjected, &$winningSourceId): void {
        if ($raceInjected || $source->source_name !== 'Race Sender') {
            return;
        }

        $raceInjected = true;
        $winningSourceId = DB::table('sources')->insertGetId([
            'source_type' => SourceType::Email->value,
            'source_name' => 'Race Sender',
            'slug' => 'race-sender-winner',
            'status_meta' => Source::STATUS_PENDING,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    });

    try {
        $result = runFakeGmailExtraction($user, [[
            'message_id' => 'gmail:race-1',
            'labelIds' => ['UNREAD'],
            'sender_name' => 'Race Sender',
            'sender_email' => 'hello@racesender.example',
            'sent_at' => now(),
            'subject' => 'Racing Edition',
        ]]);
    } finally {
        $raceInjected = true;
    }

    expect($winningSourceId)->not->toBeNull()
        ->and($result['success'])->toBeTrue()
        ->and($result['processed'])->toBe(1)
        ->and($result['errors'])->toBeEmpty()
        ->and(Source::where('source_name', 'Race Sender')->where('source_type', SourceType::Email)->count())->toBe(1)
        ->and(ExtractedEmail::where('message_id', 'gmail:race-1')->first()?->source_id)->toBe($winningSourceId)
        ->and(UserSourceSetting::where('user_id', $user->id)->where('source_id', $winningSourceId)->exists())->toBeTrue();
});

it('keeps the email when another source takes its slug during the insert, also for a very long name', function (string $name) {
    $user = User::factory()->create();
    $slug = Str::slug($name);
    $raceInjected = false;

    Source::creating(function (Source $source) use (&$raceInjected, $name, $slug): void {
        if ($raceInjected || $source->source_name !== $name) {
            return;
        }

        $raceInjected = true;
        DB::table('sources')->insert([
            'source_type' => SourceType::Rss->value,
            'source_name' => 'Slug Winner',
            'slug' => $slug,
            'feed_url' => 'https://slug-winner.example/feed.xml',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    });

    $result = runFakeGmailExtraction($user, [[
        'message_id' => 'gmail:slug-race-1',
        'labelIds' => ['UNREAD'],
        'sender_name' => $name,
        'sender_email' => 'hello@slugrace.example',
        'sent_at' => now(),
        'subject' => 'Slug Race',
    ]]);

    $emailSource = Source::where('source_type', SourceType::Email)->where('source_name', $name)->first();

    expect($raceInjected)->toBeTrue()
        ->and($result['processed'])->toBe(1)
        ->and($result['errors'])->toBeEmpty()
        ->and($emailSource)->not->toBeNull()
        ->and($emailSource->slug)->not->toBe($slug)
        ->and(strlen($emailSource->slug))->toBeLessThanOrEqual(255)
        ->and(ExtractedEmail::where('message_id', 'gmail:slug-race-1')->value('source_id'))->toBe($emailSource->id);
})->with([
    'ordinary name' => 'Slug Race',
    'very long name' => str_repeat('a', 255),
]);

it('gives unique non-empty slugs when email sender names collide on slug or produce an empty slug', function () {
    $user = User::factory()->create();

    // Base slug already taken by an RSS source with the same name.
    Source::factory()->create([
        'source_type' => SourceType::Rss,
        'source_name' => 'Alpha Beta',
        'slug' => 'alpha-beta',
        'feed_url' => 'https://alphabeta.example/feed.xml',
    ]);

    $result = runFakeGmailExtraction($user, [
        [
            'message_id' => 'gmail:slug-taken',
            'labelIds' => ['UNREAD'],
            'sender_name' => 'Alpha Beta',
            'sender_email' => 'mail@alphabeta.example',
            'sent_at' => now(),
            'subject' => 'Taken Slug',
        ],
        [
            'message_id' => 'gmail:slug-collide-1',
            'labelIds' => ['UNREAD'],
            'sender_name' => 'Foo.Bar',
            'sender_email' => 'one@foobar.example',
            'sent_at' => now(),
            'subject' => 'Collision 1',
        ],
        [
            'message_id' => 'gmail:slug-collide-2',
            'labelIds' => ['UNREAD'],
            'sender_name' => 'Foo-Bar',
            'sender_email' => 'two@foobar.example',
            'sent_at' => now(),
            'subject' => 'Collision 2',
        ],
        [
            'message_id' => 'gmail:slug-empty-1',
            'labelIds' => ['UNREAD'],
            'sender_name' => '日本語ニュース',
            'sender_email' => 'jp1@news.example',
            'sent_at' => now(),
            'subject' => 'Japanese Newsletter 1',
        ],
        [
            'message_id' => 'gmail:slug-empty-2',
            'labelIds' => ['UNREAD'],
            'sender_name' => '東京日報',
            'sender_email' => 'jp2@news.example',
            'sent_at' => now(),
            'subject' => 'Japanese Newsletter 2',
        ],
    ]);

    expect($result['success'])->toBeTrue()
        ->and($result['processed'])->toBe(5)
        ->and($result['errors'])->toBeEmpty();

    $alphaEmail = Source::where('source_name', 'Alpha Beta')->where('source_type', SourceType::Email)->first();
    $fooDot = Source::where('source_name', 'Foo.Bar')->where('source_type', SourceType::Email)->first();
    $fooDash = Source::where('source_name', 'Foo-Bar')->where('source_type', SourceType::Email)->first();
    $jp1 = Source::where('source_name', '日本語ニュース')->where('source_type', SourceType::Email)->first();
    $jp2 = Source::where('source_name', '東京日報')->where('source_type', SourceType::Email)->first();

    expect($alphaEmail)->not->toBeNull()
        ->and($alphaEmail->slug)->not->toBe('alpha-beta')
        ->and($alphaEmail->slug)->not->toBe('')
        ->and($fooDot)->not->toBeNull()
        ->and($fooDash)->not->toBeNull()
        ->and($fooDot->slug)->not->toBe($fooDash->slug)
        ->and($jp1)->not->toBeNull()
        ->and($jp2)->not->toBeNull()
        ->and(Str::slug('日本語ニュース'))->toBe('')
        ->and(Str::slug('東京日報'))->toBe('')
        ->and($jp1->slug)->not->toBe('')
        ->and($jp2->slug)->not->toBe('')
        ->and($jp1->slug)->not->toBe($jp2->slug);
});
