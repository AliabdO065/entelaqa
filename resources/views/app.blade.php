<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}" dir="{{ app()->getLocale() === 'ar' ? 'rtl' : 'ltr' }}" data-public-appearance="{{ request()->attributes->get('publicAppearance', 'light') }}">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <meta name="theme-color" content="#0C1427">
        @php($publicSeo = request()->attributes->get('publicSeo'))
        <meta data-inertia="description" name="description" content="{{ $publicSeo['description'] ?? (app()->getLocale() === 'ar' ? 'انطلاقة — مساحة مدروسة للتعليم والتعلّم.' : 'Entelaqa — a thoughtful home for teaching and learning.') }}">
        @if($publicSeo)
            <title data-inertia>{{ $publicSeo['title'] }}</title>
            <link data-inertia="canonical" rel="canonical" href="{{ $publicSeo['canonical'] }}">
            <meta data-inertia="og:title" property="og:title" content="{{ $publicSeo['title'] }}">
            <meta data-inertia="og:description" property="og:description" content="{{ $publicSeo['description'] }}">
            <meta data-inertia="og:url" property="og:url" content="{{ $publicSeo['canonical'] }}">
            <meta data-inertia="og:type" property="og:type" content="website">
            @if($publicSeo['image'])<meta data-inertia="og:image" property="og:image" content="{{ rtrim(config('app.url'), '/').$publicSeo['image'] }}">@endif
        @endif
        @if(request()->routeIs('tenant.*', 'admin.*', 'demo.*'))
            <meta data-inertia="robots" name="robots" content="noindex,nofollow">
        @endif
        <link data-inertia="icon" rel="icon" href="/favicon.svg">
        <script src="/preferences.js"></script>
        @vite('resources/js/app.ts')
        @inertiaHead
    </head>
    <body>
        @inertia
    </body>
</html>
