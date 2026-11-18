<?php

namespace Database\Factories;

use App\Models\CatalogAttribute;
use App\Models\CatalogCategory;
use App\Models\CatalogValue;
use App\Models\MarketplaceAttribute;
use App\Models\MarketplaceAttributeValue;
use App\Models\MarketplaceCategory;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<CatalogValue> */
class CatalogValueFactory extends Factory
{
    public function configure(): static
    {
        return $this->afterMaking(function (CatalogValue $value): void {
            CatalogAttribute::query()->firstOrCreate(['code' => $value->attribute], ['name' => $value->attribute]);
        });
    }

    public function availableIn(CatalogCategory $category): static
    {
        return $this->afterCreating(function (CatalogValue $value) use ($category): void {
            $remote = MarketplaceCategory::query()->where('catalog_category_id', $category->id)->sole();
            $attribute = MarketplaceAttribute::query()->firstOrCreate(['marketplace_category_id' => $remote->id, 'external_id' => mb_strtoupper($value->attribute)], ['catalog_attribute' => $value->attribute, 'name' => $value->attribute, 'value_type' => 'list', 'tags' => []]);
            MarketplaceAttributeValue::query()->create(['marketplace_attribute_id' => $attribute->id, 'external_id' => 'test-'.$value->id, 'name' => $value->name, 'catalog_value_id' => $value->id]);
        });
    }

    public function definition(): array
    {
        return ['attribute' => 'color', 'name' => fake()->unique()->colorName(), 'normalized_name' => fn (array $attributes) => CatalogValue::normalizedName($attributes['name'])];
    }
}
