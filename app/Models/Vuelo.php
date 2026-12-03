<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Vuelo extends Model
{
    // Contra vulnerabilidades de Mass Assignment
    protected $fillable = [
        'origen_id', 'destino_id', 'codigo_vuelo', 'aerolinea',
        'fecha_salida', 'fecha_llegada', 'duracion_minutos', 'dias_diferencia',
        'cantidad_escalas', 'incluye_articulo_personal', 'incluye_equipaje_mano',
        'incluye_equipaje_bodega', 'moneda', 'precio_adulto', 'precio_menor',
        'precio_infante', 'impuestos_tasas', 'precio_final', 'asientos_disponibles',
        'etiqueta', 'activo',
    ];

    protected $casts = [
        'fecha_salida' => 'datetime', // objetos Carbon
        'fecha_llegada' => 'datetime', // blade
        'incluye_articulo_personal' => 'boolean',
        'incluye_equipaje_mano' => 'boolean', // 1 y 0
        'incluye_equipaje_bodega' => 'boolean',
    ];

    // Relaciones Eloquent
    public function origen(): BelongsTo // Cada vuelo pertenece a un Destino de salida
    {
        return $this->belongsTo(Destino::class, 'origen_id');
    }

    public function destino(): BelongsTo // Destino de llegada
    {
        return $this->belongsTo(Destino::class, 'destino_id');
    }

    public function escalas(): HasMany // Un vuelo puede tener varias escalas en la tabla
    {
        return $this->hasMany(VueloEscala::class)->orderBy('orden');
    }

    public function reservas(): HasMany // Un vuelo puede estar asociado a múltiples registros en la tabla
    {
        return $this->hasMany(Reserva::class);
    }

    public function getNumeroVueloAttribute(): string
    // crean propiedades que no existen, como columnas en MySQ - codigo_vuelo
    {
        return (string) $this->codigo_vuelo;
    }

    // Helper para mostrar "51h 45m" automáticamente en Blade: {{ $vuelo->duracion_formateada }}
    public function getDuracionFormateadaAttribute(): string
    {
        $horas = intdiv($this->duracion_minutos, 60); // Enteros
        $minutos = $this->duracion_minutos % 60; // Restantes

        return "{$horas}h ".str_pad((string) $minutos, 2, '0', STR_PAD_LEFT).'m'; // 2 dígitos
    }
}
