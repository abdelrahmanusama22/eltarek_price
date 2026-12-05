<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

class VerifyCatalogExportAccess
{
    /**
     * Authorize `/api/export-catalog` via EITHER:
     *  1. A configured shared API token (Bearer or X-Catalog-Export-Token header, constant-time compared), OR
     *  2. An authenticated Sanctum User with `super_admin` role or `ViewAny:PriceEntry` permission.
     */
    public function handle(Request $request, Closure $next): Response
    {
        $configuredToken = (string) config('services.catalog_export.token', '');
        $providedToken = (string) ($request->bearerToken() ?: $request->header('X-Catalog-Export-Token', ''));

        if ($configuredToken !== '' && $providedToken !== '' && hash_equals($configuredToken, $providedToken)) {
            return $next($request);
        }

        $sanctumUser = Auth::guard('sanctum')->user();
        if ($sanctumUser) {
            $authorized = (method_exists($sanctumUser, 'hasRole') && $sanctumUser->hasRole('super_admin'))
                || $sanctumUser->can('ViewAny:PriceEntry');

            if ($authorized) {
                return $next($request);
            }

            return response()->json([
                'message' => 'Forbidden.',
            ], 403);
        }

        return response()->json([
            'message' => 'Unauthenticated.',
        ], 401);
    }
}
