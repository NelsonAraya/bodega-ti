<?php

namespace App\Support;

use BaconQrCode\Renderer\GDLibRenderer;
use BaconQrCode\Writer;

/**
 * Códigos QR generados en el propio servidor (sin servicios externos), como imagen PNG.
 */
class Qr
{
    public static function png(string $texto, int $tamano = 300): string
    {
        return (new Writer(new GDLibRenderer($tamano, 2)))->writeString($texto);
    }

    /** Para usar directo en <img src="..."> (pantalla y PDF). */
    public static function dataUri(string $texto, int $tamano = 300): string
    {
        return 'data:image/png;base64,'.base64_encode(self::png($texto, $tamano));
    }
}
