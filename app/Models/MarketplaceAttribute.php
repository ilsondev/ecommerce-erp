<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

#[Fillable(['marketplace_category_id', 'external_id', 'name', 'value_type', 'tags', 'is_active', 'catalog_attribute', 'description', 'hierarchy', 'attribute_group_id', 'attribute_group_name', 'relevance', 'value_max_length', 'allowed_units', 'raw_payload'])]
class MarketplaceAttribute extends Model
{
    protected function casts(): array
    {
        return ['allowed_units' => 'array', 'raw_payload' => 'array', 'tags' => 'array', 'is_active' => 'boolean'];
    }
}
