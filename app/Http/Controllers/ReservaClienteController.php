<?php

namespace App\Http\Controllers;

use App\Models\Alojamiento;
use App\Models\Oferta;
use App\Models\Paquete;
use App\Models\Reserva;
use App\Models\ReservaPasajero;
use App\Models\Vuelo;
use Carbon\Carbon;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class ReservaClienteController extends Controller
{
    /**
     * Mostrar el formulario del proceso de reserva de paquetes (Checkout).
     */
    public function create(Request $request): View|RedirectResponse
    {
        $paqueteId = $request->query('paquete_id');
        if (empty($paqueteId)) {
            return redirect()
                ->route('paquetes')
                ->with('info', 'Selecciona un paquete turístico del catálogo para iniciar tu reserva.');
        }

        $paqueteSeleccionado = Paquete::where('activo', true)
            ->findOrFail((int) $paqueteId);

        $fechaViaje = (string) $request->query('fecha_viaje', $request->query('salida', now()->addDays(14)->format('Y-m-d')));
        $numPasajeros = min(10, max(1, (int) $request->query('num_pasajeros', $request->query('adults', 1))));
        $asientos = (string) $request->query('asientos', '');
        $conTarifaAsientos = $request->boolean('con_tarifa_asientos') && $paqueteSeleccionado->incluye_vuelo;
        $cargoAsientos = $conTarifaAsientos ? $this->calcularCargoAsientos($asientos) : 0.0;

        $precioUnitario = (float) $paqueteSeleccionado->precio;
        $totalEstimado = round(($precioUnitario * $numPasajeros) + $cargoAsientos, 2);

        $user = Auth::user();

        return view('confirmar_reserva_paquetes', compact(
            'paqueteSeleccionado',
            'fechaViaje',
            'numPasajeros',
            'asientos',
            'conTarifaAsientos',
            'cargoAsientos',
            'precioUnitario',
            'totalEstimado',
            'user'
        ));
    }

    /**
     * Registrar la reserva de paquete y sus pasajeros en la base de datos (MySQL).
     */
    public function store(Request $request): RedirectResponse
    {
        if (! Auth::check()) {
            return redirect()->route('login')
                ->with('error', 'Debes iniciar sesión para reservar.');
        }

        if (! in_array(Auth::user()->rol, ['cliente', 'admin'])) {
            return back()
                ->withErrors([
                    'cuenta' => 'Debes iniciar sesión como cliente o administrador para reservar.',
                ])
                ->withInput();
        }

        $numPasajerosInput = (int) $request->input('num_pasajeros', 1);

        $rules = [
            'nombre' => 'required|string|min:3|max:100',
            'email' => 'required|email|max:150',
            'telefono' => 'nullable|string|max:30',
            'documento' => 'required|string|min:4|max:30',
            'tipo_documento' => 'nullable|in:DNI,Pasaporte,CE',
            'paquete_id' => 'required|exists:paquetes,id',
            'fecha_viaje' => 'required|date|after_or_equal:today',
            'num_pasajeros' => 'required|integer|min:1|max:10',
            'comentarios' => 'nullable|string|max:500',
            'asientos' => 'nullable|string|max:255',
            'con_tarifa_asientos' => 'nullable|boolean',
        ];

        $this->aplicarReglasAcompanantes($request, $rules, $numPasajerosInput);

        $validated = $request->validate($rules, $this->mensajesAcompanantes());

        $userId = Auth::id();
        $numPasajeros = (int) $validated['num_pasajeros'];

        $paquete = Paquete::where('activo', true)
            ->findOrFail($validated['paquete_id']);

        $asientosInput = (string) ($validated['asientos'] ?? $request->input('asientos', ''));
        $conTarifaAsientos = $request->boolean('con_tarifa_asientos') && $paquete->incluye_vuelo;
        $cargoAsientos = $conTarifaAsientos ? $this->calcularCargoAsientos($asientosInput) : 0.0;

        $totalCalculado = round(
            (((int) round(((float) $paquete->precio) * 100) * $numPasajeros) / 100) + $cargoAsientos,
            2
        );

        [$reserva, $asientosTexto] = DB::transaction(function () use (
            $userId,
            $paquete,
            $validated,
            $numPasajeros,
            $totalCalculado,
            $asientosInput,
            $cargoAsientos
        ): array {
            $asientosLista = [];
            if (! empty($asientosInput)) {
                $asientosLista = array_values(array_filter(array_map('trim', explode(',', $asientosInput))));
            }

            $asientosTexto = ! empty($asientosLista) ? implode(', ', array_slice($asientosLista, 0, $numPasajeros)) : '';

            $reserva = Reserva::create([
                'user_id' => $userId,
                'paquete_id' => $paquete->id,
                'tipo_servicio' => 'paquete',
                'fecha_viaje' => $validated['fecha_viaje'],
                'moneda' => $paquete->moneda ?: 'USD',
                'cotizacion' => $paquete->precio,
                'num_pasajeros' => $numPasajeros,
                'total' => $totalCalculado,
                'detalle_servicio' => $paquete->titulo,
                'detalle_snapshot' => [
                    'titulo' => $paquete->titulo,
                    'destino' => $paquete->destino,
                    'pais' => $paquete->pais,
                    'duracion_dias' => $paquete->duracion_dias,
                    'incluye_hotel' => (bool) $paquete->incluye_hotel,
                    'incluye_vuelo' => (bool) $paquete->incluye_vuelo,
                    'incluye_tour' => (bool) $paquete->incluye_tour,
                    'precio_unitario' => (float) $paquete->precio,
                    'cargo_asientos' => $cargoAsientos,
                    'comentarios' => $validated['comentarios'] ?? null,
                    'contacto' => [
                        'nombre' => $validated['nombre'],
                        'email' => $validated['email'],
                        'telefono' => $validated['telefono'] ?? null,
                        'documento' => $validated['documento'],
                    ],
                ],
                'asientos' => $asientosTexto !== '' ? $asientosTexto : null,
                'estado' => 'pendiente',
                'checkin_estado' => 'pendiente',
            ]);

            // Pasajero titular (responsable de la reserva; el asiento se asigna en el Check-in)
            ReservaPasajero::create([
                'reserva_id' => $reserva->id,
                'es_titular' => true,
                'nombre' => $validated['nombre'],
                'documento' => $validated['documento'],
                'tipo_documento' => $validated['tipo_documento'] ?? 'DNI',
                'asiento' => $asientosLista[0] ?? null,
            ]);

            // Pasajeros acompañantes reales (cuando num_pasajeros > 1)
            $acompanantes = array_values($validated['acompanantes'] ?? []);
            for ($i = 2; $i <= $numPasajeros; $i++) {
                $acomp = $acompanantes[$i - 2] ?? null;
                ReservaPasajero::create([
                    'reserva_id' => $reserva->id,
                    'es_titular' => false,
                    'nombre' => is_array($acomp) ? trim((string) $acomp['nombre']) : "Pasajero acompañante {$i} ({$validated['nombre']})",
                    'documento' => is_array($acomp) ? trim((string) $acomp['documento']) : 'DNI-'.rand(10000000, 99999999),
                    'tipo_documento' => is_array($acomp) ? ($acomp['tipo_documento'] ?? 'DNI') : 'DNI',
                    'asiento' => $asientosLista[$i - 1] ?? null,
                ]);
            }

            return [$reserva, $asientosTexto];
        });

        if (Auth::user()?->esAdmin()) {
            return redirect()
                ->route('admin.reservas.show', $reserva->id)
                ->with('success', "¡Reserva #{$reserva->id} registrada exitosamente en la base de datos!");
        }

        return redirect()
            ->route('pagos.show', $reserva->id)
            ->with(
                'success',
                "Reserva #{$reserva->id} registrada correctamente. Continúa con el pago; podrás elegir tus asientos durante el Check-in."
            );
    }

    /**
     * Detalle completo de una reserva en el panel del cliente.
     */
    public function show(Reserva $reserva): View
    {
        $user = Auth::user();

        abort_unless(
            $user && ($user->esAdmin() || (int) $reserva->user_id === (int) $user->id),
            403
        );

        $reserva->loadMissing([
            'paquete',
            'oferta.paquete',
            'alojamiento',
            'vuelo.origen',
            'vuelo.destino',
            'vuelo.escalas.origen',
            'vuelo.escalas.llegada',
            'pasajeros',
            'pagos',
        ]);

        $elegibilidad = $reserva->evaluarElegibilidadCheckin();
        $tramos = $reserva->obtenerVuelosCheckin();
        $pagoAprobado = $reserva->pagoAprobado();

        return view('reservas.detalle', compact(
            'reserva',
            'elegibilidad',
            'tramos',
            'pagoAprobado'
        ));
    }

    /*
    |--------------------------------------------------------------------------
    | Reserva independiente de alojamientos
    |--------------------------------------------------------------------------
    */

    public function confirmarAlojamiento(Request $request): View
    {
        $filtros = $request->validate([
            'alojamiento' => ['nullable', 'string', 'max:80'],
            'entrada' => ['nullable', 'date'],
            'salida' => ['nullable', 'date', 'after_or_equal:entrada'],
            'huespedes' => ['nullable', 'integer', 'min:1', 'max:4'],
        ]);

        $alojamiento = Alojamiento::where('activo', true)
            ->where('codigo', $filtros['alojamiento'] ?? '')
            ->first();

        if (! $alojamiento) {
            $alojamiento = Alojamiento::where('activo', true)->orderBy('id')->firstOrFail();
        }

        $entrada = $filtros['entrada'] ?? now()->addDays(14)->toDateString();
        $salida = $filtros['salida'] ?? Carbon::parse($entrada)->addDay()->toDateString();
        $noches = max(1, Carbon::parse($entrada)->diffInDays(Carbon::parse($salida)));
        $huespedes = (int) ($filtros['huespedes'] ?? 2);

        $precioNocheUsd = (float) $alojamiento->precio;
        $totalEstimado = round($precioNocheUsd * $noches, 2);
        $user = Auth::user();

        return view('confirmar_reserva_alojamientos', compact(
            'alojamiento',
            'entrada',
            'salida',
            'noches',
            'huespedes',
            'precioNocheUsd',
            'totalEstimado',
            'user'
        ));
    }

    public function guardarAlojamiento(Request $request): RedirectResponse
    {
        $respuestaCuenta = $this->validarCuenta();
        if ($respuestaCuenta) {
            return $respuestaCuenta;
        }

        $numHuespedesInput = (int) $request->input('num_pasajeros', 1);
        $rules = [
            'nombre' => ['required', 'string', 'min:3', 'max:100'],
            'email' => ['required', 'email', 'max:150'],
            'telefono' => ['nullable', 'string', 'max:30'],
            'documento' => ['required', 'string', 'min:4', 'max:30'],
            'tipo_documento' => ['nullable', 'in:DNI,Pasaporte,CE'],
            'alojamiento_id' => ['required', 'exists:alojamientos,id'],
            'fecha_entrada' => ['required', 'date'],
            'fecha_salida' => ['required', 'date', 'after:fecha_entrada'],
            'num_pasajeros' => ['required', 'integer', 'min:1', 'max:4'],
        ];
        $this->aplicarReglasAcompanantes($request, $rules, $numHuespedesInput);

        $validated = $request->validate($rules, $this->mensajesAcompanantes());

        $alojamiento = Alojamiento::where('activo', true)->findOrFail($validated['alojamiento_id']);
        $noches = Carbon::parse($validated['fecha_entrada'])->diffInDays(Carbon::parse($validated['fecha_salida']));
        $precioNocheUsd = (float) $alojamiento->precio;
        $total = round($precioNocheUsd * $noches, 2);

        $reserva = $this->registrarServicio([
            'tipo_servicio' => 'alojamiento',
            'alojamiento_id' => $alojamiento->id,
            'fecha_viaje' => $validated['fecha_entrada'],
            'fecha_entrada' => $validated['fecha_entrada'],
            'fecha_salida' => $validated['fecha_salida'],
            'noches' => $noches,
            'moneda' => 'USD',
            'cotizacion' => $alojamiento->precio,
            'num_pasajeros' => $validated['num_pasajeros'],
            'total' => $total,
            'detalle_servicio' => $alojamiento->nombre,
            'detalle_snapshot' => [
                'codigo' => $alojamiento->codigo,
                'nombre' => $alojamiento->nombre,
                'tipo' => $alojamiento->tipo,
                'ubicacion' => $alojamiento->ubicacion,
                'habitacion' => $alojamiento->habitacion,
                'precio_noche' => $alojamiento->precio,
                'moneda' => 'USD',
                'precio_noche_usd' => $precioNocheUsd,
                'noches' => $noches,
                'servicios' => $alojamiento->servicios ?? [],
            ],
            'nombre' => $validated['nombre'],
            'email' => $validated['email'],
            'telefono' => $validated['telefono'] ?? null,
            'documento' => $validated['documento'],
            'tipo_documento' => $validated['tipo_documento'] ?? 'DNI',
            'acompanantes' => $validated['acompanantes'] ?? [],
            'asientos' => $validated['asientos'] ?? $request->input('asientos'),
        ]);

        return redirect()
            ->route('reservas.exito', $reserva)
            ->with('success', '¡Reserva de alojamiento realizada correctamente!');
    }

    /*
    |--------------------------------------------------------------------------
    | Reserva independiente de vuelos
    |--------------------------------------------------------------------------
    */

    public function confirmarVuelo(Request $request): View
    {
        $filtros = $request->validate([
            'vuelo_id' => ['nullable', 'integer'],
            'origen' => ['nullable', 'string', 'max:100'],
            'destino' => ['nullable', 'string', 'max:100'],
            'origin' => ['nullable', 'string', 'max:100'],
            'destination' => ['nullable', 'string', 'max:100'],
            'origin_iata' => ['nullable', 'string', 'max:10'],
            'destination_iata' => ['nullable', 'string', 'max:10'],
            'codigo_vuelo' => ['nullable', 'string', 'max:30'],
            'aerolinea' => ['nullable', 'string', 'max:80'],
            'duracion' => ['nullable', 'string', 'max:40'],
            'escalas' => ['nullable', 'integer', 'min:0', 'max:5'],
            'hora_salida' => ['nullable', 'string', 'max:10'],
            'precio' => ['nullable', 'numeric', 'min:0'],
            'precio_menor' => ['nullable', 'numeric', 'min:0'],
            'precio_infante' => ['nullable', 'numeric', 'min:0'],
            'impuestos' => ['nullable', 'numeric', 'min:0'],
            'fecha_viaje' => ['nullable', 'date'],
            'adultos' => ['nullable', 'integer', 'min:0', 'max:9'],
            'menores' => ['nullable', 'integer', 'min:0', 'max:9'],
            'infantes' => ['nullable', 'integer', 'min:0', 'max:9'],
            'asientos' => ['nullable', 'string', 'max:255'],
            'con_tarifa_asientos' => ['nullable', 'boolean'],
        ]);

        $vuelo = ! empty($filtros['vuelo_id'])
            ? Vuelo::with(['origen', 'destino', 'escalas.origen', 'escalas.llegada'])->where('activo', true)->find($filtros['vuelo_id'])
            : null;

        $origen = $vuelo?->origen?->nombre ?: ($filtros['origen'] ?? $filtros['origin'] ?? 'Lima');
        $destino = $vuelo?->destino?->nombre ?: ($filtros['destino'] ?? $filtros['destination'] ?? 'Tokio');
        $origenIata = $vuelo?->origen?->codigo_iata ?: ($filtros['origin_iata'] ?? strtoupper(substr($origen, 0, 3)));
        $destinoIata = $vuelo?->destino?->codigo_iata ?: ($filtros['destination_iata'] ?? strtoupper(substr($destino, 0, 3)));
        $codigoVuelo = $vuelo?->codigo_vuelo ?: ($filtros['codigo_vuelo'] ?? 'WT-8183');
        $aerolinea = $vuelo?->aerolinea ?: ($filtros['aerolinea'] ?? 'World Travel Airlines');
        $duracion = $vuelo?->duracion_formateada ?: ($filtros['duracion'] ?? 'Por definir');
        $escalas = $vuelo ? (int) $vuelo->cantidad_escalas : (int) ($filtros['escalas'] ?? 0);
        $horaSalida = $filtros['hora_salida'] ?? $vuelo?->fecha_salida?->format('H:i');

        $precioAdulto = $vuelo ? (float) $vuelo->precio_adulto : (float) ($filtros['precio'] ?? 389);
        $precioMenor = $vuelo && $vuelo->precio_menor !== null
            ? (float) $vuelo->precio_menor
            : (isset($filtros['precio_menor']) ? (float) $filtros['precio_menor'] : $precioAdulto);
        $precioInfante = $vuelo
            ? (float) ($vuelo->precio_infante ?? 0)
            : (isset($filtros['precio_infante']) ? (float) $filtros['precio_infante'] : 0.0);
        $impuestos = $vuelo ? (float) $vuelo->impuestos_tasas : (float) ($filtros['impuestos'] ?? 0);

        $adultos = (int) ($filtros['adultos'] ?? 1);
        $menores = (int) ($filtros['menores'] ?? 0);
        $infantes = (int) ($filtros['infantes'] ?? 0);
        $numPasajeros = max(1, $adultos + $menores + $infantes);
        $asientos = (string) ($filtros['asientos'] ?? '');
        $conTarifaAsientos = $request->boolean('con_tarifa_asientos');
        $cargoAsientos = $conTarifaAsientos ? $this->calcularCargoAsientos($asientos) : 0.0;
        $fechaViaje = $filtros['fecha_viaje'] ?? $vuelo?->fecha_salida?->toDateString() ?? now()->addDays(14)->toDateString();
        $vueloNoDisponible = $this->mensajeVueloNoDisponible($fechaViaje, $horaSalida);
        $totalEstimado = round(
            $this->calcularTotalVuelo($precioAdulto, $precioMenor, $precioInfante, $impuestos, $adultos, $menores, $infantes) + $cargoAsientos,
            2
        );
        $user = Auth::user();

        return view('confirmar_reserva_vuelos', compact(
            'vuelo',
            'origen',
            'destino',
            'origenIata',
            'destinoIata',
            'codigoVuelo',
            'aerolinea',
            'duracion',
            'escalas',
            'horaSalida',
            'precioAdulto',
            'precioMenor',
            'precioInfante',
            'impuestos',
            'adultos',
            'menores',
            'infantes',
            'numPasajeros',
            'asientos',
            'conTarifaAsientos',
            'cargoAsientos',
            'fechaViaje',
            'vueloNoDisponible',
            'totalEstimado',
            'user'
        ));
    }

    public function guardarVuelo(Request $request): RedirectResponse
    {
        $respuestaCuenta = $this->validarCuenta();
        if ($respuestaCuenta) {
            return $respuestaCuenta;
        }

        $totalPasajerosVuelo = max(
            1,
            (int) $request->input('adultos', 0)
            + (int) $request->input('menores', 0)
            + (int) $request->input('infantes', 0)
        );

        $rules = [
            'nombre' => ['required', 'string', 'min:3', 'max:100'],
            'email' => ['required', 'email', 'max:150'],
            'telefono' => ['nullable', 'string', 'max:30'],
            'documento' => ['required', 'string', 'min:4', 'max:30'],
            'tipo_documento' => ['nullable', 'in:DNI,Pasaporte,CE'],
            'vuelo_id' => ['nullable', 'exists:vuelos,id'],
            'origen' => ['required', 'string', 'max:100'],
            'destino' => ['required', 'string', 'max:100'],
            'origin_iata' => ['nullable', 'string', 'max:10'],
            'destination_iata' => ['nullable', 'string', 'max:10'],
            'codigo_vuelo' => ['required', 'string', 'max:30'],
            'aerolinea' => ['nullable', 'string', 'max:80'],
            'duracion' => ['nullable', 'string', 'max:40'],
            'escalas' => ['nullable', 'integer', 'min:0', 'max:5'],
            'hora_salida' => ['nullable', 'string', 'max:10'],
            'precio_adulto' => ['required', 'numeric', 'min:0'],
            'precio_menor' => ['nullable', 'numeric', 'min:0'],
            'precio_infante' => ['nullable', 'numeric', 'min:0'],
            'impuestos' => ['nullable', 'numeric', 'min:0'],
            'fecha_viaje' => ['required', 'date'],
            'adultos' => ['required', 'integer', 'min:0', 'max:9'],
            'menores' => ['required', 'integer', 'min:0', 'max:9'],
            'infantes' => ['required', 'integer', 'min:0', 'max:9'],
            'asientos' => ['nullable', 'string', 'max:255'],
            'con_tarifa_asientos' => ['nullable', 'boolean'],
            'comentarios' => ['nullable', 'string', 'max:500'],
        ];
        $this->aplicarReglasAcompanantes($request, $rules, $totalPasajerosVuelo);

        $validated = $request->validate($rules, $this->mensajesAcompanantes());

        $vuelo = ! empty($validated['vuelo_id'])
            ? Vuelo::with(['origen', 'destino', 'escalas.origen', 'escalas.llegada'])->find($validated['vuelo_id'])
            : null;

        $origen = $vuelo?->origen?->nombre ?: $validated['origen'];
        $destino = $vuelo?->destino?->nombre ?: $validated['destino'];
        $origenIata = $vuelo?->origen?->codigo_iata ?: ($validated['origin_iata'] ?? null);
        $destinoIata = $vuelo?->destino?->codigo_iata ?: ($validated['destination_iata'] ?? null);
        $codigoVuelo = $vuelo?->codigo_vuelo ?: $validated['codigo_vuelo'];
        $aerolinea = $vuelo?->aerolinea ?: ($validated['aerolinea'] ?? 'World Travel Airlines');
        $duracion = $vuelo?->duracion_formateada ?: ($validated['duracion'] ?? null);
        $escalas = $vuelo ? (int) $vuelo->cantidad_escalas : (int) ($validated['escalas'] ?? 0);
        $horaSalida = $validated['hora_salida'] ?? $vuelo?->fecha_salida?->format('H:i');

        if ($avisoHorario = $this->mensajeVueloNoDisponible($validated['fecha_viaje'], $horaSalida)) {
            return back()
                ->withErrors(['fecha_viaje' => $avisoHorario])
                ->withInput();
        }

        $precioAdulto = $vuelo ? (float) $vuelo->precio_adulto : (float) $validated['precio_adulto'];
        $precioMenor = $vuelo && $vuelo->precio_menor !== null
            ? (float) $vuelo->precio_menor
            : (isset($validated['precio_menor']) ? (float) $validated['precio_menor'] : $precioAdulto);
        $precioInfante = $vuelo
            ? (float) ($vuelo->precio_infante ?? 0)
            : (isset($validated['precio_infante']) ? (float) $validated['precio_infante'] : 0.0);
        $impuestos = $vuelo ? (float) $vuelo->impuestos_tasas : (float) ($validated['impuestos'] ?? 0);
        $adultos = (int) $validated['adultos'];
        $menores = (int) $validated['menores'];
        $infantes = (int) $validated['infantes'];
        $numPasajeros = max(1, $adultos + $menores + $infantes);

        $asientos = trim((string) ($validated['asientos'] ?? ''));
        $conTarifaAsientos = $request->boolean('con_tarifa_asientos');
        $cargoAsientos = $conTarifaAsientos ? $this->calcularCargoAsientos($asientos) : 0.0;
        $total = round(
            $this->calcularTotalVuelo($precioAdulto, $precioMenor, $precioInfante, $impuestos, $adultos, $menores, $infantes) + $cargoAsientos,
            2
        );

        $primerAsiento = $asientos !== '' ? trim(explode(',', $asientos)[0]) : null;
        $fechaSalidaIso = $horaSalida
            ? Carbon::parse($validated['fecha_viaje'].' '.$horaSalida)->toIso8601String()
            : null;

        $reserva = $this->registrarServicio([
            'tipo_servicio' => 'vuelo',
            'vuelo_id' => $vuelo?->id,
            'fecha_viaje' => $validated['fecha_viaje'],
            'moneda' => $vuelo?->moneda ?? 'USD',
            'cotizacion' => $precioAdulto,
            'num_pasajeros' => $numPasajeros,
            'total' => $total,
            'asientos' => $asientos !== '' ? $asientos : null,
            'detalle_servicio' => "{$codigoVuelo} · {$origen} → {$destino}",
            'detalle_snapshot' => [
                'codigo_vuelo' => $codigoVuelo,
                'aerolinea' => $aerolinea,
                'origen' => $origen,
                'destino' => $destino,
                'origen_iata' => $origenIata,
                'destino_iata' => $destinoIata,
                'duracion' => $duracion,
                'escalas' => $escalas,
                'hora_salida' => $horaSalida,
                'fecha_salida' => $fechaSalidaIso,
                'adultos' => $adultos,
                'menores' => $menores,
                'infantes' => $infantes,
                'precio_adulto' => $precioAdulto,
                'precio_menor' => $precioMenor,
                'precio_infante' => $precioInfante,
                'impuestos' => $impuestos,
                'cargo_asientos' => $cargoAsientos,
                'asientos' => $asientos !== '' ? $asientos : null,
                'tipo_documento' => $validated['tipo_documento'] ?? 'DNI',
                'comentarios' => $validated['comentarios'] ?? null,
            ],
            'nombre' => $validated['nombre'],
            'email' => $validated['email'],
            'telefono' => $validated['telefono'] ?? null,
            'documento' => $validated['documento'],
            'tipo_documento' => $validated['tipo_documento'] ?? 'DNI',
            'acompanantes' => $validated['acompanantes'] ?? [],
            'asiento' => $primerAsiento,
        ]);

        return redirect()
            ->route('reservas.exito', $reserva)
            ->with('success', '¡Reserva de vuelo realizada correctamente!');
    }

    /*
    |--------------------------------------------------------------------------
    | Reserva independiente de ofertas
    |--------------------------------------------------------------------------
    */

    public function confirmarOferta(Request $request): View
    {
        $filtros = $request->validate([
            'oferta_id' => ['nullable', 'integer'],
            'fecha_viaje' => ['nullable', 'date'],
            'num_pasajeros' => ['nullable', 'integer', 'min:1', 'max:10'],
            'con_tarifa_asientos' => ['nullable', 'boolean'],
        ]);

        $hoy = now()->toDateString();
        $oferta = Oferta::with('paquete')
            ->where('activo', true)
            ->whereDate('fecha_inicio', '<=', $hoy)
            ->whereDate('fecha_fin', '>=', $hoy)
            ->whereHas('paquete', fn ($q) => $q->where('activo', true));

        if (! empty($filtros['oferta_id'])) {
            $oferta->where('id', $filtros['oferta_id']);
        }

        $oferta = $oferta->orderByDesc('descuento_porcentaje')->firstOrFail();
        $paquete = $oferta->paquete;
        $asientos = (string) $request->query('asientos', '');
        $conTarifaAsientos = $request->boolean('con_tarifa_asientos') && $paquete->incluye_vuelo;
        $cargoAsientos = $conTarifaAsientos ? $this->calcularCargoAsientos($asientos) : 0.0;
        $precioOriginal = (float) $paquete->precio;
        $precioFinal = round($precioOriginal * (1 - $oferta->descuento_porcentaje / 100), 2);
        $numPasajeros = (int) ($filtros['num_pasajeros'] ?? 1);
        $totalEstimado = round(($precioFinal * $numPasajeros) + $cargoAsientos, 2);
        $fechaViaje = $filtros['fecha_viaje'] ?? now()->addDays(14)->toDateString();
        $user = Auth::user();

        return view('confirmar_reserva_ofertas', compact(
            'oferta',
            'paquete',
            'precioOriginal',
            'precioFinal',
            'numPasajeros',
            'asientos',
            'conTarifaAsientos',
            'cargoAsientos',
            'totalEstimado',
            'fechaViaje',
            'user'
        ));
    }

    public function guardarOferta(Request $request): RedirectResponse
    {
        $respuestaCuenta = $this->validarCuenta();
        if ($respuestaCuenta) {
            return $respuestaCuenta;
        }

        $numPaxOferta = (int) $request->input('num_pasajeros', 1);
        $rules = [
            'nombre' => ['required', 'string', 'min:3', 'max:100'],
            'email' => ['required', 'email', 'max:150'],
            'telefono' => ['nullable', 'string', 'max:30'],
            'documento' => ['required', 'string', 'min:4', 'max:30'],
            'tipo_documento' => ['nullable', 'in:DNI,Pasaporte,CE'],
            'oferta_id' => ['required', 'exists:ofertas,id'],
            'fecha_viaje' => ['required', 'date', 'after_or_equal:today'],
            'num_pasajeros' => ['required', 'integer', 'min:1', 'max:10'],
            'asientos' => ['nullable', 'string', 'max:255'],
            'con_tarifa_asientos' => ['nullable', 'boolean'],
        ];
        $this->aplicarReglasAcompanantes($request, $rules, $numPaxOferta);

        $validated = $request->validate($rules, $this->mensajesAcompanantes());

        $hoy = now()->toDateString();
        $oferta = Oferta::with('paquete')
            ->where('activo', true)
            ->whereDate('fecha_inicio', '<=', $hoy)
            ->whereDate('fecha_fin', '>=', $hoy)
            ->findOrFail($validated['oferta_id']);

        abort_unless($oferta->paquete?->activo, 404);

        $paquete = $oferta->paquete;
        $asientosInput = (string) ($validated['asientos'] ?? $request->input('asientos', ''));
        $conTarifaAsientos = $request->boolean('con_tarifa_asientos') && $paquete->incluye_vuelo;
        $cargoAsientos = $conTarifaAsientos ? $this->calcularCargoAsientos($asientosInput) : 0.0;
        $precioOriginal = (float) $paquete->precio;
        $precioFinal = round($precioOriginal * (1 - $oferta->descuento_porcentaje / 100), 2);
        $total = round(($precioFinal * (int) $validated['num_pasajeros']) + $cargoAsientos, 2);

        $reserva = $this->registrarServicio([
            'tipo_servicio' => 'oferta',
            'oferta_id' => $oferta->id,
            'fecha_viaje' => $validated['fecha_viaje'],
            'moneda' => $paquete->moneda ?: 'USD',
            'cotizacion' => $precioFinal,
            'num_pasajeros' => $validated['num_pasajeros'],
            'total' => $total,
            'detalle_servicio' => $oferta->titulo,
            'detalle_snapshot' => [
                'oferta_id' => $oferta->id,
                'titulo' => $oferta->titulo,
                'descuento_porcentaje' => $oferta->descuento_porcentaje,
                'precio_original' => $precioOriginal,
                'precio_final' => $precioFinal,
                'cargo_asientos' => $cargoAsientos,
                'paquete_titulo' => $paquete->titulo,
                'destino' => $paquete->destino,
                'pais' => $paquete->pais,
                'duracion_dias' => $paquete->duracion_dias,
                'incluye_hotel' => (bool) $paquete->incluye_hotel,
                'incluye_vuelo' => (bool) $paquete->incluye_vuelo,
                'incluye_tour' => (bool) $paquete->incluye_tour,
                'fecha_fin' => $oferta->fecha_fin->toDateString(),
            ],
            'nombre' => $validated['nombre'],
            'email' => $validated['email'],
            'telefono' => $validated['telefono'] ?? null,
            'documento' => $validated['documento'],
            'tipo_documento' => $validated['tipo_documento'] ?? 'DNI',
            'acompanantes' => $validated['acompanantes'] ?? [],
            'asientos' => $asientosInput,
        ]);

        return redirect()
            ->route('reservas.exito', $reserva)
            ->with('success', '¡Reserva de oferta realizada correctamente!');
    }

    /*
    |--------------------------------------------------------------------------
    | Confirmación visible después de registrar cualquier servicio
    |--------------------------------------------------------------------------
    */

    public function exito(Reserva $reserva): View
    {
        $user = Auth::user();

        abort_unless(
            $user && ($user->esAdmin() || (int) $reserva->user_id === (int) $user->id),
            403
        );

        $reserva->loadMissing(['vuelo', 'alojamiento', 'oferta', 'paquete', 'pasajeros']);

        return view('reserva-exito', compact('reserva'));
    }

    /*
    |--------------------------------------------------------------------------
    | Helpers compartidos por los flujos independientes
    |--------------------------------------------------------------------------
    */

    /**
     * Verifica que haya una cuenta de cliente o administrador válida.
     */
    private function validarCuenta(): ?RedirectResponse
    {
        if (! Auth::check()) {
            return redirect()->route('login')
                ->with('error', 'Debes iniciar sesión para reservar.');
        }

        if (! in_array(Auth::user()->rol, ['cliente', 'admin'])) {
            return back()
                ->withErrors([
                    'cuenta' => 'Debes iniciar sesión como cliente o administrador para reservar.',
                ])
                ->withInput();
        }

        return null;
    }

    /**
     * Valida que la fecha y hora de salida de un vuelo o viaje permitan reservar y hacer check-in.
     */
    private function mensajeVueloNoDisponible(?string $fechaViaje, ?string $horaSalida = null): ?string
    {
        if (empty($fechaViaje)) {
            return null;
        }

        try {
            $fecha = Carbon::parse($fechaViaje)->startOfDay();
        } catch (\Throwable) {
            return null;
        }

        if ($fecha->lt(now()->startOfDay())) {
            return 'La fecha de salida seleccionada ('.$fecha->format('d/m/Y').') ya transcurrió y no está disponible para reservar ni hacer check-in.';
        }

        if ($fecha->isToday() && ! empty($horaSalida)) {
            try {
                $soloHora = strlen(trim($horaSalida)) > 5
                    ? Carbon::parse($horaSalida)->format('H:i')
                    : trim($horaSalida);
                $salida = Carbon::parse($fecha->toDateString().' '.$soloHora);

                if ($salida->lte(now()->addMinutes(30))) {
                    return 'Este vuelo para hoy ('.$salida->format('d/m/Y H:i').') ya despegó o cerró su ventana de embarque y check-in. Selecciona un horario futuro o una fecha desde mañana.';
                }
            } catch (\Throwable) {
            }
        }

        return null;
    }

    private function calcularTotalVuelo(
        float $precioAdulto,
        float $precioMenor,
        float $precioInfante,
        float $impuestos,
        int $adultos,
        int $menores,
        int $infantes
    ): float {
        return round(
            $precioAdulto * $adultos
            + $precioMenor * $menores
            + $precioInfante * $infantes
            + $impuestos * ($adultos + $menores + $infantes),
            2
        );
    }

    /**
     * Calcula el recargo por asientos seleccionados según las tarifas del mapa del avión.
     */
    private function calcularCargoAsientos(?string $asientos): float
    {
        if (empty($asientos)) {
            return 0.0;
        }

        $lista = array_values(array_filter(array_map('trim', explode(',', $asientos))));
        $totalCargo = 0.0;

        foreach ($lista as $codigo) {
            if (! preg_match('/^(\d+)([A-Z])$/i', $codigo, $matches)) {
                continue;
            }
            $fila = (int) $matches[1];
            $col = strtoupper($matches[2]);

            if ($fila >= 1 && $fila <= 5) {
                $totalCargo += 120.0; // Premium Business
            } elseif (in_array($fila, [12, 13, 23], true) || ($fila === 22 && in_array($col, ['A', 'C', 'L'], true))) {
                $totalCargo += 35.0; // XL
            }
        }

        return round($totalCargo, 2);
    }

    /**
     * Escribe la reserva y el pasajero titular de forma atómica.
     *
     * @param  array<string, mixed>  $data
     */
    private function registrarServicio(array $data): Reserva
    {
        return DB::transaction(function () use ($data): Reserva {
            $numPax = max(1, (int) ($data['num_pasajeros'] ?? 1));

            // Guardar asientos solo si fueron enviados explícitamente; de lo contrario se asignan en Check-in
            $asientosInput = $data['asientos'] ?? '';
            $asientosLista = [];
            if (! empty($asientosInput)) {
                $asientosLista = array_values(array_filter(array_map('trim', explode(',', (string) $asientosInput))));
            }

            $asientosTexto = ! empty($asientosLista) ? implode(', ', array_slice($asientosLista, 0, $numPax)) : null;

            $reserva = Reserva::create([
                'user_id' => Auth::id(),
                'paquete_id' => null,
                'tipo_servicio' => $data['tipo_servicio'],
                'vuelo_id' => $data['vuelo_id'] ?? null,
                'alojamiento_id' => $data['alojamiento_id'] ?? null,
                'oferta_id' => $data['oferta_id'] ?? null,
                'fecha_viaje' => $data['fecha_viaje'],
                'fecha_entrada' => $data['fecha_entrada'] ?? null,
                'fecha_salida' => $data['fecha_salida'] ?? null,
                'noches' => $data['noches'] ?? null,
                'moneda' => $data['moneda'] ?? 'USD',
                'cotizacion' => $data['cotizacion'] ?? null,
                'num_pasajeros' => $numPax,
                'total' => $data['total'],
                'detalle_servicio' => $data['detalle_servicio'],
                'detalle_snapshot' => $data['detalle_snapshot'] + [
                    'contacto' => [
                        'nombre' => $data['nombre'],
                        'email' => $data['email'],
                        'telefono' => $data['telefono'] ?? null,
                        'documento' => $data['documento'],
                    ],
                ],
                'asientos' => $asientosTexto,
                'estado' => 'pendiente',
                'checkin_estado' => 'pendiente',
            ]);

            // Pasajero titular
            ReservaPasajero::create([
                'reserva_id' => $reserva->id,
                'es_titular' => true,
                'nombre' => $data['nombre'],
                'documento' => $data['documento'],
                'tipo_documento' => $data['tipo_documento'] ?? 'DNI',
                'asiento' => $asientosLista[0] ?? ($data['asiento'] ?? null),
            ]);

            // Pasajeros acompañantes si num_pasajeros > 1
            $acompanantes = array_values($data['acompanantes'] ?? []);
            for ($i = 2; $i <= $numPax; $i++) {
                $acomp = $acompanantes[$i - 2] ?? null;
                ReservaPasajero::create([
                    'reserva_id' => $reserva->id,
                    'es_titular' => false,
                    'nombre' => is_array($acomp) ? trim((string) $acomp['nombre']) : "Pasajero acompañante {$i} ({$data['nombre']})",
                    'documento' => is_array($acomp) ? trim((string) $acomp['documento']) : 'DNI-'.rand(10000000, 99999999),
                    'tipo_documento' => is_array($acomp) ? ($acomp['tipo_documento'] ?? 'DNI') : ($data['tipo_documento'] ?? 'DNI'),
                    'asiento' => $asientosLista[$i - 1] ?? null,
                ]);
            }

            return $reserva;
        });
    }

    /**
     * Agrega reglas de validación de acompañantes cuando el formulario incluye sus campos.
     *
     * @param  array<string, mixed>  $rules
     */
    private function aplicarReglasAcompanantes(Request $request, array &$rules, int $numPasajeros): void
    {
        $requiere = $numPasajeros > 1
            && ($request->boolean('validar_acompanantes') || $request->has('acompanantes'));

        if (! $requiere) {
            return;
        }

        $esperados = $numPasajeros - 1;
        $rules['acompanantes'] = "required|array|size:{$esperados}";
        $rules['acompanantes.*.nombre'] = 'required|string|min:3|max:100';
        $rules['acompanantes.*.documento'] = 'required|string|min:4|max:30';
        $rules['acompanantes.*.tipo_documento'] = 'nullable|in:DNI,Pasaporte,CE';
    }

    /**
     * Mensajes de validación en español para los campos de acompañantes.
     *
     * @return array<string, string>
     */
    private function mensajesAcompanantes(): array
    {
        return [
            'acompanantes.required' => 'Debes completar los datos de todos los acompañantes.',
            'acompanantes.size' => 'La cantidad de acompañantes no coincide con el número de viajeros seleccionado.',
            'acompanantes.*.nombre.required' => 'Ingresa el nombre completo de cada pasajero acompañante.',
            'acompanantes.*.nombre.min' => 'El nombre de cada acompañante debe tener al menos 3 caracteres.',
            'acompanantes.*.documento.required' => 'Ingresa el documento de identidad de cada pasajero acompañante.',
            'acompanantes.*.documento.min' => 'El documento de cada acompañante debe tener al menos 4 caracteres.',
        ];
    }
}
