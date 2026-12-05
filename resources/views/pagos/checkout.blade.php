
<x-layout>
    <section style="max-width:850px;margin:45px auto;padding:24px;">

        <h1>Finalizar pago</h1>

        <p style="color:#64748b;margin:12px 0 25px;">
            Selecciona un método de pago para tu reserva.
        </p>

        <div style="background:#fff;padding:28px;border-radius:14px;
                    border:1px solid #ddd;">

            <p style="color:#a16207;font-weight:bold;">
                SIMULACIÓN ACADÉMICA — SIN COBRO REAL
            </p>

            <h2 style="margin:20px 0;">Resumen de reserva</h2>

            <p><strong>Reserva:</strong> #{{ $reserva->id }}</p>
            <p><strong>Paquete / Servicio:</strong> {{ $paquete->titulo }}</p>
            <p><strong>Destino:</strong> {{ $paquete->destino }}</p>
            @if (isset($paquete->incluye_hotel) && $paquete->incluye_hotel !== null)
                <p>
                    <strong>Incluye:</strong>
                    {{ $paquete->incluye_hotel ? 'Alojamiento' : 'Sin alojamiento' }}
                    · {{ $paquete->incluye_vuelo ? 'Vuelo' : 'Sin vuelo' }}
                    · {{ $paquete->incluye_tour ? 'Actividades / Tours' : 'Sin actividades' }}
                </p>
            @endif
            <p><strong>Pasajeros:</strong> {{ $reserva->num_pasajeros }}</p>
            @php
                $asientosCheck = $reserva->pasajeros->pluck('asiento')->filter()->values();
            @endphp
            @if ($asientosCheck->isNotEmpty())
                <p><strong>Asientos asignados:</strong> <span style="display: inline-block; padding: 3px 9px; background: #e0f2fe; color: #0284c7; border-radius: 6px; font-weight: 700;">{{ $asientosCheck->implode(', ') }}</span></p>
            @endif

            @if ($incluyeVuelo && $reserva->pasajeros->isNotEmpty() && $reserva->estado !== 'pendiente')
                <div style="margin-top: 12px; padding: 12px 14px; background: #f8fafc; border: 1px solid #e2e8f0; border-radius: 10px;">
                    <strong style="display: block; font-size: 13px; color: #0f172a; margin-bottom: 6px;">Categorías de asiento contratadas:</strong>
                    <ul style="list-style: none; padding: 0; margin: 0; display: grid; gap: 6px;">
                        @foreach ($reserva->pasajeros as $pax)
                            <li style="display: flex; justify-content: space-between; font-size: 13px; color: #334155;">
                                <span>{{ $pax->nombre }} @if($pax->asiento) <strong style="color:#0284c7;">({{ $pax->asiento }})</strong> @endif</span>
                                <span>
                                    <strong>{{ $pax->nombreTipoAsiento() }}</strong>
                                    @if ((float) $pax->precio_asiento > 0)
                                        (+{{ $moneda }} {{ number_format((float) $pax->precio_asiento, 2) }})
                                    @else
                                        (Incluido)
                                    @endif
                                </span>
                            </li>
                        @endforeach
                    </ul>
                </div>
            @endif

            <hr style="margin:24px 0;">

            <h2 id="checkout-header-total" style="color:#0b1c27; margin-bottom: 12px;">
                {{ $moneda }}
                {{ number_format($reserva->total, 2) }}
            </h2>

            <p>Estado: <strong>{{ ucfirst($reserva->estado) }}</strong></p>
            <div style="margin-top: 12px;">
                <a href="{{ auth()->user()?->esAdmin() ? route('admin.reservas.show', $reserva->id) : route('dashboard') }}" style="display: inline-flex; align-items: center; gap: 5px; color: #0284c7; font-weight: 600; text-decoration: none; font-size: 14px;">
                    Ver registro completo en {{ auth()->user()?->esAdmin() ? 'Panel Admin' : 'Mis Viajes' }} &rarr;
                </a>
            </div>

            @if(session('error'))
                <p style="color:#b91c1c;margin-top:16px;">
                    {{ session('error') }}
                </p>
            @endif

            @if($errors->any())
                <div style="color:#b91c1c;margin-top:16px;">
                    @foreach($errors->all() as $error)
                        <p>{{ $error }}</p>
                    @endforeach
                </div>
            @endif

            @if($pagoAprobado)
                <div style="padding:20px;background:#ecfdf5;
                            border-radius:10px;margin-top:25px;">
                    <h3>Pago de prueba aprobado</h3>
                    <p>La reserva quedó confirmada en la simulación.</p>

                    <a href="{{ route('pagos.comprobante', $pagoAprobado->id) }}"
                       style="display:inline-block;margin-top:15px;
                              background:#0b1c27;color:white;
                              padding:13px 20px;border-radius:8px;
                              text-decoration:none;">
                        Ver comprobante de prueba
                    </a>
                </div>

            @elseif($reserva->estado === 'pendiente' && ! ($vueloDisponible ?? true))

                <div style="margin-top: 24px; padding: 18px 20px; background: #fef2f2; border: 1px solid #fecaca; border-radius: 12px; color: #991b1b;">
                    <strong style="display: block; font-size: 15px; margin-bottom: 6px;">
                        Vuelo no disponible para pago ni check-in
                    </strong>
                    <p style="margin: 0 0 14px; font-size: 14px; line-height: 1.5;">
                        {{ $avisoVueloNoDisponible }}
                    </p>
                    <div style="display: flex; flex-wrap: wrap; gap: 10px;">
                        <a href="{{ route('search') }}" style="display: inline-block; padding: 10px 16px; background: #0b1c27; color: #fff; border-radius: 8px; font-weight: 600; text-decoration: none; font-size: 13.5px;">
                            Buscar otro vuelo
                        </a>
                        <a href="{{ route('dashboard') }}" style="display: inline-block; padding: 10px 16px; background: #fff; color: #0b1c27; border: 1px solid #cbd5e1; border-radius: 8px; font-weight: 600; text-decoration: none; font-size: 13.5px;">
                            Volver a Mis Viajes
                        </a>
                    </div>
                </div>

            @elseif($reserva->estado === 'pendiente')

                <form method="POST"
                      action="{{ route('pagos.simular', $reserva->id) }}"
                      style="margin-top:24px;">

                    @csrf

                    <input type="hidden"
                           name="intento_id"
                           value="{{ $intentoId }}">

                    @if ($incluyeVuelo)
                        @php
                            $pasajerosCheckout = $reserva->pasajeros->isNotEmpty()
                                ? $reserva->pasajeros->values()->map(fn ($p, $idx) => [
                                    'clave' => (string) $p->id,
                                    'numero' => $idx + 1,
                                    'nombre' => $p->nombre ?: 'Pasajero ' . ($idx + 1),
                                    'es_titular' => (bool) $p->es_titular,
                                    'tipo_actual' => old('tipos_asiento.' . $p->id, $p->tipo_asiento ?: 'std'),
                                ])
                                : collect(range(0, max(1, (int) $reserva->num_pasajeros) - 1))->map(fn ($idx) => [
                                    'clave' => 'new_' . $idx,
                                    'numero' => $idx + 1,
                                    'nombre' => 'Pasajero ' . ($idx + 1),
                                    'es_titular' => $idx === 0,
                                    'tipo_actual' => old('tipos_asiento.new_' . $idx, 'std'),
                                ]);
                        @endphp

                        <div style="margin-bottom: 26px; padding: 18px; border: 1px solid #cbd5e1; border-radius: 12px; background: #f8fafc;"
                             id="seat-type-selector"
                             data-base-amount="{{ number_format($montoBase, 2, '.', '') }}"
                             data-currency="{{ $moneda }}">
                            <h3 style="margin: 0 0 6px; color: #0f172a;">
                                1. Tipo de asiento por pasajero
                            </h3>
                            <p style="margin: 0 0 14px; font-size: 13px; color: #475569; line-height: 1.45;">
                                Selecciona el tipo de asiento que deseas pagar para cada viajero. La ubicación exacta en el avión se elegirá en el <strong>Check-in</strong> (48h antes del vuelo).
                            </p>

                            <div style="display: flex; flex-wrap: wrap; gap: 8px; margin-bottom: 14px;">
                                @foreach ($tiposAsiento as $codigo => $infoTipo)
                                    <span style="display: inline-flex; align-items: center; gap: 6px; padding: 5px 10px; border-radius: 999px; font-size: 12px; font-weight: 600; background: {{ $codigo === 'biz' ? '#fef3c7' : ($codigo === 'xl' ? '#e0f2fe' : '#e2e8f0') }}; color: {{ $codigo === 'biz' ? '#92400e' : ($codigo === 'xl' ? '#075985' : '#334155') }};">
                                        {{ $infoTipo['nombre'] }}:
                                        {{ (float) $infoTipo['precio'] > 0 ? '+'.$moneda.' '.number_format((float) $infoTipo['precio'], 2) : 'Incluido' }}
                                    </span>
                                @endforeach
                            </div>

                            <div style="display: grid; gap: 10px;">
                                @foreach ($pasajerosCheckout as $itemPax)
                                    @php
                                        $precioActual = (float) ($tiposAsiento[$itemPax['tipo_actual']]['precio'] ?? 0);
                                    @endphp
                                    <div style="display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: 12px; padding: 12px 14px; background: #fff; border: 1px solid #e2e8f0; border-radius: 10px;">
                                        <div>
                                            <div style="font-weight: 700; color: #0f172a; font-size: 14px;">
                                                {{ $itemPax['numero'] }}. {{ $itemPax['nombre'] }}
                                                @if ($itemPax['es_titular'])
                                                    <span style="margin-left: 6px; padding: 2px 7px; font-size: 11px; border-radius: 999px; background: #dbeafe; color: #1d4ed8; font-weight: 600;">Titular</span>
                                                @endif
                                            </div>
                                            <div style="font-size: 12px; color: #64748b; margin-top: 2px;" data-row-price-label>
                                                {{ $precioActual > 0 ? '+'.$moneda.' '.number_format($precioActual, 2) : 'Sin cargo adicional (Incluido)' }}
                                            </div>
                                        </div>

                                        <select name="tipos_asiento[{{ $itemPax['clave'] }}]"
                                                aria-label="Tipo de asiento para {{ $itemPax['nombre'] }}"
                                                data-seat-type-select
                                                style="min-width: 240px; padding: 9px 12px; border: 1px solid #cbd5e1; border-radius: 8px; font-size: 14px; font-weight: 600; color: #0f172a; background: #fff;">
                                            @foreach ($tiposAsiento as $codigo => $infoTipo)
                                                <option value="{{ $codigo }}"
                                                        data-price="{{ number_format((float) $infoTipo['precio'], 2, '.', '') }}"
                                                        @selected($itemPax['tipo_actual'] === $codigo)>
                                                    {{ $infoTipo['nombre'] }} — {{ (float) $infoTipo['precio'] > 0 ? '+'.$moneda.' '.number_format((float) $infoTipo['precio'], 2) : 'US$ 0.00 (Incluido)' }}
                                                </option>
                                            @endforeach
                                        </select>
                                    </div>
                                @endforeach
                            </div>

                            <div style="margin-top: 14px; padding-top: 12px; border-top: 1px dashed #cbd5e1; display: grid; gap: 4px; font-size: 14px; color: #334155;">
                                <div style="display: flex; justify-content: space-between;">
                                    <span>Reserva base ({{ $reserva->num_pasajeros }} {{ $reserva->num_pasajeros === 1 ? 'pasajero' : 'pasajeros' }}):</span>
                                    <strong>{{ $moneda }} {{ number_format($montoBase, 2) }}</strong>
                                </div>
                                <div style="display: flex; justify-content: space-between;">
                                    <span>Suplemento por tipo de asiento:</span>
                                    <strong id="seat-supplement-display">{{ $moneda }} {{ number_format($suplementoAsientos, 2) }}</strong>
                                </div>
                                <div style="display: flex; justify-content: space-between; font-size: 16px; color: #0b1c27; margin-top: 4px;">
                                    <strong>Total final a pagar:</strong>
                                    <strong id="checkout-total-display">{{ $moneda }} {{ number_format($reserva->total, 2) }}</strong>
                                </div>
                            </div>
                        </div>
                    @endif

                    <h3 style="margin-top:20px;">
                        {{ $incluyeVuelo ? '2. Selecciona tu método de pago' : 'Selecciona tu método de pago' }}
                    </h3>

                    <div style="display:grid;gap:12px;">

                        <label style="padding:16px;border:1px solid #ddd;
                                      border-radius:8px;">
                            <input type="radio" name="metodo"
                                   value="tarjeta" checked>
                            Tarjeta de crédito o débito
                        </label>

                        <label style="padding:16px;border:1px solid #ddd;
                                      border-radius:8px;">
                            <input type="radio" name="metodo" value="yape">
                            Yape
                        </label>

                        <label style="padding:16px;border:1px solid #ddd;
                                      border-radius:8px;">
                            <input type="radio" name="metodo" value="plin">
                            Plin
                        </label>

                        <label style="padding:16px;border:1px solid #ddd;
                                      border-radius:8px;">
                            <input type="radio" name="metodo"
                                   value="transferencia">
                            Transferencia bancaria
                        </label>

                    </div>

                    <p style="font-size:13px;color:#64748b;margin-top:16px;">
                        No ingreses números de tarjetas, contraseñas
                        ni datos bancarios reales.
                    </p>

                    <div style="display:flex;flex-wrap:wrap;
                                gap:12px;margin-top:25px;">

                        <button type="submit"
                                name="resultado"
                                value="aprobado"
                                style="background:#0b1c27;color:white;
                                       border:0;padding:14px 22px;
                                       border-radius:8px;cursor:pointer;">
                            Simular pago aprobado
                        </button>

                        <button type="submit"
                                name="resultado"
                                value="rechazado"
                                style="background:white;color:#b91c1c;
                                       border:1px solid #b91c1c;
                                       padding:14px 22px;border-radius:8px;
                                       cursor:pointer;">
                            Simular pago rechazado
                        </button>

                    </div>
                </form>

            @else
                <p style="margin-top:25px;">
                    Esta reserva no está disponible para nuevos pagos.
                </p>
            @endif

            <h3 style="margin-top:35px;">Historial de pagos</h3>

            @forelse($pagos as $pago)
                <p style="margin-top:10px;">
                    Operación #{{ $pago->id }} —
                    {{ ucfirst($pago->metodo) }} —
                    {{ ucfirst($pago->estado) }}
                </p>
            @empty
                <p style="color:#64748b;margin-top:10px;">
                    Todavía no hay pagos registrados.
                </p>
            @endforelse

        </div>
    </section>

    @if ($reserva->estado === 'pendiente' && $incluyeVuelo)
        <script>
            document.addEventListener('DOMContentLoaded', () => {
                const container = document.getElementById('seat-type-selector');
                if (!container) {
                    return;
                }

                const baseAmount = parseFloat(container.dataset.baseAmount || '0');
                const currency = container.dataset.currency || 'USD';
                const selects = container.querySelectorAll('[data-seat-type-select]');
                const supplementDisplay = document.getElementById('seat-supplement-display');
                const totalDisplay = document.getElementById('checkout-total-display');
                const headerTotal = document.getElementById('checkout-header-total');

                const formatMoney = (value) => `${currency} ${value.toLocaleString('en-US', {
                    minimumFractionDigits: 2,
                    maximumFractionDigits: 2,
                })}`;

                const recalculate = () => {
                    let supplement = 0;

                    selects.forEach((select) => {
                        const selectedOption = select.options[select.selectedIndex];
                        const price = parseFloat(selectedOption?.dataset.price || '0');
                        supplement += price;

                        const row = select.closest('div');
                        const rowLabel = row?.querySelector('[data-row-price-label]');
                        if (rowLabel) {
                            rowLabel.textContent = price > 0
                                ? `+${formatMoney(price)}`
                                : 'Sin cargo adicional (Incluido)';
                        }
                    });

                    const finalTotal = baseAmount + supplement;

                    if (supplementDisplay) {
                        supplementDisplay.textContent = formatMoney(supplement);
                    }
                    if (totalDisplay) {
                        totalDisplay.textContent = formatMoney(finalTotal);
                    }
                    if (headerTotal) {
                        headerTotal.textContent = formatMoney(finalTotal);
                    }
                };

                selects.forEach((select) => select.addEventListener('change', recalculate));
                recalculate();
            });
        </script>
    @endif
</x-layout>
