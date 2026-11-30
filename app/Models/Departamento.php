<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Departamento extends Model
{
    protected $table = 'departamentos';

    protected $fillable = ['nombre', 'sigla', 'area_id', 'responsable', 'telefono', 'email', 'direccion', 'activo'];

    protected $casts = ['activo' => 'boolean'];

    /** El área se muestra en casi todas las pantallas y actas: se carga siempre. */
    protected $with = ['area'];

    public function area(): BelongsTo
    {
        return $this->belongsTo(Area::class);
    }

    public function receptores(): HasMany
    {
        return $this->hasMany(Receptor::class);
    }

    public function salidas(): HasMany
    {
        return $this->hasMany(Salida::class);
    }

    /** Movimientos de kardex asociados al departamento (salidas y sus anulaciones). */
    public function movimientos(): HasMany
    {
        return $this->hasMany(Movimiento::class);
    }

    public function scopeActivos($query)
    {
        return $query->where('activo', true);
    }
}
