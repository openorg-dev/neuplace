<?php

declare(strict_types=1);

namespace Tests\Unit\Recon;

use App\Models\ExtractedEmail;
use App\Models\Source;
use App\Models\User;
use App\Models\UserSourceSetting;
use App\Recon\DTO\ReconContext;
use App\Recon\DTO\ReconResult;
use App\Recon\ReconEngine;
use App\Services\RelatedSourcesService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class RelatedSourcesModuleTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        // Allow 'disabled' status on SQLite where the MySQL-only enum extension is not applied.
        DB::statement('PRAGMA ignore_check_constraints = 1;');
    }

    private function follower(bool $optedIn = true): User
    {
        return User::factory()->create(['preferences' => ['auto_tagging' => $optedIn]]);
    }

    private function followed(User $user, array $attributes = [], string $status = 'active'): Source
    {
        $source = Source::factory()->create($attributes);

        UserSourceSetting::create([
            'user_id' => $user->id,
            'source_id' => $source->id,
            'status' => $status,
        ]);

        return $source;
    }

    private function updateFrom(User $user, Source $source, string $subject = 'An update'): ExtractedEmail
    {
        return ExtractedEmail::factory()->create([
            'user_id' => $user->id,
            'source_id' => $source->id,
            'subject' => $subject,
            'sent_at' => now()->subHour(),
        ]);
    }

    private function runFor(User $user, ?int $sourceId): ReconResult
    {
        return app(ReconEngine::class)->runModule(
            'related-sources',
            $user,
            new ReconContext(user: $user, focusSourceId: $sourceId),
        );
    }

    #[Test]
    public function it_returns_updates_from_the_users_other_sources_on_the_same_topic()
    {
        $user = $this->follower();
        $source = $this->followed($user, ['topic' => 'design', 'status_tagging' => Source::STATUS_SUCCESS]);
        $neighbour = $this->followed($user, ['topic' => 'design', 'status_tagging' => Source::STATUS_SUCCESS]);
        $wanted = $this->updateFrom($user, $neighbour, 'Designing for attention');

        $elsewhere = $this->followed($user, ['topic' => 'gaming', 'status_tagging' => Source::STATUS_SUCCESS]);
        $this->updateFrom($user, $elsewhere, 'From another topic');

        $result = $this->runFor($user, $source->id);

        $this->assertInstanceOf(ReconResult::class, $result);
        $this->assertSame(RelatedSourcesService::REASON_OK, $result->meta['reason']);
        $this->assertCount(1, $result->signals);
        $this->assertSame($wanted->id, $result->signals[0]['id']);
        $this->assertSame('Designing for attention', $result->signals[0]['subject']);
    }

    /**
     * Caps each related source to one row so the noisiest source does not fill the entire list.
     */
    #[Test]
    public function it_gives_each_related_source_one_row_rather_than_letting_the_loudest_fill_the_list()
    {
        $user = $this->follower();
        $source = $this->followed($user, ['topic' => 'design', 'status_tagging' => Source::STATUS_SUCCESS]);

        $loud = $this->followed($user, ['topic' => 'design', 'status_tagging' => Source::STATUS_SUCCESS]);
        $quiet = $this->followed($user, ['topic' => 'design', 'status_tagging' => Source::STATUS_SUCCESS]);

        // All three updates from the noisy source are newer than the quiet one's.
        foreach ([1, 2, 3] as $minutesAgo) {
            ExtractedEmail::factory()->create([
                'user_id' => $user->id,
                'source_id' => $loud->id,
                'subject' => "Gurultulu {$minutesAgo}",
                'sent_at' => now()->subMinutes($minutesAgo),
            ]);
        }

        ExtractedEmail::factory()->create([
            'user_id' => $user->id,
            'source_id' => $quiet->id,
            'subject' => 'Sessiz',
            'sent_at' => now()->subDay(),
        ]);

        $signals = $this->runFor($user, $source->id)->signals;

        $this->assertCount(2, $signals);
        $this->assertSame(
            [$loud->id, $quiet->id],
            array_column(array_column($signals, 'source'), 'id'),
        );
        $this->assertSame('Gurultulu 1', $signals[0]['subject']);
    }

    #[Test]
    public function it_says_nothing_is_new_when_the_related_sources_have_sent_nothing()
    {
        $user = $this->follower();
        $source = $this->followed($user, ['topic' => 'design', 'status_tagging' => Source::STATUS_SUCCESS]);
        $this->followed($user, ['topic' => 'design', 'status_tagging' => Source::STATUS_SUCCESS]);

        $this->assertSame(
            RelatedSourcesService::REASON_NO_UPDATES,
            $this->runFor($user, $source->id)->meta['reason'],
        );
    }

    #[Test]
    public function it_never_offers_a_source_the_user_does_not_follow()
    {
        $user = $this->follower();
        $source = $this->followed($user, ['topic' => 'design', 'status_tagging' => Source::STATUS_SUCCESS]);
        Source::factory()->create(['topic' => 'design', 'status_tagging' => Source::STATUS_SUCCESS]);

        $result = $this->runFor($user, $source->id);

        $this->assertSame(RelatedSourcesService::REASON_NO_NEIGHBOURS, $result->meta['reason']);
        $this->assertSame([], $result->signals);
    }

    #[Test]
    public function it_leaves_out_a_source_the_user_has_disabled()
    {
        $user = $this->follower();
        $source = $this->followed($user, ['topic' => 'design', 'status_tagging' => Source::STATUS_SUCCESS]);
        $this->followed($user, ['topic' => 'design', 'status_tagging' => Source::STATUS_SUCCESS], status: 'disabled');

        $result = $this->runFor($user, $source->id);

        $this->assertSame(RelatedSourcesService::REASON_NO_NEIGHBOURS, $result->meta['reason']);
    }

    #[Test]
    public function it_says_the_feature_is_off_rather_than_that_it_found_nothing()
    {
        $user = $this->follower(optedIn: false);
        $source = $this->followed($user, ['topic' => null, 'status_tagging' => Source::STATUS_PENDING]);

        $this->assertSame(
            RelatedSourcesService::REASON_FEATURE_OFF,
            $this->runFor($user, $source->id)->meta['reason'],
        );
    }

    #[Test]
    public function it_distinguishes_still_working_from_nothing_to_say()
    {
        $user = $this->follower();

        $pending = $this->followed($user, ['topic' => null, 'status_tagging' => Source::STATUS_PENDING]);
        $this->assertSame(
            RelatedSourcesService::REASON_PENDING,
            $this->runFor($user, $pending->id)->meta['reason'],
        );

        // Classification ran and intentionally left topic blank (e.g., broad sources); not an error.
        $manyTopics = $this->followed($user, ['topic' => null, 'status_tagging' => Source::STATUS_SUCCESS]);
        $this->assertSame(
            RelatedSourcesService::REASON_NO_TOPIC,
            $this->runFor($user, $manyTopics->id)->meta['reason'],
        );
    }

    #[Test]
    public function it_produces_nothing_when_no_source_is_in_focus()
    {
        $user = $this->follower();

        $result = $this->runFor($user, null);

        $this->assertSame([], $result->signals);
        $this->assertSame('no_focus_source', $result->meta['reason']);
    }

    #[Test]
    public function it_is_skipped_when_disabled()
    {
        config(['recon.modules.related-sources.enabled' => false]);
        $user = $this->follower();

        $results = app(ReconEngine::class)->run($user, new ReconContext(user: $user, focusSourceId: 1));

        $this->assertArrayNotHasKey('related-sources', $results);
    }

    #[Test]
    public function it_does_not_throw_when_the_service_fails()
    {
        $user = $this->follower();

        $this->mock(RelatedSourcesService::class, function ($mock) {
            $mock->shouldReceive('updatesFromRelatedSources')->andThrow(new \RuntimeException('database down'));
        });

        $result = $this->runFor($user, 1);

        $this->assertSame([], $result->signals);
        $this->assertSame('error', $result->meta['reason']);
    }
}
