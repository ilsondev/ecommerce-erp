<?php

namespace Database\Factories;

use App\Models\CatalogCategory;
use App\Models\MarketplaceCategory;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<CatalogCategory> */
class CatalogCategoryFactory extends Factory
{
    public function published(): static
    {
        return $this->afterCreating(function (CatalogCategory $category): void {
            MarketplaceCategory::query()->create(['marketplace' => 'mercado_livre', 'external_id' => 'MLB'.$category->id, 'catalog_category_id' => $category->id, 'name' => $category->name, 'is_leaf' => true, 'sync_status' => 'ready']);
        });
    }

    public function definition(): array
    {
        return ['name' => fake()->words(2, true)];
    }
}
