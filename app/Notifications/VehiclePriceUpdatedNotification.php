<?php

namespace App\Notifications;

use App\Models\PriceEntry;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Notification;
use NotificationChannels\WebPush\WebPushChannel;
use NotificationChannels\WebPush\WebPushMessage;

class VehiclePriceUpdatedNotification extends Notification implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public function __construct(
        public int $priceEntryId,
        public string $vehicleLabel,
        public string $title,
        public string $body,
        public string $url,
        public string $tag,
        public array $changeTypes = [],
    ) {
    }

    /**
     * Build a notification from a PriceEntry and a list of detected change summaries.
     *
     * @param  array<int, string>  $changeTypes  Subset of: 'created', 'price', 'offers', 'hold_status'
     * @param  array<int, string>  $bodyParts
     */
    public static function forPriceEntry(PriceEntry $entry, array $changeTypes, array $bodyParts): self
    {
        $entry->loadMissing(['brand', 'car']);

        $brandName = trim((string) ($entry->brand?->name ?? $entry->car?->brand?->name ?? ''));
        $salesCode = trim((string) ($entry->model_sales_code ?? $entry->car?->model_sales_code ?? ''));
        $modelName = trim((string) ($entry->model_name ?? $entry->car?->model_name ?? ''));
        $year      = $entry->year ?? $entry->car?->year;

        $primaryName = $salesCode !== '' ? $salesCode : $modelName;
        $labelParts = [];

        if ($brandName !== '' && ($primaryName === '' || ! str_contains(mb_strtolower($primaryName), mb_strtolower($brandName)))) {
            $labelParts[] = $brandName;
        }
        if ($primaryName !== '') {
            $labelParts[] = $primaryName;
        }
        if ($year && ($primaryName === '' || ! str_contains($primaryName, (string) $year))) {
            $labelParts[] = (string) $year;
        }

        $vehicleLabel = trim(implode(' ', $labelParts)) ?: ('سيارة #' . $entry->id);

        $title = match (true) {
            in_array('created', $changeTypes, true) => "سيارة جديدة: {$vehicleLabel}",
            in_array('price', $changeTypes, true) && in_array('offers', $changeTypes, true) => "تحديث سعر وعرض: {$vehicleLabel}",
            in_array('price', $changeTypes, true) => "تحديث سعر: {$vehicleLabel}",
            in_array('offers', $changeTypes, true) => "تحديث عروض: {$vehicleLabel}",
            in_array('hold_status', $changeTypes, true) => "تحديث التوفر: {$vehicleLabel}",
            default => "تحديث سعر/عرض: {$vehicleLabel}",
        };

        $body = implode(' • ', array_values(array_filter($bodyParts)));
        if ($body === '') {
            $body = 'اضغط لعرض تفاصيل السعر والعروض المحدثة في بوابة المبيعات.';
        }

        return new self(
            priceEntryId: (int) $entry->id,
            vehicleLabel: $vehicleLabel,
            title: $title,
            body: $body,
            url: $entry->sales_portal_url,
            tag: 'vehicle-price-' . $entry->id,
            changeTypes: array_values(array_unique($changeTypes)),
        );
    }

    /**
     * @return array<int, string>
     */
    public function via(object $notifiable): array
    {
        return [WebPushChannel::class];
    }

    public function toWebPush(object $notifiable, Notification $notification): WebPushMessage
    {
        return (new WebPushMessage)
            ->title($this->title)
            ->icon('/images/icons/icon-192x192.png')
            ->badge('/images/icons/icon-192x192.png')
            ->body($this->body)
            ->tag($this->tag)
            ->dir('rtl')
            ->lang('ar')
            ->renotify(true)
            ->data([
                'url'            => $this->url,
                'price_entry_id' => $this->priceEntryId,
                'change_types'   => $this->changeTypes,
            ]);
    }
}
