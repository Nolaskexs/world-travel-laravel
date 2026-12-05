@props([
    'initialCount' => 1,
    'selectId' => null,
    'oldAcompanantes' => [],
    'titulo' => 'Datos de los acompañantes',
    'etiqueta' => 'Pasajero',
    'etiquetaSolo' => 'Solo viajero titular',
    'notaSolo' => 'Si viajas con más personas, aquí se registrarán los datos de cada pasajero adicional.',
])

@php
    $uid = 'acomp_' . \Illuminate\Support\Str::random(6);
    $countInicial = max(1, (int) $initialCount);
@endphp

<div id="{{ $uid }}_bloque" style="margin: 6px 0 20px;">
    <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 10px;">
        <strong style="font-size: 14px; color: #0b2535;">{{ $titulo }}</strong>
        <span id="{{ $uid }}_badge" style="font-size: 12px; color: #5b6e7f; font-weight: 600;">
            {{ $countInicial > 1 ? ($countInicial - 1) . ' acompañante(s) requerido(s)' : $etiquetaSolo }}
        </span>
    </div>
    <div id="{{ $uid }}_contenedor" style="display: grid; gap: 12px;"></div>
    <p id="{{ $uid }}_nota" style="font-size: 13px; color: #6c7c8c; margin: 4px 0 0; {{ $countInicial > 1 ? 'display:none;' : '' }}">
        {{ $notaSolo }}
    </p>
</div>

<script>
    document.addEventListener('DOMContentLoaded', () => {
        const contenedor = document.getElementById(@json($uid . '_contenedor'));
        const badge = document.getElementById(@json($uid . '_badge'));
        const notaSolo = document.getElementById(@json($uid . '_nota'));
        const selectEl = @json($selectId) ? document.getElementById(@json($selectId)) : null;
        const form = contenedor?.closest('form');
        const etiqueta = @json($etiqueta);
        const etiquetaSolo = @json($etiquetaSolo);
        const valoresIniciales = @json(array_values((array) $oldAcompanantes));
        const countFijo = {{ $countInicial }};

        if (!contenedor) {
            return;
        }

        function capturarValoresActuales() {
            const actuales = [];
            contenedor.querySelectorAll('[data-acompanante-idx]').forEach((card) => {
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

            contenedor.innerHTML = '';

            if (badge) {
                badge.textContent = requeridos > 0
                    ? `${requeridos} acompañante${requeridos > 1 ? 's' : ''} requerido${requeridos > 1 ? 's' : ''}`
                    : etiquetaSolo;
            }

            if (notaSolo) {
                notaSolo.style.display = requeridos > 0 ? 'none' : 'block';
            }

            for (let idx = 0; idx < requeridos; idx++) {
                const num = idx + 2;
                const datos = previos[idx] || {};

                const card = document.createElement('div');
                card.setAttribute('data-acompanante-idx', String(idx));
                card.style.cssText = 'border: 1px solid #dbe3eb; border-radius: 11px; padding: 14px; background: #f8fafc;';

                const header = document.createElement('div');
                header.style.cssText = 'display: flex; justify-content: space-between; align-items: center; margin-bottom: 10px;';
                header.innerHTML = `<strong style="font-size: 13.5px; color: #0b2535;">${etiqueta} ${num} — Acompañante</strong><span style="font-size: 11px; color: #236487; background: #eaf3f8; padding: 2px 8px; border-radius: 999px; font-weight: 700;">Obligatorio</span>`;

                const campoNombre = document.createElement('div');
                campoNombre.className = 'checkout-campo';
                campoNombre.style.marginBottom = '12px';

                const lblNombre = document.createElement('label');
                lblNombre.setAttribute('for', `{{ $uid }}_nombre_${idx}`);
                lblNombre.textContent = 'Nombre completo *';

                const inpNombre = document.createElement('input');
                inpNombre.type = 'text';
                inpNombre.id = `{{ $uid }}_nombre_${idx}`;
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
                lblTipo.setAttribute('for', `{{ $uid }}_tipo_${idx}`);
                lblTipo.textContent = 'Tipo doc. *';

                const selTipo = document.createElement('select');
                selTipo.id = `{{ $uid }}_tipo_${idx}`;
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
                lblDoc.setAttribute('for', `{{ $uid }}_doc_${idx}`);
                lblDoc.textContent = 'Número de documento *';

                const inpDoc = document.createElement('input');
                inpDoc.type = 'text';
                inpDoc.id = `{{ $uid }}_doc_${idx}`;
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
                contenedor.appendChild(card);
            }
        }

        if (selectEl) {
            selectEl.addEventListener('change', () => {
                const pax = Math.max(1, parseInt(selectEl.value || '1', 10) || 1);
                renderAcompanantes(pax, false);
            });
            renderAcompanantes(Math.max(1, parseInt(selectEl.value || String(countFijo), 10) || countFijo), true);
        } else {
            renderAcompanantes(countFijo, true);
        }

        form?.addEventListener('submit', (e) => {
            if (!form.checkValidity()) {
                e.preventDefault();
                form.reportValidity();
            }
        });
    });
</script>
