<?php

namespace App\Models;

use App\Support\Rut;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphMany;

/**
 * Entrega de insumos a un departamento. Cada salida genera un Acta de Entrega (AE-AAAA-NNNN).
 * Un acta emitida no se edita: los errores se corrigen anulándola (Paso 5).
 */
class Salida extends Model
{
    public const PREFIJO = 'AE';

    public const ESTADOS = Entrada::ESTADOS;

    protected $table = 'salidas';

    protected $fillable = [
        'anio', 'numero', 'folio', 'fecha', 'departamento_id', 'solicitud_id', 'receptor_id',
        'recibido_por_nombre', 'recibido_por_rut', 'recibido_por_cargo',
        'user_id', 'numero_solicitud', 'motivo', 'observaciones',
    ];

    protected $casts = [
        'fecha' => 'datetime',
        'anulada_at' => 'datetime',
    ];

    protected function recibidoPorRut(): Attribute
    {
        return Attribute::make(set: fn ($value) => Rut::limpiar($value));
    }

    public function detalles(): HasMany
    {
        return $this->hasMany(SalidaDetalle::class);
    }

    public function departamento(): BelongsTo
    {
        return $this->belongsTo(Departamento::class);
    }

    /** Solicitud que despacha esta acta (null si fue una entrega directa). */
    public function solicitud(): BelongsTo
    {
        return $this->belongsTo(Solicitud::class);
    }

    public function receptor(): BelongsTo
    {
        return $this->belongsTo(Receptor::class);
    }

    /** Usuario de bodega que entrega. */
    public function usuario(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    /** Usuario que anuló el acta. */
    public function anuladaPor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'anulada_por');
    }

    public function estaAnulada(): bool
    {
        return $this->estado === 'anulada';
    }

    /** El acta es de un mes anterior al actual (ya informado): solo un administrador puede anularla. */
    public function esDeMesAnterior(): bool
    {
        return $this->fecha->lt(now()->startOfMonth());
    }

    public function movimientos(): MorphMany
    {
        return $this->morphMany(Movimiento::class, 'documento');
    }

    public function getEstadoTextoAttribute(): string
    {
        return self::ESTADOS[$this->estado] ?? $this->estado;
    }

    public function getTotalUnidadesAttribute(): int
    {
        return (int) $this->detalles->sum('cantidad');
    }

    public function getMontoTotalAttribute(): ?float
    {
        $conPrecio = $this->detalles->whereNotNull('precio_unitario');

        return $conPrecio->isEmpty() ? null : (float) $conPrecio->sum(fn ($d) => $d->cantidad * $d->precio_unitario);
    }
}
