<?php

namespace App\Models;

use App\Support\Rut;
use App\Support\Texto;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Persona de un departamento que recibe insumos y firma el acta de entrega.
 */
class Receptor extends Model
{
    protected $table = 'receptores';

    protected $fillable = ['rut', 'nombre', 'cargo', 'departamento_id', 'email', 'telefono', 'activo'];

    protected $casts = ['activo' => 'boolean'];

    protected function rut(): Attribute
    {
        return Attribute::make(set: fn ($value) => Rut::limpiar($value));
    }

    /** Nombre siempre con mayúscula inicial: "juan PÉREZ" → "Juan Pérez" (también al crearlo desde una salida). */
    protected function nombre(): Attribute
    {
        return Attribute::make(set: fn ($value) => Texto::nombrePersona($value));
    }

    public function getRutFormateadoAttribute(): ?string
    {
        return Rut::formatear($this->rut);
    }

    public function departamento(): BelongsTo
    {
        return $this->belongsTo(Departamento::class);
    }

    public function scopeActivos($query)
    {
        return $query->where('activo', true);
    }
}
