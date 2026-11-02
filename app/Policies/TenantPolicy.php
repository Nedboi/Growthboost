<?php

namespace App\Policies;

use App\Models\Tenant;
use App\Models\User;

class TenantPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->hasRole('admin') || $user->hasRole('owner');
    }

    public function view(User $user, Tenant $tenant): bool
    {
        // User can view their own tenant
        if ($user->tenant_id === $tenant->id) {
            return true;
        }

        // Admin can view any tenant
        return $user->hasRole('admin');
    }

    public function create(User $user): bool
    {
        return $user->hasRole('admin');
    }

    public function update(User $user, Tenant $tenant): bool
    {
        // Tenant owner can update
        if ($user->tenant_id === $tenant->id && $user->hasRole('owner')) {
            return true;
        }

        // Admin can update any tenant
        return $user->hasRole('admin');
    }

    public function delete(User $user, Tenant $tenant): bool
    {
        // Admin can delete any tenant
        return $user->hasRole('admin');
    }

    public function manageUsers(User $user, Tenant $tenant): bool
    {
        // Owner can manage users
        if ($user->tenant_id === $tenant->id && $user->hasRole('owner')) {
            return true;
        }

        // Admin can manage users
        return $user->hasRole('admin');
    }

    public function manageSubscription(User $user, Tenant $tenant): bool
    {
        // Owner can manage subscriptions
        if ($user->tenant_id === $tenant->id && $user->hasRole('owner')) {
            return true;
        }

        // Admin can manage subscriptions
        return $user->hasRole('admin');
    }
}
