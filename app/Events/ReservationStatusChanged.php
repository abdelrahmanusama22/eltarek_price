<?php

namespace App\Events;

use App\Models\VehicleReservation;
use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

class ReservationStatusChanged implements ShouldBroadcastNow
{
    use Dispatchable;
    use InteractsWithSockets;
    use SerializesModels;

    public int $reservationId;
    public int $priceEntryId;
    public int $brandId;
    public int $salesRepId;
    public string $statusFrom;
    public string $statusTo;
    public string $action;
    public bool $isStoppedEntry;

    public function __construct(
        VehicleReservation $reservation,
        string $statusFrom,
        string $statusTo,
        string $action,
    ) {
        $reservation->loadMissing('priceEntry');

        $this->reservationId = (int) $reservation->id;
        $this->priceEntryId = (int) $reservation->price_entry_id;
        $this->brandId = (int) $reservation->brand_id;
        $this->salesRepId = (int) $reservation->sales_rep_id;
        $this->statusFrom = $statusFrom;
        $this->statusTo = $statusTo;
        $this->action = $action;
        $this->isStoppedEntry = (string) ($reservation->priceEntry?->hold_status ?? 'NO') === 'STOP';
    }

    /**
     * @return array<int, PrivateChannel>
     */
    public function broadcastOn(): array
    {
        $channels = [
            new PrivateChannel('admin.super.reservations'),
            new PrivateChannel("sales.user.{$this->salesRepId}"),
            new PrivateChannel("sales.price-entry.{$this->priceEntryId}"),
        ];

        if (! $this->isStoppedEntry) {
            $channels[] = new PrivateChannel('admin.reservations');
            $channels[] = new PrivateChannel("admin.brand.{$this->brandId}.reservations");
        }

        return $channels;
    }

    public function broadcastAs(): string
    {
        return 'reservation.status-changed';
    }

    /**
     * @return array<string, mixed>
     */
    public function broadcastWith(): array
    {
        return [
            'reservation_id' => $this->reservationId,
            'price_entry_id' => $this->priceEntryId,
            'brand_id'       => $this->brandId,
            'sales_rep_id'   => $this->salesRepId,
            'status_from'    => $this->statusFrom,
            'status_to'      => $this->statusTo,
            'action'         => $this->action,
        ];
    }
}
