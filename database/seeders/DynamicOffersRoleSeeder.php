<?php

namespace Database\Seeders;

use App\Policies\PriceEntryPolicy;
use Illuminate\Database\Seeder;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

class DynamicOffersRoleSeeder extends Seeder
{
    /**
     * Seed the granular Dynamic Offers permission and the dedicated
     * "Dynamic Offers Editor" role (view-only on all non-offer PriceEntry fields).
     */
    public function run(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $guard = config('auth.defaults.guard', 'web');

        $viewAnyPermission = Permission::firstOrCreate([
            'name'       => 'ViewAny:PriceEntry',
            'guard_name' => $guard,
        ]);

        $viewPermission = Permission::firstOrCreate([
            'name'       => 'View:PriceEntry',
            'guard_name' => $guard,
        ]);

        $updateOffersPermission = Permission::firstOrCreate([
            'name'       => PriceEntryPolicy::PERMISSION_UPDATE_DYNAMIC_OFFERS,
            'guard_name' => $guard,
        ]);

        $role = Role::firstOrCreate([
            'name'       => PriceEntryPolicy::ROLE_DYNAMIC_OFFERS_EDITOR,
            'guard_name' => $guard,
        ]);

        // Strictly grant ONLY read + dynamic-offers-edit permissions (no Create/Delete/Full Update)
        $role->syncPermissions([
            $viewAnyPermission,
            $viewPermission,
            $updateOffersPermission,
        ]);

        // Keep super_admin in sync if the role already exists
        $superAdmin = Role::where('name', 'super_admin')->where('guard_name', $guard)->first();
        if ($superAdmin && ! $superAdmin->hasPermissionTo($updateOffersPermission)) {
            $superAdmin->givePermissionTo($updateOffersPermission);
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
}
