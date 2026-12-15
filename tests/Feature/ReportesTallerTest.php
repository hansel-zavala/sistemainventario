<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Livewire\Reportes\Generar;
use App\Livewire\Reportes\Index;
use App\Models\Departamento;
use App\Models\DiagnosticoTaller;
use App\Models\Equipo;
use App\Models\Herramienta;
use App\Models\IngresoTaller;
use App\Models\Insumo;
use App\Models\MovimientoInventario;
use App\Models\PaseSalida;
use App\Models\Prestamo;
use App\Models\RecargaTinta;
use App\Models\ServicioTaller;
use App\Models\Tinta;
use App\Models\User;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Livewire\Livewire;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class ReportesTallerTest extends TestCase
{
    use LazilyRefreshDatabase;

    /** @return array<string, mixed> */
    protected function migrateFreshUsing(): array
    {
        return ['--realpath' => true, '--path' => array_values(array_filter(
            glob(database_path('migrations/*.php')),
            fn (string $path): bool => ! str_contains($path, '082647_upgrade_prestamos'),
        ))];
    }

    private function iniciarSesion(): User
    {
        $usuario = User::factory()->conRol()->create();
        $this->actingAs($usuario)->withSession(['auth_window' => [
            'user_id' => $usuario->id,
            'expires_at' => now()->addHour()->timestamp,
            'password' => hash('sha256', $usuario->getAuthPassword()),
        ]]);

        return $usuario;
    }

    public function test_los_documentos_vinculados_cuentan_una_atencion_y_se_incluyen_servicios_independientes(): void
    {
        $this->iniciarSesion();
        $ingreso = IngresoTaller::factory()->emitido()->create();
        $servicio = ServicioTaller::factory()->create(['ingreso_id' => $ingreso->id, 'tecnico_asignado' => 'Ana', 'departamento' => $ingreso->departamento_nombre]);
        DiagnosticoTaller::factory()->create(['servicio_id' => $servicio->id, 'descripcion_fallo' => 'Rodillos dañados']);
        ServicioTaller::factory()->create(['tecnico_asignado' => 'Ana', 'departamento' => $ingreso->departamento_nombre, 'trabajo_realizado' => 'Servicio independiente']);
        Livewire::test(Index::class)->assertSee('6 reportes')->assertSee('5 reportes')->assertSee('Atenciones por departamento');
        foreach (['departamentos.atenciones', 'taller.tecnicos'] as $tipo) {
            Livewire::test(Generar::class, compact('tipo'))->set('filtros.tecnico', 'Ana')->call('consultar')->assertHasNoErrors()
                ->assertSee('Rodillos dañados')->assertSee('Servicio independiente')
                ->assertViewHas('resultados', fn ($pagina): bool => $pagina->total() === 2 && $pagina[0]['cantidad'] === 2);
        }
        Livewire::test(Generar::class, ['tipo' => 'taller.servicios'])->set('filtros.vinculo', 'sin')->call('consultar')
            ->assertSee('Servicio independiente')->assertDontSee($ingreso->folio);
        Livewire::test(Generar::class, ['tipo' => 'taller.diagnosticos'])->set('desde', today()->toDateString())->call('consultar')->assertSee('Rodillos dañados');
        $this->get(route('reportes.exportar', ['taller.tecnicos', 'pdf']))->assertOk()->assertSee('Rodillos dañados');
        $this->assertStringStartsWith('PK', $this->get(route('reportes.exportar', ['taller.diagnosticos', 'excel']))->assertDownload()->streamedContent());
    }

    public function test_historial_requiere_equipo_y_separa_identificadores_con_igual_numero(): void
    {
        $this->iniciarSesion();
        $equipo = Equipo::factory()->create();
        $uno = IngresoTaller::factory()->emitido()->create(['numero_inventario' => 'INV-01', 'equipo_id' => $equipo->id]);
        $dos = IngresoTaller::factory()->emitido()->create(['numero_inventario' => 'INV-01']);
        $dos->equipoTaller->forceFill(['equipo_id' => $equipo->id])->save();
        $otro = IngresoTaller::factory()->emitido()->create(['numero_inventario' => 'INV-01']);
        Livewire::test(Generar::class, ['tipo' => 'taller.historial'])->call('consultar')->assertHasErrors(['filtros.equipo' => 'required'])
            ->set('filtros.equipo', 'inventario:'.$equipo->id)->call('consultar')->assertHasNoErrors()
            ->assertSee($uno->folio)->assertSee($dos->folio)->assertDontSee($otro->folio);
    }

    public function test_firma_y_etapa_se_filtran_por_separado(): void
    {
        $this->iniciarSesion();
        $ingreso = IngresoTaller::factory()->emitido()->create(['firmado_en' => now()]);
        $otro = IngresoTaller::factory()->emitido()->create();
        Livewire::test(Generar::class, ['tipo' => 'taller.ingresos'])->set('filtros.filtroEstado', 'firmado')
            ->set('filtros.estadoAtencion', 'en_proceso')->call('consultar')->assertSee('Firmado')->assertSee('Servicio')->assertDontSee($otro->folio);
        $servicio = ServicioTaller::factory()->create(['ingreso_id' => $ingreso->id]);
        PaseSalida::factory()->create(['servicio_id' => $servicio->id]);
        Livewire::test(Generar::class, ['tipo' => 'taller.pendientes'])->call('consultar')->assertSee($otro->folio)->assertDontSee($ingreso->folio);
    }

    public function test_equipos_y_tinta_usan_la_procedencia_actual(): void
    {
        $usuario = $this->iniciarSesion();
        $equipo = Equipo::factory()->create(['activo' => true]);
        $equipo->tipoEquipo->update(['nombre' => 'Impresora multifuncional']);
        Equipo::factory()->create(['activo' => false, 'departamento_id' => $equipo->departamento_id, 'tipo_equipo_id' => $equipo->tipo_equipo_id]);
        Livewire::test(Generar::class, ['tipo' => 'departamentos.equipos'])->call('consultar')
            ->assertViewHas('resultados', fn ($pagina): bool => $pagina[0]['cantidad'] === 2 && $pagina[0]['disponibles'] === 1 && $pagina[0]['inactivos'] === 1);
        $tinta = Tinta::factory()->create();
        $otro = Equipo::factory()->create(['departamento_id' => $equipo->departamento_id]);
        foreach ([[$equipo, 25], [$equipo, 50], [$otro, 80]] as [$origen, $cantidad]) {
            $recarga = RecargaTinta::create(['equipo_id' => $origen->id, 'realizado_por' => $usuario->id]);
            $recarga->detalles()->create(['tinta_id' => $tinta->id, 'porcentaje_antes' => 10, 'porcentaje_agregado' => $cantidad, 'porcentaje_despues' => 90]);
        }
        Livewire::test(Generar::class, ['tipo' => 'departamentos.tinta'])->set('filtros.departamento', (string) $equipo->departamento_id)->call('consultar')
            ->assertViewHas('resultados', fn ($pagina): bool => $pagina[0]['botellas'] === 0.75 && $pagina[0]['recargas'] === 2);
    }

    public function test_insumos_por_articulo_y_prestamos_por_operacion(): void
    {
        $usuario = $this->iniciarSesion();
        $destino = Departamento::factory()->create();
        $insumo = Insumo::factory()->create();
        foreach ([$destino->id, $destino->id, null] as $id) {
            $salida = MovimientoInventario::create(['tipo' => 'salida', 'fecha_movimiento' => now(), 'registrado_por' => $usuario->id, 'departamento_destino_id' => $id]);
            $salida->detalles()->create(['tipo_item' => 'insumo', 'item_id' => $insumo->id, 'cantidad' => 2, 'existencia_anterior' => 6, 'existencia_posterior' => 4]);
        }
        Livewire::test(Generar::class, ['tipo' => 'departamentos.insumos'])->call('consultar')
            ->assertViewHas('resultados', fn ($pagina): bool => $pagina->total() === 1 && $pagina[0]['cantidad'] == 4 && $pagina[0]['salidas'] === 2);
        foreach (['activo', 'pendiente_firma', 'cancelado'] as $estado) {
            $prestamo = Prestamo::create(['estado' => $estado, 'fecha_prestamo' => now(), 'fecha_prevista_devolucion' => now()->addDay(), 'registrado_por' => $usuario->id,
                'departamento_destino_id' => $destino->id, 'persona_recibe' => 'Pedro']);
            foreach ([1, 2] as $devuelto) {
                $prestamo->detalles()->create(['herramienta_id' => Herramienta::factory()->create()->id, 'cantidad_prestada' => 6, 'cantidad_devuelta' => $devuelto, 'estado' => 'prestado']);
            }
        }
        Livewire::test(Generar::class, ['tipo' => 'departamentos.prestamos'])->call('consultar')
            ->assertViewHas('resultados', fn ($pagina): bool => $pagina->total() === 2 && $pagina[0]['pendiente'] === 5.0 && $pagina[0]['operaciones'] === 1);
    }

    public function test_exige_permisos_de_cada_origen_para_consulta_y_exportacion(): void
    {
        $usuario = $this->iniciarSesion();
        $rol = Role::findByName(User::ROL_TECNICO);
        $rol->revokePermissionTo('taller.diagnostico.exportar');
        $this->actingAs($usuario->fresh())->get(route('reportes.exportar', ['departamentos.atenciones', 'excel']))->assertForbidden();
        $rol->revokePermissionTo('taller.diagnostico.ver');
        $this->actingAs($usuario->fresh())->get(route('reportes.generar', 'taller.tecnicos'))->assertNotFound();
    }
}
