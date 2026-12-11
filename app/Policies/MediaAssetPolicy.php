<?php

namespace App\Policies;

use App\Models\MediaAsset;
use App\Models\User;

class MediaAssetPolicy
{
    public function view(User $user, MediaAsset $asset): bool
    {
        return $user->hasAnyRole(['approver', 'operator', 'admin'])
            || ((int) $asset->contentRequest?->user_id === (int) $user->getKey() && $user->hasRole('pengaju'));
    }
}
