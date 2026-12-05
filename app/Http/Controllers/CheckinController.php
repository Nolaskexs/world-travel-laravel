<?php

namespace App\Http\Controllers;

use App\Models\Reserva;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class CheckinController extends Controller
{
    private function verificarPropietario(Reserva $reserva): void
    {
        $user = Auth::user();

        abort_unless(
            $user && ($user->esAdmin() || (int) $reserva->user_id === (int) $user->id),
            403,
            'No tienes permiso para acceder al check-in de esta reserva.'
        );
    }

    /**
     * Mostrar la pantalla de check-in de vuelo para una reserva del cliente.
     */
    public function show(Reserva $reserva): View
    {
        $this->verificarPropietario($reserva);

        $reserva->loadMissing([
            'paquete',
            'oferta.paquete',
            'vuelo.origen',
            'vuelo.destino',
            'vuelo.escalas.origen',
            'vuelo.escalas.llegada',
            'alojamiento',
            'pasajeros',
            'pagos',
        ]);

        $elegibilidad = $reserva->evaluarElegibilidadCheckin();
        $tramos = $reserva->obtenerVuelosCheckin();
        $pagoAprobado = $reserva->pagoAprobado();

        return view('checkin.show', compact(
            'reserva',
            'elegibilidad',
            'tramos',
            'pagoAprobado'
        ));
    }

    /**
     * Confirmar y registrar el check-in de vuelo en la base de datos.
     */
    public function store(Request $request, Reserva $reserva): RedirectResponse
    {
        $this->verificarPropietario($reserva);

        $validated = $request->validate([
            'pasajeros' => ['nullable', 'array'],
            'pasajeros.*.tipo_documento' => ['nullable', 'in:DNI,Pasaporte,CE'],
            'pasajeros.*.documento' => ['required_with:pasajeros', 'string', 'min:4', 'max:30'],
            'pasajeros.*.nacionalidad' => ['nullable', 'string', 'max:60'],
            'tramos' => ['nullable', 'array'],
            'tramos.*' => ['string', 'max:30'],
            'acepta_condiciones' => ['accepted'],
        ], [
            'acepta_condiciones.accepted' => 'Debes confirmar que los datos de los pasajeros y documentos son correctos.',
            'pasajeros.*.documento.required_with' => 'El número de documento de cada pasajero es obligatorio.',
        ]);

        $resultado = DB::transaction(function () use ($reserva, $validated): array {
            $reservaActual = Reserva::with([
                'paquete',
                'oferta.paquete',
                'vuelo.origen',
                'vuelo.destino',
                'vuelo.escalas.origen',
                'vuelo.escalas.llegada',
                'pasajeros',
                'pagos',
            ])->whereKey($reserva->id)->lockForUpdate()->firstOrFail();

            $this->verificarPropietario($reservaActual);

            $elegibilidad = $reservaActual->evaluarElegibilidadCheckin();

            if ($elegibilidad['ya_realizado']) {
                return [
                    'ok' => false,
                    'mensaje' => 'El check-in de esta reserva ya fue realizado anteriormente y no puede repetirse.',
                ];
            }

            if (! $elegibilidad['elegible']) {
                return [
                    'ok' => false,
                    'mensaje' => $elegibilidad['mensaje'],
                ];
            }

            if ($reservaActual->pasajeros->isEmpty() || $reservaActual->pasajeros->contains(fn ($p) => empty($p->asiento))) {
                return [
                    'ok' => false,
                    'mensaje' => 'Primero debes seleccionar los asientos de todos los pasajeros en el mapa del avión antes de confirmar el check-in.',
                ];
            }

            // Actualizar datos revisados/completados de los pasajeros sin alterar sus asientos elegidos
            $pasajerosInput = $validated['pasajeros'] ?? [];
            foreach ($reservaActual->pasajeros as $pasajero) {
                $datosPax = $pasajerosInput[$pasajero->id] ?? null;
                if (is_array($datosPax)) {
                    $pasajero->documento = trim((string) ($datosPax['documento'] ?? $pasajero->documento));
                    if (! empty($datosPax['tipo_documento'])) {
                        $pasajero->tipo_documento = (string) $datosPax['tipo_documento'];
                    }
                    if (array_key_exists('nacionalidad', $datosPax)) {
                        $nac = trim((string) ($datosPax['nacionalidad'] ?? ''));
                        $pasajero->nacionalidad = $nac !== '' ? $nac : $pasajero->nacionalidad;
                    }
                    $pasajero->save();
                }
            }

            $tramosDisponibles = $reservaActual->obtenerVuelosCheckin();
            $tramosSeleccionados = $validated['tramos'] ?? [];
            $ahora = now();

            $tramosRegistrados = collect($tramosDisponibles)->map(function (array $tramo) use ($tramosSeleccionados, $ahora): array {
                $confirmado = empty($tramosSeleccionados) || in_array($tramo['tramo_id'], $tramosSeleccionados, true);

                return [
                    'tramo_id' => $tramo['tramo_id'],
                    'orden' => $tramo['orden'],
                    'codigo_vuelo' => $tramo['codigo_vuelo'],
                    'ruta' => trim(($tramo['origen_iata'] ?: $tramo['origen']).' → '.($tramo['destino_iata'] ?: $tramo['destino'])),
                    'realizado' => $confirmado,
                    'realizado_en' => $confirmado ? $ahora->toIso8601String() : null,
                ];
            })->values()->all();

            $reservaActual->checkin_estado = 'realizado';
            $reservaActual->checkin_realizado_en = $ahora;
            $reservaActual->checkin_tramos = $tramosRegistrados;
            $reservaActual->save();

            return [
                'ok' => true,
                'mensaje' => '¡Check-in confirmado con éxito! Tus asientos asignados se mantienen registrados.',
            ];
        });

        if (! $resultado['ok']) {
            return redirect()
                ->route('checkin.show', $reserva)
                ->with('error', $resultado['mensaje']);
        }

        return redirect()
            ->route('checkin.show', $reserva)
            ->with('success', $resultado['mensaje']);
    }
}
