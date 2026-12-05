<?php

declare(strict_types=1);

use App\Livewire\Sources\Modals\Edit;
use App\Models\Source;
use App\Models\User;
use App\Models\UserSourceSetting;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->user = User::factory()->create(['preferences' => ['auto_tagging' => true]]);
    $this->actingAs($this->user);
});

function sourceInEditPanel(User $user, ?string $topic, ?string $purpose): Source
{
    $source = Source::factory()->create([
        'topic' => $topic,
        'purpose' => $purpose,
        'status_tagging' => Source::STATUS_SUCCESS,
    ]);

    UserSourceSetting::create([
        'user_id' => $user->id,
        'source_id' => $source->id,
        'status' => 'active',
    ]);

    return $source;
}

/*
 * Purpose is shown here because it stands alone in the edit panel, whereas it is
 * hidden in lists and headers to avoid confusion beside clickable topic pills.
 */
it('shows both the topic and the kind in the edit panel', function () {
    $source = sourceInEditPanel($this->user, 'design', 'publication');

    Livewire::test(Edit::class, ['source' => $source])
        ->assertSee(config('tagging.topics.design.label'))
        ->assertSee(config('tagging.purposes.publication.label'));
});

/*
 * Clicking the topic pill opens the topics layer above Edit.
 */
it('shows the topic as the same clickable pill as the source page', function () {
    $source = sourceInEditPanel($this->user, 'design', 'publication');

    Livewire::test(Edit::class, ['source' => $source])
        ->assertSee("context: 'topics'", escape: false);
});

it('says nothing when the source has neither', function () {
    $source = sourceInEditPanel($this->user, null, null);

    Livewire::test(Edit::class, ['source' => $source])
        ->assertOk()
        ->assertDontSee('How this source is described');
});
