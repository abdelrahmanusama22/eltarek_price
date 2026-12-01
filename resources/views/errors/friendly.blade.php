<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>{{ $title ?? 'تنبيه' }} - El-Tarek Pricing</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <link href="https://fonts.googleapis.com/css2?family=Cairo:wght@400;600;700;800&display=swap" rel="stylesheet">
    <style>
        body { font-family: 'Cairo', system-ui, -apple-system, sans-serif; }
    </style>
</head>
<body class="bg-gray-50 text-gray-800 min-h-screen flex items-center justify-center p-4">
    <div class="w-full max-w-lg bg-white rounded-2xl shadow-lg border border-gray-200 overflow-hidden">
        <div class="h-1.5 w-full {{ ($level ?? 'danger') === 'warning' ? 'bg-amber-500' : 'bg-red-600' }}"></div>

        <div class="p-8 text-center space-y-5">
            <div class="w-16 h-16 rounded-2xl mx-auto flex items-center justify-center {{ ($level ?? 'danger') === 'warning' ? 'bg-amber-50 text-amber-600' : 'bg-red-50 text-red-600' }}">
                @if(($status ?? 500) === 403)
                    <svg class="w-9 h-9" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M12 15v2m-6 4h12a2 2 0 002-2v-6a2 2 0 00-2-2H6a2 2 0 00-2 2v6a2 2 0 002 2zm10-10V7a4 4 0 00-8 0v4h8z" />
                    </svg>
                @else
                    <svg class="w-9 h-9" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z" />
                    </svg>
                @endif
            </div>

            <div class="space-y-2">
                <span class="inline-block text-xs font-bold px-2.5 py-1 rounded-full {{ ($level ?? 'danger') === 'warning' ? 'bg-amber-100 text-amber-800' : 'bg-red-100 text-red-700' }}" dir="ltr">
                    HTTP {{ $status ?? 500 }}
                </span>
                <h1 class="text-xl sm:text-2xl font-extrabold text-gray-900">
                    {{ $title ?? 'حدث خطأ غير متوقع' }}
                </h1>
                <p class="text-sm sm:text-base text-gray-600 leading-relaxed">
                    {{ $body ?? 'تعذّر إتمام الطلب حالياً. يرجى المحاولة مرة أخرى.' }}
                </p>
            </div>

            <div class="pt-2 flex flex-col sm:flex-row items-center justify-center gap-3">
                <button
                    type="button"
                    onclick="window.history.length > 1 ? window.history.back() : window.location.reload()"
                    class="w-full sm:w-auto px-5 py-2.5 rounded-xl bg-red-600 hover:bg-red-700 text-white font-bold text-sm transition-colors cursor-pointer"
                >
                    العودة للصفحة السابقة
                </button>
                <a
                    href="{{ request()->is('admin*') ? url('/admin') : url('/sales') }}"
                    class="w-full sm:w-auto px-5 py-2.5 rounded-xl bg-gray-100 hover:bg-gray-200 text-gray-800 font-bold text-sm transition-colors"
                >
                    الصفحة الرئيسية
                </a>
            </div>
        </div>
    </div>
</body>
</html>
