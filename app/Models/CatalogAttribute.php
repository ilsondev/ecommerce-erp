<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['code', 'name', 'description', 'data_type'])]
class CatalogAttribute extends Model
{
    protected $primaryKey = 'code';

    public $incrementing = false;

    protected $keyType = 'string';

    /** @return HasMany<CatalogValue, $this> */
    public function values(): HasMany
    {
        return $this->hasMany(CatalogValue::class, 'attribute', 'code');
    }
}
