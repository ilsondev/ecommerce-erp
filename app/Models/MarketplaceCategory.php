<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['marketplace', 'external_id', 'parent_external_id', 'catalog_category_id', 'name', 'is_leaf', 'settings', 'sync_status', 'synced_at', 'domain_id', 'raw_payload', 'technical_specs'])]
class MarketplaceCategory extends Model
{
    /** @return HasMany<MarketplaceAttribute, $this> */
    public function attributes(): HasMany
    {
        return $this->hasMany(MarketplaceAttribute::class);
    }

    protected function casts(): array
    {
        return ['raw_payload' => 'array', 'technical_specs' => 'array', 'settings' => 'array', 'is_leaf' => 'boolean', 'synced_at' => 'immutable_datetime'];
    }
}
