<?php

namespace App\Console\Commands;

use App\Services\VehicleReservationService;
use Illuminate\Console\Command;

class NotifyOverdueVehicleHoldsCommand extends Command
{
    protected $signature = 'reservations:notify-overdue-holds';

    protected $description = 'Notify brand managers about vehicle color holds that exceeded 24 hours (without auto-releasing stock).';

    public function handle(VehicleReservationService $service): int
    {
        $notified = $service->notifyOverdueHolds();

        $this->info("Notified overdue vehicle holds: {$notified}");

        return self::SUCCESS;
    }
}
