<?php

namespace App\Support;

/**
 * Utilidades para RUT chileno. Se guarda normalizado como "12345678-9".
 */
class Rut
{
    public static function limpiar(?string $rut): ?string
    {
        if ($rut === null || trim($rut) === '') {
            return null;
        }

        $rut = strtoupper(preg_replace('/[^0-9kK]/', '', $rut));

        if (strlen($rut) < 2) {
            return $rut;
        }

        return substr($rut, 0, -1).'-'.substr($rut, -1);
    }

    public static function esValido(?string $rut): bool
    {
        $rut = self::limpiar($rut);

        if (! $rut || ! preg_match('/^(\d{7,8})-([\dK])$/', $rut, $m)) {
            return false;
        }

        return self::digitoVerificador($m[1]) === $m[2];
    }

    public static function digitoVerificador(string $numero): string
    {
        $suma = 0;
        $factor = 2;

        for ($i = strlen($numero) - 1; $i >= 0; $i--) {
            $suma += (int) $numero[$i] * $factor;
            $factor = $factor === 7 ? 2 : $factor + 1;
        }

        $dv = 11 - ($suma % 11);

        return match ($dv) {
            11 => '0',
            10 => 'K',
            default => (string) $dv,
        };
    }

    /** "12345678-9" => "12.345.678-9" */
    public static function formatear(?string $rut): ?string
    {
        $rut = self::limpiar($rut);

        if (! $rut || ! str_contains($rut, '-')) {
            return $rut;
        }

        [$numero, $dv] = explode('-', $rut);

        return number_format((int) $numero, 0, ',', '.').'-'.$dv;
    }
}
