<?php

namespace App\Mail;

use App\Models\Prospecto;
use App\Models\User;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/**
 * Aviso al nuevo responsable de que se le asignó un prospecto.
 * $anterior: nombre del responsable anterior (null si es un prospecto recién registrado o estaba sin asignar).
 */
class AvisoAsignacion extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(
        public Prospecto $prospecto,
        public ?string $anterior = null,
        public ?User $asignadoPor = null,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: "Se te asignó el prospecto {$this->prospecto->nombre}");
    }

    public function content(): Content
    {
        return new Content(markdown: 'mail.asignacion');
    }
}
