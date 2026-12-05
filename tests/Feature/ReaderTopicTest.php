<?php

declare(strict_types=1);

use App\Livewire\Sources\ReaderTopic;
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
});

function topicReaderSource(User $user, ?string $topic, string $name, string $statusTagging = Source::STATUS_SUCCESS): Source
{
    $source = Source::factory()->create([
        'source_name' => $name,
        'topic' => $topic,
        'purpose' => 'publication',
        'status_tagging' => $statusTagging,
    ]);

    UserSourceSetting::create([
        'user_id' => $user->id,
        'source_id' => $source->id,
        'status' => 'active',
    ]);

    return $source;
}

it('hides More in topic in the fragment when auto tagging opt-in is disabled', function () {
    $user = User::factory()->create(['preferences' => ['auto_tagging' => false]]);
    $this->actingAs($user);

    $current = topicReaderSource($user, 'design', 'Current Design');
    $other = topicReaderSource($user, 'design', 'Other Design');

    $currentEmail = ExtractedEmail::factory()->create([
        'user_id' => $user->id,
        'source_id' => $current->id,
        'subject' => 'Current Article',
    ]);
    ExtractedEmail::factory()->create([
        'user_id' => $user->id,
        'source_id' => $other->id,
        'subject' => 'Other Design Article',
    ]);

    $this->get(route('viewer.sources.latest', ['source' => $current, 'current_id' => $currentEmail->id, 'fragment' => 1]))
        ->assertOk()
        ->assertDontSee('More in');
});

it('shows other sources updates under the same topic and excludes the current source', function () {
    $user = User::factory()->create(['preferences' => ['auto_tagging' => true]]);
    $this->actingAs($user);

    $current = topicReaderSource($user, 'design', 'Current Design');
    $other = topicReaderSource($user, 'design', 'Other Design');
    $unrelated = topicReaderSource($user, 'finance', 'Finance Daily');

    $currentEmail = ExtractedEmail::factory()->create([
        'user_id' => $user->id,
        'source_id' => $current->id,
        'subject' => 'Current Source Update',
    ]);
    ExtractedEmail::factory()->create([
        'user_id' => $user->id,
        'source_id' => $other->id,
        'subject' => 'Peer Design Update',
    ]);
    ExtractedEmail::factory()->create([
        'user_id' => $user->id,
        'source_id' => $unrelated->id,
        'subject' => 'Unrelated Finance Update',
    ]);

    Livewire::test(ReaderTopic::class, [
        'sourceId' => $current->id,
        'currentUpdateId' => $currentEmail->id,
    ])
        ->assertSee('More in '.config('tagging.topics.design.label'))
        ->assertSee('Peer Design Update')
        ->assertDontSee('Current Source Update')
        ->assertDontSee('Unrelated Finance Update');
});

it('renders nothing for uncategorized or untagged sources', function () {
    $user = User::factory()->create(['preferences' => ['auto_tagging' => true]]);
    $this->actingAs($user);

    $untagged = topicReaderSource($user, null, 'Untagged Source');
    $peer = topicReaderSource($user, null, 'Other Untagged');

    ExtractedEmail::factory()->create(['user_id' => $user->id, 'source_id' => $peer->id]);

    Livewire::test(ReaderTopic::class, ['sourceId' => $untagged->id])
        ->assertDontSee('More in');
});

it('dispatches ui.stack.push with the row own source id on selectListItem', function () {
    $user = User::factory()->create(['preferences' => ['auto_tagging' => true]]);
    $this->actingAs($user);

    $current = topicReaderSource($user, 'design', 'Current Design');
    $other = topicReaderSource($user, 'design', 'Other Design');

    $currentEmail = ExtractedEmail::factory()->create([
        'user_id' => $user->id,
        'source_id' => $current->id,
    ]);
    $targetEmail = ExtractedEmail::factory()->create([
        'user_id' => $user->id,
        'source_id' => $other->id,
        'subject' => 'Peer Story',
    ]);

    Livewire::test(ReaderTopic::class, [
        'sourceId' => $current->id,
        'currentUpdateId' => $currentEmail->id,
    ])
        ->call('selectListItem', $targetEmail->id, 'topic')
        ->assertDispatched('ui.stack.push', function (string $event, array $params) use ($other, $targetEmail): bool {
            $payload = $params[0] ?? [];

            return ($payload['type'] ?? null) === 'iframe'
                && ($payload['id'] ?? null) === $targetEmail->id
                && ($payload['context'] ?? null) === 'topics'
                && ($payload['source']['id'] ?? null) === $other->id
                && ($payload['sourceId'] ?? null) === $other->id;
        });
});

it('renders nothing when the user cannot view the source', function () {
    $user = User::factory()->create(['preferences' => ['auto_tagging' => true]]);
    $this->actingAs($user);

    $strangerSource = Source::factory()->create([
        'topic' => 'design',
        'status_tagging' => Source::STATUS_SUCCESS,
    ]);
    ExtractedEmail::factory()->create([
        'user_id' => User::factory()->create()->id,
        'source_id' => $strangerSource->id,
    ]);

    Livewire::test(ReaderTopic::class, ['sourceId' => $strangerSource->id])
        ->assertDontSee('More in');
});
