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
                ];
            }
        } else {
            for ($i = 1; $i <= $reserva->num_pasajeros; $i++) {
                $pasajeros[] = [
                    'id' => null,
                    'nombre' => "Pasajero $i",
                    'codigo' => "P$i",
                    'asiento' => null,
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
        $asientosLimpios = is_array($asientos) ? array_values(array_filter(array_map('trim', $asientos))) : [];
        $asientosStr = implode(', ', $asientosLimpios);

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

        if ($reserva->pasajeros->isNotEmpty()) {
            foreach ($reserva->pasajeros as $index => $pasajero) {
                if (isset($asientos[$index]) && trim((string) $asientos[$index]) !== '') {
                    $pasajero->asiento = strtoupper(trim((string) $asientos[$index]));
                    $pasajero->save();
                }
            }
        } else {
            foreach ($asientosLimpios as $index => $asientoCodigo) {
                ReservaPasajero::create([
                    'reserva_id' => $reserva->id,
                    'es_titular' => $index === 0,
                    'nombre' => $user ? $user->name : 'Pasajero '.($index + 1),
                    'documento' => $user?->dni ?? ('DOC-'.rand(10000000, 99999999)),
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
