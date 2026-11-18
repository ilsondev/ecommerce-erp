<?php

namespace App\Actions\Products;

use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\Tenant;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class SaveProduct
{
    /** @param array<string, mixed> $attributes */
    public function handle(Tenant $tenant, array $attributes, ?Product $product = null): Product
    {
        return DB::transaction(function () use ($tenant, $attributes, $product): Product {
            Tenant::query()->lockForUpdate()->findOrFail($tenant->id);
            if (ProductVariant::query()->where('tenant_id', $tenant->id)->where('sku', $attributes['sku'])
                ->when($product, fn ($query) => $query->where('product_id', '!=', $product->id))->exists()) {
                throw ValidationException::withMessages(['sku' => 'Este SKU já está em uso neste tenant, inclusive em variações inativas.']);
            }
            if ($product) {
                $product = $tenant->products()->lockForUpdate()->findOrFail($product->id);
                $product->update($attributes);

                return $product;
            }

            return $tenant->products()->create($attributes);
        }, 3);
    }
}
