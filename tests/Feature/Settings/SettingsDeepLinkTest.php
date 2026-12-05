<?php

use App\Models\User;

/**
 * Every settings section shown in the viewer must survive a reload of its own URL
 * (/settings/<section>); the route whitelist once missed `aside` and reload gave 404.
 */
test('every settings section url loads on reload', function () {
    preg_match_all(
        "/x-show=\"active === '([a-z-]+)'\"/",
        file_get_contents(resource_path('views/settings/viewer.blade.php')),
        $matches,
    );
    $sections = array_unique($matches[1]);

    expect($sections)->toContain('aside');

    $user = User::factory()->create(['email_verified_at' => now()]);

    foreach ($sections as $section) {
        $this->actingAs($user)->get("/settings/{$section}")->assertOk();
    }
});
