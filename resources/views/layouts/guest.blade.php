<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <meta name="csrf-token" content="{{ csrf_token() }}">

        <title>{{ config('app.name', 'Laravel') }}</title>

        <!-- Fonts -->
        <link rel="preconnect" href="https://fonts.bunny.net">
        <link href="https://fonts.bunny.net/css?family=figtree:400,500,600,700&display=swap" rel="stylesheet" />

        <!-- Scripts -->
        @vite(['resources/css/app.css', 'resources/js/app.js'])
    </head>
    <body class="font-sans text-gray-900 antialiased">
        <div class="fondo-app flex min-h-screen flex-col items-center px-4 pt-10 sm:justify-center sm:pt-0">
            <div class="flex flex-col items-center text-center">
                <a href="/" class="rounded-2xl bg-white p-3 shadow-sm">
                    <x-application-logo class="h-16 w-auto fill-current text-gray-500" />
                </a>
                <h1 class="mt-4 text-2xl font-bold tracking-tight text-gray-800">Bodega TI</h1>
                <p class="text-sm text-gray-500">{{ config('bodega.unidad') }} · {{ config('bodega.sigla') }}</p>
            </div>

            <div class="mt-6 w-full overflow-hidden rounded-2xl bg-white px-6 py-6 shadow-md sm:max-w-md sm:px-8">
                {{ $slot }}
            </div>
        </div>
    </body>
</html>
