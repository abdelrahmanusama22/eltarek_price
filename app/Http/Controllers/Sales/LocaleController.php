<?php

namespace App\Http\Controllers\Sales;

use App\Http\Controllers\Controller;
use App\Http\Middleware\SetSalesLocale;
use Carbon\Carbon;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class LocaleController extends Controller
{
    /**
     * Switch the active Sales Portal locale (`ar` / `en`) and persist it in session.
     */
    public function switch(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'locale' => ['required', 'string', 'in:' . implode(',', SetSalesLocale::SUPPORTED_LOCALES)],
        ]);

        $locale = $validated['locale'];

        $request->session()->put(SetSalesLocale::SESSION_KEY, $locale);
        app()->setLocale($locale);
        Carbon::setLocale($locale);

        $fallback = Auth::guard('sales')->check()
            ? route('sales.dashboard')
            : route('sales.login');

        $referer = $request->headers->get('Referer');
        if (is_string($referer) && filled($referer)) {
            $parsed = parse_url($referer);
            $refererHost = isset($parsed['host']) ? strtolower($parsed['host']) : null;
            $allowedHosts = array_filter([
                strtolower($request->getHost()),
                strtolower((string) parse_url((string) config('app.url'), PHP_URL_HOST)),
            ]);
            $path = trim((string) ($parsed['path'] ?? ''), '/');

            $isSameHost = $refererHost === null || in_array($refererHost, $allowedHosts, true);
            $isSalesPath = $path === 'sales' || str_starts_with($path, 'sales/');

            if ($isSameHost && $isSalesPath && $path !== 'sales/locale') {
                return redirect()->to($referer);
            }
        }

        return redirect()->to($fallback);
    }
}
