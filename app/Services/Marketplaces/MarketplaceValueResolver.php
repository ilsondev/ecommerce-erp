<?php

namespace App\Services\Marketplaces;

use App\Models\MarketplaceAttribute;
use App\Models\MarketplaceAttributeValue;
use App\Models\MarketplaceCategory;
use Illuminate\Validation\ValidationException;

class MarketplaceValueResolver
{
    /** @return array{category_id: string, attribute_id: string, value_id: string, value_name: string} */
    public function resolve(string $marketplace, int $catalogCategoryId, string $attribute, int $catalogValueId): array
    {
        $categories = MarketplaceCategory::query()->where('marketplace', $marketplace)
            ->where('catalog_category_id', $catalogCategoryId)->where('is_leaf', true)->where('sync_status', 'ready')->get();
        if ($categories->count() !== 1) {
            throw ValidationException::withMessages(['catalog_category_id' => 'A categoria ainda não possui um vínculo único disponível para este marketplace.']);
        }
        $category = $categories->sole();
        $attributes = MarketplaceAttribute::query()->where('marketplace_category_id', $category->id)->where('catalog_attribute', mb_strtolower($attribute))->where('is_active', true)->get();
        $values = MarketplaceAttributeValue::query()->whereIn('marketplace_attribute_id', $attributes->modelKeys())
            ->where('catalog_value_id', $catalogValueId)->where('is_active', true)->get();
        if ($values->count() !== 1) {
            throw ValidationException::withMessages(['domain_value' => 'Este valor ainda não possui um vínculo único aceito na categoria deste marketplace.']);
        }
        $value = $values->sole();

        return ['category_id' => $category->external_id, 'attribute_id' => $attributes->firstWhere('id', $value->marketplace_attribute_id)->external_id, 'value_id' => $value->external_id, 'value_name' => $value->name];
    }
}
