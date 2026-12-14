<?php

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
$tempPath = __DIR__ . '/../storage/app/temp';
if (!file_exists($tempPath)) {
    @mkdir($tempPath, 0775, true);
}
putenv("TMP=" . $tempPath);
putenv("TEMP=" . $tempPath);
putenv("TMPDIR=" . $tempPath);
// ------------------------
return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        channels: __DIR__.'/../routes/channels.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->trustProxies(
            headers: Request::HEADER_X_FORWARDED_FOR
                | Request::HEADER_X_FORWARDED_HOST
                | Request::HEADER_X_FORWARDED_PORT
                | Request::HEADER_X_FORWARDED_PROTO
                | Request::HEADER_X_FORWARDED_AWS_ELB,
        );

        $middleware->append(\App\Http\Middleware\AddSecurityHeaders::class);
        $middleware->web(append: [
            \App\Http\Middleware\SetSalesLocale::class,
            \App\Http\Middleware\SetAdminLocale::class,
        ]);

        $middleware->redirectGuestsTo(function (Request $request) {
            if ($request->is('sales') || $request->is('sales/*')) {
                return route('sales.login');
            }
            // For admin and others, let Filament or default handle it, or fallback to standard login
            return route('filament.admin.auth.login'); 
        });

        $middleware->alias([
            'role' => \Spatie\Permission\Middleware\RoleMiddleware::class,
            'permission' => \Spatie\Permission\Middleware\PermissionMiddleware::class,
            'role_or_permission' => \Spatie\Permission\Middleware\RoleOrPermissionMiddleware::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->reportable(function (Throwable $e) {
            if (app()->bound('request') && request()->is('livewire/upload-file*')) {
                \Illuminate\Support\Facades\Log::error('Livewire Upload Failed:', [
                    'message' => $e->getMessage(),
                    'class' => get_class($e),
                    'trace' => $e->getTraceAsString()
                ]);
            }
        });

        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*'),
        );

        // Render friendly Arabic responses for handled DB, authorization, and business-rule exceptions
        $exceptions->render(function (Throwable $e, Request $request) {
            // Gracefully recover from expired CSRF tokens on Sales login/logout instead of showing a dead-end 419 page
            $isCsrfMismatch = $e instanceof \Illuminate\Session\TokenMismatchException
                || ($e instanceof \Symfony\Component\HttpKernel\Exception\HttpExceptionInterface && $e->getStatusCode() === 419);

            if ($isCsrfMismatch && ! $request->expectsJson() && ! $request->hasHeader('X-Livewire')) {
                if ($request->is('sales/login') || $request->is('sales/logout')) {
                    return redirect()
                        ->route('sales.login')
                        ->withErrors([
                            'email' => 'انتهت صلاحية جلسة الصفحة، يرجى إدخال بياناتك والمحاولة مرة أخرى.',
                        ])
                        ->onlyInput('email');
                }
            }

            // Never interfere with Livewire's AJAX protocol or pass-through exceptions
            if ($request->hasHeader('X-Livewire') || \App\Support\FriendlyExceptionMapper::shouldPassThrough($e)) {
                return null;
            }

            if (! \App\Support\FriendlyExceptionMapper::isHandled($e)) {
                return null;
            }

            \App\Support\FriendlyExceptionMapper::logTechnicalDetails($e, [
                'source' => 'http',
            ]);

            $friendly = \App\Support\FriendlyExceptionMapper::map($e);

            if ($request->is('api/*') || $request->expectsJson()) {
                return response()->json([
                    'title'   => $friendly['title'],
                    'message' => $friendly['body'],
                    'code'    => $friendly['code'],
                    'field'   => $friendly['field'],
                ], $friendly['status']);
            }

            return response()->view('errors.friendly', $friendly, $friendly['status']);
        });
    })->create();
