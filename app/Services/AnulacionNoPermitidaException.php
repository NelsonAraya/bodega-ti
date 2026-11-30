<?php

namespace App\Services;

use RuntimeException;

/**
 * El acta no se puede anular (ya estaba anulada o revertirla dejaría stock negativo).
 * No se guarda ningún cambio.
 */
class AnulacionNoPermitidaException extends RuntimeException
{
}
