<?php

namespace App\Http\Controllers\Sales;

use App\Http\Controllers\Controller;
use App\Models\SalesUser;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class PushSubscriptionController extends Controller
{
    /**
     * Store or update a browser Web Push subscription for the authenticated SalesUser.
     */
    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'endpoint'        => ['required', 'string', 'max:500', 'url'],
            'keys'            => ['required', 'array'],
            'keys.p256dh'     => ['required', 'string', 'max:255'],
            'keys.auth'       => ['required', 'string', 'max:255'],
            'contentEncoding' => ['nullable', 'string', 'in:aesgcm,aes128gcm'],
        ]);

        /** @var SalesUser $salesUser */
        $salesUser = $request->user('sales');

        $salesUser->updatePushSubscription(
            endpoint: $validated['endpoint'],
            key: $validated['keys']['p256dh'],
            token: $validated['keys']['auth'],
            contentEncoding: $validated['contentEncoding'] ?? 'aes128gcm',
        );

        return response()->json([
            'success'    => true,
            'subscribed' => true,
            'message'    => 'تم تفعيل إشعارات تحديثات الأسعار والعروض بنجاح.',
        ]);
    }

    /**
     * Remove a browser Web Push subscription for the authenticated SalesUser.
     */
    public function destroy(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'endpoint' => ['required', 'string', 'max:500'],
        ]);

        /** @var SalesUser $salesUser */
        $salesUser = $request->user('sales');

        $salesUser->deletePushSubscription($validated['endpoint']);

        return response()->json([
            'success'    => true,
            'subscribed' => false,
            'message'    => 'تم إيقاف الإشعارات على هذا الجهاز.',
        ]);
    }
}
