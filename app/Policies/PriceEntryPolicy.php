<?php

declare(strict_types=1);

namespace App\Policies;

use Illuminate\Foundation\Auth\User as AuthUser;
use App\Models\PriceEntry;
use Illuminate\Auth\Access\HandlesAuthorization;

class PriceEntryPolicy
{
    use HandlesAuthorization;

    public const PERMISSION_UPDATE_DYNAMIC_OFFERS = 'UpdateDynamicOffers:PriceEntry';

    public const PERMISSION_RESOLVE_CONFLICT = 'ResolveConflict:PriceEntry';

    public const ROLE_DYNAMIC_OFFERS_EDITOR = 'Dynamic Offers Editor';

    /**
     * Whether the user can resolve CRM conflicts on PriceEntry records.
     */
    public static function canResolveConflict(?AuthUser $authUser): bool
    {
        if (! $authUser || ! self::canFullyUpdate($authUser)) {
            return false;
        }

        if (method_exists($authUser, 'hasRole') && $authUser->hasRole('super_admin')) {
            return true;
        }

        return $authUser->can(self::PERMISSION_RESOLVE_CONFLICT)
            || $authUser->can('resolve_conflict_price_entry');
    }

    /**
     * Whether the user has full edit privileges on PriceEntry records.
     */
    public static function canFullyUpdate(?AuthUser $authUser): bool
    {
        if (! $authUser) {
            return false;
        }

        if (method_exists($authUser, 'hasRole') && $authUser->hasRole('super_admin')) {
            return true;
        }

        return $authUser->can('Update:PriceEntry');
    }

    /**
     * Whether the user can manage the Dynamic Offers section (full editor or offers-only role).
     */
    public static function canUpdateDynamicOffers(?AuthUser $authUser): bool
    {
        if (! $authUser) {
            return false;
        }

        return self::canFullyUpdate($authUser) || $authUser->can(self::PERMISSION_UPDATE_DYNAMIC_OFFERS);
    }

    /**
     * Whether the user is restricted to editing ONLY the Dynamic Offers section.
     */
    public static function isOffersOnlyUser(?AuthUser $authUser): bool
    {
        if (! $authUser) {
            return false;
        }

        return ! self::canFullyUpdate($authUser) && $authUser->can(self::PERMISSION_UPDATE_DYNAMIC_OFFERS);
    }

    public function viewAny(AuthUser $authUser): bool
    {
        return $authUser->can('ViewAny:PriceEntry')
            || $authUser->can(self::PERMISSION_UPDATE_DYNAMIC_OFFERS);
    }

    public function view(AuthUser $authUser, PriceEntry $priceEntry): bool
    {
        return $authUser->can('View:PriceEntry')
            || $authUser->can(self::PERMISSION_UPDATE_DYNAMIC_OFFERS);
    }

    public function create(AuthUser $authUser): bool
    {
        return $authUser->can('Create:PriceEntry');
    }

    public function update(AuthUser $authUser, PriceEntry $priceEntry): bool
    {
        return $authUser->can('Update:PriceEntry')
            || $authUser->can(self::PERMISSION_UPDATE_DYNAMIC_OFFERS);
    }

    public function updateDynamicOffers(AuthUser $authUser, PriceEntry $priceEntry): bool
    {
        return self::canUpdateDynamicOffers($authUser);
    }

    public function delete(AuthUser $authUser, PriceEntry $priceEntry): bool
    {
        return $authUser->can('Delete:PriceEntry');
    }

    public function deleteAny(AuthUser $authUser): bool
    {
        return $authUser->can('DeleteAny:PriceEntry');
    }

    public function restore(AuthUser $authUser, PriceEntry $priceEntry): bool
    {
        return $authUser->can('Restore:PriceEntry');
    }

    public function forceDelete(AuthUser $authUser, PriceEntry $priceEntry): bool
    {
        return $authUser->can('ForceDelete:PriceEntry');
    }

    public function forceDeleteAny(AuthUser $authUser): bool
    {
        return $authUser->can('ForceDeleteAny:PriceEntry');
    }

    public function restoreAny(AuthUser $authUser): bool
    {
        return $authUser->can('RestoreAny:PriceEntry');
    }

    public function replicate(AuthUser $authUser, PriceEntry $priceEntry): bool
    {
        return $authUser->can('Replicate:PriceEntry');
    }

    public function reorder(AuthUser $authUser): bool
    {
        return $authUser->can('Reorder:PriceEntry');
    }

    public function manageCrmId(AuthUser $authUser, PriceEntry $priceEntry): bool
    {
        return $authUser->can('ManageCrmId:PriceEntry');
    }

    public function resolveConflict(AuthUser $authUser, PriceEntry $priceEntry): bool
    {
        return self::canResolveConflict($authUser);
    }

}