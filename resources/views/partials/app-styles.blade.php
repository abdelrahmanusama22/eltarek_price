@if (file_exists(public_path('build/manifest.json')) || file_exists(public_path('hot')))
    @vite(['resources/css/app.css'])
@elseif (file_exists(public_path('css/sales-portal.css')))
    <link rel="stylesheet" href="{{ asset('css/sales-portal.css') }}?v={{ @filemtime(public_path('css/sales-portal.css')) ?: '1' }}">
@endif
