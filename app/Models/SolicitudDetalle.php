<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SolicitudDetalle extends Model
{
    protected $table = 'solicitud_detalles';

    protected $fillable = ['producto_id', 'cantidad_solicitada', 'cantidad_aprobada', 'cantidad_entregada'];

    protected $casts = [
        'cantidad_solicitada' => 'integer',
        'cantidad_aprobada' => 'integer',
        'cantidad_entregada' => 'integer',
    ];

    /** Lo aprobado que falta entregar (0 si no se aprobó). */
    public function getSaldoAttribute(): int
    {
        return max(0, (int) $this->cantidad_aprobada - (int) $this->cantidad_entregada);
    }

    public function solicitud(): BelongsTo
    {
        return $this->belongsTo(Solicitud::class);
    }

    public function producto(): BelongsTo
    {
        return $this->belongsTo(Producto::class);
    }
}
