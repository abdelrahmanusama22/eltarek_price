<?php

namespace App\Http\Controllers;

use App\Models\VehicleReservation;
use App\Policies\VehicleReservationPolicy;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ReservationBookingFormController extends Controller
{
    public function showForSales(Request $request, VehicleReservation $reservation): StreamedResponse
    {
        $salesUser = Auth::guard('sales')->user();

        abort_unless(
            $salesUser !== null && app(VehicleReservationPolicy::class)->downloadBookingForm($salesUser, $reservation),
            403
        );

        return $this->streamBookingForm($request, $reservation);
    }

    public function showForAdmin(Request $request, VehicleReservation $reservation): StreamedResponse
    {
        $adminUser = Auth::guard('web')->user();

        abort_unless(
            $adminUser !== null && app(VehicleReservationPolicy::class)->downloadBookingForm($adminUser, $reservation),
            403
        );

        return $this->streamBookingForm($request, $reservation);
    }

    private function streamBookingForm(Request $request, VehicleReservation $reservation): StreamedResponse
    {
        $path = (string) ($reservation->booking_form_path ?? '');
        abort_if($path === '' || str_contains($path, '..'), 404);

        $disk = Storage::disk('local');
        abort_unless($disk->exists($path), 404);

        $extension = strtolower(pathinfo($path, PATHINFO_EXTENSION));
        $downloadName = $reservation->booking_form_original_name
            ?: ('reservation-' . $reservation->id . '-booking-form.' . ($extension ?: 'pdf'));
        $downloadName = preg_replace('/[^A-Za-z0-9._-]+/', '_', $downloadName) ?: ('booking-form-' . $reservation->id);

        $mimeType = $disk->mimeType($path) ?: 'application/octet-stream';
        $inline = $request->boolean('preview') && in_array($extension, ['jpg', 'jpeg', 'png', 'webp', 'pdf'], true);

        $headers = [
            'Content-Type'           => $mimeType,
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control'          => 'private, no-store, max-age=0',
        ];

        if ($inline) {
            return $disk->response($path, $downloadName, $headers);
        }

        return $disk->download($path, $downloadName, $headers);
    }
}
