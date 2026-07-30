<!DOCTYPE html>
<html lang="es">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">

        <title>{{ $title ?? config('app.name', 'Consultorio') }}</title>

        <link rel="preconnect" href="https://fonts.bunny.net">
        <link href="https://fonts.bunny.net/css?family=instrument-sans:400,500,600" rel="stylesheet" />

        @vite(['resources/css/app.css', 'resources/js/app.js'])
        @livewireStyles
    </head>
    <body class="min-h-screen bg-lienzo font-sans text-gray-900 antialiased">
        @php
            $linkActivo = 'rounded-md bg-terracota-50 px-3 py-1.5 text-sm font-medium text-terracota-700';
            $linkInactivo = 'rounded-md px-3 py-1.5 text-sm text-gray-600 transition hover:bg-gray-100 hover:text-gray-900';
        @endphp

        <header class="border-b border-gray-200 bg-white">
            <div class="mx-auto flex max-w-5xl items-center justify-between px-4 py-3">
                <div class="flex items-center gap-4">
                    <a href="{{ route('dashboard') }}" class="text-sm font-semibold text-gray-900">Consultorio</a>
                    <nav class="flex items-center gap-1">
                        <a href="{{ route('dashboard') }}" class="{{ request()->routeIs('dashboard') ? $linkActivo : $linkInactivo }}">Inicio</a>
                        <a href="{{ route('agenda.index') }}" class="{{ request()->routeIs('agenda.*') ? $linkActivo : $linkInactivo }}">Agenda</a>
                        <a href="{{ route('pacientes.index') }}" class="{{ request()->routeIs('pacientes.*') ? $linkActivo : $linkInactivo }}">Pacientes</a>
                        <a href="{{ route('facturas.index') }}" class="{{ request()->routeIs('facturas.*') ? $linkActivo : $linkInactivo }}">Facturas</a>
                        <a href="{{ route('presentaciones.index') }}" class="{{ request()->routeIs('presentaciones.*') ? $linkActivo : $linkInactivo }}">Presentaciones</a>
                        <a href="{{ route('financiadores.index') }}" class="{{ request()->routeIs('financiadores.*') ? $linkActivo : $linkInactivo }}">Financiadores</a>
                    </nav>
                </div>

                <div class="flex items-center gap-1">
                    <a href="{{ route('manual') }}" class="{{ request()->routeIs('manual') ? $linkActivo : $linkInactivo }}">Ayuda</a>
                    <form method="POST" action="{{ route('logout') }}">
                        @csrf
                    <button
                        type="submit"
                        class="rounded-md px-3 py-1.5 text-sm text-gray-600 transition hover:bg-gray-100 hover:text-gray-900"
                    >
                        Cerrar sesión
                    </button>
                    </form>
                </div>
            </div>
        </header>

        <main class="mx-auto max-w-5xl px-4 py-8">
            {{ $slot }}
        </main>

        @livewireScripts
    </body>
</html>
