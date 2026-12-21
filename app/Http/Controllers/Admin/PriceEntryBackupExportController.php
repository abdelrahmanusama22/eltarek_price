<?php

namespace App\Http\Controllers\Admin;

use App\Exports\PriceEntryBackupExport;
use App\Http\Controllers\Controller;
use App\Models\PriceEntryBackup;
use App\Policies\PriceEntryPolicy;
use App\Services\PriceEntryBackupService;
use Maatwebsite\Excel\Facades\Excel;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class PriceEntryBackupExportController extends Controller
{
    public function export(PriceEntryBackup $backup, PriceEntryBackupService $service): BinaryFileResponse
    {
        $user = auth('web')->user();
        abort_unless(PriceEntryPolicy::canRestoreBackup($user, $backup), 403);

        $document = $service->decodeAndVerifyPayload($backup);
        $rows = is_array($document['price_entries'] ?? null) ? $document['price_entries'] : [];
        $includeStop = (bool) $user?->hasRole('super_admin');

        $timestamp = ($backup->created_at ?? now())->format('Y-m-d_His');
        $filename = "price_entries_backup_{$backup->id}_{$timestamp}.xlsx";

        return Excel::download(
            new PriceEntryBackupExport($rows, $includeStop),
            $filename,
        );
    }
}
