<?php

return [
    /*
    |--------------------------------------------------------------------------
    | Ventana de habilitación del check-in (horas antes de la salida)
    |--------------------------------------------------------------------------
    */
    'ventana_horas' => (int) env('CHECKIN_VENTANA_HORAS', 48),

    /*
    |--------------------------------------------------------------------------
    | Modo demostración para exposición académica
    |--------------------------------------------------------------------------
    | Solo tiene efecto en entornos local o testing. Permite habilitar el
    | check-in sin alterar la fecha real del vuelo ni la regla de 48 horas
    | en funcionamiento normal.
    */
    'demo_mode' => filter_var(env('CHECKIN_DEMO_MODE', false), FILTER_VALIDATE_BOOL),

    /*
    |--------------------------------------------------------------------------
    | IDs específicos de reservas habilitadas en modo demo (opcional)
    |--------------------------------------------------------------------------
    | Si está vacío y demo_mode es true, aplica a cualquier reserva elegible
    | de vuelo en entorno local/testing. Si tiene IDs (ej. "1,3"), aplica
    | únicamente a esas reservas.
    */
    'demo_reserva_ids' => array_values(array_filter(
        array_map('intval', explode(',', (string) env('CHECKIN_DEMO_RESERVA_IDS', '')))
    )),

    /*
    |--------------------------------------------------------------------------
    | Tipos de asiento seleccionables en el proceso de pago (precios fijos USD)
    |--------------------------------------------------------------------------
    */
    'tipos_asiento' => [
        'std' => [
            'codigo' => 'std',
            'nombre' => 'Normal (Estándar)',
            'descripcion' => 'Asiento estándar en cabina Economy.',
            'precio' => 0.00,
        ],
        'xl' => [
            'codigo' => 'xl',
            'nombre' => 'Asiento XL',
            'descripcion' => 'Mayor espacio para piernas en filas seleccionadas.',
            'precio' => 35.00,
        ],
        'biz' => [
            'codigo' => 'biz',
            'nombre' => 'VIP (Premium Business)',
            'descripcion' => 'Asiento cama 180°, prioridad de embarque y servicio VIP.',
            'precio' => 120.00,
        ],
    ],
];
