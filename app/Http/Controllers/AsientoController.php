<?php

namespace App\Http\Controllers;

use App\Models\Oferta;
use App\Models\Paquete;
use App\Models\Reserva;
use App\Models\ReservaPasajero;
use App\Models\Vuelo;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class AsientoController extends Controller
{
    /**
     * Muestra la interfaz de selección de asientos.
     * Funciona tanto para el Flujo de Compra como para el Check-in desde el Dashboard.
     */
    public function index(Request $request): View|RedirectResponse
    {
        $reservaId = $request->query('reserva_id');
        $reserva = null;
        $pasajeros = [];
        $asientosOcupados = ['1A', '2C', '3D', '12A', '14F', '15D', '18J', '22C', '24L', '27H', '30A', '30C', '33F'];

        // Si ya existe una reserva, redirigir al flujo dedicado de Check-in (sin cambio de asientos)
        if ($reservaId) {
            return redirect()->route('checkin.show', ['reserva' => $reservaId]);
        }

        // Flujo de compra nuevo (desde search.blade.php, paquete u oferta)
        $vueloId = $request->query('vuelo_id');
        $paqueteId = $request->query('paquete_id');
        $ofertaId = $request->query('oferta_id');
        $adultos = max(1, (int) $request->query('adultos', 1));
        $menores = max(0, (int) $request->query('menores', 0));
        $infantes = max(0, (int) $request->query('infantes', 0));
        $fechaViaje = $request->query('fecha_viaje', now()->addDays(7)->format('Y-m-d'));

        $vueloObj = null;
        if ($vueloId) {
            $vueloObj = Vuelo::with(['origen', 'destino'])->where('activo', true)->find($vueloId);
        }

        $paqueteObj = null;
        if ($paqueteId) {
            $paqueteObj = Paquete::find($paqueteId);
        } elseif ($ofertaId) {
            $ofertaObj = Oferta::with('paquete')->find($ofertaId);
            $paqueteObj = $ofertaObj?->paquete;
        }

        $qOrigin = $request->query('origin');
        $qDest = $request->query('destination');
        $qOrigIata = $request->query('origin_iata');
        $qDestIata = $request->query('destination_iata');
        $qCodigo = $request->query('codigo_vuelo');
        $qAerolinea = $request->query('aerolinea');
        $qPrecio = $request->query('precio');
        $qImpuestos = $request->query('impuestos');
        $qDuracion = $request->query('duracion');
        $qEscalas = $request->query('escalas');
        $qHoraSalida = $request->query('hora_salida');

        if ($vueloObj && $vueloObj->origen && $vueloObj->destino) {
            $origIata = $vueloObj->origen->codigo_iata ?? 'LIM';
            $destIata = $vueloObj->destino->codigo_iata ?? '';
            $origenTexto = "{$vueloObj->origen->nombre} ({$origIata})";
            $destinoTexto = $destIata ? "{$vueloObj->destino->nombre} ({$destIata})" : $vueloObj->destino->nombre;
            $codigoVuelo = $vueloObj->codigo_vuelo;
            $aerolinea = $vueloObj->aerolinea;
            $precioBase = (float) $vueloObj->precio_adulto;
            $impuestos = (float) $vueloObj->impuestos_tasas;
            $duracion = $vueloObj->duracion_formateada;
            $escalas = (int) $vueloObj->cantidad_escalas;
            $horaSalida = $qHoraSalida ?: $vueloObj->fecha_salida?->format('H:i');
        } elseif (! empty($qOrigin) && ! empty($qDest)) {
            $origenTexto = ! empty($qOrigIata) ? "{$qOrigin} ({$qOrigIata})" : $qOrigin;
            $destinoTexto = ! empty($qDestIata) ? "{$qDest} ({$qDestIata})" : $qDest;
            $codigoVuelo = ! empty($qCodigo) ? $qCodigo : 'WT-8183';
            $aerolinea = $qAerolinea ?: 'World Travel Airlines';
            $precioBase = $qPrecio ? (float) $qPrecio : 389.00;
            $impuestos = $qImpuestos ? (float) $qImpuestos : 0.0;
            $duracion = $qDuracion ?: null;
            $escalas = $qEscalas !== null ? (int) $qEscalas : 0;
            $horaSalida = $qHoraSalida ?: null;
        } elseif ($paqueteObj) {
            $origenTexto = 'Lima (LIM)';
            $destinoTexto = "{$paqueteObj->destino} ({$paqueteObj->pais})";
            $codigoVuelo = 'WT-'.($paqueteObj->id + 100);
            $aerolinea = 'World Travel Airlines';
            $precioBase = (float) $paqueteObj->precio;
            $impuestos = 0.0;
            $duracion = null;
            $escalas = 0;
            $horaSalida = null;
        } else {
            $origenTexto = 'Lima (LIM)';
            $destinoTexto = 'Tokio (HND)';
            $codigoVuelo = 'WT-8183';
            $aerolinea = 'World Travel Airlines';
            $precioBase = 1250.00;
            $impuestos = 0.0;
            $duracion = null;
            $escalas = 0;
            $horaSalida = null;
        }

        $vuelo = (object) [
            'id' => $vueloObj?->id,
            'avion' => $aerolinea,
            'origen' => $origenTexto,
            'destino' => $destinoTexto,
            'numero' => $codigoVuelo,
            'precio_base' => $precioBase,
            'impuestos' => $impuestos,
            'duracion' => $duracion,
            'escalas' => $escalas,
            'hora_salida' => $horaSalida,
        ];

        for ($i = 1; $i <= $adultos; $i++) {
            $pasajeros[] = ['id' => null, 'nombre' => "Adulto $i", 'codigo' => "A$i", 'asiento' => null];
        }
        for ($i = 1; $i <= $menores; $i++) {
            $pasajeros[] = ['id' => null, 'nombre' => "Menor $i",  'codigo' => "M$i", 'asiento' => null];
        }

        $baseTotal = $precioBase * count($pasajeros);

        $tarifas = ['xl' => 35, 'biz' => 120];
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
     * Procesa la selección de asientos:
     * - Si proviene de un Check-in: guarda los asientos en MySQL y vuelve al Dashboard.
     * - Si proviene del flujo de compra: redirige a la confirmación de reserva con los asientos seleccionados.
     */
    public function guardar(Request $request): RedirectResponse
    {
        $reservaId = $request->input('reserva_id');
        $asientos = $request->input('asientos', []); // array asociativo [0 => '12A', 1 => '12B']
        $asientosStr = is_array($asientos) ? implode(', ', array_filter($asientos)) : (string) $asientos;

        // ACCIÓN 1: Guardar Check-in en reserva existente
        if ($reservaId) {
            $user = auth()->user();
            $reserva = Reserva::with('pasajeros')->findOrFail($reservaId);

            if ($user && ! $user->esAdmin() && $reserva->user_id !== $user->id) {
                abort(403);
            }

            // Actualizar los asientos de los pasajeros
            if ($reserva->pasajeros->isNotEmpty()) {
                foreach ($reserva->pasajeros as $index => $pasajero) {
                    if (isset($asientos[$index])) {
                        $pasajero->asiento = $asientos[$index];
                        $pasajero->save();
                    }
                }
            } else {
                // Si la reserva no tenía pasajeros desglosados en reserva_pasajeros, crearlos
                foreach ($asientos as $index => $asientoCodigo) {
                    ReservaPasajero::create([
                        'reserva_id' => $reserva->id,
                        'nombre' => $user ? $user->name : 'Pasajero '.($index + 1),
                        'documento' => $user?->dni ?? ('DOC-'.rand(10000000, 99999999)),
                        'asiento' => $asientoCodigo,
                    ]);
                }
            }

            return redirect()
                ->route('dashboard')
                ->with('success', "¡Check-in realizado con éxito! Asientos asignados: {$asientosStr}.");
        }

        // ACCIÓN 2: Continuar al paso final de Confirmación y Pago
        $omitir = $request->boolean('omitir');
        if ($omitir) {
            $asientosStr = '';
        }
        $conTarifaAsientos = (! $omitir && $asientosStr !== '') ? '1' : null;

        $paqueteId = $request->input('paquete_id');
        $ofertaId = $request->input('oferta_id');

        // Las ofertas continúan en su propio formulario de confirmación
        if (! empty($ofertaId)) {
            $params = [
                'oferta_id' => $ofertaId,
                'fecha_viaje' => $request->input('fecha_viaje'),
                'num_pasajeros' => $request->input('num_pasajeros', count($asientos) ?: 1),
                'asientos' => $asientosStr,
                'con_tarifa_asientos' => $conTarifaAsientos,
            ];

            return redirect()->route('reservas.confirmar.ofertas', array_filter($params, fn ($v) => $v !== null && $v !== ''));
        }

        // Los paquetes conservan su ruta original de confirmación.
        if (! empty($paqueteId)) {
            $params = [
                'paquete_id' => $paqueteId,
                'vuelo_id' => $request->input('vuelo_id'),
                'fecha_viaje' => $request->input('fecha_viaje'),
                'num_pasajeros' => $request->input('num_pasajeros', count($asientos) ?: 1),
                'asientos' => $asientosStr,
                'con_tarifa_asientos' => $conTarifaAsientos,
            ];

            return redirect()->route('reservas.confirmar', array_filter($params, fn ($v) => $v !== null && $v !== ''));
        }

        // Los vuelos independientes continúan en su propio formulario.
        $params = [
            'vuelo_id' => $request->input('vuelo_id'),
            'origin' => $request->input('origin'),
            'destination' => $request->input('destination'),
            'origin_iata' => $request->input('origin_iata'),
            'destination_iata' => $request->input('destination_iata'),
            'codigo_vuelo' => $request->input('codigo_vuelo'),
            'aerolinea' => $request->input('aerolinea'),
            'precio' => $request->input('precio'),
            'impuestos' => $request->input('impuestos'),
            'precio_menor' => $request->input('precio_menor'),
            'precio_infante' => $request->input('precio_infante'),
            'duracion' => $request->input('duracion'),
            'escalas' => $request->input('escalas'),
            'hora_salida' => $request->input('hora_salida'),
            'fecha_viaje' => $request->input('fecha_viaje'),
            'adultos' => $request->input('adultos'),
            'menores' => $request->input('menores'),
            'infantes' => $request->input('infantes'),
            'num_pasajeros' => $request->input('num_pasajeros', count($asientos) ?: 1),
            'asientos' => $asientosStr,
            'con_tarifa_asientos' => $conTarifaAsientos,
        ];

        $params = array_filter($params, fn ($valor) => $valor !== null && $valor !== '');

        return redirect()->route('reservas.confirmar.vuelos', $params);
    }
}
