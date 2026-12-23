<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\Auditoria;
use App\Models\User;
use App\Services\Compartido\DisenoExportaciones;
use App\Services\Compartido\EncabezadoExportacion;
use App\Services\Compartido\OpcionesDisenoExportaciones;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class DisenoExportacionesTest extends TestCase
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
        $usuario = User::factory()->conRol(User::ROL_SUPERADMINISTRADOR)->create(['activo' => true]);
        $this->actingAs($usuario);

        return $usuario;
    }

    public function test_conserva_el_encabezado_previo_y_guarda_las_seis_secciones_sin_duplicar_auditoria(): void
    {
        $usuario = $this->editor();
        $logo = base64_encode(UploadedFile::fake()->image('anterior.png')->get());
        DB::table(EncabezadoExportacion::TABLA)->where('id', 1)->update([
            'lineas' => '["Anterior"]', 'logo' => $logo, 'logo_mime' => 'image/png',
        ]);
        $servicio = app(DisenoExportaciones::class);
        $datos = $servicio->leer();
        $this->assertSame(['Anterior'], $datos['encabezado']['lineas']);
        $this->assertSame('institucional', $datos['tablas']['plantilla']);
        $datos['encabezado']['mostrarLogo'] = false;
        $datos['titulos']['personalizados'] = ['inventario.equipos.exportar' => 'Activos', 'reportes.inventario.equipos' => '  '];
        $datos['pie']['mostrar'] = true;
        $datos['tablas']['plantilla'] = 'ejecutivo';
        $datos['firmas']['activas'] = true;
        $datos['firmas']['responsables'][] = ['activa' => true, 'nombre' => 'Ana', 'cargo' => 'Jefatura', 'responsabilidad' => 'Revisión'];
        $datos['pagina']['papel'] = 'a4';
        $servicio->guardar($datos);
        $servicio->guardar($datos);

        unset($datos['titulos']['personalizados']['reportes.inventario.equipos']);
        $this->assertSame($datos, app(DisenoExportaciones::class)->leer());
        $this->assertSame($logo, app(EncabezadoExportacion::class)->leer()['logo']);
        $this->assertSame(6, Auditoria::where('modelo', 'diseno_exportaciones')->where('usuario_id', $usuario->id)->count());
        $this->assertDatabaseHas('auditorias', ['valores_anteriores->plantilla' => 'institucional', 'valores_nuevos->plantilla' => 'ejecutivo']);

        app(EncabezadoExportacion::class)->guardar(['Actualizado'], null);
        $this->assertSame('ejecutivo', $servicio->leer()['tablas']['plantilla']);
    }

    public function test_ignora_y_conserva_los_titulos_previos_de_taller_al_guardar_y_restablecer(): void
    {
        $this->editor();
        $anteriores = ['taller.servicio.imprimir' => 'Título anterior', 'reportes.taller.ingresos' => 'Reporte anterior'];
        $registro = DB::table(EncabezadoExportacion::TABLA)->where('id', 1);
        $registro->update(['diseno' => json_encode(['titulos' => ['personalizados' => $anteriores]], JSON_THROW_ON_ERROR)]);
        $servicio = app(DisenoExportaciones::class);
        $datos = $servicio->leer();
        $this->assertSame([], $datos['titulos']['personalizados']);
        $datos['titulos']['personalizados']['inventario.equipos.exportar'] = 'Equipos de oficina';
        $servicio->guardar($datos);
        $servicio->restablecer();

        $this->assertSame($anteriores, json_decode($registro->value('diseno'), true)['titulos']['personalizados']);
        $datos['titulos']['personalizados'] = ['reportes.taller.ingresos' => 'Modificado'];
        $this->expectException(ValidationException::class);
        $servicio->guardar($datos);
    }

    public function test_el_permiso_individual_permite_guardar_y_su_retiro_impide_modificar(): void
    {
        $usuario = User::factory()->conRol(User::ROL_TECNICO)->create(['activo' => true]);
        $usuario->givePermissionTo(EncabezadoExportacion::PERMISO);
        $this->actingAs($usuario->fresh());
        $servicio = app(DisenoExportaciones::class);
        $datos = $servicio->leer();
        $datos['pagina']['superior'] = 25;
        $servicio->guardar($datos);
        $usuario->revokePermissionTo(EncabezadoExportacion::PERMISO);
        $this->actingAs($usuario->fresh());
        $this->assertSame(25, $servicio->leer()['pagina']['superior']);
        $this->expectException(AuthorizationException::class);
        $servicio->restablecer();
    }

    public function test_audita_el_logo_sin_guardar_la_imagen_y_restablece_solo_al_confirmar(): void
    {
        $this->editor();
        $servicio = app(DisenoExportaciones::class);
        $datos = $servicio->leer();
        $datos['pagina']['superior'] = 25;
        $logo = UploadedFile::fake()->image('logo.png', 50, 80);
        $servicio->guardar($datos, $logo);
        $servicio->guardar($datos, UploadedFile::fake()->image('otro.jpg', 70, 40));
        $this->assertSame(25, $servicio->leer()['pagina']['superior']);
        $servicio->restablecer();

        $this->assertSame(OpcionesDisenoExportaciones::INICIALES, $servicio->leer());
        $this->assertDatabaseHas(EncabezadoExportacion::TABLA, ['logo' => null, 'logo_mime' => null]);
        $eventos = Auditoria::where('modelo', 'diseno_exportaciones')->get();
        $this->assertEqualsCanonicalizing(['actualizacion', 'cargar_logo', 'reemplazar_logo', 'eliminar_logo', 'restablecer_diseno'], $eventos->pluck('accion')->all());
        $this->assertStringNotContainsString(base64_encode($logo->get()), $eventos->toJson(JSON_UNESCAPED_SLASHES));
    }

    public function test_rechaza_valores_invalidos_sin_escrituras_parciales(): void
    {
        $this->editor();
        $servicio = app(DisenoExportaciones::class);
        $datos = $servicio->leer();
        $datos['encabezado']['lineas'] = ['Cambio pendiente'];
        $datos['pagina']['superior'] = 41;
        $datos['firmas']['documentos'] = ['taller.servicio.imprimir'];
        $datos['tablas']['plantilla'] = 'inexistente';
        try {
            $servicio->guardar($datos);
            $this->fail('Se aceptaron opciones inválidas.');
        } catch (ValidationException $error) {
            $this->assertEqualsCanonicalizing(['diseno.pagina.superior', 'diseno.firmas.documentos.0', 'diseno.tablas.plantilla'], array_keys($error->errors()));
        }
        $this->assertSame(OpcionesDisenoExportaciones::INICIALES, $servicio->leer());
        $this->assertDatabaseMissing('auditorias', ['modelo' => 'diseno_exportaciones']);
    }

    public function test_los_titulos_respetan_ceros_iniciales_y_rechazan_identificadores_desconocidos(): void
    {
        $this->editor();
        $servicio = app(DisenoExportaciones::class);
        $datos = $servicio->leer();
        foreach (['01', '1'] as $titulo) {
            $datos['titulos']['personalizados'] = ['reportes.inventario.equipos' => $titulo];
            $servicio->guardar($datos);
            $this->assertSame($titulo, $servicio->leer()['titulos']['personalizados']['reportes.inventario.equipos']);
        }

        $datos['titulos']['personalizados'] = ['desconocido' => 'Título'];
        $this->expectException(ValidationException::class);
        $servicio->guardar($datos);
    }

    public function test_revierte_el_logo_y_el_diseno_si_falla_la_auditoria(): void
    {
        $this->editor();
        $servicio = app(DisenoExportaciones::class);
        $datos = $servicio->leer();
        $datos['pagina']['superior'] = 25;
        DB::statement("CREATE TRIGGER fallo_auditoria BEFORE INSERT ON auditorias WHEN NEW.accion = 'cargar_logo' BEGIN SELECT RAISE(ABORT, 'Fallo de prueba'); END");

        try {
            $servicio->guardar($datos, UploadedFile::fake()->image('logo.png'));
            $this->fail('El guardado debía fallar.');
        } catch (QueryException $error) {
            $this->assertStringContainsString('Fallo de prueba', $error->getMessage());
        } finally {
            DB::statement('DROP TRIGGER fallo_auditoria');
        }

        $this->assertDatabaseHas(EncabezadoExportacion::TABLA, ['diseno' => null, 'logo' => null]);
        $this->assertDatabaseMissing('auditorias', ['modelo' => 'diseno_exportaciones']);
    }
}
