<?php

use Illuminate\Support\Facades\Broadcast;

Broadcast::channel('App.Models.User.{uuid}', function ($user, string $uuid) {
    return (string) $user->getKey() === $uuid;
});
