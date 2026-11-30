<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Área a la que pertenecen los departamentos (Administración Central, Educación, Salud, etc.). */
class Area extends Model
{
    protected $table = 'areas';

    protected $fillable = ['nombre', 'descripcion', 'activo'];

    protected $casts = ['activo' => 'boolean'];

    public function departamentos(): HasMany
    {
        return $this->hasMany(Departamento::class);
    }

    public function scopeActivas($query)
    {
        return $query->where('activo', true);
    }
}
