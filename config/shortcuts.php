<?php

return [
    /*
    |--------------------------------------------------------------------------
    | Keyboard Shortcuts
    |--------------------------------------------------------------------------
    |
    | Single source of truth for application keyboard shortcuts.
    | - 'modifier' => 'mod' maps to ⌘ (metaKey) on Mac and Ctrl (ctrlKey) elsewhere.
    | - 'otherModifier' replaces Ctrl off the Mac when the OS keeps Ctrl+key.
    | - 'close' (Escape) is handled by resources/js/app.js (handleEscape / closeAll)
    |   and listed here for display and tooltip hints.
    |
    */

    [
        'id' => 'search',
        'key' => 'k',
        'modifier' => 'mod',
        'label' => 'Search',
    ],
    [
        'id' => 'settings',
        'key' => ',',
        'modifier' => 'mod',
        'label' => 'Open settings',
    ],
    [
        'id' => 'close',
        'key' => 'Escape',
        'modifier' => null,
        'label' => 'Close the top layer',
    ],
    [
        // Handled by resources/js/app.js (Shift, Cmd or Ctrl + Escape → closeAll).
        // Shown as Shift Esc off the Mac: Windows keeps Ctrl+Esc for the Start menu.
        'id' => 'close-all',
        'key' => 'Escape',
        'modifier' => 'mod',
        'otherModifier' => 'shift',
        'label' => 'Close all layers',
    ],
];
