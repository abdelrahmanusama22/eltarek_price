<?php

namespace App\Http\Controllers\Sales;

use App\Http\Controllers\Controller;
use App\Models\SalesUser;
use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;

class PushSubscriptionController extends Controller
{
    /**
     * Optional DNS resolver override for deterministic testing.
     * Signature: fn (string $host): array<int, string>
     */
    public static ?Closure $dnsResolver = null;

    /**
     * Store or update a browser Web Push subscription for the authenticated SalesUser.
     */
    public function store(Request $request): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'endpoint' => [
                'required',
                'string',
                'max:500',
                'url:https',
                function (string $attribute, mixed $value, Closure $fail): void {
                    if (! is_string($value) || ! self::isSafePushEndpoint($value)) {
                        $fail('رابط إشعارات المتصفح غير صالح أو غير مسموح به.');
                    }
                },
            ],
            'keys'            => ['required', 'array'],
            'keys.p256dh'     => ['required', 'string', 'max:255'],
            'keys.auth'       => ['required', 'string', 'max:255'],
            'contentEncoding' => ['nullable', 'string', 'in:aesgcm,aes128gcm'],
        ]);

        if ($validator->fails()) {
            return response()->json([
                'message' => $validator->errors()->first(),
                'errors'  => $validator->errors()->toArray(),
            ], 422);
        }

        $validated = $validator->validated();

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
        $validator = Validator::make($request->all(), [
            'endpoint' => ['required', 'string', 'max:500'],
        ]);

        if ($validator->fails()) {
            return response()->json([
                'message' => $validator->errors()->first(),
                'errors'  => $validator->errors()->toArray(),
            ], 422);
        }

        $validated = $validator->validated();

        /** @var SalesUser $salesUser */
        $salesUser = $request->user('sales');

        $salesUser->deletePushSubscription($validated['endpoint']);

        return response()->json([
            'success'    => true,
            'subscribed' => false,
            'message'    => 'تم إيقاف الإشعارات على هذا الجهاز.',
        ]);
    }

    /**
     * Prevents Blind SSRF via Web Push subscription endpoints:
     *  - Requires strictly `https://` with no embedded credentials and default/443 port only
     *  - Rejects localhost, `.local`, `.internal`, `.localhost`, and raw non-public IP literals
     *  - Resolves DNS (A & AAAA) and rejects loopback, private, link-local/metadata, or reserved IPs
     */
    public static function isSafePushEndpoint(string $url): bool
    {
        $parts = parse_url(trim($url));
        if ($parts === false) {
            return false;
        }

        if (strtolower((string) ($parts['scheme'] ?? '')) !== 'https') {
            return false;
        }

        // Disallow embedded credentials (`https://user:pass@host`)
        if (isset($parts['user']) || isset($parts['pass'])) {
            return false;
        }

        // Disallow non-standard ports (all major Web Push endpoints use standard HTTPS port 443)
        if (isset($parts['port']) && (int) $parts['port'] !== 443) {
            return false;
        }

        $host = strtolower(trim((string) ($parts['host'] ?? ''), " \t\n\r\0\x0B[]"));
        if ($host === '') {
            return false;
        }

        // Reject obvious local / internal hostnames
        if (
            $host === 'localhost'
            || str_ends_with($host, '.localhost')
            || str_ends_with($host, '.local')
            || str_ends_with($host, '.internal')
            || str_ends_with($host, '.localdomain')
        ) {
            return false;
        }

        // Reject raw IP literals unless strictly public (also guards IPv4/IPv6 loopback/metadata)
        if (filter_var($host, FILTER_VALIDATE_IP) !== false) {
            return self::isPublicIp($host);
        }

        // Must contain a dot (valid FQDN)
        if (! str_contains($host, '.')) {
            return false;
        }

        // Resolve DNS records and reject if any resolved address is private/loopback/reserved/link-local
        $resolvedIps = self::resolveHostIps($host);
        if (empty($resolvedIps)) {
            return false;
        }

        foreach ($resolvedIps as $ip) {
            if (! self::isPublicIp($ip)) {
                return false;
            }
        }

        return true;
    }

    /**
     * Checks that an IP address is a valid, globally routable public IPv4 or IPv6 address.
     */
    public static function isPublicIp(string $ip): bool
    {
        if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) === false) {
            return false;
        }

        // Explicitly guard IPv4-mapped IPv6 addresses (e.g. ::ffff:127.0.0.1 / ::ffff:169.254.169.254)
        if (str_contains($ip, ':') && str_starts_with(strtolower($ip), '::ffff:')) {
            $mappedV4 = substr($ip, 7);
            if (filter_var($mappedV4, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4 | FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) === false) {
                return false;
            }
        }

        return true;
    }

    /**
     * Resolves A and AAAA DNS records for a hostname.
     *
     * @return array<int, string>
     */
    protected static function resolveHostIps(string $host): array
    {
        if (self::$dnsResolver !== null) {
            return array_values(array_filter((array) (self::$dnsResolver)($host), 'is_string'));
        }

        $ips = [];

        $ipv4s = @gethostbynamel($host);
        if (is_array($ipv4s)) {
            foreach ($ipv4s as $ip) {
                $ips[] = $ip;
            }
        }

        if (function_exists('dns_get_record')) {
            $aaaa = @dns_get_record($host, DNS_AAAA);
            if (is_array($aaaa)) {
                foreach ($aaaa as $record) {
                    if (! empty($record['ipv6'])) {
                        $ips[] = $record['ipv6'];
                    }
                }
            }
        }

        return array_values(array_unique($ips));
    }
}
