<?php

namespace Database\Factories;

use App\Models\MarketplaceConnection;
use App\Models\Tenant;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<MarketplaceConnection> */
class MarketplaceConnectionFactory extends Factory
{
    public function definition(): array
    {
        return ['tenant_id' => Tenant::factory(), 'marketplace' => 'mercado_livre', 'external_user_id' => (string) fake()->unique()->numberBetween(100000, 999999), 'nickname' => 'Seven', 'access_token' => 'test-token', 'refresh_token' => 'test-refresh', 'expires_at' => now()->addHours(6), 'status' => 'connected', 'connected_at' => now()];
    }
}
