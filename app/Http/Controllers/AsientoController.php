<?php

namespace App\Http\Controllers;

use App\Models\Reserva;
use App\Models\ReservaPasajero;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class AsientoController extends Controller
{
    /**
     * Muestra la interfaz de selección de asientos exclusivamente para el proceso de Check-in.
     */
    public function index(Request $request): View|RedirectResponse
    {
        $reservaId = $request->query('reserva_id');

        if (empty($reservaId)) {
            return redirect()
                ->route('dashboard')
                ->with('info', 'La selección de asientos se realiza exclusivamente durante el Check-in de una reserva confirmada (48 horas antes del vuelo).');
        }

        $user = auth()->user();
        $reserva = Reserva::with([
            'paquete',
            'oferta.paquete',
            'vuelo.origen',
            'vuelo.destino',
            'vuelo.escalas.origen',
            'vuelo.escalas.llegada',
            'pasajeros',
            'pagos',
        ])->findOrFail((int) $reservaId);

        if ($user && ! $user->esAdmin() && (int) $reserva->user_id !== (int) $user->id) {
            abort(403, 'No tienes permiso para acceder a esta reserva.');
        }

        $elegibilidad = $reserva->evaluarElegibilidadCheckin();
        if ($elegibilidad['ya_realizado'] || ! $elegibilidad['elegible']) {
            return redirect()
                ->route('checkin.show', $reserva->id)
                ->with('error', $elegibilidad['mensaje']);
        }

        $tramos = $reserva->obtenerVuelosCheckin();
        $tramoPrincipal = $tramos[0] ?? null;

        $origenTexto = $tramoPrincipal
            ? trim($tramoPrincipal['origen'].($tramoPrincipal['origen_iata'] ? " ({$tramoPrincipal['origen_iata']})" : ''))
            : 'Lima (LIM)';
        $destinoTexto = $tramoPrincipal
            ? trim($tramoPrincipal['destino'].($tramoPrincipal['destino_iata'] ? " ({$tramoPrincipal['destino_iata']})" : ''))
            : ($reserva->paquete?->destino ?? 'Destino');

        $vuelo = (object) [
            'id' => $reserva->vuelo_id ?: $reserva->id,
            'avion' => $tramoPrincipal['aerolinea'] ?? 'World Travel Airlines',
            'origen' => $origenTexto,
            'destino' => $destinoTexto,
            'numero' => $tramoPrincipal['codigo_vuelo'] ?? ('WT-'.str_pad((string) $reserva->id, 4, '0', STR_PAD_LEFT)),
            'precio_base' => 0.00,
        ];

        $pasajeros = [];
        if ($reserva->pasajeros->isNotEmpty()) {
            foreach ($reserva->pasajeros as $index => $p) {
                $pasajeros[] = [
                    'id' => $p->id,
                    'nombre' => $p->nombre,
                    'codigo' => 'P'.($index + 1),
                    'asiento' => $p->asiento,
                    'tipo_asiento' => $p->tipo_asiento ?: 'std',
                    'tipo_asiento_label' => $p->nombreTipoAsiento(),
                ];
            }
        } else {
            for ($i = 1; $i <= $reserva->num_pasajeros; $i++) {
                $pasajeros[] = [
                    'id' => null,
                    'nombre' => "Pasajero $i",
                    'codigo' => "P$i",
                    'asiento' => null,
                    'tipo_asiento' => 'std',
                    'tipo_asiento_label' => 'Normal',
                ];
            }
        }

        $adultos = count($pasajeros);
        $menores = 0;
        $infantes = 0;

        $asientosOcupados = ['1A', '2C', '3D', '12A', '14F', '15D', '18J', '22C', '24L', '27H', '30A', '30C', '33F'];
        $asientosEnBD = ReservaPasajero::where('reserva_id', '!=', $reserva->id)
            ->whereNotNull('asiento')
            ->where('asiento', '!=', '')
            ->pluck('asiento')
            ->all();
        $asientosOcupados = array_values(array_unique(array_merge($asientosOcupados, $asientosEnBD)));

        $baseTotal = 0.0;
        $tarifas = ['xl' => 0, 'biz' => 0];
        $moneda = 'USD';

        return view('asientos', compact(
            'vuelo',
            'reserva',
            'pasajeros',
            'adultos',
            'menores',
            'infantes',
            'asientosOcupados',
            'tarifas',
            'baseTotal',
            'moneda'
        ));
    }

    /**
     * Guarda los asientos seleccionados dentro del proceso de Check-in y regresa a confirmar el Check-in.
     */
    public function guardar(Request $request): RedirectResponse
    {
        $reservaId = $request->input('reserva_id');

        if (empty($reservaId)) {
            return redirect()
                ->route('dashboard')
                ->with('error', 'La selección de asientos solo está disponible durante el Check-in de una reserva confirmada.');
        }

        $asientos = $request->input('asientos', []);
        $asientosLimpios = is_array($asientos)
            ? array_values(array_filter(array_map(fn ($v): string => strtoupper(trim((string) $v)), $asientos)))
            : [];
        $asientosStr = implode(', ', $asientosLimpios);

        if (count($asientosLimpios) !== count(array_unique($asientosLimpios))) {
            return redirect()
                ->route('asientos.index', ['reserva_id' => $reservaId])
                ->with('error', 'No puedes asignar el mismo asiento a dos pasajeros.');
        }

        $user = auth()->user();
        $reserva = Reserva::with(['pasajeros', 'paquete', 'oferta.paquete', 'vuelo', 'pagos'])->findOrFail((int) $reservaId);

        if ($user && ! $user->esAdmin() && (int) $reserva->user_id !== (int) $user->id) {
            abort(403);
        }

        $elegibilidad = $reserva->evaluarElegibilidadCheckin();
        if ($elegibilidad['ya_realizado'] || ! $elegibilidad['elegible']) {
            return redirect()
                ->route('checkin.show', $reserva->id)
                ->with('error', $elegibilidad['mensaje']);
        }

        $catalogoTipos = ReservaPasajero::catalogoTiposAsiento();

        if ($reserva->pasajeros->isNotEmpty()) {
            $asignaciones = [];

            foreach ($reserva->pasajeros as $index => $pasajero) {
                if (! isset($asientos[$index]) || trim((string) $asientos[$index]) === '') {
                    continue;
                }

                $codigo = strtoupper(trim((string) $asientos[$index]));
                $claseSeat = ReservaPasajero::claseDeAsiento($codigo);
                $tipoContratado = $pasajero->tipo_asiento ?: 'std';

                if ($claseSeat === null) {
                    return redirect()
                        ->route('asientos.index', ['reserva_id' => $reserva->id])
                        ->with('error', "El asiento {$codigo} no existe en el mapa del avión.");
                }

                if ($claseSeat !== $tipoContratado) {
                    $nombreContratado = $catalogoTipos[$tipoContratado]['nombre'] ?? $tipoContratado;
                    $nombreSeat = $catalogoTipos[$claseSeat]['nombre'] ?? $claseSeat;

                    return redirect()
                        ->route('asientos.index', ['reserva_id' => $reserva->id])
                        ->with('error', "{$pasajero->nombre} contrató categoría {$nombreContratado} y no puede seleccionar un asiento {$nombreSeat} ({$codigo}).");
                }

                $asignaciones[] = ['pasajero' => $pasajero, 'codigo' => $codigo];
            }

            foreach ($asignaciones as $item) {
                $item['pasajero']->asiento = $item['codigo'];
                $item['pasajero']->save();
            }
        } else {
            foreach ($asientosLimpios as $index => $asientoCodigo) {
                $claseSeat = ReservaPasajero::claseDeAsiento($asientoCodigo);
                if ($claseSeat === null) {
                    return redirect()
                        ->route('asientos.index', ['reserva_id' => $reserva->id])
                        ->with('error', "El asiento {$asientoCodigo} no existe en el mapa del avión.");
                }
                if ($claseSeat !== 'std') {
                    return redirect()
                        ->route('asientos.index', ['reserva_id' => $reserva->id])
                        ->with('error', "Solo puedes seleccionar asientos de categoría Normal ({$asientoCodigo} corresponde a {$claseSeat}).");
                }
            }

            foreach ($asientosLimpios as $index => $asientoCodigo) {
                ReservaPasajero::create([
                    'reserva_id' => $reserva->id,
                    'es_titular' => $index === 0,
                    'nombre' => $user ? $user->name : 'Pasajero '.($index + 1),
                    'documento' => $user?->dni ?? ('DOC-'.rand(10000000, 99999999)),
                    'tipo_asiento' => 'std',
                    'precio_asiento' => 0,
                    'asiento' => strtoupper($asientoCodigo),
                ]);
            }
        }

        if ($asientosStr !== '') {
            $reserva->asientos = $asientosStr;
            $reserva->save();
        }

        return redirect()
            ->route('checkin.show', $reserva->id)
            ->with('success', "¡Asientos seleccionados ({$asientosStr})! Verifica los documentos de los viajeros y presiona Confirmar check-in para finalizar.");
    }
}
