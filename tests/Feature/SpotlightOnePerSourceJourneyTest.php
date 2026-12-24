<?php

declare(strict_types=1);

use App\Domain\Feed\FeedContext;
use App\Domain\Feed\FeedSnapshotService;
use App\Domain\Feed\Spotlight\SpotlightSection;
use App\Domain\Updates\UpdateScorer;
use App\Enums\SourceType;
use App\Models\ExtractedEmail;
use App\Models\Source;
use App\Models\User;
use App\Models\UserSourceSetting;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Once;

beforeEach(function (): void {
    Cache::flush();
    Once::flush();

    $scorer = Mockery::mock(UpdateScorer::class);
    $scorer->shouldReceive('score')->andReturn([
        'ranking' => 92,
        'label' => 92,
        'has_spike' => false,
        'source_age_hours' => 240,
    ]);
    app()->instance(UpdateScorer::class, $scorer);
});

function spotlightJourneySource(User $user, string $name): Source
{
    $source = Source::factory()->create([
        'source_name' => $name,
        'source_type' => SourceType::Email,
        'created_at' => now()->subDays(20),
    ]);
    UserSourceSetting::factory()->create([
        'user_id' => $user->id,
        'source_id' => $source->id,
        'status' => 'active',
        'created_at' => now()->subDays(20),
    ]);

    return $source;
}

function spotlightJourneyEmail(User $user, Source $source, string $subject, int $daysAgo): ExtractedEmail
{
    return ExtractedEmail::factory()->create([
        'user_id' => $user->id,
        'source_id' => $source->id,
        'subject' => $subject,
        'sent_at' => now()->subDays($daysAgo),
        'read_at' => null,
    ]);
}

/**
 * Every email id the view shows, including members of burst units.
 *
 * @param  array<string, mixed>  $view
 * @return list<int>
 */
function spotlightJourneyShownIds(array $view): array
{
    $ids = [];
    foreach ($view['cards'] as $card) {
        if (($card['type'] ?? '') === 'burst') {
            foreach ($card['items'] as $item) {
                $ids[] = (int) $item['id'];
            }
        } else {
            $ids[] = (int) $card['id'];
        }
    }

    sort($ids);

    return $ids;
}

it('shows one pick per source and lets the next one in only after the first is read', function (): void {
    $user = User::factory()->create(['created_at' => now()->subDays(60)]);
    $this->actingAs($user);

    $alpha = spotlightJourneySource($user, 'Alpha Weekly');
    $beta = spotlightJourneySource($user, 'Beta Daily');

    $alphaNew = spotlightJourneyEmail($user, $alpha, 'Alpha newer', 3);
    $alphaOld = spotlightJourneyEmail($user, $alpha, 'Alpha older', 5);
    $betaOnly = spotlightJourneyEmail($user, $beta, 'Beta only', 4);

    $service = app(FeedSnapshotService::class);
    $section = app(SpotlightSection::class);
    $context = new FeedContext(unreadCount: 60);

    // Step 1: two candidates from the same source -> only one is shown; the other source still appears.
    $view = $service->enter($user, $section, $context);
    $shown = spotlightJourneyShownIds($view);

    expect($shown)->toHaveCount(2)
        ->and($shown)->toContain($betaOnly->id)
        ->and(count(array_intersect($shown, [$alphaNew->id, $alphaOld->id])))->toBe(1);

    $alphaPick = in_array($alphaNew->id, $shown, true) ? $alphaNew : $alphaOld;
    $alphaOther = $alphaPick->is($alphaNew) ? $alphaOld : $alphaNew;

    // Step 2: re-enter without reading anything -> the list is stable, still one per source.
    $again = spotlightJourneyShownIds($service->enter($user, $section, $context));
    expect($again)->toBe($shown)->and($again)->not->toContain($alphaOther->id);

    // Step 3: a plain render (no mutation) does not smuggle the second email in either.
    $viewOnly = spotlightJourneyShownIds($service->view($user, $section, $context));
    expect($viewOnly)->not->toContain($alphaOther->id);

    // Step 4: read the shown Alpha pick, then enter again (page entry drops settled cards).
    $alphaPick->forceFill(['read_at' => now()])->save();
    $afterRead = spotlightJourneyShownIds($service->enter($user, $section, $context));

    // Entering drops the settled card but never pulls a replacement in by itself.
    expect($afterRead)->not->toContain($alphaPick->id)
        ->and($afterRead)->not->toContain($alphaOther->id)
        ->and($afterRead)->toBe([$betaOnly->id]);

    // Step 5: a poll right after does not pull the source's other email in behind the user's back.
    $service->refresh($user, $section, $context);
    expect(spotlightJourneyShownIds($service->view($user, $section, $context)))->toBe([$betaOnly->id]);

    // Step 6: the snapshot expires; the next build may pick the source's other email, but only that one.
    Cache::flush();
    $rebuilt = spotlightJourneyShownIds($service->enter($user, $section, $context));
    expect($rebuilt)->toContain($alphaOther->id)
        ->and($rebuilt)->toContain($betaOnly->id)
        ->and($rebuilt)->not->toContain($alphaPick->id)
        ->and($rebuilt)->toHaveCount(2);
});

it('keeps the second email of a source out of the pool while the first is merely refreshed', function (): void {
    $user = User::factory()->create(['created_at' => now()->subDays(60)]);
    $this->actingAs($user);

    $gamma = spotlightJourneySource($user, 'Gamma');
    $delta = spotlightJourneySource($user, 'Delta');

    $gammaOne = spotlightJourneyEmail($user, $gamma, 'Gamma one', 3);
    $gammaTwo = spotlightJourneyEmail($user, $gamma, 'Gamma two', 6);
    $deltaOne = spotlightJourneyEmail($user, $delta, 'Delta one', 4);
    $deltaTwo = spotlightJourneyEmail($user, $delta, 'Delta two', 7);

    $service = app(FeedSnapshotService::class);
    $section = app(SpotlightSection::class);
    $context = new FeedContext(unreadCount: 60);

    $first = spotlightJourneyShownIds($service->enter($user, $section, $context));
    expect($first)->toHaveCount(2);

    // Candidates themselves honour the diversity rule (one ref per source).
    $candidateSources = collect($section->candidates($user))->map(fn ($ref) => $ref->meta['source_id']);
    expect($candidateSources->all())->toBe($candidateSources->unique()->values()->all());

    // A refresh (background sync) must not add a second email from a source already on screen.
    $service->refresh($user, $section, $context);
    $afterRefresh = spotlightJourneyShownIds($service->view($user, $section, $context));

    foreach ([[$gammaOne, $gammaTwo], [$deltaOne, $deltaTwo]] as $pair) {
        expect(count(array_intersect($afterRefresh, collect($pair)->pluck('id')->all())))->toBeLessThanOrEqual(1);
    }

    // Swap lets pending in; it still never produces two cards for one source.
    $swapped = spotlightJourneyShownIds($service->swap($user, $section, $context));
    foreach ([[$gammaOne, $gammaTwo], [$deltaOne, $deltaTwo]] as $pair) {
        expect(count(array_intersect($swapped, collect($pair)->pluck('id')->all())))->toBeLessThanOrEqual(1);
    }
});

it('keeps a read-through Spotlight caught up and a dismissed card hidden until the snapshot expires', function (): void {
    $user = User::factory()->create(['created_at' => now()->subDays(30)]);
    $alpha = spotlightJourneySource($user, 'Alpha');
    $beta = spotlightJourneySource($user, 'Beta');
    spotlightJourneyEmail($user, $alpha, 'Alpha one', 1);
    spotlightJourneyEmail($user, $beta, 'Beta one', 1);

    $service = app(FeedSnapshotService::class);
    $section = app(SpotlightSection::class);
    $context = new FeedContext(unreadCount: 60);

    // 1. Two cards, one per source.
    $first = spotlightJourneyShownIds($service->enter($user, $section, $context));
    expect($first)->toHaveCount(2);

    // 2. Dismiss one card: it leaves the list.
    [$dismissed, $other] = $first;
    $service->hide($user, $section, (string) $dismissed);
    expect(spotlightJourneyShownIds($service->enter($user, $section, $context)))->toBe([$other]);

    // 3. Read the other: the list is caught up, and the dismissed card does not come back.
    ExtractedEmail::whereKey($other)->update(['read_at' => now()]);
    $caughtUp = $service->enter($user, $section, $context);
    expect($caughtUp['cards'])->toBe([])
        ->and($caughtUp['caught_up'])->toBeTrue();

    // 4. Entering again changes nothing.
    expect($service->enter($user, $section, $context)['cards'])->toBe([]);

    // 5. Once the snapshot expires, the list is built again.
    $this->travel(config('feed.snapshot_ttl_hours', 6) * 60 + 1)->minutes();
    expect(spotlightJourneyShownIds($service->enter($user, $section, $context)))->toBe([$dismissed]);
});
