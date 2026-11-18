<?php

namespace App\Models;

use Database\Factories\CatalogValueFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

#[Fillable(['attribute', 'name', 'normalized_name', 'metadata', 'scope'])]
class CatalogValue extends Model
{
    /** @use HasFactory<CatalogValueFactory> */
    use HasFactory;

    protected function casts(): array
    {
        return ['metadata' => 'array'];
    }

    public static function normalizedName(string $name): string
    {
        return hash('sha256', mb_strtolower(trim($name)));
    }
}
