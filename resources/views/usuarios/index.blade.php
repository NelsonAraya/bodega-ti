<x-app-layout>
    <x-slot name="header">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <h2 class="text-xl font-semibold leading-tight text-gray-800">Usuarios</h2>
            <a href="{{ route('usuarios.create') }}"><x-primary-button type="button">+ Nuevo usuario</x-primary-button></a>
        </div>
    </x-slot>

    <div class="py-8">
        <div class="mx-auto max-w-7xl space-y-4 sm:px-6 lg:px-8">
            <x-flash />

            <form method="GET" class="flex flex-wrap items-center gap-2">
                <x-text-input name="q" value="{{ request('q') }}" placeholder="Buscar por nombre o correo..." class="w-full sm:w-80" />
                <x-select-input name="rol">
                    <option value="">Todos los roles</option>
                    @foreach (\App\Models\User::ROLES as $valor => $texto)
                        <option value="{{ $valor }}" @selected(request('rol') === $valor)>{{ $texto }}</option>
                    @endforeach
                </x-select-input>
                <x-secondary-button type="submit">Buscar</x-secondary-button>
            </form>

            <div class="overflow-x-auto bg-white shadow-sm sm:rounded-lg">
                <table class="min-w-full divide-y divide-gray-200 text-sm">
                    <thead class="bg-gray-50 text-left text-xs font-medium uppercase tracking-wider text-gray-500">
                        <tr>
                            <th class="px-4 py-3">Nombre</th>
                            <th class="px-4 py-3">Correo</th>
                            <th class="px-4 py-3">RUT</th>
                            <th class="px-4 py-3">Cargo</th>
                            <th class="px-4 py-3">Rol</th>
                            <th class="px-4 py-3">Estado</th>
                            <th class="px-4 py-3"></th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-100">
                        @forelse ($usuarios as $usuario)
                            <tr class="hover:bg-gray-50 {{ $usuario->activo ? '' : 'text-gray-400' }}">
                                <td class="px-4 py-3 font-medium {{ $usuario->activo ? 'text-gray-900' : '' }}">
                                    {{ $usuario->name }}
                                    @if ($usuario->is(auth()->user()))<span class="ms-1 text-xs font-normal text-gray-500">(usted)</span>@endif
                                </td>
                                <td class="px-4 py-3">{{ $usuario->email }}</td>
                                <td class="whitespace-nowrap px-4 py-3">{{ $usuario->rut_formateado ?: '—' }}</td>
                                <td class="px-4 py-3">{{ $usuario->cargo ?: '—' }}</td>
                                <td class="px-4 py-3">
                                    <span @class([
                                        'inline-flex rounded-full px-2 py-0.5 text-xs font-medium',
                                        'bg-indigo-100 text-indigo-800' => $usuario->rol === 'admin',
                                        'bg-blue-100 text-blue-800' => $usuario->rol === 'bodeguero',
                                        'bg-gray-100 text-gray-700' => $usuario->rol === 'consulta',
                                        'bg-amber-100 text-amber-800' => $usuario->rol === 'solicitante',
                                    ])>{{ $usuario->rol_texto }}</span>
                                </td>
                                <td class="px-4 py-3"><x-estado-badge :activo="$usuario->activo" /></td>
                                <td class="px-4 py-3 text-right">
                                    <a href="{{ route('usuarios.edit', $usuario) }}" class="text-indigo-600 hover:text-indigo-900">Editar</a>
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="7" class="px-4 py-8 text-center text-gray-500">No hay usuarios que coincidan.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            <div>{{ $usuarios->links() }}</div>

            <div class="rounded-lg bg-white p-5 text-sm shadow-sm">
                <h3 class="mb-2 font-semibold text-gray-800">Qué puede hacer cada rol</h3>
                <dl class="space-y-1 text-gray-600">
                    @foreach (\App\Models\User::DESCRIPCION_ROLES as $rol => $descripcion)
                        <div><dt class="inline font-medium text-gray-800">{{ \App\Models\User::ROLES[$rol] }}:</dt> <dd class="inline">{{ $descripcion }}</dd></div>
                    @endforeach
                </dl>
            </div>
        </div>
    </div>
</x-app-layout>
