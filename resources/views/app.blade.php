<!DOCTYPE html>
@php($theme = $theme ?? 'firouzeh')
@php($appearance = $appearance ?? 'system')
@php($themeColors = $themeColors ?? ['#137673', '#0a0a0a'])
@php($nonce = request()->attributes->get('csp-nonce') ?? '')
<html lang="{{ app()->getLocale() }}" dir="{{ app()->getLocale() === 'en' ? 'ltr' : 'rtl' }}" data-theme="{{ $theme }}" @class(['scroll-smooth', 'dark' => $appearance === 'dark'])>
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">

        {{-- "system" can only be resolved in the browser: apply it before the
             first paint so dark-mode visitors never see a light flash. --}}
        @if ($appearance === 'system')
            <script nonce="{{ $nonce }}">
                if (window.matchMedia('(prefers-color-scheme: dark)').matches) document.documentElement.classList.add('dark');
            </script>
        @endif

        {{-- Per-page meta resolved by SeoMetaCreator; falls back to the
             trilingual defaults when the route has no page of its own. --}}
        <title inertia>{{ $seoTitle ?? __('seo.app_title') }}</title>

        <meta name="description" content="{{ $seoDescription ?? __('seo.app_description') }}">
        <link rel="canonical" href="{{ $seoUrl ?? url()->current() }}">
        <meta property="og:type" content="{{ $seoType ?? 'website' }}">
        <meta property="og:site_name" content="Nobat | نوبت">
        <meta property="og:title" content="{{ $seoTitle ?? __('seo.app_title') }}">
        <meta property="og:description" content="{{ $seoDescription ?? __('seo.app_description') }}">
        <meta property="og:url" content="{{ $seoUrl ?? url()->current() }}">
        <meta property="og:image" content="{{ $seoImage ?? url('/social-preview.png') }}">
        <meta name="twitter:card" content="summary_large_image">
        <meta name="twitter:title" content="{{ $seoTitle ?? __('seo.app_title') }}">
        <meta name="twitter:description" content="{{ $seoDescription ?? __('seo.app_description') }}">
        @isset($seoImage)
            <meta name="twitter:image" content="{{ $seoImage }}">
        @endisset

        <meta name="theme-color" media="(prefers-color-scheme: light)" content="{{ $themeColors[0] }}">
        <meta name="theme-color" media="(prefers-color-scheme: dark)" content="{{ $themeColors[1] }}">
        <link rel="manifest" href="/manifest.webmanifest">
        <link rel="apple-touch-icon" href="/icons/pwa-192.png">

        {{-- Ziggy's @routes emits an inline <script> with every named route.
             Pass the per-request CSP nonce so the browser accepts it. --}}
        @routes(null, $nonce)
        @vite(['resources/js/app.ts'])
        @inertiaHead
    </head>
    <body class="font-sans antialiased">
        @inertia
    </body>
</html>
