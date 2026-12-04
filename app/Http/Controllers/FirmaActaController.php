<?php

namespace App\Http\Controllers;

use App\Models\Salida;
use App\Rules\RutValido;
use App\Services\CorreoActa;
use App\Support\ImagenFirma;
use App\Support\Rut;
use App\Support\Texto;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Firma del acta de entrega desde el celular (2026-12-01), SIN iniciar sesión.
 *
 * Quien recibe escanea el QR del acta. El enlace está firmado con la clave de la aplicación (no se puede
 * adivinar ni cambiar de acta), vence a las 48 horas y sirve una sola vez. Para firmar debe escribir su RUT,
 * que tiene que coincidir con el de la persona que recibe. Puede firmar con el dedo en la pantalla o sacar
 * una foto del acta firmada en papel. Queda registro de fecha, RUT, IP y navegador.
 */
class FirmaActaController extends Controller
{
    private const DISCO = 'local';

    /** Minutos después de firmar en que se puede pedir la copia por correo desde el mismo celular. */
    private const MINUTOS_CORREO = 30;

    /** Máximo de envíos por correo desde el celular para una misma acta. */
    private const MAX_CORREOS = 3;

    public function show(Request $request, Salida $salida)
    {
        // Recién firmada en este celular: confirmación y opción de enviarse el acta por correo
        // (el enlace ya no sirve para volver a firmar)
        if ($this->firmadaAqui($salida)) {
            return view('firma.salida', [
                'salida' => $salida,
                'estado' => 'listo',
                'puedeEnviar' => $salida->correos()->where('origen', 'celular')->count() < self::MAX_CORREOS,
            ]);
        }

        if ($problema = $this->problema($request, $salida)) {
            return response()->view('firma.salida', ['salida' => $salida, 'estado' => 'error', 'problema' => $problema], 410);
        }

        $salida->load(['detalles.producto', 'departamento']);

        return view('firma.salida', ['salida' => $salida, 'estado' => 'formulario']);
    }

    public function store(Request $request, Salida $salida)
    {
        if ($problema = $this->problema($request, $salida)) {
            return response()->view('firma.salida', ['salida' => $salida, 'estado' => 'error', 'problema' => $problema], 410);
        }

        // En representación: firma otra persona (p. ej. la secretaria) con su propio nombre y RUT (válido).
        // No se guarda como receptor: queda solo en el acta.
        $representa = $request->boolean('representacion');

        $datos = $request->validate([
            'rut' => array_merge(['required', 'string', 'max:15'], $representa ? [new RutValido] : []),
            'firmante_nombre' => [Rule::requiredIf($representa), 'nullable', 'string', 'min:3', 'max:150'],
            'metodo' => ['required', Rule::in(array_keys(Salida::METODOS_FIRMA))],
            'firma' => ['exclude_unless:metodo,pantalla', 'required', 'string', 'max:800000'],
            'foto' => ['exclude_unless:metodo,foto', 'required', 'file', 'mimes:jpg,jpeg,png', 'max:10240'],
            'conforme' => ['accepted'],
        ], [
            'rut.required' => 'Ingrese su RUT.',
            'firmante_nombre.required' => 'Ingrese su nombre completo.',
            'firmante_nombre.min' => 'Ingrese su nombre completo.',
            'firma.required' => 'Firme en el recuadro antes de enviar.',
            'foto.required' => 'Saque la foto del acta firmada.',
            'foto.mimes' => 'La foto debe ser JPG o PNG.',
            'foto.max' => 'La foto no puede pesar más de 10 MB.',
            'conforme.accepted' => 'Debe confirmar que recibe conforme.',
        ]);

        $rut = Rut::limpiar($datos['rut']);
        // Si quien «representa» escribe el RUT del propio receptor, es una firma normal
        $representa = $representa && $rut !== $salida->recibido_por_rut;

        if (! $representa && $rut !== $salida->recibido_por_rut) {
            throw ValidationException::withMessages(['rut' => 'El RUT no corresponde a la persona que recibe esta acta. Si firma en su nombre, use «Firmo en su nombre».']);
        }

        $base = "actas-firmadas/salidas/{$salida->anio}/{$salida->folio}";
        $sello = now()->format('YmdHis');

        if ($datos['metodo'] === 'pantalla') {
            $ruta = "{$base}-firma-{$sello}.png";
            Storage::disk(self::DISCO)->put($ruta, ImagenFirma::desdeDataUri($datos['firma']));
            $columna = 'firma_imagen';
        } else {
            $foto = $request->file('foto');
            $ruta = $foto->storeAs(dirname($base), basename($base)."-foto-{$sello}.".$foto->extension(), self::DISCO);
            $columna = 'archivo_firmado';
        }

        // Actualización condicionada: si entretanto la anularon, la firmaron o generaron otro QR, no se guarda
        $actualizadas = Salida::whereKey($salida->id)
            ->where('estado', 'pendiente_firma')
            ->where('firma_qr_expira_at', $salida->firma_qr_expira_at)
            ->update([
                'estado' => 'firmada',
                $columna => $ruta,
                'firma_metodo' => $datos['metodo'],
                'firmada_at' => now(),
                'firma_rut' => $representa ? $rut : $salida->recibido_por_rut,
                'firma_representacion' => $representa,
                'firma_nombre' => $representa ? Texto::nombrePersona($datos['firmante_nombre']) : null,
                'firma_ip' => $request->ip(),
                'firma_navegador' => Str::limit((string) $request->userAgent(), 250, ''),
                'firma_qr_expira_at' => null, // un solo uso
                'updated_at' => now(),
            ]);

        if ($actualizadas === 0) {
            Storage::disk(self::DISCO)->delete($ruta);

            return response()->view('firma.salida', ['salida' => $salida->fresh(), 'estado' => 'error',
                'problema' => 'El acta cambió mientras la firmaba (fue anulada, ya se firmó o se generó otro código). Consulte en la bodega.'], 410);
        }

        // Este celular queda autorizado un rato para pedir la copia por correo
        session()->put("firma_reciente.{$salida->id}", now()->addMinutes(self::MINUTOS_CORREO)->timestamp);

        // Se vuelve a la misma dirección (así recargar la página no reenvía la firma)
        return redirect()->to($request->fullUrl());
    }

    /** Envía el acta firmada al correo que escribe quien recién la firmó en este celular. */
    public function correo(Request $request, Salida $salida, CorreoActa $correo)
    {
        if (! $this->firmadaAqui($salida)) {
            return response()->view('firma.salida', ['salida' => $salida, 'estado' => 'error',
                'problema' => 'Ya no es posible enviar el acta por correo desde aquí. Pida una copia en la bodega.'], 410);
        }

        $datos = $request->validate([
            'email' => ['required', 'email:rfc', 'max:150'],
        ], [
            'email.required' => 'Escriba su correo.',
            'email.email' => 'El correo no es válido. Revíselo, por ejemplo: nombre@institucion.cl',
        ]);

        if ($salida->correos()->where('origen', 'celular')->count() >= self::MAX_CORREOS) {
            return back()->with('correo_error', 'Ya se envió el acta varias veces desde aquí. Si necesita otra copia, pídala en la bodega.');
        }

        if (! $correo->enviar($salida, $datos['email'], 'celular', null, $request->ip())) {
            return back()->withInput()->with('correo_error', 'No se pudo enviar el correo en este momento. Intente de nuevo o pida una copia en la bodega.');
        }

        return back()->with('correo_ok', $datos['email']);
    }

    /** True si esta acta se firmó desde este mismo navegador hace poco. */
    private function firmadaAqui(Salida $salida): bool
    {
        $hasta = session("firma_reciente.{$salida->id}");

        return $hasta && $hasta >= now()->timestamp && $salida->admiteCorreo();
    }

    /** Devuelve el motivo por el que el enlace no sirve, o null si se puede firmar. */
    private function problema(Request $request, Salida $salida): ?string
    {
        // Firma calculada sobre la ruta sin dominio (ver Salida::urlFirma)
        if (! URL::hasCorrectSignature($request, absolute: false)) {
            return 'El enlace no es válido. Escanee nuevamente el código QR del acta.';
        }

        return match (true) {
            $salida->estaAnulada() => "El acta {$salida->folio} fue anulada. No es necesario firmarla.",
            $salida->estado === 'firmada' => "El acta {$salida->folio} ya está firmada.",
            ! $salida->admiteFirmaQr() => "El acta {$salida->folio} no se puede firmar con código QR. Consulte en la bodega.",
            ! URL::signatureHasNotExpired($request) => 'Este código QR venció. Pida en la bodega que generen uno nuevo.',
            (int) $request->query('expires') !== $salida->firma_qr_expira_at?->timestamp => 'Este código QR fue reemplazado por uno nuevo. Escanee el código más reciente.',
            default => null,
        };
    }
}
