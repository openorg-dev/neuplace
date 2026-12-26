<?php

declare(strict_types=1);

use App\Domain\Updates\DTO\UpdateDTO;
use App\Livewire\GlobalSearch;
use App\Livewire\UserUpdates;
use App\Models\ExtractedEmail;
use App\Models\Source;
use App\Models\User;
use App\Models\UserSourceSetting;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;

uses(RefreshDatabase::class);

beforeEach(function () {
    DB::statement('PRAGMA ignore_check_constraints = 1;');

    $this->user = User::factory()->create();
    $this->actingAs($this->user);
});

it('extracts 11-char youtube video ids in UpdateDTO toArray and toLeanArray and rejects invalid urls', function () {
    $validId = 'dQw4w9WgXcQ';

    $validUrls = [
        "https://www.youtube.com/watch?v={$validId}",
        "https://youtu.be/{$validId}?si=abc",
        "https://youtube.com/shorts/{$validId}",
        "https://www.youtube.com/embed/{$validId}",
        "https://m.youtube.com/live/{$validId}",
    ];

    foreach ($validUrls as $url) {
        expect(UpdateDTO::extractYoutubeVideoId($url))->toBe($validId);
    }

    $invalidUrls = [
        null,
        '',
        "https://example.com/watch?v={$validId}",
        'https://youtu.be/tooShort',
        'https://www.youtube.com/watch?v=tooLong12345',
        'https://www.youtube.com/watch?v=bad!chars!!',
        'https://www.youtube.com/channel/UC12345678901',
    ];

    foreach ($invalidUrls as $url) {
        expect(UpdateDTO::extractYoutubeVideoId($url))->toBeNull();
    }

    $source = Source::factory()->create();
    $email = ExtractedEmail::factory()->create([
        'user_id' => $this->user->id,
        'source_id' => $source->id,
        'original_url' => "https://www.youtube.com/watch?v={$validId}",
    ]);
    $email->setRelation('source', $source);

    $dto = UpdateDTO::fromModel($email);

    expect($dto->toArray()['youtube_video_id'])->toBe($validId)
        ->and($dto->toLeanArray()['youtube_video_id'])->toBe($validId);
});

it('marks an update as read via markPlayed without opening it and ignores other users updates', function () {
    $source = Source::factory()->create();
    UserSourceSetting::create([
        'user_id' => $this->user->id,
        'source_id' => $source->id,
        'status' => 'active',
    ]);

    $ownEmail = ExtractedEmail::factory()->create([
        'user_id' => $this->user->id,
        'source_id' => $source->id,
        'read_at' => null,
        'engaged_at' => null,
        'sent_at' => now()->subHour(),
    ]);

    $otherUser = User::factory()->create();
    $otherEmail = ExtractedEmail::factory()->create([
        'user_id' => $otherUser->id,
        'source_id' => $source->id,
        'read_at' => null,
        'engaged_at' => null,
        'sent_at' => now()->subHour(),
    ]);

    $component = Livewire::test(UserUpdates::class)
        ->call('loadFeeds')
        ->call('markPlayed', $ownEmail->id)
        ->assertNotDispatched('ui.stack.push')
        ->assertDispatched('business.update.status.changed');

    expect($ownEmail->fresh()->read_at)->not->toBeNull()
        ->and($ownEmail->fresh()->engaged_at)->not->toBeNull();

    $component->call('markPlayed', $otherEmail->id);

    expect($otherEmail->fresh()->read_at)->toBeNull()
        ->and($otherEmail->fresh()->engaged_at)->toBeNull();
});

it('renders the Play button only on YouTube rows', function () {
    $source = Source::factory()->create();

    $ytEmail = ExtractedEmail::factory()->create([
        'user_id' => $this->user->id,
        'source_id' => $source->id,
        'subject' => 'YouTube Video Update',
        'original_url' => 'https://www.youtube.com/watch?v=dQw4w9WgXcQ',
    ]);
    $ytEmail->setRelation('source', $source);
    $ytDto = UpdateDTO::fromModel($ytEmail)->toArray();

    $plainEmail = ExtractedEmail::factory()->create([
        'user_id' => $this->user->id,
        'source_id' => $source->id,
        'subject' => 'Newsletter Update',
        'original_url' => 'https://example.com/post',
    ]);
    $plainEmail->setRelation('source', $source);
    $plainDto = UpdateDTO::fromModel($plainEmail)->toArray();

    $this->blade('@include("livewire.updates.list.item", ["update" => $update, "timestampField" => "sent_at"])', ['update' => $ytDto])
        ->assertSee('aria-label="Watch"', escape: false)
        ->assertSee('$wire.markPlayed', escape: false);

    $this->blade('@include("livewire.updates.list.item", ["update" => $update, "timestampField" => "sent_at"])', ['update' => $plainDto])
        ->assertDontSee('aria-label="Watch"', escape: false)
        ->assertDontSee('$wire.markPlayed', escape: false);

    $this->blade('@include("livewire.updates.list.item", ["update" => $update, "timestampField" => "sent_at", "showPlay" => false])', ['update' => $ytDto])
        ->assertDontSee('aria-label="Watch"', escape: false)
        ->assertDontSee('$wire.markPlayed', escape: false);
});

it('does not render the Play button in global-search even for YouTube updates', function () {
    $source = Source::factory()->create();
    $ytEmail = ExtractedEmail::factory()->create([
        'user_id' => $this->user->id,
        'source_id' => $source->id,
        'subject' => 'Searchable YouTube Video',
        'original_url' => 'https://www.youtube.com/watch?v=dQw4w9WgXcQ',
    ]);
    $ytEmail->setRelation('source', $source);
    $ytDto = UpdateDTO::fromModel($ytEmail)->toArray();

    Livewire::test(GlobalSearch::class)
        ->set('query', 'YouTube')
        ->set('totalUpdatesCount', 1)
        ->set('updates', [$ytDto])
        ->assertSee('Searchable YouTube Video')
        ->assertDontSee('aria-label="Watch"', escape: false)
        ->assertDontSee('$wire.markPlayed', escape: false);
});
