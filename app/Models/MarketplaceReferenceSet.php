<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

#[Fillable(['marketplace', 'code', 'name', 'payload', 'synced_at'])]
class MarketplaceReferenceSet extends Model
{
    protected function casts(): array
    {
        return ['payload' => 'array', 'synced_at' => 'immutable_datetime'];
    }
}
