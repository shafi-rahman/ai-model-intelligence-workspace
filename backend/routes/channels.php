<?php

use App\Models\User;
use App\Modules\Chat\Models\Chat;
use App\Modules\Comparison\Models\Comparison;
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

// A user may watch their own comparison's live result stream.
Broadcast::channel('comparison.{comparisonId}', function (User $user, string $comparisonId) {
    return Comparison::withoutGlobalScopes()
        ->whereKey($comparisonId)
        ->where('created_by', $user->id)
        ->exists();
});
