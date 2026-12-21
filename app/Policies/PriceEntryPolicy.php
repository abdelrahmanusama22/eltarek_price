<?php

declare(strict_types=1);

namespace App\Policies;

use Illuminate\Foundation\Auth\User as AuthUser;
use App\Models\PriceEntry;
use App\Models\PriceEntryBackup;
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

    /**
     * Whether the user can create a PriceEntry snapshot backup.
     * Super admins can create full or scoped backups; full price editors with assigned brands
     * can create snapshots strictly scoped to their accessible brands.
     */
    public static function canCreateBackup(?AuthUser $authUser): bool
    {
        if (! $authUser) {
            return false;
        }

        if (method_exists($authUser, 'hasRole') && $authUser->hasRole('super_admin')) {
            return true;
        }

        if (! self::canFullyUpdate($authUser)) {
            return false;
        }

        if (method_exists($authUser, 'accessibleBrandIds')) {
            return ! empty($authUser->accessibleBrandIds());
        }

        return false;
    }

    /**
     * Whether the user can view/restore PriceEntry snapshot backups (optionally checking a specific backup).
     * Non-super-admins require full update + restore permissions AND strict brand scope containment.
     */
    public static function canRestoreBackup(?AuthUser $authUser, ?PriceEntryBackup $backup = null): bool
    {
        if (! $authUser) {
            return false;
        }

        if (method_exists($authUser, 'hasRole') && $authUser->hasRole('super_admin')) {
            return true;
        }

        if (! self::canFullyUpdate($authUser)) {
            return false;
        }

        if (! ($authUser->can('Restore:PriceEntry') || $authUser->can('RestoreAny:PriceEntry'))) {
            return false;
        }

        $accessible = method_exists($authUser, 'accessibleBrandIds')
            ? array_values(array_unique(array_map('intval', $authUser->accessibleBrandIds())))
            : [];

        if (empty($accessible)) {
            return false;
        }

        if ($backup === null) {
            return true;
        }

        // Full-catalog snapshots may include STOP rows or other brands -> super_admin only
        $scopeIds = $backup->normalizedScopeBrandIds();
        if ($scopeIds === null || empty($scopeIds)) {
            return false;
        }

        return empty(array_diff($scopeIds, $accessible));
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