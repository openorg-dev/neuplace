<?php

use App\Livewire\Sources\SourceSpotlight;
use App\Models\ExtractedEmail;
use App\Models\Source;
use App\Models\User;
use App\Models\UserSourceSetting;

it('orders sources by the last email of this user and leaves out other users and deleted emails', function () {
    $user = User::factory()->create();
    $other = User::factory()->create();
    [$older, $newer, $empty] = Source::factory()->count(3)->create()->all();

    foreach ([$older, $newer, $empty] as $source) {
        UserSourceSetting::factory()->create(['user_id' => $user->id, 'source_id' => $source->id]);
    }

    $mail = fn (Source $source, User $owner, string $sentAt) => ExtractedEmail::factory()->create([
        'source_id' => $source->id, 'user_id' => $owner->id, 'sent_at' => $sentAt,
    ]);
    $mail($older, $user, '2026-01-01 10:00:00');
    $mail($older, $user, '2026-01-03 10:00:00');
    $mail($older, $other, '2026-02-01 10:00:00');
    $mail($older, $user, '2026-03-01 10:00:00')->delete();
    $mail($newer, $user, '2026-01-05 10:00:00');

    $sources = Source::query()->forUser($user->id)->orderByLastEmailSent($user->id)->get();

    expect($sources->pluck('id')->all())->toBe([$newer->id, $older->id, $empty->id])
        ->and($sources->map(fn (Source $source) => $source->last_email_sent ? (string) $source->last_email_sent : null)->all())
        ->toBe(['2026-01-05 10:00:00', '2026-01-03 10:00:00', null]);
});

it('does not load the source spotlight on the Sources page', function () {
    $this->actingAs(User::factory()->create())
        ->get('/viewer/sources')
        ->assertOk()
        ->assertDontSeeLivewire(SourceSpotlight::class);
});
