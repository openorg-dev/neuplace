<?php

declare(strict_types=1);

use App\Livewire\Settings\AiSettings as AiSettingsComponent;
use App\Livewire\Settings\AsideSettings;
use App\Livewire\Settings\SourceSettings;
use App\Livewire\Settings\UpdatesSettings;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;
use Livewire\Volt\Volt;

uses(RefreshDatabase::class);

beforeEach(function () {
    DB::statement('PRAGMA ignore_check_constraints = 1;');

    $this->user = User::factory()->create([
        'preferences' => [
            'auto_tagging' => true,
            'appearance' => ['show_background' => true],
        ],
    ]);
    $this->actingAs($this->user);
    config(['asides.custom_topic_widget_enabled' => true]);
});

/** Types of the saved sidebar widgets, in order. */
function savedWidgetTypes(User $user): array
{
    return array_column($user->fresh()->preferences['aside']['widgets'] ?? [], 'type');
}

/** Visible page headings (flux headings), as plain text. */
function headingTexts(string $html): array
{
    preg_match_all('/<[a-z-]+[^>]*data-flux-heading[^>]*>(.*?)<\/[a-z-]+>/s', $html, $m);

    return array_map(fn ($t) => trim(strip_tags($t)), $m[1]);
}

/** The settings content area only: from the first section onwards. */
function settingsContent(string $html): string
{
    $start = strpos($html, '<section id="profile"');

    return $start === false ? $html : substr($html, $start);
}

/* ---------- One page heading ---------- */

it('shows the section name as the one page heading instead of Settings plus the section', function (string $page, string $label) {
    config(['neuplace.ce.owner_email' => $this->user->email]);

    $html = $this->get(route('settings.viewer', ['page' => $page]))->assertOk()->getContent();
    $headings = headingTexts($html);

    expect($headings)->toContain($label)
        ->and($headings)->not->toContain('Settings');

    // The section name is not repeated as a second page-level heading.
    $levels = array_filter($headings, fn ($t) => $t === $label);
    expect(count($levels))->toBeLessThanOrEqual(1);
})->with([
    'profile' => ['profile', 'Profile'],
    'integrations' => ['integrations', 'Integrations'],
    'retention' => ['retention', 'Retention period'],
    'aside' => ['aside', 'Home'],
    'content' => ['content', 'Reading'],
    'shortcuts' => ['shortcuts', 'Keyboard shortcuts'],
    'ai' => ['ai', 'AI'],
    'system' => ['system', 'System'],
]);

it('keeps the heading right when the user opens another section by url', function () {
    // Each visit is a fresh page: the heading follows the url, never "Settings".
    foreach ([['aside', 'Home'], ['content', 'Reading'], ['aside', 'Home']] as [$page, $label]) {
        $headings = headingTexts($this->get(route('settings.viewer', ['page' => $page]))->assertOk()->getContent());
        expect($headings)->toContain($label)->not->toContain('Settings');
    }
});

/* ---------- Visual rules ---------- */

it('renders settings content without shadow classes or translucent white fills', function (string $page) {
    config(['neuplace.ce.owner_email' => $this->user->email]);

    $content = settingsContent($this->get(route('settings.viewer', ['page' => $page]))->assertOk()->getContent());

    // Only the settings surfaces themselves, found by their data attributes (not flux controls, modals or the toast layer).
    preg_match_all('/<[a-z-]+\b[^>]*\bdata-settings-(?:card|row)\b[^>]*>/', $content, $tags);
    expect($tags[0])->not->toBeEmpty();

    foreach ($tags[0] as $tag) {
        preg_match('/\bclass="([^"]*)"/', $tag, $m);
        $classes = $m[1] ?? '';

        expect($classes)->not->toMatch('/(^|\s)(?:[a-z-]+:)*shadow(-|\s|$)/')
            ->and($classes)->not->toMatch('/(^|\s)(?:[a-z-]+:)*bg-white\/5(\s|$)/')
            ->and($classes)->not->toMatch('/(^|\s)(?:[a-z-]+:)*divide-y(\s|$)/');
    }
})->with(['profile', 'integrations', 'retention', 'aside', 'content', 'shortcuts', 'ai', 'system']);

it('has no shadow or bg-white/5 in the settings surface components', function () {
    $html = Blade::render(
        '<x-ui.settings.group-title description="d">T</x-ui.settings.group-title>'
        .'<x-ui.settings.group><x-ui.settings.card header="H" description="D"><x-ui.settings.row title="R" description="x"><x-slot:action>a</x-slot:action></x-ui.settings.row></x-ui.settings.card></x-ui.settings.group>'
    );

    expect($html)->not->toContain('shadow-')->not->toContain('bg-white/5')
        ->and($html)->toContain('R');
});

it('does not set the AI notice or status lines in small faint text', function () {
    // No key configured: the notice is shown.
    config(['prism.providers.gemini.api_key' => '', 'neuplace.ce.owner_email' => $this->user->email]);

    $notice = Blade::render('<x-ui.settings.ai-notice />');
    expect($notice)->toContain('Settings')
        ->and($notice)->not->toMatch('/class="[^"]*\btext-xs\b[^"]*\btext-zinc-500\b/')
        ->and($notice)->not->toMatch('/class="[^"]*\btext-zinc-500\b[^"]*\btext-xs\b/');

    $content = settingsContent($this->get(route('settings.viewer', ['page' => 'content']))->assertOk()->getContent());
    expect($content)->not->toMatch('/class="[^"]*\btext-xs\b[^"]*\btext-zinc-500\b/')
        ->and($content)->not->toMatch('/class="[^"]*\btext-zinc-500\b[^"]*\btext-xs\b/');
});

/* ---------- Home: feed switches ---------- */

it('walks Pulse and Spotlight off, on, off through the Home switches and keeps them after reload', function () {
    $c = Livewire::test(AsideSettings::class)
        ->assertSet('showPulse', true)->assertSet('showSpotlight', true);

    $c->call('togglePulse')->assertSet('showPulse', false)->assertSet('showSpotlight', true)->assertDispatched('home-feed-updated');
    expect($this->user->fresh()->showsPulse())->toBeFalse()->and($this->user->fresh()->showsSpotlight())->toBeTrue();

    $c->call('toggleSpotlight')->assertSet('showSpotlight', false)->assertSet('showPulse', false);
    expect($this->user->fresh()->showsPulse())->toBeFalse()->and($this->user->fresh()->showsSpotlight())->toBeFalse();

    $c->call('togglePulse')->assertSet('showPulse', true)->assertSet('showSpotlight', false);
    expect($this->user->fresh()->showsPulse())->toBeTrue()->and($this->user->fresh()->showsSpotlight())->toBeFalse();

    $c->call('toggleSpotlight')->call('togglePulse')->assertSet('showPulse', false)->assertSet('showSpotlight', true);

    // A fresh page load reads what was saved.
    Livewire::test(AsideSettings::class)->assertSet('showPulse', false)->assertSet('showSpotlight', true);
});

it('keeps the Pulse and Spotlight switches and their wiring on the rendered Home section', function () {
    $html = $this->get(route('settings.viewer', ['page' => 'aside']))->assertOk()->getContent();

    expect($html)->toContain('wire:click="togglePulse"')
        ->and($html)->toContain('wire:click="toggleSpotlight"');
});

/* ---------- Home: Background switch ---------- */

it('walks the Background switch off, on, off and persists it across reloads', function () {
    $show = fn () => $this->user->fresh()->preferences['appearance']['show_background'];

    $c = Volt::test('settings.appearance')->assertSet('showBackground', true);

    $c->set('showBackground', false)->assertSet('showBackground', false);
    expect($show())->toBeFalse();
    Volt::test('settings.appearance')->assertSet('showBackground', false);

    $c->set('showBackground', true)->assertSet('showBackground', true);
    expect($show())->toBeTrue();
    Volt::test('settings.appearance')->assertSet('showBackground', true);

    $c->set('showBackground', false);
    expect($show())->toBeFalse();
    Volt::test('settings.appearance')->assertSet('showBackground', false);
});

it('keeps the clean-mode toggle test id inside the Home section', function () {
    $html = $this->get(route('settings.viewer', ['page' => 'aside']))->assertOk()->getContent();

    expect($html)->toContain('data-testid="clean-mode-toggle"')
        ->and($html)->toContain('wire:model.live="showBackground"')
        ->and(strpos($html, 'data-testid="clean-mode-toggle"'))->toBeGreaterThan(strpos($html, '<section id="aside"'));
});

/* ---------- Home: widget order ---------- */

it('moves a widget up, down and back, saving the order after every step', function () {
    $c = Livewire::test(AsideSettings::class);
    expect(array_column($c->get('widgets'), 'type'))->toBe(['top_topics', 'recent']);

    $c->call('moveDown', 0);
    expect(array_column($c->get('widgets'), 'type'))->toBe(['recent', 'top_topics'])
        ->and(savedWidgetTypes($this->user))->toBe(['recent', 'top_topics']);

    $c->call('moveUp', 1);
    expect(array_column($c->get('widgets'), 'type'))->toBe(['top_topics', 'recent'])
        ->and(savedWidgetTypes($this->user))->toBe(['top_topics', 'recent']);

    // Edges do nothing.
    $c->call('moveUp', 0)->call('moveDown', 1);
    expect(savedWidgetTypes($this->user))->toBe(['top_topics', 'recent']);

    $c->call('moveDown', 0);
    expect(savedWidgetTypes($this->user))->toBe(['recent', 'top_topics']);
    Livewire::test(AsideSettings::class);
    expect(array_column(Livewire::test(AsideSettings::class)->get('widgets'), 'type'))->toBe(['recent', 'top_topics']);
});

it('keeps move up and move down as visible buttons on every widget row', function () {
    $html = Livewire::test(AsideSettings::class)->html();

    expect(substr_count($html, 'aria-label="Move up"'))->toBe(2)
        ->and(substr_count($html, 'aria-label="Move down"'))->toBe(2)
        ->and($html)->toContain('wire:click="moveUp(0)"')
        ->and($html)->toContain('wire:click="moveDown(1)"');
});

/* ---------- Home: custom topic widget via the "..." menu ---------- */

it('adds, edits and removes a topic widget, checking the list after every step', function () {
    $c = Livewire::test(AsideSettings::class)->assertSee('Add topic widget');

    // Add
    $c->call('openCustomEditor')->assertSet('editingCustom', true)
        ->set('customTitle', 'Mix')
        ->call('toggleCustomTopic', 'design')
        ->call('saveCustomWidget')
        ->assertSet('editingCustom', false)
        ->assertDontSee('Add topic widget');
    expect(savedWidgetTypes($this->user))->toBe(['top_topics', 'recent', 'topics']);

    // Edit (what the menu item calls)
    $c->call('openCustomEditor')->assertSet('editingCustom', true)
        ->assertSet('customTitle', 'Mix')->assertSet('customTopics', ['design'])
        ->set('customTitle', 'Renamed')
        ->call('saveCustomWidget')->assertSet('editingCustom', false);
    $saved = collect($this->user->fresh()->preferences['aside']['widgets'])->firstWhere('type', 'topics');
    expect($saved['title'])->toBe('Renamed')->and($saved['topics'])->toBe(['design'])
        ->and(savedWidgetTypes($this->user))->toBe(['top_topics', 'recent', 'topics']);

    // Edit then cancel leaves it alone
    $c->call('openCustomEditor')->call('cancelCustomEditor')->assertSet('editingCustom', false);
    expect(savedWidgetTypes($this->user))->toBe(['top_topics', 'recent', 'topics']);

    // Remove (what the menu item calls)
    $c->call('removeCustomWidget')->assertSee('Add topic widget');
    expect(savedWidgetTypes($this->user))->toBe(['top_topics', 'recent']);

    // Add again after removing
    $c->call('openCustomEditor')->call('toggleCustomTopic', 'design')->call('saveCustomWidget');
    expect(savedWidgetTypes($this->user))->toBe(['top_topics', 'recent', 'topics']);
});

it('puts Edit and Remove topic widget behind a menu while Move buttons stay visible', function () {
    $this->user->setPreference('aside', ['widgets' => [
        ['type' => 'top_topics', 'enabled' => true],
        ['type' => 'recent', 'enabled' => true],
        ['type' => 'topics', 'enabled' => true, 'topics' => ['design'], 'title' => 'Mix'],
    ]]);

    $html = Livewire::test(AsideSettings::class)->html();

    $dom = new DOMDocument;
    libxml_use_internal_errors(true);
    $dom->loadHTML('<?xml encoding="utf-8"?><body>'.$html.'</body>');
    libxml_clear_errors();
    $xp = new DOMXPath($dom);

    foreach (['Edit topic widget', 'Remove topic widget'] as $label) {
        $all = $xp->query("//*[normalize-space(text())='{$label}' or @aria-label='{$label}']");
        $inMenu = $xp->query("//*[@data-flux-menu]//*[normalize-space(text())='{$label}']");

        // Exactly one such item, and it lives inside a menu: nothing of that name sits outside a dropdown.
        expect($all->length)->toBe(1)->and($inMenu->length)->toBe(1);
    }

    // The menu belongs to the topic widget's own row, and that row alone has one.
    $rowsWithMenu = $xp->query('//*[@data-settings-row][.//*[@data-flux-menu]]');
    expect($rowsWithMenu->length)->toBe(1)
        ->and($rowsWithMenu->item(0)->textContent)->toContain('Edit topic widget')->toContain('Remove topic widget');

    expect($html)->toContain('wire:click="openCustomEditor"')
        ->and($html)->toContain('wire:click="removeCustomWidget"')
        ->and(substr_count($html, 'aria-label="Move up"'))->toBe(3)
        ->and(substr_count($html, 'aria-label="Move down"'))->toBe(3);
});

it('shows no widget menu on rows that are not the topic widget', function () {
    $html = Livewire::test(AsideSettings::class)->html();

    expect($html)->not->toContain('Edit topic widget')->not->toContain('Remove topic widget');
});

/* ---------- Reading ---------- */

it('walks Describe my sources, Clean subjects and Automatic inbox cleanup and keeps them after reload', function () {
    $this->user->update(['preferences' => ['auto_tagging' => false]]);

    $sources = Livewire::test(SourceSettings::class)->assertSet('auto_tagging', false);

    // Turning it on asks first; closing the modal leaves it off.
    $sources->set('auto_tagging', true)->assertSet('auto_tagging', false);
    expect($this->user->fresh()->usesAutoTagging())->toBeFalse();

    // Clean subjects: on asks first, cancel keeps it off, confirm turns it on, off needs no question.
    Bus::fake();
    $updates = Livewire::test(UpdatesSettings::class)->assertSet('clean_subjects', false);
    $updates->set('clean_subjects', true)->assertSet('clean_subjects', false)->assertSet('showCleanSubjectsModal', true);
    $updates->call('cancelCleanSubjects')->assertSet('showCleanSubjectsModal', false)->assertSet('clean_subjects', false);
    expect($this->user->fresh()->preferences['clean_subjects'] ?? false)->toBeFalse();

    $updates->set('clean_subjects', true)->call('confirmCleanSubjects')->assertSet('clean_subjects', true);
    expect($this->user->fresh()->preferences['clean_subjects'])->toBeTrue();
    Livewire::test(UpdatesSettings::class)->assertSet('clean_subjects', true);

    $updates->set('clean_subjects', false)->assertSet('clean_subjects', false);
    expect($this->user->fresh()->preferences['clean_subjects'])->toBeFalse();
    Livewire::test(UpdatesSettings::class)->assertSet('clean_subjects', false);
});

it('saves Automatic inbox cleanup and shows the same value after reload', function () {
    $updates = Livewire::test(UpdatesSettings::class);
    $updates->set('auto_read_days', 7)->assertHasNoErrors();

    $saved = fn () => (int) ($this->user->fresh()->getRetentionSettings()['auto_read'] ?? 0);
    $shown = Livewire::test(UpdatesSettings::class)->get('auto_read_days');

    // Plans without the feature are forced to 0 both on save and on load; either way they agree.
    expect((int) $shown)->toBe($saved());

    $updates->set('auto_read_days', 0);
    expect($saved())->toBe(0)->and((int) Livewire::test(UpdatesSettings::class)->get('auto_read_days'))->toBe(0);

    $updates->set('auto_read_days', 14)->assertHasNoErrors();
    expect((int) Livewire::test(UpdatesSettings::class)->get('auto_read_days'))->toBe($saved());
});

it('keeps the three Reading settings in order with their wiring after the restyle', function () {
    $html = $this->get(route('settings.viewer', ['page' => 'content']))->assertOk()->getContent();

    $a = strpos($html, 'Describe my sources');
    $b = strpos($html, 'Clean subjects');
    $c = strpos($html, 'Automatic inbox cleanup');

    expect($a)->toBeLessThan($b)->and($b)->toBeLessThan($c)
        ->and($html)->toContain('wire:model.live="auto_tagging"')
        ->and($html)->toContain('wire:model.live="clean_subjects"')
        ->and($html)->toContain('wire:model.live="auto_read_days"');
});

/* ---------- AI (owner) ---------- */

it('lets the owner connect and disconnect a provider and shows the connect form markup before that', function () {
    Http::preventStrayRequests();
    config(['prism.providers.gemini.api_key' => '']);
    Http::fake(['https://generativelanguage.googleapis.com/*' => Http::response([
        'candidates' => [['content' => ['parts' => [['text' => json_encode(['topic' => 'design', 'purpose' => 'publication'])]]], 'finishReason' => 'STOP']],
        'modelVersion' => 'gemini-test',
        'usageMetadata' => ['promptTokenCount' => 1, 'candidatesTokenCount' => 1],
    ], 200)]);
    allowCeUser($this->user);

    // The connect form exists for every provider that is not set up (open state).
    $ai = Livewire::test(AiSettingsComponent::class)
        ->assertSee('Connect')
        ->assertDontSee('In use');
    expect($ai->html())->toContain('ai-connect-gemini');

    // Connect, then close it again by disconnecting.
    $ai->call('connect', 'gemini', 'fake-key-1111', null, null)
        ->assertHasNoErrors()->assertSee('In use')->assertDontSee('fake-key-1111');

    $ai->call('disconnect', 'gemini')->assertHasNoErrors()->assertDontSee('In use');

    // And once more: connect again after disconnecting.
    $ai->call('connect', 'gemini', 'fake-key-2222', null, null)->assertHasNoErrors()->assertSee('In use');
});

it('gives only the owner the AI and Updates pages', function () {
    config(['neuplace.ce.owner_email' => 'someone-else@example.com']);

    $groups = require resource_path('views/settings/partials/_nav-groups.php');
    $ids = collect($groups)->pluck('items')->flatten(1)->pluck('id')->all();
    expect($ids)->not->toContain('ai')->not->toContain('system');

    $html = $this->get(route('settings.viewer', ['page' => 'ai']))->assertOk()->getContent();
    expect($html)->not->toContain('<section id="ai"')
        ->and(headingTexts($html))->not->toContain('AI')->not->toContain('Settings');

    Livewire::test(AiSettingsComponent::class)->assertForbidden();

    // The owner gets them.
    config(['neuplace.ce.owner_email' => $this->user->email]);
    $ids = collect(require resource_path('views/settings/partials/_nav-groups.php'))->pluck('items')->flatten(1)->pluck('id')->all();
    expect($ids)->toContain('system')->not->toContain('ai');
});
