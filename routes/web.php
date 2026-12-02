<?php

use App\Http\Controllers\AlertaStockController;
use App\Http\Controllers\AreaController;
use App\Http\Controllers\CategoriaController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\DepartamentoController;
use App\Http\Controllers\EntradaController;
use App\Http\Controllers\FirmaActaController;
use App\Http\Controllers\KardexController;
use App\Http\Controllers\ProductoController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\ProveedorController;
use App\Http\Controllers\ReceptorController;
use App\Http\Controllers\ReporteController;
use App\Http\Controllers\SalidaController;
use App\Http\Controllers\SolicitudController;
use App\Http\Controllers\TipoCategoriaController;
use App\Http\Controllers\UsuarioController;
use Illuminate\Support\Facades\Route;

Route::redirect('/', '/dashboard');

/*
| Permisos (Paso 10)
| - can:ver (admin, bodeguero y consulta): Inicio, actas, kardex, alertas.
| - can:operar (admin y bodeguero): registrar entradas/salidas, subir actas firmadas, anular y revisar solicitudes.
| - can:administrar (admin): usuarios, mantenedores y reportes (incluido el informe mensual).
| - Solicitante: solo sus solicitudes de insumos y su perfil (Inicio lo lleva a "Mis solicitudes").
| Las rutas que modifican van ANTES que las de lectura para que "entradas/create" no se confunda con "entradas/{entrada}".
*/
Route::middleware('auth')->group(function () {
    Route::get('/dashboard', DashboardController::class)->middleware('verified')->name('dashboard');

    Route::get('/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::patch('/profile', [ProfileController::class, 'update'])->name('profile.update');

    // Firma de quien emite las actas (bodega): se guarda en el Perfil y se copia en cada acta nueva
    Route::middleware('can:operar')->group(function () {
        Route::post('/profile/firma', [ProfileController::class, 'guardarFirma'])->name('profile.firma.store');
        Route::get('/profile/firma', [ProfileController::class, 'verFirma'])->name('profile.firma');
        Route::delete('/profile/firma', [ProfileController::class, 'borrarFirma'])->name('profile.firma.destroy');
    });

    // ---------- Administración de usuarios (solo administradores)
    Route::middleware('can:administrar')->group(function () {
        Route::resource('usuarios', UsuarioController::class)->except(['show', 'destroy'])->parameters(['usuarios' => 'usuario']);

        // Mantenedores
        $mantenedores = [
            'tipos-categoria' => [TipoCategoriaController::class, 'tipo'],
            'categorias' => [CategoriaController::class, 'categoria'],
            'productos' => [ProductoController::class, 'producto'],
            'areas' => [AreaController::class, 'area'],
            'departamentos' => [DepartamentoController::class, 'departamento'],
            'receptores' => [ReceptorController::class, 'receptor'],
            'proveedores' => [ProveedorController::class, 'proveedor'],
        ];
        foreach ($mantenedores as $nombre => [$controlador, $parametro]) {
            Route::resource($nombre, $controlador)->except(['show'])->parameters([$nombre => $parametro]);
        }

        // Reportes (Paso 8) e informe mensual
        Route::redirect('reportes', 'reportes/consumo')->name('reportes');
        Route::get('reportes/consumo', [ReporteController::class, 'consumo'])->name('reportes.consumo');
        Route::get('reportes/proyeccion', [ReporteController::class, 'proyeccion'])->name('reportes.proyeccion');
        Route::get('reportes/mensual', [ReporteController::class, 'mensual'])->name('reportes.mensual');
    });

    // ---------- Registrar y modificar actas (administradores y bodegueros)
    Route::middleware('can:operar')->group(function () {
        Route::resource('entradas', EntradaController::class)->only(['create', 'store']);
        Route::post('entradas/{entrada}/firmada', [EntradaController::class, 'subirFirmada'])->name('entradas.firmada.store');
        Route::post('entradas/{entrada}/anular', [EntradaController::class, 'anular'])->name('entradas.anular');

        Route::resource('salidas', SalidaController::class)->only(['create', 'store']);
        Route::post('salidas/{salida}/firmada', [SalidaController::class, 'subirFirmada'])->name('salidas.firmada.store');
        Route::post('salidas/{salida}/anular', [SalidaController::class, 'anular'])->name('salidas.anular');
        Route::post('salidas/{salida}/firma-qr', [SalidaController::class, 'renovarQr'])->name('salidas.firma-qr');
        Route::post('salidas/{salida}/correo', [SalidaController::class, 'enviarCorreo'])->middleware('throttle:10,1')->name('salidas.correo');

        // Revisión de solicitudes
        Route::post('solicitudes/{solicitud}/aprobar', [SolicitudController::class, 'aprobar'])->name('solicitudes.aprobar');
        Route::post('solicitudes/{solicitud}/rechazar', [SolicitudController::class, 'rechazar'])->name('solicitudes.rechazar');
        Route::post('solicitudes/{solicitud}/cerrar-saldo', [SolicitudController::class, 'cerrarSaldo'])->name('solicitudes.cerrar-saldo');
    });

    // ---------- Solicitudes de insumos (crear: solicitante y bodega; ver y cancelar: se revisa en el controlador)
    Route::middleware('can:solicitar')->group(function () {
        Route::get('solicitudes/create', [SolicitudController::class, 'create'])->name('solicitudes.create');
        Route::post('solicitudes', [SolicitudController::class, 'store'])->name('solicitudes.store');
    });
    Route::get('solicitudes', [SolicitudController::class, 'index'])->name('solicitudes.index');
    Route::get('solicitudes/{solicitud}', [SolicitudController::class, 'show'])->name('solicitudes.show');
    Route::get('solicitudes/{solicitud}/acta', [SolicitudController::class, 'acta'])->name('solicitudes.acta');
    Route::post('solicitudes/{solicitud}/cancelar', [SolicitudController::class, 'cancelar'])->name('solicitudes.cancelar');

    // ---------- Solo lectura (admin, bodeguero y consulta)
    Route::middleware('can:ver')->group(function () {
        Route::resource('entradas', EntradaController::class)->only(['index', 'show'])->parameters(['entradas' => 'entrada']);
        Route::get('entradas/{entrada}/acta', [EntradaController::class, 'acta'])->name('entradas.acta');
        Route::get('entradas/{entrada}/firmada', [EntradaController::class, 'verFirmada'])->name('entradas.firmada');

        Route::resource('salidas', SalidaController::class)->only(['index', 'show'])->parameters(['salidas' => 'salida']);
        Route::get('salidas/{salida}/acta', [SalidaController::class, 'acta'])->name('salidas.acta');
        Route::get('salidas/{salida}/firmada', [SalidaController::class, 'verFirmada'])->name('salidas.firmada');
        Route::get('salidas/{salida}/estado', [SalidaController::class, 'estado'])->name('salidas.estado');

        // Alertas de stock mínimo / reposición
        Route::get('alertas', AlertaStockController::class)->name('alertas.stock');

        // Kardex
        Route::redirect('kardex', 'kardex/productos')->name('kardex');
        Route::get('kardex/productos', [KardexController::class, 'productos'])->name('kardex.productos');
        Route::get('kardex/departamentos', [KardexController::class, 'departamentos'])->name('kardex.departamentos');
    });
});

/*
| Firma del acta de entrega desde el celular (QR), SIN iniciar sesión.
| El enlace va firmado y con vencimiento; el controlador revisa la firma, el estado del acta y el RUT.
| Máximo 10 envíos por minuto (evita probar RUT al azar).
*/
Route::get('firmar/acta-entrega/{salida}', [FirmaActaController::class, 'show'])->name('firma.salida');
Route::post('firmar/acta-entrega/{salida}', [FirmaActaController::class, 'store'])->middleware('throttle:10,1')->name('firma.salida.store');
// Copia por correo: solo desde el mismo navegador que acaba de firmar (sesión), máximo 3 envíos por acta
Route::post('firmar/acta-entrega/{salida}/correo', [FirmaActaController::class, 'correo'])->middleware('throttle:10,1')->name('firma.salida.correo');

require __DIR__.'/auth.php';
