{{-- Informe mensual: solicitudes de insumos (estado al cierre del mes). Variables: $informe, $n, $nombreMes --}}
@php
    $so = $informe->solicitudes;
    $t = $informe->totales;
    $pct = fn ($parte, $total) => $total > 0 ? number_format($parte / $total * 100, 0, ',', '.').'%' : '—';
    $dias = fn ($d) => $d === null ? '—' : number_format($d, 1, ',', '.').' días';
@endphp

<section class="rounded-lg bg-white shadow-sm">
    <div class="border-b border-gray-100 px-5 py-4">
        <h3 class="font-semibold text-gray-800">Solicitudes de insumos</h3>
        <p class="text-xs text-gray-500">Solicitudes recibidas en {{ $nombreMes }} con el estado que tenían al cierre del mes ({{ $informe->fin->format('d-m-Y') }}).</p>
    </div>

    <div class="grid gap-4 p-5 sm:grid-cols-2 lg:grid-cols-4">
        <div>
            <div class="text-xs font-medium uppercase text-gray-500">Recibidas</div>
            <div class="mt-1 text-2xl font-semibold text-gray-900">{{ $n($so->recibidas) }}</div>
            <div class="text-xs text-gray-500">
                {{ collect($so->porEstado)->filter()->map(fn ($c, $e) => $c.' '.mb_strtolower(\App\Models\Solicitud::ESTADOS[$e]))->join(' · ') ?: 'sin solicitudes' }}
            </div>
        </div>
        <div>
            <div class="text-xs font-medium uppercase text-gray-500">Pedido / aprobado / entregado</div>
            <div class="mt-1 text-2xl font-semibold text-gray-900">{{ $n($so->pedido) }} / {{ $n($so->aprobado) }} / {{ $n($so->entregado) }}</div>
            <div class="text-xs text-gray-500">unidades · entregado {{ $pct($so->entregado, $so->aprobado) }} de lo aprobado</div>
        </div>
        <div>
            <div class="text-xs font-medium uppercase text-gray-500">Tiempo promedio</div>
            <div class="mt-1 text-2xl font-semibold text-gray-900">{{ $dias($so->dias_respuesta) }}</div>
            <div class="text-xs text-gray-500">de la solicitud a la primera entrega · revisión: {{ $dias($so->dias_revision) }}</div>
        </div>
        <div>
            <div class="text-xs font-medium uppercase text-gray-500">Entregas del mes</div>
            <div class="mt-1 text-2xl font-semibold text-gray-900">{{ $n($t->actas_con_solicitud) }} / {{ $n($t->actas_directas) }}</div>
            <div class="text-xs text-gray-500">actas con solicitud / directas ({{ $n($t->unidades_con_solicitud) }} / {{ $n($t->unidades_directas) }} unidades)</div>
        </div>
    </div>

    @if ($so->pendientes_revision || $so->por_entregar)
        <div class="mx-5 mb-4 rounded-md border border-amber-200 bg-amber-50 px-4 py-2 text-sm text-amber-800">
            Al cierre del mes quedaban <strong>{{ $so->pendientes_revision }}</strong> solicitud(es) sin revisar y
            <strong>{{ $so->por_entregar }}</strong> aprobada(s) por entregar (incluye las de meses anteriores).
        </div>
    @endif

    @if ($so->porCentro->isNotEmpty())
        <div class="overflow-x-auto border-t border-gray-100">
            <div class="px-5 pt-4 text-xs font-medium uppercase tracking-wider text-gray-500">Por centro de costo (solicitudes del mes)</div>
            <table class="min-w-full text-sm">
                <thead class="text-left text-xs font-medium uppercase tracking-wider text-gray-500">
                    <tr>
                        <th class="px-5 py-2">Departamento</th>
                        <th class="px-5 py-2">Centro de costo</th>
                        <th class="px-5 py-2 text-right">Solicitudes</th>
                        <th class="px-5 py-2 text-right">Pedido</th>
                        <th class="px-5 py-2 text-right">Aprobado</th>
                        <th class="px-5 py-2 text-right">Entregado</th>
                        <th class="px-5 py-2 text-right">% entregado</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100">
                    @foreach ($so->porCentro as $c)
                        <tr>
                            <td class="px-5 py-1.5 text-gray-600">{{ $c->centro->area?->nombre ?? '—' }}</td>
                            <td class="px-5 py-1.5">{{ $c->centro->nombre }}</td>
                            <td class="px-5 py-1.5 text-right">{{ $c->solicitudes }}</td>
                            <td class="px-5 py-1.5 text-right">{{ $n($c->pedido) }}</td>
                            <td class="px-5 py-1.5 text-right">{{ $n($c->aprobado) }}</td>
                            <td class="px-5 py-1.5 text-right font-semibold">{{ $n($c->entregado) }}</td>
                            <td class="px-5 py-1.5 text-right text-gray-500">{{ $pct($c->entregado, $c->aprobado) }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @endif

    @if ($so->pendientePorProducto->isNotEmpty())
        <div class="overflow-x-auto border-t border-gray-100">
            <div class="px-5 pt-4 text-xs font-medium uppercase tracking-wider text-gray-500">Aprobado y no entregado al cierre del mes (para planificar compras)</div>
            <table class="min-w-full text-sm">
                <thead class="text-left text-xs font-medium uppercase tracking-wider text-gray-500">
                    <tr>
                        <th class="px-5 py-2">Producto</th>
                        <th class="px-5 py-2 text-right">Por entregar</th>
                        <th class="px-5 py-2 text-right">Stock al cierre</th>
                        <th class="px-5 py-2">Solicitudes</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100">
                    @foreach ($so->pendientePorProducto as $p)
                        <tr>
                            <td class="px-5 py-1.5">{{ $p->producto->nombre }} <span class="font-mono text-xs text-gray-400">{{ $p->producto->codigo }}</span></td>
                            <td class="px-5 py-1.5 text-right font-semibold">{{ $n($p->saldo) }}</td>
                            <td @class(['px-5 py-1.5 text-right', 'font-semibold text-red-700' => $p->stock_cierre < $p->saldo])>{{ $n($p->stock_cierre) }}</td>
                            <td class="px-5 py-1.5 font-mono text-xs">{{ implode(', ', $p->solicitudes) }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @endif

    <div class="overflow-x-auto border-t border-gray-100">
        <div class="px-5 pt-4 text-xs font-medium uppercase tracking-wider text-gray-500">Detalle de solicitudes del mes</div>
        @if ($so->delMes->isEmpty())
            <p class="px-5 py-4 text-sm text-gray-500">No se recibieron solicitudes en {{ $nombreMes }}.</p>
        @else
            <table class="min-w-full text-sm">
                <thead class="text-left text-xs font-medium uppercase tracking-wider text-gray-500">
                    <tr>
                        <th class="px-5 py-2">Solicitud</th>
                        <th class="px-5 py-2">Fecha</th>
                        <th class="px-5 py-2">Centro de costo / solicitante</th>
                        <th class="px-5 py-2">Estado al cierre</th>
                        <th class="px-5 py-2 text-right">Pedido</th>
                        <th class="px-5 py-2 text-right">Aprobado</th>
                        <th class="px-5 py-2 text-right">Entregado</th>
                        <th class="px-5 py-2">Actas de entrega</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100">
                    @foreach ($so->delMes as $f)
                        <tr class="align-top">
                            <td class="whitespace-nowrap px-5 py-1.5">
                                <a href="{{ route('solicitudes.show', $f->solicitud) }}" class="font-mono text-xs text-indigo-600 hover:text-indigo-900">{{ $f->solicitud->folio }}</a>
                            </td>
                            <td class="whitespace-nowrap px-5 py-1.5">{{ $f->solicitud->fecha->format('d-m-Y') }}</td>
                            <td class="px-5 py-1.5">{{ $f->solicitud->departamento->nombre }}<div class="text-xs text-gray-500">{{ $f->solicitud->solicitante_nombre }}</div></td>
                            <td class="px-5 py-1.5"><x-estado-solicitud :estado="$f->estado" /></td>
                            <td class="px-5 py-1.5 text-right">{{ $n($f->pedido) }}</td>
                            <td class="px-5 py-1.5 text-right">{{ in_array($f->estado, ['pendiente', 'rechazada', 'cancelada'], true) ? '—' : $n($f->aprobado) }}</td>
                            <td class="px-5 py-1.5 text-right font-semibold">{{ $n($f->entregado) }}</td>
                            <td class="px-5 py-1.5 font-mono text-xs">{{ implode(', ', $f->actas) ?: '—' }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        @endif
    </div>
</section>
