<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Middleware\SetAdminLocale;
use Carbon\Carbon;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class LocaleController extends Controller
{
    public function switch(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'locale' => ['required', 'string', Rule::in(SetAdminLocale::SUPPORTED_LOCALES)],
        ]);

        $locale = $validated['locale'];

        $request->session()->put(SetAdminLocale::SESSION_KEY, $locale);
        app()->setLocale($locale);
        Carbon::setLocale($locale);

        return redirect()->to($this->resolveSafeRedirectUrl($request));
    }

    protected function resolveSafeRedirectUrl(Request $request): string
    {
        $fallback = auth()->check()
            ? url('/admin')
            : route('filament.admin.auth.login');

        $referer = (string) $request->headers->get('Referer', '');
        if ($referer === '') {
            return $fallback;
        }

        $parsed = parse_url($referer);
        if (! is_array($parsed)) {
            return $fallback;
        }

        // Block external hosts (open-redirect protection)
        if (! empty($parsed['host']) && strcasecmp($parsed['host'], $request->getHost()) !== 0) {
            return $fallback;
        }

        $path = '/' . ltrim((string) ($parsed['path'] ?? ''), '/');
        $normalized = ltrim($path, '/');

        // Restrict strictly to /admin* paths (never /sales or external paths)
        if ($normalized !== 'admin' && ! str_starts_with($normalized, 'admin/')) {
            return $fallback;
        }

        if (in_array($normalized, ['admin/locale', 'admin/logout'], true)) {
            return $fallback;
        }

        $query = isset($parsed['query']) && $parsed['query'] !== '' ? '?' . $parsed['query'] : '';

        return $path . $query;
    }
}
