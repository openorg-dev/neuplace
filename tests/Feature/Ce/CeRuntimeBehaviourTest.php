<?php

use App\Jobs\BackfillSourceClassificationJob;
use App\Jobs\ClassifySourceJob;
use App\Livewire\Settings\SourceSettings;
use App\Models\ExtractedEmail;
use App\Models\Source;
use App\Models\User;
use App\Models\UserSourceSetting;
use App\Services\Ai\AiSettings;
use App\Services\Tagging\SourceClassificationDispatcher;
use App\Support\EmailRenderUrl;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Bus;
use Livewire\Livewire;

uses(RefreshDatabase::class);

it('hides billing subscription section and nav item in CE mode', function () {
    $user = User::factory()->create();
    allowCeUser($user);

    $navGroups = require resource_path('views/settings/partials/_nav-groups.php');
    $navIds = collect($navGroups)->flatMap(fn ($group) => collect($group['items'])->pluck('id'))->all();

    expect($navIds)->toContain('profile')
        ->and($navIds)->not->toContain('billing')
        ->and($navIds)->not->toContain('subscription-billing');

    $html = $this->actingAs($user)->get(route('settings.viewer'))->assertOk()->getContent();
    expect($html)->not->toContain('id="subscription-billing"');
});

it('dispatches zero classification jobs and guards SourceSettings when GEMINI_API_KEY is empty', function () {
    Bus::fake([ClassifySourceJob::class, BackfillSourceClassificationJob::class]);
    config(['prism.providers.gemini.api_key' => '']);

    $user = User::factory()->create(['preferences' => ['auto_tagging' => true]]);
    allowCeUser($user);
    $source = Source::factory()->create([
        'status_meta' => Source::STATUS_SUCCESS,
        'status_tagging' => Source::STATUS_PENDING,
        'description' => 'Sample newsletter description',
        'topic' => null,
    ]);
    UserSourceSetting::create(['user_id' => $user->id, 'source_id' => $source->id, 'status' => 'active']);

    expect(SourceClassificationDispatcher::isConfigured())->toBeFalse()
        ->and(SourceClassificationDispatcher::dispatchFor($source, $user->id))->toBeFalse()
        ->and(SourceClassificationDispatcher::dispatchForNewDescription($source, $user->id))->toBeFalse();

    (new BackfillSourceClassificationJob($user->id))->handle(app(AiSettings::class));
    $this->artisan('tagging:reclassify', ['--user' => $user->id])->assertSuccessful();

    Bus::assertNotDispatched(ClassifySourceJob::class);

    $this->actingAs($user);
    Livewire::test(SourceSettings::class)
        ->assertDontSee('GEMINI_API_KEY')
        ->assertSee('Settings')
        ->assertSet('auto_tagging', true)
        ->call('openAutoTaggingModal')
        ->assertSet('showAutoTaggingModal', false)
        ->assertSet('auto_tagging', true);

    // Mount and blocked modal open did not overwrite stored preference
    expect($user->fresh()->preferences['auto_tagging'])->toBeTrue();

    // Turning auto_tagging off remains possible even without an API key, and re-enabling stays blocked
    Livewire::test(SourceSettings::class)
        ->set('auto_tagging', false)
        ->assertSet('showAutoTaggingModal', false)
        ->set('auto_tagging', true)
        ->assertSet('showAutoTaggingModal', false)
        ->assertSet('auto_tagging', false);

    expect($user->fresh()->preferences['auto_tagging'])->toBeFalse();
    Bus::assertNotDispatched(BackfillSourceClassificationJob::class);
});

it('applies sandbox directive and no-referrer Referrer-Policy on email render responses', function () {
    $user = User::factory()->create();
    $source = Source::factory()->create();
    $email = ExtractedEmail::factory()->create([
        'user_id' => $user->id,
        'source_id' => $source->id,
        'body' => '<p>Hello reader</p>',
    ]);

    $url = EmailRenderUrl::generate($email, $user->id);
    $response = $this->get($url);

    $response->assertOk()
        ->assertHeader('Referrer-Policy', 'no-referrer');

    expect((string) $response->headers->get('Content-Security-Policy'))
        ->toContain('sandbox allow-popups allow-popups-to-escape-sandbox allow-scripts');

    $emptyEmail = ExtractedEmail::factory()->create([
        'user_id' => $user->id,
        'source_id' => $source->id,
        'body' => null,
        'raw_message' => null,
        'message_id' => 'rss:empty-1',
    ]);

    $emptyResponse = $this->get(EmailRenderUrl::generate($emptyEmail, $user->id));
    $emptyResponse->assertOk()
        ->assertHeader('Referrer-Policy', 'no-referrer');
    expect((string) $emptyResponse->headers->get('Content-Security-Policy'))
        ->toContain('sandbox allow-popups allow-popups-to-escape-sandbox allow-scripts');
});

it('ignores spoofed X-Forwarded-For under CE default proxy config via real request path', function () {
    $this->withServerVariables(['REMOTE_ADDR' => '198.51.100.5'])
        ->withHeaders(['X-Forwarded-For' => '203.0.113.9', 'X-Forwarded-Proto' => 'https'])
        ->get('/up')
        ->assertOk();

    expect(request()->ip())->toBe('198.51.100.5')
        ->and(request()->isSecure())->toBeFalse();
});
