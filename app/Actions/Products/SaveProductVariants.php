<?php

namespace App\Actions\Products;

use App\Models\CatalogValue;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\Tenant;
use App\Models\User;
use App\Services\CatalogDomains;
use App\Services\Gtin;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class SaveProductVariants
{
    public function __construct(private Gtin $gtin, private CatalogDomains $domains) {}

    /** @param list<array{id?: int|null, sku: string, color?: string|null, size?: string|null, barcode?: string|null, price?: string|null, is_active: bool, color_value_id?: int|null, size_value_id?: int|null}> $rows */
    public function handle(Product $product, User $user, array $rows, ?int $stockDestinationIndex = null): void
    {
        DB::transaction(function () use ($product, $user, $rows, $stockDestinationIndex): void {
            Tenant::query()->lockForUpdate()->findOrFail($product->tenant_id);
            $product = Product::query()->lockForUpdate()->findOrFail($product->id);
            $existing = $product->variants()->get()->keyBy('id');
            $submittedIds = collect($rows)->pluck('id')->filter()->map(fn ($id) => (int) $id);

            if ($submittedIds->diff($existing->keys())->isNotEmpty() || $existing->keys()->diff($submittedIds)->isNotEmpty()) {
                throw ValidationException::withMessages(['variants' => 'A grade foi alterada. Recarregue a página e mantenha as variações existentes; use Inativar para desativá-las.']);
            }

            if (! collect($rows)->contains(fn (array $row) => (bool) $row['is_active'])) {
                throw ValidationException::withMessages(['variants' => 'Mantenha pelo menos uma variação ativa.']);
            }

            if ($existing->isEmpty() && $product->stock_quantity > 0 && (! isset($rows[$stockDestinationIndex ?? -1]) || ! $rows[$stockDestinationIndex]['is_active'])) {
                throw ValidationException::withMessages(['stock_destination_index' => 'Escolha a variação que receberá o saldo atual do produto.']);
            }

            $combinations = [];
            foreach ($rows as $index => $row) {
                $color = filled($row['color'] ?? null) ? trim($row['color']) : null;
                $size = filled($row['size'] ?? null) ? trim($row['size']) : null;
                $key = ProductVariant::combinationKey($color, $size);
                $variant = isset($row['id']) ? $existing->get($row['id']) : null;

                if ($color === null && $size === null) {
                    throw ValidationException::withMessages(["variants.$index.color" => 'Informe ao menos a cor ou o tamanho.']);
                }
                if (in_array($key, $combinations, true)) {
                    throw ValidationException::withMessages(["variants.$index.size" => 'Esta combinação de cor e tamanho está repetida.']);
                }
                if ($variant && $variant->combination_key !== $key) {
                    throw ValidationException::withMessages(["variants.$index.color" => 'Para trocar cor ou tamanho, inative esta variação e adicione outra combinação.']);
                }
                if ($variant && ! $row['is_active'] && $variant->stock_quantity > 0) {
                    throw ValidationException::withMessages(["variants.$index.is_active" => 'Zere o estoque desta variação antes de inativá-la.']);
                }
                $combinations[] = $key;

                if (ProductVariant::query()->where('tenant_id', $product->tenant_id)->where('sku', $row['sku'])->when($variant, fn ($query) => $query->where('id', '!=', $variant->id))->exists()
                    || Product::withTrashed()->where('tenant_id', $product->tenant_id)->where('id', '!=', $product->id)->where('sku', $row['sku'])->exists()) {
                    throw ValidationException::withMessages(["variants.$index.sku" => 'Este SKU já está em uso neste tenant, inclusive em variações inativas.']);
                }

                foreach (['color', 'size'] as $attribute) {
                    $valueId = $row[$attribute.'_value_id'] ?? null;
                    $allowedValues = $row['is_active'] ? $this->domains->values($attribute, $product->catalog_category_id) : CatalogValue::query()->where('attribute', $attribute);
                    if ($valueId !== null && ! $allowedValues->whereKey($valueId)->exists()) {
                        throw ValidationException::withMessages(["variants.$index.{$attribute}_value_id" => 'Selecione um valor padronizado disponível nesta categoria.']);
                    }
                }

                $barcode = $row['barcode'] ?? null;
                $attributes = [
                    'sku' => $row['sku'], 'color' => $color, 'size' => $size,
                    'color_value_id' => $row['color_value_id'] ?? null, 'size_value_id' => $row['size_value_id'] ?? null,
                    'price' => $row['price'] ?? null, 'barcode' => $barcode,
                    'barcode_is_internal' => is_string($barcode) && $this->gtin->isInternal($barcode),
                    'is_active' => $row['is_active'],
                ];
                $variant ??= $product->variants()->make();
                $variant->fill($attributes)->forceFill(['tenant_id' => $product->tenant_id, 'combination_key' => $key])->save();

                if ($existing->isEmpty() && $product->stock_quantity > 0 && $index === $stockDestinationIndex) {
                    $variant->forceFill(['stock_quantity' => $product->stock_quantity])->save();
                    $product->stockMovements()->create([
                        'product_variant_id' => $variant->id, 'user_id' => $user->id,
                        'quantity' => 0, 'balance_after' => $product->stock_quantity,
                        'variant_balance_after' => $product->stock_quantity,
                        'reason' => 'Saldo existente atribuído à grade de variações',
                        'idempotency_key' => Str::uuid()->toString(),
                    ]);
                }
            }
        }, 3);
    }
}
