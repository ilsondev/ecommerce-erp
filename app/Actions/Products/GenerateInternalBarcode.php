<?php

namespace App\Actions\Products;

use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\Tenant;
use App\Services\Gtin;
use Random\Randomizer;
use RuntimeException;

class GenerateInternalBarcode
{
    public function __construct(private Gtin $gtin, private Randomizer $randomizer) {}

    public function handle(Tenant $tenant): string
    {
        for ($attempt = 0; $attempt < 20; $attempt++) {
            $body = '04'.str_pad((string) $this->randomizer->getInt(0, 9999999999), 10, '0', STR_PAD_LEFT);
            $barcode = $body.$this->gtin->checkDigit($body);

            if (! Product::withTrashed()->whereBelongsTo($tenant)->where('barcode', $barcode)->exists() && ! ProductVariant::query()->where('tenant_id', $tenant->id)->where('barcode', $barcode)->exists()) {
                return $barcode;
            }
        }

        throw new RuntimeException('Não foi possível gerar um código interno disponível. Tente novamente.');
    }
}
