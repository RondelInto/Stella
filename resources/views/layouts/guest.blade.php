<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">

    <title>{{ config('app.name') }}</title>

    @include('layouts.partials.theme-script')
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="auth-page">
    {{--
        Background slideshow: photos of the restaurant cross-fade behind the sign-in card at reduced
        opacity over the brand green. Pure CSS (see "Guest (login) pages" in app.css); each slide's
        start is staggered with --i. To change the photos, replace the files in public/images/auth/.
    --}}
    @php
        $slides = ['storefront', 'kakanin-buffet', 'dining-hall', 'dining-room', 'team'];
    @endphp
    <div class="auth-bg" aria-hidden="true" style="--slide-count: {{ count($slides) }}">
        @foreach ($slides as $i => $slide)
            <div class="auth-bg-slide" style="--i: {{ $i }}; background-image: url('{{ asset('images/auth/'.$slide.'.jpg') }}')"></div>
        @endforeach
        <div class="auth-bg-overlay"></div>
    </div>

    <div class="position-fixed top-0 end-0 p-3 auth-theme-toggle">
        <x-theme-toggle />
    </div>

    <div class="auth-shell min-vh-100 d-flex flex-column align-items-center justify-content-center px-3 py-5">
        <a href="/" class="text-decoration-none auth-brand mb-4">
            <x-application-logo class="fs-3" />
        </a>

        <div class="card auth-card">
            <div class="card-body p-4 p-sm-5">
                {{ $slot }}
            </div>
        </div>

        <p class="auth-tagline small mt-4 mb-0">Integrated Multi-Branch Business Management System</p>
    </div>
</body>
</html>
