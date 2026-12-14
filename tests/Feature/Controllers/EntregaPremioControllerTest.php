<?php

namespace Tests\Feature\Controllers;

use App\Http\Controllers\EntregaPremioController;
use App\Models\EntregaPremio;
use App\Models\Ganador;
use App\Models\Inscripto;
use App\Models\InstanciaSorteo;
use App\Models\Premio;
use App\Models\PremioInstancia;
use App\Models\Sorteo;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\Storage;
use PDOException;
use Tests\TestCase;

class EntregaPremioControllerTest extends TestCase
{
    use RefreshDatabase;

    public function test_store_creates_entrega_premio_and_redirects()
    {
        Storage::fake('local');

        // 1. Setup
        $user = User::factory()->create();
        $this->actingAs($user);

        $sorteo = Sorteo::create(['nombre' => 'Sorteo Test', 'instancias_por_sorteo' => 10]);
        $instancia = InstanciaSorteo::create(['sorteo_id' => $sorteo->id, 'nombre' => 'Instancia 1', 'fecha_ejecucion' => now()]);
        $premio = Premio::create(['nombre' => 'Premio Test']);
        $premioInstancia = PremioInstancia::create(['instancia_sorteo_id' => $instancia->id, 'premio_id' => $premio->id, 'posicion' => 1]);
        $inscripto = Inscripto::create(['sorteo_id' => $sorteo->id, 'dni' => '123', 'carton_number' => '1001', 'full_name' => 'Ganador']);

        $ganador = Ganador::create([
            'instancia_sorteo_id' => $instancia->id,
            'carton_number' => '1001',
            'premio_instancia_id' => $premioInstancia->id,
            'winning_position' => 1,
            'inscripto_id' => $inscripto->id,
        ]);

        // 2. Request
        $foto = UploadedFile::fake()->image('evidencia.jpg');
        $response = $this->post(route('entregas.store'), [
            'ganador_id' => $ganador->id,
            'dni_receptor' => '99999999',
            'nombre_receptor' => 'Receptor Test',
            'observaciones' => 'Test',
            'foto_evidencia' => $foto,
        ]);

        // 3. Assert
        $response->assertRedirect();
        $response->assertSessionHas('status', 'Entrega registrada correctamente.');

        $this->assertDatabaseHas('entregas_premios', [
            'ganador_id' => $ganador->id,
            'dni_receptor' => '99999999',
        ]);

        $entrega = EntregaPremio::first();
        Storage::disk('local')->assertExists($entrega->foto_evidencia_path);
    }

    private function crearEntrega(?string $fotoPath): EntregaPremio
    {
        $sorteo = Sorteo::create(['nombre' => 'Sorteo Test', 'instancias_por_sorteo' => 10]);
        $instancia = InstanciaSorteo::create(['sorteo_id' => $sorteo->id, 'nombre' => 'Instancia 1', 'fecha_ejecucion' => now()]);
        $premio = Premio::create(['nombre' => 'Premio Test']);
        $premioInstancia = PremioInstancia::create(['instancia_sorteo_id' => $instancia->id, 'premio_id' => $premio->id, 'posicion' => 1]);
        $inscripto = Inscripto::create(['sorteo_id' => $sorteo->id, 'dni' => '123', 'carton_number' => '1001', 'full_name' => 'Ganador']);
        $ganador = Ganador::create([
            'instancia_sorteo_id' => $instancia->id,
            'carton_number' => '1001',
            'premio_instancia_id' => $premioInstancia->id,
            'winning_position' => 1,
            'inscripto_id' => $inscripto->id,
        ]);

        return EntregaPremio::create(['ganador_id' => $ganador->id, 'foto_evidencia_path' => $fotoPath]);
    }

    public function test_guest_cannot_see_the_evidence(): void
    {
        Storage::fake('local');
        Storage::disk('local')->put('evidencia_entregas/foto.jpg', 'contenido');
        $entrega = $this->crearEntrega('evidencia_entregas/foto.jpg');

        $this->get(route('entregas.evidencia', $entrega))->assertRedirect(route('login'));
    }

    public function test_user_sees_the_private_evidence(): void
    {
        Storage::fake('local');
        Storage::disk('local')->put('evidencia_entregas/foto.jpg', 'contenido');
        $entrega = $this->crearEntrega('evidencia_entregas/foto.jpg');

        $response = $this->actingAs(User::factory()->create())->get(route('entregas.evidencia', $entrega));

        $response->assertOk();
        $this->assertSame('contenido', $response->streamedContent());
    }

    public function test_evidence_left_in_the_public_disk_is_not_served_until_moved(): void
    {
        Storage::fake('local');
        Storage::fake('public');
        Storage::disk('public')->put('evidencia_entregas/vieja.jpg', 'vieja');
        $entrega = $this->crearEntrega('evidencia_entregas/vieja.jpg');

        $this->actingAs(User::factory()->create())->get(route('entregas.evidencia', $entrega))->assertNotFound();
    }

    public function test_a_database_error_is_reported_without_showing_its_details(): void
    {
        Exceptions::fake();
        $ganador = ganadorPoceada();
        EntregaPremio::creating(function (): void {
            throw new QueryException('sqlite', 'insert into "entregas_premios"', [], new PDOException('SQLSTATE[HY000]: detalle interno'));
        });

        $this->actingAs(User::factory()->create())
            ->from(route('dashboard'))
            ->post(route('entregas.store'), [
                'ganador_id' => $ganador->id,
                'dni_receptor' => '30111222',
                'nombre_receptor' => 'Portadora Real',
            ])
            ->assertRedirect(route('dashboard'))
            ->assertSessionHasErrors(['error' => EntregaPremioController::ERROR_DEL_SISTEMA]);

        Exceptions::assertReported(QueryException::class);
        $this->assertDatabaseCount('entregas_premios', 0);
    }

    public function test_a_database_error_answers_json_without_its_details(): void
    {
        Exceptions::fake();
        $ganador = ganadorPoceada();
        EntregaPremio::creating(function (): void {
            throw new QueryException('sqlite', 'insert into "entregas_premios"', [], new PDOException('SQLSTATE[HY000]: detalle interno'));
        });

        $this->actingAs(User::factory()->create())
            ->postJson(route('entregas.store'), [
                'ganador_id' => $ganador->id,
                'dni_receptor' => '30111222',
                'nombre_receptor' => 'Portadora Real',
            ])
            ->assertServerError()
            ->assertExactJson(['status' => 'error', 'message' => EntregaPremioController::ERROR_DEL_SISTEMA]);

        Exceptions::assertReported(QueryException::class);
    }

    public function test_a_business_rejection_keeps_its_message(): void
    {
        Exceptions::fake();
        $ganador = ganadorPoceada();
        $datos = ['ganador_id' => $ganador->id, 'dni_receptor' => '30111222', 'nombre_receptor' => 'Portadora Real'];
        $this->actingAs(User::factory()->create());

        $this->post(route('entregas.store'), $datos)->assertSessionHasNoErrors();

        $this->from(route('dashboard'))
            ->post(route('entregas.store'), $datos)
            ->assertSessionHasErrors(['error' => 'El premio para este ganador ya ha sido entregado.']);

        Exceptions::assertNothingReported();
    }

    public function test_delivery_without_evidence_returns_not_found(): void
    {
        Storage::fake('local');
        Storage::fake('public');
        $entrega = $this->crearEntrega(null);

        $this->actingAs(User::factory()->create())->get(route('entregas.evidencia', $entrega))->assertNotFound();
    }

    public function test_it_requires_the_receiver_of_a_ticket_prize(): void
    {
        $this->actingAs(User::factory()->create());
        $ganador = ganadorPoceada();

        $this->post(route('entregas.store'), ['ganador_id' => $ganador->id])
            ->assertSessionHasErrors([
                'dni_receptor' => 'Ingresa el DNI de quien recibe el premio.',
                'nombre_receptor' => 'Ingresa el nombre de quien recibe el premio.',
            ]);

        $this->assertDatabaseCount('entregas_premios', 0);
    }

    public function test_it_delivers_a_ticket_prize_with_the_receiver_data(): void
    {
        $this->actingAs(User::factory()->create());
        $ganador = ganadorPoceada();

        $this->post(route('entregas.store'), [
            'ganador_id' => $ganador->id,
            'dni_receptor' => '30111222',
            'nombre_receptor' => 'Portadora Real',
        ])->assertSessionHasNoErrors();

        $this->assertDatabaseHas('entregas_premios', [
            'ganador_id' => $ganador->id,
            'dni_receptor' => '30111222',
            'nombre_receptor' => 'Portadora Real',
        ]);
    }
}
