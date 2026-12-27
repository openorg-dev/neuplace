<?php

it('runs production workers as one small pool in priority order', function () {
    $supervisor = config('horizon.environments.production.supervisor-1');

    expect($supervisor['balance'])->toBeFalse()
        ->and($supervisor['maxProcesses'])->toBe(2)
        ->and($supervisor['queue'][0])->toBe('high')
        ->and($supervisor['queue'])->toContain('default', 'gmail-sync', 'rss-sync', 'icons', 'low', 'long-tasks')
        ->and($supervisor['queue'])->toHaveCount(7);
});
