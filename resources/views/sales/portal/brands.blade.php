@extends('layouts.sales')

@section('content')
<div class="mb-8">
    <h1 class="text-3xl font-bold text-gray-900 tracking-tight">{{ __('sales.brands.title') }}</h1>
    <p class="text-gray-500 mt-2">{{ __('sales.brands.subtitle') }}</p>
</div>

    <livewire:sales.quick-filter :brands="$brands" />
@endsection
