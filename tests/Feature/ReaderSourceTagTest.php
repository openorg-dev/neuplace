<?php

declare(strict_types=1);

use App\Livewire\Sources\ViewerList;
use App\Models\ExtractedEmail;
use App\Models\Source;
use App\Models\User;
use App\Models\UserSourceSetting;
use App\Services\Tagging\TaggingVocabulary;
use App\Services\Viewer\SourcePayloadBuilder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;

uses(RefreshDatabase::class);

beforeEach(function () {
    DB::statement('PRAGMA ignore_check_constraints = 1;');
});

it('returns null from displayTagFor when auto tagging opt-in is disabled', function () {
    $user = User::factory()->create(['preferences' => ['auto_tagging' => false]]);
    $vocabulary = app(TaggingVocabulary::class);

    expect($vocabulary->displayTagFor('design', null, Source::STATUS_SUCCESS, $user))->toBeNull();
});

it('returns Uncategorized from displayTagFor when classified with no tag', function () {
    $user = User::factory()->create(['preferences' => ['auto_tagging' => true]]);
    $vocabulary = app(TaggingVocabulary::class);

    expect($vocabulary->displayTagFor(null, null, Source::STATUS_SUCCESS, $user))->toBe([
        'key' => TaggingVocabulary::UNCATEGORIZED,
        'label' => TaggingVocabulary::UNCATEGORIZED_LABEL,
        'url' => route('topics.viewer', TaggingVocabulary::UNCATEGORIZED),
        'empty' => true,
    ]);
});

it('returns key, label, and url from displayTagFor for a valid tag', function () {
    $user = User::factory()->create(['preferences' => ['auto_tagging' => true]]);
    $vocabulary = app(TaggingVocabulary::class);

    expect($vocabulary->displayTagFor('design', 'publication', Source::STATUS_SUCCESS, $user))->toBe([
        'key' => 'design',
        'label' => config('tagging.topics.design.label'),
        'url' => route('topics.viewer', 'design'),
        'empty' => false,
    ]);
});

it('includes source.tag in SourcePayloadBuilder only when opt-in is enabled', function () {
    $source = Source::factory()->create([
        'topic' => 'design',
        'purpose' => 'publication',
        'status_tagging' => Source::STATUS_SUCCESS,
    ]);

    $optedIn = User::factory()->create(['preferences' => ['auto_tagging' => true]]);
    $this->actingAs($optedIn);
    $payload = SourcePayloadBuilder::build($source->id);

    expect($payload['source']['tag'])->toBe([
        'key' => 'design',
        'label' => config('tagging.topics.design.label'),
        'url' => route('topics.viewer', 'design'),
        'empty' => false,
    ]);

    $optedOut = User::factory()->create(['preferences' => ['auto_tagging' => false]]);
    $this->actingAs($optedOut);
    $payloadOut = SourcePayloadBuilder::build($source->id);

    expect($payloadOut['source']['tag'])->toBeNull();
});

it('includes source.tag in ViewerList push payload according to opt-in', function () {
    $source = Source::factory()->create([
        'topic' => 'design',
        'purpose' => 'publication',
        'status_tagging' => Source::STATUS_SUCCESS,
    ]);

    $optedIn = User::factory()->create(['preferences' => ['auto_tagging' => true]]);
    UserSourceSetting::create([
        'user_id' => $optedIn->id,
        'source_id' => $source->id,
        'status' => 'active',
    ]);
    $emailIn = ExtractedEmail::factory()->create([
        'user_id' => $optedIn->id,
        'source_id' => $source->id,
    ]);

    $this->actingAs($optedIn);
    Livewire::test(ViewerList::class, ['sourceId' => $source->id])
        ->call('selectListItem', $emailIn->id)
        ->assertDispatched('ui.stack.push', function (string $event, array $params): bool {
            $tag = $params[0]['source']['tag'] ?? null;

            return ($tag['key'] ?? null) === 'design'
                && ($tag['label'] ?? null) === config('tagging.topics.design.label')
                && ($tag['url'] ?? null) === route('topics.viewer', 'design');
        });

    $optedOut = User::factory()->create(['preferences' => ['auto_tagging' => false]]);
    UserSourceSetting::create([
        'user_id' => $optedOut->id,
        'source_id' => $source->id,
        'status' => 'active',
    ]);
    $emailOut = ExtractedEmail::factory()->create([
        'user_id' => $optedOut->id,
        'source_id' => $source->id,
    ]);

    $this->actingAs($optedOut);
    Livewire::test(ViewerList::class, ['sourceId' => $source->id])
        ->call('selectListItem', $emailOut->id)
        ->assertDispatched('ui.stack.push', function (string $event, array $params): bool {
            return array_key_exists('tag', $params[0]['source'])
                && $params[0]['source']['tag'] === null;
        });
});
