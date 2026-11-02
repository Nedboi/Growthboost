<?php

namespace App\Policies;

use App\Models\ConnectedWebsite;
use App\Models\User;

/**
 * Store connection (ConnectedWebsite) authorization.
 *
 * A user may only manage store connections that belong to their own
 * tenant — a shared email address never grants access to another
 * tenant's store records.
 */
class ConnectedWebsitePolicy
{
    public function viewAny(User $user): bool
    {
        return $this->owns($user, null);
    }

    public function create(User $user): bool
    {
        return $this->owns($user, null);
    }

    public function update(User $user, ConnectedWebsite $connectedWebsite): bool
    {
        return $this->owns($user, $connectedWebsite);
    }

    public function delete(User $user, ConnectedWebsite $connectedWebsite): bool
    {
        return $this->owns($user, $connectedWebsite);
    }

    public function sync(User $user, ConnectedWebsite $connectedWebsite): bool
    {
        return $this->owns($user, $connectedWebsite);
    }

    public function test(User $user, ConnectedWebsite $connectedWebsite): bool
    {
        return $this->owns($user, $connectedWebsite);
    }

    protected function owns(User $user, ?ConnectedWebsite $connectedWebsite): bool
    {
        if ($user->tenant_id === null) {
            return false;
        }

        if ($connectedWebsite === null) {
            return true;
        }

        return (int) $user->tenant_id === (int) $connectedWebsite->tenant_id;
    }
}
