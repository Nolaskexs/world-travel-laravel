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

class AsientosTest extends TestCase
{
    use RefreshDatabase;

    private function crearReservaElegible(User $user): Reserva
    {
        $destino = Destino::create([
            'nombre' => 'Cusco',
            'pais' => 'Perú',
            'descripcion' => 'Ciudad Imperial',
        ]);
        $paquete = Paquete::create([
            'destino_id' => $destino->id,
            'titulo' => 'Cusco Mágico',
            'destino' => 'Cusco',
            'pais' => 'Perú',
            'continente' => 'America',
            'descripcion' => 'Tour a Cusco',
            'duracion_dias' => 4,
            'precio' => 400.00,
            'moneda' => 'USD',
            'incluye_vuelo' => true,
            'activo' => true,
        ]);

        $reserva = Reserva::create([
            'user_id' => $user->id,
            'paquete_id' => $paquete->id,
            'tipo_servicio' => 'paquete',
            'fecha_viaje' => now()->addDay(),
            'num_pasajeros' => 2,
            'total' => 800.00,
            'estado' => 'confirmada',
            'checkin_estado' => 'pendiente',
        ]);

        Pago::create([
            'reserva_id' => $reserva->id,
            'proveedor' => 'simulador',
            'metodo' => 'tarjeta',
            'monto_original' => 800.00,
            'moneda_original' => 'USD',
            'monto' => 800.00,
            'moneda' => 'USD',
            'tipo_cambio' => 1,
            'estado' => 'aprobado',
            'verificado_en' => now(),
        ]);

        return $reserva;
    }

    public function test_usuario_no_autenticado_es_redirigido_al_login_al_intentar_elegir_asientos(): void
    {
        $response = $this->get('/asientos?reserva_id=1');
        $response->assertRedirect(route('login'));
    }

    public function test_asientos_sin_reserva_redirige_a_dashboard_porque_solo_aplica_en_checkin(): void
    {
        $user = User::factory()->create(['rol' => 'cliente']);

        $response = $this->actingAs($user)->get('/asientos');
        $response->assertRedirect(route('dashboard'));
    }

    public function test_pantalla_asientos_carga_correctamente_para_usuario_autenticado_en_checkin(): void
    {
        $user = User::factory()->create(['rol' => 'cliente']);
        $reserva = $this->crearReservaElegible($user);

        ReservaPasajero::create([
            'reserva_id' => $reserva->id,
            'nombre' => 'Juan Pérez',
            'documento' => '71829304',
        ]);
        ReservaPasajero::create([
            'reserva_id' => $reserva->id,
            'nombre' => 'María Gómez',
            'documento' => '72918273',
        ]);

        $response = $this->actingAs($user)->get('/asientos?reserva_id='.$reserva->id);
        $response->assertStatus(200);
        $response->assertSee('World Travel');
        $response->assertSee('Lima (LIM)');
        $response->assertSee('Cusco');
        $response->assertSee('Juan Pérez');
        $response->assertSee('María Gómez');
        $response->assertDontSee('Cargo adicional Check-in');
        $response->assertDontSee('Tarifa base');
    }

    public function test_pantalla_asientos_carga_correctamente_para_administrador_en_checkin(): void
    {
        $admin = User::factory()->create(['rol' => 'admin']);
        $reserva = $this->crearReservaElegible($admin);

        $response = $this->actingAs($admin)->get('/asientos?reserva_id='.$reserva->id);
        $response->assertStatus(200);
        $response->assertSee('World Travel');
    }

    public function test_guardar_asientos_en_checkin_actualiza_pasajeros(): void
    {
        $user = User::factory()->create(['rol' => 'cliente']);
        $reserva = $this->crearReservaElegible($user);

        $p1 = ReservaPasajero::create([
            'reserva_id' => $reserva->id,
            'nombre' => 'Juan Pérez',
            'documento' => '71829304',
        ]);
        $p2 = ReservaPasajero::create([
            'reserva_id' => $reserva->id,
            'nombre' => 'María Gómez',
            'documento' => '72918273',
        ]);

        $response = $this->actingAs($user)->post('/asientos', [
            'reserva_id' => $reserva->id,
            'asientos' => ['14C', '14D'],
        ]);

        $response->assertRedirect(route('checkin.show', $reserva->id));
        $response->assertSessionHas('success');

        $this->assertEquals('14C', $p1->fresh()->asiento);
        $this->assertEquals('14D', $p2->fresh()->asiento);
    }

    public function test_no_permite_elegir_asiento_vip_si_pasajero_pago_normal(): void
    {
        $user = User::factory()->create(['rol' => 'cliente']);
        $reserva = $this->crearReservaElegible($user);

        $p1 = ReservaPasajero::create([
            'reserva_id' => $reserva->id,
            'nombre' => 'Juan Pérez',
            'documento' => '71829304',
            'tipo_asiento' => 'std',
            'precio_asiento' => 0,
        ]);

        $response = $this->actingAs($user)->post('/asientos', [
            'reserva_id' => $reserva->id,
            'asientos' => ['1D'],
        ]);

        $response->assertRedirect(route('asientos.index', ['reserva_id' => $reserva->id]));
        $response->assertSessionHas('error');
        $this->assertNull($p1->fresh()->asiento);
    }

    public function test_permite_elegir_asiento_vip_y_normal_segun_categoria_pagada(): void
    {
        $user = User::factory()->create(['rol' => 'cliente']);
        $reserva = $this->crearReservaElegible($user);

        $p1 = ReservaPasajero::create([
            'reserva_id' => $reserva->id,
            'nombre' => 'Juan Pérez',
            'documento' => '71829304',
            'tipo_asiento' => 'biz',
            'precio_asiento' => 120.00,
        ]);
        $p2 = ReservaPasajero::create([
            'reserva_id' => $reserva->id,
            'nombre' => 'María Gómez',
            'documento' => '72918273',
            'tipo_asiento' => 'std',
            'precio_asiento' => 0.00,
        ]);

        $response = $this->actingAs($user)->post('/asientos', [
            'reserva_id' => $reserva->id,
            'asientos' => ['1D', '14C'],
        ]);

        $response->assertRedirect(route('checkin.show', $reserva->id));
        $response->assertSessionHas('success');

        $this->assertEquals('1D', $p1->fresh()->asiento);
        $this->assertEquals('14C', $p2->fresh()->asiento);
    }

    public function test_guardar_cuatro_asientos_mixtos_std_biz_xl_std_funciona_correctamente(): void
    {
        $user = User::factory()->create(['rol' => 'cliente']);
        $reserva = $this->crearReservaElegible($user);
        $reserva->update(['num_pasajeros' => 4]);

        $p1 = ReservaPasajero::create(['reserva_id' => $reserva->id, 'nombre' => 'Titular', 'documento' => '70000001', 'tipo_asiento' => 'std', 'precio_asiento' => 0]);
        $p2 = ReservaPasajero::create(['reserva_id' => $reserva->id, 'nombre' => 'Sofia', 'documento' => '70000002', 'tipo_asiento' => 'biz', 'precio_asiento' => 120]);
        $p3 = ReservaPasajero::create(['reserva_id' => $reserva->id, 'nombre' => 'Angelina', 'documento' => '70000003', 'tipo_asiento' => 'xl', 'precio_asiento' => 35]);
        $p4 = ReservaPasajero::create(['reserva_id' => $reserva->id, 'nombre' => 'Helen', 'documento' => '70000004', 'tipo_asiento' => 'std', 'precio_asiento' => 0]);

        $this->actingAs($user)->post('/asientos', [
            'reserva_id' => $reserva->id,
            'asientos' => ['16A', '1D', '13A', '16C'],
        ])->assertRedirect(route('checkin.show', $reserva->id))
            ->assertSessionHas('success');

        $this->assertEquals('16A', $p1->fresh()->asiento);
        $this->assertEquals('1D', $p2->fresh()->asiento);
        $this->assertEquals('13A', $p3->fresh()->asiento);
        $this->assertEquals('16C', $p4->fresh()->asiento);
    }
}
