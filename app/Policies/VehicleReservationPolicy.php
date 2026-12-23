<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\SalesUser;
use App\Models\User;
use App\Models\VehicleReservation;
use Illuminate\Auth\Access\HandlesAuthorization;
use Illuminate\Foundation\Auth\User as AuthUser;

class VehicleReservationPolicy
{
    use HandlesAuthorization;

    public static function canAccessBrand(?AuthUser $authUser, int $brandId): bool
    {
        if (! $authUser instanceof User) {
            return false;
        }

        if ($authUser->hasRole('super_admin')) {
            return true;
        }

        if (method_exists($authUser, 'hasAllBrandsAccess') && $authUser->hasAllBrandsAccess()) {
            return true;
        }

        $brandIds = method_exists($authUser, 'accessibleBrandIds')
            ? $authUser->accessibleBrandIds()
            : $authUser->brands()->pluck('brands.id')->map(fn ($id) => (int) $id)->all();

        return in_array($brandId, $brandIds, true);
    }

    public static function canManageAny(?AuthUser $authUser): bool
    {
        if (! $authUser instanceof User) {
            return false;
        }

        if ($authUser->hasRole('super_admin')) {
            return true;
        }

        $hasPermission = $authUser->can('Update:VehicleReservation')
            || $authUser->can('Update:PriceEntry');

        if (! $hasPermission) {
            return false;
        }

        if (method_exists($authUser, 'hasAllBrandsAccess') && $authUser->hasAllBrandsAccess()) {
            return true;
        }

        return ! empty($authUser->accessibleBrandIds());
    }

    public static function canManageReservation(?AuthUser $authUser, VehicleReservation $reservation): bool
    {
        return self::canManageAny($authUser)
            && self::canAccessBrand($authUser, (int) $reservation->brand_id);
    }

    public function viewAny(AuthUser $authUser): bool
    {
        if (! $authUser instanceof User) {
            return false;
        }

        if ($authUser->hasRole('super_admin')) {
            return true;
        }

        $hasPermission = $authUser->can('ViewAny:VehicleReservation')
            || $authUser->can('Update:VehicleReservation')
            || $authUser->can('ViewAny:PriceEntry')
            || $authUser->can('Update:PriceEntry');

        if (! $hasPermission) {
            return false;
        }

        if (method_exists($authUser, 'hasAllBrandsAccess') && $authUser->hasAllBrandsAccess()) {
            return true;
        }

        return ! empty($authUser->accessibleBrandIds());
    }

    public function view(AuthUser $authUser, VehicleReservation $reservation): bool
    {
        if ($authUser instanceof SalesUser) {
            return (int) $reservation->sales_rep_id === (int) $authUser->id;
        }

        return $this->viewAny($authUser)
            && self::canAccessBrand($authUser, (int) $reservation->brand_id);
    }

    public function create(AuthUser $authUser): bool
    {
        return false;
    }

    public function update(AuthUser $authUser, VehicleReservation $reservation): bool
    {
        return self::canManageReservation($authUser, $reservation);
    }

    public function delete(AuthUser $authUser, VehicleReservation $reservation): bool
    {
        return false;
    }

    public function deleteAny(AuthUser $authUser): bool
    {
        return false;
    }

    public function approve(AuthUser $authUser, VehicleReservation $reservation): bool
    {
        return self::canManageReservation($authUser, $reservation);
    }

    public function reject(AuthUser $authUser, VehicleReservation $reservation): bool
    {
        return self::canManageReservation($authUser, $reservation);
    }

    public function release(AuthUser $authUser, VehicleReservation $reservation): bool
    {
        return self::canManageReservation($authUser, $reservation);
    }

    public function cancel(AuthUser $authUser, VehicleReservation $reservation): bool
    {
        return self::canManageReservation($authUser, $reservation);
    }

    public function downloadBookingForm(AuthUser $authUser, VehicleReservation $reservation): bool
    {
        return $this->view($authUser, $reservation);
    }
}
