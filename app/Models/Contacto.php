<?php

namespace App\Models;

use App\Enums\Medio;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Contacto extends Model
{
    protected $table = 'contactos';

    protected $fillable = ['prospecto_id', 'user_id', 'fecha', 'medio', 'resumen', 'proximo_seguimiento', 'hora_seguimiento'];

    protected function casts(): array
    {
        return [
            'medio' => Medio::class,
            'fecha' => 'date',
            'proximo_seguimiento' => 'date',
        ];
    }

    public function prospecto(): BelongsTo
    {
        return $this->belongsTo(Prospecto::class);
    }

    public function usuario(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }
}
