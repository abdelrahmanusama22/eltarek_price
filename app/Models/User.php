<?php

namespace App\Models;

use Database\Factories\UserFactory;
use Filament\Models\Contracts\FilamentUser;
use Filament\Panel;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;
use Spatie\Permission\Traits\HasRoles;

class User extends Authenticatable implements FilamentUser
{
    /** @use HasFactory<UserFactory> */
    use HasApiTokens, HasFactory, HasRoles, Notifiable;
    /**
     * The attributes that are mass assignable.
     * Privilege attributes (`role`, `all_brands`) are intentionally excluded and
     * must be set explicitly by authorized admin workflows.
     */
    protected $fillable = [
        'name',
        'email',
        'username',
        'password',
    ];

    /**
     * The attributes that should be hidden for serialization.
     */
    protected $hidden = [
        'password',
        'remember_token',
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password'          => 'hashed',
            'all_brands'        => 'boolean',
        ];
    }

    // -------------------------------------------------------------------------
    // Filament Access Control (PRD Section 5.1)
    // Sales reps are blocked from the /admin panel entirely.
    // -------------------------------------------------------------------------

    /**
     * Determines whether the user may access the Filament Admin Panel.
     *
     * Panel access is governed by Spatie roles/permissions (the legacy `users.role`
     * column defaults to `'sales'` in the schema and is not updated by Filament/Shield).
     * Sales-only accounts and unprivileged accounts without admin roles/permissions are denied.
     */
    public function canAccessPanel(Panel $panel): bool
    {
        if ($this->isSuperAdmin()) {
            return true;
        }

        if ($this->isSales()) {
            return false;
        }

        return $this->roles()->where('name', '!=', 'sales')->exists()
            || $this->permissions()->exists();
    }

    // -------------------------------------------------------------------------
    // Role Helpers
    // -------------------------------------------------------------------------

    public function isSuperAdmin(): bool
    {
        return $this->hasRole('super_admin');
    }

    public function isBrandManager(): bool
    {
        return $this->hasRole('Brand Manager');
    }

    public function isSales(): bool
    {
        return $this->hasRole('sales');
    }

    /**
     * Whether this user is allowed to access ALL brands (super_admin or explicit all_brands flag).
     */
    public function hasAllBrandsAccess(): bool
    {
        return $this->hasRole('super_admin') || (bool) $this->all_brands;
    }

    /**
     * Returns the list of brand IDs accessible by this user.
     *
     * @return array<int, int>
     */
    public function accessibleBrandIds(): array
    {
        if ($this->hasAllBrandsAccess()) {
            return Brand::query()->pluck('id')->map(fn ($id): int => (int) $id)->all();
        }

        return $this->brands()->pluck('brands.id')->map(fn ($id): int => (int) $id)->all();
    }

    /**
     * Whether this user can access records belonging to the given brand ID
     * using the existing `brand_user` / `all_brands` / `super_admin` scoping rules.
     */
    public function canAccessBrandId(int $brandId): bool
    {
        if ($this->hasAllBrandsAccess()) {
            return true;
        }

        return in_array($brandId, $this->accessibleBrandIds(), true);
    }

    /**
     * Whether this user can access a specific PriceEntry under the exact
     * `PriceEntryResource` scoping rules (brand assignment + non-super-admin STOP hiding).
     */
    public function canAccessPriceEntry(?PriceEntry $entry): bool
    {
        if (! $entry) {
            return false;
        }

        if ($this->isSuperAdmin()) {
            return true;
        }

        if ((string) ($entry->hold_status ?? 'NO') === 'STOP') {
            return false;
        }

        return $this->canAccessBrandId((int) $entry->brand_id);
    }


    // -------------------------------------------------------------------------
    // Relationships
    // -------------------------------------------------------------------------

    /**
     * The brands this user (Brand Manager) is authorized to manage.
     * Implements Multi-Tenancy via the brand_user pivot table.
     */
    public function brands(): BelongsToMany
    {
        return $this->belongsToMany(Brand::class, 'brand_user')->select('brands.*');
    }
}
