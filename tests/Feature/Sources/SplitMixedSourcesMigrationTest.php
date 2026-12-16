<?php

declare(strict_types=1);

use App\Enums\SourceOrigin;
use App\Enums\SourceType;
use App\Models\ExtractedEmail;
use App\Models\Source;
use App\Models\User;
use App\Models\UserSourceSetting;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

function runSplitMixedSourcesMigration(): void
{
    $candidates = glob(database_path('migrations/*split*source*.php')) ?: [];

    if ($candidates === []) {
        $candidates = glob(database_path('migrations/*mixed*source*.php')) ?: [];
    }

    expect($candidates)->toHaveCount(1, 'Expected a single data migration file for splitting mixed sources.');

    (require $candidates[0])->up();
}

function loadSameNameSchemaMigration(): object
{
    $candidates = glob(database_path('migrations/*same_name*.php')) ?: [];

    expect($candidates)->toHaveCount(1, 'Expected a single schema migration file for same-name sources.');

    return require $candidates[0];
}

function createEmailItem(
    User $user,
    Source $source,
    string $messageId,
    bool $trashed = false,
    ?string $senderName = null,
): ExtractedEmail {
    $item = ExtractedEmail::forceCreate([
        'user_id' => $user->id,
        'source_id' => $source->id,
        'source_type' => SourceType::Email,
        'status' => 'done',
        'message_id' => $messageId,
        'sender_name' => $senderName ?? $source->source_name,
        'sender_email' => 'news@example.test',
        'subject' => 'Subject '.$messageId,
        'sent_at' => now()->subHour(),
    ]);

    if ($trashed) {
        $item->delete();
    }

    return $item;
}

function createRssItem(User $user, Source $source, string $messageId): ExtractedEmail
{
    return ExtractedEmail::forceCreate([
        'user_id' => $user->id,
        'source_id' => $source->id,
        'source_type' => SourceType::Rss,
        'status' => 'done',
        'message_id' => $messageId,
        'sender_name' => $source->source_name,
        'sender_email' => '',
        'subject' => 'Video '.$messageId,
        'sent_at' => now()->subHour(),
    ]);
}

function snapshotMigrationState(): array
{
    return [
        'sources' => DB::table('sources')
            ->orderBy('id')
            ->get(['id', 'source_type', 'source_name', 'slug', 'status_meta'])
            ->map(fn ($row) => (array) $row)
            ->all(),
        'items' => DB::table('extracted_emails')
            ->orderBy('id')
            ->get(['id', 'user_id', 'source_id', 'source_type', 'message_id', 'deleted_at'])
            ->map(fn ($row) => (array) $row)
            ->all(),
        'settings' => DB::table('user_source_settings')
            ->orderBy('id')
            ->get(['id', 'user_id', 'source_id', 'status', 'custom_name', 'is_favorite', 'deleted_at'])
            ->map(fn ($row) => (array) $row)
            ->all(),
    ];
}

it('does nothing on a clean database with no mixed feed sources', function () {
    $user = User::factory()->create();

    $channel = Source::factory()->create([
        'source_type' => SourceType::Rss,
        'origin' => SourceOrigin::YouTube,
        'source_name' => 'Clean Channel',
        'slug' => 'clean-channel-yt-111111',
        'feed_url' => 'https://www.youtube.com/feeds/videos.xml?channel_id=UCClean111111',
    ]);

    $newsletter = Source::factory()->create([
        'source_type' => SourceType::Email,
        'source_name' => 'Clean Newsletter',
        'slug' => 'clean-newsletter',
    ]);

    UserSourceSetting::factory()->create([
        'user_id' => $user->id,
        'source_id' => $channel->id,
        'status' => 'active',
    ]);

    UserSourceSetting::factory()->create([
        'user_id' => $user->id,
        'source_id' => $newsletter->id,
        'status' => 'active',
    ]);

    createRssItem($user, $channel, 'rss:clean-1');
    createEmailItem($user, $newsletter, 'gmail:clean-1');

    $before = snapshotMigrationState();

    runSplitMixedSourcesMigration();

    expect(snapshotMigrationState())->toBe($before);
});

it('splits mixed feed sources, preserves settings and channel items, handles edge cases, and is idempotent', function () {
    $uActive = User::factory()->create();
    $uDisabled = User::factory()->create();
    $uDeletedChannelSetting = User::factory()->create();
    $uOnlyTrashed = User::factory()->create();
    $uExistingActive = User::factory()->create();
    $uExistingTrashed = User::factory()->create();

    // 1. Mixed YouTube channel with RSS items, active & trashed emails, disabled setting,
    //    soft-deleted channel setting, and a user with only trashed email items.
    $crowdsecChannel = Source::factory()->create([
        'source_type' => SourceType::Rss,
        'origin' => SourceOrigin::YouTube,
        'source_name' => 'CrowdSec',
        'slug' => 'crowdsec-yt-abc123',
        'feed_url' => 'https://www.youtube.com/feeds/videos.xml?channel_id=UCCrowdSec0001',
    ]);

    UserSourceSetting::factory()->create([
        'user_id' => $uActive->id,
        'source_id' => $crowdsecChannel->id,
        'status' => 'active',
        'is_favorite' => true,
        'custom_name' => 'CrowdSec Videos',
    ]);

    UserSourceSetting::factory()->create([
        'user_id' => $uDisabled->id,
        'source_id' => $crowdsecChannel->id,
        'status' => 'disabled',
    ]);

    $deletedChannelSetting = UserSourceSetting::factory()->create([
        'user_id' => $uDeletedChannelSetting->id,
        'source_id' => $crowdsecChannel->id,
        'status' => 'active',
    ]);
    $deletedChannelSetting->delete();

    UserSourceSetting::factory()->create([
        'user_id' => $uOnlyTrashed->id,
        'source_id' => $crowdsecChannel->id,
        'status' => 'active',
    ]);

    $channelVideo = createRssItem($uActive, $crowdsecChannel, 'yt:video:cs1');
    $activeEmail = createEmailItem($uActive, $crowdsecChannel, 'gmail:cs-active-1');
    $trashedEmail = createEmailItem($uActive, $crowdsecChannel, 'gmail:cs-trashed-1', trashed: true);
    $disabledUserEmail = createEmailItem($uDisabled, $crowdsecChannel, 'gmail:cs-disabled-1');
    $deletedSettingUserEmail = createEmailItem($uDeletedChannelSetting, $crowdsecChannel, 'gmail:cs-delset-1');
    $onlyTrashedUserEmail = createEmailItem($uOnlyTrashed, $crowdsecChannel, 'gmail:cs-onlytrash-1', trashed: true);

    // 2. Feed source whose email source with the same name already exists,
    //    with an existing active setting, an existing soft-deleted setting, and a missing setting.
    $existingGaEmail = Source::factory()->create([
        'source_type' => SourceType::Email,
        'source_name' => 'Google Analytics',
        'slug' => 'google-analytics',
        'status_meta' => Source::STATUS_SUCCESS,
    ]);

    $gaChannel = Source::factory()->create([
        'source_type' => SourceType::Rss,
        'origin' => SourceOrigin::YouTube,
        'source_name' => 'Google Analytics',
        'slug' => 'google-analytics-yt-222222',
        'feed_url' => 'https://www.youtube.com/feeds/videos.xml?channel_id=UCGA0000000002',
    ]);

    UserSourceSetting::factory()->create([
        'user_id' => $uExistingActive->id,
        'source_id' => $existingGaEmail->id,
        'status' => 'active',
        'custom_name' => 'My Custom GA',
    ]);

    $existingTrashedGaSetting = UserSourceSetting::factory()->create([
        'user_id' => $uExistingTrashed->id,
        'source_id' => $existingGaEmail->id,
        'status' => 'active',
        'custom_name' => 'Removed GA',
    ]);
    $existingTrashedGaSetting->delete();

    UserSourceSetting::factory()->create([
        'user_id' => $uExistingActive->id,
        'source_id' => $gaChannel->id,
        'status' => 'active',
    ]);
    UserSourceSetting::factory()->create([
        'user_id' => $uExistingTrashed->id,
        'source_id' => $gaChannel->id,
        'status' => 'active',
    ]);
    UserSourceSetting::factory()->create([
        'user_id' => $uActive->id,
        'source_id' => $gaChannel->id,
        'status' => 'active',
    ]);

    $gaMoved1 = createEmailItem($uExistingActive, $gaChannel, 'gmail:ga-1');
    $gaMoved2 = createEmailItem($uExistingTrashed, $gaChannel, 'gmail:ga-2');
    $gaMoved3 = createEmailItem($uActive, $gaChannel, 'gmail:ga-3');

    // 3. Feed source whose base slug is already taken by the feed source itself.
    $takenSlugFeed = Source::factory()->create([
        'source_type' => SourceType::Rss,
        'source_name' => 'Substack Weekly',
        'slug' => 'substack-weekly',
        'feed_url' => 'https://substack-weekly.example/feed.xml',
    ]);

    UserSourceSetting::factory()->create([
        'user_id' => $uActive->id,
        'source_id' => $takenSlugFeed->id,
        'status' => 'active',
    ]);

    $takenSlugEmail = createEmailItem($uActive, $takenSlugFeed, 'gmail:substack-1');

    // 4. Feed source whose name produces an empty slug.
    $emptySlugFeed = Source::factory()->create([
        'source_type' => SourceType::Rss,
        'origin' => SourceOrigin::YouTube,
        'source_name' => '日本語ニュース',
        'slug' => 'jp-news-yt-999999',
        'feed_url' => 'https://www.youtube.com/feeds/videos.xml?channel_id=UCJP0000000009',
    ]);

    UserSourceSetting::factory()->create([
        'user_id' => $uActive->id,
        'source_id' => $emptySlugFeed->id,
        'status' => 'active',
    ]);

    $emptySlugEmail = createEmailItem($uActive, $emptySlugFeed, 'gmail:jp-1');

    // Run the data migration once.
    runSplitMixedSourcesMigration();

    // Verify CrowdSec split.
    $crowdsecEmailSource = Source::where('source_name', 'CrowdSec')
        ->where('source_type', SourceType::Email)
        ->first();

    expect($crowdsecEmailSource)->not->toBeNull()
        ->and($crowdsecEmailSource->status_meta)->toBe(Source::STATUS_PENDING)
        ->and($crowdsecEmailSource->slug)->not->toBe('')
        ->and($channelVideo->fresh()->source_id)->toBe($crowdsecChannel->id)
        ->and($activeEmail->fresh()->source_id)->toBe($crowdsecEmailSource->id)
        ->and(ExtractedEmail::withTrashed()->find($trashedEmail->id)->source_id)->toBe($crowdsecEmailSource->id)
        ->and(ExtractedEmail::withTrashed()->find($trashedEmail->id)->trashed())->toBeTrue()
        ->and($disabledUserEmail->fresh()->source_id)->toBe($crowdsecEmailSource->id)
        ->and($deletedSettingUserEmail->fresh()->source_id)->toBe($crowdsecEmailSource->id)
        ->and(ExtractedEmail::withTrashed()->find($onlyTrashedUserEmail->id)->source_id)->toBe($crowdsecEmailSource->id)
        ->and(ExtractedEmail::withTrashed()->where('source_id', $crowdsecChannel->id)->where('source_type', SourceType::Email)->count())->toBe(0);

    // Verify CrowdSec settings on the new email source.
    $activeEmailSetting = UserSourceSetting::withTrashed()
        ->where('user_id', $uActive->id)
        ->where('source_id', $crowdsecEmailSource->id)
        ->first();
    $disabledEmailSetting = UserSourceSetting::withTrashed()
        ->where('user_id', $uDisabled->id)
        ->where('source_id', $crowdsecEmailSource->id)
        ->first();
    $deletedChannelUserEmailSetting = UserSourceSetting::withTrashed()
        ->where('user_id', $uDeletedChannelSetting->id)
        ->where('source_id', $crowdsecEmailSource->id)
        ->first();
    $onlyTrashedUserEmailSetting = UserSourceSetting::withTrashed()
        ->where('user_id', $uOnlyTrashed->id)
        ->where('source_id', $crowdsecEmailSource->id)
        ->first();

    expect($activeEmailSetting)->not->toBeNull()
        ->and($activeEmailSetting->trashed())->toBeFalse()
        ->and($activeEmailSetting->status)->toBe('active')
        ->and($activeEmailSetting->custom_name)->toBe('CrowdSec')
        ->and($disabledEmailSetting)->not->toBeNull()
        ->and($disabledEmailSetting->trashed())->toBeFalse()
        ->and($disabledEmailSetting->status)->toBe('disabled')
        ->and($disabledEmailSetting->custom_name)->toBe('CrowdSec')
        ->and($deletedChannelUserEmailSetting)->toBeNull()
        ->and($onlyTrashedUserEmailSetting)->toBeNull();

    // Verify CrowdSec channel settings were left untouched.
    $channelActiveSetting = UserSourceSetting::withTrashed()
        ->where('user_id', $uActive->id)
        ->where('source_id', $crowdsecChannel->id)
        ->first();

    expect($channelActiveSetting->is_favorite)->toBeTrue()
        ->and($channelActiveSetting->custom_name)->toBe('CrowdSec Videos')
        ->and($deletedChannelSetting->fresh()->trashed())->toBeTrue();

    // Verify existing Google Analytics email source reuse & soft-deleted setting protection.
    expect(Source::where('source_name', 'Google Analytics')->where('source_type', SourceType::Email)->count())->toBe(1)
        ->and($gaMoved1->fresh()->source_id)->toBe($existingGaEmail->id)
        ->and($gaMoved2->fresh()->source_id)->toBe($existingGaEmail->id)
        ->and($gaMoved3->fresh()->source_id)->toBe($existingGaEmail->id);

    $gaExistingActiveSetting = UserSourceSetting::withTrashed()
        ->where('user_id', $uExistingActive->id)
        ->where('source_id', $existingGaEmail->id)
        ->first();
    $gaExistingTrashedSetting = UserSourceSetting::withTrashed()
        ->where('user_id', $uExistingTrashed->id)
        ->where('source_id', $existingGaEmail->id)
        ->first();
    $gaNewActiveSetting = UserSourceSetting::withTrashed()
        ->where('user_id', $uActive->id)
        ->where('source_id', $existingGaEmail->id)
        ->first();

    expect($gaExistingActiveSetting->custom_name)->toBe('My Custom GA')
        ->and($gaExistingTrashedSetting->trashed())->toBeTrue()
        ->and($gaExistingTrashedSetting->custom_name)->toBe('Removed GA')
        ->and($gaNewActiveSetting)->not->toBeNull()
        ->and($gaNewActiveSetting->trashed())->toBeFalse()
        ->and($gaNewActiveSetting->status)->toBe('active')
        ->and($gaNewActiveSetting->custom_name)->toBe('Google Analytics');

    // Verify taken slug got a distinct non-empty slug.
    $substackEmailSource = Source::where('source_name', 'Substack Weekly')
        ->where('source_type', SourceType::Email)
        ->first();

    expect($substackEmailSource)->not->toBeNull()
        ->and($substackEmailSource->slug)->not->toBe('')
        ->and($substackEmailSource->slug)->not->toBe('substack-weekly')
        ->and($takenSlugEmail->fresh()->source_id)->toBe($substackEmailSource->id);

    // Verify empty slug name got a non-empty slug.
    $jpEmailSource = Source::where('source_name', '日本語ニュース')
        ->where('source_type', SourceType::Email)
        ->first();

    expect(Str::slug('日本語ニュース'))->toBe('')
        ->and($jpEmailSource)->not->toBeNull()
        ->and($jpEmailSource->slug)->not->toBe('')
        ->and($emptySlugEmail->fresh()->source_id)->toBe($jpEmailSource->id);

    // Run up() a second time and verify nothing changes.
    $afterFirstRun = snapshotMigrationState();

    runSplitMixedSourcesMigration();

    expect(snapshotMigrationState())->toBe($afterFirstRun);
});

it('names the split email source after the item sender_name when the channel was renamed afterwards', function () {
    $user = User::factory()->create();

    $channel = Source::factory()->create([
        'source_type' => SourceType::Rss,
        'origin' => SourceOrigin::YouTube,
        'source_name' => 'New Channel Name',
        'slug' => 'new-channel-yt-123456',
        'feed_url' => 'https://www.youtube.com/feeds/videos.xml?channel_id=UCRenamed123456',
    ]);

    UserSourceSetting::factory()->create([
        'user_id' => $user->id,
        'source_id' => $channel->id,
        'status' => 'active',
    ]);

    $email = createEmailItem($user, $channel, 'gmail:renamed-1', senderName: 'Original Sender');

    runSplitMixedSourcesMigration();

    $emailSource = Source::where('source_type', SourceType::Email)
        ->where('source_name', 'Original Sender')
        ->first();

    expect($emailSource)->not->toBeNull()
        ->and(Source::where('source_type', SourceType::Email)->where('source_name', 'New Channel Name')->exists())->toBeFalse()
        ->and($email->fresh()->source_id)->toBe($emailSource->id);

    $setting = UserSourceSetting::where('user_id', $user->id)
        ->where('source_id', $emailSource->id)
        ->first();

    expect($setting)->not->toBeNull()
        ->and($setting->status)->toBe('active')
        ->and($setting->custom_name)->toBe('Original Sender');
});

it('groups mixed emails by sanitized sender_name case-insensitively and creates per-sender settings', function () {
    $userA = User::factory()->create();
    $userB = User::factory()->create();

    $channel = Source::factory()->create([
        'source_type' => SourceType::Rss,
        'origin' => SourceOrigin::YouTube,
        'source_name' => 'Channel Umbrella',
        'slug' => 'channel-umbrella-yt-654321',
        'feed_url' => 'https://www.youtube.com/feeds/videos.xml?channel_id=UCUmbrella654321',
    ]);

    UserSourceSetting::factory()->create([
        'user_id' => $userA->id,
        'source_id' => $channel->id,
        'status' => 'active',
    ]);

    UserSourceSetting::factory()->create([
        'user_id' => $userB->id,
        'source_id' => $channel->id,
        'status' => 'disabled',
    ]);

    $fooLower = createEmailItem($userA, $channel, 'gmail:foo-1', senderName: 'Foo News');
    $fooUpper = createEmailItem($userB, $channel, 'gmail:foo-2', senderName: 'FOO NEWS');
    $barEmail = createEmailItem($userA, $channel, 'gmail:bar-1', senderName: 'Bar Digest');

    runSplitMixedSourcesMigration();

    $emailSources = Source::where('source_type', SourceType::Email)->get();
    $fooSource = $emailSources->first(fn (Source $s) => mb_strtolower($s->source_name) === 'foo news');
    $barSource = $emailSources->first(fn (Source $s) => mb_strtolower($s->source_name) === 'bar digest');

    expect($emailSources)->toHaveCount(2)
        ->and($fooSource)->not->toBeNull()
        ->and($barSource)->not->toBeNull()
        ->and($fooLower->fresh()->source_id)->toBe($fooSource->id)
        ->and($fooUpper->fresh()->source_id)->toBe($fooSource->id)
        ->and($barEmail->fresh()->source_id)->toBe($barSource->id)
        ->and(ExtractedEmail::where('source_id', $channel->id)->where('source_type', SourceType::Email)->count())->toBe(0);

    $userAFooSetting = UserSourceSetting::where('user_id', $userA->id)->where('source_id', $fooSource->id)->first();
    $userBFooSetting = UserSourceSetting::where('user_id', $userB->id)->where('source_id', $fooSource->id)->first();
    $userABarSetting = UserSourceSetting::where('user_id', $userA->id)->where('source_id', $barSource->id)->first();
    $userBBarSetting = UserSourceSetting::where('user_id', $userB->id)->where('source_id', $barSource->id)->first();

    expect($userAFooSetting)->not->toBeNull()
        ->and($userAFooSetting->status)->toBe('active')
        ->and($userBFooSetting)->not->toBeNull()
        ->and($userBFooSetting->status)->toBe('disabled')
        ->and($userABarSetting)->not->toBeNull()
        ->and($userABarSetting->status)->toBe('active')
        ->and($userBBarSetting)->toBeNull();
});

it('falls back to the channel name when sender_name is empty', function () {
    $user = User::factory()->create();

    $channel = Source::factory()->create([
        'source_type' => SourceType::Rss,
        'origin' => SourceOrigin::YouTube,
        'source_name' => 'Fallback Brand',
        'slug' => 'fallback-brand-yt-777777',
        'feed_url' => 'https://www.youtube.com/feeds/videos.xml?channel_id=UCFallback777777',
    ]);

    UserSourceSetting::factory()->create([
        'user_id' => $user->id,
        'source_id' => $channel->id,
        'status' => 'active',
    ]);

    $emptySenderEmail = createEmailItem($user, $channel, 'gmail:empty-sender-1', senderName: '');
    $punctuationOnlyEmail = createEmailItem($user, $channel, 'gmail:punct-sender-1', senderName: '!!!');

    runSplitMixedSourcesMigration();

    $emailSource = Source::where('source_type', SourceType::Email)
        ->where('source_name', 'Fallback Brand')
        ->first();

    expect($emailSource)->not->toBeNull()
        ->and(Source::where('source_type', SourceType::Email)->count())->toBe(1)
        ->and($emptySenderEmail->fresh()->source_id)->toBe($emailSource->id)
        ->and($punctuationOnlyEmail->fresh()->source_id)->toBe($emailSource->id)
        ->and(UserSourceSetting::where('user_id', $user->id)->where('source_id', $emailSource->id)->where('custom_name', 'Fallback Brand')->exists())->toBeTrue();
});

it('refuses schema down() when duplicate names exist and restores uniqueness cleanly when none exist', function () {
    $schemaMigration = loadSameNameSchemaMigration();

    $emailSource = Source::factory()->create([
        'source_type' => SourceType::Email,
        'source_name' => 'Shared Name',
        'slug' => 'shared-name-email',
    ]);

    $rssSource = Source::factory()->create([
        'source_type' => SourceType::Rss,
        'source_name' => 'Shared Name',
        'slug' => 'shared-name-rss',
        'feed_url' => 'https://shared-name.example/feed.xml',
    ]);

    // With duplicates present, down() must throw and leave the schema intact.
    expect(fn () => $schemaMigration->down())->toThrow(\RuntimeException::class);

    // Schema is unchanged: another RSS source with the same name still succeeds,
    // while a duplicate email source is still blocked by email_name uniqueness.
    $secondRss = Source::factory()->create([
        'source_type' => SourceType::Rss,
        'source_name' => 'Shared Name',
        'slug' => 'shared-name-rss-2',
        'feed_url' => 'https://shared-name-2.example/feed.xml',
    ]);

    expect($secondRss->exists)->toBeTrue();

    expect(fn () => DB::table('sources')->insert([
        'source_type' => SourceType::Email->value,
        'source_name' => 'Shared Name',
        'slug' => 'shared-name-email-dup',
        'created_at' => now(),
        'updated_at' => now(),
    ]))->toThrow(QueryException::class);

    // Remove duplicates so all source_name values are unique.
    $rssSource->delete();
    $secondRss->delete();

    // Now down() succeeds and restores the old global unique rule on source_name.
    $schemaMigration->down();

    expect(fn () => DB::table('sources')->insert([
        'source_type' => SourceType::Rss->value,
        'source_name' => 'Shared Name',
        'slug' => 'shared-name-rss-blocked',
        'feed_url' => 'https://shared-name-blocked.example/feed.xml',
        'created_at' => now(),
        'updated_at' => now(),
    ]))->toThrow(QueryException::class);

    // Running up() again works cleanly and allows same-named RSS alongside email again.
    $schemaMigration->up();

    $rssAfterReUp = Source::factory()->create([
        'source_type' => SourceType::Rss,
        'source_name' => 'Shared Name',
        'slug' => 'shared-name-rss-after-up',
        'feed_url' => 'https://shared-name-after-up.example/feed.xml',
    ]);

    expect($rssAfterReUp->exists)->toBeTrue()
        ->and(Source::where('source_name', 'Shared Name')->count())->toBe(2);

    expect(fn () => DB::table('sources')->insert([
        'source_type' => SourceType::Email->value,
        'source_name' => 'Shared Name',
        'slug' => 'shared-name-email-dup-after-up',
        'created_at' => now(),
        'updated_at' => now(),
    ]))->toThrow(QueryException::class);
});
