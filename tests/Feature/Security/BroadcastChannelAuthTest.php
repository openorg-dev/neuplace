<?php

use App\Models\User;
use Illuminate\Support\Facades\Broadcast;

beforeEach(function () {
    config([
        'broadcasting.default' => 'reverb',
        'broadcasting.connections.reverb.key' => 'test-key',
        'broadcasting.connections.reverb.secret' => 'test-secret',
        'broadcasting.connections.reverb.app_id' => 'test-app',
    ]);
    Broadcast::purge('reverb');
    require base_path('routes/channels.php');
});

function authorizeChannel(User $user, string $channel)
{
    return test()->actingAs($user)->post('/broadcasting/auth', [
        'socket_id' => '1234.5678',
        'channel_name' => $channel,
    ]);
}

it('authorizes a user on their own private channels', function (string $channel) {
    $user = User::factory()->create();

    authorizeChannel($user, "private-{$channel}.{$user->id}")->assertOk();
})->with(['integrations', 'sources', 'user', 'App.Models.User']);

it('refuses another user\'s channel', function (string $channel) {
    $user = User::factory()->create();
    $other = User::factory()->create();

    authorizeChannel($user, "private-{$channel}.{$other->id}")->assertForbidden();
})->with(['integrations', 'sources', 'user', 'App.Models.User']);

it('refuses a malformed channel id with 403 instead of a server error', function (string $channel) {
    $user = User::factory()->create();

    authorizeChannel($user, "private-{$channel}.{$user->id}'")->assertForbidden();
})->with(['integrations', 'sources', 'user', 'App.Models.User']);

it('no longer serves the removed security onboarding route', function () {
    $this->actingAs(User::factory()->create())->get('/integrations/security')->assertNotFound();
});
