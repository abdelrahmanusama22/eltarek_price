<?php

use App\Models\SalesUser;
use App\Models\User;
use App\Policies\VehicleReservationPolicy;
use Illuminate\Support\Facades\Broadcast;

Broadcast::channel('App.Models.User.{id}', function ($user, $id) {
    return (int) $user->id === (int) $id;
});

// Super admins only (includes STOP price entries)
Broadcast::channel('admin.super.reservations', function ($user) {
    return $user instanceof User && $user->isSuperAdmin();
});

// All-brands managers + super admins (non-STOP entries)
Broadcast::channel('admin.reservations', function ($user) {
    if (! $user instanceof User) {
        return false;
    }

    return $user->hasAllBrandsAccess()
        && app(VehicleReservationPolicy::class)->viewAny($user);
});

// Scoped brand managers via existing `brand_user` / `all_brands` assignment lookup
Broadcast::channel('admin.brand.{brandId}.reservations', function ($user, $brandId) {
    if (! $user instanceof User) {
        return false;
    }

    return app(VehicleReservationPolicy::class)->viewAny($user)
        && $user->canAccessBrandId((int) $brandId);
});

Broadcast::channel('sales.user.{salesUserId}', function ($user, $salesUserId) {
    return $user instanceof SalesUser
        && $user->is_approved
        && (int) $user->id === (int) $salesUserId;
}, ['guards' => ['sales']]);

Broadcast::channel('sales.price-entry.{priceEntryId}', function ($user) {
    return $user instanceof SalesUser && $user->is_approved;
}, ['guards' => ['sales']]);
