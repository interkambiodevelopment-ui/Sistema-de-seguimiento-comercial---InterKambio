<?php

namespace App\Mail;

use App\Models\User;
use App\Services\Recordatorio;
use Carbon\CarbonInterface;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/**
 * Correo diario con los recordatorios de un responsable.
 */
class RecordatoriosDiarios extends Mailable
{
    use Queueable, SerializesModels;

    /**
     * @param  array<string, list<Recordatorio>>  $grupos  vencidos, hoy, proximos, estancados
     */
    public function __construct(
        public User $destinatario,
        public array $grupos,
        public CarbonInterface $hoy,
    ) {}

    public function total(): int
    {
        return array_sum(array_map('count', $this->grupos));
    }

    public function envelope(): Envelope
    {
        $vencidos = count($this->grupos['vencidos'] ?? []);

        return new Envelope(
            subject: 'Recordatorios de seguimiento · '.$this->hoy->format('d/m/Y')
                .($vencidos ? " · {$vencidos} vencido(s)" : ''),
        );
    }

    public function content(): Content
    {
        return new Content(
            markdown: 'mail.recordatorios',
            with: [
                'diasProximos' => (int) config('seguimiento.dias_proximos'),
                'diasEstancado' => (int) config('seguimiento.dias_estancado'),
            ],
        );
    }
}
