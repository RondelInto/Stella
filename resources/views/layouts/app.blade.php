<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">

    <title>{{ isset($title) ? $title.' | ' : '' }}{{ config('app.name') }}</title>

    @include('layouts.partials.theme-script')
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    {{-- Page-specific scripts, e.g. @push('scripts') @vite('resources/js/charts.js') @endpush --}}
    @stack('scripts')
    {{-- Page-specific styles, e.g. a landscape print page for wide reports --}}
    @stack('styles')
</head>
<body>
    {{-- Sidebar (fixed on desktop, slide-in menu on tablet/mobile) --}}
    @include('layouts.navigation')

    <div class="app-main d-flex flex-column min-vh-100">
        {{-- Global header: breadcrumb, search, alerts, theme, user menu (one component for every page) --}}
        <x-app-header :title="$header ?? null" />

        {{-- Page content --}}
        <main class="flex-grow-1 p-3 p-md-4">
            {{-- Flash messages set by controllers: ->with('success', '...') or ->with('error', '...') --}}
            @if (session('success'))
                <div class="alert alert-success alert-dismissible fade show" role="alert">
                    {{ session('success') }}
                    <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
                </div>
            @endif
            @if (session('error'))
                <div class="alert alert-danger alert-dismissible fade show" role="alert">
                    {{ session('error') }}
                    <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
                </div>
            @endif

            {{ $slot }}
        </main>

        <footer class="app-footer text-center text-muted small py-3 border-top">
            &copy; {{ date('Y') }} {{ config('app.name') }}
        </footer>
    </div>

    {{-- SOP side panel (opened from the header; stays open across pages) --}}
    <x-sop-panel />
</body>
</html>
