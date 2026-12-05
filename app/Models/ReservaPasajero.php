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
        'tipo_asiento',
        'precio_asiento',
    ];

    protected function casts(): array
    {
        return [
            'es_titular' => 'boolean',
            'precio_asiento' => 'decimal:2',
        ];
    }

    /**
     * Catálogo fijo de tipos de asiento y precios en USD.
     *
     * @return array<string, array{codigo: string, nombre: string, descripcion: string, precio: float}>
     */
    public static function catalogoTiposAsiento(): array
    {
        return config('checkin.tipos_asiento', [
            'std' => ['codigo' => 'std', 'nombre' => 'Normal (Estándar)', 'descripcion' => 'Asiento estándar en cabina Economy.', 'precio' => 0.00],
            'xl' => ['codigo' => 'xl', 'nombre' => 'Asiento XL', 'descripcion' => 'Mayor espacio para piernas.', 'precio' => 35.00],
            'biz' => ['codigo' => 'biz', 'nombre' => 'VIP (Premium Business)', 'descripcion' => 'Asiento cama 180° y embarque prioritario.', 'precio' => 120.00],
        ]);
    }

    /**
     * Determina la clase real de un código de asiento en el mapa del avión (std, xl, biz).
     */
    public static function claseDeAsiento(string $codigo): ?string
    {
        $codigo = strtoupper(trim($codigo));
        if (! preg_match('/^(\d+)([A-Z])$/', $codigo, $m)) {
            return null;
        }

        $fila = (int) $m[1];
        $col = $m[2];

        if ($fila >= 1 && $fila <= 5) {
            $colsValidas = $fila % 2 === 1 ? ['A', 'D', 'F', 'J'] : ['C', 'E', 'H', 'L'];

            return in_array($col, $colsValidas, true) ? 'biz' : null;
        }

        if ($fila >= 12 && $fila <= 44 && in_array($col, ['A', 'C', 'D', 'F', 'H', 'J', 'L'], true)) {
            $esXl = in_array($fila, [12, 13, 23], true) || ($fila === 22 && in_array($col, ['A', 'C', 'L'], true));

            return $esXl ? 'xl' : 'std';
        }

        return null;
    }

    /**
     * Nombre legible del tipo de asiento contratado por este pasajero.
     */
    public function nombreTipoAsiento(): string
    {
        $tipo = $this->tipo_asiento ?: 'std';
        $catalogo = self::catalogoTiposAsiento();

        return $catalogo[$tipo]['nombre'] ?? 'Normal (Estándar)';
    }

    /**
     * Reserva a la que pertenece el pasajero.
     */
    public function reserva(): BelongsTo
    {
        return $this->belongsTo(Reserva::class);
    }
}
