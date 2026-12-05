<?php

use App\Models\ExtractedEmail;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->cleaner = User::factory()->create(['preferences' => ['clean_subjects' => true]]);
    $this->keeper = User::factory()->create(['preferences' => ['clean_subjects' => false]]);

    $this->cleanerEmail = ExtractedEmail::factory()->create(['user_id' => $this->cleaner->id, 'subject' => '🌦️ Tera Holding\'e operasyon']);
    $this->keeperEmail = ExtractedEmail::factory()->create(['user_id' => $this->keeper->id, 'subject' => '🌦️ Tera Holding\'e operasyon']);
});

it('cleans existing subjects only for users with clean subjects enabled', function () {
    $this->artisan('updates:clean-subjects')->assertSuccessful();

    expect($this->cleanerEmail->fresh()->subject)->toBe("Tera Holding'e operasyon")
        ->and($this->keeperEmail->fresh()->subject)->toBe("🌦️ Tera Holding'e operasyon")
        ->and($this->cleanerEmail->fresh()->body)->toBe($this->cleanerEmail->body);
});

it('changes nothing on a dry run', function () {
    $this->artisan('updates:clean-subjects --dry-run')
        ->expectsOutputToContain('Would update subjects: 1')
        ->assertSuccessful();

    expect($this->cleanerEmail->fresh()->subject)->toBe("🌦️ Tera Holding'e operasyon");
});
