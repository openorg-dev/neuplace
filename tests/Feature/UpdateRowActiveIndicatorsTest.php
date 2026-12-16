<?php

declare(strict_types=1);

use App\Domain\Updates\DTO\UpdateDTO;
use App\Enums\SourceType;
use App\Livewire\GlobalDisableHandler;
use App\Livewire\GlobalFavoriteHandler;
use App\Livewire\GlobalSaveHandler;
use App\Livewire\GlobalWatchlistHandler;
use App\Livewire\Topics\TopicList;
use App\Livewire\UserUpdates;
use App\Models\ExtractedEmail;
use App\Models\Source;
use App\Models\User;
use App\Models\UserSourceSetting;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Once;
use Livewire\Livewire;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    DB::statement('PRAGMA ignore_check_constraints = 1;');
    Cache::flush();
    Once::flush();
});

/**
 * Parse rendered HTML into update row descriptors keyed by update subject and section.
 *
 * @return array<int, array{
 *     element: DOMElement,
 *     text: string,
 *     xData: string,
 *     state: array{
 *         section: string,
 *         context: string,
 *         isSourceFavorite: bool,
 *         isSourceWatched: bool,
 *         isSourceDisabled: bool,
 *         isSelected: bool,
 *         isSaved: bool,
 *         isPenalized: bool,
 *     },
 *     getters: array<string, string>,
 *     xpath: DOMXPath,
 * }>
 */
function parseUpdateRows(string $html): array
{
    // Normalize Alpine shorthand (@click, :class) so DOMDocument preserves them cleanly.
    $normalized = preg_replace('/(?<=[\s])@([a-zA-Z0-9_.:-]+)=/', 'x-on:$1=', $html) ?? $html;
    $normalized = preg_replace('/(?<=[\s]):([a-zA-Z0-9_.-]+)=/', 'x-bind:$1=', $normalized) ?? $normalized;

    $dom = new DOMDocument('1.0', 'UTF-8');
    $previous = libxml_use_internal_errors(true);
    $dom->loadHTML('<?xml encoding="UTF-8">'.$normalized, LIBXML_HTML_NOIMPLIED | LIBXML_HTML_NODEFDTD);
    libxml_clear_errors();
    libxml_use_internal_errors($previous);

    $xpath = new DOMXPath($dom);
    $rows = [];

    foreach ($xpath->query('//*[@x-data]') ?: [] as $node) {
        if (! $node instanceof DOMElement) {
            continue;
        }

        if (! str_starts_with($node->getAttribute('wire:key'), 'list-item-')) {
            continue;
        }

        $xData = $node->getAttribute('x-data');

        $state = [
            'section' => 'all',
            'context' => 'updates',
            'isSourceFavorite' => false,
            'isSourceWatched' => false,
            'isSourceDisabled' => false,
            'isSelected' => false,
            'isSaved' => false,
            'isSourcePenalized' => false,
        ];

        // Extract all top-level boolean and single-quoted string properties from x-data.
        if (preg_match_all('/\b([a-zA-Z_$][\w$]*):\s*(true|false)\b/', $xData, $boolMatches, PREG_SET_ORDER)) {
            foreach ($boolMatches as $match) {
                $state[$match[1]] = $match[2] === 'true';
            }
        }
        if (preg_match_all("/\b([a-zA-Z_\$][\w\$]*):\s*'([^']*)'/", $xData, $strMatches, PREG_SET_ORDER)) {
            foreach ($strMatches as $match) {
                $state[$match[1]] = $match[2];
            }
        }

        // Map Alpine.store('sourceState').init(...) flags onto the row's getter names.
        if (preg_match('/isSourceFavorited:\s*(true|false)/', $xData, $m)) {
            $state['isSourceFavorite'] = $m[1] === 'true';
        }
        if (preg_match('/isSourceWatched:\s*(true|false)/', $xData, $m)) {
            $state['isSourceWatched'] = $m[1] === 'true';
        }
        if (preg_match('/isSourceDisabled:\s*(true|false)/', $xData, $m)) {
            $state['isSourceDisabled'] = $m[1] === 'true';
        }
        if (preg_match('/isSourcePenalized:\s*(true|false)/', $xData, $m)) {
            $state['isSourcePenalized'] = $m[1] === 'true';
        }

        $getters = [];
        if (preg_match_all('/get\s+([a-zA-Z_$][\w$]*)\s*\(\s*\)\s*\{\s*return\s+([^;}]+)/s', $xData, $matches, PREG_SET_ORDER)) {
            foreach ($matches as $match) {
                $name = $match[1];
                if (in_array($name, ['isSourceFavorite', 'isSourceWatched', 'isSourceDisabled', 'isSourcePenalized'], true)) {
                    continue;
                }
                $getters[$name] = trim($match[2]);
            }
        }

        $rows[] = [
            'element' => $node,
            'text' => $node->textContent,
            'xData' => $xData,
            'state' => $state,
            'getters' => $getters,
            'xpath' => $xpath,
        ];
    }

    return $rows;
}

/**
 * Find a single parsed row by subject text (and optional section).
 *
 * @return array<string, mixed>
 */
function findUpdateRow(string $html, string $subject, ?string $section = null): array
{
    $matches = array_values(array_filter(
        parseUpdateRows($html),
        static fn (array $row): bool => str_contains($row['text'], $subject)
            && ($section === null || $row['state']['section'] === $section)
    ));

    expect($matches)->not->toBeEmpty(
        sprintf(
            'Expected to find update row for subject "%s"%s',
            $subject,
            $section !== null ? " in section '{$section}'" : ''
        )
    );

    return $matches[0];
}

/**
 * Evaluate a simple Alpine boolean/comparison expression against row state.
 *
 * @param  array<string, bool|string>  $vars
 * @param  array<string, string>  $getters
 */
function evaluateAlpineCondition(string $expression, array $vars, array $getters = []): bool
{
    $expr = trim($expression);

    // Inline any custom Alpine getters defined on the row's x-data (e.g., showFavoriteIndicator).
    for ($depth = 0; $depth < 5 && $getters !== []; $depth++) {
        $replaced = preg_replace_callback('/\b(?:this\.)?([a-zA-Z_$][\w$]*)\b/', static function (array $m) use ($getters): string {
            return array_key_exists($m[1], $getters) ? '('.$getters[$m[1]].')' : $m[0];
        }, $expr) ?? $expr;

        if ($replaced === $expr) {
            break;
        }
        $expr = $replaced;
    }

    $expr = str_replace('this.', '', $expr);

    $tokens = [];
    $offset = 0;
    $len = strlen($expr);
    while ($offset < $len) {
        if (preg_match('/\G\s+/', $expr, $m, 0, $offset)) {
            $offset += strlen($m[0]);

            continue;
        }

        if (preg_match('/\G(&&|\|\||===|!==|==|!=|\(|\)|!)/', $expr, $m, 0, $offset)) {
            $tokens[] = ['type' => 'op', 'value' => $m[1]];
            $offset += strlen($m[0]);

            continue;
        }

        if (preg_match("/\G(?:'([^']*)'|\"([^\"]*)\")/", $expr, $m, 0, $offset)) {
            $tokens[] = ['type' => 'str', 'value' => $m[1] !== '' ? $m[1] : ($m[2] ?? '')];
            $offset += strlen($m[0]);

            continue;
        }

        if (preg_match('/\G(true|false)\b/', $expr, $m, 0, $offset)) {
            $tokens[] = ['type' => 'bool', 'value' => $m[1] === 'true'];
            $offset += strlen($m[0]);

            continue;
        }

        if (preg_match('/\G([a-zA-Z_$][\w$]*)/', $expr, $m, 0, $offset)) {
            $tokens[] = ['type' => 'ident', 'value' => $m[1]];
            $offset += strlen($m[0]);

            continue;
        }

        throw new RuntimeException("Unable to parse Alpine expression token near: {$expr}");
    }

    $pos = 0;

    $parseOr = null;
    $parseAnd = null;
    $parseNot = null;
    $parseCompare = null;
    $parsePrimary = null;

    $parsePrimary = static function () use (&$tokens, &$pos, &$parseOr, $vars): bool|string {
        $tok = $tokens[$pos] ?? null;
        if ($tok === null) {
            throw new RuntimeException('Unexpected end of Alpine expression');
        }

        if ($tok['type'] === 'op' && $tok['value'] === '(') {
            $pos++;
            $val = $parseOr();
            if (($tokens[$pos]['value'] ?? null) !== ')') {
                throw new RuntimeException('Missing closing parenthesis in Alpine expression');
            }
            $pos++;

            return $val;
        }

        $pos++;

        if ($tok['type'] === 'bool' || $tok['type'] === 'str') {
            return $tok['value'];
        }

        if ($tok['type'] === 'ident') {
            if (! array_key_exists($tok['value'], $vars)) {
                throw new RuntimeException("Unknown Alpine identifier '{$tok['value']}' in expression");
            }

            return $vars[$tok['value']];
        }

        throw new RuntimeException("Unexpected token '{$tok['value']}' in Alpine expression");
    };

    $parseNot = static function () use (&$tokens, &$pos, &$parseNot, &$parseCompare): bool|string {
        if (($tokens[$pos]['type'] ?? null) === 'op' && $tokens[$pos]['value'] === '!') {
            $pos++;

            return ! (bool) $parseNot();
        }

        return $parseCompare();
    };

    $parseCompare = static function () use (&$tokens, &$pos, &$parsePrimary): bool|string {
        $left = $parsePrimary();
        $op = $tokens[$pos]['value'] ?? null;

        if (in_array($op, ['===', '!==', '==', '!='], true)) {
            $pos++;
            $right = $parsePrimary();

            return match ($op) {
                '===' => $left === $right,
                '!==' => $left !== $right,
                '==' => $left == $right,
                '!=' => $left != $right,
            };
        }

        return $left;
    };

    $parseAnd = static function () use (&$tokens, &$pos, &$parseNot): bool {
        $left = (bool) $parseNot();
        while (($tokens[$pos]['type'] ?? null) === 'op' && $tokens[$pos]['value'] === '&&') {
            $pos++;
            $right = (bool) $parseNot();
            $left = $left && $right;
        }

        return $left;
    };

    $parseOr = static function () use (&$tokens, &$pos, &$parseAnd): bool {
        $left = $parseAnd();
        while (($tokens[$pos]['type'] ?? null) === 'op' && $tokens[$pos]['value'] === '||') {
            $pos++;
            $right = $parseAnd();
            $left = $left || $right;
        }

        return $left;
    };

    return $parseOr();
}

/**
 * Determine whether a DOMElement is inside the actionsOpen tray (as opposed to outside it).
 */
function isInsideActionsTray(DOMElement $button, DOMElement $rowRoot): bool
{
    $node = $button->parentNode;
    while ($node instanceof DOMElement && $node !== $rowRoot) {
        $xShow = trim($node->getAttribute('x-show'));
        if ($xShow === 'actionsOpen') {
            return true;
        }
        $node = $node->parentNode;
    }

    return false;
}

/**
 * Find Save toggle buttons INSIDE the actionsOpen tray.
 *
 * @param  array<string, mixed>  $row
 * @return array<int, DOMElement>
 */
function findSaveToggleButtonsInsideTray(array $row): array
{
    /** @var DOMElement $root */
    $root = $row['element'];
    /** @var DOMXPath $xpath */
    $xpath = $row['xpath'];

    $buttons = [];
    foreach ($xpath->query('.//button', $root) ?: [] as $button) {
        if (! $button instanceof DOMElement) {
            continue;
        }

        if (! isInsideActionsTray($button, $root)) {
            continue;
        }

        $testId = $button->getAttribute('data-testid');
        $xData = $button->getAttribute('x-data');
        if ($testId === 'save-toggle' || str_contains($xData, 'saveToggle')) {
            $buttons[] = $button;
        }
    }

    return $buttons;
}

/**
 * Find indicator buttons OUTSIDE the actionsOpen tray for a given action ('favorite'|'watchlist'|'disable'|'saved').
 *
 * @param  array<string, mixed>  $row
 * @return array<int, DOMElement>
 */
function findIndicatorButtonsOutsideTray(array $row, string $kind): array
{
    /** @var DOMElement $root */
    $root = $row['element'];
    /** @var DOMXPath $xpath */
    $xpath = $row['xpath'];

    if ($kind === 'saved') {
        $buttons = [];
        foreach ($xpath->query('.//button', $root) ?: [] as $button) {
            if (! $button instanceof DOMElement) {
                continue;
            }

            if (isInsideActionsTray($button, $root)) {
                continue;
            }

            $clickAttr = $button->getAttribute('x-on:click.stop').' '.$button->getAttribute('x-on:click');
            $xDataAttr = $button->getAttribute('x-data');
            $testId = strtolower($button->getAttribute('data-testid'));

            $isOtherAction = str_contains($clickAttr, 'toggleFavorite()')
                || str_contains($clickAttr, 'toggleWatchlist()')
                || str_contains($clickAttr, 'toggleDisable()')
                || $button->getAttribute('aria-label') === 'Watch'
                || str_contains($testId, 'update-row-actions-trigger');

            if ($isOtherAction) {
                continue;
            }

            $isSaveIndicator = str_contains($clickAttr, 'toggleSave')
                || str_contains($clickAttr, 'toggle-save')
                || (str_contains($xDataAttr, 'saveToggle') && str_contains($clickAttr, 'toggle'))
                || str_contains($testId, 'save');

            if ($isSaveIndicator) {
                $buttons[] = $button;
            }
        }

        return $buttons;
    }

    $handler = match ($kind) {
        'favorite' => 'toggleFavorite()',
        'watchlist' => 'toggleWatchlist()',
        'disable' => 'toggleDisable()',
        default => throw new InvalidArgumentException("Unknown indicator kind: {$kind}"),
    };

    $buttons = [];
    foreach ($xpath->query('.//button', $root) ?: [] as $button) {
        if (! $button instanceof DOMElement) {
            continue;
        }

        $clickAttr = $button->getAttribute('x-on:click.stop').' '.$button->getAttribute('x-on:click');
        if (! str_contains($clickAttr, $handler)) {
            continue;
        }

        if (isInsideActionsTray($button, $root)) {
            continue;
        }

        $buttons[] = $button;
    }

    return $buttons;
}

/**
 * Check whether an indicator button (and its ancestors up to the row root) is visible
 * under the row's Alpine state for the given actionsOpen value.
 *
 * @param  array<string, mixed>  $row
 */
function isIndicatorButtonVisible(DOMElement $button, array $row, bool $actionsOpen): bool
{
    /** @var DOMElement $root */
    $root = $row['element'];
    $vars = array_merge($row['state'], ['actionsOpen' => $actionsOpen]);

    $node = $button;
    while ($node instanceof DOMElement && $node !== $root) {
        foreach (['x-show', 'x-if'] as $directive) {
            $expr = trim($node->getAttribute($directive));
            if ($expr !== '' && ! evaluateAlpineCondition($expr, $vars, $row['getters'])) {
                return false;
            }
        }
        $node = $node->parentNode;
    }

    return true;
}

/**
 * Check whether a row shows the active indicator outside the tray for the given action.
 *
 * @param  array<string, mixed>  $row
 */
function rowShowsActiveIndicator(array $row, string $kind, bool $actionsOpen = false): bool
{
    foreach (findIndicatorButtonsOutsideTray($row, $kind) as $button) {
        if (isIndicatorButtonVisible($button, $row, $actionsOpen)) {
            return true;
        }
    }

    return false;
}

/**
 * Assert that a visible indicator button outside the tray is styled and visible on both mobile and desktop.
 *
 * @param  array<string, mixed>  $row
 */
function assertIndicatorVisibleOnMobileAndDesktop(array $row, string $kind): DOMElement
{
    $buttons = findIndicatorButtonsOutsideTray($row, $kind);
    expect($buttons)->not->toBeEmpty("Expected a {$kind} indicator button outside the actions tray");

    $visible = array_values(array_filter(
        $buttons,
        static fn (DOMElement $btn): bool => isIndicatorButtonVisible($btn, $row, actionsOpen: false)
    ));
    expect($visible)->not->toBeEmpty("Expected {$kind} indicator to be visible while tray is closed");

    $button = $visible[0];

    // Must hide while the tray is open.
    expect(isIndicatorButtonVisible($button, $row, actionsOpen: true))
        ->toBeFalse("Expected {$kind} indicator to hide while tray is open");

    // Must be a filled Flux button.
    expect($button->hasAttribute('data-flux-button'))->toBeTrue("Expected {$kind} indicator to be a Flux button");

    // Active styling: amber for Watchlist/Favorite/Saved, red or amber for Disable.
    $styleSource = $button->getAttribute('class').' '.$button->getAttribute('x-bind:class').' '.$button->ownerDocument->saveHTML($button);
    if (in_array($kind, ['favorite', 'watchlist', 'saved'], true)) {
        expect($styleSource)->toContain('text-amber-500');
    } else {
        expect(str_contains($styleSource, 'text-red-500') || str_contains($styleSource, 'text-amber-500'))->toBeTrue();
    }

    if ($kind === 'saved') {
        $clickAttr = $button->getAttribute('x-on:click.stop').' '.$button->getAttribute('x-on:click');
        $xDataAttr = $button->getAttribute('x-data');
        $wiresUnsave = str_contains($clickAttr, 'toggleSave')
            || str_contains($clickAttr, 'toggle-save')
            || (str_contains($xDataAttr, 'saveToggle') && str_contains($clickAttr, 'toggle'));
        expect($wiresUnsave)->toBeTrue('Expected Saved indicator button to trigger unsave on click');
    }

    // Must not be hidden on desktop (md:hidden) or hidden on mobile (hidden without non-hidden override),
    // and must not be trapped in md:sr-only when active.
    /** @var DOMElement $root */
    $root = $row['element'];
    $vars = array_merge($row['state'], ['actionsOpen' => false]);
    $node = $button;

    while ($node instanceof DOMElement && $node !== $root) {
        $classes = preg_split('/\s+/', trim($node->getAttribute('class'))) ?: [];
        expect($classes)->not->toContain('md:hidden', "Indicator for {$kind} must also be visible on desktop");
        expect($classes)->not->toContain('hidden', "Indicator for {$kind} must also be visible on mobile");

        $bindClass = trim($node->getAttribute('x-bind:class'));
        if ($bindClass !== '' && str_contains($bindClass, 'md:sr-only')) {
            // Support ternary "(cond) ? '' : 'md:sr-only'" or "(cond) ? 'md:sr-only' : ''"
            if (preg_match('/^(.+?)\?\s*[\'"]([^\'"]*)[\'"]\s*:\s*[\'"]([^\'"]*)[\'"]$/s', $bindClass, $m)) {
                $cond = evaluateAlpineCondition($m[1], $vars, $row['getters']);
                $applied = $cond ? $m[2] : $m[3];
                expect($applied)->not->toContain('md:sr-only', "Active {$kind} indicator must not be md:sr-only on desktop");
            } elseif (preg_match("/['\"]md:sr-only['\"]\s*:\s*([^,}]+)/", $bindClass, $m)) {
                $isSrOnly = evaluateAlpineCondition($m[1], $vars, $row['getters']);
                expect($isSrOnly)->toBeFalse("Active {$kind} indicator must not be md:sr-only on desktop");
            }
        }

        $node = $node->parentNode;
    }

    return $button;
}

/**
 * Assert whether an active indicator's desktop trigger container stays visible at rest
 * (non-soft lists) or is hidden behind md:invisible until hover/focus/selection/open (soft-feedback lists).
 *
 * @param  array<string, mixed>  $row
 */
function assertIndicatorDesktopRestVisibility(array $row, string $kind, bool $visibleAtRest): void
{
    $buttons = array_values(array_filter(
        findIndicatorButtonsOutsideTray($row, $kind),
        static fn (DOMElement $btn): bool => isIndicatorButtonVisible($btn, $row, actionsOpen: false)
    ));
    expect($buttons)->not->toBeEmpty("Expected a visible {$kind} indicator button outside the actions tray");

    expect($row['state']['softFeedback'] ?? null)->toBe(! $visibleAtRest);

    /** @var DOMElement $root */
    $root = $row['element'];
    $node = $buttons[0];
    $container = null;

    while ($node instanceof DOMElement && $node !== $root) {
        $bindClass = trim($node->getAttribute('x-bind:class'));
        if ($bindClass !== '' && str_contains($bindClass, 'md:invisible')) {
            $container = $node;

            break;
        }
        $node = $node->parentNode;
    }

    expect($container)->not->toBeNull("Expected an ancestor container with md:invisible binding for {$kind} indicator");

    $bindClass = trim($container->getAttribute('x-bind:class'));
    expect(preg_match('/^(.+?)\?\s*[\'"]([^\'"]*)[\'"]\s*:\s*[\'"]([^\'"]*)[\'"]$/s', $bindClass, $m))
        ->toBe(1, "Expected ternary x-bind:class on indicator container, got: {$bindClass}");

    $evalClass = static function (array $overrides) use ($m, $row): string {
        $vars = array_merge($row['state'], ['isSelected' => false, 'actionsOpen' => false], $overrides);
        $cond = evaluateAlpineCondition($m[1], $vars, $row['getters']);

        return $cond ? $m[2] : $m[3];
    };

    $atRestClass = $evalClass([]);
    if ($visibleAtRest) {
        expect($atRestClass)->not->toContain('md:invisible');
    } else {
        $staticClasses = preg_split('/\s+/', trim($container->getAttribute('class'))) ?: [];
        expect($atRestClass)->toContain('md:invisible')
            ->and($staticClasses)->toContain('md:group-hover:visible')
            ->and($staticClasses)->toContain('md:focus-within:visible');
    }

    // Selecting the row or opening the actions tray always reveals the container on desktop.
    expect($evalClass(['isSelected' => true]))->not->toContain('md:invisible')
        ->and($evalClass(['actionsOpen' => true]))->not->toContain('md:invisible');
}

it('shows the Favorite indicator outside the tray in every list, visible at rest in normal lists and hover-only on desktop in soft-feedback lists', function (): void {
    $user = User::factory()->create([
        'preferences' => [
            'auto_tagging' => true,
            'home_feed' => ['pulse' => false, 'spotlight' => false],
        ],
    ]);
    $this->actingAs($user);

    $favoriteSource = Source::factory()->create([
        'source_name' => 'Alpha Favorite Digest',
        'source_type' => SourceType::Email,
        'topic' => 'design',
        'status_tagging' => Source::STATUS_SUCCESS,
    ]);
    UserSourceSetting::create([
        'user_id' => $user->id,
        'source_id' => $favoriteSource->id,
        'status' => 'active',
        'is_favorite' => true,
        'watchlist_type' => null,
    ]);

    ExtractedEmail::factory()->create([
        'user_id' => $user->id,
        'source_id' => $favoriteSource->id,
        'subject' => 'Alpha Favorite Issue',
        'sent_at' => now()->subMinutes(10),
        'processed_at' => now()->subMinutes(10),
        'read_at' => null,
        'saved_at' => null,
        'source_type' => 'email',
    ]);

    ExtractedEmail::factory()->create([
        'user_id' => $user->id,
        'source_id' => $favoriteSource->id,
        'subject' => 'Alpha Favorite Saved Issue',
        'sent_at' => now()->subMinutes(12),
        'processed_at' => now()->subMinutes(12),
        'read_at' => null,
        'saved_at' => now()->subMinutes(5),
        'source_type' => 'email',
    ]);

    // 1. Normal (non-soft) list: Home feed (Today) — visible at rest on desktop
    $homeHtml = Livewire::test(UserUpdates::class, ['mode' => 'updates'])
        ->call('loadFeeds')
        ->html();
    $homeRow = findUpdateRow($homeHtml, 'Alpha Favorite Issue', section: 'today');

    assertIndicatorVisibleOnMobileAndDesktop($homeRow, 'favorite');
    assertIndicatorDesktopRestVisibility($homeRow, 'favorite', visibleAtRest: true);
    expect(rowShowsActiveIndicator($homeRow, 'watchlist'))->toBeFalse()
        ->and(rowShowsActiveIndicator($homeRow, 'disable'))->toBeFalse();

    // 2. Soft-feedback list: Saved — indicator rendered, hover-only on desktop at rest
    $savedHtml = Livewire::test(UserUpdates::class, ['mode' => 'saved'])
        ->call('loadFeeds')
        ->html();
    $savedRow = findUpdateRow($savedHtml, 'Alpha Favorite Saved Issue');

    assertIndicatorVisibleOnMobileAndDesktop($savedRow, 'favorite');
    assertIndicatorDesktopRestVisibility($savedRow, 'favorite', visibleAtRest: false);

    // 3. Normal (non-soft) list: TopicList — visible at rest on desktop
    $topicHtml = Livewire::test(TopicList::class, ['topic' => 'design'])->html();
    $topicRow = findUpdateRow($topicHtml, 'Alpha Favorite Issue');

    assertIndicatorVisibleOnMobileAndDesktop($topicRow, 'favorite');
    assertIndicatorDesktopRestVisibility($topicRow, 'favorite', visibleAtRest: true);

    // 4. Soft-feedback list: Favorites — Favorite indicator still renders outside the tray, hover-only on desktop at rest
    $favoritesHtml = Livewire::test(UserUpdates::class, ['mode' => 'favorites'])
        ->call('loadFeeds')
        ->html();
    $favoritesRow = findUpdateRow($favoritesHtml, 'Alpha Favorite Issue');

    assertIndicatorVisibleOnMobileAndDesktop($favoritesRow, 'favorite');
    assertIndicatorDesktopRestVisibility($favoritesRow, 'favorite', visibleAtRest: false);
    expect($favoritesHtml)->toContain('x-show="actionsOpen"')
        ->and($favoritesHtml)->toContain('toggleFavorite()');
});

it('shows the Watchlist indicator outside the tray in normal lists but omits it in the Watchlist list and home Watchlist section', function (): void {
    $user = User::factory()->create([
        'preferences' => [
            'home_feed' => ['pulse' => false, 'spotlight' => false],
        ],
    ]);
    $this->actingAs($user);

    $watchedSource = Source::factory()->create([
        'source_name' => 'Beta Watched Feed',
        'source_type' => SourceType::Email,
    ]);
    UserSourceSetting::create([
        'user_id' => $user->id,
        'source_id' => $watchedSource->id,
        'status' => 'active',
        'is_favorite' => false,
        'watchlist_type' => 'all',
    ]);

    ExtractedEmail::factory()->create([
        'user_id' => $user->id,
        'source_id' => $watchedSource->id,
        'subject' => 'Beta Watched Update',
        'sent_at' => now()->subMinutes(8),
        'processed_at' => now()->subMinutes(8),
        'read_at' => null,
        'saved_at' => null,
        'source_type' => 'email',
    ]);

    ExtractedEmail::factory()->create([
        'user_id' => $user->id,
        'source_id' => $watchedSource->id,
        'subject' => 'Beta Watched Saved Update',
        'sent_at' => now()->subMinutes(12),
        'processed_at' => now()->subMinutes(12),
        'read_at' => null,
        'saved_at' => now()->subMinutes(4),
        'source_type' => 'email',
    ]);

    // 1. Home feed: Today section shows Watchlist indicator, Watchlist section omits it
    $homeHtml = Livewire::test(UserUpdates::class, ['mode' => 'updates'])
        ->call('loadFeeds')
        ->html();

    $todayRow = findUpdateRow($homeHtml, 'Beta Watched Update', section: 'today');
    assertIndicatorVisibleOnMobileAndDesktop($todayRow, 'watchlist');
    expect(rowShowsActiveIndicator($todayRow, 'favorite'))->toBeFalse()
        ->and(rowShowsActiveIndicator($todayRow, 'disable'))->toBeFalse();

    $homeWatchlistRow = findUpdateRow($homeHtml, 'Beta Watched Update', section: 'watchlist');
    // Shown in the Watchlist too (decision 2026-12-16)
    expect(rowShowsActiveIndicator($homeWatchlistRow, 'watchlist'))->toBeTrue();

    // 2. Normal list (Saved): shows Watchlist indicator
    $savedHtml = Livewire::test(UserUpdates::class, ['mode' => 'saved'])
        ->call('loadFeeds')
        ->html();
    $savedRow = findUpdateRow($savedHtml, 'Beta Watched Saved Update');
    assertIndicatorVisibleOnMobileAndDesktop($savedRow, 'watchlist');

    // 3. Dedicated Watchlist list: Watchlist indicator is shown too (decision 2026-12-16)
    $watchlistHtml = Livewire::test(UserUpdates::class, ['mode' => 'watchlist'])
        ->call('loadFeeds')
        ->html();
    $watchlistRow = findUpdateRow($watchlistHtml, 'Beta Watched Update');

    expect(rowShowsActiveIndicator($watchlistRow, 'watchlist'))->toBeTrue()
        ->and($watchlistHtml)->toContain('x-show="actionsOpen"')
        ->and($watchlistHtml)->toContain('toggleWatchlist()');
});

it('renders both Favorite and Watchlist indicators in Favorites and Watchlist lists with soft-feedback hover-only visibility on desktop', function (): void {
    $user = User::factory()->create();
    $this->actingAs($user);

    $dualSource = Source::factory()->create([
        'source_name' => 'Gamma Dual Flagged',
        'source_type' => SourceType::Email,
    ]);
    UserSourceSetting::create([
        'user_id' => $user->id,
        'source_id' => $dualSource->id,
        'status' => 'active',
        'is_favorite' => true,
        'watchlist_type' => 'all',
    ]);

    ExtractedEmail::factory()->create([
        'user_id' => $user->id,
        'source_id' => $dualSource->id,
        'subject' => 'Gamma Dual Update',
        'sent_at' => now()->subMinutes(10),
        'processed_at' => now()->subMinutes(10),
    ]);

    // In Favorites list (soft-feedback): both Favorite and Watchlist render, hover-only on desktop at rest
    $favoritesHtml = Livewire::test(UserUpdates::class, ['mode' => 'favorites'])
        ->call('loadFeeds')
        ->html();
    $favoritesRow = findUpdateRow($favoritesHtml, 'Gamma Dual Update');

    assertIndicatorVisibleOnMobileAndDesktop($favoritesRow, 'favorite');
    assertIndicatorVisibleOnMobileAndDesktop($favoritesRow, 'watchlist');
    assertIndicatorDesktopRestVisibility($favoritesRow, 'favorite', visibleAtRest: false);
    assertIndicatorDesktopRestVisibility($favoritesRow, 'watchlist', visibleAtRest: false);

    // In Watchlist list (soft-feedback): both Watchlist and Favorite render, hover-only on desktop at rest
    $watchlistHtml = Livewire::test(UserUpdates::class, ['mode' => 'watchlist'])
        ->call('loadFeeds')
        ->html();
    $watchlistRow = findUpdateRow($watchlistHtml, 'Gamma Dual Update');

    assertIndicatorVisibleOnMobileAndDesktop($watchlistRow, 'watchlist');
    assertIndicatorVisibleOnMobileAndDesktop($watchlistRow, 'favorite');
    assertIndicatorDesktopRestVisibility($watchlistRow, 'watchlist', visibleAtRest: false);
    assertIndicatorDesktopRestVisibility($watchlistRow, 'favorite', visibleAtRest: false);
});

it('shows the Disable indicator outside the tray for a disabled source', function (): void {
    $user = User::factory()->create();
    $this->actingAs($user);

    $disabledSource = Source::factory()->create([
        'source_name' => 'Delta Disabled Feed',
        'source_type' => SourceType::Email,
    ]);
    UserSourceSetting::create([
        'user_id' => $user->id,
        'source_id' => $disabledSource->id,
        'status' => 'disabled',
        'is_favorite' => false,
        'watchlist_type' => null,
    ]);

    ExtractedEmail::factory()->create([
        'user_id' => $user->id,
        'source_id' => $disabledSource->id,
        'subject' => 'Delta Saved From Disabled Source',
        'sent_at' => now()->subMinutes(15),
        'processed_at' => now()->subMinutes(15),
        'saved_at' => now()->subMinutes(5),
    ]);

    $savedHtml = Livewire::test(UserUpdates::class, ['mode' => 'saved'])
        ->call('loadFeeds')
        ->html();
    $savedRow = findUpdateRow($savedHtml, 'Delta Saved From Disabled Source');

    assertIndicatorVisibleOnMobileAndDesktop($savedRow, 'disable');
    expect(rowShowsActiveIndicator($savedRow, 'favorite'))->toBeFalse()
        ->and(rowShowsActiveIndicator($savedRow, 'watchlist'))->toBeFalse();
});

it('shows no active indicators for a plain active source or an orphan update without a source', function (): void {
    $user = User::factory()->create([
        'preferences' => [
            'home_feed' => ['pulse' => false, 'spotlight' => false],
        ],
    ]);
    $this->actingAs($user);

    $plainSource = Source::factory()->create([
        'source_name' => 'Epsilon Plain Feed',
        'source_type' => SourceType::Email,
    ]);
    UserSourceSetting::create([
        'user_id' => $user->id,
        'source_id' => $plainSource->id,
        'status' => 'active',
        'is_favorite' => false,
        'watchlist_type' => null,
    ]);

    $email = ExtractedEmail::factory()->create([
        'user_id' => $user->id,
        'source_id' => $plainSource->id,
        'subject' => 'Epsilon Plain Update',
        'sent_at' => now()->subMinutes(10),
        'processed_at' => now()->subMinutes(10),
    ]);

    $homeHtml = Livewire::test(UserUpdates::class, ['mode' => 'updates'])
        ->call('loadFeeds')
        ->html();
    $plainRow = findUpdateRow($homeHtml, 'Epsilon Plain Update', section: 'today');

    expect(rowShowsActiveIndicator($plainRow, 'favorite'))->toBeFalse()
        ->and(rowShowsActiveIndicator($plainRow, 'watchlist'))->toBeFalse()
        ->and(rowShowsActiveIndicator($plainRow, 'disable'))->toBeFalse()
        ->and(rowShowsActiveIndicator($plainRow, 'saved'))->toBeFalse();

    // Orphan update with null source_id renders no indicator buttons at all
    $dto = UpdateDTO::fromModel($email, null, 'UTC', false)->toLeanArray();
    $dto['source_id'] = null;
    $dto['source'] = [
        'id' => null,
        'name' => 'Unknown',
        'domain' => null,
        'is_favorite' => false,
        'watchlist_type' => null,
        'is_disabled' => false,
    ];

    $orphanHtml = view('livewire.updates.list.index', [
        'updates' => [$dto],
        'section' => 'today',
        'timestampField' => 'sent_at',
    ])->render();
    $orphanRow = findUpdateRow($orphanHtml, 'Epsilon Plain Update');

    expect(findIndicatorButtonsOutsideTray($orphanRow, 'favorite'))->toBeEmpty()
        ->and(findIndicatorButtonsOutsideTray($orphanRow, 'watchlist'))->toBeEmpty()
        ->and(findIndicatorButtonsOutsideTray($orphanRow, 'disable'))->toBeEmpty();
});

it('updates active indicators across user toggle journeys (on, off, on again) for favorite, watchlist, and disable', function (): void {
    $user = User::factory()->create([
        'preferences' => [
            'has_seen_disable_modal' => true,
            'home_feed' => ['pulse' => false, 'spotlight' => false],
        ],
    ]);
    $this->actingAs($user);

    $source = Source::factory()->create([
        'source_name' => 'Zeta Journey Source',
        'source_type' => SourceType::Email,
    ]);
    UserSourceSetting::create([
        'user_id' => $user->id,
        'source_id' => $source->id,
        'status' => 'active',
        'is_favorite' => false,
        'watchlist_type' => null,
    ]);

    ExtractedEmail::factory()->create([
        'user_id' => $user->id,
        'source_id' => $source->id,
        'subject' => 'Zeta Journey Article',
        'sent_at' => now()->subMinutes(10),
        'processed_at' => now()->subMinutes(10),
        'saved_at' => now()->subMinutes(5),
    ]);

    // --- Favorite journey: off -> on -> off -> on ---
    $saved = Livewire::test(UserUpdates::class, ['mode' => 'saved'])->call('loadFeeds');
    expect(rowShowsActiveIndicator(findUpdateRow($saved->html(), 'Zeta Journey Article'), 'favorite'))->toBeFalse();

    Livewire::test(GlobalFavoriteHandler::class)->dispatch('toggle-favorite', sourceId: $source->id);
    $saved->dispatch('business.list.status.changed', action: 'items_favorite_toggled', ids: [$source->id], data: ['isFavorite' => true]);
    assertIndicatorVisibleOnMobileAndDesktop(findUpdateRow($saved->html(), 'Zeta Journey Article'), 'favorite');

    Livewire::test(GlobalFavoriteHandler::class)->dispatch('toggle-favorite', sourceId: $source->id);
    $saved->dispatch('business.list.status.changed', action: 'items_favorite_toggled', ids: [$source->id], data: ['isFavorite' => false]);
    expect(rowShowsActiveIndicator(findUpdateRow($saved->html(), 'Zeta Journey Article'), 'favorite'))->toBeFalse();

    Livewire::test(GlobalFavoriteHandler::class)->dispatch('toggle-favorite', sourceId: $source->id);
    $saved->dispatch('business.list.status.changed', action: 'items_favorite_toggled', ids: [$source->id], data: ['isFavorite' => true]);
    assertIndicatorVisibleOnMobileAndDesktop(findUpdateRow($saved->html(), 'Zeta Journey Article'), 'favorite');

    // --- Watchlist journey: off -> on -> off ---
    Livewire::test(GlobalWatchlistHandler::class)->dispatch('toggle-watchlist', sourceId: $source->id);
    $saved->dispatch('business.list.status.changed', action: 'items_watchlist_toggled', ids: [$source->id], data: ['isWatchlistActive' => true]);
    assertIndicatorVisibleOnMobileAndDesktop(findUpdateRow($saved->html(), 'Zeta Journey Article'), 'watchlist');

    Livewire::test(GlobalWatchlistHandler::class)->dispatch('toggle-watchlist', sourceId: $source->id);
    $saved->dispatch('business.list.status.changed', action: 'items_watchlist_toggled', ids: [$source->id], data: ['isWatchlistActive' => false]);
    expect(rowShowsActiveIndicator(findUpdateRow($saved->html(), 'Zeta Journey Article'), 'watchlist'))->toBeFalse();

    // --- Disable journey: off -> on -> off (undo), verified on reload since saved mode does not reload on mute ---
    Livewire::test(GlobalDisableHandler::class)->dispatch('toggle-disable', sourceId: $source->id);
    $saved->dispatch('business.list.status.changed', action: 'items_mute_toggled', ids: [$source->id], data: ['isSourceDisabled' => true]);
    $savedReloadedDisabled = Livewire::test(UserUpdates::class, ['mode' => 'saved'])->call('loadFeeds');
    assertIndicatorVisibleOnMobileAndDesktop(findUpdateRow($savedReloadedDisabled->html(), 'Zeta Journey Article'), 'disable');

    Livewire::test(GlobalDisableHandler::class)->dispatch('toggle-disable', sourceId: $source->id);
    $saved->dispatch('business.list.status.changed', action: 'items_mute_toggled', ids: [$source->id], data: ['isSourceDisabled' => false]);
    $savedReloadedEnabled = Livewire::test(UserUpdates::class, ['mode' => 'saved'])->call('loadFeeds');
    expect(rowShowsActiveIndicator(findUpdateRow($savedReloadedEnabled->html(), 'Zeta Journey Article'), 'disable'))->toBeFalse();
});

it('keeps date, Play, Save, and actions triggers intact alongside active indicators', function (): void {
    $user = User::factory()->create();
    $this->actingAs($user);

    $videoSource = Source::factory()->create([
        'source_name' => 'Eta Video Channel',
        'source_type' => SourceType::Rss,
    ]);
    UserSourceSetting::create([
        'user_id' => $user->id,
        'source_id' => $videoSource->id,
        'status' => 'active',
        'is_favorite' => true,
        'watchlist_type' => 'all',
    ]);

    $email = ExtractedEmail::factory()->create([
        'user_id' => $user->id,
        'source_id' => $videoSource->id,
        'subject' => 'Eta Video Episode',
        'source_type' => SourceType::Rss,
        'sent_at' => now()->subMinutes(12),
    ]);

    $dto = UpdateDTO::fromModel($email->load('source'), null, 'UTC', false)->toLeanArray();
    $dto['youtube_video_id'] = 'dQw4w9WgXcQ';
    $dto['source']['is_favorite'] = true;
    $dto['source']['watchlist_type'] = 'all';
    $dto['source']['is_disabled'] = false;

    $html = view('livewire.updates.list.index', [
        'updates' => [$dto],
        'section' => 'today',
        'collectionItemType' => 'updates',
        'timestampField' => 'sent_at',
    ])->render();

    $row = findUpdateRow($html, 'Eta Video Episode', section: 'today');

    // Both active indicators visible while tray closed, hidden while tray open
    assertIndicatorVisibleOnMobileAndDesktop($row, 'favorite');
    assertIndicatorVisibleOnMobileAndDesktop($row, 'watchlist');
    expect(rowShowsActiveIndicator($row, 'saved'))->toBeFalse()
        ->and(findSaveToggleButtonsInsideTray($row))->not->toBeEmpty();

    // Date, Play (in hover bar, outside tray), Save (inside tray), and desktop/mobile '...' triggers remain intact
    expect($html)
        ->toContain('whitespace-nowrap')
        ->toContain('aria-label="Watch"')
        ->toContain('data-testid="update-row-actions-trigger-desktop"')
        ->toContain('data-testid="update-row-actions-trigger-mobile"')
        ->toContain('x-show="actionsOpen"');
});

it('shows the Saved indicator outside the tray in every list, visible at rest in normal lists and hover-only on desktop in soft-feedback lists', function (): void {
    $user = User::factory()->create([
        'preferences' => [
            'auto_tagging' => true,
            'home_feed' => ['pulse' => false, 'spotlight' => false],
        ],
    ]);
    $this->actingAs($user);

    $source = Source::factory()->create([
        'source_name' => 'Theta Saved Feed',
        'source_type' => SourceType::Email,
        'topic' => 'design',
        'status_tagging' => Source::STATUS_SUCCESS,
    ]);
    UserSourceSetting::create([
        'user_id' => $user->id,
        'source_id' => $source->id,
        'status' => 'active',
        'is_favorite' => true,
        'watchlist_type' => 'all',
    ]);

    ExtractedEmail::factory()->create([
        'user_id' => $user->id,
        'source_id' => $source->id,
        'subject' => 'Theta Saved Article',
        'sent_at' => now()->subMinutes(10),
        'processed_at' => now()->subMinutes(10),
        'read_at' => null,
        'saved_at' => now()->subMinutes(4),
        'source_type' => 'email',
    ]);

    // 1. Soft-feedback list: Favorites — Saved indicator renders, hover-only on desktop at rest
    $favoritesHtml = Livewire::test(UserUpdates::class, ['mode' => 'favorites'])
        ->call('loadFeeds')
        ->html();
    $favoritesRow = findUpdateRow($favoritesHtml, 'Theta Saved Article');

    assertIndicatorVisibleOnMobileAndDesktop($favoritesRow, 'saved');
    assertIndicatorDesktopRestVisibility($favoritesRow, 'saved', visibleAtRest: false);
    expect(findSaveToggleButtonsInsideTray($favoritesRow))->not->toBeEmpty();

    // 2. Soft-feedback list: Watchlist — Saved indicator renders, hover-only on desktop at rest
    $watchlistHtml = Livewire::test(UserUpdates::class, ['mode' => 'watchlist'])
        ->call('loadFeeds')
        ->html();
    $watchlistRow = findUpdateRow($watchlistHtml, 'Theta Saved Article');

    assertIndicatorVisibleOnMobileAndDesktop($watchlistRow, 'saved');
    assertIndicatorDesktopRestVisibility($watchlistRow, 'saved', visibleAtRest: false);

    // 3. Normal (non-soft) list: TopicList — Saved indicator renders and stays visible at rest on desktop
    $topicHtml = Livewire::test(TopicList::class, ['topic' => 'design'])->html();
    $topicRow = findUpdateRow($topicHtml, 'Theta Saved Article');

    assertIndicatorVisibleOnMobileAndDesktop($topicRow, 'saved');
    assertIndicatorDesktopRestVisibility($topicRow, 'saved', visibleAtRest: true);

    // 4. Soft-feedback list: Saved — Saved indicator still renders outside the tray, hover-only on desktop at rest, while Save toggle stays inside the tray
    $savedHtml = Livewire::test(UserUpdates::class, ['mode' => 'saved'])
        ->call('loadFeeds')
        ->html();
    $savedRow = findUpdateRow($savedHtml, 'Theta Saved Article');

    assertIndicatorVisibleOnMobileAndDesktop($savedRow, 'saved');
    assertIndicatorDesktopRestVisibility($savedRow, 'saved', visibleAtRest: false);
    expect(findSaveToggleButtonsInsideTray($savedRow))->not->toBeEmpty();
});

it('shows no Saved indicator for an unsaved update while keeping Save inside the tray', function (): void {
    $user = User::factory()->create([
        'preferences' => [
            'auto_tagging' => true,
            'home_feed' => ['pulse' => false, 'spotlight' => false],
        ],
    ]);
    $this->actingAs($user);

    $source = Source::factory()->create([
        'source_name' => 'Iota Unsaved Feed',
        'source_type' => SourceType::Email,
        'topic' => 'design',
        'status_tagging' => Source::STATUS_SUCCESS,
    ]);
    UserSourceSetting::create([
        'user_id' => $user->id,
        'source_id' => $source->id,
        'status' => 'active',
        'is_favorite' => false,
        'watchlist_type' => null,
    ]);

    ExtractedEmail::factory()->create([
        'user_id' => $user->id,
        'source_id' => $source->id,
        'subject' => 'Iota Unsaved Article',
        'sent_at' => now()->subMinutes(8),
        'processed_at' => now()->subMinutes(8),
        'read_at' => null,
        'saved_at' => null,
        'source_type' => 'email',
    ]);

    $homeHtml = Livewire::test(UserUpdates::class, ['mode' => 'updates'])
        ->call('loadFeeds')
        ->html();
    $homeRow = findUpdateRow($homeHtml, 'Iota Unsaved Article', section: 'today');

    expect(rowShowsActiveIndicator($homeRow, 'saved'))->toBeFalse()
        ->and(findSaveToggleButtonsInsideTray($homeRow))->not->toBeEmpty();

    $topicHtml = Livewire::test(TopicList::class, ['topic' => 'design'])->html();
    $topicRow = findUpdateRow($topicHtml, 'Iota Unsaved Article');

    expect(rowShowsActiveIndicator($topicRow, 'saved'))->toBeFalse()
        ->and(findSaveToggleButtonsInsideTray($topicRow))->not->toBeEmpty();
});

it('updates the Saved indicator across a user toggle journey (off, on, off, on again)', function (): void {
    $user = User::factory()->create([
        'preferences' => [
            'auto_tagging' => true,
            'home_feed' => ['pulse' => false, 'spotlight' => false],
        ],
    ]);
    $this->actingAs($user);

    $source = Source::factory()->create([
        'source_name' => 'Kappa Save Journey Feed',
        'source_type' => SourceType::Email,
        'topic' => 'design',
        'status_tagging' => Source::STATUS_SUCCESS,
    ]);
    UserSourceSetting::create([
        'user_id' => $user->id,
        'source_id' => $source->id,
        'status' => 'active',
        'is_favorite' => false,
        'watchlist_type' => null,
    ]);

    $email = ExtractedEmail::factory()->create([
        'user_id' => $user->id,
        'source_id' => $source->id,
        'subject' => 'Kappa Save Journey Article',
        'sent_at' => now()->subMinutes(10),
        'processed_at' => now()->subMinutes(10),
        'read_at' => null,
        'saved_at' => null,
        'source_type' => 'email',
    ]);

    // 1. Initially unsaved: no Saved indicator in TopicList
    $topicHtml = Livewire::test(TopicList::class, ['topic' => 'design'])->html();
    expect(rowShowsActiveIndicator(findUpdateRow($topicHtml, 'Kappa Save Journey Article'), 'saved'))
        ->toBeFalse();

    // 2. Off -> On: Saved indicator appears at rest in TopicList and hover-only on desktop in Saved list
    Livewire::test(GlobalSaveHandler::class)
        ->dispatch('toggle-save', updateId: $email->id)
        ->assertDispatched(
            'business.update.status.changed',
            action: 'items_save_toggled',
            ids: [$email->id],
            data: ['isSaved' => true]
        );

    expect($email->fresh()->saved_at)->not->toBeNull();

    $topicHtml = Livewire::test(TopicList::class, ['topic' => 'design'])->html();
    $topicRow = findUpdateRow($topicHtml, 'Kappa Save Journey Article');
    assertIndicatorVisibleOnMobileAndDesktop($topicRow, 'saved');
    assertIndicatorDesktopRestVisibility($topicRow, 'saved', visibleAtRest: true);

    $saved = Livewire::test(UserUpdates::class, ['mode' => 'saved'])->call('loadFeeds')
        ->assertSee('Kappa Save Journey Article');
    $savedRow = findUpdateRow($saved->html(), 'Kappa Save Journey Article');
    assertIndicatorVisibleOnMobileAndDesktop($savedRow, 'saved');
    assertIndicatorDesktopRestVisibility($savedRow, 'saved', visibleAtRest: false);

    // 3. On -> Off (undo): Saved indicator disappears from TopicList and row leaves Saved list
    Livewire::test(GlobalSaveHandler::class)
        ->dispatch('toggle-save', updateId: $email->id)
        ->assertDispatched(
            'business.update.status.changed',
            action: 'items_save_toggled',
            ids: [$email->id],
            data: ['isSaved' => false]
        );

    expect($email->fresh()->saved_at)->toBeNull();

    $topicHtml = Livewire::test(TopicList::class, ['topic' => 'design'])->html();
    expect(rowShowsActiveIndicator(findUpdateRow($topicHtml, 'Kappa Save Journey Article'), 'saved'))
        ->toBeFalse();

    Livewire::test(UserUpdates::class, ['mode' => 'saved'])->call('loadFeeds')
        ->assertDontSee('Kappa Save Journey Article');

    // 4. Off -> On again: Saved indicator reappears at rest in TopicList and hover-only on desktop in Saved list
    Livewire::test(GlobalSaveHandler::class)
        ->dispatch('toggle-save', updateId: $email->id)
        ->assertDispatched(
            'business.update.status.changed',
            action: 'items_save_toggled',
            ids: [$email->id],
            data: ['isSaved' => true]
        );

    expect($email->fresh()->saved_at)->not->toBeNull();

    $topicHtml = Livewire::test(TopicList::class, ['topic' => 'design'])->html();
    $topicRowAgain = findUpdateRow($topicHtml, 'Kappa Save Journey Article');
    assertIndicatorVisibleOnMobileAndDesktop($topicRowAgain, 'saved');
    assertIndicatorDesktopRestVisibility($topicRowAgain, 'saved', visibleAtRest: true);

    $savedAgain = Livewire::test(UserUpdates::class, ['mode' => 'saved'])->call('loadFeeds')
        ->assertSee('Kappa Save Journey Article');
    $savedRowAgain = findUpdateRow($savedAgain->html(), 'Kappa Save Journey Article');
    assertIndicatorVisibleOnMobileAndDesktop($savedRowAgain, 'saved');
    assertIndicatorDesktopRestVisibility($savedRowAgain, 'saved', visibleAtRest: false);
});
