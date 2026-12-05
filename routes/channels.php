<?php

use App\Models\User;
use Illuminate\Support\Facades\Broadcast;

/*
 * Ids arrive as raw strings from the channel name; a non-numeric id
 * (e.g. "12'") must be refused with 403, never reach a typed int param (500).
 */
$ownsChannel = fn (User $user, string $id): bool => ctype_digit($id) && $user->id === (int) $id;

Broadcast::channel('App.Models.User.{id}', $ownsChannel);
Broadcast::channel('integrations.{userId}', $ownsChannel);
Broadcast::channel('sources.{userId}', $ownsChannel);
Broadcast::channel('user.{userId}', $ownsChannel);
