<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\Auditoria;
use App\Models\User;
use App\Services\Compartido\CatalogoExportaciones;
use App\Services\Compartido\DisenoExportaciones;
use App\Services\Compartido\EncabezadoExportacion;
use App\Services\Taller\ConfiguracionTaller;
use App\Services\Taller\TitulosTaller;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class TitulosTallerTest extends TestCase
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

    private function editor(): User
    {
        $usuario = User::factory()->conRol(User::ROL_TECNICO)->create(['activo' => true]);
        $usuario->givePermissionTo(ConfiguracionTaller::PERMISO);
        $this->actingAs($usuario);

        return $usuario;
    }

    public function test_guarda_los_quince_titulos_y_el_estilo_sin_interrumpir_la_herencia_ni_duplicar_auditoria(): void
    {
        $usuario = $this->editor();
        $servicio = app(TitulosTaller::class);
        $this->assertSame(TitulosTaller::INICIALES, $servicio->leer());
        $general = app(DisenoExportaciones::class)->leer();
        $datos = ['personalizados' => [], 'tamano' => 24, 'alineacion' => 'derecha', 'negrita' => false, 'color' => '#123456'];
        foreach (app(CatalogoExportaciones::class)->titulosInicialesTaller() as $grupo) {
            foreach ($grupo as $id => $titulo) {
                $datos['personalizados'][$id] = $titulo.' '.$id;
            }
        }

        $servicio->guardar($datos);
        $this->assertEquals($datos, app(TitulosTaller::class)->leer());
        $datos['personalizados'] = array_reverse($datos['personalizados']);
        $servicio->guardar(array_reverse($datos));
        $evento = Auditoria::where('modelo', 'titulos_taller')->sole();
        $this->assertSame($usuario->id, $evento->usuario_id);
        $this->assertSame('actualizacion', $evento->accion);
        $this->assertEquals(TitulosTaller::INICIALES, $evento->valores_anteriores);
        $this->assertEquals($datos, $evento->valores_nuevos);
        $this->assertTrue(app(ConfiguracionTaller::class)->leer()['heredado']);
        $this->assertDatabaseEmpty(ConfiguracionTaller::TABLA);
        $this->assertSame($general, app(DisenoExportaciones::class)->leer());
    }

    public function test_restablece_solo_titulos_y_estilo_y_conserva_encabezado_firmante_y_consecutivos(): void
    {
        $this->editor();
        $taller = app(ConfiguracionTaller::class);
        $taller->guardar(['Taller municipal'], null, 'Ana López', 'Jefa de Taller');
        $anterior = $taller->leer();
        DB::table('taller_consecutivos')->where('serie', 'servicio')->update(['siguiente_numero' => 75]);
        $servicio = app(TitulosTaller::class);
        $datos = $servicio->leer();
        $datos['personalizados'] = ['taller.servicio.imprimir' => '  0007  ', 'taller.ingresos.exportar' => '   '];
        $datos['tamano'] = 30;
        $servicio->guardar($datos);
        $guardado = $servicio->leer();
        $this->assertSame(['taller.servicio.imprimir' => '0007'], $guardado['personalizados']);
        $servicio->restablecer();
        $servicio->restablecer();

        $this->assertSame(TitulosTaller::INICIALES, $servicio->leer());
        $this->assertSame($anterior, $taller->leer());
        $this->assertDatabaseHas('taller_consecutivos', ['serie' => 'servicio', 'siguiente_numero' => 75]);
        $evento = Auditoria::where('modelo', 'titulos_taller')->where('accion', 'restablecer_titulos')->sole();
        $this->assertEquals($guardado, $evento->valores_anteriores);
        $this->assertEquals(TitulosTaller::INICIALES, $evento->valores_nuevos);
    }

    public function test_al_retirar_el_permiso_de_taller_el_permiso_general_no_permite_guardar_ni_restablecer(): void
    {
        $usuario = $this->editor();
        $servicio = app(TitulosTaller::class);
        $datos = $servicio->leer();
        $datos['tamano'] = 20;
        $servicio->guardar($datos);
        $usuario->revokePermissionTo(ConfiguracionTaller::PERMISO);
        $usuario->givePermissionTo(EncabezadoExportacion::PERMISO);
        $this->actingAs($usuario->fresh());
        foreach ([
            'guardar' => static function () use ($servicio): void {
                $servicio->guardar(TitulosTaller::INICIALES);
            },
            'restablecer' => $servicio->restablecer(...),
        ] as $accion => $ejecutar) {
            try {
                $ejecutar();
                $this->fail("Se permitió $accion sin permiso de Taller.");
            } catch (AuthorizationException) {
                $this->assertSame($datos, $servicio->leer());
            }
        }
        $this->assertSame(1, Auditoria::where('modelo', 'titulos_taller')->count());
    }

    public function test_rechaza_campos_ajenos_y_valores_invalidos_sin_escrituras_parciales(): void
    {
        $this->editor();
        $servicio = app(TitulosTaller::class);
        foreach ([
            ['personalizados' => ['reportes.departamentos.atenciones' => 'Otro módulo']],
            ['personalizados' => ['taller.inexistente' => 'Desconocido']],
            ['personalizados' => ['taller.servicio.imprimir' => str_repeat('á', 121)]],
            ['personalizados' => ['taller.servicio.imprimir' => "Dos\nlíneas"]],
            ['personalizados' => null], ['tamano' => 37], ['tamano' => 7],
            ['alineacion' => 'justificar'], ['negrita' => 'false'], ['color' => '#abc'], ['logo' => 'ajeno'],
        ] as $cambios) {
            try {
                $servicio->guardar($cambios + ['color' => '#111111'] + TitulosTaller::INICIALES);
                $this->fail('Se aceptó una configuración inválida.');
            } catch (ValidationException $error) {
                $this->assertNotEmpty($error->errors());
            }
        }
        $this->assertSame(TitulosTaller::INICIALES, $servicio->leer());
        $this->assertDatabaseMissing('auditorias', ['modelo' => 'titulos_taller']);
    }

    public function test_revierte_el_guardado_si_falla_la_auditoria(): void
    {
        $this->editor();
        $servicio = app(TitulosTaller::class);
        DB::statement("CREATE TRIGGER fallo_titulos BEFORE INSERT ON auditorias WHEN NEW.modelo = 'titulos_taller' BEGIN SELECT RAISE(ABORT, 'Fallo de prueba'); END");
        try {
            $servicio->guardar(['tamano' => 20] + TitulosTaller::INICIALES);
            $this->fail('El guardado debía fallar.');
        } catch (QueryException $error) {
            $this->assertStringContainsString('Fallo de prueba', $error->getMessage());
        } finally {
            DB::statement('DROP TRIGGER fallo_titulos');
        }

        $this->assertSame(TitulosTaller::INICIALES, $servicio->leer());
    }
}
