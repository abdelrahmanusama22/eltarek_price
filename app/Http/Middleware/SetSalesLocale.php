<?php

namespace App\Http\Middleware;

use Carbon\Carbon;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class SetSalesLocale
{
    /**
     * Supported Sales Portal locales.
     *
     * @var array<int, string>
     */
    public const SUPPORTED_LOCALES = ['en', 'ar'];

    public const SESSION_KEY = 'sales_locale';

    public function handle(Request $request, Closure $next): Response
    {
        if ($this->shouldApplySalesLocale($request)) {
            $locale = $this->resolveLocale($request);

            app()->setLocale($locale);
            Carbon::setLocale($locale);
        }

        return $next($request);
    }

    protected function shouldApplySalesLocale(Request $request): bool
    {
        if ($request->is('sales') || $request->is('sales/*')) {
            return true;
        }

        // Preserve Sales Portal locale across Livewire AJAX updates without interfering with /admin
        if ($request->hasHeader('X-Livewire') || $request->is('livewire/*') || $request->is('livewire-*/*')) {
            $refererPath = trim((string) parse_url((string) $request->headers->get('Referer'), PHP_URL_PATH), '/');

            if ($refererPath === 'admin' || str_starts_with($refererPath, 'admin/')) {
                return false;
            }

            if ($refererPath === 'sales' || str_starts_with($refererPath, 'sales/')) {
                return true;
            }

            // Fallback when Referer is omitted: inspect Livewire snapshot memo
            $snapshot = $request->input('components.0.snapshot');
            if (is_string($snapshot) && $snapshot !== '') {
                $decoded = json_decode($snapshot, true);
                if (is_array($decoded)) {
                    $memo = $decoded['memo'] ?? [];
                    $panel = $memo['filamentPanel'] ?? null;
                    $path = trim((string) ($memo['path'] ?? ''), '/');

                    if ($panel === 'admin' || $path === 'admin' || str_starts_with($path, 'admin/')) {
                        return false;
                    }

                    if ($path === 'sales' || str_starts_with($path, 'sales/')) {
                        return true;
                    }
                }
            }

            return $request->hasSession()
                && $request->session()->has(self::SESSION_KEY)
                && ! $request->session()->has(SetAdminLocale::SESSION_KEY);
        }

        return false;
    }

    protected function resolveLocale(Request $request): string
    {
        $sessionLocale = $request->hasSession()
            ? $request->session()->get(self::SESSION_KEY)
            : null;

        if (is_string($sessionLocale) && in_array($sessionLocale, self::SUPPORTED_LOCALES, true)) {
            return $sessionLocale;
        }

        $default = (string) config('app.locale', 'en');

        return in_array($default, self::SUPPORTED_LOCALES, true) ? $default : 'en';
    }
}
