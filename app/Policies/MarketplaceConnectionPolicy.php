<?php

namespace App\Policies;

use App\Enums\TenantRole;
use App\Models\MarketplaceConnection;
use App\Models\Tenant;
use App\Models\User;

class MarketplaceConnectionPolicy
{
    public function viewAny(User $user, Tenant $tenant): bool
    {
        return $user->belongsToTenant($tenant);
    }

    public function create(User $user, Tenant $tenant): bool
    {
        return $user->tenantRole($tenant)?->isAtLeast(TenantRole::Admin) ?? false;
    }

    public function delete(User $user, MarketplaceConnection $connection): bool
    {
        return $this->create($user, $connection->tenant);
    }
}
