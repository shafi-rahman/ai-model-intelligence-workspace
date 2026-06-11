<?php

use App\Models\User;
use App\Modules\Chat\Models\Chat;
use Illuminate\Support\Facades\Broadcast;

Broadcast::channel('App.Models.User.{id}', function (User $user, string $id) {
    return $user->id === $id;
});

// A user may listen to their own chat's stream. Bypasses the tenant scope (no
// request context during broadcast auth) and checks ownership directly.
Broadcast::channel('chat.{chatId}', function (User $user, string $chatId) {
    return Chat::withoutGlobalScopes()
        ->whereKey($chatId)
        ->where('created_by', $user->id)
        ->exists();
});
