@php
    $n = fn ($v) => number_format((int) round($v), 0, ',', '.');
    $t = $informe->totales;
    $a = $informe->anterior;
    $st = $informe->stockTotales;
    $so = $informe->solicitudes;
    $dias = fn ($d) => $d === null ? '—' : number_format($d, 1, ',', '.').' días';
    $nombreMes = ucfirst($informe->mes->translatedFormat('F Y'));
    $comparar = function ($actual, $anterior) {
        if ($anterior <= 0) {
            return '—';
        }
        $pct = ($actual - $anterior) / $anterior * 100;

        return ($pct >= 0 ? '+' : '−').number_format(abs($pct), 1, ',', '.').'%';
    };
@endphp
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <title>Informe mensual de consumo {{ $nombreMes }}</title>
    @include('pdf._estilos')
    <style>
        .depto { page-break-inside: avoid; margin-bottom: 10px; }
        .depto-titulo { font-weight: bold; color: #1e3a8a; font-size: 10.5px; border-bottom: 1px solid #1e3a8a; padding: 3px 0; margin: 8px 0 4px; }
        .depto-titulo .meta { float: right; font-weight: normal; color: #4b5563; font-size: 9px; }
        .actas { font-size: 8.5px; color: #4b5563; margin-top: 3px; }
        .nota { font-size: 8.5px; color: #4b5563; margin-top: 8px; line-height: 1.4; }
        table.resumen td { padding: 3px 4px; }
        table.resumen td.k { width: 30%; }
        table.resumen td.v { text-align: right; font-weight: bold; }
        .bloque { page-break-inside: avoid; }
        .alerta { color: #b91c1c; font-weight: bold; }
        .aviso { color: #b45309; font-weight: bold; }
        table.firmas { margin-top: 100px; }
        table.firmas td { width: 50%; }
    </style>
</head>
<body>
    <div class="pie">
        {{ config('bodega.sigla') }} · Informe mensual de consumo · {{ $nombreMes }} · Generado el {{ now()->format('d-m-Y H:i') }}
    </div>

    @include('pdf._encabezado', [
        'titulo' => 'INFORME MENSUAL DE CONSUMO DE INSUMOS',
        'etiquetaFolio' => 'Período',
        'folio' => $nombreMes,
        'fecha' => now(),
    ])

    <p class="texto">
        La {{ config('bodega.unidad') }} de {{ config('bodega.sigla') }} informa los insumos de impresión entregados desde la
        bodega a los centros de costo durante el mes de <strong>{{ $informe->mes->translatedFormat('F \d\e Y') }}</strong>
        (del {{ $informe->inicio->format('d-m-Y') }} al {{ $informe->fin->format('d-m-Y') }}), según las actas de entrega emitidas, y el movimiento de stock de la bodega en el mismo período.
    </p>

    <div class="seccion">1. Resumen del mes</div>
    <table class="datos resumen">
        <tr>
            <td class="k">Actas de entrega vigentes:</td><td class="v">{{ $n($t->actas) }}</td>
            <td class="k">Mes anterior:</td><td class="v">{{ $n($a->actas) }} ({{ $comparar($t->actas, $a->actas) }})</td>
        </tr>
        <tr>
            <td class="k">Unidades entregadas:</td><td class="v">{{ $n($t->unidades) }}</td>
            <td class="k">Mes anterior:</td><td class="v">{{ $n($a->unidades) }} ({{ $comparar($t->unidades, $a->unidades) }})</td>
        </tr>
        <tr>
            <td class="k">Centros de costo atendidos:</td><td class="v">{{ $n($t->departamentos) }}</td>
            <td class="k">Productos distintos:</td><td class="v">{{ $n($t->productos) }}</td>
        </tr>
        @if ($t->devuelto_meses_anteriores > 0)
            <tr>
                <td class="k">Devuelto por anulación de actas de meses anteriores:</td><td class="v">−{{ $n($t->devuelto_meses_anteriores) }}</td>
                <td class="k">Consumo neto del mes:</td><td class="v">{{ $n($t->consumo_neto) }}</td>
            </tr>
        @endif
        <tr>
            <td class="k">Actas anuladas en el mes:</td><td class="v">{{ $n($informe->anuladas) }}</td>
            <td colspan="2" style="color: #6b7280; font-size: 8.5px;">Detalle en la sección 8.</td>
        </tr>
        <tr>
            <td class="k">Actas con solicitud / directas:</td><td class="v">{{ $n($t->actas_con_solicitud) }} / {{ $n($t->actas_directas) }}</td>
            <td class="k">Solicitudes recibidas en el mes:</td><td class="v">{{ $n($so->recibidas) }}</td>
        </tr>
        <tr>
            <td class="k">Stock al cierre del mes:</td><td class="v">{{ $n($st->cierre) }} unidades</td>
            <td class="k">Productos bajo mínimo / agotados:</td>
            <td class="v">{{ $n($st->bajo_minimo) }} / {{ $n($st->agotados) }}</td>
        </tr>
    </table>

    @if ($informe->departamentos->isEmpty())
        <div class="obs" style="margin-top: 12px;">No hubo entregas a centros de costo durante {{ $informe->mes->translatedFormat('F \d\e Y') }}.</div>
    @else
        <div class="seccion">2. Consumo por departamento</div>
        <table class="detalle">
            <thead>
                <tr>
                    <th>Departamento / centro de costo</th>
                    <th class="r" style="width: 40px;">Actas</th>
                    <th class="r" style="width: 60px;">Unidades</th>
                    <th class="r" style="width: 50px;">% total</th>
                </tr>
            </thead>
            <tbody>
                @foreach ($informe->porDepartamento as $grupo)
                    <tr style="background: #eef2ff;">
                        <td><strong>{{ $grupo->departamento?->nombre ?? 'Sin departamento asignado' }}</strong></td>
                        <td class="r"><strong>{{ $grupo->actas }}</strong></td>
                        <td class="r"><strong>{{ $n($grupo->unidades) }}</strong></td>
                        <td class="r"><strong>{{ $t->unidades ? number_format($grupo->unidades / $t->unidades * 100, 1, ',', '.') : 0 }}%</strong></td>
                    </tr>
                    @foreach ($grupo->centros as $c)
                        <tr>
                            <td style="padding-left: 16px;">{{ $c->departamento->nombre }}</td>
                            <td class="r">{{ $c->actas->count() }}</td>
                            <td class="r">{{ $n($c->unidades) }}</td>
                            <td class="r">{{ $t->unidades ? number_format($c->unidades / $t->unidades * 100, 1, ',', '.') : 0 }}%</td>
                        </tr>
                    @endforeach
                @endforeach
            </tbody>
            <tfoot>
                <tr>
                    <td class="r">TOTAL</td>
                    <td class="r">{{ $t->actas }}</td>
                    <td class="r">{{ $n($t->unidades) }}</td>
                    <td class="r">100%</td>
                </tr>
            </tfoot>
        </table>

        <div class="seccion">3. Consumo por centro de costo</div>
        <table class="detalle">
            <thead>
                <tr>
                    <th class="c" style="width: 22px;">N°</th>
                    <th>Centro de costo</th>
                    <th class="r" style="width: 40px;">Actas</th>
                    <th style="width: 190px;">N° de actas</th>
                    <th class="r" style="width: 60px;">Unidades</th>
                    <th class="r" style="width: 50px;">% total</th>
                </tr>
            </thead>
            <tbody>
                @foreach ($informe->departamentos as $i => $d)
                    <tr>
                        <td class="c">{{ $i + 1 }}</td>
                        <td>{{ $d->departamento->nombre }}</td>
                        <td class="r">{{ $d->actas->count() }}</td>
                        <td style="font-size: 8.5px;">{{ $d->actas->pluck('folio')->join(', ') }}</td>
                        <td class="r">{{ $n($d->unidades) }}</td>
                        <td class="r">{{ $t->unidades ? number_format($d->unidades / $t->unidades * 100, 1, ',', '.') : 0 }}%</td>
                    </tr>
                @endforeach
            </tbody>
            <tfoot>
                <tr>
                    <td colspan="2" class="r">TOTAL</td>
                    <td class="r">{{ $t->actas }}</td>
                    <td></td>
                    <td class="r">{{ $n($t->unidades) }}</td>
                    <td class="r">100%</td>
                </tr>
            </tfoot>
        </table>

        <div class="seccion">4. Insumos entregados a cada centro de costo</div>
        @foreach ($informe->departamentos as $d)
            <div class="depto">
                <div class="depto-titulo">
                    {{ $d->departamento->nombre }}
                    <span class="meta">{{ $d->actas->count() }} acta(s) · {{ $n($d->unidades) }} unidades</span>
                </div>
                <table class="detalle">
                    <thead>
                        <tr>
                            <th style="width: 80px;">Código</th>
                            <th>Descripción</th>
                            <th style="width: 60px;">Unidad</th>
                            <th class="r" style="width: 55px;">Cantidad</th>
                            <th style="width: 150px;">Entregado con acta(s)</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($d->productos as $p)
                            <tr>
                                <td>{{ $p->producto->codigo }}</td>
                                <td>{{ $p->producto->nombre }}</td>
                                <td>{{ $p->producto->unidad_medida }}</td>
                                <td class="r">{{ $n($p->cantidad) }}</td>
                                <td style="font-size: 8.5px;">{{ implode(', ', $p->folios) }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
                <div class="actas">
                    Actas: {{ $d->actas->map(fn ($s) => $s->folio.' ('.$s->fecha->format('d-m').', '.$s->recibido_por_nombre.')')->join('; ') }}
                </div>
            </div>
        @endforeach

        <div class="bloque">
        <div class="seccion">5. Total del mes por producto</div>
        <table class="detalle">
            <thead>
                <tr>
                    <th class="c" style="width: 22px;">N°</th>
                    <th style="width: 80px;">Código</th>
                    <th>Descripción</th>
                    <th style="width: 65px;">Unidad</th>
                    <th class="r" style="width: 60px;">Cantidad</th>
                </tr>
            </thead>
            <tbody>
                @foreach ($informe->productos as $i => $p)
                    <tr>
                        <td class="c">{{ $i + 1 }}</td>
                        <td>{{ $p->producto->codigo }}</td>
                        <td>{{ $p->producto->nombre }}</td>
                        <td>{{ $p->producto->unidad_medida }}</td>
                        <td class="r">{{ $n($p->cantidad) }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
        </div>
    @endif

    <div class="bloque">
        <div class="seccion">6. Solicitudes de insumos</div>
        <p class="nota" style="margin: 0 0 4px;">
            Solicitudes recibidas en el mes, con el estado que tenían al cierre del {{ $informe->fin->format('d-m-Y') }}.
        </p>
        <table class="datos resumen">
            <tr>
                <td class="k">Recibidas:</td><td class="v">{{ $n($so->recibidas) }}</td>
                <td class="k">Pedido / aprobado / entregado:</td><td class="v">{{ $n($so->pedido) }} / {{ $n($so->aprobado) }} / {{ $n($so->entregado) }}</td>
            </tr>
            <tr>
                <td class="k">Estado al cierre:</td>
                <td colspan="3">{{ collect($so->porEstado)->filter()->map(fn ($c, $e) => $c.' '.mb_strtolower(\App\Models\Solicitud::ESTADOS[$e]))->join(' · ') ?: '—' }}</td>
            </tr>
            <tr>
                <td class="k">Tiempo promedio de respuesta:</td><td class="v">{{ $dias($so->dias_respuesta) }}</td>
                <td class="k">Tiempo promedio de revisión:</td><td class="v">{{ $dias($so->dias_revision) }}</td>
            </tr>
            <tr>
                <td class="k">Sin revisar al cierre:</td><td class="v">{{ $n($so->pendientes_revision) }}</td>
                <td class="k">Aprobadas por entregar al cierre:</td><td class="v">{{ $n($so->por_entregar) }}</td>
            </tr>
        </table>
    </div>

    @if ($so->porCentro->isNotEmpty())
        <table class="detalle" style="margin-top: 6px;">
            <thead>
                <tr>
                    <th>Departamento / centro de costo</th>
                    <th class="r" style="width: 55px;">Solicitudes</th>
                    <th class="r" style="width: 50px;">Pedido</th>
                    <th class="r" style="width: 50px;">Aprobado</th>
                    <th class="r" style="width: 55px;">Entregado</th>
                </tr>
            </thead>
            <tbody>
                @foreach ($so->porCentro as $c)
                    <tr>
                        <td>{{ $c->centro->nombre }} <span style="color: #6b7280;">· {{ $c->centro->area?->nombre ?? 'sin departamento' }}</span></td>
                        <td class="r">{{ $c->solicitudes }}</td>
                        <td class="r">{{ $n($c->pedido) }}</td>
                        <td class="r">{{ $n($c->aprobado) }}</td>
                        <td class="r">{{ $n($c->entregado) }}</td>
                    </tr>
                @endforeach
            </tbody>
            <tfoot>
                <tr>
                    <td class="r">TOTAL</td>
                    <td class="r">{{ $so->recibidas }}</td>
                    <td class="r">{{ $n($so->pedido) }}</td>
                    <td class="r">{{ $n($so->aprobado) }}</td>
                    <td class="r">{{ $n($so->entregado) }}</td>
                </tr>
            </tfoot>
        </table>
    @endif

    @if ($so->pendientePorProducto->isNotEmpty())
        <div class="bloque">
            <p class="nota" style="margin: 8px 0 4px;"><strong>Aprobado y no entregado al cierre</strong> (incluye solicitudes de meses anteriores):</p>
            <table class="detalle">
                <thead>
                    <tr>
                        <th>Producto</th>
                        <th class="r" style="width: 60px;">Por entregar</th>
                        <th class="r" style="width: 60px;">Stock cierre</th>
                        <th style="width: 170px;">Solicitudes</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($so->pendientePorProducto as $p)
                        <tr>
                            <td>{{ $p->producto->nombre }}</td>
                            <td class="r">{{ $n($p->saldo) }}</td>
                            <td class="r">@if ($p->stock_cierre < $p->saldo)<span class="alerta">{{ $n($p->stock_cierre) }}</span>@else{{ $n($p->stock_cierre) }}@endif</td>
                            <td style="font-size: 8.5px;">{{ implode(', ', $p->solicitudes) }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @endif

    @if ($so->delMes->isNotEmpty())
        <table class="detalle" style="margin-top: 6px;">
            <thead>
                <tr>
                    <th style="width: 78px;">Solicitud</th>
                    <th style="width: 50px;">Fecha</th>
                    <th>Centro de costo / solicitante</th>
                    <th style="width: 75px;">Estado al cierre</th>
                    <th class="r" style="width: 38px;">Pedido</th>
                    <th class="r" style="width: 42px;">Aprob.</th>
                    <th class="r" style="width: 42px;">Entreg.</th>
                    <th style="width: 85px;">Actas</th>
                </tr>
            </thead>
            <tbody>
                @foreach ($so->delMes as $f)
                    <tr>
                        <td>{{ $f->solicitud->folio }}</td>
                        <td>{{ $f->solicitud->fecha->format('d-m') }}</td>
                        <td>{{ $f->solicitud->departamento->nombre }}<br><span style="color: #6b7280;">{{ $f->solicitud->solicitante_nombre }}</span></td>
                        <td>{{ \App\Models\Solicitud::ESTADOS[$f->estado] }}</td>
                        <td class="r">{{ $n($f->pedido) }}</td>
                        <td class="r">{{ in_array($f->estado, ['pendiente', 'rechazada', 'cancelada'], true) ? '—' : $n($f->aprobado) }}</td>
                        <td class="r">{{ $n($f->entregado) }}</td>
                        <td style="font-size: 8px;">{{ implode(', ', $f->actas) ?: '—' }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    @endif

    <div class="seccion">7. Movimiento de stock del mes</div>
    <p class="nota" style="margin: 0 0 4px;">
        Según el kardex de bodega: stock al inicio + ingresos − entregas = stock al cierre del {{ $informe->fin->format('d-m-Y') }}.
        Ingresos y entregas consideran las anulaciones realizadas en el mes.
    </p>
    <table class="detalle">
        <thead>
            <tr>
                <th style="width: 70px;">Código</th>
                <th>Descripción</th>
                <th style="width: 52px;">Unidad</th>
                <th class="r" style="width: 50px;">Stock inicio</th>
                <th class="r" style="width: 50px;">Ingresos</th>
                <th class="r" style="width: 50px;">Entregas</th>
                <th class="r" style="width: 50px;">Stock cierre</th>
                <th class="r" style="width: 44px;">Mínimo</th>
                <th style="width: 58px;">Estado</th>
            </tr>
        </thead>
        <tbody>
            @foreach ($informe->stock as $s)
                <tr>
                    <td>{{ $s->producto->codigo }}</td>
                    <td>{{ $s->producto->nombre }}</td>
                    <td>{{ $s->producto->unidad_medida }}</td>
                    <td class="r">{{ $n($s->inicial) }}</td>
                    <td class="r">{{ $s->ingresos ? $n($s->ingresos) : '' }}</td>
                    <td class="r">{{ $s->entregas ? $n($s->entregas) : '' }}</td>
                    <td class="r"><strong>{{ $n($s->cierre) }}</strong></td>
                    <td class="r">{{ $n($s->producto->stock_minimo) }}</td>
                    <td>
                        @if ($s->estado === 'agotado') <span class="alerta">Agotado</span>
                        @elseif ($s->estado === 'bajo_minimo') <span class="aviso">Bajo mínimo</span>
                        @else OK
                        @endif
                    </td>
                </tr>
            @endforeach
        </tbody>
        <tfoot>
            <tr>
                <td colspan="3" class="r">TOTAL</td>
                <td class="r">{{ $n($st->inicial) }}</td>
                <td class="r">{{ $n($st->ingresos) }}</td>
                <td class="r">{{ $n($st->entregas) }}</td>
                <td class="r">{{ $n($st->cierre) }}</td>
                <td colspan="2"></td>
            </tr>
        </tfoot>
    </table>

    <div class="bloque">
        <div class="seccion">8. Actas anuladas en el mes</div>
        @if ($informe->actasAnuladas->isEmpty())
            <div class="obs">No se anularon actas de entrega en el mes.</div>
        @else
            <p class="nota" style="margin: 0 0 4px;">
                Se informan para dejar constancia; el stock fue revertido al anularlas. Un acta de este mes anulada no suma en los totales;
                un acta de un mes anterior anulada en este mes se descuenta del consumo de este mes (su informe original no cambia).
            </p>
            <table class="detalle">
                <thead>
                    <tr>
                        <th style="width: 82px;">Acta</th>
                        <th style="width: 58px;">Fecha</th>
                        <th style="width: 110px;">Centro de costo / recibió</th>
                        <th>Insumos del acta</th>
                        <th style="width: 170px;">Anulación (fecha, responsable y motivo)</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($informe->actasAnuladas as $acta)
                        <tr style="vertical-align: top;">
                            <td style="white-space: nowrap;"><strong>{{ $acta->folio }}</strong><br><span style="color: #b91c1c; font-size: 8px;">ANULADA</span></td>
                            <td style="white-space: nowrap;">
                                {{ $acta->fecha->format('d-m-Y') }}
                                @if ($acta->de_mes_anterior)<br><span style="color: #b45309; font-size: 8px;">Mes anterior:<br>se descuenta</span>@endif
                            </td>
                            <td>{{ $acta->departamento->nombre }}<br><span style="color: #6b7280;">{{ $acta->recibido_por_nombre }}</span></td>
                            <td>
                                @foreach ($acta->detalles as $d)
                                    {{ $d->producto->nombre }} × {{ $n($d->cantidad) }}@if (! $loop->last)<br>@endif
                                @endforeach
                            </td>
                            <td style="font-size: 8.5px;">
                                {{ $acta->anulada_at?->format('d-m-Y H:i') }} · {{ $acta->anuladaPor?->name ?? '—' }}<br>
                                Motivo: {{ $acta->motivo_anulacion }}
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        @endif
    </div>

    @php($eq = $informe->equipos)
    @if ($eq->hay)
        <div class="seccion">9. Equipos y otros artículos</div>
        <p class="nota" style="margin: 0 0 4px;">
            Artículos de tipos que no cuentan como insumo (computadores, impresoras, celulares, etc.). Se informan aparte y no se suman al consumo de las secciones anteriores.
        </p>
        @if ($eq->porTipo->isNotEmpty())
            <table class="detalle" style="width: 60%; margin-bottom: 6px;">
                <thead>
                    <tr><th>Tipo</th><th class="r" style="width: 70px;">Artículos</th><th class="r" style="width: 60px;">Unidades</th></tr>
                </thead>
                <tbody>
                    @foreach ($eq->porTipo as $g)
                        <tr><td>{{ $g->tipo }}</td><td class="r">{{ $g->productos }}</td><td class="r">{{ $n($g->unidades) }}</td></tr>
                    @endforeach
                </tbody>
            </table>
        @endif
        @if ($eq->centros->isEmpty())
            <div class="obs">No se entregaron equipos ni otros artículos durante el mes.</div>
        @else
            <table class="detalle">
                <thead>
                    <tr>
                        <th>Centro de costo / artículo</th>
                        <th style="width: 60px;">Unidad</th>
                        <th class="r" style="width: 55px;">Cantidad</th>
                        <th style="width: 150px;">Entregado con acta(s)</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($eq->centros as $c)
                        <tr style="background: #eef2ff;">
                            <td colspan="2"><strong>{{ $c->departamento->nombre }}</strong> <span style="color: #6b7280;">· {{ $c->departamento->area?->nombre ?? 'sin departamento' }}</span></td>
                            <td class="r"><strong>{{ $n($c->unidades) }}</strong></td>
                            <td></td>
                        </tr>
                        @foreach ($c->productos as $p)
                            <tr>
                                <td style="padding-left: 16px;">{{ $p->producto->nombre }} <span style="color: #6b7280; font-size: 8px;">· {{ $p->producto->categoria?->tipoCategoria?->nombre }}</span></td>
                                <td>{{ $p->producto->unidad_medida }}</td>
                                <td class="r">{{ $n($p->cantidad) }}</td>
                                <td style="font-size: 8.5px;">{{ implode(', ', $p->folios) }}</td>
                            </tr>
                        @endforeach
                    @endforeach
                </tbody>
                <tfoot>
                    <tr>
                        <td colspan="2" class="r">TOTAL ({{ $eq->totales->actas }} acta(s))</td>
                        <td class="r">{{ $n($eq->totales->unidades) }}</td>
                        <td></td>
                    </tr>
                </tfoot>
            </table>
        @endif

        @if ($eq->stock->isNotEmpty())
            <div class="bloque">
                <p class="nota" style="margin: 8px 0 4px;"><strong>Movimiento de stock de equipos y otros artículos</strong> (según kardex):</p>
                <table class="detalle">
                    <thead>
                        <tr>
                            <th style="width: 70px;">Código</th>
                            <th>Descripción</th>
                            <th style="width: 52px;">Unidad</th>
                            <th class="r" style="width: 50px;">Stock inicio</th>
                            <th class="r" style="width: 50px;">Ingresos</th>
                            <th class="r" style="width: 50px;">Entregas</th>
                            <th class="r" style="width: 50px;">Stock cierre</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($eq->stock as $s)
                            <tr>
                                <td>{{ $s->producto->codigo }}</td>
                                <td>{{ $s->producto->nombre }}</td>
                                <td>{{ $s->producto->unidad_medida }}</td>
                                <td class="r">{{ $n($s->inicial) }}</td>
                                <td class="r">{{ $s->ingresos ? $n($s->ingresos) : '' }}</td>
                                <td class="r">{{ $s->entregas ? $n($s->entregas) : '' }}</td>
                                <td class="r"><strong>{{ $n($s->cierre) }}</strong></td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    @endif

    <div class="nota">
        Notas: las entregas del mes consideran las actas emitidas en el mes que no estaban anuladas al cierre del mes;
        las anulaciones se informan en el mes en que se realizan (sección 8). En los folios de actas, la solicitud que
        despachó cada acta aparece entre paréntesis. Las fechas de las actas las registra el sistema
        automáticamente, por lo que este informe no cambia al generarlo nuevamente. El stock mínimo corresponde a la
        configuración vigente. Las unidades suman insumos de distinto tipo (resmas, cartuchos, etc.).
        El consumo y el stock (secciones 1 a 5 y 7) consideran solo insumos; los equipos y otros artículos se informan en la sección 9.
    </div>

    {{-- Firma única, centrada en la página --}}
    <table class="firmas" style="width: 50%; margin-left: auto; margin-right: auto;">
        <tr>
            <td style="width: 100%;">
                <div class="linea">
                    <div class="rol">Elaborado por</div>
                    {{ $usuario->name }}<br>
                    @if ($usuario->rut_formateado) RUT: {{ $usuario->rut_formateado }}<br> @endif
                    {{ $usuario->cargo ?: config('bodega.unidad') }}
                </div>
            </td>
        </tr>
    </table>
</body>
</html>
