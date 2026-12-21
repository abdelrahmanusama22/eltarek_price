<?php

namespace App\Services;

use App\Models\Brand;
use App\Models\Car;
use App\Models\PriceEntry;
use App\Models\PriceEntryBackup;
use App\Models\User;
use App\Policies\PriceEntryPolicy;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class PriceEntryBackupService
{
    public const DEFAULT_RETENTION = 30;

    /**
     * Columns captured verbatim for every `price_entries` row.
     *
     * @var array<int, string>
     */
    public const SNAPSHOT_COLUMNS = [
        'id',
        'car_id',
        'crm_id',
        'brand_id',
        'model_name',
        'model_sales_code',
        'year',
        'official_price',
        'execution_price',
        'pricing_strategy',
        'max_selling_price',
        'protection_3m_price',
        'is_manual_override',
        'offers',
        'hold_status',
        'additional_info',
        'available_colors',
        'warranty_info',
        'brochure_pdf',
        'images',
        'ignored_crm_updates',
        'last_updated_by',
        'created_at',
        'updated_at',
    ];

    /**
     * JSON columns that must be encoded when written via query builder.
     *
     * @var array<int, string>
     */
    private const JSON_COLUMNS = [
        'offers',
        'available_colors',
        'images',
        'ignored_crm_updates',
    ];

    /**
     * Creates a compressed, checksum-verified snapshot of `price_entries`.
     *
     * @param  array<int, int|string>|null  $brandIds  Null for full catalog (super_admin only); array of brand IDs for scoped backups.
     */
    public function createSnapshot(
        ?User $actor = null,
        ?array $brandIds = null,
        string $reason = PriceEntryBackup::REASON_MANUAL,
        ?string $label = null,
        bool $enforceAuth = true,
    ): PriceEntryBackup {
        if ($enforceAuth && $actor !== null) {
            if (! PriceEntryPolicy::canCreateBackup($actor)) {
                throw new AuthorizationException(__('admin.backup.unauthorized_create'));
            }
        }

        $isSuperAdmin = $actor === null || $actor->hasRole('super_admin');
        $normalizedBrandIds = $this->resolveEffectiveBrandScope($actor, $brandIds, $isSuperAdmin);

        $query = PriceEntry::query()->orderBy('id');

        if ($normalizedBrandIds !== null) {
            if (empty($normalizedBrandIds)) {
                $query->whereRaw('0 = 1');
            } else {
                $query->whereIn('brand_id', $normalizedBrandIds);
            }
        }

        // Non-super-admins never snapshot or mutate STOP entries
        if (! $isSuperAdmin) {
            $query->where('hold_status', '!=', 'STOP');
        }

        $rows = $query->get(self::SNAPSHOT_COLUMNS)->map(function (PriceEntry $entry): array {
            $row = [];
            foreach (self::SNAPSHOT_COLUMNS as $col) {
                $value = $entry->getAttribute($col);
                if (in_array($col, ['created_at', 'updated_at'], true) && $value !== null) {
                    $row[$col] = $entry->getRawOriginal($col);
                } elseif (in_array($col, ['official_price', 'execution_price', 'max_selling_price', 'protection_3m_price'], true)) {
                    $row[$col] = $value !== null ? number_format((float) $value, 2, '.', '') : '0.00';
                } elseif ($col === 'is_manual_override') {
                    $row[$col] = (bool) $value;
                } else {
                    $row[$col] = $value;
                }
            }

            return $row;
        })->values()->all();

        $document = [
            'version'         => 1,
            'captured_at'     => now()->toIso8601String(),
            'reason'          => $reason,
            'scope_brand_ids' => $normalizedBrandIds,
            'include_stop'    => $isSuperAdmin,
            'price_entries'   => $rows,
        ];

        $canonicalJson = json_encode($document, JSON_UNESCAPED_UNICODE | JSON_PRESERVE_ZERO_FRACTION);
        if ($canonicalJson === false) {
            throw new RuntimeException('Failed to encode price entry snapshot payload.');
        }

        $checksum = hash('sha256', $canonicalJson);
        $encodedPayload = $this->encodePayload($canonicalJson);

        $resolvedLabel = filled($label)
            ? trim((string) $label)
            : $this->defaultLabel($reason);

        $backup = PriceEntryBackup::create([
            'label'           => $resolvedLabel,
            'reason'          => $reason,
            'scope_brand_ids' => $normalizedBrandIds,
            'records_count'   => count($rows),
            'checksum'        => $checksum,
            'payload'         => $encodedPayload,
            'created_by'      => $actor?->id,
        ]);

        $this->pruneOldSnapshots($backup);

        activity('enterprise_audit')
            ->causedBy($actor)
            ->performedOn($backup)
            ->event('backup_created')
            ->withProperties([
                'backup_id'       => $backup->id,
                'label'           => $backup->label,
                'reason'          => $backup->reason,
                'scope_brand_ids' => $backup->scope_brand_ids,
                'records_count'   => $backup->records_count,
                'checksum'        => $backup->checksum,
            ])
            ->log("Created price entries backup #{$backup->id} ({$backup->records_count} records)");

        return $backup;
    }

    /**
     * Restores a previously created snapshot inside a database transaction after
     * automatically capturing a pre-restore safety snapshot.
     *
     * @return array{
     *     safety_backup: PriceEntryBackup,
     *     restored: int,
     *     created: int,
     *     updated: int,
     *     deleted: int,
     *     skipped: int,
     * }
     */
    public function restoreSnapshot(PriceEntryBackup $backup, ?User $actor = null, bool $enforceAuth = true): array
    {
        if ($enforceAuth && $actor !== null) {
            if (! PriceEntryPolicy::canRestoreBackup($actor, $backup)) {
                throw new AuthorizationException(__('admin.backup.unauthorized_restore'));
            }
        }

        $document = $this->decodeAndVerifyPayload($backup);
        $snapshotRows = is_array($document['price_entries'] ?? null) ? $document['price_entries'] : [];
        $scopeBrandIds = $backup->normalizedScopeBrandIds();
        $isSuperAdmin = $actor === null || $actor->hasRole('super_admin');

        // 1. Always create an automatic pre-restore safety snapshot BEFORE any mutation
        $safetyBackup = $this->createSnapshot(
            actor: $actor,
            brandIds: $scopeBrandIds,
            reason: PriceEntryBackup::REASON_PRE_RESTORE,
            label: __('admin.backup.pre_restore_label', ['id' => $backup->id, 'label' => $backup->label]),
            enforceAuth: false,
        );

        $stats = [
            'restored' => 0,
            'created'  => 0,
            'updated'  => 0,
            'deleted'  => 0,
            'skipped'  => 0,
        ];

        // 2. Restore atomically inside a DB transaction without firing noisy per-row observer webhooks/push
        DB::transaction(function () use ($backup, $actor, $snapshotRows, $scopeBrandIds, $isSuperAdmin, &$stats): void {
            $validBrandIds = array_flip(DB::table('brands')->pluck('id')->map(fn ($id): int => (int) $id)->all());
            $validCarIds = array_flip(DB::table('cars')->pluck('id')->map(fn ($id): int => (int) $id)->all());
            $carsBySalesCode = DB::table('cars')
                ->whereNotNull('model_sales_code')
                ->pluck('id', 'model_sales_code')
                ->all();
            $validUserIds = array_flip(DB::table('users')->pluck('id')->map(fn ($id): int => (int) $id)->all());

            // Filter snapshot rows to valid brands & scope
            $eligibleRows = [];
            $targetIds = [];
            $targetSalesCodes = [];

            foreach ($snapshotRows as $row) {
                if (! is_array($row)) {
                    $stats['skipped']++;
                    continue;
                }

                $brandId = isset($row['brand_id']) ? (int) $row['brand_id'] : 0;
                if ($brandId <= 0 || ! isset($validBrandIds[$brandId])) {
                    $stats['skipped']++;
                    continue;
                }

                if ($scopeBrandIds !== null && ! in_array($brandId, $scopeBrandIds, true)) {
                    $stats['skipped']++;
                    continue;
                }

                if (! $isSuperAdmin && (($row['hold_status'] ?? 'NO') === 'STOP')) {
                    $stats['skipped']++;
                    continue;
                }

                $eligibleRows[] = $row;
                if (! empty($row['id'])) {
                    $targetIds[] = (int) $row['id'];
                }
                if (! empty($row['model_sales_code'])) {
                    $targetSalesCodes[] = (string) $row['model_sales_code'];
                }
            }

            // Build current scoped query (rows currently in DB within the backup's scope)
            $currentScopeQuery = DB::table('price_entries');
            if ($scopeBrandIds !== null) {
                $currentScopeQuery->whereIn('brand_id', $scopeBrandIds);
            }
            if (! $isSuperAdmin) {
                $currentScopeQuery->where('hold_status', '!=', 'STOP');
            }

            $existingInScope = $currentScopeQuery->get(['id', 'model_sales_code']);
            $existingIdsInScope = $existingInScope->pluck('id')->map(fn ($id): int => (int) $id)->all();

            // Remove rows inside scope that do NOT belong to the snapshot
            $targetIdMap = array_flip($targetIds);
            $targetCodeMap = array_flip($targetSalesCodes);

            $idsToDelete = [];
            foreach ($existingInScope as $existingRow) {
                $eid = (int) $existingRow->id;
                $ecode = (string) ($existingRow->model_sales_code ?? '');

                $keepById = isset($targetIdMap[$eid]);
                $keepByCode = $ecode !== '' && isset($targetCodeMap[$ecode]);

                if (! $keepById && ! $keepByCode) {
                    $idsToDelete[] = $eid;
                }
            }

            if (! empty($idsToDelete)) {
                $stats['deleted'] = DB::table('price_entries')->whereIn('id', $idsToDelete)->delete();
            }

            // Map remaining rows in DB by id and model_sales_code for safe upsert/re-creation
            $remainingRows = DB::table('price_entries')->get(['id', 'model_sales_code']);
            $remainingById = [];
            $remainingByCode = [];
            foreach ($remainingRows as $r) {
                $remainingById[(int) $r->id] = $r;
                if (! empty($r->model_sales_code)) {
                    $remainingByCode[(string) $r->model_sales_code] = (int) $r->id;
                }
            }

            $now = now()->toDateTimeString();

            foreach ($eligibleRows as $row) {
                $originalId = ! empty($row['id']) ? (int) $row['id'] : null;
                $salesCode = isset($row['model_sales_code']) && $row['model_sales_code'] !== ''
                    ? (string) $row['model_sales_code']
                    : null;

                // Resolve FK car_id safely
                $carId = isset($row['car_id']) && $row['car_id'] !== null ? (int) $row['car_id'] : null;
                if ($carId !== null && ! isset($validCarIds[$carId])) {
                    $carId = ($salesCode !== null && isset($carsBySalesCode[$salesCode]))
                        ? (int) $carsBySalesCode[$salesCode]
                        : null;
                }

                // Resolve FK last_updated_by safely
                $lastUpdatedBy = isset($row['last_updated_by']) && $row['last_updated_by'] !== null
                    ? (int) $row['last_updated_by']
                    : null;
                if ($lastUpdatedBy !== null && ! isset($validUserIds[$lastUpdatedBy])) {
                    $lastUpdatedBy = $actor?->id;
                }

                $attributes = [
                    'car_id'              => $carId,
                    'crm_id'              => $row['crm_id'] ?? null,
                    'brand_id'            => (int) $row['brand_id'],
                    'model_name'          => $row['model_name'] ?? null,
                    'model_sales_code'    => $salesCode,
                    'year'                => isset($row['year']) && $row['year'] !== null ? (int) $row['year'] : null,
                    'official_price'      => number_format((float) ($row['official_price'] ?? 0), 2, '.', ''),
                    'execution_price'     => number_format((float) ($row['execution_price'] ?? 0), 2, '.', ''),
                    'pricing_strategy'    => $row['pricing_strategy'] ?? 'standard',
                    'max_selling_price'   => number_format((float) ($row['max_selling_price'] ?? 0), 2, '.', ''),
                    'protection_3m_price' => number_format((float) ($row['protection_3m_price'] ?? 0), 2, '.', ''),
                    'is_manual_override'  => (bool) ($row['is_manual_override'] ?? false),
                    'hold_status'         => $row['hold_status'] ?? 'NO',
                    'additional_info'     => $row['additional_info'] ?? null,
                    'warranty_info'       => $row['warranty_info'] ?? null,
                    'brochure_pdf'        => $row['brochure_pdf'] ?? null,
                    'last_updated_by'     => $lastUpdatedBy,
                    'created_at'          => $row['created_at'] ?? $now,
                    'updated_at'          => $row['updated_at'] ?? $now,
                ];

                foreach (self::JSON_COLUMNS as $jsonCol) {
                    $val = $row[$jsonCol] ?? null;
                    $attributes[$jsonCol] = $val === null
                        ? null
                        : json_encode($val, JSON_UNESCAPED_UNICODE);
                }

                // Determine target existing row (prefer exact ID match; fallback to model_sales_code match)
                $matchedId = null;
                if ($originalId !== null && isset($remainingById[$originalId])) {
                    $matchedId = $originalId;
                } elseif ($salesCode !== null && isset($remainingByCode[$salesCode])) {
                    $matchedId = $remainingByCode[$salesCode];
                }

                if ($matchedId !== null) {
                    // If another row currently owns the same sales code under a different ID within scope, clear collision
                    if ($salesCode !== null && isset($remainingByCode[$salesCode]) && $remainingByCode[$salesCode] !== $matchedId) {
                        $collisionId = $remainingByCode[$salesCode];
                        if (in_array($collisionId, $existingIdsInScope, true)) {
                            DB::table('price_entries')->where('id', $collisionId)->delete();
                            unset($remainingById[$collisionId]);
                            $stats['deleted']++;
                        }
                    }

                    DB::table('price_entries')->where('id', $matchedId)->update($attributes);
                    $stats['updated']++;
                } else {
                    $insertPayload = $attributes;
                    if ($originalId !== null && ! isset($remainingById[$originalId])) {
                        $insertPayload['id'] = $originalId;
                    }

                    $insertedId = DB::table('price_entries')->insertGetId($insertPayload);
                    $remainingById[(int) $insertedId] = (object) ['id' => (int) $insertedId, 'model_sales_code' => $salesCode];
                    if ($salesCode !== null) {
                        $remainingByCode[$salesCode] = (int) $insertedId;
                    }
                    $stats['created']++;
                }

                $stats['restored']++;
            }

            $backup->forceFill([
                'restored_at' => now(),
                'restored_by' => $actor?->id,
            ])->save();
        });

        activity('enterprise_audit')
            ->causedBy($actor)
            ->performedOn($backup)
            ->event('backup_restored')
            ->withProperties([
                'backup_id'        => $backup->id,
                'safety_backup_id' => $safetyBackup->id,
                'scope_brand_ids'  => $scopeBrandIds,
                'stats'            => $stats,
            ])
            ->log("Restored price entries backup #{$backup->id} ({$stats['restored']} restored, {$stats['deleted']} removed; safety backup #{$safetyBackup->id})");

        return [
            'safety_backup' => $safetyBackup,
            ...$stats,
        ];
    }

    /**
     * Returns recent snapshots accessible by the given user for the Restore modal.
     *
     * @return Collection<int, PriceEntryBackup>
     */
    public function listAccessibleBackups(?User $user, int $limit = 20): Collection
    {
        if (! $user) {
            return collect();
        }

        $candidates = PriceEntryBackup::query()
            ->with(['creator:id,name', 'restorer:id,name'])
            ->visibleTo($user)
            ->latest('id')
            ->limit($limit * 3)
            ->get();

        return $candidates
            ->filter(fn (PriceEntryBackup $backup): bool => PriceEntryPolicy::canRestoreBackup($user, $backup))
            ->take($limit)
            ->values();
    }

    /**
     * Decodes and verifies the SHA-256 checksum of a backup payload.
     *
     * @return array<string, mixed>
     */
    public function decodeAndVerifyPayload(PriceEntryBackup $backup): array
    {
        $raw = (string) $backup->payload;

        if (str_starts_with($raw, 'gz:')) {
            $binary = base64_decode(substr($raw, 3), true);
            if ($binary === false) {
                throw new RuntimeException(__('admin.backup.checksum_failed'));
            }
            $json = @gzdecode($binary);
            if ($json === false) {
                throw new RuntimeException(__('admin.backup.checksum_failed'));
            }
        } else {
            $json = $raw;
        }

        $computed = hash('sha256', $json);
        if (! hash_equals((string) $backup->checksum, $computed)) {
            throw new RuntimeException(__('admin.backup.checksum_failed'));
        }

        $decoded = json_decode($json, true);
        if (! is_array($decoded) || ! array_key_exists('price_entries', $decoded)) {
            throw new RuntimeException(__('admin.backup.checksum_failed'));
        }

        return $decoded;
    }

    /**
     * Resolves and validates the effective brand scope for the actor.
     *
     * @param  array<int, int|string>|null  $requestedBrandIds
     * @return array<int, int>|null
     */
    protected function resolveEffectiveBrandScope(?User $actor, ?array $requestedBrandIds, bool $isSuperAdmin): ?array
    {
        if ($isSuperAdmin) {
            if ($requestedBrandIds === null) {
                return null;
            }

            $ids = array_values(array_unique(array_filter(array_map('intval', $requestedBrandIds), fn (int $id): bool => $id > 0)));
            sort($ids);

            return $ids;
        }

        // Non-super-admin is ALWAYS strictly constrained to their accessible brands
        $accessible = array_values(array_unique(array_map('intval', $actor->accessibleBrandIds())));
        sort($accessible);

        if ($requestedBrandIds === null) {
            return $accessible;
        }

        $requested = array_values(array_unique(array_filter(array_map('intval', $requestedBrandIds), fn (int $id): bool => $id > 0)));
        $disallowed = array_diff($requested, $accessible);

        if (! empty($disallowed)) {
            throw new AuthorizationException(__('admin.backup.unauthorized_scope'));
        }

        sort($requested);

        return $requested;
    }

    protected function encodePayload(string $canonicalJson): string
    {
        if (function_exists('gzencode')) {
            $compressed = @gzencode($canonicalJson, 6);
            if ($compressed !== false) {
                return 'gz:' . base64_encode($compressed);
            }
        }

        return $canonicalJson;
    }

    protected function defaultLabel(string $reason): string
    {
        $timestamp = now()->format('Y-m-d H:i');

        return match ($reason) {
            PriceEntryBackup::REASON_PRE_RESTORE => "Pre-restore safety ({$timestamp})",
            PriceEntryBackup::REASON_SCHEDULED   => "Scheduled snapshot ({$timestamp})",
            default                              => "Manual snapshot ({$timestamp})",
        };
    }

    /**
     * Retains at most N snapshots per scope bucket so old backups are pruned safely
     * without affecting other scopes or deleting the newly created backup.
     */
    protected function pruneOldSnapshots(PriceEntryBackup $latest): void
    {
        $retention = max(1, (int) config('pricing.backup_retention', self::DEFAULT_RETENTION));

        $query = PriceEntryBackup::query()->orderByDesc('id');

        if ($latest->scope_brand_ids === null) {
            $query->whereNull('scope_brand_ids');
        } else {
            $query->whereNotNull('scope_brand_ids');
        }

        $scopeKey = json_encode($latest->normalizedScopeBrandIds());

        $matchingIds = $query->get(['id', 'scope_brand_ids'])
            ->filter(fn (PriceEntryBackup $b): bool => json_encode($b->normalizedScopeBrandIds()) === $scopeKey)
            ->pluck('id')
            ->values();

        if ($matchingIds->count() <= $retention) {
            return;
        }

        $idsToPrune = $matchingIds->slice($retention)
            ->reject(fn ($id): bool => (int) $id === (int) $latest->id)
            ->all();

        if (! empty($idsToPrune)) {
            PriceEntryBackup::query()->whereIn('id', $idsToPrune)->delete();
        }
    }
}
