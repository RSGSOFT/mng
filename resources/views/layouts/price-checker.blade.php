<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" class="h-full">
<head>
    @include('partials.head')
    <meta name="robots" content="noindex, nofollow">
    <meta name="referrer" content="no-referrer">
    <meta name="mobile-web-app-capable" content="yes">
    <meta name="apple-mobile-web-app-capable" content="yes">
</head>
{{-- Price checker screen (Spec 06 section 34): full screen, no navigation, nothing to scroll. --}}
<body class="pc-body">
    {{ $slot }}

    @livewireScripts
</body>
</html>
