<?php

namespace App\Mail;

use App\Models\Prospecto;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/**
 * Aviso inmediato de una solicitud recibida por el formulario de interkambio.pe.
 * $accion: 'creado' (prospecto nuevo) o 'mensaje_registrado' (persona que ya existía).
 */
class AvisoFormularioWeb extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(
        public Prospecto $prospecto,
        public string $accion,
        public string $asunto = '',
        public string $mensaje = '',
    ) {}

    public function envelope(): Envelope
    {
        $p = $this->prospecto;
        $subject = $this->accion === 'creado'
            ? "Nuevo prospecto desde la web: {$p->nombre}"
            : "{$p->nombre} volvió a escribir por la web";

        return new Envelope(subject: $subject);
    }

    public function content(): Content
    {
        return new Content(markdown: 'mail.formulario-web');
    }
}
