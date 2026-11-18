<?php

namespace App\Models;

use Database\Factories\MarketplaceConnectionFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['marketplace', 'external_user_id', 'nickname', 'access_token', 'refresh_token', 'expires_at', 'status', 'scope', 'connected_at'])]
class MarketplaceConnection extends Model
{
    /** @use HasFactory<MarketplaceConnectionFactory> */
    use HasFactory;

    protected $hidden = ['access_token', 'refresh_token'];

    protected function casts(): array
    {
        return ['access_token' => 'encrypted', 'refresh_token' => 'encrypted', 'expires_at' => 'immutable_datetime', 'connected_at' => 'immutable_datetime'];
    }

    /** @return BelongsTo<Tenant, $this> */
    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }
}
