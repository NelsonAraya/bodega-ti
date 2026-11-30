<?php

namespace App\Http\Controllers\Concerns;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\QueryException;
use Illuminate\Http\RedirectResponse;

trait EliminaConSeguridad
{
    /**
     * Elimina el registro; si tiene datos asociados no se borra y se sugiere desactivarlo.
     */
    protected function eliminar(Model $modelo, string $ruta, string $nombre): RedirectResponse
    {
        try {
            $modelo->delete();
        } catch (QueryException) {
            return back()->with('error', "No se puede eliminar {$nombre} porque tiene registros asociados. Puede desactivarlo en su lugar.");
        }

        return redirect()->route($ruta)->with('success', 'Registro eliminado correctamente.');
    }
}
