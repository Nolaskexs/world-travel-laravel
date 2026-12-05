<x-layout>
    <x-slot:titulo>
        World Travel | Check-in de Vuelo #{{ $reserva->id }}
    </x-slot:titulo>

    <x-slot:recursos>
        @vite(['resources/css/styles.css', 'resources/js/main.js'])
    </x-slot:recursos>

    <x-checkout-estilos />

    <main class="wt-checkout">
        <div class="checkout-container">

            <a href="{{ route('dashboard') }}" class="checkout-volver">
                &larr; Volver a Mis viajes
            </a>

            <div class="checkout-heading" style="display: flex; flex-wrap: wrap; justify-content: space-between; align-items: flex-end; gap: 16px;">
                <div>
                    <span class="checkout-eyebrow">WORLD TRAVEL / CHECK-IN DE VUELO</span>
                    <h1>Check-in de tu vuelo · Reserva #{{ $reserva->id }}</h1>
                    <p>Revisa la información de tu itinerario aéreo, verifica los datos de los pasajeros y confirma tu check-in.</p>
                </div>

                <div style="display: flex; gap: 8px; flex-wrap: wrap; align-items: center;">
                    <span style="padding: 6px 12px; border-radius: 999px; font-size: 12px; font-weight: 700; background: #e0f2fe; color: #0369a1;">
                        Reserva: {{ ucfirst($reserva->estado) }}
                    </span>
                    @if ($elegibilidad['ya_realizado'])
                        <span style="padding: 6px 12px; border-radius: 999px; font-size: 12px; font-weight: 700; background: #dcfce7; color: #166534;">
                            Check-in: Realizado
                        </span>
                    @elseif ($elegibilidad['elegible'])
                        <span style="padding: 6px 12px; border-radius: 999px; font-size: 12px; font-weight: 700; background: #fef3c7; color: #92400e;">
                            Check-in: Pendiente
                        </span>
                    @else
                        <span style="padding: 6px 12px; border-radius: 999px; font-size: 12px; font-weight: 700; background: #f1f5f9; color: #475569;">
                            {{ $elegibilidad['etiqueta'] }}
                        </span>
                    @endif
                </div>
            </div>

            @if (session('success'))
                <div style="background: #dcfce7; border: 1px solid #86efac; color: #166534; padding: 15px 18px; border-radius: 12px; margin-bottom: 22px; font-weight: 600;">
                    {{ session('success') }}
                </div>
            @endif

            @if (session('error'))
                <div class="checkout-alerta--error" style="margin-bottom: 22px;">
                    <strong>No se pudo completar el check-in:</strong> {{ session('error') }}
                </div>
            @endif

            @if ($errors->any())
                <div class="checkout-alerta--error" style="margin-bottom: 22px;">
                    <strong>Por favor revisa los siguientes campos:</strong>
                    <ul>
                        @foreach ($errors->all() as $error)
                            <li>{{ $error }}</li>
                        @endforeach
                    </ul>
                </div>
            @endif

            @if (!empty($elegibilidad['modo_demo']))
                <div style="background: #eff6ff; border: 1px solid #93c5fd; color: #1e40af; padding: 13px 16px; border-radius: 10px; margin-bottom: 22px; font-size: 13.5px;">
                    <strong>Modo demostración activo:</strong> {{ $elegibilidad['mensaje'] }}
                </div>
            @endif

            {{-- ¿Qué hace el Check-in? --}}
            <div style="background: #f8fafc; border: 1px solid #dbe3eb; border-radius: 14px; padding: 16px 20px; margin-bottom: 22px;">
                <strong style="display: block; font-size: 14px; color: #0b2535; margin-bottom: 8px;">¿Qué hace el Check-in de vuelo? (Proceso Secundario · 48 horas antes)</strong>
                <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(210px, 1fr)); gap: 12px; font-size: 13px; color: #334155;">
                    <div><strong style="color: #0284c7;">1. Verifica tu vuelo:</strong> Confirmas tus tramos aéreos y validas los documentos (DNI / Pasaporte) de cada pasajero.</div>
                    <div><strong style="color: #0284c7;">2. Elige tus asientos:</strong> Seleccionas la ubicación exacta en el mapa interactivo del avión sin recargos adicionales.</div>
                    <div><strong style="color: #0284c7;">3. Confirma el abordaje:</strong> Bloqueas los asientos en la base de datos y obtienes tu comprobante de Check-in listo para imprimir.</div>
                </div>
            </div>

            @if ($elegibilidad['ya_realizado'])
                {{-- PANTALLA DE CONFIRMACIÓN EXITOSA / PASE DE ABORDAJE --}}
                <div class="checkout-grid">
                    <section class="checkout-card">
                        <div class="checkout-card-header">
                            <span class="checkout-numero" style="background: #dcfce7; color: #166534;">&#10003;</span>
                            <div>
                                <h2>Check-in confirmado</h2>
                                <p>Registrado el {{ $reserva->checkin_realizado_en?->format('d/m/Y H:i') ?? 'confirmado' }}</p>
                            </div>
                        </div>

                        <div style="background: #f0fdf4; border: 1px solid #bbf7d0; color: #166534; padding: 14px 16px; border-radius: 10px; margin-bottom: 20px; font-size: 14px;">
                            El check-in de esta reserva ya fue procesado. Los asientos asignados permanecen bloqueados y confirmados para tu embarque.
                        </div>

                        <h3 style="font-size: 16px; margin: 0 0 12px; color: #0b2535;">Vuelos confirmados</h3>
                        @foreach ($tramos as $tramo)
                            <div style="border: 1px solid #dbe3eb; border-radius: 12px; padding: 14px 16px; margin-bottom: 12px; background: #f8fafc;">
                                <div style="display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 8px; margin-bottom: 6px;">
                                    <strong style="color: #0b2535; font-size: 15px;">
                                        @if (count($tramos) > 1) Tramo {{ $tramo['orden'] }}: @endif
                                        {{ $tramo['codigo_vuelo'] }} · {{ $tramo['aerolinea'] }}
                                    </strong>
                                    <span style="padding: 3px 10px; border-radius: 999px; font-size: 11px; font-weight: 700; background: #dcfce7; color: #166534;">
                                        Check-in realizado
                                    </span>
                                </div>
                                <div style="font-size: 14px; color: #1e293b; font-weight: 600;">
                                    {{ $tramo['origen'] }} {{ $tramo['origen_iata'] ? "({$tramo['origen_iata']})" : '' }}
                                    &rarr;
                                    {{ $tramo['destino'] }} {{ $tramo['destino_iata'] ? "({$tramo['destino_iata']})" : '' }}
                                </div>
                                <div style="font-size: 13px; color: #64748b; margin-top: 4px;">
                                    Salida: <strong>{{ $tramo['fecha_salida']?->format('d/m/Y H:i') ?? ($reserva->fecha_viaje?->format('d/m/Y') ?? 'Por confirmar') }}</strong>
                                    @if (!empty($tramo['duracion_formateada']))
                                        · Duración: {{ $tramo['duracion_formateada'] }}
                                    @endif
                                </div>
                            </div>
                        @endforeach

                        <h3 style="font-size: 16px; margin: 22px 0 12px; color: #0b2535;">Pasajeros y asientos asignados</h3>
                        @foreach ($reserva->pasajeros as $idx => $pasajero)
                            <div style="display: flex; justify-content: space-between; align-items: center; gap: 12px; padding: 12px 14px; border: 1px solid #e2e8f0; border-radius: 10px; margin-bottom: 10px;">
                                <div>
                                    <strong style="display: block; color: #0f172a;">
                                        {{ $pasajero->nombre }}
                                        @if ($pasajero->es_titular || $idx === 0)
                                            <span style="font-size: 11px; background: #eaf3f8; color: #236487; padding: 2px 7px; border-radius: 999px; margin-left: 6px;">Titular</span>
                                        @endif
                                    </strong>
                                    <span style="font-size: 13px; color: #64748b;">
                                        {{ $pasajero->tipo_documento ? $pasajero->tipo_documento . ': ' : 'Documento: ' }}{{ $pasajero->documento }}
                                        @if ($pasajero->nacionalidad)
                                            · {{ $pasajero->nacionalidad }}
                                        @endif
                                    </span>
                                </div>
                                <span style="padding: 6px 12px; background: #e0f2fe; color: #0369a1; border-radius: 8px; font-weight: 800; font-size: 13px; white-space: nowrap;">
                                    Asiento {{ $pasajero->asiento ?: 'Asignado' }}
                                </span>
                            </div>
                        @endforeach

                        <div style="display: flex; gap: 12px; flex-wrap: wrap; margin-top: 20px;">
                            <button type="button" onclick="window.print()" class="checkout-submit" style="width: auto; padding: 12px 20px;">
                                Imprimir resumen de check-in
                            </button>
                            <a href="{{ route('dashboard') }}" style="padding: 12px 20px; border-radius: 9px; background: #eaf3f8; color: #236487; font-weight: 700; text-decoration: none;">
                                Volver a Mis viajes
                            </a>
                        </div>
                    </section>

                    <aside class="checkout-card checkout-resumen">
                        <div class="checkout-card-header">
                            <span class="checkout-numero">02</span>
                            <div>
                                <h2>Estado del servicio</h2>
                                <p>Información consolidada</p>
                            </div>
                        </div>

                        <div class="checkout-fila">
                            <span>Reserva</span>
                            <strong>#{{ $reserva->id }}</strong>
                        </div>
                        <div class="checkout-fila">
                            <span>Tipo de reserva</span>
                            <strong>{{ ucfirst($reserva->tipoServicioEfectivo()) }}</strong>
                        </div>
                        <div class="checkout-fila">
                            <span>Estado de reserva</span>
                            <strong>{{ ucfirst($reserva->estado) }}</strong>
                        </div>
                        <div class="checkout-fila">
                            <span>Estado de pago</span>
                            <strong>{{ $pagoAprobado ? 'Aprobado' : 'Pendiente' }}</strong>
                        </div>
                        <div class="checkout-fila">
                            <span>Estado de check-in</span>
                            <strong style="color: #166534;">Realizado</strong>
                        </div>
                        <div class="checkout-fila">
                            <span>Fecha de check-in</span>
                            <strong>{{ $reserva->checkin_realizado_en?->format('d/m/Y H:i') }}</strong>
                        </div>
                        <div class="checkout-fila">
                            <span>Total pagado</span>
                            <strong>US$ {{ number_format((float) $reserva->total, 2) }}</strong>
                        </div>
                        <div style="margin-top: 16px;">
                            <a href="{{ route('reservas.detalle', $reserva) }}" class="checkout-enlace">
                                Ver detalle completo de la reserva &rarr;
                            </a>
                        </div>
                    </aside>
                </div>

            @elseif (! $elegibilidad['elegible'])
                {{-- NO ELEGIBLE TODAVÍA O NO APLICA --}}
                <div class="checkout-card" style="max-width: 780px;">
                    <div class="checkout-card-header">
                        <span class="checkout-numero" style="background: #fef3c7; color: #92400e;">!</span>
                        <div>
                            <h2>Check-in no disponible</h2>
                            <p>{{ $elegibilidad['etiqueta'] }}</p>
                        </div>
                    </div>

                    <div class="checkout-nota" style="background: #fffbeb; border-color: #fde68a; color: #92400e;">
                        {{ $elegibilidad['mensaje'] }}
                    </div>

                    @if ($elegibilidad['incluye_vuelo'] && !empty($tramos))
                        <h3 style="font-size: 16px; margin: 18px 0 10px; color: #0b2535;">Información del vuelo asociado</h3>
                        @foreach ($tramos as $tramo)
                            <div style="border: 1px solid #e2e8f0; border-radius: 10px; padding: 12px 14px; margin-bottom: 10px; background: #f8fafc;">
                                <strong>{{ $tramo['codigo_vuelo'] }} · {{ $tramo['aerolinea'] }}</strong>
                                <div style="font-size: 14px; color: #334155; margin-top: 4px;">
                                    {{ $tramo['origen'] }} {{ $tramo['origen_iata'] ? "({$tramo['origen_iata']})" : '' }}
                                    &rarr;
                                    {{ $tramo['destino'] }} {{ $tramo['destino_iata'] ? "({$tramo['destino_iata']})" : '' }}
                                </div>
                                @if ($tramo['fecha_salida'])
                                    <div style="font-size: 13px; color: #64748b; margin-top: 4px;">
                                        Salida programada: <strong>{{ $tramo['fecha_salida']->format('d/m/Y H:i') }}</strong>
                                    </div>
                                @endif
                            </div>
                        @endforeach
                    @endif

                    <div style="display: flex; gap: 12px; flex-wrap: wrap; margin-top: 18px;">
                        @if (in_array($elegibilidad['motivo'], ['reserva_no_confirmada', 'pago_pendiente'], true) && $reserva->estado === 'pendiente')
                            <a href="{{ route('pagos.show', $reserva->id) }}" class="checkout-submit" style="width: auto; padding: 12px 20px; text-decoration: none;">
                                Ir a pagar reserva &rarr;
                            </a>
                        @endif
                        <a href="{{ route('reservas.detalle', $reserva) }}" style="padding: 12px 20px; border-radius: 9px; background: #eaf3f8; color: #236487; font-weight: 700; text-decoration: none;">
                            Ver detalle de reserva
                        </a>
                        <a href="{{ route('dashboard') }}" style="padding: 12px 20px; border-radius: 9px; background: #f1f5f9; color: #334155; font-weight: 600; text-decoration: none;">
                            Volver a Mis viajes
                        </a>
                    </div>
                </div>

            @else
                {{-- FORMULARIO ACTIVO DE CHECK-IN (SIN CAMBIO DE ASIENTOS) --}}
                <div class="checkout-grid">
                    <section class="checkout-card">
                        <div class="checkout-card-header">
                            <span class="checkout-numero">01</span>
                            <div>
                                <h2>Confirmación de vuelo y pasajeros</h2>
                                <p>Verifica los datos de los viajeros y sus asientos asignados antes de confirmar el check-in.</p>
                            </div>
                        </div>

                        <form method="POST" action="{{ route('checkin.store', $reserva) }}" id="formCheckin">
                            @csrf

                            <div style="margin-bottom: 22px;">
                                <h3 style="font-size: 15px; font-weight: 700; color: #0b2535; margin: 0 0 10px;">
                                    {{ count($tramos) > 1 ? 'Tramos de vuelo incluidos en esta reserva' : 'Vuelo incluido en el check-in' }}
                                </h3>

                                @foreach ($tramos as $tramo)
                                    <label style="display: block; border: 1px solid #cbd5e1; border-radius: 12px; padding: 14px 16px; margin-bottom: 10px; background: #f8fafc; cursor: pointer;">
                                        <div style="display: flex; justify-content: space-between; align-items: center; gap: 10px;">
                                            <div style="display: flex; align-items: center; gap: 10px;">
                                                <input type="checkbox"
                                                       name="tramos[]"
                                                       value="{{ $tramo['tramo_id'] }}"
                                                       checked
                                                       style="width: 17px; height: 17px;">
                                                <div>
                                                    <strong style="color: #0b2535; font-size: 15px;">
                                                        @if (count($tramos) > 1) Tramo {{ $tramo['orden'] }}: @endif
                                                        {{ $tramo['codigo_vuelo'] }} · {{ $tramo['aerolinea'] }}
                                                    </strong>
                                                    <div style="font-size: 13.5px; color: #334155; margin-top: 2px;">
                                                        {{ $tramo['origen'] }} {{ $tramo['origen_iata'] ? "({$tramo['origen_iata']})" : '' }}
                                                        &rarr;
                                                        {{ $tramo['destino'] }} {{ $tramo['destino_iata'] ? "({$tramo['destino_iata']})" : '' }}
                                                    </div>
                                                </div>
                                            </div>
                                            <div style="text-align: right; font-size: 12.5px; color: #475569;">
                                                <div>Salida</div>
                                                <strong>{{ $tramo['fecha_salida']?->format('d/m/Y H:i') ?? ($reserva->fecha_viaje?->format('d/m/Y') ?? 'Por definir') }}</strong>
                                            </div>
                                        </div>
                                    </label>
                                @endforeach
                            </div>

                            @php
                                $todosConAsiento = $reserva->pasajeros->isNotEmpty()
                                    && ! $reserva->pasajeros->contains(fn ($p) => empty($p->asiento));
                            @endphp

                            <div style="margin-bottom: 20px;">
                                <div style="display: flex; justify-content: space-between; align-items: center; gap: 12px; flex-wrap: wrap; margin-bottom: 10px;">
                                    <h3 style="font-size: 15px; font-weight: 700; color: #0b2535; margin: 0;">
                                        Pasajeros y selección de asientos
                                    </h3>
                                    <a href="{{ route('asientos.index', ['reserva_id' => $reserva->id]) }}"
                                       style="display: inline-flex; align-items: center; gap: 6px; padding: 8px 14px; border-radius: 8px; background: #0284c7; color: #fff; font-size: 13px; font-weight: 700; text-decoration: none;">
                                        {{ $todosConAsiento ? 'Cambiar asientos en el mapa' : 'Elegir asientos en el mapa del avión' }} &rarr;
                                    </a>
                                </div>

                                @if (! $todosConAsiento)
                                    <div style="background: #fffbeb; border: 1px solid #fde68a; color: #92400e; padding: 13px 15px; border-radius: 10px; margin-bottom: 14px; font-size: 13.5px;">
                                        <strong>Paso obligatorio:</strong> Aún faltan pasajeros por asignar asiento. Haz clic en <strong>"Elegir asientos en el mapa del avión"</strong> para seleccionar tus ubicaciones antes de confirmar el check-in.
                                    </div>
                                @else
                                    <div style="background: #f0fdf4; border: 1px solid #bbf7d0; color: #166534; padding: 12px 15px; border-radius: 10px; margin-bottom: 14px; font-size: 13.5px;">
                                        <strong>Asientos seleccionados:</strong> Todos los pasajeros tienen asiento asignado. Verifica sus documentos y confirma el check-in abajo.
                                    </div>
                                @endif

                                @foreach ($reserva->pasajeros as $idx => $pasajero)
                                    <div style="border: 1px solid #dbe3eb; border-radius: 12px; padding: 16px; margin-bottom: 14px; background: #fff;">
                                        <div style="display: flex; justify-content: space-between; align-items: center; gap: 10px; margin-bottom: 12px; flex-wrap: wrap;">
                                            <div>
                                                <strong style="font-size: 15px; color: #0b2535;">{{ $pasajero->nombre }}</strong>
                                                @if ($pasajero->es_titular || $idx === 0)
                                                    <span style="font-size: 11px; background: #eaf3f8; color: #236487; padding: 2px 8px; border-radius: 999px; font-weight: 700; margin-left: 6px;">
                                                        Titular
                                                    </span>
                                                @else
                                                    <span style="font-size: 11px; background: #f1f5f9; color: #475569; padding: 2px 8px; border-radius: 999px; font-weight: 600; margin-left: 6px;">
                                                        Pasajero {{ $idx + 1 }}
                                                    </span>
                                                @endif
                                                @php
                                                    $tipoPaxCheckin = $pasajero->tipo_asiento ?: 'std';
                                                @endphp
                                                <span style="font-size: 11px; background: {{ $tipoPaxCheckin === 'biz' ? '#fef3c7' : ($tipoPaxCheckin === 'xl' ? '#e0f2fe' : '#f1f5f9') }}; color: {{ $tipoPaxCheckin === 'biz' ? '#92400e' : ($tipoPaxCheckin === 'xl' ? '#075985' : '#334155') }}; padding: 2px 8px; border-radius: 999px; font-weight: 700; margin-left: 4px;">
                                                    {{ $pasajero->nombreTipoAsiento() }}
                                                </span>
                                            </div>
                                            @if ($pasajero->asiento)
                                                <span style="padding: 6px 12px; background: #dcfce7; color: #166534; border-radius: 8px; font-weight: 800; font-size: 13px;">
                                                    Asiento elegido: {{ $pasajero->asiento }}
                                                </span>
                                            @else
                                                <span style="padding: 6px 12px; background: #fef3c7; color: #92400e; border-radius: 8px; font-weight: 700; font-size: 13px;">
                                                    Pendiente de selección
                                                </span>
                                            @endif
                                        </div>

                                        <div style="display: grid; grid-template-columns: 0.9fr 1.2fr 1fr; gap: 12px;">
                                            <div class="checkout-campo" style="margin-bottom: 0;">
                                                <label for="pax_tipo_{{ $pasajero->id }}">Tipo doc.</label>
                                                <select name="pasajeros[{{ $pasajero->id }}][tipo_documento]" id="pax_tipo_{{ $pasajero->id }}">
                                                    <option value="DNI" {{ old("pasajeros.{$pasajero->id}.tipo_documento", $pasajero->tipo_documento ?? 'DNI') === 'DNI' ? 'selected' : '' }}>DNI</option>
                                                    <option value="Pasaporte" {{ old("pasajeros.{$pasajero->id}.tipo_documento", $pasajero->tipo_documento) === 'Pasaporte' ? 'selected' : '' }}>Pasaporte</option>
                                                    <option value="CE" {{ old("pasajeros.{$pasajero->id}.tipo_documento", $pasajero->tipo_documento) === 'CE' ? 'selected' : '' }}>Carné de Extranjería</option>
                                                </select>
                                            </div>

                                            <div class="checkout-campo" style="margin-bottom: 0;">
                                                <label for="pax_doc_{{ $pasajero->id }}">Número de documento *</label>
                                                <input type="text"
                                                       name="pasajeros[{{ $pasajero->id }}][documento]"
                                                       id="pax_doc_{{ $pasajero->id }}"
                                                       value="{{ old("pasajeros.{$pasajero->id}.documento", $pasajero->documento) }}"
                                                       minlength="4"
                                                       maxlength="30"
                                                       required>
                                            </div>

                                            <div class="checkout-campo" style="margin-bottom: 0;">
                                                <label for="pax_nac_{{ $pasajero->id }}">Nacionalidad <span class="opcional">(Opcional)</span></label>
                                                <input type="text"
                                                       name="pasajeros[{{ $pasajero->id }}][nacionalidad]"
                                                       id="pax_nac_{{ $pasajero->id }}"
                                                       placeholder="Ej. Peruana"
                                                       value="{{ old("pasajeros.{$pasajero->id}.nacionalidad", $pasajero->nacionalidad) }}"
                                                       maxlength="60">
                                            </div>
                                        </div>
                                    </div>
                                @endforeach
                            </div>

                            <label style="display: flex; align-items: flex-start; gap: 10px; padding: 13px 14px; background: #f8fafc; border: 1px solid #dbe3eb; border-radius: 10px; margin-bottom: 20px; font-size: 13.5px; cursor: pointer;">
                                <input type="checkbox"
                                       name="acepta_condiciones"
                                       value="1"
                                       {{ old('acepta_condiciones') ? 'checked' : '' }}
                                       required
                                       style="width: 18px; height: 18px; margin-top: 2px;">
                                <span>Confirmo que los datos y documentos de los pasajeros son verídicos y acepto registrar el check-in para los asientos asignados.</span>
                            </label>

                            <button type="submit"
                                    class="checkout-submit"
                                    id="btnConfirmarCheckin"
                                    {{ $todosConAsiento ? '' : 'disabled style=opacity:0.55;cursor:not-allowed;' }}>
                                {{ $todosConAsiento ? 'Confirmar check-in' : 'Primero elige los asientos en el mapa' }}
                                <span aria-hidden="true">&rarr;</span>
                            </button>
                        </form>
                    </section>

                    <aside class="checkout-card checkout-resumen">
                        <div class="checkout-card-header">
                            <span class="checkout-numero">02</span>
                            <div>
                                <h2>Resumen del vuelo</h2>
                                <p>Datos de la reserva #{{ $reserva->id }}</p>
                            </div>
                        </div>

                        @php
                            $tramoPrincipal = $tramos[0] ?? null;
                        @endphp

                        @if ($tramoPrincipal)
                            <div class="checkout-servicio">
                                <strong>{{ $tramoPrincipal['codigo_vuelo'] }} · {{ $tramoPrincipal['aerolinea'] }}</strong>
                                {{ $tramoPrincipal['origen'] }} {{ $tramoPrincipal['origen_iata'] ? "({$tramoPrincipal['origen_iata']})" : '' }}
                                &rarr;
                                {{ $tramoPrincipal['destino'] }} {{ $tramoPrincipal['destino_iata'] ? "({$tramoPrincipal['destino_iata']})" : '' }}
                            </div>
                        @endif

                        <div class="checkout-fila">
                            <span>Tipo de reserva</span>
                            <strong>{{ ucfirst($reserva->tipoServicioEfectivo()) }}</strong>
                        </div>
                        <div class="checkout-fila">
                            <span>Estado de reserva</span>
                            <strong>{{ ucfirst($reserva->estado) }} (Pagada)</strong>
                        </div>
                        <div class="checkout-fila">
                            <span>Estado de check-in</span>
                            <strong style="color: #b45309;">Pendiente</strong>
                        </div>
                        <div class="checkout-fila">
                            <span>Fecha y hora de salida</span>
                            <strong>{{ $elegibilidad['fecha_salida']?->format('d/m/Y H:i') ?? ($reserva->fecha_viaje?->format('d/m/Y') ?? 'Por definir') }}</strong>
                        </div>
                        <div class="checkout-fila">
                            <span>Pasajeros</span>
                            <strong>{{ $reserva->pasajeros->count() ?: $reserva->num_pasajeros }}</strong>
                        </div>
                        <div class="checkout-fila">
                            <span>Asientos seleccionados</span>
                            <strong style="color: #0284c7;">
                                {{ $reserva->pasajeros->pluck('asiento')->filter()->implode(', ') ?: 'Pendiente (elegir en el mapa)' }}
                            </strong>
                        </div>

                        <p class="checkout-aclaracion">
                            Solo se gestiona el servicio de vuelo en esta pantalla.
                            @if ($reserva->paquete?->incluye_hotel || $reserva->oferta?->paquete?->incluye_hotel)
                                La información de alojamiento permanece disponible en el detalle de tu reserva.
                            @endif
                        </p>
                    </aside>
                </div>
            @endif

        </div>
    </main>
</x-layout>
