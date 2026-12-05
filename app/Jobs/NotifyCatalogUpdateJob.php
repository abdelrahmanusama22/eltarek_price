<?php

namespace App\Jobs;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class NotifyCatalogUpdateJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public array $payload;

    public function __construct(array $payload = [])
    {
        $this->payload = $payload;
    }

    /**
     * Generates the canonical HMAC-SHA256 webhook signature header value.
     */
    public static function signPayload(string $rawBody, string $secret): string
    {
        return 'sha256=' . hash_hmac('sha256', $rawBody, $secret);
    }

    public function handle(): void
    {
        $url = trim((string) config('services.catalog_webhook.url', ''));

        if ($url === '') {
            Log::debug('Skipping catalog update webhook because services.catalog_webhook.url is not configured.');

            return;
        }

        $body = json_encode($this->payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?: '{}';

        $headers = [
            'Accept'              => 'application/json',
            'X-Webhook-Timestamp' => (string) now()->timestamp,
        ];

        $secret = (string) config('services.catalog_webhook.secret', '');
        if ($secret !== '') {
            $headers['X-Webhook-Signature'] = self::signPayload($body, $secret);
        }

        try {
            $response = Http::timeout(10)
                ->withHeaders($headers)
                ->withBody($body, 'application/json')
                ->post($url);

            if ($response->failed()) {
                Log::error('Failed to notify new system of catalog update.', [
                    'url'     => $url,
                    'status'  => $response->status(),
                    'body'    => $response->body(),
                    'payload' => $this->payload,
                ]);
            } else {
                Log::info('Successfully notified new system of catalog update.', [
                    'url'    => $url,
                    'status' => $response->status(),
                ]);
            }
        } catch (\Throwable $e) {
            Log::error('Exception while notifying new system of catalog update: ' . $e->getMessage(), [
                'url'     => $url,
                'payload' => $this->payload,
            ]);
        }
    }
}
