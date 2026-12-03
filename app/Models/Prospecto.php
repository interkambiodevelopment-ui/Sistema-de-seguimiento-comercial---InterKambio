<?php

namespace App\Models;

use App\Enums\Estado;
use App\Enums\Origen;
use App\Enums\Servicio;
use Database\Factories\ProspectoFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Prospecto extends Model
{
    protected $table = 'prospectos';

    protected $fillable = [
        'nombre', 'empresa', 'telefono', 'email', 'servicio', 'origen', 'valor_estimado',
        'estado', 'notas', 'proximo_seguimiento', 'hora_seguimiento', 'motivo_perdida', 'responsable_id',
    ];

    protected function casts(): array
    {
        return [
            'servicio' => Servicio::class,
            'origen' => Origen::class,
            'estado' => Estado::class,
            'valor_estimado' => 'decimal:2',
            'proximo_seguimiento' => 'date',
        ];
    }

    public function responsable(): BelongsTo
    {
        return $this->belongsTo(User::class, 'responsable_id');
    }

    public function contactos(): HasMany
    {
        return $this->hasMany(Contacto::class);
    }

    public function historial(): HasMany
    {
        return $this->hasMany(HistorialEstado::class);
    }

    /**
     * Número para WhatsApp en formato internacional sin "+" (p. ej. 51987654321), o null si el
     * teléfono no parece un celular: 9 dígitos que empiezan con 9 (se antepone el código de país),
     * 51 + 9 dígitos, o un número escrito con "+" / "00" (internacional, 8 a 15 dígitos).
     */
    public function numeroWhatsapp(): ?string
    {
        $original = trim((string) $this->telefono);
        $digitos = preg_replace('/\D/', '', $original);
        $pais = (string) config('seguimiento.whatsapp_codigo_pais', '51');

        if (strlen($digitos) === 9 && $digitos[0] === '9') {
            return $pais.$digitos;
        }
        if (str_starts_with($digitos, $pais.'9') && strlen($digitos) === strlen($pais) + 9) {
            return $digitos;
        }
        if (str_starts_with($original, '+') || str_starts_with($digitos, '00')) {
            $digitos = str_starts_with($digitos, '00') ? substr($digitos, 2) : $digitos;
            if (strlen($digitos) >= 8 && strlen($digitos) <= 15) {
                return $digitos;
            }
        }

        return null;
    }

    /** Enlace wa.me con el mensaje de seguimiento ya escrito, o null si no hay celular válido. */
    public function whatsappUrl(?User $remitente = null): ?string
    {
        $numero = $this->numeroWhatsapp();
        if ($numero === null) {
            return null;
        }
        $mensaje = strtr((string) config('seguimiento.whatsapp_mensaje'), [
            ':nombre' => $this->nombre,
            ':empresa' => (string) $this->empresa,
            ':servicio' => $this->servicio->label(),
            ':usuario' => $remitente?->name ?? 'el equipo',
        ]);

        return 'https://wa.me/'.$numero.'?text='.rawurlencode($mensaje);
    }

    public function estaCerrado(): bool
    {
        return $this->estado->esCerrado();
    }

    /** Oportunidades abiertas (no Ganado / Perdido). */
    public function scopeAbiertos(Builder $q): Builder
    {
        return $q->whereNotIn('estado', array_map(fn (Estado $e) => $e->value, Estado::cerrados()));
    }

    /** Prospectos que un usuario puede ver: el admin todos; el vendedor los suyos y los sin responsable. */
    public function scopeVisiblesPara(Builder $q, User $user): Builder
    {
        if ($user->esAdmin()) {
            return $q;
        }

        return $q->where(fn (Builder $w) => $w->where('responsable_id', $user->id)->orWhereNull('responsable_id'));
    }
}
