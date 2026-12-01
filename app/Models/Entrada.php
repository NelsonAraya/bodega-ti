<?php

namespace App\Models;

use App\Models\Concerns\TieneFirmaBodega;
use App\Support\Rut;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphMany;

/**
 * Ingreso de insumos a bodega. Cada entrada genera un Acta de Recepción (AR-AAAA-NNNN).
 * Un acta emitida no se edita: los errores se corrigen anulándola (Paso 5).
 */
class Entrada extends Model
{
    use TieneFirmaBodega;

    public const PREFIJO = 'AR';

    public const ESTADOS = [
        'pendiente_firma' => 'Pendiente de firma',
        'firmada' => 'Firmada',
        'anulada' => 'Anulada',
    ];

    protected $table = 'entradas';

    protected $fillable = [
        'anio', 'numero', 'folio', 'fecha', 'proveedor_id', 'tipo_documento', 'numero_documento',
        'entregado_por_nombre', 'entregado_por_rut', 'entregado_por_cargo', 'user_id', 'observaciones',
    ];

    protected $casts = [
        'fecha' => 'datetime',
        'anulada_at' => 'datetime',
    ];

    protected function entregadoPorRut(): Attribute
    {
        return Attribute::make(set: fn ($value) => Rut::limpiar($value));
    }

    public function detalles(): HasMany
    {
        return $this->hasMany(EntradaDetalle::class);
    }

    public function proveedor(): BelongsTo
    {
        return $this->belongsTo(Proveedor::class);
    }

    /** Usuario de bodega que recibe. */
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
