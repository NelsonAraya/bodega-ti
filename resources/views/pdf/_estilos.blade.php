<style>
    @page { margin: 1.6cm 1.8cm 2cm 1.8cm; }
    * { font-family: DejaVu Sans, sans-serif; }
    body { font-size: 10px; color: #1f2937; }
    .encabezado { width: 100%; border-bottom: 2px solid #1e3a8a; padding-bottom: 6px; margin-bottom: 14px; }
    .encabezado td { vertical-align: middle; }
    .logo { height: 70px; }
    .institucion { font-size: 12px; font-weight: bold; color: #1e3a8a; }
    .unidad { font-size: 10px; color: #4b5563; }
    .folio-box { border: 1.5px solid #1e3a8a; padding: 6px 10px; text-align: center; }
    .folio-box .label { font-size: 8px; color: #4b5563; text-transform: uppercase; }
    .folio-box .folio { font-size: 13px; font-weight: bold; color: #1e3a8a; }
    h1 { font-size: 15px; text-align: center; margin: 4px 0 14px; letter-spacing: 1px; }
    .seccion { font-size: 10px; font-weight: bold; background: #e5e7eb; padding: 4px 6px; margin: 12px 0 6px; text-transform: uppercase; }
    table.datos { width: 100%; border-collapse: collapse; }
    table.datos td { padding: 3px 4px; vertical-align: top; }
    table.datos td.k { width: 22%; font-weight: bold; color: #374151; }
    table.detalle { width: 100%; border-collapse: collapse; margin-top: 4px; }
    table.detalle th { background: #1e3a8a; color: #fff; font-size: 9px; padding: 5px 4px; text-align: left; }
    table.detalle td { border-bottom: 1px solid #d1d5db; padding: 4px; }
    /* Actas con muchos productos (más de 15): filas más bajas para que entren más en la primera hoja */
    table.detalle.compacta td { padding: 2px 4px; }
    /* Bloque final (observaciones + firmas): no se corta entre dos hojas */
    .cierre { page-break-inside: avoid; }
    table.detalle tfoot td { font-weight: bold; border-top: 1.5px solid #1e3a8a; border-bottom: none; }
    .r { text-align: right; }
    table.detalle th.r { text-align: right; }
    table.detalle th.c { text-align: center; }
    .c { text-align: center; }
    .texto { text-align: justify; line-height: 1.5; margin: 10px 0; }
    .obs { border: 1px solid #d1d5db; padding: 6px; min-height: 30px; white-space: pre-line; }
    table.firmas { width: 100%; margin-top: 120px; page-break-inside: avoid; }
    table.firmas td { width: 50%; text-align: center; vertical-align: top; padding: 0 20px; }
    .linea { border-top: 1px solid #111; padding-top: 4px; font-size: 9.5px; }
    /* Firma con el dedo desde el celular (acta de entrega): la imagen ocupa el espacio sobre la línea */
    table.firmas.con-firma { margin-top: 40px; }
    table.firmas td.firma-img { height: 80px; vertical-align: bottom; padding-bottom: 2px; }
    table.firmas td.firma-img img { height: 76px; max-width: 220px; }
    .firma-electronica { font-size: 7.5px; color: #4b5563; margin-top: 3px; }
    /* QR para firmar desde el celular */
    table.qr-firma { width: 100%; margin-top: 18px; border: 1px dashed #9ca3af; font-size: 9.5px; color: #374151; }
    table.qr-firma td { padding: 4px 6px; vertical-align: middle; }
    table.qr-firma img { width: 115px; height: 115px; }
    .rol { font-weight: bold; text-transform: uppercase; font-size: 9px; margin-bottom: 2px; }
    .pie { position: fixed; bottom: -1.2cm; left: 0; right: 0; font-size: 8px; color: #6b7280; text-align: center; }
    .anulada { position: fixed; top: 35%; left: 10%; font-size: 90px; color: rgba(220, 38, 38, 0.18); transform: rotate(-30deg); font-weight: bold; }
    .anulacion-box { border: 1.5px solid #dc2626; background: #fef2f2; padding: 6px 8px; margin-bottom: 10px; color: #7f1d1d; }
    .anulacion-box .titulo { font-weight: bold; text-transform: uppercase; color: #b91c1c; margin-bottom: 3px; }
    .anulacion-box table.datos td.k { color: #7f1d1d; }
    .anulacion-box .nota { font-size: 8.5px; margin-top: 3px; }
</style>
