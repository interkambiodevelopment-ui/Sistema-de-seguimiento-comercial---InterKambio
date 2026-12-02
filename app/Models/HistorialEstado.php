<?php

namespace App\Models;

use App\Enums\Estado;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class HistorialEstado extends Model
{
    protected $table = 'historial_estados';

    public $timestamps = false;

    protected $fillable = ['prospecto_id', 'user_id', 'fecha', 'estado_anterior', 'estado_nuevo', 'nota'];

    protected function casts(): array
    {
        return [
            'fecha' => 'date',
            'estado_anterior' => Estado::class,
            'estado_nuevo' => Estado::class,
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
