<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Tipo de categoría (Insumos, Computadores, Telefonía…). Si `cuenta_como_insumo`, sus productos suman en el consumo
 * de insumos (informe mensual, reportes e Inicio); si no, se informan aparte, agrupados por tipo.
 */
class TipoCategoria extends Model
{
    protected $table = 'tipos_categoria';

    protected $fillable = ['nombre', 'cuenta_como_insumo', 'descripcion', 'activo'];

    protected $casts = ['cuenta_como_insumo' => 'boolean', 'activo' => 'boolean'];

    /** Filtros generales de los reportes; además se puede filtrar por un tipo puntual (su id). */
    public const FILTROS = [
        'insumo' => 'Insumos (consumo)',
        'otros' => 'Todo lo que no es insumo',
        'todos' => 'Todos',
    ];

    public function categorias(): HasMany
    {
        return $this->hasMany(Categoria::class);
    }

    public function scopeActivos($query)
    {
        return $query->where('activo', true);
    }

    /** Si alguna categoría del tipo tiene productos con movimientos (cambiarlo alteraría informes ya emitidos). */
    public function tieneMovimientos(): bool
    {
        return Movimiento::whereIn('producto_id',
            Producto::whereIn('categoria_id', $this->categorias()->select('id'))->select('id'))->exists();
    }

    /** ¿El filtro es válido? 'insumo' | 'otros' | 'todos' | id de un tipo existente. */
    public static function filtroValido(mixed $filtro): bool
    {
        return is_string($filtro) && (array_key_exists($filtro, self::FILTROS)
            || (ctype_digit($filtro) && self::whereKey((int) $filtro)->exists()));
    }

    /**
     * Subconsulta con los id de categorías que cumplen el filtro, o null si no filtra ('todos' / vacío).
     * Una categoría sin tipo cuenta como insumo.
     */
    public static function categoriasDelFiltro(?string $filtro): ?Builder
    {
        $categorias = DB::table('categorias')->select('categorias.id');

        return match (true) {
            $filtro === 'insumo' => $categorias->where(fn ($q) => $q->whereNull('tipo_categoria_id')
                ->orWhereIn('tipo_categoria_id', DB::table('tipos_categoria')->where('cuenta_como_insumo', true)->select('id'))),
            $filtro === 'otros' => $categorias->whereIn('tipo_categoria_id',
                DB::table('tipos_categoria')->where('cuenta_como_insumo', false)->select('id')),
            $filtro !== null && ctype_digit($filtro) => $categorias->where('tipo_categoria_id', (int) $filtro),
            default => null,
        };
    }

    /** Texto del filtro para encabezados de Excel. */
    public static function textoFiltro(?string $filtro): ?string
    {
        return match (true) {
            $filtro === null, $filtro === 'todos' => null,
            isset(self::FILTROS[$filtro]) => self::FILTROS[$filtro],
            default => self::find((int) $filtro)?->nombre,
        };
    }
}
