<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

class EnsureSalesUserApproved
{
    /**
     * Ensure the authenticated SalesUser account is still approved.
     * If approval was revoked mid-session, cleanly log out and redirect to login.
     */
    public function handle(Request $request, Closure $next): Response
    {
        $user = Auth::guard('sales')->user();

        if ($user && ! $user->is_approved) {
            Auth::guard('sales')->logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            if ($request->expectsJson() || $request->is('sales/push-subscriptions*')) {
                return response()->json([
                    'message' => 'حسابك غير معتمد حالياً، يرجى التواصل مع الإدارة.',
                ], 403);
            }

            return redirect()
                ->route('sales.login')
                ->withErrors([
                    'email' => 'حسابك قيد المراجعة أو تم إيقافه من قِبل الإدارة.',
                ]);
        }

        return $next($request);
    }
}
