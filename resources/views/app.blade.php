<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">

    <link rel="icon" href="{{ asset('favicon.ico') }}" sizes="32x32">
    <link rel="icon" type="image/svg+xml" href="{{ asset('favicon.svg') }}">
    <link rel="manifest" href="{{ asset('app.webmanifest') }}">
    <link rel="apple-touch-icon" href="{{ asset('app-icon-192.png') }}">

    @vite(['resources/css/app.css', 'resources/js/app.ts'])
    <x-inertia::head />
</head>
<body>
    <x-inertia::app />
</body>
</html>
