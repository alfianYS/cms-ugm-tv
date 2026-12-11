<?php

use App\Models\ContentRequest;
use App\Models\User;
use Illuminate\Support\Facades\Broadcast;

Broadcast::channel('users.{userId}', fn (User $user, int $userId): bool => (int) $user->getKey() === $userId);
Broadcast::channel('roles.{role}', function (User $user, string $role): bool {
    if (! in_array($role, ['approver', 'operator', 'admin'], true)) {
        return false;
    }

    return $user->hasRole($role) || ($role === 'approver' && $user->hasRole('admin'));
});
Broadcast::channel('content.{contentRequest}', function (User $user, ContentRequest $contentRequest): bool {
    return (int) $user->getKey() === (int) $contentRequest->user_id
        || $user->hasAnyRole(['approver', 'operator', 'admin']);
});
