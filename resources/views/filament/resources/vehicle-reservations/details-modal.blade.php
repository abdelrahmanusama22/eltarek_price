@php
    $isRtl = app()->getLocale() === 'ar';
    $isImageForm = $reservation->booking_form_path
        && in_array(strtolower(pathinfo($reservation->booking_form_path, PATHINFO_EXTENSION)), ['jpg', 'jpeg', 'png', 'webp'], true);
    $previewUrl = $reservation->booking_form_path
        ? route('admin.reservations.booking-form', ['reservation' => $reservation->id, 'preview' => 1])
        : null;
    $downloadUrl = $reservation->booking_form_path
        ? route('admin.reservations.booking-form', ['reservation' => $reservation->id])
        : null;

    $statusBadgeTone = match ($reservation->status) {
        \App\Models\VehicleReservation::STATUS_ON_HOLD          => 'vr-badge-warning',
        \App\Models\VehicleReservation::STATUS_PENDING_APPROVAL => 'vr-badge-info',
        \App\Models\VehicleReservation::STATUS_BOOKED           => 'vr-badge-success',
        \App\Models\VehicleReservation::STATUS_REJECTED,
        \App\Models\VehicleReservation::STATUS_CANCELLED        => 'vr-badge-danger',
        default                                                 => 'vr-badge-gray',
    };
@endphp

<div
    class="vr-modal-root"
    dir="{{ $isRtl ? 'rtl' : 'ltr' }}"
    x-data="{ zoomOpen: false }"
    x-on:keydown.escape.window="zoomOpen = false"
>
    <!-- Top Summary Strip -->
    <div class="vr-modal-header-strip">
        <div class="vr-modal-badges">
            <span class="vr-badge vr-badge-id">#{{ $reservation->id }}</span>
            <span class="vr-badge {{ $statusBadgeTone }}">
                {{ __('admin.reservations.statuses.' . $reservation->status) }}
            </span>
            <span class="vr-badge {{ $reservation->payment_type === \App\Models\VehicleReservation::PAYMENT_INSTALLMENT ? 'vr-badge-info' : 'vr-badge-gray' }}">
                {{ __('admin.reservations.payment_types.' . $reservation->payment_type) }}
            </span>
            @if($reservation->isOverdue())
                <span class="vr-badge vr-badge-danger">
                    {{ __('admin.reservations.overdue_badge') }}
                </span>
            @endif
        </div>
        <span class="vr-modal-meta-time" dir="ltr">
            {{ $reservation->hold_created_at?->format('Y-m-d H:i') ?? $reservation->created_at?->format('Y-m-d H:i') }}
        </span>
    </div>

    <!-- Structured 2-Column Details + Pricing Snapshot Grid -->
    <div class="vr-modal-grid">
        <!-- Card 1: Vehicle & Commercial Details -->
        <section class="vr-card">
            <header class="vr-card-head">
                <h4 class="vr-card-title">{{ __('admin.reservations.modal_vehicle_info') }}</h4>
            </header>
            <div class="vr-card-body">
                <dl class="vr-kv-list">
                    <div class="vr-kv-row">
                        <dt class="vr-kv-label">{{ __('admin.reservations.col_brand') }}</dt>
                        <dd class="vr-kv-value">{{ $reservation->brand?->name ?? '—' }}</dd>
                    </div>
                    <div class="vr-kv-row">
                        <dt class="vr-kv-label">{{ __('admin.reservations.col_vehicle') }}</dt>
                        <dd class="vr-kv-value">
                            {{ trim(implode(' ', array_filter([$reservation->model_name_snapshot, $reservation->year_snapshot]))) ?: '—' }}
                        </dd>
                    </div>
                    @if($reservation->model_sales_code_snapshot)
                        <div class="vr-kv-row">
                            <dt class="vr-kv-label">{{ __('admin.reservations.sales_code_label') }}</dt>
                            <dd class="vr-kv-value vr-money">{{ $reservation->model_sales_code_snapshot }}</dd>
                        </div>
                    @endif
                    <div class="vr-kv-row">
                        <dt class="vr-kv-label">{{ __('admin.reservations.col_color') }}</dt>
                        <dd class="vr-kv-value">
                            <span class="vr-color-chip">
                                <span class="vr-color-swatch" style="background-color: {{ $reservation->color_code ?: '#FFFFFF' }}"></span>
                                <span>
                                    {{ $reservation->color_name }}
                                    @if($reservation->interior_color)
                                        ({{ $reservation->interior_color }})
                                    @endif
                                </span>
                            </span>
                        </dd>
                    </div>
                    <div class="vr-kv-row">
                        <dt class="vr-kv-label">{{ __('admin.reservations.col_sales_rep') }}</dt>
                        <dd class="vr-kv-value">{{ $reservation->salesRep?->name ?? '—' }}</dd>
                    </div>
                    <div class="vr-kv-row">
                        <dt class="vr-kv-label">{{ __('admin.reservations.col_payment') }}</dt>
                        <dd class="vr-kv-value">
                            {{ __('admin.reservations.payment_types.' . $reservation->payment_type) }}
                            @if($reservation->selected_offer_title)
                                — {{ $reservation->selected_offer_title }}
                            @endif
                        </dd>
                    </div>
                </dl>
            </div>
        </section>

        <!-- Card 2: Dedicated Immutable Pricing Snapshot Card -->
        <section class="vr-card vr-card-pricing">
            <header class="vr-card-head">
                <h4 class="vr-card-title">{{ __('admin.reservations.modal_price_snapshot') }}</h4>
            </header>
            <div class="vr-card-body">
                <dl class="vr-kv-list">
                    <div class="vr-kv-row">
                        <dt class="vr-kv-label">{{ __('admin.reservations.official_snapshot') }}</dt>
                        <dd class="vr-kv-value vr-money">{{ number_format((float) $reservation->official_price_snapshot, 2) }} {{ __('admin.common.egp') }}</dd>
                    </div>
                    <div class="vr-kv-row">
                        <dt class="vr-kv-label">{{ __('admin.reservations.execution_snapshot') }}</dt>
                        <dd class="vr-kv-value vr-money">{{ number_format((float) $reservation->execution_price_snapshot, 2) }} {{ __('admin.common.egp') }}</dd>
                    </div>
                    @if($reservation->offer_price_snapshot !== null)
                        <div class="vr-kv-row vr-offer-highlight">
                            <dt class="vr-kv-label">
                                {{ __('admin.reservations.offer_price_snapshot') }}
                                @if($reservation->selected_offer_title)
                                    ({{ $reservation->selected_offer_title }})
                                @endif
                            </dt>
                            <dd class="vr-kv-value vr-money">{{ number_format((float) $reservation->offer_price_snapshot, 2) }} {{ __('admin.common.egp') }}</dd>
                        </div>
                    @endif
                    @if(floatval($reservation->color_additional_price) != 0)
                        <div class="vr-kv-row">
                            <dt class="vr-kv-label">{{ __('admin.reservations.color_delta_snapshot') }}</dt>
                            <dd class="vr-kv-value vr-money">
                                {{ floatval($reservation->color_additional_price) > 0 ? '+' : '' }}{{ number_format((float) $reservation->color_additional_price, 2) }} {{ __('admin.common.egp') }}
                            </dd>
                        </div>
                    @endif
                    <div class="vr-kv-row">
                        <dt class="vr-kv-label">{{ __('admin.reservations.expires_at_label') }}</dt>
                        <dd class="vr-kv-value vr-money">
                            {{ $reservation->expires_at?->format('Y-m-d H:i') ?? '—' }}
                        </dd>
                    </div>
                </dl>

                <div class="vr-final-price-row">
                    <span class="vr-final-price-label">{{ __('admin.reservations.final_snapshot') }}</span>
                    <span class="vr-final-price-value">{{ number_format((float) $reservation->final_price_snapshot, 2) }} {{ __('admin.common.egp') }}</span>
                </div>
            </div>
        </section>
    </div>

    <!-- Notes & Manager Reason -->
    @if($reservation->notes || $reservation->release_reason)
        <div class="vr-notes-grid {{ ($reservation->notes && $reservation->release_reason) ? 'has-two' : '' }}">
            @if($reservation->notes)
                <div class="vr-note-box">
                    <span class="vr-note-title">{{ __('admin.reservations.notes_label') }}</span>
                    <div>{{ $reservation->notes }}</div>
                </div>
            @endif
            @if($reservation->release_reason)
                <div class="vr-note-box vr-note-box-danger">
                    <span class="vr-note-title">{{ __('admin.reservations.reason_label') }}</span>
                    <div>{{ $reservation->release_reason }}</div>
                </div>
            @endif
        </div>
    @endif

    <!-- Booking Form Preview / Download Card -->
    <section class="vr-card">
        <header class="vr-card-head">
            <h4 class="vr-card-title">{{ __('admin.reservations.booking_form_section') }}</h4>
            @if($downloadUrl)
                <div class="vr-action-group">
                    @if($isImageForm)
                        <button type="button" class="vr-btn" x-on:click="zoomOpen = true">
                            {{ __('admin.reservations.zoom_form_btn') }}
                        </button>
                    @endif
                    <a href="{{ $previewUrl }}" target="_blank" rel="noopener noreferrer" class="vr-btn">
                        {{ __('admin.reservations.preview_form_btn') }}
                    </a>
                    <a href="{{ $downloadUrl }}" class="vr-btn vr-btn-primary">
                        {{ __('admin.reservations.download_form_btn') }}
                    </a>
                </div>
            @endif
        </header>
        <div class="vr-card-body">
            @if($previewUrl)
                @if($isImageForm)
                    <div class="vr-form-frame">
                        <img
                            src="{{ $previewUrl }}"
                            alt="{{ __('admin.reservations.booking_form_section') }}"
                            class="vr-form-thumb"
                            x-on:click="zoomOpen = true"
                        />
                        <span class="vr-modal-meta-time">{{ __('admin.reservations.click_to_zoom') }}</span>
                    </div>
                @else
                    <div class="vr-form-pdf-box">
                        <span class="vr-badge vr-badge-info">PDF</span>
                        <span class="vr-kv-value" style="text-align: start;">
                            {{ $reservation->booking_form_original_name ?: basename($reservation->booking_form_path) }}
                        </span>
                    </div>
                @endif
            @else
                <p class="vr-modal-meta-time" style="margin: 0;">{{ __('admin.reservations.no_booking_form') }}</p>
            @endif
        </div>
    </section>

    <!-- Vertical Audit Timeline Card -->
    <section class="vr-card">
        <header class="vr-card-head">
            <h4 class="vr-card-title">{{ __('admin.reservations.audit_timeline_title') }}</h4>
            <span class="vr-badge vr-badge-gray">{{ $auditLogs->count() }}</span>
        </header>
        <div class="vr-card-body">
            @if($auditLogs->isEmpty())
                <p class="vr-modal-meta-time" style="margin: 0;">{{ __('admin.reservations.audit_empty') }}</p>
            @else
                <ol class="vr-timeline">
                    @foreach($auditLogs as $log)
                        @php
                            $actionKey = (string) ($log->event ?: $log->description);
                            $props = is_array($log->properties?->toArray()) ? $log->properties->toArray() : [];
                            $dotTone = match ($actionKey) {
                                \App\Models\VehicleReservation::ACTION_BOOKING_APPROVED => 'is-success',
                                \App\Models\VehicleReservation::ACTION_BOOKING_FORM_SUBMITTED,
                                \App\Models\VehicleReservation::ACTION_DIRECT_BOOKING_SUBMITTED => 'is-info',
                                \App\Models\VehicleReservation::ACTION_BOOKING_REJECTED,
                                \App\Models\VehicleReservation::ACTION_BOOKING_CANCELLED,
                                \App\Models\VehicleReservation::ACTION_RELEASED_BY_MANAGER => 'is-danger',
                                default => 'is-warning',
                            };
                        @endphp
                        <li class="vr-timeline-item">
                            <span class="vr-timeline-dot {{ $dotTone }}"></span>
                            <div class="vr-timeline-card">
                                <div class="vr-timeline-top">
                                    <span class="vr-timeline-title">
                                        {{ __('admin.reservations.audit_actions.' . $actionKey) }}
                                    </span>
                                    <span class="vr-modal-meta-time" dir="ltr">
                                        {{ $log->created_at?->format('Y-m-d H:i:s') }}
                                    </span>
                                </div>
                                <div class="vr-timeline-meta">
                                    <span>
                                        {{ $log->causer?->name ?? __('admin.reservations.system_actor') }}
                                    </span>
                                    @if(isset($props['stock_before'], $props['stock_after']))
                                        <span class="vr-timeline-chip">
                                            Qty: {{ $props['stock_before'] }} → {{ $props['stock_after'] }}
                                        </span>
                                    @elseif(isset($props['stock_from'], $props['stock_to']))
                                        <span class="vr-timeline-chip">
                                            Manual Qty: {{ $props['stock_from'] }} → {{ $props['stock_to'] }}
                                        </span>
                                    @endif
                                    @if(!empty($props['release_reason']))
                                        <span style="color: #dc2626; font-weight: 600;">{{ $props['release_reason'] }}</span>
                                    @endif
                                </div>
                            </div>
                        </li>
                    @endforeach
                </ol>
            @endif
        </div>
    </section>

    <!-- Lightbox Image Zoom Modal -->
    @if($isImageForm && $previewUrl)
        <template x-teleport="body">
            <div
                x-show="zoomOpen"
                x-cloak
                class="vr-lightbox-backdrop"
                x-on:click.self="zoomOpen = false"
            >
                <div class="vr-lightbox-inner">
                    <img src="{{ $previewUrl }}" alt="{{ __('admin.reservations.booking_form_section') }}" class="vr-lightbox-img" />
                    <div class="vr-action-group">
                        <a href="{{ $downloadUrl }}" class="vr-btn vr-btn-primary">
                            {{ __('admin.reservations.download_form_btn') }}
                        </a>
                        <button type="button" class="vr-btn" x-on:click="zoomOpen = false">
                            {{ __('admin.common.close') }}
                        </button>
                    </div>
                </div>
            </div>
        </template>
    @endif
</div>
