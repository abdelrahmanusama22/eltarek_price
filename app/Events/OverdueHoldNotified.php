<?php

namespace App\Events;

use App\Models\VehicleReservation;
use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

class OverdueHoldNotified implements ShouldBroadcastNow
{
    use Dispatchable;
    use InteractsWithSockets;
    use SerializesModels;

    public int $reservationId;
    public int $priceEntryId;
    public int $brandId;
    public int $salesRepId;
    public ?string $overdueNotifiedAt;

    public function __construct(VehicleReservation $reservation)
    {
        $this->reservationId = (int) $reservation->id;
        $this->priceEntryId = (int) $reservation->price_entry_id;
        $this->brandId = (int) $reservation->brand_id;
        $this->salesRepId = (int) $reservation->sales_rep_id;
        $this->overdueNotifiedAt = $reservation->overdue_notified_at?->toIso8601String();
    }

    /**
     * @return array<int, PrivateChannel>
     */
    public function broadcastOn(): array
    {
        return [
            new PrivateChannel('admin.reservations'),
            new PrivateChannel("admin.brand.{$this->brandId}.reservations"),
            new PrivateChannel("sales.user.{$this->salesRepId}"),
        ];
    }

    public function broadcastAs(): string
    {
        return 'reservation.overdue-notified';
    }

    /**
     * @return array<string, mixed>
     */
    public function broadcastWith(): array
    {
        return [
            'reservation_id'      => $this->reservationId,
            'price_entry_id'      => $this->priceEntryId,
            'brand_id'            => $this->brandId,
            'sales_rep_id'        => $this->salesRepId,
            'overdue_notified_at' => $this->overdueNotifiedAt,
        ];
    }
}
