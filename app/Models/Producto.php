<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Producto extends Model
{
    public const UNIDADES = ['Unidad', 'Resma', 'Caja', 'Paquete', 'Cartucho', 'Botella'];

    protected $table = 'productos';

    /** stock_actual NO es asignable: solo cambia con entradas, salidas y ajustes. */
    protected $fillable = [
        'codigo', 'nombre', 'categoria_id', 'unidad_medida',
        'marca', 'modelo', 'color', 'impresora_compatible',
        'stock_minimo', 'precio_referencia', 'descripcion', 'activo',
    ];

    protected $casts = [
        'activo' => 'boolean',
        'stock_actual' => 'integer',
        'stock_minimo' => 'integer',
        'precio_referencia' => 'decimal:2',
    ];

    protected static function booted(): void
    {
        // Si no se indica código, se genera uno automático: PROD-0001
        static::created(function (Producto $producto) {
            if (blank($producto->codigo)) {
                $producto->codigo = 'PROD-'.str_pad($producto->id, 4, '0', STR_PAD_LEFT);
                $producto->saveQuietly();
            }
        });
    }

    public function categoria(): BelongsTo
    {
        return $this->belongsTo(Categoria::class);
    }

    /** Kardex del producto. */
    public function movimientos(): HasMany
    {
        return $this->hasMany(Movimiento::class);
    }

    /**
     * En alerta: stock igual o menor al mínimo. Un producto con mínimo 0 no genera alerta
     * (significa que no se definió un mínimo).
     */
    public function getBajoStockAttribute(): bool
    {
        return $this->stock_minimo > 0 && $this->stock_actual <= $this->stock_minimo;
    }

    public function getAgotadoAttribute(): bool
    {
        return $this->stock_actual <= 0;
    }

    /** Unidades que faltan para volver al stock mínimo. */
    public function getFaltanteAttribute(): int
    {
        return max(0, $this->stock_minimo - $this->stock_actual);
    }

    /** Productos activos con stock igual o menor a su mínimo (Paso 7). */
    public function scopeEnAlerta($query)
    {
        return $query->activos()
            ->where('stock_minimo', '>', 0)
            ->whereColumn('stock_actual', '<=', 'stock_minimo');
    }

    public function scopeActivos($query)
    {
        return $query->where('activo', true);
    }
}
