<?php

namespace App\Policies;

use App\Models\Advertisement;
use App\Models\User;

/**
 * Ownership rules for advertisements (BR-2, REQ-6, REQ-7, REQ-28).
 *
 * Laravel finds this class automatically because it is named
 * <Model>Policy and lives in app/Policies.
 *
 * Role checks ("are you an admin?") are done by middleware.
 * Ownership checks ("is this YOUR ad?") are done here.
 * Administrators moderate ads through the admin panel (Phase 13),
 * so they get no special right to edit other people's ads.
 */
class AdvertisementPolicy
{
    /**
     * Only the owner may edit, and not after an administrator removed the ad.
     */
    public function update(User $user, Advertisement $advertisement): bool
    {
        return (int) $user->id === (int) $advertisement->user_id
            && $advertisement->status !== 'removed';
    }

    /**
     * Only the owner may delete (a soft delete, so it can be undone).
     */
    public function delete(User $user, Advertisement $advertisement): bool
    {
        return (int) $user->id === (int) $advertisement->user_id;
    }
}
