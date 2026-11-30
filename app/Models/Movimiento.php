<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;

/**
 * Registro de kardex. Se crea solo desde InventarioService; nunca se edita.
 */
class Movimiento extends Model
{
    public const TIPOS = [
        'entrada' => 'Entrada',
        'salida' => 'Salida',
        'anulacion' => 'Anulación',
        'ajuste' => 'Ajuste',
    ];

    protected $table = 'movimientos';

    protected $fillable = [
        'producto_id', 'tipo', 'cantidad', 'stock_anterior', 'stock_posterior', 'fecha',
        'documento_type', 'documento_id', 'departamento_id', 'user_id', 'observacion',
    ];

    protected $casts = [
        'fecha' => 'datetime',
        'cantidad' => 'integer',
        'stock_anterior' => 'integer',
        'stock_posterior' => 'integer',
    ];

    public function getTipoTextoAttribute(): string
    {
        return self::TIPOS[$this->tipo] ?? $this->tipo;
    }

    /**
     * Valores de las columnas [Ingreso, Egreso] del kardex de producto.
     * Entrada → ingreso; salida → egreso. Una anulación no es un ingreso/egreso nuevo: va en la columna del
     * movimiento que anula, en negativo (anular una salida de 50 → egreso −50; anular una entrada de 100 → ingreso −100).
     *
     * @return array{0: ?int, 1: ?int}
     */
    public function columnasKardex(): array
    {
        return match (true) {
            $this->tipo === 'entrada' => [$this->cantidad, null],
            $this->tipo === 'salida' => [null, -$this->cantidad],
            $this->cantidad < 0 => [$this->cantidad, null],   // anulación de una entrada
            default => [null, -$this->cantidad],             // anulación de una salida
        };
    }

    /** Ruta al detalle del acta que originó el movimiento. */
    public function getUrlDocumentoAttribute(): ?string
    {
        return match (true) {
            $this->documento instanceof Entrada => route('entradas.show', $this->documento),
            $this->documento instanceof Salida => route('salidas.show', $this->documento),
            default => null,
        };
    }

    public function producto(): BelongsTo
    {
        return $this->belongsTo(Producto::class);
    }

    public function documento(): MorphTo
    {
        return $this->morphTo();
    }

    public function departamento(): BelongsTo
    {
        return $this->belongsTo(Departamento::class);
    }

    public function usuario(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    /** Folio de la solicitud (SO) que despachó el acta de entrega de este movimiento, si la hay. */
    public function getFolioSolicitudAttribute(): ?string
    {
        return $this->documento instanceof Salida ? $this->documento->solicitud?->folio : null;
    }
}
