@php($esSolicitante = auth()->user()->esSolicitante())

<x-app-layout>
    <x-slot name="header">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <h2 class="text-xl font-semibold leading-tight text-gray-800">
                {{ $esSolicitante ? 'Mis solicitudes de insumos' : 'Solicitudes de insumos' }}
            </h2>
            @can('solicitar')
                <a href="{{ route('solicitudes.create') }}"><x-primary-button type="button">+ Nueva solicitud</x-primary-button></a>
            @endcan
        </div>
    </x-slot>

    <div class="py-8">
        <div class="mx-auto max-w-7xl sm:px-6 lg:px-8">
            <x-flash />

            @if ($esSolicitante && auth()->user()->centrosAutorizados->isEmpty())
                <div class="mb-4 rounded-md border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-800">
                    Aún no tiene centros de costo autorizados para pedir. Contacte al administrador de la bodega.
                </div>
            @endif

            <form method="GET" class="mb-4 flex flex-wrap items-end gap-2">
                <div>
                    <x-input-label value="Buscar" class="text-xs" />
                    <x-text-input name="q" value="{{ request('q') }}" placeholder="Folio{{ $esSolicitante ? '' : ', solicitante' }}..." class="w-full sm:w-56" />
                </div>
                @if (! $esSolicitante || $departamentos->count() > 1)
                    <div>
                        <x-input-label value="Centro de costo" class="text-xs" />
                        <x-select-input name="departamento_id">
                            <option value="">Todos</option>
                            @foreach ($departamentos as $departamento)
                                <option value="{{ $departamento->id }}" @selected(request('departamento_id') == $departamento->id)>{{ $departamento->nombre }}</option>
                            @endforeach
                        </x-select-input>
                    </div>
                @endif
                <div>
                    <x-input-label value="Estado" class="text-xs" />
                    <x-select-input name="estado">
                        <option value="">Todos</option>
                        <option value="por_entregar" @selected(request('estado') === 'por_entregar')>Por entregar (aprobadas y parciales)</option>
                        @foreach (\App\Models\Solicitud::ESTADOS as $valor => $texto)
                            <option value="{{ $valor }}" @selected(request('estado') === $valor)>{{ $texto }}</option>
                        @endforeach
                    </x-select-input>
                </div>
                <div>
                    <x-input-label value="Desde" class="text-xs" />
                    <x-text-input type="date" name="desde" value="{{ request('desde') }}" />
                </div>
                <div>
                    <x-input-label value="Hasta" class="text-xs" />
                    <x-text-input type="date" name="hasta" value="{{ request('hasta') }}" />
                </div>
                <x-secondary-button type="submit">Filtrar</x-secondary-button>
            </form>

            <div class="overflow-x-auto bg-white shadow-sm sm:rounded-lg">
                <table class="min-w-full divide-y divide-gray-200 text-sm">
                    <thead class="bg-gray-50 text-left text-xs font-medium uppercase tracking-wider text-gray-500">
                        <tr>
                            <th class="px-4 py-3">Folio</th>
                            <th class="px-4 py-3">Fecha</th>
                            <th class="px-4 py-3">Centro de costo</th>
                            @unless ($esSolicitante)<th class="px-4 py-3">Solicitante</th>@endunless
                            <th class="px-4 py-3 text-center">Productos</th>
                            <th class="px-4 py-3 text-right">Unidades pedidas</th>
                            <th class="px-4 py-3">Estado</th>
                            <th class="px-4 py-3"></th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-100">
                        @forelse ($solicitudes as $solicitud)
                            <tr class="hover:bg-gray-50">
                                <td class="whitespace-nowrap px-4 py-3 font-mono font-semibold text-gray-900">
                                    <a href="{{ route('solicitudes.show', $solicitud) }}" class="hover:text-indigo-700">{{ $solicitud->folio }}</a>
                                </td>
                                <td class="whitespace-nowrap px-4 py-3">
                                    {{ $solicitud->fecha->format('d-m-Y H:i') }}
                                    @if ($solicitud->estaPendiente())
                                        <div class="text-xs text-gray-500">{{ $solicitud->fecha->diffForHumans() }}</div>
                                    @endif
                                </td>
                                <td class="px-4 py-3">{{ $solicitud->departamento->nombre }}</td>
                                @unless ($esSolicitante)
                                    <td class="px-4 py-3">
                                        {{ $solicitud->solicitante_nombre }}
                                        @if ($solicitud->registradaPorBodega())
                                            <div class="text-xs text-gray-500">Por {{ mb_strtolower($solicitud->medio_texto) }}</div>
                                        @endif
                                    </td>
                                @endunless
                                <td class="px-4 py-3 text-center">{{ $solicitud->detalles_count }}</td>
                                <td class="px-4 py-3 text-right">{{ number_format($solicitud->total_solicitado, 0, ',', '.') }}</td>
                                <td class="px-4 py-3"><x-estado-solicitud :estado="$solicitud->estado" /></td>
                                <td class="whitespace-nowrap px-4 py-3 text-right">
                                    <a href="{{ route('solicitudes.show', $solicitud) }}" class="text-indigo-600 hover:text-indigo-900">
                                        {{ $solicitud->estaPendiente() && auth()->user()->can('operar') ? 'Revisar' : 'Ver' }}
                                    </a>
                                    @if ($solicitud->porEntregar())
                                        @can('operar')
                                            <a href="{{ route('salidas.create', ['solicitud' => $solicitud->id]) }}" class="ms-3 font-medium text-indigo-600 hover:text-indigo-900">Despachar</a>
                                        @endcan
                                    @endif
                                    <a href="{{ route('solicitudes.acta', $solicitud) }}" target="_blank" class="ms-3 text-indigo-600 hover:text-indigo-900">PDF</a>
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="8" class="px-4 py-8 text-center text-gray-500">No hay solicitudes.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>

            <div class="mt-4">{{ $solicitudes->links() }}</div>
        </div>
    </div>
</x-app-layout>
