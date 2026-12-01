<?php

/*
| Datos de la institución que aparecen en el menú, las actas PDF, los informes y los Excel.
| Se configuran en el archivo .env (BODEGA_*) sin tocar código. Los valores de aquí son solo de ejemplo.
*/

return [
    'institucion' => env('BODEGA_INSTITUCION', 'Nombre de la institución'),
    'sigla' => env('BODEGA_SIGLA', 'INSTITUCIÓN'),
    'unidad' => env('BODEGA_UNIDAD', 'Unidad a cargo de la bodega'),
    'ciudad' => env('BODEGA_CIUDAD', 'Ciudad'),

    // Logos dentro de public/ (PNG, fondo transparente). No se suben a git: cada instalación pone el suyo.
    'logo' => env('BODEGA_LOGO', 'img/logos/logo.png'),
    'logo_secundario' => env('BODEGA_LOGO_SECUNDARIO', 'img/logos/logo-secundario.png'),

    // Horas que dura el código QR para firmar el acta de entrega desde el celular
    'firma_qr_horas' => (int) env('BODEGA_FIRMA_QR_HORAS', 48),

    'tipos_documento_entrada' => [
        'Factura',
        'Guía de despacho',
        'Orden de compra',
        'Inventario inicial',
        'Donación',
        'Traspaso',
        'Otro',
    ],
];
