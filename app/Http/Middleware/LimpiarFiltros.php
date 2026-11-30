<?php

namespace App\Http\Middleware;

use Closure;
use DateTime;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Seguridad (2026-11-30): en las pantallas de consulta (GET) descarta los parámetros de la URL manipulados,
 * para que no provoquen errores 500:
 * - valores enviados como lista (?q[x]=y): ningún filtro del sistema usa listas;
 * - fechas mal escritas en desde/hasta (AAAA-MM-DD).
 * El filtro descartado simplemente no se aplica, como si no se hubiera enviado.
 */
class LimpiarFiltros
{
    // "mes" no va aquí: el informe mensual lo valida y muestra un mensaje al usuario
    private const FECHAS = ['desde' => 'Y-m-d', 'hasta' => 'Y-m-d'];

    public function handle(Request $request, Closure $next): Response
    {
        if ($request->isMethod('GET') || $request->isMethod('HEAD')) {
            foreach ($request->query->all() as $clave => $valor) {
                if (is_array($valor) || (isset(self::FECHAS[$clave]) && $valor !== '' && $valor !== null
                    && ! $this->fechaValida((string) $valor, self::FECHAS[$clave]))) {
                    $request->query->remove($clave);
                }
            }
        }

        return $next($request);
    }

    private function fechaValida(string $valor, string $formato): bool
    {
        $fecha = DateTime::createFromFormat('!'.$formato, $valor);

        return $fecha !== false && $fecha->format($formato) === $valor && (int) $fecha->format('Y') >= 2000;
    }
}
