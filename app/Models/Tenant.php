<?php

namespace App\Models;

use App\Concerns\GeneratesUniqueTenantSlugs;
use App\Enums\TenantRole;
use Database\Factories\TenantFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property string $name
 * @property string $slug
 * @property bool $is_personal
 * @property string $tax_rate
 * @property string $ml_classic_fee_rate
 * @property string $ml_premium_fee_rate
 * @property string $ml_free_shipping_threshold
 * @property string $ml_fixed_fee_below_threshold
 * @property string $ml_free_shipping_cost
 * @property string $default_packaging_cost
 * @property string $default_target_margin
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property Carbon|null $deleted_at
 * @property-read Collection<int, TenantInvitation> $invitations
 * @property-read Collection<int, Membership> $memberships
 * @property-read Collection<int, User> $members
 */
#[Fillable([
    'name',
    'slug',
    'is_personal',
    'tax_rate',
    'ml_classic_fee_rate',
    'ml_premium_fee_rate',
    'ml_free_shipping_threshold',
    'ml_fixed_fee_below_threshold',
    'ml_free_shipping_cost',
    'default_packaging_cost',
    'default_target_margin',
])]
class Tenant extends Model
{
    /** @use HasFactory<TenantFactory> */
    use GeneratesUniqueTenantSlugs, HasFactory, SoftDeletes;

    /**
     * The model's default values for attributes.
     *
     * @var array<string, mixed>
     */
    protected $attributes = [
        'tax_rate' => '4.00',
        'ml_classic_fee_rate' => '12.00',
        'ml_premium_fee_rate' => '17.00',
        'ml_free_shipping_threshold' => '79.00',
        'ml_fixed_fee_below_threshold' => '6.50',
        'ml_free_shipping_cost' => '21.00',
        'default_packaging_cost' => '1.50',
        'default_target_margin' => '15.00',
    ];

    /**
     * Bootstrap the model and its traits.
     */
    protected static function boot(): void
    {
        parent::boot();

        static::creating(function (Tenant $tenant) {
            if (empty($tenant->slug)) {
                $tenant->slug = static::generateUniqueTenantSlug($tenant->name);
            }
        });

        static::updating(function (Tenant $tenant) {
            if ($tenant->isDirty('name')) {
                $tenant->slug = static::generateUniqueTenantSlug($tenant->name, $tenant->id);
            }
        });
    }

    /**
     * Get the tenant owner.
     */
    public function owner(): ?Model
    {
        return $this->members()
            ->wherePivot('role', TenantRole::Owner->value)
            ->first();
    }

    /**
     * Get all members of this tenant.
     *
     * @return BelongsToMany<User, $this, Membership, 'pivot'>
     */
    public function members(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'tenant_members', 'tenant_id', 'user_id')
            ->using(Membership::class)
            ->withPivot(['role'])
            ->withTimestamps();
    }

    /**
     * Get all memberships for this tenant.
     *
     * @return HasMany<Membership, $this>
     */
    public function memberships(): HasMany
    {
        return $this->hasMany(Membership::class);
    }

    /**
     * Get all invitations for this tenant.
     *
     * @return HasMany<TenantInvitation, $this>
     */
    public function invitations(): HasMany
    {
        return $this->hasMany(TenantInvitation::class);
    }

    /** @return HasMany<MarketplaceConnection, $this> */
    public function connections(): HasMany
    {
        return $this->hasMany(MarketplaceConnection::class);
    }

    /** @return HasMany<Product, $this> */
    public function products(): HasMany
    {
        return $this->hasMany(Product::class);
    }

    /**
     * Get the pricing settings for this tenant.
     *
     * @return array{
     *     tax_rate: string,
     *     ml_classic_fee_rate: string,
     *     ml_premium_fee_rate: string,
     *     ml_free_shipping_threshold: string,
     *     ml_fixed_fee_below_threshold: string,
     *     ml_free_shipping_cost: string,
     *     default_packaging_cost: string,
     *     default_target_margin: string
     * }
     */
    public function pricingSettings(): array
    {
        return [
            'tax_rate' => $this->tax_rate ?? '4.00',
            'ml_classic_fee_rate' => $this->ml_classic_fee_rate ?? '12.00',
            'ml_premium_fee_rate' => $this->ml_premium_fee_rate ?? '17.00',
            'ml_free_shipping_threshold' => $this->ml_free_shipping_threshold ?? '79.00',
            'ml_fixed_fee_below_threshold' => $this->ml_fixed_fee_below_threshold ?? '6.50',
            'ml_free_shipping_cost' => $this->ml_free_shipping_cost ?? '21.00',
            'default_packaging_cost' => $this->default_packaging_cost ?? '1.50',
            'default_target_margin' => $this->default_target_margin ?? '15.00',
        ];
    }

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'is_personal' => 'boolean',
            'tax_rate' => 'decimal:2',
            'ml_classic_fee_rate' => 'decimal:2',
            'ml_premium_fee_rate' => 'decimal:2',
            'ml_free_shipping_threshold' => 'decimal:2',
            'ml_fixed_fee_below_threshold' => 'decimal:2',
            'ml_free_shipping_cost' => 'decimal:2',
            'default_packaging_cost' => 'decimal:2',
            'default_target_margin' => 'decimal:2',
        ];
    }

    /**
     * Get the route key for the model.
     */
    public function getRouteKeyName(): string
    {
        return 'slug';
    }
}
