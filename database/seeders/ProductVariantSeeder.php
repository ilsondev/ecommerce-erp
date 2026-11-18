<?php

namespace Database\Seeders;

use App\Models\Product;
use App\Models\ProductVariant;
use Illuminate\Database\Seeder;

class ProductVariantSeeder extends Seeder
{
    public function run(): void
    {
        $product = Product::factory()->create(['name' => 'Legging Essential', 'price' => '99.90']);
        foreach (['Preto', 'Azul'] as $color) {
            foreach (['P', 'M', 'G'] as $size) {
                ProductVariant::factory()->for($product)->create([
                    'color' => $color, 'size' => $size,
                    'combination_key' => ProductVariant::combinationKey($color, $size),
                ]);
            }
        }
    }
}
