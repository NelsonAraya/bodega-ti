<?php

namespace App\Support;

use Illuminate\Http\UploadedFile;
use Illuminate\Validation\ValidationException;

/**
 * Imágenes de firma (dibujada en pantalla o subida como imagen).
 * Se validan y se vuelven a generar como PNG con GD: así se guarda solo la imagen,
 * sin nada extra que pudiera venir escondido en el archivo.
 */
class ImagenFirma
{
    /** Firma dibujada en un recuadro (canvas) y enviada como "data:image/png;base64,...". */
    public static function desdeDataUri(string $dataUri, string $campo = 'firma'): string
    {
        $prefijo = 'data:image/png;base64,';
        $binario = str_starts_with($dataUri, $prefijo) ? base64_decode(substr($dataUri, strlen($prefijo)), true) : false;
        $info = $binario ? @getimagesizefromstring($binario) : false;

        if (! $info || $info[2] !== IMAGETYPE_PNG || $info[0] > 2400 || $info[1] > 1200 || $info[0] < 50 || $info[1] < 30) {
            throw self::error($campo);
        }

        return self::regenerar($binario, $campo);
    }

    /** Imagen de la firma escaneada o fotografiada (JPG o PNG). Se achica a un tamaño razonable. */
    public static function desdeArchivo(UploadedFile $archivo, string $campo = 'imagen'): string
    {
        return self::regenerar((string) file_get_contents($archivo->getRealPath()), $campo, 1200, 500);
    }

    private static function regenerar(string $binario, string $campo, ?int $anchoMax = null, ?int $altoMax = null): string
    {
        $imagen = @imagecreatefromstring($binario);
        if (! $imagen) {
            throw self::error($campo);
        }

        if ($anchoMax && $altoMax) {
            $factor = min(1, $anchoMax / imagesx($imagen), $altoMax / imagesy($imagen));
            if ($factor < 1) {
                $imagen = imagescale($imagen, (int) round(imagesx($imagen) * $factor), (int) round(imagesy($imagen) * $factor));
            }
        }

        imagesavealpha($imagen, true);
        ob_start();
        imagepng($imagen, null, 9);
        imagedestroy($imagen);

        return ob_get_clean();
    }

    private static function error(string $campo): ValidationException
    {
        return ValidationException::withMessages([$campo => 'La firma no es válida. Bórrela y vuelva a firmar.']);
    }
}
