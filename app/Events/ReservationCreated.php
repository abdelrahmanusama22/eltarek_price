<?php

namespace App\Events;

use App\Models\VehicleReservation;
use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

class ReservationCreated implements ShouldBroadcastNow
{
    use Dispatchable;
    use InteractsWithSockets;
    use SerializesModels;

    public int $reservationId;
    public int $priceEntryId;
    public int $brandId;
    public int $salesRepId;
    public string $status;
    public string $paymentType;
    public string $colorName;
    public float $finalPriceSnapshot;
    public bool $isDirectBooking;
    public bool $isStoppedEntry;

    public function __construct(VehicleReservation $reservation, bool $isDirectBooking = false)
    {
        $reservation->loadMissing('priceEntry');

        $this->reservationId = (int) $reservation->id;
        $this->priceEntryId = (int) $reservation->price_entry_id;
        $this->brandId = (int) $reservation->brand_id;
        $this->salesRepId = (int) $reservation->sales_rep_id;
        $this->status = (string) $reservation->status;
        $this->paymentType = (string) $reservation->payment_type;
        $this->colorName = (string) $reservation->color_name;
        $this->finalPriceSnapshot = (float) $reservation->final_price_snapshot;
        $this->isDirectBooking = $isDirectBooking;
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
        return 'reservation.created';
    }

    /**
     * @return array<string, mixed>
     */
    public function broadcastWith(): array
    {
        return [
            'reservation_id'       => $this->reservationId,
            'price_entry_id'       => $this->priceEntryId,
            'brand_id'             => $this->brandId,
            'sales_rep_id'         => $this->salesRepId,
            'status'               => $this->status,
            'payment_type'         => $this->paymentType,
            'color_name'           => $this->colorName,
            'final_price_snapshot' => $this->finalPriceSnapshot,
            'is_direct_booking'    => $this->isDirectBooking,
        ];
    }
}
