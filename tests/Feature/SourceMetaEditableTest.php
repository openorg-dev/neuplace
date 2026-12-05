<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Blade;

/**
 * In Blade, editable="false" passes a non-empty string which casts to true via (bool);
 * source list rows must not be editable.
 */
function sourceMetaEditableFlag(string $markup): string
{
    $html = Blade::render($markup);

    expect($html)->toContain('sourceMeta(');

    preg_match('/sourceMeta\((.*?)\)/s', $html, $matches);
    $arguments = array_map(trim(...), explode(',', $matches[1]));

    // 4th argument: sourceMeta(name, domain, id, editable, …)
    return $arguments[3];
}

it('treats the string "false" as off, not as a non-empty string', function () {
    expect(sourceMetaEditableFlag('<x-sources.meta name="Acme" id="7" editable="false" />'))
        ->toBe('false');
});

it('still turns editing on when the attribute is there on its own', function () {
    expect(sourceMetaEditableFlag('<x-sources.meta name="Acme" id="7" editable />'))
        ->toBe('true');
});

it('leaves editing off by default', function () {
    expect(sourceMetaEditableFlag('<x-sources.meta name="Acme" id="7" />'))
        ->toBe('false');
});
