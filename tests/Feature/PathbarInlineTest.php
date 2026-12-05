<?php

use Illuminate\Support\Facades\Blade;

/**
 * The inline breadcrumb (next to the back arrow) once rendered an empty root:
 * wrapping the <x-ui.floating-bar> tag in @unless dropped its slot.
 */
it('renders the breadcrumb items both inline and in the floating bar', function (bool $inline) {
    $html = Blade::render('<x-viewer.pathbar mode="desktop" :inline="$inline" />', ['inline' => $inline]);

    expect($html)
        ->toContain('x-for="(node, i) in visibleItems"')
        ->toContain('layerLabel(node.item)');
})->with([true, false]);

it('renders vertical inline pathbar stacked top-to-bottom with a 3-row cap plus … and full-width truncation', function () {
    $html = Blade::render('<x-viewer.pathbar mode="desktop" :inline="true" layout="vertical" />');

    expect($html)
        ->toContain('flex-col items-start gap-1 w-full')
        ->toContain('this.n > 3')
        ->toContain('this.stack.slice(0, this.n - 3)')
        ->toContain('w-full justify-start!')
        ->toContain('truncate block capitalize')
        ->not->toContain('phosphor-caret-right');
});

it('keeps the Alpine x-data attribute intact (no stray double quote inside)', function (string $layout, bool $inline) {
    $html = Blade::render('<x-viewer.pathbar mode="desktop" :inline="$inline" :layout="$layout" />', compact('inline', 'layout'));

    // A double quote inside x-data closes the attribute early and prints the script as page text.
    expect($html)->toMatch('/x-data="[^"]*"\s+class="/s');
})->with([
    ['vertical', true],
    ['horizontal', true],
    ['horizontal', false],
]);
