<?php

declare(strict_types=1);

use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

it('shows the app name as the title of the login page', function () {
    config(['app.name' => 'Neuplace']);

    $this->get('/login')
        ->assertOk()
        ->assertSee('<title>Neuplace</title>', escape: false);
});
