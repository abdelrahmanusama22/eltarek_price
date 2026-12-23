<?php

namespace App\Filament\Resources;

use App\Filament\Resources\VehicleReservationResource\Pages;
use App\Filament\Support\ExcelColumnFilter;
use App\Models\Brand;
use App\Models\SalesUser;
use App\Models\VehicleReservation;
use App\Policies\VehicleReservationPolicy;
use App\Services\VehicleReservationService;
use Filament\Actions;
use Filament\Forms;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Enums\FiltersLayout;
use Filament\Tables\Table;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\HtmlString;

class VehicleReservationResource extends Resource
{
    protected static ?string $model = VehicleReservation::class;

    public static function getNavigationIcon(): string|\BackedEnum|null
    {
        return 'heroicon-o-bookmark-square';
    }

    public static function getNavigationGroup(): string|\UnitEnum|null
    {
        return __('admin.nav_groups.pricing');
    }

    public static function getNavigationSort(): ?int
    {
        return 3;
    }

    public static function getNavigationLabel(): string
    {
        return __('admin.nav.vehicle_reservations');
    }

    public static function getModelLabel(): string
    {
        return __('admin.nav.vehicle_reservation');
    }

    public static function getPluralModelLabel(): string
    {
        return __('admin.nav.vehicle_reservations');
    }

    public static function getNavigationBadge(): ?string
    {
        $user = auth()->user();
        if (! $user) {
            return null;
        }

        $attentionCount = static::getEloquentQuery()
            ->where(function (Builder $query): void {
                $query->where('status', VehicleReservation::STATUS_PENDING_APPROVAL)
                    ->orWhere(function (Builder $overdue): void {
                        $overdue->where('status', VehicleReservation::STATUS_ON_HOLD)
                            ->whereNotNull('expires_at')
                            ->where('expires_at', '<=', now());
                    });
            })
            ->count();

        return $attentionCount > 0 ? (string) $attentionCount : null;
    }

    public static function getNavigationBadgeColor(): string|array|null
    {
        return 'warning';
    }

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()
            ->with(['brand', 'priceEntry', 'salesRep', 'approver', 'releaser'])
            ->visibleToAdmin(auth()->user());
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                Tables\Columns\TextColumn::make('id')
                    ->label('#')
                    ->sortable()
                    ->searchable()
                    ->weight('bold'),

                Tables\Columns\TextColumn::make('brand.name')
                    ->label(fn (): HtmlString => ExcelColumnFilter::multiSelectLabel(
                        __('admin.reservations.col_brand'),
                        'brand_id',
                        ExcelColumnFilter::distinctRelationOptions(
                            static::getEloquentQuery(),
                            'vehicle_reservations.brand_id',
                            Brand::class,
                        ),
                    ))
                    ->sortable()
                    ->searchable()
                    ->badge()
                    ->color('primary'),

                Tables\Columns\TextColumn::make('model_name_snapshot')
                    ->label(fn (): HtmlString => ExcelColumnFilter::multiSelectLabel(
                        __('admin.reservations.col_vehicle'),
                        'model_name_snapshot',
                        ExcelColumnFilter::distinctColumnOptions(
                            static::getEloquentQuery(),
                            'vehicle_reservations.model_name_snapshot',
                        ),
                        wide: true,
                    ))
                    ->description(fn (VehicleReservation $record): string => trim(implode(' · ', array_filter([
                        $record->model_sales_code_snapshot,
                        $record->year_snapshot ? (string) $record->year_snapshot : null,
                    ]))))
                    ->searchable(['model_name_snapshot', 'model_sales_code_snapshot'])
                    ->sortable()
                    ->weight('semibold'),

                Tables\Columns\TextColumn::make('color_name')
                    ->label(fn (): HtmlString => ExcelColumnFilter::multiSelectLabel(
                        __('admin.reservations.col_color'),
                        'color_name',
                        ExcelColumnFilter::distinctColumnOptions(
                            static::getEloquentQuery(),
                            'vehicle_reservations.color_name',
                        ),
                    ))
                    ->formatStateUsing(function (VehicleReservation $record): HtmlString {
                        $swatch = e($record->color_code ?: '#FFFFFF');
                        $name = e($record->color_name);
                        $sub = $record->interior_color ? ' <span class="text-xs text-gray-400">(' . e($record->interior_color) . ')</span>' : '';

                        return new HtmlString(
                            '<span class="inline-flex items-center gap-2">'
                            . '<span class="w-3.5 h-3.5 rounded-full border border-gray-400 shrink-0" style="background-color:' . $swatch . '"></span>'
                            . '<span>' . $name . $sub . '</span>'
                            . '</span>'
                        );
                    })
                    ->searchable()
                    ->sortable(),

                Tables\Columns\TextColumn::make('salesRep.name')
                    ->label(fn (): HtmlString => ExcelColumnFilter::multiSelectLabel(
                        __('admin.reservations.col_sales_rep'),
                        'sales_rep_id',
                        ExcelColumnFilter::distinctRelationOptions(
                            static::getEloquentQuery(),
                            'vehicle_reservations.sales_rep_id',
                            SalesUser::class,
                        ),
                        wide: true,
                    ))
                    ->description(fn (VehicleReservation $record): ?string => $record->salesRep?->phone ?: $record->salesRep?->email)
                    ->searchable()
                    ->sortable(),

                Tables\Columns\TextColumn::make('payment_type')
                    ->label(fn (): HtmlString => ExcelColumnFilter::multiSelectLabel(
                        __('admin.reservations.col_payment'),
                        'payment_type',
                        VehicleReservation::paymentTypeOptions('admin'),
                    ))
                    ->badge()
                    ->formatStateUsing(fn (string $state): string => __('admin.reservations.payment_types.' . $state))
                    ->color(fn (string $state): string => $state === VehicleReservation::PAYMENT_INSTALLMENT ? 'info' : 'gray')
                    ->description(function (VehicleReservation $record): ?string {
                        if (! filled($record->selected_offer_title)) {
                            return null;
                        }

                        if ($record->offer_price_snapshot !== null) {
                            return $record->selected_offer_title . ' (' . number_format((float) $record->offer_price_snapshot, 2) . ' EGP)';
                        }

                        return $record->selected_offer_title;
                    })
                    ->sortable(),

                Tables\Columns\TextColumn::make('final_price_snapshot')
                    ->label(__('admin.reservations.col_locked_price'))
                    ->formatStateUsing(fn ($state): string => number_format((float) $state, 2) . ' EGP')
                    ->description(fn (VehicleReservation $record): string => $record->offer_price_snapshot !== null
                        ? __('admin.reservations.price_snapshot_sub_with_offer', [
                            'offer'     => number_format((float) $record->offer_price_snapshot, 0),
                            'official'  => number_format((float) $record->official_price_snapshot, 0),
                            'execution' => number_format((float) $record->execution_price_snapshot, 0),
                        ])
                        : __('admin.reservations.price_snapshot_sub', [
                            'official'  => number_format((float) $record->official_price_snapshot, 0),
                            'execution' => number_format((float) $record->execution_price_snapshot, 0),
                        ]))
                    ->weight('bold')
                    ->sortable(),

                Tables\Columns\TextColumn::make('status')
                    ->label(fn (): HtmlString => ExcelColumnFilter::multiSelectLabel(
                        __('admin.reservations.col_status'),
                        'status',
                        VehicleReservation::statusOptions('admin'),
                    ))
                    ->badge()
                    ->formatStateUsing(fn (string $state): string => __('admin.reservations.statuses.' . $state))
                    ->color(fn (string $state): string => match ($state) {
                        VehicleReservation::STATUS_ON_HOLD          => 'warning',
                        VehicleReservation::STATUS_PENDING_APPROVAL => 'info',
                        VehicleReservation::STATUS_BOOKED           => 'success',
                        VehicleReservation::STATUS_REJECTED         => 'danger',
                        VehicleReservation::STATUS_CANCELLED        => 'danger',
                        default                                     => 'gray',
                    })
                    ->sortable(),

                Tables\Columns\TextColumn::make('overdue_indicator')
                    ->label(fn (): HtmlString => ExcelColumnFilter::ternaryLabel(
                        __('admin.reservations.col_overdue'),
                        'overdue_24h',
                        __('admin.reservations.filter_overdue_only'),
                        __('admin.reservations.filter_not_overdue'),
                        __('admin.excel_filter.all_entries'),
                    ))
                    ->state(fn (VehicleReservation $record): string => $record->isOverdue()
                        ? __('admin.reservations.overdue_badge')
                        : ($record->status === VehicleReservation::STATUS_ON_HOLD && $record->expires_at
                            ? $record->expires_at->diffForHumans()
                            : '—'))
                    ->badge()
                    ->color(fn (VehicleReservation $record): string => $record->isOverdue() ? 'danger' : 'gray'),

                Tables\Columns\TextColumn::make('hold_created_at')
                    ->label(__('admin.reservations.col_created_at'))
                    ->dateTime('M d, Y H:i')
                    ->sortable()
                    ->toggleable(),
            ])
            ->defaultSort('created_at', 'desc')
            ->poll(fn ($livewire): ?string => empty($livewire->mountedActions) ? '10s' : null)
            ->filters([
                ExcelColumnFilter::selectFilter(
                    'brand_id',
                    __('admin.reservations.col_brand'),
                    'vehicle_reservations.brand_id',
                    fn (): array => ExcelColumnFilter::distinctRelationOptions(
                        static::getEloquentQuery(),
                        'vehicle_reservations.brand_id',
                        Brand::class,
                    ),
                ),

                ExcelColumnFilter::selectFilter(
                    'model_name_snapshot',
                    __('admin.reservations.col_vehicle'),
                    'vehicle_reservations.model_name_snapshot',
                    fn (): array => ExcelColumnFilter::distinctColumnOptions(
                        static::getEloquentQuery(),
                        'vehicle_reservations.model_name_snapshot',
                    ),
                ),

                ExcelColumnFilter::selectFilter(
                    'color_name',
                    __('admin.reservations.col_color'),
                    'vehicle_reservations.color_name',
                    fn (): array => ExcelColumnFilter::distinctColumnOptions(
                        static::getEloquentQuery(),
                        'vehicle_reservations.color_name',
                    ),
                ),

                ExcelColumnFilter::selectFilter(
                    'sales_rep_id',
                    __('admin.reservations.col_sales_rep'),
                    'vehicle_reservations.sales_rep_id',
                    fn (): array => ExcelColumnFilter::distinctRelationOptions(
                        static::getEloquentQuery(),
                        'vehicle_reservations.sales_rep_id',
                        SalesUser::class,
                    ),
                ),

                ExcelColumnFilter::selectFilter(
                    'payment_type',
                    __('admin.reservations.col_payment'),
                    'vehicle_reservations.payment_type',
                    fn (): array => VehicleReservation::paymentTypeOptions('admin'),
                ),

                ExcelColumnFilter::selectFilter(
                    'status',
                    __('admin.reservations.col_status'),
                    'vehicle_reservations.status',
                    fn (): array => VehicleReservation::statusOptions('admin'),
                ),

                Tables\Filters\TernaryFilter::make('overdue_24h')
                    ->label(__('admin.reservations.col_overdue'))
                    ->queries(
                        true: fn (Builder $query): Builder => $query->overdue(),
                        false: fn (Builder $query): Builder => $query->where(function (Builder $q): void {
                            $q->where('status', '!=', VehicleReservation::STATUS_ON_HOLD)
                                ->orWhereNull('expires_at')
                                ->orWhere('expires_at', '>', now());
                        }),
                        blank: fn (Builder $query): Builder => $query,
                    ),
            ], layout: FiltersLayout::Hidden)
            ->actions([
                // 1. Inspect Details, Booking Form Preview/Download & Audit Timeline
                Actions\Action::make('inspect')
                    ->label(__('admin.reservations.action_inspect'))
                    ->icon('heroicon-m-eye')
                    ->color('gray')
                    ->visible(fn (VehicleReservation $record): bool => VehicleReservationPolicy::canAccessReservation(auth()->user(), $record))
                    ->modalHeading(fn (VehicleReservation $record): string => __('admin.reservations.inspect_heading', [
                        'id'      => $record->id,
                        'vehicle' => $record->vehicleLabel(),
                    ]))
                    ->modalSubmitAction(false)
                    ->modalCancelActionLabel(__('admin.common.close'))
                    ->modalWidth('4xl')
                    ->modalContent(function (VehicleReservation $record): View {
                        abort_unless(VehicleReservationPolicy::canAccessReservation(auth()->user(), $record), 403);

                        return view(
                            'filament.resources.vehicle-reservations.details-modal',
                            [
                                'reservation' => $record->load(['brand', 'priceEntry', 'salesRep', 'approver', 'releaser']),
                                'auditLogs'   => $record->auditLogs()->with('causer')->get(),
                            ]
                        );
                    }),

                // 1b. Quick Booking Form Preview (protected route)
                Actions\Action::make('booking_form_preview')
                    ->label(__('admin.reservations.action_booking_form'))
                    ->icon('heroicon-m-document-text')
                    ->color('info')
                    ->url(fn (VehicleReservation $record): string => route('admin.reservations.booking-form', [
                        'reservation' => $record->id,
                        'preview'     => 1,
                    ]))
                    ->openUrlInNewTab()
                    ->visible(fn (VehicleReservation $record): bool => filled($record->booking_form_path)
                        && VehicleReservationPolicy::canAccessReservation(auth()->user(), $record)),

                // 2. Approve Booking (pending_approval -> booked; stock stays deducted)
                Actions\Action::make('approve_booking')
                    ->label(__('admin.reservations.action_approve'))
                    ->icon('heroicon-m-check-circle')
                    ->color('success')
                    ->requiresConfirmation()
                    ->modalHeading(__('admin.reservations.approve_heading'))
                    ->modalDescription(__('admin.reservations.approve_desc'))
                    ->visible(fn (VehicleReservation $record): bool => $record->status === VehicleReservation::STATUS_PENDING_APPROVAL
                        && VehicleReservationPolicy::canManageReservation(auth()->user(), $record))
                    ->action(function (VehicleReservation $record): void {
                        $actor = auth()->user();
                        abort_unless(VehicleReservationPolicy::canManageReservation($actor, $record), 403);

                        app(VehicleReservationService::class)->approveBooking($record, $actor);

                        Notification::make()
                            ->title(__('admin.reservations.notif_approved', ['id' => $record->id]))
                            ->success()
                            ->send();
                    }),

                // 3. Reject Booking (pending_approval -> rejected; +1 stock)
                Actions\Action::make('reject_booking')
                    ->label(__('admin.reservations.action_reject'))
                    ->icon('heroicon-m-x-circle')
                    ->color('danger')
                    ->modalHeading(__('admin.reservations.reject_heading'))
                    ->modalDescription(__('admin.reservations.reject_desc'))
                    ->form([
                        Forms\Components\Textarea::make('release_reason')
                            ->label(__('admin.reservations.reason_label'))
                            ->placeholder(__('admin.reservations.reason_ph'))
                            ->rows(2)
                            ->maxLength(500),
                    ])
                    ->visible(fn (VehicleReservation $record): bool => $record->status === VehicleReservation::STATUS_PENDING_APPROVAL
                        && VehicleReservationPolicy::canManageReservation(auth()->user(), $record))
                    ->action(function (VehicleReservation $record, array $data): void {
                        $actor = auth()->user();
                        abort_unless(VehicleReservationPolicy::canManageReservation($actor, $record), 403);

                        app(VehicleReservationService::class)->rejectBooking(
                            $record,
                            $actor,
                            $data['release_reason'] ?? null,
                        );

                        Notification::make()
                            ->title(__('admin.reservations.notif_rejected', ['id' => $record->id]))
                            ->warning()
                            ->send();
                    }),

                // 4. Release / Pull Car Back (on_hold or pending_approval -> released; +1 stock)
                Actions\Action::make('release_hold')
                    ->label(__('admin.reservations.action_release'))
                    ->icon('heroicon-m-arrow-uturn-left')
                    ->color('warning')
                    ->modalHeading(__('admin.reservations.release_heading'))
                    ->modalDescription(__('admin.reservations.release_desc'))
                    ->form([
                        Forms\Components\Textarea::make('release_reason')
                            ->label(__('admin.reservations.reason_label'))
                            ->placeholder(__('admin.reservations.reason_ph'))
                            ->rows(2)
                            ->maxLength(500),
                    ])
                    ->visible(fn (VehicleReservation $record): bool => in_array($record->status, [
                            VehicleReservation::STATUS_ON_HOLD,
                            VehicleReservation::STATUS_PENDING_APPROVAL,
                        ], true)
                        && VehicleReservationPolicy::canManageReservation(auth()->user(), $record))
                    ->action(function (VehicleReservation $record, array $data): void {
                        $actor = auth()->user();
                        abort_unless(VehicleReservationPolicy::canManageReservation($actor, $record), 403);

                        app(VehicleReservationService::class)->releaseHold(
                            $record,
                            $actor,
                            $data['release_reason'] ?? null,
                        );

                        Notification::make()
                            ->title(__('admin.reservations.notif_released', ['id' => $record->id]))
                            ->warning()
                            ->send();
                    }),

                // 5. Cancel Booking (booked -> cancelled; +1 stock)
                Actions\Action::make('cancel_booking')
                    ->label(__('admin.reservations.action_cancel'))
                    ->icon('heroicon-m-no-symbol')
                    ->color('danger')
                    ->modalHeading(__('admin.reservations.cancel_heading'))
                    ->modalDescription(__('admin.reservations.cancel_desc'))
                    ->form([
                        Forms\Components\Textarea::make('release_reason')
                            ->label(__('admin.reservations.reason_label'))
                            ->placeholder(__('admin.reservations.reason_ph'))
                            ->rows(2)
                            ->maxLength(500),
                    ])
                    ->visible(fn (VehicleReservation $record): bool => $record->status === VehicleReservation::STATUS_BOOKED
                        && VehicleReservationPolicy::canManageReservation(auth()->user(), $record))
                    ->action(function (VehicleReservation $record, array $data): void {
                        $actor = auth()->user();
                        abort_unless(VehicleReservationPolicy::canManageReservation($actor, $record), 403);

                        app(VehicleReservationService::class)->cancelBooking(
                            $record,
                            $actor,
                            $data['release_reason'] ?? null,
                        );

                        Notification::make()
                            ->title(__('admin.reservations.notif_cancelled', ['id' => $record->id]))
                            ->warning()
                            ->send();
                    }),
            ])
            ->bulkActions([]);
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListVehicleReservations::route('/'),
        ];
    }
}
