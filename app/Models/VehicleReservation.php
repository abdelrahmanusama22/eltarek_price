<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use LogicException;
use Spatie\Activitylog\Models\Activity;

class VehicleReservation extends Model
{
    public const STATUS_ON_HOLD = 'on_hold';
    public const STATUS_PENDING_APPROVAL = 'pending_approval';
    public const STATUS_BOOKED = 'booked';
    public const STATUS_RELEASED = 'released';
    public const STATUS_REJECTED = 'rejected';
    public const STATUS_CANCELLED = 'cancelled';

    public const PAYMENT_CASH = 'cash';
    public const PAYMENT_INSTALLMENT = 'installment';

    public const AUDIT_LOG_NAME = 'vehicle_reservations';

    public const ACTION_HOLD_CREATED = 'hold_created';
    public const ACTION_DIRECT_BOOKING_SUBMITTED = 'direct_booking_submitted';
    public const ACTION_OVERDUE_24H_NOTIFIED = 'overdue_24h_notified';
    public const ACTION_BOOKING_FORM_SUBMITTED = 'booking_form_submitted';
    public const ACTION_BOOKING_APPROVED = 'booking_approved';
    public const ACTION_BOOKING_REJECTED = 'booking_rejected';
    public const ACTION_RELEASED_BY_MANAGER = 'released_by_manager';
    public const ACTION_BOOKING_CANCELLED = 'booking_cancelled';
    public const ACTION_STOCK_MANUAL_EDIT_NOTED = 'stock_manual_edit_noted';

    /**
     * @var array<int, string>
     */
    public const ACTIVE_STATUSES = [
        self::STATUS_ON_HOLD,
        self::STATUS_PENDING_APPROVAL,
        self::STATUS_BOOKED,
    ];

    /**
     * @var array<int, string>
     */
    public const CLOSED_STATUSES = [
        self::STATUS_RELEASED,
        self::STATUS_REJECTED,
        self::STATUS_CANCELLED,
    ];

    /**
     * Commercial & pricing snapshot columns that must remain immutable after creation.
     *
     * @var array<int, string>
     */
    public const IMMUTABLE_SNAPSHOT_FIELDS = [
        'price_entry_id',
        'brand_id',
        'sales_rep_id',
        'color_key',
        'color_name',
        'color_code',
        'interior_color',
        'roof_color',
        'color_additional_price',
        'model_name_snapshot',
        'model_sales_code_snapshot',
        'year_snapshot',
        'payment_type',
        'selected_offer_id',
        'offer_template_id',
        'bulk_offer_id',
        'selected_offer_title',
        'official_price_snapshot',
        'execution_price_snapshot',
        'offer_price_snapshot',
        'final_price_snapshot',
    ];

    protected $fillable = [
        'price_entry_id',
        'brand_id',
        'sales_rep_id',
        'color_key',
        'color_name',
        'color_code',
        'interior_color',
        'roof_color',
        'color_additional_price',
        'model_name_snapshot',
        'model_sales_code_snapshot',
        'year_snapshot',
        'status',
        'payment_type',
        'selected_offer_id',
        'offer_template_id',
        'bulk_offer_id',
        'selected_offer_title',
        'official_price_snapshot',
        'execution_price_snapshot',
        'offer_price_snapshot',
        'final_price_snapshot',
        'notes',
        'booking_form_path',
        'booking_form_original_name',
        'hold_created_at',
        'expires_at',
        'overdue_notified_at',
        'submitted_for_approval_at',
        'approved_by',
        'approved_at',
        'released_by',
        'released_at',
        'release_reason',
    ];

    protected function casts(): array
    {
        return [
            'color_additional_price'    => 'decimal:2',
            'official_price_snapshot'   => 'decimal:2',
            'execution_price_snapshot'  => 'decimal:2',
            'offer_price_snapshot'      => 'decimal:2',
            'final_price_snapshot'      => 'decimal:2',
            'year_snapshot'             => 'integer',
            'hold_created_at'           => 'datetime',
            'expires_at'                => 'datetime',
            'overdue_notified_at'       => 'datetime',
            'submitted_for_approval_at' => 'datetime',
            'approved_at'               => 'datetime',
            'released_at'               => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::updating(function (self $reservation): void {
            foreach (self::IMMUTABLE_SNAPSHOT_FIELDS as $field) {
                if ($reservation->isDirty($field)) {
                    throw new LogicException("VehicleReservation snapshot field [{$field}] is immutable.");
                }
            }
        });
    }

    /**
     * Deterministic key identifying an entry inside `PriceEntry::available_colors`.
     *
     * @param  array<string, mixed>  $color
     */
    public static function buildColorKey(array $color): string
    {
        $parts = [
            mb_strtolower(trim((string) ($color['color_name'] ?? ''))),
            mb_strtolower(trim((string) ($color['color_code'] ?? ''))),
            mb_strtolower(trim((string) ($color['interior_color'] ?? ''))),
            mb_strtolower(trim((string) ($color['roof_color'] ?? ''))),
        ];

        return sha1(implode('|', $parts));
    }

    /**
     * @return array<string, string>
     */
    public static function statusOptions(string $namespace = 'admin'): array
    {
        $prefix = $namespace === 'sales' ? 'sales.reservations.statuses.' : 'admin.reservations.statuses.';

        return [
            self::STATUS_ON_HOLD          => __($prefix . self::STATUS_ON_HOLD),
            self::STATUS_PENDING_APPROVAL => __($prefix . self::STATUS_PENDING_APPROVAL),
            self::STATUS_BOOKED           => __($prefix . self::STATUS_BOOKED),
            self::STATUS_RELEASED         => __($prefix . self::STATUS_RELEASED),
            self::STATUS_REJECTED         => __($prefix . self::STATUS_REJECTED),
            self::STATUS_CANCELLED        => __($prefix . self::STATUS_CANCELLED),
        ];
    }

    /**
     * @return array<string, string>
     */
    public static function paymentTypeOptions(string $namespace = 'admin'): array
    {
        $prefix = $namespace === 'sales' ? 'sales.reservations.payment_types.' : 'admin.reservations.payment_types.';

        return [
            self::PAYMENT_CASH        => __($prefix . self::PAYMENT_CASH),
            self::PAYMENT_INSTALLMENT => __($prefix . self::PAYMENT_INSTALLMENT),
        ];
    }

    public function isOverdue(): bool
    {
        return $this->status === self::STATUS_ON_HOLD
            && $this->expires_at !== null
            && $this->expires_at->isPast();
    }

    public function canSubmitBookingForm(): bool
    {
        return $this->status === self::STATUS_ON_HOLD;
    }

    public function scopeOverdue(Builder $query): Builder
    {
        return $query
            ->where('status', self::STATUS_ON_HOLD)
            ->whereNotNull('expires_at')
            ->where('expires_at', '<=', now());
    }

    /**
     * Reuses the exact existing User / PriceEntry scoping rules:
     * - `super_admin`: unrestricted
     * - Users with `all_brands`: all brands where the linked PriceEntry is visible (non-STOP)
     * - Scoped users: only reservations whose brand is in `brand_user` AND whose PriceEntry is visible (non-STOP)
     */
    public function scopeVisibleToAdmin(Builder $query, ?User $user): Builder
    {
        if (! $user) {
            return $query->whereRaw('0 = 1');
        }

        if ($user->hasRole('super_admin')) {
            return $query;
        }

        if (! (method_exists($user, 'hasAllBrandsAccess') && $user->hasAllBrandsAccess())) {
            $brandIds = $user->accessibleBrandIds();

            if (empty($brandIds)) {
                return $query->whereRaw('0 = 1');
            }

            $query->whereIn($query->qualifyColumn('brand_id'), $brandIds);
        }

        return $query->whereHas('priceEntry', fn (Builder $priceEntryQuery): Builder => $priceEntryQuery->visibleToAdmin($user));
    }

    public function priceEntry(): BelongsTo
    {
        return $this->belongsTo(PriceEntry::class);
    }

    public function brand(): BelongsTo
    {
        return $this->belongsTo(Brand::class);
    }

    public function salesRep(): BelongsTo
    {
        return $this->belongsTo(SalesUser::class, 'sales_rep_id');
    }

    public function offerTemplate(): BelongsTo
    {
        return $this->belongsTo(OfferTemplate::class);
    }

    public function bulkOffer(): BelongsTo
    {
        return $this->belongsTo(BulkOffer::class);
    }

    public function approver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by');
    }

    public function releaser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'released_by');
    }

    public function auditLogs(): MorphMany
    {
        return $this->morphMany(Activity::class, 'subject')
            ->where('log_name', self::AUDIT_LOG_NAME)
            ->latest('created_at')
            ->latest('id');
    }

    public function vehicleLabel(): string
    {
        $parts = array_filter([
            $this->brand?->name,
            $this->model_name_snapshot ?: $this->priceEntry?->model_name,
            $this->year_snapshot ?: $this->priceEntry?->year,
        ]);

        return implode(' ', $parts) ?: ('#' . $this->price_entry_id);
    }
}
