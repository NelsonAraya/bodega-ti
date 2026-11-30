<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use App\Support\Rut;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

#[Fillable(['name', 'rut', 'cargo', 'email', 'password'])]
#[Hidden(['password', 'remember_token'])]
class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable;

    /**
     * Roles (Paso 10). "rol" y "activo" no son asignables en masa: solo los cambia
     * un administrador desde la gestión de usuarios.
     */
    public const ROLES = [
        'admin' => 'Administrador',
        'bodeguero' => 'Bodeguero',
        'consulta' => 'Consulta',
        'solicitante' => 'Solicitante',
    ];

    public const DESCRIPCION_ROLES = [
        'admin' => 'Todo lo del bodeguero, más usuarios, mantenedores y reportes (incluido el informe mensual).',
        'bodeguero' => 'Registra entradas y salidas, aprueba solicitudes, sube actas firmadas y anula actas del mes.',
        'consulta' => 'Solo puede ver: Inicio, actas, solicitudes, kardex y alertas. No modifica nada.',
        'solicitante' => 'Solo hace solicitudes de insumos para sus centros de costo autorizados y ve en qué estado están.',
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'activo' => 'boolean',
        ];
    }

    protected function rut(): Attribute
    {
        return Attribute::make(set: fn ($value) => Rut::limpiar($value));
    }

    public function getRutFormateadoAttribute(): ?string
    {
        return Rut::formatear($this->rut);
    }

    public function getRolTextoAttribute(): string
    {
        return self::ROLES[$this->rol] ?? (string) $this->rol;
    }

    public function esAdmin(): bool
    {
        return $this->rol === 'admin';
    }

    /** Puede registrar y modificar (admin o bodeguero). */
    public function puedeOperar(): bool
    {
        return in_array($this->rol, ['admin', 'bodeguero'], true);
    }

    public function esSolicitante(): bool
    {
        return $this->rol === 'solicitante';
    }

    /** Centros de costo para los que un solicitante puede pedir insumos. */
    public function centrosAutorizados(): BelongsToMany
    {
        return $this->belongsToMany(Departamento::class, 'departamento_user')->orderBy('nombre');
    }
}
