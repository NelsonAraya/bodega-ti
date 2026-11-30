<?php

namespace App\Models;

use App\Support\Rut;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;

class Proveedor extends Model
{
    protected $table = 'proveedores';

    protected $fillable = ['rut', 'razon_social', 'contacto', 'telefono', 'email', 'direccion', 'activo'];

    protected $casts = ['activo' => 'boolean'];

    protected function rut(): Attribute
    {
        return Attribute::make(set: fn ($value) => Rut::limpiar($value));
    }

    public function getRutFormateadoAttribute(): ?string
    {
        return Rut::formatear($this->rut);
    }

    public function scopeActivos($query)
    {
        return $query->where('activo', true);
    }
}
