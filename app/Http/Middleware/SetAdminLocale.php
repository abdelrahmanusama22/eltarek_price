<?php

namespace App\Http\Middleware;

use Carbon\Carbon;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class SetAdminLocale
{
    /**
     * Supported Admin Panel locales.
     *
     * @var array<int, string>
     */
    public const SUPPORTED_LOCALES = ['en', 'ar'];

    public const SESSION_KEY = 'admin_locale';

    public function handle(Request $request, Closure $next): Response
    {
        if ($this->shouldApplyAdminLocale($request)) {
            $locale = $this->resolveLocale($request);

            app()->setLocale($locale);
            Carbon::setLocale($locale);
        }

        return $next($request);
    }

    protected function shouldApplyAdminLocale(Request $request): bool
    {
        if ($request->is('admin') || $request->is('admin/*')) {
            return true;
        }

        // Preserve Admin Panel locale across Livewire AJAX updates without interfering with /sales
        if ($request->hasHeader('X-Livewire') || $request->is('livewire/*') || $request->is('livewire-*/*')) {
            $refererPath = trim((string) parse_url((string) $request->headers->get('Referer'), PHP_URL_PATH), '/');

            if ($refererPath === 'sales' || str_starts_with($refererPath, 'sales/')) {
                return false;
            }

            if ($refererPath === 'admin' || str_starts_with($refererPath, 'admin/')) {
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
                        return true;
                    }

                    if ($path === 'sales' || str_starts_with($path, 'sales/')) {
                        return false;
                    }
                }
            }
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
