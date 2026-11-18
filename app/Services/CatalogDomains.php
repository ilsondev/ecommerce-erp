<?php

namespace App\Services;

use App\Models\CatalogCategory;
use App\Models\CatalogValue;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

class CatalogDomains
{
    /** @return Collection<int, array{id: int, name: string}> */
    public function categories(string $search = '', ?int $selectedId = null): Collection
    {
        return CatalogCategory::query()->with('parent.parent.parent.parent.parent.parent.parent')->where(function (Builder $query) use ($search, $selectedId): void {
            $query->whereIn('id', function ($query): void {
                $query->select('catalog_category_id')->from('marketplace_categories')->where('is_leaf', true)->where('sync_status', 'ready');
            })->when($search !== '', fn (Builder $query) => $query->where('name', 'like', '%'.$search.'%'));
            if ($selectedId !== null) {
                $query->orWhere('id', $selectedId);
            }
        })->orderByRaw('CASE WHEN id = ? THEN 0 ELSE 1 END', [$selectedId ?? 0])->orderBy('name')->limit(50)->get(['id', 'name', 'parent_id'])->map(function (CatalogCategory $category): array {
            $names = [$category->name];
            $parent = $category->parent;
            while ($parent) {
                array_unshift($names, $parent->name);
                $parent = $parent->relationLoaded('parent') ? $parent->parent : null;
            }

            return ['id' => $category->id, 'name' => implode(' / ', $names)];
        });
    }

    /** @return Builder<CatalogValue> */
    public function values(string $attribute, ?int $categoryId): Builder
    {
        return CatalogValue::query()->where('attribute', $attribute)->whereIn('id', function ($query) use ($categoryId): void {
            $query->select('values.catalog_value_id')->from('marketplace_attribute_values as values')
                ->join('marketplace_attributes as attributes', 'attributes.id', '=', 'values.marketplace_attribute_id')
                ->join('marketplace_categories as categories', 'categories.id', '=', 'attributes.marketplace_category_id')
                ->where('values.is_active', true)->where('attributes.is_active', true)->where('categories.sync_status', 'ready')
                ->when($categoryId !== null, fn ($query) => $query->where('categories.catalog_category_id', $categoryId));
        })->orderBy('name');
    }
}
