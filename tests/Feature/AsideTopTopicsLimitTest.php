<?php

declare(strict_types=1);

use App\Livewire\Topics\Active;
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
    $this->travelTo(now()->setTime(12, 0));
});

it('shows at most 5 topics in the Top topics aside widget', function () {
    $user = User::factory()->create(['preferences' => ['auto_tagging' => true]]);
    $this->actingAs($user);

    $topicsByRank = [
        'design' => 6,
        'music' => 5,
        'sports' => 4,
        'travel' => 3,
        'science' => 2,
        'history' => 1,
    ];

    foreach ($topicsByRank as $topic => $sourceCount) {
        for ($i = 0; $i < $sourceCount; $i++) {
            $source = Source::factory()->create([
                'topic' => $topic,
                'purpose' => null,
                'status_tagging' => Source::STATUS_SUCCESS,
            ]);

            UserSourceSetting::create([
                'user_id' => $user->id,
                'source_id' => $source->id,
                'status' => 'active',
            ]);

            ExtractedEmail::factory()->create([
                'user_id' => $user->id,
                'source_id' => $source->id,
                'sent_at' => now()->subDay(),
                'read_at' => null,
            ]);
        }
    }

    Livewire::test(Active::class)
        ->assertSeeInOrder(['Design', 'Music', 'Sports', 'Travel', 'Science'])
        ->assertDontSee('History');
});
