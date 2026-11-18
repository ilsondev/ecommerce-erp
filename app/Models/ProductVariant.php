<?php

namespace App\Models;

use Database\Factories\ProductVariantFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['sku', 'color', 'size', 'barcode', 'barcode_is_internal', 'price', 'is_active', 'color_value_id', 'size_value_id'])]
class ProductVariant extends Model
{
    /** @use HasFactory<ProductVariantFactory> */
    use HasFactory;

    /** @return BelongsTo<Product, $this> */
    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    public function effectivePrice(): string
    {
        return $this->price ?? $this->product->price;
    }

    protected function casts(): array
    {
        return ['price' => 'decimal:2', 'stock_quantity' => 'integer', 'is_active' => 'boolean', 'barcode_is_internal' => 'boolean'];
    }

    public static function combinationKey(?string $color, ?string $size): string
    {
        return hash('sha256', json_encode([mb_strtolower(trim($color ?? '')), mb_strtolower(trim($size ?? ''))], JSON_THROW_ON_ERROR));
    }
}
