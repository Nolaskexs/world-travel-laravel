<?php

namespace Tests\Feature;

use App\Models\Destino;
use App\Models\Pago;
use App\Models\Paquete;
use App\Models\Reserva;
use App\Models\ReservaPasajero;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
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
            'asientos' => ['15B'],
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
        $this->assertSame('15B', $reserva->pasajeros()->first()->asiento);
    }
}
