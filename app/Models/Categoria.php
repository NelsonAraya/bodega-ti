<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Categoria extends Model
{
    protected $table = 'categorias';

    protected $fillable = ['nombre', 'tipo_categoria_id', 'descripcion', 'activo'];

    protected $casts = ['activo' => 'boolean'];

    /** El tipo se usa en reportes e informes para separar insumos de equipos: siempre cargado. */
    protected $with = ['tipoCategoria'];

    public function tipoCategoria(): BelongsTo
    {
        return $this->belongsTo(TipoCategoria::class);
    }

    public function productos(): HasMany
    {
        return $this->hasMany(Producto::class);
    }

    public function scopeActivos($query)
    {
        return $query->where('activo', true);
    }

    /** Sus productos suman en el consumo de insumos (sin tipo asignado cuenta como insumo). */
    public function esInsumo(): bool
    {
        return $this->tipoCategoria?->cuenta_como_insumo ?? true;
    }

    /** Si algún producto de la categoría tiene movimientos, cambiar el tipo alteraría informes ya emitidos. */
    public function tieneMovimientos(): bool
    {
        return Movimiento::whereIn('producto_id', $this->productos()->select('id'))->exists();
    }
}
