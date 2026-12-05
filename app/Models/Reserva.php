<?php

namespace App\Models;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Reserva extends Model
{
    protected $fillable = [
        'user_id',
        'paquete_id',
        'tipo_servicio',
        'vuelo_id',
        'alojamiento_id',
        'oferta_id',
        'fecha_viaje',
        'fecha_entrada',
        'fecha_salida',
        'noches',
        'moneda',
        'cotizacion',
        'num_pasajeros',
        'total',
        'detalle_servicio',
        'detalle_snapshot',
        'asientos',
        'estado',
        'checkin_estado',
        'checkin_realizado_en',
        'checkin_demo_habilitado',
        'checkin_tramos',
    ];

    protected function casts(): array
    {
        return [
            'fecha_viaje' => 'date',
            'fecha_entrada' => 'date',
            'fecha_salida' => 'date',
            'noches' => 'integer',
            'cotizacion' => 'decimal:2',
            'num_pasajeros' => 'integer',
            'total' => 'decimal:2',
            'detalle_snapshot' => 'array',
            'checkin_realizado_en' => 'datetime',
            'checkin_demo_habilitado' => 'boolean',
            'checkin_tramos' => 'array',
        ];
    }

    /**
     * Cliente que realizó la reserva.
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * Paquete turístico asociado a la reserva.
     */
    public function paquete(): BelongsTo
    {
        return $this->belongsTo(Paquete::class);
    }

    /**
     * Vuelo reservado, cuando el servicio es independiente.
     */
    public function vuelo(): BelongsTo
    {
        return $this->belongsTo(Vuelo::class);
    }

    /**
     * Alojamiento reservado, cuando el servicio es independiente.
     */
    public function alojamiento(): BelongsTo
    {
        return $this->belongsTo(Alojamiento::class);
    }

    /**
     * Oferta reservada, cuando el servicio es independiente.
     */
    public function oferta(): BelongsTo
    {
        return $this->belongsTo(Oferta::class);
    }

    /**
     * Pasajeros incluidos en la reserva.
     */
    public function pasajeros(): HasMany
    {
        return $this->hasMany(ReservaPasajero::class);
    }

    /**
     * Pagos registrados para la reserva.
     */
    public function pagos(): HasMany
    {
        return $this->hasMany(Pago::class);
    }

    /**
     * Determina el tipo de servicio efectivo de la reserva.
     */
    public function tipoServicioEfectivo(): string
    {
        if (! empty($this->tipo_servicio)) {
            return (string) $this->tipo_servicio;
        }

        if (! empty($this->oferta_id)) {
            return 'oferta';
        }

        if (! empty($this->paquete_id)) {
            return 'paquete';
        }

        if (! empty($this->vuelo_id)) {
            return 'vuelo';
        }

        if (! empty($this->alojamiento_id)) {
            return 'alojamiento';
        }

        return 'paquete';
    }

    /**
     * Obtiene el pago aprobado más reciente de la reserva, si existe.
     */
    public function pagoAprobado(): ?Pago
    {
        if ($this->relationLoaded('pagos')) {
            return $this->pagos
                ->where('estado', 'aprobado')
                ->sortByDesc('id')
                ->first();
        }

        return $this->pagos()
            ->where('estado', 'aprobado')
            ->latest('id')
            ->first();
    }

    /**
     * Verifica si la reserva cuenta con un pago aprobado.
     */
    public function tienePagoAprobado(): bool
    {
        return $this->pagoAprobado() !== null;
    }

    /**
     * Indica si la reserva incluye un servicio de vuelo aéreo elegible para check-in.
     */
    public function incluyeVuelo(): bool
    {
        $tipo = $this->tipoServicioEfectivo();

        if ($tipo === 'alojamiento') {
            return false;
        }

        if ($tipo === 'vuelo') {
            return true;
        }

        if ($tipo === 'paquete') {
            if (! empty($this->vuelo_id)) {
                return true;
            }

            if ($this->paquete !== null) {
                return (bool) $this->paquete->incluye_vuelo;
            }

            return (bool) ($this->detalle_snapshot['incluye_vuelo'] ?? false);
        }

        if ($tipo === 'oferta') {
            if (! empty($this->vuelo_id)) {
                return true;
            }

            if ($this->oferta?->paquete !== null) {
                return (bool) $this->oferta->paquete->incluye_vuelo;
            }

            return (bool) ($this->detalle_snapshot['incluye_vuelo'] ?? false);
        }

        return false;
    }

    /**
     * Evalúa si el modo demostración controlado está activo para esta reserva.
     * Solo aplica en entornos local o testing y nunca puede ser forzado por el cliente.
     */
    public function enModoDemoCheckin(): bool
    {
        if (! app()->environment(['local', 'testing'])) {
            return false;
        }

        if ((bool) $this->checkin_demo_habilitado) {
            return true;
        }

        if (! (bool) config('checkin.demo_mode', false)) {
            return false;
        }

        $idsPermitidos = config('checkin.demo_reserva_ids', []);

        if ($idsPermitidos === []) {
            return true;
        }

        return in_array((int) $this->id, $idsPermitidos, true);
    }

    /**
     * Verifica si el vuelo asociado sigue disponible para reservar o pagar
     * (evita cobrar reservas cuyo vuelo del mismo día o fecha pasada ya salió).
     *
     * @return array{disponible: bool, mensaje: ?string}
     */
    public function evaluarDisponibilidadVuelo(): array
    {
        if (! $this->incluyeVuelo()) {
            return [
                'disponible' => true,
                'mensaje' => null,
            ];
        }

        if ($this->enModoDemoCheckin()) {
            return [
                'disponible' => true,
                'mensaje' => null,
            ];
        }

        $salidaInfo = $this->resolverFechaSalidaVuelo();
        $fechaSalida = $salidaInfo['fecha'];
        $tieneHoraExacta = $salidaInfo['tiene_hora_exacta'];

        if (! $fechaSalida) {
            return [
                'disponible' => true,
                'mensaje' => null,
            ];
        }

        $limite = $tieneHoraExacta
            ? $fechaSalida
            : $fechaSalida->copy()->endOfDay();

        if ($limite->lte(now())) {
            return [
                'disponible' => false,
                'mensaje' => 'Este vuelo ('
                    .$fechaSalida->format($tieneHoraExacta ? 'd/m/Y H:i' : 'd/m/Y')
                    .') ya despegó o cerró su horario para reservas y check-in. Selecciona una fecha o vuelo posterior.',
            ];
        }

        return [
            'disponible' => true,
            'mensaje' => null,
        ];
    }

    /**
     * Resuelve la fecha y hora de salida del vuelo principal y si posee hora exacta.
     *
     * @return array{fecha: ?Carbon, tiene_hora_exacta: bool}
     */
    public function resolverFechaSalidaVuelo(): array
    {
        $snapshot = is_array($this->detalle_snapshot) ? $this->detalle_snapshot : [];

        if (! empty($snapshot['fecha_salida'])) {
            try {
                return [
                    'fecha' => Carbon::parse((string) $snapshot['fecha_salida']),
                    'tiene_hora_exacta' => true,
                ];
            } catch (\Throwable) {
            }
        }

        if ($this->vuelo && $this->vuelo->fecha_salida) {
            $fechaVuelo = $this->vuelo->fecha_salida->copy();

            if ($this->fecha_viaje && $fechaVuelo->toDateString() !== $this->fecha_viaje->toDateString()) {
                $fechaVuelo = Carbon::parse($this->fecha_viaje->toDateString().' '.$fechaVuelo->format('H:i:s'));
            }

            return [
                'fecha' => $fechaVuelo,
                'tiene_hora_exacta' => true,
            ];
        }

        if ($this->fecha_viaje) {
            if (! empty($snapshot['hora_salida'])) {
                try {
                    return [
                        'fecha' => Carbon::parse($this->fecha_viaje->toDateString().' '.$snapshot['hora_salida']),
                        'tiene_hora_exacta' => true,
                    ];
                } catch (\Throwable) {
                }
            }

            return [
                'fecha' => $this->fecha_viaje->copy()->setTime(9, 0, 0),
                'tiene_hora_exacta' => false,
            ];
        }

        return [
            'fecha' => null,
            'tiene_hora_exacta' => false,
        ];
    }

    /**
     * Construye la lista unificada de vuelos / tramos asociados a la reserva para check-in.
     *
     * @return array<int, array<string, mixed>>
     */
    public function obtenerVuelosCheckin(): array
    {
        if (! $this->incluyeVuelo()) {
            return [];
        }

        $this->loadMissing(['vuelo.origen', 'vuelo.destino', 'vuelo.escalas.origen', 'vuelo.escalas.llegada', 'paquete', 'oferta.paquete']);

        $snapshot = is_array($this->detalle_snapshot) ? $this->detalle_snapshot : [];
        $salidaInfo = $this->resolverFechaSalidaVuelo();
        $fechaBase = $salidaInfo['fecha'];
        $tramosConfirmados = collect(is_array($this->checkin_tramos) ? $this->checkin_tramos : [])
            ->keyBy('tramo_id');

        if ($this->vuelo) {
            $vuelo = $this->vuelo;
            $desfaseMinutos = ($fechaBase && $vuelo->fecha_salida)
                ? (int) $vuelo->fecha_salida->diffInMinutes($fechaBase, false)
                : 0;

            if ($vuelo->escalas->isNotEmpty()) {
                return $vuelo->escalas->map(function (VueloEscala $escala) use ($desfaseMinutos, $tramosConfirmados): array {
                    $tramoId = 'tramo-'.$escala->orden;
                    $salida = $escala->hora_salida?->copy()?->addMinutes($desfaseMinutos);
                    $llegada = $escala->hora_llegada?->copy()?->addMinutes($desfaseMinutos);
                    $horas = intdiv((int) $escala->duracion_tramo_minutos, 60);
                    $mins = (int) $escala->duracion_tramo_minutos % 60;

                    return [
                        'tramo_id' => $tramoId,
                        'orden' => (int) $escala->orden,
                        'codigo_vuelo' => $escala->numero_vuelo,
                        'aerolinea' => $escala->aerolinea_operadora,
                        'origen' => $escala->origen?->nombre ?? 'Origen',
                        'origen_iata' => $escala->origen?->codigo_iata ?? '',
                        'destino' => $escala->llegada?->nombre ?? 'Destino',
                        'destino_iata' => $escala->llegada?->codigo_iata ?? '',
                        'fecha_salida' => $salida,
                        'fecha_llegada' => $llegada,
                        'duracion_formateada' => "{$horas}h ".str_pad((string) $mins, 2, '0', STR_PAD_LEFT).'m',
                        'checkin_realizado' => $this->checkin_estado === 'realizado' || (bool) ($tramosConfirmados[$tramoId]['realizado'] ?? false),
                    ];
                })->values()->all();
            }

            $llegada = ($fechaBase && $vuelo->duracion_minutos)
                ? $fechaBase->copy()->addMinutes((int) $vuelo->duracion_minutos)
                : $vuelo->fecha_llegada?->copy()?->addMinutes($desfaseMinutos);

            return [[
                'tramo_id' => 'tramo-1',
                'orden' => 1,
                'codigo_vuelo' => $vuelo->codigo_vuelo,
                'aerolinea' => $vuelo->aerolinea,
                'origen' => $vuelo->origen?->nombre ?? ($snapshot['origen'] ?? 'Origen'),
                'origen_iata' => $vuelo->origen?->codigo_iata ?? ($snapshot['origen_iata'] ?? ''),
                'destino' => $vuelo->destino?->nombre ?? ($snapshot['destino'] ?? 'Destino'),
                'destino_iata' => $vuelo->destino?->codigo_iata ?? ($snapshot['destino_iata'] ?? ''),
                'fecha_salida' => $fechaBase,
                'fecha_llegada' => $llegada,
                'duracion_formateada' => $vuelo->duracion_formateada,
                'checkin_realizado' => $this->checkin_estado === 'realizado' || (bool) ($tramosConfirmados['tramo-1']['realizado'] ?? false),
            ]];
        }

        if (! empty($snapshot['escalas']) && is_array($snapshot['escalas'])) {
            return collect($snapshot['escalas'])->values()->map(function (array $esc, int $idx) use ($tramosConfirmados): array {
                $orden = (int) ($esc['orden'] ?? ($idx + 1));
                $tramoId = 'tramo-'.$orden;

                return [
                    'tramo_id' => $tramoId,
                    'orden' => $orden,
                    'codigo_vuelo' => (string) ($esc['numero_vuelo'] ?? ($snapshot['codigo_vuelo'] ?? 'WT-'.str_pad((string) $this->id, 4, '0', STR_PAD_LEFT))),
                    'aerolinea' => (string) ($esc['aerolinea_operadora'] ?? 'World Travel Airlines'),
                    'origen' => (string) ($esc['origen'] ?? 'Lima'),
                    'origen_iata' => (string) ($esc['origen_iata'] ?? ''),
                    'destino' => (string) ($esc['llegada'] ?? 'Destino'),
                    'destino_iata' => (string) ($esc['llegada_iata'] ?? ''),
                    'fecha_salida' => ! empty($esc['hora_salida']) ? Carbon::parse((string) $esc['hora_salida']) : null,
                    'fecha_llegada' => ! empty($esc['hora_llegada']) ? Carbon::parse((string) $esc['hora_llegada']) : null,
                    'duracion_formateada' => isset($esc['duracion_tramo_minutos'])
                        ? intdiv((int) $esc['duracion_tramo_minutos'], 60).'h '.str_pad((string) ((int) $esc['duracion_tramo_minutos'] % 60), 2, '0', STR_PAD_LEFT).'m'
                        : null,
                    'checkin_realizado' => $this->checkin_estado === 'realizado' || (bool) ($tramosConfirmados[$tramoId]['realizado'] ?? false),
                ];
            })->all();
        }

        $paqueteRef = $this->paquete ?? $this->oferta?->paquete;
        $codigo = (string) ($snapshot['codigo_vuelo'] ?? ('WT-'.str_pad((string) ($paqueteRef?->id ? $paqueteRef->id + 100 : $this->id), 4, '0', STR_PAD_LEFT)));
        $origen = (string) ($snapshot['origen'] ?? 'Lima');
        $origenIata = (string) ($snapshot['origen_iata'] ?? 'LIM');
        $destino = (string) ($snapshot['destino'] ?? ($paqueteRef?->destino ?? 'Destino'));
        $destinoIata = (string) ($snapshot['destino_iata'] ?? ($paqueteRef?->destinoRel?->codigo_iata ?? strtoupper(substr(preg_replace('/[^A-Za-z]/', '', $destino) ?: 'DES', 0, 3))));

        return [[
            'tramo_id' => 'tramo-1',
            'orden' => 1,
            'codigo_vuelo' => $codigo,
            'aerolinea' => (string) ($snapshot['aerolinea'] ?? 'World Travel Airlines'),
            'origen' => $origen,
            'origen_iata' => $origenIata,
            'destino' => $destino,
            'destino_iata' => $destinoIata,
            'fecha_salida' => $fechaBase,
            'fecha_llegada' => null,
            'duracion_formateada' => $snapshot['duracion'] ?? null,
            'checkin_realizado' => $this->checkin_estado === 'realizado' || (bool) ($tramosConfirmados['tramo-1']['realizado'] ?? false),
        ]];
    }

    /**
     * Evalúa de forma centralizada si la reserva cumple todas las condiciones
     * para ejecutar el check-in de vuelo.
     *
     * @return array{
     *   incluye_vuelo: bool,
     *   elegible: bool,
     *   ya_realizado: bool,
     *   modo_demo: bool,
     *   motivo: string,
     *   etiqueta: string,
     *   contador_texto: string,
     *   dias_para_vuelo: ?int,
     *   dias_para_habilitar: ?int,
     *   horas_para_habilitar: ?int,
     *   mensaje: string,
     *   fecha_salida: ?Carbon,
     *   disponible_desde: ?Carbon
     * }
     */
    public function evaluarElegibilidadCheckin(): array
    {
        $this->loadMissing(['paquete', 'oferta.paquete', 'vuelo', 'pagos']);

        if (! $this->incluyeVuelo()) {
            return [
                'incluye_vuelo' => false,
                'elegible' => false,
                'ya_realizado' => false,
                'modo_demo' => false,
                'motivo' => 'no_incluye_vuelo',
                'etiqueta' => 'Sin vuelo incluido',
                'contador_texto' => 'No aplica',
                'dias_para_vuelo' => null,
                'dias_para_habilitar' => null,
                'horas_para_habilitar' => null,
                'mensaje' => 'Esta reserva no incluye servicio de vuelo aéreo, por lo que no requiere check-in.',
                'fecha_salida' => null,
                'disponible_desde' => null,
            ];
        }

        if ($this->estado === 'cancelada') {
            return [
                'incluye_vuelo' => true,
                'elegible' => false,
                'ya_realizado' => false,
                'modo_demo' => false,
                'motivo' => 'cancelada',
                'etiqueta' => 'Reserva cancelada',
                'contador_texto' => 'Cancelada',
                'dias_para_vuelo' => null,
                'dias_para_habilitar' => null,
                'horas_para_habilitar' => null,
                'mensaje' => 'No es posible realizar check-in en una reserva cancelada.',
                'fecha_salida' => null,
                'disponible_desde' => null,
            ];
        }

        if ($this->estado !== 'confirmada') {
            return [
                'incluye_vuelo' => true,
                'elegible' => false,
                'ya_realizado' => false,
                'modo_demo' => false,
                'motivo' => 'reserva_no_confirmada',
                'etiqueta' => 'Pendiente de confirmación y pago',
                'contador_texto' => 'Requiere pago',
                'dias_para_vuelo' => null,
                'dias_para_habilitar' => null,
                'horas_para_habilitar' => null,
                'mensaje' => 'La reserva debe estar confirmada y pagada antes de realizar el check-in.',
                'fecha_salida' => null,
                'disponible_desde' => null,
            ];
        }

        if (! $this->tienePagoAprobado()) {
            return [
                'incluye_vuelo' => true,
                'elegible' => false,
                'ya_realizado' => false,
                'modo_demo' => false,
                'motivo' => 'pago_pendiente',
                'etiqueta' => 'Pago requerido',
                'contador_texto' => 'Requiere pago',
                'dias_para_vuelo' => null,
                'dias_para_habilitar' => null,
                'horas_para_habilitar' => null,
                'mensaje' => 'El pago de esta reserva aún no está aprobado. Completa el pago para habilitar el check-in.',
                'fecha_salida' => null,
                'disponible_desde' => null,
            ];
        }

        $salidaInfo = $this->resolverFechaSalidaVuelo();
        $fechaSalida = $salidaInfo['fecha'];
        $tieneHoraExacta = $salidaInfo['tiene_hora_exacta'];
        $ventanaHoras = max(1, (int) config('checkin.ventana_horas', 48));
        $disponibleDesde = $fechaSalida
            ? ($tieneHoraExacta
                ? $fechaSalida->copy()->subHours($ventanaHoras)
                : $fechaSalida->copy()->startOfDay()->subHours($ventanaHoras))
            : null;

        if ($this->checkin_estado === 'realizado') {
            return [
                'incluye_vuelo' => true,
                'elegible' => false,
                'ya_realizado' => true,
                'modo_demo' => false,
                'motivo' => 'ya_realizado',
                'etiqueta' => 'Check-in realizado',
                'contador_texto' => 'Check-in realizado',
                'dias_para_vuelo' => $fechaSalida ? max(0, (int) now()->startOfDay()->diffInDays($fechaSalida->copy()->startOfDay(), false)) : null,
                'dias_para_habilitar' => 0,
                'horas_para_habilitar' => 0,
                'mensaje' => 'Check-in completado el '.($this->checkin_realizado_en?->format('d/m/Y H:i') ?? 'registro confirmado').'.',
                'fecha_salida' => $fechaSalida,
                'disponible_desde' => $disponibleDesde,
            ];
        }

        if (! $fechaSalida) {
            return [
                'incluye_vuelo' => true,
                'elegible' => false,
                'ya_realizado' => false,
                'modo_demo' => false,
                'motivo' => 'sin_fecha',
                'etiqueta' => 'Fecha pendiente',
                'contador_texto' => 'Fecha pendiente',
                'dias_para_vuelo' => null,
                'dias_para_habilitar' => null,
                'horas_para_habilitar' => null,
                'mensaje' => 'El vuelo asociado aún no cuenta con una fecha y hora de salida válidas.',
                'fecha_salida' => null,
                'disponible_desde' => null,
            ];
        }

        $ahora = now();
        $fechaLimiteSalida = $tieneHoraExacta
            ? $fechaSalida
            : $fechaSalida->copy()->endOfDay();

        if ($fechaLimiteSalida->lt($ahora)) {
            if ($this->enModoDemoCheckin()) {
                return [
                    'incluye_vuelo' => true,
                    'elegible' => true,
                    'ya_realizado' => false,
                    'modo_demo' => true,
                    'motivo' => 'elegible',
                    'etiqueta' => 'Check-in disponible (Modo Demo)',
                    'contador_texto' => 'Disponible ahora',
                    'dias_para_vuelo' => 0,
                    'dias_para_habilitar' => 0,
                    'horas_para_habilitar' => 0,
                    'mensaje' => 'Check-in habilitado mediante modo demostración controlado sin modificar la fecha real del vuelo.',
                    'fecha_salida' => $fechaSalida,
                    'disponible_desde' => $disponibleDesde,
                ];
            }

            return [
                'incluye_vuelo' => true,
                'elegible' => false,
                'ya_realizado' => false,
                'modo_demo' => false,
                'motivo' => 'vuelo_pasado',
                'etiqueta' => 'Check-in cerrado',
                'contador_texto' => 'Vuelo finalizado',
                'dias_para_vuelo' => 0,
                'dias_para_habilitar' => null,
                'horas_para_habilitar' => null,
                'mensaje' => 'La fecha de salida del vuelo ('.$fechaSalida->format('d/m/Y H:i').') ya transcurrió.',
                'fecha_salida' => $fechaSalida,
                'disponible_desde' => $disponibleDesde,
            ];
        }

        $diasParaVuelo = max(0, (int) $ahora->copy()->startOfDay()->diffInDays($fechaSalida->copy()->startOfDay(), false));

        if ($ahora->lt($disponibleDesde)) {
            if ($this->enModoDemoCheckin()) {
                return [
                    'incluye_vuelo' => true,
                    'elegible' => true,
                    'ya_realizado' => false,
                    'modo_demo' => true,
                    'motivo' => 'elegible',
                    'etiqueta' => 'Check-in disponible (Modo Demo)',
                    'contador_texto' => 'Disponible ahora',
                    'dias_para_vuelo' => $diasParaVuelo,
                    'dias_para_habilitar' => 0,
                    'horas_para_habilitar' => 0,
                    'mensaje' => 'Check-in habilitado mediante modo demostración controlado (ventana normal desde el '.$disponibleDesde->format('d/m/Y H:i').').',
                    'fecha_salida' => $fechaSalida,
                    'disponible_desde' => $disponibleDesde,
                ];
            }

            $horasParaHabilitar = max(1, (int) ceil($ahora->diffInMinutes($disponibleDesde) / 60));
            $diasParaHabilitar = $horasParaHabilitar < 24
                ? 0
                : max(1, (int) ceil($horasParaHabilitar / 24));
            $contadorTexto = $diasParaHabilitar === 0
                ? ($horasParaHabilitar === 1 ? 'Falta 1 hora' : "Faltan {$horasParaHabilitar} horas")
                : ($diasParaHabilitar === 1 ? 'Falta 1 día' : "Faltan {$diasParaHabilitar} días");

            return [
                'incluye_vuelo' => true,
                'elegible' => false,
                'ya_realizado' => false,
                'modo_demo' => false,
                'motivo' => 'fuera_de_periodo',
                'etiqueta' => $contadorTexto,
                'contador_texto' => $contadorTexto,
                'dias_para_vuelo' => $diasParaVuelo,
                'dias_para_habilitar' => $diasParaHabilitar,
                'horas_para_habilitar' => $horasParaHabilitar,
                'mensaje' => "Tu viaje sale en {$diasParaVuelo} día(s) ({$fechaSalida->format('d/m/Y')}). El check-in se habilita {$ventanaHoras} horas antes ({$disponibleDesde->format('d/m/Y H:i')}). {$contadorTexto} para habilitarse.",
                'fecha_salida' => $fechaSalida,
                'disponible_desde' => $disponibleDesde,
            ];
        }

        $contadorDisponible = $fechaSalida->isToday()
            ? ('Disponible ahora · Sale hoy'.($tieneHoraExacta ? ' ('.$fechaSalida->format('H:i').')' : ''))
            : ($fechaSalida->isTomorrow() ? 'Disponible ahora · Sale mañana' : 'Disponible ahora');

        return [
            'incluye_vuelo' => true,
            'elegible' => true,
            'ya_realizado' => false,
            'modo_demo' => false,
            'motivo' => 'elegible',
            'etiqueta' => 'Check-in disponible',
            'contador_texto' => $contadorDisponible,
            'dias_para_vuelo' => $diasParaVuelo,
            'dias_para_habilitar' => 0,
            'horas_para_habilitar' => 0,
            'mensaje' => 'Tu vuelo está dentro del periodo habilitado (48h antes) para elegir tus asientos y confirmar el check-in.',
            'fecha_salida' => $fechaSalida,
            'disponible_desde' => $disponibleDesde,
        ];
    }
}
