<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Registro de cada envío por correo de un acta de entrega firmada. */
class SalidaCorreo extends Model
{
    public const ORIGENES = [
        'celular' => 'Desde el celular, al firmar',
        'bodega' => 'Desde la bodega',
    ];

    protected $table = 'salida_correos';

    protected $fillable = ['salida_id', 'email', 'origen', 'user_id', 'ip'];

    public function salida(): BelongsTo
    {
        return $this->belongsTo(Salida::class);
    }

    public function usuario(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }
}
