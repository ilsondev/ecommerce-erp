<?php

namespace Database\Factories;

use App\Models\Product;
use App\Models\ProductVariant;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<ProductVariant> */
class ProductVariantFactory extends Factory
{
    public function definition(): array
    {
        $color = fake()->unique()->colorName();
        $size = 'M';

        return [
            'product_id' => Product::factory(),
            'tenant_id' => fn (array $attributes) => Product::withTrashed()->where('id', $attributes['product_id'])->firstOrFail()->tenant_id,
            'sku' => fake()->unique()->bothify('VAR-####-????'),
            'color' => $color, 'size' => $size,
            'combination_key' => fn (array $attributes) => ProductVariant::combinationKey($attributes['color'], $attributes['size']),
            'is_active' => true,
        ];
    }
}
