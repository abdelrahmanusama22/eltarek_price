<?php

namespace App\Http\Controllers\Sales;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

class AuthController extends Controller
{
    public function showLoginForm()
    {
        if (Auth::guard('sales')->check()) {
            if (! Auth::guard('sales')->user()->is_approved) {
                Auth::guard('sales')->logout();
                request()->session()->invalidate();
                request()->session()->regenerateToken();
            } else {
                return redirect()->route('sales.dashboard');
            }
        }

        /** @var Response $response */
        $response = response()->view('sales.auth.login');

        // Prevent browser/PWA bfcache from serving a stale login page with an expired CSRF token
        return $response
            ->header('Cache-Control', 'no-store, no-cache, must-revalidate, max-age=0')
            ->header('Pragma', 'no-cache')
            ->header('Expires', 'Sat, 01 Jan 2000 00:00:00 GMT');
    }

    public function login(Request $request)
    {
        $credentials = $request->validate([
            'email'    => ['required', 'email'],
            'password' => ['required'],
        ]);

        $credentials['email'] = mb_strtolower(trim((string) $credentials['email']));

        $throttleKey = Str::transliterate(Str::lower($credentials['email']) . '|' . $request->ip());
        $ipThrottleKey = 'sales-login-ip|' . $request->ip();

        if (RateLimiter::tooManyAttempts($throttleKey, 5) || RateLimiter::tooManyAttempts($ipThrottleKey, 20)) {
            $seconds = max(
                RateLimiter::availableIn($throttleKey),
                RateLimiter::availableIn($ipThrottleKey),
            );

            throw ValidationException::withMessages([
                'email' => "محاولات تسجيل دخول كثيرة، يرجى المحاولة مرة أخرى بعد {$seconds} ثانية.",
            ]);
        }

        if (Auth::guard('sales')->attempt($credentials, $request->boolean('remember'))) {
            if (! Auth::guard('sales')->user()->is_approved) {
                RateLimiter::hit($throttleKey, 60);
                RateLimiter::hit($ipThrottleKey, 60);

                Auth::guard('sales')->logout();
                $request->session()->invalidate();
                $request->session()->regenerateToken();

                return redirect()
                    ->route('sales.login')
                    ->withErrors([
                        'email' => 'حسابك لا يزال قيد المراجعة في انتظار موافقة الإدارة.',
                    ])
                    ->onlyInput('email');
            }

            RateLimiter::clear($throttleKey);

            // Pull and sanitize intended URL BEFORE regenerating session
            $rawIntended = $request->session()->pull('url.intended');
            $safeTarget = self::resolveSafeIntendedUrl(is_string($rawIntended) ? $rawIntended : null, $request);

            $request->session()->regenerate();

            return redirect()->to($safeTarget);
        }

        RateLimiter::hit($throttleKey, 60);
        RateLimiter::hit($ipThrottleKey, 60);

        return redirect()
            ->route('sales.login')
            ->withErrors([
                'email' => 'بيانات الدخول غير صحيحة. يرجى التحقق من البريد الإلكتروني وكلمة المرور.',
            ])
            ->onlyInput('email');
    }

    public function logout(Request $request)
    {
        Auth::guard('sales')->logout();

        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('sales.login');
    }

    /**
     * Validates an `url.intended` session URL so Sales Portal login ONLY redirects to
     * safe, valid GET routes inside the `/sales` prefix (blocking `/admin/*`, external
     * hosts, auth/logout loops, Livewire/API/POST-only endpoints, or dead URLs).
     */
    public static function resolveSafeIntendedUrl(?string $intendedUrl, Request $request): string
    {
        $fallback = route('sales.dashboard');

        if (! filled($intendedUrl)) {
            return $fallback;
        }

        $parsed = parse_url(trim($intendedUrl));
        if ($parsed === false) {
            return $fallback;
        }

        // Reject external hosts or unexpected schemes (e.g. javascript:, data:, foreign domains)
        if (isset($parsed['scheme']) && ! in_array(strtolower($parsed['scheme']), ['http', 'https'], true)) {
            return $fallback;
        }

        if (isset($parsed['host'])) {
            $allowedHosts = array_filter([
                strtolower($request->getHost()),
                strtolower((string) parse_url((string) config('app.url'), PHP_URL_HOST)),
            ]);

            if (! in_array(strtolower($parsed['host']), $allowedHosts, true)) {
                return $fallback;
            }
        }

        $rawPath = $parsed['path'] ?? '';
        $normalizedPath = trim($rawPath, '/');

        // Must be strictly inside the `/sales` portal prefix
        if ($normalizedPath !== 'sales' && ! str_starts_with($normalizedPath, 'sales/')) {
            return $fallback;
        }

        // Exclude auth pages and non-HTML / mutation-only endpoints under `/sales`
        $blockedExact = [
            'sales/login',
            'sales/logout',
            'sales/register',
            'sales/push-subscriptions',
        ];

        if (
            in_array($normalizedPath, $blockedExact, true)
            || str_starts_with($normalizedPath, 'sales/push-subscriptions/')
        ) {
            return $fallback;
        }

        // Verify the intended path matches a real GET route (prevents 404/405 after login)
        $targetPathWithQuery = '/' . $normalizedPath . (isset($parsed['query']) ? ('?' . $parsed['query']) : '');
        try {
            $probeRequest = Request::create($targetPathWithQuery, 'GET');
            Route::getRoutes()->match($probeRequest);
        } catch (HttpExceptionInterface|\Throwable) {
            return $fallback;
        }

        return url($targetPathWithQuery);
    }
}
