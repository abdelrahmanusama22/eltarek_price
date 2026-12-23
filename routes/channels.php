<?php

use App\Models\SalesUser;
use App\Models\User;
use App\Policies\VehicleReservationPolicy;
use Illuminate\Support\Facades\Broadcast;

Broadcast::channel('App.Models.User.{id}', function ($user, $id) {
    return (int) $user->id === (int) $id;
});

Broadcast::channel('admin.reservations', function ($user) {
    if (! $user instanceof User) {
        return false;
    }

    return $user->hasRole('super_admin')
        || (method_exists($user, 'hasAllBrandsAccess') && $user->hasAllBrandsAccess() && app(VehicleReservationPolicy::class)->viewAny($user));
});

Broadcast::channel('admin.brand.{brandId}.reservations', function ($user, $brandId) {
    if (! $user instanceof User) {
        return false;
    }

    return app(VehicleReservationPolicy::class)->viewAny($user)
        && VehicleReservationPolicy::canAccessBrand($user, (int) $brandId);
});

Broadcast::channel('sales.user.{salesUserId}', function ($user, $salesUserId) {
    return $user instanceof SalesUser
        && $user->is_approved
        && (int) $user->id === (int) $salesUserId;
}, ['guards' => ['sales']]);

Broadcast::channel('sales.price-entry.{priceEntryId}', function ($user) {
    return $user instanceof SalesUser && $user->is_approved;
}, ['guards' => ['sales']]);
