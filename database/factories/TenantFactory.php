<?php

namespace Database\Factories;

use App\Models\Tenant;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<Tenant>
 */
class TenantFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $name = fake()->unique()->company();

        return [
            'name' => $name,
            'slug' => Str::slug($name),
            'is_personal' => false,
            'tax_rate' => '4.00',
            'ml_classic_fee_rate' => '12.00',
            'ml_premium_fee_rate' => '17.00',
            'ml_free_shipping_threshold' => '79.00',
            'ml_fixed_fee_below_threshold' => '6.50',
            'ml_free_shipping_cost' => '21.00',
            'default_packaging_cost' => '1.50',
            'default_target_margin' => '15.00',
        ];
    }

    /**
     * Indicate that the tenant is a personal tenant.
     */
    public function personal(): static
    {
        return $this->state(fn (array $attributes) => [
            'is_personal' => true,
        ]);
    }

    /**
     * Indicate that the tenant has been deleted.
     */
    public function trashed(): static
    {
        return $this->state(fn (array $attributes) => [
            'deleted_at' => now(),
        ]);
    }
}
