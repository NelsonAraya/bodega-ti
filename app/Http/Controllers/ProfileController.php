<?php

namespace App\Http\Controllers;

use App\Http\Requests\ProfileUpdateRequest;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use App\Support\ImagenFirma;
use Illuminate\Support\Facades\Redirect;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class ProfileController extends Controller
{
    /**
     * Display the user's profile form.
     */
    public function edit(Request $request): View
    {
        return view('profile.edit', [
            'user' => $request->user(),
        ]);
    }

    /**
     * Update the user's profile information.
     */
    public function update(ProfileUpdateRequest $request): RedirectResponse
    {
        $request->user()->fill($request->validated());

        if ($request->user()->isDirty('email')) {
            $request->user()->email_verified_at = null;
        }

        $request->user()->save();

        return Redirect::route('profile.edit')->with('status', 'profile-updated');
    }

    /**
     * Guarda la firma del usuario de bodega (dibujada o subida como imagen). Se copia en cada acta NUEVA
     * que emita; las actas ya emitidas conservan la firma que tenían (o ninguna).
     */
    public function guardarFirma(Request $request): RedirectResponse
    {
        $datos = $request->validateWithBag('firma', [
            'metodo' => ['required', Rule::in(['pantalla', 'foto'])],
            'firma' => ['exclude_unless:metodo,pantalla', 'required', 'string', 'max:800000'],
            'foto' => ['exclude_unless:metodo,foto', 'required', 'file', 'mimes:jpg,jpeg,png', 'max:5120'],
        ], [
            'firma.required' => 'Firme en el recuadro antes de guardar.',
            'foto.required' => 'Seleccione la imagen de su firma.',
            'foto.mimes' => 'La imagen debe ser JPG o PNG.',
            'foto.max' => 'La imagen no puede pesar más de 5 MB.',
        ]);

        try {
            $png = $datos['metodo'] === 'pantalla'
                ? ImagenFirma::desdeDataUri($datos['firma'], 'firma')
                : ImagenFirma::desdeArchivo($request->file('foto'), 'foto');
        } catch (ValidationException $e) {
            throw $e->errorBag('firma');
        }

        $usuario = $request->user();
        $disco = Storage::disk('local');
        $anterior = $usuario->firma;
        $ruta = "firmas/usuarios/{$usuario->id}-".now()->format('YmdHis').'.png';

        $disco->put($ruta, $png);
        $usuario->forceFill(['firma' => $ruta])->save();

        // Las actas tienen su propia copia: la firma anterior del Perfil se puede borrar
        if ($anterior && $anterior !== $ruta) {
            $disco->delete($anterior);
        }

        return Redirect::route('profile.edit')->with('status', 'firma-guardada');
    }

    /** Imagen de la firma del propio usuario (para verla en el Perfil). */
    public function verFirma(Request $request)
    {
        $firma = $request->user()->firma;
        abort_unless($firma && Storage::disk('local')->exists($firma), 404);

        return Storage::disk('local')->response($firma, 'firma.png', ['Cache-Control' => 'no-store']);
    }

    public function borrarFirma(Request $request): RedirectResponse
    {
        $usuario = $request->user();
        if ($usuario->firma) {
            Storage::disk('local')->delete($usuario->firma);
            $usuario->forceFill(['firma' => null])->save();
        }

        return Redirect::route('profile.edit')->with('status', 'firma-borrada');
    }

    // Paso 10: se quitó la eliminación de la propia cuenta. Los usuarios tienen actas a su nombre,
    // por eso no se borran: un administrador los desactiva desde Usuarios.
}
