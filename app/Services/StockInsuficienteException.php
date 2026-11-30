<?php

namespace App\Services;

use App\Models\Producto;
use RuntimeException;

class StockInsuficienteException extends RuntimeException
{
    public function __construct(public readonly Producto $producto, public readonly int $solicitado)
    {
        parent::__construct(sprintf(
            'Stock insuficiente para "%s": solicitado %d, disponible %d.',
            $producto->nombre,
            $solicitado,
            $producto->stock_actual,
        ));
    }
}
