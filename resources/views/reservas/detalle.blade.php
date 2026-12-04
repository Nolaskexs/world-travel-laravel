<x-layout>
    <x-slot:titulo>World Travel | Detalle de reserva #{{ $reserva->id }}</x-slot:titulo>

    <x-slot:recursos>
        @vite(['resources/css/styles.css', 'resources/js/main.js'])
    </x-slot:recursos>

    <x-checkout-estilos />

    @php
        $snapshot = is_array($reserva->detalle_snapshot) ? $reserva->detalle_snapshot : [];
        $incluyeVuelo = (bool) ($elegibilidad['incluye_vuelo'] ?? $reserva->incluyeVuelo());
        $checkinPuede = (bool) ($elegibilidad['elegible'] ?? false);
        $checkinRealizado = (bool) ($elegibilidad['ya_realizado'] ?? false);
        $fechaViaje = $reserva->fecha_viaje?->format('d/m/Y')
            ?? ($reserva->fecha_entrada?->format('d/m/Y') ?? 'Por definir');
        $estadoLabel = match ($reserva->estado) {
            'confirmada' => 'Confirmada',
            'pendiente' => 'Pendiente de pago',
            'cancelada' => 'Cancelada',
            default => ucfirst((string) $reserva->estado),
        };
        $asientosTexto = $reserva->asientos ?: ($reserva->pasajeros->pluck('asiento')->filter()->implode(', ') ?: 'Por asignar / No aplica');
    @endphp

    <main class="wt-checkout">
        <div class="checkout-container">
            <a href="{{ route('dashboard') }}" class="checkout-volver">&larr; Volver a Mis viajes</a>

            <div class="checkout-heading">
                <span class="checkout-eyebrow">WORLD TRAVEL / MIS VIAJES</span>
                <h1>Detalle de reserva #{{ $reserva->id }}</h1>
                <p>Revisa la información de tu reserva, pasajeros y estado del servicio.</p>
            </div>

            @if (session('success'))
                <div class="checkout-nota" style="background:#ecfdf5; border-color:#86efac; color:#166534;">
                    {{ session('success') }}
                </div>
            @endif

            <div class="checkout-grid">
                <section class="checkout-card">
                    <div class="checkout-card-header">
                        <span class="checkout-numero">01</span>
                        <div>
                            <h2>Información de la reserva</h2>
                            <p>Datos principales del servicio contratado</p>
                        </div>
                    </div>

                    <div class="checkout-servicio">
                        <strong>{{ $reserva->detalle_servicio ?: ucfirst($reserva->tipo_servicio) }}</strong>
                        Estado: {{ $estadoLabel }}
                    </div>

                    <div class="checkout-detalle">
                        <div class="checkout-fila">
                            <span>Fecha</span>
                            <strong>{{ $fechaViaje }}</strong>
                        </div>
                        <div class="checkout-fila">
                            <span>Pasajeros</span>
                            <strong>{{ $reserva->num_pasajeros }}</strong>
                        </div>
                        <div class="checkout-fila">
                            <span>Asientos</span>
                            <strong>{{ $asientosTexto }}</strong>
                        </div>
                        <div class="checkout-fila">
                            <span>Estado</span>
                            <strong>{{ $estadoLabel }}</strong>
                        </div>
                        <div class="checkout-total">
                            <span>Total</span>
                            <strong>US$ {{ number_format((float) $reserva->total, 2) }}</strong>
                        </div>
                    </div>

                    <div style="margin-top: 24px;">
                        <h3 style="margin: 0 0 12px; font-size: 18px; color: #0b2535;">Pasajeros registrados</h3>
                        @forelse ($reserva->pasajeros as $p)
                            <div class="checkout-fila" style="align-items: flex-start;">
                                <div>
                                    <strong style="display:block; color:#0f172a;">
                                        {{ $p->nombre }}
                                        @if($p->es_titular)
                                            <span style="font-size:12px; color:#236487; font-weight:700;">(Titular)</span>
                                        @endif
                                    </strong>
                                    <span style="font-size:13px; color:#64748b;">Documento: {{ $p->documento ?: '—' }}</span>
                                </div>
                                <strong style="color:#236487;">{{ $p->asiento ?: 'Sin asiento' }}</strong>
                            </div>
                        @empty
                            <p class="checkout-aclaracion" style="margin-top:0;">No hay pasajeros registrados.</p>
                        @endforelse
                    </div>
                </section>

                <aside class="checkout-card">
                    <div class="checkout-card-header">
                        <span class="checkout-numero">02</span>
                        <div>
                            <h2>Acciones</h2>
                            <p>Pago, comprobante y check-in</p>
                        </div>
                    </div>

                    @if ($reserva->estado === 'pendiente')
                        <div class="checkout-nota">
                            Tu reserva está pendiente de pago. Completa el pago para confirmarla.
                        </div>
                        <a href="{{ route('pagos.show', $reserva->id) }}" class="checkout-submit" style="text-decoration:none; margin-bottom:10px;">
                            Pagar reserva
                            <span aria-hidden="true">&rarr;</span>
                        </a>
                    @endif

                    @if ($pagoAprobado)
                        <a href="{{ route('pagos.comprobante', $pagoAprobado->id) }}" class="checkout-enlace" style="font-size:14px; margin: 0 0 14px;">
                            Ver comprobante de pago
                        </a>
                    @endif

                    <div class="checkout-detalle" style="margin-top: 8px;">
                        <div class="checkout-servicio" style="margin-bottom: 14px;">
                            <strong>Check-in de vuelo</strong>
                            {{ $incluyeVuelo ? ($elegibilidad['mensaje'] ?? 'Consulta el estado del check-in.') : 'Esta reserva no incluye vuelo, por lo que no requiere check-in.' }}
                        </div>

                        @if ($incluyeVuelo)
                            @if ($checkinPuede || $checkinRealizado)
                                <a href="{{ route('checkin.show', $reserva->id) }}" class="checkout-submit" style="text-decoration:none;">
                                    {{ $checkinRealizado ? 'Ver check-in' : 'Realizar check-in' }}
                                    <span aria-hidden="true">&rarr;</span>
                                </a>
                            @else
                                <p class="checkout-aclaracion" style="margin-top:0;">
                                    El check-in se habilitará únicamente cuando corresponda según la regla de 48 horas, el estado de la reserva y el pago aprobado.
                                </p>
                            @endif
                        @endif
                    </div>
                </aside>
            </div>
        </div>
    </main>
</x-layout>
