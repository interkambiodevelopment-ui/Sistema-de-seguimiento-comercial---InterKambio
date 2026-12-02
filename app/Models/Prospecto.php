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
        'estado', 'notas', 'proximo_seguimiento', 'motivo_perdida', 'responsable_id',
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
