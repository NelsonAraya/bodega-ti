<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;

abstract class Controller
{
    /** La pantalla se pidió como planilla Excel (?formato=excel), con los mismos filtros. */
    protected function pideExcel(Request $request): bool
    {
        return $request->query('formato') === 'excel';
    }
}
