<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PriceEntryBackup extends Model
{
    public const REASON_MANUAL      = 'manual';
    public const REASON_PRE_RESTORE = 'pre_restore';
    public const REASON_SCHEDULED   = 'scheduled';

    protected $fillable = [
        'label',
        'reason',
        'scope_brand_ids',
        'records_count',
        'checksum',
        'payload',
        'created_by',
        'restored_at',
        'restored_by',
    ];

    protected $hidden = [
        'payload',
    ];

    protected function casts(): array
    {
        return [
            'scope_brand_ids' => 'array',
            'records_count'   => 'integer',
            'restored_at'     => 'datetime',
        ];
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function restorer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'restored_by');
    }

    public function isFullScope(): bool
    {
        return $this->scope_brand_ids === null;
    }

    /**
     * Normalized sorted integer array of scoped brand IDs (or null for full-catalog backups).
     *
     * @return array<int, int>|null
     */
    public function normalizedScopeBrandIds(): ?array
    {
        if ($this->scope_brand_ids === null) {
            return null;
        }

        $ids = array_values(array_unique(array_map('intval', (array) $this->scope_brand_ids)));
        sort($ids);

        return $ids;
    }

    /**
     * Scope backups visible to the given admin user.
     */
    public function scopeVisibleTo(Builder $query, ?User $user): Builder
    {
        if (! $user) {
            return $query->whereRaw('0 = 1');
        }

        if ($user->hasRole('super_admin')) {
            return $query;
        }

        // Non-super-admins can only view/restore brand-scoped snapshots within their accessible brands
        $accessible = array_values(array_unique(array_map('intval', $user->accessibleBrandIds())));
        if (empty($accessible)) {
            return $query->whereRaw('0 = 1');
        }

        return $query->whereNotNull('scope_brand_ids');
    }

    /**
     * Human-readable brand scope summary for UI modals and dropdowns.
     */
    public function scopeSummary(): string
    {
        $ids = $this->normalizedScopeBrandIds();
        if ($ids === null) {
            return __('admin.backup.scope_all');
        }

        if (empty($ids)) {
            return __('admin.common.none');
        }

        $names = Brand::query()
            ->whereIn('id', $ids)
            ->orderBy('name')
            ->pluck('name')
            ->all();

        if (empty($names)) {
            return __('admin.backup.scope_brands_count', ['count' => count($ids)]);
        }

        if (count($names) <= 3) {
            return implode(', ', $names);
        }

        return implode(', ', array_slice($names, 0, 3)) . ' +' . (count($names) - 3);
    }
}
