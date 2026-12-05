<x-layout>
    <x-slot:titulo>
        World Travel | Confirmar reserva de paquete
    </x-slot:titulo>

    <x-slot:recursos>
        @vite(['resources/css/styles.css', 'resources/js/main.js'])
    </x-slot:recursos>

    <x-checkout-estilos />

    @php
        $resolverImagen = function ($pkg) {
            $url = $pkg->imagen_url ?? null;
            if (! empty($url)) {
                if (str_starts_with($url, 'http://') || str_starts_with($url, 'https://')) {
                    return $url;
                }
                return asset(ltrim($url, '/'));
            }
            if (isset($pkg->destino) && stripos($pkg->destino, 'cusco') !== false) {
                return asset('icons/MachuPicchu1-Carrusel.jpg');
            }
            return asset('icons/roma.jpg');
        };

        $imgPrincipal = $resolverImagen($paqueteSeleccionado);
        $paxInicial = min(10, max(1, (int) old('num_pasajeros', $numPasajeros)));
        $acompanantesOld = old('acompanantes', []);
    @endphp

    <main class="wt-checkout">
        <div class="checkout-container">

            <x-checkout-cabecera
                titulo="Confirma tu reserva de paquete"
                descripcion="Completa los datos del viajero titular y de tus acompañantes para registrar tu paquete seleccionado."
                eyebrow="WORLD TRAVEL / PAQUETES Y TOURS"
                volver="{{ route('paquetes.detalle', $paqueteSeleccionado) }}"
            />

            <div class="checkout-grid" id="checkoutContenido">

                <x-checkout-datos-titular
                    action="{{ route('reservas.store') }}"
                    :user="$user"
                    titulo="Información del viajero titular (Responsable de la reserva)"
                    descripcion="El titular figura como responsable principal de la reserva, pagos y comunicaciones."
                    nota="Al confirmar, tus datos y los de tus acompañantes quedarán registrados en la base de datos y pasarás directamente a la pasarela de pago."
                >
                    <x-slot:hidden>
                        <input type="hidden" name="paquete_id" id="inputPaqueteId" value="{{ $paqueteSeleccionado->id }}">
                        <input type="hidden" name="validar_acompanantes" value="1">
                    </x-slot:hidden>

                    <x-slot:extra>
                        <div class="checkout-campo">
                            <label for="tipoDocumentoTitular">Tipo de documento del titular *</label>
                            <select name="tipo_documento" id="tipoDocumentoTitular">
                                <option value="DNI" {{ old('tipo_documento', 'DNI') === 'DNI' ? 'selected' : '' }}>DNI</option>
                                <option value="Pasaporte" {{ old('tipo_documento') === 'Pasaporte' ? 'selected' : '' }}>Pasaporte</option>
                                <option value="CE" {{ old('tipo_documento') === 'CE' ? 'selected' : '' }}>Carné de Extranjería</option>
                            </select>
                        </div>

                        <div style="display: grid; grid-template-columns: 1.2fr 1fr; gap: 15px;">
                            <div class="checkout-campo">
                                <label for="fechaViaje">Fecha de viaje *</label>
                                <input type="date"
                                       name="fecha_viaje"
                                       id="fechaViaje"
                                       value="{{ old('fecha_viaje', $fechaViaje) }}"
                                       min="{{ now()->format('Y-m-d') }}"
                                       required>
                            </div>

                            <div class="checkout-campo">
                                <label for="numPasajeros">Cantidad de personas *</label>
                                <select name="num_pasajeros" id="numPasajeros">
                                    @for ($i = 1; $i <= 10; $i++)
                                        <option value="{{ $i }}" {{ $paxInicial === $i ? 'selected' : '' }}>
                                            {{ $i }} {{ $i === 1 ? 'persona' : 'personas' }}
                                        </option>
                                    @endfor
                                </select>
                            </div>
                        </div>

                        <x-checkout-acompanantes
                            :initial-count="$paxInicial"
                            select-id="numPasajeros"
                            :old-acompanantes="$acompanantesOld"
                            nota-solo="Si viajas con más personas, selecciona la cantidad arriba para ingresar los datos de cada pasajero adicional."
                        />

                        <div class="checkout-campo">
                            <label for="comentariosViajero">
                                Solicitudes especiales
                                <span class="opcional">(Opcional)</span>
                            </label>
                            <textarea id="comentariosViajero"
                                      name="comentarios"
                                      rows="3"
                                      maxlength="500"
                                      placeholder="Asientos juntos, comidas especiales, cuna o requerimientos de accesibilidad...">{{ old('comentarios') }}</textarea>
                        </div>
                    </x-slot:extra>
                </x-checkout-datos-titular>

                <!-- RESUMEN DEL PAQUETE SELECCIONADO (BLOQUEADO AL PAQUETE ELEGIDO) -->
                <aside class="checkout-card checkout-resumen">
                    <div class="checkout-card-header">
                        <span class="checkout-numero">02</span>
                        <div>
                            <h2>Resumen de tu viaje</h2>
                            <p>Paquete seleccionado y cotización</p>
                        </div>
                    </div>

                    <div class="checkout-servicio">
                        <strong>Paquete seleccionado · {{ $paqueteSeleccionado->destino }}, {{ $paqueteSeleccionado->pais }}</strong>
                        {{ $paqueteSeleccionado->duracion_dias }} días / {{ max(0, $paqueteSeleccionado->duracion_dias - 1) }} noches
                    </div>

                    <img id="imagenPaquete"
                         class="checkout-imagen"
                         src="{{ $imgPrincipal }}"
                         alt="{{ $paqueteSeleccionado->titulo }}"
                         onerror="this.onerror=null; this.src='{{ asset('icons/MachuPicchu1-Carrusel.jpg') }}';">

                    <div class="checkout-detalle">
                        <h3 id="paqueteTitulo">{{ $paqueteSeleccionado->titulo }}</h3>
                        <p id="paqueteUbicacion" class="checkout-ubicacion">
                            Destino: <strong>{{ $paqueteSeleccionado->destino }}, {{ $paqueteSeleccionado->pais }}</strong> ({{ $paqueteSeleccionado->duracion_dias }} días)
                        </p>
                        @if (! empty($paqueteSeleccionado->descripcion))
                            <p style="margin-top: -10px; margin-bottom: 16px; color: #5b6e7f; font-size: 13px; line-height: 1.5;">
                                {{ \Illuminate\Support\Str::limit($paqueteSeleccionado->descripcion, 160) }}
                            </p>
                        @endif
                    </div>

                    <div style="background: #f8fafc; border: 1px solid #e2e8f0; border-radius: 10px; padding: 12px 14px; margin-bottom: 14px; font-size: 13px;">
                        <strong style="display: block; color: #0f172a; margin-bottom: 8px;">¿Qué incluye este paquete?</strong>
                        <div class="checkout-fila" style="padding: 4px 0;">
                            <span>Alojamiento (Hotel)</span>
                            <strong>{{ $paqueteSeleccionado->incluye_hotel ? 'Incluido' : 'No incluido' }}</strong>
                        </div>
                        <div class="checkout-fila" style="padding: 4px 0;">
                            <span>Vuelo</span>
                            <strong>{{ $paqueteSeleccionado->incluye_vuelo ? 'Incluido' : 'No incluido' }}</strong>
                        </div>
                        <div class="checkout-fila" style="padding: 4px 0; border-bottom: 0;">
                            <span>Actividades / Tours</span>
                            <strong>{{ $paqueteSeleccionado->incluye_tour ? 'Incluidas' : 'No incluidas' }}</strong>
                        </div>
                    </div>

                    <div class="checkout-fila">
                        <span>Precio por persona</span>
                        <strong id="displayPrecioUnitario">US$ {{ number_format($precioUnitario, 2) }}</strong>
                    </div>

                    <div class="checkout-fila">
                        <span>Cantidad de viajeros</span>
                        <strong id="displayPasajeros">{{ $paxInicial }}</strong>
                    </div>

                    @if ($paqueteSeleccionado->incluye_vuelo)
                        <div class="checkout-fila">
                            <span>Asientos de vuelo</span>
                            <strong>Se eligen en el Check-in (48h antes)</strong>
                        </div>
                    @endif

                    <div class="checkout-fila">
                        <span>Subtotal</span>
                        <strong id="displaySubtotal">US$ {{ number_format($precioUnitario * $paxInicial, 2) }}</strong>
                    </div>

                    <div class="checkout-total">
                        <span>Total estimado</span>
                        <strong id="displayTotal">US$ {{ number_format($precioUnitario * $paxInicial, 2) }}</strong>
                    </div>

                    <p class="checkout-aclaracion">
                        El registro se procesará con estado inicial <strong>Pendiente</strong> para que realices el pago de inmediato en nuestra pasarela.
                    </p>
                </aside>
            </div>

        </div>
    </main>

    <script>
        document.addEventListener('DOMContentLoaded', () => {
            const selectNumPasajeros = document.getElementById('numPasajeros');
            const displayPasajeros = document.getElementById('displayPasajeros');
            const displaySubtotal = document.getElementById('displaySubtotal');
            const displayTotal = document.getElementById('displayTotal');
            const precioUnitario = {{ (float) $precioUnitario }};

            const formatMoney = (val) => 'US$ ' + Number(val).toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 });

            function recalcular() {
                const pax = Math.min(10, Math.max(1, parseInt(selectNumPasajeros?.value || '1', 10) || 1));
                const total = Math.round((precioUnitario * pax) * 100) / 100;

                if (displayPasajeros) displayPasajeros.textContent = String(pax);
                if (displaySubtotal) displaySubtotal.textContent = formatMoney(total);
                if (displayTotal) displayTotal.textContent = formatMoney(total);
            }

            selectNumPasajeros?.addEventListener('change', recalcular);
            recalcular();
        });
    </script>
</x-layout>
