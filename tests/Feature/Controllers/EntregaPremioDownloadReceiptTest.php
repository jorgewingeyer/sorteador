<?php

namespace Tests\Feature\Controllers;

use App\Models\EntregaPremio;
use App\Models\Ganador;
use App\Models\Inscripto;
use App\Models\InstanciaSorteo;
use App\Models\Premio;
use App\Models\PremioInstancia;
use App\Models\Sorteo;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\View;
use Tests\TestCase;

class EntregaPremioDownloadReceiptTest extends TestCase
{
    use RefreshDatabase;

    public function test_it_downloads_delivery_receipt_pdf()
    {
        $user = User::factory()->create();

        $sorteo = Sorteo::create(['nombre' => 'Sorteo Test', 'instancias_por_sorteo' => 10]);
        $instancia = InstanciaSorteo::create([
            'sorteo_id' => $sorteo->id,
            'nombre' => 'Instancia 1',
            'fecha_ejecucion' => now(),
        ]);
        $premio = Premio::create([
            'nombre' => 'Auto 0KM',
            'descripcion' => 'Un auto nuevo',
        ]);
        $premioInstancia = PremioInstancia::create([
            'instancia_sorteo_id' => $instancia->id,
            'premio_id' => $premio->id,
            'posicion' => 1,
            'cantidad' => 1,
        ]);

        $inscripto = Inscripto::create([
            'sorteo_id' => $sorteo->id,
            'full_name' => 'John Doe',
            'dni' => '12345678',
            'carton_number' => '1001',
            'phone' => '555-1234',
        ]);

        $ganador = Ganador::create([
            'instancia_sorteo_id' => $instancia->id,
            'carton_number' => $inscripto->carton_number,
            'premio_instancia_id' => $premioInstancia->id,
            'winning_position' => 1,
            'inscripto_id' => $inscripto->id,
        ]);

        $entrega = EntregaPremio::create([
            'ganador_id' => $ganador->id,
            'fecha_entrega' => now(),
            'nombre_receptor' => 'Jane Doe',
            'dni_receptor' => '87654321',
            'observaciones' => 'Test delivery',
            'foto_evidencia_path' => 'evidence.jpg',
        ]);

        $response = $this->actingAs($user)->get(route('entregas.downloadReceipt', $entrega));

        $response->assertStatus(200);
        $response->assertHeader('Content-Type', 'application/pdf');
        // $response->assertHeader('Content-Disposition', 'attachment; filename="recibo-entrega-' . $entrega->id . '.pdf"');
    }

    /**
     * Datos que recibe la vista del comprobante y su HTML, sin generar el PDF.
     *
     * @return array{0: array<string, mixed>, 1: string}
     */
    private function datosYHtmlDelComprobante(EntregaPremio $entrega): array
    {
        $datos = [];
        View::composer('pdf.delivery-receipt', function ($vista) use (&$datos): void {
            $datos = $vista->getData();
        });

        $this->actingAs(User::factory()->create())
            ->get(route('entregas.downloadReceipt', $entrega))
            ->assertOk();

        return [$datos, view('pdf.delivery-receipt', $datos)->render()];
    }

    public function test_it_prints_the_winning_number_and_the_ticket_data_in_the_receipt(): void
    {
        $ganador = ganadorPoceada();
        $ganador->ticketPoceada->update(['vendido_en' => '2026-12-21 10:15:30']);
        $entrega = EntregaPremio::create([
            'ganador_id' => $ganador->id,
            'fecha_entrega' => now(),
            'nombre_receptor' => 'Portadora Real',
            'dni_receptor' => '30111222',
        ]);

        [$datos, $html] = $this->datosYHtmlDelComprobante($entrega);

        $this->assertSame('Portador del ticket', $datos['winnerName']);
        $this->assertSame($ganador->instanciaSorteo->sorteo->id, $datos['sorteo']->id);
        $this->assertStringContainsString('Número ganador', $html);
        $this->assertStringContainsString('000000000000000777', $html);
        $this->assertStringContainsString('Datos del ticket', $html);
        $this->assertStringContainsString('21/12/2026 10:15:30', $html);
        $this->assertStringContainsString('Zona 1 · Agencia 002 · Subagencia 04', $html);
        $this->assertStringContainsString('000000000001', $html);
        $this->assertStringContainsString('$ 1.500,00', $html);
        $this->assertStringContainsString('Portador del ticket', $html);
        $this->assertStringContainsString('Portadora Real', $html);
    }

    public function test_it_never_prints_the_operator_as_the_winner(): void
    {
        $operador = User::factory()->create(['name' => 'Operador Reservado']);
        $ganador = ganadorPoceada($operador->id);
        $entrega = EntregaPremio::create([
            'ganador_id' => $ganador->id,
            'fecha_entrega' => now(),
            'nombre_receptor' => 'Portadora Real',
            'dni_receptor' => '30111222',
        ]);

        [$datos, $html] = $this->datosYHtmlDelComprobante($entrega);

        $this->assertSame('Portador del ticket', $datos['winnerName']);
        $this->assertStringNotContainsString('Operador Reservado', $html);
    }

    public function test_a_padron_receipt_prints_the_winner_and_no_ticket_block(): void
    {
        $caso = crearSorteo();
        $inscripto = Inscripto::first();
        $ganador = Ganador::create([
            'instancia_sorteo_id' => $caso->instancia->id,
            'carton_number' => $inscripto->carton_number,
            'premio_instancia_id' => $caso->premios[0]->id,
            'winning_position' => 1,
            'inscripto_id' => $inscripto->id,
            'user_id' => User::factory()->create(['name' => 'Operador Reservado'])->id,
        ]);
        $entrega = EntregaPremio::create(['ganador_id' => $ganador->id, 'fecha_entrega' => now(), 'nombre_receptor' => 'X', 'dni_receptor' => '1']);

        [$datos, $html] = $this->datosYHtmlDelComprobante($entrega);

        $this->assertSame($inscripto->full_name, $datos['winnerName']);
        $this->assertStringContainsString('Número ganador', $html);
        $this->assertStringNotContainsString('Datos del ticket', $html);
        $this->assertStringNotContainsString('Operador Reservado', $html);
    }
}
