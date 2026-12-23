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

        return $authUser->canAccessBrandId($brandId);
    }

    /**
     * Reuses the exact existing User / PriceEntry visibility scoping
     * (`super_admin` unrestricted; non-super-admins scoped by `brand_user` / `all_brands`
     * AND restricted from `STOP` entries).
     */
    public static function canAccessReservation(?AuthUser $authUser, VehicleReservation $reservation): bool
    {
        if (! $authUser instanceof User) {
            return false;
        }

        if ($authUser->isSuperAdmin()) {
            return true;
        }

        if (! $authUser->canAccessBrandId((int) $reservation->brand_id)) {
            return false;
        }

        $priceEntry = $reservation->relationLoaded('priceEntry')
            ? $reservation->getRelation('priceEntry')
            : $reservation->priceEntry()->first();

        return $authUser->canAccessPriceEntry($priceEntry);
    }

    public static function canManageAny(?AuthUser $authUser): bool
    {
        if (! $authUser instanceof User) {
            return false;
        }

        if ($authUser->isSuperAdmin()) {
            return true;
        }

        $hasPermission = $authUser->can('Update:VehicleReservation')
            || $authUser->can('Update:PriceEntry');

        if (! $hasPermission) {
            return false;
        }

        if ($authUser->hasAllBrandsAccess()) {
            return true;
        }

        return ! empty($authUser->accessibleBrandIds());
    }

    public static function canManageReservation(?AuthUser $authUser, VehicleReservation $reservation): bool
    {
        return self::canManageAny($authUser)
            && self::canAccessReservation($authUser, $reservation);
    }

    public function viewAny(AuthUser $authUser): bool
    {
        if (! $authUser instanceof User) {
            return false;
        }

        if ($authUser->isSuperAdmin()) {
            return true;
        }

        $hasPermission = $authUser->can('ViewAny:VehicleReservation')
            || $authUser->can('Update:VehicleReservation')
            || $authUser->can('ViewAny:PriceEntry')
            || $authUser->can('Update:PriceEntry');

        if (! $hasPermission) {
            return false;
        }

        if ($authUser->hasAllBrandsAccess()) {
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
            && self::canAccessReservation($authUser, $reservation);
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
