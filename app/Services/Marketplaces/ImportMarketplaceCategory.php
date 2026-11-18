<?php

namespace App\Services\Marketplaces;

use App\Models\CatalogAttribute;
use App\Models\CatalogCategory;
use App\Models\CatalogValue;
use App\Models\MarketplaceAttribute;
use App\Models\MarketplaceAttributeValue;
use App\Models\MarketplaceCategory;
use Illuminate\Support\Facades\DB;
use UnexpectedValueException;

class ImportMarketplaceCategory
{
    /** @param array<string, mixed> $data
     * @param  list<array<string, mixed>>  $attributes
     */
    public function handle(string $marketplace, array $data, array $attributes): void
    {
        $externalId = $data['id'] ?? null;
        if (! is_string($externalId) || ! is_string($data['name'] ?? null) || ! is_array($data['children_categories'] ?? null)) {
            throw new UnexpectedValueException('Categoria retornada pelo marketplace é inválida.');
        }
        $children = $data['children_categories'];
        $path = $data['path_from_root'] ?? [];
        DB::transaction(function () use ($data, $children, $attributes, $path, $marketplace, $externalId): void {
            $category = MarketplaceCategory::query()->firstOrNew(['marketplace' => $marketplace, 'external_id' => $externalId]);
            if (! $category->catalog_category_id && $marketplace === 'mercado_livre') {
                $parentId = count($path) > 1 ? $path[count($path) - 2]['id'] : null;
                $parent = $parentId ? MarketplaceCategory::query()->where('marketplace', $marketplace)->where('external_id', $parentId)->first() : null;
                $canonical = CatalogCategory::query()->create(['name' => $data['name'], 'parent_id' => $parent?->catalog_category_id]);
                $category->catalog_category_id = $canonical->id;
            }
            $category->fill([
                'name' => $data['name'], 'is_leaf' => $children === [], 'settings' => $data['settings'] ?? [],
                'parent_external_id' => count($path) > 1 ? $path[count($path) - 2]['id'] : null,
                'sync_status' => 'ready', 'synced_at' => now(), 'raw_payload' => $data, 'domain_id' => $data['settings']['catalog_domain'] ?? null,
            ])->save();
            MarketplaceAttribute::query()->where('marketplace_category_id', $category->id)->update(['is_active' => false]);
            foreach ($attributes as $attribute) {
                if (! is_string($attribute['id'] ?? null) || ! is_string($attribute['name'] ?? null)) {
                    throw new UnexpectedValueException('Atributo retornado pelo marketplace é inválido.');
                }
                $stored = MarketplaceAttribute::query()->firstOrNew([
                    'marketplace_category_id' => $category->id, 'external_id' => $attribute['id'],
                ]);
                if ($marketplace === 'mercado_livre') {
                    CatalogAttribute::query()->firstOrCreate(['code' => mb_strtolower($attribute['id'])], ['name' => $attribute['name'], 'description' => is_string($attribute['hint'] ?? null) ? $attribute['hint'] : null, 'data_type' => $attribute['value_type'] ?? 'string']);
                }
                if (! $stored->exists && $marketplace === 'mercado_livre') {
                    $stored->catalog_attribute = mb_strtolower($attribute['id']);
                }
                $stored->fill(['name' => $attribute['name'], 'value_type' => $attribute['value_type'] ?? 'string', 'tags' => $attribute['tags'] ?? [], 'is_active' => true, 'raw_payload' => $attribute, 'description' => is_string($attribute['hint'] ?? null) ? $attribute['hint'] : null, 'hierarchy' => $attribute['hierarchy'] ?? null, 'attribute_group_id' => $attribute['attribute_group_id'] ?? null, 'attribute_group_name' => $attribute['attribute_group_name'] ?? null, 'relevance' => $attribute['relevance'] ?? null, 'value_max_length' => $attribute['value_max_length'] ?? null, 'allowed_units' => $attribute['allowed_units'] ?? []])->save();
                MarketplaceAttributeValue::query()->where('marketplace_attribute_id', $stored->id)->update(['is_active' => false]);
                $scope = in_array($attribute['id'], ['COLOR', 'MAIN_COLOR', 'GENDER'], true) ? '' : ($data['settings']['catalog_domain'] ?? 'category:'.$externalId);
                $this->syncValues($marketplace, $stored, $attribute['values'] ?? [], $scope);
            }
        }, 3);
    }

    /** @param list<array<string, mixed>> $values */
    private function syncValues(string $marketplace, MarketplaceAttribute $attribute, array $values, string $scope): void
    {
        $now = now();
        $code = mb_strtolower($attribute->external_id);
        $canonicalRows = [];
        $hashes = [];
        foreach ($values as $value) {
            if (! isset($value['id'], $value['name']) || ! is_string($value['name'])) {
                throw new UnexpectedValueException('Valor retornado pelo marketplace é inválido.');
            }
            $hash = CatalogValue::normalizedName($value['name']);
            $hashes[] = $hash;
            $canonicalRows[] = ['attribute' => $code, 'scope' => $scope, 'normalized_name' => $hash, 'name' => $value['name'], 'metadata' => json_encode($value['metadata'] ?? [], JSON_THROW_ON_ERROR), 'created_at' => $now, 'updated_at' => $now];
        }
        $canonicalIds = [];
        if ($marketplace === 'mercado_livre') {
            foreach (array_chunk($canonicalRows, 100) as $chunk) {
                CatalogValue::query()->insertOrIgnore($chunk);
            }
            foreach (array_chunk(array_unique($hashes), 500) as $chunk) {
                foreach (CatalogValue::query()->where('attribute', $code)->where('scope', $scope)->whereIn('normalized_name', $chunk)->pluck('id', 'normalized_name') as $hash => $id) {
                    $canonicalIds[$hash] = $id;
                }
            }
        }
        $rows = [];
        foreach ($values as $value) {
            $rows[] = [
                'marketplace_attribute_id' => $attribute->id, 'external_id' => (string) $value['id'], 'name' => $value['name'],
                'catalog_value_id' => $canonicalIds[CatalogValue::normalizedName($value['name'])] ?? null,
                'metadata' => json_encode($value['metadata'] ?? [], JSON_THROW_ON_ERROR), 'raw_payload' => json_encode($value, JSON_THROW_ON_ERROR),
                'is_active' => true, 'created_at' => $now, 'updated_at' => $now,
            ];
        }
        foreach (array_chunk($rows, 100) as $chunk) {
            MarketplaceAttributeValue::query()->upsert($chunk, ['marketplace_attribute_id', 'external_id'], ['name', 'metadata', 'raw_payload', 'is_active', 'updated_at']);
        }
    }
}
