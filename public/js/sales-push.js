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
                    btn.setAttribute('title', 'إشعارات الأسعار والعروض مفعّلة');
                } else if (state === 'blocked' || state === 'ios_install') {
                    btn.classList.add('bg-amber-50', 'text-amber-800', 'border-amber-200', 'hover:bg-amber-100');
                    btn.setAttribute('title', 'تفعيل إشعارات تحديثات الأسعار والعروض');
                } else {
                    btn.classList.add('bg-gray-50', 'text-gray-700', 'border-gray-200', 'hover:bg-red-50', 'hover:text-primary');
                    btn.setAttribute('title', 'تفعيل إشعارات تحديثات الأسعار والعروض');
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
                    label.textContent = 'الإشعارات مفعّلة';
                } else if (state === 'blocked') {
                    label.textContent = 'الإشعارات محظورة';
                } else if (state === 'busy') {
                    label.textContent = 'جاري التفعيل...';
                } else {
                    label.textContent = 'تفعيل إشعارات الأسعار';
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
                showToast(
                    'إعدادات الإشعارات غير مكتملة',
                    'مفاتيح VAPID غير مفعّلة على الخادم حالياً. يرجى التواصل مع مسؤول النظام.',
                    'error'
                );
                return;
            }

            renderState('busy');

            try {
                const permission = await Notification.requestPermission();
                if (permission === 'denied') {
                    renderState('blocked');
                    showToast(
                        'الإشعارات محظورة في المتصفح',
                        'يرجى السماح بالإشعارات من إعدادات الموقع (أيقونة القفل بجانب الرابط) ثم إعادة المحاولة.',
                        'warning'
                    );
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

                showToast(
                    'تم تفعيل الإشعارات بنجاح',
                    'ستصلك تنبيهات فورية عند تحديث أسعار السيارات أو العروض الديناميكية أو حالة التوفر حتى في الخلفية.',
                    'success'
                );
            } catch (err) {
                console.error('Web Push subscription error:', err);
                renderState('idle');
                showToast(
                    'تعذر تفعيل الإشعارات',
                    'حدث خطأ أثناء تفعيل إشعارات المتصفح. تأكد من الاتصال بالإنترنت ومن فتح البوابة عبر HTTPS ثم أعد المحاولة.',
                    'error'
                );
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
                showToast(
                    'تم إيقاف الإشعارات',
                    'لن تصلك إشعارات تحديثات الأسعار على هذا الجهاز حتى تقوم بتفعيلها مرة أخرى.',
                    'info'
                );
            } catch (err) {
                console.error('Web Push unsubscribe error:', err);
                renderState('subscribed');
                showToast('تعذر إيقاف الإشعارات', 'يرجى المحاولة مرة أخرى.', 'error');
            }
        }

        function handleTriggerClick() {
            if (currentState === 'busy') return;

            if (currentState === 'ios_install') {
                showToast(
                    'تفعيل الإشعارات على iPhone / iPad',
                    'اضغط على زر المشاركة (Share ⬆️) أسفل المتصفح، ثم اختر «إضافة إلى الشاشة الرئيسية» (Add to Home Screen). بعد ذلك افتح البوابة من أيقونة الشاشة الرئيسية وفعّل الإشعارات.',
                    'warning'
                );
                return;
            }

            if (currentState === 'insecure') {
                showToast(
                    'يتطلب رابط آمن (HTTPS)',
                    'لا يمكن تفعيل إشعارات الخلفية إلا عند فتح بوابة المبيعات عبر رابط HTTPS آمن.',
                    'warning'
                );
                return;
            }

            if (currentState === 'unsupported') {
                showToast(
                    'المتصفح لا يدعم الإشعارات',
                    'هذا المتصفح لا يدعم Web Push Notifications. يرجى استخدام Chrome أو Edge أو Safari (iOS 16.4+).',
                    'warning'
                );
                return;
            }

            if (currentState === 'blocked') {
                showToast(
                    'الإشعارات محظورة في إعدادات المتصفح',
                    'لقد قمت بحظر الإشعارات سابقاً. لتفعيلها، اضغط على أيقونة إعدادات الموقع بجانب شريط العنوان واسمح بـ Notifications ثم أعد تحميل الصفحة.',
                    'warning'
                );
                return;
            }

            if (currentState === 'subscribed') {
                showToast(
                    'إشعارات تحديثات الأسعار والعروض مفعّلة',
                    'أنت مشترك حالياً وتصلك التحديثات الفورية للأسعار والعروض على هذا الجهاز.',
                    'success',
                    {
                        label: 'إيقاف الإشعارات على هذا الجهاز',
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
