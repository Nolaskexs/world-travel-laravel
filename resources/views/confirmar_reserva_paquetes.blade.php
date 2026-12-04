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
                        <input type="hidden" name="asientos" id="inputAsientos" value="{{ old('asientos', $asientos ?? '') }}">
                        <input type="hidden" name="con_tarifa_asientos" value="{{ old('con_tarifa_asientos', $conTarifaAsientos ? '1' : '0') }}">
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

                        <div id="bloqueAcompanantes" style="margin: 6px 0 20px;">
                            <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 10px;">
                                <strong style="font-size: 14px; color: #0b2535;">Datos de los acompañantes</strong>
                                <span id="badgeAcompanantes" style="font-size: 12px; color: #5b6e7f; font-weight: 600;">
                                    {{ $paxInicial > 1 ? ($paxInicial - 1) . ' acompañante(s) requerido(s)' : 'Solo viajero titular' }}
                                </span>
                            </div>
                            <div id="contenedorAcompanantes" style="display: grid; gap: 12px;"></div>
                            <p id="notaSoloTitular" style="font-size: 13px; color: #6c7c8c; margin: 4px 0 0; {{ $paxInicial > 1 ? 'display:none;' : '' }}">
                                Si viajas con más personas, selecciona la cantidad arriba para ingresar los datos de cada pasajero adicional.
                            </p>
                        </div>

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
                        @if (! empty($asientos))
                            <div class="checkout-fila" style="background: #eff6ff; border: 1px solid #bfdbfe; padding: 9px 12px; border-radius: 8px; margin: 8px 0;">
                                <span style="color: #1e40af; font-weight: 600;">Asientos seleccionados</span>
                                <strong style="color: #1d4ed8; font-size: 14px;">{{ $asientos }}</strong>
                            </div>
                        @else
                            <div style="margin: 8px 0; text-align: right;">
                                <a id="linkAsientosPaquete"
                                   href="{{ route('asientos.index', ['paquete_id' => $paqueteSeleccionado->id, 'adultos' => $paxInicial, 'fecha_viaje' => old('fecha_viaje', $fechaViaje)]) }}"
                                   class="checkout-enlace">
                                    Seleccionar asientos en el mapa &rarr;
                                </a>
                            </div>
                        @endif
                    @endif

                    @if ($cargoAsientos > 0)
                        <div class="checkout-fila">
                            <span>Suplemento de asientos (XL / Business)</span>
                            <strong>US$ {{ number_format($cargoAsientos, 2) }}</strong>
                        </div>
                    @endif

                    <div class="checkout-fila">
                        <span>Subtotal</span>
                        <strong id="displaySubtotal">US$ {{ number_format($precioUnitario * $paxInicial + $cargoAsientos, 2) }}</strong>
                    </div>

                    <div class="checkout-total">
                        <span>Total estimado</span>
                        <strong id="displayTotal">US$ {{ number_format($precioUnitario * $paxInicial + $cargoAsientos, 2) }}</strong>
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
            const inputFechaViaje = document.getElementById('fechaViaje');
            const displayPasajeros = document.getElementById('displayPasajeros');
            const displaySubtotal = document.getElementById('displaySubtotal');
            const displayTotal = document.getElementById('displayTotal');
            const linkAsientos = document.getElementById('linkAsientosPaquete');
            const contenedorAcompanantes = document.getElementById('contenedorAcompanantes');
            const badgeAcompanantes = document.getElementById('badgeAcompanantes');
            const notaSoloTitular = document.getElementById('notaSoloTitular');
            const formViajero = document.getElementById('formViajero');

            const precioUnitario = {{ (float) $precioUnitario }};
            const cargoAsientos = {{ (float) $cargoAsientos }};
            const paqueteId = {{ (int) $paqueteSeleccionado->id }};
            const valoresIniciales = @json(array_values($acompanantesOld));

            const formatMoney = (val) => 'US$ ' + Number(val).toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 });

            function capturarValoresActuales() {
                const actuales = [];
                contenedorAcompanantes.querySelectorAll('[data-acompanante-idx]').forEach((card) => {
                    actuales.push({
                        nombre: card.querySelector('input[data-campo="nombre"]')?.value || '',
                        tipo_documento: card.querySelector('select[data-campo="tipo_documento"]')?.value || 'DNI',
                        documento: card.querySelector('input[data-campo="documento"]')?.value || '',
                    });
                });
                return actuales;
            }

            function renderAcompanantes(pax, usarIniciales = false) {
                const previos = usarIniciales ? valoresIniciales : capturarValoresActuales();
                const requeridos = Math.max(0, pax - 1);

                // Elimina del DOM los formularios sobrantes al reducir la cantidad de personas
                contenedorAcompanantes.innerHTML = '';

                if (badgeAcompanantes) {
                    badgeAcompanantes.textContent = requeridos > 0
                        ? `${requeridos} acompañante${requeridos > 1 ? 's' : ''} requerido${requeridos > 1 ? 's' : ''}`
                        : 'Solo viajero titular';
                }

                if (notaSoloTitular) {
                    notaSoloTitular.style.display = requeridos > 0 ? 'none' : 'block';
                }

                for (let idx = 0; idx < requeridos; idx++) {
                    const num = idx + 2;
                    const datos = previos[idx] || {};

                    const card = document.createElement('div');
                    card.setAttribute('data-acompanante-idx', String(idx));
                    card.style.cssText = 'border: 1px solid #dbe3eb; border-radius: 11px; padding: 14px; background: #f8fafc;';

                    const header = document.createElement('div');
                    header.style.cssText = 'display: flex; justify-content: space-between; align-items: center; margin-bottom: 10px;';
                    header.innerHTML = `<strong style="font-size: 13.5px; color: #0b2535;">Pasajero ${num} — Acompañante</strong><span style="font-size: 11px; color: #236487; background: #eaf3f8; padding: 2px 8px; border-radius: 999px; font-weight: 700;">Obligatorio</span>`;

                    const campoNombre = document.createElement('div');
                    campoNombre.className = 'checkout-campo';
                    campoNombre.style.marginBottom = '12px';

                    const lblNombre = document.createElement('label');
                    lblNombre.setAttribute('for', `acomp_nombre_${idx}`);
                    lblNombre.textContent = 'Nombre completo *';

                    const inpNombre = document.createElement('input');
                    inpNombre.type = 'text';
                    inpNombre.id = `acomp_nombre_${idx}`;
                    inpNombre.name = `acompanantes[${idx}][nombre]`;
                    inpNombre.setAttribute('data-campo', 'nombre');
                    inpNombre.placeholder = `Nombre del acompañante ${num}`;
                    inpNombre.minLength = 3;
                    inpNombre.maxLength = 100;
                    inpNombre.required = true;
                    inpNombre.value = datos.nombre || '';

                    campoNombre.append(lblNombre, inpNombre);

                    const filaDoc = document.createElement('div');
                    filaDoc.style.cssText = 'display: grid; grid-template-columns: 0.9fr 1.3fr; gap: 12px;';

                    const campoTipo = document.createElement('div');
                    campoTipo.className = 'checkout-campo';
                    campoTipo.style.marginBottom = '0';

                    const lblTipo = document.createElement('label');
                    lblTipo.setAttribute('for', `acomp_tipo_${idx}`);
                    lblTipo.textContent = 'Tipo doc. *';

                    const selTipo = document.createElement('select');
                    selTipo.id = `acomp_tipo_${idx}`;
                    selTipo.name = `acompanantes[${idx}][tipo_documento]`;
                    selTipo.setAttribute('data-campo', 'tipo_documento');
                    ['DNI', 'Pasaporte', 'CE'].forEach((tipo) => {
                        const opt = document.createElement('option');
                        opt.value = tipo;
                        opt.textContent = tipo === 'CE' ? 'Carné de Extranjería' : tipo;
                        if ((datos.tipo_documento || 'DNI') === tipo) {
                            opt.selected = true;
                        }
                        selTipo.appendChild(opt);
                    });
                    campoTipo.append(lblTipo, selTipo);

                    const campoDoc = document.createElement('div');
                    campoDoc.className = 'checkout-campo';
                    campoDoc.style.marginBottom = '0';

                    const lblDoc = document.createElement('label');
                    lblDoc.setAttribute('for', `acomp_doc_${idx}`);
                    lblDoc.textContent = 'Número de documento *';

                    const inpDoc = document.createElement('input');
                    inpDoc.type = 'text';
                    inpDoc.id = `acomp_doc_${idx}`;
                    inpDoc.name = `acompanantes[${idx}][documento]`;
                    inpDoc.setAttribute('data-campo', 'documento');
                    inpDoc.placeholder = 'Ej. 74859613';
                    inpDoc.minLength = 4;
                    inpDoc.maxLength = 30;
                    inpDoc.required = true;
                    inpDoc.value = datos.documento || '';

                    campoDoc.append(lblDoc, inpDoc);
                    filaDoc.append(campoTipo, campoDoc);

                    card.append(header, campoNombre, filaDoc);
                    contenedorAcompanantes.appendChild(card);
                }
            }

            function recalcular(usarIniciales = false) {
                const pax = Math.min(10, Math.max(1, parseInt(selectNumPasajeros?.value || '1', 10) || 1));
                const total = Math.round(((precioUnitario * pax) + cargoAsientos) * 100) / 100;

                if (displayPasajeros) displayPasajeros.textContent = String(pax);
                if (displaySubtotal) displaySubtotal.textContent = formatMoney(total);
                if (displayTotal) displayTotal.textContent = formatMoney(total);

                if (linkAsientos) {
                    const url = new URL(linkAsientos.href, window.location.origin);
                    url.searchParams.set('paquete_id', String(paqueteId));
                    url.searchParams.set('adultos', String(pax));
                    if (inputFechaViaje?.value) {
                        url.searchParams.set('fecha_viaje', inputFechaViaje.value);
                    }
                    linkAsientos.href = url.pathname + url.search;
                }

                renderAcompanantes(pax, usarIniciales);
            }

            selectNumPasajeros?.addEventListener('change', () => recalcular(false));
            inputFechaViaje?.addEventListener('change', () => {
                if (linkAsientos && inputFechaViaje.value) {
                    const url = new URL(linkAsientos.href, window.location.origin);
                    url.searchParams.set('fecha_viaje', inputFechaViaje.value);
                    linkAsientos.href = url.pathname + url.search;
                }
            });

            formViajero?.addEventListener('submit', (e) => {
                if (! formViajero.checkValidity()) {
                    e.preventDefault();
                    formViajero.reportValidity();
                }
            });

            recalcular(true);
        });
    </script>
</x-layout>
