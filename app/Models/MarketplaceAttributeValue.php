<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

#[Fillable(['marketplace_attribute_id', 'external_id', 'name', 'catalog_value_id', 'metadata', 'is_active', 'raw_payload'])]
class MarketplaceAttributeValue extends Model
{
    protected function casts(): array
    {
        return ['raw_payload' => 'array', 'metadata' => 'array', 'is_active' => 'boolean'];
    }
}
