<?php

namespace Tests\Feature;

use App\Models\Destino;
use App\Models\Pago;
use App\Models\Paquete;
use App\Models\Reserva;
use App\Models\ReservaPasajero;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class EndToEndReservaFlowTest extends TestCase
{
    use RefreshDatabase;

    protected Paquete $paquete;

    protected User $cliente;

    protected User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $destino = Destino::create([
            'nombre' => 'Tokio',
            'pais' => 'Japón',
            'descripcion' => 'Capital de Japón',
        ]);

        $this->paquete = Paquete::create([
            'destino_id' => $destino->id,
            'titulo' => 'Descubre Tokio y Kioto',
            'destino' => 'Tokio',
            'pais' => 'Japón',
            'continente' => 'Asia',
            'descripcion' => 'Una experiencia inolvidable por los templos y rascacielos de Japón.',
            'duracion_dias' => 10,
            'precio' => 1800.00,
            'moneda' => 'USD',
            'destacado' => true,
            'activo' => true,
        ]);

        $this->cliente = User::factory()->create([
            'name' => 'Carlos Viajero',
            'email' => 'carlos@example.com',
            'password' => bcrypt('Password123'),
            'rol' => 'cliente',
        ]);

        $this->admin = User::factory()->create([
            'name' => 'Administrador WT',
            'email' => 'admin@worldtravel.com',
            'password' => bcrypt('AdminPass123'),
            'rol' => 'admin',
        ]);
    }

    public function test_1_invitado_busca_y_al_intentar_reservar_es_redirigido_a_login(): void
    {
        // 1. Invitado busca vuelos/paquetes
        $responseBusqueda = $this->get(route('search', ['origin' => 'Lima', 'destination' => 'Tokio']));
        $responseBusqueda->assertStatus(200);

        // 2. Invitado intenta acceder a la pantalla de confirmación de reserva
        $responseConfirmar = $this->get(route('reservas.confirmar', ['paquete_id' => $this->paquete->id]));
        $responseConfirmar->assertRedirect(route('login'));

        // 3. Invitado intenta enviar la reserva directamente por POST
        $responsePost = $this->post(route('reservas.store'), [
            'nombre' => 'Carlos Viajero',
            'email' => 'carlos@example.com',
            'documento' => '78945612',
            'paquete_id' => $this->paquete->id,
            'fecha_viaje' => now()->addDays(20)->format('Y-m-d'),
            'num_pasajeros' => 2,
            'total' => 3600.00,
        ]);
        $responsePost->assertRedirect(route('login'));
    }

    public function test_2_cliente_inicia_sesion_crea_reserva_y_se_guarda_en_base_de_datos(): void
    {
        // 1. Cliente se autentica
        $this->actingAs($this->cliente);

        // 2. Cliente accede al formulario de confirmación con datos pre-cargados
        $responseConfirmar = $this->get(route('reservas.confirmar', [
            'paquete_id' => $this->paquete->id,
            'adults' => 2,
            'asientos' => '12A,12B',
        ]));
        $responseConfirmar->assertStatus(200);
        $responseConfirmar->assertSee('Descubre Tokio y Kioto');
        $responseConfirmar->assertSee('Carlos Viajero');

        // 3. Cliente confirma y guarda la reserva
        $fechaViaje = now()->addDays(15)->format('Y-m-d');
        $responseStore = $this->post(route('reservas.store'), [
            'nombre' => 'Carlos Viajero',
            'email' => 'carlos@example.com',
            'documento' => '78945612',
            'paquete_id' => $this->paquete->id,
            'fecha_viaje' => $fechaViaje,
            'num_pasajeros' => 2,
            'total' => 3600.00,
            'asientos' => '12A,12B',
        ]);

        // Debe redirigir al checkout/pasarela de pagos
        $reserva = Reserva::where('user_id', $this->cliente->id)->first();
        $this->assertNotNull($reserva);
        $responseStore->assertRedirect(route('pagos.show', $reserva->id));

        // 4. Verificación en la base de datos (MySQL / testing DB)
        $this->assertDatabaseHas('reservas', [
            'id' => $reserva->id,
            'user_id' => $this->cliente->id,
            'paquete_id' => $this->paquete->id,
            'num_pasajeros' => 2,
            'total' => 3600.00,
            'estado' => 'pendiente',
        ]);

        // Verificación de pasajeros y asientos asignados
        $this->assertDatabaseHas('reserva_pasajeros', [
            'reserva_id' => $reserva->id,
            'nombre' => 'Carlos Viajero',
            'documento' => '78945612',
            'asiento' => '12A',
        ]);
        $this->assertDatabaseHas('reserva_pasajeros', [
            'reserva_id' => $reserva->id,
            'asiento' => '12B',
        ]);
    }

    public function test_3_reserva_registrada_aparece_en_el_dashboard_del_cliente(): void
    {
        // 1. Crear reserva para el cliente
        $reserva = Reserva::create([
            'user_id' => $this->cliente->id,
            'paquete_id' => $this->paquete->id,
            'fecha_viaje' => now()->addDays(10),
            'num_pasajeros' => 2,
            'total' => 3600.00,
            'estado' => 'pendiente',
        ]);

        // 2. Cliente ingresa a su Dashboard
        $response = $this->actingAs($this->cliente)->get(route('dashboard'));
        $response->assertStatus(200);

        // Verifica que la reserva figure en la vista
        $response->assertSee('Descubre Tokio y Kioto');
        $response->assertSee('US$ 3,600.00');
        $response->assertDontSee('aprox. S/');
        $response->assertSee('Pagar Reserva');
    }

    public function test_4_reserva_registrada_se_guarda_y_visualiza_en_el_dashboard_del_admin(): void
    {
        // 1. Crear reserva del cliente en la BD
        $reserva = Reserva::create([
            'user_id' => $this->cliente->id,
            'paquete_id' => $this->paquete->id,
            'fecha_viaje' => now()->addDays(20),
            'num_pasajeros' => 2,
            'total' => 3600.00,
            'estado' => 'pendiente',
        ]);

        // 2. Administrador accede al panel administrativo (/admin)
        $response = $this->actingAs($this->admin)->get(route('admin.dashboard'));
        $response->assertStatus(200);

        // Verifica que el admin vea la reserva en la tabla de Últimas Reservas
        $response->assertSee('#'.$reserva->id);
        $response->assertSee('Carlos Viajero');
        $response->assertSee('carlos@example.com');
        $response->assertSee('Descubre Tokio y Kioto');
        $response->assertSee('US$ 3,600.00');
        $response->assertDontSee('aprox. S/');
    }

    public function test_5_administrador_tambien_puede_generar_reserva_y_se_guarda_exitosamente(): void
    {
        // Administrador realizando reserva en el sistema
        $this->actingAs($this->admin);

        $responseStore = $this->post(route('reservas.store'), [
            'nombre' => 'Administrador WT',
            'email' => 'admin@worldtravel.com',
            'documento' => '10203040',
            'paquete_id' => $this->paquete->id,
            'fecha_viaje' => now()->addDays(30)->format('Y-m-d'),
            'num_pasajeros' => 1,
            'total' => 1800.00,
            'asientos' => '4A',
        ]);

        $reserva = Reserva::where('user_id', $this->admin->id)->first();
        $this->assertNotNull($reserva);

        // Redirige al detalle de la reserva en el panel admin con mensaje flash de éxito
        $responseStore->assertRedirect(route('admin.reservas.show', $reserva->id));
        $responseStore->assertSessionHas('success');

        // Se guardó en la base de datos
        $this->assertDatabaseHas('reservas', [
            'id' => $reserva->id,
            'user_id' => $this->admin->id,
            'paquete_id' => $this->paquete->id,
            'total' => 1800.00,
        ]);
    }

    public function test_6_detalles_de_la_reserva_muestra_el_numero_de_asiento_asignado_a_cada_pasajero(): void
    {
        $reserva = Reserva::create([
            'user_id' => $this->cliente->id,
            'paquete_id' => $this->paquete->id,
            'fecha_viaje' => now()->addDays(20),
            'num_pasajeros' => 2,
            'total' => 3600.00,
            'estado' => 'confirmada',
        ]);

        ReservaPasajero::create([
            'reserva_id' => $reserva->id,
            'nombre' => 'Carlos Titular',
            'documento' => '78945612',
            'asiento' => '18A',
        ]);

        ReservaPasajero::create([
            'reserva_id' => $reserva->id,
            'nombre' => 'Acompañante Dos',
            'documento' => '87654321',
            'asiento' => '18B',
        ]);

        // El administrador consulta los detalles de la reserva #id
        $response = $this->actingAs($this->admin)->get(route('admin.reservas.show', $reserva->id));
        $response->assertStatus(200);

        // Verifica que se muestre el número de asiento en la información y en los pasajeros
        $response->assertSee('Asientos asignados');
        $response->assertSee('18A, 18B');
        $response->assertSee('Asiento 18A');
        $response->assertSee('Asiento 18B');
        $response->assertSee('Carlos Titular');
        $response->assertSee('Acompañante Dos');
    }

    public function test_7_reserva_sin_checkin_mantiene_asientos_pendientes_hasta_checkin(): void
    {
        $this->actingAs($this->cliente);

        $this->post(route('reservas.store'), [
            'nombre' => 'Viajero Sin Asiento Manual',
            'email' => 'carlos@example.com',
            'documento' => '11223344',
            'paquete_id' => $this->paquete->id,
            'fecha_viaje' => now()->addDays(15)->format('Y-m-d'),
            'num_pasajeros' => 2,
            'total' => 3600.00,
        ]);

        $reserva = Reserva::where('user_id', $this->cliente->id)->latest('id')->first();
        $this->assertNotNull($reserva);
        $this->assertNull($reserva->asientos);

        $pasajeros = ReservaPasajero::where('reserva_id', $reserva->id)->get();
        $this->assertCount(2, $pasajeros);

        // Los asientos permanecen pendientes hasta el proceso de Check-in
        foreach ($pasajeros as $pasajero) {
            $this->assertNull($pasajero->asiento);
        }
    }

    public function test_8_flujo_completo_paquete_inclusiones_pago_y_ver_comprobante_en_dashboard(): void
    {
        $this->paquete->update([
            'incluye_hotel' => true,
            'incluye_vuelo' => true,
            'incluye_tour' => true,
        ]);

        // 1. Búsqueda de paquetes
        $respBusqueda = $this->get(route('paquetes', ['q' => 'Tokio']));
        $respBusqueda->assertOk()->assertSee('Descubre Tokio y Kioto');

        // 2. Detalle del paquete (incluye hotel, vuelo y tours)
        $respDetalle = $this->get(route('paquetes.detalle', $this->paquete));
        $respDetalle->assertOk()
            ->assertSee('Alojamiento:')
            ->assertSee('Incluido');

        // 3. Cotización y confirmación de datos
        $this->actingAs($this->cliente);
        $respConfirmar = $this->get(route('reservas.confirmar', ['paquete_id' => $this->paquete->id]));
        $respConfirmar->assertOk()
            ->assertSee('¿Qué incluye este paquete?')
            ->assertSee('Alojamiento (Hotel)')
            ->assertSee('Total estimado');

        // 4. Registrar reserva y pago aprobado
        $this->post(route('reservas.store'), [
            'nombre' => 'Carlos Viajero',
            'email' => 'carlos@example.com',
            'documento' => '78945612',
            'paquete_id' => $this->paquete->id,
            'fecha_viaje' => now()->addDays(15)->format('Y-m-d'),
            'num_pasajeros' => 1,
            'total' => 1800.00,
        ]);

        $reserva = Reserva::where('user_id', $this->cliente->id)->latest('id')->firstOrFail();

        $pago = Pago::create([
            'reserva_id' => $reserva->id,
            'proveedor' => 'simulador',
            'metodo' => 'tarjeta',
            'monto_original' => 1800.00,
            'moneda_original' => 'USD',
            'monto' => 1800.00,
            'moneda' => 'USD',
            'tipo_cambio' => 1,
            'estado' => 'aprobado',
            'verificado_en' => now(),
        ]);
        $reserva->update(['estado' => 'confirmada']);

        // 5. Dashboard muestra el paquete en su sección, inclusiones, contador Check-in y botón Ver comprobante
        $respDash = $this->get(route('dashboard'));
        $respDash->assertOk()
            ->assertSee('Hotel incluido')
            ->assertSee('Faltan 13 días')
            ->assertSee('Ver detalle')
            ->assertSee('Ver comprobante')
            ->assertSee(route('pagos.comprobante', $pago->id));

        // 6. El comprobante abre correctamente
        $this->get(route('pagos.comprobante', $pago->id))
            ->assertOk()
            ->assertSee('Descubre Tokio y Kioto')
            ->assertSee('USD');
    }

    public function test_9_itinerarios_eliminado_y_buscador_sin_boton_x_en_filtros(): void
    {
        $this->actingAs($this->cliente)
            ->get('/itinerarios')
            ->assertNotFound();

        $this->get(route('search'))
            ->assertOk()
            ->assertDontSee('id="closeFilters"', false);
    }

    public function test_10_checkin_habilitado_a_48h_permite_elegir_asientos_y_confirmar(): void
    {
        $this->paquete->update(['incluye_vuelo' => true]);

        $this->actingAs($this->cliente);

        // Paquete reservado para mañana (dentro de las 48h previas)
        $this->post(route('reservas.store'), [
            'nombre' => 'Carlos Viajero',
            'email' => 'carlos@example.com',
            'documento' => '78945612',
            'paquete_id' => $this->paquete->id,
            'fecha_viaje' => now()->addDay()->format('Y-m-d'),
            'num_pasajeros' => 1,
            'total' => 1800.00,
        ]);

        $reserva = Reserva::where('user_id', $this->cliente->id)->latest('id')->firstOrFail();

        Pago::create([
            'reserva_id' => $reserva->id,
            'proveedor' => 'simulador',
            'metodo' => 'tarjeta',
            'monto_original' => 1800.00,
            'moneda_original' => 'USD',
            'monto' => 1800.00,
            'moneda' => 'USD',
            'tipo_cambio' => 1,
            'estado' => 'aprobado',
            'verificado_en' => now(),
        ]);
        $reserva->update(['estado' => 'confirmada']);

        // Dashboard muestra Check-in habilitado para mañana
        $this->get(route('dashboard'))
            ->assertOk()
            ->assertSee('Disponible ahora')
            ->assertSee('Hacer Check-in');

        // Pantalla de Check-in explica el proceso y enlaza al mapa de asientos
        $this->get(route('checkin.show', $reserva->id))
            ->assertOk()
            ->assertSee('¿Qué hace el Check-in de vuelo?')
            ->assertSee('Elegir asientos en el mapa del avión');

        // Seleccionar asiento en /asientos?reserva_id=...
        $this->get(route('asientos.index', ['reserva_id' => $reserva->id]))
            ->assertOk()
            ->assertSee('Check-in activo');

        $this->post(route('asientos.guardar'), [
            'reserva_id' => $reserva->id,
            'asientos' => ['15C'],
        ])->assertRedirect(route('checkin.show', $reserva->id));

        // Confirmar el Check-in final
        $this->post(route('checkin.store', $reserva->id), [
            'acepta_condiciones' => '1',
            'pasajeros' => [
                $reserva->pasajeros()->first()->id => [
                    'tipo_documento' => 'DNI',
                    'documento' => '78945612',
                    'nacionalidad' => 'Peruana',
                ],
            ],
        ])->assertRedirect(route('checkin.show', $reserva->id));

        $reserva->refresh();
        $this->assertSame('realizado', $reserva->checkin_estado);
        $this->assertSame('15C', $reserva->pasajeros()->first()->asiento);
    }

    public function test_11_pago_permite_elegir_tipo_asiento_por_pasajero_y_checkin_lo_respeta(): void
    {
        $this->paquete->update(['incluye_vuelo' => true]);
        $this->actingAs($this->cliente);

        // 1. Crear reserva de paquete para 5 personas (vuelo mañana -> elegible para check-in tras pagar)
        $this->post(route('reservas.store'), [
            'nombre' => 'Cliente Grupo',
            'email' => 'grupo@example.com',
            'documento' => '70112233',
            'paquete_id' => $this->paquete->id,
            'fecha_viaje' => now()->addDay()->format('Y-m-d'),
            'num_pasajeros' => 5,
            'total' => 9000.00,
        ]);

        $reserva = Reserva::with('pasajeros')->where('user_id', $this->cliente->id)->latest('id')->firstOrFail();
        $this->assertCount(5, $reserva->pasajeros);

        // 2. El checkout pendiente muestra el menú de tipo de asiento por cada pasajero
        $this->get(route('pagos.show', $reserva->id))
            ->assertOk()
            ->assertSee('1. Tipo de asiento por pasajero')
            ->assertSee('VIP (Premium Business)')
            ->assertSee('Normal (Estándar)');

        // 3. Simular pago eligiendo 2 VIP (+120 c/u = +240) y 3 Normal (+0)
        $pasajeros = $reserva->pasajeros->values();
        $tiposSeleccionados = [
            $pasajeros[0]->id => 'biz',
            $pasajeros[1]->id => 'biz',
            $pasajeros[2]->id => 'std',
            $pasajeros[3]->id => 'std',
            $pasajeros[4]->id => 'std',
        ];

        $respPago = $this->post(route('pagos.simular', $reserva->id), [
            'metodo' => 'tarjeta',
            'resultado' => 'aprobado',
            'intento_id' => (string) Str::uuid(),
            'tipos_asiento' => $tiposSeleccionados,
        ]);

        $pago = Pago::where('reserva_id', $reserva->id)->where('estado', 'aprobado')->firstOrFail();
        $respPago->assertRedirect(route('pagos.comprobante', $pago->id));

        $reserva->refresh();
        $this->assertSame('confirmada', $reserva->estado);
        $this->assertEquals(9240.00, (float) $reserva->total);
        $this->assertSame('biz', $pasajeros[0]->fresh()->tipo_asiento);
        $this->assertEquals(120.00, (float) $pasajeros[0]->fresh()->precio_asiento);
        $this->assertSame('std', $pasajeros[2]->fresh()->tipo_asiento);

        // 4. El comprobante refleja el nuevo total y detalle por tipo de asiento
        $this->get(route('pagos.comprobante', $pago->id))
            ->assertOk()
            ->assertSee('VIP (Premium Business)')
            ->assertSee('9,240.00');

        // 5. En Check-in, el mapa valida que los Normal no puedan elegir VIP
        $this->post(route('asientos.guardar'), [
            'reserva_id' => $reserva->id,
            'asientos' => ['1D', '1F', '1J', '14C', '14D'],
        ])->assertRedirect(route('asientos.index', ['reserva_id' => $reserva->id]))
            ->assertSessionHas('error');

        // 6. Al asignar 2 VIP + 3 Normal, el Check-in guarda los 5 asientos correctamente
        $this->post(route('asientos.guardar'), [
            'reserva_id' => $reserva->id,
            'asientos' => ['1D', '1F', '14C', '14D', '14H'],
        ])->assertRedirect(route('checkin.show', $reserva->id))
            ->assertSessionHas('success');

        $this->assertSame('1D', $pasajeros[0]->fresh()->asiento);
        $this->assertSame('1F', $pasajeros[1]->fresh()->asiento);
        $this->assertSame('14C', $pasajeros[2]->fresh()->asiento);
        $this->assertSame('14D', $pasajeros[3]->fresh()->asiento);
        $this->assertSame('14H', $pasajeros[4]->fresh()->asiento);
    }

    public function test_12_bloquea_reserva_y_pago_de_vuelo_del_mismo_dia_ya_despegado_y_dashboard_prioriza_vuelos(): void
    {
        $this->travelTo(now()->startOfDay()->addHours(20));

        try {
            $this->actingAs($this->cliente);
            $hoy = now()->format('Y-m-d');

            // 1. La confirmación del vuelo del mismo día a las 07:15 (ya despegado a las 20:00) muestra aviso y deshabilita
            $this->get(route('reservas.confirmar.vuelos', [
                'origen' => 'Bangkok',
                'destino' => 'Buenos Aires',
                'codigo_vuelo' => 'UA-876',
                'fecha_viaje' => $hoy,
                'hora_salida' => '07:15',
            ]))->assertOk()
                ->assertSee('Reserva no disponible');

            // 2. El POST para reservar un vuelo que ya despegó hoy es rechazado y no registra la reserva
            $this->post(route('reservas.vuelos.store'), [
                'nombre' => 'Cliente Demo',
                'email' => 'cliente@example.com',
                'documento' => '70112233',
                'origen' => 'Bangkok',
                'destino' => 'Buenos Aires',
                'codigo_vuelo' => 'UA-876',
                'precio_adulto' => 750,
                'fecha_viaje' => $hoy,
                'hora_salida' => '07:15',
                'adultos' => 1,
                'menores' => 0,
                'infantes' => 0,
            ])->assertSessionHasErrors('fecha_viaje');

            $this->assertSame(0, Reserva::where('user_id', $this->cliente->id)->count());

            // 3. Si existiera una reserva pendiente de un vuelo ya pasado, PagoController bloquea el pago
            $reservaExpirada = Reserva::create([
                'user_id' => $this->cliente->id,
                'tipo_servicio' => 'vuelo',
                'fecha_viaje' => $hoy,
                'moneda' => 'USD',
                'cotizacion' => 750,
                'num_pasajeros' => 1,
                'total' => 750,
                'estado' => 'pendiente',
                'detalle_servicio' => 'UA-876 · Bangkok → Buenos Aires',
                'detalle_snapshot' => [
                    'codigo_vuelo' => 'UA-876',
                    'hora_salida' => '07:15',
                    'fecha_salida' => now()->setTime(7, 15)->toIso8601String(),
                ],
            ]);

            $this->get(route('pagos.show', $reservaExpirada->id))
                ->assertOk()
                ->assertSee('Vuelo no disponible para pago ni check-in')
                ->assertDontSee('Simular pago aprobado');

            $this->post(route('pagos.simular', $reservaExpirada->id), [
                'metodo' => 'tarjeta',
                'resultado' => 'aprobado',
                'intento_id' => (string) Str::uuid(),
            ])->assertRedirect(route('pagos.show', $reservaExpirada->id))
                ->assertSessionHasErrors('vuelo');

            $this->assertSame('pendiente', $reservaExpirada->fresh()->estado);

            // 4. El dashboard coloca Vuelos como pestaña principal activa y ordena el más reciente primero
            $reservaNueva = Reserva::create([
                'user_id' => $this->cliente->id,
                'tipo_servicio' => 'vuelo',
                'fecha_viaje' => $hoy,
                'moneda' => 'USD',
                'cotizacion' => 800,
                'num_pasajeros' => 1,
                'total' => 800,
                'estado' => 'confirmada',
                'detalle_servicio' => 'JL-NEW · Lima → Tokio',
            ]);

            $this->get(route('dashboard'))
                ->assertOk()
                ->assertSee('class="dash-cat-btn is-active" data-target="cat-panel-vuelos"', false)
                ->assertSee('id="cat-panel-vuelos" class="dash-cat-panel is-active"', false)
                ->assertSeeInOrder(['JL-NEW · Lima → Tokio', 'UA-876 · Bangkok → Buenos Aires']);
        } finally {
            $this->travelBack();
        }
    }

    public function test_13_vuelo_de_hoy_con_horario_futuro_permite_pagar_y_habilita_checkin(): void
    {
        $this->travelTo(now()->startOfDay()->addHours(10));

        try {
            $this->actingAs($this->cliente);
            $hoy = now()->format('Y-m-d');

            // Reservar un vuelo hoy a las 22:15 (aún no despega)
            $this->post(route('reservas.vuelos.store'), [
                'nombre' => 'Cliente Demo',
                'email' => 'cliente@example.com',
                'documento' => '70112233',
                'origen' => 'Bangkok',
                'destino' => 'Buenos Aires',
                'codigo_vuelo' => 'JL-99',
                'precio_adulto' => 900,
                'fecha_viaje' => $hoy,
                'hora_salida' => '22:15',
                'adultos' => 1,
                'menores' => 0,
                'infantes' => 0,
            ])->assertRedirect();

            $reserva = Reserva::where('user_id', $this->cliente->id)->latest('id')->firstOrFail();

            $this->post(route('pagos.simular', $reserva->id), [
                'metodo' => 'tarjeta',
                'resultado' => 'aprobado',
                'intento_id' => (string) Str::uuid(),
            ])->assertRedirect();

            $this->assertSame('confirmada', $reserva->fresh()->estado);

            // Check-in habilitado para hoy (22:15) y visible en Dashboard
            $this->get(route('dashboard'))
                ->assertOk()
                ->assertSee('Disponible ahora · Sale hoy (22:15)')
                ->assertSee('Hacer Check-in');
        } finally {
            $this->travelBack();
        }
    }
}
