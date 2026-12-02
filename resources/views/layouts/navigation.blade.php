<nav x-data="{ open: false }" class="sticky top-0 z-40 border-b border-gray-200/70 bg-white/80 backdrop-blur-md">
    <!-- Primary Navigation Menu -->
    <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">
        <div class="flex justify-between h-16">
            <div class="flex">
                <!-- Logo -->
                <div class="shrink-0 flex items-center">
                    <a href="{{ route('dashboard') }}" class="flex items-center gap-3">
                        <x-application-logo class="block h-9 w-auto fill-current text-gray-800" />
                        <span class="hidden leading-tight xl:block">
                            <span class="block text-sm font-bold text-gray-800">Bodega TI</span>
                            <span class="block text-[11px] text-gray-400">{{ config('bodega.unidad') }}</span>
                        </span>
                    </a>
                </div>

                <!-- Navigation Links -->
                <div class="hidden items-center gap-1 lg:ms-8 lg:flex">
                    @can('ver')
                    <x-nav-link :href="route('dashboard')" :active="request()->routeIs('dashboard')">
                        Inicio
                    </x-nav-link>
                    <x-nav-link :href="route('entradas.index')" :active="request()->routeIs('entradas.*')">
                        Entradas
                    </x-nav-link>
                    <x-nav-link :href="route('salidas.index')" :active="request()->routeIs('salidas.*')">
                        Salidas
                    </x-nav-link>
                    @endcan
                    <x-nav-link :href="route('solicitudes.index')" :active="request()->routeIs('solicitudes.*')">
                        {{ Auth::user()->esSolicitante() ? 'Mis solicitudes' : 'Solicitudes' }}
                        @if ($solicitudesPendientes > 0)
                            <span class="ms-1.5 inline-flex min-w-5 items-center justify-center rounded-full bg-amber-500 px-1.5 py-0.5 text-xs font-semibold leading-none text-white" title="Solicitudes pendientes de revisar">{{ $solicitudesPendientes }}</span>
                        @endif
                    </x-nav-link>
                    @can('ver')
                    <x-nav-link :href="route('kardex.productos')" :active="request()->routeIs('kardex.*')">
                        Kardex
                    </x-nav-link>
                    @can('administrar')
                    <x-nav-link :href="route('reportes.consumo')" :active="request()->routeIs('reportes.*')">
                        Reportes
                    </x-nav-link>
                    @endcan
                    <x-nav-link :href="route('alertas.stock')" :active="request()->routeIs('alertas.*')" title="Productos con stock igual o menor al mínimo">
                        Alertas
                        @if ($alertasStock > 0)
                            <span class="ms-1.5 inline-flex min-w-5 items-center justify-center rounded-full bg-red-600 px-1.5 py-0.5 text-xs font-semibold leading-none text-white">{{ $alertasStock }}</span>
                        @endif
                    </x-nav-link>
                    @endcan

                    @can('administrar')
                    @php($enMantenedores = request()->routeIs('productos.*', 'categorias.*', 'tipos-categoria.*', 'areas.*', 'departamentos.*', 'receptores.*', 'proveedores.*', 'usuarios.*'))
                    <div class="flex items-center">
                        <x-dropdown align="left" width="48">
                            <x-slot name="trigger">
                                <button class="inline-flex items-center rounded-lg px-3 py-2 text-sm leading-5 transition duration-150 ease-in-out focus:outline-none {{ $enMantenedores ? 'bg-indigo-50 font-semibold text-indigo-700 ring-1 ring-inset ring-indigo-100' : 'font-medium text-gray-500 hover:bg-gray-100 hover:text-gray-800' }}">
                                    Mantenedores
                                    <svg class="ms-1 h-4 w-4 fill-current" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 20 20">
                                        <path fill-rule="evenodd" d="M5.293 7.293a1 1 0 011.414 0L10 10.586l3.293-3.293a1 1 0 111.414 1.414l-4 4a1 1 0 01-1.414 0l-4-4a1 1 0 010-1.414z" clip-rule="evenodd" />
                                    </svg>
                                </button>
                            </x-slot>
                            <x-slot name="content">
                                <x-dropdown-link :href="route('productos.index')">Productos</x-dropdown-link>
                                <x-dropdown-link :href="route('categorias.index')">Categorías</x-dropdown-link>
                                <x-dropdown-link :href="route('tipos-categoria.index')">Tipos de categoría</x-dropdown-link>
                                <x-dropdown-link :href="route('areas.index')">Departamentos</x-dropdown-link>
                                <x-dropdown-link :href="route('departamentos.index')">Centros de costo</x-dropdown-link>
                                <x-dropdown-link :href="route('receptores.index')">Receptores</x-dropdown-link>
                                <x-dropdown-link :href="route('proveedores.index')">Proveedores</x-dropdown-link>
                                <div class="mx-2 my-1 border-t border-gray-100"></div>
                                <x-dropdown-link :href="route('usuarios.index')">Usuarios</x-dropdown-link>
                            </x-slot>
                        </x-dropdown>
                    </div>
                    @endcan
                </div>
            </div>

            <!-- Settings Dropdown -->
            <div class="hidden lg:flex lg:items-center lg:ms-6">
                <x-dropdown align="right" width="48">
                    <x-slot name="trigger">
                        <button class="inline-flex items-center gap-2 rounded-full border border-gray-200 bg-white py-1 pe-3 ps-1 text-sm font-medium leading-4 text-gray-600 shadow-xs transition ease-in-out duration-150 hover:border-gray-300 hover:text-gray-800 focus:outline-none">
                            <span class="flex h-8 w-8 items-center justify-center rounded-full bg-indigo-100 text-xs font-bold text-indigo-700">{{ collect(explode(' ', Auth::user()->name))->filter()->take(2)->map(fn ($p) => mb_substr($p, 0, 1))->join('') }}</span>
                            <span class="hidden text-start xl:block">
                                <span class="block">{{ Auth::user()->name }}</span>
                                <span class="block text-[11px] font-normal text-gray-400">{{ Auth::user()->rol_texto }}</span>
                            </span>

                            <div class="ms-1">
                                <svg class="fill-current h-4 w-4" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 20 20">
                                    <path fill-rule="evenodd" d="M5.293 7.293a1 1 0 011.414 0L10 10.586l3.293-3.293a1 1 0 111.414 1.414l-4 4a1 1 0 01-1.414 0l-4-4a1 1 0 010-1.414z" clip-rule="evenodd" />
                                </svg>
                            </div>
                        </button>
                    </x-slot>

                    <x-slot name="content">
                        <x-dropdown-link :href="route('profile.edit')">
                            {{ __('Profile') }}
                        </x-dropdown-link>

                        <!-- Authentication -->
                        <form method="POST" action="{{ route('logout') }}">
                            @csrf

                            <x-dropdown-link :href="route('logout')"
                                    onclick="event.preventDefault();
                                                this.closest('form').submit();">
                                {{ __('Log Out') }}
                            </x-dropdown-link>
                        </form>
                    </x-slot>
                </x-dropdown>
            </div>

            <!-- Hamburger -->
            <div class="-me-2 flex items-center lg:hidden">
                <button @click="open = ! open" class="inline-flex items-center justify-center p-2 rounded-md text-gray-400 hover:text-gray-500 hover:bg-gray-100 focus:outline-none focus:bg-gray-100 focus:text-gray-500 transition duration-150 ease-in-out">
                    <svg class="h-6 w-6" stroke="currentColor" fill="none" viewBox="0 0 24 24">
                        <path :class="{'hidden': open, 'inline-flex': ! open }" class="inline-flex" stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 6h16M4 12h16M4 18h16" />
                        <path :class="{'hidden': ! open, 'inline-flex': open }" class="hidden" stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12" />
                    </svg>
                </button>
            </div>
        </div>
    </div>

    <!-- Responsive Navigation Menu -->
    <div :class="{'block': open, 'hidden': ! open}" class="hidden max-h-[calc(100dvh-4rem)] overflow-y-auto overscroll-contain lg:hidden">
        <div class="space-y-1 px-3 pb-3 pt-2">
            @can('ver')
            <x-responsive-nav-link :href="route('dashboard')" :active="request()->routeIs('dashboard')">
                Inicio
            </x-responsive-nav-link>
            <x-responsive-nav-link :href="route('entradas.index')" :active="request()->routeIs('entradas.*')">
                Entradas
            </x-responsive-nav-link>
            <x-responsive-nav-link :href="route('salidas.index')" :active="request()->routeIs('salidas.*')">
                Salidas
            </x-responsive-nav-link>
            @endcan
            <x-responsive-nav-link :href="route('solicitudes.index')" :active="request()->routeIs('solicitudes.*')">
                {{ Auth::user()->esSolicitante() ? 'Mis solicitudes' : 'Solicitudes' }}
                @if ($solicitudesPendientes > 0)
                    <span class="ms-1.5 inline-flex items-center justify-center rounded-full bg-amber-500 px-1.5 py-0.5 text-xs font-semibold leading-none text-white">{{ $solicitudesPendientes }}</span>
                @endif
            </x-responsive-nav-link>
            @can('ver')
            <x-responsive-nav-link :href="route('kardex.productos')" :active="request()->routeIs('kardex.*')">
                Kardex
            </x-responsive-nav-link>
            @can('administrar')
            <x-responsive-nav-link :href="route('reportes.consumo')" :active="request()->routeIs('reportes.*')">
                Reportes
            </x-responsive-nav-link>
            @endcan
            <x-responsive-nav-link :href="route('alertas.stock')" :active="request()->routeIs('alertas.*')">
                Alertas
                @if ($alertasStock > 0)
                    <span class="ms-1.5 inline-flex items-center justify-center rounded-full bg-red-600 px-1.5 py-0.5 text-xs font-semibold leading-none text-white">{{ $alertasStock }}</span>
                @endif
            </x-responsive-nav-link>
            @endcan
            @can('administrar')
            {{-- Mantenedores plegable: abierto solo si se está en uno de ellos --}}
            <div x-data="{ abierto: @js($enMantenedores) }">
                <button type="button" @click="abierto = ! abierto" :aria-expanded="abierto"
                        class="flex w-full items-center justify-between rounded-lg px-3 py-2 text-start text-base font-medium transition duration-150 ease-in-out focus:outline-none {{ $enMantenedores ? 'font-semibold text-indigo-700' : 'text-gray-600 hover:bg-gray-100 hover:text-gray-800' }}">
                    Mantenedores
                    <svg class="h-4 w-4 transition-transform" :class="abierto && 'rotate-90'" fill="currentColor" viewBox="0 0 20 20">
                        <path fill-rule="evenodd" d="M7.293 14.707a1 1 0 010-1.414L10.586 10 7.293 6.707a1 1 0 011.414-1.414l4 4a1 1 0 010 1.414l-4 4a1 1 0 01-1.414 0z" clip-rule="evenodd" />
                    </svg>
                </button>
                <div x-show="abierto" x-cloak class="mt-1 space-y-1 border-s-2 border-gray-100 ps-3 ms-3">
                    <x-responsive-nav-link :href="route('productos.index')" :active="request()->routeIs('productos.*')">Productos</x-responsive-nav-link>
                    <x-responsive-nav-link :href="route('categorias.index')" :active="request()->routeIs('categorias.*')">Categorías</x-responsive-nav-link>
                    <x-responsive-nav-link :href="route('tipos-categoria.index')" :active="request()->routeIs('tipos-categoria.*')">Tipos de categoría</x-responsive-nav-link>
                    <x-responsive-nav-link :href="route('areas.index')" :active="request()->routeIs('areas.*')">Departamentos</x-responsive-nav-link>
                    <x-responsive-nav-link :href="route('departamentos.index')" :active="request()->routeIs('departamentos.*')">Centros de costo</x-responsive-nav-link>
                    <x-responsive-nav-link :href="route('receptores.index')" :active="request()->routeIs('receptores.*')">Receptores</x-responsive-nav-link>
                    <x-responsive-nav-link :href="route('proveedores.index')" :active="request()->routeIs('proveedores.*')">Proveedores</x-responsive-nav-link>
                    <x-responsive-nav-link :href="route('usuarios.index')" :active="request()->routeIs('usuarios.*')">Usuarios</x-responsive-nav-link>
                </div>
            </div>
            @endcan
        </div>

        <!-- Responsive Settings Options -->
        <div class="pt-4 pb-1 border-t border-gray-200">
            <div class="px-4">
                <div class="font-medium text-base text-gray-800">{{ Auth::user()->name }} <span class="text-xs text-gray-400">· {{ Auth::user()->rol_texto }}</span></div>
                <div class="font-medium text-sm text-gray-500">{{ Auth::user()->email }}</div>
            </div>

            <div class="mt-3 space-y-1 px-3">
                <x-responsive-nav-link :href="route('profile.edit')">
                    {{ __('Profile') }}
                </x-responsive-nav-link>

                <!-- Authentication -->
                <form method="POST" action="{{ route('logout') }}">
                    @csrf

                    <x-responsive-nav-link :href="route('logout')"
                            onclick="event.preventDefault();
                                        this.closest('form').submit();">
                        {{ __('Log Out') }}
                    </x-responsive-nav-link>
                </form>
            </div>
        </div>
    </div>
</nav>
