<?php

namespace App\Policies;

use App\Models\Screen;
use App\Models\User;

class ScreenPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->hasAnyRole(['operator', 'admin']);
    }

    public function view(User $user, Screen $screen): bool
    {
        return $this->viewAny($user);
    }

    public function create(User $user): bool
    {
        return $user->hasRole('admin');
    }

    public function update(User $user, Screen $screen): bool
    {
        return $user->hasRole('admin');
    }

    public function delete(User $user, Screen $screen): bool
    {
        return $user->hasRole('admin');
    }
}
