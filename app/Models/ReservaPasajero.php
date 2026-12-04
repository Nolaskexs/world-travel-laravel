<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ReservaPasajero extends Model
{
    protected $fillable = [
        'reserva_id',
        'es_titular',
        'nombre',
        'documento',
        'tipo_documento',
        'nacionalidad',
        'asiento',
    ];

    protected function casts(): array
    {
        return [
            'es_titular' => 'boolean',
        ];
    }

    /**
     * Reserva a la que pertenece el pasajero.
     */
    public function reserva(): BelongsTo
    {
        return $this->belongsTo(Reserva::class);
    }
}
