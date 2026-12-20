<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Livewire\Reportes\Generar;
use App\Livewire\Reportes\Index;
use App\Models\Departamento;
use App\Models\Equipo;
use App\Models\Herramienta;
use App\Models\Insumo;
use App\Models\Prestamo;
use App\Models\Tinta;
use App\Models\User;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Livewire\Livewire;
use OpenSpout\Reader\XLSX\Reader;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class ReportesInventarioTest extends TestCase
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

    public function test_catalogo_y_filtros_dependientes_de_equipos(): void
    {
        $this->iniciarSesion();
        $equipo = Equipo::factory()->create(['numero_inventario' => '000712']);
        $otro = Equipo::factory()->create(['numero_inventario' => 'EXCLUIDO']);

        Livewire::test(Index::class)->set('categoria', 'inventario')->assertViewHas('reportes', fn (array $reportes): bool => count($reportes) === 7)
            ->set('buscar', 'serie')->assertSee('Equipos tecnológicos');
        Livewire::test(Generar::class, ['tipo' => 'inventario.equipos'])
            ->set('filtros.categoria', (string) $equipo->categoria_id)
            ->set('filtros.marca', (string) $otro->marca_id)->call('consultar')->assertHasErrors('filtros.marca')
            ->set('filtros.tipo', (string) $equipo->tipo_equipo_id)
            ->set('filtros.disponibilidad', 'disponible')->call('consultar')->assertHasNoErrors()
            ->assertSee('000712')->assertDontSee('EXCLUIDO')->assertSee('Exportar Excel')->assertSee('Guardar PDF');
    }

    public function test_las_reservas_reducen_disponibilidad_sin_contarse_como_entregas_y_las_devoluciones_son_parciales(): void
    {
        $usuario = $this->iniciarSesion();
        $herramienta = Herramienta::factory()->create(['cantidad_actual' => 10]);
        $equipo = Equipo::factory()->create(['numero_inventario' => 'RESERVADO-1']);
        $destino = Departamento::factory()->create();
        $datos = ['departamento_destino_id' => $destino->id, 'fecha_prestamo' => now(), 'fecha_prevista_devolucion' => now()->addDay(), 'registrado_por' => $usuario->id];
        $activo = Prestamo::create([...$datos, 'persona_recibe' => 'Entrega confirmada', 'estado' => 'activo']);
        $activo->detalles()->create(['herramienta_id' => $herramienta->id, 'cantidad_prestada' => 6, 'cantidad_devuelta' => 1.5, 'estado' => 'prestado']);
        $reserva = Prestamo::create([...$datos, 'persona_recibe' => 'Firma pendiente', 'estado' => 'pendiente_firma']);
        $reserva->detalles()->create(['herramienta_id' => $herramienta->id, 'cantidad_prestada' => 2, 'cantidad_devuelta' => 0, 'estado' => 'prestado']);
        $reserva->detalles()->create(['equipo_id' => $equipo->id, 'cantidad_prestada' => 1, 'cantidad_devuelta' => 0, 'estado' => 'prestado']);

        Livewire::test(Generar::class, ['tipo' => 'inventario.herramientas'])
            ->set('filtros.disponibilidad', 'disponible')->call('consultar')
            ->assertViewHas('resultados', fn ($pagina): bool => $pagina->total() === 1 && $pagina[0]['disponible'] === 3.5
                && $pagina[0]['prestada'] === 4.5 && $pagina[0]['reservada'] === 2.0);
        Livewire::test(Generar::class, ['tipo' => 'inventario.equipos'])
            ->set('filtros.disponibilidad', 'reservado')->call('consultar')->assertSee('RESERVADO-1');
        Livewire::test(Generar::class, ['tipo' => 'inventario.prestados'])
            ->set('filtros.departamento', (string) $destino->id)->call('consultar')
            ->assertSee('Entrega confirmada')->assertSee('4.5')->assertDontSee('Firma pendiente')->assertDontSee('RESERVADO-1');
    }

    public function test_minimos_y_porcentajes_respetan_las_unidades_y_el_control_individual(): void
    {
        $this->iniciarSesion();
        Herramienta::factory()->create(['tipo_control' => 'individual', 'nombre' => 'Individual', 'cantidad_actual' => 1, 'stock_minimo' => 1]);
        Herramienta::factory()->create(['nombre' => 'Destornilladores', 'cantidad_actual' => 2, 'stock_minimo' => 2]);
        $insumo = Insumo::factory()->create(['nombre' => 'Cable', 'cantidad_actual' => 1.25, 'stock_minimo' => 3]);
        Insumo::factory()->create(['nombre' => 'Papel', 'cantidad_actual' => 6]);
        Tinta::factory()->create(['nombre' => 'BK-1', 'botellas_completas' => 1, 'porcentaje_botella_abierta' => 25.75, 'stock_minimo_botellas' => 1.5]);
        Tinta::factory()->create(['nombre' => 'BK-2', 'activo' => false, 'botellas_completas' => 0]);

        Livewire::test(Generar::class, ['tipo' => 'inventario.existencias-bajas'])->call('consultar')
            ->assertSee('3 registros')->assertSee('Destornilladores')->assertSee('Cable')->assertSee('1.75')
            ->assertSee('1.2575')->assertSee('0.2425')->assertDontSee('Individual')->assertDontSee('BK-2')->assertDontSee('Papel');
        Livewire::test(Generar::class, ['tipo' => 'inventario.insumos'])
            ->set('filtros.unidad', (string) $insumo->unidad_medida_id)->set('filtros.nivel', 'bajo')
            ->call('consultar')->assertSee('Cable')->assertDontSee('Papel');
        Livewire::test(Generar::class, ['tipo' => 'inventario.tintas'])
            ->set('filtros.referencia', 'BK-1')->call('consultar')->assertSee('1.2575')->assertDontSee('BK-2');
    }

    public function test_los_consolidados_no_exponen_origenes_sin_permiso_y_la_descarga_revalida_accesos(): void
    {
        $usuario = $this->iniciarSesion();
        Tinta::factory()->create(['nombre' => 'Oculta', 'activo' => false]);
        Insumo::factory()->create(['nombre' => 'Visible', 'activo' => false]);
        Role::findByName(User::ROL_TECNICO)->revokePermissionTo(['inventario.tintas.ver', 'inventario.insumos.exportar', 'reportes.pdf']);
        $this->actingAs($usuario->fresh());

        Livewire::test(Generar::class, ['tipo' => 'inventario.inactivos'])->call('consultar')
            ->assertSee('Visible')->assertDontSee('Oculta')->assertDontSee('Exportar Excel');
        $this->get(route('reportes.generar', 'inventario.tintas'))->assertNotFound();
        $this->get(route('reportes.exportar', ['inventario.insumos', 'excel']))->assertForbidden();
        $this->get(route('reportes.exportar', ['inventario.equipos', 'pdf']))->assertForbidden();
        $this->get(route('reportes.exportar', ['inventario.equipos', 'excel', 'filtros' => ['ajeno' => '1']]))->assertUnprocessable();
        $this->get(route('reportes.exportar', ['inventario.equipos', 'excel', 'filtros' => ['marca' => ['1']]]))->assertUnprocessable();
    }

    public function test_los_inactivos_se_paginan_entre_origenes_sin_duplicar_filas(): void
    {
        $this->iniciarSesion();
        $base = Herramienta::factory()->create(['activo' => false]);
        Herramienta::factory()->count(13)->create([
            'activo' => false, 'categoria_id' => $base->categoria_id, 'unidad_medida_id' => $base->unidad_medida_id,
        ]);
        Insumo::factory()->create(['nombre' => 'Insumo final', 'activo' => false]);
        Tinta::factory()->create(['nombre' => 'Tinta final', 'activo' => false]);

        Livewire::test(Generar::class, ['tipo' => 'inventario.inactivos'])->call('consultar')
            ->assertSee('16 registros')->assertSee('Insumo final')->assertDontSee('Tinta final')
            ->call('nextPage')->assertSee('Tinta final')->assertDontSee('Insumo final')
            ->call('modificar')->set('filtros.articulo', 'insumos')->call('consultar')
            ->assertSee('1 registro')->assertSee('Insumo final')->assertDontSee('Tinta final');
    }

    public function test_la_exportacion_de_tinta_sin_filtros_conserva_porcentajes_y_equivalentes_numericos(): void
    {
        $this->iniciarSesion();
        Tinta::factory()->create(['nombre' => '001', 'botellas_completas' => 2, 'porcentaje_botella_abierta' => 25]);
        $respuesta = $this->get(route('reportes.exportar', ['inventario.tintas', 'excel']))->assertDownload();
        $detalle = $this->leerExcel($respuesta->streamedContent())['Detalle'][4];
        $this->assertSame('001', $detalle[0]);
        $this->assertSame(0.25, $detalle[4]);
        $this->assertSame(2.25, $detalle[5]);
    }

    public function test_se_bloquea_un_tipo_de_articulo_revocado_despues_de_la_consulta(): void
    {
        $usuario = $this->iniciarSesion();
        $vista = Livewire::test(Generar::class, ['tipo' => 'inventario.prestados'])
            ->set('filtros.articulo', 'equipos')->call('consultar')->assertOk();
        Role::findByName(User::ROL_TECNICO)->revokePermissionTo('inventario.equipos.ver');
        $this->actingAs($usuario->fresh());
        $vista->call('$refresh')->assertForbidden();
        $this->get(route('reportes.exportar', ['inventario.prestados', 'excel', 'filtros' => ['articulo' => 'equipos']]))->assertUnprocessable();
    }

    public function test_las_exportaciones_incluyen_todas_las_paginas_y_preservan_codigos_y_texto_seguro(): void
    {
        $this->iniciarSesion();
        $primero = Equipo::factory()->create(['numero_inventario' => '000004', 'modelo' => '=1+1', 'numero_serie' => '000007']);
        Equipo::factory()->count(15)->create(['categoria_id' => $primero->categoria_id, 'tipo_equipo_id' => $primero->tipo_equipo_id, 'marca_id' => $primero->marca_id, 'departamento_id' => $primero->departamento_id]);
        Equipo::factory()->create(['numero_inventario' => 'NO-INCLUIR', 'activo' => false]);
        $filtros = ['estado' => 'activo'];

        Livewire::test(Generar::class, ['tipo' => 'inventario.equipos'])
            ->set('filtros', $filtros)->call('consultar')->assertSee('16 registros')->assertDontSee('000004')
            ->call('nextPage')->assertSee('000004');
        $this->get(route('reportes.exportar', ['inventario.equipos', 'pdf', 'filtros' => $filtros]))
            ->assertOk()->assertSee('Municipalidad de La Ceiba')->assertSee('000004')->assertDontSee('NO-INCLUIR');
        $respuesta = $this->get(route('reportes.exportar', ['inventario.equipos', 'excel', 'filtros' => $filtros]))->assertDownload();
        $hojas = $this->leerExcel($respuesta->streamedContent());
        $this->assertCount(20, $hojas['Detalle']);
        $this->assertSame(['', 'Municipalidad de La Ceiba'], $hojas['Detalle'][1]);
        $this->assertSame('000004', $hojas['Detalle'][19][0]);
        $this->assertSame('=1+1', $hojas['Detalle'][19][4]);
        $this->assertSame('000007', $hojas['Detalle'][19][5]);
        $this->assertContains(['Total de registros', 16], $hojas['Información']);
    }

    /** @return array<string, list<array>> */
    private function leerExcel(string $contenido): array
    {
        $ruta = tempnam(sys_get_temp_dir(), 'inventario-');
        file_put_contents($ruta, $contenido);
        $lector = new Reader;
        try {
            $lector->open($ruta);
            $hojas = [];
            foreach ($lector->getSheetIterator() as $hoja) {
                foreach ($hoja->getRowIterator() as $fila) {
                    $hojas[$hoja->getName()][] = $fila->toArray();
                }
            }

            return $hojas;
        } finally {
            $lector->close();
            unlink($ruta);
        }
    }
}
