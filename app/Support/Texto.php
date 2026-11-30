<?php

namespace App\Support;

/** Normalización de textos escritos por el usuario (nombres y siglas). */
class Texto
{
    /** Palabras que van en minúscula dentro de un nombre (salvo al inicio). */
    private const MENORES = ['de', 'del', 'la', 'las', 'el', 'los', 'y', 'e', 'o', 'u', 'a', 'al', 'en', 'para', 'por', 'con'];

    /** Quita espacios de más. */
    public static function limpiar(?string $texto): string
    {
        return trim(preg_replace('/\s+/u', ' ', (string) $texto));
    }

    /** Sigla en mayúsculas y sin espacios de más: "rrhh" → "RRHH". */
    public static function sigla(?string $texto): ?string
    {
        $texto = mb_strtoupper(self::limpiar($texto), 'UTF-8');

        return $texto === '' ? null : $texto;
    }

    /**
     * Nombre con la primera letra de cada palabra en mayúscula: "recursos humanos" → "Recursos Humanos",
     * "área de salud" → "Área de Salud". Las siglas escritas en mayúscula se respetan ("CESFAM norte" →
     * "CESFAM Norte"), salvo que todo el nombre venga en mayúsculas.
     */
    public static function nombrePropio(?string $texto, bool $respetarSiglas = true): string
    {
        $texto = self::limpiar($texto);
        $todoMayuscula = ! $respetarSiglas || $texto === mb_strtoupper($texto, 'UTF-8');

        $palabras = explode(' ', $texto);
        foreach ($palabras as $i => $palabra) {
            $esMenor = $i > 0 && in_array(mb_strtolower($palabra, 'UTF-8'), self::MENORES, true);
            $esSigla = ! $todoMayuscula && ! $esMenor && mb_strlen($palabra) > 1 && $palabra === mb_strtoupper($palabra, 'UTF-8')
                && preg_match('/\p{L}/u', $palabra);
            if ($esSigla) {
                continue;
            }
            $minuscula = mb_strtolower($palabra, 'UTF-8');
            $palabras[$i] = $i > 0 && in_array($minuscula, self::MENORES, true)
                ? $minuscula
                // Primera letra en mayúscula también después de guion o paréntesis: "liceo a-1" → "Liceo A-1"
                : preg_replace_callback('/(^|[-(\/\'’])(\p{L})/u', fn ($m) => $m[1].mb_strtoupper($m[2], 'UTF-8'), $minuscula);
        }

        return implode(' ', $palabras);
    }

    /** Nombre de persona: "juan PÉREZ de la fuente" → "Juan Pérez de la Fuente" (sin excepción de siglas). */
    public static function nombrePersona(?string $texto): string
    {
        return self::nombrePropio($texto, respetarSiglas: false);
    }
}
