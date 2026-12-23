<?php

namespace App\Filament\Resources\VehicleReservationResource\Pages;

use App\Filament\Concerns\InteractsWithExcelColumnFilters;
use App\Filament\Resources\VehicleReservationResource;
use App\Models\VehicleReservation;
use Filament\Resources\Pages\ListRecords;
use Filament\Schemas\Components\Tabs\Tab;
use Illuminate\Database\Eloquent\Builder;

class ListVehicleReservations extends ListRecords
{
    use InteractsWithExcelColumnFilters;

    protected static string $resource = VehicleReservationResource::class;

    /**
     * Dynamically binds Echo private-channel listeners when broadcasting (Reverb/Pusher/Ably)
     * is configured, while keeping a zero-error polling fallback when BROADCAST_CONNECTION=null.
     *
     * @return array<string, string>
     */
    public function getListeners(): array
    {
        $listeners = [
            'vehicle-reservations-refresh' => 'refreshLiveReservations',
        ];

        $broadcaster = (string) config('broadcasting.default', 'null');
        if (in_array($broadcaster, ['', 'null', 'log'], true)) {
            return $listeners;
        }

        $user = auth()->user();
        if (! $user) {
            return $listeners;
        }

        $channels = [];
        if ($user->hasRole('super_admin') || (method_exists($user, 'hasAllBrandsAccess') && $user->hasAllBrandsAccess())) {
            $channels[] = 'admin.reservations';
        } elseif (method_exists($user, 'accessibleBrandIds')) {
            foreach ($user->accessibleBrandIds() as $brandId) {
                $channels[] = "admin.brand.{$brandId}.reservations";
            }
        }

        foreach ($channels as $channel) {
            $listeners["echo-private:{$channel},.reservation.created"] = 'refreshLiveReservations';
            $listeners["echo-private:{$channel},.reservation.status-changed"] = 'refreshLiveReservations';
            $listeners["echo-private:{$channel},.reservation.overdue-notified"] = 'refreshLiveReservations';
        }

        return $listeners;
    }

    public function refreshLiveReservations(): void
    {
        if (! empty($this->mountedActions)) {
            return;
        }

        $this->dispatch('refresh-notifications');
    }

    public function getTabs(): array
    {
        $baseQuery = static::$resource::getEloquentQuery();

        $counts = (clone $baseQuery)
            ->reorder()
            ->selectRaw('status, COUNT(*) as total')
            ->groupBy('status')
            ->pluck('total', 'status')
            ->all();

        $allCount = array_sum(array_map('intval', $counts));
        $onHoldCount = (int) ($counts[VehicleReservation::STATUS_ON_HOLD] ?? 0);
        $pendingCount = (int) ($counts[VehicleReservation::STATUS_PENDING_APPROVAL] ?? 0);
        $bookedCount = (int) ($counts[VehicleReservation::STATUS_BOOKED] ?? 0);
        $closedCount = (int) ($counts[VehicleReservation::STATUS_RELEASED] ?? 0)
            + (int) ($counts[VehicleReservation::STATUS_REJECTED] ?? 0)
            + (int) ($counts[VehicleReservation::STATUS_CANCELLED] ?? 0);

        return [
            'all' => Tab::make(__('admin.reservations.tab_all'))
                ->badge($allCount),

            'on_hold' => Tab::make(__('admin.reservations.tab_on_hold'))
                ->badge($onHoldCount)
                ->badgeColor('warning')
                ->modifyQueryUsing(fn (Builder $query): Builder => $query->where('status', VehicleReservation::STATUS_ON_HOLD)),

            'pending_approval' => Tab::make(__('admin.reservations.tab_pending_approval'))
                ->badge($pendingCount)
                ->badgeColor('info')
                ->modifyQueryUsing(fn (Builder $query): Builder => $query->where('status', VehicleReservation::STATUS_PENDING_APPROVAL)),

            'booked' => Tab::make(__('admin.reservations.tab_booked'))
                ->badge($bookedCount)
                ->badgeColor('success')
                ->modifyQueryUsing(fn (Builder $query): Builder => $query->where('status', VehicleReservation::STATUS_BOOKED)),

            'closed' => Tab::make(__('admin.reservations.tab_closed'))
                ->badge($closedCount)
                ->badgeColor('gray')
                ->modifyQueryUsing(fn (Builder $query): Builder => $query->whereIn('status', VehicleReservation::CLOSED_STATUSES)),
        ];
    }
}
