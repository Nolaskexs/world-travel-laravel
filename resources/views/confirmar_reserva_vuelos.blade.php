<x-layout>
    <x-slot:titulo>
        World Travel | Confirmar reserva de vuelo
    </x-slot:titulo>

    <x-slot:recursos>
        @vite(['resources/css/styles.css', 'resources/js/main.js'])
    </x-slot:recursos>

    <x-checkout-estilos />

    @php
        $fechaViajeTexto = $fechaViaje
            ? \Illuminate\Support\Carbon::parse($fechaViaje)->translatedFormat('d M Y')
            : 'Por definir';
        $horaSalidaTexto = ! empty($horaSalida) ? $horaSalida : '--:--';
        $escalasTexto = ((int) ($escalas ?? 0)) === 0
            ? 'Directo'
            : ((int) $escalas === 1 ? '1 escala' : ((int) $escalas . ' escalas'));
        $subtotalBase = ($precioAdulto * $adultos) + ($precioMenor * $menores) + ($precioInfante * $infantes);
        $impuestosTotal = $impuestos * max(1, $adultos + $menores);
    @endphp

    <main class="wt-checkout">
        <div class="checkout-container">

            <x-checkout-cabecera
                titulo="Confirma tu reserva de vuelo"
                descripcion="Verifica la ruta, los pasajeros y los asientos antes de registrar tu vuelo."
                eyebrow="WORLD TRAVEL / VUELOS"
                volver="{{ route('asientos.index', array_filter([
                    'vuelo_id' => $vuelo->id ?? null,
                    'origin' => $origen,
                    'destination' => $destino,
                    'origin_iata' => $origenIata,
                    'destination_iata' => $destinoIata,
                    'codigo_vuelo' => $codigoVuelo,
                    'aerolinea' => $aerolinea,
                    'precio' => $precioAdulto,
                    'impuestos' => $impuestos,
                    'precio_menor' => $precioMenor,
                    'precio_infante' => $precioInfante,
                    'duracion' => $duracion,
                    'escalas' => $escalas,
                    'hora_salida' => $horaSalida,
                    'fecha_viaje' => $fechaViaje,
                    'adultos' => $adultos,
                    'menores' => $menores,
                    'infantes' => $infantes,
                    'asientos' => $asientos,
                    'con_tarifa_asientos' => $conTarifaAsientos ? 1 : null,
                ], fn ($v) => $v !== null && $v !== '')) }}"
            />

            <div class="checkout-grid">
                <x-checkout-datos-titular
                    action="{{ route('reservas.vuelos.store') }}"
                    :user="$user"
                    titulo="Información del pasajero principal"
                    descripcion="Ingresa los datos del responsable de la reserva del vuelo."
                    boton="Continuar al pago"
                    nota="Al continuar, la reserva se registrará y pasarás al pago. El cargo por asientos solo se aplica si seleccionaste asientos con tarifa."
                >
                    <x-slot:hidden>
                        <input type="hidden" name="vuelo_id" value="{{ $vuelo->id ?? '' }}">
                        <input type="hidden" name="origen" value="{{ $origen }}">
                        <input type="hidden" name="destino" value="{{ $destino }}">
                        <input type="hidden" name="origin_iata" value="{{ $origenIata }}">
                        <input type="hidden" name="destination_iata" value="{{ $destinoIata }}">
                        <input type="hidden" name="codigo_vuelo" value="{{ $codigoVuelo }}">
                        <input type="hidden" name="aerolinea" value="{{ $aerolinea }}">
                        <input type="hidden" name="duracion" value="{{ $duracion }}">
                        <input type="hidden" name="escalas" value="{{ $escalas }}">
                        <input type="hidden" name="hora_salida" value="{{ $horaSalida }}">
                        <input type="hidden" name="precio_adulto" value="{{ $precioAdulto }}">
                        <input type="hidden" name="precio_menor" value="{{ $precioMenor }}">
                        <input type="hidden" name="precio_infante" value="{{ $precioInfante }}">
                        <input type="hidden" name="impuestos" value="{{ $impuestos }}">
                        <input type="hidden" name="fecha_viaje" value="{{ $fechaViaje }}">
                        <input type="hidden" name="adultos" value="{{ $adultos }}">
                        <input type="hidden" name="menores" value="{{ $menores }}">
                        <input type="hidden" name="infantes" value="{{ $infantes }}">
                        <input type="hidden" name="num_pasajeros" value="{{ $numPasajeros }}">
                        <input type="hidden" name="asientos" value="{{ $asientos }}">
                        <input type="hidden" name="con_tarifa_asientos" value="{{ $conTarifaAsientos ? 1 : 0 }}">
                    </x-slot:hidden>

                    <x-slot:extra>
                        <div class="checkout-campo">
                            <label for="tipoDocumentoVuelo">Tipo de documento *</label>
                            <select name="tipo_documento" id="tipoDocumentoVuelo">
                                <option value="DNI" @selected(old('tipo_documento', 'DNI') === 'DNI')>DNI</option>
                                <option value="Pasaporte" @selected(old('tipo_documento') === 'Pasaporte')>Pasaporte</option>
                                <option value="CE" @selected(old('tipo_documento') === 'CE')>Carné de extranjería</option>
                            </select>
                        </div>
                    </x-slot:extra>
                </x-checkout-datos-titular>

                <aside class="checkout-card checkout-resumen">
                    <div class="checkout-card-header">
                        <span class="checkout-numero">02</span>
                        <div>
                            <h2>Resumen del vuelo</h2>
                            <p>Verifica la información antes de continuar al pago</p>
                        </div>
                    </div>

                    <div class="checkout-servicio">
                        <strong>{{ $codigoVuelo }} · {{ $origen }} ({{ $origenIata }}) → {{ $destino }} ({{ $destinoIata }})</strong>
                        {{ $aerolinea }} · {{ $duracion }} · {{ $escalasTexto }}
                    </div>

                    <div class="checkout-detalle">
                        <div class="checkout-fila">
                            <span>Fecha de salida</span>
                            <strong>{{ $fechaViajeTexto }}</strong>
                        </div>
                        <div class="checkout-fila">
                            <span>Hora de salida</span>
                            <strong>{{ $horaSalidaTexto }}</strong>
                        </div>
                        <div class="checkout-fila">
                            <span>Pasajeros</span>
                            <strong>{{ $adultos }} adulto(s){{ $menores > 0 ? ', '.$menores.' menor(es)' : '' }}{{ $infantes > 0 ? ', '.$infantes.' infante(s)' : '' }}</strong>
                        </div>
                        <div class="checkout-fila">
                            <span>Asientos</span>
                            <strong>{{ $asientos ?: 'Por asignar' }}</strong>
                        </div>
                        <div class="checkout-fila">
                            <span>Tarifa base</span>
                            <strong>US$ {{ number_format($subtotalBase, 2) }}</strong>
                        </div>
                        @if ($impuestosTotal > 0)
                            <div class="checkout-fila">
                                <span>Impuestos y tasas</span>
                                <strong>US$ {{ number_format($impuestosTotal, 2) }}</strong>
                            </div>
                        @endif
                        @if ($conTarifaAsientos && $cargoAsientos > 0)
                            <div class="checkout-fila">
                                <span>Cargo por asientos</span>
                                <strong>US$ {{ number_format($cargoAsientos, 2) }}</strong>
                            </div>
                        @endif

                        <div class="checkout-total">
                            <span>Total estimado</span>
                            <strong>US$ {{ number_format($totalEstimado, 2) }}</strong>
                        </div>

                        <p class="checkout-aclaracion">
                            El total corresponde a la selección actual del vuelo. El cargo por asientos solo se aplica cuando seleccionaste asientos con tarifa.
                        </p>
                    </div>
                </aside>
            </div>
        </div>
    </main>
</x-layout>
