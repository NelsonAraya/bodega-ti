<?php

namespace App\Models;

use App\Support\Rut;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Solicitud de insumos de un centro de costo (acta de pedido SO-AAAA-NNNN).
 * No mueve stock: el stock solo cambia con el acta de entrega.
 */
class Solicitud extends Model
{
    public const PREFIJO = 'SO';

    public const ESTADOS = [
        'pendiente' => 'Pendiente',
        'aprobada' => 'Aprobada · por entregar',
        'parcial' => 'Entregada parcial',
        'entregada' => 'Entregada',
        'cerrada' => 'Cerrada con saldo',
        'rechazada' => 'Rechazada',
        'cancelada' => 'Cancelada',
    ];

    /** Estados en que la bodega todavía debe entregar algo. */
    public const POR_ENTREGAR = ['aprobada', 'parcial'];

    /** Cómo llegó el pedido. "sistema" = lo ingresó el propio solicitante. */
    public const MEDIOS = [
        'sistema' => 'Sistema (solicitante)',
        'telefono' => 'Teléfono',
        'correo' => 'Correo',
        'presencial' => 'Presencial',
        'memo' => 'Memo / oficio',
    ];

    protected $table = 'solicitudes';

    protected $fillable = [
        'anio', 'numero', 'folio', 'fecha', 'departamento_id', 'user_id',
        'solicitante_nombre', 'solicitante_rut', 'solicitante_cargo', 'medio', 'comentario',
    ];

    protected $casts = [
        'fecha' => 'datetime',
        'revisada_at' => 'datetime',
        'cancelada_at' => 'datetime',
        'saldo_cerrado_at' => 'datetime',
    ];

    protected function solicitanteRut(): Attribute
    {
        return Attribute::make(set: fn ($value) => Rut::limpiar($value));
    }

    public function detalles(): HasMany
    {
        return $this->hasMany(SolicitudDetalle::class);
    }

    public function departamento(): BelongsTo
    {
        return $this->belongsTo(Departamento::class);
    }

    /** Usuario que registró la solicitud en el sistema. */
    public function usuario(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    /** Actas de entrega con que se despachó (incluye las anuladas, que no cuentan como entregado). */
    public function salidas(): HasMany
    {
        return $this->hasMany(Salida::class)->orderBy('fecha')->orderBy('id');
    }

    public function saldoCerradoPor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'saldo_cerrado_por');
    }

    public function revisadaPor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'revisada_por');
    }

    public function estaPendiente(): bool
    {
        return $this->estado === 'pendiente';
    }

    public function porEntregar(): bool
    {
        return in_array($this->estado, self::POR_ENTREGAR, true);
    }

    /** Fue aprobada (aunque después se haya entregado o cerrado el saldo). */
    public function fueAprobada(): bool
    {
        return in_array($this->estado, ['aprobada', 'parcial', 'entregada', 'cerrada'], true);
    }

    /** La registró la bodega a nombre de otra persona (teléfono, correo, etc.). */
    public function registradaPorBodega(): bool
    {
        return $this->medio !== 'sistema';
    }

    public function getEstadoTextoAttribute(): string
    {
        return self::ESTADOS[$this->estado] ?? $this->estado;
    }

    public function getMedioTextoAttribute(): string
    {
        return self::MEDIOS[$this->medio] ?? $this->medio;
    }

    public function getTotalSolicitadoAttribute(): int
    {
        return (int) $this->detalles->sum('cantidad_solicitada');
    }

    public function getTotalAprobadoAttribute(): ?int
    {
        return $this->detalles->whereNotNull('cantidad_aprobada')->isEmpty()
            ? null : (int) $this->detalles->sum('cantidad_aprobada');
    }

    public function getTotalEntregadoAttribute(): int
    {
        return (int) $this->detalles->sum('cantidad_entregada');
    }

    public function getTotalSaldoAttribute(): int
    {
        return (int) $this->detalles->sum(fn ($d) => $d->saldo);
    }

    public function scopeAprobadasPorEntregar($query)
    {
        return $query->whereIn('estado', self::POR_ENTREGAR);
    }

    /** Solicitudes por entregar que todavía esperan alguno de estos productos (saldo > 0). */
    public function scopeEsperando($query, array $productoIds)
    {
        return $query->aprobadasPorEntregar()->whereHas('detalles', fn ($d) => $d->whereIn('producto_id', $productoIds)
            ->whereColumn('cantidad_entregada', '<', 'cantidad_aprobada'));
    }

    /** Solicitudes que el usuario puede ver: el solicitante solo las suyas; el resto, todas. */
    public function scopeVisiblesPara($query, User $usuario)
    {
        return $usuario->esSolicitante() ? $query->where('user_id', $usuario->id) : $query;
    }
}
