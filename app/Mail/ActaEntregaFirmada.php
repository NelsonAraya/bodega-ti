<?php

namespace App\Mail;

use App\Models\Salida;
use Illuminate\Mail\Attachment;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/**
 * Correo con el acta de entrega firmada: adjunta el PDF (con la firma de bodega y la hecha con el dedo)
 * y, si se firmó con foto o se subió un escaneo, también ese archivo (no va dentro del PDF).
 */
class ActaEntregaFirmada extends Mailable
{
    public function __construct(public Salida $salida)
    {
        $salida->loadMissing(['detalles.producto', 'departamento']);
    }

    public function envelope(): Envelope
    {
        return new Envelope(subject: "Acta de entrega {$this->salida->folio}");
    }

    public function content(): Content
    {
        return new Content(view: 'mail.acta-entrega');
    }

    public function attachments(): array
    {
        $adjuntos = [
            Attachment::fromData(fn () => $this->salida->pdfActa()->output(), "Acta-Entrega-{$this->salida->folio}.pdf")
                ->withMime('application/pdf'),
        ];

        if ($this->salida->archivo_firmado) {
            $adjuntos[] = Attachment::fromStorageDisk('local', $this->salida->archivo_firmado)
                ->as("{$this->salida->folio}-firmada.".pathinfo($this->salida->archivo_firmado, PATHINFO_EXTENSION));
        }

        return $adjuntos;
    }
}
