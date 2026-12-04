<?php

namespace App\Models;

use App\Models\Concerns\TieneFirmaBodega;
use App\Support\Rut;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphMany;

/**
 * Entrega de insumos a un departamento. Cada salida genera un Acta de Entrega (AE-AAAA-NNNN).
 * Un acta emitida no se edita: los errores se corrigen anulándola (Paso 5).
 */
class Salida extends Model
{
    use TieneFirmaBodega;

    public const PREFIJO = 'AE';

    public const ESTADOS = Entrada::ESTADOS;

    protected $table = 'salidas';

    protected $fillable = [
        'anio', 'numero', 'folio', 'fecha', 'departamento_id', 'solicitud_id', 'receptor_id',
        'recibido_por_nombre', 'recibido_por_rut', 'recibido_por_cargo',
        'user_id', 'numero_solicitud', 'motivo', 'observaciones',
    ];

    protected $casts = [
        'fecha' => 'datetime',
        'anulada_at' => 'datetime',
        'firma_qr_expira_at' => 'datetime',
        'firmada_at' => 'datetime',
        'firma_representacion' => 'boolean',
    ];

    /** «Juana Pérez · RUT 12.345.678-9, en representación de María González» (quien firmó por QR). */
    public function getFirmanteTextoAttribute(): string
    {
        return $this->firma_representacion
            ? "{$this->firma_nombre} · RUT ".Rut::formatear($this->firma_rut).", en representación de {$this->recibido_por_nombre}"
            : "{$this->recibido_por_nombre} · RUT ".Rut::formatear($this->firma_rut);
    }

    public const METODOS_FIRMA = [
        'pantalla' => 'Firma con el dedo en el celular',
        'foto' => 'Foto del acta firmada en papel',
    ];

    protected function recibidoPorRut(): Attribute
    {
        return Attribute::make(set: fn ($value) => Rut::limpiar($value));
    }

    public function detalles(): HasMany
    {
        return $this->hasMany(SalidaDetalle::class);
    }

    public function departamento(): BelongsTo
    {
        return $this->belongsTo(Departamento::class);
    }

    /** Solicitud que despacha esta acta (null si fue una entrega directa). */
    public function solicitud(): BelongsTo
    {
        return $this->belongsTo(Solicitud::class);
    }

    public function receptor(): BelongsTo
    {
        return $this->belongsTo(Receptor::class);
    }

    /** Usuario de bodega que entrega. */
    public function usuario(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    /** Usuario que anuló el acta. */
    public function anuladaPor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'anulada_por');
    }

    public function estaAnulada(): bool
    {
        return $this->estado === 'anulada';
    }

    /** El acta es de un mes anterior al actual (ya informado): solo un administrador puede anularla. */
    public function esDeMesAnterior(): bool
    {
        return $this->fecha->lt(now()->startOfMonth());
    }

    /**
     * Firma con QR (2026-12-01): solo actas pendientes de firma cuyo receptor tiene RUT
     * (el RUT es lo que se le pide a quien firma para confirmar que es la persona que recibe).
     */
    public function admiteFirmaQr(): bool
    {
        return $this->estado === 'pendiente_firma' && filled($this->recibido_por_rut);
    }

    public function qrVigente(): bool
    {
        return $this->admiteFirmaQr() && (bool) $this->firma_qr_expira_at?->isFuture();
    }

    /** Genera un QR nuevo (el anterior deja de servir). */
    public function renovarQr(): void
    {
        if (! $this->admiteFirmaQr()) {
            return;
        }

        $this->forceFill(['firma_qr_expira_at' => now()->addHours(config('bodega.firma_qr_horas'))->startOfSecond()])->save();
    }

    /**
     * Enlace firmado que va en el QR. La firma se calcula sobre la ruta (sin dominio) para que funcione
     * igual detrás de un proxy HTTPS; el dominio es el mismo con que la bodega abrió el sistema.
     */
    public function urlFirma(): ?string
    {
        if (! $this->firma_qr_expira_at) {
            return null;
        }

        return url(URL::temporarySignedRoute('firma.salida', $this->firma_qr_expira_at, ['salida' => $this->id], absolute: false));
    }

    /** Imagen de la firma hecha con el dedo, lista para <img src> (pantalla y PDF). */
    public function firmaImagenDataUri(): ?string
    {
        $disco = Storage::disk('local');

        return $this->firma_imagen && $disco->exists($this->firma_imagen)
            ? 'data:image/png;base64,'.base64_encode($disco->get($this->firma_imagen))
            : null;
    }

    /** Envíos por correo del acta firmada (2026-12-01). */
    public function correos(): HasMany
    {
        return $this->hasMany(SalidaCorreo::class)->latest('id');
    }

    /** Solo se envía por correo un acta firmada (con firma del celular, foto o escaneo). */
    public function admiteCorreo(): bool
    {
        return $this->estado === 'firmada';
    }

    /** Acta de entrega en PDF (pantalla, descarga y correo). */
    public function pdfActa(): \Barryvdh\DomPDF\PDF
    {
        $this->loadMissing(['detalles.producto', 'departamento', 'usuario', 'anuladaPor', 'solicitud']);

        return \Barryvdh\DomPDF\Facade\Pdf::loadView('pdf.acta-entrega', ['salida' => $this])->setPaper('letter');
    }

    public function movimientos(): MorphMany
    {
        return $this->morphMany(Movimiento::class, 'documento');
    }

    public function getEstadoTextoAttribute(): string
    {
        return self::ESTADOS[$this->estado] ?? $this->estado;
    }

    public function getTotalUnidadesAttribute(): int
    {
        return (int) $this->detalles->sum('cantidad');
    }

    public function getMontoTotalAttribute(): ?float
    {
        $conPrecio = $this->detalles->whereNotNull('precio_unitario');

        return $conPrecio->isEmpty() ? null : (float) $conPrecio->sum(fn ($d) => $d->cantidad * $d->precio_unitario);
    }
}
