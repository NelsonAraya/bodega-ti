<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class EntradaDetalle extends Model
{
    protected $table = 'entrada_detalles';

    protected $fillable = ['entrada_id', 'producto_id', 'cantidad', 'precio_unitario'];

    protected $casts = [
        'cantidad' => 'integer',
        'precio_unitario' => 'decimal:2',
    ];

    public function entrada(): BelongsTo
    {
        return $this->belongsTo(Entrada::class);
    }

    public function producto(): BelongsTo
    {
        return $this->belongsTo(Producto::class);
    }

    public function getSubtotalAttribute(): ?float
    {
        return $this->precio_unitario === null ? null : $this->cantidad * (float) $this->precio_unitario;
    }
}
