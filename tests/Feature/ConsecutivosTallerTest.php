<?php

namespace Tests\Feature;

use App\Models\DiagnosticoTaller;
use App\Models\IngresoTaller;
use App\Models\PaseSalida;
use App\Models\ServicioTaller;
use App\Models\User;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class ConsecutivosTallerTest extends TestCase
{
    use DatabaseMigrations;

    private const MIGRACION = '2026_12_20_231116_prepare_taller_document_sequences.php';

    /** @return array<string, mixed> */
    protected function migrateFreshUsing(): array
    {
        return ['--realpath' => true, '--path' => array_values(array_filter(
            glob(database_path('migrations/*.php')),
            fn (string $path): bool => basename($path) !== self::MIGRACION && ! str_contains($path, '082647_upgrade_prestamos'),
        ))];
    }

    public function test_migration_prepares_independent_sequences_without_changing_issued_folios(): void
    {
        $ingreso = IngresoTaller::factory()->emitido()->create(['id' => 12]);
        $ingreso->forceFill(['folio' => 'T-1500'])->save();
        IngresoTaller::factory()->emitido()->create(['id' => 720]);
        $borrador = IngresoTaller::factory()->create(['id' => 1800]);
        $servicio = ServicioTaller::factory()->create(['id' => 84, 'ingreso_id' => $ingreso->id]);
        DiagnosticoTaller::factory()->create(['servicio_id' => $servicio->id]);
        $pase = PaseSalida::factory()->create(['id' => 19, 'ingreso_id' => $ingreso->id, 'servicio_id' => $servicio->id]);
        $usuario = User::factory()->conRol(User::ROL_SUPERADMINISTRADOR)->create(['activo' => true]);
        $this->post(route('login.store'), ['email' => $usuario->email, 'password' => 'password'])
            ->assertRedirect(route('dashboard'));

        $this->migrarConsecutivos();

        $this->assertDatabaseHas('taller_consecutivos', ['serie' => 'ingreso', 'siguiente_numero' => 1501]);
        $this->assertDatabaseHas('taller_consecutivos', ['serie' => 'servicio', 'siguiente_numero' => 85]);
        $this->assertDatabaseHas('taller_consecutivos', ['serie' => 'pase_salida', 'siguiente_numero' => 20]);
        $this->assertSame('T-1500', $ingreso->refresh()->folio);
        $this->assertNull($borrador->refresh()->folio);
        $this->assertDatabaseHas('servicios_taller', ['id' => 84, 'consecutivo' => 84, 'ingreso_id' => 12]);
        $this->assertDatabaseHas('pases_salida', ['id' => 19, 'consecutivo' => 19, 'servicio_id' => 84, 'ingreso_id' => 12]);

        $this->get(route('taller.ingresos.imprimir', $ingreso))->assertOk()->assertSee('T-1500');
        $this->get(route('taller.servicio.imprimir', $servicio))->assertOk()->assertSee('000084');
        $this->get(route('taller.diagnostico.imprimir', $servicio))->assertOk()->assertSee('000084');
        $this->get(route('taller.salidas.imprimir', $pase))->assertOk()->assertSee('PS-000019');

        $servicioNuevo = ServicioTaller::factory()->create(['id' => 85]);
        $this->assertSame('000085', $servicioNuevo->folio());
        $this->expectException(UniqueConstraintViolationException::class);
        DB::table('servicios_taller')->where('id', $servicioNuevo->id)->update(['consecutivo' => 84]);
    }

    public function test_migration_starts_unused_series_at_one(): void
    {
        $this->migrarConsecutivos();

        $this->assertDatabaseCount('taller_consecutivos', 3);
        $this->assertSame([1, 1, 1], DB::table('taller_consecutivos')->orderBy('serie')->pluck('siguiente_numero')->all());
    }

    private function migrarConsecutivos(): void
    {
        $this->artisan('migrate', ['--path' => ['database/migrations/'.self::MIGRACION]])->assertSuccessful();
    }
}
