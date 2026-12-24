<?php

use App\Models\User;
use Illuminate\Support\Facades\Broadcast;

Broadcast::channel('App.Models.User.{id}', function (User $user, string|int $id): bool {
    return (string) $user->id === (string) $id;
});
