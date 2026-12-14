/* El-Tarek Sales Portal Web Push Client Manager */
(function () {
    function urlBase64ToUint8Array(base64String) {
        const padding = '='.repeat((4 - (base64String.length % 4)) % 4);
        const base64 = (base64String + padding).replace(/-/g, '+').replace(/_/g, '/');
        const rawData = window.atob(base64);
        const outputArray = new Uint8Array(rawData.length);
        for (let i = 0; i < rawData.length; i++) {
            outputArray[i] = rawData.charCodeAt(i);
        }
        return outputArray;
    }

    function isIosDevice() {
        const ua = window.navigator.userAgent || '';
        const isClassicIos = /iPad|iPhone|iPod/.test(ua);
        const isIpadOs = navigator.platform === 'MacIntel' && navigator.maxTouchPoints > 1;
        return isClassicIos || isIpadOs;
    }

    function isStandalonePwa() {
        return window.matchMedia('(display-mode: standalone)').matches
            || window.navigator.standalone === true;
    }

    function detectContentEncoding() {
        if (typeof PushManager !== 'undefined' && Array.isArray(PushManager.supportedContentEncodings)) {
            if (PushManager.supportedContentEncodings.includes('aes128gcm')) {
                return 'aes128gcm';
            }
            if (PushManager.supportedContentEncodings.includes('aesgcm')) {
                return 'aesgcm';
            }
        }
        return 'aes128gcm';
    }

    window.initSalesPushManager = function (config) {
        const vapidPublicKey = (config && config.vapidPublicKey) ? String(config.vapidPublicKey).trim() : '';
        const storeUrl = config.storeUrl;
        const destroyUrl = config.destroyUrl;
        const swUrl = config.swUrl || '/sw.js';
        const i18n = Object.assign({
            label_idle: 'Enable Price Alerts',
            label_subscribed: 'Alerts Active',
            label_blocked: 'Alerts Blocked',
            label_busy: 'Enabling...',
            title_idle: 'Enable price & offer update notifications',
            title_subscribed: 'Price & offer notifications are active',
            vapid_missing_title: 'Notification setup incomplete',
            vapid_missing_body: 'VAPID keys are not configured on the server yet.',
            blocked_title: 'Notifications blocked in browser',
            blocked_body: 'Please allow notifications in your browser site settings and try again.',
            subscribed_title: 'Notifications enabled',
            subscribed_body: 'You will receive instant alerts whenever vehicle prices, offers, or availability change.',
            error_title: 'Could not enable notifications',
            error_body: 'An error occurred while enabling browser push notifications.',
            unsubscribed_title: 'Notifications paused',
            unsubscribed_body: 'You will no longer receive price update alerts on this device.',
            unsub_error_title: 'Could not disable notifications',
            unsub_error_body: 'Please try again.',
            ios_title: 'Enable notifications on iPhone / iPad',
            ios_body: 'Tap Share then Add to Home Screen, then open the app to enable alerts.',
            insecure_title: 'Secure HTTPS connection required',
            insecure_body: 'Background push notifications require HTTPS.',
            unsupported_title: 'Browser not supported',
            unsupported_body: 'This browser does not support Web Push Notifications.',
            active_toast_title: 'Price & offer alerts are enabled',
            active_toast_body: 'You are subscribed and receiving instant updates on this device.',
            disable_device_btn: 'Disable notifications on this device',
        }, (config && config.i18n) ? config.i18n : {});
        const csrfToken = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';

        const triggers = Array.from(document.querySelectorAll('[data-push-trigger]'));
        const statusDots = Array.from(document.querySelectorAll('[data-push-dot]'));
        const statusLabels = Array.from(document.querySelectorAll('[data-push-label]'));
        const toastEl = document.getElementById('sales-push-toast');
        const toastTitleEl = document.getElementById('sales-push-toast-title');
        const toastBodyEl = document.getElementById('sales-push-toast-body');
        const toastActionBtn = document.getElementById('sales-push-toast-action');
        const toastCloseBtn = document.getElementById('sales-push-toast-close');

        if (triggers.length === 0) {
            return;
        }

        let currentState = 'idle'; // idle | subscribed | blocked | ios_install | unsupported | insecure | busy
        let activeSubscription = null;
        let toastTimer = null;

        function hideToast() {
            if (toastTimer) {
                clearTimeout(toastTimer);
                toastTimer = null;
            }
            if (toastEl) {
                toastEl.classList.add('hidden');
            }
        }

        function showToast(title, body, variant, actionConfig) {
            if (!toastEl) return;
            if (toastTimer) {
                clearTimeout(toastTimer);
                toastTimer = null;
            }

            toastTitleEl.textContent = title;
            toastBodyEl.textContent = body;

            toastEl.classList.remove('border-emerald-200', 'bg-emerald-50', 'border-amber-200', 'bg-amber-50', 'border-red-200', 'bg-red-50', 'border-gray-200', 'bg-white');
            if (variant === 'success') {
                toastEl.classList.add('border-emerald-200', 'bg-emerald-50');
            } else if (variant === 'warning') {
                toastEl.classList.add('border-amber-200', 'bg-amber-50');
            } else if (variant === 'error') {
                toastEl.classList.add('border-red-200', 'bg-red-50');
            } else {
                toastEl.classList.add('border-gray-200', 'bg-white');
            }

            if (actionConfig && toastActionBtn) {
                toastActionBtn.textContent = actionConfig.label;
                toastActionBtn.onclick = actionConfig.onClick;
                toastActionBtn.classList.remove('hidden');
            } else if (toastActionBtn) {
                toastActionBtn.classList.add('hidden');
                toastActionBtn.onclick = null;
            }

            toastEl.classList.remove('hidden');

            if (!actionConfig) {
                toastTimer = setTimeout(hideToast, 7000);
            }
        }

        if (toastCloseBtn) {
            toastCloseBtn.addEventListener('click', hideToast);
        }

        function renderState(state) {
            currentState = state;

            triggers.forEach((btn) => {
                btn.disabled = (state === 'busy');
                btn.classList.remove(
                    'bg-emerald-50', 'text-emerald-700', 'border-emerald-200', 'hover:bg-emerald-100',
                    'bg-amber-50', 'text-amber-800', 'border-amber-200', 'hover:bg-amber-100',
                    'bg-gray-50', 'text-gray-700', 'border-gray-200', 'hover:bg-red-50', 'hover:text-primary'
                );

                if (state === 'subscribed') {
                    btn.classList.add('bg-emerald-50', 'text-emerald-700', 'border-emerald-200', 'hover:bg-emerald-100');
                    btn.setAttribute('title', i18n.title_subscribed);
                } else if (state === 'blocked' || state === 'ios_install') {
                    btn.classList.add('bg-amber-50', 'text-amber-800', 'border-amber-200', 'hover:bg-amber-100');
                    btn.setAttribute('title', i18n.title_idle);
                } else {
                    btn.classList.add('bg-gray-50', 'text-gray-700', 'border-gray-200', 'hover:bg-red-50', 'hover:text-primary');
                    btn.setAttribute('title', i18n.title_idle);
                }
            });

            statusDots.forEach((dot) => {
                dot.classList.remove('bg-emerald-500', 'bg-amber-500', 'bg-gray-400', 'animate-pulse');
                if (state === 'subscribed') {
                    dot.classList.add('bg-emerald-500');
                } else if (state === 'blocked' || state === 'ios_install') {
                    dot.classList.add('bg-amber-500');
                } else if (state === 'busy') {
                    dot.classList.add('bg-amber-500', 'animate-pulse');
                } else {
                    dot.classList.add('bg-gray-400');
                }
            });

            statusLabels.forEach((label) => {
                if (state === 'subscribed') {
                    label.textContent = i18n.label_subscribed;
                } else if (state === 'blocked') {
                    label.textContent = i18n.label_blocked;
                } else if (state === 'busy') {
                    label.textContent = i18n.label_busy;
                } else {
                    label.textContent = i18n.label_idle;
                }
            });
        }

        async function saveSubscriptionToServer(subscription) {
            const subJson = subscription.toJSON();
            const response = await fetch(storeUrl, {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'Accept': 'application/json',
                    'X-CSRF-TOKEN': csrfToken,
                    'X-Requested-With': 'XMLHttpRequest',
                },
                credentials: 'same-origin',
                body: JSON.stringify({
                    endpoint: subJson.endpoint,
                    keys: subJson.keys,
                    contentEncoding: detectContentEncoding(),
                }),
            });

            if (!response.ok) {
                throw new Error('Failed to store push subscription (' + response.status + ')');
            }
            return response.json();
        }

        async function deleteSubscriptionFromServer(endpoint) {
            const response = await fetch(destroyUrl, {
                method: 'DELETE',
                headers: {
                    'Content-Type': 'application/json',
                    'Accept': 'application/json',
                    'X-CSRF-TOKEN': csrfToken,
                    'X-Requested-With': 'XMLHttpRequest',
                },
                credentials: 'same-origin',
                body: JSON.stringify({ endpoint }),
            });

            if (!response.ok) {
                throw new Error('Failed to remove push subscription (' + response.status + ')');
            }
            return response.json();
        }

        async function getRegistration() {
            await navigator.serviceWorker.register(swUrl, { scope: '/' });
            return navigator.serviceWorker.ready;
        }

        async function checkInitialState() {
            if (!window.isSecureContext && window.location.hostname !== 'localhost' && window.location.hostname !== '127.0.0.1') {
                renderState('insecure');
                return;
            }

            if (isIosDevice() && !isStandalonePwa()) {
                renderState('ios_install');
                return;
            }

            if (!('serviceWorker' in navigator) || !('PushManager' in window) || !('Notification' in window)) {
                renderState('unsupported');
                return;
            }

            if (Notification.permission === 'denied') {
                renderState('blocked');
                return;
            }

            try {
                const registration = await navigator.serviceWorker.getRegistration('/');
                if (registration) {
                    const existing = await registration.pushManager.getSubscription();
                    if (existing) {
                        activeSubscription = existing;
                        renderState('subscribed');
                        // Silently re-sync subscription once per session to keep DB fresh
                        if (!sessionStorage.getItem('eltarek_push_synced')) {
                            saveSubscriptionToServer(existing)
                                .then(() => sessionStorage.setItem('eltarek_push_synced', '1'))
                                .catch(() => {});
                        }
                        return;
                    }
                }
            } catch (err) {
                // Ignore silent init errors
            }

            renderState('idle');
        }

        async function subscribeUser() {
            if (!vapidPublicKey) {
                showToast(i18n.vapid_missing_title, i18n.vapid_missing_body, 'error');
                return;
            }

            renderState('busy');

            try {
                const permission = await Notification.requestPermission();
                if (permission === 'denied') {
                    renderState('blocked');
                    showToast(i18n.blocked_title, i18n.blocked_body, 'warning');
                    return;
                }

                if (permission !== 'granted') {
                    renderState('idle');
                    return;
                }

                const registration = await getRegistration();
                let subscription = await registration.pushManager.getSubscription();

                if (!subscription) {
                    subscription = await registration.pushManager.subscribe({
                        userVisibleOnly: true,
                        applicationServerKey: urlBase64ToUint8Array(vapidPublicKey),
                    });
                }

                await saveSubscriptionToServer(subscription);
                sessionStorage.setItem('eltarek_push_synced', '1');
                activeSubscription = subscription;
                renderState('subscribed');

                showToast(i18n.subscribed_title, i18n.subscribed_body, 'success');
            } catch (err) {
                console.error('Web Push subscription error:', err);
                renderState('idle');
                showToast(i18n.error_title, i18n.error_body, 'error');
            }
        }

        async function unsubscribeUser() {
            renderState('busy');
            try {
                const registration = await navigator.serviceWorker.getRegistration('/');
                const subscription = activeSubscription || (registration ? await registration.pushManager.getSubscription() : null);

                if (subscription) {
                    const endpoint = subscription.endpoint;
                    await subscription.unsubscribe().catch(() => {});
                    await deleteSubscriptionFromServer(endpoint).catch(() => {});
                }

                sessionStorage.removeItem('eltarek_push_synced');
                activeSubscription = null;
                renderState('idle');
                showToast(i18n.unsubscribed_title, i18n.unsubscribed_body, 'info');
            } catch (err) {
                console.error('Web Push unsubscribe error:', err);
                renderState('subscribed');
                showToast(i18n.unsub_error_title, i18n.unsub_error_body, 'error');
            }
        }

        function handleTriggerClick() {
            if (currentState === 'busy') return;

            if (currentState === 'ios_install') {
                showToast(i18n.ios_title, i18n.ios_body, 'warning');
                return;
            }

            if (currentState === 'insecure') {
                showToast(i18n.insecure_title, i18n.insecure_body, 'warning');
                return;
            }

            if (currentState === 'unsupported') {
                showToast(i18n.unsupported_title, i18n.unsupported_body, 'warning');
                return;
            }

            if (currentState === 'blocked') {
                showToast(i18n.blocked_title, i18n.blocked_body, 'warning');
                return;
            }

            if (currentState === 'subscribed') {
                showToast(
                    i18n.active_toast_title,
                    i18n.active_toast_body,
                    'success',
                    {
                        label: i18n.disable_device_btn,
                        onClick: () => unsubscribeUser(),
                    }
                );
                return;
            }

            subscribeUser();
        }

        triggers.forEach((btn) => btn.addEventListener('click', handleTriggerClick));
        checkInitialState();
    };
})();
