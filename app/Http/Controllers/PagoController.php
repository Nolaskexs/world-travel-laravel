<?php

namespace App\Http\Controllers;

use App\Models\Pago;
use App\Models\Reserva;
use App\Models\ReservaPasajero;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class PagoController extends Controller
{
    private function verificarCliente(Reserva $reserva): void
    {
        $user = Auth::user();
        abort_unless(
            $user && ($user->esAdmin() || ((int) $reserva->user_id === (int) $user->id)),
            403
        );
    }

    private function resolverServicioResumen(Reserva $reserva): object
    {
        $reserva->loadMissing(['paquete', 'oferta.paquete', 'alojamiento', 'vuelo.origen', 'vuelo.destino']);

        if ($reserva->paquete) {
            return $reserva->paquete;
        }

        if ($reserva->oferta?->paquete) {
            $paqueteOferta = $reserva->oferta->paquete;

            return (object) [
                'titulo' => $reserva->oferta->titulo ?: $paqueteOferta->titulo,
                'destino' => $paqueteOferta->destino,
                'moneda' => $paqueteOferta->moneda ?: 'USD',
                'incluye_hotel' => (bool) $paqueteOferta->incluye_hotel,
                'incluye_vuelo' => (bool) $paqueteOferta->incluye_vuelo,
                'incluye_tour' => (bool) $paqueteOferta->incluye_tour,
            ];
        }

        if ($reserva->alojamiento) {
            return (object) [
                'titulo' => $reserva->alojamiento->nombre,
                'destino' => $reserva->alojamiento->ubicacion ?: 'Alojamiento',
                'moneda' => $reserva->moneda ?: 'USD',
                'incluye_hotel' => true,
                'incluye_vuelo' => false,
                'incluye_tour' => false,
            ];
        }

        if ($reserva->vuelo) {
            $origen = $reserva->vuelo->origen?->nombre ?? 'Origen';
            $destino = $reserva->vuelo->destino?->nombre ?? 'Destino';

            return (object) [
                'titulo' => $reserva->detalle_servicio ?: "Vuelo {$reserva->vuelo->codigo_vuelo}",
                'destino' => "{$origen} → {$destino}",
                'moneda' => $reserva->vuelo->moneda ?: 'USD',
                'incluye_hotel' => false,
                'incluye_vuelo' => true,
                'incluye_tour' => false,
            ];
        }

        return (object) [
            'titulo' => $reserva->detalle_servicio ?: "Reserva #{$reserva->id}",
            'destino' => 'World Travel',
            'moneda' => $reserva->moneda ?: 'USD',
            'incluye_hotel' => null,
            'incluye_vuelo' => null,
            'incluye_tour' => null,
        ];
    }

    public function show(Reserva $reserva): View
    {
        $this->verificarCliente($reserva);
        $reserva->loadMissing('pasajeros');

        $paquete = $this->resolverServicioResumen($reserva);
        $moneda = strtoupper($paquete->moneda ?: 'USD');
        $incluyeVuelo = $reserva->incluyeVuelo();
        $disponibilidadVuelo = $reserva->evaluarDisponibilidadVuelo();
        $vueloDisponible = $disponibilidadVuelo['disponible'];
        $avisoVueloNoDisponible = $disponibilidadVuelo['mensaje'];
        $tiposAsiento = ReservaPasajero::catalogoTiposAsiento();
        $suplementoAsientos = round((float) $reserva->pasajeros->sum('precio_asiento'), 2);
        $montoBase = max(0, round((float) $reserva->total - $suplementoAsientos, 2));

        $pagos = Pago::where('reserva_id', $reserva->id)
            ->latest()
            ->get();

        $pagoAprobado = $pagos->first(
            fn ($pago) => $pago->estado === 'aprobado'
                && $pago->proveedor === 'simulador'
        );

        $intentoId = (string) Str::uuid();

        return view('pagos.checkout', compact(
            'reserva',
            'paquete',
            'moneda',
            'incluyeVuelo',
            'vueloDisponible',
            'avisoVueloNoDisponible',
            'tiposAsiento',
            'suplementoAsientos',
            'montoBase',
            'pagos',
            'pagoAprobado',
            'intentoId'
        ));
    }

    public function simular(
        Request $request,
        Reserva $reserva
    ): RedirectResponse {
        // No permitir simulaciones fuera de entornos locales o de prueba.
        abort_unless(app()->environment(['local', 'testing']), 404);

        $this->verificarCliente($reserva);

        $reserva->loadMissing(['paquete', 'oferta.paquete', 'vuelo']);
        $disponibilidad = $reserva->evaluarDisponibilidadVuelo();
        if (! $disponibilidad['disponible']) {
            return redirect()
                ->route('pagos.show', $reserva->id)
                ->withErrors(['vuelo' => $disponibilidad['mensaje']]);
        }

        $catalogoTipos = ReservaPasajero::catalogoTiposAsiento();

        $datos = $request->validate([
            'metodo' => [
                'required',
                Rule::in([
                    'tarjeta',
                    'yape',
                    'plin',
                    'transferencia',
                ]),
            ],
            'resultado' => [
                'required',
                Rule::in(['aprobado', 'rechazado']),
            ],
            'intento_id' => 'required|uuid',
            'tipos_asiento' => 'nullable|array',
            'tipos_asiento.*' => [
                'required',
                Rule::in(array_keys($catalogoTipos)),
            ],
        ]);

        $pago = DB::transaction(function () use ($reserva, $datos, $catalogoTipos) {
            $reservaActual = Reserva::whereKey($reserva->id)
                ->with('pasajeros')
                ->lockForUpdate()
                ->firstOrFail();

            $this->verificarCliente($reservaActual);

            // Evitar procesar dos veces el mismo formulario.
            $existente = Pago::where(
                'clave_idempotencia',
                $datos['intento_id']
            )->first();

            if ($existente) {
                return $existente;
            }

            // Evitar otra operación sobre una reserva pagada.
            $aprobado = Pago::where(
                'reserva_id',
                $reservaActual->id
            )
                ->where('estado', 'aprobado')
                ->first();

            if ($aprobado) {
                return $aprobado;
            }

            abort_unless(
                $reservaActual->estado === 'pendiente',
                409,
                'Esta reserva no está pendiente.'
            );

            $tiposSeleccionados = $datos['tipos_asiento'] ?? [];

            if ($reservaActual->incluyeVuelo() && $tiposSeleccionados !== []) {
                $suplementoAnterior = round((float) $reservaActual->pasajeros->sum('precio_asiento'), 2);
                $montoBase = max(0, round((float) $reservaActual->total - $suplementoAnterior, 2));

                if ($reservaActual->pasajeros->isEmpty()) {
                    $cantidad = max(1, (int) $reservaActual->num_pasajeros);
                    for ($i = 0; $i < $cantidad; $i++) {
                        $clave = 'new_'.$i;
                        $tipo = $tiposSeleccionados[$clave] ?? 'std';
                        $precio = (float) ($catalogoTipos[$tipo]['precio'] ?? 0);

                        $reservaActual->pasajeros()->create([
                            'nombre' => $reservaActual->user?->name && $i === 0 ? $reservaActual->user->name : 'Pasajero '.($i + 1),
                            'documento' => $i === 0 && $reservaActual->user?->dni ? $reservaActual->user->dni : ('DOC-'.str_pad((string) ($reservaActual->id * 100 + $i + 1), 8, '0', STR_PAD_LEFT)),
                            'es_titular' => $i === 0,
                            'tipo_asiento' => $tipo,
                            'precio_asiento' => $precio,
                        ]);
                    }
                    $reservaActual->load('pasajeros');
                } else {
                    foreach ($reservaActual->pasajeros as $pasajero) {
                        $clave = (string) $pasajero->id;
                        if (array_key_exists($clave, $tiposSeleccionados)) {
                            $tipo = $tiposSeleccionados[$clave];
                            $precio = (float) ($catalogoTipos[$tipo]['precio'] ?? 0);

                            $pasajero->update([
                                'tipo_asiento' => $tipo,
                                'precio_asiento' => $precio,
                            ]);
                        }
                    }
                    $reservaActual->load('pasajeros');
                }

                $suplementoNuevo = round((float) $reservaActual->pasajeros->sum('precio_asiento'), 2);
                $reservaActual->total = round($montoBase + $suplementoNuevo, 2);
                $reservaActual->save();
            }

            $paquete = $this->resolverServicioResumen($reservaActual);

            $moneda = strtoupper($paquete->moneda ?: 'USD');

            $pago = Pago::create([
                'reserva_id' => $reservaActual->id,
                'proveedor' => 'simulador',
                'metodo' => $datos['metodo'],
                'monto_original' => $reservaActual->total,
                'moneda_original' => $moneda,
                'monto' => $reservaActual->total,
                'moneda' => $moneda,
                'tipo_cambio' => 1,
                'estado' => $datos['resultado'],
                'clave_idempotencia' => $datos['intento_id'],
                'verificado_en' => $datos['resultado'] === 'aprobado'
                    ? now()
                    : null,
            ]);

            if ($datos['resultado'] === 'aprobado') {
                $reservaActual->update([
                    'estado' => 'confirmada',
                ]);
            }

            return $pago;
        });

        if (
            $pago->estado === 'aprobado'
            && $pago->proveedor === 'simulador'
        ) {
            return redirect()->route(
                'pagos.comprobante',
                $pago->id
            );
        }

        return redirect()
            ->route('pagos.show', $reserva->id)
            ->with(
                'error',
                'Pago rechazado en la simulación. Puedes intentar nuevamente.'
            );
    }

    public function comprobante(Pago $pago): View
    {
        abort_unless($pago->proveedor === 'simulador', 404);
        abort_unless($pago->estado === 'aprobado', 404);

        $reserva = Reserva::with('pasajeros')->findOrFail($pago->reserva_id);

        $this->verificarCliente($reserva);

        $paquete = $this->resolverServicioResumen($reserva);
        $tiposAsiento = ReservaPasajero::catalogoTiposAsiento();

        return view('pagos.comprobante', compact(
            'pago',
            'reserva',
            'paquete',
            'tiposAsiento'
        ));
    }
}
